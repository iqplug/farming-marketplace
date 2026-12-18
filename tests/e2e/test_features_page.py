"""v15.2 /features: every part of the system described for visitors, reachable from the homepage, header menu and footer."""
import re
from playwright.sync_api import expect
from conftest import BASE


def test_features_page_lists_the_system_and_its_links_work(page):
    errs = []; page.on("pageerror", lambda e: errs.append(str(e)))
    page.goto(BASE + "/", wait_until="networkidle")
    band = page.locator("[data-home=features]")
    expect(band).to_contain_text("IQP Rider delivery by bike, car or truck")
    band.get_by_role("button", name=re.compile("See all features")).click()
    expect(page).to_have_url(re.compile(r"/features$"))
    f = page.locator("[data-page=features]")
    for t in ["Escrow on every order", "IQP Rider", "Bikes, cars and trucks", "Collect it yourself", "Live riders on the streets",
              "Your own home and vehicle", "Enter buildings", "Payouts to your bank", "Market prices", "Five languages"]:
        expect(f.get_by_role("heading", name=re.compile(re.escape(t)))).to_be_visible()
    expect(f.get_by_text("when switched on").first).to_be_visible()   # partner-dependent features are marked
    f.get_by_role("link", name=re.compile("Delivery and pickup")).click()
    f.locator("section", has_text="Haulage board").get_by_role("button", name="Open →").first.click()
    expect(page).to_have_url(re.compile(r"/haulage$"))
    assert not errs, errs


def test_features_is_in_the_footer(page):
    page.goto(BASE + "/shop", wait_until="networkidle")
    page.locator("footer").get_by_role("button", name="All features").or_(page.locator("footer").get_by_role("link", name="All features")).first.click()
    expect(page).to_have_url(re.compile(r"/features$"))
