#!/usr/bin/env python3
"""Partner services (v12 Later). Off: no Partner services tab. On (PARTNERS_ON=1 when the site has PARTNER_CASH_ADVANCE_*
and PARTNER_PAY_LATER_* set): a seller with released sales asks for a cash advance with consent, a buyer asks for pay
later on an unpaid order, staff record the partner's answer and the user sees it.
Usage: python3 tests/partners_ui.py http://127.0.0.1:8110"""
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
on = os.environ.get('PARTNERS_ON') == '1'
ref = php('require "tests/php/TestCase.php"; $i = t_db_reset_fixture(); \\DB::run("DELETE FROM rate_limits"); \\DB::run("DELETE FROM partner_requests WHERE user_id IN (?,?)", [$i["sellerA"], $i["buyer"]]);'
          '\\DB::run("DELETE FROM wallet_ledger WHERE note=\'UI partner release\'"); ledgerEntry("RELEASE", 0, $i["buyer"], $i["sellerA"], 300000, "UI partner release");'
          '$ref = "T-PUI-" . random_int(100000, 999999); \\DB::insert("INSERT INTO orders (order_ref,buyer_id,subtotal,shipping_cost,total,status,payment_status) VALUES (?,?,50000,0,50500,\'pending\',\'unpaid\')", [$ref, $i["buyer"]]); echo $ref;')
with sync_playwright() as p:
    b = p.chromium.launch(); errs = []
    se = b.new_page(); se.on('pageerror', lambda e: errs.append(str(e)))
    se.goto(B + '/'); se.evaluate(LOGIN, ['t-sellera@test.local', 'LocalTestPass123!'])
    se.goto(B + '/dashboard', wait_until='networkidle'); se.wait_for_timeout(1000)
    if not on:
        check('no Partner services tab while every partner is off', 'Partner services' not in se.inner_text('body'))
    else:
        se.goto(B + '/dashboard#partners', wait_until='networkidle'); se.wait_for_selector('form[aria-label="Cash advance"]', timeout=15000)
        f = se.locator('form[aria-label="Cash advance"]'); t = f.inner_text()
        check('seller sees the advance limit', 'up to ₦' in t and 'Test Lender' in t, t)
        f.get_by_label('Amount (₦)').fill('40000'); f.get_by_label('What is it for?').fill('Buy cassava stems')
        check('cannot send without consent', f.locator('button:has-text("Send request")').is_disabled())
        f.locator('input[type=checkbox]').check(); f.locator('button:has-text("Send request")').click(); se.wait_for_timeout(1500)
        check('cash advance request sent', 'Sent to Test Lender' in se.inner_text('body') and 'waiting for the partner' in se.inner_text('body'), se.inner_text('body')[-400:])
        by = b.new_page(); by.on('pageerror', lambda e: errs.append(str(e)))
        by.goto(B + '/'); by.evaluate(LOGIN, ['t-buyer@test.local', 'LocalTestPass123!'])
        by.goto(B + '/orders/' + ref, wait_until='networkidle'); by.wait_for_selector('text=Pay later with Test BNPL', timeout=15000)
        by.click('text=Pay later with Test BNPL'); by.locator('[aria-label="Partner services"] input[type=checkbox]').check(); by.click('text=Send request'); by.wait_for_timeout(1500)
        check('pay later request sent from the order page', 'Sent to Test BNPL' in by.inner_text('body'))
        ad = b.new_page(); check('admin signed in', admin_login(ad, B))
        ad.goto(B + '/admin/?section=partners'); row = ad.locator('tr:has-text("Buy cassava stems")')
        row.locator('select[name=status]').select_option('approved'); row.locator('input[name=note]').fill('Approved, paid to your bank'); row.locator('button').click(); ad.wait_for_load_state('networkidle')
        check('staff recorded the answer', 'The user was told' in ad.inner_text('body'))
        se.reload(wait_until='networkidle'); se.wait_for_timeout(1000)
        check('seller sees the answer', 'Approved, paid to your bank' in se.inner_text('body'))
    check('no page errors', not errs, errs)
    b.close()
print('all passed' if not fails else f'{len(fails)} failed: ' + ', '.join(fails)); sys.exit(1 if fails else 0)
