#!/usr/bin/env python3
"""Trade Desk end to end (Stage 3, S3-8), against a LOCAL install with PAYMENTS_FAKE_GATEWAY=1.
Request → quote → accept → pay (simulated) → dispatched → confirm → escrow released; and request → … → dispatched →
report a problem → escrow disputed, auto-release skips it. Accounts from tests/setup_local.php.
Usage: python3 tests/trade_e2e.py http://127.0.0.1:8110"""
import sys, os, json, random, subprocess, urllib.request, urllib.parse, http.cookiejar
B = (sys.argv[1] if len(sys.argv) > 1 else 'http://127.0.0.1:8110').rstrip('/')
PW = os.environ.get('TEST_PASSWORD', 'LocalTestPass123!'); HERE = os.path.dirname(os.path.abspath(__file__))
fails = []
def check(name, ok, detail=''):
    print(('PASS ' if ok else 'FAIL ') + name + ('' if ok else '  ' + str(detail)[:300])); ok or fails.append(name)
def sql(q):
    db = [l.split('=', 1)[1].strip() for l in open('/home/claude/.env') if l.startswith('DB_NAME=')][0]
    return subprocess.run(['mysql', '-N', db, '-e', q], capture_output=True, text=True).stdout.strip()
class C:
    def __init__(s):
        s.op = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar())); s.csrf = ''
    def req(s, path, data=None):
        body = urllib.parse.urlencode(dict(data, csrf_token=s.csrf)).encode() if data is not None else None
        try: r = s.op.open(urllib.request.Request(B + path, body), timeout=30); code, txt, url = r.status, r.read().decode(), r.geturl()
        except urllib.error.HTTPError as e: code, txt, url = e.code, e.read().decode(), ''
        try: j = json.loads(txt)
        except Exception: j = {}
        if isinstance(j, dict) and j.get('csrf_token'): s.csrf = j['csrf_token']
        return code, j, url
    def login(s, email):
        s.req('/api/world.php?action=bootstrap'); s.req('/api/auth.php', {'action': 'login', 'email': email, 'password': PW}); s.req('/api/world.php?action=bootstrap')
subprocess.run(['php', os.path.join(HERE, 'setup_local.php')], capture_output=True)
subprocess.run(['php', os.path.join(HERE, 'clear_rate_limits.php')], capture_output=True)
buyer, seller = C(), C(); buyer.login('t-buyer@test.local'); seller.login('t-sellera@test.local')
_, cities, _ = C().req('/api/world.php?action=cities'); city = next(c for c in cities['cities'] if c['slug'] == 'ibadan')

def flow(tag):
    title = 'Test %s cassava chips %d' % (tag, random.randint(1000, 9999))
    c, j, _ = buyer.req('/api/trade.php', {'action': 'post', 'city_id': city['id'], 'title': title, 'qty': '12', 'unit': 'MT', 'state': 'Oyo', 'days': '7', 'target': '400000'})
    check('%s: request posted in the world' % tag, c == 200 and j.get('id'), j); rid = j.get('id')
    _, board, _ = C().req('/api/trade.php?action=board&city_id=%s' % city['id'])
    check('%s: request on this town\'s board' % tag, any(r['id'] == rid for r in board.get('local', [])), [r['title'] for r in board.get('local', [])][:3])
    _, m, _ = seller.req('/api/trade.php?action=matching')
    check('%s: seller sees it among matching requests' % tag, any(r['id'] == rid for r in m.get('requests', [])))
    c, q, _ = seller.req('/api/rfq.php', {'action': 'quote', 'rfq_id': rid, 'unit_price': '395000', 'qty_offer': '12', 'lead_time_days': '5', 'message': 'Sun-dried, bagged.'})
    check('%s: seller quotes' % tag, q.get('success'), q)
    _, mine, _ = buyer.req('/api/rfq.php?action=my_rfqs')
    r = next((x for x in mine.get('rfqs', []) if x['id'] == rid), None)
    check('%s: buyer compares quotes (with seller id to message)' % tag, r and r['quotes'] and r['quotes'][0].get('seller_id'), r)
    seller2 = C(); seller2.login('t-sellerb@test.local')
    seller2.req('/api/rfq.php', {'action': 'quote', 'rfq_id': rid, 'unit_price': '398000', 'qty_offer': '12', 'lead_time_days': '6', 'message': 'Second quote.'})
    _, mine, _ = buyer.req('/api/rfq.php?action=my_rfqs')
    r = next((x for x in mine.get('rfqs', []) if x['id'] == rid), None)
    qa = next(q for q in r['quotes'] if q['seller'] != 'Test Seller B' and abs(float(q['price']) - 395000) < 1)
    qb = next((q for q in r['quotes'] if q['id'] != qa['id']), None)
    _, acc, _ = buyer.req('/api/rfq.php', {'action': 'accept', 'quote_id': qa['id']})
    if qb:
        _, again, _ = buyer.req('/api/rfq.php', {'action': 'accept', 'quote_id': qb['id']})
        check('%s: a request can be accepted only once' % tag, not again.get('success'), again)
    _, again2, _ = buyer.req('/api/rfq.php', {'action': 'accept', 'quote_id': qa['id']})
    check('%s: the same quote cannot make a second order' % tag, not again2.get('success'), again2)
    ref = acc.get('ref'); check('%s: accepting creates an order at the quoted price' % tag, ref and sql("SELECT total FROM orders WHERE order_ref='%s'" % ref) == '4740000.00', (acc, ref))
    c, d0, _ = seller.req('/api/trade.php', {'action': 'dispatch', 'ref': ref, 'waybill': 'GIG-1'})
    check('%s: cannot dispatch before payment' % tag, c == 422, d0)
    _, ps, _ = buyer.req('/api/pay.php', {'action': 'start', 'purpose': 'order', 'order_ref': ref, 'gateway': 'paystack', 'return_to': '/orders/' + ref})
    buyer.req('/api/pay.php?action=fake_pay&ref=' + ps.get('reference', ''))
    oid = sql("SELECT id FROM orders WHERE order_ref='%s'" % ref)
    check('%s: paid into escrow (one escrow for the seller)' % tag, sql("SELECT status FROM escrow_wallets WHERE order_id=%s" % oid) == 'holding', sql("SELECT payment_status FROM orders WHERE id=%s" % oid))
    c, d, _ = seller.req('/api/trade.php', {'action': 'dispatch', 'ref': ref, 'waybill': 'GIG-123456'})
    check('%s: seller marks it dispatched with a waybill' % tag, d.get('success'), d)
    _, st, _ = buyer.req('/api/trade.php?action=stages&ref=' + ref)
    o = st.get('order', {}); check('%s: buyer sees escrow stages and the waybill' % tag, o.get('status') == 'shipped' and o.get('dispatch', {}).get('waybill') == 'GIG-123456' and o['escrow'][0]['auto_release'], o)
    c, other, _ = C().req('/api/trade.php?action=stages&ref=' + ref)
    check('%s: strangers cannot see the order' % tag, c in (401, 404), c)
    return ref, oid

ref, oid = flow('happy')
_, cd, _ = buyer.req('/api/orders.php', {'action': 'confirm_delivery', 'ref': ref})
check('happy: buyer confirms delivery', cd.get('success'), cd)
check('happy: escrow released to the seller', sql("SELECT status FROM escrow_wallets WHERE order_id=%s" % oid) == 'released')

ref2, oid2 = flow('problem')
c, rp, _ = buyer.req('/api/trade.php', {'action': 'report', 'ref': ref2, 'reason': 'Half the bags were wet and mouldy.'})
check('problem: buyer reports a problem', rp.get('success') and rp.get('dispute'), rp)
check('problem: escrow is held (disputed)', sql("SELECT status FROM escrow_wallets WHERE order_id=%s" % oid2) == 'disputed')
check('problem: a dispute is open for staff', sql("SELECT status FROM disputes WHERE order_id=%s" % oid2) == 'open')
sql("UPDATE escrow_milestones m JOIN escrow_wallets w ON w.id=m.escrow_wallet_id SET m.auto_release_at = NOW() - INTERVAL 1 DAY WHERE w.order_id=%s" % oid2)
subprocess.run(['php', '-r', 'require "config/helpers.php"; echo \\IqpBox\\Services\\OrderLifecycleService::autoReleaseDue();'], cwd=os.path.dirname(HERE), capture_output=True)
check('problem: auto-release skips the disputed escrow', sql("SELECT status FROM escrow_wallets WHERE order_id=%s" % oid2) == 'disputed')
c, again, _ = buyer.req('/api/trade.php', {'action': 'report', 'ref': ref2, 'reason': 'Reporting the same problem twice.'})
check('problem: cannot report twice once the escrow is held', c == 422, again)
c, sx, _ = seller.req('/api/trade.php', {'action': 'report', 'ref': ref2, 'reason': 'Seller trying to open a dispute.'})
check('problem: only the buyer can report', c == 422, sx)
print('\n%s' % ('all passed' if not fails else '%d failed: %s' % (len(fails), ', '.join(fails))))
sys.exit(1 if fails else 0)
