#!/usr/bin/env python3
"""
Phase 2 preparation (READ-ONLY - nothing is written to the database).

  venv\\Scripts\\python tools\\photo_import\\prepare_import.py
  venv\\Scripts\\python tools\\photo_import\\prepare_import.py --out storage/app/photo-import/batch-3-23-3036 ^
      --groups book_groups_3_23_3036 --no-lists        (a later batch: its own folder and transcription)

Merges
  review/lists_consolidated.csv + review/lists_needs_check.csv   (the 16 list pages, Phase 1b)
  tools/photo_import/book_groups.py                                (the book photo sequences, read by eye)
  manifest.csv                                                     (photo ids / types)
into import-ready files in <out>/import/:
  titles.csv        one row per title to create (list titles + books found only in the photos)
  copies.csv        one row per physical copy (-> book_copies)
  images.csv        photos attached to each title (cover / copyright / contents / back)
  needs_check.csv   everything a librarian should glance at before or after the import
  summary.txt

List decisions applied (approved 2026-12-03, all defaults): corrected title spellings, call numbers
and accession numbers kept as printed, copies without an accession number imported with a null
accession, missing authors -> "Unknown Author", each World Book volume its own title, Social
Research = 2 copies.
"""
from __future__ import annotations

import argparse
import csv
import importlib
import re
import sys
from collections import Counter, defaultdict
from pathlib import Path

HERE = Path(__file__).resolve().parent
sys.path.insert(0, str(HERE))

APP_ROOT = HERE.parent.parent
# Set by main() from --out / --groups (defaults: the 02-12-2026 batch).
OUT = APP_ROOT / "storage" / "app" / "photo-import"
DEST = OUT / "import"
FOLDERS: dict = {}
GROUPS: list = []
SKIPPED: dict = {}

REX = "Rex Book Store, Inc."
WILEY = "John Wiley & Sons"
# Publisher named in the list's author column (decision 6): use it as the publisher, author stays unknown.
LIST_PUBLISHER = {162: "Larsen & Keller", 168: "Wiley Blackwell", 174: "Jossey-Bass", 181: "Larsen & Keller",
                  203: "Wiley Blackwell", 208: "Wiley Blackwell", 245: "Wiley Blackwell"}
FOR_DUMMIES = {6, 8, 9, 10, 11, 12}


def isbn_ok(isbn: str) -> bool:
    d = re.sub(r"[^0-9X]", "", (isbn or "").upper())
    if len(d) == 13 and d.isdigit():
        return sum(int(c) * (1 if i % 2 == 0 else 3) for i, c in enumerate(d)) % 10 == 0
    if len(d) == 10:
        total = sum((10 - i) * (10 if c == "X" else int(c)) for i, c in enumerate(d))
        return total % 11 == 0
    return False


def clean_publisher(p: str) -> str:
    """Open Library publisher -> the form a catalogue shows ('Wiley & Sons, Limited, John' -> 'John Wiley & Sons')."""
    p = (p or "").strip().strip("[]").strip()
    if not p or p.lower().rstrip(".]") in ("s.n", "n/a", "unknown", "[s.n"):
        return ""
    p = re.sub(r"^Wiley & Sons,.*John$", "John Wiley & Sons", p)
    p = re.sub(r"^de Gruyter GmbH, Walter$", "Walter de Gruyter", p)
    p = re.sub(r",?\s+(Limited|Incorporated|Inc\.?|Ltd\.?|Pvt\.?,? Limited|Plc)\.?$", "", p)
    p = re.sub(r",\s*$", "", p)
    if p.isupper() and len(p) > 5:
        p = p.title().replace("Mc Graw", "McGraw")
    return p


def norm(t: str) -> str:
    return re.sub(r"[^a-z0-9]", "", (t or "").lower())


def photo_role(ptype: str) -> str:
    return {"title_or_cover": "cover", "copyright_page": "copyright", "toc": "contents",
            "back_sticker": "back", "text_page": "page", "no_text": "page"}.get(ptype, "page")


def resolve_photos(manifest_by_batch, group):
    """Turn a group's (first, last) range or explicit list into manifest rows, in shooting order."""
    batch = FOLDERS[group["folder"]]
    rows = manifest_by_batch[batch]

    def find(frag, in_rows):
        hits = [r for r in in_rows if frag in Path(r["rel"]).stem]
        if len(hits) != 1:
            raise SystemExit(f"photo fragment {frag!r} in {batch}: {len(hits)} matches")
        return hits[0]

    def sort_key(row):
        # IMG_0180 -> "IMG_0180"; IMG_20261202_135519_922 -> "135519" (time of day), so ranges compare by name
        # ("Copy of IMG_..." and "_storage_emulated_0_DCIM_Camera_IMG_..." carry the same stamp)
        stem = Path(row["rel"]).stem
        m = re.search(r"IMG_\d{8}_(\d{6})", stem)
        if m:
            return m.group(1)
        m = re.search(r"IMG_\d{4}", stem)
        return m.group(0) if m else stem[:8]

    spec = group["photos"]
    if isinstance(spec, tuple):
        a, b = spec[0][:8], spec[1][:8]
        picked = [r for r in rows if a <= sort_key(r) <= b]
        if not picked:
            raise SystemExit(f"no photos in range {spec} of {batch}")
        return picked
    out = []
    for frag in spec:
        if ":" in frag:
            code, frag = frag.split(":", 1)
            out.append(find(frag, manifest_by_batch[FOLDERS[code]]))
        else:
            out.append(find(frag, rows))
    return out


def main() -> int:
    global OUT, DEST, FOLDERS, GROUPS, SKIPPED
    ap = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    ap.add_argument("--out", type=Path, default=OUT, help="phase1 output folder of the batch (manifest.csv, images/)")
    ap.add_argument("--groups", default="book_groups", help="transcription module in tools/photo_import")
    ap.add_argument("--no-lists", action="store_true", help="the batch has no printed acquisition lists")
    args = ap.parse_args()
    OUT, DEST = args.out.resolve(), args.out.resolve() / "import"
    mod = importlib.import_module(args.groups)
    FOLDERS, GROUPS, SKIPPED = mod.FOLDERS, mod.GROUPS, mod.SKIPPED

    manifest = list(csv.DictReader(open(OUT / "manifest.csv", encoding="utf-8-sig")))
    by_batch = defaultdict(list)
    for r in manifest:
        if r["tree"] == "books" and r["status"] == "read":
            by_batch[r["batch"]].append(r)
    for rows in by_batch.values():
        rows.sort(key=lambda r: Path(r["rel"]).name)

    lists, list_checks = [], defaultdict(list)
    if not args.no_lists:
        lists = list(csv.DictReader(open(OUT / "review" / "lists_consolidated.csv", encoding="utf-8-sig")))
        for r in csv.DictReader(open(OUT / "review" / "lists_needs_check.csv", encoding="utf-8-sig")):
            list_checks[int(r["#"])].append(r["check"])

    titles: dict[str, dict] = {}
    copies: list[dict] = []
    images: list[dict] = []
    checks: list[dict] = []
    acc_seen: dict[str, str] = {}

    def check(key, title, issue):
        checks.append({"title_key": key, "title": title, "issue": issue})

    # ---- 1. the 261 list titles
    for b in lists:
        n = int(b["#"])
        key = f"L{n:03d}"
        lst = b["list"]
        author = b["author"].strip() or "Unknown Author"
        t = dict(key=key, source="list", list_no=n, list=lst, title=b["title"], author=author, publisher="",
                 publisher_source="", year=b["year"], edition="", isbn="", call_number=b["call_number"],
                 fil_author=0, ph_published=0, ph_subject=0, confidence="list", photos=0, verified_copies=0,
                 notes=[])
        if lst == "B":
            t.update(fil_author=1, ph_published=1)
        if n in LIST_PUBLISHER:
            t.update(publisher=LIST_PUBLISHER[n], publisher_source="list (author column)")
        elif "World Book" in b["author"]:
            t.update(publisher="World Book, Inc.", publisher_source="list")
        elif n in FOR_DUMMIES:
            t.update(publisher=WILEY, publisher_source="inferred: For Dummies series")
        titles[key] = t
        accs = [a for a in b["accession_numbers"].split(" | ") if a]
        for a in accs:
            copies.append(dict(title_key=key, accession_number=a, source="list", photo_verified=0, photos=""))
            acc_seen[a] = key
        for _ in range(int(b["copies_without_accession"] or 0)):
            copies.append(dict(title_key=key, accession_number="", source="list (no accession printed)",
                               photo_verified=0, photos=""))
        for c in list_checks.get(n, []):
            check(key, b["title"], c)

    # ---- 2. the photo groups
    used = {}
    photo_only: dict[str, str] = {}
    for g in GROUPS:
        rows = resolve_photos(by_batch, g)
        for r in rows:
            if r["id"] in used:
                raise SystemExit(f"photo {r['rel']} is in two groups")
            used[r["id"]] = g
        ids = [r["id"] for r in rows]
        if g["list"] is not None:
            key = f"L{g['list']:03d}"
            t = titles[key]
        else:
            nk = norm(g["title"])
            key = photo_only.get(nk)
            if key is None:
                key = f"P{len(photo_only) + 1:03d}"
                photo_only[nk] = key
                fa, pp, ps = g.get("ph", (0, 0, 0))
                titles[key] = dict(key=key, source="photos", list_no="", list="", title=g["title"], author=g["author"],
                                   publisher=g.get("publisher", ""), publisher_source="copyright page / cover" if g.get("publisher") else "",
                                   year=g.get("year", ""), edition=g.get("edition", ""), isbn=g.get("isbn", ""),
                                   call_number=g.get("call", ""), fil_author=int(fa), ph_published=int(pp),
                                   ph_subject=int(ps), confidence=g.get("conf", ""), photos=0, verified_copies=0, notes=[])
            t = titles[key]
        # fill gaps on list titles from what the photos show
        if g["list"] is not None:
            if g.get("publisher") and not t["publisher"]:
                t.update(publisher=g["publisher"], publisher_source="copyright page / cover")
            elif g.get("publisher") and t["publisher_source"].startswith("inferred"):
                t.update(publisher=g["publisher"], publisher_source="copyright page / cover")
            for f_src, f_dst in (("isbn", "isbn"), ("edition", "edition")):
                if g.get(f_src) and not t[f_dst]:
                    t[f_dst] = g[f_src]
            if g.get("year") and str(g["year"]) != str(t["year"]):
                check(key, t["title"], f"list year {t['year']} but the copyright page says {g['year']}")
        if g.get("note"):
            t["notes"].append(g["note"])
        t["photos"] += len(rows)
        t.setdefault("groups", []).append(rows)
        for r in rows:
            images.append(dict(title_key=key, photo_id=r["id"], role=photo_role(r["type"]), type=r["type"],
                               rel=r["rel"], accession_on_photo=g.get("acc") or ""))
        # copies
        acc = g.get("acc")
        if acc:
            if g["list"] is not None:
                match = next((c for c in copies if c["title_key"] == key and c["accession_number"] == acc), None)
                if match:
                    match["photo_verified"] = 1
                    match["photos"] = " ".join(ids)
                    t["verified_copies"] += 1
                else:
                    copies.append(dict(title_key=key, accession_number=acc, source=f"photo ({g.get('acc_src', '')})",
                                       photo_verified=1, photos=" ".join(ids)))
                    check(key, t["title"], f"copy {acc} found in the photos but not on the list - added as an extra copy")
            else:
                if acc in acc_seen:
                    check(key, t["title"], f"accession {acc} is also used by {acc_seen[acc]}")
                copies.append(dict(title_key=key, accession_number=acc, source=f"photo ({g.get('acc_src', '')})",
                                   photo_verified=1, photos=" ".join(ids)))
                t["verified_copies"] += 1
            acc_seen[acc] = key
            if re.fullmatch(r"0\d{5}", acc):
                check(key, t["title"], f"stamp {acc} shows no year prefix (24-/23-/22-) - imported exactly as stamped")
        elif g["list"] is None:
            copies.append(dict(title_key=key, accession_number="", source="photo (accession not visible)",
                               photo_verified=1, photos=" ".join(ids)))
        if g["list"] is None and g.get("conf") in ("low", "medium"):
            check(key, t["title"], f"[{g['conf']}] " + (g.get("note") or "read from photos"))

    # ---- 3. per-title finishing: publisher fallback, ISBN check, collection, images, shelf
    lookup = {}
    if (DEST / "publisher_lookup.csv").exists():
        lookup = {r["key"]: r for r in csv.DictReader(open(DEST / "publisher_lookup.csv", encoding="utf-8-sig"))}

    def image_file(r):
        suffix = "" if r["rotation"] in ("", "0") else f"_r{r['rotation']}"
        for name in (f"{r['id']}{suffix}.jpg", f"{r['id']}.jpg"):
            if (OUT / "images" / name).exists():
                return f"images/{name}"
        return ""

    for t in titles.values():
        if t["source"] == "list" and t["list"] == "B" and not t["publisher"]:
            t.update(publisher=REX, publisher_source="inferred: same Rex Book Store acquisition (24-PB-050)")
        lk = lookup.get(t["key"])
        pub = clean_publisher(lk["publisher"]) if lk else ""
        if lk and lk["match"].startswith("fair") and "differs" in lk["match"]:
            pub = ""  # weak title match on another edition: not good enough
        if not t["publisher"] and pub:
            t.update(publisher=pub,
                     publisher_source=f"looked up online (Open Library, {lk['match']}) - verify")
            check(t["key"], t["title"], f"publisher '{pub}' looked up on Open Library ({lk['match']}; "
                                        f"matched '{lk['ol_title'][:60]}' by {lk['ol_author'][:40]}) - verify against the book")
        groups = t.get("groups", [])
        cover = next((r for rows in groups for r in rows if r["type"] == "title_or_cover"), None)
        best = max(groups, key=lambda rows: sum(1 for r in rows if r["type"] == "toc"), default=[])
        contents = [r for r in best if r["type"] == "toc"][:8]
        t["cover_file"] = image_file(cover) if cover else ""
        t["contents_files"] = " ".join(f for f in (image_file(r) for r in contents) if f)
        shelves = Counter((r["category"], r["shelf"]) for rows in groups for r in rows if r.get("shelf"))
        if shelves:
            (cat, shelf), _ = shelves.most_common(1)[0]
            t["shelf_location"] = f"New Acquisitions, {shelf}" if cat == "new_acquisitions" else shelf
        else:
            t["shelf_location"] = ""
        if t["isbn"] and not isbn_ok(t["isbn"]):
            check(t["key"], t["title"], f"ISBN {t['isbn']} fails its check digit - re-read from the book")
        t["collection"] = "Filipiniana" if (t["fil_author"] or t["ph_published"] or t["ph_subject"]) else "Circulation"
        if t["title"].startswith("["):
            t["notes"].append("title supplied by the cataloguer (in brackets) - confirm against the title page")
        if not t["publisher"]:
            t["publisher_source"] = "not found in photos"
        for role in ("cover", "contents"):
            pick = next((i["photo_id"] for i in images if i["title_key"] == t["key"] and i["role"] == role), "")
            t[f"{role}_photo"] = pick

    # ---- 4. photos nobody claimed
    claimed_or_skipped = set(used)
    skipped_ids = set()
    for k in SKIPPED:
        code, frag = k.split(":", 1)
        for r in by_batch[FOLDERS[code]]:
            if frag in Path(r["rel"]).stem:
                skipped_ids.add(r["id"])
    unassigned = [r for b, rows in by_batch.items() if b in FOLDERS.values() for r in rows
                  if r["id"] not in claimed_or_skipped and r["id"] not in skipped_ids]

    # ---- write
    DEST.mkdir(exist_ok=True)
    tcols = ["key", "source", "list_no", "list", "title", "author", "publisher", "publisher_source", "year", "edition",
             "isbn", "call_number", "collection", "fil_author", "ph_published", "ph_subject", "copies",
             "copies_with_accession", "copies_photo_verified", "photos", "cover_photo", "contents_photo", "confidence",
             "shelf_location", "cover_file", "contents_files", "review", "notes"]
    review = defaultdict(list)
    for c in checks:
        review[c["title_key"]].append(c["issue"])
    for t in titles.values():
        t["review"] = " || ".join(dict.fromkeys(review[t["key"]]))
    per_title = Counter(c["title_key"] for c in copies)
    with_acc = Counter(c["title_key"] for c in copies if c["accession_number"])
    verified = Counter(c["title_key"] for c in copies if c["photo_verified"])
    order = sorted(titles.values(), key=lambda t: (t["source"] != "list", t["key"]))
    with open(DEST / "titles.csv", "w", newline="", encoding="utf-8-sig") as fh:
        w = csv.DictWriter(fh, fieldnames=tcols, extrasaction="ignore")
        w.writeheader()
        for t in order:
            w.writerow({**t, "copies": per_title[t["key"]], "copies_with_accession": with_acc[t["key"]],
                        "copies_photo_verified": verified[t["key"]], "notes": " || ".join(dict.fromkeys(t["notes"]))})
    with open(DEST / "copies.csv", "w", newline="", encoding="utf-8-sig") as fh:
        w = csv.DictWriter(fh, fieldnames=["title_key", "copy_number", "accession_number", "source", "photo_verified", "photos"])
        w.writeheader()
        seq = Counter()
        for c in sorted(copies, key=lambda c: (c["title_key"], c["accession_number"] == "", c["accession_number"])):
            seq[c["title_key"]] += 1
            w.writerow({**c, "copy_number": seq[c["title_key"]]})
    with open(DEST / "images.csv", "w", newline="", encoding="utf-8-sig") as fh:
        w = csv.DictWriter(fh, fieldnames=["title_key", "photo_id", "role", "type", "accession_on_photo", "rel"])
        w.writeheader()
        w.writerows(images)
    with open(DEST / "needs_check.csv", "w", newline="", encoding="utf-8-sig") as fh:
        w = csv.DictWriter(fh, fieldnames=["title_key", "title", "issue"])
        w.writeheader()
        w.writerows(sorted(checks, key=lambda c: c["title_key"]))

    lt = [t for t in titles.values() if t["source"] == "list"]
    pt = [t for t in titles.values() if t["source"] == "photos"]
    pub_src = Counter(t["publisher_source"].split(":")[0] for t in titles.values())
    coll = Counter((t["source"], t["collection"]) for t in titles.values())
    lines = [
        "Photo import, Phase 2 preparation (no database writes)",
        f"Titles to create: {len(titles)}  (from the lists: {len(lt)}, found only in the photos: {len(pt)})",
        f"Physical copies:  {len(copies)}  (with accession: {sum(with_acc.values())}, without: {len(copies) - sum(with_acc.values())},"
        f" confirmed by a photo: {sum(verified.values())})",
        f"  list titles: {sum(per_title[t['key']] for t in lt)} copies; photo-only titles: {sum(per_title[t['key']] for t in pt)} copies",
        f"List titles with photos: {sum(1 for t in lt if t['photos'])}",
        "Publisher source: " + ", ".join(f"{k or '-'}={v}" for k, v in pub_src.most_common()),
        "Collection proposal: " + ", ".join(f"{s}/{c}={v}" for (s, c), v in sorted(coll.items())),
        f"Photos assigned to a title: {len(used)}; skipped on purpose: {len(skipped_ids)}; unassigned: {len(unassigned)}",
        f"Items in needs_check.csv: {len(checks)}",
    ]
    if unassigned:
        lines.append("Unassigned photos: " + ", ".join(r["rel"].split("/")[-1] for r in unassigned))
    (DEST / "summary.txt").write_text("\n".join(lines) + "\n", encoding="utf-8")
    print("\n".join(lines))
    return 0


if __name__ == "__main__":
    sys.exit(main())
