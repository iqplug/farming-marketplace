#!/usr/bin/env python3
"""v13 Phase A in the browser: grade + handover code on the order page, save as basket and reorder, agent console,
seller tools, language picker, and the new admin pages.  Usage: python3 tests/v13a_ui.py http://127.0.0.1:8110"""
import sys, os, subprocess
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
IMG = os.path.join(ROOT, 'assets/images/icon-192.png')
ref = php('\\DB::run("DELETE FROM rate_limits"); \\DB::run("DELETE sb FROM saved_baskets sb JOIN users u ON u.id = sb.buyer_id WHERE u.email = \'t-buyer@test.local\'");   [$i, $oid, $ref] = v13_paid_order(2); \\IqpBox\\Services\\TradeService::dispatch($ref, (int)$i["sellerA"], "WB-UI", null);'
          '\\DB::run("DELETE af FROM agent_farmers af JOIN agents a ON a.id=af.agent_id WHERE a.user_id=?", [$i["buyer"]]); \\DB::run("DELETE FROM agents WHERE user_id=?", [$i["buyer"]]); echo $ref;')
with sync_playwright() as p:
    b = p.chromium.launch(); errs = []
    se = b.new_page(); se.on('pageerror', lambda e: errs.append(str(e)))
    se.goto(B + '/'); se.evaluate(LOGIN, ['t-sellera@test.local', 'LocalTestPass123!'])
    se.goto(B + '/orders/' + ref, wait_until='networkidle'); se.wait_for_selector('[aria-label="Quality grades"]', timeout=15000)
    q = se.locator('[aria-label="Quality grades"]'); q.locator('select').first.select_option('B'); q.locator('input[type=file]').first.set_input_files(IMG)
    q.locator('button:has-text("Save grade")').first.click(); se.wait_for_timeout(1500)
    check('seller grades the line with a photo', 'Grade B (seller)' in q.inner_text(), q.inner_text())
    by = b.new_page(); by.on('pageerror', lambda e: errs.append(str(e)))
    by.goto(B + '/'); by.evaluate(LOGIN, ['t-buyer@test.local', 'LocalTestPass123!'])
    by.goto(B + '/orders/' + ref, wait_until='networkidle'); by.wait_for_selector('[data-handover-code]', timeout=15000)
    code = by.inner_text('[data-handover-code]').strip()
    check('buyer sees a 6-digit handover code and the grade', len(code) == 6 and code.isdigit() and 'Grade B' in by.inner_text('body'), code)
    h = se.locator('[aria-label="Record the handover"]'); h.locator('input[inputmode=numeric]').fill('000000' if code != '000000' else '111111'); h.locator('button:has-text("Record handover")').click(); se.wait_for_timeout(1200)
    check('a wrong code is refused', 'Wrong code' in h.inner_text(), h.inner_text())
    h.locator('input[inputmode=numeric]').fill(code); h.locator('button:has-text("Record handover")').click(); se.wait_for_timeout(1500)
    check('the right code records the handover', 'Handover recorded' in se.inner_text('body') or 'Handed over with your code' in se.inner_text('body'), h.inner_text())
    by.reload(wait_until='networkidle'); by.wait_for_timeout(1200)
    check('buyer sees the handover and the order delivered', 'Handed over with your code' in by.inner_text('body'))
    sb = by.locator('[aria-label="Save as basket"]'); sb.locator('input').fill('Weekly UI basket'); sb.locator('button').click(); by.wait_for_timeout(1200)
    check('order saved as a basket', 'Basket saved' in sb.inner_text(), sb.inner_text())
    php('$b = \\DB::fetch("SELECT id FROM users WHERE email=\'t-buyer@test.local\'")["id"]; \\DB::run("DELETE FROM cart WHERE user_id=?", [$b]);')
    by.goto(B + '/dashboard#baskets', wait_until='networkidle'); by.wait_for_selector('[data-basket]', timeout=15000)
    row = by.locator('[data-basket]:has-text("Weekly UI basket")').first; row.locator('button:has-text("Put in cart")').click(); by.wait_for_timeout(1200)
    check('basket goes into the cart', 'added to your cart' in by.inner_text('body'))
    row.locator('select').select_option('weekly'); by.wait_for_timeout(1200)
    check('repeat set, nothing charged', 'nothing is charged' in by.inner_text('body'))
    check('spend report shown with CSV link', 'Spend, last 6 months' in by.inner_text('body') and by.locator('a:has-text("CSV")').count() == 1)
    by.goto(B + '/dashboard#agent', wait_until='networkidle'); by.wait_for_selector('[aria-label="Become an agent"]', timeout=15000)
    by.locator('[aria-label="Become an agent"] input').fill('Saki West, Oyo'); by.click('button:has-text("Apply")'); by.wait_for_timeout(1200)
    check('agent application sent', 'Application sent' in by.inner_text('body'))
    php('$b = \\DB::fetch("SELECT id FROM users WHERE email=\'t-buyer@test.local\'")["id"]; \\DB::run("UPDATE agents SET status=\'approved\', commission_pct=3 WHERE user_id=?", [$b]);')
    by.reload(wait_until='networkidle'); by.wait_for_selector('[aria-label="Register a farmer"]', timeout=15000)
    f = by.locator('[aria-label="Register a farmer"]')
    import random
    for lab, val in [('Full name', 'Musa Bello UI'), ('Phone', '0803' + str(random.randint(1000000, 9999999))), ('Village', 'Ogboro'), ('LGA', 'Saki West'), ('State', 'Oyo')]: f.get_by_label(lab, exact=True).fill(val)
    f.locator('button[type=submit]').click(); by.wait_for_timeout(1000)
    check('consent is required', 'must agree' in by.inner_text('body'))
    f.locator('input[type=checkbox]').check(); f.locator('button[type=submit]').click(); by.wait_for_timeout(1500)
    check('farmer registered and listed', 'Farmer registered' in by.inner_text('body') and 'Musa Bello UI' in by.inner_text('body'), by.inner_text('body')[-400:])
    se.goto(B + '/dashboard#tools', wait_until='networkidle'); se.wait_for_selector('text=Last 14 days', timeout=15000)
    check('seller tools show 14-day numbers', 'paid order(s)' in se.inner_text('body'))
    se.locator('button:has-text("Market price")').first.click(); se.wait_for_timeout(1000)
    check('market price hint answers', 'Checked market price' in se.inner_text('body') or 'No checked market price yet' in se.inner_text('body'))
    lg = b.new_page(); lg.goto(B + '/', wait_until='networkidle'); lg.select_option('select[aria-label=Language]', 'pcm'); lg.wait_for_load_state('networkidle'); lg.wait_for_timeout(800)
    check('language picker switches the header to Pidgin (marked draft)', 'Market' in lg.inner_text('header') and 'Pidgin (draft)' in lg.inner_text('footer'), lg.inner_text('header')[:200])
    lg.evaluate("localStorage.removeItem('iqp_lang')")
    ad = b.new_page(); check('admin signed in', admin_login(ad, B))
    for sec, word in [('agents', 'Saki West'), ('quality', 'Quality grades'), ('worldresults', 'Farm World share'), ('languages', 'native speaker')]:
        ad.goto(B + '/admin/?section=' + sec); check('admin ' + sec + ' page', word in ad.inner_text('body'), ad.inner_text('body')[:200])
    check('no page errors', not errs, errs)
    b.close()
print('all passed' if not fails else f'{len(fails)} failed: ' + ', '.join(fails)); sys.exit(1 if fails else 0)
