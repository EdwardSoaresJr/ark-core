# Proposed architecture (not accepted)

## Existing flow (corrected)

```text
WorkTemplate
  └─ WorkTemplateLine (labor|part|fee|note)
        │
        ▼ ApplyWorkTemplateAction (+ optional historical labor override)
RepairOrderConcern (new or attach)
  └─ RepairOrderWorkGroup (created_from_template_id)
        └─ RepairOrderLine(s)
              └─ RepairOrderLinePricing + EstimateTotalsCalculator
                    └─ documents / invoice refresh / events
```

## Design options

### A — Extend WorkTemplate / WorkTemplateLine (recommended)

Add fields/policies incrementally: pricing_policy, package_subtotal_cents, cost_confidence, preferred_vendor_id, part_number, category/tags, applicability JSON, sublet type.

Keep ApplyWorkTemplateAction as the single authoring gateway; strengthen pricing guards.

| | |
| --- | --- |
| Migration risk | Low–medium |
| Complexity | Moderate |
| Financial integrity | High if guards added |
| UX | Can layer library UI without model rewrite |
| Tests | Existing suite extends |

### B — New structured ReusableJob definition + keep apply services

Introduce richer aggregates; migrate WorkTemplate → new model; keep apply mapping.

| | |
| --- | --- |
| Migration risk | Higher |
| Complexity | Higher |
| Justified only if | Option A cannot express packages/requirements cleanly after a spike |

### C — Rewrite / competing container

**Not recommended.** Throws away provenance, tests, and RO integration for familiarity reasons alone.

## Classifications without model fragmentation

Prefer **one model** + orthogonal attributes:

- **Applicability:** universal | vehicle-dependent | vehicle-specific filters  
- **Pricing policy:** dynamic | fixed package | mixed  
- **Part requirement state:** unresolved | quoted | inventory-linked  

Not four separate template type tables.

## Proposed advisor apply flow

1. Add Canned Job → search/browse  
2. Simple complete jobs: one-click / quick apply  
3. Unresolved labor/parts: review step  
4. New or existing concern  
5. Ordinary editable work  
6. Source / price / authorize as today  

## Save from RO (proposed)

Repair action → Save as Canned Job → review strip of customer/VIN/payment/approval/tech assignment/photos → persist independent template. Update existing template requires explicit permission + confirm.

## Library placement (proposed)

First-class **Canned Jobs** operational library; Settings retains capability defaults. Advisors with apply permission may create drafts; changing shop-wide pricing policy may require manager capability — **owner decision**.

## Reporting provenance

Keep `created_from_template_id`; later add applied_at actor, pricing_policy_at_apply, optional template_version if versioning approved. Do not count declined work as revenue.

## Diagram — proposed relationships

```text
CannedJob (WorkTemplate)
  ├─ category / tags / favorites meta
  ├─ pricing policy (+ optional package subtotal)
  ├─ lines / requirements
  │    ├─ labor defaults
  │    ├─ part requirements (± preferred vendor)
  │    ├─ fees / notes / future sublet
  │    └─ applicability filters (optional)
  ├─ apply → ordinary RO work + provenance
  ├─ Historical Work Recall (sold labor median)
  └─ future: inventory link / menu service reference (non-owning)
```
