#!/usr/bin/env python3
"""Verified reviews (v12) in a real browser: a buyer rates a delivered item from the dashboard, the product page shows
it as a verified purchase, the seller replies once, staff hide it and it leaves the page and the rating.
Usage: python3 tests/reviews_ui.py http://127.0.0.1:8110"""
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
LOGIN = """async ([email, pw]) => { const me = await (await fetch('/api/auth.php?action=me', { credentials: 'same-origin' })).json();
  const fd = new FormData(); fd.append('action', 'login'); fd.append('email', email); fd.append('password', pw); fd.append('csrf_token', me.csrf_token || '');
  return (await (await fetch('/api/auth.php', { method: 'POST', body: fd, credentials: 'same-origin' })).json()).success; }"""
php('require "tests/php/TestCase.php"; t_db_reset_fixture(); \\DB::run("DELETE FROM rate_limits");')
tag = random.randint(10000, 99999)
ids = php('''$b = \\DB::fetch("SELECT id FROM users WHERE email='t-buyer@test.local'")["id"]; $s = \\DB::fetch("SELECT id FROM users WHERE email='t-sellera@test.local'")["id"];
  $c = \\DB::fetch("SELECT id FROM categories WHERE active=1 ORDER BY id LIMIT 1")["id"];
  $p = \\DB::insert("INSERT INTO products (seller_id,listing_type,category_id,name,slug,description,price,unit,moq,stock,origin,image,image_path,status) VALUES (?,\\"company\\",?,?,?,\\"\\",900,\\"kg\\",1,20,\\"Ibadan\\",\\"\\",\\"\\",\\"active\\")", [$s, $c, "Test review rice %(t)d", "t-review-rice-%(t)d"]);
  $o = \\DB::insert("INSERT INTO orders (order_ref,buyer_id,subtotal,shipping_cost,total,status,payment_status) VALUES (?,?,900,0,900,\\"delivered\\",\\"paid\\")", ["T-RUI-%(t)d", $b]);
  \\DB::insert("INSERT INTO order_items (order_id,product_id,seller_id,product_name,unit,price,qty,subtotal) VALUES (?,?,?,?,\\"kg\\",900,1,900)", [$o, $p, $s, "Test review rice %(t)d"]);
  echo $p, " ", $o;''' % {'t': tag}).split()
pid, oid = ids[0], ids[1]
try:
    with sync_playwright() as p:
        b = p.chromium.launch(); errs = []
        pg = b.new_page(viewport={'width': 390, 'height': 844}, is_mobile=True, has_touch=True); pg.on('pageerror', lambda e: errs.append(str(e)))
        pg.goto(B + '/'); check('buyer signs in', pg.evaluate(LOGIN, ['t-buyer@test.local', 'LocalTestPass123!']))
        pg.goto(B + '/dashboard', wait_until='networkidle'); pg.wait_for_selector('text=Rate what you received', timeout=15000)
        pg.locator('xpath=//b[normalize-space()="Test review rice %d"]/ancestor::div[2]//button[normalize-space()="Rate"]' % tag).first.click()
        pg.click('button[aria-label="4 stars"]'); pg.fill('textarea[aria-label="Your review"]', 'Clean grains, well bagged %d.' % tag)
        pg.click('button:has-text("Post review")'); pg.wait_for_selector('text=Your review is on the product page', timeout=15000)
        check('the buyer posts a review from the dashboard', True)
        check('the tap targets fit a phone', pg.evaluate('document.documentElement.scrollWidth') <= 390, pg.evaluate('document.documentElement.scrollWidth'))
        pg.goto(B + '/product/t-review-rice-%d' % tag, wait_until='networkidle'); pg.wait_for_selector('text=Reviews', timeout=15000)
        body = pg.inner_text('body')
        check('the product page shows it as a verified purchase, first name only', 'Clean grains, well bagged %d.' % tag in body and 'Bola · verified purchase' in body and 'Bola Buyer' not in body, body[-600:])
        check('the product rating follows', php('echo \\DB::fetch("SELECT CONCAT(rating, \\"|\\", reviews_count) x FROM products WHERE id=?", [%s])["x"];' % pid) == '4.00|1')
        s = b.new_page(viewport={'width': 1280, 'height': 900}); s.on('pageerror', lambda e: errs.append(str(e)))
        s.goto(B + '/'); s.evaluate(LOGIN, ['t-sellera@test.local', 'LocalTestPass123!'])
        s.goto(B + '/dashboard#reviews', wait_until='networkidle'); s.wait_for_selector('text=Clean grains, well bagged %d.' % tag, timeout=15000)
        item = s.locator('xpath=//p[normalize-space()="Clean grains, well bagged %d."]/parent::div' % tag)
        item.locator('input[aria-label="Reply to this review"]').fill('Thank you, see you next harvest.'); item.locator('button:has-text("Reply")').click()
        s.wait_for_selector('text=Your reply: Thank you, see you next harvest.', timeout=15000)
        check('the seller replies once from the dashboard', True)
        pg.goto(B + '/product/t-review-rice-%d' % tag, wait_until='networkidle'); pg.wait_for_selector('text=Seller\'s reply', timeout=15000)
        check('the reply shows on the product page', 'Thank you, see you next harvest.' in pg.inner_text('body'))
        a = b.new_page(viewport={'width': 1280, 'height': 900}); check('admin signs in', admin_login(a, B))
        a.goto(B + '/admin/?section=reviews', wait_until='networkidle')
        form = a.locator('tr', has=a.locator('text=Clean grains, well bagged %d.' % tag)).locator('form')
        form.locator('input[name=reason]').fill('Test: hiding works'); form.locator('button:has-text("Hide")').click(); a.wait_for_load_state('networkidle')
        pg.goto(B + '/product/t-review-rice-%d' % tag, wait_until='networkidle'); pg.wait_for_timeout(800)
        check('a hidden review leaves the product page', 'Clean grains, well bagged %d.' % tag not in pg.inner_text('body'))
        check('and the rating', php('echo \\DB::fetch("SELECT CONCAT(rating, \\"|\\", reviews_count) x FROM products WHERE id=?", [%s])["x"];' % pid) == '0.00|0')
        check('no script errors', not errs, errs[:3])
        b.close()
finally:
    php('\\DB::run("DELETE FROM reviews WHERE order_id=?", [%s]); \\DB::run("DELETE FROM order_items WHERE order_id=?", [%s]); \\DB::run("DELETE FROM orders WHERE id=?", [%s]); \\DB::run("DELETE FROM products WHERE id=?", [%s]); \\DB::run("DELETE FROM rate_limits");' % (oid, oid, oid, pid))
print('\n%s' % ('all passed' if not fails else '%d failed: %s' % (len(fails), ', '.join(fails))))
sys.exit(1 if fails else 0)
