#!/usr/bin/env python3
"""Haulage board (v12 Later): a buyer posts a load, a seller quotes, the buyer accepts and both see each other's phone.
Usage: python3 tests/haulage_ui.py http://127.0.0.1:8110"""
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
php('require "tests/php/TestCase.php"; $i = t_db_reset_fixture(); \\DB::run("DELETE FROM rate_limits"); \\DB::run("UPDATE haulage_loads SET status=\'cancelled\' WHERE status IN (\'open\',\'booked\')");'
    '\\DB::run("UPDATE users SET phone=? WHERE id=?", ["+2348011112222", $i["buyer"]]); \\DB::run("UPDATE users SET phone=? WHERE id=?", ["+2348033334444", $i["sellerB"]]);')
with sync_playwright() as p:
    b = p.chromium.launch(); errs = []
    guest = b.new_page(); guest.on('pageerror', lambda e: errs.append(str(e)))
    guest.goto(B + '/haulage', wait_until='networkidle')
    check('haulage page loads for guests with the safety note', 'Haulage board' in guest.inner_text('body') and 'escrow does not cover haulage' in guest.inner_text('body'))
    by = b.new_page(); by.on('pageerror', lambda e: errs.append(str(e)))
    by.goto(B + '/'); by.evaluate(LOGIN, ['t-buyer@test.local', 'LocalTestPass123!'])
    by.goto(B + '/haulage', wait_until='networkidle'); form = by.locator('form[aria-label="Post a load"]')
    for lab, val in [('From', 'Bodija, Ibadan'), ('To', 'Mile 12, Lagos'), ('Cargo', '40 bags of garri UI'), ('Weight (kg)', '2000')]:
        form.get_by_label(lab, exact=True).fill(val)
    form.get_by_label('Pickup date').fill((datetime.date.today() + datetime.timedelta(days=3)).isoformat())
    form.locator('button').click(); by.wait_for_timeout(1500)
    check('load posted and listed', 'Load posted' in by.inner_text('body') and '40 bags of garri UI' in by.inner_text('section[aria-label="Open loads"]'))
    se = b.new_page(); se.on('pageerror', lambda e: errs.append(str(e)))
    se.goto(B + '/'); se.evaluate(LOGIN, ['t-sellerb@test.local', 'LocalTestPass123!'])
    se.goto(B + '/haulage', wait_until='networkidle')
    row = se.locator('[data-load]:has-text("40 bags of garri UI")'); row.locator('button:has-text("Quote")').click()
    row.get_by_label('Your price (₦)').fill('150000'); row.get_by_label('Vehicle').fill('Mitsubishi Canter 5t'); row.locator('button:has-text("Send quote")').click(); se.wait_for_timeout(1500)
    check('hauler quoted, no phone shown yet', 'Quote sent' in se.inner_text('body') and '+2348011112222' not in se.inner_text('body'))
    by.reload(wait_until='networkidle'); by.wait_for_selector('section[aria-label="Your loads and quotes"]')
    mine = by.locator('section[aria-label="Your loads and quotes"]')
    check('poster sees the quote without the hauler phone', '₦150,000' in mine.inner_text() and '+2348033334444' not in mine.inner_text(), mine.inner_text()[:300])
    mine.locator('button:has-text("Accept")').first.click(); by.wait_for_timeout(1500)
    check('booked, hauler phone shown to poster', '+2348033334444' in by.inner_text('body'), by.inner_text('body')[-500:])
    se.reload(wait_until='networkidle'); se.wait_for_timeout(800)
    check('hauler now sees the customer phone', '+2348011112222' in se.inner_text('body'))
    check('no page errors', not errs, errs)
    b.close()
print('all passed' if not fails else f'{len(fails)} failed: ' + ', '.join(fails)); sys.exit(1 if fails else 0)
