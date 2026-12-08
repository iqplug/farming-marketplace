#!/usr/bin/env python3
"""v13 Phase B in Farm World: price board, auction stand, group-buy crate, live screen, motor park, Today box,
shop with a friend, 2D list, and measurement events.  Usage: python3 tests/worldv13_ui.py http://127.0.0.1:8110"""
import sys, os, subprocess, datetime
from playwright.sync_api import sync_playwright
B = (sys.argv[1] if len(sys.argv) > 1 else 'http://127.0.0.1:8110').rstrip('/')
ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
fails = []
def check(name, ok, detail=''):
    print(('PASS ' if ok else 'FAIL ') + name + ('' if ok else '  ' + str(detail)[:300])); ok or fails.append(name)
def php(code): return subprocess.run(['php', '-r', 'require "config/helpers.php"; require "tests/php/TestCase.php"; ' + code], cwd=ROOT, capture_output=True, text=True).stdout.strip()
LOGIN = """async ([email, pw]) => { const me = await (await fetch('/api/auth.php?action=me', { credentials: 'same-origin' })).json();
  const fd = new FormData(); fd.append('action', 'login'); fd.append('email', email); fd.append('password', pw); fd.append('csrf_token', me.csrf_token || '');
  return (await (await fetch('/api/auth.php', { method: 'POST', body: fd, credentials: 'same-origin' })).json()).success; }"""
READY = "() => !document.getElementById('loading') || document.getElementById('loading').classList.contains('off')"
ARGS = ['--use-gl=angle', '--use-angle=swiftshader', '--enable-unsafe-swiftshader', '--ignore-gpu-blocklist']
NOTILE = lambda rt: rt.fulfill(status=200, content_type='application/json', body='{"tiles": []}')
city = php('''$i = t_db_reset_fixture(); \\DB::run("DELETE FROM rate_limits"); $pid = (int)$i["products"]["sellerA"][0]; $pid2 = (int)$i["products"]["sellerA"][1];
\\DB::run("UPDATE products SET stock=500, status='active' WHERE id IN (?,?)", [$pid, $pid2]);
\\DB::run("UPDATE auctions SET status='cancelled' WHERE status='open'"); \\DB::run("UPDATE group_buys SET status='cancelled' WHERE status='open'"); \\DB::run("DELETE FROM stall_live");
\\DB::run("UPDATE haulage_loads SET status='cancelled' WHERE status='open'"); \\DB::run("UPDATE shared_carts SET revoked_at=NOW() WHERE revoked_at IS NULL"); \\DB::run("UPDATE shared_carts SET created_at = created_at - INTERVAL 2 DAY");
\\IqpBox\\Services\\AuctionService::create((int)$i["sellerA"], $pid, 10, 800, 50, date("Y-m-d H:i:s", time() + 7200));
$p = \\DB::fetch("SELECT price FROM products WHERE id=?", [$pid2]);
\\IqpBox\\Services\\GroupBuyService::create((int)$i["sellerA"], $pid2, round((float)$p["price"] * 0.9, 2), 20, 2, date("c", time() + 86400));
\\IqpBox\\Services\\LiveStallService::start((int)$i["sellerA"], "Weighing fresh cassava now", $pid, "https://www.youtube.com/live/abcDEF12345", 60);
$c = \\DB::fetch("SELECT c.slug, c.name FROM world_stalls s JOIN world_markets m ON m.id=s.market_id JOIN world_cities c ON c.id=m.city_id WHERE s.seller_id=? LIMIT 1", [$i["sellerA"]]);
\\IqpBox\\Services\\HaulageService::post((int)$i["sellerB"], ["from_place" => $c["name"], "to_place" => "Lagos", "cargo" => "Yam tubers UI", "weight_kg" => 3000, "pickup_date" => date("Y-m-d", time() + 2 * 86400)]);
echo $c["slug"];''')
before = int(php('echo \\DB::fetch("SELECT COUNT(*) n FROM world_events WHERE event=\'world_enter\'")["n"];') or 0)
with sync_playwright() as p:
    b = p.chromium.launch(args=ARGS); errs = []
    ctx = b.new_context(); ctx.route('**/world/tiles/index.json', NOTILE); w = ctx.new_page(); w.on('pageerror', lambda e: errs.append(str(e)))
    w.goto(B + '/'); w.evaluate(LOGIN, ['t-buyer@test.local', 'LocalTestPass123!'])
    w.goto(B + '/world/?hour=11#' + city); w.wait_for_function(READY, timeout=300000)
    w.wait_for_function("() => window.FW && FW.v13 && FW.v13.data && FW.v13.objs.length >= 4", timeout=60000)
    d = w.evaluate("() => ({ prices: FW.v13.data.prices.length, auctions: FW.v13.data.auctions.length, groups: FW.v13.data.group_buys.length, live: FW.v13.data.live_stalls.length, loads: FW.v13.data.loads.length, types: [...new Set(FW.S.pickables.map(o => o.userData.pick && o.userData.pick.type).filter(t => /^v13/.test(t)))].sort() })")
    check('live data loaded', d['auctions'] >= 1 and d['groups'] >= 1 and d['live'] >= 1 and d['loads'] >= 1, d)
    check('every feature is in the scene and can be picked', all(t in d['types'] for t in ['v13auction', 'v13group', 'v13live', 'v13load']) and ('v13price' in d['types'] or d['prices'] == 0), d)
    t = w.inner_text('#today')
    check('one Today box with live stalls, group buys, loads and shop with a friend', 'Today in' in t and 'Weighing fresh cassava now' in t and 'Group buys' in t and 'Loads at the motor park' in t and 'Shop with a friend' in t, t)
    if d['prices']:
        w.evaluate("() => FW.v13.open({ type: 'v13price' })"); w.wait_for_timeout(500)
        check('price board lists checked prices with sources', 'Estimates are never shown' in w.inner_text('#side') and w.locator('#side table tr').count() >= 1)
    aid = w.evaluate("() => FW.v13.data.auctions[0].id")
    w.evaluate(f"() => FW.v13.open({{ type: 'v13auction', id: {aid} }})"); w.wait_for_timeout(400)
    w.fill('#side input', '900'); w.click('#side button:has-text("Place bid")')
    try: w.wait_for_function("() => FW.v13.data.auctions[0].top == 900", timeout=20000)
    except Exception: pass
    check('bid placed from the auction stand', w.evaluate("() => FW.v13.data.auctions[0].top") == 900, w.evaluate("() => FW.v13.data.auctions[0]"))
    gid = w.evaluate("() => FW.v13.data.group_buys[0].id")
    w.evaluate(f"() => FW.v13.open({{ type: 'v13group', id: {gid} }})"); w.wait_for_timeout(400)
    w.fill('#side input', '4'); w.click('#side button:has-text("Pledge")')
    try: w.wait_for_function("() => FW.v13.data.group_buys[0].pledged == 4", timeout=20000)
    except Exception: pass
    check('pledge filled the crate', w.evaluate("() => FW.v13.data.group_buys[0].pledged") == 4)
    st = w.evaluate("() => FW.v13.data.live_stalls[0].stall_id")
    w.evaluate(f"() => {{ FW.S.tier = 'medium'; FW.S.dataSaver = false; FW.v13.open({{ type: 'v13live', stall: {st} }}); }}"); w.wait_for_timeout(500)
    src = w.get_attribute('#side iframe', 'src') or ''
    check('live screen embeds the video without cookies, muted', src.startswith('https://www.youtube-nocookie.com/embed/abcDEF12345') and 'mute=1' in src, src)
    lid = w.evaluate("() => FW.v13.data.loads[0].id")
    w.evaluate(f"() => FW.v13.open({{ type: 'v13load', id: {lid} }})"); w.wait_for_timeout(400)
    check('motor park load shows no phone number', '+234' not in w.inner_text('#side') and 'Yam tubers UI' in w.inner_text('#side'))
    w.fill('#side input[aria-label="Your price (₦)"]', '180000'); w.fill('#side input[aria-label="Vehicle"]', 'Mitsubishi Canter 5t'); w.click('#side button:has-text("Send quote")')
    try: w.wait_for_function("() => (FW.v13.data.loads[0].my_quote || {}).price == 180000", timeout=20000)
    except Exception: pass
    check('quote sent from the motor park', w.evaluate("() => (FW.v13.data.loads[0].my_quote || {}).price") == 180000, w.evaluate("() => FW.v13.data.loads[0]"))
    w.evaluate("() => FW.v13.openShare()"); w.wait_for_timeout(300); w.click('#side button:has-text("Make an invite link")'); w.wait_for_timeout(1500)
    link = w.input_value('#side input[aria-label="Invite link"]')
    check('invite link made', '/world/?join=' in link, link)
    f = b.new_context(); f.route('**/world/tiles/index.json', NOTILE); fp = f.new_page(); fp.on('pageerror', lambda e: errs.append(str(e)))
    fp.goto(B + '/'); fp.evaluate(LOGIN, ['t-sellerb@test.local', 'LocalTestPass123!'])
    fp.goto(link.replace('http://localhost', B).replace('#', '&hour=11#') if '&hour' not in link else link); fp.wait_for_function(READY, timeout=300000)
    fp.wait_for_function("() => FW.v13 && FW.v13.shared && FW.v13.shared.members.length === 2", timeout=60000)
    check('friend joined the shared cart', True)
    w.evaluate("() => FW.v13.refresh()"); w.wait_for_timeout(1500)
    check('owner sees two people', w.evaluate("() => FW.v13.shared && FW.v13.shared.members.length") == 2)
    w.evaluate("() => FW.ui.open2D()"); w.wait_for_timeout(500)
    t = w.inner_text('#list2d')
    check('2D list has the same live data', 'Today' in t and '🔨' in t and '👥' in t and '🚚' in t, t[-500:])
    after = int(php('echo \\DB::fetch("SELECT COUNT(*) n FROM world_events WHERE event=\'world_enter\'")["n"];') or 0)
    check('visits are measured', after >= before + 2, (before, after))
    check('no page errors', not errs, errs)
    b.close()
print('all passed' if not fails else f'{len(fails)} failed: ' + ', '.join(fails)); sys.exit(1 if fails else 0)
