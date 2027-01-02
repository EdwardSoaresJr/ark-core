#!/usr/bin/env bash
set -euo pipefail
cd /c/Projects/ark-ecosystem/postgresql-sync/ark-core-phase6
git add -- \
  resources/css/ark-theme.css \
  resources/views/operations/repair-orders/inspection/show.blade.php \
  resources/views/operations/repair-orders/job.blade.php \
  resources/views/operations/repair-orders/partials/repair-order-adaptive-header.blade.php \
  resources/views/operations/repair-orders/partials/repair-order-footer.blade.php \
  resources/views/operations/repair-orders/partials/repair-order-orientation-header.blade.php \
  resources/views/operations/repair-orders/partials/repair-order-persistent-footer.blade.php \
  resources/views/operations/repair-orders/release.blade.php \
  tests/Feature/Operations/ArkFoundationThemeTest.php \
  tests/Feature/Operations/RepairOrderWorkspaceStripTest.php
git -c user.name="ARK Voice Lab" -c user.email="ark-voice-lab@local" commit -m "$(cat <<'EOF'
Keep the repair order header readable on tablet, release, job, and inspection.

EOF
)"
git status --short
git log -2 --oneline
git rev-parse HEAD
