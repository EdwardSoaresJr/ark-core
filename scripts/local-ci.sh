#!/usr/bin/env bash
# Local equivalent of ARK Core GitHub Actions jobs.
# GitHub Actions may still run, but this script is the development and regression authority.
# Does not deploy, merge, or change branch protection.
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
cd "$ROOT"

MODE="${1:-pr}"
BASE="${2:-origin/main}"
OUT="${LOCAL_CI_OUT:-${TMPDIR:-/tmp}/ark-core-local-ci/$(date -u +%Y%m%dT%H%M%SZ)}"
mkdir -p "$OUT"

if [[ ! -f vendor/autoload.php ]]; then
  echo "local-ci: run composer install in this checkout first" >&2
  exit 1
fi
if [[ -L vendor ]]; then
  echo "local-ci: vendor is a symlink; install dependencies in this checkout" >&2
  exit 1
fi

run() {
  local name="$1"; shift
  echo "==> $name"
  if "$@" >"$OUT/${name}.log" 2>&1; then
    echo "PASS $name"
  else
    echo "FAIL $name (see $OUT/${name}.log)" >&2
    return 1
  fi
}

lint() {
  local base="$1"
  git diff --name-only --diff-filter=ACMR "$base"...HEAD -- '*.php' ':!*.blade.php' | while IFS= read -r file; do
    php -l "$file" > /dev/null
  done
  if command -v node >/dev/null 2>&1; then
    git diff --name-only --diff-filter=ACMR "$base"...HEAD -- 'resources/js/*.js' 'public/js/ark/*.js' | while IFS= read -r file; do
      node --check "$file"
    done
  fi
  APP_ENV=testing \
  APP_KEY=base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA= \
  DB_CONNECTION=sqlite \
  DB_DATABASE=':memory:' \
  CACHE_STORE=array \
  SESSION_DRIVER=array \
  php artisan view:cache >/dev/null
}

security() {
  local base="$1"
  local tests=(
    tests/Feature/Auth
    tests/Feature/Authorization
    tests/Feature/Runtime/SecurityHardeningTest.php
    tests/Feature/Platform/SessionCookieDomainTest.php
    tests/Feature/Operations/EstimateAccessTokenSecurityTest.php
    tests/Feature/Operations/Portal/StaffPortalSessionTest.php
    tests/Feature/Communications/TwilioWebhookSignatureTest.php
    tests/Feature/Operations/RepairOrderReadCacheIsolationTest.php
    tests/Feature/Testing/TestExecutionIsolationTest.php
    tests/Unit/Testing/TestDatabaseIsolationBleedTest.php
  )
  if git diff --name-only "$base"...HEAD | grep -Eiq 'payment|square|billing|invoice|terminal'; then
    tests+=(
      tests/Feature/Operations/Payments
      tests/Unit/Operations/Payments
      tests/Feature/Mobile/MobilePaymentCaptureTest.php
      tests/Feature/Operations/SendPaymentLinkTest.php
    )
  fi
  local present=()
  local test
  for test in "${tests[@]}"; do
    if [[ -e "$test" ]]; then present+=("$test"); fi
  done
  php -d memory_limit=1024M bin/pest --no-coverage "${present[@]}"
}

targeted() {
  php bin/pest --no-coverage \
    tests/Feature/Operations/RepairOrderReadCacheIsolationTest.php \
    tests/Feature/Operations/RepairOrderQueryScalingRegressionTest.php \
    tests/Feature/Communications/CommunicationsInboxPerformanceTest.php \
    tests/Feature/Communications/CommunicationsInternalNotePresentationTest.php \
    tests/Feature/Communications/OutgoingSmsBubbleContrastTest.php \
    tests/Feature/Platform/PublicNoticeMobileTapTargetTest.php \
    tests/Feature/Platform/MobileChromeTapTargetTest.php
  php bin/pest --no-coverage \
    tests/Feature/Operations/QueryBudgetTest.php \
    --filter='communications (waiting )?inbox stays within query budget|communications selected inbox'
  local attention=(
    tests/Feature/Communications/AdvisorAttentionAcceptanceTest.php
    tests/Feature/Operations/Financial/AdvisorFinancialSeparationTest.php
    tests/Feature/Operations/TelephonyCallQueueTest.php
    tests/Feature/Communications/ConversationsH0TurnPrecedenceTest.php
    tests/Feature/Communications/ConversationsH0SarahSagaTest.php
  )
  local present=()
  local file
  for file in "${attention[@]}"; do
    if [[ -f "$file" ]]; then present+=("$file"); fi
  done
  if [[ "${#present[@]}" -gt 0 ]]; then
    php bin/pest --no-coverage "${present[@]}"
  fi
  if [[ -f tests/Feature/Operations/CommunicationsQueueTest.php ]]; then
    php bin/pest --no-coverage --filter 'communications queue api includes ringing and active calls' \
      tests/Feature/Operations/CommunicationsQueueTest.php
  fi
}

focused() {
  local base="$1"
  bash scripts/ci-install-pdf-runtime.sh > "$OUT/pdf-runtime.txt"
  bash scripts/ci-focused-tests.sh "$base" > "$OUT/focused.txt" 2> "$OUT/focused-broad.txt" || return 1
  if [[ -s "$OUT/focused-broad.txt" ]]; then
    echo "broad change; run: bash scripts/local-ci.sh full"
    cat "$OUT/focused-broad.txt"
  fi
  local tests=()
  local line
  while IFS= read -r line; do
    [[ -n "$line" ]] && tests+=("$line")
  done < "$OUT/focused.txt"
  if [[ "${#tests[@]}" -eq 0 ]]; then
    echo "No tests name the changed files."
    return 0
  fi
  local code=0
  php -d memory_limit=2048M bin/pest --no-coverage --log-junit "$OUT/focused-junit.xml" "${tests[@]}" || code=$?
  php scripts/ci-regression-report.php \
    --junit="$OUT/focused-junit.xml" \
    --known=.github/regression-known-failures.txt \
    --files="$OUT/focused.txt" \
    --out="$OUT/focused-failures.txt" \
    --exit-code="$code"
}

boundary() {
  local base="$1"
  APP_ENV=testing \
  APP_KEY=base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA= \
  DB_CONNECTION=sqlite \
  DB_DATABASE=':memory:' \
  CACHE_STORE=array \
  SESSION_DRIVER=array \
  QUEUE_CONNECTION=sync \
  BROADCAST_CONNECTION=null \
  php artisan route:list --json > "$OUT/routes.json"
  if git cat-file -e "$base:scripts/communications-baseline.json" 2>/dev/null; then
    git show "$base:scripts/communications-baseline.json" > "$OUT/previous-baseline.json"
    php scripts/assert-no-communications.php --routes "$OUT/routes.json" --previous-baseline "$OUT/previous-baseline.json"
  else
    php scripts/assert-no-communications.php --routes "$OUT/routes.json"
  fi
  php bin/pest --no-coverage tests/Feature/Architecture/CommunicationsBoundaryTest.php
}

gitleaks_scan() {
  command -v gitleaks >/dev/null 2>&1 || { echo "gitleaks is required" >&2; return 1; }
  # Match GitHub secret-scan.yml: fetch-depth 0 scans every fetched branch, not only HEAD.
  gitleaks detect --source . --config .gitleaks.toml --redact --verbose --exit-code 1 --log-opts=--all
}

full_suite() {
  local code=0
  bash scripts/ci-install-pdf-runtime.sh > "$OUT/pdf-runtime.txt"
  php -d memory_limit=2048M bin/pest --no-coverage --log-junit "$OUT/full-junit.xml" || code=$?
  php scripts/ci-regression-report.php \
    --junit="$OUT/full-junit.xml" \
    --known=.github/regression-known-failures.txt \
    --out="$OUT/full-failures.txt" \
    --exit-code="$code"
}

fail=0
case "$MODE" in
  pr)
    run lint lint "$BASE" || fail=1
    run security security "$BASE" || fail=1
    run targeted targeted || fail=1
    run focused focused "$BASE" || fail=1
    run communications-boundary boundary "$BASE" || fail=1
    run gitleaks gitleaks_scan || fail=1
    ;;
  full)
    run gitleaks gitleaks_scan || fail=1
    run communications-boundary boundary "$BASE" || fail=1
    run full-suite full_suite || fail=1
    ;;
  gitleaks)
    run gitleaks gitleaks_scan || fail=1
    ;;
  *)
    echo "usage: bash scripts/local-ci.sh [pr|full|gitleaks] [base-ref]" >&2
    exit 2
    ;;
esac

echo "logs=$OUT"
exit "$fail"
