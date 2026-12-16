# RO lifecycle, workflow, Shop Board, and customer portal architecture

**Status:** Architecture packet after independent review corrections. Alternative C is the review-accepted foundation. Owner decisions D-01 through D-22 remain unsigned. Implementation is not authorized.  
**Canonical Core reviewed:** `4e41b9f8556b8cb542117fe6db16113bbc85d9c0` (`origin/main`, merge of PR #384).  
**Worktree:** `/Users/edwardsoares/Herd/ark-core-ro-architecture` on `docs/ro-lifecycle-workflow-architecture`.  
**Out of scope:** Canned Jobs Phase 1b (open PR #385 and the uncommitted Phase 1b checkout were not modified).  
**Date:** 15 December 2026.

This packet reconciles ARK’s repair-order lifecycle, concern and Repair Action states, technician workflow, Shop Board, customer authorization, portal visibility, and commercial close. It does not implement the proposed architecture.

A follow-up source pass after the first documentation PR added closeout, posting, refund, and board-chip findings in [DEFECTS.md](DEFECTS.md) DEF-21 through DEF-33, then customer-doorway findings DEF-34 through DEF-39, then permission/catalog/reporting findings DEF-40 through DEF-48, then concern / Repair Action findings DEF-49 through DEF-59, then Shop Board / technician-membership findings DEF-60 through DEF-66. A later source verification of the delayed audits added DEF-67 through DEF-71: blade status identity checks, import Closed mapping, shop-floor custom-slug omission, catalog backfill `forceFill`, and technician finding Draft→Estimate. Those findings were verified on Core `4e41b9f8`. They do not change the recommended Alternative C lifecycle.

Independent review accepted Alternative C as the foundation, subject to these corrections: authorization is not production start; unanswered recommendations may remain follow-up after Completed or Closed; deliberate presentation is the customer-release boundary; token or hub existence is not presentation of all Recommended work; integrity and customer-visibility defects can be fixed on the current lifecycle without four-state migration. D-01 through D-22 stay unsigned.

Estimate release must cover login, hub, vehicle PDFs, and inspection URLs, not only the estimate token page. Worksheet Approved and desktop line create can skip I0. Portal/staff authorization writers are not the worksheet disposition writer. Technician My Bay In Progress membership is Repair Action ownership, not Primary Technician. Report cutover must not inherit the current waiting-parts type mismatch or custom-slug dropouts. Staff estimate preview currently does not mint a token. Inspection and payment staff previews currently mint hour-long customer-usable tokens.

## Start here

1. [EXECUTIVE_SUMMARY.md](EXECUTIVE_SUMMARY.md) — review brief, recommendation, ranked defects.
2. [REPOSITORY_PROVENANCE.md](REPOSITORY_PROVENANCE.md) — canonical vs pin vs production.
3. [CURRENT_STATE_INVENTORY.md](CURRENT_STATE_INVENTORY.md) — every persisted status and writer.
4. [STATUS_DEPENDENCY_MATRIX.md](STATUS_DEPENDENCY_MATRIX.md) — readers, writers, financial and portal effects.
5. [ARCHITECTURE_ALTERNATIVES.md](ARCHITECTURE_ALTERNATIVES.md) and [PRIMARY_LIFECYCLE.md](PRIMARY_LIFECYCLE.md) — recommended model.
6. [OWNER_DECISIONS.md](OWNER_DECISIONS.md) — decisions already established vs still open.
7. [IMPLEMENTATION_SLICES.md](IMPLEMENTATION_SLICES.md) — independently reviewable later PRs.

## Packet

| Document | Purpose |
| --- | --- |
| [EXECUTIVE_SUMMARY.md](EXECUTIVE_SUMMARY.md) | Independent architecture review brief |
| [REPOSITORY_PROVENANCE.md](REPOSITORY_PROVENANCE.md) | SHAs, pins, branches, production distinctions |
| [CURRENT_STATE_INVENTORY.md](CURRENT_STATE_INVENTORY.md) | Status inventory across RO, concern, RA, finance, portal |
| [STATUS_DEPENDENCY_MATRIX.md](STATUS_DEPENDENCY_MATRIX.md) | Source-backed dependency matrix |
| [INDUSTRY_RESEARCH.md](INDUSTRY_RESEARCH.md) | Verified competitor behavior vs marketing |
| [PRIMARY_LIFECYCLE.md](PRIMARY_LIFECYCLE.md) | Four user-facing lifecycle states and internal Draft |
| [SECONDARY_WORKFLOW.md](SECONDARY_WORKFLOW.md) | Optional secondary labels vs derived blockers |
| [CONCERN_REPAIR_ACTION_ARCHITECTURE.md](CONCERN_REPAIR_ACTION_ARCHITECTURE.md) | Concern disposition vs Repair Action production |
| [CUSTOMER_PORTAL_VISIBILITY.md](CUSTOMER_PORTAL_VISIBILITY.md) | When customers can see estimate content |
| [AUTHORIZATION_AND_ESTIMATE_RELEASE.md](AUTHORIZATION_AND_ESTIMATE_RELEASE.md) | Release, additional work, edit-after-approval |
| [SHOP_BOARD_ARCHITECTURE.md](SHOP_BOARD_ARCHITECTURE.md) | Board as projection, not a second engine |
| [TECHNICIAN_WORKFLOW.md](TECHNICIAN_WORKFLOW.md) | Assignment, production, clock vs repair complete |
| [FINANCIAL_INTEGRITY.md](FINANCIAL_INTEGRITY.md) | Close, posting, AR, I0 protections |
| [PERMISSIONS_MATRIX.md](PERMISSIONS_MATRIX.md) | Existing capabilities and bypasses |
| [AUTOMATION_AND_EVENTS.md](AUTOMATION_AND_EVENTS.md) | Automatic transitions and competing writers |
| [SCENARIO_MATRIX.md](SCENARIO_MATRIX.md) | Thirty real-world transition tables |
| [MIGRATION_STRATEGY.md](MIGRATION_STRATEGY.md) | Legacy mapping and rollback |
| [REPORTING_IMPACT.md](REPORTING_IMPACT.md) | Metrics that currently treat unfinished close as complete |
| [UX_WIREFRAMES.md](UX_WIREFRAMES.md) | Desktop and mobile Tabler concepts |
| [ARCHITECTURE_ALTERNATIVES.md](ARCHITECTURE_ALTERNATIVES.md) | A/B/C comparison and recommendation |
| [OWNER_DECISIONS.md](OWNER_DECISIONS.md) | Decision register |
| [IMPLEMENTATION_SLICES.md](IMPLEMENTATION_SLICES.md) | Sequencing after owner approval |
| [ACCEPTANCE_CRITERIA.md](ACCEPTANCE_CRITERIA.md) | Gates for later implementation |
| [ADVERSARIAL_TEST_PLAN.md](ADVERSARIAL_TEST_PLAN.md) | Integrity, concurrency, portal, permission attacks |
| [DEFECTS.md](DEFECTS.md) | Confirmed existing defects ranked by severity |
| [UNRESOLVED_RISKS.md](UNRESOLVED_RISKS.md) | Limitations of this review |

## Recommendation in one paragraph

Adopt Alternative C: four user-facing primary lifecycle states (Estimates, Work in Progress, Completed, Closed), optional secondary labels, independently derived operational blockers, and customer release at the presented concern/work package rather than a whole-RO Waiting Approval flag. Keep internal Draft as a persistence/document state that staff never select. Keep `RepairOrderLifecycleTransition` as the single RO status writer. Do not add a separate Publish control, event-sourced workflow engine, or new permissions. A Shop Board card move must never authorize work, post an invoice, capture payment, or skip I0 readiness. Authorization records Work approved. Default production entry is Start Work or actual production start, not portal approval. Close must not require fabricating Declined or Deferred for unanswered recommendations. Integrity remediation can land on the current lifecycle before four-state projection.

## Established vs unapproved

Established by the owner assignment:

- Four user-facing primary states.
- Draft is not a user-facing primary or secondary status.
- Unfinished estimates stay hidden until ready for authorization.
- Additional recommendations during authorized work must not rewind the RO to Estimates.
- Shop owners configure operations; ARK supplies defaults.
- Financial integrity, I0 protections, tenant isolation, and audit remain system-controlled.

Not approved until the owner register is signed. Remaining owner choices are listed at the end of [OWNER_DECISIONS.md](OWNER_DECISIONS.md). Review constraints R-01 through R-06 do not sign D-01 through D-22.

Closed already does not require a zero balance: Paid requires zero, On account keeps AR, Lost is a non-sale close. The unsigned close choices are no-work Lost policy, invoice-issue timing, and later reopen, not whether unanswered recommendations must be fabricated as Declined.

## Investigation limits

- Local source of truth is Core `origin/main`. Hosted pin and documented production were read from Stancl, not by SSH.
- Production health was not re-checked on the host in this assignment. Previous session notes recorded public `/up` 200; that is not treated as independent proof here.
- Live tenant databases were not queried. Historical status distributions are therefore unmeasured.
- AutoLeap findings that come only from marketing pages are marked unverified.
- Shop-Ware official help-center HTML often returned a CSS/loading page; indexed article text is used where the page body could not be fetched, and third-party POS descriptions are labeled as such.

## Authorization of this packet

No production implementation, merge, deployment, live migration, SaaS Core pin advancement, or Canned Jobs Phase 1b change is part of this work.
