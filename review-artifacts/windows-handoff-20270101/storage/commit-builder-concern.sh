#!/bin/bash
set -euo pipefail
cd /c/Projects/ark-ecosystem/postgresql-sync/ark-core-phase6
git add resources/views/operations/repair-orders/partials/repair-order-builder-jobs.blade.php tests/Feature/Operations/RepairOrderBuilderViewTest.php
git -c user.name="ARK Voice Lab" -c user.email="ark-voice-lab@local" commit -m "$(cat <<'EOF'
Show the recorded job concern on the repair order builder.

An empty job concern no longer falls back to the repair order visit reason. The builder now says Customer concern not recorded when that job has no concern text.
EOF
)"
git log -1 --format='%H %s'
