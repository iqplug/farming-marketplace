# Tests
`python3 tests/smoke.py http://localhost:8000` — pages, blocked folders, 405 handling, public APIs; set `SMOKE_EMAIL`/`SMOKE_PASSWORD` for login + CSRF checks. No dependencies.

## Farm World HUD overlap test
`python3 tests/world_overlap.py http://your-site` needs Python Playwright with Chromium (`pip install playwright && playwright install chromium`). It opens /world/ at 360, 390, 768, 1280 and 1920 px and fails if any HUD controls overlap or leave the screen.
