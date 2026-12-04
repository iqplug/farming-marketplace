#!/usr/bin/env python3
"""Admin security checks against a LOCAL install. Needs accounts from `php tests/setup_local.php`.
Usage: python3 tests/admin_e2e.py http://127.0.0.1:8110"""
import sys, re, os, json, subprocess, urllib.request, urllib.parse, http.cookiejar
BASE = (sys.argv[1] if len(sys.argv) > 1 else 'http://127.0.0.1:8110').rstrip('/')
PW = os.environ.get('TEST_PASSWORD', 'LocalTestPass123!')
HERE = os.path.dirname(os.path.abspath(__file__))
fails = []
def check(name, ok, detail=''):
    print(('PASS ' if ok else 'FAIL ') + name + ('' if ok else '  ' + str(detail)[:200])); ok or fails.append(name)
def sql(q):
    db = [l.split('=', 1)[1].strip() for l in open('/home/claude/.env') if l.startswith('DB_NAME=')][0]
    return subprocess.run(['mysql', '-N', db, '-e', q], capture_output=True, text=True).stdout.strip()
class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *a, **k): return None
class C:
    def __init__(s):
        s.jar = http.cookiejar.CookieJar(); s.op = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(s.jar), NoRedirect())
    def go(s, path, data=None, method=None):
        body = urllib.parse.urlencode(data).encode() if data is not None else None
        r = urllib.request.Request(BASE + path, body, method=method)
        try: resp = s.op.open(r, timeout=20); return resp.status, resp.read().decode('utf8', 'replace'), resp.headers.get('Location', '')
        except urllib.error.HTTPError as e: return e.code, e.read().decode('utf8', 'replace'), e.headers.get('Location', '')
    def token(s, path='/admin/login.php'):
        _, b, _ = s.go(path); m = re.search(r'name="csrf_token" value="([^"]+)"', b); return m.group(1) if m else ''
    def admin_login(s, email):
        t = s.token(); return s.go('/admin/login.php', {'csrf_token': t, 'email': email, 'password': PW})
    def code2fa(s):
        """Completes two-step sign-in: enrols on first use (code computed from the shown secret), else uses the app code."""
        c, b, loc = s.go('/admin/2fa.php')
        if c != 200 or 'name="code"' not in b: return False
        t = re.search(r'name="csrf_token" value="([^"]+)"', b).group(1)
        m = re.search(r'<code id="secret">([A-Z2-7]+)</code>', b)
        if m: code = totp(m.group(1))
        else:
            email = re.search(r'data-email="([^"]+)"', b).group(1)
            code = subprocess.run(['php', os.path.join(HERE, 'totp_code.php'), email], capture_output=True, text=True).stdout.strip()
        c2, b2, _ = s.go('/admin/2fa.php', {'csrf_token': t, 'code': code})
        return c2 in (200, 302)
def totp(secret, t=None):
    import base64, hmac, hashlib, struct, time
    key = base64.b32decode(secret + '=' * (-len(secret) % 8)); ctr = int((t or time.time()) // 30)
    h = hmac.new(key, struct.pack('>Q', ctr), hashlib.sha1).digest(); o = h[19] & 15
    return '%06d' % ((struct.unpack('>I', h[o:o + 4])[0] & 0x7fffffff) % 1000000)

subprocess.run(['php', os.path.join(HERE, 'setup_local.php')], capture_output=True)
subprocess.run(['php', os.path.join(HERE, 'clear_rate_limits.php')], capture_output=True)

# uniform failure copy for a non-admin with the right password, and for a wrong password
msg = 'Email or password is wrong, or this account is not an admin.'
_, b, _ = C().admin_login('t-buyer@test.local'); check('buyer gets uniform admin-login message', msg in b)
c = C(); t = c.token(); _, b, _ = c.go('/admin/login.php', {'csrf_token': t, 'email': 't-admin@test.local', 'password': 'wrong-pass-1'})
check('wrong password gets uniform message', msg in b)

# two-step sign-in is required before any admin page
sql("DELETE FROM user_2fa WHERE user_id IN (SELECT id FROM users WHERE email LIKE 't-%@test.local')")
p = C(); p.admin_login('t-admin@test.local')
c0, _, loc0 = p.go('/admin/'); check('admin without two-step sign-in is sent to set it up', c0 in (301, 302) and '2fa' in loc0, (c0, loc0))
c0, _, loc0 = p.go('/admin/world.php'); check('every admin page needs the code', c0 in (301, 302) and '2fa' in loc0, (c0, loc0))
_, b0, _ = p.go('/admin/2fa.php'); check('set-up page shows the secret and a QR', '<code id="secret">' in b0 and 'otpauth://totp/IQP%20Farms' in b0)
p.code2fa(); c0, _, _ = p.go('/admin/'); check('after the code the dashboard opens', c0 == 200, c0)
q = C(); q.admin_login('t-admin@test.local'); c0, _, loc0 = q.go('/admin/')
check('next sign-in asks for the code', c0 in (301, 302) and '2fa' in loc0, (c0, loc0))
q.code2fa(); c0, _, _ = q.go('/admin/'); check('app code from the phone works', c0 == 200, c0)

# suspended admin is signed out on the next click
adm, sup = C(), C()
adm.admin_login('t-admin@test.local'); adm.code2fa()
c1, _, _ = adm.go('/admin/'); check('admin reaches dashboard', c1 == 200, c1)
sql("UPDATE users SET status='suspended' WHERE email='t-admin@test.local'")
c2, _, loc = adm.go('/admin/'); check('suspended admin is sent to login', c2 in (301, 302) and 'login' in loc, (c2, loc))
sql("UPDATE users SET status='active' WHERE email='t-admin@test.local'")

# admin cannot promote to admin; superadmin can't be suspended by admin
adm = C(); adm.admin_login('t-admin@test.local'); adm.code2fa()
buyer_id = sql("SELECT id FROM users WHERE email='t-buyer@test.local'"); super_id = sql("SELECT id FROM users WHERE email='t-super@test.local'")
t = adm.token('/admin/?section=users')
adm.go('/admin/?section=users', {'csrf_token': t, 'act': 'user_role', 'uid': buyer_id, 'role': 'admin'})
check('admin cannot promote a buyer to admin', sql("SELECT role FROM users WHERE id=%s" % buyer_id) == 'buyer')
adm.go('/admin/?section=users', {'csrf_token': t, 'act': 'user_status', 'uid': super_id, 'status': 'suspended'})
check('admin cannot suspend the superadmin', sql("SELECT status FROM users WHERE id=%s" % super_id) == 'active')

# sign-out is POST + token only
c3, _, _ = adm.go('/admin/logout.php'); c4, _, _ = adm.go('/admin/')
check('GET logout does not sign out', c3 == 405 and c4 == 200, (c3, c4))
t = adm.token('/admin/'); adm.go('/admin/logout.php', {'csrf_token': t}); c5, _, loc = adm.go('/admin/')
check('POST logout signs out', c5 in (301, 302) and 'login' in loc, (c5, loc))

# superadmin can open CRM
sup.admin_login('t-super@test.local'); sup.code2fa()
_, b, _ = sup.go('/admin/crm.php'); check('superadmin opens CRM', 'Access Restricted' not in b and 'CRM' in b)

# status rules on money (superadmin, signed in with two-step code)
sup2 = C(); sup2.admin_login('t-super@test.local'); sup2.code2fa()
seller_id = sql("SELECT id FROM users WHERE email='t-sellera@test.local'")
import random; ref = 'T-SM-%d' % random.randint(10**6, 10**7)
sql("INSERT INTO orders (order_ref,buyer_id,subtotal,total,status,payment_status) VALUES ('%s',%s,1000,1000,'delivered','paid')" % (ref, buyer_id))
oid = sql("SELECT id FROM orders WHERE order_ref='%s'" % ref)
t = sup2.token('/admin/?section=orders')
sup2.go('/admin/?section=orders', {'csrf_token': t, 'act': 'order_status', 'oid': oid, 'status': 'pending'})
_, page, _ = sup2.go('/admin/?section=orders')
check('delivered order cannot go back to pending', sql("SELECT status FROM orders WHERE id=%s" % oid) == 'delivered' and 'Cannot change order from delivered to pending' in page)
sql("INSERT INTO seller_payouts (seller_id,amount,status) VALUES (%s,500,'paid')" % seller_id)
pid = sql("SELECT MAX(id) FROM seller_payouts WHERE seller_id=%s" % seller_id)
sup2.go('/admin/?section=payouts', {'csrf_token': t, 'act': 'payout_status', 'pid': pid, 'status': 'requested'})
check('paid payout cannot be re-requested', sql("SELECT status FROM seller_payouts WHERE id=%s" % pid) == 'paid')
sql("INSERT INTO seller_payouts (seller_id,amount,status) VALUES (%s,700,'requested')" % seller_id)
pid2 = sql("SELECT MAX(id) FROM seller_payouts WHERE seller_id=%s" % seller_id)
sup2.go('/admin/?section=payouts', {'csrf_token': t, 'act': 'payout_status', 'pid': pid2, 'status': 'processing', 'reference': 'BANK-1'})
check('payout change is audited', sql("SELECT COUNT(*) FROM audit_trail WHERE action='payout.update' AND entity_id=%s" % pid2) == '1')

ALL_SECTIONS = ['dashboard', 'products', 'orders', 'users', 'categories', 'market', 'newsletter', 'alerts', 'rfqs', 'offers', 'disputes',
                'escrow', 'verifications', 'payouts', 'enquiries', 'inventory', 'crm', 'finance', 'kpi', 'ai', 'settings', 'reports', 'analytics', 'logs', 'blog']
for sec in ALL_SECTIONS:
    c, b, _ = sup2.go('/admin/?section=' + sec)
    check('section %s renders cleanly' % sec, c == 200 and not re.search(r'(Warning|Fatal error|Notice|Deprecated|Uncaught|Parse error)', b) and '</html>' in b, c)
    if os.environ.get('ADMIN_DUMP'):
        open(os.path.join(os.environ['ADMIN_DUMP'], sec + '.html'), 'w').write(b)

# Admin -> Blog: draft is hidden, published shows at /blog/<slug>, delete removes it
slug = 't-post-%d' % random.randint(10**5, 10**6)
t = sup2.token('/admin/?section=blog&new=1')
sup2.go('/admin/?section=blog', {'csrf_token': t, 'act': 'blog_save', 'blog_id': '0', 'title': 'Test post ' + slug, 'slug': slug, 'excerpt': 'x', 'body': 'A test paragraph that is long enough to save.', 'category': 'Guides', 'status': 'draft'})
bid = sql("SELECT id FROM blog_posts WHERE slug='%s'" % slug)
check('blog draft saved', bool(bid))
c, _, _ = C().go('/blog/' + slug); check('draft post not public', c == 404, c)
sup2.go('/admin/?section=blog', {'csrf_token': t, 'act': 'blog_save', 'blog_id': bid, 'title': 'Test post ' + slug, 'slug': slug, 'excerpt': 'x', 'body': 'A test paragraph that is long enough to save.', 'category': 'Guides', 'status': 'published'})
c, b, _ = C().go('/blog/' + slug); check('published post is public', c == 200 and ('Test post ' + slug) in b, c)
sup2.go('/admin/?section=blog', {'csrf_token': t, 'act': 'blog_delete', 'blog_id': bid})
check('blog post deleted', sql("SELECT COUNT(*) FROM blog_posts WHERE slug='%s'" % slug) == '0')
c, _, _ = C().go('/blog/' + slug); check('deleted post gone', c == 404, c)

# shop sign-out is POST + token only (a link cannot sign you out)
sh = C(); _, bb, _ = sh.go('/api/world.php?action=bootstrap'); tok = json.loads(bb or '{}').get('csrf_token', '')
sh.go('/api/auth.php', {'action': 'login', 'email': 't-buyer@test.local', 'password': PW, 'csrf_token': tok})
sh.go('/api/auth.php?action=logout'); _, me, _ = sh.go('/api/auth.php?action=me')
check('GET shop logout does not sign out', 't-buyer@test.local' in me, me[:120])

subprocess.run(['php', os.path.join(HERE, 'clear_rate_limits.php')], capture_output=True)
print('\n%d failed' % len(fails) if fails else '\nall passed'); sys.exit(1 if fails else 0)
