#!/usr/bin/env python3
"""v15.18 Farm World (owner's request, 30 Dec 2026): sellers can claim Grand Market stalls on the square-stall terms; a
claimed one shows the seller's name board and real products and opens the stall panel; a free one shows "Open stall"
and opens the claim panel; the gate has today's prices and a ticker of real sales; the market is busier.
Needs a seller stall at Grand Market slot 12 of Ibadan (the script claims one with the local test seller).
Usage: python3 tests/world_v1518_ui.py http://127.0.0.1:8110"""
import subprocess, sys
from playwright.sync_api import sync_playwright
B = (sys.argv[1] if len(sys.argv) > 1 else 'http://127.0.0.1:8110').rstrip('/')
fails = []
def check(name, ok, detail=''):
    print(('PASS ' if ok else 'FAIL ') + name + ('' if ok else '  ' + str(detail)[:400])); ok or fails.append(name)
subprocess.run(['php', '-r', '''require "config/helpers.php"; require "tests/php/TestCase.php"; $f = t_db_reset_fixture(); $w = new IqpBox\\Services\\WorldService();
  $g = $w->city("ibadan")["grand"]; DB::run("DELETE FROM world_stalls WHERE market_id=? AND seller_id=?", [$g["id"], $f["sellerA"]]);
  $w->claimStall(DB::fetch("SELECT * FROM users WHERE id=?", [$f["sellerA"]]), (int)$g["id"], 12, "Amaka Fresh Peppers");'''], check=True)
READY = "() => !document.getElementById('loading') || document.getElementById('loading').classList.contains('off')"
ARGS = ['--use-gl=angle', '--use-angle=swiftshader', '--enable-unsafe-swiftshader', '--ignore-gpu-blocklist']
with sync_playwright() as p:
    b = p.chromium.launch(args=ARGS); pg = b.new_page(viewport={'width': 1280, 'height': 720}); errs = []; pg.on('pageerror', lambda e: errs.append(str(e)))
    pg.goto(B + '/world/?hour=11&q=low&notour#ibadan'); pg.wait_for_function(READY, timeout=300000); pg.wait_for_timeout(800)
    r = pg.evaluate("""() => { const Bd = FW.build, R = Bd.grandSellers, c = FW.S.city;
        return { drawn: Bd.grandCount, server: c.grand && c.grand.slots, sellers: R ? R.bySlot.size : 0, cards: R ? R.cards.length : 0,
                 inMarkets: c.markets.some(m => m.kind === 'grand'), crowd: FW.life.crowd.n, ticker: !!Bd.ticker }; }""")
    check('the server and the 3D market count the same stalls', r['drawn'] == r['server'], r)
    check('the claimed stall is drawn with its products', r['sellers'] >= 1 and r['cards'] >= 1, r)
    check('the Grand Market is not listed as an ordinary market', not r['inMarkets'], r)
    check('busier: at least 240 shoppers and a sales ticker at the gate', r['crowd'] >= 240 and r['ticker'], r)
    def at(slot):
        return pg.evaluate("""(slot) => { const q = FW.build.grandSlots[slot]; FW.S.me.x = q.x; FW.S.me.z = q.zc + q.side * 5.0; FW.build.grandUpdate();
            const R = FW.build.grandSellers, pk = R.hit.userData.pick; return { slot: pk.slot, name: pk.name, open: R.open.visible }; }""", slot)
    a = at(12)
    check('at the claimed stall: its name, no "open" label', a['slot'] == 12 and a['name'] == 'Amaka Fresh Peppers' and not a['open'], a)
    pg.keyboard.press('KeyF'); pg.wait_for_timeout(2500); txt = pg.locator('#side').inner_text()
    check('F opens the seller\'s stall panel', 'Amaka Fresh Peppers' in txt and 'Products' in txt and 'null' not in txt, txt[:300])
    o = at(20)
    check('at a free stall: "Open stall" label and tap target', o['slot'] == 20 and o['open'], o)
    pg.keyboard.press('Escape'); pg.wait_for_timeout(300); pg.keyboard.press('KeyF'); pg.wait_for_timeout(1500); txt = pg.locator('#side').inner_text()
    check('F opens the claim panel, named for the Grand Market', 'Open stall' in txt and 'Grand Market' in txt and 'stall 21' in txt, txt[:300])
    check('no script errors', not errs, errs[:3])
    b.close()
print(('%d FAILED: ' % len(fails) + '; '.join(fails)) if fails else 'ALL PASS'); sys.exit(1 if fails else 0)
