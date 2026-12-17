# Repository provenance

Investigation date: 15 December 2026. Architecture reconciliation on 16 December 2026 used the same Core `4e41b9f8` inventory. Local clones only. No production SSH, freeze, deploy, or data change.

## Canonical source

| Item | Value |
| --- | --- |
| Repository | `https://github.com/EdwardSoaresJr/ark-core` |
| Canonical branch | `origin/main` |
| Canonical SHA | `4e41b9f8556b8cb542117fe6db16113bbc85d9c0` |
| Tip commit | Merge pull request #384 from `feature/canned-jobs-phase-1a` (15 Dec 2026 22:58 -0700) |
| Architecture branch | `docs/ro-lifecycle-workflow-architecture` from that SHA |
| Architecture worktree | `/Users/edwardsoares/Herd/ark-core-ro-architecture` |

Core `main` contains I0 financial integrity (PR #381, merge `9001a417`) and Canned Jobs Phase 1a (PR #384). Those commits are **not** the hosted pin.

## Hosted SaaS integration

| Item | Value |
| --- | --- |
| Repository | `https://github.com/EdwardSoaresJr/ark-stancl` |
| `origin/main` SHA | `1a248d62996ceb1e0d7ca311c3cb1f4d027df51b` |
| Tip | Merge PR #557 `release/core-373-financial-controls` |
| Current `ark/core` pin | `800d0e7901f09aaf4c63d9d38bb53750162f670d` (Core PR #373 financial controls) |
| Pin evidence | Stancl `composer.json` `ark/core` archive reference `800d0e79…`; `docs/releases/core-pin-373-financial-controls.md` |
| Distance from Core main | Pin is an ancestor of Core `origin/main`. `git log 800d0e79..origin/main` = 45 commits |

Pin `800d0e79` does **not** contain `BillableWorkReadiness`. Token creation on the pin therefore does not run the I0 customer-estimate readiness assertion that exists on Core main in `CreateOrReuseEstimateAccessTokenAction`.

Open Stancl PRs relevant to this packet (not merged at investigation time):

- #558 `docs: Core #373 financial-controls production cutover` — documentation of a claimed live cutover. Not merged. Body states production already deployed.
- #564 staging RC pinning Core #377, not Core main.
- Other open Shop/Book APT/ViziPay PRs do not change Core workflow authority.

This assignment did **not** advance the pin.

## Current production behavior

Documented, not independently re-verified on the host:

Stancl PR #558 (OPEN) records production cutover of Stancl `b11435f8` / Core `800d0e79` to `lugsnplugs.arksms.com`. The PR names host details in its description. Production protection forbids freeze/deploy/DNS/service restarts unless the current user message authorizes that exact operation. This assignment did not SSH.

Release protocol still records the 20 October 2026 Docker target `143.110.199.236` / `ark-lugs-standard` as historical. That host is live and must not be treated as the current documented SaaS cutover target without a later authorized check. `lnp.arksms.com` is an older deployment and is not the LugsNPlugs target.

**Consequence:** production workflow and portal behavior should be assumed to match Core `800d0e79` plus the Stancl overlay, not Core `4e41b9f8`. I0 portal readiness, I0 posting gates, and Canned Jobs Phase 1a are unreleased on the hosted shop until a later pin and deploy.

## Unreleased implementation on Core main

Merged after the pin and therefore not hosted:

- Vendor management #375
- Product-language baseline #379
- Payment workspace keyed init #377
- I0 financial integrity #381 (portal readiness, unknown-cost acknowledgement, approved-scope posting)
- I0 closure docs #383
- Canned Jobs Phase 1a #384

## Active development that this packet must not disturb

| Branch / PR | State at investigation |
| --- | --- |
| `feature/canned-jobs-phase-1b` in `/Users/edwardsoares/Herd/ark-core` | Uncommitted Phase 1b application work. Not used for this packet. |
| Core PR #385 `docs/canned-jobs-phase-1b-discovery` | OPEN documentation PR. Not modified. |
| Core PR #378 canned-jobs discovery | DRAFT. Not modified. |

The architecture branch was created from `origin/main` in a separate worktree. The Phase 1b checkout was left on `feature/canned-jobs-phase-1b` with its existing modifications.

## Existing architectural proposals vs current code

No prior Core architecture packet exists for the four-state RO lifecycle. Current code still persists twelve system RO statuses plus shop-defined catalog statuses. The owner assignment’s four-state model is a **proposal**, not current behavior.

Canned Jobs research under `docs/engineering/research/canned-jobs/` is a separate initiative. I0 protections documented there remain binding on any later lifecycle change.

## Distinctions this packet uses

| Label | Meaning here |
| --- | --- |
| Canonical source | Core `4e41b9f8` |
| Hosted SaaS integration | Stancl `1a248d62` pinning Core `800d0e79` |
| Current production behavior | Documented cutover to Core `800d0e79`; not independently host-verified in this session |
| Unreleased implementation | Core main after `800d0e79`, including I0 and Phase 1a |
| Existing architectural proposal | This packet |

Do not assume merged Core functionality is deployed.
