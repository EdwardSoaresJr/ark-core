#!/usr/bin/env bash
# Adversarial failure-path demos for Portable Shop Archive (synthetic / sqlite-first).
set -euo pipefail

core="$(cd "$(dirname "$0")/../.." && pwd)"
artifact="$core/review-artifacts/portable-shop-archive-failure-demos"
log="$artifact/failure-demos.log"
mkdir -p "$artifact"
: >"$log"

pass=0
fail=0
record() {
  if [[ "$1" == PASS ]]; then pass=$((pass + 1)); else fail=$((fail + 1)); fi
  echo "$1: $2" | tee -a "$log"
}

cd "$core"
if vendor/bin/pest tests/Unit/ShopArchive/ShopArchiveAdversarialTest.php --no-coverage >>"$log" 2>&1; then
  record PASS "ShopArchiveAdversarialTest"
else
  record FAIL "ShopArchiveAdversarialTest"
fi

if vendor/bin/pest tests/Feature/ShopArchive/ShopArchiveAttachmentImportRetrievalTest.php --no-coverage >>"$log" 2>&1; then
  record PASS "ShopArchiveAttachmentImportRetrievalTest"
else
  record FAIL "ShopArchiveAttachmentImportRetrievalTest"
fi

fixture="$core/storage/framework/shop-archive-import/retained-archive/psa-stranger-e2e-1796158808.zip"
if [[ -f "$fixture" ]]; then
  if ! php artisan ark:shop-archive-import /tmp/does-not-exist.zip --preview 2>>"$log"; then
    record PASS "missing archive refused"
  else
    record FAIL "missing archive refused"
  fi
else
  record FAIL "minimal fixture missing"
fi

echo "=== failure demos pass=$pass fail=$fail ===" | tee -a "$log"
[[ "$fail" -eq 0 ]] || exit 1
exit 0