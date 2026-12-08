#!/usr/bin/env python3
"""Farm World models (Stage 3, S3-2): the world starts with the CC0 models, and still starts (procedural models) when
the model files are blocked. Needs Playwright + Chromium (software GL). Usage: python3 tests/world_models.py http://127.0.0.1:8110"""
import sys
from playwright.sync_api import sync_playwright
B = (sys.argv[1] if len(sys.argv) > 1 else 'http://127.0.0.1:8110').rstrip('/')
fails = []
def check(name, ok, detail=''):
    print(('PASS ' if ok else 'FAIL ') + name + ('' if ok else '  ' + str(detail)[:300])); ok or fails.append(name)
READY = "() => !document.getElementById('loading') || document.getElementById('loading').classList.contains('off')"
STATE = """() => { let glb = 0, veh = 0; FW.life.cars.forEach(c => { veh++; if (c.g.userData.glb) glb++; });
  return { loaded: FW.assets.stats.loaded, failed: FW.assets.stats.failed, veh, glb, tier: FW.assets.tier }; }"""
with sync_playwright() as p:
    b = p.chromium.launch(args=['--use-gl=angle', '--use-angle=swiftshader', '--enable-unsafe-swiftshader', '--ignore-gpu-blocklist'])
    for blocked in (False, True):
        ctx = b.new_context(viewport={'width': 1280, 'height': 800})
        if blocked: ctx.route('**/world/models/**', lambda r: r.abort())
        pg = ctx.new_page(); errs = []
        pg.on('pageerror', lambda e: errs.append(str(e)))
        # local test servers use ws:// (production uses wss://, which the policy allows)
        pg.on('console', lambda m: m.type == 'error' and 'models/' not in m.text and 'net::ERR' not in m.text and "'ws://127.0.0.1" not in m.text and 'status of 404' not in m.text and errs.append(m.text))
        pg.on('response', lambda r: r.status >= 400 and '/world/models/' not in r.url and '/world/tiles/' not in r.url and errs.append('%d %s' % (r.status, r.url)))
        pg.goto(B + '/world/?hour=10#ibadan'); pg.wait_for_function(READY, timeout=150000); pg.wait_for_timeout(3000)
        st = pg.evaluate(STATE); tag = 'models blocked' if blocked else 'models on'
        print(tag, st)
        check('world starts (%s)' % tag, st['veh'] > 0, st)
        check('no script errors (%s)' % tag, not errs, errs[:3])
        if blocked: check('falls back to built-in vehicles', st['glb'] == 0 and st['loaded'] == 0, st)
        else:
            ppl = pg.evaluate("""() => { let extras = 0, tagged = 0, glb = 0; FW.scene.traverse(o => { if (o.userData.extra && o.visible) { extras++; o.traverse(c => { if (c.isSprite) tagged++; }); } if (o.userData.glb && o.userData.tag) glb++; });
              return { extras, tagged, glbAvatars: glb, picks: FW.S.pickables.filter(p => p.userData && p.userData.extra).length }; }""")
            print('people', ppl)
            check('near extras drawn with CC0 people', ppl['extras'] > 0, ppl)
            check('extras have no name tag', ppl['tagged'] == 0, ppl)
            check('extras cannot be clicked', ppl['picks'] == 0, ppl)
            check('your avatar uses a CC0 person', ppl['glbAvatars'] >= 1, ppl)
            pg.screenshot(path='/tmp/claude-0/-home-claude/13cb855d-457f-512e-9e8e-35c2817baa50/scratchpad/world_people.png')
            check('CC0 models loaded', st['loaded'] >= 7, st)
            check('traffic uses CC0 car/bus models', st['glb'] > 0, st)
        ctx.close()
    b.close()
print('\n%s' % ('all passed' if not fails else '%d failed: %s' % (len(fails), ', '.join(fails))))
sys.exit(1 if fails else 0)
