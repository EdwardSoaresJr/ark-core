# Local-first checks

GitHub remains source control and pull-request review. GitHub Actions is optional. Paid Actions minutes are not required for routine development, regression testing, or controlled deployments.

Local commands are the engineering authority. A billing-blocked or skipped GitHub job is not a code failure when the equivalent local command passed and the evidence is recorded.

## Required GitHub check

ARK Core ruleset `main` currently requires `gitleaks`. Do not remove that required check. The equivalent local command is:

```bash
bash scripts/local-ci.sh gitleaks
```

GitHub `secret-scan.yml` checks out full history for every branch. The local command scans `--all` for the same reason. A finding on another pushed branch can fail an unrelated pull request until the scanned `.gitleaks.toml` allowlists a confirmed false positive.

If Actions cannot start, record the local `gitleaks` result on the pull request. Do not treat a missing hosted check as a pass, and do not disable the ruleset to merge around it.

## Equivalent local verification

| Hosted job | Local equivalent |
| --- | --- |
| Core `secret-scan.yml` / `gitleaks` | `bash scripts/local-ci.sh gitleaks` |
| Core `tests.yml` | `bash scripts/local-ci.sh pr origin/main` |
| Core `regression.yml` | `bash scripts/local-ci.sh full origin/main` |
| Stancl shop-archive, Sites, offers, governance, demo gates | Stancl `bash scripts/local-ci.sh` |
| Landlord PHPUnit | Landlord `bash scripts/local-ci.sh` |

Hosted staging, production, rollback, and restricted diagnostics follow Landlord `docs/DEVELOPMENT_OPERATIONS.md`.
