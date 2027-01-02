#!/usr/bin/env python3
"""v15.30: Farm World must not heat phones or slow laptops: capped pictures per second, a slower idle pace, shadows
redrawn a few times a second, nobody started on High, and only nearby market goods drawn.
Usage: python3 tests/world_pace.py http://127.0.0.1:8110"""
import sys
from playwright.sync_api import sync_playwright
B = (sys.argv[1] if len(sys.argv) > 1 else 'http://127.0.0.1:8110').rstrip('/')
fails = []
def check(n, ok, d=''):
    print(('PASS ' if ok else 'FAIL ') + n + ('' if ok else '  ' + str(d)[:300])); ok or fails.append(n)
ARGS = ['--use-gl=angle', '--use-angle=swiftshader', '--enable-unsafe-swiftshader', '--ignore-gpu-blocklist']
with sync_playwright() as p:
    b = p.chromium.launch(args=ARGS)
    for who, kw, full, idle, sharp in (('phone', dict(viewport={'width': 390, 'height': 800}, has_touch=True, is_mobile=True, device_scale_factor=3), 33, 67, 1.75), ('computer', dict(viewport={'width': 1100, 'height': 640}, device_scale_factor=2), 17, 42, 1.25)):
        ctx = b.new_context(**kw); ctx.add_init_script("try { localStorage.setItem('fw.q', 'medium') } catch (e) {}")
        pg = ctx.new_page(); errs = []; pg.on('pageerror', lambda e: errs.append(str(e)))
        pg.goto(B + '/world/?debug&notour&hour=11#ibadan'); pg.wait_for_selector('#loading', state='detached', timeout=200000)
        pg.wait_for_function('() => FW.pace.idle', timeout=60000); g = pg.evaluate('() => Math.round(FW.pace.gap)'); check(who + ': slow pace when nobody touches it', g == idle, g)
        pg.keyboard.press('Shift'); pg.wait_for_function('() => !FW.pace.idle', timeout=20000); g = pg.evaluate('() => Math.round(FW.pace.gap)'); check(who + ': full pace on the first touch', g == full, g)
        check(who + ': shadows are not redrawn with every picture', pg.evaluate('() => FW.renderer.shadowMap.autoUpdate') is False)
        r = pg.evaluate('() => FW.renderer.getPixelRatio()'); check(who + ': sharpness is %sx (clear on its screen, not more)' % sharp, r == sharp, r)
        pg.wait_for_timeout(6000); n = pg.evaluate('() => [FW.build.near.length, FW.build.near.filter((q) => q.m.visible).length]'); check(who + ': far market goods are not drawn', n[0] > 20 and n[1] < n[0] * 0.6, n)
        check(who + ': no script errors', not errs, errs); ctx.close()
    b.close()
s = open('world/js/main.js').read(); g = s[s.index('function guessTier'):]; g = g[:g.index('\n}')]
check('nobody is started on High', "'high'" not in g, g)
print('\n%s' % ('all passed' if not fails else '%d failed' % len(fails))); sys.exit(1 if fails else 0)
