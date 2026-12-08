#!/usr/bin/env python3
"""Sellers list their own products (v11) and phones can act on the Farm World prompt without an F key.
A: a seller opens /dashboard#products, fills the form with a photo, and the listing is saved as pending (buyers get no tab).
B: on a phone the stall prompt reads "Tap here" and tapping it opens the stall panel, which links to the listing form;
   on a desktop it still reads "F · …".
Needs the local test accounts (tests/php fixture) and Playwright. Usage: python3 tests/seller_listing.py http://127.0.0.1:8110"""
import sys, os, struct, zlib, random, subprocess, tempfile
from playwright.sync_api import sync_playwright
B = (sys.argv[1] if len(sys.argv) > 1 else 'http://127.0.0.1:8110').rstrip('/')
ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
fails = []
def check(name, ok, detail=''):
    print(('PASS ' if ok else 'FAIL ') + name + ('' if ok else '  ' + str(detail)[:300])); ok or fails.append(name)
def sql(q):
    return subprocess.run(['php', '-r', 'require "config/helpers.php"; foreach (\\DB::fetchAll(%r) as $r) echo implode("\\t", array_values($r)), "\\n";' % q],
                          cwd=ROOT, capture_output=True, text=True).stdout.strip()
def png(path, w=24, h=24):
    raw = b''.join(b'\x00' + bytes([200, 160, 40]) * w for _ in range(h))
    ck = lambda t, d: struct.pack('>I', len(d)) + t + d + struct.pack('>I', zlib.crc32(t + d) & 0xffffffff)
    open(path, 'wb').write(b'\x89PNG\r\n\x1a\n' + ck(b'IHDR', struct.pack('>IIBBBBB', w, h, 8, 2, 0, 0, 0)) + ck(b'IDAT', zlib.compress(raw)) + ck(b'IEND', b''))
LOGIN = """async ([email, pw]) => { const me = await (await fetch('/api/auth.php?action=me', { credentials: 'same-origin' })).json();
  const fd = new FormData(); fd.append('action', 'login'); fd.append('email', email); fd.append('password', pw); fd.append('csrf_token', me.csrf_token || '');
  return (await (await fetch('/api/auth.php', { method: 'POST', body: fd, credentials: 'same-origin' })).json()).success; }"""
READY = "() => !document.getElementById('loading') || document.getElementById('loading').classList.contains('off')"
ARGS = ['--use-gl=angle', '--use-angle=swiftshader', '--enable-unsafe-swiftshader', '--ignore-gpu-blocklist']
NOTILE = lambda rt: rt.fulfill(status=200, content_type='application/json', body='{"tiles": []}')

with sync_playwright() as p:
    b = p.chromium.launch(args=ARGS)
    # ── A: listing a product ──
    ctx = b.new_context(viewport={'width': 1280, 'height': 900}); pg = ctx.new_page(); errs = []
    pg.on('pageerror', lambda e: errs.append(str(e)))
    pg.goto(B + '/'); check('seller signs in', pg.evaluate(LOGIN, ['t-sellera@test.local', 'LocalTestPass123!']))
    # the "List Product" quick action on the overview opens the form, not the shop
    pg.goto(B + '/dashboard', wait_until='networkidle'); pg.wait_for_selector('text=Quick Actions', timeout=15000)
    pg.click('button:has-text("List Product")'); pg.wait_for_timeout(500)
    check('List Product quick action opens the listing form', pg.query_selector('form input[name=name]') is not None and pg.evaluate('location.pathname') == '/dashboard', pg.evaluate('location.pathname'))
    pg.goto(B + '/dashboard#products', wait_until='networkidle'); pg.wait_for_selector('form input[name=name]', timeout=15000)
    name = 'Test listing yellow garri %d' % random.randint(10000, 99999)
    img = os.path.join(tempfile.mkdtemp(), 'garri.png'); png(img)
    pg.fill('input[name=name]', name)
    pg.wait_for_function("() => document.querySelectorAll('select[name=category_id] option').length > 1")
    pg.select_option('select[name=category_id]', index=1)
    pg.fill('input[name=price]', '52000'); pg.fill('input[name=unit]', 'bag'); pg.fill('input[name=moq]', '2'); pg.fill('input[name=stock]', '30')
    pg.fill('input[name=origin]', 'Ibadan, Oyo'); pg.fill('textarea[name=description]', 'Yellow garri in 50 kg bags.')
    pg.set_input_files('input[name=photo]', img)
    pg.click('button[type=submit]')
    pg.wait_for_function("() => document.querySelector('[role=status]') && document.querySelector('[role=status]').textContent.length > 0", timeout=15000)
    st = pg.inner_text('[role=status]')
    check('the form says it was listed', 'Listed' in st, st)
    pg.wait_for_function("(n) => document.body.innerText.includes(n)", arg=name, timeout=10000)
    row = pg.evaluate("(n) => [...document.querySelectorAll('div')].find(d => d.innerText.startsWith(n) || d.innerText.includes(n + '\\n'))?.parentElement?.innerText || ''", name)
    check('the list shows it as waiting for review', 'Waiting for review' in pg.inner_text('body'), row[:200])
    db = sql("SELECT status, seller_id, image_path FROM products WHERE name='%s'" % name.replace("'", "''")).split('\t')
    sa = sql("SELECT id FROM users WHERE email='t-sellera@test.local'")
    check('saved as pending, owned by the seller, with the photo', db[0] == 'pending' and db[1] == sa and db[2].startswith('uploads/products/'), db)
    if len(db) > 2 and db[2]:
        check('the photo file is on disk', os.path.isfile(os.path.join(ROOT, db[2])), db[2])
        pid = sql("SELECT id FROM products WHERE name='%s'" % name.replace("'", "''"))
        subprocess.run(['php', '-r', 'require "config/helpers.php"; \\DB::run("DELETE FROM products WHERE id=?", [%d]);' % int(pid)], cwd=ROOT)
        import glob
        for f in [os.path.join(ROOT, db[2])] + glob.glob(os.path.join(ROOT, os.path.splitext(db[2])[0] + '-*.webp')):
            try: os.remove(f)   # the photo and the WebP sizes made from it
            except OSError: pass
    check('no script errors on the dashboard', not errs, errs[:3])
    ctx.close()
    ctx = b.new_context(); pg = ctx.new_page(); pg.goto(B + '/'); pg.evaluate(LOGIN, ['t-buyer@test.local', 'LocalTestPass123!'])
    pg.goto(B + '/dashboard', wait_until='networkidle'); pg.wait_for_timeout(500)
    check('buyers get no "My products" tab', 'My products' not in pg.inner_text('body'))
    check('buyers get no "List Product" quick action', pg.query_selector('button:has-text("List Product")') is None)
    import urllib.request
    cc = urllib.request.urlopen(B + '/').headers.get('Cache-Control', '')
    check('HTML pages are private (a CDN must not keep an old copy)', 'private' in cc and 'no-cache' in cc, cc)
    ctx.close()

    # ── B: the Farm World prompt on a phone and on a desktop ──
    for label, opts in [('phone', dict(viewport={'width': 390, 'height': 844}, is_mobile=True, has_touch=True, device_scale_factor=2)),
                        ('desktop', dict(viewport={'width': 1280, 'height': 800}))]:
        ctx = b.new_context(**opts); ctx.route('**/world/tiles/index.json', NOTILE); pg = ctx.new_page(); errs = []
        pg.on('pageerror', lambda e: errs.append(str(e)))
        pg.goto(B + '/'); pg.evaluate(LOGIN, ['t-sellera@test.local', 'LocalTestPass123!'])
        pg.goto(B + '/world/?hour=11#ibadan'); pg.wait_for_function(READY, timeout=300000); pg.wait_for_timeout(1500)
        pg.evaluate("""() => { const S = FW.S; const st = S.pickables.find(o => o.userData.pick && o.userData.pick.type === 'stall' && !o.userData.pick.data);
            const v = new THREE.Vector3(); st.getWorldPosition(v); S.me.x = v.x; S.me.z = v.z + 2.2; }""")
        pg.wait_for_function("() => document.getElementById('prompt').classList.contains('on')", timeout=20000)
        txt = pg.inner_text('#prompt')
        if label == 'phone':
            check('phone prompt says to tap', txt.startswith('👆 Tap here'), txt)
            for _ in range(2):   # one retry: right after loading, Farm World may still be moving the player into place
                pg.tap('#prompt')
                try: pg.wait_for_function("() => /stall/i.test((document.querySelector('#side') || document.body).innerText)", timeout=8000); break
                except Exception: pg.wait_for_timeout(1000)
            side = pg.evaluate("() => (document.querySelector('#side') || document.body).innerText")
            check('tapping the prompt opens the stall panel', 'Open stall' in side or 'stall' in side.lower(), side[:200])
            check('the stall panel links to the listing form', pg.query_selector('a[href="/dashboard#products"]') is not None)
            box = pg.evaluate("() => { const r = document.getElementById('prompt').getBoundingClientRect(); return r.height }")
            check('the prompt is big enough to tap (44 px)', box >= 44, box)
        else:
            check('desktop prompt still shows the F key', txt.startswith('F · '), txt)
        check('no script errors in Farm World (%s)' % label, not errs, errs[:3])
        ctx.close()
    b.close()
print('\n%s' % ('all passed' if not fails else '%d failed: %s' % (len(fails), ', '.join(fails))))
sys.exit(1 if fails else 0)
