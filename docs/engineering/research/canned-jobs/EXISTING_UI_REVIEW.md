# Existing UI review — browser walkthrough

**Environment:** isolated local Core Herd `https://ark-core.test` (not SaaS staging).  
**Actor:** `admin@ark.test` (SettingsManage + RepairOrdersManage).  
**Data:** `DemoWorkTemplatesSeeder` applied locally for library content.  
**Screenshots:** `evidence/screenshots/`

## Discovery path — library

1. Sidebar → **Settings**  
2. Shop Settings → **Workflow Defaults**  
3. Tab → **Common Jobs**

Approx. **3 clicks** from shop board to library (Settings → Workflow Defaults → Common Jobs). Easy to miss; buried under Advanced-ish workflow settings rather than an operational tool.

Observed copy (accurate and useful):

> Repeat jobs that author a Repair Action plus labor, parts, and fees. After Add Work, the template owns nothing - edit the RO normally.

**Screenshot:** `01-settings-common-jobs.png`

### Create template from library

Form “Create Common Job”: title, description, internal note, priority, work type, line rows (type/description/hours|qty/rate|sell/cost), submit.

Approx. **1 page** once on the tab; create is same-page (no separate editor route). Feels like a Settings card form — not RO worksheet parity.

Shop library lists cards with Duplicate / Retire / Edit. Seeded titles: Front Brake Service, Rear Brake Service, Spark Plug Replacement, Transmission Drain & Fill.

## Discovery path — apply on RO

On open estimate RO #89 (2016 Chevrolet Malibu local fixture):

- Concern toolbar includes **Add Common Job** (star affordance among Labor/Part/Note/Sublet/Photo).
- Footer **+ Add Work** → choice card **Common Job**.

Approx. **1–2 clicks** to open picker from RO (better than library discovery).

Picker: search “common jobs”, listbox of titles. Preview after select includes line types/qty and recommendation controls; **prices not shown in search JSON preview**.

**Screenshot:** `03-ro-common-job-picker-behind-history.png` (picker visible; local Vehicle history overlay often competed for focus during this session).

### After apply (tinker + browser)

Front Brake Service applied: labor at **$165/hr × 1.5h = $247.50**; part lines at **$0 sell / $0 cost**. Customer total / margin presentation showed **100% margin** with zero-cost parts — misleading profitability signal.

**Screenshot:** `02-ro-after-apply-zero-cost-parts-margin.png`

Resulting work is ordinary editable RO lines (strength).

## Walkthrough checklist answers

| Question | Observation |
| --- | --- |
| How user discovers canned jobs | Settings Common Jobs **or** RO Add Common Job / Add Work |
| Clicks to library | ~3 from main nav |
| Clicks to create | Same Settings page form |
| Clicks to apply | 1–2 from RO + select + confirm |
| Create while building estimate | **No** — must leave RO to Settings (or use duplicate of existing) |
| Save existing job to library | **No** |
| Must navigate away from RO to create | **Yes** |
| Labels understandable | “Common Job” OK; “Saved work” in flashes less clear; “Canned Jobs” unused in UI |
| Prices visible before apply | **No** (preview omits money) |
| Vehicle compatibility apparent | **No** |
| Missing part info apparent | **No** — null becomes zero silently |
| Result editable normally | **Yes** |
| Template editor vs modern RO editor | **Inconsistent** — Settings form vs worksheet |

## Usability problems (observed, not invented)

1. Terminology split (Common Jobs / Saved Work).  
2. Library buried in Settings.  
3. No save-from-RO.  
4. No price/cost confidence in picker.  
5. Zero-cost parts look “complete.”  
6. Vehicle history overlay can interfere with modal focus (local).  
7. No categories/favorites for growing libraries.  
8. Rate field default `0.00` on create form can imply free labor if misunderstood (blank = dynamic shop rate is the intended path — needs clearer affordance).

## UX_CONCEPTS.md evaluation

ChatGPT’s first-class **Canned Jobs** library with search, categories, pricing indicators, and unresolved sourcing states is **preferable** to Settings-only management for day-to-day use. Settings should retain permissions/defaults. Do not ship wireframe as-is without ARK design-system adaptation. See [UX_CONCEPTS.md](UX_CONCEPTS.md).
