#!/usr/bin/env python3
"""Site-wide content quality audit (the owner's remediation framework, v2.0).

Runs the checks of that framework that a script can make with evidence:
citations, links, unsupported attributions, filler, structure, metadata,
freshness wording and duplicated passages. Accuracy, originality and
experience need a reader; the report marks them unverified rather than
passed, and gives no overall quality score (the framework withholds one
when the evidence is insufficient).

    python3 bin/audit-quality.py            # summary to stdout
    python3 bin/audit-quality.py --json F   # full findings to F

The owner's rules in .claude/VOICE.md take precedence over the framework
wherever the two differ: in particular nothing here asks for a concession
to a critic of Islam.
"""
import glob
import html
import json
import os
import re
import sys
from collections import defaultdict

ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
seed = json.load(open(os.path.join(ROOT, 'inc/data/seed.json'), encoding='utf-8'))
meta = {a['slug']: a for a in seed['listicles']}

known = set(meta)
for k, p in seed['pages'].items():
    known.add(p.get('slug', k))
for group in ('topics', 'categories'):
    g = seed[group]
    known.update(g if isinstance(g, list) else g.keys())
    if isinstance(g, list):
        known.update(x.get('slug', '') for x in g if isinstance(x, dict))
for f in glob.glob(os.path.join(ROOT, 'inc/glossary-data/*.json')):
    for e in json.load(open(f, encoding='utf-8')):
        if isinstance(e, dict) and e.get('slug'):
            known.add(e['slug'])
known.update(['glossary', 'memes', 'sources-and-standards', 'reading-order'])

BOOKS = ('Genesis|Exodus|Leviticus|Numbers|Deuteronomy|Joshua|Judges|Ruth|Samuel|Kings|Chronicles|Ezra|'
         'Nehemiah|Esther|Job|Psalms?|Proverbs|Ecclesiastes|Song of Solomon|Isaiah|Jeremiah|Lamentations|'
         'Ezekiel|Daniel|Hosea|Joel|Amos|Obadiah|Jonah|Micah|Nahum|Habakkuk|Zephaniah|Haggai|Zechariah|'
         'Malachi|Matthew|Mark|Luke|John|Acts|Romans|Corinthians|Galatians|Ephesians|Philippians|'
         'Colossians|Thessalonians|Timothy|Titus|Philemon|Hebrews|James|Peter|Jude|Revelation|Sirach')
VAGUE = re.compile(r"(?<!the )(?<!The )\b(?:many|some|most|several|other|modern)?\s*(?:scholars|experts|historians|researchers|studies|"
                   r"academics|commentators)\s+(?:say|said|agree|argue|claim|hold|believe|show|suggest|"
                   r"note|maintain|think)\b|\bit is (?:said|claimed|widely|generally|often|believed)\b|"
                   r"\beveryone (?:knows|agrees)\b", re.I)
FILLER = re.compile(r"\b(?:in conclusion|it is important to note|it is worth noting|needless to say|"
                    r"at the end of the day|when it comes to|in today's world|plays a crucial role|"
                    r"a testament to|in summary|first and foremost|last but not least|"
                    r"it goes without saying|the fact of the matter)\b", re.I)
FRESH = re.compile(r"\b(?:recently|currently|nowadays|these days|this year|last year|at present|"
                   r"at the time of writing|in recent years)\b", re.I)


def text(s):
    return html.unescape(re.sub(r'<[^>]+>', '', s)).strip()


def unquoted(s):
    """Text outside quotation marks: a quotation keeps its own wording."""
    return re.sub(r'"[^"]*"|“[^”]*”', '', s)


def blocks(c):
    out = []
    for m in re.finditer(r'<(p|h[2-6]|li|figcaption|blockquote)\b[^>]*>(.*?)</\1>', c, re.S):
        out.append((m.group(1), m.group(2)))
    return out


findings = defaultdict(list)
paras = {}
stats = {}

for path in sorted(glob.glob(os.path.join(ROOT, 'content', '*.json'))):
    slug = os.path.basename(path)[:-5]
    c = json.load(open(path, encoding='utf-8'))['content']
    notes_at = None
    for m in re.finditer(r'<h[2-4][^>]*>Notes</h[2-4]>', c):
        notes_at = m.start()
    body = c[:notes_at] if notes_at else c
    notes = re.findall(r'<li>(.*?)</li>', c[notes_at:], re.S) if notes_at else []
    bl = blocks(body)
    ps = [b for t, b in bl if t == 'p']
    words = sum(len(text(p).split()) for p in ps)
    stats[slug] = {'words': words}

    def add(cq, sev, msg):
        findings[slug].append({'check': cq, 'severity': sev, 'issue': msg})

    # CQ-02 answer first: the opening before the first entry or heading.
    first = re.split(r'<!-- wp:bestofislam/entry|<h2', body, maxsplit=1)[0]
    intro = ' '.join(text(p) for p in re.findall(r'<p\b[^>]*>(.*?)</p>', first, re.S))
    if len(intro.split()) > 180:
        add('CQ-02', 'low', 'opening runs to %d words before the first entry; check that the answer comes in the first 100' % len(intro.split()))

    # CQ-12 structure: long paragraphs.
    for p in ps:
        n = len(text(p).split())
        if n > 150:
            add('CQ-12', 'low', 'paragraph of %d words: "%s..."' % (n, text(p)[:70]))

    # CQ-15 / CQ-29 citations: notes that name no source a reader can find.
    for i, n in enumerate(notes, 1):
        if '<a ' not in n and '<em>' not in n and not re.search(r'\d', n):
            add('CQ-29', 'high', 'note %d gives no link, title or locator: "%s"' % (i, text(n)[:90]))
    if words > 400 and not notes:
        add('CQ-15', 'high', 'no Notes list in an article of %d words' % words)

    # CQ-16 internal links.
    internal = re.findall(r'href="/([^"/]+)/"', body)
    for s in internal:
        if s not in known:
            add('CQ-16', 'high', 'internal link to unknown address /%s/' % s)
    if len(set(internal)) < 2:
        add('CQ-16', 'low', 'only %d internal link(s) to other articles' % len(set(internal)))
    for u in re.findall(r'href="(http://[^"]+)"', c):
        add('CQ-16', 'low', 'insecure link %s' % u)

    # Unlinked scripture references in the body (CQ-15).
    for t, b in bl:
        plain = re.sub(r'<a\b[^>]*>.*?</a>', '', b, flags=re.S)
        plain = re.sub(r'<[^>]+>', '', plain)
        for m in re.finditer(r'\b(?:[123] )?(?:%s) \d+:\d+' % BOOKS, plain):
            add('CQ-15', 'medium', 'unlinked Bible reference "%s"' % m.group(0))
        for m in re.finditer(r'\((?:Quran |Q\.? ?)?(\d{1,3}):(\d{1,3})\)', plain):
            # A bare (19:28) after a Bible quotation, or a volume and page
            # after a book title, is no Quran reference.
            before = plain[max(0, m.start() - 160):m.start()]
            if re.search(r'\b(?:%s)\b' % BOOKS, before) or re.search(r'</em>\s*$', b[:b.find(m.group(0))] if m.group(0) in b else ''):
                continue
            if int(m.group(1)) <= 114:
                add('CQ-15', 'medium', 'unlinked Quran reference "%s"' % m.group(0))

    # CQ-27 claim precision: an unnamed authority with no note in the paragraph.
    for p in ps:
        if VAGUE.search(text(p)) and '<sup' not in p and '<a ' not in p:
            add('CQ-27', 'high', 'unnamed authority without a source: "%s"' % VAGUE.search(text(p)).group(0).strip())

    # CQ-26 filler.
    for t, b in bl:
        for m in FILLER.finditer(unquoted(text(b))):
            add('CQ-26', 'medium', 'filler phrase "%s"' % m.group(0))

    # CQ-28 freshness wording that dates without a date.
    for p in ps:
        for m in FRESH.finditer(unquoted(text(p))):
            if not re.search(r'\b(19|20)\d\d\b', text(p)):
                add('CQ-28', 'low', 'undated time word "%s": "%s..."' % (m.group(0), text(p)[:60]))

    # CQ-17 images.
    for img in re.findall(r'<img\b[^>]*>', c):
        alt = re.search(r'alt="([^"]*)"', img)
        if not alt or len(alt.group(1).strip()) < 8:
            add('CQ-17', 'medium', 'image without useful alt text')
    if c.count('<figure') > c.count('<figcaption'):
        add('CQ-17', 'low', '%d figure(s) without a caption' % (c.count('<figure') - c.count('<figcaption')))

    # CQ-19 metadata.
    m = meta.get(slug, {})
    ex = m.get('excerpt', '')
    if not ex:
        add('CQ-19', 'high', 'no excerpt (meta description)')
    elif not 70 <= len(ex) <= 160:
        add('CQ-19', 'medium', 'excerpt is %d characters (aim 70 to 160)' % len(ex))

    for p in ps:
        t = re.sub(r'\W+', ' ', text(p).lower()).strip()
        if len(t.split()) >= 25:
            paras.setdefault(t, []).append(slug)

# CQ-05 / CQ-37 duplicated paragraphs across articles.
for t, slugs in paras.items():
    if len(set(slugs)) > 1:
        for s in sorted(set(slugs)):
            others = sorted(set(slugs) - {s})
            findings[s].append({'check': 'CQ-05', 'severity': 'high',
                                'issue': 'paragraph repeated in %s: "%s..."' % (', '.join(others), t[:60])})

SEV = {'critical': 25, 'high': 10, 'medium': 4, 'low': 1}
rows = []
for slug in sorted(stats):
    f = findings.get(slug, [])
    pen = sum(SEV[x['severity']] for x in f)
    rows.append((max(0, 100 - pen), slug, f))
rows.sort()

if '--json' in sys.argv:
    out = sys.argv[sys.argv.index('--json') + 1]
    json.dump({'coverage': 'mechanical checks only; CQ-03, 06, 08, 13, 23, 25, 33 need a reader and are unverified',
               'articles': [{'slug': s, 'mechanical_score': sc, 'words': stats[s]['words'], 'findings': f}
                            for sc, s, f in rows]},
              open(out, 'w', encoding='utf-8'), indent=1, ensure_ascii=False)

bycheck = defaultdict(int)
for _, _, f in rows:
    for x in f:
        bycheck[x['check']] += 1
print('Articles: %d; with findings: %d' % (len(rows), sum(1 for r in rows if r[2])))
for k in sorted(bycheck):
    print('  %s: %d' % (k, bycheck[k]))
print('Lowest mechanical scores:')
for sc, s, f in rows[:15]:
    print('  %3d  %s (%d findings)' % (sc, s, len(f)))
