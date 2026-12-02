#!/usr/bin/env python3
"""
Phase 1b check for the list-page transcriptions (READ-ONLY).

  venv\\Scripts\\python tools\\photo_import\\verify_lists.py

Reads  <out>/transcriptions/lists.json   (list pages read by eye)
       <out>/manifest.csv + <out>/ocr/   (Phase 1 OCR of the same photos)
Writes <out>/review/lists_crosscheck.csv     one row per number: found in OCR or not
       <out>/review/lists_consolidated.csv   one row per title, copies merged across pages

Cross-check: every accession number and call number in the transcription is searched for
in that page's OCR text (ignoring spaces, punctuation and O/0, I/1 confusions). "found" =
exact, "close" = 1-2 characters differ (usually an OCR slip), "missing" = needs a second look.
"""
from __future__ import annotations

import csv
import difflib
import json
import re
import sys
from collections import defaultdict
from pathlib import Path

HERE = Path(__file__).resolve().parent
sys.path.insert(0, str(HERE))
from phase1 import APP_ROOT, existing_books, load_json, norm_title, similar  # noqa: E402

OUT = APP_ROOT / "storage" / "app" / "photo-import"
PREFIX_RE = re.compile(r"^(?:SJ|SAJ|SAN)\s+", re.I)


def squash(text: str) -> str:
    """Uppercase alphanumerics only, with the usual OCR look-alikes folded together."""
    t = re.sub(r"[^A-Za-z0-9]", "", text or "").upper()
    return t.translate(str.maketrans({"O": "0", "I": "1", "L": "1", "S": "5", "B": "8", "Z": "2"}))


def core_call(call: str) -> str:
    """Call number without location prefix (SJ/SAJ/SAN) and copy marker (c.1), for matching."""
    c = PREFIX_RE.sub("", (call or "").strip())
    c = re.sub(r"\s*c\.?\s*\d+\s*$", "", c, flags=re.I)
    return re.sub(r"[^A-Z0-9]", "", c.upper())


def best_window(needle: str, hay: str) -> float:
    """Best similarity of needle against any same-length window of hay."""
    if not needle:
        return 0.0
    if needle in hay:
        return 1.0
    n, best = len(needle), 0.0
    sm = difflib.SequenceMatcher(None, "", needle, autojunk=False)
    for i in range(0, max(1, len(hay) - n + 1)):
        sm.set_seq1(hay[i:i + n])
        if sm.real_quick_ratio() <= best or sm.quick_ratio() <= best:
            continue
        best = max(best, sm.ratio())
    return best


def verdict(score: float, length: int) -> str:
    if score >= 1.0:
        return "found"
    return "close" if score >= 1 - 2.5 / max(length, 1) else "missing"


def main() -> int:
    data = json.loads((OUT / "transcriptions" / "lists.json").read_text(encoding="utf-8"))
    manifest = {r["id"]: r for r in csv.DictReader(open(OUT / "manifest.csv", encoding="utf-8-sig"))}

    checks = []
    for page in data["pages"]:
        m = manifest[page["photo"]]
        suffix = "" if m["rotation"] in ("", "0") else f"_r{m['rotation']}"
        ocr = load_json(OUT / "ocr" / f"{page['photo']}{suffix}.json") or {}
        hay = squash(" ".join(l["text"] for l in ocr.get("lines", [])))
        for r in page["titles"]:
            for kind, value in [("accession", a) for a in r["accessions"]] + [("call_number", r["call"])]:
                needle = squash(value)
                score = best_window(needle, hay)
                checks.append({"page": page["page"], "kind": kind, "value": value, "title": r["title"],
                               "ocr_score": f"{score:.2f}", "result": verdict(score, len(needle))})

    # Consolidate: one record per title (core call number + title), copies merged across pages.
    books, acc_owner = {}, defaultdict(set)
    for page in data["pages"]:
        for r in page["titles"]:
            key = (core_call(r["call"]), norm_title(r["title"]))
            b = books.setdefault(key, {"call": PREFIX_RE.sub("", r["call"]).strip(), "call_as_printed": set(), "title": r["title"],
                                       "author": r["author"], "year": r["year"], "accessions": [], "unnumbered": 0,
                                       "pages": [], "lists": set(), "flags": []})
            b["call_as_printed"].add(r["call"])
            b["lists"].add(page["list"])
            if page["page"] not in b["pages"]:
                b["pages"].append(page["page"])
            for a in r["accessions"]:
                if a not in b["accessions"]:
                    b["accessions"].append(a)
                acc_owner[a].add(key)
            b["unnumbered"] = max(b["unnumbered"], r.get("unnumbered_copies", 0)) if not r["accessions"] else b["unnumbered"]
            for f in r.get("flags", []):
                if f not in b["flags"]:
                    b["flags"].append(f)

    # Same call number on two different titles
    by_call = defaultdict(list)
    for key in books:
        by_call[key[0]].append(key)
    for call, keys in by_call.items():
        if len(keys) > 1:
            for k in keys:
                others = [books[o]["title"] for o in keys if o != k]
                note = f"call number shared with: {'; '.join(others)}"
                if not any("SAME call number" in f or "same call number" in f for f in books[k]["flags"]):
                    books[k]["flags"].append(note)
    # Same accession on two different titles
    conflicts = {a: ks for a, ks in acc_owner.items() if len(ks) > 1}
    for a, ks in conflicts.items():
        for k in ks:
            books[k]["flags"].append(f"accession {a} also listed under another title")

    # Against the catalog already in the database
    catalog = existing_books(APP_ROOT, "C:/xampp/mysql/bin/mysql.exe")
    for b in books.values():
        hit = next((c for c in catalog if c["loc_number"] and core_call(c["loc_number"]) == core_call(b["call"])), None) or \
              next((c for c in catalog if similar(c["title"], b["title"]) >= 0.92), None)
        b["in_catalog"] = f"#{hit['id']} {hit['title'][:50]}" if hit else ""

    # OCR result per title (worst of its numbers)
    worst = {}
    rank = {"found": 0, "close": 1, "missing": 2}
    for c in checks:
        k = c["title"]
        if k not in worst or rank[c["result"]] > rank[worst[k]]:
            worst[k] = c["result"]

    review = OUT / "review"
    review.mkdir(exist_ok=True)
    with open(review / "lists_crosscheck.csv", "w", newline="", encoding="utf-8-sig") as fh:
        w = csv.DictWriter(fh, fieldnames=["page", "kind", "value", "title", "ocr_score", "result"])
        w.writeheader()
        w.writerows(checks)
    rows = sorted(books.values(), key=lambda b: (min(b["lists"]), b["pages"][0], b["call"]))
    with open(review / "lists_consolidated.csv", "w", newline="", encoding="utf-8-sig") as fh:
        w = csv.writer(fh)
        w.writerow(["#", "list", "pages", "call_number", "title", "author", "year", "copies", "accession_numbers",
                    "copies_without_accession", "ocr_check", "already_in_catalog", "flags"])
        for i, b in enumerate(rows, 1):
            w.writerow([i, "/".join(sorted(b["lists"])), " ".join(b["pages"]), b["call"], b["title"], b["author"] or "",
                        b["year"], len(b["accessions"]) + b["unnumbered"], " | ".join(b["accessions"]), b["unnumbered"],
                        worst.get(b["title"], ""), b["in_catalog"], " || ".join(b["flags"])])

    res = defaultdict(lambda: defaultdict(int))
    for c in checks:
        res[c["kind"]][c["result"]] += 1
    print(f"Titles after merging pages: {len(books)}   copies: {sum(len(b['accessions']) + b['unnumbered'] for b in books.values())}"
          f"  ({sum(len(b['accessions']) for b in books.values())} numbered, {sum(b['unnumbered'] for b in books.values())} without a number)")
    for kind in ("accession", "call_number"):
        print(f"OCR cross-check {kind:12}: " + ", ".join(f"{k}={v}" for k, v in sorted(res[kind].items())))
    print(f"Accession numbers under two different titles: {len(conflicts)}")
    print(f"Already in the catalog: {sum(1 for b in books.values() if b['in_catalog'])}")
    print(f"Titles with flags: {sum(1 for b in books.values() if b['flags'])}")
    return 0


if __name__ == "__main__":
    sys.exit(main())
