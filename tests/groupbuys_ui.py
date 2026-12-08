#!/usr/bin/env python3
"""Group buying (v12 Next) in a real browser: a seller opens a group buy, a buyer sees it on the product page and pledges,
a second pledge meets the target, the seller closes it, and the buyer has an unpaid order at the group price.
Usage: python3 tests/groupbuys_ui.py http://127.0.0.1:8110"""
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
CLEAN = '''$pid = %s; foreach (\\DB::fetchAll("SELECT id FROM group_buys WHERE product_id=?", [$pid]) as $g) \\DB::run("DELETE FROM group_buy_pledges WHERE group_buy_id=?", [$g["id"]]);
  \\DB::run("DELETE FROM group_buys WHERE product_id=?", [$pid]); \\DB::run("DELETE i FROM order_items i JOIN orders o ON o.id=i.order_id WHERE o.notes=\\"Group buy\\""); \\DB::run("DELETE FROM orders WHERE notes=\\"Group buy\\"");'''
pid, slug = php('require "tests/php/TestCase.php"; $i = t_db_reset_fixture(); \\DB::run("DELETE FROM rate_limits"); $p = $i["products"]["sellerA"][0]; \\DB::run("UPDATE products SET price=650, stock=1000 WHERE id=?", [$p]); echo $p, "|", \\DB::fetch("SELECT slug FROM products WHERE id=?", [$p])["slug"];').split('|')
php(CLEAN % pid)
try:
    with sync_playwright() as p:
        b = p.chromium.launch(); errs = []
        s = b.new_page(); s.on('pageerror', lambda e: errs.append(str(e)))
        s.goto(B + '/'); check('seller signs in', s.evaluate(LOGIN, ['t-sellera@test.local', 'LocalTestPass123!']))
        s.goto(B + '/dashboard#groupbuys', wait_until='networkidle'); s.wait_for_selector('text=Start a group buy', timeout=15000)
        s.select_option('form select', pid)
        s.fill('input[inputmode="decimal"]', '550'); s.fill('input[type="number"] >> nth=0', '100'); s.fill('input[type="number"] >> nth=1', '10')
        s.fill('input[type="datetime-local"]', (datetime.datetime.now() + datetime.timedelta(days=2)).strftime('%Y-%m-%dT%H:%M'))
        s.click('button:has-text("Open group buy")'); s.wait_for_timeout(1200)
        check('group buy opened', 'Group buy is open' in s.inner_text('body'), s.inner_text('body')[:300])
        u = b.new_page(viewport={'width': 390, 'height': 844}, is_mobile=True, has_touch=True); u.on('pageerror', lambda e: errs.append(str(e)))
        u.goto(B + '/'); u.evaluate(LOGIN, ['t-buyer@test.local', 'LocalTestPass123!'])
        u.goto(B + '/product/' + slug, wait_until='networkidle'); u.wait_for_selector('section[aria-label="Group buy"]', timeout=15000)
        t = u.inner_text('section[aria-label="Group buy"]')
        check('product page shows the group price and that nobody pays unless the target is met', '₦550' in t and 'Nobody pays unless' in t and '0 of 100' in t, t)
        u.fill('section[aria-label="Group buy"] input', '5'); u.click('button:has-text("Pledge")'); u.wait_for_timeout(1000)
        check('too small a pledge is refused', 'smallest pledge is 10' in u.inner_text('body'))
        u.fill('section[aria-label="Group buy"] input', '70'); u.click('button:has-text("Pledge")'); u.wait_for_timeout(1200)
        check('pledge saved and shown', 'your pledge: 70' in u.inner_text('section[aria-label="Group buy"]'))
        php('$g = \\DB::fetch("SELECT id FROM group_buys WHERE product_id=? AND status=\'open\'", [%s])["id"]; $b2 = (int)(\\DB::fetch("SELECT id FROM users WHERE email=\'t-buyer2@test.local\'")["id"] ?? 0) ?: (int)\\DB::insert("INSERT INTO users (name,email,password,role,status,verified) VALUES (\'Bisi Buyer2\',\'t-buyer2@test.local\',\'x\',\'buyer\',\'active\',1)"); \\IqpBox\\Services\\GroupBuyService::pledge($b2, $g, 40);' % pid)
        s.reload(wait_until='networkidle'); s.wait_for_selector('text=Close now and send orders', timeout=15000)
        s.click('button:has-text("Close now and send orders")'); s.wait_for_timeout(1500)
        check('seller closed it and orders went out', 'Closed: 2 order(s)' in s.inner_text('body'), s.inner_text('body')[:300])
        ref = php('echo \\DB::fetch("SELECT o.order_ref FROM group_buy_pledges g JOIN orders o ON o.id=g.order_id JOIN users u ON u.id=g.buyer_id WHERE u.email=\'t-buyer@test.local\' ORDER BY g.id DESC LIMIT 1")["order_ref"] ?? "";')
        u.goto(B + '/orders/' + ref, wait_until='networkidle'); u.wait_for_timeout(1500); t = u.inner_text('body')
        check('buyer has an unpaid order at the group price to pay', ref != '' and '38,885' in t and ('Pay' in t or 'pay' in t), t[:500])
        check('no page errors', not errs, errs)
        b.close()
finally:
    php(CLEAN % pid)
print('all passed' if not fails else f'{len(fails)} failed: ' + ', '.join(fails)); sys.exit(1 if fails else 0)
