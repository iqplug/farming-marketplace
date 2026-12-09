"""Fixes from the full engine scan (December 2026), checked over HTTP."""
import re, pytest
from conftest import BASE, BUYER, SELLER, login_api, php

def _post(page, path, data):
    tok = page.evaluate("async () => (await (await fetch('/api/auth.php?action=me')).json()).csrf_token")
    return page.request.post(BASE + path, form=dict(data, csrf_token=tok), headers={"X-CSRF-Token": tok})

def test_list_valued_field_gets_a_clear_400_not_a_crash(page):
    page.goto(BASE + "/")
    r = page.request.post(BASE + "/api/blog.php", form={"action": "get", "id[]": "1"})
    assert r.status == 400 and ("single value" in r.text() or "not valid" in r.text()), (r.status, r.text()[:200])

def test_out_of_range_id_gets_a_clear_400(page):
    r = page.request.get(BASE + "/api/marketplace.php?action=product&id=99999999999999999999")
    assert r.status == 400, (r.status, r.text()[:200])

def test_cart_add_with_id_key_does_not_crash(page, fixture_ids):
    login_api(page, BUYER)
    r = _post(page, "/api/marketplace.php", {"action": "cart_add", "id": str(fixture_ids["products"]["sellerA"][0])})
    assert r.status < 500, (r.status, r.text()[:200])
    php(f'\\DB::run("DELETE FROM cart WHERE user_id={fixture_ids["buyer"]}");')

def test_seller_orders_list_works(page):
    """Farm World's trade desk asked for orders.shipping_state, a column that does not exist, so it always failed."""
    login_api(page, SELLER)
    r = page.request.get(BASE + "/api/orders.php?action=seller_orders")
    assert r.ok and r.json().get("success") is True, r.text()[:200]

def test_contact_form_refuses_bad_email_and_long_name(page):
    page.goto(BASE + "/")
    php('\\DB::run("DELETE FROM rate_limits");')
    r = _post(page, "/api/auth.php", {"action": "contact", "name": "A" * 500, "email": "x@y.co", "message": "hello"})
    assert r.status in (400, 422) and "too long" in r.text(), (r.status, r.text()[:200])
    r = _post(page, "/api/auth.php", {"action": "contact", "name": "Ada", "email": "not-an-email", "message": "hello"})
    assert r.status in (400, 422) and "valid email" in r.text(), (r.status, r.text()[:200])

def test_network_failure_shows_a_message(page):
    """Requests that fail for network reasons now say so once, instead of failing silently."""
    page.goto(BASE + "/shop", wait_until="networkidle")
    page.route("**/api/settings.php**", lambda r: r.abort())
    page.evaluate("() => getJsonEndpoint('api/settings.php', {}).catch(() => {})")
    page.wait_for_timeout(300)
    assert re.search("Network problem|offline", " ".join(page.locator(".iqp-toast").all_inner_texts()))

def test_wishlist_unknown_product_is_refused_not_crashed(page):
    login_api(page, BUYER)
    r = _post(page, "/api/marketplace.php", {"action": "wishlist_toggle", "product_id": "987654321"})
    assert 400 <= r.status < 500 and "not available" in r.text(), (r.status, r.text()[:200])

def test_form_redirect_stays_on_this_site(page, fixture_ids):
    """A form's "redirect" field of //other-site sent people off the site."""
    login_api(page, BUYER)
    tok = page.evaluate("async () => (await (await fetch('/api/auth.php?action=me')).json()).csrf_token")
    for target in ["//evil.example/x", "/\\\\evil.example", "/\\evil.example"]:
        r = page.request.post(BASE + "/actions/process.php", form={"action": "add_to_cart", "product_id": str(fixture_ids["products"]["sellerA"][0]), "qty": "1", "redirect": target, "csrf_token": tok}, max_redirects=0)
        loc = r.headers.get("location") or ""
        assert "evil.example" not in loc, (target, loc)
    php(f'\\DB::run("DELETE FROM cart WHERE user_id={fixture_ids["buyer"]}");')
