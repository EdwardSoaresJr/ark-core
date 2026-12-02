# Core #337 — Hosted staging readiness report

**Verdict:** Gates A–B complete. Gate C procedure ready and **waiting on owner authorization** for cloud staging cutover. Gate D (hosted acceptance) **not executed** — blocked until that authorization. No PR merges. No production deploy.

## Exact identities

| Artifact | SHA |
| --- | --- |
| Core PR [#338](https://github.com/EdwardSoaresJr/ark-core/pull/338) head | `ec26fa97a4cd5ec6348d6365864d860a1ff7226d` |
| SaaS PR [#440](https://github.com/EdwardSoaresJr/ark-stancl/pull/440) head | `334b271fbdf4e057bbc6e0f852ac7db039ea69da` |
| `composer.json` / `composer.lock` / `vendor/ark/core` pin | `ec26fa97a4cd5ec6348d6365864d860a1ff7226d` |

Prior candidate SHAs (superseded): Core `d6dc8cd9` → merge `de3a056a` → empty retrigger `828837ce` → regression fixes `ec26fa97`. SaaS `1f4e7612` → merge/reconcile → tip `334b271f`.

## Gate A — Integration reconciliation

- SaaS #440 was `CONFLICTING` vs `main` (Sites layout + Core pin). Resolved by merging `origin/main` while **keeping** the Core #337 pin; Sites content taken from main.
- **Current mergeability:** Core #338 `MERGEABLE` / `CLEAN`. SaaS #440 `MERGEABLE` (merge state may show `UNSTABLE` while SaaS checks settle; tree reconciles cleanly).
- Stale PR description pin (`b151f8cb…`) corrected to `ec26fa97…`.
- Cutover procedure: `ark-stancl` `docs/releases/core-337-hosted-staging-cutover.md`.
- Pin release notes: `docs/releases/core-pin-337-contacts-workspace.md`.

## Gate B — Regression verification

| Run | Event | SHA | Result |
| --- | --- | --- | --- |
| [46945628283](https://github.com/EdwardSoaresJr/ark-core/actions/runs/46945628283) | `workflow_dispatch` | `ec26fa97` | **success** |
| [46949536436](https://github.com/EdwardSoaresJr/ark-core/actions/runs/46949536436) | `pull_request` + `full-regression` | `ec26fa97` | **success** |
| [46949536507](https://github.com/EdwardSoaresJr/ark-core/actions/runs/46949536507) | PR Tests | `ec26fa97` | **success** (lint, focused, communications-boundary, security, targeted) |
| [46949529739](https://github.com/EdwardSoaresJr/ark-core/actions/runs/46949529739) | push Tests | `ec26fa97` | **success** |
| Secret scan / Release ZIP | PR | `ec26fa97` | **success** |

Full regression report (`ec26fa97` dispatch):

- **5368** tests executed
- **158** failing, all listed in known-failure baseline (158)
- **0** unexpected regressions
- **0** known failures now passing
- Incomplete/skipped: suite completed; Pest incomplete-input cases are intentional soft failures (`!`), not suite incompleteness; no timeout

Earlier `de3a056a` dispatch failed with **2** real deltas (fixed, not baseline-weakened):

1. Deferred add-to-estimate now **reprices** labor at current shop rate → test asserts `$165.00` + pricing-review note (not copied `$420.00`).
2. Public dark `--public-ink` is `#f5f5f5` (Sites neutral dark) → CSS assertion updated (stale `#f8fafc` left by main).

Baseline tightened by removing one known failure that had started passing (`CommunicationTruthAuditTest::queued failed delivered…`).

Communications failures remain inside the baseline set (same class of Platform/comms gaps accepted earlier as base≈branch); not weakened.

## Gate C — Hosted staging cutover (prepared only)

**Target:** `staging.arksms.com` (`157.230.172.143`), path `/var/www/ark-stancl`.  
**Not targets:** production / LugsNPlugs hosts.

**Public health (pre-cutover):** `staging.arksms.com/up` → 200; `demo.staging.arksms.com/up` → 200.

**Live host SSH diagnostics:** `cursor-comms` key was **denied** (`Permission denied (publickey)`) for root/ark/deploy/ubuntu on `157.230.172.143`. Record current SaaS checkout + Core pin + deploy-log rollback SHA **at authorization time** on host before cutover.

**Procedure (owner must name SaaS `334b271f…` + staging host):** documented in SaaS `docs/releases/core-337-hosted-staging-cutover.md`:

1. `tail` `/var/log/ark-stancl-deploys.log` → prior SaaS SHA  
2. `ARK_STANCL_BACKUP_VERIFY=integrity bash deploy/deploy.sh <SAAS_SHA>`  
3. Confirm `composer show ark/core` = `ec26fa97…`  
4. `php artisan tenants:migrate --force`  
5. Directory backfill dry-run → apply → re-apply (idempotent)  
6. `bin/build-shop-assets` if needed  
7. Application rollback = redeploy previous SaaS SHA; **do not** migrate:rollback directory / scoped-notes / contact-override tables  

Synthetic tenant only; outbound SMS/email disabled.

## Gate D — Operational acceptance

**Status:** **BLOCKED** — requires authorized hosted cutover. Not run on cloud staging.

### Local / preliminary evidence (not a substitute for hosted Gate D)

- Focused #337 suite previously green (~111 tests); migration + idempotent customer-people backfill accepted as engineering evidence.
- Local multi-tenant demo rehearsal completed earlier; screenshots under `review-artifacts/issue-337/screenshots/` (native light/dark RO header, history overlay, contacts directory, mobile header, hosted-demo contacts light).
- System-theme and full Gate D matrix on **cloud** staging still outstanding after cutover.
- Tenant isolation / read-only / privacy: covered by Core security job green on `ec26fa97`; cloud cross-tenant proof still required post-cutover.

### Scope retained / deferred

- Dedicated pickup & repair-update senders: **not** implemented; routing infrastructure retained.
- Check-in redesign, full warranty claims accounting, telephony recording, portal redesign: **deferred**.

## Rollback references

| Layer | Reference |
| --- | --- |
| Application (SaaS) | Pre-cutover SHA from `/var/log/ark-stancl-deploys.log` → same `deploy/deploy.sh` |
| Core pin (app rollback) | Prior staging pin (confirm on host; historically often `c41b3ec6…` before #337) |
| Data | Keep additive `directory_*`, `scoped_notes*`, `repair_order_contact_overrides` |

## Genuine blockers

1. **Owner authorization required** to cut over SaaS `334b271fbdf4e057bbc6e0f852ac7db039ea69da` (Core pin `ec26fa97…`) to `staging.arksms.com` / `157.230.172.143`.
2. **Live staging SSH** via `~/.ssh/ark-ops/cursor-comms` currently fails publickey — restore diagnostic access before or during authorized cutover so rollback SHA and live Core pin can be confirmed on-host.
3. Gate D browser/screenshot matrix on hosted staging cannot start until (1).

## Authorization ask (exact)

Authorize: deploy SaaS `334b271fbdf4e057bbc6e0f852ac7db039ea69da` to `staging.arksms.com` (`157.230.172.143`) only; Core pin `ec26fa97a4cd5ec6348d6365864d860a1ff7226d`; no production; no PR merge.
