# IQP Farms Marketplace (v5)

PHP 8.1+ / MariaDB backend with a React single-page storefront (`index.html`). Buyers browse a catalog, check out, pay by wallet, Paystack or Flutterwave, and funds sit in escrow until delivery.

## Quick start (local)

```bash
cp .env.example .env            # fill DB_*; leave payment keys empty locally
php scripts/install_db.php --seed       # schema + migrations + 10-product catalog
php scripts/create_admin.php --email=you@example.com --name="You" --role=superadmin
php -S 127.0.0.1:8080 -t .
```
Open http://127.0.0.1:8080/ (shop) and http://127.0.0.1:8080/world/ (3D world). Full steps: [docs/LOCAL_SETUP.md](docs/LOCAL_SETUP.md).

## Documentation
| Doc | Covers |
|---|---|
| [LOCAL_SETUP](docs/LOCAL_SETUP.md) | Install, run, seed, test |
| [WORLD](docs/WORLD.md) | **3D shared Africa marketplace** (`/world/`): every Nigerian state + Africa, real streets, chat, shopping, quality tiers |
| [PAYMENTS](docs/PAYMENTS.md) | Paystack/Flutterwave hosted payments, webhooks, reconciliation, wallet, paid ads |
| [REALTIME](docs/REALTIME.md) | Optional WebSocket server for large crowds (polling fallback) |
| [ENGINE](docs/ENGINE.md) | How the marketplace engine works: cart, checkout, payment, escrow, API |
| [CONFIGURATION](docs/CONFIGURATION.md) | Every environment variable |
| [GO_LIVE_IQPBOX](docs/GO_LIVE_IQPBOX.md) | **Step-by-step: host on cPanel and go live at iqpbox.com** |
| [MARKET_DATA](docs/MARKET_DATA.md) | How the price ticker gets its (admin-entered) data |
| [CHANGELOG](CHANGELOG.md) | What v6 restructured, removed and fixed |
| [THIRD_PARTY_SERVICES](docs/THIRD_PARTY_SERVICES.md) | Paystack, Flutterwave, Claude, Telegram, SMS, etc. |
| [BACKUP_RESTORE](docs/BACKUP_RESTORE.md) | `scripts/backup.sh` / `restore.sh` |
| [CATALOG_AND_IMAGES](docs/CATALOG_AND_IMAGES.md) | 123-product catalog, image workflow and sourcing rules |
| [KNOWN_ISSUES](docs/KNOWN_ISSUES.md) | What is fixed, what remains |

## ⚠ Before you go live
1. **Rotate every credential that was in the original zips** (database password, Claude API key, Telegram bot token, Twilio token, SMTP password, `MARKET_*` secrets). Treat them as exposed. This package ships none.
2. Put `.env` **above** the webroot (see `MOVE_ENV_ABOVE_WEBROOT.txt`).
3. Set `PAYSTACK_SECRET_KEY` and/or `FLW_SECRET_KEY`, or card payments will not verify (by design they fail closed).
4. The catalog has 123 products but only 9 can go live: **114 need your own photo and a real price** (hidden until then). See CATALOG_AND_IMAGES.
5. Replace stock photos with your own. `ripe-plantain.jpg` has a visible Vecteezy watermark (see CATALOG_AND_IMAGES).
