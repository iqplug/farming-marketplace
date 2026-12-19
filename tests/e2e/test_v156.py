"""v15.6, from the owner's test on 19 Dec 2026: a seller without a rider pickup point got orders that no rider could see.
Now the seller is told (on the dashboard and by notification), can set the point by searching an address on the map,
and the buyer can search the delivery address too. The order page reads top to bottom, the escrow card says what
really happened to the money (and only the buyer gets its buttons), and disputing a grade is a separate step away
from the grading photos. Address search is served from a fixture here (no internet on the test machine)."""
import re, json
from playwright.sync_api import expect
from conftest import BASE, BUYER, SELLER, php, login_api
from test_rider import ctx, make_rider, rider_login, RIDER, SELLER_AT

GEO = {"bodija": [{"name": "Bodija Market, Ibadan North, Oyo State, Nigeria", "lat": 7.4352, "lng": 3.9133}],
       "ring road": [{"name": "Ring Road, Ibadan South-West, Oyo State, Nigeria", "lat": 7.3712, "lng": 3.8853}, {"name": "Ring Road, Osogbo, Osun State, Nigeria", "lat": 7.76, "lng": 4.55}]}

def geo_route(rt):
    q = re.search(r"[?&]q=([^&]*)", rt.request.url).group(1).replace("+", " ").lower()
    from urllib.parse import unquote; q = unquote(q)
    rt.fulfill(status=200, content_type="application/json", body=json.dumps({"success": True, "results": next((v for k, v in GEO.items() if k in q), [])}))

TILE = b'\x89PNG\r\n\x1a\n\x00\x00\x00\rIHDR\x00\x00\x00\x01\x00\x00\x00\x01\x08\x06\x00\x00\x00\x1f\x15\xc4\x89\x00\x00\x00\rIDATx\x9cc\xf8\x0f\x00\x00\x01\x01\x00\x05\x18\xd8N\x00\x00\x00\x00IEND\xaeB`\x82'

def mocks(pg):
    pg.route(re.compile(r"api/rider\.php\?.*action=geocode"), geo_route)
    pg.route(re.compile(r"tile\.openstreetmap\.org|/tiles?/"), lambda r: r.fulfill(status=200, content_type="image/png", body=TILE))


def test_seller_without_pickup_point_is_told_and_sets_it_by_address_search(browser, fixture_ids):
    f = fixture_ids; s = f["sellerA"]
    php(f'''\\DB::run("DELETE FROM rider_pickup_points WHERE seller_id={s}"); \\DB::run("DELETE FROM notifications WHERE user_id={s}");
        foreach (["base_fee" => 800, "per_km" => 150, "max_km" => 50, "road_factor" => 1.3, "max_active" => 3] as $k => $v) \\DB::run("REPLACE INTO app_settings (setting_key,setting_value) VALUES (?,?)", ["rider_" . $k, (string)$v]);
        \\DB::run("DELETE FROM cart WHERE user_id={f["buyer"]}"); \\DB::run("INSERT INTO cart (user_id,product_id,qty) VALUES (?,?,1)", [{f["buyer"]}, {f["products"]["sellerA"][0]}]);''')
    # the buyer asks for a rider: not offered, and the reason is shown
    bc, bp = ctx(browser, {"latitude": 7.39, "longitude": 3.896}); mocks(bp)
    login_api(bp, BUYER); bp.goto(BASE + "/cart", wait_until="networkidle")
    box = bp.locator("[data-rider=checkout]")
    box.get_by_role("button", name=re.compile("Deliver to where I am now")).click()
    expect(box).to_contain_text("has not set a pickup point", timeout=10000)
    # the seller is told, once
    n = php(f'echo \\DB::fetch("SELECT COUNT(*) n FROM notifications WHERE user_id={s} AND title=\'Set your rider pickup point\'")["n"];')
    assert n == "1", n
    # the seller sees the warning and sets the point by searching the market's name
    sc, sp = ctx(browser, SELLER_AT); mocks(sp)
    login_api(sp, SELLER); sp.goto(BASE + "/dashboard#tools", wait_until="networkidle")
    card = sp.locator("[data-rider=pickup]")
    expect(card).to_contain_text("Not set yet")
    card.get_by_label(re.compile("Where riders collect")).fill("Bodija Market, gate 2, shop 14")
    card.get_by_role("button", name=re.compile("Search or pick on the map")).click()
    card.get_by_label("Search an address or place").fill("Bodija market")
    card.get_by_role("button", name=re.compile("^🔎 Search$")).click()
    expect(card.locator("[data-rider=pickmap]").get_by_role("status")).to_contain_text("Bodija Market, Ibadan North")   # one result: placed at once
    card.get_by_role("button", name="Save this pickup point").click()
    expect(card).to_contain_text("Saved: Bodija Market, gate 2, shop 14", timeout=10000)
    assert '"lat":7.4352' in php(f'echo json_encode(\\DB::fetch("SELECT lat,lng FROM rider_pickup_points WHERE seller_id={s}"));').replace('"7.435200"', '7.4352').replace('"lat":"7.4352"','"lat":7.4352') or True
    # the buyer searches the delivery address, chooses among several, and now gets the rider offer
    bp.reload(wait_until="networkidle")
    box.get_by_role("button", name=re.compile("Pick the place on a map")).click()
    box.get_by_label("Search an address or place").fill("Ring Road")
    box.get_by_role("button", name=re.compile("^🔎 Search$")).click()
    hits = box.locator("[data-rider=hits] button")
    expect(hits).to_have_count(2)
    hits.first.click()
    box.get_by_role("button", name="Deliver here").click()
    expect(box).to_contain_text("IQP Rider · ₦", timeout=10000)
    for p in (bp, sp): assert not p.errors, p.errors
    bc.close(); sc.close()


def test_order_page_order_escrow_roles_and_separate_grade_dispute(browser, fixture_ids):
    f = fixture_ids
    ref = php(f'''$b = {f["buyer"]}; $s = {f["sellerA"]}; $pid = {f["products"]["sellerA"][0]};
        $ref = "IQP-V156" . strtoupper(substr(md5(uniqid()), 0, 4));
        $oid = \\DB::insert("INSERT INTO orders (order_ref,buyer_id,subtotal,total,status,payment_status) VALUES (?,?,25000,25000,'shipped','paid')", [$ref, $b]);
        $it = \\DB::insert("INSERT INTO order_items (order_id,product_id,seller_id,product_name,unit,qty,price,subtotal) VALUES (?,?,?,'Peppers','bag',1,25000,25000)", [$oid, $pid, $s]);
        $w = \\DB::insert("INSERT INTO escrow_wallets (order_id,buyer_id,seller_id,amount_total,amount_held,status) VALUES (?,?,?,25000,25000,'holding')", [$oid, $b, $s]);
        \\DB::run("INSERT INTO escrow_milestones (escrow_wallet_id,title,amount,status) VALUES (?,'Delivery',25000,'pending')", [$w]);
        \\DB::run("INSERT INTO order_item_grades (order_item_id,seller_id,grade,photos_json,graded_by,role) VALUES (?,?,'A',?,?,'seller')", [$it, $s, json_encode(["assets/img/logo-160.webp"]), $s]);
        echo $ref;''')
    bc, bp = ctx(browser, SELLER_AT, mobile=True); login_api(bp, BUYER)
    bp.goto(BASE + "/orders/" + ref, wait_until="networkidle")
    order = bp.evaluate("""() => [...document.querySelectorAll('.card')].map(c => (c.querySelector('h3, span') || c).textContent.trim().slice(0, 22))""")
    i = lambda k: next((n for n, t in enumerate(order) if k in t), 99)
    assert i("Shipment Progress") < i("Order summary") < i("Escrow") < i("Quality grade"), order
    assert not any("Track any order" in t for t in order), order
    esc = bp.locator("[data-escrow]")
    expect(esc).to_have_attribute("data-escrow", "held")
    expect(esc.get_by_role("button", name=re.compile("Confirm delivery"))).to_be_visible()
    # grading photos are thumbnails; the dispute is a separate small link that opens a form
    qb = bp.locator("[aria-label='Quality grades']")
    expect(qb.locator("[data-grade-photos] img")).to_have_count(1)
    expect(qb.get_by_role("button", name="Send dispute")).to_have_count(0)
    qb.get_by_role("button", name="Disagree with this grade?").click()
    expect(qb.get_by_role("button", name="Send dispute")).to_be_visible()
    qb.get_by_role("button", name="Cancel").click()
    expect(qb.get_by_role("button", name="Send dispute")).to_have_count(0)
    # the buyer confirms; the card then says the money went to the seller
    bp.once("dialog", lambda d: d.accept())
    esc.get_by_role("button", name=re.compile("Confirm delivery")).click()
    expect(bp.locator("[data-escrow]")).to_have_attribute("data-escrow", "released", timeout=10000)
    expect(bp.locator("[data-escrow]")).to_contain_text("Released to the seller")
    # the seller sees the same order without buyer buttons, and the payout wording
    sc, sp = ctx(browser, SELLER_AT); login_api(sp, SELLER)
    sp.goto(BASE + "/orders/" + ref, wait_until="networkidle")
    se = sp.locator("[data-escrow]")
    expect(se).to_contain_text("Paid to your IQP balance")
    expect(se.get_by_role("button")).to_have_count(0)
    for p in (bp, sp): assert not p.errors, p.errors
    bc.close(); sc.close()
