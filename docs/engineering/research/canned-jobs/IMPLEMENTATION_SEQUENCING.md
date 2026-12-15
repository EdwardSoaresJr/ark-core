# Implementation sequencing (revised)

**No implementation in this assignment.** Goal: avoid shipping misleading financial behavior.

## Integrity-first question

Should the two confirmed defects ship **before** library UX?

| Approach | Pros | Cons |
| --- | --- | --- |
| **I0 — Integrity patch alone** | Stops zero-cost and hour-duplication immediately | Temporary UX still Settings/Common Job labels |
| **Phase 1 bundled** | Library never teaches broken paths; one release story | Larger PR |

**Cursor lean:** Prefer **Phase 1 bundled** for product coherence; allow **I0** as emergency/hotfix if production shops are actively hitting both bugs. Do **not** ship library/preview without I0 behaviors included.

## Dependency graph

```text
I0a Unknown cost honesty (null≠0, GP unknown)
I0b Historical group observation + proportional apply + server validation
        │
        ├─► Library rename + nav + categories + search
        ├─► Contextual price preview (needs I0a)
        ├─► Save-as from RO (needs I0a review strip)
        └─► Apply review for incomplete jobs (needs I0a/I0b)
                │
                ▼
Phase 2  Fixed/mixed package + allocation + sublet + vendor suggestions
                │
                ▼
Phase 3  Applicability + inspection links + recall UX polish
                │
                ▼
Phase 4  Inventory relationships
                │
                ▼
Phase 5  Reporting / bulk / public menu references
```

## Phase contents (revised)

### I0 / Phase 1 integrity (required)

- Stop null→0; GP/presentation honesty; concern-scoped customer gates audit  
- Work-group historical samples; sum defaults; proportional allocate; server re-resolve  
- Regression tests in ACCEPTANCE_AND_REGRESSION.md  

### Phase 1 product

- UI **Canned Jobs**; first-class library; categories; search  
- Permissioned save-as (no PII); explicit price-policy review  
- Preview via existing calculator  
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
