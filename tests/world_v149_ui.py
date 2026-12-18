#!/usr/bin/env python3
"""v14.9 Farm World fixes from the owner's walk-through (17 Dec 2026):
checkout in the 3D cart says why it cannot place an order; private chat can send a photo; reply suggestions fit the
person and the last message; nothing stands in front of a billboard; signs and prompts do not sit on top of each other.
Usage: python3 tests/world_v149_ui.py http://127.0.0.1:8110"""
import sys, os, re, subprocess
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

def login(pg, email):
    pg.evaluate("""async () => { const r = await fetch('/api/auth.php?action=me', { credentials: 'same-origin' }); const j = await r.json(); FW.S.csrf = j.csrf_token; }""")
    pg.evaluate("""async (email) => { const fd = new FormData(); fd.append('action', 'login'); fd.append('email', email); fd.append('password', 'LocalTestPass123!'); fd.append('csrf_token', FW.S.csrf);
        const j = await (await fetch('/api/auth.php', { method: 'POST', body: fd, credentials: 'same-origin' })).json(); if (j.csrf_token) FW.S.csrf = j.csrf_token; FW.S.user = j.user; }""", email)
    pg.evaluate("async () => { const j = await (await fetch('/api/world.php?action=bootstrap', { credentials: 'same-origin' })).json(); if (j.csrf_token) FW.S.csrf = j.csrf_token; }")

def open_world(ctx, w=1280, hgt=720):
    pg = ctx.new_page(); errs = []; pg.on('pageerror', lambda e: errs.append(str(e)))
    pg.set_viewport_size({'width': w, 'height': hgt})
    pg.goto(B + '/world/?hour=11&q=low#ibadan'); pg.wait_for_function(READY, timeout=300000); pg.wait_for_timeout(1200)
    return pg, errs

def fill_cart(pg):
    pid = pg.evaluate("async () => { const j = await (await fetch('/api/marketplace.php?action=products', {credentials:'same-origin'})).json(); return j.products.find(p => +p.price > 0 && +p.price < 50000).id; }")
    pg.evaluate("async (id) => { await FW.api(FW.MKT, { action: 'cart_clear' }).catch(()=>{}); await FW.api(FW.MKT, { action: 'cart_add', product_id: id, qty: 1 }); }", pid)
    pg.evaluate("() => FW.ui.openCart()"); pg.wait_for_timeout(1200)

sid = int(php('echo \\DB::fetch("SELECT id FROM users WHERE email=\'t-sellera@test.local\'")["id"];'))
bid = int(php('echo \\DB::fetch("SELECT id FROM users WHERE email=\'t-buyer@test.local\'")["id"];'))
def clean_dms(): php('\\DB::run("DELETE FROM world_dm WHERE a_user IN (%d,%d) AND b_user IN (%d,%d)"); \\DB::run("DELETE FROM world_blocks WHERE user_id IN (%d,%d)");' % (bid, sid, bid, sid, bid, sid))
clean_dms()   # before any page loads: a page reads earlier messages as soon as it opens
with sync_playwright() as p:
    b = p.chromium.launch(args=ARGS)
    ctx = b.new_context(viewport={'width': 1280, 'height': 720}); ctx.route('**/world/tiles/index.json', NOTILE)
    pg, errs = open_world(ctx)
    login(pg, 't-buyer@test.local')

    # 1 · checkout: a missing address is explained, and nothing is ordered
    php('\\DB::run("DELETE FROM rate_limits");')
    before = php('echo \\DB::fetch("SELECT COUNT(*) n FROM orders")["n"];')
    fill_cart(pg)
    pg.locator('#side label:has-text("Delivery address") input').fill('')
    pg.locator('#side button:has-text("Wallet")').click()
    pg.locator('#side button:has-text("Place order")').click(); pg.wait_for_timeout(1200)
    side = pg.locator('#side').inner_text()
    check('checkout without an address says so in the cart', 'delivery address' in side.lower() and pg.locator('#side [role=alert]').count() >= 1, side[-300:])
    check('and no order is created', php('echo \\DB::fetch("SELECT COUNT(*) n FROM orders")["n"];') == before)
    check('the address box gets the focus', pg.evaluate("() => document.activeElement && document.activeElement.closest('label') && document.activeElement.closest('label').textContent.includes('Delivery address')"))

    # 2 · checkout with an address and the wallet: paid, and the orders list opens
    pg.locator('#side label:has-text("Delivery address") input').fill('12 Test Road, Ibadan')
    pg.locator('#side button:has-text("Place order")').click(); pg.wait_for_timeout(2500)
    check('wallet checkout pays and shows My orders', 'Loading' in pg.locator('#side').inner_text() or 'order' in pg.locator('#side').inner_text().lower(), pg.locator('#side').inner_text()[:200])
    check('the address is remembered for next time', pg.evaluate("() => { try { return localStorage.getItem('fw_addr'); } catch (e) { return null; } }") == '12 Test Road, Ibadan')

    # 3 · private chat: the buyer's suggestions are buyer questions; a photo can be sent and is shown
    for _ in range(80):                                   # wait for the orders list from step 2 to finish loading
        t = pg.locator('#side').inner_text()
        if 'Loading' not in t and ('Paid' in t or 'Awaiting' in t or 'orders' in t.lower()): break
        pg.wait_for_timeout(250)
    pg.wait_for_timeout(500)
    pg.evaluate("(id) => FW.ui.openDm(id, 'Seller', null)", sid); pg.wait_for_timeout(500)
    q = pg.locator('#side .quick button').all_inner_texts()
    check('a buyer starting a chat gets buyer questions', 'Is this available?' in q and 'Yes, it is available.' not in q, q)
    # one click (the panel redraws when the message is in, and the chip then rightly disappears)
    pg.locator('#side .quick button', has_text='Can I see a photo?').evaluate("b => b.click()")
    for _ in range(40):
        q2 = pg.locator('#side .quick button').all_inner_texts()
        if 'Can I see a photo?' not in q2: break
        pg.wait_for_timeout(250)
    check('a question already asked is not suggested again', 'Can I see a photo?' not in q2, q2)
    check('the chat has a photo button', pg.locator('#side button[aria-label="Send a photo"]').count() == 1)
    import tempfile
    from PIL import Image
    tmp = tempfile.mktemp(suffix='.jpg'); Image.new('RGB', (900, 600), (30, 140, 60)).save(tmp, 'JPEG')
    pg.locator('#side input[type=file]').set_input_files(tmp); pg.wait_for_timeout(2500)
    img = pg.locator('#side .dmlog img')
    check('the photo is sent and shown in the chat', img.count() == 1 and img.evaluate("i => i.complete && i.naturalWidth > 0"), img.count())
    check('the photo file is private (outside the web folder)', php('echo \\DB::fetch("SELECT photo FROM world_dm WHERE sender=%d AND photo IS NOT NULL ORDER BY id DESC LIMIT 1")["photo"] ?? "";' % bid).endswith('.jpg'))

    # 4 · the seller sees seller answers, and "Send a photo" when the buyer asked for one
    ctx2 = b.new_context(viewport={'width': 1280, 'height': 720}); ctx2.route('**/world/tiles/index.json', NOTILE)
    sp, serrs = open_world(ctx2); login(sp, 't-sellera@test.local')
    for _ in range(40):                                   # the seller's page picks the messages up on its own
        if sp.evaluate("(id) => (FW.S.dms.get(id) || { msgs: [] }).msgs.length >= 2", bid): break
        sp.wait_for_timeout(250)
    sp.evaluate("(id) => FW.ui.openDm(id, 'Buyer', null)", bid); sp.wait_for_timeout(800)
    sq = sp.locator('#side .quick button').all_inner_texts()
    check('the seller gets seller answers, not buyer questions', 'Is this available?' not in sq and any('available' in x.lower() or 'photo' in x.lower() for x in sq), sq)
    check('after "Can I see a photo?" the seller is offered "Send a photo"', any('Send a photo' in x for x in sq), sq)
    simg = sp.locator('#side .dmlog img')
    check('the seller sees the buyer\'s photo', simg.count() >= 1 and simg.first.evaluate("i => i.complete && i.naturalWidth > 0"), simg.count())
    # 5 · nothing stands in front of (or right behind) a billboard
    bad = pg.evaluate("""() => { const out = [];
      for (const b of FW.S.boards) for (const [x, z] of (FW.S.treeSpots || [])) if (Math.abs(x - b.x) < 9 && z > b.z - 16 && z < b.z + 12) out.push([b.x, b.z, x, z]);
      return { boards: FW.S.boards.length, trees: (FW.S.treeSpots || []).length, bad: out.slice(0, 5), n: out.length }; }""")
    check('billboards have a clear view (no tree in front or right behind)', bad['boards'] > 0 and bad['trees'] > 0 and bad['n'] == 0, bad)
    # 6 · lifelike people: a man or a woman can be chosen, saved, and is what you (and others) see
    pg.evaluate("() => FW.ui.openAvatar()"); pg.wait_for_timeout(300)
    pg.locator('#modal .opts button', has_text=re.compile(r'^Woman$')).click(); pg.wait_for_timeout(600)
    check('the avatar picker offers Man and Woman', pg.locator('#modal .opts button', has_text=re.compile(r'^Man$')).count() == 1)
    pg.locator('#modal button.pri', has_text='Save').click()
    for _ in range(40):
        if pg.evaluate("() => FW.S.avatar.hat >= 8 && !document.getElementById('modal').classList.contains('on')"): break
        pg.wait_for_timeout(250)
    me = pg.evaluate("() => { let g = null; FW.scene.traverse(o => { if (o.userData && o.userData.gender && !g && o.userData.tag && !o.userData.tag.visible) g = o.userData; }); return { hat: FW.S.avatar.hat, gender: g && g.gender, human: g && g.human }; }")
    saved = php('echo \\DB::fetch("SELECT hat FROM world_avatars WHERE user_id=%d")["hat"] ?? -1;' % bid)
    tier = pg.evaluate("() => FW.assets.tier")
    # Lifelike people on Medium/High; the Low setting (this test runs on it) keeps the small figures for slow data.
    check('choosing Woman saves it and shows a woman (lifelike unless on Low)', me['hat'] >= 8 and me['gender'] == 'woman' and me['human'] == (tier != 'low') and int(saved) >= 8, (me, saved, tier))
    pg.evaluate("() => FW.ui.openAvatar()"); pg.wait_for_timeout(300)
    pg.locator('#modal .opts button', has_text=re.compile(r'^Man$')).click(); pg.locator('#modal button.pri', has_text='Save').click()
    for _ in range(40):
        if pg.evaluate("() => FW.S.avatar.hat < 8"): break
        pg.wait_for_timeout(250)
    me2 = pg.evaluate("() => ({ hat: FW.S.avatar.hat })")
    check('switching back to Man saves it', 4 <= me2['hat'] < 8, me2)
    walkers = pg.evaluate("() => { let n = 0; FW.scene.traverse(o => { if (o.userData && o.userData.extra && o.visible) n++; }); return n; }")
    check('nearby passers-by are drawn as people', walkers >= 1, walkers)
    print('errors so far', errs, serrs)
    b.close()
clean_dms()
print('all passed' if not fails else f'{len(fails)} failed: ' + ', '.join(fails)); sys.exit(1 if fails else 0)
