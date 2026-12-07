#!/usr/bin/env python3
"""Bag QR codes (v12 Next) in a real browser, phone size: a seller makes a code, the labels show a QR code, the public
page /bag/CODE shows the batch, a dispatch update appears there, and a withdrawn code says so.
Usage: python3 tests/bags_ui.py http://127.0.0.1:8110"""
import sys, os, subprocess, re
from playwright.sync_api import sync_playwright
B = (sys.argv[1] if len(sys.argv) > 1 else 'http://127.0.0.1:8110').rstrip('/')
ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
fails = []
def check(name, ok, detail=''):
    print(('PASS ' if ok else 'FAIL ') + name + ('' if ok else '  ' + str(detail)[:300])); ok or fails.append(name)
def php(code): return subprocess.run(['php', '-r', 'require "config/helpers.php"; ' + code], cwd=ROOT, capture_output=True, text=True).stdout.strip()
LOGIN = """async ([email, pw]) => { const me = await (await fetch('/api/auth.php?action=me', { credentials: 'same-origin' })).json();
  const fd = new FormData(); fd.append('action', 'login'); fd.append('email', email); fd.append('password', pw); fd.append('csrf_token', me.csrf_token || '');
  return (await (await fetch('/api/auth.php', { method: 'POST', body: fd, credentials: 'same-origin' })).json()).success; }"""
php('require "tests/php/TestCase.php"; t_db_reset_fixture(); \\DB::run("DELETE FROM rate_limits");')
with sync_playwright() as p:
    b = p.chromium.launch(); errs = []
    pg = b.new_page(viewport={'width': 390, 'height': 844}, is_mobile=True, has_touch=True); pg.on('pageerror', lambda e: errs.append(str(e)))
    pg.goto(B + '/'); check('seller signs in', pg.evaluate(LOGIN, ['t-sellera@test.local', 'LocalTestPass123!']))
    pg.goto(B + '/dashboard#bags', wait_until='networkidle'); pg.wait_for_selector('text=Make a code for a batch', timeout=15000)
    pg.select_option('form select', index=1)
    pg.fill('input[inputmode="decimal"]', '500'); pg.fill('input[type="number"]', '3'); pg.fill('input[placeholder="Iseyin, Oyo State"]', 'Iseyin, Oyo State')
    pg.fill('input[type="date"] >> nth=0', '2026-11-20'); pg.fill('input[type="date"] >> nth=1', '2026-11-25')
    pg.click('button:has-text("Make code")'); pg.wait_for_timeout(1500)
    t = pg.inner_text('body'); m = re.search(r'Code ([A-HJ-NP-Z2-9]{10}) made', t)
    check('code made', m is not None, t[:300]); code = m.group(1) if m else 'XXXXXXXXXX'
    pg.click('button:has-text("Labels")'); pg.wait_for_selector('.bag-label svg', timeout=15000)
    check('three labels with a QR code', pg.locator('.bag-label svg').count() == 3 and 'Bag 3 of 3' in pg.inner_text('body'))
    check('QR library served from this site', any('/assets/vendor/qrcode-generator-1.4.4.js' in s for s in pg.evaluate("Array.from(document.scripts).map(s => s.src)")))
    sel = pg.locator('select[aria-label="Kind of update"]').first; sel.select_option('shipped')
    pg.locator('input[aria-label="What happened"]').first.fill('Left Iseyin by truck, waybill 4471'); pg.click('button:has-text("Add update")'); pg.wait_for_timeout(1200)
    check('update saved', 'Update added' in pg.inner_text('body'))
    pub = b.new_page(); r = pub.goto(B + '/bag/' + code, wait_until='networkidle'); t = pub.inner_text('body')
    check('public page opens', r.status == 200, r.status)
    check('shows origin, batch and history', 'Iseyin, Oyo State' in t and '500 kg in 3 bag(s)' in t and 'Dispatched' in t and 'waybill 4471' in t, t[:500])
    raw = subprocess.run(['curl', '-s', B + '/bag/' + code], capture_output=True, text=True).stdout
    check('not for search engines', 'noindex' in raw)
    check('unknown code is not found', pub.goto(B + '/bag/ZZZZZZZZZZ').status == 404)
    pg.once('dialog', lambda d: d.accept()); pg.click('button:has-text("Withdraw")'); pg.wait_for_timeout(1200)
    pub.goto(B + '/bag/' + code, wait_until='networkidle'); check('withdrawn code warns the buyer', 'was withdrawn by the seller' in pub.inner_text('body'))
    check('no page errors', not errs, errs)
    b.close()
php('$s = \\DB::fetch("SELECT id FROM users WHERE email=\'t-sellera@test.local\'")["id"]; \\DB::run("DELETE e FROM farm_passport_events e JOIN farm_passports p ON p.id=e.passport_id WHERE p.seller_id=?", [$s]); \\DB::run("DELETE FROM farm_passports WHERE seller_id=?", [$s]);')
print('all passed' if not fails else f'{len(fails)} failed: ' + ', '.join(fails)); sys.exit(1 if fails else 0)
