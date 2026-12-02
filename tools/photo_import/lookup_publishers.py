#!/usr/bin/env python3
"""
Look up missing publishers on Open Library (READ-ONLY for the database).

  venv\\Scripts\\python tools\\photo_import\\lookup_publishers.py

Reads  <out>/import/titles.csv          (rows with an empty publisher)
Writes <out>/import/publisher_lookup.csv one row per title: what was searched, what matched, how well

A result is only used when the matched work's title agrees with ours and at least one author surname
matches (or the title is long and exact). Among that work's editions the one closest to our year
supplies the publisher. Every looked-up publisher is flagged for review - it is a best guess for the
edition, not something read off the book. Re-running reuses the cache in <out>/import/ol_cache/.
"""
from __future__ import annotations

import csv
import difflib
import hashlib
import json
import re
import sys
import time
import urllib.parse
import urllib.request
from pathlib import Path

APP_ROOT = Path(__file__).resolve().parent.parent.parent
DEST = APP_ROOT / "storage" / "app" / "photo-import" / "import"
CACHE = DEST / "ol_cache"
UA = "library-catalog-import/1.0 (book metadata lookup)"
STOP = set("a an the and of in for to on with by from at as or into".split())


def fetch(url: str):
    CACHE.mkdir(exist_ok=True)
    f = CACHE / (hashlib.sha1(url.encode()).hexdigest() + ".json")
    if f.exists():
        return json.loads(f.read_text(encoding="utf-8"))
    for attempt in range(3):
        try:
            req = urllib.request.Request(url, headers={"User-Agent": UA, "Accept": "application/json"})
            with urllib.request.urlopen(req, timeout=30) as r:
                data = json.loads(r.read().decode("utf-8"))
            f.write_text(json.dumps(data), encoding="utf-8")
            time.sleep(0.7)  # be polite to the public API
            return data
        except Exception as e:  # noqa: BLE001
            err = e
            time.sleep(2 * (attempt + 1))
    print(f"   ! {url}: {err}")
    return None


def main_title(t: str) -> str:
    t = re.sub(r"\(Vol\.[^)]*\)|\[.*?\]", "", t)
    return re.split(r"\s+:\s+|:\s", t)[0].strip()


def words(t: str) -> list[str]:
    return [w for w in re.findall(r"[a-z0-9]+", t.lower()) if w not in STOP]


def surnames(author: str) -> set[str]:
    a = re.sub(r"\(.*?\)|\bet al\.?|\[.*?\]|Ph\.?D\.?|Dr\.?|\bEds?\.", " ", author or "")
    out = set()
    for part in re.split(r",|&|\band\b|;", a):
        toks = [x for x in re.findall(r"[A-Za-z\-']+", part) if len(x) > 1]
        if toks:
            out.add(toks[-1].lower())
    out.discard("unknown"); out.discard("author")
    return out


def title_score(ours: str, theirs: str) -> float:
    a, b = " ".join(words(main_title(ours))), " ".join(words(main_title(theirs)))
    return difflib.SequenceMatcher(None, a, b).ratio() if a and b else 0.0


def pick_publisher(work_key: str, year: str):
    data = fetch(f"https://openlibrary.org{work_key}/editions.json?limit=50") or {}
    best = None
    for e in data.get("entries", []):
        pubs = e.get("publishers") or []
        if not pubs:
            continue
        m = re.search(r"(19|20)\d{2}", e.get("publish_date", ""))
        ey = int(m.group(0)) if m else None
        gap = abs(ey - int(year)) if (ey and str(year).isdigit()) else 99
        isbn = (e.get("isbn_13") or e.get("isbn_10") or [""])[0]
        cand = (gap, pubs[0], ey, isbn)
        if best is None or cand[0] < best[0]:
            best = cand
    return best


def main() -> int:
    titles = list(csv.DictReader(open(DEST / "titles.csv", encoding="utf-8-sig")))
    todo = [t for t in titles if not t["publisher"].strip()]
    print(f"Titles without a publisher: {len(todo)}")
    out = []
    for i, t in enumerate(todo, 1):
        title = main_title(t["title"])
        auth = surnames(t["author"])
        params = {"title": title, "limit": "8", "fields": "key,title,author_name,first_publish_year,publisher,edition_count"}
        if auth:
            params["author"] = sorted(auth)[0]
        data = fetch("https://openlibrary.org/search.json?" + urllib.parse.urlencode(params)) or {}
        docs = data.get("docs", [])
        if not docs and auth:  # retry without the author filter
            params.pop("author")
            data = fetch("https://openlibrary.org/search.json?" + urllib.parse.urlencode(params)) or {}
            docs = data.get("docs", [])
        best, best_q = None, ("none", 0.0)
        for d in docs:
            ts = title_score(t["title"], d.get("title", ""))
            theirs = {s for a in d.get("author_name", []) for s in surnames(a)}
            amatch = bool(auth & theirs)
            if ts >= 0.92 and amatch:
                q = ("good", ts)
            elif ts >= 0.92 and not auth and len(words(title)) >= 3:
                q = ("fair", ts)  # no author on our side; long exact title
            elif ts >= 0.80 and amatch:
                q = ("fair", ts)
            else:
                continue
            rank = {"good": 2, "fair": 1}
            if best is None or (rank[q[0]], q[1]) > (rank[best_q[0]], best_q[1]):
                best, best_q = d, q
        row = dict(key=t["key"], title=t["title"], author=t["author"], year=t["year"], match="none",
                   ol_title="", ol_author="", publisher="", edition_year="", edition_isbn="", ol_work="")
        if best:
            ed = pick_publisher(best["key"], t["year"])
            pub = ed[1] if ed else (best.get("publisher") or [""])[0]
            if pub:
                row.update(match=best_q[0], ol_title=best.get("title", ""), ol_author="; ".join(best.get("author_name", [])[:3]),
                           publisher=pub.strip(), edition_year=(ed[2] if ed and ed[2] else ""),
                           edition_isbn=(ed[3] if ed else ""), ol_work=best["key"])
                if ed and str(t["year"]).isdigit() and ed[2] and abs(ed[2] - int(t["year"])) > 2:
                    row["match"] += " (edition year differs)"
        out.append(row)
        print(f"[{i:3}/{len(todo)}] {row['match']:<28} {t['title'][:50]:50} -> {row['publisher'][:40]}")
    with open(DEST / "publisher_lookup.csv", "w", newline="", encoding="utf-8-sig") as fh:
        w = csv.DictWriter(fh, fieldnames=list(out[0].keys()))
        w.writeheader()
        w.writerows(out)
    found = sum(1 for r in out if r["publisher"])
    print(f"Publishers found: {found} of {len(out)}")
    return 0


if __name__ == "__main__":
    sys.exit(main())
