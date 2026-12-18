"""v15.3 sign-in codes, in a real browser: a new device enters the emailed code, can be remembered for 30 days, and the
authenticator app can be set up from Dashboard → Account. A phone number is optional when creating an account."""
import re, time, hmac, hashlib, struct, base64
from playwright.sync_api import expect
from conftest import BASE, PASS, php, mailed_code

USER = "t-buyer2@test.local"


def totp(secret, t=None):
    key = base64.b32decode(secret.replace(" ", "").upper() + "=" * ((8 - len(secret.replace(" ", "")) % 8) % 8))
    h = hmac.new(key, struct.pack(">Q", int((t or time.time()) // 30)), hashlib.sha1).digest()
    o = h[19] & 15
    return "%06d" % ((struct.unpack(">I", h[o:o + 4])[0] & 0x7fffffff) % 1000000)


def reset_user():
    php(f'''$u = \\DB::fetch("SELECT id FROM users WHERE email='{USER}'");
        \\DB::run("UPDATE users SET password=?, login_method='email', totp_enc=NULL, totp_last_step=NULL, sms_2fa=0 WHERE id=?", [password_hash("{PASS}", PASSWORD_BCRYPT, ["cost" => 4]), $u["id"]]);
        \\DB::run("DELETE FROM trusted_devices WHERE user_id=?", [$u["id"]]); \\DB::run("DELETE FROM rate_limits");
        \\DB::run("REPLACE INTO app_settings (setting_key,setting_value) VALUES ('login_verify','1')");''')


def sign_in(pg):
    pg.goto(BASE + "/login", wait_until="networkidle")
    pg.get_by_label("Email").fill(USER); pg.get_by_label("Password", exact=True).fill(PASS)
    t0 = time.time()
    pg.get_by_role("button", name=re.compile("Sign In")).click()
    return t0


def test_new_device_enters_emailed_code_then_is_remembered(browser, fixture_ids):
    reset_user()
    c = browser.new_context(); pg = c.new_page(); errs = []; pg.on("pageerror", lambda e: errs.append(str(e)))
    t0 = sign_in(pg)
    box = pg.locator("[data-login=code]")
    expect(box).to_contain_text("Check it's you")
    expect(box).to_contain_text(re.compile(r"sent to .+@"))
    expect(box.get_by_label("Remember this device for 30 days")).to_be_checked()
    code = mailed_code(USER, t0)
    box.get_by_role("textbox").first.fill(code)
    box.get_by_role("button", name=re.compile("Sign In")).click()
    expect(pg).to_have_url(re.compile(r"/(dashboard|cart)"), timeout=10000)
    # sign out and back in on the same browser: no code this time
    pg.evaluate("async () => { const me = await (await fetch('/api/auth.php?action=me')).json(); const fd = new FormData(); fd.append('action','logout'); fd.append('csrf_token', me.csrf_token); await fetch('/api/auth.php', { method: 'POST', body: fd }); }")
    sign_in(pg)
    expect(pg).to_have_url(re.compile(r"/(dashboard|cart)"), timeout=10000)
    assert pg.locator("[data-login=code]").count() == 0
    # another browser is asked again
    c2 = browser.new_context(); p2 = c2.new_page(); sign_in(p2)
    expect(p2.locator("[data-login=code]")).to_be_visible()
    assert not errs, errs
    c.close(); c2.close()


def test_authenticator_app_set_up_and_used(browser, fixture_ids):
    reset_user()
    c = browser.new_context(); pg = c.new_page()
    t0 = sign_in(pg); box = pg.locator("[data-login=code]")
    box.get_by_role("textbox").first.fill(mailed_code(USER, t0)); box.get_by_role("button", name=re.compile("Sign In")).click()
    expect(pg).to_have_url(re.compile(r"/(dashboard|cart)"), timeout=10000)
    pg.goto(BASE + "/dashboard#account", wait_until="networkidle")
    sec = pg.locator("[data-account=signin]")
    expect(sec).to_contain_text("Sign-in security")
    sec.get_by_role("radio", name=re.compile("Authenticator app")).click()
    setup = pg.locator("[data-account=totp-setup]")
    expect(setup.get_by_role("img", name="QR code for your authenticator app")).to_be_visible(timeout=10000)
    secret = setup.locator("code").inner_text()
    setup.get_by_label("Code from your authenticator app").fill(totp(secret, time.time() - 30))
    setup.get_by_role("button", name="Turn on").click()
    expect(sec).to_contain_text("Authenticator app is set up")
    expect(sec.get_by_role("radio", name=re.compile("Authenticator app"))).to_be_checked()
    # a new browser now asks for the app's code, not an email
    c2 = browser.new_context(); p2 = c2.new_page(); sign_in(p2)
    b2 = p2.locator("[data-login=code]")
    expect(b2).to_contain_text("authenticator app")
    b2.get_by_role("textbox").first.fill(totp(secret))
    b2.get_by_role("button", name=re.compile("Sign In")).click()
    expect(p2).to_have_url(re.compile(r"/(dashboard|cart)"), timeout=10000)
    reset_user(); c.close(); c2.close()


def test_sign_up_without_a_phone(page, fixture_ids):
    page.goto(BASE + "/register", wait_until="networkidle")
    expect(page.get_by_label(re.compile(r"Mobile number \(optional\)"))).to_be_visible()
