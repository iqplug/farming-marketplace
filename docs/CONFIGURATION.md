# Configuration

Load order: real environment variables, then `.env` (the loader checks `$IQP_ENV_FILE`, the app root, then the directory above the webroot). Copy `.env.example`; every value there is a blank placeholder.

| Group | Variables | Notes |
|---|---|---|
| Core | `APP_ENV`, `SITE_URL`, `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASS` | `SITE_URL` must match the public URL (https in production). |
| Contact | `ADMIN_EMAIL`, `SUPPORT_EMAIL`, `SUPPORT_PHONE`, `TELEGRAM_BOT_TOKEN`, `TELEGRAM_ADMIN_CHAT_ID` | Telegram alerts optional. |
| Payments | `PAYSTACK_SECRET_KEY`, `FLW_SECRET_KEY` | **Required** for those methods; empty means verification fails closed. |
| AI | `CLAUDE_API`, `ANTHROPIC_API_KEY`, `OPENAI_API` | Server-side only. |
| SMS | `SMS_PROVIDER` = twilio\|vonage\|africastalking\|termii plus that provider's keys | Optional. |
| Market data | `FAO_API_URL`, `WORLDBANK_API_URL`, `NIGERIANPRICE_*`, `EXCHANGE_*`, `MARKET_CACHE_TTL` | Optional; see `MARKET_DATA_DECISION.md`. Prices otherwise come from admin entry only. |
| Tuning | `MAX_IMAGE_UPLOAD_BYTES`, `SESSION_NAME`, `SESSION_LIFETIME`, `PASSWORD_MIN_LENGTH`, `PASSWORD_REQUIRE_SPECIAL`, `CACHE_DRIVER`, `CACHE_DIR`, `CSP_REPORT_URI` | |
| Seeding | `COMPANY_SELLER_EMAIL`, `COMPANY_SELLER_PASSWORD`, `IQP_ADMIN_PASSWORD`, `KEEP_DAYS` | Used by scripts only. |

Never commit `.env`. Rotate any secret that has been shared in a zip, chat or repo.
