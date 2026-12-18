"""v15.3 seller farm journey: the seller adds a post and their pages in the dashboard; a buyer finds it on /farm and on
the seller's page, and the post is loaded from the platform only when they tap "Show here"."""
import re
from playwright.sync_api import expect
from conftest import BASE, BUYER, SELLER, php, login_api


def test_seller_adds_a_post_and_a_buyer_sees_it(browser, fixture_ids):
    sid = fixture_ids["sellerA"]
    php(f'\\DB::run("DELETE FROM farm_journey_posts WHERE seller_id={sid}"); \\DB::run("DELETE FROM farm_social_links WHERE seller_id={sid}");')
    c = browser.new_context(); sp = c.new_page(); errs = []; sp.on("pageerror", lambda e: errs.append(str(e)))
    login_api(sp, SELLER)
    sp.goto(BASE + "/dashboard", wait_until="networkidle")
    sp.get_by_role("button", name=re.compile("My farm journey")).click()
    box = sp.locator("[data-dashboard=journey]")
    box.get_by_label("Link to a post").fill("https://www.youtube.com/watch?v=dQw4w9WgXcQ")
    box.get_by_label("What it shows (optional)").fill("Planting pepper seedlings")
    box.get_by_role("button", name="Add to my farm journey").click()
    expect(box).to_contain_text("Added to your farm journey")
    expect(box.locator("[data-journey=post]")).to_have_count(1)
    box.get_by_role("textbox", name=re.compile("Instagram")).fill("@amakafarm")
    box.get_by_role("button", name="Save my pages").click()
    expect(box).to_contain_text("Your pages are saved")
    # a buyer finds it
    b = browser.new_context(); bp = b.new_page(); bp.on("pageerror", lambda e: errs.append(str(e)))
    bp.goto(BASE + "/farm", wait_until="networkidle")
    card = bp.locator("[data-page=journeys] button", has_text="Amaka")
    expect(card).to_contain_text("Planting pepper seedlings")
    card.click()
    expect(bp).to_have_url(re.compile(r"/farm/%d$" % sid))
    page = bp.locator("[data-page=journey]")
    expect(page.get_by_role("link", name=re.compile("Instagram"))).to_have_attribute("href", "https://www.instagram.com/amakafarm")
    post = page.locator("[data-journey=post]")
    expect(post).to_contain_text("Planting pepper seedlings")
    assert post.locator("iframe").count() == 0          # nothing loaded from YouTube until asked
    post.get_by_role("button", name="Show here").click()
    expect(post.locator("iframe")).to_have_attribute("src", "https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ")
    # our own story stays IQP's
    bp.goto(BASE + "/journey", wait_until="networkidle")
    expect(bp.get_by_text("See our farms at work")).to_be_visible()
    assert not errs, errs
    c.close(); b.close()


def test_buyer_quick_action_opens_farm_journeys(page, fixture_ids):
    login_api(page, BUYER)
    page.goto(BASE + "/dashboard", wait_until="networkidle")
    page.get_by_role("button", name=re.compile("Farm journeys")).click()
    expect(page).to_have_url(re.compile(r"/farm$"))
