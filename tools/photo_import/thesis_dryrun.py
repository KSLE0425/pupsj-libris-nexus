"""Dry run for the photographed theses (batch 4): read-only against library_db.

  venv\\Scripts\\python -I tools\\photo_import\\thesis_dryrun.py --batch storage/app/photo-import/batch-4-12

Reads the transcription in thesis_groups_4_12.py, the batch manifest and the saved OCR, and the live
catalog (SELECT only, through dedupe_batch.load_catalog). Writes, under <batch>/thesis/:
  theses_dryrun.csv        one row per thesis: action (new / matches #id / hold), program, sets seen ...
  programs_dryrun.csv      the program rows the import would create (code, name)
  ri_fill_suggestions.csv  what the photos could fill in on the matched R&I records (not applied)
  thesis_dryrun_summary.txt
Nothing is written to the database.

With --write-import (after the dry run was approved) it also writes the files the import runs from:
  import/titles.csv, import/copies.csv  the new theses for `php artisan import:photo-catalog
                                        --dir=<batch>/thesis/import`: Research and Innovation, 3 copies
                                        each without accession numbers, research_type + program code
  programs.sql                          the program rows (only codes not yet in `programs`)
  ri_fill.sql                           fills on the matched R&I records, each guarded so it only
                                        writes a field that is empty (author: also "Unknown Author")
With --append-review <import report.csv> it adds the theses to check to <batch>/librarian_review.csv.
"""
from __future__ import annotations

import argparse
import csv
import json
import re
import sys
from collections import Counter, defaultdict
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parent))
import dedupe_batch as dd  # noqa: E402
from thesis_groups_4_12 import FOLDERS, PROGRAMS, SETS_BY_EYE, THESES  # noqa: E402

MATCH_MIN = 0.85


def norm_call(c: str) -> str:
    """'2324-BSIT-(SJ)-B3' / '2324 BSIT (SJ) B3 c.2' -> '2324BSITSJB3'."""
    c = re.sub(r"\s+c\.\s*\d+$", "", (c or "").strip(), flags=re.I)
    return re.sub(r"[^A-Z0-9]", "", c.upper())


def surnames(authors: str) -> list[str]:
    return [a.split(",")[0].strip().lower() for a in authors.split(";") if a.strip()]


def load_pages(batch: Path) -> dict[str, list[dict]]:
    """folder code -> pages in shooting order: {name, kind, text}."""
    want = {v: k for k, v in FOLDERS.items()}
    want["Book Collections/Thesis/PROGRAMS/BSIT"] = "EN"   # the BSIT folder holds the BSENT business plans too
    pages: dict[str, list[dict]] = defaultdict(list)
    seen: set[tuple[str, str]] = set()
    for r in csv.DictReader(open(batch / "manifest.csv", encoding="utf-8-sig")):
        folder, name = r["rel"].rsplit("/", 1)
        code = want.get(folder)
        if not code:
            continue
        key = re.search(r"\d{8}_\d{6}(?:_\d+)?", name) or re.search(r"IMG_\d{4}", name)
        key = key.group(0) if key else name
        if (code, key) in seen:       # same photo in BSENT and BSIT
            continue
        seen.add((code, key))
        p = batch / "ocr" / f"{r['id']}.json"
        text = ""
        if p.exists():
            j = json.load(open(p, encoding="utf-8"))
            text = " ".join(l["text"] for l in j.get("lines", []))
        pages[code].append({"name": key, "text": text, "norm": re.sub(r"[^a-z0-9]+", " ", text.lower())})
    for code in pages:
        pages[code].sort(key=lambda p: p["name"])
    return pages


GENERIC = set("""the and for from with among into through their its study feasibility project business plan
polytechnic university philippines san juan city campus branch system management sales inventory web based
online students student level levels lived experiences analysis case basis program proposal development
evaluation grade learners school teachers pre service bachelor secondary education english major""".split())


def page_matches(t: dict, page: dict) -> bool:
    key = re.sub(r"[^a-z0-9]+", " ", t["title"].lower()).split()
    key = [w for w in key if len(w) > 3 and w not in GENERIC][:4]
    if len(key) >= 2 and all(re.search(rf"\b{w}\b", page["norm"]) for w in key):
        return True
    sn = [s for s in surnames(t["authors"]) if len(s) > 3][:3]
    return len(sn) >= 2 and sum(s in page["norm"] for s in sn) >= 2


FRONT = re.compile(r"presented to|partial fulfil|copyright|submitted by", re.I)


def is_front(p: dict) -> bool:
    """Title page, copyright page or hard cover."""
    if re.search(r"\babstract\b|table of contents|chapter|approval sheet|certif", p["text"], re.I):
        return False
    return bool(FRONT.search(p["text"])) or (len(p["text"]) < 600 and "bachelor" in p["norm"])


def label_pages(pages: dict[str, list[dict]]) -> None:
    """Give each page the number of the one thesis it belongs to (first match in transcription order)."""
    for code, ps in pages.items():
        cands = [n for n, t in enumerate(THESES) if code in t["folders"]]
        for p in ps:
            p["thesis"] = next((n for n in cands if page_matches(THESES[n], p)), None)


def sets_seen(n: int, pages: dict[str, list[dict]]) -> tuple[int, list[str]]:
    """Estimate of the physical copies photographed: a set starts at a front page of the thesis that
    follows one of its inner pages or another thesis's page; consecutive front pages are one set."""
    sets, photos = 0, []
    for code in THESES[n]["folders"]:
        prev = None           # 'front' / 'inner' / None = another thesis (or nothing yet)
        for p in pages.get(code, []):
            if p["thesis"] is None:
                continue
            if p["thesis"] != n:
                prev = None
                continue
            photos.append(p["name"])
            front = is_front(p)
            if prev is None or (front and prev == "inner"):
                sets += 1
            prev = "front" if front else "inner"
    return sets, photos


def main() -> int:
    ap = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    ap.add_argument("--batch", type=Path, required=True)
    ap.add_argument("--mysql", default="C:/xampp/mysql/bin/mysql.exe")
    ap.add_argument("--write-import", action="store_true", help="also write import/*.csv, programs.sql, ri_fill.sql")
    ap.add_argument("--append-review", type=Path, metavar="REPORT",
                    help="after the import: add the theses to check to <batch>/librarian_review.csv")
    args = ap.parse_args()
    out = args.batch / "thesis"
    if args.append_review:
        return append_review(args.batch, out, args.append_review)

    books, _acc, by_id = dd.load_catalog(args.mysql)
    ri = [b for b in books if b["_research"]]
    programs = dd.query(args.mysql, "SELECT id, code, name, deleted_at FROM programs")
    pages = load_pages(args.batch)
    label_pages(pages)

    rows, fills, seen_titles = [], [], {}
    for n, t in enumerate(THESES, 1):
        t["_t"], t["_m"] = dd.norm_title(t["title"]), dd.main_title(t["title"])
        t["_a"] = dd.author_tokens(t["authors"])
        t["_c"] = norm_call(t["call"])
        best, score, how, near = None, 0.0, "", []
        for b in books:
            s, exact = dd.title_match(t, b)
            if t["_c"] and t["_c"] == norm_call(b["loc_number"]):
                s, why = max(s, 0.99), f"call number {b['loc_number']}"
            elif s >= MATCH_MIN:
                why = "title" + (" (exact)" if exact else f" {s:.2f}")
                # A fuzzy title hit on a non-R&I book only counts when an author is shared too
                # (e.g. "Business with a Purpose: ... Hattrix" vs #486 by Melodena Stephens).
                if not b["_research"] and not exact and not (t["_a"] & dd.author_tokens(b["author"] or "")):
                    near.append(f"#{b['id']} ({b['title'][:50]}, {b['author']}) title {s:.2f}, no shared author")
                    continue
            else:
                continue
            if s > score:
                best, score, how = b, s, why
        sets, photos = sets_seen(n - 1, pages)
        if t["title"] in SETS_BY_EYE:      # bound covers / REDMI photos: counted on the contact sheets
            sets = SETS_BY_EYE[t["title"]]
        dup_of = seen_titles.get(t["_t"])
        seen_titles.setdefault(t["_t"], n)
        if dup_of:
            action, note = "hold", f"same title as thesis {dup_of} in this list"
        elif best:
            action = f"matches #{best['id']}"
            note = f"{'R&I' if best['_research'] else 'NOT R&I'} record, by {how}; author on record: {best['author']}"
        elif t["conf"] != "high":
            action, note = "new (low confidence)", ""
        else:
            action, note = "new", ""
        if not best and near:
            note = (note + "; " if note else "") + "not a match: " + "; ".join(near)
        if best and t["call"] and norm_call(best["loc_number"]) and t["_c"] != norm_call(best["loc_number"]):
            note += f"; spine {t['call']} vs catalog {best['loc_number']}"
        rows.append({
            "n": n, "action": action, "program": t["program"], "research_type": t["type"], "year": t["year"],
            "title": t["title"], "authors": t["authors"], "adviser": t["adviser"], "spine_call_number": t["call"],
            "accession": "", "sets_seen": sets, "photos": len(photos), "first_photo": photos[0] if photos else "",
            "confidence": t["conf"], "match_note": note, "transcription_note": t["note"],
        })
        if best and best["_research"]:
            want = []
            if (best["author"] or "Unknown Author") == "Unknown Author":
                want.append(("author", t["authors"]))
            if not best["publication_year"] and t["year"]:
                want.append(("publication_year", t["year"]))
            want.append(("course_id", f"{t['program']} (programs table)"))
            want.append(("research_type", t["type"]))
            if t["call"] and not best["loc_number"]:
                want.append(("loc_number", t["call"]))
            for field, value in want:
                fills.append({"book_id": best["id"], "title_on_record": best["title"], "field": field,
                              "on_record": best.get(field) if field in best else "", "photos_show": value})

    cols = ["n", "action", "program", "research_type", "year", "title", "authors", "adviser", "spine_call_number",
            "accession", "sets_seen", "photos", "first_photo", "confidence", "match_note", "transcription_note"]
    dd.write_csv(out / "theses_dryrun.csv", rows, cols)
    have = {p["code"].upper() for p in programs}
    prow = [{"code": c, "name": nme, "already_in_programs": "yes" if c.upper() in have else "no",
             "theses": sum(1 for t in THESES if t["program"] == c)} for c, nme in PROGRAMS.items()]
    dd.write_csv(out / "programs_dryrun.csv", prow, ["code", "name", "already_in_programs", "theses"])
    dd.write_csv(out / "ri_fill_suggestions.csv", fills, ["book_id", "title_on_record", "field", "on_record", "photos_show"])

    matched_ri = {int(r["action"].split("#")[1]) for r in rows if r["action"].startswith("matches")}
    lines = [f"Theses transcribed: {len(rows)}",
             f"Actions: {dict(Counter(r['action'].split(' #')[0] for r in rows))}",
             f"Per program: {dict(Counter(r['program'] for r in rows))}",
             f"New per program: {dict(Counter(r['program'] for r in rows if r['action'].startswith('new')))}",
             f"Sets seen: {dict(sorted(Counter(r['sets_seen'] for r in rows).items()))}",
             f"R&I records in catalog: {len(ri)}; matched: {sorted(matched_ri)}",
             f"R&I records not photographed: {sorted(int(b['id']) for b in ri if int(b['id']) not in matched_ri)}",
             f"programs table rows now: {len(programs)}"]
    (out / "thesis_dryrun_summary.txt").write_text("\n".join(lines) + "\n", encoding="utf-8")
    print("\n".join(lines))
    if args.write_import:
        write_import(out, rows, fills, {p["code"].upper() for p in programs})
    return 0


COPIES = 3          # the librarian confirmed 3 physical copies of every thesis (Dec 2026)
TITLE_COLS = ["key", "title", "author", "publisher", "publisher_source", "year", "edition", "isbn", "call_number",
              "collection", "fil_author", "ph_published", "ph_subject", "shelf_location", "cover_file",
              "contents_files", "review", "research_type", "program", "new_acquisition"]
COPY_COLS = ["title_key", "copy_number", "accession_number", "call_number", "source", "photo_verified", "photos"]


def catalog_call(spine: str) -> str:
    """'2425 BSIT (SJ) C5' -> '2425-BSIT-(SJ)-C5', the form the existing BSIT R&I records use."""
    return "-".join(spine.split()) if spine else ""


def needs_review(r: dict) -> str:
    why = []
    if r["action"] == "new (low confidence)":
        why.append(r["transcription_note"] or "low-confidence transcription")
    if int(r["sets_seen"]) > COPIES:
        why.append(f"{r['sets_seen']} sets seen in the photos, {COPIES} copies recorded")
    return "; ".join(why)


def sql(v) -> str:
    return "'" + str(v).replace("\\", "\\\\").replace("'", "''") + "'"


def write_import(out: Path, rows: list[dict], fills: list[dict], have_codes: set[str]) -> None:
    titles, copies = [], []
    for r in rows:
        if not r["action"].startswith("new"):
            continue
        key = f"TH{int(r['n']):03d}"
        titles.append({
            "key": key, "title": r["title"], "author": r["authors"], "publisher": "", "publisher_source": "",
            "year": r["year"], "edition": "", "isbn": "", "call_number": catalog_call(r["spine_call_number"]),
            "collection": "Research and Innovation", "fil_author": "0", "ph_published": "0", "ph_subject": "0",
            "shelf_location": "", "cover_file": "", "contents_files": "", "review": needs_review(r),
            "research_type": r["research_type"], "program": r["program"],
            "new_acquisition": "0",     # like the existing R&I titles
        })
        for c in range(1, COPIES + 1):
            copies.append({"title_key": key, "copy_number": c, "accession_number": "", "call_number": "",
                           "source": f"thesis photos 4-12 (sets seen: {r['sets_seen']}; {COPIES} copies per librarian)",
                           "photo_verified": "", "photos": ""})
    imp = out / "import"
    imp.mkdir(parents=True, exist_ok=True)
    dd.write_csv(imp / "titles.csv", titles, TITLE_COLS)
    dd.write_csv(imp / "copies.csv", copies, COPY_COLS)

    p = ["START TRANSACTION;"]
    for code, name in PROGRAMS.items():
        if code.upper() not in have_codes:
            p.append(f"INSERT INTO programs (code, name, created_at, updated_at) SELECT {sql(code)}, {sql(name)}, NOW(), NOW() "
                     f"FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM programs WHERE code = {sql(code)});")
    p.append("COMMIT;")
    (out / "programs.sql").write_text("\n".join(p) + "\n", encoding="utf-8")

    guard = {"author": "(author IS NULL OR TRIM(author) IN ('', 'Unknown Author'))",
             "publication_year": "publication_year IS NULL",
             "course_id": "course_id IS NULL",
             "research_type": "(research_type IS NULL OR research_type = '')",
             "loc_number": "(loc_number IS NULL OR loc_number = '')"}
    f = ["START TRANSACTION;"]
    for x in fills:
        field, value = x["field"], x["photos_show"]
        if field == "course_id":
            code = value.split(" ")[0]
            value_sql = f"(SELECT id FROM programs WHERE code = {sql(code)} AND deleted_at IS NULL)"
        elif field == "loc_number":
            value_sql = sql(catalog_call(value))
        else:
            value_sql = sql(value)
        f.append(f"UPDATE books SET {field} = {value_sql}, updated_at = NOW() WHERE id = {int(x['book_id'])} "
                 f"AND deleted_at IS NULL AND {guard[field]};")
    f.append("COMMIT;")
    (out / "ri_fill.sql").write_text("\n".join(f) + "\n", encoding="utf-8")
    print(f"Import files: {len(titles)} titles, {len(copies)} copies; programs.sql; ri_fill.sql ({len(fills)} guarded updates)")


def append_review(batch: Path, out: Path, report: Path) -> int:
    """Adds the theses the librarian should check (after the import, so the book numbers are known)."""
    dry = {f"TH{int(r['n']):03d}": r for r in csv.DictReader(open(out / "theses_dryrun.csv", encoding="utf-8-sig"))}
    rep = list(csv.DictReader(open(report, encoding="utf-8-sig")))
    review = batch / "librarian_review.csv"
    existing = list(csv.DictReader(open(review, encoding="utf-8-sig")))
    cols = list(existing[0].keys())
    done = {(e["book #"], e["what to check"]) for e in existing}
    add = []
    for r in dry.values():                      # matched records with a spine/catalog difference
        if r["action"].startswith("matches") and "spine" in r["match_note"]:
            bid = r["action"].split("#")[1]
            spine, cat = re.search(r"spine (.+?) vs catalog (.+)$", r["match_note"]).groups()
            add.append({"book #": bid, "title": r["title"], "what to check": "Call number: spine sticker vs catalog",
                        "what the photo shows": f"Spine sticker {spine}", "what the system has": f"loc_number {cat}"})
    for e in rep:
        r = dry.get(e["title_key"])
        why = needs_review(r) if r else ""
        if r and why and e["book_id"]:
            add.append({"book #": e["book_id"], "title": r["title"], "what to check": f"Thesis transcription: {why}",
                        "what the photo shows": f"{r['authors']} ({r['year'] or 'no year'})",
                        "what the system has": f"Imported as above; {COPIES} copies, no accession numbers"})
    add = [a for a in add if (a["book #"], a["what to check"]) not in done]
    dd.write_csv(review, existing + add, cols)
    print(f"librarian_review.csv: {len(add)} rows added ({len(existing) + len(add)} in all)")
    return 0


if __name__ == "__main__":
    sys.exit(main())
