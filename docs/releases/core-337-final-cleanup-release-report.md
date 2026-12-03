# Core #337 final cleanup — release candidate report

**Verdict:** READY FOR PRODUCTION AUTHORIZATION  
**Not done:** production deploy, merges to `main`.

## Final cleanup completed

- Removed Other participants row, Manage participants, generic participants modal, third-party instructional banners from the RO UI.
- Preserved `RepairOrderParticipant` / relationship storage for integrity; no destructive DB cleanup.
- Renamed Service History “Other” warranty bucket to **Warranty history** (header + overlay).
- Frozen four-section header (Customer · Vehicle · Visit · Service History); no redesign.
- Future RO header UI/UX backlog documented in `docs/engineering/ROADMAP.md` (documentation only).
- Merged concurrent customer portal published-chrome into the Core tip.
- Communications-boundary exceptions for warranty modal + Seed337 acceptance seed (shared workspace only).

## Exact revisions

| Layer | SHA |
| --- | --- |
| Core PR #338 | `6358d70c7958f1bdca827f77967a03d56c9877cb` |
| SaaS PR #440 | `cc0dd87ee82f9ac6549b80875b90be81c761cff7` |
| Staging installed (app) | SaaS `430150f5` · Core `f6b3ae87` (docs tips above are app-identical) |

## PR mergeability

Both PRs **MERGEABLE**. `mergeStateStatus` UNSTABLE while non-required / in-flight checks settle. Do not merge without owner authorization.

## Local full regression (final tip)

Primary verification was local Pest against the release-candidate tip (not a superseded Pass-4 revision). Paid hosted `full-regression` label was removed after an accidental trigger.

| Batch | Result | Notes |
| --- | --- | --- |
| Identity / directory / workspace / scoped notes / ops identity | 161 pass / 2 fail / 163 | Failures = known baseline: `DeferredWorkContinuityTest`, `OperationalIdentityHeaderTest` |
| Customers/Directory/RO/ShopArchive/Install + directory comms | 206 pass / 2 fail / 209 | Same two known-baseline failures |
| Financial / portal / labor / archive / backfill subset | 411 pass / 2 fail / 413 | Failures = known baseline: `RepairOrderDefaultDepositTest`, `PortalEstimateAuthorizationTest` |
| Seed337 + identity + contact overrides | 22/22 pass | |
| AR statements / issued PDF / estimate continuity / portal privacy / archive directory | 84/84 pass | |
| Focused warranty/comms assertion update | pass | Correspondence replaces removed threads control |

No unexpected regressions outside `.github/regression-known-failures.txt`.

## Migration / data integrity

- Additive directory / override / scoped-note / identity migrations retained.
- Prior populated-DB backfill evidence (10,512 people) and synthetic seed idempotency still apply; re-run dry-run after production migrate.
- Application rollback leaves additive tables in place (see production procedure).

## Hosted staging verification

- Pre-deploy backup: `ark-stancl-20261203T171619Z.tar.gz.gpg` (integrity verified via deploy).
- Concurrent Sites tip `cb8d13c2` / later integrate `756e29bc` preserved by merging Sites reliability + Vite hold + portal-chrome Core into the candidate before final cutover.
- Browser (synthetic demo, outbound limited):
  - Other participants absent; Manage participants absent
  - Warranty modal company/claim/adjuster/Message/Call/Log/Correspondence
  - Warranty history label
  - Business name on fleet RO #812; contacts Manage retained
  - Deferred services on RO #810; mobile 390×844 header intact
- Screenshots: `review-artifacts/issue-337/screenshots/final/`

### Owner review links

- Login: https://demo.staging.arksms.com/app/login  
- Warranty Tacoma: https://demo.staging.arksms.com/app/repair-orders/804  
- Deferred Civic: https://demo.staging.arksms.com/app/repair-orders/810  
- Fleet Express: https://demo.staging.arksms.com/app/repair-orders/812  
- Fleet customer: https://demo.staging.arksms.com/app/customers/588  
- Directory: https://demo.staging.arksms.com/app/directory?q=337-ACC-E  

Ephemeral owner-review credentials remain chat-only (not published here).

## Production procedure

See SaaS `docs/releases/core-337-production-procedure.md`. Current production (`ark-saas-prod-1` / `lugsnplugs.arksms.com`): SaaS `f99b67da…` · Core `ca1afcaa…` as of 2026-12-03 read — re-verify at authorization.

## Future RO header redesign

`docs/engineering/ROADMAP.md` → “Future — Repair order header UI/UX refinement” (backlog only).

## Remaining blockers

None for staging-proven release authorization. Owner must still explicitly authorize merges and production cutover.
