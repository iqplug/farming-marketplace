#!/usr/bin/env python3
"""SEO fixes from the December 2026 audit (v11): titles that fit, real server-rendered copy on the content pages,
category landing pages, /faq with FAQPage data, breadcrumbs, Organization address, sitemap, /world/ canonical,
and no placeholder company number. Needs the seeded local database and Playwright for the last block.
Usage: python3 tests/seo_v11.py http://127.0.0.1:8110"""
import sys, re, json, html as H, urllib.request, urllib.error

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
    print(('PASS ' if ok else 'FAIL ') + name + ('' if ok else ' ' + str(detail)[:300]))
    if not ok: fails.append(name)

def title(b): m = re.search(r'<title>(.*?)</title>', b, re.S); return H.unescape(m.group(1).strip()) if m else ''
def desc(b): m = re.search(r'<meta name="description" content="([^"]*)"', b); return H.unescape(m.group(1)) if m else ''
def root(b): m = re.search(r'<div id="root">(.*?)</div>\s*<script', b, re.S); return m.group(1) if m else ''
def words(fragment): return len(re.findall(r'\w{2,}', H.unescape(re.sub(r'<[^>]+>', ' ', fragment))))
def ld_types(b):
    out = []
    for blob in re.findall(r'<script type="application/ld\+json">(.*?)</script>', b, re.S):
        try: d = json.loads(blob)
        except Exception: continue
        for x in (d if isinstance(d, list) else [d]):
            out.append(x)
    return out

# ── titles fit in results (Google cuts at about 60 characters) ──
s, b, _ = get('/')
check('home title at most 60 characters', 0 < len(title(b)) <= 60, (len(title(b)), title(b)))
org = [x for x in ld_types(b) if x.get('@type') == 'Organization']
o = org[0] if org else {}
check('Organization has the Ibadan address and phone', 'Ibadan' in json.dumps(o.get('address', '')) and o.get('telephone', '').startswith('+234'), o)

s, b, _ = get('/shop')
check('shop title names products and fits', 'IQP' in title(b) and len(title(b)) <= 60 and re.search(r'gari|yam|palm oil', title(b), re.I), title(b))
cat_links = sorted(set(re.findall(r'href="/shop/([a-z0-9-]+)"', root(b))))
check('shop links to category pages', len(cat_links) >= 3, cat_links)

# ── category landing pages ──
cats = {}
for slug in cat_links:
    s, b, _ = get('/shop/' + slug); cats[slug] = (s, b)
check('every linked category page answers 200', all(v[0] == 200 for v in cats.values()), {k: v[0] for k, v in cats.items()})
if cats:
    slug, (s, b) = next(iter(cats.items()))
    r = root(b)
    check('category canonical', ('<link rel="canonical" href="http') in b and ('/shop/' + slug + '"') in b)
    check('category one h1', r.count('<h1') == 1, r.count('<h1'))
    check('category lists products', '/product/' in r, r[:200])
    check('category title fits', 'IQP' in title(b) and len(title(b)) <= 60, title(b))
    check('category description mentions escrow', 'escrow' in desc(b).lower(), desc(b))
    bc = [x for x in ld_types(b) if x.get('@type') == 'BreadcrumbList']
    check('category has BreadcrumbList', bc and len(bc[0]['itemListElement']) == 3, bc)
    check('category is indexable', 'noindex' not in b)
s, b, _ = get('/shop/no-such-category')
check('unknown category 404', s == 404, s)
check('category with no active products is noindex', all('noindex' in get('/shop/' + c)[1] for c in ['grains', 'legumes', 'oils', 'fruits']))
# "Fruits" must not pull in "Vegetables & Fruits" (name LIKE match)
s, b, _ = get('/shop/fruits')
check('fruits page holds only the Fruits category', '/product/' not in root(b), root(b)[:300])

# ── product pages ──
s, pb, _ = get('/api/marketplace.php?action=products&listing=company')
prods = json.loads(pb).get('products', [])
p = prods[0]
s, b, _ = get('/product/' + p['slug'])
check('product title carries the unit', p['unit'] in title(b) and len(title(b)) <= 70, title(b))
bc = [x for x in ld_types(b) if x.get('@type') == 'BreadcrumbList']
check('product has BreadcrumbList (with its category when the category has a page)', bc and len(bc[0]['itemListElement']) in (3, 4) and (len(bc[0]['itemListElement']) == 3 or '/shop/' in json.dumps(bc[0])), bc)
pr = [x for x in ld_types(b) if x.get('@type') == 'Product']
check('product schema has brand and sku-free offer url', pr and pr[0].get('brand', {}).get('name') and pr[0]['offers'].get('url'), pr[:1])

# ── content pages: real copy, unique descriptions ──
seen = {}
for path in ['/journey', '/export', '/contact', '/terms', '/privacy', '/ai']:
    s, b, _ = get(path)
    r = root(b)
    check('%s has real server copy (80+ words)' % path, s == 200 and words(r) >= 80, (s, words(r)))
    check('%s one h1' % path, r.count('<h1') == 1, r.count('<h1'))
    d = desc(b)
    check('%s description is not the template' % path, ' on IQP Farms Marketplace, the Nigerian farm produce marketplace' not in d and len(d) >= 70, d)
    seen[path] = d
check('content descriptions unique', len(set(seen.values())) == len(seen), seen)
s, b, _ = get('/terms')
check('no placeholder company number on terms', '1234567' not in b)
check('terms show the real RC number', 'RC 7644514' in root(b), root(b)[:200])
check('Organization carries the RC number', '7644514' in json.dumps(o), o.get('identifier'))
bundles = ['/' + x for x in re.findall(r'src="(assets/app/[^"]+\.js)"', b)]
check('no placeholder company number in the app bundle', bundles and all('1234567' not in get(x)[1] for x in bundles), bundles)

# ── FAQ ──
s, b, _ = get('/faq')
r = root(b)
check('/faq 200', s == 200, s)
fq = [x for x in ld_types(b) if x.get('@type') == 'FAQPage']
check('/faq has FAQPage with 6+ questions', fq and len(fq[0]['mainEntity']) >= 6, fq[:1])
if fq:
    qs = [q['name'] for q in fq[0]['mainEntity']]
    check('every FAQ question is on the page', all(H.escape(q, quote=False) in r or q in r for q in qs), qs)
check('/faq canonical and one h1', '/faq"' in b and r.count('<h1') == 1)
s, _, h = get('/faq.php')
check('/faq.php 301 -> /faq', s == 301 and (h.get('Location') or '').endswith('/faq'), (s, h.get('Location')))

# ── sitemap ──
s, b, _ = get('/sitemap.xml')
locs = re.findall(r'<loc>([^<]+)</loc>', b)
check('sitemap has /faq, not /faq.php', any(l.endswith('/faq') for l in locs) and not any('faq.php' in l for l in locs))
check('sitemap has category pages with products', any(re.search(r'/shop/' + re.escape(cat_links[0]) + '$', l) for l in locs) if cat_links else False)
check('sitemap leaves out empty categories', not any(l.endswith('/shop/grains') for l in locs))
check('sitemap drops /world/ (canonical is /farm-world)', not any(l.endswith('/world/') for l in locs))
check('every sitemap url has lastmod', b.count('<lastmod>') == len(locs), (b.count('<lastmod>'), len(locs)))

s, b, _ = get('/world/')
check('/world/ canonical points at /farm-world', re.search(r'<link rel="canonical" href="[^"]*/farm-world"', b) is not None)

# ── the app keeps the new pages (no NotFound after it loads) ──
try:
    from playwright.sync_api import sync_playwright
    with sync_playwright() as pw:
        br = pw.chromium.launch(); pg = br.new_page(); errs = []
        pg.on('pageerror', lambda e: errs.append(str(e)))
        for path, needle in ([('/shop/' + cat_links[0], None)] if cat_links else []) + [('/faq', 'escrow')]:
            pg.goto(BASE + path, wait_until='networkidle'); pg.wait_for_timeout(600)
            t = pg.inner_text('#main') if pg.query_selector('#main') else pg.inner_text('body')
            check('app shows %s (not "Page not found")' % path, 'Page not found' not in t and (needle is None or needle in t.lower()), t[:200])
            check('address stays %s' % path, pg.evaluate('location.pathname') == path, pg.evaluate('location.pathname'))
        if cat_links:
            pg.goto(BASE + '/shop/' + cat_links[0], wait_until='networkidle'); pg.wait_for_timeout(600)
            chosen = pg.evaluate("() => [...document.querySelectorAll('button')].filter(b => getComputedStyle(b).borderColor.includes('18, 99, 58') || b.getAttribute('aria-pressed') === 'true').map(b => b.textContent)")
            check('category page opens with that category picked', any(x and x != 'all' for x in chosen), chosen)
        check('no script errors', not errs, errs[:3])
        br.close()
except ImportError:
    print('SKIP browser checks (no Playwright)')

print('\n%s' % ('all passed' if not fails else '%d failed: %s' % (len(fails), ', '.join(fails))))
sys.exit(1 if fails else 0)
