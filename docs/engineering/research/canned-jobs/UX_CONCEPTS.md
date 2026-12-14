# Canned Jobs UX concepts

Status: discussion mockup, not approved UI. Adapt to current ARK design system after actual browser discovery.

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

All values illustrative; prices exclude taxes/fees and do not represent actual shop configuration. Proposed first-class library vs current Settings placement is an open decision. Evaluate 20-job and 2,000-job libraries; category filters, favorites, recently used, active/archive, duplicate and permissions.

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

Capture real current browser screenshots and compare to this wireframe. Document navigation, keyboard/mobile accessibility, pricing preview, error states and direct RO save. Do not treat this mockup as an approved implementation.
