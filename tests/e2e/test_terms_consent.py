"""v14.7: creating an account needs the Terms and Privacy Policy read to the end and accepted."""
import os, random
import pytest
from conftest import BASE, php
from test_a11y import violations, AXE

def open_register(page, width=1280):
    page.set_viewport_size({"width": width, "height": 900})
    page.goto(BASE + "/register", wait_until="networkidle")

def scroll_to_end(page):
    page.locator(".legal-body").evaluate("b => { b.scrollTop = b.scrollHeight; b.dispatchEvent(new Event('scroll')); }")

def test_ticking_opens_the_text_and_accept_waits_for_the_end(page):
    open_register(page)
    box = page.locator("#legal-ok")
    box.click()
    dlg = page.get_by_role("dialog", name="Terms & Conditions and Privacy Policy")
    assert dlg.is_visible() and not box.is_checked()
    assert "Escrow" in dlg.inner_text() or "escrow" in dlg.inner_text()
    assert "Privacy Policy" in dlg.inner_text() and "Text messages (SMS)" in dlg.inner_text()
    accept = dlg.get_by_role("button", name="Accept", exact=True)
    assert accept.is_disabled() and "Scroll to the end to continue." in dlg.inner_text()
    scroll_to_end(page)
    assert accept.is_enabled()
    accept.click()
    assert not dlg.is_visible() and box.is_checked()
    box.click()                                              # unticking is allowed
    assert not box.is_checked() and not page.get_by_role("dialog").count()

def test_keyboard_scrolls_the_text_and_escape_closes_without_accepting(page):
    open_register(page)
    page.get_by_role("button", name="Read", exact=True).click()
    body = page.locator(".legal-body")
    assert body.evaluate("b => document.activeElement === b"), "the text has focus so the keys scroll it"
    page.keyboard.press("End")
    page.wait_for_timeout(400)
    assert page.get_by_role("button", name="Accept", exact=True).is_enabled(), "End key reached the end"
    page.keyboard.press("Escape")
    assert page.get_by_role("dialog").count() == 0 and not page.locator("#legal-ok").is_checked()

def test_create_account_without_accepting_opens_the_text(page):
    open_register(page)
    tag = "t-tc-%06d" % random.randint(0, 999999)
    page.get_by_label("Full Name").fill("Terms Tester")
    page.get_by_label("Email Address").fill(tag + "@test.local")
    page.get_by_label("Country").select_option("NG")
    page.locator("input[type=tel]").first.fill("0803%07d" % random.randint(0, 9999999))
    page.get_by_label("Password (min 8 characters)").fill("LocalTestPass123!")
    page.get_by_label("Confirm Password").fill("LocalTestPass123!")
    page.get_by_role("button", name="Create Account →").click()
    assert page.get_by_role("dialog").is_visible()
    assert "Please read and accept" in page.locator(".alert-error").inner_text()
    assert php('echo \\DB::fetch("SELECT COUNT(*) n FROM users WHERE email=?",["%s@test.local"])["n"];' % tag).strip() == "0"
    scroll_to_end(page); page.get_by_role("button", name="Accept", exact=True).click()
    page.get_by_role("button", name="Create Account →").click()
    page.wait_for_timeout(1500)
    err = page.locator(".alert-error").all_inner_texts()
    row = php('$u=\\DB::fetch("SELECT terms_version, terms_accepted_at FROM users WHERE email=?",["%s@test.local"]); echo ($u["terms_version"] ?? "")."|".(empty($u["terms_accepted_at"])?"":"set");' % tag).strip()
    php('\\DB::run("DELETE FROM users WHERE email=?",["%s@test.local"]);' % tag)
    assert row == "2026-12-08|set", (row, err)

def test_the_window_fits_a_phone(browser):
    ctx = browser.new_context(viewport={"width": 360, "height": 740}, is_mobile=True, has_touch=True)
    pg = ctx.new_page(); pg.goto(BASE + "/register", wait_until="networkidle")
    pg.locator("#legal-ok").click()
    assert pg.evaluate("document.documentElement.scrollWidth - innerWidth") <= 1
    btn = pg.get_by_role("button", name="Accept", exact=True).bounding_box()
    assert btn and btn["y"] + btn["height"] <= 740, "Accept is on screen without scrolling the page"
    ctx.close()

@pytest.mark.skipif(not os.path.exists(AXE), reason="axe-core not installed")
def test_register_and_open_window_have_no_axe_violations(page):
    open_register(page)
    assert violations(page) == []
    page.locator("#legal-ok").click()
    assert violations(page) == []
