"""v14.9: people on a laptop can sign out from the header (before, Sign out was only in the phone menu)."""
from conftest import BASE, BUYER, login_api


def test_desktop_header_has_sign_out(page, fixture_ids):
    page.set_viewport_size({"width": 1366, "height": 768})
    login_api(page, BUYER)
    page.goto(BASE + "/", wait_until="networkidle")
    acct = page.locator("header button[aria-haspopup=menu]")
    assert acct.is_visible()
    acct.click()
    item = page.get_by_role("menuitem", name="Sign out")
    assert item.is_visible()
    # Escape closes the menu without signing out.
    page.keyboard.press("Escape")
    assert not item.is_visible()
    acct.click()
    page.get_by_role("menuitem", name="Sign out").click()
    page.wait_for_timeout(800)
    assert page.locator("header").get_by_role("button", name="Sign in").is_visible()
    me = page.evaluate("() => fetch('api/auth.php?action=me', {credentials: 'same-origin'}).then(r => r.json())")
    assert not (me.get("user") or (me.get("data") or {}).get("user")), me
