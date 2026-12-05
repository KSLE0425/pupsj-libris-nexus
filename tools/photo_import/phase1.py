#!/usr/bin/env python3
"""
Photo catalog import, Phase 1: analyse a folder of book photos.  READ-ONLY.

  * never writes to the photo folder;
  * reads the database with SELECT only (to match books already in the catalog);
  * writes everything to --out (default: storage/app/photo-import, git-ignored).

What it does
  1. Inventory   every image under --root: category (Thesis / New Acquisitions),
                 shelf ("1st Row 2nd Column" -> "Row 1, Column 2"), batch folder,
                 SHA-256 fingerprint, capture time. Exact duplicates and photos that
                 were already processed (--exclude) are marked, not re-read.
  2. OCR         HEIC/HEIF photos are decoded with pillow-heif (no Windows HEVC codec
                 needed) and saved as upright JPEG copies; JPEGs are decoded by Windows.
                 winrt_ocr.ps1 then runs Windows OCR. Pages that read badly are retried
                 at 90/180/270. Results are cached by fingerprint in <out>/ocr.
  3. Analyse     sharpness, a visual fingerprint for near-identical re-shots, and the
                 photo type: list | thesis_page | title_or_cover | toc | back_sticker |
                 text_page | no_text | unreadable.
  4. Group       photos of one book (front -> contents -> back) taken in sequence in
                 the same folder become one "bundle".
  5. Extract     OCR candidates: title (largest text), accession no. (SJ-####),
                 call number, copy number (c.2), ISBN (check digit verified).
  6. Match       bundles and thesis pages against the books already in the database.
  7. Review      everything OCR cannot settle goes to review_queue.csv with an upright
                 image in <out>/review/ to be read by eye (Phase 1b), then cross-checked
                 against the OCR text.

Usage (from the library-api folder, with the project venv)
  venv\\Scripts\\python -m pip install -r tools\\photo_import\\requirements.txt
  venv\\Scripts\\python tools\\photo_import\\phase1.py --root "C:/Users/Peter/Documents/LibrisNexus-Books/02-12-2026"
"""
from __future__ import annotations

import argparse
import csv
import datetime as dt
import difflib
import hashlib
import json
import os
import re
import subprocess
import sys
import tempfile
from collections import Counter, defaultdict
from pathlib import Path

import cv2
import numpy as np
from PIL import Image, ImageDraw, ImageFont, ImageOps

# HEIC/HEIF (iPhone photos) are decoded here with pillow-heif, which bundles libheif,
# so the Windows HEVC codec is not needed. Install: see requirements.txt.
try:
    import pillow_heif
    pillow_heif.register_heif_opener()
    HEIF_SUPPORT = True
except ImportError:
    HEIF_SUPPORT = False
HEIF_EXT = {".heic", ".heif"}

HERE = Path(__file__).resolve().parent
APP_ROOT = HERE.parent.parent
IMAGE_EXT = {".jpg", ".jpeg", ".png", ".heic", ".heif"}
OCR_BATCH = 25

# Tunables (calibrated on the 2026-12-02 sample; see summary.txt for the distributions)
LOW_QUALITY_WORDS = 12        # fewer real words than this at 0 deg -> also try 90/180/270
BLURRY_SHARPNESS = 25.0       # Laplacian variance (1000 px image) below this, with little text, = blurry
NEAR_DUP_BITS = 8             # dHash distance at or below this = same shot taken twice
BUNDLE_GAP_SECONDS = 180      # a longer pause between photos starts a new book
TITLE_MATCH = 0.88            # similarity for "same title" against the catalog


# ─── small helpers ───────────────────────────────────────────────────────────

def norm(text: str) -> str:
    return re.sub(r"[^a-z0-9]+", "", (text or "").lower())


def norm_title(text: str) -> str:
    return re.sub(r"\s+", " ", re.sub(r"[^a-z0-9]+", " ", (text or "").lower())).strip()


def similar(a: str, b: str) -> float:
    return difflib.SequenceMatcher(None, norm_title(a), norm_title(b)).ratio() if a and b else 0.0


def sha256_of(path: Path) -> str:
    h = hashlib.sha256()
    with path.open("rb") as fh:
        for chunk in iter(lambda: fh.read(1 << 20), b""):
            h.update(chunk)
    return h.hexdigest()


def write_csv(path: Path, rows: list[dict], columns: list[str]) -> None:
    with path.open("w", newline="", encoding="utf-8-sig") as fh:
        w = csv.DictWriter(fh, fieldnames=columns, extrasaction="ignore")
        w.writeheader()
        for r in rows:
            w.writerow({k: ("; ".join(map(str, v)) if isinstance(v, (list, tuple)) else v) for k, v in r.items()})


# ─── 1. inventory ────────────────────────────────────────────────────────────

SHELF_RE = re.compile(r"(\d+)\s*(?:st|nd|rd|th)?\s*row\s*(\d+)\s*(?:st|nd|rd|th)?\s*col", re.I)
FILENAME_TIME_RES = [
    re.compile(r"(20\d{2})(\d{2})(\d{2})[_-](\d{2})(\d{2})(\d{2})"),  # 20261201_115628, IMG_20261202_133325_008
]


def classify_path(rel: Path) -> dict:
    folders = list(rel.parts[:-1])
    normed = [norm(p) for p in folders]
    tree = "other"
    if normed and normed[0].startswith("bookcollection"):
        tree = "collections"
    elif normed:
        # "Books/..." in the earlier batches; batch 4-12 was unzipped without the Books folder
        # (New Acquisitions/, Alexis/, Gio/, Trunks/ at the top), so any other folder holds book photos.
        tree = "books"

    category = "unsorted"
    if any("thesis" in p for p in normed):
        category = "thesis"
    elif any(difflib.SequenceMatcher(None, p, "newacquisitions").ratio() >= 0.85 for p in normed):
        category = "new_acquisitions"   # also catches the "New Acuisitions" spelling

    shelf = None
    for p in folders:
        m = SHELF_RE.search(p)
        if m:
            shelf = f"Row {int(m.group(1))}, Column {int(m.group(2))}"
    return {"tree": tree, "category": category, "shelf": shelf, "batch": "/".join(folders)}


def time_from_name(name: str) -> str | None:
    for rx in FILENAME_TIME_RES:
        m = rx.search(name)
        if m:
            y, mo, d, h, mi, s = map(int, m.groups())
            try:
                return dt.datetime(y, mo, d, h, mi, s).isoformat()
            except ValueError:
                return None
    return None


def inventory(root: Path, excludes: list[Path]) -> list[dict]:
    excluded_hashes = set()
    for ex in excludes:
        if ex.is_dir():
            for f in ex.rglob("*"):
                if f.suffix.lower() in IMAGE_EXT:
                    excluded_hashes.add(sha256_of(f))

    photos, seen = [], {}
    files = sorted(f for f in root.rglob("*") if f.is_file() and f.suffix.lower() in IMAGE_EXT)
    for i, f in enumerate(files, 1):
        if i % 50 == 0:
            print(f"  fingerprinted {i}/{len(files)}", flush=True)
        rel = f.relative_to(root)
        digest = sha256_of(f)
        p = {
            "id": digest[:16], "sha256": digest, "path": str(f), "rel": str(rel).replace("\\", "/"),
            "name": f.name, "format": f.suffix.lower().lstrip("."), "bytes": f.stat().st_size,
            **classify_path(rel),
            "status": "pending", "duplicate_of": None,
            "time_from_name": time_from_name(f.name),
        }
        if digest in excluded_hashes:
            p["status"] = "already_processed"
        elif digest in seen:
            p["status"] = "duplicate_file"
            p["duplicate_of"] = seen[digest]
        else:
            seen[digest] = p["rel"]
        photos.append(p)
    return photos


# ─── 2. OCR ──────────────────────────────────────────────────────────────────

def run_ocr_jobs(jobs: list[tuple[str, str, str, str]], label: str) -> None:
    """jobs: (id, source, out_jpg or '-', out_json). Runs winrt_ocr.ps1 in batches."""
    for start in range(0, len(jobs), OCR_BATCH):
        batch = jobs[start:start + OCR_BATCH]
        with tempfile.NamedTemporaryFile("w", suffix=".tsv", delete=False, encoding="utf-8") as fh:
            fh.write("\n".join("\t".join(j) for j in batch))
            jobs_file = fh.name
        try:
            subprocess.run(
                ["powershell.exe", "-NoProfile", "-ExecutionPolicy", "Bypass",
                 "-File", str(HERE / "winrt_ocr.ps1"), "-Jobs", jobs_file],
                check=True, capture_output=True, text=True, timeout=1800,
            )
        finally:
            os.unlink(jobs_file)
        print(f"  {label}: {min(start + OCR_BATCH, len(jobs))}/{len(jobs)}", flush=True)


def load_json(path: Path) -> dict | None:
    try:
        return json.loads(path.read_text(encoding="utf-8-sig"))
    except (OSError, ValueError):
        return None


def words_of(result: dict) -> list[dict]:
    return [w for line in (result or {}).get("lines", []) for w in line.get("words", [])]


def quality(result: dict) -> int:
    """Real-looking words: 3+ letters, mostly letters. Sideways text reads as fragments."""
    return sum(1 for w in words_of(result) if re.fullmatch(r"[A-Za-z][A-Za-z'’\-]{2,}[.,:;]?", w["t"]))


def heif_to_jpeg(src: str, dest: Path, max_side: int = 2600) -> dict:
    """Decode a HEIC/HEIF photo with pillow-heif, turn it upright, save a JPEG copy.
    Returns {"date_taken": ...} from the photo's own metadata (iPhone names carry no time)."""
    with Image.open(src) as im:
        exif = im.getexif()
        taken = exif.get_ifd(0x8769).get(36867) or exif.get(306)   # DateTimeOriginal, else DateTime
        im = ImageOps.exif_transpose(im).convert("RGB")
        im.thumbnail((max_side, max_side), Image.Resampling.LANCZOS)
        im.save(dest, "JPEG", quality=92)
    date = None
    if taken:
        try:
            date = dt.datetime.strptime(str(taken).strip()[:19], "%Y:%m:%d %H:%M:%S").isoformat()
        except ValueError:
            date = None
    return {"date_taken": date}


def ocr_all(photos: list[dict], out: Path) -> None:
    img_dir, ocr_dir = out / "images", out / "ocr"
    img_dir.mkdir(parents=True, exist_ok=True)
    ocr_dir.mkdir(parents=True, exist_ok=True)

    todo, converted = [], 0
    for p in photos:
        if p["status"] != "pending":
            continue
        cached = load_json(ocr_dir / f"{p['id']}.json")
        # Re-try photos that failed before (e.g. HEIC read through the missing Windows codec).
        if cached is not None and cached.get("ok"):
            continue
        jpg, ocr_json = img_dir / f"{p['id']}.jpg", ocr_dir / f"{p['id']}.json"
        if Path(p["path"]).suffix.lower() in HEIF_EXT:
            meta_path = ocr_dir / f"{p['id']}.meta.json"
            if not HEIF_SUPPORT:
                ocr_json.write_text(json.dumps({"id": p["id"], "ok": False,
                    "error": "HEIC needs pillow-heif: venv\\Scripts\\python -m pip install -r tools\\photo_import\\requirements.txt"}))
                continue
            try:
                meta = heif_to_jpeg(p["path"], jpg)
                meta_path.write_text(json.dumps(meta))
                converted += 1
                if converted % 50 == 0:
                    print(f"  HEIC converted: {converted}", flush=True)
            except Exception as exc:  # corrupt or unsupported file: record it, keep going
                ocr_json.write_text(json.dumps({"id": p["id"], "ok": False, "error": f"HEIC decode failed: {exc}"}))
                continue
            todo.append((p["id"], str(jpg), "-", str(ocr_json)))      # OCR the upright JPEG copy
        else:
            todo.append((p["id"], p["path"], str(jpg), str(ocr_json)))  # Windows decodes JPEG/PNG itself
    if converted:
        print(f"  HEIC converted with pillow-heif: {converted}")
    if todo:
        run_ocr_jobs(todo, "OCR")

    # Rotation retry for pages that read badly (sideways tables, upside-down shots).
    rot_jobs = []
    for p in photos:
        if p["status"] != "pending":
            continue
        base = load_json(ocr_dir / f"{p['id']}.json")
        if not base or not base.get("ok") or quality(base) >= LOW_QUALITY_WORDS:
            continue
        src = img_dir / f"{p['id']}.jpg"
        img = cv2.imread(str(src))
        if img is None:
            continue
        for deg, code in ((90, cv2.ROTATE_90_CLOCKWISE), (180, cv2.ROTATE_180), (270, cv2.ROTATE_90_COUNTERCLOCKWISE)):
            rimg = img_dir / f"{p['id']}_r{deg}.jpg"
            rjson = ocr_dir / f"{p['id']}_r{deg}.json"
            if not rimg.exists():
                cv2.imwrite(str(rimg), cv2.rotate(img, code), [cv2.IMWRITE_JPEG_QUALITY, 92])
            if load_json(rjson) is None:
                rot_jobs.append((f"{p['id']}_r{deg}", str(rimg), "-", str(rjson)))
    if rot_jobs:
        run_ocr_jobs(rot_jobs, "OCR (rotations)")

    for p in photos:
        if p["status"] != "pending":
            continue
        base = load_json(ocr_dir / f"{p['id']}.json") or {"ok": False, "error": "no OCR result"}
        meta = load_json(ocr_dir / f"{p['id']}.meta.json") or {}
        p["date_taken"] = base.get("date_taken") or meta.get("date_taken")
        if not base.get("ok"):
            p["status"] = "decode_failed"
            p["error"] = base.get("error") or "unknown decode error"
            continue
        best, best_deg = base, 0
        for deg in (90, 180, 270):
            r = load_json(ocr_dir / f"{p['id']}_r{deg}.json")
            if r and r.get("ok") and quality(r) > quality(best) * 1.5 + 3:
                best, best_deg = r, deg
        p["rotation"] = best_deg
        p["image"] = str(img_dir / (f"{p['id']}.jpg" if best_deg == 0 else f"{p['id']}_r{best_deg}.jpg"))
        p["ocr"] = best
        p["status"] = "read"


# ─── 3. analyse ──────────────────────────────────────────────────────────────

def image_metrics(path: str) -> tuple[float, int]:
    img = cv2.imread(path, cv2.IMREAD_GRAYSCALE)
    scale = 1000.0 / max(img.shape)
    small = cv2.resize(img, None, fx=scale, fy=scale, interpolation=cv2.INTER_AREA)
    sharpness = float(cv2.Laplacian(small, cv2.CV_64F).var())
    tiny = cv2.resize(img, (9, 8), interpolation=cv2.INTER_AREA)
    bits = (tiny[:, 1:] > tiny[:, :-1]).flatten()
    dhash = int("".join("1" if b else "0" for b in bits), 2)
    return sharpness, dhash


def hamming(a: int, b: int) -> int:
    return bin(a ^ b).count("1")


ACCESSION_RE = re.compile(r"\bS\s?J\s?[-–—_.]?\s?([0-9OoIlS]{3,6})\b")
# The purple "UNIVERSITY LIBRARY / ACCESSION NO." stamp on copyright pages: a 5-6 digit number,
# sometimes with a handwritten year prefix ("24" -> 24-039973).
STAMP_RE = re.compile(r"(?<![\d-])(?:(\d{2})\s?[-–]?\s?)?(0\d{4,5})(?!\d)")
COPYRIGHT_WORDS = re.compile(r"copyright|all rights reserved|published by|printed in|cataloging[- ]in[- ]publication|"
                             r"no part of this (?:book|publication)|isbn", re.I)
COPY_RE = re.compile(r"\bc\s?\.\s?(\d{1,2})\b", re.I)
LOC_RE = re.compile(r"\b([A-Z]{1,3})\s?(\d{1,4}(?:\.\d+)?)\s?\.?\s?([A-Z]\d{1,4}[A-Z]?\d*)\b(?:\s+(\d{4}))?")
THESIS_CALL_RE = re.compile(r"\b(\d{4})\s*[- ]?\s*(BS[A-Z]{2,6})\s*[- ]?\s*\(?\s*SJ\s*\)?\s*[- ]?\s*([A-Z]{1,2}\d{1,3})\b", re.I)
ISBN_CANDIDATE_RE = re.compile(r"(?:97[89][\s\-–]?)?(?:\d[\s\-–]?){9}[\dXx]")
TOC_WORDS = re.compile(r"\b(contents|chapter|preface|lesson|appendi|index|part\s+[ivx\d]+|references|acknowledg)", re.I)
LIST_HEADERS = ["call no", "call number", "title", "author", "copyright", "accession"]


def fix_digits(s: str) -> str:
    return s.translate(str.maketrans({"O": "0", "o": "0", "I": "1", "l": "1", "S": "5"}))


def isbn_valid(digits: str) -> bool:
    if len(digits) == 10:
        total = sum((10 - i) * (10 if c in "Xx" else int(c)) for i, c in enumerate(digits) if c.isdigit() or (i == 9 and c in "Xx"))
        return total % 11 == 0 and all(c.isdigit() for c in digits[:9])
    if len(digits) == 13 and digits.isdigit():
        return sum(int(c) * (1 if i % 2 == 0 else 3) for i, c in enumerate(digits)) % 10 == 0
    return False


def extract_fields(text: str) -> dict:
    fields = {"accession": [], "accession_stamp": [], "call_number": [], "thesis_call": [], "copy_number": [], "isbn": []}
    for m in ACCESSION_RE.finditer(text):
        fields["accession"].append("SJ-" + fix_digits(m.group(1)))
    if re.search(r"accession", text, re.I):
        for m in STAMP_RE.finditer(text):
            fields["accession_stamp"].append((f"{m.group(1)}-" if m.group(1) else "") + m.group(2))
    for m in THESIS_CALL_RE.finditer(text):
        fields["thesis_call"].append(f"{m.group(1)} {m.group(2).upper()} (SJ) {m.group(3).upper()}")
    for m in LOC_RE.finditer(text):
        call = f"{m.group(1)} {m.group(2)} .{m.group(3)}" + (f" {m.group(4)}" if m.group(4) else "")
        if not re.match(r"^(SJ|BS)", m.group(1)):
            fields["call_number"].append(call)
    for m in COPY_RE.finditer(text):
        fields["copy_number"].append(int(m.group(1)))
    # Page-number runs on contents pages can pass the 10-digit check by chance, so an
    # ISBN counts only on a line that says "ISBN", or as a 13-digit 978/979 number.
    for line in text.splitlines():
        has_label = re.search(r"isbn", line, re.I) is not None
        for m in ISBN_CANDIDATE_RE.finditer(line):
            digits = re.sub(r"[^\dXx]", "", m.group(0))
            if isbn_valid(digits) and (has_label or (len(digits) == 13 and digits[:3] in ("978", "979"))):
                fields["isbn"].append(digits.upper())
    return {k: list(dict.fromkeys(v)) for k, v in fields.items()}


def title_candidate(result: dict) -> str | None:
    """The largest text on the page, read top to bottom (titles are set biggest)."""
    lines = []
    for line in result.get("lines", []):
        ws = line.get("words", [])
        if not ws:
            continue
        height = sorted(w["h"] for w in ws)[len(ws) // 2]
        lines.append((height, min(w["y"] for w in ws), line["text"]))
    if not lines:
        return None
    biggest = max(h for h, _, _ in lines)
    title_lines = [t for h, y, t in sorted(lines, key=lambda x: x[1]) if h >= biggest * 0.72 and len(norm(t)) >= 3]
    title = " ".join(title_lines[:4]).strip()
    return title if len(norm(title)) >= 4 else None


def analyse(photos: list[dict]) -> None:
    for p in photos:
        if p["status"] != "read":
            continue
        p["sharpness"], p["dhash"] = image_metrics(p["image"])
        res = p["ocr"]
        text = "\n".join(l["text"] for l in res.get("lines", []))
        p["text"] = text
        p["words"] = len(words_of(res))
        p["real_words"] = quality(res)
        p["fields"] = extract_fields(text)
        low = text.lower()
        header_hits = sum(1 for h in LIST_HEADERS if h in low)
        lines = [l["text"] for l in res.get("lines", [])]
        numeric_end = sum(1 for l in lines if re.search(r"\b[\dxivlc]{1,4}\s*$", l, re.I)) / max(1, len(lines))

        # A printed list: its first page has the title and column headings; the pages after
        # it don't, but carry many publication years and accession numbers instead.
        # Among the book photos only a page that says so is a list: back covers and copyright
        # pages are also full of years and numbers.
        looks_like_list = "newly acquired" in low or header_hits >= 3

        if p["category"] == "thesis" and p["tree"] == "collections":
            kind = "thesis_page" if p["real_words"] >= 10 else "no_text"
        elif p["tree"] == "collections":
            # Book Collections holds printed lists only (no single books are photographed there).
            kind = "list" if p["real_words"] >= 10 else "no_text"
        elif "bachelor of science" in low and header_hits >= 2:
            # A page of a thesis directory photographed among the books (another program's theses).
            kind = "thesis_list"
        elif len(COPYRIGHT_WORDS.findall(text)) >= 2 or p["fields"]["accession_stamp"]:
            # Copyright page or back cover: ISBN, publisher, year, and usually the ACCESSION NO. stamp
            # plus a handwritten call number. The richest page for one physical copy.
            kind = "copyright_page"
        elif looks_like_list:
            kind = "list"
        elif (p["fields"]["accession"] or p["fields"]["isbn"]) and p["words"] < 200:
            kind = "back_sticker"
        elif TOC_WORDS.search(text) and (numeric_end >= 0.25 or len(TOC_WORDS.findall(text)) >= 3):
            kind = "toc"
        elif p["real_words"] < 3:
            kind = "no_text"
        elif p["words"] <= 90:
            kind = "title_or_cover"
        else:
            kind = "text_page"
        p["type"] = kind
        p["blurry"] = p["sharpness"] < BLURRY_SHARPNESS and p["real_words"] < 10
        if kind in ("title_or_cover",):
            p["title_candidate"] = title_candidate(res)


def mark_near_duplicates(photos: list[dict]) -> None:
    """Same page shot twice: keep the sharpest, point the others at it."""
    by_folder = defaultdict(list)
    for p in photos:
        if p["status"] == "read":
            by_folder[p["batch"]].append(p)
    for group in by_folder.values():
        for i, a in enumerate(group):
            if a.get("near_dup_of"):
                continue
            for b in group[i + 1:]:
                if b.get("near_dup_of") or a["type"] != b["type"]:
                    continue
                if hamming(a["dhash"], b["dhash"]) <= NEAR_DUP_BITS and (
                        a["type"] in ("no_text",) or similar(a.get("text", ""), b.get("text", "")) >= 0.6):
                    keep, drop = (a, b) if a["sharpness"] >= b["sharpness"] else (b, a)
                    drop["near_dup_of"] = keep["id"]
                    if drop is a:
                        break


# ─── 4. bundles: one book photographed front -> contents -> back ─────────────

def capture_time(p: dict) -> dt.datetime | None:
    for value in (p.get("date_taken"), p.get("time_from_name")):
        if value:
            try:
                return dt.datetime.fromisoformat(str(value)[:19])
            except ValueError:
                pass
    return None


def sort_key(p: dict):
    t = capture_time(p)
    num = re.findall(r"\d+", p["name"])
    return (t or dt.datetime.min, int(num[-1]) if num else 0, p["name"])


def build_bundles(photos: list[dict]) -> list[dict]:
    bundles = []
    by_folder = defaultdict(list)
    for p in photos:
        if p["tree"] == "books" and p["status"] in ("read", "decode_failed"):
            by_folder[p["batch"]].append(p)

    for folder, group in sorted(by_folder.items()):
        group.sort(key=sort_key)
        current, prev = [], None
        for p in group:
            t, pt = capture_time(p), capture_time(prev) if prev else None
            kind = p.get("type")
            starts_book = kind == "title_or_cover" and any(q.get("type") in ("toc", "back_sticker", "text_page") for q in current)
            closed = prev is not None and prev.get("type") == "back_sticker" and kind != "back_sticker"
            gap = t and pt and (t - pt).total_seconds() > BUNDLE_GAP_SECONDS
            if current and (starts_book or closed or gap):
                bundles.append(make_bundle(folder, current, len(bundles) + 1))
                current = []
            current.append(p)
            prev = p
        if current:
            bundles.append(make_bundle(folder, current, len(bundles) + 1))
    return bundles


def make_bundle(folder: str, members: list[dict], n: int) -> dict:
    bid = f"B{n:04d}"
    for p in members:
        p["bundle"] = bid
    live = [p for p in members if p["status"] == "read" and not p.get("near_dup_of")]
    covers = [p for p in live if p["type"] == "title_or_cover"]
    stickers = [p for p in live if p["type"] in ("back_sticker", "copyright_page")]
    fields = defaultdict(list)
    for p in live:
        for k, v in p.get("fields", {}).items():
            fields[k].extend(v)
    title = next((p.get("title_candidate") for p in covers if p.get("title_candidate")), None)
    return {
        "bundle": bid, "folder": folder,
        "category": members[0]["category"], "shelf": members[0]["shelf"],
        "photos": [p["id"] for p in members],
        "decode_failed": sum(1 for p in members if p["status"] == "decode_failed"),
        "cover": covers[0]["id"] if covers else None,
        "toc": [p["id"] for p in live if p["type"] == "toc"],
        "stickers": [p["id"] for p in stickers],
        "lists": [p["id"] for p in live if p["type"] == "list"],
        "ocr_title": title,
        "ocr_accession": list(dict.fromkeys(fields["accession"] + fields["accession_stamp"])),
        "ocr_call_number": list(dict.fromkeys(fields["call_number"] + fields["thesis_call"])),
        "ocr_copy_number": list(dict.fromkeys(fields["copy_number"])),
        "ocr_isbn": list(dict.fromkeys(fields["isbn"])),
    }


# ─── 6. existing catalog (SELECT only) ───────────────────────────────────────

def read_env(app_root: Path) -> dict:
    env = {}
    for line in (app_root / ".env").read_text(encoding="utf-8").splitlines():
        m = re.match(r"^\s*([A-Z_]+)\s*=\s*(.*)\s*$", line)
        if m:
            env[m.group(1)] = m.group(2).strip().strip('"').strip("'")
    return env


def existing_books(app_root: Path, mysql: str) -> list[dict]:
    env = read_env(app_root)
    sql = ("SELECT id, title, author, loc_number, accession_number, isbn, barcode, collection "
           "FROM books WHERE deleted_at IS NULL")
    proc = subprocess.run(
        [mysql, "--batch", "--raw", "--default-character-set=utf8mb4", "-h", env.get("DB_HOST", "127.0.0.1"), "-P", env.get("DB_PORT", "3306"),
         "-u", env.get("DB_USERNAME", "root"), env.get("DB_DATABASE", "library_db"), "-e", sql],
        capture_output=True, text=True, encoding="utf-8", errors="replace", check=True,
        env={**os.environ, "MYSQL_PWD": env.get("DB_PASSWORD", "")},
    )
    rows = list(csv.DictReader(proc.stdout.splitlines(), delimiter="\t"))
    return [{k: (None if v == "NULL" else v) for k, v in r.items()} for r in rows]


def norm_call(call: str | None) -> str:
    return norm(call or "").upper()


def match_existing(item_title: str | None, calls: list[str], accessions: list[str], books: list[dict]) -> tuple[dict | None, str]:
    acc = {a.upper() for a in accessions}
    for b in books:
        if b["accession_number"] and b["accession_number"].upper() in acc:
            return b, "accession"
    ncalls = {norm_call(c) for c in calls if c}
    for b in books:
        if b["loc_number"] and norm_call(b["loc_number"]) in ncalls:
            return b, "call_number"
    if item_title:
        best = max(books, key=lambda b: similar(item_title, b["title"]), default=None)
        if best and similar(item_title, best["title"]) >= TITLE_MATCH:
            return best, "title"
    return None, ""


# ─── 7. review material ──────────────────────────────────────────────────────

def save_review_image(src: str, dest: Path, max_side: int = 2000) -> None:
    dest.parent.mkdir(parents=True, exist_ok=True)
    with Image.open(src) as im:
        im = im.convert("RGB")
        im.thumbnail((max_side, max_side))
        im.save(dest, quality=88)


def contact_sheet(items: list[tuple[str, str]], dest: Path, thumb: int = 420) -> None:
    """items: (label, image path). Labelled grid, 3 across."""
    cols = 3
    rows = (len(items) + cols - 1) // cols
    sheet = Image.new("RGB", (cols * thumb, rows * (thumb + 24)), "white")
    draw = ImageDraw.Draw(sheet)
    try:
        font = ImageFont.truetype("arial.ttf", 16)
    except OSError:
        font = ImageFont.load_default()
    for i, (label, path) in enumerate(items):
        x, y = (i % cols) * thumb, (i // cols) * (thumb + 24)
        try:
            with Image.open(path) as im:
                im = im.convert("RGB")
                im.thumbnail((thumb - 6, thumb - 6))
                sheet.paste(im, (x + 3, y + 24))
        except OSError:
            draw.text((x + 6, y + 40), "(image unavailable)", fill="gray", font=font)
        draw.text((x + 6, y + 3), label, fill=(170, 0, 0), font=font)
    dest.parent.mkdir(parents=True, exist_ok=True)
    sheet.save(dest, quality=85)


# ─── main ────────────────────────────────────────────────────────────────────

def main() -> int:
    ap = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    ap.add_argument("--root", required=True, type=Path, help="folder of photos (read-only)")
    ap.add_argument("--out", type=Path, default=APP_ROOT / "storage" / "app" / "photo-import")
    ap.add_argument("--exclude", type=Path, action="append", default=[],
                    help="folder of photos already processed (matched by fingerprint); repeatable")
    ap.add_argument("--mysql", default="C:/xampp/mysql/bin/mysql.exe")
    args = ap.parse_args()

    root, out = args.root.resolve(), args.out.resolve()
    if not root.is_dir():
        sys.exit(f"Not a folder: {root}")
    if out == root or root in out.parents:
        sys.exit("--out must be outside the photo folder (the photo folder is never written to).")
    out.mkdir(parents=True, exist_ok=True)

    print(f"1/6 Inventory of {root}")
    photos = inventory(root, args.exclude)
    print(f"2/6 Decode + OCR ({sum(p['status'] == 'pending' for p in photos)} photos)")
    ocr_all(photos, out)
    print("3/6 Analyse")
    analyse(photos)
    mark_near_duplicates(photos)
    print("4/6 Group photos into books")
    bundles = build_bundles(photos)
    print("5/6 Match against the catalog (read-only)")
    catalog = existing_books(APP_ROOT, args.mysql)

    # Exact duplicates share an id (the fingerprint); keep the first copy, the one that was read.
    by_id = {}
    for p in photos:
        by_id.setdefault(p["id"], p)
    for b in bundles:
        book, how = match_existing(b["ocr_title"], b["ocr_call_number"], b["ocr_accession"], catalog)
        b["existing_book_id"], b["matched_by"] = (book["id"], how) if book else (None, "")
        b["existing_title"] = book["title"] if book else None

    thesis_pages = []
    for p in photos:
        if p.get("type") == "thesis_page" and not p.get("near_dup_of"):
            hits = []
            for call in p["fields"]["thesis_call"]:
                book, _ = match_existing(None, [call], [], catalog)
                if book:
                    hits.append(f"#{book['id']} {book['loc_number']}")
            thesis_pages.append({"id": p["id"], "rel": p["rel"], "rotation": p["rotation"], "sharpness": round(p["sharpness"]),
                                 "words": p["words"], "thesis_calls_found": p["fields"]["thesis_call"],
                                 "matches_existing": hits})

    list_pages = [p for p in photos if p.get("type") == "list" and not p.get("near_dup_of")]

    print("6/6 Review queue + reports")
    review, review_dir = [], out / "review"
    for p in list_pages:
        dest = review_dir / "lists" / f"{p['id']}.jpg"
        save_review_image(p["image"], dest)
        review.append({"item": p["id"], "kind": "list_page", "source": p["rel"], "review_image": str(dest),
                       "ocr_text": str(out / "ocr" / f"{p['id']}.json"),
                       "reason": "lists are transcribed by eye; OCR cross-checks call/accession numbers",
                       "ocr_hint": f"{len(p['fields']['accession'])} accession-like, {len(p['fields']['call_number'])} call-number-like tokens"})
    for p in photos:
        if p.get("type") == "thesis_list" and not p.get("near_dup_of"):
            dest = review_dir / "other-thesis-lists" / f"{p['id']}.jpg"
            save_review_image(p["image"], dest)
            review.append({"item": p["id"], "kind": "other_thesis_list", "source": p["rel"], "review_image": str(dest),
                           "ocr_text": str(out / "ocr" / f"{p['id']}.json"),
                           "reason": "thesis directory of another program, photographed among the books: owner decides",
                           "ocr_hint": ""})
    for t in thesis_pages:
        dest = review_dir / "thesis" / f"{t['id']}.jpg"
        save_review_image(by_id[t["id"]]["image"], dest)
        review.append({"item": t["id"], "kind": "thesis_page", "source": t["rel"], "review_image": str(dest),
                       "ocr_text": str(out / "ocr" / f"{t['id']}.json"),
                       "reason": "authors/advisers for the existing thesis records (OCR garbles names)",
                       "ocr_hint": "; ".join(t["matches_existing"]) or "no call number recognised"})
    for b in bundles:
        live = [by_id[i] for i in b["photos"] if by_id[i]["status"] == "read" and not by_id[i].get("near_dup_of")]
        reasons = []
        if b["decode_failed"]:
            reasons.append(f"{b['decode_failed']} photo(s) not decoded yet")
        if not b["ocr_title"]:
            reasons.append("no title read")
        if not b["ocr_accession"]:
            reasons.append("no accession number read")
        if not b["ocr_call_number"]:
            reasons.append("no call number read")
        b["status"] = "auto_candidate" if not reasons else ("waiting_for_codec" if b["decode_failed"] == len(b["photos"]) else "needs_review")
        b["reasons"] = reasons
        if b["status"] == "needs_review" and live:
            dest = review_dir / "bundles" / f"{b['bundle']}.jpg"
            contact_sheet([(f"{by_id[i]['type']} {by_id[i]['name']}", by_id[i]["image"]) for i in [x["id"] for x in live]], dest)
            review.append({"item": b["bundle"], "kind": "book_bundle", "source": b["folder"], "review_image": str(dest),
                           "ocr_text": "", "reason": "; ".join(reasons),
                           "ocr_hint": f"title={b['ocr_title']!r} acc={b['ocr_accession']} call={b['ocr_call_number']}"})

    # Shooting-order sheets per Books/ folder: the reliable way to see where one book
    # ends and the next begins (copies are often shot back to back, in varying order).
    seq_dir = review_dir / "sequences"
    by_folder = defaultdict(list)
    for p in photos:
        if p["tree"] == "books" and p["status"] == "read":
            by_folder[p["batch"]].append(p)
    for folder, group in sorted(by_folder.items()):
        group.sort(key=sort_key)
        slug = re.sub(r"[^A-Za-z0-9]+", "-", folder).strip("-")
        for page, start in enumerate(range(0, len(group), 12), 1):
            chunk = group[start:start + 12]
            dest = seq_dir / f"{slug}-{page:02d}.jpg"
            contact_sheet([(f"#{start + i + 1} {p['type']} {p['name'][-14:]}", p["image"]) for i, p in enumerate(chunk)], dest, thumb=520)
        review.append({"item": slug, "kind": "folder_sequence", "source": folder,
                       "review_image": str(seq_dir / f"{slug}-*.jpg"), "ocr_text": "",
                       "reason": "mark where each book starts/ends; read covers and stickers",
                       "ocr_hint": f"{len(group)} photos in shooting order"})

    failed = []
    for p in photos:
        if p["status"] == "decode_failed":
            failed.append({"source": p["rel"], "reason": p.get("error"), "retry": "yes, re-run after fixing"})
        elif p["status"] == "read" and p.get("blurry"):
            failed.append({"source": p["rel"], "reason": f"blurry (sharpness {p['sharpness']:.0f}, {p['real_words']} words)",
                           "retry": "retake the photo" + (f" (near-identical shot kept: {p['near_dup_of']})" if p.get("near_dup_of") else "")})

    manifest_cols = ["id", "rel", "format", "bytes", "tree", "category", "shelf", "batch", "status", "duplicate_of",
                     "near_dup_of", "type", "rotation", "sharpness", "words", "real_words", "blurry", "bundle",
                     "date_taken", "time_from_name", "title_candidate", "error"]
    for p in photos:
        if isinstance(p.get("sharpness"), float):
            p["sharpness"] = round(p["sharpness"], 1)
    write_csv(out / "manifest.csv", photos, manifest_cols)
    write_csv(out / "review_queue.csv", review, ["item", "kind", "source", "review_image", "ocr_text", "reason", "ocr_hint"])
    write_csv(out / "failed.csv", failed, ["source", "reason", "retry"])
    write_csv(out / "thesis_pages.csv", thesis_pages, ["id", "rel", "rotation", "sharpness", "words", "thesis_calls_found", "matches_existing"])
    (out / "bundles.json").write_text(json.dumps(bundles, indent=2, ensure_ascii=False), encoding="utf-8")

    # Summary
    st = Counter(p["status"] for p in photos)
    types = Counter(p.get("type") for p in photos if p["status"] == "read")
    near = sum(1 for p in photos if p.get("near_dup_of"))
    sharp = sorted(p["sharpness"] for p in photos if p["status"] == "read")
    lines = [
        f"Photo import, Phase 1 (read-only)   {dt.datetime.now():%Y-%m-%d %H:%M}",
        f"Root: {root}",
        "",
        f"Photos found:            {len(photos)}",
        f"  read by OCR:           {st['read']}",
        f"  not decoded (retry):   {st['decode_failed']}",
        f"  exact duplicate files: {st['duplicate_file']}",
        f"  already processed:     {st['already_processed']}",
        f"  near-identical re-shots (sharpest kept): {near}",
        "",
        "Photo types (read photos): " + ", ".join(f"{k}={v}" for k, v in types.most_common()),
        f"Sharpness (Laplacian var.) min/median/max: {sharp[0]:.0f} / {sharp[len(sharp)//2]:.0f} / {sharp[-1]:.0f}" if sharp else "",
        "",
        f"Book bundles (Books/ folders): {len(bundles)}  " + ", ".join(f"{k}={v}" for k, v in Counter(b['status'] for b in bundles).items()),
        f"  matching a book already in the catalog: {sum(1 for b in bundles if b['existing_book_id'])}",
        f"List pages (distinct):          {len(list_pages)}",
        f"Thesis pages (distinct):        {len(thesis_pages)}  (enrich the existing records only)",
        f"Review queue:                   {len(review)}  -> review_queue.csv",
        f"Failed / to retake:             {len(failed)}  -> failed.csv",
        "",
        f"Outputs in {out}",
    ]
    (out / "summary.txt").write_text("\n".join(lines), encoding="utf-8")
    print("\n" + "\n".join(lines))
    return 0


if __name__ == "__main__":
    sys.exit(main())
