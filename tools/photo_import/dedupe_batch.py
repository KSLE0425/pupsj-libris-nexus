#!/usr/bin/env python3
"""
Duplicate check for a new photo batch, against the live catalog (SELECT only) and within the batch.

  venv\\Scripts\\python -I tools\\photo_import\\dedupe_batch.py --batch storage/app/photo-import/batch-3-23-3036 --dry-run
  venv\\Scripts\\python -I tools\\photo_import\\dedupe_batch.py --batch storage/app/photo-import/batch-3-23-3036

Input: <batch>/manifest.csv (phase1.py) and <batch>/import/titles.csv + copies.csv (prepare_import.py).
Neither mode writes to the database. --dry-run writes only the preview:
  <batch>/import/dedupe_preview.csv   one row per copy and per skipped photo, with the action
  <batch>/import/dedupe_summary.txt
Without --dry-run it also writes the import-ready files for `php artisan import:photo-catalog --dir=...`:
  <batch>/import/ready/titles.csv     existing_book_id set where the title is already catalogued
  <batch>/import/ready/copies.csv     without the copies that are skipped

Rules, in order of priority
  1. Accession number already in book_copies (or on books.accession_number): exact duplicate, skip the copy.
     The same number twice in this batch: the second one is skipped.
  2. Title + author match a catalogued book: no new book, the copy is added to that book.
     (titles compared without punctuation/articles; the main title before ':' also counts; authors match when
     they share a surname; small spelling differences pass at TITLE_FUZZY similarity)
  3. Call number: when the title only matches loosely (CALL_TITLE_MIN), the same call number confirms it.
  Titles that match nothing are new books; two new titles in the batch that match each other become one book.
  A title that matches on title but not author (or the other way round) is created, and flagged for review.
  A copy with no readable accession number of a title already catalogued is held for review, not imported:
  nothing shows it is not a copy that is already on record.
  A stamp written without its year prefix (036093 for 22-036093) is the same number: stamp numbers run on
  across the years, so a 5-6 digit core that points at one catalogued book counts as rule 1.
  A new accession number for a book that already has a copy without accession number is held for review:
  it may be that copy (the number belongs on it, not on an extra copy).

Ver 42 (per-copy identity)
  * Copies of one Research and Innovation title may share an accession number: for those an accession
    number on record only means "this many copies are already there", not "another book has it".
  * Every new copy is given its call number here ("<base> c.N" when the title will have more than one
    copy, numbering on from the copies on record; existing copies are never renamed) and it is checked
    against every call number in book_copies and in this batch. A clash is held for review.
  * A catalogued book with no cover gets the batch's cover photo; nothing else of it is changed.
"""
from __future__ import annotations

import argparse
import csv
import difflib
import os
import re
import subprocess
import sys
from collections import Counter, defaultdict
from pathlib import Path

HERE = Path(__file__).resolve().parent
APP_ROOT = HERE.parent.parent

TITLE_FUZZY = 0.90        # same book, small spelling / OCR differences
CALL_TITLE_MIN = 0.60     # title this close + same call number = same book
AUTHOR_STOP = {"and", "the", "editor", "editors", "eds", "translated", "translator", "coordinator", "by", "unknown",
               "author", "authors", "with", "foreword", "illustrated", "compiled", "edited", "inc", "jr", "sr", "dr",
               "prof", "phd", "others", "al", "del", "dela", "de", "los", "san", "santos"}


# ─── normalising ─────────────────────────────────────────────────────────────

EDITION_SUFFIX = re.compile(r"[,.;:]?\s*\(?\b(\d+(st|nd|rd|th)|first|second|third|fourth|fifth|sixth|seventh|eighth|"
                            r"ninth|tenth|revised|new|international|philippine)\s+ed(ition|\.)?\)?\.?\s*$")


def norm_title(t: str) -> str:
    """Lowercase, '&' -> 'and', no punctuation, no leading article, no trailing edition statement."""
    t = EDITION_SUFFIX.sub("", (t or "").lower().strip())
    t = t.replace("&", " and ")
    t = re.sub(r"[\[\]]", " ", t)
    t = re.sub(r"[^a-z0-9]+", " ", t).strip()
    return re.sub(r"^(the|a|an) ", "", t)


def main_title(t: str) -> str:
    return norm_title(re.split(r"\s[:;]\s?|:\s|\s-\s|\s\(", t or "", maxsplit=1)[0])


def similar(a: str, b: str) -> float:
    return difflib.SequenceMatcher(None, a, b).ratio() if a and b else 0.0


def author_tokens(a: str) -> set[str]:
    a = (a or "").lower()
    if not a.strip() or "unknown" in a:
        return set()
    return {w for w in re.findall(r"[a-zñ]{3,}", a) if w not in AUTHOR_STOP}


def isbn_core(i: str) -> str:
    """ISBN-10 or -13 -> the 9 digits both forms share ('' if none)."""
    i = re.sub(r"[^0-9X]", "", (i or "").upper())
    return i[3:12] if len(i) == 13 else i[:9] if len(i) == 10 else ""


def isbn_conflict(a: str, b: str) -> bool:
    a, b = isbn_core(a), isbn_core(b)
    return bool(a and b and a != b)


def norm_call(c: str) -> str:
    """'SJ G 155.A1 .H47 2021 c.4' -> 'G155A1H47' (class, number, cutter; no prefix, year or copy)."""
    c = (c or "").upper()
    c = re.sub(r"\bC\.\s?\d+\b", "", c)
    c = re.sub(r"\b(19|20)\d{2}\b", "", c)
    c = re.sub(r"^\s*SJ\b", "", c)
    c = re.sub(r"[^A-Z0-9]", "", c)
    return c if re.search(r"[A-Z]\d", c[2:]) else ""   # needs a cutter, else it is only a class letter


RESEARCH_COLLECTION = "Research and Innovation"
RESEARCH_MIN_COPIES = 3   # CollectionType::RESEARCH_MIN_COPIES


def is_research(t: dict) -> bool:
    return (t.get("collection") or "").strip() == RESEARCH_COLLECTION


def base_call(c: str | None) -> str:
    """'G 155 .T68 2023 c.2' -> 'G 155 .T68 2023' (same as the Ver 42 backfill / ImportPhotoCatalog)."""
    return re.sub(r"\s+c\.\s*\d+$", "", (c or "").strip(), flags=re.I).strip()


def acc_core(a: str) -> str:
    """'24-042469' / '042469' / '42469' -> '42469' (stamp number without year prefix or leading zeros)."""
    a = (a or "").strip()
    m = re.fullmatch(r"(?:\d{2}-)?0*(\d{3,6})", a)
    return m.group(1) if m else ""


# ─── database (read-only) ────────────────────────────────────────────────────

def read_env() -> dict:
    env = {}
    for line in (APP_ROOT / ".env").read_text(encoding="utf-8").splitlines():
        m = re.match(r"^\s*([A-Z_]+)\s*=\s*(.*)\s*$", line)
        if m:
            env[m.group(1)] = m.group(2).strip().strip('"').strip("'")
    return env


def query(mysql: str, sql: str) -> list[dict]:
    env = read_env()
    proc = subprocess.run(
        [mysql, "--batch", "--raw", "--default-character-set=utf8mb4", "-h", env.get("DB_HOST", "127.0.0.1"),
         "-P", env.get("DB_PORT", "3306"), "-u", env.get("DB_USERNAME", "root"), env.get("DB_DATABASE", "library_db"),
         "-e", sql],
        capture_output=True, text=True, encoding="utf-8", errors="replace", check=True,
        env={**os.environ, "MYSQL_PWD": env.get("DB_PASSWORD", "")},
    )
    rows = list(csv.DictReader(proc.stdout.splitlines(), delimiter="\t", quoting=csv.QUOTE_NONE))
    return [{k: (None if v == "NULL" else v) for k, v in r.items()} for r in rows]


def load_catalog(mysql: str) -> tuple[list[dict], dict[str, dict], dict[str, dict]]:
    books = query(mysql, "SELECT b.id, b.title, b.author, b.loc_number, b.accession_number, b.isbn, b.publication_year, "
                         "b.title_cover_image_path, COALESCE(ct.has_research_type, 0) AS research "
                         "FROM books b LEFT JOIN collection_types ct ON ct.id = b.collection_type_id WHERE b.deleted_at IS NULL")
    by_id = {b["id"]: b for b in books}
    for b in books:
        b["_research"] = b["research"] == "1"
        b["_copies"] = []
    for r in query(mysql, "SELECT c.book_id, c.copy_number, c.accession_number, c.call_number FROM book_copies c "
                          "JOIN books b ON b.id = c.book_id AND b.deleted_at IS NULL ORDER BY c.book_id, c.copy_number"):
        by_id[r["book_id"]]["_copies"].append(r)
    for b in books:
        b["_t"], b["_m"], b["_a"], b["_c"] = norm_title(b["title"]), main_title(b["title"]), author_tokens(b["author"]), norm_call(b["loc_number"])
    accessions: dict[str, dict] = {}
    for r in query(mysql, "SELECT c.accession_number, c.book_id FROM book_copies c "
                          "JOIN books b ON b.id = c.book_id AND b.deleted_at IS NULL WHERE c.accession_number IS NOT NULL"):
        hit = accessions.setdefault(r["accession_number"].upper(), {"book_id": r["book_id"], "where": "book_copies", "n": 0})
        hit["n"] += 1   # research titles may hold one number on several copies
    for b in books:
        if b["accession_number"]:
            accessions.setdefault(b["accession_number"].upper(), {"book_id": b["id"], "where": "books.accession_number", "n": 1})
    # copies on record without an accession number; a books.accession_number that is on none of the book's
    # copies belongs to one of them (books added by hand keep the number only on the books row)
    for r in query(mysql, "SELECT c.book_id, COUNT(*) AS n FROM book_copies c JOIN books b ON b.id = c.book_id "
                          "AND b.deleted_at IS NULL WHERE c.accession_number IS NULL GROUP BY c.book_id"):
        b = by_id[r["book_id"]]
        on_row_only = b["accession_number"] and accessions[b["accession_number"].upper()]["where"] == "books.accession_number"
        b["_unnumbered"] = int(r["n"]) - (1 if on_row_only else 0)
    for b in books:
        b.setdefault("_unnumbered", 0)
    return books, accessions, by_id


# ─── matching ────────────────────────────────────────────────────────────────

def title_match(t: dict, b: dict) -> tuple[float, bool]:
    """(similarity, exact) between a batch title and a catalogued book."""
    if t["_t"] == b["_t"]:
        return 1.0, True
    if t["_m"] and len(t["_m"]) >= 8 and (t["_m"] == b["_m"] or t["_m"] == b["_t"] or t["_t"] == b["_m"]):
        return 0.97, True
    return max(similar(t["_t"], b["_t"]), similar(t["_m"], b["_m"]) - 0.03), False


def author_match(t: dict, b: dict) -> str:
    if not t["_a"] or not b["_a"]:
        return "unknown"
    return "yes" if t["_a"] & b["_a"] else "no"


def find_book(t: dict, books: list[dict]) -> tuple[dict | None, str, float, str]:
    """-> (book, matched_by, similarity, review note)."""
    best, best_score, note = None, 0.0, ""
    for b in books:
        score, exact = title_match(t, b)
        if score < CALL_TITLE_MIN or (not exact and isbn_conflict(t.get("isbn"), b.get("isbn"))):
            continue   # a near title with another ISBN is another volume/edition (Part I vs Part II)
        auth = author_match(t, b)
        if exact and not t["_a"] and not b["_a"]:
            # no author on either side ("Unknown Author" series titles): the exact title is all there is
            if score > best_score:
                best, best_score, matched = b, score, "title (no author on either record)"
            continue
        if (exact or score >= TITLE_FUZZY) and auth == "yes":
            how = "title + author" if exact else f"title + author (fuzzy {score:.2f})"
            if score > best_score:
                best, best_score, matched = b, score, how
            continue
        if t["_c"] and t["_c"] == b["_c"] and auth != "no":
            how = f"call number {b['loc_number']} + title {score:.2f}"
            if score > best_score:
                best, best_score, matched = b, score, how
            continue
        if (exact or score >= TITLE_FUZZY) and score > best_score:
            # same title, author differs or is unknown: not merged, but shown
            note = (f"same title as #{b['id']} '{b['title'][:60]}' by {b['author'] or '?'} "
                    f"(author {'differs' if auth == 'no' else 'unknown'}) - created as a new book, check")
    if best:
        return best, matched, best_score, ""
    return None, "", 0.0, note


# ─── main ────────────────────────────────────────────────────────────────────

def read_csv(path: Path) -> list[dict]:
    with path.open(encoding="utf-8-sig", newline="") as fh:
        return list(csv.DictReader(fh))


def write_csv(path: Path, rows: list[dict], cols: list[str]) -> None:
    path.parent.mkdir(parents=True, exist_ok=True)
    with path.open("w", newline="", encoding="utf-8-sig") as fh:
        w = csv.DictWriter(fh, fieldnames=cols, extrasaction="ignore")
        w.writeheader()
        w.writerows(rows)


def main() -> int:
    ap = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    ap.add_argument("--batch", type=Path, required=True, help="phase1 output folder of the batch")
    ap.add_argument("--dry-run", action="store_true", help="write only the preview report")
    ap.add_argument("--mysql", default="C:/xampp/mysql/bin/mysql.exe")
    args = ap.parse_args()
    batch = args.batch.resolve()
    src = batch / "import"

    titles = read_csv(src / "titles.csv")
    copies = read_csv(src / "copies.csv")
    manifest = read_csv(batch / "manifest.csv")
    books, cat_acc, by_id = load_catalog(args.mysql)
    core_index = defaultdict(list)
    for acc, hit in cat_acc.items():
        if acc_core(acc):
            core_index[acc_core(acc)].append((acc, hit))

    for t in titles:
        t["_t"], t["_m"], t["_a"], t["_c"] = norm_title(t["title"]), main_title(t["title"]), author_tokens(t["author"]), norm_call(t["call_number"])
    by_key = {t["key"]: t for t in titles}
    copies_of = defaultdict(list)
    for c in copies:
        copies_of[c["title_key"]].append(c)

    rows, seen_acc = [], {}
    decisions: dict[str, dict] = {}
    research_left = {acc: hit["n"] for acc, hit in cat_acc.items() if by_id[hit["book_id"]]["_research"]}

    # 1. accession numbers (catalog, then earlier in this batch)
    for t in titles:
        for c in copies_of[t["key"]]:
            acc = (c["accession_number"] or "").strip().upper()
            c["_skip"] = ""
            if not acc:
                continue
            if acc in research_left:
                # a research title: its copies may share this number; only as many as are on record are duplicates
                hit = cat_acc[acc]
                c["_book"] = hit["book_id"]
                if research_left[acc] > 0:
                    research_left[acc] -= 1
                    c["_skip"] = "duplicate accession (catalog)"
                    c["_note"] = f"{c['accession_number']} is already recorded on a copy of research title #{hit['book_id']}"
                else:
                    c["_note"] = (f"research title #{hit['book_id']} shares {c['accession_number']}: "
                                  f"another copy of it (copies of one research title may share a number)")
                seen_acc[acc] = t["key"]
                continue
            if acc in cat_acc:
                hit = cat_acc[acc]
                c["_skip"] = "duplicate accession (catalog)"
                c["_book"] = hit["book_id"]
                c["_note"] = f"{c['accession_number']} is already recorded in {hit['where']}"
            elif acc in seen_acc and not (seen_acc[acc] == t["key"] and is_research(t)):
                c["_skip"] = "duplicate accession (this batch)"
                c["_note"] = f"{c['accession_number']} is also on {seen_acc[acc]} in this batch"
            else:
                core = acc_core(acc)
                near = [(a, h) for a, h in core_index.get(core, []) if a != acc]
                if near and len(core) >= 5 and len({h["book_id"] for _, h in near}) == 1:
                    # stamp numbers run on across the years, so 036093 and 22-036093 are the same copy
                    a, h = near[0]
                    c["_skip"] = "duplicate accession (catalog)"
                    c["_book"] = h["book_id"]
                    c["_note"] = (f"{c['accession_number']} is recorded as {a} in {h['where']} "
                                  f"(same stamp number, year prefix written differently)")
                elif near:
                    a, h = near[0]
                    c["_note"] = (f"catalog has {a} on #{h['book_id']} '{by_id[h['book_id']]['title'][:50]}' - "
                                  f"same stamp number without/with another year prefix, check")
                seen_acc[acc] = t["key"]

    # 2./3. title + author, then call number - for the titles that still have something to add
    for t in titles:
        tc = copies_of[t["key"]]
        dup_books = {c["_book"] for c in tc if c.get("_book")}
        if dup_books:
            bid = sorted(dup_books)[0]
            decisions[t["key"]] = dict(book=by_id[bid], how="accession of another copy already in the catalog", score="", note="")
            continue
        book, how, score, note = find_book(t, books)
        decisions[t["key"]] = dict(book=book, how=how, score=f"{score:.2f}" if book else "", note=note)

    # within the batch: two new titles that are the same book
    new_titles = [t for t in titles if decisions[t["key"]]["book"] is None]
    merged_into: dict[str, str] = {}
    for i, a in enumerate(new_titles):
        if a["key"] in merged_into:
            continue
        for b in new_titles[i + 1:]:
            if b["key"] in merged_into:
                continue
            score, exact = title_match(b, a)
            if isbn_conflict(a.get("isbn"), b.get("isbn")):
                continue
            if (exact or score >= TITLE_FUZZY) and author_match(b, a) != "no":
                merged_into[b["key"]] = a["key"]

    # ---- preview rows
    for t in titles:
        d = decisions[t["key"]]
        book = d["book"]
        target = merged_into.get(t["key"])
        for c in copies_of[t["key"]]:
            if c["_skip"]:
                action = "skip: " + c["_skip"]
            elif book is not None and not c["accession_number"].strip():
                # no accession number to prove it is another copy: it may be one already on record
                action = "review: no accession number, title already catalogued"
                c["_skip"] = "no accession"
            elif book is not None and book.get("_unnumbered"):
                # the catalog already has a copy of this book without a number: this may be that copy
                action = "review: existing book has a copy without accession number"
                c["_skip"] = "unnumbered copy on record"
                c["_note"] = (f"#{book['id']} has {book['_unnumbered']} cop{'y' if book['_unnumbered'] == 1 else 'ies'} "
                              f"without accession number - if {c['accession_number']} is that copy, write the number "
                              f"on it instead of adding a copy")
            elif book is not None:
                action = "add copy to existing book"
            elif target:
                action = "add copy to new book in this batch"
            else:
                action = "create book"
            ex = by_id.get(c.get("_book")) if c.get("_book") else book
            rows.append({
                "action": action, "title_key": t["key"], "title": t["title"], "author": t["author"],
                "call_number": t["call_number"], "accession_number": c["accession_number"], "copy_source": c["source"],
                "existing_book_id": ex["id"] if ex else (target or ""),
                "existing_title": ex["title"] if ex else (by_key[target]["title"] if target else ""),
                "existing_author": ex["author"] if ex else (by_key[target]["author"] if target else ""),
                "existing_call_number": ex["loc_number"] if ex else "",
                "matched_by": ("accession number" if c["_skip"].endswith("(catalog)") else d["how"] if book
                               else f"title + author within this batch ({target})" if target else ""),
                "similarity": d["score"], "confidence": t.get("confidence", ""),
                "photos": c.get("photos", ""), "note": " | ".join(x for x in (c.get("_note", ""), d["note"], t.get("review", "")) if x),
                "planned_call_number": "", "_c": c, "_target": target or t["key"],
            })

    # ---- Ver 42: the call number of every copy to be imported, checked against the catalog and this batch
    taken = {cc["call_number"].strip().lower() for b in books for cc in b["_copies"] if cc["call_number"]}
    groups: dict[tuple, list[dict]] = defaultdict(list)
    for r in rows:
        if r["action"] == "add copy to existing book":
            groups[("book", r["existing_book_id"])].append(r)
        elif r["action"] in ("create book", "add copy to new book in this batch"):
            groups[("new", r["_target"])].append(r)
    call_clashes = 0
    for (kind, ident), rs in groups.items():
        if kind == "book":
            b = by_id[ident]
            nxt = max((int(x["copy_number"] or 0) for x in b["_copies"]), default=0)
            src_call = next((x["call_number"] for x in b["_copies"] if x["call_number"]), None) or b["loc_number"] or rs[0]["call_number"]
            total = len(b["_copies"]) + len(rs)
            padded = 0
        else:
            t = by_key[ident]
            nxt, src_call = 0, t["call_number"]
            padded = max(0, RESEARCH_MIN_COPIES - len(rs)) if is_research(t) else 0
            total = len(rs) + padded
        base = base_call(src_call)
        planned = []
        for i in range(len(rs) + padded):
            n = nxt + i + 1
            planned.append((f"{base} c.{n}" if total > 1 else base) if base else "")
        clash = [p for p in planned if p and p.lower() in taken]
        clash += [p for p, k in Counter(x.lower() for x in planned if x).items() if k > 1]
        if clash:
            call_clashes += 1
            for r in rs:
                r["action"] = "review: call number already used"
                r["_c"]["_skip"] = "call number clash"
                r["note"] = " | ".join(x for x in (f"planned call number {', '.join(clash)} is already used", r["note"]) if x)
            continue
        taken.update(p.lower() for p in planned if p)
        for r, p in zip(rs, planned):
            r["planned_call_number"] = p
            r["_c"]["call_number"] = p
        if padded:
            rs[0]["note"] = " | ".join(x for x in (f"research title: {padded} more cop{'y' if padded == 1 else 'ies'} "
                                                   f"without accession number added to reach {RESEARCH_MIN_COPIES} "
                                                   f"({', '.join(planned[len(rs):])})", rs[0]["note"]) if x)

    # ---- a catalogued book without a cover gets the batch's cover photo (nothing else of it changes)
    cover_fill = {}
    for t in titles:
        bk = decisions[t["key"]]["book"]
        if bk and not bk.get("title_cover_image_path") and (t.get("cover_file") or "").strip():
            cover_fill[bk["id"]] = t["cover_file"]

    # photos skipped before any matching: identical files, re-shots
    for p in manifest:
        why = {"already_processed": "skip photo: identical file already imported (02-12-2026 batch)",
               "duplicate_file": f"skip photo: identical file in this batch ({p['duplicate_of']})"}.get(p["status"])
        if not why and p.get("near_dup_of"):
            why = f"skip photo: near-identical re-shot (kept {p['near_dup_of']})"
        if why:
            rows.append({"action": why, "title_key": "", "title": "", "author": "", "call_number": "",
                         "accession_number": "", "copy_source": "", "existing_book_id": "", "existing_title": "",
                         "existing_author": "", "existing_call_number": "", "matched_by": "sha-256" if "identical" in why else "image hash",
                         "similarity": "", "confidence": "", "photos": p["rel"], "note": ""})

    order = {"create book": 0, "add copy to new book in this batch": 1, "add copy to existing book": 2,
             "review: existing book has a copy without accession number": 3,
             "review: no accession number, title already catalogued": 3}
    rows.sort(key=lambda r: (order.get(r["action"], 3 if r["action"].startswith("skip: dup") else 4), r["action"], r["title_key"]))
    cols = ["action", "title_key", "title", "author", "call_number", "accession_number", "planned_call_number", "existing_book_id", "existing_title",
            "existing_author", "existing_call_number", "matched_by", "similarity", "confidence", "copy_source", "photos", "note"]
    write_csv(src / "dedupe_preview.csv", rows, cols)

    acts = Counter(r["action"].split(" (")[0] if r["action"].startswith("skip photo") else r["action"] for r in rows)
    new_books = {r["title_key"] for r in rows if r["action"] == "create book"}
    to_existing = {r["existing_book_id"] for r in rows if r["action"] == "add copy to existing book"}
    lines = [
        f"Duplicate check {'(dry run) ' if args.dry_run else ''}- {batch.name}   (database read only)",
        f"Catalog: {len(books)} books, {len(cat_acc)} accession numbers on record",
        f"Batch:   {len(titles)} titles, {len(copies)} copies, {len(manifest)} photos",
        "",
        f"Books to create:                     {len(new_books)}  ({acts['create book'] + acts['add copy to new book in this batch']} copies)",
        f"Copies to add to existing books:     {acts['add copy to existing book']}  (on {len(to_existing)} books)",
        f"Copies skipped, accession in catalog: {acts['skip: duplicate accession (catalog)']}",
        f"Copies skipped, accession twice here: {acts['skip: duplicate accession (this batch)']}",
        "Photos skipped: " + ", ".join(f"{k.replace('skip photo: ', '')}={v}" for k, v in acts.items() if k.startswith("skip photo")),
        f"Held for review (no accession number, title already catalogued - not imported): "
        f"{acts['review: no accession number, title already catalogued']}",
        f"Held for review (existing book has a copy without accession number - not imported): "
        f"{acts['review: existing book has a copy without accession number']}",
        f"Held for review (planned call number already used - whole title held): {acts['review: call number already used']}"
        f"  ({call_clashes} titles)",
        f"Covers to add to catalogued books that have none: {len(cover_fill)}",
        f"Rows to import that carry a note to check: {sum(1 for r in rows if r['note'] and not r['action'].startswith(('skip', 'review')))}",
        "",
        f"Preview: {src / 'dedupe_preview.csv'}",
    ]

    if not args.dry_run:
        ready = src / "ready"
        keep_titles = []
        for t in titles:
            d = decisions[t["key"]]
            t2 = {k: v for k, v in t.items() if not k.startswith("_")}
            t2["existing_book_id"] = d["book"]["id"] if d["book"] else ""
            keep_titles.append(t2)
        kept_copies = []
        for t in titles:
            for c in copies_of[t["key"]]:
                if not c["_skip"]:
                    kept_copies.append({**{k: v for k, v in c.items() if not k.startswith("_")},
                                        "title_key": merged_into.get(t["key"], t["key"])})
        merged_away = set(merged_into)
        write_csv(ready / "titles.csv", [t for t in keep_titles if t["key"] not in merged_away],
                  list(keep_titles[0].keys()) if keep_titles else ["key"])
        copy_cols = list(copies[0].keys()) if copies else ["title_key"]
        if "call_number" not in copy_cols:
            copy_cols.append("call_number")   # planned Ver 42 call number, used as is by the import command
        write_csv(ready / "copies.csv", kept_copies, copy_cols)
        lines.append(f"Import-ready files: {ready}  ->  php artisan import:photo-catalog --dir=\"{ready}\" --dry-run")

    (src / "dedupe_summary.txt").write_text("\n".join(lines) + "\n", encoding="utf-8")
    print("\n".join(lines))
    return 0


if __name__ == "__main__":
    sys.exit(main())
