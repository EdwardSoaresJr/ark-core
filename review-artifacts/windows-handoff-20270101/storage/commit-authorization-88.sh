#!/usr/bin/env bash
set -euo pipefail
cd /c/Projects/ark-ecosystem/postgresql-sync/ark-core-phase6
git add -- \
  resources/views/operations/repair-orders/partials/repair-order-builder-authorization.blade.php \
  tests/Feature/Operations/RepairOrderBuilderViewTest.php
git -c user.name="ARK Voice Lab" -c user.email="ark-voice-lab@local" commit -m "$(cat <<'EOF'
Show honest authorization portal history and signed-record labels.

EOF
)"
git log -1 --oneline
git rev-parse HEAD
