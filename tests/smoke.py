#!/usr/bin/env python3
"""Smoke test for a running IQP Farms instance. No dependencies.
Usage: python3 tests/smoke.py http://127.0.0.1:8000
Needs the database installed (php scripts/install_db.php --seed).
Optional: SMOKE_EMAIL / SMOKE_PASSWORD for the logged-in checks."""
import sys, json, re, urllib.request, urllib.parse, http.cookiejar

BASE = (sys.argv[1] if len(sys.argv) > 1 else 'http://127.0.0.1:8000').rstrip('/')
fails = []

def opener():
    return urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))

def req(op, path, data=None):
    body = urllib.parse.urlencode(data).encode() if data is not None else None
    try:
        r = op.open(BASE + path, body, timeout=20); return r.status, r.read(), r.headers
    except urllib.error.HTTPError as e:
        return e.code, e.read(), e.headers

def check(name, ok, detail=''):
    print(('PASS ' if ok else 'FAIL ') + name + (' ' + str(detail) if not ok else ''))
    if not ok: fails.append(name)

g = opener()
for p in ['/', '/index.html', '/world/', '/robots.txt', '/sitemap.xml', '/errors/404.php']:
    s, _, _ = req(g, p); check('page ' + p, s in (200, 404) if 'errors' in p else s == 200, s)
for p in ['/app/bootstrap.php', '/config/env.php', '/database/schema.sql', '/logs/', '/scripts/install_db.php', '/.env']:
    s, _, _ = req(g, p); check('blocked ' + p, s in (403, 404), s)
s, b, _ = req(g, '/api/marketplace.php?action=products&listing=company')
j = json.loads(b or b'{}'); check('catalog api', s == 200 and j.get('success'), s)
s, _, h = req(g, '/api/ai.php'); check('wrong method -> 405', s == 405 and 'POST' in (h.get('Allow') or ''), s)
s, _, _ = req(g, '/api/claude.php', {'x': '1'}); check('open AI relay removed', s == 404, s)
ga = opener(); _, bb, _ = req(ga, '/api/world.php?action=bootstrap'); tok = (json.loads(bb or b'{}') or {}).get('csrf_token', '')
s, _, _ = req(ga, '/api/ai.php?action=chat', {'action': 'chat', 'prompt': 'hello', 'csrf_token': tok}); check('AI chat needs sign-in', s == 401, s)
# Sign-in limits hold even when the client drops cookies (fresh session on every try)
lock_email = 'nobody%d@test.local' % __import__('random').randint(10**6, 10**7)
last = b''
for i in range(6):
    o = opener(); _, bb, _ = req(o, '/api/world.php?action=bootstrap'); t = (json.loads(bb or b'{}') or {}).get('csrf_token', '')
    _, last, _ = req(o, '/api/auth.php', {'action': 'login', 'email': lock_email, 'password': 'wrong-password', 'csrf_token': t})
check('login locks after 5 failures without cookies', b'Too many attempts' in last, last[:120])
s, b, _ = req(g, '/api/market.php?action=latest'); check('market latest', s == 200 and json.loads(b).get('success'), s)
s, b, _ = req(g, '/api/world.php?action=cities'); check('world cities', s == 200, s)
s, b, _ = req(g, '/api/world.php?action=search&q=tomato'); check('world search', s == 200 and json.loads(b).get('success'), s)
s, _, _ = req(g, '/api/world.php?action=my_shop'); check('world my_shop needs login', s == 401, s)
s, _, _ = req(g, '/api/world.php?action=admin_pending'); check('world admin_pending blocked for guests', s in (401, 403), s)
s, _, _ = req(g, '/api/world.php', {'action': 'board_book'}); check('world board_book guest blocked', s in (401, 403), s)
s, _, _ = req(g, '/admin/world.php'); check('admin world page not public', s in (200, 302, 401, 403) and b'Farm World moderation' not in (req(g, '/admin/world.php')[1] or b''), s)
s, _, _ = req(g, '/api/orders.php'); check('orders needs login', s == 401, s)

# authenticated flow: set SMOKE_EMAIL and SMOKE_PASSWORD to an existing buyer account (the seed does not create one)
import os
email, pw = os.environ.get('SMOKE_EMAIL'), os.environ.get('SMOKE_PASSWORD')
if email and pw:
    b_ = opener()
    s, body, _ = req(b_, '/api/auth.php?action=me'); tok = json.loads(body).get('csrf_token', '')
    s, body, _ = req(b_, '/api/auth.php', {'action': 'login', 'email': email, 'password': pw, 'csrf_token': tok})
    check('buyer login', s == 200, s)
    s, body, _ = req(b_, '/api/auth.php?action=me'); tok = json.loads(body).get('csrf_token', '')
    s, _, _ = req(b_, '/api/notifications.php', {'action': 'mark_read'}); check('CSRF enforced (no token -> 403)', s == 403, s)
    s, _, _ = req(b_, '/api/notifications.php', {'action': 'mark_read', 'csrf_token': tok}); check('CSRF accepted with token', s != 403, s)
    s, body, _ = req(b_, '/api/marketplace.php', {'action': 'cart', 'csrf_token': tok}); check('cart api', s == 200, s)
else:
    print('SKIP authenticated checks (set SMOKE_EMAIL / SMOKE_PASSWORD)')

import os, subprocess
if ('127.0.0.1' in BASE or 'localhost' in BASE) and os.path.exists(os.path.join(os.path.dirname(__file__), 'clear_rate_limits.php')):
    subprocess.run(['php', os.path.join(os.path.dirname(__file__), 'clear_rate_limits.php')], capture_output=True)  # local runs only
print('\n%d failed' % len(fails) if fails else '\nall passed'); sys.exit(1 if fails else 0)
