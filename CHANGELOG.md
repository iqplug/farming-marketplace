# Changelog

## Farm World v3 · Phases 2–5 (payments, paid ads, real places, realtime, chat, extras)
- **Payments:** Paystack and Flutterwave hosted pages (redirect flow), `payment_intents` settled exactly once by return page, signed webhook (`api/webhooks/*`) or reconciliation cron; re-verified with the gateway before value; unapplied payments credited to wallet. Pay now on the marketplace order page and checkout.
- **Wallet:** top-ups and refunds (`wallet_transactions`, idempotent per reference).
- **Paid ads:** admin rate card (provisional prices flagged), VAT, 30-min holds, billboard review with automatic refund on rejection, featured stalls, sponsored search (labelled), receipts, orders-after-click attribution.
- **In-world shopping:** cart drawer, one-page checkout, My orders, make an offer (RFQ + private message), QR stall cards, price compare in search.
- **Real places:** all 36 Nigerian states + FCT and every African country's capital and main trading city (102 cities, about 120 markets, 897 regions from Natural Earth); market names flagged unverified until an admin confirms; Africa map v2 (zoom, states, search, no label overlap, nearest market); OpenStreetMap street tiles (`scripts/world/fetch_osm.py`, `import_osm.php`) rendered around the market core with attribution; regional building styles.
- **Realtime:** optional WebSocket server (`realtime/`) with signed tickets, interest management, publish endpoint, automatic polling fallback; 1,000-client load test p95 95 ms.
- **Chat:** fades 60 s after the last message, deleted after 15 quiet minutes; private messages with quick replies and typing; spam control (repeats, links only from sellers, word list), report, block, admin mute; reported copies kept 7 days.
- **Extras:** live seller marker, real weather (Open-Meteo), data saver, simple 2D list mode, 7 interface languages, first-visit tour, seller insights.
- Migrations 013–015; crons `reconcile_payments.php`, `world_cleanup.php`; tests `payments_e2e.py`, `world_overlap.py`.

## Farm World v3 · Phase 1 (look, city, interface)
- three.js r187 bundle with post-processing; Low/Medium/High quality tiers with automatic choice and step-down.
- Street district: roads with roundabout, kerbs and gutters, storey buildings with zinc roofs and water tanks, power lines, motor parks, laterite market floors, market clutter.
- Ambient traffic (danfo, keke, okada, cars, lorries) and decorative shoppers, never counted as visitors.
- New HUD: slim top bar, menu, fading arrival card, chat drawer with emotes, rotating radar minimap, hide-interface key (H), controls help.
- Redesigned stall panel; readable empty billboards moved to the roadside.
- Static batching and shared materials (about 6x fewer draw calls).
- Fix: stationary visitors vanished from others' view after 15 s (presence timestamp now always refreshed).
- Tests: `tests/world_overlap.py` (no overlapping HUD controls at 360–1920 px).

## Farm World v2
- New engine (`world/js/*`), self-hosted three.js, real solar day/night, Africa map, product search with auto-walk, live sales feed, emotes, mobile HUD.
- Seller shops (theme, tagline, featured product, banner) and billboard ads (4 per market) with honest view/click counters.
- Admin moderation page `admin/world.php`; migration `012_world_v2.sql`; uploads in `uploads/world/`.
- Removed old `world/world.js`.

## v6 (restructure + cleanup)
**Restore point:** the v6 zip you uploaded is identical to v5; keep it if you need anything removed below.

**Structure**
- Public pages moved to `pages/` (URLs unchanged via `.htaccess` rewrites); cron moved to `cron/daily.php`.
- Protected folders (`app config database logs partials routes scripts storage tests cron docs`) each have a deny `.htaccess`.
- New `.user.ini` for PHP-FPM hosts; `.htaccess` php_value lines are guarded by `IfModule`.
- PHP errors log to `logs/php_error.log` when no `error_log` is configured.

**Removed**
- Market-intelligence subsystem (`api/ai_market.php`, migration 004, duplicate `market_prices` definition).
- Dead `api/iqpscore.php` call and unused state in `index.html`.
- Mock product list (`PRODUCTS_FALLBACK`), fake `MARKET` ticker, NOWPayments/Coinbase gateway entries (not supported server-side).
- "NAFDAC approved" claims on sample marketing posts.

**Fixed**
- `/contact.php` and other pages: broken partial includes.
- Uploads `.htaccess` invalid regex (would 500 every image on Apache); legacy `Order allow,deny` blocks.
- Duplicate security headers; sitemap XML validity; `ai_helpers.php` fatal; `admin/documents.php` undefined variable; `errors/500.php` undefined variables.
- Wrong-method API calls return 405 with an `Allow` header instead of 404.
- CSRF now enforced on `api/orders.php`, `messages.php`, `notifications.php`, `rfq.php` (SPA sends the token).
- `favicon.png` 2.3 MB → 46 KB, `logo.png` 2.9 MB → 370 KB.

- Dashboard crash (`iqp is not defined`) fixed: the IQPScore tab now reads the real score state. The whole SPA script now passes an undefined-variable lint, and the dashboard opens for new buyer, farmer and seller accounts with every tab clickable.

**Verified:** fresh install (67 tables, no warnings), 107-request crawl on real Apache with guest/buyer/admin sessions, protected folders 403, uploads served, Farm World end-to-end.
**Not verified:** live Paystack/Flutterwave/SMS/Telegram/Claude; real GPU, mobile, Safari for the 3D world; LiteSpeed; MySQL 8.
