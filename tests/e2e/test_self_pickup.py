"""v15.2 "I'll collect it myself", end to end in real browsers: the buyer chooses to collect at checkout, starts the trip
on the order page (their phone shares its position), the seller sees them coming with a distance and a map, and the
seller enters the buyer's 6-digit handover code to finish. Locations are fixed with the browser's geolocation."""
import re
from playwright.sync_api import expect
from conftest import BASE, BUYER, SELLER, php, login_api
from test_rider import ctx, SELLER_AT

BUYER_AT = {"latitude": 7.4200, "longitude": 3.9050}   # about 2 km from the pickup point


def test_collect_it_yourself(browser, fixture_ids):
    f = fixture_ids
    php(f'''\\DB::run("DELETE FROM rider_pickup_points WHERE seller_id={f["sellerA"]}");
        \\IqpBox\\Services\\RiderService::setPickupPoint({f["sellerA"]}, 7.4352, 3.9133, "Bodija Market, gate 2, shop 14");
        \\DB::run("DELETE FROM cart WHERE user_id={f["buyer"]}"); \\DB::run("INSERT INTO cart (user_id,product_id,qty) VALUES (?,?,1)", [{f["buyer"]}, {f["products"]["sellerA"][0]}]);
        \\IqpBox\\Services\\WalletService::credit({f["buyer"]}, 200000, "topup", "SP-E2E-" . uniqid());''')
    # 1. checkout: tick "I'll collect from … myself"; no delivery fee
    bc, bp = ctx(browser, BUYER_AT, mobile=True)
    login_api(bp, BUYER)
    bp.goto(BASE + "/cart", wait_until="networkidle")
    bp.get_by_label("Delivery Address").fill("12 Ring Road, Ibadan")
    col = bp.locator("[data-rider=collect]")
    expect(col).to_contain_text("collect it yourself")
    col.get_by_role("checkbox").first.check()
    bp.get_by_role("button", name=re.compile("Place Order")).click()
    bp.wait_for_url(re.compile(r"/orders/"), timeout=20000)
    ref = bp.url.rstrip("/").split("/")[-1]
    assert php(f'echo \\DB::fetch("SELECT p.status FROM self_pickups p JOIN orders o ON o.id=p.order_id WHERE o.order_ref=?", ["{ref}"])["status"] ?? "none";') == "waiting"
    panel = bp.locator("[data-collect=order]")
    expect(panel).to_contain_text("Bodija Market, gate 2, shop 14", timeout=10000)
    # 2. the buyer sets off
    panel.get_by_role("button", name=re.compile("Start my trip")).click()
    expect(panel).to_contain_text("On the way to collect", timeout=10000)
    expect(panel.get_by_role("link", name=re.compile("See my trip in Farm World"))).to_be_visible()
    for _ in range(40):
        if php(f'echo \\DB::fetch("SELECT p.lat FROM self_pickups p JOIN orders o ON o.id=p.order_id WHERE o.order_ref=?", ["{ref}"])["lat"] ?? "";'): break
        bp.wait_for_timeout(500)
    # 3. the seller sees them coming and finishes with the buyer's code
    sc, sp = ctx(browser, SELLER_AT)
    login_api(sp, SELLER)
    sp.goto(BASE + "/orders/" + ref, wait_until="networkidle")
    sp_panel = sp.locator("[data-collect=order]")
    expect(sp_panel).to_contain_text(re.compile(r"is about [\d.]+ km away"), timeout=20000)
    expect(sp_panel.locator(".leaflet-container")).to_be_visible()
    code = php(f'echo \\IqpBox\\Services\\HandoverService::code((int)\\DB::fetch("SELECT id FROM orders WHERE order_ref=?", ["{ref}"])["id"]);')
    sp_panel.get_by_label("Buyer's 6-digit code").fill(code)
    sp_panel.get_by_role("button", name="Mark collected").click()
    expect(sp_panel).to_contain_text("Handed over", timeout=10000)
    expect(sp_panel).to_contain_text("Collected")
    assert not bp.errors and not sp.errors, bp.errors + sp.errors
    bc.close(); sc.close()
