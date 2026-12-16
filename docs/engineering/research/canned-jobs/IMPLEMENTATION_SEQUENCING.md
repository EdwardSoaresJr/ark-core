# Implementation sequencing (revised)

**I0 merged** on `main` at `9001a417` (PR [#381](https://github.com/EdwardSoaresJr/ark-core/pull/381)). Phase 1a is closed at `4e41b9f8`. Phase 1b is closed at `635e4d4f`. See [PHASE_1B_CLOSURE.md](PHASE_1B_CLOSURE.md). Phase 1c is the next architecture packet. Application implementation has not started.

## Integrity-first question

Should the two confirmed defects ship **before** library UX?

| Approach | Pros | Cons |
| --- | --- | --- |
| **I0 — Integrity patch alone** | Stops zero-cost and hour-duplication immediately | Temporary UX still Settings/Common Job labels |
| **Phase 1 bundled** | Library never teaches broken paths; one release story | Larger PR |

**Owner decision:** Ship **I0** first (#381). Do **not** ship library/preview without I0 behaviors included.

## Dependency graph

```text
I0a Unknown cost honesty (null≠0, GP unknown)          [merged]
I0b Historical group observation + proportional apply [merged]
        │
        ▼
Phase 1a Capabilities + delegation + HTTP gates
        │
        ▼
Phase 1b Library nav + categories + management
        │
        ▼
Phase 1c Contextual preview + quick/review apply
        │
        ▼
Phase 1d Save-as + final Phase 1 acceptance
        │
        ▼
Phase 2  Fixed/mixed package + allocation + sublet + vendor suggestions
        │
        ▼
Phase 3+ Applicability, inventory, reporting (still deferred)
```

## Phase contents (revised)

### I0 / Phase 1 integrity (required)

- Stop null→0; GP/presentation honesty; concern-scoped customer gates audit  
- Work-group historical samples; sum defaults; proportional allocate; server re-resolve  
- Regression tests in ACCEPTANCE_AND_REGRESSION.md  

### Phase 1 product

Split for review: **1a** capabilities · **1b** library/categories · **1c** preview/apply · **1d** save-as. Phase 1a and Phase 1b are merged. Phase 1c application implementation remains unauthorized until its architecture is independently reviewed and the owner authorizes implementation. Role-default editing stays deferred.

- UI **Canned Jobs**; first-class library; categories; search  
- Delegated create/manage/pricing capabilities (D3/D4/D21)  
- Permissioned save-as (no PII); explicit catalog price review  
- Preview via existing calculator; RO preview uses frozen profiles  
- Quick vs review apply  
- Keep Oil/Testing separate  

### Phase 2

- Fixed/mixed package (owner D8)  
- Sublet on templates  
- Preferred vendor / part number suggestions  

### Phase 3+

As prior recommendation (applicability, inspections, inventory, reporting).

## Do not ship intermediate

- Library that still creates $0 parts from unknown costs  
- Historical prepare UI that still duplicates hours  
- Package lock without allocation/tax decision  
- Inventory side effects  
