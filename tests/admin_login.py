"""Shared by browser tests: sign in to /admin as the local test superadmin, passing the two-step page."""
import os, re, base64, hmac, hashlib, struct, time, subprocess
HERE = os.path.dirname(os.path.abspath(__file__)); ROOT = os.path.dirname(HERE)
EMAIL, PW = 't-super@test.local', 'LocalTestPass123!'
def totp(secret):
    key = base64.b32decode(secret + '=' * (-len(secret) % 8)); h = hmac.new(key, struct.pack('>Q', int(time.time() // 30)), hashlib.sha1).digest(); o = h[19] & 15
    return '%06d' % ((struct.unpack('>I', h[o:o + 4])[0] & 0x7fffffff) % 1000000)
def admin_login(pg, base):
    pg.goto(base + '/admin/login.php'); pg.fill('input[name=email]', EMAIL); pg.fill('input[name=password]', PW); pg.click('button[type=submit]')
    pg.wait_for_load_state('networkidle')
    if '/admin/2fa.php' in pg.url:
        m = re.search(r'<code id="secret">([A-Z2-7]+)</code>', pg.content())
        code = totp(m.group(1)) if m else subprocess.run(['php', os.path.join(HERE, 'totp_code.php'), EMAIL], capture_output=True, text=True, cwd=ROOT).stdout.strip()
        pg.fill('input[name=code]', code); pg.click('button[type=submit]'); pg.wait_for_load_state('networkidle')
        if pg.query_selector('a:has-text("Continue")'): pg.click('a:has-text("Continue")'); pg.wait_for_load_state('networkidle')
    return '/admin' in pg.url and 'login' not in pg.url
