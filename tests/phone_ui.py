#!/usr/bin/env python3
"""Phone screens in a real browser (v11.3): sign up with a country and number, confirm with the texted code,
Dashboard → Account, sign in with a code, and the Farm World sign-in box. Phone-sized screen.
Like tests/phone_flow.py it points the local .env at a stand-in for Twilio for the run and restores it after.
Usage: python3 tests/phone_ui.py http://127.0.0.1:8110"""
import sys, os, re, json, time, random, subprocess, tempfile, urllib.parse
from playwright.sync_api import sync_playwright
B = (sys.argv[1] if len(sys.argv) > 1 else 'http://127.0.0.1:8110').rstrip('/')
ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
ENV = os.path.join(os.path.dirname(ROOT), '.env')
MOCK = os.path.join(tempfile.gettempdir(), 'sms_mock_ui.json')
PW = 'PhoneUi-Test-2026!'
fails = []
def check(name, ok, detail=''):
    print(('PASS ' if ok else 'FAIL ') + name + ('' if ok else '  ' + str(detail)[:300])); ok or fails.append(name)
def php(code):
    return subprocess.run(['php', '-r', 'require "config/helpers.php"; ' + code], cwd=ROOT, capture_output=True, text=True).stdout.strip()
def text():
    try: return dict(urllib.parse.parse_qsl(json.load(open(MOCK)).get('body', '')))
    except Exception: return {}
def code(): m = re.search(r'\b(\d{6})\b', text().get('Body', '')); return m.group(1) if m else ''
def wide(pg): return pg.evaluate('document.documentElement.scrollWidth') > pg.evaluate('innerWidth')

orig = open(ENV).read(); tag = 'pu%d' % random.randint(100000, 999999); mock = None
email = tag + '@test.local'; kphone = '07%08d' % random.randint(0, 99999999)
ARGS = ['--use-gl=angle', '--use-angle=swiftshader', '--enable-unsafe-swiftshader', '--ignore-gpu-blocklist']
try:
    open(ENV, 'w').write(orig.rstrip('\n') + '\n# phone_ui test (removed after the run)\nSMS_PROVIDER=twilio\nTWILIO_SID=ACuitest\nTWILIO_TOKEN=uitoken\nTWILIO_FROM=IQPFarms\nTWILIO_API_BASE=http://127.0.0.1:8199\n')
    open(MOCK + '.status', 'w').write('201')
    mock = subprocess.Popen(['php', '-S', '127.0.0.1:8199', os.path.join(ROOT, 'tests/php/fixtures/sms_mock.php')], env=dict(os.environ, SMS_MOCK_FILE=MOCK),
                            stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL); time.sleep(0.6)
    php('\\DB::run("DELETE FROM rate_limits");')
    with sync_playwright() as p:
        b = p.chromium.launch(args=ARGS)
        ctx = b.new_context(viewport={'width': 360, 'height': 780}, is_mobile=True, has_touch=True, locale='en-KE'); pg = ctx.new_page(); errs = []
        pg.on('pageerror', lambda e: errs.append(str(e)))
        pg.goto(B + '/register', wait_until='networkidle')
        pg.wait_for_function("() => document.querySelectorAll('select[aria-label=Country] option').length > 50", timeout=15000)
        check('the country list is loaded (all of Africa and export markets)', pg.evaluate("document.querySelectorAll('select[aria-label=Country] option').length") >= 70)
        check('a Kenyan browser starts on Kenya', pg.eval_on_selector('select[aria-label=Country]', 'e => e.value') == 'KE')
        check('the sign-up form fits a 360 px phone', not wide(pg), pg.evaluate('document.documentElement.scrollWidth'))
        pg.fill('input[aria-label="Full Name"]', 'Phone Ui Farmer'); pg.fill('input[aria-label="Email Address"]', email)
        pg.fill('#phone-number', kphone); pg.fill('input[aria-label="Password (min 8 characters)"]', PW); pg.fill('input[aria-label="Confirm Password"]', PW)
        pg.click('button:has-text("Farmer")'); pg.click('button[type=submit]:has-text("Create Account")')
        pg.wait_for_selector('text=Confirm your number', timeout=15000)
        check('after sign-up it asks for the texted code', ('+254' in pg.inner_text('body')) and text().get('To') == '+254' + kphone[1:], text())
        pg.fill('input[aria-label="6-digit code"]', code()); pg.click('button:has-text("Confirm number")')
        pg.wait_for_function("() => location.pathname.startsWith('/dashboard') || document.body.innerText.includes('Quick Actions')", timeout=15000)
        check('the right code goes on to the dashboard', '/dashboard' in pg.url or 'Quick Actions' in pg.inner_text('body'), pg.url)
        pg.goto(B + '/dashboard#account', wait_until='networkidle'); pg.wait_for_selector('text=Phone and sign-in', timeout=15000)
        body = pg.inner_text('body')
        check('Account shows the number confirmed', 'confirmed' in body and '+254' in body, body[:400])
        check('a farmer has sign-in codes on', pg.eval_on_selector('input[type=checkbox]', 'e => e.checked') is True)
        check('the Account tab fits the phone screen', not wide(pg))
        pg.evaluate("""async () => { const fd = new FormData(); fd.append('action', 'logout'); fd.append('csrf_token', document.querySelector('meta[name=csrf-token]').content); await fetch('/api/auth.php', { method: 'POST', body: fd }); }""")
        pg.goto(B + '/login', wait_until='networkidle')
        pg.fill('input[aria-label="Email Address"]', email); pg.fill('input[aria-label="Password"]', PW); pg.click('button[type=submit]')
        pg.wait_for_selector('input[aria-label="6-digit code"]', timeout=15000)
        check('sign-in asks for the code and names the masked number', '+254' in pg.inner_text('body') and kphone[-2:] in pg.inner_text('body'))
        check('"Email me a code instead" is offered', pg.query_selector('button:has-text("Email me a code instead")') is not None)
        pg.fill('input[aria-label="6-digit code"]', code()); pg.click('button[type=submit]:has-text("Sign In")')
        pg.wait_for_function("() => location.pathname.startsWith('/dashboard') || location.pathname.startsWith('/cart')", timeout=15000)
        me = pg.evaluate("async () => (await (await fetch('/api/auth.php?action=me')).json()).user")
        check('the code signs the farmer in', (me or {}).get('email') == email, me)
        check('no script errors in the shop', not errs, errs[:3])
        ctx.close()

        # Farm World's own sign-in box
        ctx = b.new_context(viewport={'width': 1280, 'height': 800}); ctx.route('**/world/tiles/index.json', lambda rt: rt.fulfill(status=200, content_type='application/json', body='{"tiles": []}'))
        pg = ctx.new_page(); errs = []; pg.on('pageerror', lambda e: errs.append(str(e)))
        pg.goto(B + '/world/?hour=11#ibadan')
        pg.wait_for_function("() => !document.getElementById('loading') || document.getElementById('loading').classList.contains('off')", timeout=300000)
        pg.evaluate('FW.ui.openLogin()'); pg.wait_for_selector('#box input[placeholder=Email]', timeout=10000)
        pg.fill('#box input[placeholder=Email]', email); pg.fill('#box input[placeholder=Password]', PW); pg.click('#box button.pri')
        pg.wait_for_selector('#box input[aria-label="6-digit code"]', timeout=15000)
        check('Farm World asks for the code too', 'Enter your code' in pg.inner_text('body'))
        pg.fill('#box input[aria-label="6-digit code"]', code()); pg.click('#box button.pri')
        pg.wait_for_function("() => FW.S.user && FW.S.user.name", timeout=15000)
        check('the code signs in inside Farm World', pg.evaluate('FW.S.user.name') == 'Phone Ui Farmer')
        check('no script errors in Farm World', not errs, errs[:3])
        b.close()
finally:
    open(ENV, 'w').write(orig)
    if mock: mock.terminate()
    for f in (MOCK, MOCK + '.status'):
        try: os.remove(f)
        except OSError: pass
    php('foreach (\\DB::fetchAll("SELECT id FROM users WHERE email=?", ["%s"]) as $r) \\DB::run("DELETE FROM users WHERE id=?", [$r["id"]]); \\DB::run("DELETE FROM rate_limits");' % email)
check('the .env file is back as it was', open(ENV).read() == orig)
print('\n%s' % ('all passed' if not fails else '%d failed: %s' % (len(fails), ', '.join(fails))))
sys.exit(1 if fails else 0)
