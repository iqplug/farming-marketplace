"""Access-control sweep: every API action x {guest, buyer, sellerA} x {GET, POST} x victim-id params.
Flags any response containing the victim's or seller B's private markers, and any change to victim-owned rows."""
import os as _os
ROOT = _os.path.dirname(_os.path.dirname(_os.path.dirname(_os.path.abspath(__file__))))
W = _os.environ.get('SWEEP_DIR', '/tmp/iqp-sweep'); _os.makedirs(W, exist_ok=True)

import json, re, subprocess, requests, itertools, sys, time
B = _os.environ.get('IQP_BASE', 'http://127.0.0.1:8110'); 
ids = json.load(open(W + '/ids.json')); inv = json.load(open(W + '/inventory.json'))
MARK = re.compile(r'MKRZQ|mkr-victim|800099911|800077722|0099887766|777123')
def sql(q): return subprocess.run(['mysql', '-N', '-e', q, subprocess.run(['php','-r','require "config/helpers.php"; echo DB_NAME;'],cwd=ROOT,capture_output=True,text=True).stdout], capture_output=True, text=True).stdout
DBN = subprocess.run(['php','-r','require "config/helpers.php"; echo DB_NAME;'],cwd=ROOT,capture_output=True,text=True).stdout.strip()
def q(s): return subprocess.run(['mysql','-N',DBN,'-e',s],capture_output=True,text=True).stdout
def snapshot():
    v, b, o = ids['victim'], ids['sellerB'], ids['victim_order_id']
    parts = [f"SELECT 'u',id,name,email,phone,address,role,status,password FROM users WHERE id IN ({v},{b})",
             f"SELECT 'o',id,status,payment_status,shipping_addr,buyer_id,total,notes,'','' FROM orders WHERE id={o}",
             f"SELECT 'e',id,status,amount_held,amount_released,'','','','','' FROM escrow_wallets WHERE order_id={o}",
             f"SELECT 'm',id,body,thread_id,sender_id,'','','','','' FROM msg_messages WHERE thread_id={ids['thread']}",
             f"SELECT 'pa',seller_id,account_number,bank_code,account_name,'','','','','' FROM seller_payout_accounts WHERE seller_id={b}",
             f"SELECT 'w',user_id,balance,'','','','','','','' FROM user_wallets WHERE user_id={v}",
             f"SELECT 'd',id,status,description,'','','','','','' FROM disputes WHERE order_id={o}",
             f"SELECT 'oi',id,qty,price,seller_id,'','','','','' FROM order_items WHERE order_id={o}",
             f"SELECT 'p',id,price,stock,status,name,seller_id,'','','' FROM products WHERE seller_id={b}",
             f"SELECT 'r',id,status,title,'','','','','','' FROM rfqs WHERE buyer_id={v}",
             f"SELECT 'rq',id,status,unit_price,'','','','','','' FROM rfq_quotes WHERE rfq_id={ids['rfq']}",
             f"SELECT 'of',id,status,offer_price,counter_price,'','','','','' FROM offers WHERE buyer_id={v}",
             f"SELECT 'pr',id,active,target_price,'','','','','','' FROM price_alerts WHERE user_id={v}",
             f"SELECT 'sb',id,name,'','','','','','','' FROM saved_baskets WHERE buyer_id={v}",
             f"SELECT 'n',COUNT(*),SUM(is_read),'','','','','','','' FROM notifications WHERE user_id={v}",
             f"SELECT 'ws',id,title,status,'','','','','','' FROM world_stalls WHERE seller_id={b}",
             f"SELECT 'ed',id,status,file,'','','','','','' FROM export_documents WHERE seller_id={b}"]
    return q(' UNION ALL '.join(parts))
def clear(): q('DELETE FROM rate_limits')

ROUTES = {'api.pay': 'api/pay.php', 'api.world': 'api/world.php', 'api.auth': 'api/auth.php', 'api.ai': 'api/ai.php', 'api.market': 'api/market.php',
          'api.marketplace': 'api/marketplace.php', 'api.payment.verify': 'api/payment_verify.php'}
CTRL = {'api/pay.php': 'PayController', 'api/world.php': 'WorldController', 'api/auth.php': 'AuthController', 'api/ai.php': 'AiController', 'api/market.php': 'MarketController', 'api/marketplace.php': 'MarketplaceController'}
targets = {}
for f, v in inv['api'].items():
    if 'actions' in v: targets[f] = v['actions'] or ['']
    else:
        file = ROUTES.get(v['route'], f)
        c = CTRL.get(file)
        acts = next((a for k, a in inv['controllers'].items() if c and k.endswith(c + '.php')), [])
        targets[f] = acts or ['']
targets['api/ai.php'] = targets.get('api/ai.php', []) + ['chat', 'market_brief', 'seller_strategy', 'generate_listing']
for f in ['api/weather.php', 'api/harvest.php', 'api/settings.php', 'api/stats.php', 'api/notify_prefs.php', 'api/handover.php']:
    targets[f] = sorted(set(targets.get(f, []) + ['', 'all', 'confirm', 'cities', 'lang']))
skip = {'api/webhooks/paystack.php', 'api/webhooks/flutterwave.php', 'api/webhooks/forgelayer.php', 'api/webhooks/partner.php', 'api/ussd.php', 'api/client_error.php', 'api/events.php'}
# Parameter sets pointing at the victim's things
o, oid, oi, th, conv, rfq = ids['victim_order'], ids['victim_order_id'], ids['order_item'], ids['thread'], ids['conv'], ids['rfq']
V = ids['victim']; SB = ids['sellerB']; PB = ids['productB']
variants = [
    {'ref': o, 'order_ref': o, 'order_id': oid, 'order_item_id': oi, 'item_id': oi},
    {'id': oid, 'thread_id': th, 'thread': th, 'conversation_id': conv},
    {'id': th, 'user_id': V, 'uid': V, 'buyer_id': V, 'seller_id': SB, 'with': SB, 'to': V},
    {'id': rfq, 'rfq_id': rfq, 'quote_id': 1, 'product_id': PB},
    {'id': V, 'seller_id': SB, 'farmer_id': SB, 'member_id': V, 'request_id': 1, 'dispute_id': 1, 'basket_id': 1, 'alert_id': 1, 'offer_id': 1, 'doc_id': 1},
    {'id': conv, 'reference': 'MKRZQPAYREF', 'email': 'mkr-victim@test.local', 'token': 'MKRZQRESETTOKEN'},
]
def session(email=None):
    s = requests.Session(); s.headers['User-Agent'] = 'iqp-sweep'
    me = s.get(B + '/api/auth.php?action=me').json(); tok = me.get('csrf_token', '')
    if email:
        clear(); r = s.post(B + '/api/auth.php', data={'action': 'login', 'email': email, 'password': 'LocalTestPass123!', 'csrf_token': tok}).json()
        assert r.get('success'), (email, r)
        tok = s.get(B + '/api/auth.php?action=me').json().get('csrf_token', tok)
    s.tok = tok; return s
who = {'guest': None, 'buyer': 't-buyer@test.local', 'sellerA': 't-sellera@test.local'}
findings = []; errors500 = []; count = 0
base = snapshot()
DESTRUCTIVE_SKIP = {('api/auth.php', 'logout')}
for name, email in who.items():
    s = session(email)
    for f, acts in sorted(targets.items()):
        if f in skip: continue
        for a in acts:
            if (f, a) in DESTRUCTIVE_SKIP: continue
            for var in variants:
                for method in ('GET', 'POST'):
                    count += 1
                    if count % 40 == 0: clear()
                    p = dict(var); 
                    if a: p['action'] = a
                    try:
                        if method == 'GET': r = s.get(B + '/' + f, params=p, timeout=30, allow_redirects=False)
                        else: r = s.post(B + '/' + f, data=dict(p, csrf_token=s.tok), headers={'X-CSRF-Token': s.tok}, timeout=30, allow_redirects=False)
                    except Exception as e:
                        errors500.append((name, f, a, method, 'EXC ' + str(e)[:80])); continue
                    body = r.text
                    m = MARK.findall(body)
                    if m: findings.append({'who': name, 'file': f, 'action': a, 'method': method, 'params': var, 'markers': sorted(set(m))[:6], 'snippet': body[max(0, body.find(m[0]) - 120): body.find(m[0]) + 80]})
                    if r.status_code >= 500: errors500.append((name, f, a, method, r.status_code, body[:160]))
                    now = snapshot()
                    if now != base:
                        findings.append({'who': name, 'file': f, 'action': a, 'method': method, 'params': var, 'WRITE': True, 'diff': [l for l in now.splitlines() if l not in base.splitlines()][:5], 'was': [l for l in base.splitlines() if l not in now.splitlines()][:5]})
                        base = now   # keep going from the changed state; the change itself is the finding
                        try: s.get(B + '/api/auth.php?action=me', timeout=10)
                        except Exception: pass
    print(name, 'done', count, file=sys.stderr)
json.dump({'requests': count, 'findings': findings, 'errors500': errors500}, open(W + '/result.json', 'w'), indent=1)
print('requests', count, 'findings', len(findings), '5xx', len(errors500))
