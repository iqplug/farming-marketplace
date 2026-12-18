"""Shared setup for the IQP end-to-end tests.

Run against a local copy (never production): the fixture reset writes test users and products.
  IQP_BASE=http://127.0.0.1:8110 IQP_ROOT=/path/to/iqp pytest -q tests/e2e
Needs: pip install pytest playwright && playwright install chromium
"""
import json, os, subprocess, pytest
from playwright.sync_api import sync_playwright

BASE = os.environ.get("IQP_BASE", "http://127.0.0.1:8110").rstrip("/")
ROOT = os.environ.get("IQP_ROOT", os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__)))))
PASS = "LocalTestPass123!"
BUYER, SELLER = "t-buyer@test.local", "t-sellera@test.local"

def php(code: str) -> str:
    """Runs PHP in the project (local copy only) and returns what it prints."""
    r = subprocess.run(["php", "-r", 'require "config/helpers.php"; require "tests/php/TestCase.php"; ' + code],
                       cwd=ROOT, capture_output=True, text=True)
    assert r.returncode == 0, r.stderr
    return r.stdout.strip()

@pytest.fixture(scope="session")
def fixture_ids():
    """Fresh test users and products; clears rate limits so repeated runs do not hit 429."""
    return json.loads(php('$f = t_db_reset_fixture(); \\DB::run("DELETE FROM rate_limits"); \\DB::run("REPLACE INTO app_settings (setting_key,setting_value) VALUES (\'login_verify\',\'1\')"); echo json_encode($f);'))

@pytest.fixture(scope="session")
def browser():
    with sync_playwright() as p:
        b = p.chromium.launch()
        yield b
        b.close()

@pytest.fixture
def page(browser, fixture_ids):
    ctx = browser.new_context(viewport={"width": 1280, "height": 800})
    pg = ctx.new_page()
    pg.errors = []
    pg.on("pageerror", lambda e: pg.errors.append(str(e)))
    yield pg
    pg.unroute_all(behavior="ignoreErrors")
    ctx.close()

@pytest.fixture
def phone(browser, fixture_ids):
    ctx = browser.new_context(viewport={"width": 360, "height": 740}, is_mobile=True, has_touch=True)
    pg = ctx.new_page()
    yield pg
    ctx.close()

def mailed_code(email, after=0.0):
    """v15.3: the newest sign-in code emailed to this address (the test machine's sendmail saves mail in /tmp/test-mail)."""
    import glob, os, time, re as _re
    for _ in range(40):
        files = sorted(glob.glob("/tmp/test-mail/*.eml"), key=os.path.getmtime, reverse=True)[:15]
        for f in files:
            if os.path.getmtime(f) < after - 0.2: continue
            m = open(f, encoding="utf-8", errors="ignore").read()
            if email.lower() in m.lower():
                x = _re.search(r"sign-in code is (\d{6})", m)
                if x: return x.group(1)
        time.sleep(0.25)
    raise AssertionError("no sign-in code emailed to " + email)


def login_api(pg, email, password=PASS):
    """Signs in through the same API the login form uses (fast setup for flows that are not about login).
    Clears the login rate limit first: the site allows only a few sign-ins per hour, and this suite signs in many times.
    v15.3: a new browser gets a sign-in code by email; this reads it from the test mailbox and enters it, like a person."""
    import time
    php('\\DB::run("DELETE FROM rate_limits");')
    pg.goto(BASE + "/")
    t0 = time.time()
    r = pg.evaluate("""async ([e, p]) => { const me = await (await fetch('/api/auth.php?action=me')).json();
        const fd = new FormData(); fd.append('action','login'); fd.append('email',e); fd.append('password',p); fd.append('csrf_token', me.csrf_token || '');
        return await (await fetch('/api/auth.php', { method: 'POST', body: fd })).json(); }""", [email, password])
    assert r.get("success"), "test login failed: " + str(r)
    if r.get("need_code"):
        assert r.get("method") == "email", r
        code = mailed_code(email, t0)
        ok = pg.evaluate("""async ([c, t]) => { const fd = new FormData(); fd.append('action','login_code'); fd.append('code',c); fd.append('csrf_token', t);
            return (await (await fetch('/api/auth.php', { method: 'POST', body: fd })).json()).success; }""", [code, r.get("csrf_token", "")])
        assert ok, "sign-in code was not accepted"

def toast_text(pg):
    return " | ".join(pg.locator(".iqp-toast").all_inner_texts())
