#!/bin/bash
set -euo pipefail
cd /c/Projects/ark-ecosystem/postgresql-sync/ark-core-phase6
git add resources/views/operations/repair-orders/partials/repair-order-visit-reason.blade.php
git -c user.name="ARK Voice Lab" -c user.email="ark-voice-lab@local" commit -m "$(cat <<'EOF'
Label an empty repair order concern as not recorded.

The workspace customer concern card now says Customer concern not recorded when the visit reason is empty.
EOF
)"
git log -3 --format='%H %s'
