# RO lifecycle, Estimates workspace, Shop Board, and customer portal architecture

**Status:** Final architecture packet for PR #386 after independent-audit I-A contract corrections. Independent audit of `92b123cb` returned CONDITIONAL PASS. Implementation is not authorized. Keep PR #386 open until owner acceptance of remaining defaults and operational cutover.
**Canonical Core reviewed:** `4e41b9f8556b8cb542117fe6db16113bbc85d9c0`.
**Architecture branch HEAD at the start of this revision:** `92b123cb067ed648a10c2a3472adff47d2aabcc1`.
**Worktree:** `/Users/edwardsoares/Herd/ark-core-ro-architecture` on `docs/ro-lifecycle-workflow-architecture`.
**Out of scope:** Canned Jobs Phase 1b (PRs #385 and #387), SaaS onboarding, VizyPay, hosted Core pin, Issue #388 implementation, Slice I-A application code.
**Date:** 16 December 2026.

This packet reconciles repair-order lifecycle, concern and Repair Action states, technician workflow, sales and production projections, customer authorization, portal visibility, and commercial close. It does not implement the proposed architecture.

The former five-column Shop Board proposal is superseded by a dedicated Estimates workspace, the four production columns Waiting Parts / Ready for Work / In Progress / Completed, and independent estimate and production projections.

Verified defect inventory DEF-01 through DEF-71 and source provenance are preserved. Those findings were verified on Core `4e41b9f8`.

## Start here

1. [EXECUTIVE_SUMMARY.md](EXECUTIVE_SUMMARY.md)
2. [OWNER_DECISIONS.md](OWNER_DECISIONS.md)
3. [PRIMARY_LIFECYCLE.md](PRIMARY_LIFECYCLE.md)
4. [ESTIMATES_WORKSPACE.md](ESTIMATES_WORKSPACE.md)
5. [SHOP_BOARD_ARCHITECTURE.md](SHOP_BOARD_ARCHITECTURE.md)
6. [UX_WIREFRAMES.md](UX_WIREFRAMES.md)
7. [IMPLEMENTATION_SLICES.md](IMPLEMENTATION_SLICES.md)
8. [FIRST_INTEGRITY_PR.md](FIRST_INTEGRITY_PR.md)
9. [MIGRATION_STRATEGY.md](MIGRATION_STRATEGY.md)
10. [ISSUE_388_COORDINATION.md](ISSUE_388_COORDINATION.md)

## Packet

| Document | Purpose |
| --- | --- |
| [EXECUTIVE_SUMMARY.md](EXECUTIVE_SUMMARY.md) | Architecture review brief |
| [REPOSITORY_PROVENANCE.md](REPOSITORY_PROVENANCE.md) | SHAs, pins, production distinctions |
| [CURRENT_STATE_INVENTORY.md](CURRENT_STATE_INVENTORY.md) | Current persisted status and writers |
| [STATUS_DEPENDENCY_MATRIX.md](STATUS_DEPENDENCY_MATRIX.md) | Source-backed dependency matrix |
| [INDUSTRY_RESEARCH.md](INDUSTRY_RESEARCH.md) | Verified competitor behavior |
| [PRIMARY_LIFECYCLE.md](PRIMARY_LIFECYCLE.md) | Four user-facing lifecycle states |
| [SECONDARY_WORKFLOW.md](SECONDARY_WORKFLOW.md) | Optional labels vs derived facts |
| [ESTIMATES_WORKSPACE.md](ESTIMATES_WORKSPACE.md) | Dedicated sales workspace |
| [SHOP_BOARD_ARCHITECTURE.md](SHOP_BOARD_ARCHITECTURE.md) | Four-column production board |
| [CONCERN_REPAIR_ACTION_ARCHITECTURE.md](CONCERN_REPAIR_ACTION_ARCHITECTURE.md) | Authorization vs production units |
| [CUSTOMER_PORTAL_VISIBILITY.md](CUSTOMER_PORTAL_VISIBILITY.md) | Customer doorways and confidentiality |
| [AUTHORIZATION_AND_ESTIMATE_RELEASE.md](AUTHORIZATION_AND_ESTIMATE_RELEASE.md) | Presentation and authorization |
| [TECHNICIAN_WORKFLOW.md](TECHNICIAN_WORKFLOW.md) | Assignment and commencement |
| [FINANCIAL_INTEGRITY.md](FINANCIAL_INTEGRITY.md) | Close, posting, AR, I0, no-charge |
| [PERMISSIONS_MATRIX.md](PERMISSIONS_MATRIX.md) | Current grants and bypasses |
| [AUTOMATION_AND_EVENTS.md](AUTOMATION_AND_EVENTS.md) | Automations and #388 facts |
| [SCENARIO_MATRIX.md](SCENARIO_MATRIX.md) | Scenario and placement matrix |
| [MIGRATION_STRATEGY.md](MIGRATION_STRATEGY.md) | Evidence-based mapping and rollback |
| [REPORTING_IMPACT.md](REPORTING_IMPACT.md) | Count and metric cutover |
| [UX_WIREFRAMES.md](UX_WIREFRAMES.md) | Desktop and mobile concepts |
| [ARCHITECTURE_ALTERNATIVES.md](ARCHITECTURE_ALTERNATIVES.md) | A/B/C comparison |
| [OWNER_DECISIONS.md](OWNER_DECISIONS.md) | Reconciled register |
| [IMPLEMENTATION_SLICES.md](IMPLEMENTATION_SLICES.md) | Dependency graph |
| [FIRST_INTEGRITY_PR.md](FIRST_INTEGRITY_PR.md) | First bounded integrity PR plan |
| [ISSUE_388_COORDINATION.md](ISSUE_388_COORDINATION.md) | Later attention and header work |
| [ACCEPTANCE_CRITERIA.md](ACCEPTANCE_CRITERIA.md) | Later implementation gates |
| [ADVERSARIAL_TEST_PLAN.md](ADVERSARIAL_TEST_PLAN.md) | Attack and regression cases |
| [DEFECTS.md](DEFECTS.md) | Confirmed existing defects |
| [UNRESOLVED_RISKS.md](UNRESOLVED_RISKS.md) | Remaining blockers |

## Recommendation in one paragraph

Adopt Alternative C. Staff see Estimates, Work in Progress, Completed, and Closed. Draft stays internal. Advisors use a full-width Estimates workspace. Production uses four default columns: Waiting Parts, Ready for Work, In Progress, Completed. One repair order may appear in both workspaces. Customer release is intentional presentation of eligible concern scope. An existing customer URL is not presentation. I-A persists the complete customer-visible commercial revision so living links cannot leak newly added or modified unpresented work and authorization cannot approve later live totals. Authorization is not In Progress. Unanswered recommendations may remain follow-up after Completed or Closed. Complimentary assessment is not automatically Lost. Integrity remediation starts with customer confidentiality and can land on the current lifecycle.

## Established vs recommended

Owner-established: four primary states; Draft not user-facing; unfinished estimates private; additional recommendations do not rewind WIP; no Publish; dedicated Estimates workspace; four production columns; dual projections; authorization is not production start; desktop board is one horizontal row; #388 follows later.

Recommended defaults pending owner acceptance, remaining genuine questions, and the unsigned register are in [OWNER_DECISIONS.md](OWNER_DECISIONS.md). Independent review is not a signed owner decision register.

## Authorization of this packet

No production implementation, merge, deployment, live migration, customer-record modification, SaaS Core pin advancement, Canned Jobs Phase 1b change, Slice I-A application work, or Issue #388 implementation is part of this work. The next authorized engineering task is a separate, bounded Slice I-A implementation PR after owner acceptance and independent review.
