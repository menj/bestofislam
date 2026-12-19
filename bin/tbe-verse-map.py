#!/usr/bin/env python3
"""Build tests/tbe-verses.json from a checkout of the Bible site's theme (menj/TBE).

The map lists, for every book the Bible site serves at /bible/{slug}/{chapter}/,
the verses each chapter has. The site gives a verse its #vN anchor only when
the verse is in its text (inc/reader.php), so tests/bible-links-test.php uses
this map to reject a link to a chapter or verse that does not exist there.

It reads the 66 books from data/books.json and data/esv/, and the further books
(Sirach, 1 Enoch, 4 Ezra and the rest) from data/canons.json and data/further/,
which the site numbers by its own chapters (4 Ezra 1 to 12 is 2 Esdras 3 to 14).

Each chapter is stored as its last verse number, or as [last, missing...] when
the text skips verses (the ESV leaves out John 5:4, for example).

Run: python3 bin/tbe-verse-map.py /path/to/TBE
"""
import json
import os
import sys


def chapter_entry(numbers):
    numbers = sorted(set(numbers))
    last = numbers[-1] if numbers else 0
    missing = sorted(set(range(1, last + 1)) - set(numbers))
    return [last] + missing if missing else last


def main():
    if len(sys.argv) != 2:
        sys.exit('usage: python3 bin/tbe-verse-map.py /path/to/TBE')
    tbe = sys.argv[1]
    out = {}
    for book in json.load(open(os.path.join(tbe, 'data/books.json'))):
        chapters = []
        for c in range(1, book['chapters'] + 1):
            data = json.load(open(os.path.join(tbe, 'data/esv', book['slug'], f'{c}.json')))
            chapters.append(chapter_entry(v['n'] for v in data['verses']))
        out[book['slug']] = chapters
    canons = json.load(open(os.path.join(tbe, 'data/canons.json')))
    for section in canons['sections']:
        for book in section['books']:
            slug = book.get('slug', '')
            path = os.path.join(tbe, 'data/further', f'{slug}.json')
            if not slug or slug in out or not os.path.exists(path):
                continue
            data = json.load(open(path))
            out[slug] = [chapter_entry(v['n'] for v in ch['verses']) for ch in data['chapters']]
    dest = os.path.join(os.path.dirname(os.path.dirname(os.path.abspath(__file__))), 'tests', 'tbe-verses.json')
    with open(dest, 'w') as fh:
        json.dump(out, fh, separators=(',', ':'))
        fh.write('\n')
    print(f'{dest}: {len(out)} books, {sum(len(c) for c in out.values())} chapters')


if __name__ == '__main__':
    main()
