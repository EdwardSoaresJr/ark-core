# Canned Jobs — Next Phase Proposal (Architecture Review)

**Prerequisite:** I0 CLOSED on main (`9001a417`).  
**Recommended next phase:** **Phase 1 Product — Canned Jobs Library UX**  
**Status:** CONDITIONAL PASS on `1803acba`. Guardrail docs must be re-reviewed. **Do not implement** until that review accepts them.

Authoritative packet:

- [PHASE_1_REPOSITORY_AUDIT.md](PHASE_1_REPOSITORY_AUDIT.md)
- [PERMISSIONS_MATRIX.md](PERMISSIONS_MATRIX.md)
- [PHASE_1_STAFF_DELEGATION.md](PHASE_1_STAFF_DELEGATION.md)
- [PHASE_1_MIGRATION.md](PHASE_1_MIGRATION.md)
- [PHASE_1_FINANCIAL_PREVIEW.md](PHASE_1_FINANCIAL_PREVIEW.md)
- [PHASE_1_ASSIST_ROUTE.md](PHASE_1_ASSIST_ROUTE.md)
- [PHASE_1_WORKFLOWS.md](PHASE_1_WORKFLOWS.md)
- [PHASE_1_IMPLEMENTATION_SLICES.md](PHASE_1_IMPLEMENTATION_SLICES.md)
- [PHASE_1A_ACCEPTANCE.md](PHASE_1A_ACCEPTANCE.md)
- [PHASE_1A_LINE_IDENTITY.md](PHASE_1A_LINE_IDENTITY.md)

Discovery hub origin: PR [#378](https://github.com/EdwardSoaresJr/ark-core/pull/378). I0 closure + this packet: PR [#383](https://github.com/EdwardSoaresJr/ark-core/pull/383).

---

## Why this phase next

Owner sequencing (accepted): **I0 integrity before library UX**. I0 is merged. The next dependency-complete slice is Phase 1 product:

- Rename Common Job → **Canned Jobs**
- First-class operational library (not Settings-only)
- Categories + search
- Delegated catalog capabilities (D3/D4/D21)
- Save-as from Repair Action (PII strip)
- Apply review UX for incomplete jobs (server gates already exist)
- Contextual price preview via existing calculators

Phase 2 (fixed/mixed packages, allocator, sublet, preferred vendors) remains blocked on open D8/D17/D18/D22.

---

## Scope (in)

| Item | Owner decision |
| --- | --- |
| UI terminology **Canned Jobs** | D1 accepted |
| First-class library + nav | D2 accepted |
| Delegated create / manage / catalog pricing | D3 / D4 / D21 mapping approved; 1a guardrails pending re-review |
| Organizational categories; owner initial list | D6 accepted |
| Save-as from RO (strip PII) | D5 accepted |
| Dynamic + legacy line prices only | D7 accepted |
| Apply review when unresolved sell/cost/fitment | Builds on I0 gates |
| Preview using existing pricing authorities | Required |
| Keep Oil Service / Testing Package separate | D16 accepted |

## Scope (out)

| Item | Reason |
| --- | --- |
| Fixed/mixed package allocator | D8/D22 Phase 2 — not authorized |
| Sublet on templates | D17 Phase 2 |
| Preferred vendor automation | D18 Phase 2 |
| Inventory relationships | Deferred |
| Oil/Testing merge into Canned Jobs | Forbidden |
| Business Planner integration | Separate audit |
| Production deploy / SaaS Core pin | Separate authorization |
| Proprietary catalogs / SMS / payments | Product boundary |

---

## Hard dependencies already on main

| Dependency | Role |
| --- | --- |
| I0 readiness columns + `BillableWorkReadiness` | Incomplete-job review + customer gates |
| `SyncLinePricingReadiness` | Intentional vs unresolved zero; ack clearing |
| `ApplyWorkTemplateAction` / Controller | Apply-and-detach; historical prepare |
| `AllocateHistoricalLaborHours` + `ResolveHistoricalWorkRecall` | Prepare UX must not regress I0b |
| `RepairOrderEstimateInstrumentProjection` | Preview honesty (Incomplete GP) |
| `WorkTemplate` / `WorkTemplateLine` / Settings CRUD | Extend — do not replace |
| `WorkTemplateSearchController` | Library search foundation |
| Workspace modal Common Job picker | Rename + review path |
| `ArkCapability` + Spatie + additive sync + deny table | Authorization foundation |

---

## Permission mapping (proposal, pending review)

Existing `settings.manage`, `repair_orders.manage`, and `pricing.override` cannot express D3/D4. Approved capabilities: `canned_jobs.create`, `canned_jobs.manage`, `canned_jobs.pricing`. See [PERMISSIONS_MATRIX.md](PERMISSIONS_MATRIX.md).

Earlier discovery leans that mapped catalog write to `RepairOrdersManage`, and review comments that preferred `SettingsManage`, are superseded as **direction**. The CONDITIONAL PASS accepted the three-capability mapping subject to the 1a guardrails now in this packet. Implementation stays unauthorized until that guardrail revision is re-reviewed.

---

## Suggested delivery slices

1. **1a — Capability and authorization foundation**
2. **1b — Library navigation, categories, management**
3. **1c — Contextual preview and apply experience**
4. **1d — Save-as and final acceptance**

Details, migrations, risks, and independent QA: [PHASE_1_IMPLEMENTATION_SLICES.md](PHASE_1_IMPLEMENTATION_SLICES.md).

Each slice: Implement and PR when authorized. No deploy/pin.

---

## Recommendation

Review the capability mapping and slice plan. Keep Phase 2 package/vendor/sublet work closed. Do not deploy I0 or Phase 1 to production or advance SaaS Core pins in this proposal.

**Historical release note:** this proposal predates Phase 1a and Phase 1b merges. Current closure is [PHASE_1B_CLOSURE.md](PHASE_1B_CLOSURE.md).
