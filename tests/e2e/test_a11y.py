"""Automated accessibility checks with axe-core (WCAG 2.2 A/AA). They catch roughly a third of real problems:
keep the manual keyboard and screen-reader checks in the checkup report.
Needs axe-core: npm i axe-core, then set AXE_JS=/path/to/node_modules/axe-core/axe.min.js"""
import os, re, sys, pytest
from conftest import BASE, BUYER, ROOT, login_api, php
sys.path.insert(0, os.path.join(ROOT, "tests"))
from admin_login import admin_login

AXE = os.environ.get("AXE_JS", "node_modules/axe-core/axe.min.js")
PAGES = ["/", "/shop", "/product/t-sellera-0", "/prices", "/b2b", "/export", "/weather", "/ai", "/login", "/register", "/tracking", "/cart", "/orders", "/messages", "/haulage", "/blog", "/faq", "/features"]
KNOWN = {}   # rule ids allowed to fail while a fix is pending; empty since the December 2026 checkup fixes

def violations(page):
    # evaluate(), not add_script_tag(): the site's CSP (rightly) refuses inline script tags.
    page.evaluate(open(AXE).read())
    return page.evaluate("""async () => (await axe.run(document, { runOnly: { type: 'tag', values: ['wcag2a','wcag2aa','wcag21a','wcag21aa','wcag22aa'] } }))
        .violations.map(v => ({ id: v.id, impact: v.impact, nodes: v.nodes.slice(0, 3).map(n => n.target.join(' ')) }))""")

@pytest.mark.skipif(not os.path.exists(AXE), reason="axe-core not installed")
@pytest.mark.parametrize("path", PAGES)
def test_no_new_axe_violations(page, path):
    page.goto(BASE + path, wait_until="networkidle")
    found = [v for v in violations(page) if v["id"] not in KNOWN]
    assert not found, found

@pytest.mark.parametrize("path", ["/shop", "/login", "/cart"])
def test_keyboard_focus_is_visible(page, path):
    page.goto(BASE + path, wait_until="networkidle")
    for _ in range(8):
        page.keyboard.press("Tab")
        style = page.evaluate("() => { const s = getComputedStyle(document.activeElement); return [s.outlineStyle, s.outlineWidth, s.boxShadow] }")
        assert style[0] != "none" or style[2] != "none", style

def test_signed_in_pages_have_no_axe_violations(page):
    if not os.path.exists(AXE): pytest.skip("axe-core not installed")
    login_api(page, BUYER)
    for path in ["/dashboard", "/messages", "/cart", "/settings"]:
        page.goto(BASE + path, wait_until="networkidle")
        assert not violations(page), (path, violations(page))

@pytest.mark.parametrize("path", ["/", "/shop", "/export", "/messages", "/dashboard", "/privacy", "/terms"])
def test_one_h1_and_no_skipped_heading_levels(page, path):
    """F-13."""
    page.goto(BASE + path, wait_until="networkidle")
    levels = page.evaluate("() => [...document.querySelectorAll('h1,h2,h3,h4,h5,h6')].map(h => +h.tagName[1])")
    assert levels.count(1) == 1, levels
    assert all(b <= a + 1 for a, b in zip(levels, levels[1:])), levels

def test_skip_link_is_first_and_works(page):
    page.goto(BASE + "/shop", wait_until="networkidle")
    page.keyboard.press("Tab")
    assert "Skip" in page.evaluate("document.activeElement.textContent")
    page.keyboard.press("Enter")
    assert page.evaluate("() => !!document.activeElement.closest('main') || document.activeElement.tagName === 'MAIN'")

@pytest.mark.parametrize("path", ["/", "/shop", "/cart", "/export"])
def test_200_percent_zoom_has_no_sideways_scroll(browser, fixture_ids, path):
    """200% zoom on a 1280 px window = a 640 px wide layout (WCAG 1.4.4 / 1.4.10)."""
    ctx = browser.new_context(viewport={"width": 640, "height": 400}, device_scale_factor=2)
    pg = ctx.new_page(); pg.goto(BASE + path, wait_until="networkidle")
    assert pg.evaluate("document.documentElement.scrollWidth - innerWidth") <= 1
    ctx.close()


def test_admin_pages_have_no_axe_violations(page):
    """F-09, F-12 and the other admin labels: every admin section and admin page, as the local test superadmin."""
    if not os.path.exists(AXE): pytest.skip("axe-core not installed")
    php('\\DB::run("DELETE FROM rate_limits");')
    assert admin_login(page, BASE)
    sections = sorted(set(re.findall(r"'([a-z_]+)'\s*=>\s*\['[^']*',\s*'[^']+'\]", open(os.path.join(ROOT, "admin/index.php")).read())))
    pages = ["/admin/?section=" + s for s in sections] + ["/admin/crm.php", "/admin/world.php", "/admin/finance.php", "/admin/kpi.php", "/admin/documents.php", "/admin/sop-library.php", "/admin/operations.php", "/import-services.php"]
    found = {}
    for path in pages:
        page.goto(BASE + path, wait_until="networkidle")
        v = violations(page)
        if v: found[path] = v
    assert len(sections) > 20 and not found, found

def test_admin_pending_badge_is_readable(page, fixture_ids):
    """F-09: the 'pending' badge text is not the same colour as its background."""
    php('\\DB::run("UPDATE products SET status=\'pending\' WHERE id=?", [' + str(fixture_ids["products"]["sellerA"][1]) + ']); \\DB::run("DELETE FROM rate_limits");')
    try:
        assert admin_login(page, BASE)
        page.goto(BASE + "/admin/?section=dashboard", wait_until="networkidle")
        badge = page.locator("a[href='?section=products']", has_text="pending").first
        fg, bg = badge.evaluate("e => [getComputedStyle(e).color, getComputedStyle(e).backgroundColor]")
        assert fg != bg, (fg, bg)
    finally:
        php('\\DB::run("UPDATE products SET status=\'active\' WHERE id=?", [' + str(fixture_ids["products"]["sellerA"][1]) + ']);')


def test_dashboard_tabs_keep_heading_order(page):
    """F-13: every dashboard tab, signed in as a seller (who sees the most tabs)."""
    from conftest import SELLER
    login_api(page, SELLER)
    for tab in ["overview", "products", "reviews", "payouts", "bags", "marketdays", "groupbuys", "auctions", "partners", "baskets", "tools", "export", "orders", "wallet", "alerts", "score", "passport", "farm", "coop", "agent"]:
        page.goto(BASE + "/dashboard#" + tab, wait_until="networkidle"); page.wait_for_timeout(200)
        levels = page.evaluate("() => [...document.querySelectorAll('h1,h2,h3,h4,h5,h6')].map(h => +h.tagName[1])")
        assert levels.count(1) == 1 and all(b <= a + 1 for a, b in zip(levels, levels[1:])), (tab, levels)
