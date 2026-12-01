# Stage 1 (Security, Money, Real Data) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Close the security holes, make escrow/stock correct for multi-seller orders, and remove every invented number or feature, delivered as an uploadable v10-stage1 zip.

**Architecture:** In-place changes to the PHP 8 app in `/home/claude/iqp6` (services under `app/Services`, admin pages under `admin/`, SPA in `index.html`). New behaviour lives in small focused classes (`ClientIp`, `RateLimiter`, `Totp`, `StateMachine`, `EscrowService`, `StockService`, `StatsService`) that admin, API and cron all call, so rules exist once. Schema changes go in migrations `016`–`019`, applied by `scripts/install_db.php`.

**Tech Stack:** PHP 8.1+, MariaDB 10.6+/MySQL 8, React 18 UMD SPA (no build step yet; that is Stage 2), Python 3 test scripts (stdlib only), a new PHP CLI test runner.

**Spec:** "IQP Full Rebuild Prompt (v4)" doc, https://claude.ai/artifact/UxHxB9G86TUztdPCy7BPFg — sections "How to use this prompt", Phase 0, Phase 1, Phase 2, "Answers (1 December 2026)". Phases 3–6 are later stages, except the Phase 6 checks that run at the end of this stage (Task 12).

## Global Constraints

- Everything shown is real: no number, count, review, badge or feature unless it comes from the database or a working service.
- Only real people are counted; extras are never counted.
- Never print, package or commit `.env` or any key. Keep the rotate-credentials warning in the docs.
- Re-hostable on cPanel: PHP 8 + MariaDB, no build server on the host, no new Composer/npm runtime dependency.
- Migrations are additive and re-runnable (`IF NOT EXISTS`, guarded `ALTER`), and never overwrite admin edits.
- Settings live in `app_settings`; new keys and defaults: `order_expiry_hours`=24, `escrow_auto_release_days`=7, `platform_fee_percent`=0, `stats_min_display`=10, `features_enabled`=`""` (comma list), `admin_2fa_required`=1.
- Escrow milestones stay 40% dispatch / 60% delivery.
- Login limits: 5 failures per 15 minutes per email, 20 per IP per 15 minutes.
- Admin login failure copy, exactly: "Email or password is wrong, or this account is not an admin."
- Manual mark-paid: superadmin only, reason ≥ 10 characters, reference required.
- Honest reporting: the stage ends with tested / not-tested lists.

## Review Focus

1. **A buyer pays an order holding items from two sellers** → each seller gets one escrow row equal to their items plus their shipping share, and the two add up to exactly the order total (kobo rounding remainder goes to the first seller). Test in Task 7.
2. **The payment webhook and the return page both settle the same order (or an admin marks it paid after the gateway did)** → escrow rows are created once and never reset; a released or refunded escrow stays that way. Test in Task 7.
3. **A request arrives through Cloudflare with a forged `CF-Connecting-IP` from a non-Cloudflare address** → the forged header is ignored and the real `REMOTE_ADDR` is used. Test in Task 2.
4. **An admin is suspended or demoted while signed in** → their next request is refused and redirected to login, with no further admin action possible. Test in Task 4.
5. **An unpaid order expires while the buyer is on the payment page, then the gateway confirms payment** → settlement of an expired/cancelled order is refused and logged for refund instead of marking it paid; stock is not taken twice. Test in Task 8.

---

### Task 0: Baseline, test runner and local accounts

**Files:**
- Create: `tests/php/run.php`, `tests/php/TestCase.php`, `tests/setup_local.php`
- Create: `.gitignore` (adds `.env`, `logs/`, `storage/logs/`, `storage/cache/`, `uploads/world/*`, `realtime/node_modules/`)

**Interfaces:**
- Produces: `tests/php/run.php [filter]` runs every `tests/php/*Test.php`; each test file returns an array of `name => callable`; helpers `t_assert(bool $ok, string $msg)`, `t_equal(mixed $a, mixed $b, string $msg)`, `t_db_reset_fixture(): array` (creates and returns ids for: superadmin, admin, buyer, sellerA, sellerB, two active products per seller with stock 50). Exit code 1 on any failure.
- Produces: `php tests/setup_local.php` creates the same accounts for Python tests and prints their emails (passwords from env `TEST_PASSWORD`, default `LocalTestPass123!`). Refuses to run unless `APP_ENV` is `local`.

- [ ] **Step 1:** `git init` in `/home/claude/iqp6`, add `.gitignore`, commit the v9 tree plus `admin/login.php` change as "baseline v9".
- [ ] **Step 2:** Write `tests/php/run.php` and `TestCase.php`; add `tests/php/SanityTest.php` with one passing and (temporarily) one failing assertion.
- [ ] **Step 3:** Run `php tests/php/run.php` — expect 1 FAIL, exit 1. Remove the failing assertion; expect all PASS, exit 0.
- [ ] **Step 4:** Write `tests/setup_local.php`; run it; expect five accounts printed. Run `python3 tests/smoke.py http://127.0.0.1:8110` — expect the same result as v9 (all pass under Apache).
- [ ] **Step 5:** Commit "test: php runner and local fixture".

### Task 1: Remove the open AI relay and lock down AI chat

**Files:**
- Delete: `api/claude.php`
- Modify: `app/Services/AiService.php` (`chat()`), `app/Controllers/Api/AiController.php`, `routes/api.php:81` (AI route middleware)
- Modify: `index.html` (AI page: show "Sign in to ask the AI advisor" for guests)
- Test: `tests/php/AiTest.php`, `tests/smoke.py`

**Interfaces:**
- Consumes: `RateLimiter::hit()` from Task 3 — do this task's rate-limit step after Task 3, or temporarily keep `rateLimit()` and swap in Task 3.

- [ ] **Step 1: Failing tests.** In `tests/smoke.py`: `POST /api/claude.php` returns 404. `POST /api/ai.php` action `chat` as guest returns 401. In `AiTest.php`: `AiService::chat()` ignores a client `system` field (the system prompt sent to `claudeChatRequest` equals the built-in one; stub `claudeChatRequest` via a test double function defined before include), keeps only the last 10 history turns and truncates each to 2,000 characters.
- [ ] **Step 2:** Run both; expect FAIL.
- [ ] **Step 3:** Delete `api/claude.php`. `AiController::handlePost` requires `isLoggedIn()` (401 `ApiErrorCode::UNAUTHORIZED` otherwise). `AiService::chat()` never reads `$post['system']`; history capped as tested; `max_tokens` stays 900 server-side. Rate limit: 20 AI calls per user per hour.
- [ ] **Step 4:** Run tests; expect PASS. Add to `docs/GO_LIVE_IQPBOX.md` an "Upgrade to stage 1" note: check Anthropic usage and rotate the key if `ANTHROPIC_API_KEY`/`CLAUDE_API` was set.
- [ ] **Step 5:** Commit "security: remove open AI relay, require sign-in for AI chat".

### Task 2: Real client IP behind Cloudflare

**Files:**
- Create: `app/Security/ClientIp.php`, `config/cloudflare_ips.php`, `scripts/refresh_cloudflare_ips.php`
- Modify: `app/Security/SessionManager.php` (`isHttps()`), every `$_SERVER['REMOTE_ADDR']` read in `app/`, `config/`, `admin/`, `api/` (grep list in step 3)
- Test: `tests/php/ClientIpTest.php`

**Interfaces:**
- Produces: `ClientIp::get(?array $server = null): string`; `ClientIp::fromTrustedProxy(?array $server = null): bool`; `config/cloudflare_ips.php` returns `['v4' => [...CIDR...], 'v6' => [...CIDR...]]` (Cloudflare's published lists, dated in a comment).

- [ ] **Step 1: Failing tests:** `REMOTE_ADDR=173.245.48.10, CF-Connecting-IP=41.58.1.2` → `41.58.1.2`; `REMOTE_ADDR=102.89.3.4, CF-Connecting-IP=1.1.1.1` → `102.89.3.4` (forged header ignored); IPv6 Cloudflare range `2400:cb00::1` honoured; invalid header value falls back to `REMOTE_ADDR`; `isHttps()` true when trusted proxy sends `X-Forwarded-Proto: https`, false when untrusted sends it.
- [ ] **Step 2:** Run; expect FAIL.
- [ ] **Step 3:** Implement CIDR matching for v4 and v6 (`inet_pton` + mask). Replace direct reads: `grep -rn "REMOTE_ADDR" app config admin api --include=*.php` → each becomes `ClientIp::get()` (keep `ClientIp.php` itself as the only reader). `refresh_cloudflare_ips.php` downloads `https://www.cloudflare.com/ips-v4` and `/ips-v6` and rewrites the config, refusing to write an empty list.
- [ ] **Step 4:** Run; expect PASS. `grep -rn "REMOTE_ADDR" app config admin api --include=*.php | grep -v ClientIp.php` prints nothing.
- [ ] **Step 5:** Commit "security: trusted Cloudflare client IP".

### Task 3: Database rate limiter

**Files:**
- Create: `database/migrations/016_security.sql` (table `rate_limits`; later tasks append to this file), `app/Security/RateLimiter.php`
- Modify: `config/helpers.php:415` (`rateLimit()` delegates to `RateLimiter`), `app/Security/LoginThrottle.php` (DB-backed failures), `admin/login.php`, `app/Services/AuthService.php` (`login`, `register`, `forgotPassword`), `app/Middleware/ThrottleMiddleware.php`
- Modify: `cron/daily.php` (purge rows older than 1 day)
- Test: `tests/php/RateLimiterTest.php`, `tests/smoke.py`

**Interfaces:**
- Produces: table `rate_limits (bucket VARCHAR(64), key_hash CHAR(64), window_start INT, hits INT, PRIMARY KEY(bucket,key_hash,window_start))`.
- Produces: `RateLimiter::hit(string $bucket, string $key, int $max, int $windowSeconds): bool` (true = allowed; atomic `INSERT … ON DUPLICATE KEY UPDATE hits=hits+1` then read), `RateLimiter::retryAfter(string $bucket, string $key, int $windowSeconds): int`, `RateLimiter::clear(string $bucket, string $key): void`.
- Produces: `LoginThrottle::isLocked(string $email): bool` and `recordFailure(string $email)` keyed on email (5 / 15 min) and `ClientIp::get()` (20 / 15 min); `clearFailures(string $email)`.
- `rateLimit(string $key, int $max, int $window)` keeps its signature (bucket `legacy`) so untouched callers become DB-backed.

- [ ] **Step 1: Failing tests:** 5 hits allowed, 6th refused within window; new window allows again (inject time via optional `$now` param); two different keys independent. Smoke: 21 cookie-less `POST /admin/login.php` with valid token fetched each time but wrong password → at least the 21st shows the lock message; 6 failures on one email from fresh sessions → 6th locked.
- [ ] **Step 2:** Run; expect FAIL (smoke shows the v9 bypass).
- [ ] **Step 3:** Implement; migration `016_security.sql` creates `rate_limits`. Lock message: "Too many attempts. Try again in N minutes." (N from `retryAfter`).
- [ ] **Step 4:** Run; expect PASS. Re-run the 20-request cookie-less check from the audit against `/api/ai.php` (as a signed-in user): requests 21+ in the hour get 429.
- [ ] **Step 5:** Commit "security: database-backed rate limits".

### Task 4: Admin roles, live user checks, sign-out, CRM, SMTP setting

**Files:**
- Modify: `app/Security/Permission.php`, `config/helpers.php` (`auth()`, `isLoggedIn()`), `admin/index.php` (`user_status`, `user_role`, `save_settings`, settings form), `admin/login.php`, `admin/logout.php`, `admin/crm.php:5-6`, `admin/partials/*` (sign-out button), `index.html` (sign-out calls POST)
- Modify: `database/migrations/016_security.sql` (delete `smtp_pass` row from `app_settings`)
- Test: `tests/php/PermissionTest.php`, `tests/admin_e2e.py` (new)

**Interfaces:**
- Produces: `Permission::canManageUser(array $actor, array $target, ?string $newRole = null): bool` — superadmin may manage anyone except demoting/suspending the last active superadmin; admin may manage only `buyer|farmer|wholesaler|seller` targets and may not assign `admin|superadmin`; nobody manages themselves.
- Produces: `Permission::can()` gains `'crm.access' => isAdmin()`, `'settings.edit' => role === 'superadmin'`, `'payment.mark_paid' => role === 'superadmin'`.
- Produces: `auth(): ?array` reloads `id,name,email,role,status,avatar` from `users` once per request (static cache); if missing or `status != 'active'`, it clears the session and returns null.

- [ ] **Step 1: Failing tests** (`PermissionTest`): admin cannot promote to admin; admin cannot suspend a superadmin; superadmin cannot demote the last active superadmin; superadmin can demote one of two. (`admin_e2e.py`): sign in as admin in client A; superadmin suspends that admin in client B; client A's next `GET /admin/` redirects to `/admin/login.php`. A buyer with the right password on `/admin/login.php` gets exactly the uniform failure copy. `GET /admin/logout.php` no longer signs out (405); POST with token does. Superadmin opens `/admin/crm.php` without "Access Restricted".
- [ ] **Step 2:** Run; expect FAIL.
- [ ] **Step 3:** Implement. `user_role` allowed roles become `buyer,farmer,wholesaler,admin,superadmin`, gated by `canManageUser`. Remove `smtp_pass` from the settings allow-list and form. Logout accepts POST + CSRF only. Log the real admin-login failure reason with `LoggerService` (`failed_login`).
- [ ] **Step 4:** Run; expect PASS. `grep -rn "\['admin'," admin app api --include=*.php` shows no hard-coded role lists outside `Permission.php`.
- [ ] **Step 5:** Commit "security: admin hierarchy, live user checks, POST logout".

### Task 5: Two-step sign-in for admin and superadmin

**Files:**
- Create: `app/Security/Totp.php`, `admin/2fa.php` (enrol + verify screens), `admin/2fa_email.php` (send backup email code)
- Modify: `database/migrations/016_security.sql` (`user_2fa` table), `admin/login.php` (after password → 2FA step), `config/helpers.php` (`requireAdmin()` requires `$_SESSION['2fa_ok'] === true` when `admin_2fa_required`=1)
- Test: `tests/php/TotpTest.php`, `tests/admin_e2e.py`

**Interfaces:**
- Produces: table `user_2fa (user_id INT PK, secret_enc VARBINARY(255), confirmed_at DATETIME NULL, backup_codes_json TEXT, email_code_hash CHAR(64) NULL, email_code_expires DATETIME NULL)`. Secret encrypted with `sodium_crypto_secretbox` using a key derived from `.env` `APP_KEY` (add `APP_KEY=` to `.env.example`; installer prints a warning if empty and generates one into the docs instructions, never into the zip).
- Produces: `Totp::secret(): string` (base32, 20 bytes), `Totp::code(string $secret, ?int $time = null): string`, `Totp::verify(string $secret, string $code, ?int $time = null, int $window = 1): bool`, `Totp::uri(string $secret, string $email): string` (`otpauth://totp/IQP%20Farms:<email>?secret=…&issuer=IQP%20Farms`).
- Backup: 10 single-use codes (shown once, stored hashed); email code 6 digits, valid 10 minutes, rate-limited 3 per 15 minutes via `RateLimiter`.

- [ ] **Step 1: Failing tests:** RFC 6238 SHA-1 test vector (secret `12345678901234567890`, time 59 → `287082` for 6 digits); verify accepts ±1 step, rejects ±2; a used backup code fails the second time. E2E: admin without enrolment is sent to `/admin/2fa.php?enrol=1` after password; with enrolment, admin pages are refused until a valid code is entered.
- [ ] **Step 2:** Run; expect FAIL.
- [ ] **Step 3:** Implement. Enrolment shows the secret as text plus the `otpauth` URI as a QR (reuse `world/vendor/qrcode.min.js`). Failed codes count toward the login rate limit.
- [ ] **Step 4:** Run; expect PASS.
- [ ] **Step 5:** Commit "security: admin two-step sign-in".

### Task 6: State machines and audited admin money actions

**Files:**
- Create: `app/Support/StateMachine.php`
- Modify: `admin/index.php` actions `order_status`, `payment_status`, `payout_status`, `escrow_milestone_status`, `escrow_wallet_status`, `dispute_status`; admin order/payout/escrow forms show only allowed next statuses
- Test: `tests/php/StateMachineTest.php`, `tests/admin_e2e.py`

**Interfaces:**
- Produces: `StateMachine::allowed(string $entity, string $from): array` and `StateMachine::assert(string $entity, string $from, string $to): void` (throws `\DomainException` with message "Cannot change <entity> from <from> to <to>. Allowed: <list>.").
- Tables (spec's order machine mapped onto the two existing columns):
  - `order` (orders.status): `pending→processing|cancelled`, `processing→shipped|cancelled|refunded`, `shipped→delivered|refunded`, `delivered→refunded`. Moving past `pending` requires `payment_status='paid'`; `refunded` requires paid.
  - `payment` (orders.payment_status): `unpaid→paid`, `paid→refunded`. Never `paid→unpaid`.
  - `payout`: `requested→processing|rejected`, `processing→paid|rejected`.
  - `escrow`: `holding→partial_release|disputed|released|refunded`, `partial_release→released|disputed`, `disputed→released|refunded`.
- Every action runs inside `DB::conn()->beginTransaction()`/`commit()` and calls `audit($action, $entity, $id, $before, $after)`; payout changes now audited (`payout.update`).
- Note: no seller payout-request path exists today; this stage adds none (spec item 7 is satisfied by the payout machine + audit; requests come in Stage 3 if needed).

- [ ] **Step 1: Failing tests:** each allowed/blocked pair above; E2E: admin sets a delivered order to pending → flash shows the exact refusal copy and the DB is unchanged; payout `paid→requested` refused; payout change writes an `audit_trail` row.
- [ ] **Step 2:** Run; expect FAIL.
- [ ] **Step 3:** Implement for order, payout, escrow and dispute actions. Leave the `payment_status` action unchanged here; Task 7 replaces it with the mark-paid flow.
- [ ] **Step 4:** Run; expect PASS.
- [ ] **Step 5:** Commit "money: state machines and audited admin money actions".

### Task 7: One escrow per seller, never reset; manual mark-paid

**Files:**
- Create: `app/Services/EscrowService.php`, `database/migrations/017_escrow_per_seller.sql`
- Modify: `app/Services/PaymentVerifyService.php:141-152` (replace inline escrow insert and IQPScore single-seller lookup), `admin/index.php` (`payment_status` → mark-paid form), admin escrow/orders views (one row per seller)
- Test: `tests/php/EscrowTest.php`, `tests/payments_e2e.py` (add cases)

**Interfaces:**
- Produces: migration 017: table `order_sellers (order_id INT, seller_id INT, subtotal DECIMAL(12,2), shipping DECIMAL(12,2), status VARCHAR(32) DEFAULT 'pending', PRIMARY KEY(order_id,seller_id))`; drop unique `uq_escrow_order`, add unique `uq_escrow_order_seller (order_id, seller_id)`; add `orders.paid_manually_by INT NULL, paid_manually_reason VARCHAR(255) NULL, paid_manually_ref VARCHAR(120) NULL`; backfill `order_sellers` from `order_items`; insert an `app_settings` flag list `escrow_review_orders` with ids of existing paid multi-seller orders (shown in admin Escrow as "Needs manual review").
- Produces: `EscrowService::split(int $orderId): array` → list of `['seller_id'=>int,'subtotal'=>string,'shipping'=>string,'amount'=>string]`, shipping shared in proportion to subtotal, rounded to 0.01, remainder to the seller with the lowest `seller_id`; amounts sum exactly to `orders.total`.
- Produces: `EscrowService::openForOrder(int $orderId, int $actorId = 0): int` (number of escrow rows created now; inserts missing rows only — `INSERT IGNORE`; creates milestones 40/60 for new rows only; never updates existing rows). Called by `PaymentVerifyService::settle()` inside its transaction and by mark-paid. IQPScore recompute runs for every seller in the split.
- Produces: `EscrowService::markPaidManually(int $orderId, array $actor, string $reason, string $reference): void` — requires `Permission::can('payment.mark_paid')`, `mb_strlen(trim($reason)) >= 10`, non-empty reference, `StateMachine::assert('payment','unpaid','paid')`; sets the three new columns; logs `order_events` `payment_marked_paid_manually`; calls `openForOrder`. Admin UI shows the warning "The gateway did not confirm this payment."

- [ ] **Step 1: Failing tests:** two-seller order (A: 2×₦650 = ₦1,300, B: 1×₦1,800, shipping ₦1,000, total ₦4,100). Shipping shares: A = round(1000×1300/3100, 2) = 419.35, B = 580.65. Expected escrow amounts: A 1,719.35, B 2,380.65, sum 4,100.00. `openForOrder` twice → 2 rows, second call returns 0. After releasing A's escrow, `openForOrder` again leaves A `released`. `markPaidManually` by admin → refused; by superadmin with 5-char reason → refused; valid → order paid, 2 escrows. `payments_e2e.py`: webhook then return page for the same two-seller order → 2 escrows, amounts as above.
- [ ] **Step 2:** Run; expect FAIL.
- [ ] **Step 3:** Implement and wire both callers; remove the old `ON DUPLICATE KEY UPDATE … status="holding"` statements entirely.
- [ ] **Step 4:** Run; expect PASS. Run migration twice on a copy of the DB; second run changes nothing.
- [ ] **Step 5:** Commit "money: one escrow per seller, never reset; manual mark-paid".

### Task 8: Stock return, order expiry, escrow auto-release

**Files:**
- Create: `app/Services/StockService.php`, `app/Services/OrderLifecycleService.php`
- Modify: `admin/index.php` (`order_status` cancel/refund path), `app/Services/PaymentVerifyService.php` (refuse settling cancelled/expired orders), `cron/reconcile_payments.php` (calls expiry + auto-release), `database/migrations/018_order_lifecycle.sql`
- Test: `tests/php/LifecycleTest.php`, `tests/payments_e2e.py`

**Interfaces:**
- Produces: migration 018: `orders.stock_returned_at DATETIME NULL`, `orders.expired_at DATETIME NULL`, `escrow_milestones.auto_release_at DATETIME NULL`; settings `order_expiry_hours`=24, `escrow_auto_release_days`=7, `platform_fee_percent`=0 (inserted only if missing).
- Produces: `StockService::returnForOrder(int $orderId): bool` — inside the caller's transaction; `UPDATE orders SET stock_returned_at=NOW() WHERE id=? AND stock_returned_at IS NULL` guards double return; then `stock = stock + qty` per item. Returns false if already returned.
- Produces: `OrderLifecycleService::cancel(int $orderId, array $actor, string $reason): void`, `::refund(int $orderId, array $actor, string $reason): void`, `::expireUnpaid(?int $now = null): int` (orders `payment_status='unpaid' AND status='pending' AND created_at < now - order_expiry_hours`), `::autoReleaseDue(?int $now = null): int` (milestones with `auto_release_at <= now`, wallet not disputed).
- Seller marking dispatched sets `auto_release_at` on the delivery milestone to dispatch + `escrow_auto_release_days`. A buyer dispute clears it.
- `PaymentVerifyService::settle()` on an order with `status IN ('cancelled')` or `expired_at IS NOT NULL`: does not mark paid; records `order_events` `payment_after_expiry` and calls `notifyAdmin('Refund needed', …)`; returns `['ok'=>false,'reason'=>'expired']`.

- [ ] **Step 1: Failing tests:** cancel returns stock once (second cancel/refund does not add again); expiry at 23h59 leaves order, at 24h01 cancels and restocks; settle after expiry refuses and leaves stock unchanged; auto-release releases the 60% milestone after 7 days and not if disputed.
- [ ] **Step 2:** Run; expect FAIL.
- [ ] **Step 3:** Implement and add to the 10-minute cron.
- [ ] **Step 4:** Run; expect PASS.
- [ ] **Step 5:** Commit "money: stock return, unpaid expiry, escrow auto-release".

### Task 9: Real homepage numbers and honest features

**Files:**
- Create: `app/Services/StatsService.php`, `api/stats.php` (+ route `api.stats` in `routes/api.php`)
- Modify: `index.html` — `HomePage` stat tiles (around line 451), hero badges, `Header` nav items (line ~334), `Footer` (line ~950–958), `DashboardPage` links (line ~1536, 1664), `VALID_TABS` and `pages` (line ~1793, 1877), `GATEWAYS` (line ~241), `window.__iqpSettings.gateways` (line 153), meta/OG/Twitter descriptions (lines 7–23)
- Modify: `api/settings.php` (gateways from real key presence)
- Test: `tests/php/StatsTest.php`, `tests/real_content.py` (new)

**Interfaces:**
- Produces: `StatsService::homepage(): array` → `['sellers'=>?int,'products'=>?int,'paid_orders'=>?int,'states'=>?int,'buyer_countries'=>?int]`, each null when below `stats_min_display` (default 10); cached 5 minutes in `CacheService`.
- Produces: `GET /api/stats.php` → `{"success":true,"stats":{…}}`.
- Produces: `features_enabled` setting read by `api/settings.php` as `features: string[]`; SPA shows FarmPass, IQPScore, CropChain, Weather, Insurance, AgriLend, Farm Store, Farm Work, Community only when listed (all off by default); `export` stays.
- Produces: `api/settings.php` `gateways` = `{paystack: bool(key set), flutterwave: bool(key set), wallet: true}`; Forgelayer/crypto entries and `CryptoModal` removed.

- [ ] **Step 1: Failing tests:** `StatsTest`: with 3 sellers → `sellers` null; with 12 → 12. `real_content.py` (Playwright, same route stubs as the audit script): homepage contains none of `12,400`, `2.8B`, `98.7`, `NAFDAC Verified`, `USDT`, `AgriLend`, `CropChain`, `since 2014`, `💯`; with stats below the floor, the tiles show the call to action "Be one of the first sellers on IQP Farms"; menu has no item that renders the Export page under another name; `?tab=lend` falls back to home.
- [ ] **Step 2:** Run; expect FAIL.
- [ ] **Step 3:** Implement. Hero copy rewritten without unverifiable claims (owner can re-add via setting `home_claims`, plain text, default empty). Meta/OG/Twitter descriptions: "Buy and sell Nigerian farm produce: cassava, yam, pepper, plantain, cocoa and more, direct from farms in Ibadan and across Nigeria, with escrow-protected payments." No growth arrows.
- [ ] **Step 4:** Run; expect PASS.
- [ ] **Step 5:** Commit "content: real homepage numbers, honest features and gateways".

### Task 10: Verified NAFDAC badge and dated market prices

**Files:**
- Modify: `database/migrations/019_verification.sql` (`products.nafdac_no VARCHAR(40) NULL`, `products.nafdac_status VARCHAR(16) DEFAULT 'none'`, `market_prices.source VARCHAR(120) NULL`)
- Modify: seller product form (`index.html` DashboardPage listing form; `api/marketplace.php` product save) to accept `nafdac_no` (sets status `pending`); `admin/index.php` Verifications section lists pending NAFDAC numbers with Approve/Reject (audited); product cards show "NAFDAC approved" only when `nafdac_status='approved'`
- Modify: `app/Controllers/Api/MarketController.php` `latest` returns `source` and `recorded_at`; SPA ticker and `HomeMarketPrices` show source and date and grey rows older than 7 days with "last updated <date>"
- Test: `tests/php/VerificationTest.php`, `tests/real_content.py`

- [ ] **Step 1: Failing tests:** product with `nafdac_status='pending'` has no badge in `/api/marketplace.php?action=products` output (`nafdac_badge:false`); approved → true; admin approve writes audit. Ticker row from 8 days ago renders with class `stale` and the text "last updated".
- [ ] **Step 2:** Run; expect FAIL.
- [ ] **Step 3:** Implement.
- [ ] **Step 4:** Run; expect PASS.
- [ ] **Step 5:** Commit "content: verified NAFDAC badge, dated market prices".

### Task 11: Farm World counts are real-only (proof)

**Files:**
- Test: `tests/php/WorldCountsTest.php`, `tests/world_counts.py` (new)
- Modify only if a test fails: `app/Services/WorldService.php` (`sync`, `city`), `world/js/main.js`, `world/js/life.js`

- [ ] **Step 1: Tests:** with zero presence rows, `WorldService::city()` and `sync()` report `here=0`, `live_stalls=[]`; with two presence rows → 2. `world_counts.py` (Playwright): load `/world/#ibadan` as a guest with no other visitors; the HUD "here" count reads "Just you here" while extras are visible; extras are not in `S.peers` and not clickable as people.
- [ ] **Step 2:** Run. If PASS (expected: v3 already excludes extras), keep the tests as regression guards; if FAIL, fix the count source and rerun.
- [ ] **Step 3:** Commit "test: world counts real people only".

### Task 12: Stage checks, docs and the stage-1 zip

**Files:**
- Modify: `CHANGELOG.md`, `docs/PAYMENTS.md` (per-seller escrow, mark-paid, expiry, auto-release), `docs/GO_LIVE_IQPBOX.md` (stage-1 upgrade steps: back up, upload, `php scripts/install_db.php --seed`, set `APP_KEY`, enrol admin two-step sign-in, check Cloudflare proxy, rotate Anthropic key if it was set, `php scripts/refresh_cloudflare_ips.php` monthly cron), `docs/KNOWN_ISSUES.md`, `.env.example` (`APP_KEY=`), `README.md`

- [ ] **Step 1:** Run everything: `php tests/php/run.php`, `python3 tests/smoke.py`, `python3 tests/payments_e2e.py`, `python3 tests/admin_e2e.py`, `python3 tests/real_content.py`, `python3 tests/world_counts.py`, `python3 tests/world_overlap.py` against local Apache. Expected: all PASS.
- [ ] **Step 2:** Fresh install: drop all tables, `php scripts/install_db.php --seed` from a clean package copy → 0 FAILED; run again → 0 FAILED, no changes; re-run Step 1 smoke and payments.
- [ ] **Step 3:** Package `iqp-farms-marketplace-v10-stage1.zip` with the v9 exclusions (no `.env`, logs, cache, test banners, `node_modules`, tiles JSON, `osm_markets.json`, `tests/setup_local.php` output). Secret scan (`sk_live_|sk_test_|FLWSECK|APP_KEY=.+|-----BEGIN`) → no hits; `unzip -l | grep -E "\.env$|\.log$"` → nothing.
- [ ] **Step 4:** Write the tested / not-tested list into `docs/KNOWN_ISSUES.md` (not tested: LiteSpeed, MySQL 8, real Paystack/Flutterwave, real Cloudflare proxy, email delivery of 2FA codes).
- [ ] **Step 5:** Commit "release: stage 1"; deliver the zip.
