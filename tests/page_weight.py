#!/usr/bin/env python3
"""Page weight and images (Stage 2, S2-5). Needs Python Playwright + Chromium.
Usage: python3 tests/page_weight.py http://127.0.0.1:8110"""
import sys
from playwright.sync_api import sync_playwright
B = (sys.argv[1] if len(sys.argv) > 1 else 'http://127.0.0.1:8110').rstrip('/')
BUDGET_HOME = 300_000       # bytes over the network for the home page first view on a phone (fonts, app, React, images)
BUDGET_IMAGES = 160_000
fails = []
def check(name, ok, detail=''):
    print(('PASS ' if ok else 'FAIL ') + name + ('' if ok else ' ' + str(detail)[:300]))
    if not ok: fails.append(name)

with sync_playwright() as pw:
    br = pw.chromium.launch()
    ctx = br.new_context(viewport={'width': 390, 'height': 844}, device_scale_factor=2)
    pg = ctx.new_page()
    cdp = ctx.new_cdp_session(pg); cdp.send('Network.enable')
    sizes, types = {}, {}
    cdp.on('Network.responseReceived', lambda e: types.__setitem__(e['requestId'], (e['type'], e['response']['url'])))
    cdp.on('Network.loadingFinished', lambda e: sizes.__setitem__(e['requestId'], e['encodedDataLength']))
    pg.goto(B + '/', wait_until='networkidle'); pg.wait_for_timeout(500)
    total = sum(sizes.values())
    img = sum(v for k, v in sizes.items() if types.get(k, ('',))[0] == 'Image')
    big = sorted(((v, types.get(k, ('', '?'))[1]) for k, v in sizes.items()), reverse=True)[:5]
    print('home bytes', total, 'images', img, 'largest', big)
    check('home first view within %d bytes' % BUDGET_HOME, total <= BUDGET_HOME, total)
    check('home images within %d bytes' % BUDGET_IMAGES, img <= BUDGET_IMAGES, img)
    check('the logo comes as a small WebP, never the 370 KB logo.png', any(('logo-80.webp' in u or 'logo-160.webp' in u) for _, u in types.values()) and not any(u.endswith('/logo.png') or u.endswith('/favicon.png') for _, u in types.values()))
    imgs = pg.eval_on_selector_all('.pgrid img', 'els => els.map(e => ({w: e.getAttribute("width"), h: e.getAttribute("height"), lazy: e.loading, srcset: e.srcset, cur: e.currentSrc}))')
    check('product images present', len(imgs) > 0, imgs)
    check('product images have width and height', all(i['w'] and i['h'] for i in imgs), imgs[:2])
    check('product images lazy-load', all(i['lazy'] == 'lazy' for i in imgs), imgs[:2])
    withset = [i for i in imgs if i['srcset']]
    check('converted photos use WebP srcset', withset and all('.webp' in i['cur'] for i in withset), imgs[:3])
    icons = pg.eval_on_selector_all('link[rel~=icon], link[rel=apple-touch-icon]', 'els => els.map(e => e.href)')
    check('favicon set linked', any(u.endswith('favicon-32.png') for u in icons) and any('apple-touch-icon' in u for u in icons), icons)
    br.close()

import urllib.request
tot = 0
for f in ['favicon-32.png', 'apple-touch-icon.png']:
    tot += len(urllib.request.urlopen(B + '/assets/images/' + f).read())
check('favicon set under 10 KB', tot < 10_240, tot)
print('\n%s' % ('all passed' if not fails else '%d failed: %s' % (len(fails), ', '.join(fails))))
sys.exit(1 if fails else 0)
