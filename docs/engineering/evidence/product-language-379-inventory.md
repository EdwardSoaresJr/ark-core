# Product language inventory (sample) — #379

Evidence for the accepted standard (#380). **Not** a rewrite queue.

## Exact-path observations (public Core)

| Path | Current wording (exact observation) | Audience | Risk if changed carelessly |
| --- | --- | --- | --- |
| `resources/views/operations/directory/people/form.blade.php` | `Save changes` / `Create contact` / `Cancel` | Staff | Low — already action-oriented |
| `resources/views/operations/workboard/partials/home-board-kanban.blade.php` | `No repair orders match these filters.` | Staff empty state | Medium — empty states guide recovery |
| `resources/js/ark-payment-capture.js` | `Card entry is not configured.` / `Card form could not load.` | Staff payment | High — payment errors |
| `resources/views/operations/learn/admin/messenger-setup.blade.php` | `Messenger outbound is not configured.` | Technical admin | Low — admin surface |
| `docs/engineering/STANDARDS.md` (customer shell contract) | Sign In, My Account, My Vehicles, My Repairs, My Estimates | Customer | Medium — `portal.*` must stay code-only |

## Illustrative patterns (not claiming a single source string)

| Pattern | Example direction | Notes |
| --- | --- | --- |
| Destructive confirm | Name the object and irreversibility before confirming | **Must remain** |
| Payment disclosure | Card details go to the processor / secure fields; ARK does not store PAN | **Must remain** |
| Validation | Field-level required / format with recovery | **Must remain** |
| Accessibility | Meaningful `aria-*` instructions and live regions | **Must remain** |
| Onboarding / legal gate | Terms / trial / metered-service acceptance | **Must remain** |
| Customer vs staff | Customer chrome avoids RO jargon as the primary label | See PRODUCT_LANGUAGE audiences |

## Explicitly out of this public inventory

- Private SaaS Landlord / certification presentation copy (lives in ark-stancl; may reference this baseline).
- Broad Core string rewrite.
- Unrelated feature workstreams’ discovery/implementation copy (handled in their own PRs).
