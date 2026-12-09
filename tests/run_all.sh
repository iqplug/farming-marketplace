#!/bin/bash
# Full local suite: every browser test, then the PHP tests. Local test machine only.
#   ENV_FILE=/path/to/.env tests/run_all.sh [base_url]      Logs go to $OUT (default /tmp/iqp-suite).
cd "$(dirname "$0")/.."
ENV_FILE="${ENV_FILE:-$(cd .. && pwd)/.env}"; BASE="${1:-http://127.0.0.1:8110}"; O="${OUT:-/tmp/iqp-suite}"; mkdir -p "$O"
[ -f "$ENV_FILE" ] && { set -a; . "$ENV_FILE"; set +a; }
[ "${APP_ENV:-}" = local ] || { echo "Refusing: APP_ENV is not local"; exit 2; }
export SELLER_EMAIL=t-sellera@test.local BUYER_EMAIL=t-buyer@test.local ADMIN_EMAIL=t-super@test.local
export SELLER_PASSWORD='LocalTestPass123!' BUYER_PASSWORD='LocalTestPass123!' ADMIN_PASSWORD='LocalTestPass123!' BASE
(pgrep mysqld >/dev/null || (mysqld_safe >/dev/null 2>&1 &)); (pgrep apache2 >/dev/null || apachectl -k start 2>/dev/null); sleep 3
fail=0
for t in security_exposure security_access sms_admin phone_flow phone_ui seller_listing listing_edit_ui reviews_ui golive_perf_ui prices_ui payouts_ui currency_ui bags_ui marketdays_ui groupbuys_ui crypto_ui auctions_ui haulage_ui partners_ui partner_api_ui pwa_ui v13a_ui worldv13_ui v13c_ui v14_fixes_ui v14_phase1_ui v14_agent_export_ui crawl_ui \
         seo_v11 smoke seo_urls guest_errors page_weight a11y_scan real_content admin_e2e admin_look payments_e2e trade_e2e \
         world_assets world_models world_counts world_overlap world_drive world_look world_stream world_real_tiles world_sound world_trade world_budget; do
  [ -f "tests/$t.py" ] || { echo "$t: MISSING"; fail=1; continue; }
  php tests/clear_rate_limits.php >/dev/null 2>&1
  timeout 1500 python3 "tests/$t.py" "$BASE" > "$O/$t.log" 2>&1 || fail=1
  echo "$t: $(tail -1 "$O/$t.log")"
done
php tests/php/run.php > "$O/php.log" 2>&1 || fail=1; echo "php: $(tail -1 "$O/php.log")"
# End-to-end and accessibility tests (pytest + Playwright; axe-core from AXE_JS or node_modules)
php tests/clear_rate_limits.php >/dev/null 2>&1
IQP_BASE="$BASE" IQP_ROOT="$(pwd)" AXE_JS="${AXE_JS:-node_modules/axe-core/axe.min.js}" timeout 2400 python3 -m pytest -q -p no:cacheprovider tests/e2e > "$O/e2e.log" 2>&1 || fail=1
echo "e2e: $(tail -1 "$O/e2e.log")"
# Whole-engine security and bad-input sweep (tests/security_sweep/README.md)
php tests/clear_rate_limits.php >/dev/null 2>&1
SWEEP_DIR="$O/sweep" timeout 3600 bash tests/security_sweep/run.sh "$BASE" > "$O/security_sweep.log" 2>&1 || fail=1
echo "security_sweep: $(tail -1 "$O/security_sweep.log")"
exit $fail
