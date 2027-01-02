#!/bin/bash
set -euo pipefail
cd /c/Projects/ark-ecosystem/postgresql-sync/ark-core-phase6
git add resources/views/operations/repair-orders/partials/repair-order-builder-drawers.blade.php tests/Feature/Operations/RepairOrderBuilderViewTest.php
git -c user.name="ARK Voice Lab" -c user.email="ark-voice-lab@local" commit -m "$(cat <<'EOF'
Keep Edit labor technician assignment on its own form.

The technician assignment form was nested inside the labor update form, so Save technician could submit the labor update instead of the assignment. The labor fields after the assignment now belong to the labor form by id.
EOF
)"
git status --short
git log -1 --format='%H %s'
