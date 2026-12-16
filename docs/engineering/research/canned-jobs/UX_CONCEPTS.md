# Canned Jobs UX concepts

Status: discussion mockup, not approved UI. Adapt to current ARK / Tabler design system after owner approval.

## Cursor evaluation of this wireframe

| Concept | Verdict |
| --- | --- |
| First-class library vs Settings | **Prefer library** for day-to-day; keep Settings for defaults/permissions |
| Categories + search + archived | Needed for >~50 jobs; Phase 1 lightweight |
| Pricing indicators (Dynamic / Fixed / Requires sourcing) | High value — current picker hides money |
| Unresolved sourcing states | Required given verified zero-cost risk |
| Save from RO | Industry-standard gap in ARK today |
| Quick apply vs review | Correct — diagnostics one-step; brakes may need review |
| Wireframe visual design | Do **not** ship as-is; match ARK patterns |

Observed current labels: Settings **Common Jobs**, RO **Common Job**, flashes **Saved work**. Lean rename user-facing to **Canned Jobs** without renaming models.

## Proposed operational library (text wireframe)

```text
Canned Jobs                                      [+ New Job]
[ Search jobs, categories or job codes...                  ]
[All jobs] [Favorites] [Maintenance] [Diagnostics] [Brakes] [Archived]

Job                               Category       Pricing           Subtotal
Standard Diagnostic Assessment    Diagnostics    Dynamic           $165.00
Pre-Purchase Inspection           Inspections    Fixed price       $199.99
Front Pads and Rotors             Brakes         Vehicle dependent Requires sourcing
Full Synthetic Oil Change         Maintenance    Vehicle dependent Variable
Pre-Trip Inspection               Inspections    Fixed price       $129.99
```

All values illustrative; prices exclude taxes/fees and do not represent actual shop configuration.

## Add to repair order

Search/browse → choose job → quick apply for complete simple job OR show review for unresolved labor/parts → choose existing/new concern as appropriate → ordinary repair action and lines. No automatic authorization, purchasing or stock decrement. Avoid unnecessary dialogs. Show explicit unresolved part cost/fitment; do not imply zero cost or confirmed fitment.

## Save from repair order

Repair action menu → Save as Canned Job → review reusable title, lines, default quantities/hours, pricing policies, vendor suggestions, applicability and instructions → save independent template. Never copy customer identity, VIN, plate, payment data, approvals, personal findings/photos, technician assignment or transaction references. Preserve template permissions; updating an existing template must be explicit.

## Example job contents

- Diagnostic: one hour at current labor rate, generic internal testing guidance.
- Inspection: explicit fixed package price, checklist, labor/cost visibility.
- Front brakes: one pad set, two rotors, hardware as required; vehicle-specific labor and fitment, source before committing price.
- Oil change: oil spec and quantity, filter requirement, fluid matrix or fixed package policy.
- Sublet: service description, cost/sell policy, preferred vendor and actual acquisition vendor separately.

## Actual browser evidence

See [EXISTING_UI_REVIEW.md](EXISTING_UI_REVIEW.md) and `evidence/screenshots/`.
