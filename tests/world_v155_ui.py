#!/usr/bin/env python3
"""v15.5 Farm World (owner's request, 18 Dec 2026): buildings on their real outlines with real heights and roofs where
OpenStreetMap has them (estimated from type and size where it does not), real names over real places, live weather
(wind, visibility), a Live data panel naming every source, and cinema mode with a virtual camera crew.
The OpenStreetMap detail is served from a fixture here (the test machine has no internet).
Usage: python3 tests/world_v155_ui.py http://127.0.0.1:8110"""
import sys, os, json
from playwright.sync_api import sync_playwright
B = (sys.argv[1] if len(sys.argv) > 1 else 'http://127.0.0.1:8110').rstrip('/')
ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
fails = []
def check(name, ok, detail=''):
    print(('PASS ' if ok else 'FAIL ') + name + ('' if ok else '  ' + str(detail)[:400])); ok or fails.append(name)
READY = "() => !document.getElementById('loading') || document.getElementById('loading').classList.contains('off')"
ARGS = ['--use-gl=angle', '--use-angle=swiftshader', '--enable-unsafe-swiftshader', '--ignore-gpu-blocklist']

tile = json.load(open(os.path.join(ROOT, 'world/tiles/ibadan.json')))
blds = sorted(tile['buildings'], key=lambda b: abs(b['p'][0][0] - 300) + abs(b['p'][0][1] - 300))
detail = {'source': '© OpenStreetMap contributors, ODbL', 'origin': tile['origin'], 'at': '2026-12-18T10:00:00Z', 'buildings': [], 'places': [], 'trees': [[300, 310], [305, 318]]}
tags = [{'t': 'church', 'n': 'St Test Cathedral'}, {'t': 'mosque', 'n': 'Test Central Mosque'}, {'t': 'apartments', 'l': 6, 'n': 'Test Towers'}, {'t': 'house', 'h': 9.5}, {'t': 'warehouse'}]
for i, b in enumerate(tile['buildings']):
    d = {'p': b['p'], 't': 'yes'}
    j = next((k for k, x in enumerate(blds[:5]) if x is b), None)
    if j is not None: d.update(tags[j])
    detail['buildings'].append(d)
c0 = blds[0]['p'][0]
detail['places'].append({'x': c0[0] + 8, 'z': c0[1] + 8, 'k': 'amenity:bank', 'n': 'Test Bank Plc'})

with sync_playwright() as p:
    b = p.chromium.launch(args=ARGS)
    ctx = b.new_context(viewport={'width': 1280, 'height': 720})
    ctx.route('**/api/world.php?action=osm_detail*', lambda rt: rt.fulfill(status=200, content_type='application/json', body=json.dumps({'success': True, 'ready': True, 'url': 'world/tiles/live/ibadan.json?v=1'})))
    ctx.route('**/world/tiles/live/ibadan.json*', lambda rt: rt.fulfill(status=200, content_type='application/json', body=json.dumps(detail)))
    pg = ctx.new_page(); errs = []; pg.on('pageerror', lambda e: errs.append(str(e)))
    pg.goto(B + '/world/?hour=11&q=low&notour#ibadan'); pg.wait_for_function(READY, timeout=300000); pg.wait_for_timeout(1000)
    hs = pg.evaluate("() => FW.build.heightStats")
    check('the city uses the live OpenStreetMap detail', hs and hs['detail'] and hs['at'].startswith('2026-12-18'), hs)
    check('heights mapped in OpenStreetMap count as measured, the rest as estimated', hs and hs['measured'] == 2 and hs['estimated'] > 1000, hs)
    sp = pg.evaluate("""() => { const pts = (q) => q.map(([x, z]) => [x, z]); const sq = [[0,0],[20,0],[20,12],[0,12]];
        const f = (b) => { const s = FW.bldg.spec(b, sq); return { roof: s.roof, H: +s.H.toFixed(1), est: s.est, rise: +s.rise.toFixed(2) }; };
        return { church: f({ t: 'church' }), mosque: f({ t: 'mosque' }), apt: f({ t: 'apartments', l: 6 }), house: f({ t: 'house' }), tall: f({ t: 'yes', h: 30 }), shed: f({ t: 'warehouse' }), flatTag: f({ t: 'house', r: 'flat' }) }; }""")
    check('a church gets a steep gable, a mosque a dome, a warehouse a low metal gable', sp['church']['roof'] == 'gabled' and sp['mosque']['roof'] == 'dome' and sp['shed']['roof'] == 'gabled' and sp['church']['rise'] > sp['shed']['rise'], sp)
    check('6 mapped storeys stand 19.2 m with a flat roof; a mapped 30 m height is used', sp['apt']['H'] == 19.2 and sp['apt']['roof'] == 'flat' and not sp['apt']['est'] and sp['tall']['H'] == 30 and not sp['tall']['est'], sp)
    check('an unmapped house gets an estimated hipped zinc roof; roof:shape from the map wins', sp['house']['roof'] == 'hipped' and sp['house']['est'] and sp['flatTag']['roof'] == 'flat', sp)
    named = pg.evaluate("() => FW.build.named.map(q => q.n)")
    check('named buildings are known', 'St Test Cathedral' in named and 'Test Towers' in named, named)
    pg.evaluate("() => { const q = FW.build.named.find(q => q.n === 'St Test Cathedral'); const s = FW.build.safeSpot(q.x + 12, q.z, 1); FW.S.me.x = s.x; FW.S.me.z = s.z; FW.live.last = 0; }")
    pg.wait_for_timeout(2500)
    labels = pg.evaluate("() => [...FW.live.labels.values()].map(s => s.userData.osm)")
    check('walking past, real names float over real places', 'St Test Cathedral' in labels and 'Test Bank Plc' in labels, labels)
    # weather: wind from the east at 36 km/h blows to the west; 2 km visibility closes the view
    w = pg.evaluate("() => { FW.sky.setWeather({ kind: 'haze', cloud: 20, wind_kmh: 36, wind_dir: 90, visibility_m: 2000, temp_c: 31 }); FW.sky.update(0.016, FW.S.me); return { wx: FW.sky.weather.wind.x, wz: FW.sky.weather.wind.z, far: FW.sky.fog.far }; }")
    check('real wind and visibility shape the sky (east wind drifts west; 2 km haze closes the view)', w['wx'] < -9.9 and abs(w['wz']) < 0.01 and w['far'] <= 180, w)
    pg.evaluate("() => FW.live.setWeather({ kind: 'haze', cloud: 20, wind_kmh: 36, wind_dir: 90, visibility_m: 2000, temp_c: 31, humidity: 25, at: new Date().toISOString() })")
    pg.evaluate("() => document.getElementById('bLive').click()"); pg.wait_for_timeout(300)
    txt = pg.locator('#side').inner_text()
    check('Live data names its sources and the measured/estimated split', all(k in txt for k in ('Open-Meteo', 'OpenStreetMap', 'measured by mappers', 'estimated from each building', 'from the east', '2.0 km')), txt[:600])
    # cinema
    pg.keyboard.press('KeyV'); pg.wait_for_timeout(600)
    cin = pg.evaluate("() => ({ on: FW.cinema.on, body: document.body.classList.contains('cinema'), shot: FW.cinema.shot && FW.cinema.shot.k, bars: getComputedStyle(document.querySelector('.lbox-t')).height })")
    check('V starts cinema mode: letterbox bars and a filmed shot', cin['on'] and cin['body'] and cin['shot'] and cin['bars'] != '0px', cin)
    moved = pg.evaluate("() => { const a = FW.camera.position.clone(); FW.S.me.x += 0.01; return a.distanceTo(new THREE.Vector3(FW.S.me.x, 1.5, FW.S.me.z)) > 1; }")
    check('the camera films from a distance, not from inside you', moved)
    pg.keyboard.press('Escape'); pg.wait_for_timeout(200)
    check('Esc leaves cinema mode', not pg.evaluate("() => FW.cinema.on || document.body.classList.contains('cinema')"))
    check('no script errors', not errs, errs[:3])
    b.close()
print('\n' + ('ALL PASSED' if not fails else f'{len(fails)} FAILED: ' + ', '.join(fails))); sys.exit(1 if fails else 0)
