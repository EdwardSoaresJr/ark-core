# Phase 1b architecture — Canned Jobs library and categories

**Status:** Historical Phase 1b architecture packet. Current post-merge truth is [PHASE_1B_CLOSURE.md](PHASE_1B_CLOSURE.md). Owner decisions D1b-1 through D1b-12 remain approved.  
**Canonical main:** `4e41b9f8556b8cb542117fe6db16113bbc85d9c0`  
**Discovery PR:** [#385](https://github.com/EdwardSoaresJr/ark-core/pull/385)  
**Depends on:** Phase 1a on main ([PHASE_1A_CLOSURE.md](PHASE_1A_CLOSURE.md)), I0, D1–D7, D19–D21.  
**Hub:** discovery PR [#378](https://github.com/EdwardSoaresJr/ark-core/pull/378). Architecture packet [#383](https://github.com/EdwardSoaresJr/ark-core/pull/383) is merged.

Independent architecture review accepted the discovery foundation subject to the approved decisions below. Those decisions supersede every earlier 1b recommendation.

## Start here

1. [PHASE_1A_CLOSURE.md](PHASE_1A_CLOSURE.md) — accepted SHAs, merge order, canonical main.
2. [PHASE_1B_INVENTORY.md](PHASE_1B_INVENTORY.md) — post-1a implementation inventory.
3. [PHASE_1B_ARCHITECTURE.md](PHASE_1B_ARCHITECTURE.md) — data model, routes, permissions, migration, concurrency.
4. [PHASE_1B_LIBRARY.md](PHASE_1B_LIBRARY.md) — library, search, bulk assignment, category management, wireframes.
5. [PHASE_1B_ACCEPTANCE.md](PHASE_1B_ACCEPTANCE.md) — acceptance, adversarial tests, performance, sequence.

Accepted Phase 1 packet remains the authority for capabilities, financial integrity, apply-and-detach, and slice boundaries. Phase 1b adds organizational categories and a professional library. It does not reopen 1a money or authorization rules.

## Approved decisions

| Decision | Approved direction |
| --- | --- |
| D1b-1 | Replace Settings saved-work editor with a library link. Preserve legacy mutation aliases. |
| D1b-2 | Nullable `category_id` foreign key with immutable category key. |
| D1b-3 | Create-only users may assign an existing active category during initial creation and reviewed duplication. Later reassignment requires manage. |
| D1b-4 | Case-insensitive unique category names across active and archived categories. |
| D1b-5 | Completeness and pricing columns stay in Phase 1c. |
| D1b-6 | RO picker stays unchanged until Phase 1c. |
| D1b-7 | Preserve stored shop order. No job drag-and-drop. |
| D1b-8 | Manage-only bulk category assignment is in scope. |
| D1b-9 | Default page size 50. |
| D1b-10 | Archive categories only. No hard deletion. |
| D1b-11 | Default sort is alphabetical by job title. Shop order remains an alternative. |
| D1b-12 | Every category may be archived, including seeded categories and Other. |

## Slice boundary

Phase 1b is library navigation, categories, bulk category assignment, Settings consolidation, and catalog management usability.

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

## Explicit non-actions for this architecture revision

- No production or staging deploy.
- No SaaS Core pin advancement.
- Implementation, if authorized, is a separate PR that depends on this packet. This architecture revision itself does not merge the implementation.
