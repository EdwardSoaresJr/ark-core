# Implementation sequencing (revised)

**I0 merged** on `main` at `9001a417` (PR [#381](https://github.com/EdwardSoaresJr/ark-core/pull/381)). Library UX is Phase 1 product. Slice plan: [PHASE_1_IMPLEMENTATION_SLICES.md](PHASE_1_IMPLEMENTATION_SLICES.md). Implementation not started.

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

Split for review: **1a** capabilities · **1b** library/categories · **1c** preview/apply · **1d** save-as. See [PHASE_1_IMPLEMENTATION_SLICES.md](PHASE_1_IMPLEMENTATION_SLICES.md) and [PHASE_1A_ACCEPTANCE.md](PHASE_1A_ACCEPTANCE.md). 1a includes individual extras, Admin-assignment hardening, identity-safe line updates, and catalog-only visibility. Role-default editing stays deferred. Implementation remains unauthorized pending independent re-review of the guardrail packet.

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
