#!/usr/bin/env python3
"""Admin look (Stage 2, S2-7): every admin page has the shared header, light Design B colours, no WhatsApp button,
and fits a 390 px phone without sideways scrolling. Needs Playwright + the local test accounts.
Usage: python3 tests/admin_look.py http://127.0.0.1:8110 [screenshot-dir]"""
import sys, os, re, subprocess, importlib.util
B = (sys.argv[1] if len(sys.argv) > 1 else 'http://127.0.0.1:8110').rstrip('/')
SHOTS = sys.argv[2] if len(sys.argv) > 2 else None
HERE = os.path.dirname(os.path.abspath(__file__))
src = open(os.path.join(HERE, 'admin_e2e.py')).read()
helpers = src[:src.index("subprocess.run(['php', os.path.join(HERE, 'setup_local.php')]")]
g = {'__file__': os.path.join(HERE, 'admin_e2e.py')}; sys.argv = [sys.argv[0], B]; exec(helpers, g)
subprocess.run(['php', os.path.join(HERE, 'setup_local.php')], capture_output=True)
subprocess.run(['php', os.path.join(HERE, 'clear_rate_limits.php')], capture_output=True)
s = g['C'](); s.admin_login('t-super@test.local'); s.code2fa()
fails = []
def check(name, ok, detail=''):
    print(('PASS ' if ok else 'FAIL ') + name + ('' if ok else '  ' + str(detail)[:300])); ok or fails.append(name)

SECTIONS = ['dashboard', 'products', 'orders', 'users', 'categories', 'market', 'blog', 'newsletter', 'alerts', 'rfqs', 'offers', 'disputes',
            'escrow', 'verifications', 'payouts', 'enquiries', 'inventory', 'crm', 'finance', 'kpi', 'ai', 'settings', 'reports', 'logs']
PAGES = ['/admin/?section=' + x for x in SECTIONS] + ['/admin/world.php', '/admin/crm.php', '/admin/finance.php', '/admin/hr.php', '/admin/inventory.php',
         '/admin/kpi.php', '/admin/operations.php', '/admin/documents.php', '/admin/business.php', '/admin/sop-library.php', '/admin/whatsapp_leads.php']
from playwright.sync_api import sync_playwright
with sync_playwright() as pw:
    br = pw.chromium.launch(); ctx = br.new_context(viewport={'width': 390, 'height': 844})
    ctx.add_cookies([{'name': c.name, 'value': c.value, 'url': B} for c in s.jar])
    pg = ctx.new_page(); errs = []
    pg.on('pageerror', lambda e: errs.append(str(e)))
    for path in PAGES + ['/admin/login.php']:
        errs.clear()
        if path == '/admin/login.php': ctx.clear_cookies()
        resp = pg.goto(B + path, wait_until='networkidle')
        r = pg.evaluate("""() => {
          const bg = getComputedStyle(document.body).backgroundColor;
          const dark = s => { const m = s.match(/\\d+/g); if (!m) return false; const [r,g,b] = m.map(Number); return (0.2126*r+0.7152*g+0.0722*b) < 90; };
          const wa = [...document.querySelectorAll('a[href*="wa.me"], a[href*="whatsapp"]')].filter(a => a.getBoundingClientRect().width > 0 && getComputedStyle(a).position === 'fixed').length;
          let lowText = 0; for (const e of document.querySelectorAll('.main p, .main td, .main .page-title, .card, label')) { const c = getComputedStyle(e).color; const m = c.match(/\\d+/g); if (m && (0.2126*m[0]+0.7152*m[1]+0.0722*m[2]) > 200 && !dark(getComputedStyle(e).backgroundColor)) lowText++; }
          return { top: !!document.querySelector('.admin-top'), darkBody: dark(bg), wa, over: document.documentElement.scrollWidth - innerWidth, lowText };
        }""")
        tag = path
        check('loads ' + tag, resp.status == 200, resp.status)
        check('shared header ' + tag, r['top'])
        check('light page ' + tag, not r['darkBody'])
        check('no floating WhatsApp ' + tag, r['wa'] == 0, r['wa'])
        check('fits 390 px ' + tag, r['over'] <= 0, r['over'])
        check('no white text on white ' + tag, r['lowText'] == 0, r['lowText'])
        check('no script errors ' + tag, not errs, errs[:2])
        if SHOTS: pg.screenshot(path=os.path.join(SHOTS, re.sub(r'[^a-z0-9]+', '_', path) + '.png'), full_page=False)
    br.close()
print('\n%s' % ('all passed' if not fails else '%d failed: %s' % (len(fails), ', '.join(fails))))
sys.exit(1 if fails else 0)
