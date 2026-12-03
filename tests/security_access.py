#!/usr/bin/env python3
"""Security audit (December 2026), part 2: who may do what.
A: a signed-in POST without the session's CSRF token is refused (marketplace, AI, pay); with it, it works.
B: sign-in upgrades an old password hash to bcrypt cost 12; an unknown email and a wrong password get the same answer.
C: a buyer cannot use admin pages or admin actions (CSV import).
D: in a real browser the shop's "Add to cart" still works with the token (the React app sends it).
Needs the local test accounts (tests/php fixture). Usage: python3 tests/security_access.py http://127.0.0.1:8110"""
import sys, os, json, time, subprocess, urllib.request, urllib.parse, urllib.error, http.cookiejar
B = (sys.argv[1] if len(sys.argv) > 1 else 'http://127.0.0.1:8110').rstrip('/')
ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
PW = 'LocalTestPass123!'
fails = []
def check(name, ok, detail=''):
    print(('PASS ' if ok else 'FAIL ') + name + ('' if ok else '  ' + str(detail)[:300])); ok or fails.append(name)
def php(code):
    return subprocess.run(['php', '-r', 'require "config/helpers.php"; ' + code], cwd=ROOT, capture_output=True, text=True).stdout.strip()
class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *a, **k): return None
class Client:
    def __init__(s):
        s.op = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()), NoRedirect); s.tok = ''
    def req(s, path, data=None, headers=None, token=True):
        if data is not None and token: data = dict(data, csrf_token=s.tok)
        body = urllib.parse.urlencode(data).encode() if data is not None else None
        try: r = s.op.open(urllib.request.Request(B + path, body, headers or {}), timeout=30); code, raw, hd = r.status, r.read(), r.headers
        except urllib.error.HTTPError as e: code, raw, hd = e.code, e.read(), e.headers
        try: j = json.loads(raw or b'{}')
        except ValueError: j = {}
        if isinstance(j, dict) and j.get('csrf_token'): s.tok = j['csrf_token']
        return code, j, hd
    def login(s, email, pw=PW):
        s.req('/api/auth.php?action=me')
        t = time.time(); c, j, _ = s.req('/api/auth.php', {'action': 'login', 'email': email, 'password': pw}); return c, j, time.time() - t

php('require "tests/php/TestCase.php"; t_db_reset_fixture();')   # fixture passwords are bcrypt cost 4 on purpose
pid = php('echo \\DB::fetch("SELECT id FROM products WHERE slug=\'t-sellera-0\'")["id"];')

# ── A: CSRF on signed-in POSTs ──
bu = Client(); c, j, _ = bu.login('t-buyer@test.local'); check('buyer signs in', j.get('success') is True, (c, j))
c, j, _ = bu.req('/api/marketplace.php', {'action': 'cart_add', 'product_id': pid, 'qty': 1}, token=False)
check('cart_add without a token is refused (%s)' % c, c == 403, (c, j))
c, j, _ = bu.req('/api/marketplace.php', {'action': 'cart_add', 'product_id': pid, 'qty': 1, 'csrf_token': 'f' * 64}, token=False)
check('cart_add with a wrong token is refused (%s)' % c, c == 403, (c, j))
c, j, _ = bu.req('/api/marketplace.php', {'action': 'cart_add', 'product_id': pid, 'qty': 1})
check('cart_add with the token works (%s)' % c, c == 200 and j.get('success') is True, (c, j))
c, j, _ = bu.req('/api/marketplace.php', {'action': 'cart_add', 'product_id': pid, 'qty': 1}, headers={'X-CSRF-Token': bu.tok}, token=False)
check('the token is also accepted as the X-CSRF-Token header (%s)' % c, c == 200, (c, j))
c, j, _ = bu.req('/api/ai.php?action=chat', {'action': 'chat', 'prompt': 'hello'}, token=False)
check('AI chat without a token is refused (%s)' % c, c == 403, (c, j))
c, j, _ = bu.req('/api/pay.php', {'action': 'wallet_topup', 'amount': 1000}, token=False)
check('payments without a token are refused (%s)' % c, c == 403, (c, j))
c, j, _ = bu.req('/api/marketplace.php', {'action': 'cart'})
check('reading the cart still works (%s)' % c, c == 200, (c, j))
bu.req('/api/marketplace.php', {'action': 'cart_remove', 'product_id': pid})

# ── B: passwords ──
before = php('echo \\DB::fetch("SELECT password FROM users WHERE email=\'t-sellerb@test.local\'")["password"];')
sb = Client(); sb.login('t-sellerb@test.local')
after = php('echo \\DB::fetch("SELECT password FROM users WHERE email=\'t-sellerb@test.local\'")["password"];')
check('an old cost-4 hash is upgraded to cost 12 on sign-in', before.startswith('$2y$04$') and after.startswith('$2y$12$'), (before[:7], after[:7]))
c2, j2, t_wrong = Client().login('t-sellerb@test.local', 'not-the-password')
c3, j3, t_none = Client().login('nobody-%d@test.local' % int(time.time()), 'not-the-password')
check('wrong password and unknown email give the same message', j2.get('message') == j3.get('message') and j2.get('success') is False, (j2, j3))
check('an unknown email still costs a full bcrypt check (%.0f ms vs %.0f ms)' % (t_none * 1000, t_wrong * 1000), t_none > 0.12 and t_none > t_wrong * 0.5, (t_none, t_wrong))
php('require "tests/php/TestCase.php"; t_db_reset_fixture();')   # back to the fixture hashes

# ── B2: the contact form cannot be used to flood the office inbox ──
php('$c = \\IqpBox\\Security\\ClientIp::get(); \\IqpBox\\Security\\RateLimiter::clear("attempt_contact", "127.0.0.1"); \\IqpBox\\Security\\RateLimiter::clear("attempt_contact", "::1");')
codes = []
for i in range(6):
    g = Client(); g.req('/api/auth.php?action=me')
    c, j, _ = g.req('/api/auth.php', {'action': 'contact', 'name': 'Test Sender', 'email': 'sender%d@test.local' % i, 'subject': 'Rate test', 'message': 'Checking the contact limit, message %d.' % i})
    codes.append(c)
check('5 enquiries an hour go through, the 6th is refused (%s)' % codes, codes[:5] == [200] * 5 and codes[5] == 429, codes)
php('\\DB::run("DELETE FROM enquiries WHERE email LIKE \'sender%@test.local\'"); \\DB::run("DELETE FROM email_log WHERE subject LIKE \'%Rate test%\'");')

# ── C: a buyer and admin areas ──
c, _, hd = bu.req('/admin/')
check('a buyer opening /admin/ is sent to the admin sign-in (%s)' % c, c in (302, 303) and 'login' in (hd.get('Location') or ''), (c, hd.get('Location')))
c, _, _ = bu.req('/admin/sections/users.php')
check('admin sections cannot be requested directly (%s)' % c, c == 403, c)
n0 = php('echo \\DB::fetch("SELECT COUNT(*) n FROM users")["n"];')
boundary = 'xSECx'
csv = 'name,email,role\r\nEvil,evil-%d@test.local,superadmin\r\n' % int(time.time())
body = ('--%s\r\nContent-Disposition: form-data; name="action"\r\n\r\nimport_excel_csv\r\n--%s\r\nContent-Disposition: form-data; name="entity"\r\n\r\nusers\r\n'
        '--%s\r\nContent-Disposition: form-data; name="csrf_token"\r\n\r\n%s\r\n--%s\r\nContent-Disposition: form-data; name="csv_file"; filename="u.csv"\r\n'
        'Content-Type: text/csv\r\n\r\n%s\r\n--%s--\r\n') % (boundary, boundary, boundary, bu.tok, boundary, csv, boundary)
try: r = bu.op.open(urllib.request.Request(B + '/actions/process.php', body.encode(), {'Content-Type': 'multipart/form-data; boundary=' + boundary}), timeout=30); c = r.status
except urllib.error.HTTPError as e: c = e.code
n1 = php('echo \\DB::fetch("SELECT COUNT(*) n FROM users")["n"];')
check('a buyer cannot import users by CSV (%s, users %s -> %s)' % (c, n0, n1), n0 == n1, (c, n0, n1))
php('foreach (\\DB::fetchAll("SELECT id FROM users WHERE email LIKE \'evil-%@test.local\'") as $r) \\DB::run("DELETE FROM users WHERE id=?", [$r["id"]]);')

# ── D: the React app still sends the token ──
from playwright.sync_api import sync_playwright
with sync_playwright() as p:
    b = p.chromium.launch(); ctx = b.new_context(); pg = ctx.new_page(); errs = []
    pg.on('pageerror', lambda e: errs.append(str(e)))
    pg.goto(B + '/', wait_until='networkidle')
    pg.evaluate("""async ([e, pw]) => { const me = await (await fetch('/api/auth.php', { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ action: 'me' }) })).json();
      const fd = new FormData(); fd.append('action', 'login'); fd.append('email', e); fd.append('password', pw); fd.append('csrf_token', me.csrf_token || '');
      return (await (await fetch('/api/auth.php', { method: 'POST', body: fd, credentials: 'same-origin' })).json()).success; }""", ['t-buyer@test.local', PW])
    pg.goto(B + '/shop', wait_until='networkidle')
    check('the page carries a csrf-token meta tag', len(pg.get_attribute('meta[name=csrf-token]', 'content') or '') == 64)
    pg.wait_for_selector('button:has-text("Add")', timeout=20000)
    with pg.expect_response(lambda r: 'api/marketplace.php' in r.url and r.request.method == 'POST', timeout=20000) as rr:
        pg.click('button:has-text("Add")')
    resp = rr.value; jj = resp.json() if resp.status == 200 else {}
    check('"Add to cart" in the shop works for a signed-in buyer (%s)' % resp.status, resp.status == 200 and jj.get('success') is True, (resp.status, jj))
    check('no script errors', not errs, errs[:3])
    pg.evaluate("""async () => { const fd = new FormData(); fd.append('action', 'cart_remove'); fd.append('product_id', '%s'); fd.append('csrf_token', document.querySelector('meta[name=csrf-token]').content); await fetch('/api/marketplace.php', { method: 'POST', body: fd, credentials: 'same-origin' }); }""" % pid)
    b.close()
print('\n%s' % ('all passed' if not fails else '%d failed: %s' % (len(fails), ', '.join(fails))))
sys.exit(1 if fails else 0)
