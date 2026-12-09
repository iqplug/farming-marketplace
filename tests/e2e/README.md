# IQP end-to-end tests (Playwright, Python)

Written for the December 2026 checkup. Put this folder at `tests/e2e/` in the project.

    pip install pytest playwright && playwright install chromium
    npm i axe-core            # for test_a11y.py
    IQP_BASE=http://127.0.0.1:8110 AXE_JS=node_modules/axe-core/axe.min.js pytest -q tests/e2e

Run only against a local copy: the fixtures reset test users, products and rate limits in the database.
Tests that name a checkup finding (F-01 ...) pin that fix. Also run by `tests/run_all.sh` and GitHub Actions.
