# Market prices

The price ticker shows **only prices an admin has entered**. Nothing is generated or simulated.

- **Enter prices:** Admin panel → Market prices (writes to `market_prices`: crop, price per MT, change, trend, volume, `recorded_at`).
- **Read prices:** `GET /api/market.php?action=latest` (newest row per crop) and `?action=crops`.
- **Ticker:** `LiveMarketTicker` in `index.html` polls every 60 s and renders nothing when the table is empty. It also shows a "stale" state when the newest entry is old.
- **Cache:** saving a price clears the cache (`bustCache()`), so the ticker updates within a minute.

## History
Earlier versions generated prices with `mt_rand()` in a cron job, and a separate "market intelligence" subsystem (provider adapters, migration 004, `api/ai_market.php`) clashed with the `market_prices` table. Both were removed in v6. The v6 zip is the restore point if you want them back.

## Automating later
If you want automatic prices, add a cron job that inserts rows into `market_prices` from a source you are licensed to use, with the real observation time in `recorded_at`. Do not insert random values.
