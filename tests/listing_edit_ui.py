#!/usr/bin/env python3
"""Listing edits and quick pricing (v12), in a real browser.
A seller edits a live listing (price at once, name waits); staff see it under "Changes waiting" and approve it;
staff price a ₦0 pending product and approve it in one step; approving a ₦0 product without a price is refused.
Usage: python3 tests/listing_edit_ui.py http://127.0.0.1:8110"""
import sys, os, random, subprocess
from playwright.sync_api import sync_playwright
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from admin_login import admin_login
B = (sys.argv[1] if len(sys.argv) > 1 else 'http://127.0.0.1:8110').rstrip('/')
ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
fails = []
def check(name, ok, detail=''):
    print(('PASS ' if ok else 'FAIL ') + name + ('' if ok else '  ' + str(detail)[:300])); ok or fails.append(name)
def php(code): return subprocess.run(['php', '-r', 'require "config/helpers.php"; ' + code], cwd=ROOT, capture_output=True, text=True).stdout.strip()
def one(q): return php('$r = \\DB::fetch(%r); echo $r ? implode("|", array_map("strval", array_values($r))) : "";' % q)
LOGIN = """async ([email, pw]) => { const me = await (await fetch('/api/auth.php?action=me', { credentials: 'same-origin' })).json();
  const fd = new FormData(); fd.append('action', 'login'); fd.append('email', email); fd.append('password', pw); fd.append('csrf_token', me.csrf_token || '');
  return (await (await fetch('/api/auth.php', { method: 'POST', body: fd, credentials: 'same-origin' })).json()).success; }"""
php('require "tests/php/TestCase.php"; t_db_reset_fixture(); \\DB::run("DELETE FROM rate_limits");')
tag = random.randint(10000, 99999)
sa = one("SELECT id FROM users WHERE email='t-sellera@test.local'")
cat = one("SELECT id FROM categories WHERE active=1 ORDER BY id LIMIT 1")
live = php('echo \\DB::insert("INSERT INTO products (seller_id,listing_type,category_id,name,slug,description,price,unit,moq,stock,origin,image,image_path,status) VALUES (?,\\"company\\",?,?,?,\\"Old words\\",40000,\\"bag\\",1,20,\\"Ibadan, Oyo\\",\\"\\",\\"\\",\\"active\\")", [%s, %s, "Test live garri %d", "t-live-garri-%d"]);' % (sa, cat, tag, tag))
zero = php('echo \\DB::insert("INSERT INTO products (seller_id,listing_type,category_id,name,slug,description,price,unit,moq,stock,origin,image,image_path,status) VALUES (?,\\"company\\",?,?,?,\\"\\",0,\\"kg\\",1,20,\\"Kano\\",\\"\\",\\"\\",\\"pending\\")", [%s, %s, "Test unpriced beans %d", "t-unpriced-%d"]);' % (sa, cat, tag, tag))
try:
    with sync_playwright() as p:
        b = p.chromium.launch(); pg = b.new_page(viewport={'width': 1280, 'height': 900}); errs = []
        pg.on('pageerror', lambda e: errs.append(str(e)))
        pg.goto(B + '/'); check('seller signs in', pg.evaluate(LOGIN, ['t-sellera@test.local', 'LocalTestPass123!']))
        pg.goto(B + '/dashboard#products', wait_until='networkidle')
        row = pg.locator('div', has=pg.locator('text="Test live garri %d"' % tag)).last
        pg.wait_for_selector('text=Test live garri %d' % tag, timeout=15000)
        pg.locator('xpath=//a[normalize-space()="Test live garri %d"]/ancestor::div[3]//button[normalize-space()="Edit"]' % tag).first.click()
        form = pg.locator('form:has(button:has-text("Save changes"))')
        form.locator('input[name=price]').fill('38500'); form.locator('input[name=name]').fill('Test live garri %d yellow' % tag)
        form.locator('button:has-text("Save changes")').click()
        pg.wait_for_selector('text=Price and stock changes are live now', timeout=15000)
        check('the seller is told what is live and what waits', True)
        check('price changed at once, name not yet', one('SELECT price, name FROM products WHERE id=%s' % live) == '38500.00|Test live garri %d' % tag, one('SELECT price, name FROM products WHERE id=%s' % live))
        pg.wait_for_selector('text=Changes waiting for review', timeout=10000)
        check('the list shows "Changes waiting for review"', True)
        check('no script errors in the dashboard', not errs, errs[:3])
        ctx = b.new_context(viewport={'width': 1280, 'height': 900}); ap = ctx.new_page()
        check('admin signs in', admin_login(ap, B))
        ap.goto(B + '/admin/?section=products&s=changes', wait_until='networkidle')
        body = ap.inner_text('body')
        check('admin sees the change, old and new name', "Seller's changes waiting" in body and 'Test live garri %d yellow' % tag in body, body[:300])
        ap.locator('form:has(input[name=decision][value=approve])').filter(has=ap.locator('input[name=pid][value="%s"]' % live)).locator('button').click()
        ap.wait_for_load_state('networkidle')
        check('approved: the new name is live', one('SELECT name, IFNULL(pending_changes,"") FROM products WHERE id=%s' % live) == 'Test live garri %d yellow|' % tag)
        ap.goto(B + '/admin/?section=products&s=pending&q=' + 'Test+unpriced+beans+%d' % tag, wait_until='networkidle')
        f = ap.locator('form:has(input[name=act][value=product_price_approve])').filter(has=ap.locator('input[name=pid][value="%s"]' % zero))
        check('a ₦0 product shows an empty price box', f.locator('input[name=price]').input_value() == '')
        f.locator('input[name=price]').fill('1500'); f.locator('button').click(); ap.wait_for_load_state('networkidle')
        check('price and approve in one step', one('SELECT price, status FROM products WHERE id=%s' % zero) == '1500.00|active', one('SELECT price, status FROM products WHERE id=%s' % zero))
        php('\\DB::run("UPDATE products SET price=0, status=\\"pending\\" WHERE id=?", [%s]);' % zero)
        tok = ap.evaluate("document.querySelector('input[name=csrf_token]').value")
        r = ap.evaluate("""async ([pid, tok]) => { const fd = new FormData(); fd.append('act','product_status'); fd.append('pid', pid); fd.append('status','active'); fd.append('csrf_token', tok);
            await fetch('/admin/', { method: 'POST', body: fd, credentials: 'same-origin' }); return true; }""", [zero, tok])
        check('approving a ₦0 product without a price is refused', one('SELECT status FROM products WHERE id=%s' % zero) == 'pending')
        b.close()
finally:
    php('\\DB::run("DELETE FROM products WHERE id IN (?,?)", [%s, %s]); \\DB::run("DELETE FROM rate_limits");' % (live, zero))
print('\n%s' % ('all passed' if not fails else '%d failed: %s' % (len(fails), ', '.join(fails))))
sys.exit(1 if fails else 0)
