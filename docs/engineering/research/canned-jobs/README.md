# Canned Jobs — discovery hub

**Status:** research proposal — not approved architecture or implementation.  
**Research date:** 2026-12-14 (Cursor independent verification extended through 2026-12-15 local time).  
**Reviewed Core SHAs:**

| Role | SHA | Note |
| --- | --- | --- |
| Vendor Management 1.0 feature merge | `9b229261f2bf177f3b820a2bc6eba39066bc3830` | ChatGPT preliminary baseline |
| Current `origin/main` at verification | `d593836c2a5eb69bc30a13153df540e2da5c21cb` | Includes merge acceptance docs (#376) |
| This research branch tip (pre-Cursor docs) | `582b59229bbcd579a65a8f3ef2d0b3abf4df4fca` | ChatGPT hub seed |

Research only. No app migrations, no production/SaaS/ViziPay changes, no inventory implementation.

ARK Core is the free public product; ARK SaaS is the hosted product; Landlord administers SaaS; ARK Pay / ViziPay are payment products. Canned jobs are a Core operational capability shared through the normal application architecture.

## Start here

1. [RECOMMENDATION.md](RECOMMENDATION.md) — owner-facing verdict  
2. [RECONCILIATION.md](RECONCILIATION.md) — ChatGPT findings vs independent verification  
3. [OPEN_DECISIONS.md](OPEN_DECISIONS.md) — decision register  
4. [CURRENT_STATE.md](CURRENT_STATE.md) — what actually exists  
5. [SOURCE_MAP.md](SOURCE_MAP.md) — complete inventory  

## Full collection

| Document | Purpose |
| --- | --- |
| [CURRENT_STATE.md](CURRENT_STATE.md) | Implemented behavior (code + browser + tinker) |
| [SOURCE_MAP.md](SOURCE_MAP.md) | Paths, routes, tests, ownership |
| [EXISTING_UI_REVIEW.md](EXISTING_UI_REVIEW.md) | Advisor/admin walkthrough + screenshots |
| [INDUSTRY_COMPARISON.md](INDUSTRY_COMPARISON.md) | Source-backed competitor matrix |
| [PRICING_ARCHITECTURE.md](PRICING_ARCHITECTURE.md) | How templates meet ARK pricing authorities |
| [PRICING_EXAMPLES.md](PRICING_EXAMPLES.md) | Worked examples A–F (illustrative) |
| [HISTORICAL_WORK_RECALL.md](HISTORICAL_WORK_RECALL.md) | Recall design + verified multi-line defect |
| [VENDOR_AND_INVENTORY_BOUNDARIES.md](VENDOR_AND_INVENTORY_BOUNDARIES.md) | Vendor 1.0 + future inventory boundaries |
| [PROPOSED_ARCHITECTURE.md](PROPOSED_ARCHITECTURE.md) | Options A/B + recommended extend path |
| [MIGRATION_ASSESSMENT.md](MIGRATION_ASSESSMENT.md) | Non-destructive migration notes |
| [UX_CONCEPTS.md](UX_CONCEPTS.md) | ChatGPT wireframes + Cursor UX evaluation |
| [OPEN_DECISIONS.md](OPEN_DECISIONS.md) | Owner decision register |
| [RECONCILIATION.md](RECONCILIATION.md) | Confirmed / partial / incorrect / superseded |
| [RECOMMENDATION.md](RECOMMENDATION.md) | What to preserve, improve, defer |
| [draft-adrs/](draft-adrs/) | Draft ADRs (not accepted) |
| [evidence/screenshots/](evidence/screenshots/) | Local browser evidence |

## Working principles (proposed, not accepted)

- A canned job is a reusable definition; apply creates ordinary RO work and detaches.
- Template edits must never rewrite historical RO work, approvals, or financial snapshots.
- Prefer extending `WorkTemplate` / `WorkTemplateLine` over a rewrite.
- User-facing name may be **Canned Jobs** while keeping `WorkTemplate` as the model.
- Preferred vendor ≠ acquisition vendor; inventory is a later lifecycle.

## Out of scope for this assignment

Implementation, migrations, UI redesign shipping, SaaS-only features, inventory tables, staging/production deploy, ViziPay interference.

Next step: joint architecture review (owner + ChatGPT + Cursor).
