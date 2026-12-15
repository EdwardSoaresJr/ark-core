# Current state — Work Templates / Common Jobs / Saved Work

**Status:** independently verified against Core `d593836c` (WorkTemplates code unchanged from `9b229261` baseline).  
**Environments:** local Herd `https://ark-core.test` only. No SaaS staging. No production data extracted.

## Verdict

Substantial canned-job capability already exists under `app/Ark/Operations/WorkTemplates/`. It is operationally useful but product-incomplete: inconsistent naming, Settings-buried library, no save-from-RO, no fixed-package policy object, no vehicle applicability, no vendor preference on lines, and two verified financial/labor integrity risks on apply.

## Naming today (user-facing vs code)

| Surface | Label |
| --- | --- |
| Shop Settings → Workflow Defaults tab | **Common Jobs** |
| RO Add Work modal + concern toolbar | **Common Job** / search “common jobs” |
| Flash / status strings | “Saved work …” |
| Code comments / model docblock | canned-work / Rapid Work Templates |
| Models | `WorkTemplate`, `WorkTemplateLine` |

## What is genuinely implemented

### Library management (Settings)

- Create / update / duplicate / retire / restore via `WorkTemplateSettingsController`.
- Line types allowed: labor, part, fee, note. **Sublet rejected** by validation.
- Recommendation intent + priority / information-only posture.
- Internal note authors a **private** note line on apply (audience attributes).
- Auth: `SettingsManage` for CRUD; `RepairOrdersManage` for search/apply/recall.
- Route family: `/app/settings/shop/work-templates*`; UI at Workflow → Common Jobs.

### Apply to repair order

- `ApplyWorkTemplateAction`: creates concern (or attaches) + work group + ordinary lines.
- Provenance: `repair_order_work_groups.created_from_template_id`.
- Recalculates estimate totals, marks documents dirty, may refresh invoice, advances Draft → Estimate.
- `ensureOpenForEditing()` — closed ROs cannot receive templates.
- Explicit labor `unit_price_cents` on template → menu/package labor rate override reason.
- Part with explicit sell → manual pricing mode; without → matrix (or manual zero for postures that prefer manual).
- Events record `from_work_template_id` (and historical recall metadata when used).

### Search / picker

- `WorkTemplateSearchController`: active templates, title/description search, limit 25.
- Preview payload: id, title, description, recommendation fields, line type/description/qty — **no sell/cost/subtotal**.

### Historical Work Recall

- Template-provenance sold labor on posted, approved, non-lost ROs.
- Median hours; Exact / Likely / Possible tiers; Exact/Likely may prepare labor.
- Observational guidance only (not OEM/book time).

### Tests / seeders

- `WorkTemplatesTest`, `HistoricalWorkRecallTest`, `LaborRateAuthorityTest`, `HistoricalDrivetrainKeyTest`.
- Demo seeders local-only (not in `DatabaseSeeder`): parts often have `part_cost_cents = null`.

## Verified behaviors (local evidence)

### 1. Unknown acquisition cost → stored zero cost — CONFIRMED

`ApplyWorkTemplateAction` (part branch):

```php
$data['part_cost'] = $blueprint->part_cost_cents !== null
    ? number_format($blueprint->part_cost_cents / 100, 2, '.', '')
    : '0';
```

Local apply of seeded **Front Brake Service** (null costs) produced lines:

| Line | qty | unit_price_cents | part_cost_cents | subtotal |
| --- | --- | --- | --- | --- |
| Labor pads/rotors | 1.50 | 16500 ($165/hr) | null | 24750 |
| Front brake pads | 1.00 | 0 | **0** | 0 |
| Front brake rotor | 2.00 | 0 | **0** | 0 |

Browser after apply showed inflated **100% margin** with zero-cost parts present — financial presentation risk. Unknown is not distinguished from intentional zero.

### 2. Historical labor override duplicates across multi-labor templates — CONFIRMED DEFECT

Override of `3.25` hours applied to a two-labor-line template produced **3.25 on each line** (sum **6.50**). Cause: `createLineFromBlueprint` replaces quantity for every labor blueprint with the same aggregate override; `ResolveHistoricalWorkRecall::templateLaborHours` / median are aggregate-oriented.

### 3. Save as Canned Job from RO — DOES NOT EXIST

No controller/action/UI for saving a repair action as a template. Creation is Settings-only (plus duplicate).

### 4. Apply-and-detach / historical financial protection — CONFIRMED STRENGTH

Template edit/retire after apply does not rewrite RO lines. Provenance FK uses `nullOnDelete`. Labor rate changes affect **new** applies that omit explicit template rates; existing RO lines keep stored cents.

### 5. Local shop labor rate

`ShopSettings.default_labor_rate_cents = 16500` ($165/hr) on the verification Herd site — matches illustrative Example A baseline. Planned $185 is not present as a second configured rate; treat as hypothetical.

## Gaps (product / architecture)

- No categories, tags, favorites, recently used, job codes, bulk update, import/export.
- No vehicle applicability fields.
- No preferred vendor / part number / placeholder requirement state on template lines.
- No explicit fixed-package subtotal policy (only optional per-line explicit prices / menu labor).
- No Save from RO / Update template from RO.
- Preview omits pricing and unresolved-cost signals.
- Terminology split (Common Jobs / Saved Work / Work Templates).
- Settings-buried library vs first-class operational library.
- Template editor feels Settings-form, not modern RO editor parity.
- Sublet not authorable on templates (RO supports Add Sublet separately).
- No `vendor_id` on template lines despite Vendor Management 1.0 on RO lines.

## Obsolete / overlapping?

No second competing canned-job subsystem found. Oil Service and Testing Package are **separate** work-authorization/maintenance authorities — related UX (Add Work modal) but not WorkTemplate. Do not collapse them casually.

## Active use

Feature is wired end-to-end and covered by tests. Local DB had zero templates until `DemoWorkTemplatesSeeder`; production usage not inspected (by design).
