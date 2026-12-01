#!/usr/bin/env python3
"""Farm World with the real OpenStreetMap tiles that ship in world/tiles/ (v11): every tile listed in index.json exists,
is OpenStreetMap data with the ODbL credit, and stays inside the 1.3 km the world can show; a dense town (the biggest tile),
a big city and a town with very little mapped open without script errors, stream their buildings in bounded chunks
and show the "Streets © OpenStreetMap contributors" credit; a town without a tile still opens with no credit and no 404.
Needs Playwright + Chromium. Usage: python3 tests/world_real_tiles.py http://127.0.0.1:8110"""
import sys, os, json
from playwright.sync_api import sync_playwright
B = (sys.argv[1] if len(sys.argv) > 1 else 'http://127.0.0.1:8110').rstrip('/')
ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
fails = []
def check(name, ok, detail=''):
    print(('PASS ' if ok else 'FAIL ') + name + ('' if ok else '  ' + str(detail)[:300])); ok or fails.append(name)

TD = os.path.join(ROOT, 'world', 'tiles')
ix = json.load(open(os.path.join(TD, 'index.json')))
check('index lists tiles and carries the OpenStreetMap credit', ix['tiles'] and 'OpenStreetMap' in ix['source'], ix.get('source'))
sizes, bad = {}, []
for s in ix['tiles']:
    f = os.path.join(TD, s + '.json')
    if not os.path.exists(f): bad.append(s + ' missing'); continue
    t = json.load(open(f)); sizes[s] = (len(t['buildings']), os.path.getsize(f))
    if not t['source'].startswith('© OpenStreetMap contributors'): bad.append(s + ' source')
    pts = [p for r in t['roads'] for p in r['p']] + [p for b in t['buildings'] for p in b['p']]
    if any(abs(x) > 1300 or abs(z) > 1300 for x, z in pts): bad.append(s + ' outside 1.3 km')
    if any(len(b['p']) < 3 for b in t['buildings']): bad.append(s + ' degenerate building')
check('every listed tile exists, is OSM data and stays within 1.3 km', not bad, bad[:5])
check('no tile is over 5 MB', all(v[1] < 5 * 1024 * 1024 for v in sizes.values()), {k: v[1] for k, v in sizes.items() if v[1] >= 5 * 1024 * 1024})
dense = max(sizes, key=lambda k: sizes[k][0]); sparse = min(sizes, key=lambda k: sizes[k][0])

READY = "() => !document.getElementById('loading') || document.getElementById('loading').classList.contains('off')"
ARGS = ['--use-gl=angle', '--use-angle=swiftshader', '--enable-unsafe-swiftshader', '--ignore-gpu-blocklist']
with sync_playwright() as p:
    b = p.chromium.launch(args=ARGS)
    for slug in [dense, 'lagos' if 'lagos' in sizes else ix['tiles'][0], sparse]:
        ctx = b.new_context(viewport={'width': 1100, 'height': 700}); pg = ctx.new_page(); errs = []; got = []
        pg.on('pageerror', lambda e: errs.append(str(e)))
        pg.on('response', lambda r: '/world/tiles/' + slug + '.json' in r.url and got.append(r.status))
        pg.goto(B + '/world/?hour=11#' + slug); pg.wait_for_function(READY, timeout=300000); pg.wait_for_timeout(2500)
        st = pg.evaluate("() => ({ s: FW.stream && FW.stream.stats, bound: FW.BOUND, attrib: { hidden: document.getElementById('attrib').hidden, text: document.getElementById('attrib').textContent }, city: FW.S.city && FW.S.city.slug })")
        tag = '%s (%d buildings)' % (slug, sizes[slug][0])
        check('tile loaded for ' + tag, got and got[0] == 200 and st['city'] == slug, (got, st['city']))
        check('OpenStreetMap credit shown for ' + tag, not st['attrib']['hidden'] and 'OpenStreetMap' in st['attrib']['text'], st['attrib'])
        if sizes[slug][0] > 3000:
            check('built chunks bounded for ' + tag, st['s'] and 0 < st['s']['built'] <= 90, st['s'])
        if slug == 'lagos':   # drive along real streets: start on a straight OSM road between 120 and 300 m out and head along it
            dr = pg.evaluate("""() => { const v = FW.life.parked.find(v => v.userData.drivable); FW.S.me.x = v.position.x + 1.5; FW.S.me.z = v.position.z;
                FW.drive.enter && FW.drive.enter(v); if (!FW.drive.on) document.dispatchEvent(new KeyboardEvent('keydown', { key: 'e', code: 'KeyE' }));
                const out = []; const keep = FW.build.core; FW.build.core = { x0: 9e3, x1: 9e3, z0: 9e3, z1: 9e3 };
                for (const r of FW.build.realRoads) { if (out.length >= 6) break; for (let i = 0; i < r.p.length - 1; i++) {
                  const [x0, z0] = r.p[i], [x1, z1] = r.p[i + 1], dx = x1 - x0, dz = z1 - z0;
                  if (Math.abs(dx) < 30 || Math.abs(dz) * 5 > Math.abs(dx) || Math.hypot(x0, z0) < 120 || Math.hypot(x0, z0) > 300) continue;
                  const c = FW.drive.car; if (!c) return { err: 'no car', on: FW.drive.on }; c.position.set(x0, 0, z0); FW.drive.h = dx > 0 ? 0 : Math.PI; c.rotation.y = FW.drive.h; FW.drive.speed = 0;
                  FW.drive.sim(3, 0, -1); out.push({ from: [x0, z0], moved: Math.round(Math.hypot(c.position.x - x0, c.position.z - z0)), why: FW.drive.why }); break; } }
                FW.build.core = keep; return { on: FW.drive.on, runs: out }; }""")
            check('a vehicle drives along real Lagos streets', dr.get('runs') and max(r['moved'] for r in dr['runs']) >= 10, dr)
        check('no script errors in ' + tag, not errs, errs[:3])
        ctx.close()
    ctx = b.new_context(); pg = ctx.new_page(); m = []; errs = []
    # every active town ships a tile since v11, so take one out of the index to check the generated fallback
    ctx.route('**/world/tiles/index.json', lambda rt: rt.fulfill(status=200, content_type='application/json', body=json.dumps({'tiles': [t for t in ix['tiles'] if t != 'accra'], 'source': ix['source']})))
    pg.on('pageerror', lambda e: errs.append(str(e)))
    pg.on('response', lambda r: r.status == 404 and '/world/tiles/' in r.url and m.append(r.url))
    pg.goto(B + '/world/?hour=11#accra'); pg.wait_for_function(READY, timeout=300000)
    hidden = pg.evaluate("() => document.getElementById('attrib').hidden")
    check('a town without a tile opens with no credit and no 404', hidden and not m and not errs, (hidden, m, errs[:2]))
    b.close()
print('\n%s' % ('all passed' if not fails else '%d failed: %s' % (len(fails), ', '.join(fails))))
sys.exit(1 if fails else 0)
