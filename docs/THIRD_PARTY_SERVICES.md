# Third-party services

| Service | Used for | Config | Status |
|---|---|---|---|
| Paystack | Card/bank payments, server-side verify | `PAYSTACK_SECRET_KEY` | Code complete; **not tested against live Paystack** |
| Flutterwave | Same | `FLW_SECRET_KEY` | Same |
| Claude (Anthropic) API | Farm assistant, `api/claude.php` | `CLAUDE_API` / `ANTHROPIC_API_KEY` | Needs a valid key; untested here |
| Telegram Bot | Admin alerts | `TELEGRAM_BOT_TOKEN`, `TELEGRAM_ADMIN_CHAT_ID` | Optional |
| Twilio / Vonage / Africa's Talking / Termii | SMS | `SMS_PROVIDER` + keys | Optional; untested |
| PHP `mail()` | Email | host MX/SPF/DKIM | Deliverability depends on host |
| Market data (FAO, World Bank, NigerianPrice, exchange rates) | Price feeds | `*_API_URL/KEY` | Optional; see `MARKET_DATA_DECISION.md` |
| Forgelayer / NOWPayments | Referenced in original code | n/a | Could not be verified; not required |
| cdnjs (React 18.3.1), Google Fonts (Inter), Instagram embed | Front end | none | Need outbound internet in the browser |

Keep all secret keys server-side and out of git.
