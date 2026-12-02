#!/usr/bin/env python3
"""Trade Desk in Farm World (Stage 3, S3-8): a desk on the market forecourt, the board lists real open requests,
guests are asked to sign in to post, a signed-in buyer posts a request from the world and sees it.
Needs Playwright + Chromium and the local test accounts. Usage: python3 tests/world_trade.py http://127.0.0.1:8110"""
import sys, os, random, subprocess
from playwright.sync_api import sync_playwright
B = (sys.argv[1] if len(sys.argv) > 1 else 'http://127.0.0.1:8110').rstrip('/')
HERE = os.path.dirname(os.path.abspath(__file__))
fails = []
def check(name, ok, detail=''):
    print(('PASS ' if ok else 'FAIL ') + name + ('' if ok else '  ' + str(detail)[:300])); ok or fails.append(name)
READY = "() => !document.getElementById('loading') || document.getElementById('loading').classList.contains('off')"
ARGS = ['--use-gl=angle', '--use-angle=swiftshader', '--enable-unsafe-swiftshader', '--ignore-gpu-blocklist']
subprocess.run(['php', os.path.join(HERE, 'clear_rate_limits.php')], capture_output=True)
with sync_playwright() as p:
    b = p.chromium.launch(args=ARGS)
    ctx = b.new_context(viewport={'width': 1200, 'height': 800}); pg = ctx.new_page(); errs = []
    pg.on('pageerror', lambda e: errs.append(str(e)))
    pg.goto(B + '/world/?hour=11#ibadan'); pg.wait_for_function(READY, timeout=150000); pg.wait_for_timeout(1500)
    n = pg.evaluate("() => FW.trade.desks.length"); mk = pg.evaluate("() => FW.build.lay.markets.length")
    check('a Trade Desk on every market forecourt', n == mk and n > 0, (n, mk))
    check('desks are pickable', pg.evaluate("() => FW.S.pickables.filter(o => o.userData.pick && o.userData.pick.type === 'trade').length") == n)
    pg.evaluate("() => FW.trade.open()"); pg.wait_for_selector('.tdpanel .tdrow, .tdpanel .note', timeout=20000); pg.wait_for_timeout(800)
    board = pg.inner_text('.tdpanel')
    titles = subprocess.run(['php', '-r', 'require "config/helpers.php"; foreach (\\DB::fetchAll("SELECT title FROM rfqs WHERE status=\'open\' AND (expires_at IS NULL OR expires_at > NOW()) ORDER BY id DESC LIMIT 3") as $r) echo $r["title"], "\\n";'], cwd=os.path.dirname(HERE), capture_output=True, text=True).stdout.split('\n')
    t0 = next((t for t in titles if t), None)
    check('board shows real open requests', (t0 in board) if t0 else ('No open requests' in board), (t0, board[:200]))
    pg.click('.tdtabs button:has-text("Post a request")'); pg.wait_for_timeout(500)
    check('guests are asked to sign in to post', 'Sign in to post' in pg.inner_text('.tdpanel'))
    pg.evaluate("""async () => { const r = await fetch('/api/auth.php', { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ action: 'me' }) }); const j = await r.json(); FW.S.csrf = j.csrf_token; }""")
    pg.evaluate("""async () => { const fd = new FormData(); fd.append('action', 'login'); fd.append('email', 't-buyer@test.local'); fd.append('password', 'LocalTestPass123!'); fd.append('csrf_token', FW.S.csrf);
        const j = await (await fetch('/api/auth.php', { method: 'POST', body: fd, credentials: 'same-origin' })).json(); if (j.csrf_token) FW.S.csrf = j.csrf_token; FW.S.user = j.user || { id: 1 }; }""")
    pg.evaluate("async () => { const j = await (await fetch('/api/world.php?action=bootstrap', { credentials: 'same-origin' })).json(); if (j.csrf_token) FW.S.csrf = j.csrf_token; }")
    pg.evaluate("() => { FW.trade.tab = 'post'; FW.trade.render(); }"); pg.wait_for_selector('.tdform', timeout=10000)
    title = 'World test yam flour %d' % random.randint(1000, 9999)
    pg.fill('.tdform input[aria-label="What you need"]', title); pg.fill('.tdform input[aria-label="Quantity"]', '3')
    pg.fill('.tdform input[aria-label="Deliver to (state)"]', 'Oyo')
    pg.evaluate("() => FW.trade.refresh()")   # a live refresh must not wipe what the buyer typed
    check('a live refresh keeps a half-filled form', pg.input_value('.tdform input[aria-label="What you need"]') == title)
    pg.click('.tdform button[type=submit]')
    # software GL draws the real Ibadan map at about 1 frame a second, which delays the page's own JavaScript;
    # the API answers in milliseconds, so wait for the list rather than a fixed time
    try: pg.wait_for_function('(t) => (document.querySelector(".tdpanel") || {}).innerText?.includes(t)', arg=title, timeout=30000)
    except Exception: pass
    mine = pg.inner_text('.tdpanel')
    toast = pg.evaluate("() => [...document.querySelectorAll('.toast, #toast, .toasts *')].map(e => e.textContent).join(' | ')")
    check('a signed-in buyer posts a request from the world and sees it', title in mine, (toast, mine[:200]))
    check('no script errors', not errs, errs[:3])
    b.close()
print('\n%s' % ('all passed' if not fails else '%d failed: %s' % (len(fails), ', '.join(fails))))
sys.exit(1 if fails else 0)
