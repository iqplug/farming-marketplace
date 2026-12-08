#!/usr/bin/env python3
"""v14 fixes in the browser: real price alerts (set on the product page, listed and removed in the dashboard), real
notification settings, wallet without fake buttons, seller-only tabs hidden from buyers, African export destinations,
guest notifications page, and no missing scripts in admin.  Usage: python3 tests/v14_fixes_ui.py http://127.0.0.1:8110"""
import sys, os, subprocess, json
from playwright.sync_api import sync_playwright
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from admin_login import admin_login
B = (sys.argv[1] if len(sys.argv) > 1 else 'http://127.0.0.1:8110').rstrip('/')
ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
fails = []
def check(name, ok, detail=''):
    print(('PASS ' if ok else 'FAIL ') + name + ('' if ok else '  ' + str(detail)[:300])); ok or fails.append(name)
def php(code): return subprocess.run(['php', '-r', 'require "config/helpers.php"; require "tests/php/TestCase.php"; ' + code], cwd=ROOT, capture_output=True, text=True).stdout.strip()
LOGIN = """async ([email, pw]) => { const me = await (await fetch('/api/auth.php?action=me')).json(); const fd = new FormData(); fd.append('action','login'); fd.append('email',email); fd.append('password',pw); fd.append('csrf_token', me.csrf_token||''); return (await (await fetch('/api/auth.php',{method:'POST',body:fd})).json()).success; }"""
info = json.loads(php('''$i = t_db_reset_fixture(); \\DB::run("DELETE FROM rate_limits"); \\DB::run("DELETE FROM price_alerts WHERE user_id=?", [$i["buyer"]]);
$pid = (int)$i["products"]["sellerA"][0]; $p = \\DB::fetch("SELECT slug, price FROM products WHERE id=?", [$pid]); echo json_encode(["slug" => $p["slug"], "price" => (float)$p["price"]]);'''))
with sync_playwright() as p:
    b = p.chromium.launch(); errs = []; bad = []
    pg = b.new_page(); pg.on('pageerror', lambda e: errs.append(str(e)))
    pg.on('response', lambda r: bad.append(f'{r.status} {r.url}') if r.status in (403, 404) and '/api/' in r.url else None)
    pg.goto(B + '/notifications', wait_until='networkidle')
    check('guests are asked to sign in on the notifications page', 'Sign in to see' in pg.inner_text('main'))
    pg.goto(B + '/export', wait_until='networkidle')
    for lab, word in [('ECOWAS', 'ETLS'), ('AfCFTA', 'AfCFTA certificate of origin'), ('Ghana', 'PPRSD'), ('South Africa', 'import permit'), ('Kenya', 'KEPHIS')]:
        pg.locator('button', has_text=lab).first.click(); pg.wait_for_timeout(200)
        check('export checker: ' + lab, word in pg.inner_text('main') and 'Sources:' in pg.inner_text('main'))
    pg.evaluate(LOGIN, ['t-buyer@test.local', 'LocalTestPass123!'])
    pg.goto(B + '/product/' + info['slug'], wait_until='networkidle'); pg.wait_for_timeout(800)
    pg.locator('button:has-text("🔔 Price alert")').click(); pg.locator('input[id^="pa-"]').fill(str(int(info['price']) - 1)); pg.locator('button:has-text("Save")').first.click(); pg.wait_for_timeout(800)
    check('buyer sets a price alert from the product page', 'Price alert saved' in pg.inner_text('main'), pg.inner_text('main')[:200])
    bad.clear(); pg.goto(B + '/dashboard#payouts', wait_until='networkidle'); pg.wait_for_timeout(800)
    check('seller-only tab falls back to the overview for a buyer (no 403 calls)', not bad and 'Ready to be paid' not in pg.inner_text('main'), bad)
    pg.goto(B + '/dashboard#alerts', wait_until='networkidle'); pg.wait_for_timeout(1200); t = pg.inner_text('main')
    check('alerts tab lists the real alert, no sample rows', 'Your target' in t and 'Moringa Powder' not in t and 'Scotch Pepper' not in t, t[:300])
    check('notification settings show real channels only', 'How we contact you' in t and 'Telegram' not in t and 'Weekly Market Report' not in t)
    pg.locator('button:has-text("Remove")').first.click(); pg.wait_for_timeout(1000)
    check('alert can be removed', 'No price alerts yet' in pg.inner_text('main'))
    pg.goto(B + '/dashboard#wallet', wait_until='networkidle'); pg.wait_for_timeout(800); t = pg.inner_text('main')
    check('wallet has no fake top-up or withdraw button', 'Top Up' not in t and 'nothing to top up' in t)
    ad = b.new_page(); missing = []
    ad.on('response', lambda r: missing.append(r.url) if r.status == 404 and r.url.endswith('.js') else None)
    check('admin signed in', admin_login(ad, B)); ad.goto(B + '/admin/?section=dashboard', wait_until='networkidle')
    check('admin loads no missing scripts', not missing, missing)
    check('no page errors', not errs, errs)
    b.close()
print('all passed' if not fails else f'{len(fails)} failed: ' + ', '.join(fails)); sys.exit(1 if fails else 0)
