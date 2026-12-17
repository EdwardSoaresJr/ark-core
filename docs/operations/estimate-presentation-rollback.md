# Estimate presentation rollback

Slice I-A stores customer-visible commercial revisions in the shop database. Canonical merge readiness, hosted release readiness, emergency-restriction compatibility, and safe rollback are separate decisions.

## Canonical merge readiness

Merging Slice I-A does not deploy a shop and does not advance the hosted Core pin. A merged implementation still leaves the previous hosted artifact in service until a later hosted release.

## Hosted release readiness

Hosted release waits for its own prerequisites: an I0 pin, a reviewed rollback path, Edward and Molly operational acceptance, and a read-only impact inventory. Passing canonical checks is not hosted release readiness.

## First schema rollback

- Keep `estimate_presentation_revisions`, presentation columns, and `revoked_at` values.
- Do not drop presentation or revocation records.
- Do not fabricate presentation rows to make an older application look compatible.

## Emergency restriction compatibility

`ARK_CUSTOMER_ESTIMATE_EMERGENCY_RESTRICTION=true` is implemented only by Slice I-A. Slice I-A customer doorways then show visit status, previously authorized history, and previously presented contractual documents. Uncertain Recommended scope and its prices stay hidden.

The previous hosted Core artifact `a39cbb733626c748151aceb2622ba4ef1dcaaa51` does not read that environment variable. Setting it does not hide unpresented Recommended work on that artifact. A disposable rehearsal served the previous artifact with the variable enabled and still returned the unpresented concern title and price.

Do not treat that variable as protection on any application revision that does not implement it.

## Safe rollback requirements

Rolling hosted Core back to `a39cbb733626c748151aceb2622ba4ef1dcaaa51` is not a safe confidentiality rollback. That artifact still serves the living estimate snapshot. Unpresented Recommended work can become visible again. Previously revoked estimate credentials stay unusable on that artifact because it already honors `revoked_at`, but revocation alone does not hide unpresented scope.

A safe rollback requires one of these, accepted before hosted activation:

- A compatible rollback artifact that keeps Slice I-A customer presentation confidentiality and revocation protections, and that does not destroy presentation revisions.
- An external doorway restriction that covers every customer estimate doorway, not only the estimate token page, and that leaves legitimate invoice settlement reachable.

Until one of those is in place, do not roll the hosted shop back onto the previous artifact after Slice I-A customer doorways have been released.

Do not re-enable the living snapshot that exposes current Recommended work.
