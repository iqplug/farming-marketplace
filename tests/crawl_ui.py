#!/usr/bin/env python3
"""Clicks every button on every page and dashboard tab for a guest, a buyer and a seller, and opens every admin section.
Fails on: a page error, a console error, a same-site request answering 4xx/5xx, a PHP warning in admin, or a button that
does nothing (no request, no change to the page, no navigation). Buttons that only re-select what is already selected
are skipped (aria-pressed/aria-selected true, or a submit whose form is not filled in yet).
Usage: python3 tests/crawl_ui.py http://127.0.0.1:8110"""
import sys, os, re, subprocess
from playwright.sync_api import sync_playwright
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from admin_login import admin_login
B = (sys.argv[1] if len(sys.argv) > 1 else 'http://127.0.0.1:8110').rstrip('/')
ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
SKIP = re.compile(r'(delete|remove|log ?out|sign out|cancel|leave|revoke|withdraw|pay |pay$|place order|confirm|reject|decline|suspend|ban|reset|refund|release|close account|send|post|save|submit|upload|create|bid|pledge|join|apply|approve|report|book|rent|go live|start|order|buy|add to cart|record)', re.I)
IGNORE_CONSOLE = re.compile(r'(ws://127\.0\.0\.1|ERR_TUNNEL|ERR_NAME_NOT_RESOLVED|youtube|facebook|cloudflareinsights|ERR_CONNECTION|net::ERR_FAILED|Failed to load resource: net::)', re.I)
TABS = ["", "shop", "faq", "prices", "haulage", "ai", "journey", "export", "weather", "contact", "privacy", "terms", "tracking", "login", "register", "b2b", "blog", "orders"]
DASH = ['overview', 'products', 'reviews', 'payouts', 'bags', 'marketdays', 'groupbuys', 'auctions', 'tools', 'farm', 'coop', 'export', 'orders', 'baskets', 'agent', 'wallet', 'score', 'alerts', 'account']
LOGIN = """async ([email, pw]) => { const me = await (await fetch('/api/auth.php?action=me')).json(); const fd = new FormData(); fd.append('action','login'); fd.append('email',email); fd.append('password',pw); fd.append('csrf_token', me.csrf_token||''); return (await (await fetch('/api/auth.php',{method:'POST',body:fd})).json()).success; }"""
MARK = """() => { const els = [...document.querySelectorAll('main button, main a[href], main [role=button]')].filter(e => e.offsetParent && !e.disabled && e.getAttribute('aria-pressed') !== 'true' && e.getAttribute('aria-selected') !== 'true');
  els.forEach((e, i) => e.setAttribute('data-crawl', i)); return els.length; }"""
fails = []
def fail(where, what):
    fails.append(f'{where}: {what}'); print('FAIL', where, '-', str(what)[:240])
subprocess.run(['php', '-r', 'require "config/helpers.php"; \\DB::run("DELETE FROM rate_limits");'], cwd=ROOT)
def crawl(pg, where):
    n = pg.evaluate(MARK)
    for i in range(min(n, 80)):
        el = pg.locator(f'[data-crawl="{i}"]')
        if not el.count(): continue
        try: txt = (el.inner_text(timeout=500) or el.get_attribute('aria-label') or '').strip().replace('\n', ' ')[:60]
        except Exception: continue
        href = el.get_attribute('href') or ''
        if not txt or SKIP.search(txt): continue
        if href and (href.startswith(('http', 'mailto', 'tel', 'https://wa.me')) and not href.startswith(B)): continue
        invalid = pg.evaluate("(e) => { const f = e.form || e.closest('form'); return !!(f && (e.type === 'submit' || e.tagName === 'BUTTON') && !f.checkValidity()); }", el.element_handle())
        if invalid: continue
        before = pg.evaluate("() => [location.href, (document.querySelector('main')||document.body).outerHTML]")
        reqs = []; h = lambda r: reqs.append(r.url); pg.on('request', h)
        try: el.click(timeout=1500, no_wait_after=True)
        except Exception: pg.remove_listener('request', h); continue
        pg.wait_for_timeout(600); pg.remove_listener('request', h)
        for extra in pg.context.pages[1:]: extra.close()
        after = pg.evaluate("() => [location.href, (document.querySelector('main')||document.body).outerHTML]")
        toast = pg.evaluate("() => [...document.querySelectorAll('[role=status], [role=alert], .toast, .iqp-toast')].some((e) => e.textContent.trim())")
        if before == after and not reqs and not toast: fail(where, f'button does nothing: "{txt}"')
        if after[0] != before[0]:
            pg.go_back(); pg.wait_for_timeout(700); pg.evaluate(MARK)
def visit(ctx, where, url, click=True):
    pg = ctx.new_page()
    pg.on('pageerror', lambda e: fail(where, 'page error ' + str(e)))
    pg.on('console', lambda m: fail(where, 'console ' + m.text) if m.type == 'error' and not IGNORE_CONSOLE.search(m.text) else None)
    pg.on('response', lambda r: fail(where, f'{r.status} {r.url[len(B):]}') if r.url.startswith(B) and r.status >= 400 and '/cdn-cgi/' not in r.url else None)
    pg.goto(B + url, wait_until='networkidle', timeout=45000); pg.wait_for_timeout(900)
    if click: crawl(pg, where)
    pg.close()
with sync_playwright() as p:
    b = p.chromium.launch()
    for role, email in [('guest', None), ('buyer', 't-buyer@test.local'), ('seller', 't-sellera@test.local')]:
        ctx = b.new_context(viewport={'width': 1280, 'height': 900}); pg = ctx.new_page(); pg.goto(B + '/')
        if email: pg.evaluate(LOGIN, [email, 'LocalTestPass123!'])
        pg.close()
        for t in TABS: visit(ctx, f'{role} /{t}', '/' + t)
        if email:
            for t in DASH: visit(ctx, f'{role} dashboard#{t}', '/dashboard#' + t)
            visit(ctx, f'{role} /cart', '/cart'); visit(ctx, f'{role} /notifications', '/notifications'); visit(ctx, f'{role} /messages', '/messages')
        ctx.close()
    ctx = b.new_context(viewport={'width': 1280, 'height': 900}); ad = ctx.new_page(); admin_login(ad, B)
    sections = re.findall(r"^\s*'([a-z0-9_]+)'\s*=>\s*\['", open(os.path.join(ROOT, 'admin/index.php')).read(), re.M)
    for s in sections:
        r = ad.goto(B + '/admin/?section=' + s, wait_until='networkidle'); t = ad.inner_text('body')
        if r.status >= 400: fail('admin ' + s, r.status)
        for w in ['Fatal error', 'Warning:', 'Notice:', 'Deprecated:', 'Uncaught', 'SQLSTATE']:
            if w in t: fail('admin ' + s, t[t.index(w):t.index(w) + 160].replace('\n', ' '))
    b.close()
print('all passed' if not fails else f'{len(fails)} failed: ' + '; '.join(fails[:30])); sys.exit(1 if fails else 0)
