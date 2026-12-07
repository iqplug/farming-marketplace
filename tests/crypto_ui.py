#!/usr/bin/env python3
"""Crypto payments (v12 Later): with ForgeLayer switched on, a buyer picks USDT/USDC at checkout, gets an address, amount, QR
and countdown on the order page, and the page turns paid after a signed deposit_confirmed webhook. Admin → Crypto lists it.
With it off, checkout does not offer it.
Usage: python3 tests/crypto_ui.py http://127.0.0.1:8110
  CRYPTO_ON=1 FL_SECRET=... when the site has FORGELAYER_API_KEY, FORGELAYER_WEBHOOK_SECRET and PAYMENTS_FAKE_GATEWAY=1."""
import sys, os, subprocess, json, hmac, hashlib, datetime, urllib.request
from playwright.sync_api import sync_playwright
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from admin_login import admin_login
B = (sys.argv[1] if len(sys.argv) > 1 else 'http://127.0.0.1:8110').rstrip('/')
ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
fails = []
def check(name, ok, detail=''):
    print(('PASS ' if ok else 'FAIL ') + name + ('' if ok else '  ' + str(detail)[:300])); ok or fails.append(name)
def php(code): return subprocess.run(['php', '-r', 'require "config/helpers.php"; ' + code], cwd=ROOT, capture_output=True, text=True).stdout.strip()
LOGIN = """async ([email, pw]) => { const me = await (await fetch('/api/auth.php?action=me', { credentials: 'same-origin' })).json();
  const fd = new FormData(); fd.append('action', 'login'); fd.append('email', email); fd.append('password', pw); fd.append('csrf_token', me.csrf_token || '');
  return (await (await fetch('/api/auth.php', { method: 'POST', body: fd, credentials: 'same-origin' })).json()).success; }"""
def hook(payload, secret):
    raw = json.dumps(payload).encode()
    req = urllib.request.Request(B + '/api/webhooks/forgelayer.php', data=raw, method='POST',
        headers={'Content-Type': 'application/json', 'X-Webhook-Signature': 'sha256=' + hmac.new(secret.encode(), raw, hashlib.sha256).hexdigest()})
    try:
        with urllib.request.urlopen(req) as r: return r.status, json.loads(r.read() or b'{}')
    except urllib.error.HTTPError as e: return e.code, {}
on = os.environ.get('CRYPTO_ON') == '1'
php('\\DB::run("DELETE FROM rate_limits"); \\DB::run("DELETE FROM app_settings WHERE setting_key IN (\'fx_rates\',\'forgelayer_tokens\')");')
with sync_playwright() as p:
    b = p.chromium.launch(); errs = []
    pg = b.new_page(); pg.on('pageerror', lambda e: errs.append(str(e)))
    pg.goto(B + '/'); pg.evaluate(LOGIN, ['t-buyer@test.local', 'LocalTestPass123!'])
    php('require "tests/php/TestCase.php"; $ids = t_db_reset_fixture(); \\DB::run("DELETE FROM cart WHERE user_id=?", [$ids["buyer"]]); \\DB::run("INSERT INTO cart (user_id,product_id,qty) VALUES (?,?,2)", [$ids["buyer"], $ids["products"]["sellerA"][0]]);')
    pg.goto(B + '/cart', wait_until='networkidle'); pg.wait_for_timeout(1200); t = pg.inner_text('body')
    if not on:
        check('crypto hidden at checkout while switched off', 'USDT / USDC' not in t, t[:400])
    else:
        check('crypto offered at checkout', 'USDT / USDC' in t, t[:400])
        pg.fill('textarea[aria-label="Delivery Address"]', '12 Ring Road, Ibadan')
        pg.click('text=USDT / USDC'); pg.click('text=Place Order & Pay')
        try: pg.wait_for_function("location.pathname.indexOf('/orders/') === 0", timeout=15000)
        except Exception: print(pg.url, pg.inner_text('body')[:600])
        pg.wait_for_timeout(1500)
        ref = pg.url.rstrip('/').split('/')[-1]
        box = pg.locator('[data-crypto]'); t = box.inner_text()
        check('order page offers a token and network with the dollar amount', 'Pay with USDT or USDC' in t and '₦1,358 per $1' in t and 'held for 15 minutes' in t, t)
        pg.click('text=Get payment address'); pg.wait_for_selector('[data-crypto=pay]', timeout=10000); pg.wait_for_timeout(800)
        t = pg.locator('[data-crypto]').inner_text()
        addr = pg.locator('[data-address]').inner_text().strip()
        check('address, exact amount and countdown shown', addr.startswith('0x') and len(addr) == 42 and 'Send exactly' in t and 'Price held for 1' in t, t)
        check('QR code drawn', pg.locator('[data-crypto] svg').count() == 1)
        amount = php(f'echo \\DB::fetch("SELECT amount_expected a FROM crypto_payments WHERE address=?", ["{addr}"])["a"];')
        contract = php(f'echo \\DB::fetch("SELECT token_contract c FROM crypto_payments WHERE address=?", ["{addr}"])["c"];')
        secret = os.environ.get('FL_SECRET', '')
        code, res = hook({'event': 'deposit_confirmed', 'createdAt': datetime.datetime.now(datetime.timezone.utc).isoformat(),
            'data': {'address': addr, 'amount': amount, 'txHash': '0xui' + os.urandom(6).hex(), 'asset': contract, 'type': 'token'}}, 'wrong')
        check('unsigned webhook refused', code == 401, code)
        code, res = hook({'event': 'deposit_confirmed', 'createdAt': datetime.datetime.now(datetime.timezone.utc).isoformat(),
            'data': {'address': addr, 'amount': amount, 'txHash': '0xui' + os.urandom(6).hex(), 'asset': contract, 'type': 'token'}}, secret)
        check('signed webhook pays the order', code == 200 and res.get('result') == 'paid', (code, res))
        pg.wait_for_selector('text=Payment confirmed', timeout=20000)
        check('order page turns paid by itself', 'Payment confirmed' in pg.inner_text('body'))
        ad = b.new_page(); check('admin signed in', admin_login(ad, B))
        ad.goto(B + '/admin/?section=crypto'); t = ad.inner_text('body')
        check('admin crypto ledger lists the payment', ref in t and 'paid' in t and 'ON' in t, t[:500])
        ad.goto(B + '/admin/?section=golive'); t = ad.inner_text('body')
        check('go-live shows the crypto check', 'Crypto (USDT / USDC)' in t and 'TEST key' in t, t[:300])
    check('no page errors', not errs, errs)
    b.close()
print('all passed' if not fails else f'{len(fails)} failed: ' + ', '.join(fails)); sys.exit(1 if fails else 0)
