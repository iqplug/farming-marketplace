#!/usr/bin/env python3
"""Farm World sound (Stage 3, S3-7): no audio before the first tap or key press; sound on/off and volume are remembered;
Data saver keeps it off. Needs Playwright + Chromium. Usage: python3 tests/world_sound.py http://127.0.0.1:8110"""
import sys
from playwright.sync_api import sync_playwright
B = (sys.argv[1] if len(sys.argv) > 1 else 'http://127.0.0.1:8110').rstrip('/')
fails = []
def check(name, ok, detail=''):
    print(('PASS ' if ok else 'FAIL ') + name + ('' if ok else '  ' + str(detail)[:300])); ok or fails.append(name)
READY = "() => !document.getElementById('loading') || document.getElementById('loading').classList.contains('off')"
ARGS = ['--use-gl=angle', '--use-angle=swiftshader', '--enable-unsafe-swiftshader', '--ignore-gpu-blocklist', '--autoplay-policy=user-gesture-required']
COUNT = "(() => { const A = window.AudioContext; window.__ac = 0; window.AudioContext = function (...a) { window.__ac++; return new A(...a); }; window.AudioContext.prototype = A.prototype; })()"
with sync_playwright() as p:
    b = p.chromium.launch(args=ARGS); ctx = b.new_context(viewport={'width': 1100, 'height': 700}); ctx.add_init_script(COUNT)
    pg = ctx.new_page(); errs = []; pg.on('pageerror', lambda e: errs.append(str(e)))
    n = [0]
    def load():   # a new query each time: the same URL with a #hash would not reload the page
        n[0] += 1; pg.goto(B + '/world/?hour=12&r=%d#ibadan' % n[0]); pg.wait_for_function(READY, timeout=150000); pg.wait_for_timeout(800)
    load()
    check('no audio before any tap or key', pg.evaluate("() => window.__ac === 0 && !FW.sky.audio.ctx"))
    pg.evaluate("() => { document.getElementById('menu').hidden = false; }"); pg.click('#bSound'); pg.wait_for_timeout(300)
    st = pg.evaluate("() => ({ on: FW.S.sound, ctx: !!FW.sky.audio.ctx, saved: localStorage.getItem('fw.sound'), btn: document.getElementById('bSound').textContent })")
    check('Sound on starts the ambience', st['on'] and st['ctx'] and st['saved'] == '1' and 'on' in st['btn'], st)
    pg.evaluate("() => { const v = document.getElementById('vol'); v.value = '30'; v.dispatchEvent(new Event('input')); }"); pg.wait_for_timeout(200)
    check('volume is remembered', pg.evaluate("() => localStorage.getItem('fw.vol')") == '0.3')
    load()
    check('after reload: still silent before a tap', pg.evaluate("() => window.__ac === 0"))
    pg.mouse.click(550, 350); pg.wait_for_timeout(400)
    check('after reload: sound comes back on the first tap', pg.evaluate("() => FW.S.sound && !!FW.sky.audio.ctx"))
    check('after reload: volume kept', abs(pg.evaluate("() => FW.sky.audio.master.gain.value") - 0.3) < 0.05)
    pg.evaluate("() => { document.getElementById('menu').hidden = false; }"); pg.click('#bSound'); pg.wait_for_timeout(200)
    load(); pg.mouse.click(550, 350); pg.wait_for_timeout(400)
    check('muted stays muted after reload', pg.evaluate("() => !FW.S.sound && window.__ac === 0"))
    pg.evaluate("() => { document.getElementById('menu').hidden = false; }"); pg.click('#bSaver'); pg.wait_for_timeout(200)
    pg.evaluate("() => { document.getElementById('menu').hidden = false; }"); pg.click('#bSound'); pg.wait_for_timeout(200)
    check('Data saver keeps sound off', pg.evaluate("() => !FW.S.sound"))
    pg.evaluate("() => { document.getElementById('menu').hidden = false; }"); pg.click('#bSaver')
    check('no script errors', not errs, errs[:3])
    b.close()
print('\n%s' % ('all passed' if not fails else '%d failed: %s' % (len(fails), ', '.join(fails))))
sys.exit(1 if fails else 0)
