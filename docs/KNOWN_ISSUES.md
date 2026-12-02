# Known issues

## v10 stages 2 and 3
Tested here on PHP 8.3, MariaDB 10.11, Apache 2.4 and headless Chromium: every new address and redirect, guest cart, crash screen, page weight, accessibility on 12 pages at 390 and 1280 px, admin on 36 pages at 390 px, the whole Trade Desk flow with the simulated payment gateway, and Farm World with models on and blocked, driving, looks per tier and weather, 2 km streaming with a synthetic tile, sound, and budgets.

Not tested:
- A real phone. Farm World frame rate was only measured with software rendering (a few frames per second, which says nothing about a phone). Please try Low on a mid-range Android before you announce driving.
- Safari, Firefox and LiteSpeed. The `.htaccess` rules were checked on Apache only.
- The terms page no longer shows a company registration number: the one there was a placeholder (RC No. 1234567). Add the real CAC number to the footer of the terms in `src/app/70-content.js` and rebuild.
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

