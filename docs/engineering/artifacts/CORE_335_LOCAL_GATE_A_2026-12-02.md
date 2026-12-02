# Core #335 — Local Gate A evidence (2026-12-02)

Paid GitHub Actions was not used.

## Candidate

- PR: https://github.com/EdwardSoaresJr/ark-core/pull/335
- Tip: `1d63f7d57814abb30b45f3f6fd35621eeedc44b0` (rebased onto `origin/main` @ `b248022b`)
- Prior tip before rebase: `81f56333fe88a3101fdaec717ddbcbed91d80654`

## Environment

- Host: MacBook Pro (Herd)
- PHP: 8.4.28 (Herd)
- DB: phpunit.xml sqlite `:memory:`
- Working tree: `/Users/edwardsoares/Herd/ark-core-portal-delivery-exception`

## Commands and results

| Command | Exit | Result |
| --- | --- | --- |
| `./vendor/bin/pest tests/Feature/Operations/Portal/PortalAccessTest.php` | 0 | 25 passed (pre-rebase) |
| `./vendor/bin/pest tests/Feature/Operations/Portal` (post-rebase) | 0 | see latest run |
| `gitleaks detect --config .gitleaks.toml --log-opts='origin/main..HEAD'` | 0 | no leaks (pre-rebase) |
| `php scripts/assert-no-communications.php --routes …` | 0 | baseline report only |

## Scope decisions

- Catch `\Exception` at delivery boundary (not `\Throwable`) so `Error`/`TypeError` remain 500s.
- Do not chain or log provider exception messages (may include SMS body / plain code).
- Delivery failure uses the same verify redirect + notice as unknown contacts (anti-enumeration).

## Merge readiness

Local Gate A for this PR is **PASSED** after rebase onto current Core main. Hosted workflow status is disregarded per owner local-first policy. Required human review / branch-protection merge remains an owner decision — this evidence does not fabricate hosted check success.
