#!/usr/bin/env python3
"""Farm World shows background extras but counts only real visitors. Local install, Python Playwright + Chromium.
Usage: python3 tests/world_counts.py http://127.0.0.1:8110"""
import sys, subprocess
from playwright.sync_api import sync_playwright
B = (sys.argv[1] if len(sys.argv) > 1 else 'http://127.0.0.1:8110').rstrip('/')
fails = []
def check(name, ok, detail=''):
    print(('PASS ' if ok else 'FAIL ') + name + ('' if ok else '  ' + str(detail)[:200])); ok or fails.append(name)
db = [l.split('=', 1)[1].strip() for l in open('/home/claude/.env') if l.startswith('DB_NAME=')][0]
subprocess.run(['mysql', db, '-e', "DELETE FROM world_presence"])
with sync_playwright() as p:
    b = p.chromium.launch(args=['--use-gl=angle', '--use-angle=swiftshader', '--enable-unsafe-swiftshader', '--ignore-gpu-blocklist'])
    ctx = b.new_context(viewport={'width': 1280, 'height': 760}, bypass_csp=True); pg = ctx.new_page()
    pg.route('**/*', lambda r: r.abort() if not r.request.url.startswith(B) else r.continue_())
    pg.goto(B + '/world/?hour=10#ibadan'); pg.wait_for_function("!document.getElementById('loading') || document.getElementById('loading').classList.contains('off')", timeout=120000)
    pg.wait_for_timeout(5000)
    st = pg.evaluate("() => ({ online: document.getElementById('online').textContent, peers: FW.S.peers.size, extras: FW.life.crowd ? FW.life.crowd.n : 0, cars: FW.life.cars.length })")
    check('extras are on the street', st['extras'] > 0 and st['cars'] > 0, st)
    check('extras are not people in the world list', st['peers'] == 0, st)
    check('the count says just you', '👥' not in st['online'], st)
    before = pg.evaluate("() => FW.life.shown")
    ctx2 = b.new_context(viewport={'width': 1280, 'height': 760}, bypass_csp=True); pg2 = ctx2.new_page()
    pg2.route('**/*', lambda r: r.abort() if not r.request.url.startswith(B) else r.continue_())
    pg2.goto(B + '/world/?hour=10#ibadan'); pg2.wait_for_function("!document.getElementById('loading') || document.getElementById('loading').classList.contains('off')", timeout=120000)
    for _ in range(25):   # software rendering is slow; give the polling loop up to 25 s
        st = pg.evaluate("() => ({ online: document.getElementById('online').textContent, peers: FW.S.peers.size })")
        if st['peers'] == 1: break
        pg.wait_for_timeout(1000)
    rows = subprocess.run(['mysql', '-N', db, '-e', "SELECT pkey, city_id, TIMESTAMPDIFF(SECOND, updated_at, NOW()) FROM world_presence"], capture_output=True, text=True).stdout
    check('a second real visitor is counted', st['peers'] == 1 and '2' in st['online'], (st, rows))
    after = pg.evaluate("() => FW.life.shown")
    check('one extra leaves the street for the new visitor', after == before - 1, (before, after))
    b.close()
print('\n%d failed' % len(fails) if fails else '\nall passed'); sys.exit(1 if fails else 0)
