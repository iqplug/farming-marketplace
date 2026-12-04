#!/usr/bin/env python3
"""Seller payouts (v12 Next) in a real browser, phone size: a seller with released escrow adds a bank account,
asks for a payout, staff mark it paid in Admin → Payouts, and the seller sees it as paid.
Usage: python3 tests/payouts_ui.py http://127.0.0.1:8110"""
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
php('require "tests/php/TestCase.php"; t_db_reset_fixture(); \\DB::run("DELETE FROM rate_limits");')
sid = php('''$s = \\DB::fetch("SELECT id FROM users WHERE email='t-sellerb@test.local'")["id"]; \\DB::run("DELETE FROM seller_payouts WHERE seller_id=?", [$s]);
  \\DB::run("DELETE FROM seller_payout_accounts WHERE seller_id=?", [$s]); \\DB::run("DELETE FROM wallet_ledger WHERE seller_id=?", [$s]);
  $b = \\DB::fetch("SELECT id FROM users WHERE email='t-buyer@test.local'")["id"]; ledgerEntry("RELEASE", 990777, $b, $s, 42500, "payouts-ui"); echo $s;''')
try:
    with sync_playwright() as p:
        b = p.chromium.launch(); errs = []
        pg = b.new_page(viewport={'width': 390, 'height': 844}, is_mobile=True, has_touch=True); pg.on('pageerror', lambda e: errs.append(str(e)))
        pg.goto(B + '/'); check('seller signs in', pg.evaluate(LOGIN, ['t-sellerb@test.local', 'LocalTestPass123!']))
        pg.goto(B + '/dashboard#payouts', wait_until='networkidle'); pg.wait_for_selector('text=Ready to be paid to you', timeout=15000)
        t = pg.inner_text('body')
        check('balance shows released escrow', '₦42,500.00' in t, t[:300]); check('asks for a bank account first', 'Add your bank account below' in t)
        pg.select_option('select', '058'); pg.fill('input[maxlength="10"]', '01234'); pg.fill('input[placeholder="As the bank has it"]', 'Bello SellerB')
        pg.click('button:has-text("Save bank account")'); pg.wait_for_timeout(1200)
        check('a short account number is refused', '10 digits' in pg.inner_text('body'))
        pg.fill('input[maxlength="10"]', '0123456789'); pg.click('button:has-text("Save bank account")'); pg.wait_for_timeout(1500)
        t = pg.inner_text('body')
        check('account saved (name confirmed by the bank, or left for staff to check)', '****6789' in t and ('IQP staff will check the name' in t or 'Name confirmed by the bank' in t), t[:500])
        pg.fill('input[inputmode="decimal"]', '50000'); pg.click('button:has-text("Request payout")'); pg.wait_for_timeout(1200)
        check('cannot ask for more than the balance', 'more than that' in pg.inner_text('body'))
        pg.click('button:has-text("All of it")'); pg.click('button:has-text("Request payout")'); pg.wait_for_timeout(1500)
        t = pg.inner_text('body')
        check('payout requested and balance drops to zero', 'Requested.' in t and '₦0.00' in t and 'Requested' in t, t[:600])
        ad = b.new_page(); check('admin signed in', admin_login(ad, B))
        ad.goto(B + '/admin/?section=payouts'); t = ad.inner_text('body')
        check('admin sees the request and the unconfirmed name', ('Bello SellerB' in t or 'TEST ACCOUNT 6789' in t) and ('Name NOT confirmed' in t or 'Name confirmed by bank' in t) and 'Automatic payouts are O' in t, t[:400])
        pid = php('echo \\DB::fetch("SELECT id FROM seller_payouts WHERE seller_id=? ORDER BY id DESC LIMIT 1", [%s])["id"];' % sid)
        for st in ('processing', 'paid'):
            f = ad.locator(f'form:has(input[name=pid][value="{pid}"])')
            f.locator('select[name=status]').select_option(st); f.locator('input[name=reference]').fill('GTB-TEST-1'); f.locator('button').click(); ad.wait_for_load_state('networkidle')
        check('staff marked it paid', php('echo \\DB::fetch("SELECT status FROM seller_payouts WHERE id=?", [%s])["status"];' % pid) == 'paid')
        pg.reload(wait_until='networkidle'); pg.wait_for_selector('text=Ready to be paid to you', timeout=15000)
        check('seller sees it paid', 'Paid' in pg.inner_text('body'))
        check('no page errors', not errs, errs)
        b.close()
finally:
    php('\\DB::run("DELETE FROM wallet_ledger WHERE seller_id=?", [%s]); \\DB::run("DELETE FROM seller_payouts WHERE seller_id=?", [%s]); \\DB::run("DELETE FROM seller_payout_accounts WHERE seller_id=?", [%s]);' % (sid, sid, sid))
print('all passed' if not fails else f'{len(fails)} failed: ' + ', '.join(fails)); sys.exit(1 if fails else 0)
