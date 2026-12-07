#!/usr/bin/env python3
"""Partner API (v12 Later): staff create a key in Admin → Partners (shown once), a partner reads products and prices
with it, a key limited to prices cannot read products, and a revoked key stops working.
Usage: python3 tests/partner_api_ui.py http://127.0.0.1:8110"""
import sys, os, json, urllib.request, urllib.error
from playwright.sync_api import sync_playwright
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from admin_login import admin_login
B = (sys.argv[1] if len(sys.argv) > 1 else 'http://127.0.0.1:8110').rstrip('/')
fails = []
def check(name, ok, detail=''):
    print(('PASS ' if ok else 'FAIL ') + name + ('' if ok else '  ' + str(detail)[:300])); ok or fails.append(name)
def get(path, key):
    req = urllib.request.Request(B + path, headers={'X-API-Key': key} if key else {})
    try:
        with urllib.request.urlopen(req) as r: return r.status, json.loads(r.read())
    except urllib.error.HTTPError as e: return e.code, json.loads(e.read() or b'{}')
check('no key is refused', get('/api/v1/partner.php?resource=products', '')[0] == 401)
with sync_playwright() as p:
    b = p.chromium.launch(); ad = b.new_page(); check('admin signed in', admin_login(ad, B))
    ad.goto(B + '/admin/?section=partners'); ad.fill('input[name=name]', 'UI aggregator'); ad.click('button:has-text("Create key")'); ad.wait_for_load_state('networkidle')
    key = ad.inner_text('[data-new-key]').strip()
    check('key shown once after creating', key.startswith('iqp_') and len(key) == 44, key)
    ad.reload(); check('not shown again', not ad.query_selector('[data-new-key]'))
    code, body = get('/api/v1/partner.php?resource=products&limit=5', key)
    check('products readable', code == 200 and body['count'] >= 1 and 'url' in body['data'][0] and 'seller_id' not in body['data'][0], (code, str(body)[:200]))
    code, body = get('/api/v1/partner.php?resource=prices', key)
    check('prices readable, no estimates', code == 200 and all(x['confidence'] != 'estimate' for x in body['data']), (code, str(body)[:200]))
    ad.fill('input[name=name]', 'UI prices only'); ad.uncheck('input[value=products]'); ad.click('button:has-text("Create key")'); ad.wait_for_load_state('networkidle')
    key2 = ad.inner_text('[data-new-key]').strip()
    check('a prices-only key cannot read products', get('/api/v1/partner.php?resource=products', key2)[0] == 403)
    ad.locator('tr:has-text("UI aggregator") button:has-text("Revoke")').first.click(); ad.wait_for_load_state('networkidle')
    check('revoked key stops working', get('/api/v1/partner.php?resource=products', key)[0] == 401)
    ad.locator('tr:has-text("UI prices only") button:has-text("Revoke")').first.click(); ad.wait_for_load_state('networkidle')
    b.close()
print('all passed' if not fails else f'{len(fails)} failed: ' + ', '.join(fails)); sys.exit(1 if fails else 0)
