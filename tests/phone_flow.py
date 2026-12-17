#!/usr/bin/env python3
"""Phone numbers across countries, phone confirmation and texted sign-in codes (v11.3), end to end over HTTP.
For the run, the local .env (one level above the project) gets SMS settings pointing at a stand-in for Twilio
(tests/php/fixtures/sms_mock.php on port 8199), so the codes can be read from the "texts". The file is restored after.
Usage: python3 tests/phone_flow.py http://127.0.0.1:8110"""
import sys, os, re, json, time, random, subprocess, urllib.request, urllib.parse, urllib.error, http.cookiejar, tempfile
B = (sys.argv[1] if len(sys.argv) > 1 else 'http://127.0.0.1:8110').rstrip('/')
ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
ENV = os.path.join(os.path.dirname(ROOT), '.env')
MOCK = os.path.join(tempfile.gettempdir(), 'sms_mock_flow.json')
PW = 'PhoneFlow-Test-2026!'
fails = []
def check(name, ok, detail=''):
    print(('PASS ' if ok else 'FAIL ') + name + ('' if ok else '  ' + str(detail)[:300])); ok or fails.append(name)
def php(code):
    return subprocess.run(['php', '-r', 'require "config/helpers.php"; ' + code], cwd=ROOT, capture_output=True, text=True).stdout.strip()
class Client:
    def __init__(s):
        s.op = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar())); s.tok = ''
    def req(s, path, data=None, token=True):
        if data is not None and token: data = dict(data, csrf_token=s.tok)
        body = urllib.parse.urlencode(data).encode() if data is not None else None
        try: r = s.op.open(urllib.request.Request(B + path, body), timeout=30); code, raw = r.status, r.read()
        except urllib.error.HTTPError as e: code, raw = e.code, e.read()
        try: j = json.loads(raw or b'{}')
        except ValueError: j = {}
        if isinstance(j, dict) and j.get('csrf_token'): s.tok = j['csrf_token']
        return code, j
    def me(s): return s.req('/api/auth.php?action=me')[1]
def last_text():
    try: r = json.load(open(MOCK))
    except Exception: return {}
    return dict(urllib.parse.parse_qsl(r.get('body', '')))
def code_from_text():
    m = re.search(r'\b(\d{6})\b', last_text().get('Body', '')); return m.group(1) if m else ''
def mock_status(n): open(MOCK + '.status', 'w').write(str(n))

orig = open(ENV).read()
tag = 'pf%d' % random.randint(100000, 999999)
mock = None
try:
    open(ENV, 'w').write(orig.rstrip('\n') + '\n# phone_flow test (removed after the run)\nSMS_PROVIDER=twilio\nTWILIO_SID=ACflowtest\nTWILIO_TOKEN=flowtoken\nTWILIO_FROM=IQPFarms\nTWILIO_API_BASE=http://127.0.0.1:8199\n')
    mock_status(201)
    mock = subprocess.Popen(['php', '-S', '127.0.0.1:8199', os.path.join(ROOT, 'tests/php/fixtures/sms_mock.php')], env=dict(os.environ, SMS_MOCK_FILE=MOCK),
                            stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL); time.sleep(0.6)
    php('\\DB::run("DELETE FROM rate_limits");')

    # ── registration needs a phone that fits the chosen country ──
    g = Client(); g.me()
    c, j = g.req('/api/auth.php', {'action': 'register', 'accept_terms': '2026-12-08', 'name': 'Phone Flow', 'email': tag + 'a@test.local', 'password': PW, 'role': 'buyer'})
    check('registration without a phone is refused (%s)' % c, c == 400 and 'phone' in (j.get('message') or '').lower(), j)
    c, j = g.req('/api/auth.php', {'action': 'register', 'accept_terms': '2026-12-08', 'name': 'Phone Flow', 'email': tag + 'a@test.local', 'password': PW, 'role': 'buyer', 'country': 'NG', 'phone': '0712 345 678'})
    check('a Kenyan local number with Nigeria chosen is refused (%s)' % c, c == 400, j)
    kphone = '07%08d' % random.randint(0, 99999999)
    c, j = g.req('/api/auth.php', {'action': 'register', 'accept_terms': '2026-12-08', 'name': 'Phone Flow', 'email': tag + 'a@test.local', 'password': PW, 'role': 'buyer', 'country': 'KE', 'phone': kphone})
    check('a buyer registers with a Kenyan number (%s)' % c, c == 200 and j.get('success'), j)
    ph = j.get('phone') or {}
    check('the number is shown masked and not yet confirmed', ph.get('masked', '').startswith('+254 ') and ph.get('masked', '').endswith(kphone[-2:]) and ph.get('verified') is False, ph)
    check('the code went by text to +254…', last_text().get('To') == '+254' + kphone[1:], last_text())
    saved = php('echo \\DB::fetch("SELECT CONCAT(phone, \' \', country) p FROM users WHERE email=?", ["%sa@test.local"])["p"];' % tag)
    check('saved in international form with the country', saved == '+254%s KE' % kphone[1:], saved)
    stored = php('echo \\DB::fetch("SELECT code_hash FROM phone_codes pc JOIN users u ON u.id=pc.user_id WHERE u.email=?", ["%sa@test.local"])["code_hash"];' % tag)
    check('only a hash of the code is stored', len(stored) == 64 and code_from_text() not in stored, stored[:12])

    # ── buying waits for the confirmed phone ──
    pid = php('echo \\DB::fetch("SELECT id FROM products WHERE status=\'active\' ORDER BY id LIMIT 1")["id"];')
    g.req('/api/marketplace.php', {'action': 'cart_add', 'product_id': pid, 'qty': 1})
    c, j = g.req('/api/marketplace.php', {'action': 'checkout', 'gateway': 'paystack', 'name': 'Phone Flow', 'email': tag + 'a@test.local', 'phone': kphone, 'address': '1 Test Road, Nairobi'})
    check('checkout asks to confirm the phone first (%s)' % c, c in (400, 422) and 'Confirm your phone' in (j.get('message') or ''), j)

    # ── confirming ──
    good = code_from_text()
    bad = '%06d' % ((int(good) + 1) % 1000000)
    c, j = g.req('/api/auth.php', {'action': 'phone_verify', 'code': bad})
    check('a wrong code is refused (%s)' % c, c == 400, j)
    c, j = g.req('/api/auth.php', {'action': 'phone_verify', 'code': good})
    check('the right code confirms the phone (%s)' % c, c == 200 and (j.get('phone') or {}).get('verified') is True, j)
    check('a buyer does not get sign-in codes switched on', (j.get('phone') or {}).get('sms_2fa') is False, j)
    c, j = g.req('/api/auth.php', {'action': 'phone_verify', 'code': good})
    check('a code works only once (%s)' % c, c == 400, j)
    g.req('/api/marketplace.php', {'action': 'cart_remove', 'product_id': pid})

    # ── five wrong tries use a code up ──
    g2 = Client(); g2.me()
    nphone = '080%08d' % random.randint(0, 99999999)
    c, j = g2.req('/api/auth.php', {'action': 'register', 'accept_terms': '2026-12-08', 'name': 'Seller Flow', 'email': tag + 's@test.local', 'password': PW, 'role': 'farmer', 'country': 'NG', 'phone': nphone})
    check('a seller registers with a Nigerian number (%s)' % c, c == 200, j)
    good = code_from_text()
    for _ in range(5): g2.req('/api/auth.php', {'action': 'phone_verify', 'code': '000000' if good != '000000' else '111111'})
    c, j = g2.req('/api/auth.php', {'action': 'phone_verify', 'code': good})
    check('after 5 wrong tries even the right code is refused (%s)' % c, c == 400, j)
    c, j = g2.req('/api/auth.php', {'action': 'phone_send'})
    check('a new code can be sent (%s)' % c, c == 200 and 'Code sent to +234' in (j.get('message') or ''), j)
    c, j = g2.req('/api/auth.php', {'action': 'phone_verify', 'code': code_from_text()})
    check('the new code confirms it, and a seller gets sign-in codes on (%s)' % c, c == 200 and (j.get('phone') or {}).get('sms_2fa') is True, j)

    # ── signing in with a code ──
    g2.req('/api/auth.php', {'action': 'logout'})
    s = Client(); s.me()
    c, j = s.req('/api/auth.php', {'action': 'login', 'email': tag + 's@test.local', 'password': PW}, token=False)
    check('sign-in without the security token is refused (%s)' % c, c == 403, j)
    c, j = s.req('/api/auth.php', {'action': 'login', 'email': tag + 's@test.local', 'password': PW})
    check('the right password asks for a texted code (%s)' % c, c == 200 and j.get('need_code') is True and (j.get('sent_to') or '').startswith('+234 '), j)
    check('not signed in yet', s.me().get('user') is None)
    c, j = s.req('/api/marketplace.php', {'action': 'cart'})
    check('account pages stay closed (%s)' % c, c in (401, 403), j)
    c, j = s.req('/api/auth.php', {'action': 'login_code', 'code': '000000' if code_from_text() != '000000' else '111111'})
    check('a wrong sign-in code is refused (%s)' % c, c == 400, j)
    c, j = s.req('/api/auth.php', {'action': 'login_code', 'code': code_from_text()})
    check('the texted code signs in (%s)' % c, c == 200 and (j.get('user') or {}).get('email') == tag + 's@test.local', j)
    check('signed in', (s.me().get('user') or {}).get('email') == tag + 's@test.local')
    o = Client(); o.me()
    c, j = o.req('/api/auth.php', {'action': 'login_code', 'code': '123456'})
    check('a code step without a password first is refused (%s)' % c, c == 400, j)

    # ── email instead, and a failed text never locks anyone out ──
    s.req('/api/auth.php', {'action': 'logout'})
    e = Client(); e.me()
    e.req('/api/auth.php', {'action': 'login', 'email': tag + 's@test.local', 'password': PW})
    c, j = e.req('/api/auth.php', {'action': 'login_code_resend', 'channel': 'email'})
    check('"Email me a code instead" works (%s)' % c, c == 200 and j.get('channel') == 'email' and '@test.local' in (j.get('sent_to') or ''), j)
    mails = sorted(os.listdir('/tmp/test-mail')) if os.path.isdir('/tmp/test-mail') else []
    body = open(os.path.join('/tmp/test-mail', mails[-1]), errors='replace').read() if mails else ''
    ecode = (re.search(r'sign-in code is (\d{6})', body) or [None, ''])[1]
    c, j = e.req('/api/auth.php', {'action': 'login_code', 'code': ecode})
    check('the emailed code signs in (%s)' % c, c == 200 and (j.get('user') or {}).get('email') == tag + 's@test.local', (c, j, ecode))
    e.req('/api/auth.php', {'action': 'logout'})
    mock_status(401)
    f = Client(); f.me()
    php('\\DB::run("DELETE FROM rate_limits WHERE bucket LIKE \'code_%\'");')
    c, j = f.req('/api/auth.php', {'action': 'login', 'email': tag + 's@test.local', 'password': PW})
    check('when the text fails, the code is emailed instead (%s)' % c, c == 200 and j.get('need_code') is True and '@test.local' in (j.get('sent_to') or ''), j)
    mock_status(201)

    # ── switching sign-in codes off and on ──
    f2 = Client(); f2.me()
    php('\\DB::run("UPDATE users SET sms_2fa=0 WHERE email=?", ["%ss@test.local"]);' % tag)
    c, j = f2.req('/api/auth.php', {'action': 'login', 'email': tag + 's@test.local', 'password': PW})
    check('with codes off, the password alone signs in (%s)' % c, c == 200 and (j.get('user') or {}).get('email') == tag + 's@test.local', j)
    c, j = f2.req('/api/auth.php', {'action': 'sms_2fa', 'on': '1'})
    check('the user can switch codes back on (%s)' % c, c == 200 and (j.get('phone') or {}).get('sms_2fa') is True, j)

    # ── resend limit (texts cost money) ──
    lim = Client(); lim.me()
    c, j = lim.req('/api/auth.php', {'action': 'register', 'accept_terms': '2026-12-08', 'name': 'Limit Flow', 'email': tag + 'l@test.local', 'password': PW, 'role': 'buyer', 'country': 'GH', 'phone': '024%07d' % random.randint(0, 9999999)})
    codes = [lim.req('/api/auth.php', {'action': 'phone_send'})[0] for _ in range(3)]
    check('at most 3 codes per 15 minutes (%s)' % codes, codes[:2] == [200, 200] and codes[2] == 400, codes)
finally:
    open(ENV, 'w').write(orig)
    if mock: mock.terminate()
    for f in (MOCK, MOCK + '.status'):
        try: os.remove(f)
        except OSError: pass
    php('foreach (\\DB::fetchAll("SELECT id FROM users WHERE email LIKE ?", ["%s%%@test.local"]) as $r) \\DB::run("DELETE FROM users WHERE id=?", [$r["id"]]); \\DB::run("DELETE FROM rate_limits"); \\DB::run("DELETE FROM sms_log WHERE provider=\'twilio\' AND (body LIKE \'IQP Farms %% code%%\')");' % tag)
check('the .env file is back as it was', open(ENV).read() == orig)
print('\n%s' % ('all passed' if not fails else '%d failed: %s' % (len(fails), ', '.join(fails))))
sys.exit(1 if fails else 0)
