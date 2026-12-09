# Go live on cPanel: iqpbox.com

Written for this codebase. Your existing files show the cPanel account name `iqpbjclg` (paths below use it; substitute yours if different). Budget 60–90 minutes the first time.

## 0. Before you touch the server
- [ ] **Rotate every credential from the old zips** (DB password, Claude key, Telegram token, Twilio token, SMTP password, `MARKET_*`). This package contains none; the old ones are compromised.
- [ ] Decide the payment mode: leave `PAYSTACK_SECRET_KEY` / `FLW_SECRET_KEY` empty to launch with **wallet-only** (card payments then fail closed), or add your **live** keys (use `sk_test_` keys first).
- [ ] Photos: only products with a real price **and** photo go live (see `CATALOG_AND_IMAGES.md`). Replace the watermarked `ripe-plantain.jpg`.
- [ ] Take a backup of the current live site, if one exists (cPanel → Backup → Download a Full Account Backup).

## 1. DNS / domain
If iqpbox.com is already on this cPanel account, skip. Otherwise point the domain's nameservers (or an A record, plus `www`) to the host's IP from cPanel → *General Information*. Propagation takes minutes to 48 h. If iqpbox.com is an **addon domain**, its document root is a subfolder; wherever this guide says `public_html`, use that folder.

## 2. PHP version and extensions
cPanel → *MultiPHP Manager* → iqpbox.com → **PHP 8.3 or 8.4** (needs 8.1+). *MultiPHP INI Editor / Select PHP Version → Extensions*: enable `pdo_mysql`, `mbstring`, `curl`, `fileinfo`, `openssl`, `json`.

## 3. Database
cPanel → *MySQL® Database Wizard*: create DB and user (cPanel prefixes both, e.g. `iqpbjclg_iqpbox`), strong random password, **ALL PRIVILEGES**. Note the three values. `DB_HOST` is `localhost`.

## 4. Upload the code
1. Build the zip: use `iqp-farms-marketplace-v5.zip`.
2. *File Manager* → `public_html` → **Upload** the zip → right-click → **Extract**. The zip contains a top folder `iqpbox/`: open it, select all, **Move** the contents up into `public_html`, then delete the empty folder and the zip.
3. Confirm `public_html/index.html`, `api/`, `world/`, `app/`, `scripts/`, `.htaccess` exist. Turn on *Settings → Show Hidden Files* to see `.htaccess`.
4. Create `/home/iqpbjclg/logs/` if missing (the `.htaccess` writes PHP errors there).

## 5. Environment file (secrets) — above the webroot
Create **`/home/iqpbjclg/.env`** (one level above `public_html`; the loader checks there first). Start from `.env.example`. Minimum:
```
APP_ENV=production
SITE_URL=https://iqpbox.com
DB_HOST=localhost
DB_PORT=3306
DB_NAME=iqpbjclg_iqpbox
DB_USER=iqpbjclg_iqpbox
DB_PASS=<the DB password>
ADMIN_EMAIL=you@iqpbox.com
SUPPORT_EMAIL=support@iqpbox.com
# optional until you are ready:
PAYSTACK_SECRET_KEY=
FLW_SECRET_KEY=
CLAUDE_API=
TELEGRAM_BOT_TOKEN=
TELEGRAM_ADMIN_CHAT_ID=
```
Set permissions to **600**. `SITE_URL` must be exactly the public https URL. Do not leave a copy of `.env` inside `public_html`.

## 6. Create tables, catalog, world, admin
Needs a shell: cPanel → **Terminal** (or SSH).
```bash
cd ~/public_html
php scripts/install_db.php --seed        # schema, migrations, 10 sample products, 24-city world
php scripts/create_admin.php --email=you@iqpbox.com --name="Your Name" --role=superadmin
# (prompts for a password; use 14+ characters)
```
Expect one known warning about `market_prices` (migration 004). Use the cPanel PHP binary if `php` is the wrong version: `/opt/cpanel/ea-php84/root/usr/bin/php` (or `ea-php83`).

**No Terminal on your plan?** Create a temporary cron job (cPanel → *Cron Jobs*, "once per minute") with `cd /home/iqpbjclg/public_html && /opt/cpanel/ea-php84/root/usr/bin/php scripts/install_db.php --seed >> /home/iqpbjclg/logs/install.log 2>&1`, wait two minutes, read the log, **then delete the cron job**. Repeat for `create_admin.php` with `IQP_ADMIN_PASSWORD='…'` in front, and delete the cron job and shell history afterwards.

## 7. SSL, then the HTTPS redirect
cPanel → *SSL/TLS Status* → **Run AutoSSL** for `iqpbox.com` and `www.iqpbox.com`. Wait until the padlock works at https://iqpbox.com **before** testing further: `.htaccess` force-redirects to HTTPS and would loop or fail without a certificate.

## 8. `.htaccess` check
- If the site shows **500** right after upload, the `php_value` / `php_flag` lines (lines 8–15) are rejected by PHP-FPM/LiteSpeed. Delete those lines, and set the same limits in *MultiPHP INI Editor* (upload_max_filesize 10M, post_max_size 12M, memory_limit 256M, display_errors Off).
- Line 15 hard-codes `/home/iqpbjclg/logs/iqpfarms_error.log`: edit it if your account name differs.
- Known false positive: the query-string filter (line 34) returns **403** for URLs containing words like `select`, `update`, `delete` in the query, which can block some product searches. Remove that rule if customers report it; the app uses prepared statements.

## 9. Permissions
Directories 755, files 644. Writable by the web user: `uploads/`, `storage/`, `logs/`. `.env` 600. Check that these return **403/404**, not content: `https://iqpbox.com/.env`, `/config/database.php` (should be blank/denied), `/database/schema.sql`, `/scripts/backup.sh`, `/logs/`.

## 9b. Email
cPanel → *Email Accounts*: create `noreply@iqpbox.com`. *Email Deliverability* → make SPF and DKIM show valid. Then in the **admin panel → Email/SMTP settings** enter the SMTP host/user/password and use "send test".

## 10. Cron jobs (cPanel → Cron Jobs)
| Schedule | Command |
|---|---|
| `0 3 * * *` | `/opt/cpanel/ea-php84/root/usr/bin/php /home/iqpbjclg/public_html/cron/daily.php >> /home/iqpbjclg/logs/cron.log 2>&1` |
| `*/10 * * * *` | `/opt/cpanel/ea-php84/root/usr/bin/php /home/iqpbjclg/public_html/cron/reconcile_payments.php >> /home/iqpbjclg/logs/cron.log 2>&1` (payments, ad holds, expired orders, group buys and auctions that have ended) |
| `*/5 * * * *` | `/opt/cpanel/ea-php84/root/usr/bin/php /home/iqpbjclg/public_html/cron/world_cleanup.php >> /home/iqpbjclg/logs/cron.log 2>&1` (ephemeral chat) |
| `*/10 * * * *` | `/opt/cpanel/ea-php84/root/usr/bin/php /home/iqpbjclg/public_html/cron/health.php >> /home/iqpbjclg/logs/cron.log 2>&1` (health watch: alerts you once when something breaks, once when fixed) |
| `15 * * * *` | `/opt/cpanel/ea-php84/root/usr/bin/php /home/iqpbjclg/public_html/cron/payouts.php >> /home/iqpbjclg/logs/cron.log 2>&1` (only needed with `PAYOUTS_AUTO=1`: sends seller payouts by Paystack Transfers) |
| `15 2 * * *` | `/home/iqpbjclg/public_html/scripts/backup.sh /home/iqpbjclg/iqp-backups >> /home/iqpbjclg/logs/backup.log 2>&1` |
`chmod +x scripts/backup.sh scripts/restore.sh scripts/restore_test.sh`. Once a month run `scripts/restore_test.sh` to prove the newest backup restores (see the v12 upgrade notes). Download a backup off-server weekly (cPanel backups on the same account are not a disaster plan).

## 11. Smoke test (do all of it, on the live domain)
```bash
curl -sI https://iqpbox.com | head -3                         # 200, HTTPS
curl -s "https://iqpbox.com/api/marketplace.php?action=products" | head -c 300
curl -s "https://iqpbox.com/api/world.php?action=cities"   | head -c 200
curl -sI https://iqpbox.com/.env | head -1                    # must NOT be 200
```
In a browser: home page and product images; **register a test buyer**, add to cart, check out, pay with a wallet you funded via `php scripts/credit_wallet.php --email=… --amount=50000`; confirm order shows paid and escrow held; sign in at `/admin/login.php`; open `/world/`, walk to Bodija Market, click the flagship stall, add to cart. Then test a Paystack **test-key** payment before using live keys.

## 12. Go live
- [ ] Admin: review every product price/stock/MOQ, remove or hide sample items you cannot supply.
- [ ] Remove the test buyer/orders; change any demo passwords.
- [ ] Submit `https://iqpbox.com/sitemap.php` to Google Search Console; confirm `robots.txt` references iqpbox.com.
- [ ] Switch Paystack/Flutterwave to live keys in `/home/iqpbjclg/.env`.
- [ ] Verify the hard-coded marketing stats and ticker on the home page are true (see `KNOWN_ISSUES.md`).

## Updating later
1. Take a backup (`scripts/backup.sh`). 2. Upload changed files (never overwrite `.env`, `uploads/`, `storage/`, `logs/`). 3. `php scripts/install_db.php` (safe to re-run; applies new migrations). 4. Hard-refresh the browser (the app is cached with `Expires` headers).
**Rollback:** `scripts/restore.sh <backup_dir>` restores DB, uploads and config.

## Troubleshooting
| Symptom | Likely cause / fix |
|---|---|
| Blank page or 500 | cPanel → *Errors* / `/home/iqpbjclg/logs/iqpfarms_error.log`; §8 `php_value`; wrong PHP version |
| "Database unavailable" | wrong `DB_*` in `.env`; user not added to DB; cPanel prefix missing |
| Redirect loop / "not secure" | SSL not issued yet (§7); `SITE_URL` not https |
| Products missing in shop | they are `pending`: need price > 0 and a photo (re-run `seed_catalog.php`) |
| Card payment fails | `PAYSTACK_SECRET_KEY` / `FLW_SECRET_KEY` empty or wrong mode |
| Blank 3D world | WebGL off, or cdnjs blocked by a network/firewall |
| 3D chat / sync 429 | the world route allows 300 requests/min per client |
| Images not uploading | `uploads/` not writable; `upload_max_filesize` |
| Cron silent | wrong PHP path; read `/home/iqpbjclg/logs/cron.log` |

## Upgrading to Farm World v3 (v9 package)
1. Back up files and database (docs/BACKUP_RESTORE.md).
2. Upload the zip contents over `public_html` (your `.env` above the webroot is untouched).
3. Run `php scripts/install_db.php --seed` (or the temporary-cron trick above). Migrations 013–015 add payments, ads, regions and chat tables.
4. Add the two new cron jobs in section 10.
5. Paystack and Flutterwave dashboards: set the webhook URLs from docs/PAYMENTS.md; add `FLW_SECRET_HASH` to `.env`. Run the sandbox checklist with test keys before live keys.
6. Admin → 🌍 Farm World: save real ad prices, confirm market names.
7. Optional: real streets (docs/WORLD.md step 5) and the WebSocket server (docs/REALTIME.md).

## Upgrading to stage 1 (v10-stage1 package)
1. Back up the database (cPanel → phpMyAdmin → Export) and `public_html`.
2. Upload the zip and extract it over the site (see "Upgrading to Farm World v3" for the `cp -a` steps).
3. Add `APP_KEY=` to your `.env` (generate: `php -r 'echo bin2hex(random_bytes(32));'`). Never change it later.
4. `cd ~/public_html && php scripts/install_db.php` (applies migrations 016–019; safe to re-run).
5. Sign in at `/admin/login.php`: you will be asked to set up two-step sign-in. Save the 10 backup codes.
6. Cron: keep `*/10 * * * * php …/cron/reconcile_payments.php` (it now also expires unpaid orders and auto-releases escrow). Optional monthly: `php …/scripts/refresh_cloudflare_ips.php`.
7. Cloudflare: if the orange cloud (proxy) is on, set SSL/TLS to **Full (strict)**. The site now reads the visitor's real address from Cloudflare.
8. Admin → Settings: check the homepage number floor (10), unpaid-order expiry (24 h) and escrow auto-release (7 days). Admin → Escrow: review any order listed under "Needs manual review".
9. Read the updated Terms (Payment & Escrow, Intellectual Property) and Privacy (payment details) sections in the site and have them reviewed.
- **Anthropic key:** v9 and earlier shipped `api/claude.php`, which let anyone use your Anthropic key. It is deleted in this package; also delete it from the server if an old copy remains. If `ANTHROPIC_API_KEY` or `CLAUDE_API` was set in your `.env`, open console.anthropic.com → Usage, look for spending you do not recognise, and create a new key.
- The AI advisor now needs a signed-in account (20 questions per person per hour).
- **Two-step sign-in for admins:** add `APP_KEY=` to your `.env` with a long random value (`php -r 'echo bin2hex(random_bytes(32));'`). At the next admin sign-in each admin scans a QR code with an authenticator app and saves 10 backup codes. Lost phone and codes: `php scripts/reset_2fa.php their@email`. Without `APP_KEY` the dashboard shows a red warning and two-step sign-in stays off.

## Upgrading to v14 (phases 1 to 4)
This is the whole site in one package, like v13. It contains `config/database.php` (no passwords; it reads `.env`), and never `.env`.
1. Back up first: `bash ~/public_html/scripts/backup.sh ~/iqp-backups` (or cPanel → Backup). Keep a copy of your `.env` off the server.
2. Extract the package over `public_html`, replacing files. Your `.env` and `uploads/` are not touched.
3. Terminal: `cd ~/public_html && php scripts/install_db.php` (applies migrations up to 034: export rules, weather cache, assistant tables; safe to re-run).
4. `.env`: no new lines. The assistant uses the existing `ANTHROPIC_API_KEY` (or `CLAUDE_API`); without it the chat says it is not switched on. In the Anthropic Console, switch on web search for your organisation if you want the assistant to search the web.
5. Cron: no new jobs. The daily `cron/daily.php` now deletes assistant conversations older than 90 days.
6. Admin → 🤖 AI → IQP assistant: set the daily questions (start low, for example 20 signed in and 5 for visitors), type Anthropic's current prices if you want an estimated cost, and ask it a few real questions.
7. Admin → Products → Price and approve: price and approve the pending products.
8. Admin → 🗺️ Export rules: check each rule's sources and tick "I checked the sources today" for the ones you confirm.
9. Admin → Farm World: per city, "Add real markets from OpenStreetMap", then verify the names (each has a link to check on the map). Unverified markets show as "to be confirmed".
10. Open Admin → 🚦 Go-live checklist and fix every ❌.

## Upgrading to v13 full engine (phases A, B and C)
This is the whole site in one package, like v12. It contains `config/database.php` (no passwords; it reads `.env`), and never `.env`.
1. Back up first: `bash ~/public_html/scripts/backup.sh ~/iqp-backups` (or cPanel → Backup). Keep a copy of your `.env` off the server.
2. Extract the package over `public_html`, replacing files. Your `.env` and `uploads/` are not touched.
3. Terminal: `cd ~/public_html && php scripts/install_db.php` (applies migrations up to 033; safe to re-run).
4. Check that PHP can write the new upload folders: `uploads/handover`, `uploads/grades`, `uploads/farm`, `uploads/dispatch`, `uploads/export` (755, owned by your cPanel user). `https://iqpbox.com/uploads/export/` must answer **403**: export documents are served only through `/api/export.php` to their owner and staff.
5. `.env`: make sure `APP_KEY` is set (handover codes are derived from it; if it is empty a random secret is saved in the database instead). Optional new lines are under "v13 optional" in `.env.example`: `GIFT_FX_MARGIN` and, per partner, `PARTNER_<KIND>_WEBHOOK` and `PARTNER_<KIND>_SECRET` (docs/PARTNERS.md).
6. Cron: no new jobs. The existing 10-minute `cron/reconcile_payments.php` now also refills repeat baskets and sends low-stock alerts.
7. Admin, once: write grade guides (🏷️ Quality grades) for the categories you sell most; check the harvest calendar (🗓️) and add entries with sources for your crops; ask a native speaker to read each language in 🗣️ Languages before ticking it.
8. Gifts paid abroad need Flutterwave live keys and a current dollar, pound, euro and Canadian dollar rate in Admin → Currencies. Make one small real gift payment first. The recipient's SMS needs SMS sending switched on.
9. Open Admin → 🚦 Go-live checklist and fix every ❌.

## Upgrading to v12 full engine ("Now", "Next" and "Later" phases)
This is the whole site in one package. It contains `config/database.php` (it has no passwords: it reads them from `.env`), and never `.env`.
1. Back up first: `bash ~/public_html/scripts/backup.sh ~/iqp-backups` (or cPanel → Backup). Keep a copy of your `.env` off the server.
2. Extract the package over `public_html`, replacing files. Your `.env` (above the webroot) and `uploads/` are not touched.
3. Terminal: `cd ~/public_html && php scripts/install_db.php` (applies migrations up to 030; safe to re-run).
4. Prices: `php scripts/apply_prices.php --dry-run` shows what changes; then `php scripts/apply_prices.php --activate` sets the researched prices and puts on sale only products with a checked (not estimated) price and a photo. Products without a photo stay pending: add photos in Admin → Products.
5. Cron jobs (section 10): keep the existing ones. Add `cron/payouts.php` only if you switch on `PAYOUTS_AUTO=1`.
6. Optional services stay off until you add their lines to `.env` (see `.env.example`, "v12 optional services"): automatic payouts, mobile money, WhatsApp, crypto (ForgeLayer), partner services, NIN checks (Dojah), USSD and the Android app link. For each one you switch on, follow the matching line in Admin → 🚦 Go-live checklist.
7. Webhook addresses to set in each provider's dashboard: Paystack `/api/webhooks/paystack.php` (also receives transfer results), Flutterwave `/api/webhooks/flutterwave.php`, ForgeLayer `/api/webhooks/forgelayer.php` (event `deposit_confirmed`), Africa's Talking USSD `/api/ussd.php?t=<USSD_CALLBACK_TOKEN>`.
8. Admin → Currencies: check the dollar rate is current before switching on crypto or mobile money; a stale rate means you receive less than the naira price.
9. Open Admin → 🚦 Go-live checklist and fix every ❌.

## Upgrading to v12 ("Now" phase)
This package also contains everything in v11.3. If you never installed v11.3, do its step 1 (database settings in `.env`) first.
1. Back up first: cPanel → Backup, or `bash ~/public_html/scripts/backup.sh ~/iqp-backups`.
2. Extract the update over `public_html`. It does not contain `config/database.php` or `.env`, so your settings stay as they are.
3. Terminal: `cd ~/public_html && php scripts/install_db.php` (applies migrations 024 and 025; safe to re-run; "skipped" lines are normal).
4. Cron jobs: add the health watch (`*/10 * * * *` … `cron/health.php`, see section 10) and, if it is not there yet, the nightly backup (`15 2 * * *` … `scripts/backup.sh`). Put your email in `.env` as `ADMIN_EMAIL=` so alerts reach you, and `SUPPORT_PHONE=+234…` for text alerts.
5. Restore test: cPanel → MySQL Databases → create a database named `<your database name>_restoretest` and add your database user to it with all privileges. Then `chmod +x scripts/*.sh && scripts/restore_test.sh`. It should end with "PASS".
6. Open Admin → 🚦 Go-live checklist and fix every ❌ from the top down. Refresh after each fix. The ⚠️ lines can wait.
7. Admin → Products → Pending: type a price and press Approve for each product you want on sale.
8. If you edited `assets/app/app.*.js` by hand on the server, those edits are replaced by the new bundle. Tell me what you changed and I will put it in the source.

## Upgrading to v11.3 (phones in every country, SMS codes)
1. Database password: make sure `DB_NAME`, `DB_USER` and `DB_PASS` are in the `.env` above `public_html` and the site works, **before** `config/database.php` loses its fallback values. Change the database user's password in cPanel first if it was ever written into a file.
2. Extract the update over `public_html` (it replaces only the files listed in the changelog).
3. `cd ~/public_html && php scripts/install_db.php` (applies migration 024: country, phone confirmation, sign-in codes; safe to re-run).
4. SMS: in `.env` set `SMS_PROVIDER=twilio`, `TWILIO_SID`, `TWILIO_TOKEN`, `TWILIO_FROM`. Admin → Settings → SMS shows what is missing and has a test button. Until these are set, phone numbers are saved but not confirmed, and nothing is blocked.
5. Check: register a test account with your own number, confirm the texted code, then Dashboard → 📱 Account.

## Upgrading to v11 (real street maps)
1. Back up `public_html`.
2. Extract the zip over the site. The new files are `world/tiles/*.json` (102 towns, about 83 MB in all, so check your disk quota) and migration 023.
3. Run `cd ~/public_html && php scripts/install_db.php`. It applies migration 023, which moves 37 markets to their real OpenStreetMap positions and gives six of them their real names. It is safe to run twice.
4. Open `/world/#lagos` and `/world/#nairobi`. You should see real streets and "Streets © OpenStreetMap contributors" in the corner.
5. Get the site into Google: verify iqpbox.com in Google Search Console (a DNS TXT record at Namecheap or Cloudflare is easiest), submit `https://iqpbox.com/sitemap.xml`, and request indexing for /, /shop, /b2b, /faq and /farm-world. Do the same in Bing Webmaster Tools, which can import from Search Console.
6. Sellers now list products from Dashboard → 🌾 My products. New listings wait as *pending*: approve them in Admin (dashboard "pending products", or Products → set status to active). The photo goes to `uploads/products/`, which must be writable.
7. Check that `/faq.php` now redirects to `/faq` and that `/shop/tubers` (or another category with produce on sale) shows its listings.

If you are coming from v9, do the v10 steps below first.

## Upgrading to v10 (stages 1, 2 and 3 in one package)
If you are coming from v9, do the stage 1 steps above first (they need `APP_KEY` in `.env` and two-step sign-in for admins). Then:

1. Back up the database and `public_html` again.
2. Extract the zip over the site. The new files are the built app in `assets/app/`, fonts in `assets/fonts/`, `page.php`, `admin/sections/`, and `world/models/`, `world/env/` and `world/vendor/gltf-r187.module.js` for Farm World. Nothing needs Node or Composer on the host.
3. Run `cd ~/public_html && php scripts/install_db.php`. It applies migrations 020 (blog posts), 021 (vehicles in Farm World presence) and 022 (Trade Desk requests remember their town). It is safe to run twice.
4. Run `php scripts/images/convert_products.php` once. It makes WebP copies of every product photo; new photos uploaded in Admin get them automatically.
5. Check that `.htaccess` was replaced. The new one sends every page address (`/shop`, `/product/...`, `/blog/...`) to `page.php`, serves `sitemap.xml`, and allows WebAssembly for the 3D models. If your host uses LiteSpeed, open `/shop` and a product page to confirm they load.
6. Open these on the live domain: `/`, `/shop`, a product page, `/b2b`, `/blog`, `/farm-world`, `/world/`, `/sitemap.xml`, and an old link such as `/?tab=shop` (it should land on `/shop`).
7. In Search Console, submit `https://iqpbox.com/sitemap.xml` again.
8. Real streets for all 102 towns ship from v11 on. To refresh them or add towns, run `python3 scripts/world/fetch_osm.py https://iqpbox.com <town-slug>` on any computer with internet, upload `world/tiles/` and `database/osm_markets.json`, then run `php scripts/world/import_osm.php` on the server.
9. Optional: if you run the realtime server (docs/REALTIME.md), restart it with the new `realtime/server.js` so other visitors see vehicles in real time.

Rotate every credential that appeared in the original zips if you have not done it yet. This package contains no `.env` and no keys.
