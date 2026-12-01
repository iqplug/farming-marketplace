#!/usr/bin/env python3
"""Real page addresses + server-rendered HTML (Stage 2, S2-3). No dependencies.
Usage: python3 tests/seo_urls.py http://127.0.0.1:8110   (needs the seeded local database)"""
import sys, re, json, urllib.request, urllib.error

BASE = (sys.argv[1] if len(sys.argv) > 1 else 'http://127.0.0.1:8110').rstrip('/')
fails = []

class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *a, **k): return None
op = urllib.request.build_opener(NoRedirect)

def get(path):
    try:
        r = op.open(BASE + path, timeout=20); return r.status, r.read().decode('utf-8', 'replace'), r.headers
    except urllib.error.HTTPError as e:
        return e.code, e.read().decode('utf-8', 'replace'), e.headers

def check(name, ok, detail=''):
    print(('PASS ' if ok else 'FAIL ') + name + ('' if ok else ' ' + str(detail)[:200]))
    if not ok: fails.append(name)

def title(html):
    m = re.search(r'<title>(.*?)</title>', html, re.S); return m.group(1).strip() if m else ''

def root(html):
    m = re.search(r'<div id="root">(.*?)</div>\s*<script', html, re.S); return m.group(1) if m else ''

s, b, _ = get('/api/marketplace.php?action=products&listing=company')
prods = json.loads(b).get('products', [])
check('products have slugs', prods and all(p.get('slug') for p in prods), prods[:1])
p = dict({'slug': 'x', 'name': 'x'}, **(prods[0] if prods else {}))

s, b, _ = get('/api/blog.php?action=list')
posts = json.loads(b).get('posts', []) if s == 200 else []
check('blog api lists published posts', s == 200 and len(posts) >= 1, (s, b[:120]))
post = posts[0] if posts else {'slug': 'x', 'title': 'x'}

s, b, _ = get('/api/rfq.php?action=list')
rfqs = json.loads(b).get('rfqs', [])

pages = {'/': None, '/shop': None, '/b2b': None, '/blog': None, '/farm-world': None,
         '/product/' + p['slug']: p['name'], '/blog/' + post['slug']: post['title']}
if rfqs: pages['/rfq/%d' % rfqs[0]['id']] = rfqs[0]['title']
titles = {}
for path, must in pages.items():
    s, b, h = get(path)
    check('200 ' + path, s == 200, s)
    t = title(b); titles[path] = t
    check('title ' + path, bool(t) and 'IQP' in t, t)
    check('description ' + path, re.search(r'<meta name="description" content="[^"]{30,}', b) is not None)
    check('canonical ' + path, ('<link rel="canonical" href="' + 'http') in b and (path.rstrip('/') + '"') in b if path != '/' else '<link rel="canonical"' in b)
    check('og:title ' + path, '<meta property="og:title"' in b)
    check('server content in #root ' + path, len(re.sub(r'<[^>]+>', '', root(b)).strip()) > 40, root(b)[:120])
    if must:
        import html as H
        check('name in server HTML ' + path, H.escape(must, quote=False) in root(b) or must in root(b), must)
    check('one h1 ' + path, root(b).count('<h1') == 1, root(b).count('<h1'))
check('titles unique', len(set(titles.values())) == len(titles), titles)

for old, new in [('/?tab=shop', '/shop'), ('/?tab=marketplace', '/b2b'), ('/index.html?tab=blog', '/blog'),
                 ('/?tab=order-detail&ref=IQP-1', '/orders/IQP-1'), ('/products.php?slug=' + p['slug'], '/product/' + p['slug']),
                 ('/blog.php', '/blog'), ('/?tab=login', '/login'), ('/?tab=order-detail&pay=paid', '/orders?pay=paid')]:
    s, _, h = get(old)
    loc = (h.get('Location') or '')
    check('301 %s -> %s' % (old, new), s == 301 and loc.endswith(new), (s, loc))

s, b, _ = get('/product/no-such-thing-zz')
check('unknown product 404', s == 404, s)
check('unknown product has noindex', 'noindex' in b)
s, b, _ = get('/some/unknown/path')
check('unknown path 404', s == 404, s)
s, b, _ = get('/orders/IQP-2026-000001')
check('order page 200 shell', s == 200, s)
check('order page noindex', 'noindex' in b)
check('order page reveals nothing', 'IQP-2026-000001' not in root(b))
s, b, _ = get('/messages')
check('messages noindex', s == 200 and 'noindex' in b, s)
s, b, _ = get('/login')
check('login shell 200', s == 200, s)
s, b, _ = get('/?reset_token=abc')
check('reset link still works', s == 200, s)

s, b, _ = get('/sitemap.xml')
check('sitemap lists /product/', ('/product/' + p['slug']) in b, b[:200])
check('sitemap lists /blog/', ('/blog/' + post['slug']) in b)
check('sitemap uses new shop url', '/shop<' in b and 'products.php' not in b)

for asset_path in ['/shop', '/product/' + p['slug']]:
    s, b, _ = get(asset_path)
    check('base href on ' + asset_path, '<base href="/">' in b)

print('\n%s' % ('all passed' if not fails else '%d failed: %s' % (len(fails), ', '.join(fails))))
sys.exit(1 if fails else 0)
