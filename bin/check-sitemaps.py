#!/usr/bin/env python3
"""
Audits the XML sitemaps of a running site against what the site publishes.

It only reads public addresses, so it is safe on the live site. It never runs
on a visitor's request: start it by hand, before and after a release.

    python3 bin/check-sitemaps.py https://bestofislam.org --out audit/after
    python3 bin/check-sitemaps.py https://bestofislam.org --out audit/after --before audit/before.json
    python3 bin/check-sitemaps.py https://bestofislam.org --pages none     # sitemaps and inventory only

The sitemap files are found through the index, never from a list here, and the
expected addresses come from three places: the public REST API (posts and
pages), the reader's Sitemap page, and the Glossary with its letter pages.

--pages all    request every address and read its status, redirect, canonical
               link and robots directive (the default)
--pages N      request N addresses, spread evenly, and list the rest as untested
--pages none   request none

Writes OUT.csv and OUT.json. Exit code 0: no material defect. 1: at least one.
2: the sitemap index or the inventory could not be read.
"""
import argparse
import collections
import csv
import html
import json
import re
import sys
import threading
import time
import urllib.error
import urllib.parse
import urllib.request
import xml.etree.ElementTree as ET
from concurrent.futures import ThreadPoolExecutor

NS = {'s': 'http://www.sitemaps.org/schemas/sitemap/0.9'}
AGENT = 'sitemap-check/1.0'


class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *args, **kwargs):
        return None


class Client:
    """
    Requests spaced to a fixed rate, with a timeout and two retries. When the
    server slows down the spacing grows with it, and after six requests in a
    row without an answer the rest are left untested: a small host, or the
    firewall in front of it, must not be pushed.
    """

    def __init__(self, rate, timeout):
        self.gap = self.floor = 1.0 / rate
        self.timeout = timeout
        self.next = 0.0
        self.lock = threading.Lock()
        self.silent = 0
        self.opener = urllib.request.build_opener(NoRedirect)

    def get(self, url):
        """(status, headers, text). Status 0 means no answer."""
        error = ''
        for attempt in range(3):
            with self.lock:
                if self.silent >= 6:
                    return 0, {'error': 'not asked: the site had stopped answering'}, ''
                wait = self.next - time.monotonic()
                self.next = max(self.next, time.monotonic()) + self.gap
            began = time.monotonic() + max(0, wait)
            if wait > 0:
                time.sleep(wait)
            try:
                request = urllib.request.Request(url, headers={'User-Agent': AGENT})
                with self.opener.open(request, timeout=self.timeout) as r:
                    answer = r.status, r.headers, r.read().decode('utf-8', 'replace')
                self.silent = 0
                self.gap = max(self.floor, min(5.0, (time.monotonic() - began) / 3))
                return answer
            except urllib.error.HTTPError as e:
                if e.code < 500 and e.code != 429:
                    self.silent = 0
                    return e.code, e.headers, ''
                error = e.code
            except Exception as e:  # noqa: BLE001 -- any network fault is retried, then reported as untested.
                error = type(e).__name__
            self.silent += 1
            time.sleep(4 * (attempt + 1))
        return 0, {'error': str(error)}, ''


def clean(url):
    return html.unescape(url).split('#')[0].strip()


def read_sitemaps(client, base):
    status, headers, text = client.get(base + '/sitemap_index.xml')
    if status in (301, 302, 404):
        status, headers, text = client.get(base + '/wp-sitemap.xml')
    if status != 200:
        raise RuntimeError('the sitemap index answered %s' % (status or headers.get('error')))
    index = []
    for node in ET.fromstring(text).findall('s:sitemap', NS):
        index.append((node.findtext('s:loc', '', NS).strip(), node.findtext('s:lastmod', '', NS).strip()))

    def child(item):
        status, headers, text = client.get(item[0])
        if status != 200:
            return item, None, status
        rows = [(u.findtext('s:loc', '', NS).strip(), u.findtext('s:lastmod', '', NS).strip())
                for u in ET.fromstring(text).findall('s:url', NS)]  # Image locations live in their own namespace.
        return item, rows, status

    with ThreadPoolExecutor(2) as pool:
        return list(pool.map(child, index))


def read_rest(client, base, kind):
    rows, page = {}, 1
    while True:
        status, headers, text = client.get('%s/wp-json/wp/v2/%s?per_page=100&page=%d&orderby=id&order=asc&_fields=id,link,date_gmt,modified_gmt,status' % (base, kind, page))
        if status != 200:
            return rows if page > 1 and status == 400 else None
        for p in json.loads(text):
            rows[clean(p['link'])] = {'id': p['id'], 'type': kind[:-1], 'status': p['status'],
                                      'mod': max(p['modified_gmt'], p['date_gmt'])}
        if page >= int(headers.get('X-WP-TotalPages') or 1):
            return rows
        page += 1


def links(text, base):
    found = (urllib.parse.urljoin(base + '/', clean(u)) for u in re.findall(r'<a\s[^>]*href="([^"]+)"', text))
    return [u for u in found if u.startswith(base + '/')]


def read_directories(client, base):
    """Articles on the reader's Sitemap page, entries in the Glossary, its letter pages and the category pages."""
    _, _, text = client.get(base + '/sitemap/')
    main = text[text.find('<main'):text.find('</main>')] if '<main' in text else text
    reader, archives = set(), set()
    for u in links(main, base):
        path = u[len(base) + 1:]
        if re.match(r'(category|topic|tag|author)/', path):
            archives.add(u)
        elif re.fullmatch(r'[^/?]+/', path):
            reader.add(u)
    _, _, text = client.get(base + '/glossary/')
    letters = sorted(set(u for u in links(text, base) if re.search(r'/glossary/\?letter=[^&]+$', u)))
    entries = set()
    with ThreadPoolExecutor(2) as pool:
        for _, _, page in pool.map(client.get, letters):
            entries |= set(u for u in links(page, base) if re.fullmatch(re.escape(base) + r'/glossary/[^/?]+/', u))
    return reader, entries, letters, archives


def read_page(client, url):
    status, headers, text = client.get(url)
    head = text[:text.find('</head>')] if '</head>' in text else text[:60000]
    row = {'http': status or '', 'redirect': '', 'canonical': '', 'robots': ''}
    if status == 0:
        row['error'] = headers.get('error', '')
    if 300 <= status < 400:
        row['redirect'] = urllib.parse.urljoin(url, headers.get('Location') or '')
    m = re.search(r'<link[^>]+rel=["\']canonical["\'][^>]*href=["\']([^"\']+)', head)
    row['canonical'] = clean(m.group(1)) if m else ''
    robots = [m for m in re.findall(r'<meta[^>]+name=["\']robots["\'][^>]*content=["\']([^"\']+)', head)]
    if headers.get('X-Robots-Tag'):
        robots.append('header: ' + headers.get('X-Robots-Tag'))
    row['robots'] = ' | '.join(robots)
    return row


def day(value):
    """A date to the second, without its offset; every source here is UTC."""
    return value[:19]


def main():
    ap = argparse.ArgumentParser(description='Audit the XML sitemaps of a running site.')
    ap.add_argument('base')
    ap.add_argument('--out', default='sitemap-audit')
    ap.add_argument('--before', help='JSON report of an earlier run, for the comparison')
    ap.add_argument('--pages', default='all')
    ap.add_argument('--rate', type=float, default=1.0, help='most requests a second (default 1)')
    ap.add_argument('--timeout', type=float, default=40.0)
    a = ap.parse_args()
    base = a.base.rstrip('/')
    client = Client(a.rate, a.timeout)
    started = time.strftime('%Y-%m-%dT%H:%M:%SZ', time.gmtime())

    try:
        children = read_sitemaps(client, base)
    except (RuntimeError, ET.ParseError) as e:
        print('Cannot read the sitemap index: %s' % e)
        return 2

    where = collections.defaultdict(list)
    lastmod = {}
    defects = []
    for (loc, index_date), rows, status in children:
        name = loc.rsplit('/', 1)[-1]
        if rows is None:
            defects.append(('child sitemap does not load', loc, 'HTTP %s' % status))
            continue
        for url, mod in rows:
            where[clean(url)].append(name)
            lastmod[clean(url)] = mod
        newest = max([day(m) for _, m in rows if m] or [''])
        if newest and day(index_date) < newest:
            defects.append(('index date older than its file', loc, '%s in the index, %s in the file' % (day(index_date), newest)))

    posts, pages = read_rest(client, base, 'posts'), read_rest(client, base, 'pages')
    reader, entries, letters, archives = read_directories(client, base)
    if not (posts and pages) and not (reader and entries):
        print('Cannot read the published inventory from the REST API or the reader directories')
        return 2
    known = dict(pages or {})
    known.update(posts or {})
    gloss = base + '/glossary/'
    expected = set(known) | reader | entries
    every = sorted(expected | set(where))

    if a.pages == 'none':
        asked = []
    elif a.pages == 'all':
        asked = every + letters + sorted(archives - set(every))
    else:
        n = max(1, int(a.pages))
        asked = every[::max(1, len(every) // n)][:n]
    results = {}
    if asked:
        with ThreadPoolExecutor(3) as pool:
            for url, row in zip(asked, pool.map(lambda u: read_page(client, u), asked)):
                results[url] = row

    old, earlier = {}, {}
    if a.before:
        with open(a.before, encoding='utf-8') as f:
            report = json.load(f)
        earlier = report['summary']
        old = {r['url'].replace(report['site'], base, 1): r for r in report['urls']}

    table, untested, excluded = [], [], []
    for url in sorted(set(every) | set(old)):
        info, page = known.get(url, {}), results.get(url, {})
        count = len(where.get(url, []))
        kind = ('glossary entry' if url.startswith(gloss) and url != gloss else
                info.get('type') or ('front page' if url == base + '/' else 'article' if url in reader else 'archive' if count else 'unknown'))
        kind = 'article' if kind == 'post' else kind
        issues = []
        tested = bool(page) and page['http'] != ''
        if not tested and a.pages != 'none':
            untested.append(url)
        noindex = 'noindex' in page.get('robots', '').lower()
        elsewhere = bool(page.get('canonical')) and page['canonical'] != url
        gone = tested and page['http'] != 200
        eligible = not (noindex or elsewhere or gone) and (url in expected or count > 0)
        if count > 1:
            issues.append('listed %d times' % count)
        if count and page.get('redirect'):
            issues.append('listed but redirects')
        elif count and gone:
            issues.append('listed but answers %s' % page['http'])
        if count and noindex:
            issues.append('listed but noindex')
        if count and elsewhere:
            issues.append('listed but canonical elsewhere')
        if not count and eligible and url in expected:
            issues.append('missing from the sitemaps')
        if not count and not eligible and url in expected:
            excluded.append((url, 'noindex' if noindex else 'canonical elsewhere' if elsewhere else 'answers %s' % page['http']))
        if count and info.get('mod') and lastmod.get(url) and day(lastmod[url]) != day(info['mod']):
            issues.append('sitemap date %s, record date %s' % (day(lastmod[url]), day(info['mod'])))
        before = old.get(url, {})
        table.append({
            'url': url, 'type': kind, 'id': info.get('id', ''), 'publication': info.get('status', '' if not known else 'not published'),
            'http': page.get('http', ''), 'redirect': page.get('redirect', ''), 'canonical': page.get('canonical', ''), 'robots': page.get('robots', ''),
            'eligible': 'yes' if eligible else 'no', 'count': count, 'files': where.get(url, []), 'lastmod': lastmod.get(url, ''),
            'issues': issues, 'before_count': before.get('count', ''), 'before_issues': before.get('issues', []), 'tested': tested,
        })
        defects += [(i.split(' date ')[0] if i.startswith('sitemap date') else re.sub(r'\d+ times', 'more than once', i), url, i) for i in issues]
    excluded += [(u, 'letter page of the Glossary; each entry on it is listed') for u in letters if u not in where]
    excluded += [(u, 'archive left out in the Rank Math settings') for u in sorted(archives) if u not in where]

    flat = sum(len(v) for v in where.values())
    summary = collections.OrderedDict([
        ('child sitemap files', len(children)),
        ('page locations', flat),
        ('distinct addresses', len(where)),
        ('duplicated addresses', sum(1 for v in where.values() if len(v) > 1)),
        ('published articles', sum(1 for r in table if r['type'] == 'article' and r['eligible'] == 'yes')),
        ('missing articles', sum(1 for r in table if r['type'] == 'article' and 'missing from the sitemaps' in r['issues'])),
        ('published glossary entries', sum(1 for r in table if r['type'] == 'glossary entry' and r['eligible'] == 'yes')),
        ('missing glossary entries', sum(1 for r in table if r['type'] == 'glossary entry' and 'missing from the sitemaps' in r['issues'])),
        ('missing other pages', sum(1 for r in table if r['type'] not in ('article', 'glossary entry') and 'missing from the sitemaps' in r['issues'])),
        ('listed but redirecting', sum(1 for r in table if 'listed but redirects' in r['issues'])),
        ('listed but not published', sum(1 for r in table if r['count'] and r['publication'] == 'not published' and r['type'] == 'glossary entry')),
        ('listed but noindex', sum(1 for r in table if 'listed but noindex' in r['issues'])),
        ('listed but canonical elsewhere', sum(1 for r in table if 'listed but canonical elsewhere' in r['issues'])),
        ('stale index dates', sum(1 for d in defects if d[0].startswith('index date'))),
        ('stale entry dates', sum(1 for d in defects if d[0] == 'sitemap')),
        ('addresses requested', len(results)),
        ('untested', len(untested)),
    ])
    with open(a.out + '.json', 'w', encoding='utf-8') as f:
        json.dump({'site': base, 'started': started, 'summary': summary, 'urls': table,
                   'sitemaps': [{'file': loc, 'lastmod': d, 'entries': len(rows or [])} for (loc, d), rows, _ in children],
                   'defects': [{'kind': k, 'url': u, 'detail': d} for k, u, d in defects],
                   'excluded': [{'url': u, 'reason': r} for u, r in excluded], 'untested': untested}, f, ensure_ascii=False, indent=1)
        f.write('\n')
    with open(a.out + '.csv', 'w', encoding='utf-8', newline='') as f:
        w = csv.writer(f)
        w.writerow(['URL', 'Content type', 'WordPress ID', 'Publication status', 'HTTP status', 'Redirect destination', 'Canonical URL', 'Robots directives', 'Sitemap eligibility',
                    'Original sitemap occurrences', 'Final sitemap occurrences', 'Sitemap files', 'Last modification', 'Original issue', 'Remaining issues', 'Requested'])
        for r in table:
            first = a.before is None
            w.writerow([r['url'], r['type'], r['id'], r['publication'], r['http'], r['redirect'], r['canonical'], r['robots'], r['eligible'],
                        r['count'] if first else r['before_count'], '' if first else r['count'], ' '.join(r['files']), r['lastmod'],
                        '; '.join(r['issues'] if first else r['before_issues']), '' if first else '; '.join(r['issues']), 'yes' if r['tested'] else 'no'])

    for key, value in summary.items():
        print('%-34s %s%s' % (key, '%8s -> ' % earlier.get(key, '?') if earlier else '', value))
    kinds = collections.Counter(d[0] for d in defects)
    for kind, n in kinds.most_common():
        print('DEFECT  %-32s %d, such as %s' % (kind, n, next(d[1] for d in defects if d[0] == kind)))
    print('FAIL: %d defects' % len(defects) if defects else 'OK: every eligible address is listed once')
    return 1 if defects else 0


if __name__ == '__main__':
    sys.exit(main())
