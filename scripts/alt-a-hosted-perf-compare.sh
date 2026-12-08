#!/usr/bin/env bash
# Compare Inbox HTTP timings: deployed pin (composer lock) vs Alt-A tip overlay.
# Same Stancl shop, same dataset, authenticated Edward session.
set -euo pipefail

BASE="${BASE_URL:-https://lnpa031.ark-a03-1.test}"
STANCL="${STANCL_ROOT:-/Users/edwardsoares/Herd/ark-stancl-a03-2}"
CORE="${CORE_ROOT:-/Users/edwardsoares/Herd/ark-core}"
EVIDENCE="${EVIDENCE_DIR:-$CORE/docs/communications/evidence/alt-a-stabilization-2026-12/perf}"
HUB_ID="${HUB_ID:-4}"
SWITCH_ID="${SWITCH_ID:-7}"
PASS="${ARK_ALT_A_ACCEPTANCE_PASSWORD:-password}"
EMAIL='edward@alt-a-acceptance.test'

mkdir -p "$EVIDENCE"
JAR=$(mktemp)
trap 'rm -f "$JAR"' EXIT

login() {
  local html csrf
  html=$(curl -sk -L -c "$JAR" -b "$JAR" "$BASE/app/login")
  csrf=$(printf '%s' "$html" | sed -n 's/.*name="_token" value="\([^"]*\)".*/\1/p' | head -1)
  curl -sk -c "$JAR" -b "$JAR" -X POST "$BASE/app/login" \
    --data-urlencode "_token=$csrf" \
    --data-urlencode "email=$EMAIL" \
    --data-urlencode "password=$PASS" -o /dev/null
  local code
  code=$(curl -sk -L -c "$JAR" -b "$JAR" -o /dev/null -w "%{http_code}" "$BASE/app/communications/inbox")
  [[ "$code" == "200" ]] || { echo "login failed ($code)" >&2; exit 1; }
}

measure_suite() {
  local label="$1"
  local out="${EVIDENCE}/${label}-timings.txt"
  mkdir -p "$EVIDENCE"
  : > "$out"
  measure() {
    local name="$1"
    local url="$2"
    local t
    t=$(curl -sk -L -c "$JAR" -b "$JAR" -o /dev/null -w "%{time_total}" "$url")
    printf '%s %s\n' "$name" "$t" | tee -a "$out"
  }
  measure inbox-list "$BASE/app/communications/inbox?filter=all"
  measure inbox-open "$BASE/app/communications/inbox?filter=all&conversation=$HUB_ID"
  measure inbox-switch "$BASE/app/communications/inbox?filter=all&conversation=$SWITCH_ID"
  # Older-history fragment (same query params the browser uses)
  local before
  before=$(python3 - <<'PY'
from datetime import datetime, timezone
print(datetime.now(timezone.utc).strftime('%Y-%m-%dT%H:%M:%S.000000Z'))
PY
)
  measure inbox-older-fragment "$BASE/app/communications/inbox?filter=all&conversation=$HUB_ID&older_before=$before&older_key=0&loaded=12"
  measure inbox-needs "$BASE/app/communications/inbox?filter=needs"
}

overlay_tip() {
  local STANCL_CORE="$STANCL/vendor/ark/core"
  rsync -a "$CORE/app/Ark/Operations/Telephony/CallSessionTimeline.php" "$STANCL_CORE/app/Ark/Operations/Telephony/"
  rsync -a "$CORE/app/Ark/Operations/Conversations/" "$STANCL_CORE/app/Ark/Operations/Conversations/"
  rsync -a "$CORE/app/Ark/Operations/Timeline/" "$STANCL_CORE/app/Ark/Operations/Timeline/"
  rsync -a "$CORE/app/Ark/Operations/Communications/" "$STANCL_CORE/app/Ark/Operations/Communications/"
  (cd "$STANCL" && php artisan optimize:clear -q)
}

restore_pin() {
  (cd "$STANCL" && rm -rf vendor/ark/core && composer install --no-interaction -q && php artisan optimize:clear -q)
}

echo "== Candidate (tip overlay) =="
overlay_tip
login
measure_suite candidate

echo "== Baseline (composer pin, no Alt-A overlay) =="
restore_pin
# Re-login after package swap
rm -f "$JAR"; JAR=$(mktemp)
login
measure_suite baseline

echo "== Restore candidate overlay =="
overlay_tip

python3 - <<PY
from pathlib import Path
ev=Path("$EVIDENCE")
def load(name):
  rows={}
  for line in (ev/f"{name}-timings.txt").read_text().splitlines():
    k,v=line.split()
    rows[k]=float(v)
  return rows
b=load('baseline'); c=load('candidate')
print('label baseline_s candidate_s delta_ms')
for k in b:
  print(f"{k} {b[k]:.3f} {c[k]:.3f} {(c[k]-b[k])*1000:.1f}")
  assert c[k] < 0.5, f"{k} candidate over 500ms"
print('PASS candidate remains well under 500ms')
PY
