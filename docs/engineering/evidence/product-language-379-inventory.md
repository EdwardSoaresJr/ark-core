# Product language inventory (sample) — #379

Representative examples only. Not a rewrite queue. Distinguish **observation** (what exists) from **example proposal** (optional direction for later, owner-approved work).

| Path | Current wording (observation) | Proposed wording (example) | Audience | Risk if changed carelessly |
| --- | --- | --- | --- | --- |
| `resources/views/operations/directory/people/form.blade.php` | `Save changes` / `Create contact` / `Cancel` | Keep | Staff | Low — already action-oriented |
| `resources/views/operations/workboard/partials/home-board-kanban.blade.php` | `No repair orders match these filters.` | Keep | Staff empty state | Medium — empty states guide recovery |
| `resources/js/ark-payment-capture.js` | `Card entry is not configured.` / `Card form could not load.` | Keep meaning; prefer recovery hint only when true | Staff payment | High — payment errors |
| `resources/views/central/...` (SaaS, not Core) | N/A in Core | SaaS private extension | Landlord | Out of Core baseline |
| Destructive confirm pattern (various) | Confirmations that name irreversible delete/void | **Must remain** | Staff | Critical |
| Square subscriber disclosure (SaaS billing) | Processor attribution on card form | Keep where legally/attributively required | Subscriber | Critical — disclosure |
| `resources/views/operations/learn/admin/messenger-setup.blade.php` | `Messenger outbound is not configured.` | Technical admin OK | Admin | Low — admin surface |
| Portal customer vocab (STANDARDS) | Sign In, My Account, My Vehicles… | Keep; `portal.*` stays code-only | Customer | Medium |

## Explicit keepers (examples of copy that MUST remain)

| Kind | Example direction |
| --- | --- |
| Destructive | Name the object and irreversibility before confirming |
| Payment disclosure | State that card details go to the processor / secure fields; ARK does not store PAN |
| Validation | Field-level required / format messages with recovery |
| Accessibility | `aria-*` instructions and live regions stay meaningful |
| Onboarding | Terms / trial / metered-service acceptance text |

## Out of scope

- Canned Jobs (#378) implementation and discovery copy.
- Broad Core string rewrite.
- Private SaaS certification presentation (#560) — follows this baseline but lives in ark-stancl.
