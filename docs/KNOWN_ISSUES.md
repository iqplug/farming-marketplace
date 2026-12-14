# Known issues

## v14.3 (cassava to gari story)
- The 3D story was tested in headless Chromium with software rendering only. It has not been tried on real phones or
  on Safari/Firefox; check frame rate on a mid-range Android phone after "View in 3D".
- The YouTube video given as a reference could not be opened from the build machine, so the scenes follow IITA's
  illustrated guide rather than that video.

## v14.2 (whole-engine scan)
- The sweep checks what the code exposes; it cannot judge business rules nobody wrote down (for example, who should see a booked haulage load's hauler phone: today the poster does, which looks intended).
- JSON-only fields deeper than the top level are not checked by the list-value guard; the agent's `context` and `image` are read as lists on purpose.

## v14.1 (checkup fixes)
- The admin area still allows inline scripts (`'unsafe-inline'`), because its pages use inline scripts and onclick attributes. Moving them out is a larger change.
- `tests/e2e` runs locally through `tests/run_all.sh`, not in GitHub Actions: it needs Apache with the site's `.htaccess`, which the current workflow does not set up.
- Screen readers (NVDA, TalkBack) and real phones were not tested; the checks are automated (axe-core) and keyboard-only.

## v14 (phases 1 to 4)
- **The assistant has not been run against the real Anthropic API.** Every test replaces the API with a fake answer. Before telling customers, ask it a few real questions yourself (a price, a harvest month, "where is my order", a photo) with your key set. Web search must also be switched on for your organisation in the Anthropic Console, or searches fail (the assistant then answers without them).
- **Costs**: each question can make up to 6 calls to the API (tool rounds) and up to 3 web searches. Admin → 🤖 AI shows tokens and searches per day; the cost shown is only an estimate from prices you type in. Start with low daily limits.
- **AI answers can be wrong.** Photo diagnosis is a best guess; the assistant is told to say how sure it is and to suggest an extension officer, and never to give a chemical dose beyond the label.
- **Voice input** depends on the browser (Chrome on Android works best). Yorùbá, Hausa and Igbo recognition may not be offered; the person is told to type instead.
- **OpenStreetMap import** has been tested only with recorded answers, not against the live Overpass service, which can be busy or slow. Imported markets stay "to be confirmed" until staff verify them. Many Nigerian towns have few named marketplaces mapped, so a city may get fewer than 50.
- **Export rules** start "not yet checked": they were written from the listed official sources but no IQP staff member has checked them. Rules change; staff should check each before relying on it.
- **Farm World**: the route line is a straight dashed line to the destination, not along the roads. District markets far away are shown as plain roofs until you walk near. The glTF/Draco model pipeline from the v14 prompt is not built; buildings are still made in code. Draw calls were measured in a software renderer (under 300), not on a real low-end phone.
- **The arrival shot** is skipped in automated browsers, so it is checked only with `?cine=1`.

## v13 (phases A, B and C)
- **Phase D is not built** (voice ordering, AI guide, headset mode, warehouse receipts). The v13 prompt gates it on 60 days of live results: at least 20 orders and at least 10% of them through Farm World (Admin → 📈 Farm World results).
- **Gifts paid by card abroad** go through Flutterwave in USD, GBP, EUR or CAD. Tested with recorded Flutterwave answers, not with a real foreign card. The recipient's handover code goes by SMS only when SMS sending is set up; otherwise the giver sees it on the order page and must pass it on.
- **Languages** (Pidgin, Yoruba, Hausa, Igbo) are drafts written without a native speaker and cover only the main buttons. They show "(draft)" until ticked in Admin → Languages.
- **Partner webhooks** are tested against a local test receiver only; no partner has connected yet.
- **Field agents**: farmers' phone codes need SMS sending; without it the agent records the farmer's spoken consent only. Commission is a report for staff to pay by hand.
- **Harvest calendar** starts with 4 FAO GIEWS entries for Nigeria (main-season maize in the south, millet and sorghum in the north, rice). Other crops show nothing until staff add an entry with a source.
- **Export-ready** means IQP staff looked at the documents a seller uploaded. IQP does not ship abroad or clear customs.
- **Farm visit** in Farm World is a small scene of the seller's own photos, not a 3D model of the farm. Live streams in the world are YouTube and Facebook embeds; Instagram and TikTok lives open as links.
- In one full test run, tapping the Farm World prompt on a phone right after the world loaded did nothing the first time (the second tap worked). It could not be repeated on its own; the test now taps twice. Watch for it on real phones.
- **Shop with a friend** follows the friend's position every 2 seconds through the server, not in real time, and an invite link lasts 1 hour (the list lasts 24 hours).

## v12 "Later" phase
- **Crypto (ForgeLayer)** was built from ForgeLayer's own WooCommerce plugin because ForgeLayer publishes no API reference. It is tested against recorded answers, not against ForgeLayer's live service: make one small test payment with a `flk_test_` key first. Returning coins (wrong token, extra or late payment) is done by hand from your ForgeLayer account. Legal: the CBN rules on crypto from Nigerian customers apply; get advice before switching it on.
- **Auctions** close when the 10-minute payments cron runs or when someone opens the product page, so the "sold" notice can arrive up to 10 minutes after the end. Bids after the end are always refused. The winner pays within the normal unpaid-order time (24 hours); if they do not, the order expires and the stock comes back, and the seller can auction again.
- **Live selling** links to video on YouTube, Facebook, Instagram or TikTok; IQP does not check that the stream is really live.
- **Haulage board**: IQP does not hold haulage money or check haulers' vehicles or papers. The page tells users this.
- **Partner services and NIN checks**: no partner is signed yet. Requests go to the partner by email; there is no automatic link to a lender's system. The Dojah NIN check follows Dojah's published lookup and has not been run against Dojah's live service.
- **USSD** has been tested with simulated Africa's Talking requests only. Naira is written "N" because many feature phones cannot show "₦".
- **Android app**: the Bubblewrap build has not been run here (no Android tools in this environment). The iPhone App Store is not covered; iPhone users install from Safari.
- **Offline**: only pages a visitor opened before work offline, and they show the prices from that visit.

## v12 "Next" phase
- 67 of the 123 product prices are estimates. They never appear on `/prices`, and those products stay pending until staff record a price check. 113 products have no photo yet, so `--activate` cannot put them on sale.
- Mobile money and automatic payouts are tested with Flutterwave and Paystack test responses, not live money. Make one small real payment and one small payout before relying on them.
- WhatsApp messages need a template approved by Meta; until then Meta refuses them. Each attempt and Meta's reason is kept in the `whatsapp_log` database table (numbers masked); there is no admin screen for it yet.

## v12 "Now" phase
- `.env`: a value that really contains a space followed by `#` (for example a password `abc #12`) must now be put in quotes: `DB_PASS="abc #12"`. Without quotes everything from ` #` on is treated as a comment.
- Farm World speed numbers from this test machine are not meaningful (it draws 3D without a graphics card, about 1.4 fps). Real numbers arrive once visitors open Farm World on the live site.
- Graphics-chip names come from the browser; Safari and Firefox often report only a generic name such as "Apple GPU".
- The health watch checks the site by loading its own home page from the server. If Cloudflare blocks the server's own address, the "site" check fails; allow the server IP in Cloudflare → Security → WAF tools.
- The restore test needs a second database made in cPanel first (cPanel database users cannot create databases themselves). It prints how if the database is missing.
- Reviews: a buyer can review a delivered item once and cannot edit it afterwards; staff can hide it. Sellers can reply once and cannot edit the reply.
- If a seller saves again before staff decide, the new changes are added to the waiting ones (a field changed twice keeps the latest value, and a new photo replaces the waiting photo). Staff approve or reject the whole set together.
- The GitHub test run uses MariaDB 10.11 and PHP 8.2; the live server runs PHP 8.4. Nothing PHP-8.4-only is used.

## v11.3 phones and SMS codes
- Tested against a stand-in for Twilio, not the real service. The first real test is Admin → Settings → SMS → Send test SMS.
- Twilio's rules for the sender (a number or a registered sender name) differ by country; some countries need the sender name registered with Twilio first. Failures show Twilio's reason in Admin → Settings → SMS.
- The delivery phone at checkout is a plain box (no country picker); texts go to the confirmed account number, and a checkout number is read with the account's country.
- Accounts created before v11.3 have no country and may have a local number; they see "Confirm number" in Dashboard → Account once SMS is on.
- Number lengths per country follow the national numbering plans; if a real number is refused, typing it with + and the country code always works.

## v11.1 security audit
- The Content Security Policy still allows inline scripts (`'unsafe-inline'`): pages embed their data and some admin buttons use inline handlers. Moving to per-request nonces is a separate piece of work.
- `npm audit` in `tools/build` reports 4 moderate advisories in `glob`/`minimatch` inside `@gltf-transform/cli`. It runs only on a developer machine to prepare 3D models; npm's fix downgrades the tool.
- React stays on 18.3.1: React 19 no longer ships the single-file (UMD) build the site loads.
- Reset links emailed before this update stop working once it is uploaded (they are stored as hashes now). They expire within an hour anyway.
- Not tested here: LiteSpeed's handling of the new `.htaccess` deny files (Apache was used). After uploading, check that https://iqpbox.com/tools/build/build.mjs and https://iqpbox.com/admin/sections/users.php answer 403.

## v10 stages 2 and 3
Tested here on PHP 8.3, MariaDB 10.11, Apache 2.4 and headless Chromium: every new address and redirect, guest cart, crash screen, page weight, accessibility on 12 pages at 390 and 1280 px, admin on 36 pages at 390 px, the whole Trade Desk flow with the simulated payment gateway, and Farm World with models on and blocked, driving, looks per tier and weather, 2 km streaming with a synthetic tile, sound, and budgets.

Not tested:
- A real phone. Farm World frame rate was only measured with software rendering (a few frames per second, which says nothing about a phone). Please try Low on a mid-range Android before you announce driving.
- Safari, Firefox and LiteSpeed. The `.htaccess` rules were checked on Apache only.
- Sellers cannot yet edit a listing after sending it (price, stock, photo). For now they ask IQP staff, who change it in Admin → Products.
- There are no price pages or market pages yet. The price board has no recorded prices, and those pages should only go live once staff have recorded real prices for a few weeks (see the SEO audit).
- The site is not in Google yet. After deploying, verify iqpbox.com in Google Search Console and submit /sitemap.xml.
- Real OpenStreetMap tiles ship for all 102 towns. They were downloaded on 1 December 2026 through a browser, because the build machine cannot reach OpenStreetMap. `tests/world_real_tiles.py` opens the densest one (Sokoto, 42,308 buildings), Lagos and the sparsest (Dutse) in headless Chromium. It has not been tried on a phone with a real tile; the biggest tile is about 4 MB before compression, and all tiles together are 83 MB on disk.
- The realtime server under load with vehicles (polling was tested; the WebSocket relay change was only checked for syntax).
- Live Paystack/Flutterwave for Trade Desk orders (they use the same checkout as other orders, which stage 1 tested with the simulated gateway only).

Limits to know about:
- Only four vehicles per motor park can be driven; the rest are scenery merged for speed. Two visitors' cars can pass through each other.
- There are no CC0 keke or okada models, so those stay the simpler built-in shapes.
- Far buildings from a big tile are simple boxes.
- The header logo is a new simple shield mark; the painted crest (`assets/images/logo.png`) is kept for search results only. Swap it back in `src/app/10-components.js` if you prefer it.
- The blog starts with two posts. Write more in Admin → Blog.

**Fixed in this package:** mock products and fake price ticker removed from the SPA; CSRF enforced on orders/messages/notifications/rfq APIs; wrong-method requests return 405; free "paid" orders; payment verification bypass; missing amount/currency/replay checks; oversell race; env loader ignoring above-webroot `.env`; cron missing helpers; hard-coded credentials; `[object Object]` and fake 5-star ratings on product cards.

**Remaining**
- 🔴 Rotate all credentials from the original zips.
- 🟠 Paystack/Flutterwave, SMS, Telegram, Claude calls have **not** been run against live services.
- 🟠 `index.html` still has sample Instagram posts, farm videos and blog posts (marketing content, not catalog data). Replace with your own before launch.
- 🟡 React/fonts load from CDNs; `.htaccess` verified on Apache 2.4 + mod_php only, not LiteSpeed or PHP-FPM.
- 🟡 Old v2 docs from the first turn describe a different app and are superseded by this set.

**Farm World limits:** polling (not WebSocket) so capacity is hundreds, not thousands; stalls/landmarks are simple generated geometry; needs WebGL (three.js is self-hosted); `?debug` exposes client state in the console (harmless, no secrets). Details: WORLD.md.

**Not tested:** real cPanel, load, browsers other than Chromium, MySQL 8 (MariaDB 10.11 / PHP 8.3 only).

## Farm World v3
- Not run against live Paystack/Flutterwave, Overpass (OpenStreetMap), Open-Meteo, or the WebSocket server on your host: the build machine cannot reach those services. Use the sandbox checklist in PAYMENTS.md and the steps in REALTIME.md.
- Market names added in v3 are unverified until an admin confirms them; ad prices are provisional until an admin saves them.
- Interface translations other than English/French are drafts for native-speaker review.
- With the WebSocket server on, visitors who are only on polling move in 2.5 s steps for socket users.
- Frame rates not measured on real phones or GPUs; the 30 fps on Medium target needs a real-device check.
- Ambient shoppers and traffic walk through each other and through the player (decoration only, no collision).
- A town added later without an OpenStreetMap tile uses a generated town around the market.
- How much is mapped varies by town. Dutse has 16 roads and no building outlines on OpenStreetMap, and Uyo has 7 buildings, so those towns look empty around the market. Adding buildings on openstreetmap.org and re-running the script fixes that.
- In towns where none of our market names matched OpenStreetMap, the map is centred on the city centre, not on the market. The market core is drawn there with its name marked "to be confirmed".
- 63 market names are still "to be confirmed". Many are placeholders such as "Gaborone Main Market" where OpenStreetMap has no market of that name nearby. Confirm or rename them in Admin → 🌍 Farm World.
- Not tested on real GPUs, phones, Safari/Firefox or a live cPanel host (headless Chromium with software WebGL only).
- Inside-city street layouts and landmark models are stylised; only the Africa outlines, city coordinates and sun position are geographically accurate.
- Without the optional WebSocket server, realtime is polling (about 1 request/second per visitor), fine for hundreds at once.

## v10 stage 1
**Tested** (local Apache + MariaDB, headless Chromium): 62 PHP unit checks (rate limits, Cloudflare IP, permissions, two-step sign-in incl. RFC 6238 vectors, state machines, escrow split/rounding, open-once, delivery release, expiry, auto-release, stock return, stats, NAFDAC, prices); admin end-to-end (uniform failure message, two-step set-up and sign-in, suspension sign-out, role limits, POST sign-out, money status refusals, audit, all admin sections render); payments end-to-end incl. a two-seller order settled by return page + webhook; homepage content check; Farm World counts; HUD overlap; fresh install from the package.

**Not tested:** LiteSpeed; MySQL 8 (migrations use MariaDB-compatible syntax); real Paystack/Flutterwave; a real Cloudflare proxy in front of the site; delivery of two-step codes by email (needs working mail); phones.

**Known gaps (by design for this stage):** sellers cannot list products or request payouts themselves (admins do it); there is no buyer "report a problem" button yet (admins mark escrow disputed); refunds to the buyer's card are done in the gateway dashboard, not automatically.

