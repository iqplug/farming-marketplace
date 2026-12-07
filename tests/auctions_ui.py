#!/usr/bin/env python3
"""Auctions and live selling (v12 Later): a stall owner goes live and starts an auction from the dashboard; a buyer sees
the auction on the product page and bids; Farm World in that city lists both.
Usage: python3 tests/auctions_ui.py http://127.0.0.1:8110"""
import sys, os, subprocess, datetime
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
READY = "() => !document.getElementById('loading') || document.getElementById('loading').classList.contains('off')"
ARGS = ['--use-gl=angle', '--use-angle=swiftshader', '--enable-unsafe-swiftshader', '--ignore-gpu-blocklist']
NOTILE = lambda rt: rt.fulfill(status=200, content_type='application/json', body='{"tiles": []}')
php('require "tests/php/TestCase.php"; $i = t_db_reset_fixture(); \\DB::run("DELETE FROM rate_limits"); \\DB::run("DELETE FROM stall_live"); '
    '\\DB::run("UPDATE auctions SET status=\'cancelled\' WHERE status IN (\'open\',\'closing\')"); \\DB::run("UPDATE products SET stock=500, status=\'active\' WHERE id=?", [$i["products"]["sellerA"][0]]);')
pid, pname, slug = php('$i = t_db_reset_fixture();' if False else '$s = \\DB::fetch("SELECT id FROM users WHERE email=\'t-sellera@test.local\'")["id"]; $p = \\DB::fetch("SELECT id,name,slug FROM products WHERE seller_id=? AND status=\'active\' AND stock>=500 ORDER BY id LIMIT 1", [$s]); echo $p["id"], "|", $p["name"], "|", $p["slug"];').split('|')
city = php('$s = \\DB::fetch("SELECT id FROM users WHERE email=\'t-sellera@test.local\'")["id"]; echo \\DB::fetch("SELECT c.slug FROM world_stalls st JOIN world_markets m ON m.id=st.market_id JOIN world_cities c ON c.id=m.city_id WHERE st.seller_id=? LIMIT 1", [$s])["slug"];')
with sync_playwright() as p:
    b = p.chromium.launch(args=ARGS); errs = []
    pg = b.new_page(); pg.on('pageerror', lambda e: errs.append(str(e)))
    pg.goto(B + '/'); check('seller signs in', pg.evaluate(LOGIN, ['t-sellera@test.local', 'LocalTestPass123!']))
    pg.goto(B + '/dashboard#auctions', wait_until='networkidle'); pg.wait_for_selector('text=Start an auction', timeout=15000)
    live = pg.locator('form[aria-label="Go live"]')
    live.locator('input').first.fill('Weighing fresh cassava now'); live.locator('input[type=url]').fill('https://evil.example/x')
    live.locator('button:has-text("Go live")').click(); pg.wait_for_timeout(1000)
    check('non-video link refused', 'YouTube, Facebook' in pg.inner_text('body'))
    live.locator('input[type=url]').fill('https://www.youtube.com/live/abc123'); live.locator('button:has-text("Go live")').click(); pg.wait_for_timeout(1200)
    check('seller is live', 'You are live' in pg.inner_text('body'), pg.inner_text('body')[:300])
    au = pg.locator('form[aria-label="Start an auction"]')
    au.locator('select').select_option(pid); au.locator('input').nth(0).fill('20'); au.locator('input').nth(1).fill('900'); au.locator('input').nth(2).fill('50')
    au.locator('input[type=datetime-local]').fill((datetime.datetime.now() + datetime.timedelta(hours=2)).strftime('%Y-%m-%dT%H:%M'))
    au.locator('button:has-text("Start auction")').click(); pg.wait_for_timeout(1500)
    t = pg.inner_text('body')
    check('auction started and listed', 'Auction is running' in t and 'Running' in t and 'no bids' in t, t[-600:])
    by = b.new_page(); by.on('pageerror', lambda e: errs.append(str(e)))
    by.goto(B + '/'); check('buyer signs in', by.evaluate(LOGIN, ['t-buyer@test.local', 'LocalTestPass123!']))
    by.goto(B + '/product/' + slug, wait_until='networkidle'); by.wait_for_selector('section[aria-label=Auction]', timeout=15000)
    box = by.locator('section[aria-label=Auction]'); t = box.inner_text()
    check('auction shows lot, start price and clock', '20' in t and 'Starts at ₦900' in t and 'ends in 1h' in t, t)
    box.locator('input').fill('800'); box.locator('button').click(); by.wait_for_timeout(1000)
    check('too-low bid refused', 'Bid at least ₦900.00' in box.inner_text(), box.inner_text())
    box.locator('input').fill('950'); box.locator('button').click(); by.wait_for_timeout(1500)
    t = box.inner_text()
    check('bid accepted and buyer leads', 'You are the top bidder' in t and 'Top bid ₦950' in t, t)
    ctx = b.new_context(); ctx.route('**/world/tiles/index.json', NOTILE); w = ctx.new_page(); w.on('pageerror', lambda e: errs.append(str(e)))
    w.goto(B + '/world/?hour=11#' + city); w.wait_for_function(READY, timeout=300000); w.wait_for_selector('#livenow', timeout=30000)
    t = w.inner_text('#livenow')
    check('Farm World lists the live stall and the auction', 'Weighing fresh cassava now' in t and 'Watch' in t and pname in t and 'top ₦950' in t, t)
    pg.locator('form[aria-label="Go live"] button:has-text("Stop")').click(); pg.wait_for_timeout(1000)
    check('seller stopped', 'Go live at your stall' in pg.inner_text('body'))
    check('no page errors', not errs, errs)
    b.close()
print('all passed' if not fails else f'{len(fails)} failed: ' + ', '.join(fails)); sys.exit(1 if fails else 0)
