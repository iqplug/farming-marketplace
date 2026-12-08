#!/usr/bin/env python3
"""Admin → Settings → SMS box (December 2026). On a machine without SMS settings it must say SMS is off and name
what is missing; "Send test SMS" must report the reason and list the attempt. Needs the local test superadmin.
Usage: python3 tests/sms_admin.py http://127.0.0.1:8110"""
import sys, os, re, subprocess
from playwright.sync_api import sync_playwright
B = (sys.argv[1] if len(sys.argv) > 1 else 'http://127.0.0.1:8110').rstrip('/')
HERE = os.path.dirname(os.path.abspath(__file__)); ROOT = os.path.dirname(HERE)
fails = []
def check(name, ok, detail=''):
    print(('PASS ' if ok else 'FAIL ') + name + ('' if ok else '  ' + str(detail)[:300])); ok or fails.append(name)
EMAIL, PW = 't-super@test.local', 'LocalTestPass123!'
with sync_playwright() as p:
    b = p.chromium.launch(); pg = b.new_page(); errs = []
    pg.on('pageerror', lambda e: errs.append(str(e)))
    pg.goto(B + '/admin/login.php'); pg.fill('input[name=email]', EMAIL); pg.fill('input[name=password]', PW); pg.click('button[type=submit]')
    pg.wait_for_load_state('networkidle')
    if '/admin/2fa.php' in pg.url:
        import base64, hmac, hashlib, struct, time
        def totp(secret):
            key = base64.b32decode(secret + '=' * (-len(secret) % 8)); h = hmac.new(key, struct.pack('>Q', int(time.time() // 30)), hashlib.sha1).digest(); o = h[19] & 15
            return '%06d' % ((struct.unpack('>I', h[o:o + 4])[0] & 0x7fffffff) % 1000000)
        m = re.search(r'<code id="secret">([A-Z2-7]+)</code>', pg.content())
        code = totp(m.group(1)) if m else subprocess.run(['php', os.path.join(HERE, 'totp_code.php'), EMAIL], capture_output=True, text=True, cwd=ROOT).stdout.strip()
        pg.fill('input[name=code]', code); pg.click('button[type=submit]'); pg.wait_for_load_state('networkidle')
        if pg.query_selector('a:has-text("Continue")'): pg.click('a:has-text("Continue")'); pg.wait_for_load_state('networkidle')
    pg.goto(B + '/admin/?section=settings', wait_until='networkidle')
    body = pg.inner_text('body')
    check('the SMS box is on the Settings page', '📱 SMS (Twilio)' in body, body[:300])
    check('it says SMS is off and names the missing settings', 'SMS is off' in body and 'TWILIO_SID' in body and 'TWILIO_FROM' in body)
    pg.fill('input[name=test_phone]', '0803 123 4567'); pg.click('button:has-text("Send test SMS")'); pg.wait_for_load_state('networkidle')
    body = pg.inner_text('body')
    check('the test reports why it failed', 'SMS failed: missing in .env: TWILIO_SID' in body, re.findall(r'.*SMS.*', body)[:4])
    check('the attempt is listed with the international number', '+2348031234567' in body and 'iQP Farms test: SMS works' in body)
    check('no script errors', not errs, errs[:3])
    b.close()
subprocess.run(['php', '-r', 'require "config/helpers.php"; \\DB::run("DELETE FROM sms_log WHERE body LIKE \'iQP Farms test:%\'");'], cwd=ROOT)
print('\n%s' % ('all passed' if not fails else '%d failed: %s' % (len(fails), ', '.join(fails))))
sys.exit(1 if fails else 0)
