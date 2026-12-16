# Acceptance criteria

For later implementation after owner approval. This packet itself is accepted when an independent reviewer can trace claims to source and the owner register remains unsigned.

## Packet acceptance

- Provenance distinguishes Core main, Stancl pin, documented production, unreleased I0/Phase 1a, and this proposal.
- Inventory covers RO, concern, RA, parts, invoice, payment, appointment, inspection, clock, board, portal.
- Dependency matrix cites files and methods.
- Industry claims are sourced or marked unverified.
- The original thirty scenarios are tabulated, plus unpaid unanswered-recommendation close.
- No production workflow code changed.
- Canned Jobs Phase 1b untouched.
- PR is documentation-only.

## Later product acceptance (when implementation is authorized)

### Lifecycle

- Staff see only Estimates, WIP, Completed, Closed as primary states.
- Draft is not a selectable status.
- Additional presented recommendations do not move WIP back to Estimates.
- Close Paid, On account, and Lost still enforce current financial meaning.
- Solo shops can complete a visit without unused intermediate statuses.
- Authorization does not, by default, move Estimates to WIP. Start Work or production start does, unless the shop enables auto-advance.
- Payment and clock-in do not start production.
- Completed and Closed are allowed with unanswered recommendations. Staff are not required to fabricate Declined or Deferred.
- Unauthorized performed or invoiced work still blocks finish and close.

### Release and portal

- Unpresented Recommended work is absent from customer estimate token pages, PDFs, hub estimate content, login Review estimate, and vehicle estimate PDFs.
- Login visit summaries omit Draft concern titles.
- Request approval presents eligible work after I0 readiness. Copy of a customer link never bypasses presentation. Staff estimate, inspection, and payment previews do not mint a customer-usable token.
- Token or hub existence is not treated as presentation of newly added Recommended work.
- Additional work can be presented while authorized work continues.
- Inspection customer URLs use the same publication gate as inspection share, or the owner explicitly accepts the current findings-only rule.
- Failed SMS does not record a customer view.
- First portal open still records view.
- Authorize rejects a stale presented revision.
- Home/vehicle do not 422 when Recommended pricing is unresolved; Review estimate stays hidden.

### Integrity

- I0 gates remain on every customer presentation and authorization path, including hub, worksheet Approved, and desktop line create.
- Retreat uses lifecycle authority.
- Custom terminals cannot skip closeout.
- Board/status change cannot post, pay, or authorize.
- Ready Pickup invoice failure, including I0 unreadiness, is visible and does not silently stamp a completed pickup.
- Close menus and PATCH use the same close-variant rules.
- Paid close with blocked posting is visible or transactional; `posted_at` is not assumed from payment or close alone.
- Issued invoices and approval events are not rewritten by workflow migration.
- Slice I integrity defects can be accepted on the current lifecycle without four-state UI.
- Oversized invoice refunds are rejected. Lost close with an unpaid issued invoice is explicit and audited.
- Added unapproved scope on an Approved concern cannot be finished or invoiced as previously authorized work.

### Board and technicians

- Default five columns remain.
- Mixed parts/approval conditions do not collapse to one false slug.
- Technicians can start/complete authorized production without gaining close permission.
- Clock out does not complete work.
- Concern Completed, not Repair Action `complete`, is the production-complete authority unless Slice 3 moves production onto Repair Actions.
- Mobile work list, mobile RO view, technician My Bay, and Today Assigned work use one assignment unit.
- Shop Board technician filter matches every Repair Action owner on the RO.
- Catalog sync does not re-enable a shop-deactivated system lane.

### Permissions

- Server rejects under-privileged HTTP calls for present, authorize, complete, close, configure.
- Close requires closeout capability.
- Mobile authorization-exception HTTP matches the desktop manage gate. The action continues to require advisor/admin. Technicians are not treated as current exception writers.
- Custom finished statuses cannot skip authorization or closeout.
- Technicians cannot close, post, or present through lifecycle permission alone.
- Staff HTTP cannot invoke null-actor transitions. Portal authorize may still use a null actor.

### Reports

- Metric cutover is flagged. Pre-cutover queries keep historical definitions.
- Lost remains excluded from sales.
- Waiting-parts counts are not stuck at zero.
- Custom statuses remain in open counts and technician/advisor surfaces after mapping.

### Migration

- Historical slugs and timestamps preserved.
- Open customer links continue to work after classification. Verified presented and previously authorized work stays available. Newly added work is not auto-presented. Ambiguous legacy exposure follows the recovery procedure.
- Rollback of application code still serves shops on legacy slugs.

### Accessibility

- New controls meet the project WCAG 2.2 AA engineering standard on the changed surfaces, with evidence, without claiming certification.
