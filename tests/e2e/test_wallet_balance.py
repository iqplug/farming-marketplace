"""v14.5: the dashboard shows the buyer's real naira wallet (topped up by scripts/credit_wallet.php or refunds)."""
import subprocess
from conftest import BASE, BUYER, ROOT, login_api, php

def wallet_of(email):
    return float(php(f'$u=\\DB::fetch("SELECT id FROM users WHERE email=?",["{email}"]); '
                     'echo (float)(\\DB::fetch("SELECT balance FROM user_wallets WHERE user_id=?",[$u["id"]])["balance"] ?? 0);'))

def credit(email, amount, note="e2e"):
    r = subprocess.run(["php", "scripts/credit_wallet.php", f"--email={email}", f"--amount={amount}", f"--note={note}"],
                       cwd=ROOT, capture_output=True, text=True)
    assert r.returncode == 0, r.stderr
    return r.stdout

def test_credit_script_records_a_wallet_transaction(fixture_ids):
    before = wallet_of(BUYER)
    out = credit(BUYER, 12345, "Bank transfer ref E2E-1")
    assert "OK" in out and wallet_of(BUYER) == before + 12345
    note = php('$u=\\DB::fetch("SELECT id FROM users WHERE email=?",["' + BUYER + '"]); '
               'echo \\DB::fetch("SELECT note FROM wallet_transactions WHERE user_id=? ORDER BY id DESC LIMIT 1",[$u["id"]])["note"] ?? "";')
    assert note == "Bank transfer ref E2E-1"

def test_dashboard_shows_the_real_wallet_balance(page, fixture_ids):
    credit(BUYER, 5000, "e2e top-up")
    bal = wallet_of(BUYER)
    shown = "₦" + (f"{bal:,.0f}" if bal == int(bal) else f"{bal:,.2f}")
    login_api(page, BUYER)
    page.goto(BASE + "/dashboard", wait_until="networkidle")
    card = page.locator("text=Wallet Balance").locator("xpath=..")
    assert shown in card.inner_text(), card.inner_text()
    page.goto(BASE + "/dashboard#wallet", wait_until="networkidle")
    page.wait_for_timeout(300)
    body = page.locator("main").inner_text()
    assert shown in body and "e2e top-up" in body, body[:600]

def expected_stats(email):
    import json
    return json.loads(php('$u=\\DB::fetch("SELECT id,role FROM users WHERE email=?",["' + email + '"]); $id=(int)$u["id"];'
        'if (in_array($u["role"],["farmer","wholesaler","seller"],true)) {'
        ' $r=\\DB::fetch("SELECT COUNT(DISTINCT o.id) n, COALESCE(SUM(i.subtotal),0) t FROM order_items i JOIN orders o ON o.id=i.order_id WHERE i.seller_id=?",[$id]);'
        ' $p=\\DB::fetch("SELECT COALESCE(SUM(i.subtotal),0) t FROM order_items i JOIN orders o ON o.id=i.order_id WHERE i.seller_id=? AND o.payment_status=\'paid\'",[$id]);'
        '} else {'
        ' $r=\\DB::fetch("SELECT COUNT(*) n FROM orders WHERE buyer_id=?",[$id]);'
        ' $p=\\DB::fetch("SELECT COALESCE(SUM(total),0) t FROM orders WHERE buyer_id=? AND payment_status=\'paid\'",[$id]);'
        '} echo json_encode(["n"=>(int)$r["n"],"t"=>(float)$p["t"]]);'))

def card(page, label):
    return page.locator(f"text={label}").first.locator("xpath=..").inner_text()

def money(x):
    return "₦" + (f"{x:,.0f}" if x == int(x) else f"{x:,.2f}")

def test_buyer_cards_show_all_orders_and_money_spent(page, fixture_ids):
    st = expected_stats(BUYER)
    assert st["n"] > 50, "fixture should have more than one page of orders"
    login_api(page, BUYER)
    page.goto(BASE + "/dashboard", wait_until="networkidle"); page.wait_for_timeout(300)
    assert f"{st['n']:,}" in card(page, "Total Orders")
    assert money(st["t"]) in card(page, "Total spent")
    assert page.locator("text=Total Sales").count() == 0

def test_seller_cards_show_paid_sales(page, fixture_ids):
    from conftest import SELLER
    st = expected_stats(SELLER)
    login_api(page, SELLER)
    page.goto(BASE + "/dashboard", wait_until="networkidle"); page.wait_for_timeout(300)
    assert f"{st['n']:,}" in card(page, "Total Orders")
    assert money(st["t"]) in card(page, "Paid sales")
