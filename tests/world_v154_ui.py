#!/usr/bin/env python3
"""v15.4 Farm World (owner's request, 18 Dec 2026): roads always passable, real building shapes solid, a helicopter anyone
can fly from the helipad (climb, fly over roofs, land, get out), and a helicopter as your own vehicle.
Usage: python3 tests/world_v154_ui.py http://127.0.0.1:8110"""
import sys, os
from playwright.sync_api import sync_playwright
B = (sys.argv[1] if len(sys.argv) > 1 else 'http://127.0.0.1:8110').rstrip('/')
fails = []
def check(name, ok, detail=''):
    print(('PASS ' if ok else 'FAIL ') + name + ('' if ok else '  ' + str(detail)[:400])); ok or fails.append(name)
READY = "() => !document.getElementById('loading') || document.getElementById('loading').classList.contains('off')"
NOTILE = lambda rt: rt.fulfill(status=200, content_type='application/json', body='{"tiles": []}')
ARGS = ['--use-gl=angle', '--use-angle=swiftshader', '--enable-unsafe-swiftshader', '--ignore-gpu-blocklist']

def steps(pg, n, keys):
    """Run the drive step n times at 1/30 s with the given keys held (no rendering needed)."""
    return pg.evaluate("""([n, keys]) => { const S = FW.S; S.keys = {}; for (const k of keys) S.keys[k] = true;
        for (let i = 0; i < n; i++) FW.drive.step(1 / 30, (S.keys.KeyA ? -1 : 0) + (S.keys.KeyD ? 1 : 0), (S.keys.KeyW ? -1 : 0) + (S.keys.KeyS ? 1 : 0));
        S.keys = {}; return { alt: FW.drive.alt, x: FW.drive.car.position.x, z: FW.drive.car.position.z, sp: FW.drive.speed, y: S.me.y }; }""", [n, keys])

with sync_playwright() as p:
    b = p.chromium.launch(args=ARGS)
    for label, route in (('generated city', True), ('real street map', False)):
        ctx = b.new_context(viewport={'width': 1280, 'height': 720})
        if route: ctx.route('**/world/tiles/index.json', NOTILE)
        pg = ctx.new_page(); errs = []; pg.on('pageerror', lambda e: errs.append(str(e)))
        pg.goto(B + '/world/?hour=11&q=low&notour#ibadan'); pg.wait_for_function(READY, timeout=300000); pg.wait_for_timeout(1500)
        info = pg.evaluate("""() => { const Bd = FW.build, P = FW.homes.pad; const hv = P && P.userData.heli;
            return { polys: (Bd.bpolys || []).length, pad: !!P, heli: hv && hv.userData.kind, rotor: !!(hv && hv.userData.rotor),
              padRoof: hv ? Bd.inBldg(hv.position.x, hv.position.z, 0) : null, padCore: hv ? (Bd.core && hv.position.x > Bd.core.x0 && hv.position.x < Bd.core.x1 && hv.position.z > Bd.core.z0 && hv.position.z < Bd.core.z1) : null,
              meIn: Bd.inBldg(FW.S.me.x, FW.S.me.z, 0) }; }""")
        check(f'[{label}] a helipad with a helicopter stands on open ground', info['pad'] and info['heli'] == 'heli' and info['rotor'] and not info['padRoof'] and not info['padCore'], info)
        check(f'[{label}] you do not start inside a building', not info['meIn'], info)
        if not route:
            check('[real street map] real building outlines are solid shapes', info['polys'] > 20, info)
            roads = pg.evaluate("""() => { const Bd = FW.build; let tot = 0, hit = 0;
                for (let x = -300; x <= 300; x += 3) for (let z = -300; z <= 300; z += 3) if (Bd.onRoad(x, z, 0)) { tot++; if (Bd.bldgHit(x, z, 0.55)) hit++; }
                return { tot, hit }; }""")
            check('[real street map] every road point is free of building collisions', roads['tot'] > 100 and roads['hit'] == 0, roads)
            inside = pg.evaluate("""() => { const Bd = FW.build, q = Bd.bpolys.find(p => p.pts.length >= 3); if (!q) return null;
                const cx = q.pts.reduce((a, p) => a + p[0], 0) / q.pts.length, cz = q.pts.reduce((a, p) => a + p[1], 0) / q.pts.length;
                return { inside: Bd.inBldg(cx, cz, 0), road: Bd.onRoad(cx, cz, 0), hit: Bd.bldgHit(cx, cz, 0.55) }; }""")
            check('[real street map] the middle of a building blocks walking', inside and (inside['road'] or (inside['inside'] and inside['hit'])), inside)
        # fly
        pg.evaluate("() => { const v = FW.homes.pad.userData.heli; FW.S.me.x = v.position.x - 3; FW.S.me.z = v.position.z; FW.drive.sync(); }")
        btn = pg.evaluate("() => { const b = document.getElementById('bDrive'); return b && !b.hidden && b.textContent; }")
        check(f'[{label}] near the helicopter the button says Fly', btn and 'Fly' in btn, btn)
        pg.evaluate("() => FW.drive.enter()")
        on = pg.evaluate("() => ({ on: FW.drive.on, kind: FW.drive.kind, fb: !document.getElementById('flyBtns').hidden })")
        check(f'[{label}] getting in starts flight mode with climb/descend buttons', on['on'] and on['kind'] == 'heli' and on['fb'], on)
        g0 = steps(pg, 30, ['KeyW'])
        check(f'[{label}] on the ground it cannot taxi', abs(g0['sp']) < 0.01 and g0['alt'] == 0, g0)
        up = steps(pg, 90, ['Space'])
        check(f'[{label}] Space climbs above the rooftops', up['alt'] > 15 and abs(up['y'] - up['alt']) < 1e-6, up)
        pg.evaluate("() => FW.drive.exit()")
        check(f'[{label}] cannot get out in the air', pg.evaluate("() => FW.drive.on"))
        f1 = steps(pg, 150, ['KeyW'])
        dist = ((f1['x'] - up['x']) ** 2 + (f1['z'] - up['z']) ** 2) ** 0.5
        check(f'[{label}] it flies forward fast above the roofs', dist > 60 and f1['sp'] > 20, {'dist': dist, **f1})
        steps(pg, 60, ['KeyS'])
        land = None
        for _ in range(8):
            land = steps(pg, 60, ['ShiftLeft'])
            if land['alt'] == 0: break
            pg.evaluate("() => { const v = FW.drive.car, s = FW.build.safeSpot(v.position.x, v.position.z, 4); v.position.x = s.x; v.position.z = s.z; }")
        check(f'[{label}] Shift descends to the ground', land['alt'] == 0, land)
        pg.evaluate("() => FW.drive.exit()")
        off = pg.evaluate("() => ({ on: FW.drive.on, y: FW.S.me.y, veh: FW.S.me.veh, fb: document.getElementById('flyBtns').hidden })")
        check(f'[{label}] after landing you get out on the ground', not off['on'] and not off['y'] and off['fb'], off)
        check(f'[{label}] no script errors', not errs, errs[:3])
        if not route:
            pg.evaluate("() => { try { localStorage.setItem('fw_vehicle', 'heli'); } catch (_) {} }")
            check('[real street map] Helicopter is offered as your own vehicle', pg.evaluate("() => FW.homes.VEH.heli === 'Helicopter'"))
        ctx.close()
    b.close()
print('\n' + ('ALL PASSED' if not fails else f'{len(fails)} FAILED: ' + ', '.join(fails))); sys.exit(1 if fails else 0)
