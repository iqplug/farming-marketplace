#!/usr/bin/env python3
"""End-to-end payment + paid-ads test against a LOCAL install with the simulated gateway.
Never run against production. Needs in .env: APP_ENV=local, PAYMENTS_FAKE_GATEWAY=1, PAYSTACK_SECRET_KEY, FLW_SECRET_HASH
(any test values), plus accounts given by env vars: SELLER_EMAIL/SELLER_PASSWORD (seller with a stall), BUYER_EMAIL/BUYER_PASSWORD,
ADMIN_EMAIL/ADMIN_PASSWORD, and the same PAYSTACK_SECRET_KEY / FLW_SECRET_HASH values so the test can sign webhooks.
Usage: python3 tests/payments_e2e.py http://127.0.0.1:8000"""
import sys, os, json, hmac, hashlib, random, urllib.request, urllib.parse, http.cookiejar
BASE = (sys.argv[1] if len(sys.argv) > 1 else 'http://127.0.0.1:8000').rstrip('/')
fails = []
def check(name, ok, detail=''):
    print(('PASS ' if ok else 'FAIL ') + name + ('' if ok else '  ' + str(detail)[:300])); (None if ok else fails.append(name))
class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *a, **k): return None
class Client:
    def __init__(s, follow=True):
        s.jar = http.cookiejar.CookieJar(); hs = [urllib.request.HTTPCookieProcessor(s.jar)] + ([] if follow else [NoRedirect()])
        s.op = urllib.request.build_opener(*hs); s.csrf = ''
    def req(s, path, data=None, headers=None, raw=None):
        body = raw if raw is not None else (urllib.parse.urlencode(dict(data, csrf_token=s.csrf)).encode() if data is not None else None)
        r = urllib.request.Request(BASE + path, body, headers or {})
        try: resp = s.op.open(r, timeout=30); code, b, url = resp.status, resp.read(), resp.geturl()
        except urllib.error.HTTPError as e: code, b, url = e.code, e.read(), e.headers.get('Location', '')
        try: j = json.loads(b or b'{}')
        except Exception: j = {}
        if isinstance(j, dict) and j.get('csrf_token'): s.csrf = j['csrf_token']
        return code, j, url
    def login(s, email, pw):
        s.req('/api/world.php?action=bootstrap'); c, j, _ = s.req('/api/auth.php', {'action': 'login', 'email': email, 'password': pw}); s.req('/api/world.php?action=bootstrap'); return c
def env(k): v = os.environ.get(k); (v or print('missing env ' + k)); return v or ''

import subprocess, base64, struct, time, re as _re
HERE = os.path.dirname(os.path.abspath(__file__))
def totp(secret):
    key = base64.b32decode(secret + '=' * (-len(secret) % 8)); h = hmac.new(key, struct.pack('>Q', int(time.time() // 30)), hashlib.sha1).digest(); o = h[19] & 15
    return '%06d' % ((struct.unpack('>I', h[o:o + 4])[0] & 0x7fffffff) % 1000000)
def finish_2fa(cl, email):
    # stage 1: admins finish two-step sign-in before admin actions work
    c, _, _ = cl.req('/admin/2fa.php')
    r = urllib.request.Request(BASE + '/admin/2fa.php')
    try: page = cl.op.open(r, timeout=30).read().decode('utf8', 'replace')
    except urllib.error.HTTPError as e: page = e.read().decode('utf8', 'replace')
    if 'name="code"' not in page: return
    m = _re.search(r'<code id="secret">([A-Z2-7]+)</code>', page)
    code = totp(m.group(1)) if m else subprocess.run(['php', os.path.join(HERE, 'totp_code.php'), email], capture_output=True, text=True).stdout.strip()
    tok = _re.search(r'name="csrf_token" value="([^"]+)"', page).group(1)
    cl.op.open(urllib.request.Request(BASE + '/admin/2fa.php', urllib.parse.urlencode({'csrf_token': tok, 'code': code}).encode()), timeout=30)

seller, buyer, admin = Client(), Client(), Client()
check('seller login', seller.login(env('SELLER_EMAIL'), env('SELLER_PASSWORD')) == 200)
check('buyer login', buyer.login(env('BUYER_EMAIL'), env('BUYER_PASSWORD')) == 200)
check('admin login', admin.login(env('ADMIN_EMAIL'), env('ADMIN_PASSWORD')) == 200); finish_2fa(admin, env('ADMIN_EMAIL')); admin.req('/api/world.php?action=bootstrap')
c, shop, _ = seller.req('/api/world.php?action=my_shop'); st = shop['stalls'][0]; mid = st['market_id']
for b in shop.get('boards', []): seller.req('/api/world.php', {'action': 'board_cancel', 'id': b['id']})
for pr in shop.get('promos', []):
    if pr['status'] == 'pending_payment': seller.req('/api/world.php', {'action': 'promo_cancel', 'id': pr['id']})
RID = random.randint(10**8, 10**9)
for pr in shop.get('promos', []):
    if pr['status'] == 'live': admin.req('/api/world.php', {'action': 'admin_promo_end', 'id': pr['id']})
c, shop, _ = seller.req('/api/world.php?action=my_shop')
w0 = seller.req('/api/world.php?action=wallet')[1]['balance']

# 1) billboard: book -> hold -> pay with Paystack (simulated) -> review -> admin rejects -> refund to wallet
c, bk, _ = seller.req('/api/world.php', {'action': 'board_book', 'market_id': mid, 'slot': 1, 'headline': 'Fresh pepper daily', 'days': 2})
check('billboard booking needs payment', c == 200 and bk.get('needs_payment') and bk['quote']['total'] > 0, bk)
price = bk.get('quote', {}).get('total', 0)
c, city, _ = seller.req('/api/world.php?action=city&slug=ibadan')
check('unpaid billboard is not shown in the world', not any(b['id'] == bk.get('id') for m in city['city']['markets'] for b in m['boards']))
c, st1, _ = seller.req('/api/pay.php', {'action': 'start', 'purpose': 'ad_board', 'target_id': bk.get('id'), 'gateway': 'paystack', 'return_to': '/world/#ibadan'})
check('pay start returns gateway redirect', c == 200 and st1.get('redirect'), st1)
ref = st1.get('reference', '')
c, _, final = seller.req(st1['redirect'][len(BASE):] if st1.get('redirect', '').startswith(BASE) else '/api/pay.php?action=fake_pay&ref=' + ref)
check('return page lands back in the world as paid', 'pay=paid' in final and 'pref=' in final, final)
c, s1, _ = seller.req('/api/pay.php?action=status&ref=' + ref)
check('intent is paid', s1.get('payment', {}).get('status') == 'paid', s1)
c, shop2, _ = seller.req('/api/world.php?action=my_shop'); b2 = next((b for b in shop2['boards'] if b['id'] == bk.get('id')), {})
check('paid billboard waits for review', b2.get('status') == 'review' and b2.get('pay_status') == 'paid', b2)

# 2) signed Paystack webhook for the same payment: accepted once, duplicate ignored, tampered rejected
key = env('PAYSTACK_SECRET_KEY').encode()
body = json.dumps({'event': 'charge.success', 'data': {'id': RID, 'reference': ref, 'status': 'success', 'amount': int(price * 100), 'currency': 'NGN'}}).encode()
sig = hmac.new(key, body, hashlib.sha512).hexdigest(); anon = Client()
c, j, _ = anon.req('/api/webhooks/paystack.php', raw=body, headers={'x-paystack-signature': sig, 'Content-Type': 'application/json'})
check('webhook accepted (already paid)', c == 200 and j.get('result') == 'paid', (c, j))
c, j, _ = anon.req('/api/webhooks/paystack.php', raw=body, headers={'x-paystack-signature': sig, 'Content-Type': 'application/json'})
check('duplicate webhook ignored', c == 200 and j.get('result') == 'duplicate', (c, j))
c, j, _ = anon.req('/api/webhooks/paystack.php', raw=body.replace(str(RID).encode(), str(RID + 1).encode()), headers={'x-paystack-signature': sig, 'Content-Type': 'application/json'})
check('tampered webhook rejected', c == 401, (c, j))

c, rj, _ = admin.req('/api/world.php', {'action': 'admin_ad_review', 'id': bk.get('id'), 'decision': 'reject', 'reason': 'test'})
check('admin reject refunds', c == 200 and 'refunded' in rj.get('message', ''), rj)
w1 = seller.req('/api/world.php?action=wallet')[1]['balance']
check('wallet credited exactly once', abs((w1 - w0) - price) < 0.01, (w0, w1, price))

# 3) featured stall paid from the wallet -> live at once
live_feat = any(pr['kind'] == 'featured' and pr['status'] == 'live' and pr['stall_id'] == st['id'] for pr in shop.get('promos', []))
c, pb, _ = seller.req('/api/world.php', {'action': 'promo_book', 'kind': 'featured' if not live_feat else 'sponsored', 'stall_id': st['id'], 'product_id': (shop.get('products') or [{}])[0].get('id', 0), 'days': 1})
check('featured booking needs payment', c == 200 and pb.get('needs_payment'), pb)
c, pw, _ = seller.req('/api/pay.php', {'action': 'start', 'purpose': 'ad_promo', 'target_id': pb.get('id'), 'gateway': 'wallet'})
check('featured paid from wallet', c == 200 and pw.get('paid'), pw)
c, city, _ = seller.req('/api/world.php?action=city&slug=ibadan')
check('featured stall flagged in the world', live_feat or any(s['id'] == st['id'] and s.get('featured') for m in city['city']['markets'] for s in m['stalls']))
w2 = seller.req('/api/world.php?action=wallet')[1]['balance']
check('wallet debited for featured', abs((w1 - w2) - pb.get('quote', {}).get('total', -1)) < 0.01, (w1, w2))

# 4) wallet top-up via Flutterwave: webhook before payment = pending; after = paid once; reconcile is harmless
c, tp, _ = buyer.req('/api/pay.php', {'action': 'start', 'purpose': 'wallet_topup', 'gateway': 'flutterwave', 'amount': 500, 'return_to': '/world/'})
tref = tp.get('reference', ''); hb = buyer.req('/api/world.php?action=wallet')[1]['balance']
fbody = json.dumps({'event': 'charge.completed', 'data': {'id': RID + 5, 'tx_ref': tref, 'status': 'successful', 'amount': 500, 'currency': 'NGN'}}).encode()
c, j, _ = anon.req('/api/webhooks/flutterwave.php', raw=fbody, headers={'verif-hash': env('FLW_SECRET_HASH'), 'Content-Type': 'application/json'})
check('flutterwave webhook before gateway success stays pending', c == 200 and j.get('result') == 'pending', j)
nr = Client(follow=False); nr.req('/api/pay.php?action=fake_pay&ref=' + tref)            # simulate the payment completing at the gateway, user never returns
c, j, _ = anon.req('/api/webhooks/flutterwave.php', raw=fbody.replace(str(RID + 5).encode(), str(RID + 6).encode()), headers={'verif-hash': env('FLW_SECRET_HASH'), 'Content-Type': 'application/json'})
check('flutterwave webhook after success settles', c == 200 and j.get('result') == 'paid', j)
c, j, _ = anon.req('/api/webhooks/flutterwave.php', raw=fbody.replace(str(RID + 5).encode(), str(RID + 7).encode()), headers={'verif-hash': 'wrong', 'Content-Type': 'application/json'})
check('flutterwave bad hash rejected', c == 401)
ha = buyer.req('/api/world.php?action=wallet')[1]['balance']
check('top-up credited once', abs((ha - hb) - 500) < 0.01, (hb, ha))

# 5) order checkout + Paystack (simulated) -> order paid, escrow holding
c, prods, _ = buyer.req('/api/marketplace.php?action=products&listing=all')
p = next((x for x in prods.get('products', []) if float(x.get('price') or 0) > 0), None)
if p:
    buyer.req('/api/marketplace.php', {'action': 'cart_add', 'product_id': p['id'], 'qty': max(1, int(p.get('moq') or 1))})
    c, co, _ = buyer.req('/api/marketplace.php', {'action': 'checkout', 'gateway': 'paystack', 'name': 'Bisi Buyer', 'email': env('BUYER_EMAIL'), 'phone': '08000000000', 'address': '1 Test Road, Ibadan'})
    order = co.get('order', {}); check('checkout creates order', c == 200 and order.get('order_ref'), co)
    c, ps, _ = buyer.req('/api/pay.php', {'action': 'start', 'purpose': 'order', 'order_ref': order.get('order_ref', ''), 'gateway': 'paystack', 'return_to': '/?tab=order-detail'})
    c, _, final = buyer.req('/api/pay.php?action=fake_pay&ref=' + ps.get('reference', ''))
    check('order return marks paid', 'pay=paid' in final, final)
    c, od, _ = buyer.req('/api/marketplace.php?action=order&ref=' + order.get('order_ref', ''))
    check('order is paid', str(od.get('order', {}).get('payment_status', '')).lower() == 'paid', od.get('order', {}).get('payment_status'))
else: check('a priced product exists for the order test', False)

# 6) one order with items from two sellers: return page + webhook settle once, one escrow per seller
def sqlq(q):
    db = [l.split('=', 1)[1].strip() for l in open('/home/claude/.env') if l.startswith('DB_NAME=')][0]
    return subprocess.run(['mysql', '-N', db, '-e', q], capture_output=True, text=True).stdout.strip()
pa = sqlq("SELECT id FROM products WHERE slug='t-sellera-0'"); pb_ = sqlq("SELECT id FROM products WHERE slug='t-sellerb-0'")
if pa and pb_:
    buyer.req('/api/marketplace.php', {'action': 'cart_add', 'product_id': pa, 'qty': 2}); buyer.req('/api/marketplace.php', {'action': 'cart_add', 'product_id': pb_, 'qty': 1})
    c, co, _ = buyer.req('/api/marketplace.php', {'action': 'checkout', 'gateway': 'paystack', 'name': 'Bisi Buyer', 'email': env('BUYER_EMAIL'), 'phone': '08000000000', 'address': '1 Test Road, Ibadan'})
    o2 = co.get('order', {}); check('two-seller checkout creates one order', c == 200 and o2.get('order_ref'), co)
    c, ps2, _ = buyer.req('/api/pay.php', {'action': 'start', 'purpose': 'order', 'order_ref': o2.get('order_ref', ''), 'gateway': 'paystack', 'return_to': '/?tab=order-detail'})
    ref2 = ps2.get('reference', ''); buyer.req('/api/pay.php?action=fake_pay&ref=' + ref2)
    tot = sqlq("SELECT total FROM orders WHERE order_ref='%s'" % o2.get('order_ref', ''))
    b2 = json.dumps({'event': 'charge.success', 'data': {'id': RID + 9, 'reference': ref2, 'status': 'success', 'amount': int(float(tot or 0) * 100), 'currency': 'NGN'}}).encode()
    anon.req('/api/webhooks/paystack.php', raw=b2, headers={'x-paystack-signature': hmac.new(key, b2, hashlib.sha512).hexdigest(), 'Content-Type': 'application/json'})
    oid2 = sqlq("SELECT id FROM orders WHERE order_ref='%s'" % o2.get('order_ref', ''))
    rows = sqlq("SELECT seller_id, amount_total FROM escrow_wallets WHERE order_id=%s ORDER BY seller_id" % (oid2 or 0)).splitlines()
    check('one escrow per seller', len(rows) == 2, rows)
    check('escrow shares add up to the order total', abs(sum(float(r.split()[1]) for r in rows) - float(tot or 0)) < 0.005, (rows, tot))
    check('each seller holds at least their items', all(float(r.split()[1]) >= float(sqlq("SELECT SUM(subtotal) FROM order_items WHERE order_id=%s AND seller_id=%s" % (oid2, r.split()[0])) or 0) - 0.005 for r in rows), rows)
else: check('fixture products exist (php tests/setup_local.php)', False)
print('\n%d failed' % len(fails) if fails else '\nall passed'); sys.exit(1 if fails else 0)
