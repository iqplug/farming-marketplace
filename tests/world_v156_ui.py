#!/usr/bin/env python3
"""v15.6 Farm World (owner's request, 19 Dec 2026): every city has a long Grand Market of about 1,000 stalls and about
100 roadside billboards; none stands on a road or inside a building, the walk-only market area clears real buildings,
cars cannot drive into it, and tapping a roadside board opens the real billboard booking panel.
Usage: python3 tests/world_v156_ui.py http://127.0.0.1:8110"""
import sys
from playwright.sync_api import sync_playwright
B = (sys.argv[1] if len(sys.argv) > 1 else 'http://127.0.0.1:8110').rstrip('/')
fails = []
def check(name, ok, detail=''):
    print(('PASS ' if ok else 'FAIL ') + name + ('' if ok else '  ' + str(detail)[:400])); ok or fails.append(name)
READY = "() => !document.getElementById('loading') || document.getElementById('loading').classList.contains('off')"
ARGS = ['--use-gl=angle', '--use-angle=swiftshader', '--enable-unsafe-swiftshader', '--ignore-gpu-blocklist']
NOTILE = lambda rt: rt.fulfill(status=200, content_type='application/json', body='{"tiles": []}')
with sync_playwright() as p:
    b = p.chromium.launch(args=ARGS)
    for label, route in (('real street map', False), ('generated city', True)):
        ctx = b.new_context(viewport={'width': 1280, 'height': 720})
        if route: ctx.route('**/world/tiles/index.json', NOTILE)
        pg = ctx.new_page(); errs = []; pg.on('pageerror', lambda e: errs.append(str(e)))
        pg.goto(B + '/world/?hour=11&q=low&notour#ibadan'); pg.wait_for_function(READY, timeout=300000); pg.wait_for_timeout(800)
        r = pg.evaluate("""() => { const Bd = FW.build, ads = Bd.ads || [];
            const bad = ads.filter(a => Bd.onRoad(a.x, a.z, 0) || (Bd.inBldg && Bd.inBldg(a.x, a.z, 0)) || Bd.inGrand(a.x, a.z, 0)).length;
            const shedOnRoad = (Bd.grandStalls || []).filter(s => [s.x0 + 2, (s.x0 + s.x1) / 2, s.x1 - 2].some(x => Bd.onRoad(x, s.zc, 0))).length;
            const bIn = (Bd.bpolys || []).filter(q => q.pts.some(([x, z]) => Bd.inGrand(x, z, 0))).length;
            const G = Bd.grand, me = FW.S.me; me.x = 0; me.z = G.z1 - 10 - 6.4;   // an aisle between the first two shed rows
            const aisleFree = !FW.S.solids.some(s => s.x0 !== undefined ? (me.x > s.x0 - 0.4 && me.x < s.x1 + 0.4 && me.z > s.z0 - 0.4 && me.z < s.z1 + 0.4) : Math.hypot(me.x - s.cx, me.z - s.cz) < s.r + 0.4);
            const counterSolid = FW.S.solids.some(s => s.x0 !== undefined && 20 > s.x0 && 20 < s.x1 && (G.z1 - 10) > s.z0 && (G.z1 - 10) < s.z1);
            return { stalls: Bd.grandCount, ads: Bd.adCount, bad, shedOnRoad, bIn, aisleFree, counterSolid }; }""")
        check(f'[{label}] about 1,000 Grand Market stalls', r['stalls'] >= 1000, r)
        # every city has a real street map; the generated fallback town is small, so fewer boards fit there
        check(f'[{label}] about 100 roadside billboards', r['ads'] >= (90 if not route else 60), r)
        check(f'[{label}] no billboard on a road, in a building or in the market', r['bad'] == 0, r)
        check(f'[{label}] no shed on a road and no building inside the Grand Market', r['shedOnRoad'] == 0 and r['bIn'] == 0, r)
        check(f'[{label}] aisles are walkable, counters are solid', r['aisleFree'] and r['counterSolid'], r)
        if not route:
            pg.evaluate("() => { const pk = FW.S.pickables.find(o => o.isInstancedMesh && o.userData.pick && o.userData.pick.type === 'board'); pk.userData.pick.onOpen(); }")
            pg.wait_for_timeout(300)
            txt = pg.locator('#side').inner_text()
            check('[real street map] tapping a roadside board opens the real booking panel', 'Billboard space' in txt, txt[:300])
        check(f'[{label}] no script errors', not errs, errs[:3])
        ctx.close()
    # traffic keeps its distance; cities look different
    ctx = b.new_context(viewport={'width': 1280, 'height': 720}); pg = ctx.new_page(); errs = []; pg.on('pageerror', lambda e: errs.append(str(e)))
    pg.goto(B + '/world/?hour=11&q=low&notour#lagos'); pg.wait_for_function(READY, timeout=300000)
    t = pg.evaluate("""() => { const L = FW.life; L.setDensity(1); FW.S.me.x = 9999; FW.S.me.z = 9999; let worst = 1e9, moved = 0; const p0 = L.cars.map(q => q.s);
        for (let i = 0; i < 600; i++) { L.update(i / 30, 1 / 30); const cs = L.cars.filter(q => q.g.visible);
          for (let a = 0; a < cs.length; a++) for (let c2 = a + 1; c2 < cs.length; c2++) { const A = cs[a], Q = cs[c2], d = Math.hypot(A.pos.x - Q.pos.x, A.pos.z - Q.pos.z) - (A.ln === Q.ln ? A.half + Q.half : 0); if (d < worst) worst = d; } }
        L.cars.forEach((q, i) => { if (q.s !== p0[i]) moved++; }); return { worst, moved, n: L.cars.length, lagos: FW.bldg.L.name, add: FW.bldg.L.add, grand: FW.build.grandVariant }; }""")
    check('traffic: over 600 steps no two vehicles come within 2 m (same lane: bumper to bumper), and they move', t['worst'] >= 2 and t['moved'] >= t['n'] * 0.8, t)
    pg.evaluate("() => FW.loadCity('kano')"); pg.wait_for_function(READY, timeout=300000); pg.wait_for_timeout(500)
    k = pg.evaluate("() => ({ name: FW.bldg.L.name, flat: FW.bldg.L.flat, walls: FW.bldg.L.walls[0], haze: FW.sky.haze, grand: FW.build.grandVariant })")
    check('cities differ: Lagos (dense, taller) and Kano (sahel mud walls, flat roofs, dust haze)', t['lagos'] == 'lagos' and t['add'] == 1 and k['name'] == 'kano' and k['flat'] > 0.8 and k['haze'] > 0.8 and k['walls'] == 0xc08a5a, [t, k])
    check('no script errors (traffic and city change)', not errs, errs[:3])
    ctx.close()
    b.close()
print('\n' + ('ALL PASSED' if not fails else f'{len(fails)} FAILED: ' + ', '.join(fails))); sys.exit(1 if fails else 0)
