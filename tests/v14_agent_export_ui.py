#!/usr/bin/env python3
"""v14 Phases 3 and 4 in the browser.
Export: the destination checker lists Africa (incl. AES, Egypt, Morocco) and says "not yet checked" until staff tick it;
a seller sees which destinations each product is ready for.
Assistant: opens from the help button on every page, the AI page uses it, "Is this a fair price?" sends the product,
an action card does nothing until Confirm and then really adds to the cart, the Farm World guide marks a stall.
The Anthropic API is not called: the chat answer is replaced in the browser; confirm/cancel go to the real server.
Usage: python3 tests/v14_agent_export_ui.py http://127.0.0.1:8110"""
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
READY = "() => !document.getElementById('loading') || document.getElementById('loading').classList.contains('off')"
ARGS = ['--use-gl=angle', '--use-angle=swiftshader', '--enable-unsafe-swiftshader', '--ignore-gpu-blocklist']
info = json.loads(php('''$i = t_db_reset_fixture(); \\DB::run("DELETE FROM rate_limits"); \\DB::run("UPDATE export_rules SET checked_at=NULL WHERE code='egypt'");
$pid = $i["products"]["sellerA"][0]; \\DB::run("DELETE FROM cart WHERE user_id=?", [$i["buyer"]]);
$st = \\DB::fetch("SELECT s.id, c.slug FROM world_stalls s JOIN world_markets m ON m.id=s.market_id JOIN world_cities c ON c.id=m.city_id WHERE s.seller_id=?", [$i["sellerA"]]);
$p = \\DB::fetch("SELECT slug, name FROM products WHERE id=?", [$pid]);
echo json_encode(["buyer" => $i["buyer"], "pid" => $pid, "pslug" => $p["slug"], "pname" => $p["name"], "stall" => (int)$st["id"], "city" => $st["slug"]]);'''))
def propose():  # a real action card for the buyer, as the agent would make it
    return int(php('$u = \\DB::fetch("SELECT id, name, role FROM users WHERE id=?", [' + str(info['buyer']) + ']); $a = []; $c = []; '
                   'echo \\IqpBox\\Services\\AiAgentService::runTool("propose_action", ["kind" => "add_to_cart", "params" => ["product_id" => ' + str(info['pid']) + ', "qty" => 2]], $u, null, $a, $c)["action_id"];'))
try:
    with sync_playwright() as p:
        b = p.chromium.launch(args=ARGS); errs = []
        # ── Phase 4: destination checker ──
        g = b.new_page(); g.on('pageerror', lambda e: errs.append(str(e)))
        g.goto(B + '/export', wait_until='networkidle'); body = g.inner_text('body')
        check('checker groups Africa and the rest of the world', 'Africa' in body and 'Rest of the world' in body)
        check('AES, Egypt and Morocco are listed', all(x in body for x in ['AES', 'Egypt', 'Morocco']), body[:400])
        g.click('button:has-text("Egypt")'); g.wait_for_timeout(300)
        check('an unchecked rule says so', 'Not yet checked by IQP staff' in g.inner_text('body'))
        ad = b.new_page(); check('admin signed in', admin_login(ad, B))
        ad.goto(B + '/admin/?section=exportrules', wait_until='networkidle')
        det = ad.locator('details:has(summary:has-text("Egypt"))'); det.locator('summary').click()
        det.locator('input[name="checked"]').check(); det.locator('button:has-text("Save")').click(); ad.wait_for_load_state('networkidle')
        ch = php('echo \\DB::fetch("SELECT checked_at FROM export_rules WHERE code=\'egypt\'")["checked_at"];')
        check('staff tick marks the rule checked today', ch == str(datetime.date.today()), ch)
        g.goto(B + '/export', wait_until='networkidle'); g.click('button:has-text("Egypt")'); g.wait_for_timeout(300)
        check('the checker then shows the check date', 'Checked by IQP staff on ' + ch in g.inner_text('body'))
        php('\\DB::run("UPDATE export_rules SET checked_at=NULL WHERE code=\'egypt\'");')
        # ── seller: export readiness per product ──
        s = b.new_page(); s.goto(B + '/'); check('seller signed in', s.evaluate(LOGIN, ['t-sellera@test.local', 'LocalTestPass123!']))
        s.goto(B + '/dashboard#export', wait_until='networkidle'); s.wait_for_timeout(800)
        sel = s.locator('[aria-label="Export readiness"] select'); sel.select_option(str(info['pid'])); s.wait_for_timeout(800)
        t = s.locator('[aria-label="Export readiness"] table').inner_text()
        check('readiness table lists destinations with document status', 'Egypt' in t and 'missing' in t and 'No' in t, t[:300])
        # ── Phase 3: assistant ──
        ctx = b.new_context(viewport={'width': 1280, 'height': 800}); u = ctx.new_page(); u.on('pageerror', lambda e: errs.append(str(e)))
        u.goto(B + '/'); check('buyer signed in', u.evaluate(LOGIN, ['t-buyer@test.local', 'LocalTestPass123!']))
        sent = []; aid = propose()
        def agent(route):
            r = route.request
            if r.method == 'GET': return route.fulfill(status=200, content_type='application/json', body=json.dumps({'success': True, 'enabled': True, 'signed_in': True, 'left_today': 39, 'web_search': True}))
            body = json.loads(r.post_data or '{}')
            if body.get('action') != 'chat': return route.continue_()
            sent.append(body)
            return route.fulfill(status=200, content_type='application/json', body=json.dumps({'success': True, 'left_today': 38, 'conversation_id': 1,
                'reply': 'I found **' + info['pname'] + '** at ₦650/kg.', 'sources': [['Example source', 'https://example.org/x']],
                'actions': [{'id': aid, 'kind': 'add_to_cart', 'title': 'Add to cart', 'summary': 'Add 2 kg of ' + info['pname'] + ' to your cart.'}],
                'client': [{'kind': 'walk_to', 'stall_id': info['stall'], 'city': info['city'], 'label': 'Amaka Test Produce'}]}))
        ctx.route('**/api/agent.php**', agent)
        u.goto(B + '/shop', wait_until='networkidle')
        u.click('.help-fab button[aria-label="Help"]'); u.click('text=Ask the IQP assistant')
        check('the assistant panel opens from the help button', u.locator('.agent-panel').is_visible())
        u.fill('.agent-panel input[aria-label="Ask the assistant"]', 'cheapest test item?'); u.click('.agent-panel button:has-text("Send")')
        u.wait_for_selector('.agent-panel .agent-card', timeout=10000)
        check('the answer shows its sources', 'Example source' in u.locator('.agent-panel').inner_text())
        check('the page and question go to the server (no system prompt from the browser)', sent and sent[0]['context'].get('page') == 'shop' and 'system' not in sent[0], sent[:1])
        n0 = int(php('echo \\DB::fetch("SELECT COUNT(*) n FROM cart WHERE user_id=' + str(info['buyer']) + '")["n"];'))
        check('nothing is in the cart before Confirm', n0 == 0, n0)
        u.click('.agent-panel .agent-card button:has-text("Confirm")'); u.wait_for_selector('.agent-panel .agent-card [role=status]', timeout=10000)
        q = php('echo (int)(\\DB::fetch("SELECT qty FROM cart WHERE user_id=' + str(info['buyer']) + ' AND product_id=' + str(info['pid']) + '")["qty"] ?? 0);')
        check('Confirm really adds to the cart', q == '2' and 'Added to your cart' in u.locator('.agent-panel .agent-card').inner_text(), q)
        href = u.locator('.agent-panel a:has-text("Walk to")').get_attribute('href')
        check('a stall answer links into Farm World', href == '/world/#' + info['city'] + '/s' + str(info['stall']), href)
        u.keyboard.press('Escape'); check('Escape closes the panel', u.locator('.agent-panel').count() == 0)
        u.goto(B + '/product/' + info['pslug'], wait_until='networkidle'); sent.clear()
        u.click('button:has-text("Is this a fair price?")'); u.wait_for_timeout(1500)
        check('"Is this a fair price?" asks with the product', sent and info['pname'] in sent[0]['text'] and sent[0]['context'].get('page') == 'product', sent[:1])
        u.goto(B + '/ai', wait_until='networkidle')
        check('the AI page is the same assistant', u.locator('input[aria-label="Ask the assistant"]').count() == 1 and u.locator('.agent-panel').count() == 0)
        php('\\DB::run("DELETE FROM cart WHERE user_id=' + str(info['buyer']) + '");')
        # ── order page: an honest empty state and a real problem report (no fake escrow, no fake dispute button) ──
        g.goto(B + '/orders', wait_until='networkidle'); t = g.inner_text('main')
        check('a visitor on /orders sees no made-up order or escrow', 'Held in escrow' not in t and 'Sign in' in t, t[:200])
        ref = php('''$f = t_db_reset_fixture(); $ref = "T-" . bin2hex(random_bytes(5)); $p = \\DB::fetch("SELECT id,name,price,seller_id FROM products WHERE id=?", [$f["products"]["sellerA"][0]]);
$oid = (int)\\DB::insert("INSERT INTO orders (order_ref,buyer_id,subtotal,shipping_cost,total,status,payment_status) VALUES (?,?,?,0,?,'processing','paid')", [$ref, $f["buyer"], $p["price"], $p["price"]]);
\\DB::run("INSERT INTO order_items (order_id,product_id,seller_id,product_name,unit,price,qty,subtotal) VALUES (?,?,?,?,'kg',?,1,?)", [$oid, $p["id"], $p["seller_id"], $p["name"], $p["price"], $p["price"]]);
\\DB::run("INSERT INTO escrow_wallets (order_id,buyer_id,seller_id,amount_total,amount_released,amount_held,status) VALUES (?,?,?,?,0,?,'holding')", [$oid, $f["buyer"], $p["seller_id"], $p["price"], $p["price"]]);
echo $ref;''')
        u.goto(B + '/orders/' + ref, wait_until='networkidle'); u.wait_for_timeout(800)
        u.click('button:has-text("Report a problem")'); u.fill('textarea', 'The bags arrived wet and half empty.'); u.click('button:has-text("Send the report")'); u.wait_for_timeout(1500)
        st = php('echo \\DB::fetch("SELECT e.status FROM escrow_wallets e JOIN orders o ON o.id=e.order_id WHERE o.order_ref=?", ["' + ref + '"])["status"] . "|" . \\DB::fetch("SELECT COUNT(*) n FROM disputes d JOIN orders o ON o.id=d.order_id WHERE o.order_ref=?", ["' + ref + '"])["n"];')
        check('Report a problem opens a dispute and holds the escrow', st == 'disputed|1', st)
        php('$o = \\DB::fetch("SELECT id FROM orders WHERE order_ref=?", ["' + ref + '"]); foreach (["disputes","order_events","escrow_wallets","order_items"] as $t) \\DB::run("DELETE FROM $t WHERE order_id=?", [$o["id"]]); \\DB::run("DELETE FROM orders WHERE id=?", [$o["id"]]);')
        # ── Farm World guide ──
        wc = b.new_context(viewport={'width': 1280, 'height': 720}); wc.route('**/world/tiles/index.json', lambda rt: rt.fulfill(status=200, content_type='application/json', body='{"tiles": []}'))
        def wagent(route):
            if route.request.method == 'GET': return route.continue_()
            return route.fulfill(status=200, content_type='application/json', body=json.dumps({'success': True, 'conversation_id': 2, 'reply': 'Amaka sells it. I marked her stall.', 'sources': [], 'actions': [],
                'client': [{'kind': 'walk_to', 'stall_id': info['stall'], 'city': info['city'], 'label': 'Amaka Test Produce'}]}))
        wc.route('**/api/agent.php**', wagent)
        w = wc.new_page(); w.on('pageerror', lambda e: errs.append(str(e)))
        w.goto(B + '/world/?notour&hour=11#' + info['city']); w.wait_for_function(READY, timeout=300000); w.wait_for_timeout(1500)
        w.click('#bMenu'); w.click('#bGuide')
        check('the guide opens from the Farm World menu', w.locator('#guideIn').is_visible())
        p0 = w.evaluate("() => [FW.S.me.x, FW.S.me.z]"); w.click('#guideIn'); w.keyboard.type('wwwwssss'); w.wait_for_timeout(600); p1 = w.evaluate("() => [FW.S.me.x, FW.S.me.z]")
        check('typing W/A/S/D in the guide does not move you', abs(p0[0] - p1[0]) < 0.05 and abs(p0[1] - p1[1]) < 0.05, [p0, p1])
        w.fill('#guideIn', 'who sells test items?'); w.press('#guideIn', 'Enter'); w.wait_for_timeout(1500)
        g2 = w.evaluate("() => FW.S.goto && { label: FW.S.goto.label, auto: FW.S.goto.auto }")
        check('the guide marks the stall and walks you there', g2 and g2['label'] == 'Amaka Test Produce' and g2['auto'], g2)
        check('no page errors', not errs, errs[:3])
        b.close()
finally:
    php('\\DB::run("UPDATE export_rules SET checked_at=NULL WHERE code=\'egypt\'"); \\DB::run("DELETE FROM cart WHERE user_id=' + str(info['buyer']) + '");')
print('all passed' if not fails else f'{len(fails)} failed: {fails}'); sys.exit(1 if fails else 0)
