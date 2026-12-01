#!/usr/bin/env python3
"""Checks the marketplace shows nothing invented: no fixed stats, unbuilt features, unproven badges or fake testimonials.
Needs Python Playwright + Chromium. Works offline: React is served from /tmp/reactlib when cdnjs is unreachable.
Usage: python3 tests/real_content.py http://127.0.0.1:8110"""
import sys, os
from playwright.sync_api import sync_playwright
B = (sys.argv[1] if len(sys.argv) > 1 else 'http://127.0.0.1:8110').rstrip('/')
LIB = '/tmp/reactlib/node_modules'
fails = []
def check(name, ok, detail=''):
    print(('PASS ' if ok else 'FAIL ') + name + ('' if ok else '  ' + str(detail)[:200])); ok or fails.append(name)
BANNED = ['12,400', '2.8B', '98.7%', 'NAFDAC Verified', 'USDT', 'AgriLend', 'CropChain', 'FarmPass', 'since 2014', '💯', 'Forgelayer',
          'Africa\'s Most Advanced', 'Damilola, Export Farmer', 'Chinedu, Wholesale Supplier', 'Aisha, International Buyer', '19,500', '120+ countries', 'thousands of smallholder', '18.2K', '2.4K']
with sync_playwright() as p:
    b = p.chromium.launch(); ctx = b.new_context(viewport={'width': 1280, 'height': 900})
    if os.path.exists(LIB):
        ctx.route('**/*', lambda r: r.abort() if not r.request.url.startswith(B) and 'react' not in r.request.url else r.continue_())
        ctx.route('**/react.production.min.js', lambda r: r.fulfill(path=LIB + '/react/umd/react.production.min.js', content_type='application/javascript'))
        ctx.route('**/react-dom.production.min.js', lambda r: r.fulfill(path=LIB + '/react-dom/umd/react-dom.production.min.js', content_type='application/javascript'))
    pg = ctx.new_page(); errs = []
    pg.on('pageerror', lambda e: errs.append(str(e)))
    texts = {}
    for tab in ['home', 'export', 'blog', 'privacy', 'terms', 'cart', 'dashboard', 'ai']:
        pg.goto(B + '/index.html?tab=' + tab); pg.wait_for_timeout(1500)
        texts[tab] = pg.inner_text('body')
    html = open(os.path.join(os.path.dirname(__file__), '..', 'index.html'), encoding='utf8').read()
    for word in BANNED:
        # names of switched-off modules may stay in the source (Admin can turn them on); they must not be shown
        in_src = word in html and word not in ('AgriLend', 'CropChain', 'FarmPass')
        where = [t for t, x in texts.items() if word in x] + (['source'] if in_src else [])
        check('no "%s" anywhere' % word, not where, where)
    home = texts['home']
    check('home shows real numbers or the invitation', ('be one of the first sellers' in home.lower()) or ('live products' in home.lower()), home[:200])
    for tab in ['lend', 'farmpass', 'cropchain', 'insurance']:
        pg.goto(B + '/index.html?tab=' + tab); pg.wait_for_timeout(800)
        check('?tab=%s does not open a page for an unbuilt feature' % tab, 'GlobalExport' not in pg.inner_text('body'))
    # a price older than 7 days shows "last updated"
    import subprocess
    db = [l.split('=', 1)[1].strip() for l in open('/home/claude/.env') if l.startswith('DB_NAME=')][0]
    subprocess.run(['mysql', db, '-e', "INSERT INTO market_prices (crop,price,trend,source,recorded_at) VALUES ('Zz Test Yam',900,'stable','Test survey',NOW() - INTERVAL 8 DAY)"])
    subprocess.run(['php', '-r', 'require "config/helpers.php"; \\IqpBox\\Repositories\\MarketReadRepository::bustCache();'], cwd=os.path.join(os.path.dirname(os.path.abspath(__file__)), '..'))
    pg.goto(B + '/index.html'); pg.wait_for_timeout(1800)
    card = pg.locator('.stale', has_text='Zz Test Yam')
    check('stale price is marked with "last updated" and its source', card.count() > 0 and 'last updated' in card.first.inner_text() and 'Test survey' in card.first.inner_text())
    subprocess.run(['mysql', db, '-e', "DELETE FROM market_prices WHERE crop='Zz Test Yam'"])
    check('no page errors', not errs, errs)
    b.close()
print('\n%d failed' % len(fails) if fails else '\nall passed'); sys.exit(1 if fails else 0)
