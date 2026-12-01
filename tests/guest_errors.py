#!/usr/bin/env python3
"""Guests and crash screen (Stage 2, S2-4). Needs Python Playwright + Chromium and the seeded local site.
Usage: python3 tests/guest_errors.py http://127.0.0.1:8110"""
import sys, json, urllib.request
from playwright.sync_api import sync_playwright

B = (sys.argv[1] if len(sys.argv) > 1 else 'http://127.0.0.1:8110').rstrip('/')
fails = []
def check(name, ok, detail=''):
    print(('PASS ' if ok else 'FAIL ') + name + ('' if ok else ' ' + str(detail)[:300]))
    if not ok: fails.append(name)

prods = json.loads(urllib.request.urlopen(B + '/api/marketplace.php?action=products&listing=company').read())['products']
p = next(x for x in prods if x.get('stock', 0) > 0 and x.get('slug'))

with sync_playwright() as pw:
    br = pw.chromium.launch()
    ctx = br.new_context(viewport={'width': 390, 'height': 844})
    pg = ctx.new_page()
    bad, calls = [], []
    pg.on('response', lambda r: (r.status >= 400 and bad.append((r.status, r.url))))
    pg.on('request', lambda r: calls.append(r.url))
    for path in ['/', '/shop', '/product/' + p['slug']]:
        bad.clear(); calls.clear()
        pg.goto(B + path, wait_until='networkidle')
        check('no 4xx/5xx on first load ' + path, not bad, bad)
        n = sum(1 for u in calls if 'market.php' in u and 'latest' in u)
        check('prices fetched at most once ' + path, n <= 1, n)

    # Guest cart: add from the product page, see it in the cart, sign in only at checkout
    pg.wait_for_selector('.product-page h1')
    pg.click('text=Add to cart')
    pg.wait_for_timeout(400)
    check('guest add stays on page (no forced sign-in)', '/product/' in pg.url, pg.url)
    badge = pg.evaluate("() => { const a = document.querySelector('[aria-label^=\"Cart\"]'); return a ? a.getAttribute('aria-label') : '' }")
    check('cart count shows guest item', any(ch.isdigit() and ch != '0' for ch in badge), badge)
    pg.goto(B + '/cart', wait_until='networkidle')
    body = pg.inner_text('main')
    check('guest cart lists the product', p['name'] in body, body[:200])
    check('guest cart asks to sign in at checkout', 'Sign in to check out' in body, body[:300])
    pg.reload(wait_until='networkidle')
    check('guest cart survives reload', p['name'] in pg.inner_text('main'))

    # Signing in moves the guest cart into the account cart (t-buyer from tests/setup_local.php)
    ctx2 = br.new_context(viewport={'width': 1280, 'height': 900})
    g2 = ctx2.new_page()
    g2.goto(B + '/product/' + p['slug'], wait_until='networkidle'); g2.wait_for_selector('.product-page h1')
    g2.click('text=Add to cart'); g2.wait_for_timeout(300)
    g2.goto(B + '/cart', wait_until='networkidle'); g2.click('text=Sign in to check out')
    g2.fill('input[type=email]', 't-buyer@test.local'); g2.fill('input[type=password]', 'LocalTestPass123!')
    g2.click('button[type=submit]')
    g2.wait_for_url('**/cart', timeout=10000); g2.wait_for_timeout(1500)
    check('after sign-in the cart holds the guest item', p['name'] in g2.inner_text('main'), g2.inner_text('main')[:200])
    check('guest cart emptied after the move', g2.evaluate("() => localStorage.getItem('iqp_guest_cart')") in ('[]', None))
    try:
        g2.evaluate("async () => { const t = (await (await fetch('/api/auth.php', {method:'POST', headers:{'Content-Type':'application/json'}, body: JSON.stringify({action:'me'})})).json()).csrf_token; const c = (await (await fetch('/api/marketplace.php', {method:'POST', headers:{'Content-Type':'application/json','X-CSRF-Token':t}, body: JSON.stringify({action:'cart'})})).json()).cart; for (const it of (c.items||[])) await fetch('/api/marketplace.php', {method:'POST', headers:{'Content-Type':'application/json','X-CSRF-Token':t}, body: JSON.stringify({action:'cart_update', product_id: it.product_id || it.id, qty: 0})}); }")
    except Exception:
        pass
    ctx2.close()

    # Crash screen + error report
    posted = []
    pg.on('request', lambda r: 'client_error.php' in r.url and posted.append(r))
    pg.evaluate("() => setTimeout(() => { throw new Error('test crash from guest_errors.py') }, 0)")
    pg.wait_for_timeout(800)
    txt = pg.inner_text('body')
    check('crash screen says Something went wrong', 'Something went wrong' in txt, txt[:200])
    check('crash screen has a Reload button', pg.locator('#iqp-err button', has_text='Reload').count() == 1)
    check('crash screen shows no stack trace', 'test crash from guest_errors.py' not in txt)
    check('error reported to api/client_error.php', len(posted) >= 1)
    check('error report never carries the query string (reset tokens)', all('?' not in (r.post_data_json or {}).get('url', '') for r in posted), [(r.post_data_json or {}).get('url') for r in posted])
    br.close()

# Endpoint itself: accepts a report, refuses junk, rate-limited
def post(body, ctype='application/json'):
    req = urllib.request.Request(B + '/api/client_error.php', data=body, headers={'Content-Type': ctype}, method='POST')
    try:
        r = urllib.request.urlopen(req); return r.status
    except urllib.error.HTTPError as e:
        return e.code
check('client_error accepts a report', post(json.dumps({'message': 'x', 'url': B + '/'}).encode()) == 204)
try:
    urllib.request.urlopen(B + '/api/client_error.php'); g = 200
except urllib.error.HTTPError as e:
    g = e.code
check('client_error refuses GET', g == 405, g)
codes = [post(json.dumps({'message': 'flood %d' % i}).encode()) for i in range(40)]
check('client_error is rate-limited', 429 in codes, codes[-5:])

print('\n%s' % ('all passed' if not fails else '%d failed: %s' % (len(fails), ', '.join(fails))))
sys.exit(1 if fails else 0)
