#!/usr/bin/env python3
"""Market days (v12 Next): staff schedule one at a seller's market, the seller joins with an offer, and Farm World in
that city shows the banner and walks the visitor to the market.  Usage: python3 tests/marketdays_ui.py http://127.0.0.1:8110"""
import sys, os, subprocess, datetime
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
READY = "() => !document.getElementById('loading') || document.getElementById('loading').classList.contains('off')"
ARGS = ['--use-gl=angle', '--use-angle=swiftshader', '--enable-unsafe-swiftshader', '--ignore-gpu-blocklist']
NOTILE = lambda rt: rt.fulfill(status=200, content_type='application/json', body='{"tiles": []}')
php('require "tests/php/TestCase.php"; t_db_reset_fixture(); \\DB::run("DELETE FROM rate_limits"); \\DB::run("DELETE s FROM market_day_sellers s JOIN market_days d ON d.id=s.market_day_id WHERE d.title LIKE \'UI %\'"); \\DB::run("DELETE FROM market_days WHERE title LIKE \'UI %\'");')
mid, slug, mname = php('$s = \\DB::fetch("SELECT id FROM users WHERE email=\'t-sellera@test.local\'")["id"]; $m = \\DB::fetch("SELECT m.id, c.slug, m.name FROM world_stalls st JOIN world_markets m ON m.id=st.market_id JOIN world_cities c ON c.id=m.city_id WHERE st.seller_id=? LIMIT 1", [$s]); echo $m["id"], "|", $m["slug"], "|", $m["name"];').split('|')
now = datetime.datetime.now(datetime.timezone.utc)
try:
    with sync_playwright() as p:
        b = p.chromium.launch(args=ARGS); errs = []
        ad = b.new_page(); check('admin signed in', admin_login(ad, B))
        ad.goto(B + '/admin/?section=marketdays')
        ad.select_option('select[name=market_id]', mid); ad.fill('input[name=title]', 'UI Pepper market day')
        ad.fill('input[name=starts_at]', (now - datetime.timedelta(minutes=30)).strftime('%Y-%m-%dT%H:%M')); ad.fill('input[name=ends_at]', (now + datetime.timedelta(hours=4)).strftime('%Y-%m-%dT%H:%M'))
        ad.click('button:has-text("Schedule market day")'); ad.wait_for_load_state('networkidle')
        check('scheduled', 'Market day scheduled' in ad.inner_text('body'), ad.inner_text('body')[:300])
        pg = b.new_page(); pg.on('pageerror', lambda e: errs.append(str(e)))
        pg.goto(B + '/'); check('seller signs in', pg.evaluate(LOGIN, ['t-sellera@test.local', 'LocalTestPass123!']))
        pg.goto(B + '/dashboard#marketdays', wait_until='networkidle'); pg.wait_for_selector('text=UI Pepper market day', timeout=15000)
        pg.fill('input[aria-label="Your offer"]', '5% off 25kg bags'); pg.click('button:has-text("Join")'); pg.wait_for_timeout(1200)
        check('seller joined', 'You are listed' in pg.inner_text('body'))
        ctx = b.new_context(); ctx.route('**/world/tiles/index.json', NOTILE); w = ctx.new_page(); w.on('pageerror', lambda e: errs.append(str(e)))
        w.goto(B + '/world/?hour=11#' + slug); w.wait_for_function(READY, timeout=300000); w.wait_for_selector('#mday', timeout=30000)
        t = w.inner_text('#mday')
        check('banner shows the market day live with the offer', 'On now: UI Pepper market day' in t and mname in t and '5% off 25kg bags' in t, t)
        w.click('#mday button:has-text("Go there")'); w.wait_for_timeout(800)
        check('visitor is walking to the market', w.evaluate("() => !!(FW.S.goto && FW.S.goto.label)") and not w.query_selector('#mday'))
        php('\\DB::run("UPDATE market_days SET status=\'cancelled\' WHERE title=\'UI Pepper market day\'");')
        w.reload(); w.wait_for_function(READY, timeout=300000); w.wait_for_timeout(2500)
        check('cancelled day no longer shown', not w.query_selector('#mday'))
        check('no page errors', not [e for e in errs if 'WebGL' not in e], errs)
        b.close()
finally:
    php('\\DB::run("DELETE s FROM market_day_sellers s JOIN market_days d ON d.id=s.market_day_id WHERE d.title LIKE \'UI %\'"); \\DB::run("DELETE FROM market_days WHERE title LIKE \'UI %\'");')
print('all passed' if not fails else f'{len(fails)} failed: ' + ', '.join(fails)); sys.exit(1 if fails else 0)
