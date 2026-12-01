#!/usr/bin/env python3
"""Farm World look (Stage 3, S3-5): light maps per time of day on Medium/High (none on Low), wet roads in rain,
CC0 street lights/trees/bushes placed, photo mode; screenshots day/dusk/night/rain per tier, no script errors.
Usage: python3 tests/world_look.py http://127.0.0.1:8110 [screenshot-dir]"""
import sys, os
from playwright.sync_api import sync_playwright
B = (sys.argv[1] if len(sys.argv) > 1 else 'http://127.0.0.1:8110').rstrip('/')
OUT = sys.argv[2] if len(sys.argv) > 2 else None
fails = []
def check(name, ok, detail=''):
    print(('PASS ' if ok else 'FAIL ') + name + ('' if ok else '  ' + str(detail)[:300])); ok or fails.append(name)
READY = "() => !document.getElementById('loading') || document.getElementById('loading').classList.contains('off')"
ARGS = ['--use-gl=angle', '--use-angle=swiftshader', '--enable-unsafe-swiftshader', '--ignore-gpu-blocklist']
with sync_playwright() as p:
    b = p.chromium.launch(args=ARGS)
    for tier in ('low', 'medium', 'high'):
        ctx = b.new_context(viewport={'width': 1100, 'height': 700}, accept_downloads=True); ctx.route('**/world/tiles/index.json', lambda rt: rt.fulfill(status=200, content_type='application/json', body='{"tiles": []}'))
        ctx.add_init_script("try { localStorage.setItem('fw.q', '%s') } catch (e) {}" % tier)
        pg = ctx.new_page(); errs = []
        pg.on('pageerror', lambda e: errs.append(str(e)))
        pg.on('console', lambda m: m.type == 'error' and "'ws://127.0.0.1" not in m.text and 'status of 404' not in m.text and errs.append(m.text))
        pg.goto(B + '/world/?hour=12#ibadan'); pg.wait_for_function(READY, timeout=150000)
        pg.evaluate("() => document.querySelectorAll('.tour,#tour').forEach(e => e.remove())")
        shots = {}
        for label, hour in (('day', 12), ('dusk', 18), ('night', 22)):
            pg.evaluate("h => { FW.debugHour = h; }", hour)
            want = {'day': 'sky', 'dusk': 'sunset', 'night': 'night'}[label]
            for _ in range(30):   # light maps load in the background; software GL is slow
                pg.wait_for_timeout(500)
                st = pg.evaluate("() => ({ env: FW.look.envName, has: !!FW.scene.environment, tier: FW.S.tier })")
                if tier == 'low' or st['env'] == want: break
            if tier == 'low': check('no light map on Low (%s)' % label, not st['has'], st)
            else: check('%s light map at %s (%s)' % (want, label, tier), st['has'] and st['env'] == want, st)
            if OUT: pg.screenshot(path=os.path.join(OUT, 'look_%s_%s.png' % (tier, label)))
        pg.evaluate("() => { FW.debugHour = 12; FW.sky.setWeather({ kind: 'rain', cloud: 90 }); for (let i = 0; i < 30; i++) FW.look.update(1); }")
        wet = pg.evaluate("() => ({ wet: FW.look.wet, n: FW.look.roads.length, r: FW.look.roads.length ? FW.look.roads[0].roughness : null, dry: FW.look.roads.length ? FW.look.roads[0].userData.dry.r : null })")
        check('roads get wet in rain (%s)' % tier, wet['n'] > 0 and wet['wet'] > 0.99 and wet['r'] < wet['dry'] - 0.4, wet)
        pg.wait_for_timeout(2500)
        if OUT: pg.screenshot(path=os.path.join(OUT, 'look_%s_rain.png' % tier))
        placed = pg.evaluate("() => FW.look.placed")
        check('CC0 street lights and trees placed (%s)' % tier, placed and placed['lamps'] > 0 and placed['trees'] > 0, placed)
        pg.evaluate("() => FW.sky.setWeather({ kind: 'clear', cloud: 0 })")
        pg.keyboard.press('p'); pg.wait_for_timeout(400)
        ph = pg.evaluate("() => ({ nohud: document.body.classList.contains('nohud'), bar: !!document.querySelector('.photobar') && getComputedStyle(document.querySelector('.photobar')).display !== 'none', top: getComputedStyle(document.getElementById('top')).display })")
        check('photo mode hides the interface and shows its bar (%s)' % tier, ph['nohud'] and ph['bar'] and ph['top'] == 'none', ph)
        pg.click('.photobar button:has-text("Save picture")')
        for _ in range(40):
            last = pg.evaluate("() => FW.look.lastSnap || ''")
            if last: break
            pg.wait_for_timeout(500)
        check('photo mode saves a picture (%s)' % tier, last == 'saved', last)
        pg.keyboard.press('p')
        check('no script errors (%s)' % tier, not errs, errs[:3])
        ctx.close()
    b.close()
print('\n%s' % ('all passed' if not fails else '%d failed: %s' % (len(fails), ', '.join(fails))))
sys.exit(1 if fails else 0)
