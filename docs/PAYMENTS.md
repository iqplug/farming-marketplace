# Payments, webhooks and paid ads

Card, bank-transfer and USSD payments use **Paystack** and **Flutterwave hosted payment pages** (redirect flow). No third-party
script runs on our pages, so the strict Content-Security-Policy is unchanged. The IQP wallet pays instantly.

## What can be paid
| Purpose | Where | After payment |
|---|---|---|
| Order | Marketplace checkout and order page ("Pay ₦… to start processing"); Farm World cart (🛒) | Order marked paid once, escrow opened, buyer and seller notified |
| Billboard | Farm World → Menu → My shop & ads → Ads | Goes to **admin review**; approval starts the booked days; rejection refunds the full amount to the seller's wallet |
| Featured stall / Sponsored search | same | Starts immediately |
| Wallet top-up | same (₦100 – ₦1,000,000) | Wallet credited once |

## How a payment is settled (exactly once)
1. `api/pay.php?action=start` creates a row in `payment_intents` with a unique reference (`ORD-…`, `ADB-…`, `ADP-…`, `TOP-…`) and sends the buyer to the gateway.
2. Whichever comes first settles it: the buyer returning (`api/pay.php?action=return`), the signed webhook, or the reconciliation job.
3. Before giving value the server **re-verifies with the gateway**: status successful, currency NGN, amount ≥ expected, reference matches.
4. The intent is claimed with an atomic update, so return + webhook + cron can never settle twice. Orders are also protected by the unique `(gateway, reference)` check and a row lock.
5. If money arrives but cannot be applied (for example an ad hold expired and the slot was taken), the amount is **credited to the user's wallet** and admins are notified. No payment is ever lost.

## Orders and escrow (v10 stage 1)
- **One escrow per seller.** A buyer pays once per order. Each seller on the order gets their own escrow: their items plus a share of shipping in proportion to their items (worked in kobo; the shares add up to the order total exactly). Each escrow has a 40% "dispatch" and a 60% "delivery" milestone.
- **Created once.** Escrow is created inside the same database transaction that marks the order paid. A second webhook, the return page and an admin can never reset it.
- **Release.** An admin can release a milestone; the buyer's "Confirm delivery" releases each seller's remaining milestones. Every release is one `RELEASE` entry in `wallet_ledger` for that seller. A disputed escrow is never released automatically.
- **Auto-release.** When an admin marks an order shipped, the clock starts: if the buyer has not confirmed delivery within `escrow_auto_release_days` (default 7), the 10-minute cron releases the milestones, unless an admin has set that escrow to disputed (buyers report problems by contacting you; there is no in-app button yet).
- **Unpaid orders.** New orders are `pending` until paid. After `order_expiry_hours` (default 24) an unpaid order is cancelled and its stock goes back on sale. If money still arrives for it, the order is not marked paid; an `order_events` row `payment_after_expiry` is written and the admin is emailed to refund.
- **Manual mark-paid.** Only the superadmin, with a reason (10+ characters) and the bank or gateway reference. Use it only when you can see the money.
- **Allowed status changes** are listed in `app/Support/StateMachine.php`. Anything else is refused with a message naming the allowed next steps.
- **Existing orders.** Paid orders that already had items from two or more sellers are listed in Admin → Escrow as "Needs manual review".

## Set up (cPanel)
1. In `.env` (above the webroot): `PAYSTACK_SECRET_KEY`, `FLW_SECRET_KEY`, `FLW_SECRET_HASH`, and `SITE_URL=https://iqpbox.com`.
2. Paystack dashboard → Settings → API Keys & Webhooks → Webhook URL: `https://iqpbox.com/api/webhooks/paystack.php`. Callback URL can stay empty (we send it per payment).
3. Flutterwave dashboard → Settings → Webhooks → URL `https://iqpbox.com/api/webhooks/flutterwave.php`, type a **Secret hash** and put the same value in `FLW_SECRET_HASH`. Tick "Enable webhook retries".
4. cPanel → Cron Jobs: `*/10 * * * * php /home/USER/public_html/cron/reconcile_payments.php` (re-checks pending payments, expires ones older than 48 h, releases unpaid ad holds).
5. Admin → 🌍 Farm World shows which keys are present, the webhook URLs, payments, webhook events and a "Re-check pending payments now" button.

Webhook security: Paystack requests must carry `x-paystack-signature` = HMAC-SHA512 of the raw body with the secret key; Flutterwave requests must carry `verif-hash` equal to `FLW_SECRET_HASH`. Anything else gets HTTP 401. Each event is stored once in `payment_events` (duplicates are ignored with HTTP 200, so the gateway stops retrying).

## Sandbox checklist (with your TEST keys, before going live)
1. Put `sk_test_…` (Paystack) and `FLWSECK_TEST-…` (Flutterwave) keys in `.env`, set the webhook URLs in each dashboard's **test mode**.
2. Buy a product with Paystack using test card 4084 0840 8408 4081 → you return to the order page showing "Payment confirmed"; Admin → Payments shows it `paid`; Webhook events shows `charge.success … paid`.
3. Repeat with Flutterwave (test card from their docs) → `charge.completed … paid`.
4. Close the tab on the gateway page after paying once → within 10 minutes the cron (or the admin button) marks it paid.
5. Book a billboard, pay, then reject it in admin → the seller's wallet shows the refund.
6. Switch to live keys only after all five pass.

## Local testing without a gateway
`tests/payments_e2e.py` runs 24 checks (booking, hold, pay, review, refund, signed/duplicate/tampered webhooks, wallet, promotions, order checkout) against a **local** install with `APP_ENV=local` and `PAYMENTS_FAKE_GATEWAY=1`, which swaps the gateway for a stand-in page. That switch is ignored when `APP_ENV=production`.

## Not tested
Real Paystack or Flutterwave calls (no keys and no network access to them from the build environment). Field names follow their public docs; run the sandbox checklist before launch.

## Crypto: USDT / USDC through ForgeLayer (v12)

Off until `FORGELAYER_API_KEY` and `FORGELAYER_WEBHOOK_SECRET` are set. Get legal advice first (CBN rules on crypto from Nigerian customers).

1. The buyer places the order, then on the order page picks a token and network (Ethereum, BNB Smart Chain or Tron, as ForgeLayer offers).
2. IQP asks ForgeLayer for a deposit address for that order and fixes the price for 15 minutes: naira total ÷ the USD rate in Admin → Currencies, plus `FORGELAYER_FX_MARGIN` percent (default 1), rounded up to the cent.
3. ForgeLayer sends `deposit_confirmed` to `/api/webhooks/forgelayer.php`, signed with HMAC-SHA256 of the body in `X-Webhook-Signature`. IQP refuses unsigned messages and messages more than 5 minutes old, counts each transaction once, and checks the token contract.
4. When the confirmed total reaches the amount, the order is paid into escrow like a card payment (gateway `forgelayer`, reference `FL-<tx hash>`). Part payments wait for a top-up at the same address.
5. A wrong token, an extra payment, or a payment more than an hour after the quote expired goes to Admin → 🪙 Crypto payments for staff to Accept or mark Returned. Coins are returned by hand from the ForgeLayer account.
