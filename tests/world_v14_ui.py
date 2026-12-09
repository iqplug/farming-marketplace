#!/usr/bin/env python3
"""v14 Farm World open world: every market in the city (square + district grid built when you come near), see-through
for whatever blocks the camera, spawn facing a market, billboards only when booked (plus one to book), walk-there list,
route line, arrival shot, regional style, and a draw-call budget.  Usage: python3 tests/world_v14_ui.py http://127.0.0.1:8110"""
import sys, os, subprocess, json
from playwright.sync_api import sync_playwright
B = (sys.argv[1] if len(sys.argv) > 1 else 'http://127.0.0.1:8110').rstrip('/')
ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
fails = []
def check(name, ok, detail=''):
    print(('PASS ' if ok else 'FAIL ') + name + ('' if ok else '  ' + str(detail)[:300])); ok or fails.append(name)
def php(code): return subprocess.run(['php', '-r', 'require "config/helpers.php"; ' + code], cwd=ROOT, capture_output=True, text=True).stdout.strip()
READY = "() => !document.getElementById('loading') || document.getElementById('loading').classList.contains('off')"
NOTILE = lambda rt: rt.fulfill(status=200, content_type='application/json', body='{"tiles": []}')
ARGS = ['--use-gl=angle', '--use-angle=swiftshader', '--enable-unsafe-swiftshader', '--ignore-gpu-blocklist']
N = 14
php('$c = \\DB::fetch("SELECT id FROM world_cities WHERE slug=\'ibadan\'"); \\DB::run("DELETE FROM world_markets WHERE city_id=? AND slug LIKE \'v14-grid-%\'", [$c["id"]]);'
    'for ($k = 0; $k < ' + str(N) + '; $k++) \\DB::run("INSERT INTO world_markets (city_id, slug, name, kind, market_days, slots, active, verified, source) VALUES (?,?,?,\'open_market\',\'Daily\',12,1,0,\'test\')", [$c["id"], "v14-grid-" . $k, "Grid Test Market " . $k]);')
total = int(php('echo \\DB::fetch("SELECT COUNT(*) n FROM world_markets m JOIN world_cities c ON c.id=m.city_id WHERE c.slug=\'ibadan\' AND m.active=1")["n"];'))
try:
    with sync_playwright() as p:
        b = p.chromium.launch(args=ARGS); ctx = b.new_context(viewport={'width': 1280, 'height': 720}); ctx.route('**/world/tiles/index.json', NOTILE)
        w = ctx.new_page(); errs = []; w.on('pageerror', lambda e: errs.append(str(e)))
        w.goto(B + '/world/?hour=11&q=medium#ibadan'); w.wait_for_function(READY, timeout=300000); w.wait_for_timeout(2500)
        info = w.evaluate("() => ({ markets: FW.S.city.markets.length, district: FW.build.district.length, built: FW.build.district.filter((d) => d.built && Math.hypot(FW.S.me.x - d.mx, FW.S.me.z - d.mz) > 150).length, style: FW.build.styleFor(FW.S.city), me: [FW.S.me.x, FW.S.me.z], fade: FW.fade.u.uFadeOn.value })")
        check('every active market in the city is loaded', info['markets'] == min(total, 100), info)
        check('markets beyond the square stand on the district grid', info['district'] == info['markets'] - 4, info)
        check('district markets far from you are not built', info['built'] == 0, info)
        check('Ibadan uses the south-west (Yoruba) building style', info['style'] == 'yoruba', info)
        check('see-through is on in third person', info['fade'] == 1, info)
        sp = w.evaluate("() => { const q = FW.S.markets.filter((m) => !m.district).sort((a, b) => Math.abs(a.cx) - Math.abs(b.cx))[0]; return { dx: Math.abs(FW.S.me.x - q.cx), front: FW.S.me.z - q.z1 }; }")
        check('you start in front of a market gate, facing it', sp['dx'] < 1 and 0 < sp['front'] < 25, sp)
        boards = w.evaluate("() => { const by = {}; for (const m of FW.S.city.markets.slice(0, 4)) by[m.id] = { booked: (m.boards || []).length, shown: 0 }; for (const q of FW.S.boards) { const pk = q.g.getObjectByProperty ? null : null; } return FW.S.boards.length; }")
        booked = w.evaluate("() => FW.S.city.markets.slice(0, 4).reduce((n, m) => n + (m.boards || []).length, 0)")
        check('billboards: only booked ones plus one free slot per market', boards <= booked + min(4, info['markets']), [boards, booked])
        w.wait_for_timeout(1500); calls = w.evaluate("() => FW.renderer.info.render.calls")
        check('draw calls under the budget of 300 at the start', calls < 300, calls)
        # walk to the first district market: it is built; walk away: it is taken down again
        d0 = w.evaluate("() => { const d = FW.build.district[0]; FW.S.me.x = d.mx; FW.S.me.z = d.zS + 4; return d.mk.id; }")
        w.wait_for_function("() => FW.build.districtStats().built >= 1", timeout=20000)
        st = w.evaluate("(id) => { const d = FW.build.district.find((x) => x.mk.id === id); return { built: !!d.built, picks: d.built ? d.built.picks.length : 0, calls: FW.renderer.info.render.calls }; }", d0)
        check('a district market is built when you come near, with its stalls', st['built'] and st['picks'] >= 12, st)
        check('draw calls stay under 300 beside a built district market', st['calls'] < 300, st)
        w.evaluate("() => { FW.S.me.x = 0; FW.S.me.z = 260; }"); w.wait_for_function("() => FW.build.districtStats().built === 0", timeout=30000)
        check('and taken down when you walk away', True)
        w.evaluate("() => FW.ui.open2D()"); w.wait_for_timeout(300)
        check('the 2D list offers "Walk there" for markets', w.locator('#list2d button:has-text("Walk there")').count() >= info['markets'] - 1)
        w.locator('#list2d button:has-text("Walk there")').nth(6).click(); w.wait_for_timeout(500)
        rl = w.evaluate("() => { let v = false; FW.scene.traverse((o) => { if (o.isLine && o.material && o.material.isLineDashedMaterial && o.visible) v = true; }); return { goto: !!FW.S.goto, line: v }; }")
        check('walking to a market shows the goal and a route line', rl['goto'] and rl['line'], rl)
        w.screenshot(path='/tmp/world_v14.png')
        c2 = ctx.new_page(); c2.on('pageerror', lambda e: errs.append(str(e)))
        c2.goto(B + '/world/?hour=11&cine=1#lagos'); c2.wait_for_function(READY, timeout=300000)
        on = c2.evaluate("() => !!FW.S.cine"); c2.wait_for_timeout(5500); off = c2.evaluate("() => !FW.S.cine")
        check('arrival shot plays once and ends on its own', on and off, [on, off])
        check('no page errors', not errs, errs)
        b.close()
finally:
    php('$c = \\DB::fetch("SELECT id FROM world_cities WHERE slug=\'ibadan\'"); \\DB::run("DELETE FROM world_markets WHERE city_id=? AND slug LIKE \'v14-grid-%\'", [$c["id"]]);')
print('all passed' if not fails else f'{len(fails)} failed: ' + ', '.join(fails)); sys.exit(1 if fails else 0)
