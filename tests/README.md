# Tests

Local install only (`APP_ENV=local` in `.env`). Create the test accounts first: `php tests/setup_local.php` (password `LocalTestPass123!`).
- `php tests/php/run.php [filter]` — unit checks against the local database.
- `python3 tests/admin_e2e.py http://127.0.0.1:8110` — admin security, two-step sign-in, money status rules.
- `python3 tests/payments_e2e.py http://127.0.0.1:8110` with SELLER/BUYER/ADMIN env vars set to `t-sellera@test.local`, `t-buyer@test.local`, `t-super@test.local`.
- `python3 tests/real_content.py` and `python3 tests/world_counts.py` — need Python Playwright + Chromium.
`python3 tests/smoke.py http://localhost:8000` — pages, blocked folders, 405 handling, public APIs; set `SMOKE_EMAIL`/`SMOKE_PASSWORD` for login + CSRF checks. No dependencies.

## Farm World HUD overlap test
`python3 tests/world_overlap.py http://your-site` needs Python Playwright with Chromium (`pip install playwright && playwright install chromium`). It opens /world/ at 360, 390, 768, 1280 and 1920 px and fails if any HUD controls overlap or leave the screen.
