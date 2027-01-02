#!/usr/bin/env bash
set -euo pipefail
cd /c/Projects/ark-ecosystem/postgresql-sync/ark-core-phase6
git add -- tests/Feature/Operations/ArrivalPostureTest.php
git -c user.name="ARK Voice Lab" -c user.email="ark-voice-lab@local" commit -m "$(cat <<'EOF'
Assign unique shop numbers in ArrivalPostureTest repair orders.

EOF
)"
git log -3 --oneline
git rev-parse HEAD
git status -sb
