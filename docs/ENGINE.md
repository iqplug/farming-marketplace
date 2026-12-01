# Marketplace engine

## Flow
1. **Browse:** `GET /api/marketplace.php?action=products|product` (public).
2. **Cart:** `cart`, `cart_add`, `cart_update`, `cart_remove` (login required). Cart rows include `image_path`.
3. **Checkout** (`action=checkout`): creates an **unpaid** order, atomically reserves stock (`UPDATE … SET stock=stock-? WHERE stock>=?`; fails with "Insufficient stock" if short), 1% platform fee, shipping 0.
4. **Pay** (`POST /api/payment_verify.php`, login required): methods `wallet` (debit, no reference needed), `paystack`, `flutterwave` (server-side verify of reference, amount and currency; references are unique and cannot be replayed). `manual` is admin-only. On success: order → paid, escrow HOLD, notifications.
5. **Escrow:** funds stay held until release; `cron/daily.php` reconciles ledger vs `escrow_wallets` nightly.

## Auth & CSRF
Session auth. `api/auth.php` (`register`, `login`, `me`) returns a `csrf_token`; send it with state-changing requests.

## Middleware stack (API)
cors → api security → version → log → api key → throttle (120 req/60s).

## Other endpoints
`api/market.php` (prices), `api/ai.php` + `api/claude.php` (assistant), `api/rfq.php`, `api/messages.php`, `api/notifications.php`, `api/score.php` (IQPScore), `api/settings.php`. Versioned copies in `api/v1/`.

## Security fixes made in this package
Orders were previously creatable as "paid" without payment, payment verification could be bypassed, and stock could oversell under concurrent checkouts. All three are fixed and were tested, including with real concurrent requests.
