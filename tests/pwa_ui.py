#!/usr/bin/env python3
"""Installable app and offline page (v12 Later): the manifest is valid with real icons, the service worker installs,
and with the connection off a page the visitor has not opened shows the offline page while a public page they opened
still opens. API answers are never served from the cache.  Usage: python3 tests/pwa_ui.py http://127.0.0.1:8110"""
import sys, json, urllib.request
from playwright.sync_api import sync_playwright
B = (sys.argv[1] if len(sys.argv) > 1 else 'http://127.0.0.1:8110').rstrip('/')
fails = []
def check(name, ok, detail=''):
    print(('PASS ' if ok else 'FAIL ') + name + ('' if ok else '  ' + str(detail)[:300])); ok or fails.append(name)
m = json.loads(urllib.request.urlopen(B + '/site.webmanifest').read())
check('manifest has name, start url and 192/512 icons', m['name'] == 'IQP Farms' and {i['sizes'] for i in m['icons']} == {'192x192', '512x512'})
for i in m['icons']:
    check('icon ' + i['sizes'] + ' loads', urllib.request.urlopen(B + i['src']).status == 200)
with sync_playwright() as p:
    b = p.chromium.launch(); ctx = b.new_context(); pg = ctx.new_page(); errs = []; pg.on('pageerror', lambda e: errs.append(str(e)))
    pg.goto(B + '/prices', wait_until='networkidle')
    ready = pg.evaluate("async () => { const r = await navigator.serviceWorker.ready; return !!r.active; }")
    check('service worker installed', ready)
    pg.reload(wait_until='networkidle')       # now controlled; this copy of /prices is stored
    check('page is controlled by the worker', pg.evaluate("() => !!navigator.serviceWorker.controller"))
    ctx.set_offline(True)
    pg.goto(B + '/terms', wait_until='domcontentloaded')
    check('unvisited page offline shows the offline page', 'You are offline' in pg.inner_text('body'), pg.inner_text('body')[:200])
    pg.goto(B + '/prices', wait_until='domcontentloaded')
    # The page's own content, not the offline page (the app's "You are offline" message may show as a notice on top).
    check('a public page opened before still opens offline', 'Farm produce prices' in pg.inner_text('main') and 'rice' in pg.inner_text('main').lower(), pg.inner_text('body')[:200])
    api = pg.evaluate("async () => { try { await fetch('/api/settings.php'); return 'served'; } catch (e) { return 'failed'; } }")
    check('API calls are never answered from the cache', api == 'failed', api)
    ctx.set_offline(False)
    check('no page errors', not errs, errs)
    b.close()
print('all passed' if not fails else f'{len(fails)} failed: ' + ', '.join(fails)); sys.exit(1 if fails else 0)
