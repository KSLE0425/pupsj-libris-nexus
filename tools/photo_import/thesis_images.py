"""Cover and table-of-contents photos for the imported theses (batch 4-12). Read-only against library_db.

  venv\\Scripts\\python -I tools\\photo_import\\thesis_images.py --batch storage/app/photo-import/batch-4-12
  venv\\Scripts\\python -I tools\\photo_import\\thesis_images.py --batch ... --convert

For every thesis in thesis_groups_4_12.py it sorts the photographed pages (saved OCR, shooting order)
into roles and picks:
  cover     the bound hard cover / plan cover if one was photographed, else the clearest title page
  contents  the table of contents pages of one photographed set (with its List of Tables / Figures
            continuation pages), in page order; approval sheets and abstracts are never contents
Picks can be corrected by hand in OVERRIDES (checked on contact sheets).

Writes <batch>/thesis/images/:
  thesis_images_dryrun.csv   one row per thesis: book id, cover kind + photo, contents photos
  pages.csv                  every thesis photo with its role (for checking)
  import/titles.csv          (with --convert) rows for `php artisan import:photo-catalog --images-only`
and with --convert the upright JPEGs of the picked photos in <batch>/images/ (from the originals in
4-12, HEIC through pillow-heif), which the importer resizes and compresses like the book covers.
Books that already have a cover keep it; books that already have contents pages keep them.
"""
from __future__ import annotations

import argparse
import csv
import json
import re
import sys
from collections import defaultdict
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parent))
import dedupe_batch as dd  # noqa: E402
import thesis_dryrun as td  # noqa: E402
from thesis_groups_4_12 import FOLDERS, THESES  # noqa: E402

SOURCE_ROOT = Path.home() / "Documents" / "LibrisNexus-Books" / "4-12" / "Files"
CONTENTS_LIMIT = 8          # ImportPhotoCatalog::CONTENTS_LIMIT

# thesis number (1-based, as in theses_dryrun.csv) -> picks checked by eye on the contact sheets, where
# the OCR cannot tie the pages to the right plan (BSENT: glossy black covers, logo title pages).
#   {"cover": "<end of photo key>" | None, "cover_kind": "cover" | "title page", "cover_rotation": 270,
#    "contents": ["<end of photo key>", ...]}   (cover_rotation: extra clockwise turn)
# BSENT plans were shot as cover -> title page -> contents, one plan after the other.
OVERRIDES: dict[int, dict] = {
    101: {"cover": "134124", "contents": ["134207", "134220", "134225"]},                       # OkoPan
    102: {"cover": "134358", "cover_rotation": 270, "contents": ["134428", "134435", "134443"]},  # Chewrrito
    103: {"cover": "134641", "cover_rotation": 270,                                             # Maluspud
          "contents": ["134712", "134717", "134723", "134728", "134734", "134740"]},
    104: {"cover": "134846", "cover_rotation": 270,                                             # Krewsina Blend
          "contents": ["134946", "134949", "134953", "134959", "135004", "135013", "135018"]},
    105: {"cover": "135145", "cover_rotation": 270, "contents": ["135225", "135232", "135236", "135238"]},  # Shaffle
    106: {"cover": "135455", "cover_rotation": 270, "contents": ["135523", "135529", "135534", "135541"]},  # Casa Queso
    107: {"cover": "135607", "contents": ["135639", "135642", "135650"]},                       # Tostadas
    108: {"cover": "135724", "contents": ["135757", "135805"]},                                 # Early Brew
    109: {"cover": "135818", "contents": []},                                                   # Morsel
    110: {"cover": "140235", "cover_kind": "title page", "contents": []},                      # Modern Taho Holikana
    111: {"cover": "140314", "contents": []},                                                   # Banamer
    112: {"cover": "140543", "contents": []},                                                   # MASY
    # bound covers the OCR could not read (gold foil), read by eye on the contact sheets
    18: {"cover": "163018_835"},     # The Feasibility Study of Urban Threads
    19: {"cover": "163254_302"},     # The Moderating Role of Gender ...
    21: {"cover": "163835_098"},     # Purrfect Getaway
    23: {"cover": "164639_359"},     # Business with a Purpose (Hattrix)
    28: {"cover": "133834"},         # ThinkInk
    41: {"cover": "135707"},         # Teaching and Assessing the Writing Skills of Grade 8 Students
    42: {"cover": "135745"},         # The Extent of Usage of Technology-Based Instructional Materials
    43: {"cover": "135829"},         # Senior High School Students' Program Selection
    58: {"cover": "142427_052"},     # Production Management System
    79: {"cover": "142503"},         # Lived Experiences of Barangay Batis Residents
}

# Covers of theses that are not in the transcription (only their cover was photographed); never use them.
NOT_OURS = {
    "20261203_142618",   # Evaluating Factors Influencing Licensure Examination Participation ... (BSPSYCH)
    "20261203_143238",   # Correlating Impulsive Buying and Life Satisfaction Among Working Students (BSPSYCH)
    "20261203_143139",   # The Lived Experiences of Spouses of Alcohol Drinkers (BSPSYCH)
    "20261203_144659",   # An Exploratory Study of San Juan City Jeepney Drivers' Perceptions ... (BSPSYCH)
}

# A photo of a bound cover has little white paper and is darker in its middle (maroon / mauve / black
# cover); a page is mostly white paper (mean brightness ~210), a spine-sticker shot mostly white table.
COVER_MAX_PAPER = 0.30
COVER_MAX_BRIGHTNESS = 185

TOC_HEAD = re.compile(r"table of contents|list of tables|list of figures|list of appendices|list of abbreviations", re.I)
NOT_CONTENTS = re.compile(r"\babstract\b|approval sheet|certificat|acknowledg|dedication|curriculum vitae|"
                          r"recommendation for|chapter\s*(1|i)\b.*introduction", re.I)
TITLE_PAGE = re.compile(r"presented to|partial fulfil|in partial", re.I)


def page_text(batch: Path, pid: str, rot: int) -> str:
    for name in ([f"{pid}_r{rot}.json"] if rot else []) + [f"{pid}.json"]:
        p = batch / "ocr" / name
        if p.exists():
            j = json.load(open(p, encoding="utf-8"))
            return " ".join(l["text"] for l in j.get("lines", []))
    return ""


def load_pages(batch: Path) -> dict[str, list[dict]]:
    """folder code -> photos in shooting order, with id, original path, rotation and OCR text."""
    want = {v: k for k, v in FOLDERS.items()}
    want["Book Collections/Thesis/PROGRAMS/BSIT"] = "EN"
    pages: dict[str, list[dict]] = defaultdict(list)
    seen: set[tuple[str, str]] = set()
    for r in csv.DictReader(open(batch / "manifest.csv", encoding="utf-8-sig")):
        folder, name = r["rel"].rsplit("/", 1)
        code = want.get(folder)
        if not code or r["duplicate_of"]:
            continue
        key = re.search(r"\d{8}_\d{6}(?:_\d+)?", name) or re.search(r"IMG_\d{4}", name)
        key = key.group(0) if key else name
        if (code, key) in seen:
            continue
        seen.add((code, key))
        rot = int(r["rotation"] or 0)
        text = page_text(batch, r["id"], rot)
        pages[code].append({"name": key, "id": r["id"], "rel": r["rel"], "rotation": rot,
                            "sharpness": float(r["sharpness"] or 0), "text": text,
                            "norm": re.sub(r"[^a-z0-9]+", " ", text.lower())})
    for code in pages:
        pages[code].sort(key=lambda p: p["name"])
    return pages


def assign(pages: dict[str, list[dict]]) -> None:
    """p['thesis'] = index into THESES. Pages the OCR could not tie to a thesis (gold-foil covers,
    glossy plan covers, blank sheets) go to the thesis around them: the next one when a front page
    of it follows (a cover is shot before the title page), else the previous one."""
    td.label_pages(pages)
    for ps in pages.values():
        for i, p in enumerate(ps):
            p["own"] = p["thesis"] is not None
        for i, p in enumerate(ps):
            if p["own"]:
                continue
            prev = next((q for q in reversed(ps[:i]) if q["own"]), None)
            nxt_i = next((j for j in range(i + 1, len(ps)) if ps[j]["own"]), None)
            nxt = ps[nxt_i] if nxt_i is not None else None
            if nxt and (prev is None or prev["thesis"] == nxt["thesis"] or td.is_front(nxt)):
                p["thesis"] = nxt["thesis"]
            elif prev:
                p["thesis"] = prev["thesis"]


def open_upright(p: dict, extra_rotation: int = 0, draft: int | None = None):
    from PIL import Image, ImageOps
    import pillow_heif
    pillow_heif.register_heif_opener()
    im = Image.open(SOURCE_ROOT / p["rel"])
    if draft:
        im.draft("RGB", (draft, draft))
    im = ImageOps.exif_transpose(im).convert("RGB")
    rot = (p["rotation"] + extra_rotation) % 360
    return im.rotate(-rot, expand=True) if rot else im      # phase1 rotations are clockwise


def _thumb(job: tuple[dict, str]) -> None:
    p, dest = job
    if not Path(dest).exists():
        im = open_upright(p, draft=800)
        im.thumbnail((420, 420))
        im.save(dest, "JPEG", quality=80)


def cover_score(thumbs: Path, p: dict) -> tuple[float, float]:
    """(share of white paper, mean brightness) in the middle half of the photo. Pages and spine-sticker
    shots on the white table are mostly paper / bright; maroon, mauve and black covers are neither."""
    from PIL import Image
    im = Image.open(thumbs / f"{p['id']}.jpg").convert("HSV")
    w, h = im.size
    px = list(im.crop((w // 4, h // 4, 3 * w // 4, 3 * h // 4)).get_flattened_data())
    paper = sum(1 for _, s, v in px if v > 150 and s < 45) / max(1, len(px))
    return paper, sum(v for _, _, v in px) / max(1, len(px))


def is_cover(p: dict) -> bool:
    return p["paper"] < COVER_MAX_PAPER and p["brightness"] < COVER_MAX_BRIGHTNESS


def score_pages(batch: Path, pages: dict[str, list[dict]]) -> None:
    from concurrent.futures import ProcessPoolExecutor
    thumbs = batch / "thesis" / "images" / "thumbs"
    thumbs.mkdir(parents=True, exist_ok=True)
    allp = [p for ps in pages.values() for p in ps]
    with ProcessPoolExecutor(6) as ex:
        list(ex.map(_thumb, [(p, str(thumbs / f"{p['id']}.jpg")) for p in allp], chunksize=8))
    for p in allp:
        p["paper"], p["brightness"] = cover_score(thumbs, p)


def cover_owner(p: dict, folder: str) -> int | None:
    """The thesis a cover photo names: title words + author surnames read off the cover (gold foil reads
    badly, so 2 points are enough), and clearly more than any other thesis shot in the same folder.
    Covers are NOT given to a neighbouring thesis: the shelves also hold theses whose covers alone were
    photographed, and a wrong cover is worse than a title page."""
    words = set(p["norm"].split())

    def score(t: dict) -> int:
        tw = {w for w in re.sub(r"[^a-z0-9]+", " ", t["title"].lower()).split() if len(w) > 3 and w not in td.GENERIC}
        sn = {s for s in td.surnames(t["authors"]) if len(s) > 3}
        return len(tw & words) + 2 * sum(s in p["norm"] for s in sn)

    ranked = sorted(((score(t), n) for n, t in enumerate(THESES) if folder in t["folders"]), reverse=True)
    if ranked and ranked[0][0] >= 2 and (len(ranked) == 1 or ranked[0][0] > ranked[1][0]):
        return ranked[0][1]
    return None


def role(p: dict, prev_role: str | None) -> str:
    t = p["text"]
    head = t[:160]
    if TOC_HEAD.search(head):
        return "contents"
    if prev_role == "contents" and not NOT_CONTENTS.search(head) and len(re.findall(r"\s\d{1,3}(?=\s|$)", t)) >= 6:
        return "contents"         # 2nd page of the contents / of a list of tables
    if NOT_CONTENTS.search(head):
        return "other"
    if re.search(r"copyright", t, re.I) and not TITLE_PAGE.search(t):
        return "copyright"
    if TITLE_PAGE.search(t):
        return "title page"
    if not p["own"] or len(t) < 350:
        return "cover?"           # little or no readable text: a hard cover, or a blank / photo page
    return "other"


def sets_of(n: int, pages: dict[str, list[dict]]) -> list[list[dict]]:
    """The thesis's photos split into physical sets (a new set starts at a front page after inner pages
    or after another thesis's photos)."""
    out: list[list[dict]] = []
    for code in THESES[n]["folders"]:
        prev = None
        for p in pages.get(code, []):
            if p["thesis"] != n:
                prev = None
                continue
            front = is_cover(p) or p["role"] in ("title page", "copyright")
            if prev is None or (front and prev == "inner"):
                out.append([])
            out[-1].append(p)
            prev = "front" if front else "inner"
    return out


def pick(n: int, pages) -> dict:
    sets = sets_of(n, pages)
    allp = [p for s in sets for p in s]
    covers = [p for c in THESES[n]["folders"] for p in pages.get(c, []) if p.get("cover_of") == n]
    titles = [p for p in allp if p["role"] == "title page" and not is_cover(p)]
    best_set = max(sets, key=lambda s: (sum(p["role"] == "contents" for p in s),
                                        sum(p["sharpness"] for p in s if p["role"] == "contents")), default=[])
    contents = [p for p in best_set if p["role"] == "contents"]
    # page order: the contents page itself first, then its continuation and the lists, as shot
    contents.sort(key=lambda p: (0 if re.search(r"table of contents", p["text"][:160], re.I) else 1, p["name"]))
    # the least paper / table / glare in frame, then the sharper photo
    cover = min(covers, key=lambda p: (round(p["paper"], 1), -p["sharpness"]), default=None)
    kind = "cover" if cover else ("title page" if titles else "")
    if not cover and titles:
        cover = max(titles, key=lambda p: p["sharpness"])
    return {"cover": cover, "cover_kind": kind, "contents": contents[:CONTENTS_LIMIT],
            "contents_found": len(contents), "sets": len(sets)}


def main() -> int:
    ap = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    ap.add_argument("--batch", type=Path, required=True)
    ap.add_argument("--mysql", default="C:/xampp/mysql/bin/mysql.exe")
    ap.add_argument("--convert", action="store_true", help="write the upright JPEGs and import/titles.csv")
    ap.add_argument("--check-page", action="store_true", help="write cover_check.html (every chosen cover)")
    args = ap.parse_args()
    out = args.batch / "thesis" / "images"
    out.mkdir(parents=True, exist_ok=True)

    pages = load_pages(args.batch)
    score_pages(args.batch, pages)
    assign(pages)
    for code, ps in pages.items():
        for p in ps:
            p["cover_of"] = cover_owner(p, code) if is_cover(p) and p["name"] not in NOT_OURS else None
    for ps in pages.values():
        prev = None
        for p in ps:
            p["role"] = role(p, prev if p.get("thesis") == ps[max(0, ps.index(p) - 1)].get("thesis") else None)
            prev = p["role"]

    dry = list(csv.DictReader(open(args.batch / "thesis" / "theses_dryrun.csv", encoding="utf-8-sig")))
    report = sorted((args.batch / "thesis" / "import").glob("report-*.csv"))[-1]
    created = {r["title_key"]: r["book_id"] for r in csv.DictReader(open(report, encoding="utf-8-sig"))}
    ids = {}
    for r in dry:
        n = int(r["n"])
        ids[n] = r["action"].split("#")[1] if r["action"].startswith("matches") else created.get(f"TH{n:03d}", "")
    have = {int(r["id"]): r for r in dd.query(args.mysql,
            "SELECT b.id, b.title_cover_image_path cover, b.toc_image_path toc, "
            "(SELECT COUNT(*) FROM book_toc_images t WHERE t.book_id = b.id) toc_more FROM books b WHERE b.id IN ("
            + ",".join(v for v in ids.values() if v) + ")")}

    rows = []
    for n0, t in enumerate(THESES):
        n = n0 + 1
        pk = pick(n0, pages)
        ov = OVERRIDES.get(n, {})
        mine = [p for c in t["folders"] for p in pages.get(c, [])]

        def photo(end: str) -> dict:
            hit = [p for p in mine if p["name"].endswith(end)]
            if len(hit) != 1:
                raise SystemExit(f"OVERRIDES {n}: photo '{end}' matches {len(hit)} photos")
            return hit[0]

        if "cover" in ov:
            pk["cover"] = photo(ov["cover"]) if ov["cover"] else None
            pk["cover_kind"] = ov.get("cover_kind", "cover") if ov["cover"] else ""
        if "contents" in ov:
            pk["contents"] = [photo(k) for k in ov["contents"]]
        pk["cover_rotation"] = ov.get("cover_rotation", 0)
        bid = int(ids[n]) if ids.get(n) else None
        h = have.get(bid, {})
        has_cover = bool(h.get("cover"))
        has_toc = bool(h.get("toc")) or int(h.get("toc_more") or 0) > 0
        rows.append({
            "n": n, "book_id": bid or "", "program": t["program"], "title": t["title"],
            "cover_kind": "" if has_cover else pk["cover_kind"],
            "cover_photo": "" if has_cover or not pk["cover"] else pk["cover"]["rel"],
            "contents_pages": 0 if has_toc else len(pk["contents"]),
            "contents_photos": "" if has_toc else " ".join(p["rel"].rsplit("/", 1)[1] for p in pk["contents"]),
            "contents_found": pk["contents_found"], "sets": pk["sets"],
            "keeps": "; ".join(x for x in ["existing cover" if has_cover else "",
                                            "existing contents" if has_toc else ""] if x),
            "_cover": None if has_cover else pk["cover"], "_contents": [] if has_toc else pk["contents"],
            "_cover_rotation": pk["cover_rotation"],
        })

    cols = ["n", "book_id", "program", "title", "cover_kind", "cover_photo", "contents_pages", "contents_photos",
            "contents_found", "sets", "keeps"]
    dd.write_csv(out / "thesis_images_dryrun.csv", rows, cols)
    dd.write_csv(out / "pages.csv", [{"folder": c, "photo": p["name"], "id": p["id"], "rotation": p["rotation"],
                                      "thesis": (p["thesis"] + 1) if p.get("thesis") is not None else "",
                                      "own": int(p["own"]), "role": p["role"], "sharpness": round(p["sharpness"]),
                                      "paper": round(p["paper"], 2), "brightness": round(p["brightness"]),
                                      "cover": int(is_cover(p)),
                                      "cover_of": "" if p["cover_of"] is None else p["cover_of"] + 1,
                                      "text": p["text"][:120]}
                                     for c, ps in pages.items() for p in ps],
                 ["folder", "photo", "id", "rotation", "thesis", "own", "role", "sharpness", "paper", "brightness",
                  "cover", "cover_of", "text"])

    by = defaultdict(lambda: defaultdict(int))
    for r in rows:
        b = by[r["program"]]
        b["theses"] += 1
        b["real cover"] += r["cover_kind"] == "cover"
        b["title-page cover"] += r["cover_kind"] == "title page"
        b["keeps its cover"] += "existing cover" in r["keeps"]
        b["with contents"] += r["contents_pages"] > 0
        b["contents pages"] += r["contents_pages"]
        b["nothing usable"] += (not r["cover_kind"] and not r["contents_pages"] and not r["keeps"])
    for prog, b in by.items():
        print(prog, dict(b))

    if args.check_page:
        write_check_page(out / "cover_check.html", rows)
    if args.convert:
        convert(args.batch, rows)
    return 0


GOLD_FOIL_BY_EYE = {18, 19, 21, 23, 28, 41, 42, 43, 58, 79}   # OVERRIDES covers read by eye
BSENT_BY_HAND = set(range(101, 113))                        # OVERRIDES plan mapping


def write_check_page(path: Path, rows: list[dict]) -> None:
    """One self-contained HTML page (thumbnails embedded) with every chosen cover, by program."""
    import base64
    import html
    import io
    from PIL import Image

    order = ["BSBA-FM", "BSED", "BSIT", "BSPSYCH", "BSENT"]
    cards = {p: [] for p in order}
    for r in rows:
        if not r["_cover"]:
            continue
        im = open_upright(r["_cover"], r["_cover_rotation"], draft=900)
        im.thumbnail((240, 320), Image.Resampling.LANCZOS)
        buf = io.BytesIO()
        im.save(buf, "JPEG", quality=78)
        src = "data:image/jpeg;base64," + base64.b64encode(buf.getvalue()).decode()
        n = r["n"]
        flag = ("gold-foil cover set by hand" if n in GOLD_FOIL_BY_EYE else
                "BSENT plan mapped by hand" + (" (turned)" if r["_cover_rotation"] else "") if n in BSENT_BY_HAND
                else "")
        kind = "title page" if r["cover_kind"] == "title page" else "cover"
        cards[r["program"]].append(
            f'<figure class="{"flag" if flag else ""}"><img src="{src}" alt="">'
            f'<figcaption><b>Book #{r["book_id"]}</b> · {html.escape(r["program"])} · thesis {n}'
            f'<br><span class="kind {kind.replace(" ", "-")}">{kind}</span>'
            f'{f"<span class=mark>{flag}</span>" if flag else ""}'
            f'<br>{html.escape(r["title"])}'
            f'<br><small>{html.escape(r["_cover"]["rel"].rsplit("/", 1)[1])}</small></figcaption></figure>')
    total = sum(len(v) for v in cards.values())
    sections = "".join(f'<h2>{p} <small>({len(cards[p])})</small></h2><div class="grid">{"".join(cards[p])}</div>'
                       for p in order)
    path.write_text(f"""<!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><title>Thesis cover check ({total})</title>
<style>
body{{font-family:Segoe UI,Arial,sans-serif;margin:16px;background:#f4f4f4;color:#222}}
h1{{font-size:20px;margin:0 0 4px}} h2{{margin:24px 0 8px;border-bottom:2px solid #800;padding-bottom:4px}}
.grid{{display:grid;grid-template-columns:repeat(auto-fill,minmax(200px,1fr));gap:12px}}
figure{{margin:0;background:#fff;border:1px solid #ccc;padding:6px;border-radius:4px}}
figure.flag{{border:3px solid #e08a00;background:#fff8ec}}
img{{width:100%;height:250px;object-fit:contain;background:#ddd}}
figcaption{{font-size:12px;line-height:1.35;margin-top:4px}}
.kind{{display:inline-block;padding:0 5px;border-radius:3px;font-size:11px;color:#fff;background:#555}}
.kind.title-page{{background:#1565c0}} .mark{{display:inline-block;margin-left:4px;padding:0 5px;border-radius:3px;
font-size:11px;background:#e08a00;color:#fff}} small{{color:#666}}
</style></head><body>
<h1>Thesis cover check: {total} covers</h1>
<p>Orange frame = picked by hand: the 10 gold-foil covers the OCR could not read, and the 12 BSENT plans.
Blue tag = no bound cover photographed, the title page is used. Book #18 keeps its existing cover and is
not shown; #31 and #44 have no cover photo. Reply with any mismatch by book #.</p>
{sections}
</body></html>
""", encoding="utf-8")
    print(f"check page: {path} ({total} covers)")


def convert(batch: Path, rows: list[dict]) -> None:
    from PIL import Image
    img_dir = batch / "images"
    img_dir.mkdir(exist_ok=True)

    def upright(p: dict, extra: int = 0) -> str:
        dest = img_dir / f"{p['id']}_upright{'_r' + str(extra) if extra else ''}.jpg"
        if not dest.exists():
            im = open_upright(p, extra)
            im.thumbnail((2000, 2000), Image.Resampling.LANCZOS)   # the importer stores 1400 px, quality 82
            im.save(dest, "JPEG", quality=90)
        return f"images/{dest.name}"

    titles = []
    for r in rows:
        if not r["book_id"] or (not r["_cover"] and not r["_contents"]):
            continue
        titles.append({"key": f"TH{r['n']:03d}", "existing_book_id": r["book_id"], "title": r["title"],
                       "cover_file": upright(r["_cover"], r["_cover_rotation"]) if r["_cover"] else "",
                       "contents_files": " ".join(upright(p) for p in r["_contents"])})
    imp = batch / "thesis" / "images" / "import"
    imp.mkdir(parents=True, exist_ok=True)
    dd.write_csv(imp / "titles.csv", titles, ["key", "existing_book_id", "title", "cover_file", "contents_files"])
    print(f"converted; {len(titles)} rows in {imp / 'titles.csv'}")


if __name__ == "__main__":
    sys.exit(main())
