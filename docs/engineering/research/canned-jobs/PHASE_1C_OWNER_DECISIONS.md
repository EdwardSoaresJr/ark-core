# Phase 1c owner decisions

These rows are open. The architecture packet recommends a default and records the alternative. Implementation must not treat a recommendation as accepted.

| ID | Decision | Recommended default | Alternative |
| --- | --- | --- | --- |
| D1c-1 | RO picker and Add Work copy | Rename Common Job to Canned Job, matching accepted D1. | Keep Common Job on the RO until a later language pass. |
| D1c-2 | Financial preview before apply | Show resolved RO money from the same authorities apply will use, labeled as the current repair-order quote. | Keep the current structural preview: title, hours, parts, fees, and notes, with no money. |
| D1c-3 | Edit before apply | Apply first, then edit on the worksheet. | Allow quantity, hours, and descriptions to be edited in the preview and submitted with apply. |
| D1c-4 | Multiple jobs in one submit | One job per apply in Phase 1c. | Multi-select apply in one atomic request. |
| D1c-5 | Duplicate operation | Warn when the same Canned Job is already on this repair order, and still allow a deliberate second apply. | Allow a second apply with no warning. Do not silently block. |
| D1c-6 | Recently used jobs | Defer. There is no usage index today. | Show jobs recently applied on this shop, derived from `created_from_template_id`, if that query is acceptable. |
| D1c-7 | Draft to Estimate on apply | Keep the current Draft-to-Estimate transition, because current apply already does it and Phase 1c is not a lifecycle rewrite. | Stop changing primary status on apply and leave that to a later lifecycle slice. |
| D1c-8 | Stale template | Require the previewed `lock_version` and reject apply if the template changed. | Keep current apply, which reloads the template at submit and does not compare a preview version. |
| D1c-9 | Unwired Dragon Assist POST | Stop issuing the unregistered assist request while the picker is already being changed. | Leave the dead call until a later cleanup. |

Fixed-price packages, save-as, sublet templates, and Staff Management remediation are not Phase 1c decisions.
