# Core #335 — Local Gate A evidence (2026-12-02)

Paid GitHub Actions was not used.

## Candidate

- PR: https://github.com/EdwardSoaresJr/ark-core/pull/335
- Tip: `6fa53a8666dc6262fb4704199bffee71036ef545`
- Base: `origin/main` @ `6bf0ed9a`

## Environment

- Host: MacBook Pro (Herd)
- PHP: 8.4.28 (Herd)
- DB: phpunit.xml sqlite `:memory:`
- Working tree: clean worktree `/Users/edwardsoares/Herd/ark-core-portal-delivery-exception`

## Commands and results

| Command | Exit | Result |
| --- | --- | --- |
| `./vendor/bin/pest tests/Feature/Operations/Portal/PortalAccessTest.php` | 0 | 25 passed, 238 assertions, ~35s |
| `./vendor/bin/pest tests/Feature/Operations/Portal` | 0 | 57 passed, 544 assertions, ~68s |
| `gitleaks detect --config .gitleaks.toml --log-opts='origin/main..HEAD'` | 0 | no leaks |
| `php scripts/assert-no-communications.php --routes …` | 0 | baseline report only |

## Scope decisions

- Catch `\Exception` at delivery boundary (not `\Throwable`) so `Error`/`TypeError` remain 500s.
- Do not chain or log provider exception messages (may include SMS body / plain code).
- Delivery failure uses the same verify redirect + notice as unknown contacts (anti-enumeration).

## Merge readiness

Local Gate A for this PR is **PASSED**. Hosted workflow status is disregarded per owner local-first policy (no Actions spend). Required human review / branch-protection merge remains an owner decision — this evidence does not fabricate hosted check success.
