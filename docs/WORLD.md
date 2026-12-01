# Farm World v3 (3D shared African marketplace)

Open `/world/`. A browser 3D world of African market towns: every Nigerian state and the FCT, plus the capital and main trading city of every African country (102 cities, about 120 markets, 897 states/provinces on the map). People see each other, chat, walk the markets, open real sellers' stalls, message them, make offers and buy with escrow. **No game layer**: no points, quests, weapons, driving or in-world currency.

Related: [PAYMENTS](PAYMENTS.md) (webhooks, paid ads), [REALTIME](REALTIME.md) (optional WebSocket server).

## What is in v3
| Area | What it does |
|---|---|
| Engine | three.js r187 bundle with post-processing in `world/vendor/three-r187.min.js` (240 KB gzipped, MIT). Loaded by `world/js/boot.js`; no CDN, no build step. Whole world ≈ 330 KB gzipped |
| Quality | **Low** (1x pixels, no shadows or effects, fewer people), **Medium** (≤1.5x, shadows), **High** (≤2x, ambient occlusion, bloom, film-style grade). Auto picks by device and steps down if movement gets choppy. **Data saver** (menu) forces Low, thins traffic and skips weather downloads |
| Towns | Street grid with roundabout, kerbs, gutters, sidewalks; storey buildings in a regional style (zinc roofs and water tanks on the coast, earth tones and flat roofs in the Sahel, white cubes in North Africa); power lines; motor parks and okada/keke parks; laterite market floors; clutter |
| Real streets | If `world/tiles/<city>.json` exists (made by `scripts/world/fetch_osm.py` from OpenStreetMap), the town around the market core is drawn from real roads and building footprints, anchored on the real market location, with "Streets © OpenStreetMap contributors" shown |
| Life | Traffic on lanes (right-hand drive): danfo, keke, okada, cars, mammy-wagon lorries; parked vehicles; ~90 shoppers. **Decoration only**: not clickable, never counted in "here", not vendors |
| Sky | Real sun position per city and real weather from Open-Meteo (clouds, rain, haze, temperature; cached 30 min) |
| Map | Africa map with zoom/pan/pinch, every country's states or provinces, collision-free labels, search across all cities and markets, "Nearest market to me" (location stays in the browser) |
| Interface | Slim top bar, menu, fading arrival card, chat drawer, rotating radar, Hide interface (H), Controls, 7 interface languages, Simple list mode (3D paused), first-visit tour |
| Shopping | Stall panel (Ask seller, Make an offer, Directions, Share, QR card), cart and one-page checkout in the world, My orders with Pay now, escrow |
| Sellers | Shop editor, banner, billboards and promotions with prices (see PAYMENTS.md), Insights tab (14 days of visits, private chats, offers, paid orders), "Live" marker on their stall while they are in the world |
| Chat | City/market chat, private messages with quick replies and typing indicator, report, block. **Ephemeral**: messages fade 60 s after the last message; conversations are deleted 15 min after going quiet; only reported messages are kept, 7 days, for review |
| Realtime | Polling by default; optional WebSocket server for smooth movement and instant chat, automatic fallback |

## Honesty rules (unchanged)
- **Accurate:** Africa country and state outlines (Natural Earth), city coordinates, sun position, weather, OpenStreetMap streets where a tile exists.
- **Standardised:** the market core layout (squares, market road, forecourt) is the same in every town so stalls and links never move. Without a tile the surrounding town is generated, not surveyed. Landmark models are simplified.
- **Unverified names:** markets added in v3 come from a curated list (well-known names where we are confident, "<City> Main Market" otherwise) and show **"Name to be confirmed"** until an admin ticks Verified in Admin → 🌍 Farm World. `fetch_osm.py --markets NG` + `import_osm.php` can add every named market OpenStreetMap lists per state, also unverified.
- **Never invented:** vendors, sales, visitors. Empty stalls say "Open stall"; the sales feed comes from paid orders; "here" counts real people only.
- Interface translations other than English and French are drafts: please have native speakers review Pidgin, Yorùbá, Hausa, Igbo and Kiswahili (`world/js/i18n.js`).

## Re-hosting checklist
1. Upload the package; keep your real `.env` above the webroot. New optional keys: `RT_URL`, `RT_SECRET`, `RT_PUBLISH_URL`, `WEATHER_DISABLED`, `FLW_SECRET_HASH`.
2. `php scripts/install_db.php --seed` from the site folder (applies migrations 013–015, adds the Africa directory; never overwrites admin edits).
3. `uploads/world/` writable (755).
4. Cron jobs: `*/10 * * * * php …/cron/reconcile_payments.php` and `*/5 * * * * php …/cron/world_cleanup.php` (plus the existing daily one).
5. Optional: real streets — on your computer run `python3 scripts/world/fetch_osm.py https://iqpbox.com` (and `--markets NG`), upload `world/tiles/` and `database/osm_markets.json`, then `php scripts/world/import_osm.php`.
6. Optional: WebSocket server, see REALTIME.md.
7. Admin → 🌍 Farm World: set real ad prices, confirm market names, check payment keys and webhook URLs.

## Files
- Client: `world/index.html`, `world/world.css`, `world/africa.json`, `world/geo/states/*.json`, `world/tiles/`, `world/vendor/{three-r187,qrcode}.min.js`, `world/js/{boot,core,i18n,tex,sky,build,life,avatar,ui,extras,main}.js`
- Server: `api/world.php`, `api/pay.php`, `api/webhooks/{paystack,flutterwave}.php`; services `WorldService`, `AdService`, `PaymentGatewayService`, `WalletService`, `ChatService`, `RealtimeService`, `WeatherService`
- Data/scripts: `database/world.json`, `database/world_africa.json`, `scripts/world/{build_africa_data.py,fetch_osm.py,import_osm.php}`, migrations `008`, `012`–`015`
- Realtime: `realtime/{server.js,loadtest.js,package.json}`
- Cron: `cron/reconcile_payments.php`, `cron/world_cleanup.php`
- Admin: `admin/world.php` (paid-ad review, prices, payments, webhook log, reported messages, market names, images, billboards, stalls)

## Controls
WASD/arrows move (Shift runs), drag to look, wheel/pinch zoom, tap the ground to walk, **F** open what is in front of you, **B** find produce, **M** map, **T** live market, **C** first/third person, **1–6** emotes, **/** chat, **H** hide interface. Deep links: `/world/#ibadan`, `/world/#ibadan/s12`.

## Tested (headless Chromium, software WebGL, local Apache + MariaDB)
Loads with zero console errors at Low/Medium/High; day, dusk, night, rain; no HUD overlap at 360/390/768/1280/1920 px; seller shop, ads booking + payment + review + refund, featured/sponsored, wallet top-up, signed/duplicate/tampered webhooks and reconciliation (24-check `tests/payments_e2e.py` with the simulated gateway); in-world and marketplace checkout with Pay now; Africa map, state view, search, travel; real-street rendering with a synthetic test tile; two people via WebSocket and fallback when the server stops; 1,000-client socket load test; private messages, live seller marker, report, chat fading, offers, insights, 2D mode, languages, tour.

## Not tested
Real GPUs and phones (software rendering runs at 2–7 fps whatever the setting, so the 30 fps target on Medium needs a real-device check); Safari/Firefox; real Paystack/Flutterwave; a real OpenStreetMap download (blocked from the build machine, so `fetch_osm.py` has not run against Overpass); the socket server on your host; live Open-Meteo (blocked here; the world shows clear sky when weather cannot load); LiteSpeed; MySQL 8.
