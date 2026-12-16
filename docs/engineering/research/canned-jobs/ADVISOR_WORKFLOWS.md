# Advisor workflow designs — Canned Jobs

**Status:** Discovery UX concepts. Phase 1 review layouts: [PHASE_1_WORKFLOWS.md](PHASE_1_WORKFLOWS.md). Align with existing RO workspace modal patterns (`workspace-modal/host.blade.php`).

## Navigation placement

| Area | Role |
| --- | --- |
| Primary nav / Records or Operations | **Canned Jobs** library (first-class) |
| Shop Settings → Workflow | Defaults, permissions hints, link to library — not the only editor |
| RO Estimate | **Add Canned Job** (rename from Common Job) in concern toolbar + Add Work modal |

## Main library

- Search (title, description, future job code)  
- Filters: category, active/archived, pricing policy, “needs review”  
- Columns: name, category, policy badge, preview subtotal or “Requires sourcing”, updated  
- Actions: open, duplicate, retire/restore (permissioned)  
- Empty state: create first job / import deferred  

Categories: lightweight Phase 1 list (Diagnostics, Maintenance, Brakes, …) — avoid duplicating labor categories.

## Create / edit

Modern editor closer to RO line editing than Settings card form: labor/parts/fees/notes (sublet Phase 2), internal vs customer description, pricing policy, explicit zeros called out, preferred vendor suggestion optional.

Duplicate → “(copy)” independent definition (existing behavior). Retire/restore unchanged semantics.

## Price preview

Use **existing** `RepairOrderLinePricing` / calculator against current shop settings + optional vehicle/customer context from RO when opened from RO. Show confidence: Dynamic / Fixed / Unresolved. Never show unknown cost as $0.00 complete.

## Add to RO

1. Add Canned Job → search/browse (favorites later).  
2. **Quick apply** if all included lines are complete (labor defaults ok; parts have cost+sell or intentional zero/customer-supplied).  
3. **Review** if any unresolved cost/sell/fitment or Likely historical prepare.  
4. Choose new concern vs attach.  
5. Optional historical hours proposal (proportional).  
6. Apply → ordinary editable work; template owns nothing.

Keyboard: keep Enter/arrow patterns already used in workspace modal.

## Save as Canned Job (from Repair Action)

Entry: Repair Action menu → **Save as Canned Job**.

### Retain / generalize

- Work group title → job title (editable)  
- Line types, descriptions (editable), quantities/hours  
- Explicit sells/rates as **legacy line prices** (review: keep vs clear for dynamic)  
- Part costs only if marked “use as last known estimate” (default: clear to unknown)  
- Internal notes (strip customer names)  
- Recommendation intent/priority defaults  

### Discard always

Customer identity, VIN, plate, approvals, payments, technician assignment, PO/vendor transaction ids, portal tokens, photos with PII, diagnostic findings unique to this visit, program-specific one-off overrides unless advisor opts in.

### Vehicle-specific without customer PII

Optional applicability: year/make/model/engine/drivetrain from RO vehicle **normalized attributes only** — never VIN/plate/customer. Advisor confirms before save.

### Update existing

Separate **Update Canned Job…** with picker + diff. Approved mapping: `canned_jobs.manage`, plus `canned_jobs.pricing` when catalog prices change. Duplicate and save-as use `canned_jobs.create`. Never overwrite silently. See [PERMISSIONS_MATRIX.md](PERMISSIONS_MATRIX.md).

## Specialized services in Add Work

Engine Oil Service and Testing Package remain distinct cards beside Canned Jobs ([SPECIALIZED_SERVICES.md](SPECIALIZED_SERVICES.md)).
