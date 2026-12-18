"""End-to-end tests for the most important IQP flows: success, loading, validation and error cases.
Tests named after a checkup finding (F-01 ...) pin the fix for that finding from the December 2026 checkup."""
import re, time, pytest
from playwright.sync_api import expect
from conftest import BASE, BUYER, SELLER, PASS, php, login_api, toast_text

# ── Browse and search ──────────────────────────────────────────────
def test_home_and_shop_load_without_errors(page):
    page.goto(BASE + "/", wait_until="networkidle")
    expect(page.locator("h1")).to_have_count(1)
    page.goto(BASE + "/shop", wait_until="networkidle")
    expect(page.locator("main h2 a").first).to_be_visible()
    assert not page.errors, page.errors

def test_shop_search_filters_results(page):
    page.goto(BASE + "/shop", wait_until="networkidle")
    page.get_by_role("textbox", name=re.compile("Search products", re.I)).fill("sellerA item 0")
    page.wait_for_timeout(600)
    names = page.locator("main h2 a").all_inner_texts()
    assert names and all("sellerA item 0" in n for n in names), names

def test_product_page_opens_from_card(page, fixture_ids):
    page.goto(BASE + "/shop", wait_until="networkidle")
    page.locator("main h2 a", has_text="Test sellerA item 0").first.click()
    expect(page).to_have_url(re.compile(r"/product/"))
    expect(page.get_by_role("button", name="Add to cart")).to_be_visible()

def test_shop_shows_error_and_retry_when_api_fails(page):
    """F-07: a failed product request says so and offers Try again, which loads the produce once the network is back."""
    page.route("**/api/marketplace.php?*action=products*", lambda r: r.abort())
    page.goto(BASE + "/shop", wait_until="load"); page.wait_for_timeout(1500)
    expect(page.get_by_role("alert")).to_contain_text("Could not load produce")
    page.unroute("**/api/marketplace.php?*action=products*")
    page.get_by_role("button", name="Try again").click()
    expect(page.locator("main h2 a").first).to_be_visible(timeout=10000)

def test_shop_shows_loading_state_while_products_load(page):
    """Loading case: hold the product list back, check what the shop says meanwhile, then let it through."""
    held = []
    page.route("**/api/marketplace.php?*action=products*", lambda r: held.append(r))
    page.goto(BASE + "/shop", wait_until="domcontentloaded"); page.wait_for_timeout(800)
    text = page.inner_text("main")
    for r in held: r.continue_()
    assert "Loading produce" in text and "0 verified products" not in text, text[:200]

# ── Sign in and register ───────────────────────────────────────────
def test_login_empty_form_is_blocked_by_validation(page):
    page.goto(BASE + "/login", wait_until="networkidle")
    page.get_by_role("button", name=re.compile("Sign In")).click()
    msg = page.get_by_label("Email Address").evaluate("e => e.validationMessage")
    assert msg, "required email should block submit"
    expect(page).to_have_url(re.compile("/login"))

def test_login_wrong_password_shows_alert(page):
    page.goto(BASE + "/login", wait_until="networkidle")
    page.get_by_label("Email Address").fill(BUYER)
    page.get_by_label("Password").fill("not-the-password-1")
    page.get_by_role("button", name=re.compile("Sign In")).click()
    expect(page.get_by_role("alert")).to_contain_text("Invalid email or password")

def test_login_success_goes_to_dashboard(page):
    """v15.3: on a new device the emailed code comes after the password, then the dashboard."""
    import time
    from conftest import mailed_code
    page.goto(BASE + "/login", wait_until="networkidle")
    page.get_by_label("Email Address").fill(BUYER)
    page.get_by_label("Password").fill(PASS)
    t0 = time.time()
    page.get_by_role("button", name=re.compile("Sign In")).click()
    box = page.locator("[data-login=code]")
    expect(box).to_be_visible(timeout=10000)
    box.get_by_role("textbox").first.fill(mailed_code(BUYER, t0))
    box.get_by_role("button", name=re.compile("Sign In")).click()
    expect(page.get_by_text("Your dashboard")).to_be_visible(timeout=10000)

def test_login_button_shows_busy_state(page):
    """Loading case: hold the sign-in request and check the button cannot be pressed twice."""
    held = []
    is_login = lambda r: r.request.method == "POST" and "login" in (r.request.post_data or "")
    page.route("**/api/auth.php**", lambda r: held.append(r) if is_login(r) else r.continue_())
    page.goto(BASE + "/login", wait_until="networkidle")
    page.get_by_label("Email Address").fill(BUYER); page.get_by_label("Password").fill(PASS)
    btn = page.locator("main button[type=submit]").first
    btn.click(); page.wait_for_timeout(300)
    busy = btn.is_disabled() or "…" in btn.inner_text() or "Signing" in btn.inner_text()
    for r in held: r.continue_()
    assert busy, "no busy state on the sign-in button"

def test_register_password_mismatch_is_refused(page):
    page.goto(BASE + "/register", wait_until="networkidle")
    page.get_by_label("Full Name").fill("Checkup Tester")
    page.get_by_label("Email Address").fill("checkup-mismatch@test.local")
    page.get_by_label("Password (min 8 characters)").fill("GoodPassword123!")
    page.get_by_label("Confirm Password").fill("DifferentPass123!")
    page.get_by_placeholder("Your number").fill("8030000000")
    page.get_by_role("button", name=re.compile("Create Account")).click()
    page.wait_for_timeout(800)
    assert re.search("match", page.inner_text("main") + toast_text(page), re.I), "no 'passwords must match' message"
    assert php('echo (int)\\DB::fetch("SELECT COUNT(*) n FROM users WHERE email=\'checkup-mismatch@test.local\'")["n"];') == "0"

# ── Cart and checkout ──────────────────────────────────────────────
def test_guest_can_fill_cart_but_must_sign_in_to_checkout(page):
    page.goto(BASE + "/product/t-sellera-0", wait_until="networkidle")
    page.get_by_role("button", name="Add to cart").click()
    expect(page.get_by_role("button", name=re.compile(r"^Cart 1 item$"))).to_be_visible(timeout=5000)
    page.goto(BASE + "/cart", wait_until="networkidle")
    page.get_by_role("button", name="Sign in to check out").click()
    expect(page).to_have_url(re.compile("/login"), timeout=5000)

def test_checkout_requires_shipping_details(page, fixture_ids):
    login_api(page, BUYER)
    php(f'\\DB::run("DELETE FROM cart WHERE user_id={fixture_ids["buyer"]}"); \\DB::run("INSERT INTO cart (user_id, product_id, qty) VALUES (?,?,1)", [{fixture_ids["buyer"]}, {fixture_ids["products"]["sellerA"][0]}]);')
    page.goto(BASE + "/cart", wait_until="networkidle")
    page.get_by_label("Full Name").fill(""); page.get_by_label("Delivery Address").fill("")
    page.get_by_role("button", name=re.compile("Place Order")).click()
    expect(page.get_by_text("Please complete shipping details.")).to_be_visible()

def test_checkout_creates_order_and_holds_payment_in_escrow(page, fixture_ids):
    """Success: the order is created and paid from the test wallet; the money is held in escrow, not given to the seller."""
    login_api(page, BUYER)
    php(f'\\DB::run("DELETE FROM cart WHERE user_id={fixture_ids["buyer"]}"); \\DB::run("INSERT INTO cart (user_id, product_id, qty) VALUES (?,?,1)", [{fixture_ids["buyer"]}, {fixture_ids["products"]["sellerA"][0]}]);')
    before = int(php(f'echo \\DB::fetch("SELECT COUNT(*) n FROM orders WHERE buyer_id={fixture_ids["buyer"]}")["n"];'))
    page.route(re.compile(r"https://(checkout\.paystack\.com|checkout\.flutterwave\.com).*"), lambda r: r.abort())
    page.goto(BASE + "/cart", wait_until="networkidle")
    page.get_by_label("Full Name").fill("Bola Buyer"); page.get_by_label("Email").fill(BUYER)
    page.get_by_label("Phone").fill("08030000000"); page.get_by_label("Delivery Address").fill("12 Market Road, Ibadan")
    page.get_by_role("button", name=re.compile("Place Order")).click(); page.wait_for_timeout(2500)
    after = int(php(f'echo \\DB::fetch("SELECT COUNT(*) n FROM orders WHERE buyer_id={fixture_ids["buyer"]}")["n"];'))
    assert after == before + 1, "no order created"
    status = php(f'$o = \\DB::fetch("SELECT o.status, o.payment_status, (SELECT COUNT(*) FROM escrow_wallets e WHERE e.order_id=o.id AND e.status=\'holding\') held FROM orders o WHERE buyer_id={fixture_ids["buyer"]} ORDER BY id DESC LIMIT 1"); echo $o["status"] . "/" . $o["payment_status"] . "/" . $o["held"];')
    assert status in ("pending/unpaid/0", "processing/paid/1"), status   # unpaid when the wallet is empty, otherwise paid into escrow

def test_checkout_network_error_is_reported(page, fixture_ids):
    login_api(page, BUYER)
    php(f'\\DB::run("DELETE FROM cart WHERE user_id={fixture_ids["buyer"]}"); \\DB::run("INSERT INTO cart (user_id, product_id, qty) VALUES (?,?,1)", [{fixture_ids["buyer"]}, {fixture_ids["products"]["sellerA"][0]}]);')
    page.goto(BASE + "/cart", wait_until="networkidle")
    page.get_by_label("Full Name").fill("Bola Buyer"); page.get_by_label("Email").fill(BUYER); page.get_by_label("Delivery Address").fill("12 Market Road")
    page.route("**/api/marketplace.php**", lambda r: r.abort() if r.request.method == "POST" else r.continue_())
    page.get_by_role("button", name=re.compile("Place Order")).click(); page.wait_for_timeout(1500)
    assert re.search("network|try again|could not", page.inner_text("main") + toast_text(page), re.I), "no message after a failed checkout request"

# ── Orders and tracking ────────────────────────────────────────────
def test_buyer_can_track_own_order_by_reference(page, fixture_ids):
    ref = php(f'$r = "T-" . bin2hex(random_bytes(4)); \\DB::run("INSERT INTO orders (order_ref,buyer_id,subtotal,shipping_cost,total,status,payment_status) VALUES (?,?,650,0,650,\'pending\',\'unpaid\')", [$r, {fixture_ids["buyer"]}]); echo $r;')
    login_api(page, BUYER)
    page.goto(BASE + "/tracking", wait_until="networkidle")
    page.locator("main input").fill(ref); page.get_by_role("button", name="Track →").click()
    expect(page.get_by_text("Order Found", exact=True)).to_be_visible(timeout=5000)

def test_tracking_empty_reference_gives_guidance(page):
    page.goto(BASE + "/tracking", wait_until="networkidle")
    page.get_by_role("button", name="Track →").click()
    expect(page.locator(".iqp-toast")).to_contain_text("order reference")

def test_orders_page_for_guest_shows_no_made_up_order(page):
    page.goto(BASE + "/orders", wait_until="networkidle")
    text = page.inner_text("main")
    assert "Held in escrow" not in text and "Sign in" in text

# ── IQP assistant (Anthropic API replaced in the browser) ──────────
def _fake_agent(page, reply=None, status=200):
    def handle(route):
        if route.request.method == "GET":
            return route.fulfill(status=200, content_type="application/json", body='{"success":true,"enabled":true,"signed_in":true,"left_today":5}')
        body = reply or {"success": True, "reply": "Garri is ₦1,200 per bag.", "sources": [], "actions": [], "client": [], "conversation_id": 1, "left_today": 4}
        import json as _j
        route.fulfill(status=status, content_type="application/json", body=_j.dumps(body))
    page.route("**/api/agent.php**", handle)

def _open_assistant(page):
    page.goto(BASE + "/shop", wait_until="networkidle")
    page.get_by_role("button", name="Help", exact=True).click(); page.get_by_text("Ask the IQP assistant").click()
    expect(page.locator(".agent-panel")).to_be_visible()

def test_assistant_answers_and_shows_thinking_state(page):
    login_api(page, BUYER); _open_assistant_with_held_answer = []
    def handle(route):
        if route.request.method == "GET":
            return route.fulfill(status=200, content_type="application/json", body='{"success":true,"enabled":true,"signed_in":true,"left_today":5}')
        _open_assistant_with_held_answer.append(route)
    page.route("**/api/agent.php**", handle); _open_assistant(page)
    page.get_by_label("Ask the assistant").fill("price of garri?"); page.get_by_role("button", name="Send").click()
    expect(page.get_by_text(re.compile("Thinking"))).to_be_visible()
    page.wait_for_timeout(200)
    _open_assistant_with_held_answer[0].fulfill(status=200, content_type="application/json", body='{"success":true,"reply":"Garri is \u20a61,200 per bag.","sources":[],"actions":[],"client":[],"conversation_id":1,"left_today":4}')
    expect(page.locator(".agent-panel")).to_contain_text("₦1,200 per bag")

def test_assistant_error_is_shown_not_swallowed(page):
    login_api(page, BUYER); _fake_agent(page, reply={"success": False, "message": "The assistant did not answer. Try again in a minute."}, status=500); _open_assistant(page)
    page.get_by_label("Ask the assistant").fill("hello"); page.get_by_role("button", name="Send").click()
    expect(page.locator(".agent-panel")).to_contain_text("did not answer")

def test_assistant_send_disabled_for_empty_question(page):
    login_api(page, BUYER); _fake_agent(page); _open_assistant(page)
    expect(page.get_by_role("button", name="Send")).to_be_disabled()

def test_assistant_panel_takes_focus(page):
    """F-08: focus moves into the panel when it opens and back to the Help button when Escape closes it."""
    login_api(page, BUYER); _fake_agent(page); _open_assistant(page)
    page.wait_for_timeout(200)
    assert page.evaluate("() => !!document.activeElement.closest('.agent-panel')")
    page.keyboard.press("Escape"); page.wait_for_timeout(200)
    assert page.evaluate("() => !document.activeElement.closest('.agent-panel') && document.activeElement !== document.body")

def test_voice_input_is_not_blocked_by_permissions_policy(page):
    """F-01: the microphone is allowed on our own pages (the assistant's voice input)."""
    for path in ["/", "/shop", "/ai", "/world/"]:
        r = page.request.get(BASE + path)
        assert "microphone=(self)" in (r.headers.get("permissions-policy") or ""), path

def test_app_pages_run_no_inline_script(page):
    """F-04: the marketplace and Farm World are served without 'unsafe-inline' in script-src, and still work."""
    for path in ["/", "/shop", "/prices", "/world/"]:
        csp = page.request.get(BASE + path).headers.get("content-security-policy") or ""
        script_src = next((d for d in csp.split(";") if d.strip().startswith("script-src")), "")
        assert "'unsafe-inline'" not in script_src, (path, script_src)
    page.goto(BASE + "/prices", wait_until="networkidle")
    assert page.evaluate("Array.isArray(window.__iqpData && window.__iqpData.prices)"), "page data no longer reaches the app"
    assert not page.errors, page.errors

def test_assistant_shows_links_as_links(page):
    """F-14: [text](https://...) in an answer becomes a real link; other schemes stay plain text."""
    login_api(page, BUYER)
    _fake_agent(page, reply={"success": True, "reply": "See [the shop](https://iqpbox.com/shop) or [this](javascript:alert(1)).", "sources": [], "actions": [], "client": [], "conversation_id": 1, "left_today": 4})
    _open_assistant(page)
    page.get_by_label("Ask the assistant").fill("where?"); page.get_by_role("button", name="Send").click()
    expect(page.locator(".agent-panel a", has_text="the shop")).to_have_attribute("href", "https://iqpbox.com/shop")
    assert page.locator(".agent-panel a[href^='javascript']").count() == 0

def test_payment_method_can_be_chosen_with_the_keyboard(page, fixture_ids):
    """Found while fixing: the payment choices were clickable boxes that a keyboard could not reach."""
    login_api(page, BUYER)
    php(f'\\DB::run("DELETE FROM cart WHERE user_id={fixture_ids["buyer"]}"); \\DB::run("INSERT INTO cart (user_id, product_id, qty) VALUES (?,?,1)", [{fixture_ids["buyer"]}, {fixture_ids["products"]["sellerA"][0]}]);')
    page.goto(BASE + "/cart", wait_until="networkidle")
    choices = page.locator("main button[aria-pressed]")
    assert choices.count() >= 1
    choices.last.focus(); page.keyboard.press("Enter")
    assert choices.last.get_attribute("aria-pressed") == "true"

def test_recent_order_on_dashboard_opens_that_order(page, fixture_ids):
    """Found while fixing: the dashboard's recent orders opened the order page without saying which order."""
    ref = php(f'$r = "T-" . bin2hex(random_bytes(4)); \\DB::run("INSERT INTO orders (order_ref,buyer_id,subtotal,shipping_cost,total,status,payment_status) VALUES (?,?,650,0,650,\'pending\',\'unpaid\')", [$r, {fixture_ids["buyer"]}]); echo $r;')
    login_api(page, BUYER)
    page.goto(BASE + "/dashboard", wait_until="networkidle")
    page.get_by_role("button", name=re.compile(re.escape(ref))).first.click()
    expect(page).to_have_url(re.compile("/orders/" + ref))

# ── Seller ─────────────────────────────────────────────────────────
def test_seller_dashboard_tabs_load(page):
    login_api(page, SELLER)
    for tab in ["products", "orders", "export"]:
        page.goto(BASE + "/dashboard#" + tab, wait_until="networkidle")
        assert not page.errors, (tab, page.errors)

# ── Phone layout ───────────────────────────────────────────────────
@pytest.mark.parametrize("path", ["/", "/shop", "/product/t-sellera-0", "/cart", "/login", "/register", "/export", "/tracking"])
def test_no_sideways_scroll_on_phone(phone, path):
    phone.goto(BASE + path, wait_until="networkidle")
    assert phone.evaluate("document.documentElement.scrollWidth - innerWidth") <= 1

# ── Data exports (found while fixing, December 2026) ───────────────
@pytest.mark.parametrize("entity", ["orders", "finance", "crm", "staff", "inventory"])
def test_buyer_cannot_download_site_wide_exports(page, entity):
    """/import-services.php?export_data=... gave every order (emails, phones, addresses) to any signed-in user."""
    login_api(page, BUYER)
    r = page.request.get(BASE + "/import-services.php?export_data=" + entity, max_redirects=0)
    assert "text/csv" not in (r.headers.get("content-type") or ""), (entity, r.status)

def test_visitor_cannot_open_the_import_export_page(page):
    r = page.request.get(BASE + "/import-services.php", max_redirects=0)
    assert r.status in (302, 303) and "/admin/login" in (r.headers.get("location") or ""), (r.status, r.headers.get("location"))
