"""v15.7 IQP Rider features from delivery apps such as Glovo, in real browsers: shifts, level, automatic accept,
licence date, help chat with IQP staff (and the staff reply in admin), busy areas on the map, rush-hour bonus on job
cards, and the buyer's tip after delivery reaching the rider."""
import re
from playwright.sync_api import expect
from conftest import BASE, BUYER, php, login_api
from test_rider import ctx, make_rider, rider_login, RIDER, SELLER_AT

ADMIN = "t-admin@test.local"


def test_rider_shifts_level_auto_licence_and_help(browser, fixture_ids):
    rid = make_rider("approved")
    php('\\DB::run("DELETE FROM rider_shifts"); \\DB::run("DELETE FROM rider_support"); \\DB::run("UPDATE riders SET auto_accept=0, licence_expires=NULL");')
    rc, rp = ctx(browser, SELLER_AT, mobile=True)
    rider_login(rp, RIDER)
    # shifts
    rp.get_by_role("button", name="Shifts").click()
    tomorrow = rp.locator(".day", has_text="Tomorrow")
    slot = tomorrow.get_by_role("button", name=re.compile(r"Tomorrow 10:00–12:00"))
    slot.click()
    expect(tomorrow.get_by_role("button", name=re.compile(r"10:00–12:00, booked by you"))).to_be_visible(timeout=8000)
    assert php(f'echo \\DB::fetch("SELECT COUNT(*) n FROM rider_shifts WHERE rider_id={rid}")["n"];') == "1"
    # profile: level, automatic accept, licence, help
    rp.get_by_role("button", name="Profile").click()
    expect(rp.locator(".card.level")).to_contain_text("Bronze rider")
    rp.get_by_label(re.compile("Automatic accept")).check()
    expect(rp.locator("#toast")).to_contain_text("Automatic accept is on")
    assert php(f'echo \\DB::fetch("SELECT auto_accept FROM riders WHERE user_id={rid}")["auto_accept"];') == "1"
    rp.get_by_label("Expiry date").fill("2031-05-30")
    rp.get_by_role("button", name="Save date").click()
    expect(rp.locator("#toast")).to_contain_text("Licence date saved")
    rp.get_by_label("Your message").fill("The seller is not at the pickup point")
    rp.get_by_role("button", name="Send to IQP").click()
    expect(rp.locator(".chat .msg.mine")).to_contain_text("The seller is not at the pickup point", timeout=8000)
    # staff answer in admin
    ac, ap = ctx(browser, SELLER_AT)
    php('\\DB::run("REPLACE INTO app_settings (setting_key,setting_value) VALUES (\'admin_2fa_required\',\'0\')");')   # about the Riders page, not 2FA
    login_api(ap, ADMIN)
    ap.goto(BASE + "/admin/riders.php", wait_until="domcontentloaded")
    expect(ap.locator("#help + table")).to_contain_text("The seller is not at the pickup point")
    ap.goto(BASE + f"/admin/riders.php?help={rid}#help", wait_until="domcontentloaded")
    ap.get_by_label("Reply").fill("We are calling the seller now")
    ap.get_by_role("button", name="Send reply").click()
    expect(ap.locator(".f.success")).to_contain_text("Reply sent")
    rp.reload(wait_until="networkidle")
    rp.get_by_role("button", name=re.compile("Profile")).click()
    expect(rp.locator(".chat .msg:not(.mine)")).to_contain_text("We are calling the seller now", timeout=8000)
    php('\\DB::run("DELETE FROM app_settings WHERE setting_key=\'admin_2fa_required\'");')
    for p in (rp, ap): assert not p.errors, p.errors
    rc.close(); ac.close()
    php('\\DB::run("DELETE FROM rider_shifts"); \\DB::run("UPDATE riders SET auto_accept=0, licence_expires=NULL");')


def test_busy_areas_rush_bonus_and_buyer_tip(browser, fixture_ids):
    f = fixture_ids; rid = make_rider("approved")
    ref = php(f'''$b = {f["buyer"]}; $s = {f["sellerA"]}; $pid = {f["products"]["sellerA"][0]};
        \\DB::run("REPLACE INTO app_settings (setting_key,setting_value) VALUES ('rider_rush_pct','25'),('rider_rush_hours','00-24')");
        $ref = "IQP-V157" . strtoupper(substr(md5(uniqid()), 0, 4));
        $oid = \\DB::insert("INSERT INTO orders (order_ref,buyer_id,subtotal,shipping_cost,total,status,payment_status) VALUES (?,?,25000,1500,26500,'processing','paid')", [$ref, $b]);
        \\DB::run("INSERT INTO order_items (order_id,product_id,seller_id,product_name,unit,qty,price,subtotal) VALUES (?,?,?,'Peppers','bag',1,25000,25000)", [$oid, $pid, $s]);
        \\DB::run("INSERT INTO rider_jobs (order_id,seller_id,status,pickup_lat,pickup_lng,pickup_address,drop_lat,drop_lng,km,fee,created_at,ready_at,open_to_all) VALUES (?,?,'open',7.4352,3.9133,'Bodija Market',7.39,3.896,6.5,1500,NOW() - INTERVAL 5 MINUTE,NOW() - INTERVAL 5 MINUTE,1)", [$oid, $s]);
        \\IqpBox\\Services\\WalletService::credit($b, 5000, "topup", "V157-" . uniqid());
        echo $ref;''')
    rc, rp = ctx(browser, SELLER_AT, mobile=True)
    rider_login(rp, RIDER)
    php(f'\\DB::run("UPDATE riders SET online=1, lat=7.4352, lng=3.9133, loc_at=NOW() WHERE user_id={rid}");')
    rp.reload(wait_until="networkidle")
    expect(rp.locator(".rush")).to_contain_text("IQP adds 25%")
    card = rp.locator("article.card.order").first
    expect(card).to_contain_text("₦1,875", timeout=10000)   # 1,500 + 25% rush bonus
    expect(card).to_contain_text("incl. ₦375 rush bonus")
    expect(rp.get_by_role("button", name="🔥 Busy areas")).to_have_attribute("aria-pressed", "true")
    # the delivery is done (set directly); the buyer tips ₦500 and the rider sees it
    php(f'''$j = \\DB::fetch("SELECT j.id FROM rider_jobs j JOIN orders o ON o.id=j.order_id WHERE o.order_ref=?", ["{ref}"]);
        \\DB::run("UPDATE rider_jobs SET rider_id={rid}, status='delivered', accepted_at=NOW(), picked_up_at=NOW(), delivered_at=NOW(), earned_at=NOW() WHERE id=?", [$j["id"]]);
        \\DB::run("UPDATE orders SET status='delivered' WHERE order_ref=?", ["{ref}"]);''')
    bc, bp = ctx(browser, SELLER_AT); login_api(bp, BUYER)
    bp.goto(BASE + "/orders/" + ref, wait_until="networkidle")
    tip = bp.locator("[data-rider=tip]")
    tip.get_by_role("radio", name="₦500").click()
    bp.once("dialog", lambda d: d.accept())
    tip.get_by_role("button", name="Tip ₦500").click()
    expect(bp.locator("[data-rider=order]")).to_contain_text("You tipped Ronke ₦500", timeout=10000)
    # v15.9: the seller's view of the same order says the buyer tipped (not "you")
    sc, sp = ctx(browser, SELLER_AT); login_api(sp, "t-sellera@test.local")
    sp.goto(BASE + "/orders/" + ref, wait_until="networkidle")
    expect(sp.locator("[data-rider=order]")).to_contain_text("The buyer tipped Ronke ₦500")
    sc.close()
    rp.get_by_role("button", name="Earnings").click()
    expect(rp.locator(".list")).to_contain_text("+₦500 tip", timeout=10000)
    for p in (rp, bp): assert not p.errors, p.errors
    rc.close(); bc.close()
    php('\\DB::run("REPLACE INTO app_settings (setting_key,setting_value) VALUES (\'rider_rush_pct\',\'0\')");')
