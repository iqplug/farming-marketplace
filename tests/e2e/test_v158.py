"""v15.8 dispatch in real browsers: the seller taps Ready for pickup, the nearest online rider gets the delivery
offered to them alone with a countdown, can decline (it then goes to the list for every nearby rider), and the
order page shows the search; after 20 minutes the seller may deliver it themselves and the buyer gets the fee back."""
import re
from playwright.sync_api import expect
from conftest import BASE, BUYER, SELLER, php, login_api
from test_rider import ctx, make_rider, rider_login, RIDER, SELLER_AT


def order_waiting(f):
    return php(f'''$b = {f["buyer"]}; $s = {f["sellerA"]}; $pid = {f["products"]["sellerA"][0]};
        \\DB::run("REPLACE INTO app_settings (setting_key,setting_value) VALUES ('rider_rush_pct','0')");
        \\DB::run("UPDATE rider_jobs SET status='cancelled', cancelled_at=NOW() WHERE status='open'");
        $ref = "IQP-V158" . strtoupper(substr(md5(uniqid()), 0, 4));
        $oid = \\DB::insert("INSERT INTO orders (order_ref,buyer_id,subtotal,shipping_cost,total,status,payment_status) VALUES (?,?,25000,1500,26500,'processing','paid')", [$ref, $b]);
        \\DB::run("INSERT INTO order_items (order_id,product_id,seller_id,product_name,unit,qty,price,subtotal) VALUES (?,?,?,'Peppers','bag',1,25000,25000)", [$oid, $pid, $s]);
        \\DB::run("INSERT INTO rider_jobs (order_id,seller_id,status,pickup_lat,pickup_lng,pickup_address,drop_lat,drop_lng,km,fee) VALUES (?,?,'open',7.4352,3.9133,'Bodija Market',7.39,3.896,6.5,1500)", [$oid, $s]);
        \\DB::run("UPDATE riders SET online=0 WHERE user_id IN (SELECT id FROM users WHERE email<>'{RIDER}')");
        echo $ref;''')


def test_ready_then_offer_to_one_rider_with_countdown_and_decline(browser, fixture_ids):
    f = fixture_ids; rid = make_rider("approved"); ref = order_waiting(f)
    rc, rp = ctx(browser, SELLER_AT, mobile=True)
    rider_login(rp, RIDER)
    php(f'\\DB::run("UPDATE riders SET online=1, lat=7.4352, lng=3.9133, loc_at=NOW(), auto_accept=0 WHERE user_id={rid}");')
    rp.reload(wait_until="networkidle")
    expect(rp.locator("article.card.order")).to_have_count(0)   # the seller is still packing
    sc, sp = ctx(browser, SELLER_AT); login_api(sp, SELLER)
    sp.goto(BASE + "/orders/" + ref, wait_until="networkidle")
    box = sp.locator("[data-rider=dispatch]")
    expect(sp.locator("[data-rider=order]")).to_contain_text("The seller is packing the goods")
    box.get_by_role("button", name=re.compile("Ready for pickup")).click()
    expect(box).to_contain_text("Offered to 1 rider so far", timeout=10000)
    # the rider's phone shows the offer for them alone, counting down
    offer = rp.locator("article.card.offer")
    expect(offer).to_be_visible(timeout=15000)
    expect(offer).to_contain_text("FOR YOU")
    n1 = int(offer.locator(".count").inner_text()); rp.wait_for_timeout(2200); n2 = int(offer.locator(".count").inner_text())
    assert 0 < n2 < n1 <= 45, (n1, n2)
    offer.get_by_role("button", name="Decline").click()
    expect(rp.locator("#toast")).to_contain_text("goes to the next rider")
    # nobody else is near: it is listed for every nearby rider, and this rider can still take it from the list
    rp.wait_for_timeout(9000)
    card = rp.locator("article.card.order:not(.offer)").first
    expect(card).to_be_visible(timeout=15000)
    card.get_by_role("button", name="Accept delivery").click()
    expect(rp.get_by_text("Bodija Market")).to_be_visible(timeout=10000)
    sp.reload(wait_until="networkidle")
    expect(sp.locator("[data-rider=order]")).to_contain_text("Rider on the way to the seller")
    for p in (rp, sp): assert not p.errors, p.errors
    rc.close(); sc.close()


def test_seller_delivers_themselves_and_buyer_gets_the_fee_back(browser, fixture_ids):
    f = fixture_ids; make_rider("approved"); ref = order_waiting(f)
    php(f'''\\DB::run("UPDATE rider_jobs j JOIN orders o ON o.id=j.order_id SET j.ready_at=NOW() - INTERVAL 25 MINUTE, j.open_to_all=1 WHERE o.order_ref=?", ["{ref}"]);
        \\DB::run("UPDATE riders SET online=0");''')
    before = float(php(f'echo \\IqpBox\\Services\\WalletService::balance({f["buyer"]});'))
    sc, sp = ctx(browser, SELLER_AT); login_api(sp, SELLER)
    sp.goto(BASE + "/orders/" + ref, wait_until="networkidle")
    sp.once("dialog", lambda d: d.accept())
    sp.locator("[data-rider=dispatch]").get_by_role("button", name=re.compile("deliver it myself")).click()
    expect(sp.locator("[data-rider=order]")).to_contain_text("The seller is delivering it themselves", timeout=10000)
    after = float(php(f'echo \\IqpBox\\Services\\WalletService::balance({f["buyer"]});'))
    assert round(after - before, 2) == 1500.0, (before, after)
    bc, bp = ctx(browser, SELLER_AT); login_api(bp, BUYER)
    bp.goto(BASE + "/orders/" + ref, wait_until="networkidle")
    expect(bp.locator("[data-rider=order]")).to_contain_text("rider fee went back to the buyer")
    for p in (sp, bp): assert not p.errors, p.errors
    sc.close(); bc.close()
