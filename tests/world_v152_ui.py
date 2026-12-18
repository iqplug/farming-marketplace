#!/usr/bin/env python3
"""v15.2 Farm World (owner's requests, 18 Dec 2026): the Trade Desk stands off the road; 24 stalls per market; your own
home with your vehicle outside, starting the day there; houses, shops and warehouses can be entered and left.
Usage: python3 tests/world_v152_ui.py http://127.0.0.1:8110"""
import sys, os, subprocess
from playwright.sync_api import sync_playwright
B = (sys.argv[1] if len(sys.argv) > 1 else 'http://127.0.0.1:8110').rstrip('/')
ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
fails = []
def check(name, ok, detail=''):
    print(('PASS ' if ok else 'FAIL ') + name + ('' if ok else '  ' + str(detail)[:400])); ok or fails.append(name)
def php(code): return subprocess.run(['php', '-r', 'require "config/helpers.php"; ' + code], cwd=ROOT, capture_output=True, text=True).stdout.strip()
READY = "() => !document.getElementById('loading') || document.getElementById('loading').classList.contains('off')"
NOTILE = lambda rt: rt.fulfill(status=200, content_type='application/json', body='{"tiles": []}')
ARGS = ['--use-gl=angle', '--use-angle=swiftshader', '--enable-unsafe-swiftshader', '--ignore-gpu-blocklist']
SHOTS = os.environ.get('SHOTS')

def login(pg, email):
    import time
    sys.path.insert(0, os.path.join(ROOT, 'tests', 'e2e'))
    from conftest import mailed_code
    t0 = time.time()
    r = pg.evaluate("""async (email) => { const m = await (await fetch('/api/auth.php?action=me', { credentials: 'same-origin' })).json();
        const fd = new FormData(); fd.append('action', 'login'); fd.append('email', email); fd.append('password', 'LocalTestPass123!'); fd.append('csrf_token', m.csrf_token);
        const j = await (await fetch('/api/auth.php', { method: 'POST', body: fd, credentials: 'same-origin' })).json(); if (j.user) FW.S.user = j.user; return j; }""", email)
    if r.get('need_code'):   # v15.3: a new device enters the emailed sign-in code
        pg.evaluate("""async ([c, t]) => { const fd = new FormData(); fd.append('action', 'login_code'); fd.append('code', c); fd.append('csrf_token', t);
            const j = await (await fetch('/api/auth.php', { method: 'POST', body: fd, credentials: 'same-origin' })).json(); if (j.user) FW.S.user = j.user; }""", [mailed_code(email, t0), r.get('csrf_token', '')])
    pg.evaluate("async () => { const j = await (await fetch('/api/world.php?action=bootstrap', { credentials: 'same-origin' })).json(); if (j.csrf_token) FW.S.csrf = j.csrf_token; if (j.user) FW.S.user = j.user; }")

def wait(pg, js, ms=8000):
    for _ in range(ms // 200):
        if pg.evaluate(js): return True
        pg.wait_for_timeout(200)
    return False

def desks_off_road(pg):
    return pg.evaluate("() => (FW.trade.desks || []).map(d => ({ x: +d.x.toFixed(1), z: +d.z.toFixed(1), road: FW.build.onRoad(d.x, d.z, 1.8) }))")

with sync_playwright() as p:
    b = p.chromium.launch(args=ARGS)
    # ── A · generated city (no street tile) ──
    ctx = b.new_context(viewport={'width': 1280, 'height': 720}); ctx.route('**/world/tiles/index.json', NOTILE)
    pg = ctx.new_page(); errs = []; pg.on('pageerror', lambda e: errs.append(str(e)))
    pg.goto(B + '/world/?hour=11&q=low&notour#ibadan'); pg.wait_for_function(READY, timeout=300000)
    d = desks_off_road(pg)
    check('every Trade Desk stands off the road and its pavement', d and not any(x['road'] for x in d), d)
    stalls = pg.evaluate("() => FW.S.city.markets.slice(0, 4).map(m => m.slots)")
    check('markets have 24 stalls (4 rows of 6)', stalls and all(s >= 24 for s in stalls), stalls)
    check('without signing in there is no home', pg.evaluate("() => !FW.homes.mine"))
    n = pg.evaluate("() => FW.homes.doors.length")
    check('street buildings have doors', n >= 20, n)

    login(pg, 't-buyer@test.local')
    pg.evaluate("() => { try { localStorage.setItem('fw_start', 'home'); localStorage.setItem('fw_vehicle', 'okada'); } catch (_) {} }")
    pg.evaluate("() => FW.loadCity('ibadan')"); pg.wait_for_function(READY, timeout=120000); wait(pg, "() => !!FW.homes.mine")
    home = pg.evaluate("() => { const h = FW.homes.mine; return h && { ox: h.ox, oz: h.oz, me: [FW.S.me.x, FW.S.me.z], car: FW.homes.car && FW.homes.car.userData.kind, carD: FW.homes.car && Math.hypot(FW.homes.car.position.x - h.ox, FW.homes.car.position.z - h.oz), parked: FW.life.parked.includes(FW.homes.car) }; }")
    check('a signed-in visitor has a home and starts the day outside it', home and abs(home['me'][0] - home['ox']) < 2.5 and abs(home['me'][1] - home['oz']) < 2.5, home)
    check('their okada is parked beside the house and can be driven', home and home['car'] == 'okada' and home['carD'] < 5 and home['parked'], home)
    same = pg.evaluate("() => { const a = FW.homes.mine; FW.homes.city(FW.S.city, {}); const b = FW.homes.mine; return a.id === b.id; }")
    check('the same house every visit', same)
    if SHOTS: pg.screenshot(path=SHOTS + '/home_outside.jpg', type='jpeg', quality=80)

    # drive it a little
    pg.evaluate("() => { const c = FW.homes.car; FW.S.me.x = c.position.x + 1; FW.S.me.z = c.position.z; }")
    ok = pg.evaluate("() => FW.drive.enter()")
    moved = pg.evaluate("() => { const a = [FW.drive.car.position.x, FW.drive.car.position.z]; FW.drive.sim(3, 0, -1); const b = [FW.drive.car.position.x, FW.drive.car.position.z]; return Math.hypot(b[0] - a[0], b[1] - a[1]); }")
    check('you can ride your own vehicle', bool(ok) and moved > 0.5, moved)
    pg.evaluate("() => FW.drive.exit()")

    # change vehicle to a truck
    pg.evaluate("() => FW.homes.setVehicle('lorry')")
    check('choosing a truck parks a truck outside instead', pg.evaluate("() => FW.homes.car.userData.kind === 'lorry' && FW.life.parked.filter(v => v.userData.mine).length === 1"))

    # go inside your home, and out again
    pg.evaluate("() => { const h = FW.homes.mine; FW.S.me.x = h.ox; FW.S.me.z = h.oz; FW.homes.update(); }")
    prompt = pg.evaluate("() => { const o = FW.S.pickables.find(o => o.userData.pick && o.userData.pick.type === 'door'); return o && o.userData.pick.prompt; }")
    check('at your front door the prompt says so', prompt == 'Go into your home', prompt)
    pg.keyboard.press('KeyF'); wait(pg, "() => !!FW.homes.inside", 3000)
    st = pg.evaluate("() => ({ inside: !!FW.homes.inside, kind: FW.homes.inside && FW.homes.inside.kind, worldHidden: !FW.build.world.visible, pub: FW.homes.publicPos(), door: [FW.homes.mine.ox, FW.homes.mine.oz], where: document.getElementById('where').textContent })")
    check('F at the door takes you inside your home', st['inside'] and st['kind'] == 'home' and st['worldHidden'] and 'Your home' in st['where'], st)
    check('others see you at your front door while you are inside', abs(st['pub']['x'] - st['door'][0]) < 0.01 and abs(st['pub']['z'] - st['door'][1]) < 0.01, st)
    pg.keyboard.down('KeyW'); pg.wait_for_timeout(2500); pg.keyboard.up('KeyW')
    inroom = pg.evaluate("() => { const b = FW.homes.box; return FW.S.me.x >= b.x0 - 0.01 && FW.S.me.x <= b.x1 + 0.01 && FW.S.me.z >= b.z0 - 0.01 && FW.S.me.z <= b.z1 + 0.01; }")
    check('the walls keep you in the room', inroom)
    if SHOTS: pg.wait_for_timeout(600); pg.screenshot(path=SHOTS + '/home_inside.jpg', type='jpeg', quality=80)
    pg.evaluate("() => { FW.S.me.x = 3000; FW.S.me.z = 3000 + 4.6; }"); pg.wait_for_timeout(400)
    pg.keyboard.press('KeyF'); wait(pg, "() => !FW.homes.inside", 3000)
    out = pg.evaluate("() => ({ inside: !!FW.homes.inside, shown: FW.build.world.visible, d: Math.hypot(FW.S.me.x - FW.homes.mine.ox, FW.S.me.z - FW.homes.mine.oz), solids: FW.S.solids.length })")
    check('the door takes you back out to the street', not out['inside'] and out['shown'] and out['d'] < 3 and out['solids'] > 50, out)
    # owner, 18 Dec: pressing Drive while the door fades in left the player "indoors" in an empty sky
    race = pg.evaluate("""async () => { const H = FW.homes, d = H.mine; FW.S.me.x = d.ox; FW.S.me.z = d.oz; await new Promise(r => setTimeout(r, 300)); H.update();
        H.enter(d); FW.drive.enter(); await new Promise(r => setTimeout(r, 1200));
        const res = { inside: !!H.inside, driving: !!FW.drive.on, shown: FW.build.world.visible }; if (FW.drive.on) FW.drive.exit(); if (H.inside) H.exit(true); return res; }""")
    check('Drive pressed during the door fade never leaves you indoors and driving', not (race['inside'] and race['driving']) and (race['inside'] or race['shown']), race)
    indrive = pg.evaluate("""async () => { const H = FW.homes, d = H.mine; FW.S.me.x = d.ox; FW.S.me.z = d.oz; H.update(); H.enter(d); await new Promise(r => setTimeout(r, 1200));
        const ok = FW.drive.enter() === false && !FW.drive.on && !FW.drive.near(); H.exit(true); await new Promise(r => setTimeout(r, 400)); return ok; }""")
    check('inside a building you cannot start driving', indrive, indrive)

    # a shop along the street
    kinds = pg.evaluate("() => { const r = {}; for (const d of FW.homes.doors) r[d.kind] = (r[d.kind] || 0) + 1; return r; }")
    check('streets have houses, shops and warehouses to enter', all(kinds.get(k, 0) > 0 for k in ('home', 'shop', 'warehouse')), kinds)
    pg.evaluate("() => FW.homes.enter(FW.homes.doors.find(d => d.kind === 'shop'))"); wait(pg, "() => !!FW.homes.inside", 3000)
    check('a shop opens with shelves of produce', pg.evaluate("() => FW.homes.inside && FW.homes.inside.kind === 'shop' && FW.homes.inside.room.g.visible"))
    if SHOTS: pg.wait_for_timeout(600); pg.screenshot(path=SHOTS + '/shop_inside.jpg', type='jpeg', quality=80)
    pg.evaluate("() => FW.homes.exit(true)")
    pg.evaluate("() => FW.homes.openPanel()"); pg.wait_for_timeout(300)
    check('menu panel: choose vehicle and where to start', pg.locator('#side').get_by_text('My vehicle').count() == 1 and pg.locator('#side input[name=veh]').count() == 5)   # v15.4: + helicopter
    check('no script errors', not errs, errs[:3]); ctx.close()

    # ── B · real streets (Ibadan tile, the owner's screenshot) ──
    ctx = b.new_context(viewport={'width': 1280, 'height': 720})
    pg = ctx.new_page(); errs = []; pg.on('pageerror', lambda e: errs.append(str(e)))
    pg.goto(B + '/world/?hour=11&q=low&notour#ibadan'); pg.wait_for_function(READY, timeout=300000)
    check('real streets loaded', pg.evaluate("() => FW.build.real && (FW.build.realRoads || []).length > 50"), pg.evaluate("() => (FW.build.realRoads || []).length"))
    d = desks_off_road(pg)
    check('on real streets too, the Trade Desk is off the road', d and not any(x['road'] for x in d), d)
    far = pg.evaluate("() => Math.max(...FW.build.realRoads.flatMap(r => r.p.map(([x, z]) => Math.max(Math.abs(x), Math.abs(z)))))")
    check('roads reach far beyond the market (bigger city to drive in)', far > 600, far)
    if SHOTS:
        pg.evaluate("() => { const d = FW.trade.desks[0]; FW.S.me.x = d.x; FW.S.me.z = d.z + 14; FW.S.me.ry = Math.PI; FW.cam.yaw = Math.PI; }"); pg.wait_for_timeout(1500)
        pg.screenshot(path=SHOTS + '/desk_real.jpg', type='jpeg', quality=80)
    # ── C · live IQP Riders on the real streets (owner, 18 Dec: "show movement of our rider agent activities on the 3d") ──
    SETUP = """\\DB::run("UPDATE riders SET online=0"); foreach ([['t-w-rider1@test.local','Kunle Bike','bike',7.3790,3.9480],['t-w-rider2@test.local','Musa Truck','truck',7.3760,3.9500]] as [$e,$n,$v,$la,$lo]) {
        $u = \\DB::fetch('SELECT id FROM users WHERE email=?', [$e]); $id = $u ? (int)$u['id'] : (int)\\DB::insert("INSERT INTO users (name,email,password,role,status,verified) VALUES (?,?,'x','buyer','active',1)", [$n, $e]);
        \\DB::run('DELETE FROM riders WHERE user_id=?', [$id]);
        \\DB::run("INSERT INTO riders (user_id,status,nin_enc,nin_last4,id_photo,selfie,vehicle,state,online,lat,lng,loc_at) VALUES (?,'approved','x','1','a','b',?,'Oyo',1,?,?,NOW())", [$id, $v, $la, $lo]); }"""
    php(SETUP)
    pg.evaluate("() => FW.movers.poll()")
    ok = wait(pg, "() => FW.movers.list.size >= 2")
    kinds = pg.evaluate("() => [...FW.movers.list.values()].map(e => e.g.userData.kind).sort()")
    check('live riders appear on the 3D streets as their real vehicles (bike = okada, truck = lorry)', ok and 'okada' in kinds and 'lorry' in kinds, kinds)
    lab = pg.evaluate("() => [...FW.movers.list.values()].map(e => e.d.doing + ':' + (e.d.name || '-'))")
    check('to a visitor, riders are anonymous and show what they are doing', all(x == 'free:-' for x in lab[:2]), lab)
    check('the live chip counts them', '2 riders live' in (pg.evaluate("() => (document.getElementById('fwMovers') || {}).textContent || ''")), pg.evaluate("() => (document.getElementById('fwMovers') || {}).textContent"))
    before = pg.evaluate("() => { const e = [...FW.movers.list.values()].find(e => e.g.userData.kind === 'okada'); return [e.g.position.x, e.g.position.z]; }")
    php("\\DB::run(\"UPDATE riders r JOIN users u ON u.id=r.user_id SET r.lat=7.3790, r.lng=3.9520, r.loc_at=NOW() WHERE u.email='t-w-rider1@test.local'\");")
    pg.evaluate("() => FW.movers.poll()"); pg.wait_for_timeout(4000)
    after = pg.evaluate("() => { const e = [...FW.movers.list.values()].find(e => e.g.userData.kind === 'okada'); return [e.g.position.x, e.g.position.z, e.tx]; }")
    check('when the rider\'s phone reports a new spot, the okada rides towards it', after[0] > before[0] + 3 and after[2] > after[0] - 0.01, (before, after))
    if SHOTS:
        pg.evaluate("() => { const e = [...FW.movers.list.values()].find(e => e.g.userData.kind === 'lorry'); FW.S.me.x = e.g.position.x - 12; FW.S.me.z = e.g.position.z + 6; FW.cam.yaw = -1.1; }"); pg.wait_for_timeout(1500)
        pg.screenshot(path=SHOTS + '/riders_live.jpg', type='jpeg', quality=80)
    php("\\DB::run(\"UPDATE riders r JOIN users u ON u.id=r.user_id SET r.online=0 WHERE u.email LIKE 't-w-rider%@test.local'\");")
    pg.evaluate("() => FW.movers.poll()")
    check('riders who go offline leave the streets', wait(pg, "() => FW.movers.list.size === 0"), pg.evaluate("() => FW.movers.list.size"))
    check('no script errors (real streets)', not errs, errs[:3])
    b.close()
print('\n' + ('all passed' if not fails else str(len(fails)) + ' failed: ' + ', '.join(fails)))
sys.exit(1 if fails else 0)
