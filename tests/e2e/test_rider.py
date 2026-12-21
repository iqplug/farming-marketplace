"""v15.0 IQP Rider, end to end in real browsers: the seller sets a pickup point, the buyer pays for a rider at checkout,
an approved rider takes the delivery in the /rider app, collects with the seller's pickup code and delivers with the
buyer's handover code, and the fee shows in the rider's earnings. Locations are fixed with the browser's geolocation."""
import re
from playwright.sync_api import expect
from conftest import BASE, BUYER, SELLER, PASS, php, login_api, mailed_code

# v15.1: the rider app runs on its own host (rider.iqpbox.com). Locally *.localhost reaches this machine.
RBASE = BASE.replace("://127.0.0.1", "://rider.localhost").replace("://localhost", "://rider.localhost")


def rider_login(pg, email):
    """Sign in through the rider app's own form (its host has its own session). v15.3: a new device enters the
    emailed sign-in code, read from the test mailbox."""
    import time
    pg.goto(RBASE + "/", wait_until="networkidle")
    pg.get_by_label("Email").fill(email); pg.get_by_label("Password").fill(PASS)
    t0 = time.time()
    pg.get_by_role("button", name="Sign in").click()
    code = pg.locator("#lcode")
    try: code.wait_for(timeout=4000)
    except Exception: return
    code.fill(mailed_code(email, t0))
    pg.get_by_role("button", name="Sign in").click()
    code.wait_for(state="detached", timeout=10000)

SELLER_AT = {"latitude": 7.4352, "longitude": 3.9133}   # Bodija, Ibadan
BUYER_AT = {"latitude": 7.3900, "longitude": 3.8960}    # about 5 km away
RIDER = "t-rider@test.local"


def ctx(browser, where, mobile=False):
    c = browser.new_context(viewport={"width": 390, "height": 844} if mobile else {"width": 1280, "height": 900},
                            geolocation=where, permissions=["geolocation"], is_mobile=mobile, has_touch=mobile)
    pg = c.new_page(); pg.errors = []; pg.on("pageerror", lambda e: pg.errors.append(str(e)))
    return c, pg


def make_rider(status="approved"):
    return int(php(f'''$p = password_hash("{PASS}", PASSWORD_BCRYPT, ["cost" => 4]);
        $r = \\DB::fetch("SELECT id FROM users WHERE email='{RIDER}'");
        $id = $r ? (int)$r["id"] : (int)\\DB::insert("INSERT INTO users (name,email,password,role,status,verified,phone) VALUES ('Ronke Rider','{RIDER}',?,'buyer','active',1,'08031112222')", [$p]);
        \\DB::run("UPDATE users SET password=?, phone='+2348031112222', phone_verified_at=NOW() WHERE id=?", [$p, $id]);
        \\DB::run("UPDATE rider_jobs SET rider_id=NULL WHERE rider_id=?", [$id]); \\DB::run("DELETE FROM riders WHERE user_id=?", [$id]);
        if ("{status}" !== "none") \\DB::run("INSERT INTO riders (user_id,status,nin_enc,nin_last4,id_photo,selfie,vehicle,plate,state) VALUES (?,'{status}','x','1234','a.jpg','b.jpg','bike','OY-123AB','Oyo')", [$id]);
        echo $id;'''))


def test_visitor_sees_what_iqp_rider_is_and_how_to_sign_in(browser, fixture_ids):
    c, pg = ctx(browser, BUYER_AT, mobile=True)
    pg.goto(RBASE + "/", wait_until="networkidle")
    expect(pg.get_by_role("heading", level=1)).to_contain_text("Get paid for every trip")
    expect(pg.get_by_role("button", name="Sign in")).to_be_visible()
    # a deep link on the rider host is the rider app too, with its own manifest scope and worker
    pg.goto(RBASE + "/some/old/link", wait_until="networkidle")
    expect(pg.get_by_role("heading", level=1)).to_contain_text("Get paid for every trip")
    assert pg.evaluate("fetch('/manifest.webmanifest').then(r => r.json()).then(m => m.scope + '|' + m.name)") == "/|IQP Rider"
    pg.get_by_role("button", name="Sign in").click()
    expect(pg.get_by_role("alert")).to_contain_text("Enter your email and password")
    assert not pg.errors, pg.errors
    c.close()


def test_signing_in_on_the_rider_app_and_applying(browser, fixture_ids):
    make_rider("none")
    php('\\DB::run("UPDATE users SET phone_verified_at=NULL WHERE email=?", ["%s"]);' % RIDER)
    c, pg = ctx(browser, BUYER_AT, mobile=True)
    php('\\DB::run("DELETE FROM rate_limits");')
    pg.goto(RBASE + "/", wait_until="networkidle")
    pg.get_by_label("Email").fill(RIDER); pg.get_by_label("Password").fill("wrong-password")
    pg.get_by_role("button", name="Sign in").click()
    expect(pg.get_by_role("alert")).to_contain_text("Invalid email or password")
    import time
    t0 = time.time()
    pg.get_by_label("Password").fill(PASS); pg.get_by_role("button", name="Sign in").click()
    # v15.3: a new phone enters the emailed sign-in code
    expect(pg.get_by_role("heading", name=re.compile("Check it's you"))).to_be_visible(timeout=10000)
    expect(pg.get_by_label("Remember this phone for 30 days")).to_be_checked()
    pg.locator("#lcode").fill(mailed_code(RIDER, t0)); pg.get_by_role("button", name="Sign in").click()
    # phone confirmation happens in the app when SMS is set up; otherwise the form shows straight away
    phone = pg.get_by_role("heading", name="Confirm your phone number")
    form = pg.get_by_role("heading", name="Become an IQP Rider")
    expect(phone.or_(form)).to_be_visible(timeout=10000)
    if phone.is_visible():
        php('\\DB::run("UPDATE users SET phone=\'+2348031112222\', phone_verified_at=NOW() WHERE email=?", ["%s"]);' % RIDER)
        pg.reload(wait_until="networkidle")
    expect(form).to_be_visible(timeout=10000)
    # the form says what is missing instead of sending a half-filled application
    pg.get_by_label("NIN number").fill("123")
    pg.get_by_role("button", name="Send my application").click()
    expect(pg.get_by_role("alert")).to_contain_text("NIN number (11 digits)")
    # v15.11: an international passport (or licence, voter's card, another country's ID) instead
    pg.get_by_label("ID you will show").select_option("passport")
    expect(pg.get_by_label("International passport number")).to_be_visible()
    pg.get_by_label("International passport number").fill("A1")
    pg.get_by_role("button", name="Send my application").click()
    expect(pg.get_by_role("alert")).to_contain_text("International passport number (For example A12345678)")
    c.close()


def test_full_delivery_seller_buyer_rider(browser, fixture_ids):
    f = fixture_ids; rid = make_rider("approved")
    php(f'''\\DB::run("DELETE FROM rider_pickup_points WHERE seller_id={f["sellerA"]}");
        foreach (["base_fee" => 800, "per_km" => 150, "max_km" => 50, "road_factor" => 1.3, "max_active" => 3] as $k => $v) \\DB::run("REPLACE INTO app_settings (setting_key,setting_value) VALUES (?,?)", ["rider_" . $k, (string)$v]);
        \\DB::run("DELETE FROM cart WHERE user_id={f["buyer"]}"); \\DB::run("INSERT INTO cart (user_id,product_id,qty) VALUES (?,?,1)", [{f["buyer"]}, {f["products"]["sellerA"][0]}]);
        \\IqpBox\\Services\\WalletService::credit({f["buyer"]}, 200000, "topup", "RIDER-E2E-" . uniqid());''')

    # 1. the seller sets the pickup point where they stand
    sc, sp = ctx(browser, SELLER_AT)
    login_api(sp, SELLER)
    sp.goto(BASE + "/dashboard#tools", wait_until="networkidle")
    card = sp.locator("[data-rider=pickup]")
    card.get_by_label(re.compile("Where riders collect")).fill("Bodija Market, gate 2, shop 14")
    card.get_by_role("button", name=re.compile("I am at the pickup point now")).click()   # v15.6: one tap saves it
    expect(card.get_by_role("status")).to_contain_text("Buyers near you can now choose IQP Rider")

    # 2. the buyer chooses a rider at checkout and pays from the wallet
    bc, bp = ctx(browser, BUYER_AT)
    login_api(bp, BUYER)
    bp.goto(BASE + "/cart", wait_until="networkidle")
    bp.get_by_label("Delivery Address").fill("12 Ring Road, Ibadan")
    box = bp.locator("[data-rider=checkout]")
    box.get_by_role("button", name=re.compile("Deliver to where I am now")).click()
    expect(box).to_contain_text("IQP Rider · ₦")
    expect(bp.get_by_text("IQP Rider delivery")).to_be_visible()
    bp.get_by_role("button", name=re.compile("Place Order")).click()
    bp.wait_for_url(re.compile(r"/orders/"), timeout=20000)
    ref = bp.url.rstrip("/").split("/")[-1]
    row = php(f'$o = \\DB::fetch("SELECT o.payment_status, o.shipping_cost, j.fee, j.status FROM orders o JOIN rider_jobs j ON j.order_id=o.id WHERE o.order_ref=?", ["{ref}"]); echo json_encode($o);')
    assert '"payment_status":"paid"' in row and '"status":"open"' in row, row
    expect(bp.locator("[data-rider=order]")).to_contain_text("The seller is packing", timeout=10000)
    # 2b. v15.8: the seller packs and taps Ready for pickup; only then are riders offered the delivery
    sp.goto(BASE + "/orders/" + ref, wait_until="networkidle")
    sp.locator("[data-rider=dispatch]").get_by_role("button", name=re.compile("Ready for pickup")).click()
    expect(sp.locator("[data-rider=dispatch]")).to_contain_text("Searching for riders within", timeout=10000)

    # 3. the rider goes online, sees the job (no buyer details yet) and takes it
    rc, rp = ctx(browser, SELLER_AT, mobile=True)
    rider_login(rp, RIDER)
    rp.get_by_role("button", name="Go online").click()
    card = rp.locator(".card", has_text="Test sellerA item 0").first
    expect(card).to_be_visible(timeout=10000)
    assert "Ring Road" not in card.inner_text()
    card.get_by_role("button", name=re.compile(r"^Accept( delivery)?$")).click()   # an offer to this rider, or open to all
    expect(rp.get_by_text("Bodija Market, gate 2, shop 14")).to_be_visible(timeout=10000)

    # 4. the seller reads the pickup code; the rider enters it
    sp.goto(BASE + "/orders/" + ref, wait_until="networkidle")
    panel = sp.locator("[data-rider=order]")
    expect(panel).to_contain_text("Pickup code for the rider", timeout=10000)
    code = re.search(r"\b(\d{4})\b", panel.inner_text().split("Pickup code for the rider")[1]).group(1)
    rp.get_by_label("Seller's pickup code").fill("0000" if code != "0000" else "1111")
    rp.get_by_role("button", name="I collected the goods").click()
    expect(rp.get_by_role("alert").first).to_contain_text("Wrong pickup code")
    rp.get_by_label("Seller's pickup code").fill(code)
    rp.get_by_role("button", name="I collected the goods").click()
    expect(rp.get_by_text("12 Ring Road, Ibadan")).to_be_visible(timeout=10000)   # the buyer's address only now

    # 4b. the buyer now sees the rider live on a map, with about how long they will take
    bp.reload(wait_until="networkidle")
    expect(bp.locator("[data-rider=map]")).to_contain_text(re.compile(r"is about \d+ min away"), timeout=20000)
    expect(bp.locator("[data-rider=map] .leaflet-container")).to_be_visible()

    # 5. at the door: the buyer's 6-digit code delivers and pays the rider
    bp.reload(wait_until="networkidle")
    hcode = bp.locator("[data-handover-code]").inner_text().strip()
    rp.get_by_label("Buyer's 6-digit code").fill(hcode)
    rp.get_by_role("button", name="Delivered", exact=True).click()
    expect(rp.get_by_text("You can withdraw")).to_be_visible(timeout=15000)
    fee = float(php(f'echo \\DB::fetch("SELECT j.fee FROM rider_jobs j JOIN orders o ON o.id=j.order_id WHERE o.order_ref=?", ["{ref}"])["fee"];'))
    expect(rp.locator(".big")).to_contain_text(f"₦{fee:,.0f}".replace(".0", ""))
    assert php(f'echo \\DB::fetch("SELECT status FROM orders WHERE order_ref=?", ["{ref}"])["status"];') == "delivered"
    bp.reload(wait_until="networkidle")
    expect(bp.locator("[data-rider=order]")).to_contain_text("Delivered")
    # 6. the buyer rates the rider; the rider sees it
    bp.get_by_role("radio", name="5 stars").click()
    bp.get_by_label("Comment for the rider (optional)").fill("Quick and careful")
    bp.get_by_role("button", name="Send rating").click()
    expect(bp.locator("[data-rider=order]")).to_contain_text("You rated Ronke ★★★★★")
    rp.get_by_role("button", name="Profile").click()
    expect(rp.get_by_text("“Quick and careful”").first).to_be_visible(timeout=10000)
    for p in (sp, bp, rp): assert not p.errors, p.errors
    for c in (sc, bc, rc): c.close()


def test_admin_sees_applications_and_can_send_one_back(page, fixture_ids):
    make_rider("applied")
    # this test is about the Riders page, not two-step sign-in: switch the admin 2FA requirement off for it, then restore
    before = php('echo (\\DB::fetch("SELECT setting_value v FROM app_settings WHERE setting_key=\'admin_2fa_required\'") ?: [])["v"] ?? "";')
    php('\\DB::run("REPLACE INTO app_settings (setting_key,setting_value) VALUES (\'admin_2fa_required\',\'0\')");')
    try:
        login_api(page, "t-admin@test.local")
        page.goto(BASE + "/admin/riders.php", wait_until="networkidle")
        card = page.locator(".c", has_text="Ronke Rider")
        expect(card).to_contain_text("NIN ending 1234")
        card.get_by_label("Reason").fill("The selfie is blurred")
        card.get_by_role("button", name="Send back").click()
        expect(page.locator(".f.success")).to_contain_text("Sent back")
    finally:
        php('\\DB::run("DELETE FROM app_settings WHERE setting_key=\'admin_2fa_required\'");' if before == "" else
            '\\DB::run("REPLACE INTO app_settings (setting_key,setting_value) VALUES (\'admin_2fa_required\',?)", ["%s"]);' % before)
    assert php(f'echo \\DB::fetch("SELECT r.status FROM riders r JOIN users u ON u.id=r.user_id WHERE u.email=\'{RIDER}\'")["status"];') == "rejected"


def test_new_rider_creates_an_account_inside_the_rider_app(browser, fixture_ids):
    """v15.3 (owner, 18 Dec): sign-up happens on rider.iqpbox.com itself, not on iqpbox.com/register."""
    import uuid
    email = "t-newrider-%s@test.local" % uuid.uuid4().hex[:8]
    php('\\DB::run("DELETE FROM rate_limits");')
    c, pg = ctx(browser, BUYER_AT, mobile=True)
    pg.goto(RBASE + "/", wait_until="networkidle")
    pg.get_by_role("button", name="New rider? Create your account").click()
    form = pg.locator("[data-rider=join]")
    expect(form).to_be_visible()
    assert "iqpbox.com/register" not in pg.content() and pg.url.startswith(RBASE)
    form.get_by_role("button", name="Create my account").click()
    expect(pg.get_by_role("alert")).to_contain_text("Enter your full name")
    form.get_by_label("Full name (as on your ID)").fill("Tunde New Rider")
    form.get_by_label("Email").fill(email)
    form.get_by_label("Phone number (Nigeria)").fill("0803 555 0199")
    form.get_by_label("Password", exact=True).fill("RiderPass123")
    form.get_by_label("Password again").fill("RiderPass123")
    form.get_by_role("checkbox").check()
    form.get_by_role("button", name="Create my account").click()
    # signed in: next is the phone code (when texts are set up) or the rider application
    phone = pg.get_by_role("heading", name="Confirm your phone number")
    apply = pg.get_by_role("heading", name="Become an IQP Rider")
    expect(phone.or_(apply)).to_be_visible(timeout=10000)
    row = php(f'echo json_encode(\\DB::fetch("SELECT role, phone, terms_version FROM users WHERE email=?", ["{email}"]));')
    assert '"role":"buyer"' in row and '+234803' in row and '"terms_version":"' in row, row
    assert not pg.errors, pg.errors
    php(f'\\DB::run("DELETE FROM users WHERE email=?", ["{email}"]);')
    c.close()


def test_rider_can_confirm_phone_later_and_staff_can_confirm_it(browser, fixture_ids):
    """v15.3 (owner, 18 Dec): texts are not working yet, so a rider carries on without the code, applies and sees the
    app; going online waits until the phone is confirmed, here by IQP staff who called the number."""
    make_rider("none")
    php('\\DB::run("UPDATE users SET phone=\'+2348031112222\', phone_verified_at=NULL WHERE email=?", ["%s"]); \\DB::run("DELETE FROM rate_limits");' % RIDER)
    c, pg = ctx(browser, SELLER_AT, mobile=True)
    rider_login(pg, RIDER)
    # texts may or may not be set up on this machine: either way the rider can carry on
    later = pg.get_by_role("button", name="Confirm later and continue")
    expect(later).to_be_visible(timeout=10000)
    later.click()
    expect(pg.get_by_role("heading", name="Become an IQP Rider")).to_be_visible()
    # staff approve the documents; the phone is still not confirmed
    php('\\DB::run("UPDATE riders r JOIN users u ON u.id=r.user_id SET r.status=\'approved\' WHERE u.email=?", ["%s"]) ?: \\DB::run("INSERT INTO riders (user_id,status,nin_enc,nin_last4,id_photo,selfie,vehicle,state) SELECT id,\'approved\',\'x\',\'1234\',\'a.jpg\',\'b.jpg\',\'bike\',\'Oyo\' FROM users WHERE email=?", ["%s"]);' % (RIDER, RIDER))
    pg.reload(wait_until="networkidle")
    note = pg.locator("[data-rider=phone-note]")
    expect(note).to_contain_text("Confirm your phone to start deliveries", timeout=10000)
    assert pg.get_by_role("button", name="Go online").count() == 0
    # the server refuses going online too, whatever the page does
    r = pg.evaluate("async () => { const me = await (await fetch('/api/auth.php?action=me')).json(); const fd = new FormData(); fd.append('action','online'); fd.append('online','1'); fd.append('csrf_token', me.csrf_token); return (await (await fetch('/api/rider.php', { method: 'POST', body: fd })).json()).message; }")
    assert "Confirm your phone" in r, r
    # IQP staff call the rider and mark the phone confirmed
    rid = int(php('echo \\DB::fetch("SELECT id FROM users WHERE email=?", ["%s"])["id"];' % RIDER))
    php('\\IqpBox\\Services\\RiderService::staffConfirmPhone(1, %d);' % rid)
    pg.reload(wait_until="networkidle")
    expect(pg.get_by_role("button", name="Go online")).to_be_visible(timeout=10000)
    assert pg.locator("[data-rider=phone-note]").count() == 0
    assert not pg.errors, pg.errors
    c.close()
