"""v12 Next: /prices lists sourced market prices (never estimates), product pages show the checked market price,
and staff can record a price check in Admin → Market prices."""
import sys, os, subprocess, time
from playwright.sync_api import sync_playwright
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from admin_login import admin_login, ROOT
B = (sys.argv[1] if len(sys.argv) > 1 else 'http://127.0.0.1:8110').rstrip('/')
ok = True
def check(c, m, d=''):
    global ok; print(('PASS ' if c else 'FAIL ') + m + ('' if c else '  ' + str(d)[:200])); ok = ok and bool(c)
def q(sql): return subprocess.run(['mysql', '-uroot', '-N', '-e', sql, os.environ.get('DBN', 'iqp6')], capture_output=True, text=True).stdout.strip()
with sync_playwright() as p:
    b = p.chromium.launch(); pg = b.new_page(); errs = []; pg.on('pageerror', lambda e: errs.append(str(e)))
    r = pg.goto(B + '/prices', wait_until='networkidle'); t = pg.inner_text('body')
    check(r.status == 200, '/prices answers 200', r.status)
    check('Farm produce prices in Nigeria' in t and 'Fresh Cassava Root' in t and '₦40 per kg' in t, 'sourced cassava price shown with unit', t[:300])
    check('Dried Crayfish' not in t and 'Cassava Flour' not in t.replace('Unripe Plantain Flour', ''), 'estimates are not shown')
    check(pg.query_selector('a[href*="linkedin.com/in/tony-duru"]') is not None, 'source link present')
    pg.fill('#price-q', 'gari'); time.sleep(0.3); t2 = pg.inner_text('body')
    check('Gari (White)' in t2 and 'Fresh Cassava Root' not in t2, 'search filters the list')
    raw = subprocess.run(['curl', '-s', B + '/prices'], capture_output=True, text=True).stdout
    check('<table>' in raw and '₦40 per kg' in raw, 'server HTML has the table for search engines')
    check('/prices' in subprocess.run(['curl', '-s', B + '/sitemap.xml'], capture_output=True, text=True).stdout, 'sitemap lists /prices')
    pg.goto(B + '/product/fresh-cassava-root', wait_until='networkidle'); t = pg.inner_text('body')
    check('Market price' in t and '₦40 per kg' in t and 'all prices' in t, 'product page shows the market price', t[:400])
    check(not errs, 'no page errors', errs)
    ad = b.new_page(); check(admin_login(ad, B), 'admin signed in')
    ad.goto(B + '/admin/?section=prices'); t = ad.inner_text('body')
    check('Market prices' in t and 'Estimates to check (' in t and 'Estimate: check it' in t, 'admin list opens on estimates', t[:300])
    pid = q("SELECT id FROM products WHERE slug='dried-crayfish'")
    form = ad.locator(f'form:has(input[name=pid][value="{pid}"])')
    form.locator('input[name=price]').fill('14500'); form.locator('input[name=basis]').fill('Oyingbo market, 4 Dec, two traders'); form.locator('input[name=region]').fill('Lagos')
    form.locator('button').click(); ad.wait_for_load_state('networkidle')
    check('Price check saved. The shop price was not changed.' in ad.inner_text('body'), 'check saved without touching the price')
    check(q(f"SELECT CONCAT(confidence,'|',price,'|',region) FROM price_records WHERE product_id={pid} ORDER BY id DESC LIMIT 1") == 'checked|14500.00|Lagos', 'record stored')
    check(q(f"SELECT price FROM products WHERE id={pid}") == '15000.00', 'shop price unchanged')
    ad.goto(B + '/admin/?section=prices&only=all'); form = ad.locator(f'form:has(input[name=pid][value="{pid}"])')
    form.locator('input[name=price]').fill('x'); form.locator('input[name=basis]').fill('Oyingbo market again')
    form.locator('button').click(); ad.wait_for_load_state('networkidle')
    check('Enter a price above' in ad.inner_text('body'), 'a bad price is refused with a clear message')
    form = ad.locator(f'form:has(input[name=pid][value="{pid}"])')
    form.locator('input[name=price]').fill('14500'); form.locator('input[name=basis]').fill('Oyingbo market, 4 Dec'); form.locator('input[name=apply]').check()
    form.locator('button').click(); ad.wait_for_load_state('networkidle')
    check(q(f"SELECT price FROM products WHERE id={pid}") == '14500.00', 'with the box ticked the shop price changes')
    pg.goto(B + '/prices', wait_until='networkidle'); check('Dried Crayfish' in pg.inner_text('body') and 'checked by IQP staff' in pg.inner_text('body'), 'a staff-checked price appears publicly')
    b.close()
# put the researched figure back for the next run
subprocess.run(['php', 'scripts/apply_prices.php'], cwd=ROOT, capture_output=True)
q("UPDATE products SET price=15000 WHERE slug='dried-crayfish'"); q("DELETE FROM price_records WHERE slug='dried-crayfish' AND confidence='checked'")
print('all passed' if ok else 'SOME FAILED'); sys.exit(0 if ok else 1)
