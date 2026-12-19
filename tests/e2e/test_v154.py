"""v15.4 fixes from the owner's 18 Dec 2026 list, in real browsers: notifications open what they are about and stay read;
checkout has no buyer fee (sellers pay a 1% commission); server text is hidden behind a loading logo until the app starts;
the buyer can pick the delivery place on a map; the rider app takes the selfie with the live camera."""
import re
from playwright.sync_api import expect
from conftest import BASE, BUYER, PASS, php, login_api
from test_rider import RBASE, make_rider, rider_login, RIDER

TILE = b'\x89PNG\r\n\x1a\n\x00\x00\x00\rIHDR\x00\x00\x00\x01\x00\x00\x00\x01\x08\x06\x00\x00\x00\x1f\x15\xc4\x89\x00\x00\x00\rIDATx\x9cc\xf8\x0f\x00\x00\x01\x01\x00\x05\x18\xd8N\x00\x00\x00\x00IEND\xaeB`\x82'


def test_notifications_open_their_page_and_stay_read(page, fixture_ids):
    b = fixture_ids["buyer"]
    php(f'''\\DB::run("DELETE FROM notifications WHERE user_id={b}");
        \\DB::run("INSERT INTO notifications (user_id,type,title,message,link) VALUES ({b},'order','Old style link','x','/?tab=order-detail')");
        \\DB::run("INSERT INTO notifications (user_id,type,title,message,link) VALUES ({b},'info','Prices','y','/prices')");''')
    login_api(page, BUYER)
    page.goto(BASE + "/notifications", wait_until="networkidle")
    expect(page.get_by_text("2 unread")).to_be_visible()
    expect(page.get_by_role("button", name=re.compile(r"^Notifications 2 new"))).to_be_visible()
    page.get_by_text("Old style link").click()
    expect(page.get_by_role("button", name=re.compile(r"^Notifications 1 new"))).to_be_visible(timeout=8000)   # v15.9: the bell follows
    page.wait_for_timeout(800)
    assert "Page not found" not in page.inner_text("body")
    assert re.search(r"/orders/?$", page.url), page.url
    page.goto(BASE + "/notifications", wait_until="networkidle")
    expect(page.get_by_text("1 unread")).to_be_visible()   # read on the server, so it stays read after reloading
    page.get_by_text("Prices", exact=True).click()
    page.wait_for_timeout(800)
    assert page.url.rstrip("/").endswith("/prices") and "Page not found" not in page.inner_text("body"), page.url
    assert not page.errors, page.errors


def test_checkout_has_no_buyer_fee(page, fixture_ids):
    f = fixture_ids
    php(f'\\DB::run("DELETE FROM cart WHERE user_id={f["buyer"]}"); \\DB::run("INSERT INTO cart (user_id,product_id,qty) VALUES (?,?,1)", [{f["buyer"]}, {f["products"]["sellerA"][0]}]);')
    login_api(page, BUYER)
    page.goto(BASE + "/cart", wait_until="networkidle")
    body = page.inner_text("body")
    assert "Platform Fee" not in body and "Subtotal" in body, body[:400]


def test_server_text_is_hidden_until_the_app_starts(browser, fixture_ids):
    c = browser.new_context(viewport={"width": 390, "height": 800})
    pg = c.new_page()
    pg.route(re.compile(r"/assets/app/app\.[0-9a-f]+\.js"), lambda r: r.abort())   # the app never starts
    pg.goto(BASE + "/products", wait_until="domcontentloaded")
    boot = pg.locator("#root > .ssr-boot")
    assert boot.count() == 1
    assert pg.evaluate("getComputedStyle(document.querySelector('#root > .ssr-boot')).visibility") == "hidden"
    assert pg.evaluate("getComputedStyle(document.getElementById('root'), '::before').content") not in ("none", "normal")
    c.close()


def test_buyer_picks_the_delivery_place_on_a_map(browser, fixture_ids):
    f = fixture_ids
    php(f'''\\DB::run("REPLACE INTO rider_pickup_points (seller_id,lat,lng,address) VALUES ({f["sellerA"]},7.4352,3.9133,'Bodija Market')");
        foreach (["base_fee" => 800, "per_km" => 150, "max_km" => 50, "road_factor" => 1.3, "max_active" => 3] as $k => $v) \\DB::run("REPLACE INTO app_settings (setting_key,setting_value) VALUES (?,?)", ["rider_" . $k, (string)$v]);
        \\DB::run("DELETE FROM cart WHERE user_id={f["buyer"]}"); \\DB::run("INSERT INTO cart (user_id,product_id,qty) VALUES (?,?,1)", [{f["buyer"]}, {f["products"]["sellerA"][0]}]);''')
    c = browser.new_context(viewport={"width": 1280, "height": 900})   # no location permission: the map is the way in
    pg = c.new_page(); errs = []; pg.on("pageerror", lambda e: errs.append(str(e)))
    pg.route(re.compile(r"tile\.openstreetmap\.org|/tiles?/"), lambda r: r.fulfill(status=200, content_type="image/png", body=TILE))
    login_api(pg, BUYER)
    pg.goto(BASE + "/cart", wait_until="networkidle")
    box = pg.locator("[data-rider=checkout]")
    box.get_by_role("button", name=re.compile("Pick the place on a map")).click()
    m = box.get_by_role("application", name=re.compile("tap to choose"))
    expect(m).to_be_visible()
    expect(box.get_by_role("button", name="Tap the map first")).to_be_disabled()
    pg.wait_for_function("() => !!document.querySelector('[data-rider=pickmap] .leaflet-container')", timeout=10000)
    m.click(position={"x": 300, "y": 150})
    box.get_by_role("button", name="Deliver here").click()
    expect(box).to_contain_text("IQP Rider · ₦", timeout=10000)
    assert not errs, errs
    c.close()


def test_rider_selfie_uses_the_live_camera(browser, fixture_ids):
    make_rider("none")
    if True:
        b = browser.browser_type.launch(args=["--use-fake-ui-for-media-stream", "--use-fake-device-for-media-stream"])
        c = b.new_context(viewport={"width": 390, "height": 844}, is_mobile=True, has_touch=True, permissions=["camera"])
        pg = c.new_page(); errs = []; pg.on("pageerror", lambda e: errs.append(str(e)))
        php('\\DB::run("DELETE FROM rate_limits");')
        rider_login(pg, RIDER)
        expect(pg.get_by_role("heading", name="Become an IQP Rider")).to_be_visible(timeout=10000)
        pg.locator("#selbtn").click()
        snap = pg.get_by_role("button", name="Take the photo")
        expect(snap).to_be_visible(timeout=8000)
        assert pg.evaluate("() => { const v = document.querySelector('.selfie video'); return !!(v && v.srcObject); }")
        snap.click()
        expect(pg.get_by_role("img", name="Your selfie")).to_be_visible()
        assert pg.evaluate("() => !document.querySelector('.selfie video') || !document.querySelector('.selfie video').srcObject")
        assert not errs, errs
        c.close(); b.close()
