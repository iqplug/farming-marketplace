#!/usr/bin/env python3
"""v15.20 Farm World (owner's report, 30 Dec 2026): the menu scrolls on short phone screens so "Back to the marketplace"
can be reached and tapped, and the city builds without the long freeze at start (the road check is indexed).
Usage: python3 tests/world_v1520_ui.py http://127.0.0.1:8110"""
import sys, time
from playwright.sync_api import sync_playwright
B = (sys.argv[1] if len(sys.argv) > 1 else 'http://127.0.0.1:8110').rstrip('/')
fails = []
def check(name, ok, detail=''):
    print(('PASS ' if ok else 'FAIL ') + name + ('' if ok else '  ' + str(detail)[:400])); ok or fails.append(name)
READY = "() => !document.getElementById('loading') || document.getElementById('loading').classList.contains('off')"
ARGS = ['--use-gl=angle', '--use-angle=swiftshader', '--enable-unsafe-swiftshader', '--ignore-gpu-blocklist']
with sync_playwright() as p:
    b = p.chromium.launch(args=ARGS)
    pg = b.new_page(viewport={'width': 375, 'height': 560}, has_touch=True, is_mobile=True); errs = []; pg.on('pageerror', lambda e: errs.append(str(e)))
    pg.add_init_script("window.__lt=[];new PerformanceObserver(l=>{for(const e of l.getEntries())window.__lt.push(e.duration)}).observe({type:'longtask',buffered:true});")
    t0 = time.time(); pg.goto(B + '/world/?hour=11&notour#lagos'); pg.wait_for_function(READY, timeout=300000); pg.wait_for_timeout(12000)   # the freeze came just after the loading screen
    longest = max(pg.evaluate('window.__lt') or [0])
    check('no single freeze over 3 s while the city builds (was about 6 s)', longest < 3000, f'longest task {longest:.0f} ms')
    big = b.new_page(viewport={'width': 1280, 'height': 632})   # v15.21: Ibadan has ~13,700 real buildings: it froze for 5 s
    big.add_init_script("window.__lt=[];new PerformanceObserver(l=>{for(const e of l.getEntries())window.__lt.push(e.duration)}).observe({type:'longtask',buffered:true});")
    big.goto(B + '/world/?hour=11&notour#ibadan'); big.wait_for_function(READY, timeout=300000); big.wait_for_timeout(8000)
    worst = max(big.evaluate('window.__lt') or [0]); big.close()
    check('Ibadan (13,700 buildings) has no freeze over 3.5 s (was 5.2 s)', worst < 3500, f'longest task {worst:.0f} ms')
    pg.evaluate("document.getElementById('menu').hidden = false")
    m = pg.evaluate("""() => { const m = document.getElementById('menu'), r = m.getBoundingClientRect();
        return { sh: m.scrollHeight, ch: m.clientHeight, bottom: r.bottom, vh: innerHeight, ov: getComputedStyle(m).overflowY }; }""")
    check('the menu fits the screen and scrolls', m['bottom'] <= m['vh'] and m['sh'] > m['ch'] and m['ov'] == 'auto', m)
    back = pg.locator('#menu a[href="../"]')
    pg.mouse.move(200, 300); pg.evaluate("document.getElementById('menu').scrollTop = 0")
    pg.locator('#menu').hover(); pg.mouse.wheel(0, 2000); pg.wait_for_timeout(300)
    box = back.bounding_box()
    check('after scrolling, Back to the marketplace is on screen', box is not None and box['y'] >= 0 and box['y'] + box['height'] <= 560, box)
    with pg.expect_navigation(timeout=30000):
        back.tap()
    check('tapping it opens the marketplace', not pg.url.rstrip('/').endswith('/world') and '/world/' not in pg.url, pg.url)
    check('no page errors', not errs, errs)
    b.close()
print('\n' + ('ALL PASS' if not fails else f'{len(fails)} FAILED: ' + ', '.join(fails))); sys.exit(1 if fails else 0)
