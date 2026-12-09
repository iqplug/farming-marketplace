#!/bin/bash
# Whole-engine security and robustness sweep (full scan, December 2026). LOCAL TEST COPY ONLY: it plants test data,
# signs in as the test users and sends thousands of hostile requests. Exits non-zero if anything is found.
#   tests/security_sweep/run.sh [base_url]       results in $SWEEP_DIR (default /tmp/iqp-sweep)
set -u
cd "$(dirname "$0")/../.."
export IQP_BASE="${1:-http://127.0.0.1:8110}" SWEEP_DIR="${SWEEP_DIR:-/tmp/iqp-sweep}"; mkdir -p "$SWEEP_DIR"
[ "$(php -r 'require "config/helpers.php"; echo getenv("APP_ENV");')" = local ] || { echo "Refusing: APP_ENV is not local"; exit 2; }
start=$(date -u "+%Y-%m-%d %H:%M:%S"); D=tests/security_sweep; fail=0
python3 $D/inventory.py && python3 $D/targets.py || exit 1
php $D/plant.php > "$SWEEP_DIR/ids.json" || { echo "planting test data failed"; exit 1; }
python3 $D/sweep.py 2>/dev/null | tee "$SWEEP_DIR/sweep.txt"
python3 - <<PY || fail=1
import json; r = json.load(open("$SWEEP_DIR/result.json"))
bad = [f for f in r["findings"] if not (f["file"] == "api/haulage.php" and f["action"] == "mine")]   # a booked load shows its hauler's phone to the poster: intended
print("access sweep: leaks/writes", len(bad), "server errors", len(r["errors500"])); raise SystemExit(1 if bad or r["errors500"] else 0)
PY
python3 $D/admin_sweep.py | tee "$SWEEP_DIR/admin_sweep.txt"; head -1 "$SWEEP_DIR/admin_sweep.txt" | grep -q '^\[\]$' || fail=1
python3 $D/fuzz.py 2>/dev/null | tee "$SWEEP_DIR/fuzz.txt"; grep -q "issues 0" "$SWEEP_DIR/fuzz.txt" || fail=1
python3 $D/admin_fuzz.py | tee "$SWEEP_DIR/admin_fuzz.txt"; grep -q '^\[\]$' "$SWEEP_DIR/admin_fuzz.txt" || fail=1
python3 - <<PY || fail=1
import json
n = 0
for line in open("storage/logs/exceptions.log"):
    try: j = json.loads(line)
    except Exception: continue
    if j.get("timestamp", "") >= "$start": n += 1; print("  exception:", j.get("message", "")[:160])
print("server exceptions during the sweep:", n); raise SystemExit(1 if n else 0)
PY
echo "security sweep: $([ $fail = 0 ] && echo 'all clear' || echo 'PROBLEMS FOUND')"; exit $fail
