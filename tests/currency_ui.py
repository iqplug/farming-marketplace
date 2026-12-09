#!/usr/bin/env python3
"""Currencies and mobile money (v12 Next): the footer picker shows approximate prices beside naira, staff set a rate,
and the Mobile money option appears at checkout only when the server switches it on.
Usage: python3 tests/currency_ui.py http://127.0.0.1:8110   (MOMO_ON=1 when MOBILE_MONEY=1 is set for the site)"""
import sys, os, subprocess
from playwright.sync_api import sync_playwright
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from admin_login import admin_login
B = (sys.argv[1] if len(sys.argv) > 1 else 'http://127.0.0.1:8110').rstrip('/')
ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
fails = []
def check(name, ok, detail=''):
    print(('PASS ' if ok else 'FAIL ') + name + ('' if ok else '  ' + str(detail)[:300])); ok or fails.append(name)
def php(code): return subprocess.run(['php', '-r', 'require "config/helpers.php"; ' + code], cwd=ROOT, capture_output=True, text=True).stdout.strip()
LOGIN = """async ([email, pw]) => { const me = await (await fetch('/api/auth.php?action=me', { credentials: 'same-origin' })).json();
  const fd = new FormData(); fd.append('action', 'login'); fd.append('email', email); fd.append('password', pw); fd.append('csrf_token', me.csrf_token || '');
  return (await (await fetch('/api/auth.php', { method: 'POST', body: fd, credentials: 'same-origin' })).json()).success; }"""
php('\\DB::run("DELETE FROM app_settings WHERE setting_key=\'fx_rates\'"); \\DB::run("DELETE FROM rate_limits");')
momo_on = os.environ.get('MOMO_ON') == '1'
try:
    with sync_playwright() as p:
        b = p.chromium.launch(); errs = []
        pg = b.new_page(); pg.on('pageerror', lambda e: errs.append(str(e)))
        pg.goto(B + '/product/fresh-cassava-root', wait_until='networkidle')
        check('no approximate price until a currency is chosen', '≈' not in pg.inner_text('main') if pg.query_selector('main') else '≈' not in pg.inner_text('body'))
        pg.select_option('footer select:not([aria-label=Language])', 'USD'); pg.wait_for_load_state('networkidle'); pg.wait_for_timeout(800)
        t = pg.inner_text('body')
        check('product shows its dollar equivalent', '≈ $0.03' in t, [l for l in t.split('\n') if '₦' in l][:4])
        check('footer says payment stays in naira', 'you always pay in naira' in t)
        ad = b.new_page(); check('admin signed in', admin_login(ad, B))
        ad.goto(B + '/admin/?section=currencies'); t = ad.inner_text('body')
        check('admin lists dated default rates', '₦1,358' in t and '2026-12-04' in t and 'Mobile money is ' in t, t[:300])
        f = ad.locator('form:has(input[name=code][value="GHS"])'); f.locator('input[name=rate]').fill('92.5'); f.locator('button').click(); ad.wait_for_load_state('networkidle')
        check('a rate without a source is refused', 'Say where the rate came from' in ad.inner_text('body'))
        f = ad.locator('form:has(input[name=code][value="GHS"])'); f.locator('input[name=rate]').fill('92.5'); f.locator('input[name=source]').fill('Flutterwave rate 4 Dec'); f.locator('button').click(); ad.wait_for_load_state('networkidle')
        check('cedi rate saved', 'Rate saved' in ad.inner_text('body') and '₦92.5' in ad.inner_text('body'))
        pg.goto(B + '/'); pg.evaluate(LOGIN, ['t-buyer@test.local', 'LocalTestPass123!'])
        php('require "tests/php/TestCase.php"; $ids = t_db_reset_fixture(); \\DB::run("DELETE FROM cart WHERE user_id=?", [$ids["buyer"]]); \\DB::run("INSERT INTO cart (user_id,product_id,qty) VALUES (?,?,5)", [$ids["buyer"], $ids["products"]["sellerA"][0]]);')
        pg.goto(B + '/cart', wait_until='networkidle'); pg.wait_for_timeout(1200); t = pg.inner_text('body')
        check('cart shows the item and payment choices', 'Order summary' in t, t[:300])
        check('Flutterwave no longer claims mobile money', 'Multi-currency, Mobile Money' not in t and 'charged in naira' in t, t[:400])
        if momo_on:
            check('Mobile money offered', 'Mobile money' in t)
            pg.click('text=Mobile money'); pg.select_option('#momo-cur', 'GHS'); pg.wait_for_timeout(1500)
            check('cedi quote shown before paying', 'GHS' in pg.inner_text('body') and 'per GHS' in pg.inner_text('body'), pg.inner_text('body')[:500])
        else:
            check('Mobile money hidden while switched off', 'Pay in your own currency' not in t)
        check('no page errors', not errs, errs)
        b.close()
finally:
    php('\\DB::run("DELETE FROM app_settings WHERE setting_key=\'fx_rates\'");')
print('all passed' if not fails else f'{len(fails)} failed: ' + ', '.join(fails)); sys.exit(1 if fails else 0)
