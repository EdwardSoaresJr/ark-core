# Historical references — Book APT / Booking 2.0

## Landmark merges

| Ref | Repo | Role |
| --- | --- | --- |
| [ark-core#122](https://github.com/EdwardSoaresJr/ark-core/issues/122) | Core | Epic: restore customizable appointment-request modal (still OPEN) |
| [ark-core#135](https://github.com/EdwardSoaresJr/ark-core/pull/135) | Core | Online appointment requests / `OnlineBooking` contract (merged 2026-11-05) |
| Commit `1563b271` | Core | Moved public booking UI out of Core into Shop |
| [ark-stancl#173](https://github.com/EdwardSoaresJr/ark-stancl/pull/173) | Stancl | Book Appointment 2.0 product in ARK Shop (merged 2026-11-05) |
| [ark-stancl#198](https://github.com/EdwardSoaresJr/ark-stancl/pull/198) | Stancl | Verify-first, then recognize (“Find your information”) |
| [ark-stancl#205](https://github.com/EdwardSoaresJr/ark-stancl/pull/205) | Stancl | Wider desktop Book Appointment layout |
| [ark-core#165](https://github.com/EdwardSoaresJr/ark-core/pull/165) | Core | Settings Website & booking grouping when product routes exist |
| [ark-core#199](https://github.com/EdwardSoaresJr/ark-core/pull/199) | Core | On-site visit mode precursor |
| [ark-core#317](https://github.com/EdwardSoaresJr/ark-core/pull/317) | Core | Fix web lead Check-In first/last name prefill (merged 2026-11-30) |
| [ark-core#333](https://github.com/EdwardSoaresJr/ark-core/pull/333) | Core | Mobile/staff appointment service addresses (merged 2026-12-02) |
| [arksms-staff-mobile#3](https://github.com/EdwardSoaresJr/arksms-staff-mobile/pull/3) | Mobile | Flutter wiring for service addresses |

## Intentionally replaced / not carried from V1

- Per-step page reloads, jQuery/Bootstrap, `apt_*` tables
- API-key shop identification
- Slot holds without capacity; direct calendar writes without Core checks
- Hosted-AI symptom interpreter
- Public Book APT UI in Core (moved to Shop)

## Still open / deferred

- Core #122 epic still OPEN despite #135/#173 shipping
- Core [#144](https://github.com/EdwardSoaresJr/ark-core/issues/144) — reuse portal session instead of second verification
- Stancl [#95](https://github.com/EdwardSoaresJr/ark-stancl/issues/95) — mobile mechanic first-class workflow
- LNP Book Service Builder content was proposal-only in `docs/ARK-STANCL-LNP-BOOKING.md`

## Production pins (documented; not live SSH)

Sources: Stancl release artifacts under `docs/engineering/artifacts/` and `docs/releases/`.

| When | SaaS / Stancl | Core pin | Notes |
| --- | --- | --- | --- |
| 2026-12-02 | `1951906d…` | `c41b3ec6…` | Booking 2.0 + #317 + #333 ancestry |
| 2026-12-03 | `f99b67da…` / later `0ec2433a…` | `ca1afcaa…` / `98a6b18e…` | Calculator/Founding and #337 cutover docs |
| Sites #433 tip | Stancl main ahead | Core `c59e07cc` / `0ee53f0c` | Marketing website train; **not** assumed live Book APT pin without host verification |

Live LugsNPlugs booking is served by hosted Stancl Shop on the tenant/custom domain, not by restoring CMS alone.
