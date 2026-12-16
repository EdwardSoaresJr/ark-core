# Phase 1b discovery — Canned Jobs library and categories

**Status:** Discovery only. Implementation is unauthorized until independent architecture review and owner approval.  
**Canonical main at discovery start:** `4e41b9f8556b8cb542117fe6db16113bbc85d9c0`  
**Depends on:** Phase 1a on main ([PHASE_1A_CLOSURE.md](PHASE_1A_CLOSURE.md)), I0, D1–D7, D19–D21.  
**Hub:** discovery PR [#378](https://github.com/EdwardSoaresJr/ark-core/pull/378). Architecture packet [#383](https://github.com/EdwardSoaresJr/ark-core/pull/383) is merged.

This packet is the Phase 1b design evidence. It does not change application behavior.

## Start here

1. [PHASE_1A_CLOSURE.md](PHASE_1A_CLOSURE.md) — accepted SHAs, merge order, canonical main.
2. [PHASE_1B_INVENTORY.md](PHASE_1B_INVENTORY.md) — current-state implementation inventory.
3. [PHASE_1B_ARCHITECTURE.md](PHASE_1B_ARCHITECTURE.md) — data model, routes, permissions, migration.
4. [PHASE_1B_LIBRARY.md](PHASE_1B_LIBRARY.md) — library, search, filtering, category management, wireframes.
5. [PHASE_1B_ACCEPTANCE.md](PHASE_1B_ACCEPTANCE.md) — acceptance, adversarial tests, performance, sequence, owner decisions.

Accepted Phase 1 packet remains the authority for capabilities, financial integrity, apply-and-detach, and slice boundaries. Phase 1b adds organizational categories and a professional library. It does not reopen 1a money or authorization rules.

## Slice boundary

Phase 1b is library navigation, categories, and catalog management usability.

Phase 1b does **not** implement:

- Phase 1c contextual preview and application
- Phase 1d save-as from Repair Actions
- Fixed-price package allocation
- CJ-007 financial authority changes
- Tax authority changes
- Dragon integration
- Inventory or vendor integrations
- Business Planner integration
- RO lifecycle or concern-status redesign
- Shop Board workflow redesign

Oil Service and Testing Package stay separate Add Work cards.

## Decision posture

Owner-accepted D6 already fixes the initial twelve categories, stable keys, uncategorized legacy jobs, and the rule that categories never control rates, matrices, tax, reporting, or recommendation intent.

This packet recommends an implementation and lists remaining trade-offs in [PHASE_1B_ACCEPTANCE.md](PHASE_1B_ACCEPTANCE.md). Those remaining items stay open until owner approval.

## Explicit non-actions

- No application code, migration, seed, or UI change in this discovery.
- No production or staging deploy.
- No SaaS Core pin advancement.
