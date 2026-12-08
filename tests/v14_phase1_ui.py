#!/usr/bin/env python3
"""v14 Phase 1 in the browser: bulk price-and-approve (₦0 never goes live), dashboard heading and quick actions,
order Track buttons, Farm weather page, retired placeholder addresses opening the real feature, Export tools.
Usage: python3 tests/v14_phase1_ui.py http://127.0.0.1:8110"""
import sys, os, subprocess, json, datetime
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
day = datetime.date.today()
fc = {'city': {'id': 0, 'name': 'Ibadan', 'country': 'Nigeria'}, 'source': 'Open-Meteo (open-meteo.com, CC BY 4.0)', 'at': 'now',
      'days': [{'date': str(day + datetime.timedelta(days=k)), 'tmax': 31, 'tmin': 23, 'rain_mm': 24.0 if k == 0 else 0.0, 'rain_chance': 90 if k == 0 else 5, 'wind_kmh': 10, 'kind': 'rain' if k == 0 else 'clear',
                'notes': (['Heavy rain expected: hold off spraying and top-dressing, clear drains, and keep harvested produce under cover.'] if k == 0 else ['Dry day: good for harvesting, drying grain and moving produce.'])} for k in range(7)]}
info = json.loads(php('''$i = t_db_reset_fixture(); \\DB::run("DELETE FROM rate_limits");
$cid = (int)\\DB::fetch("SELECT id FROM world_cities WHERE slug='ibadan'")["id"];
\\DB::run("INSERT INTO weather_forecast (city_id,data,fetched_at) VALUES (?,?,NOW()) ON DUPLICATE KEY UPDATE data=VALUES(data), fetched_at=NOW()", [$cid, ''' + json.dumps(json.dumps(fc)).replace('$', '\\$') + ''']);
$cat = (int)\\DB::fetch("SELECT id FROM categories LIMIT 1")["id"]; $s = (int)$i["sellerA"];
\\DB::run("DELETE FROM products WHERE name IN ('V14 Bulk Priced','V14 Bulk Unpriced')");
foreach (["V14 Bulk Priced", "V14 Bulk Unpriced"] as $n) \\DB::run("INSERT INTO products (name, slug, category_id, seller_id, price, unit, stock, status) VALUES (?,?,?,?,0,'kg',100,'pending')", [$n, strtolower(str_replace(' ', '-', $n)) . '-' . time(), $cat, $s]);
$a = \\DB::fetch("SELECT id FROM products WHERE name='V14 Bulk Priced'")["id"]; $b = \\DB::fetch("SELECT id FROM products WHERE name='V14 Bulk Unpriced'")["id"];
echo json_encode(["a" => (int)$a, "b" => (int)$b]);'''))
with sync_playwright() as p:
    b = p.chromium.launch(); errs = []
    ad = b.new_page(); ad.on('pageerror', lambda e: errs.append(str(e)))
    check('admin signed in', admin_login(ad, B))
    ad.goto(B + '/admin/?section=products&s=pricing', wait_until='networkidle')
    check('bulk pricing lists pending products', 'V14 Bulk Priced' in ad.inner_text('body') and 'V14 Bulk Unpriced' in ad.inner_text('body'))
    ad.fill(f'input[name="price[{info["a"]}]"]', '1500'); ad.check(f'input[name="approve[{info["a"]}]"]'); ad.check(f'input[name="approve[{info["b"]}]"]')
    ad.click('button:has-text("Approve the ticked products")'); ad.wait_for_load_state('networkidle')
    st = json.loads(php(f'echo json_encode(\\DB::fetchAll("SELECT id, status, price FROM products WHERE id IN ({info["a"]},{info["b"]}) ORDER BY id"));'))
    by = {int(r['id']): r for r in st}
    check('the priced product went live at ₦1,500', by[info['a']]['status'] == 'active' and float(by[info['a']]['price']) == 1500, st)
    check('the ₦0 product stayed pending and was named', by[info['b']]['status'] == 'pending' and 'V14 Bulk Unpriced' in ad.inner_text('body'), st)
    ad.goto(B + '/admin/?section=dashboard', wait_until='networkidle')
    check('dashboard offers "Set price" for ₦0 products, not Approve', ad.locator('a:has-text("Set price")').count() >= 1 or 'V14 Bulk Unpriced' not in ad.inner_text('body'))
    pg = b.new_page(); pg.on('pageerror', lambda e: errs.append(str(e)))
    pg.goto(B + '/weather', wait_until='networkidle'); pg.select_option('#wx-city', 'ibadan'); pg.wait_for_timeout(1500); t = pg.inner_text('main')
    check('weather page shows the 7-day forecast with farm reminders and its source', 'Heavy rain expected' in t and 'Dry day' in t and 'Open-Meteo' in t, t[:300])
    pg.goto(B + '/export', wait_until='networkidle'); pg.locator('button:has-text("Farm weather")').click(); pg.wait_for_timeout(800)
    check('Export tools open real features (Farm weather)', '/weather' in pg.url, pg.url)
    pg.evaluate(LOGIN, ['t-buyer@test.local', 'LocalTestPass123!'])
    pg.goto(B + '/iqpscore', wait_until='networkidle'); pg.wait_for_timeout(1500)
    check('old /iqpscore address opens the IQPScore tab', pg.url.endswith('/dashboard#score') and 'Score components' in pg.inner_text('main'), pg.url)
    pg.goto(B + '/dashboard', wait_until='networkidle'); pg.wait_for_timeout(800); t = pg.inner_text('main')
    check('dashboard heading shows the person and role', 'Your dashboard' in t and 'Buyer' in t, t[:200])
    check('no loan or insurance shortcuts to the contact form', 'Apply Loan' not in t and 'Get Insured' not in t)
    pg.goto(B + '/tracking', wait_until='networkidle'); pg.click('button:has-text("Track →")'); pg.wait_for_timeout(500)
    check('Track with no reference explains what to type', 'Type your order reference' in pg.inner_text('body'))
    check('no page errors', not errs, errs)
    b.close()
php('\\DB::run("DELETE FROM products WHERE name IN (\'V14 Bulk Priced\',\'V14 Bulk Unpriced\')");')
print('all passed' if not fails else f'{len(fails)} failed: ' + ', '.join(fails)); sys.exit(1 if fails else 0)
