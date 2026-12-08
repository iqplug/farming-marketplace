#!/usr/bin/env python3
"""v13 Phase C in the browser: farm page, export documents, cooperative, product-page extras, in season now,
gift fields in the cart and the gift box on the order page, Farm World farm visit, and the new admin pages.
Usage: python3 tests/v13c_ui.py http://127.0.0.1:8110"""
import sys, os, subprocess, json
from playwright.sync_api import sync_playwright
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from admin_login import admin_login
B = (sys.argv[1] if len(sys.argv) > 1 else 'http://127.0.0.1:8110').rstrip('/')
ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
fails = []
def check(name, ok, detail=''):
    print(('PASS ' if ok else 'FAIL ') + name + ('' if ok else '  ' + str(detail)[:300])); ok or fails.append(name)
def php(code): return subprocess.run(['php', '-r', 'require "config/helpers.php"; require "tests/php/TestCase.php"; require "tests/php/V13HelpersTest.php"; ' + code], cwd=ROOT, capture_output=True, text=True).stdout.strip()
LOGIN = """async ([email, pw]) => { const me = await (await fetch('/api/auth.php?action=me', { credentials: 'same-origin' })).json();
  const fd = new FormData(); fd.append('action', 'login'); fd.append('email', email); fd.append('password', pw); fd.append('csrf_token', me.csrf_token || '');
  return (await (await fetch('/api/auth.php', { method: 'POST', body: fd, credentials: 'same-origin' })).json()).success; }"""
READY = "() => !document.getElementById('loading') || document.getElementById('loading').classList.contains('off')"
ARGS = ['--use-gl=angle', '--use-angle=swiftshader', '--enable-unsafe-swiftshader', '--ignore-gpu-blocklist']
NOTILE = lambda rt: rt.fulfill(status=200, content_type='application/json', body='{"tiles": []}')
IMG = os.path.join(ROOT, 'assets/images/icon-192.png')
info = json.loads(php('''$i = t_db_reset_fixture(); \\DB::run("DELETE FROM rate_limits");
$a = (int)$i["sellerA"]; \\DB::run("DELETE FROM farm_photos WHERE seller_id=?", [$a]); \\DB::run("DELETE FROM farm_profiles WHERE seller_id=?", [$a]);
\\DB::run("DELETE FROM export_documents WHERE seller_id=?", [$a]);
\\DB::run("DELETE m FROM cooperative_members m JOIN cooperatives c ON c.id=m.cooperative_id WHERE c.admin_user_id=?", [$a]); \\DB::run("DELETE FROM cooperatives WHERE admin_user_id=?", [$a]);
\\DB::run("DELETE FROM cooperative_members WHERE user_id=?", [$a]);
$pid = (int)$i["products"]["sellerA"][0]; $p = \\DB::fetch("SELECT slug FROM products WHERE id=?", [$pid]);
[$ids, $oid, $ref] = v13_paid_order(1); \\DB::run("UPDATE orders SET payment_status=\'unpaid\', status=\'pending\' WHERE id=?", [$oid]);
\\IqpBox\\Services\\GiftService::attach((int)$ids["buyer"], $ref, ["recipient_name" => "Mama Ngozi", "recipient_phone" => "08031234567", "recipient_address" => "12 Market Road, Enugu", "message" => "Happy Christmas"]);
$c = \\DB::fetch("SELECT c.slug FROM world_stalls s JOIN world_markets m ON m.id=s.market_id JOIN world_cities c ON c.id=m.city_id WHERE s.seller_id=? LIMIT 1", [$a]);
echo json_encode(["slug" => $p["slug"], "pid" => $pid, "ref" => $ref, "city" => $c["slug"] ?? "", "seller" => $a]);'''))
with sync_playwright() as p:
    b = p.chromium.launch(args=ARGS); errs = []
    se = b.new_page(); se.on('pageerror', lambda e: errs.append(str(e)))
    se.goto(B + '/'); se.evaluate(LOGIN, ['t-sellera@test.local', 'LocalTestPass123!'])
    # C1 farm page
    se.goto(B + '/dashboard#farm', wait_until='networkidle'); f = se.locator('[aria-label="My farm page"]'); f.wait_for(timeout=15000)
    f.get_by_label('State', exact=True).fill('Oyo'); f.get_by_label('LGA', exact=True).fill('Saki West'); f.get_by_label('What you grow').fill('Cassava, maize')
    f.locator('label:has-text("Dec") input').check(); f.get_by_label('About the farm').fill('Family farm since 1998.')
    f.locator('button:has-text("Save farm page")').click(); se.wait_for_timeout(1200)
    check('seller saves the farm page', 'saved' in f.inner_text().lower(), f.inner_text()[-200:])
    f.get_by_label('Farm photo').set_input_files(IMG); f.get_by_label('Caption').fill('Cassava rows'); f.locator('button:has-text("Add photo")').click(); se.wait_for_timeout(1500)
    check('seller adds a farm photo', 'Photos (1 of 6)' in f.inner_text(), f.inner_text()[-200:])
    # C6 export documents
    se.goto(B + '/dashboard#export', wait_until='networkidle'); x = se.locator('[aria-label="Export documents"]'); x.wait_for(timeout=15000)
    x.get_by_label('Product').select_option(str(info['pid'])); x.get_by_label('File (PDF or photo)').set_input_files(IMG)
    x.locator('button:has-text("Upload")').click(); se.wait_for_timeout(1500)
    check('seller uploads an export document (waiting for review)', 'pending' in se.inner_text('body'), se.inner_text('body')[-300:])
    # C3 cooperative
    se.goto(B + '/dashboard#coop', wait_until='networkidle'); c = se.locator('[aria-label="Start a cooperative"]'); c.wait_for(timeout=15000)
    c.get_by_label('Name', exact=True).fill('Saki Cassava Growers UI'); c.get_by_label('State', exact=True).fill('Oyo'); c.locator('button:has-text("Create")').click(); se.wait_for_timeout(1500)
    check('seller starts a cooperative (waiting for IQP to verify)', 'waiting for IQP to verify' in se.inner_text('body'), se.inner_text('body')[-300:])
    # product page extras and in season now (public)
    pg = b.new_page(); pg.on('pageerror', lambda e: errs.append(str(e)))
    pg.goto(B + '/product/' + info['slug'], wait_until='networkidle'); pg.wait_for_selector('[aria-label="About this produce"]', timeout=15000)
    t = pg.inner_text('[aria-label="About this produce"]')
    check('product page shows the farm (state and LGA only)', 'Saki West, Oyo' in t and 'Cassava, maize' in t and pg.locator('[aria-label="About this produce"] img').count() == 1, t)
    check('no export badge before staff approve', 'Export-ready' not in t, t)
    hv = php('echo count(\\IqpBox\\Services\\HarvestService::inSeason());')
    pg.goto(B + '/shop', wait_until='networkidle'); pg.wait_for_timeout(1500)
    check('shop shows In season now when the calendar has crops this month', (int(hv or 0) == 0) or pg.locator('[aria-label="In season now"]').count() == 1, hv)
    # C4 gift
    by = b.new_page(); by.on('pageerror', lambda e: errs.append(str(e)))
    by.goto(B + '/'); by.evaluate(LOGIN, ['t-buyer@test.local', 'LocalTestPass123!'])
    by.goto(B + '/orders/' + info['ref'], wait_until='networkidle'); by.wait_for_selector('[aria-label="Gift"]', timeout=15000)
    check('order page shows the gift for the recipient', 'Gift for Mama Ngozi' in by.inner_text('[aria-label="Gift"]') and 'Happy Christmas' in by.inner_text('[aria-label="Gift"]'))
    php('$b = \\DB::fetch("SELECT id FROM users WHERE email=\'t-buyer@test.local\'")["id"]; \\DB::run("DELETE FROM cart WHERE user_id=?", [$b]); \\DB::run("INSERT INTO cart (user_id, product_id, qty) VALUES (?,?,1)", [$b, ' + str(info['pid']) + ']);')
    by.goto(B + '/cart', wait_until='networkidle'); by.wait_for_selector('text=Send as a gift', timeout=15000)
    by.locator('label:has-text("Send as a gift") input').check(); by.wait_for_timeout(300)
    check('gift fields appear in the cart', by.get_by_label("Recipient's phone").count() == 1)
    by.locator('button:has-text("Place Order")').click(); by.wait_for_timeout(800)
    check('checkout refuses a gift without recipient details', "gift recipient's name" in by.inner_text('body'), by.inner_text('body')[-300:])
    # Farm World: Visit the farm from the stall
    if info['city']:
        ctx = b.new_context(); ctx.route('**/world/tiles/index.json', NOTILE); w = ctx.new_page(); w.on('pageerror', lambda e: errs.append(str(e)))
        w.goto(B + '/world/?hour=11#' + info['city']); w.wait_for_function(READY, timeout=300000)
        w.wait_for_function("() => window.FW && FW.v13 && FW.v13.data && Array.isArray(FW.v13.data.farms)", timeout=60000)
        check('world knows which sellers have a farm page', w.evaluate(f"() => FW.v13.data.farms.includes({info['seller']})"))
        ok = w.evaluate(f"() => {{ for (const mk of FW.S.city.markets) for (const st of mk.stalls) if (+st.seller_id === {info['seller']}) {{ FW.ui.openStall({{ type: 'stall', marketId: mk.id, slot: +st.slot, data: st }}); return true; }} return false; }}")
        if ok:
            w.wait_for_selector('#side button:has-text("Visit the farm")', timeout=15000)
            w.click('#side button:has-text("Visit the farm")'); w.wait_for_timeout(1500)
            check('farm visit opens with the farm details', 'Saki West, Oyo' in w.inner_text('#side'), w.inner_text('#side')[:300])
        else:
            check('seller stall found in the world', False, 'no stall pick for seller')
        ctx.close()
    ad = b.new_page(); check('admin signed in', admin_login(ad, B))
    for sec, word in [('coops', 'Saki Cassava Growers UI'), ('harvest', 'Millet'), ('exportdocs', 'Phytosanitary')]:
        ad.goto(B + '/admin/?section=' + sec); check('admin ' + sec + ' page', word.lower() in ad.inner_text('body').lower(), ad.inner_text('body')[:300])
    check('no page errors', not errs, errs)
    b.close()
print('all passed' if not fails else f'{len(fails)} failed: ' + ', '.join(fails)); sys.exit(1 if fails else 0)
