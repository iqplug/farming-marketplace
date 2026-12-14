"""v14.3: the "From cassava to gari" 3D story on the homepage."""
import urllib.request
import pytest
from conftest import BASE

STEP = "document.querySelector('.gs-count').textContent"

def wait_until(pg, js, timeout=30000):
    """page.wait_for_function needs eval, which the site's CSP forbids, so poll with evaluate instead."""
    for _ in range(timeout // 250):
        if pg.evaluate(js): return
        pg.wait_for_timeout(250)
    raise AssertionError("timed out waiting for: " + js)

def test_every_poster_image_exists():
    for kind in ("wide", "small"):
        for i in range(10):
            r = urllib.request.urlopen(f"{BASE}/assets/images/gari/{kind}-{i}.webp")
            assert r.status == 200 and r.headers.get("Content-Type", "").startswith("image/webp")

def test_story_is_on_the_homepage_under_one_h2(page):
    page.goto(BASE + "/", wait_until="networkidle")
    assert page.locator("#gs-title").evaluate("e => e.tagName") == "H2"
    assert page.locator("#gs-title").inner_text() == "From cassava to gari"
    assert page.evaluate(STEP) == "Step 1 of 10"
    assert page.locator(".gs-dot").count() == 10
    assert page.locator(".gs-dot.gs-dot-on").count() == 1

def test_buttons_and_arrow_keys_move_between_steps(page):
    page.goto(BASE + "/", wait_until="networkidle")
    page.get_by_role("button", name="Pause the story").click()
    page.get_by_role("button", name="Next step").click()
    assert page.evaluate(STEP) == "Step 2 of 10"
    assert page.locator(".gs-dot").nth(1).get_attribute("class") == "gs-dot gs-dot-on"
    page.get_by_role("button", name="Previous step").click()
    assert page.evaluate(STEP) == "Step 1 of 10"
    page.get_by_role("button", name="Previous step").click()          # wraps round to the last step
    assert page.evaluate(STEP) == "Step 10 of 10"
    page.get_by_role("button", name="Next step").focus()
    page.keyboard.press("ArrowLeft")
    assert page.evaluate(STEP) == "Step 9 of 10"
    page.keyboard.press("ArrowLeft")
    assert page.locator(".gs-step").inner_text() == "Fry into gari"
    page.keyboard.press("Home")
    assert page.evaluate(STEP) == "Step 1 of 10"
    page.keyboard.press("End")
    assert page.evaluate(STEP) == "Step 10 of 10"

def test_pause_stops_autoplay(page):
    page.goto(BASE + "/", wait_until="networkidle")
    btn = page.locator(".gs-play")
    assert btn.get_attribute("aria-pressed") == "false"
    btn.click()
    assert btn.get_attribute("aria-pressed") == "true" and "Play" in btn.inner_text()
    page.mouse.move(5, 5); page.locator("body").evaluate("b => document.activeElement && document.activeElement.blur()")
    page.wait_for_timeout(9000)
    assert page.evaluate(STEP) == "Step 1 of 10"

def test_autoplay_advances_when_left_alone(page):
    page.goto(BASE + "/", wait_until="networkidle")
    page.mouse.move(5, 5)
    wait_until(page, "() => document.querySelector('.gs-count').textContent === 'Step 2 of 10'", 12000)

def test_reduced_motion_does_not_autoplay(browser, fixture_ids):
    ctx = browser.new_context(viewport={"width": 1280, "height": 800}, reduced_motion="reduce")
    pg = ctx.new_page(); pg.goto(BASE + "/", wait_until="networkidle")
    assert pg.locator(".gs-play").get_attribute("aria-pressed") == "true"
    ctx.close()

def test_last_step_offers_gari_in_the_shop(page):
    page.goto(BASE + "/", wait_until="networkidle")
    page.get_by_role("button", name="Pause the story").click()
    page.get_by_role("button", name="Previous step").click()
    assert page.locator(".gs-step").inner_text() == "To market"
    page.get_by_role("button", name="Shop gari").click()
    page.wait_for_url("**/shop")
    assert page.evaluate("[...document.querySelectorAll('input')].some(i => i.value === 'gari')")

def test_wide_screen_loads_the_live_scene_without_errors(page):
    reqs = []
    page.on("request", lambda r: reqs.append(r.url))
    page.goto(BASE + "/", wait_until="networkidle")
    assert any(u.endswith("/assets/js/gari-story.js") for u in reqs)
    # Headless Chromium may have no WebGL; then the poster stays and nothing breaks.
    wait_until(page, "() => !!document.querySelector('.gs-3d canvas') || !window.WebGLRenderingContext")
    page.get_by_role("button", name="Next step").click()
    page.wait_for_timeout(500)
    assert page.errors == []

def test_phone_gets_a_picture_and_loads_3d_only_when_asked(browser, fixture_ids):
    ctx = browser.new_context(viewport={"width": 390, "height": 844}, device_scale_factor=2, is_mobile=True, has_touch=True)
    pg = ctx.new_page(); reqs, errs = [], []
    pg.on("request", lambda r: reqs.append(r.url)); pg.on("pageerror", lambda e: errs.append(str(e)))
    pg.goto(BASE + "/", wait_until="networkidle"); pg.wait_for_timeout(500)
    assert not any("three-r187" in u or "gari-story.js" in u for u in reqs), "phones must not download the 3D engine unasked"
    assert pg.locator(".gs-poster").count() == 0 or pg.locator(".gari-story").evaluate("s => s.getBoundingClientRect().top < innerHeight + 200")
    pg.locator(".gari-story").scroll_into_view_if_needed()
    wait_until(pg, "() => { const i = document.querySelector('.gs-poster'); return !!i && i.complete && i.naturalWidth === 800; }", 10000)
    pg.get_by_role("button", name="View in 3D (about 1 MB)").click()
    wait_until(pg, "() => !!document.querySelector('.gs-3d canvas') || /not available/.test((document.querySelector('.gs-3dbtn') || {}).textContent || '')")
    assert any("gari-story.js" in u for u in reqs) and errs == []
    ctx.close()

def test_phone_swipe_changes_step(browser, fixture_ids):
    ctx = browser.new_context(viewport={"width": 390, "height": 844}, is_mobile=True, has_touch=True)
    pg = ctx.new_page(); pg.goto(BASE + "/", wait_until="networkidle")
    pg.locator(".gs-stage").evaluate("""s => { const r = s.getBoundingClientRect(), y = r.top + 50;
        const t = (x) => new Touch({ identifier: 1, target: s, clientX: x, clientY: y });
        s.dispatchEvent(new TouchEvent('touchstart', { bubbles: true, touches: [t(300)], changedTouches: [t(300)] }));
        s.dispatchEvent(new TouchEvent('touchend', { bubbles: true, touches: [], changedTouches: [t(150)] })); }""")
    assert pg.evaluate(STEP) == "Step 2 of 10"
    ctx.close()
