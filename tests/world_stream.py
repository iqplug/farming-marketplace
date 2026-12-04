#!/usr/bin/env python3
"""Farm World streaming (Stage 3, S3-6): a synthetic 2 km tile (about 9,000 buildings) renders; built chunks stay bounded
and use three levels of detail by distance; walking 1 km away moves the built set; no 404 for towns without a tile.
Needs Playwright + Chromium. Usage: python3 tests/world_stream.py http://127.0.0.1:8110"""
import sys, json, random
from playwright.sync_api import sync_playwright
B = (sys.argv[1] if len(sys.argv) > 1 else 'http://127.0.0.1:8110').rstrip('/')
fails = []
def check(name, ok, detail=''):
    print(('PASS ' if ok else 'FAIL ') + name + ('' if ok else '  ' + str(detail)[:300])); ok or fails.append(name)
READY = "() => !document.getElementById('loading') || document.getElementById('loading').classList.contains('off')"
ARGS = ['--use-gl=angle', '--use-angle=swiftshader', '--enable-unsafe-swiftshader', '--ignore-gpu-blocklist']
r = random.Random(7); blds = []
for gx in range(-1900, 1900, 40):
    for gz in range(-1900, 1900, 40):
        if gx * gx + gz * gz > 1950 ** 2 or r.random() < 0.4: continue
        x, z, w, d = gx + r.uniform(0, 12), gz + r.uniform(0, 12), r.uniform(8, 20), r.uniform(8, 16)
        blds.append({'p': [[x, z], [x + w, z], [x + w, z + d], [x, z + d]], 'l': r.randint(1, 4)})
TILE = json.dumps({'source': 'synthetic test tile', 'origin': [7.39, 3.91], 'radius': 2000, 'roads': [], 'buildings': blds, 'water': [], 'parks': []})
with sync_playwright() as p:
    b = p.chromium.launch(args=ARGS)
    ctx = b.new_context(viewport={'width': 1100, 'height': 700}); pg = ctx.new_page(); errs = []; misses = []
    pg.on('pageerror', lambda e: errs.append(str(e)))
    pg.on('response', lambda res: res.status == 404 and '/world/tiles/' in res.url and misses.append(res.url))
    ctx.route('**/world/tiles/index.json', lambda rt: rt.fulfill(status=200, content_type='application/json', body=json.dumps({'tiles': ['ibadan']})))
    ctx.route('**/world/tiles/ibadan.json', lambda rt: rt.fulfill(status=200, content_type='application/json', body=TILE))
    pg.goto(B + '/world/?hour=11#ibadan'); pg.wait_for_function(READY, timeout=200000); pg.wait_for_timeout(2500)
    st = pg.evaluate("() => ({ s: FW.stream.stats, bound: FW.BOUND, far: FW.camera.far })")
    print('stream', st)
    check('synthetic 2 km tile streamed', st['s']['total'] > 250 and st['s']['buildings'] > 3500, st)
    check('built chunks are bounded', 0 < st['s']['built'] <= 90, st)
    check('three levels of detail in use', all(n > 0 for n in st['s']['lod']), st['s']['lod'])
    check('a 2 km tile opens the town to 1.2 km', st['bound']['x1'] == 1200, st['bound'])
    before = pg.evaluate("() => [...FW.stream.chunks.values()].filter(c => c.lod === 0).map(c => c.cx + ',' + c.cz).sort().join(' ')")
    pg.evaluate("() => { FW.S.me.x = 1000; FW.S.me.z = 0; FW.stream.last = 0; FW.stream.update(FW.S.me, FW.camera.far); }")
    after = pg.evaluate("() => [...FW.stream.chunks.values()].filter(c => c.lod === 0).map(c => c.cx + ',' + c.cz).sort().join(' ')")
    check('moving 1 km rebuilds the near chunks around you', before != after and after, (before[:60], after[:60]))
    solids = pg.evaluate("() => FW.S.solids.filter(s => s.stream).length")
    check('near streamed buildings are solid', solids > 0, solids)
    check('no script errors', not errs, errs[:3])
    ctx.close()
    ctx2 = b.new_context(); pg2 = ctx2.new_page(); m2 = []
    pg2.on('response', lambda res: res.status == 404 and '/world/tiles/' in res.url and m2.append(res.url))
    pg2.goto(B + '/world/?hour=11#ibadan'); pg2.wait_for_function(READY, timeout=200000)
    check('no 404 asking for a tile that does not exist', not m2, m2)
    b.close()
print('\n%s' % ('all passed' if not fails else '%d failed: %s' % (len(fails), ', '.join(fails))))
sys.exit(1 if fails else 0)
