# Phase 1 product workflows and layouts

**Status:** Historical Phase 1 UX proposal. Phase 1a and Phase 1b library source are merged. The RO picker described for later phases is not redesigned by Phase 1b. Current closure: [PHASE_1B_CLOSURE.md](PHASE_1B_CLOSURE.md).  
**Copy:** Staff UI uses **Canned Jobs**. WCAG 2.2 AA is the target. Do not claim conformance without evidence.  
**Permissions:** [PERMISSIONS_MATRIX.md](PERMISSIONS_MATRIX.md)

Oil Service and Testing Package stay separate Add Work cards.

## Navigation

- Records item **Canned Jobs**, visible with `repair_orders.manage` or any canned-job catalog capability.
- Catalog-only authors can open that library without `repair_orders.manage`.
- Add Canned Job / apply remains `repair_orders.manage` only.
- Settings → Workflow keeps a library link. The label there is **Canned Jobs**.
- Unused controls are omitted; routes still 403.

## Desktop library

```
+------------------------------------------------------------------+
| Canned Jobs                          [Categories] [New canned job]|
| Search [______________]  Category [All v]  Status [Active v]     |
+------------------------------------------------------------------+
| Name            Category     Completeness      Updated    Actions |
| Front brakes    Brakes       Needs sourcing    …          ···    |
| Coolant flush   Cooling      Ready to apply    …          ···    |
+------------------------------------------------------------------+
```

Search uses `WorkTemplate::scopeSearch` on this catalog index. Completeness needs prices; today’s `previewPayload()` omits them. Duplicate is shown when the user has `canned_jobs.create`. Edit/retire/restore/categories require `canned_jobs.manage`. This library is not the RO Add Canned Job picker. The picker stays `repair_orders.manage`.

## Mobile library

Single column, sticky search, filter sheet, 44px overflow actions, keyboard focus, Escape to close the sheet.

## Staff Additional Permissions

On Staff member edit, after Roles:

```
Inherited from roles
  Repair orders manage — Advisor
  Pricing override — Advisor

Additional permissions
  [ ] Create canned jobs
  [ ] Manage existing canned jobs
  [ ] Manage canned job pricing
```

Inherited canned-job caps show as included with role. Extra checkboxes grant Spatie direct permissions. The actor cannot edit their own extras. See [PHASE_1_STAFF_DELEGATION.md](PHASE_1_STAFF_DELEGATION.md).

## Category management

Keys: `diagnostics`, `maintenance`, `brakes`, `steering_suspension`, `engine_mechanical`, `electrical`, `heating_ac`, `cooling_system`, `transmission_drivetrain`, `tires_wheels`, `exhaust_emissions`, `other`.

`canned_jobs.manage` may create, rename, reorder, archive. Keys stay stable. Uncategorized templates remain. Categories never set rates, matrices, tax, or reports.

Phase 1b D1b-3: create-only users may select an existing active category during initial creation and reviewed duplication. Later reassignment requires `canned_jobs.manage`. See [PHASE_1B_ARCHITECTURE.md](PHASE_1B_ARCHITECTURE.md).

## Create-only review

Create-only users fill the draft, then review the complete definition before Save. After save they see: “Canned job saved. Editing it requires Manage canned jobs.” No Edit button. Opening the saved job is read-only.

## Create / edit

Manage users edit existing jobs. Price fields disabled without `canned_jobs.pricing`. Hours and quantities remain editable with manage only. Blank cost = unknown. Explicit zero needs confirmation and pricing authority. Line money stays on the original line id when rows are reordered.

## Duplicate

Requires `canned_jobs.create`. Without pricing, the copy keeps structure and blank money. With pricing, catalog prices copy from the source.

## Save as Canned Job

Requires `repair_orders.manage` + `canned_jobs.create`. Creates a new definition only. Without pricing, RO line prices/costs/discounts are not stored as catalog money. With pricing, advisor confirms which amounts become catalog prices. Free-text review remains required. Strip customer, VIN, plate, payments, technician, tokens, photos, visit-only findings.

## Apply

Rename Common Job to Add Canned Job. Quick apply only when readiness is complete; otherwise review. Historical hours stay server-authoritative. Preview matches apply. Dragon Assist is not part of this workflow; see [PHASE_1_ASSIST_ROUTE.md](PHASE_1_ASSIST_ROUTE.md).

## Permission-restricted chrome

| Control | Shown when |
| --- | --- |
| Catalog library | RO manage or any canned-job capability |
| New / Duplicate / Save as | `canned_jobs.create` |
| Edit / retire / restore / recategorize existing jobs / categories / bulk assign | `canned_jobs.manage` |
| Select active category on create or reviewed duplicate | `canned_jobs.create` |
| Catalog price inputs | `canned_jobs.pricing` |
| Add Canned Job | `repair_orders.manage` |
| Additional Permissions | Staff managers editing another employee |
| Role-default editor | Not in Phase 1a |
