#!/usr/bin/env python3
"""Farm World driving (Stage 3, S3-4): enter a parked vehicle; it stops at walls, stops for a person ahead, cannot enter
the market core, keeps to the speed limits; a second visitor sees the vehicle. Needs Playwright + Chromium.
Usage: python3 tests/world_drive.py http://127.0.0.1:8110"""
import sys
from playwright.sync_api import sync_playwright
B = (sys.argv[1] if len(sys.argv) > 1 else 'http://127.0.0.1:8110').rstrip('/')
fails = []
def check(name, ok, detail=''):
    print(('PASS ' if ok else 'FAIL ') + name + ('' if ok else '  ' + str(detail)[:300])); ok or fails.append(name)
READY = "() => !document.getElementById('loading') || document.getElementById('loading').classList.contains('off')"
ARGS = ['--use-gl=angle', '--use-angle=swiftshader', '--enable-unsafe-swiftshader', '--ignore-gpu-blocklist']

def drive(pg, secs):
    """Holds the throttle for `secs` of simulated time (fixed steps, independent of the slow software renderer)."""
    return pg.evaluate("s => FW.drive.sim(s, 0, -1)", secs)

with sync_playwright() as p:
    b = p.chromium.launch(args=ARGS)
    ctx = b.new_context(viewport={'width': 1280, 'height': 800}); ctx.route('**/world/tiles/index.json', lambda rt: rt.fulfill(status=200, content_type='application/json', body='{"tiles": []}')); pg = ctx.new_page(); errs = []
    pg.on('pageerror', lambda e: errs.append(str(e)))
    pg.goto(B + '/world/?hour=10#ibadan'); pg.wait_for_function(READY, timeout=150000); pg.wait_for_timeout(2500)
    pg.evaluate("() => { const t = document.querySelector('.tour, #tour'); if (t) t.remove(); }")
    # walk up to a parked car or danfo and press E
    got = pg.evaluate("""() => { const v = FW.life.parked.find(v => v.userData.drivable && ['car','danfo'].includes(v.userData.kind)) || FW.life.parked.find(v => v.userData.drivable);
        FW.S.me.x = v.position.x + 1.5; FW.S.me.z = v.position.z; return { kind: v.userData.kind, near: FW.drive.near() }; }""")
    try:   # the button is updated every 0.4 s; software rendering can stall timers for seconds
        pg.wait_for_function("() => !document.getElementById('bDrive').hidden", timeout=5000); shown = True
    except Exception:
        shown = False
    check('drive button offered next to a parked vehicle', shown, got)
    pg.keyboard.press('e'); pg.wait_for_timeout(300)
    st = pg.evaluate("() => ({ on: FW.drive.on, kind: FW.drive.kind, veh: FW.S.me.veh })")
    check('E starts driving', st['on'] and st['veh'] == st['kind'], st)
    vis = pg.evaluate("() => { let n = 0; FW.drive.car.traverse(o => { if (o.isMesh && o.visible) n++; }); return n; }")
    check('the vehicle you drive is drawn (not merged into the scenery)', vis > 0, vis)
    # speed limit on an open street (market core moved out of the way for this check only)
    top = pg.evaluate("""() => { const keep = FW.build.core; FW.build.core = { x0: 9e3, x1: 9e3, z0: 9e3, z1: 9e3 };
        const c = FW.drive.car; c.position.set(-150, 0, 23); FW.drive.h = 0; c.rotation.y = 0; FW.drive.speed = 0;
        const r = FW.drive.sim(6, 0, -1); FW.build.core = keep; return r.speed; }""")
    check('street top speed is 40 km/h', 10.5 <= top <= 11.12, top)
    # wall: face a building/solid box and drive at it
    # a wall across the road (same kind of solid box the town's buildings and kerbs use)
    wall = pg.evaluate("""() => { const s = { x0: -100, x1: -96, z0: 17, z1: 29 }; FW.S.solids.push(s); window.__wall = s;
        const c = FW.drive.car; c.position.set(-112, 0, 23); FW.drive.h = 0; c.rotation.y = 0; FW.drive.speed = 0; return s; }""")
    drive(pg, 5)
    w = pg.evaluate("""s => { const c = FW.drive.car.position; return { x: c.x, inside: c.x > s.x0 && c.x < s.x1 && c.z > s.z0 && c.z < s.z1, speed: FW.drive.speed, why: FW.drive.why }; }""", wall)
    pg.evaluate("() => FW.S.solids.splice(FW.S.solids.indexOf(window.__wall), 1)")
    check('stops at a wall (never inside it)', not w['inside'] and wall['x0'] - 4 < w['x'] < wall['x0'] and abs(w['speed']) < 0.5 and w['why'] == 'solid', (w, wall))
    # person ahead: an extra standing on the road 10 m in front (set up and driven in one step so nothing moves them)
    ped = pg.evaluate("""() => { const c = FW.drive.car; c.position.set(-150, 0, 23); FW.drive.h = 0; c.rotation.y = 0; FW.drive.speed = 0;
        const q = FW.life.crowd.ppl[0]; q.on = true; q.x = -140; q.z = 23; q.pause = 999;
        const r = FW.drive.sim(4, 0, -1); return { x: r.x, speed: r.speed, why: r.stoppedFor, gap: -140 - r.x }; }""")
    check('stops for a person ahead', ped['gap'] > 2 and abs(ped['speed']) < 0.5 and ped['why'] == 'extra', ped)
    # market core is walk-only
    core = pg.evaluate("() => FW.build.core")
    pg.evaluate("""c => { const car = FW.drive.car; car.position.set((c.x0 + c.x1) / 2, 0, c.z1 + 30); FW.drive.h = Math.PI / 2; car.rotation.y = FW.drive.h; FW.drive.speed = 0; }""", core)
    drive(pg, 8)
    m = pg.evaluate("""c => { const p = FW.drive.car.position; return { z: p.z, inside: p.x > c.x0 && p.x < c.x1 && p.z > c.z0 && p.z < c.z1, why: FW.drive.why }; }""", core)
    check('cannot drive into the market core', not m['inside'] and m['why'] == 'market', m)
    near = pg.evaluate("() => FW.drive.speed")
    check('15 km/h near markets', near <= 4.17 + 0.01, near)
    # a second visitor sees the vehicle (polling sync carries veh)
    ctx2 = b.new_context(viewport={'width': 1000, 'height': 700}); ctx2.route('**/world/tiles/index.json', lambda rt: rt.fulfill(status=200, content_type='application/json', body='{"tiles": []}')); pg2 = ctx2.new_page()
    pg2.goto(B + '/world/?hour=10#ibadan'); pg2.wait_for_function(READY, timeout=150000)
    seen = None
    for _ in range(25):
        seen = pg2.evaluate("() => { for (const o of FW.S.peers.values()) if (o.veh) return { veh: o.veh, model: !!o.vehG }; return null; }")
        if seen: break
        pg2.wait_for_timeout(1000)
    check('another visitor sees the vehicle', bool(seen) and seen['model'], seen)
    pg.keyboard.press('e'); pg.wait_for_timeout(300)
    out = pg.evaluate("() => ({ on: FW.drive.on, veh: FW.S.me.veh, vis: FW.life.parked.includes(FW.drive.car) })")
    check('E parks and you walk again', not out['on'] and not out['veh'], out)
    # travelling to another town while driving ends the drive cleanly (no ghost car, no invisible wall)
    pg.keyboard.press('e'); pg.wait_for_timeout(300)
    if not pg.evaluate("() => FW.drive.on"):
        pg.evaluate("() => { const v = FW.life.parked.find(v => v.userData.drivable); FW.S.me.x = v.position.x + 1.5; FW.S.me.z = v.position.z; FW.drive.enter(); }")
    pg.evaluate("() => { location.hash = '#lagos'; }")
    pg.wait_for_function("() => FW.S.city && FW.S.city.slug === 'lagos' && (!document.getElementById('loading') || document.getElementById('loading').classList.contains('off'))", timeout=150000)
    pg.wait_for_timeout(1500)
    t = pg.evaluate("() => ({ on: FW.drive.on, veh: FW.S.me.veh || null, car: !!FW.drive.car })")
    check('changing town while driving ends the drive', not t['on'] and not t['veh'] and not t['car'], t)
    check('no script errors', not errs, errs[:3])
    b.close()
print('\n%s' % ('all passed' if not fails else '%d failed: %s' % (len(fails), ', '.join(fails))))
sys.exit(1 if fails else 0)
