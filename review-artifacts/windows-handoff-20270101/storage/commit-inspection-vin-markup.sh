#!/usr/bin/env bash
set -euo pipefail
cd /c/Projects/ark-ecosystem/postgresql-sync/ark-core-phase6
git add -- \
  resources/views/operations/repair-orders/partials/repair-order-orientation-header.blade.php \
  tests/Feature/Operations/RepairOrderWorkspaceUiAcceptanceTest.php
git -c user.name="ARK Voice Lab" -c user.email="ark-voice-lab@local" commit -m "$(cat <<'EOF'
Use Tabler VIN chip classes on the repair order footer.

EOF
)"
git status --short | grep -v '^?? storage/' | grep -v 'board-day' | grep -v 'ScheduleWorkspaceThemeTest' | grep -v 'PERF_LIST' || true
git log -2 --oneline
git rev-parse HEAD
