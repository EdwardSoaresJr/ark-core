# Canned Jobs — Next Phase Proposal (Architecture Review)

**Prerequisite:** I0 CLOSED on main (`9001a417`).  
**Recommended next phase:** **Phase 1 Product — Canned Jobs Library UX**  
**Status:** Proposal only — **do not implement** until Architecture Review + owner authorization.  
**Discovery hub:** PR [#378](https://github.com/EdwardSoaresJr/ark-core/pull/378) (`IMPLEMENTATION_SEQUENCING.md`, `ADVISOR_WORKFLOWS.md`, `OWNER_ACCEPTED_DECISIONS.md`).

---

## Why this phase next

Owner sequencing (accepted): **I0 integrity before library UX**. I0 is merged. The next dependency-complete slice is Phase 1 product:

- Rename Common Job → **Canned Jobs**
- First-class operational library (not Settings-only)
- Categories + search
- Save-as from Repair Action (PII strip)
- Apply review UX for incomplete jobs (server gates already exist)
- Contextual price preview via existing calculators

Phase 2 (fixed/mixed packages, allocator, sublet, preferred vendors) remains blocked on open D8/D17/D18/D22 and must not start here.

---

## Scope (in)

| Item | Owner decision |
| --- | --- |
| UI terminology **Canned Jobs** | D1 accepted |
| First-class library + nav | D2 accepted |
| Lightweight `category_key` | D6 — confirm in Phase 1 |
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

## Dependencies

### Soft / documentation

1. Merge or rebase discovery hub [#378](https://github.com/EdwardSoaresJr/ark-core/pull/378) so sequencing/ADRs sit on main beside I0 evidence.
2. Confirm Phase 1 open rows: **D3** (create/save-as permission), **D4** (pricing-policy permission), **D6** (category list), **D21** (reuse vs new ArkCapability).

### Hard / technical (already on main)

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

---

## Reusable components audit (reuse, do not rewrite)

| Component | Path | Phase 1 use |
| --- | --- | --- |
| WorkTemplate model + lines | `app/Ark/Operations/WorkTemplates/` | Sole definition store (ADR extend-template) |
| Settings editor | `resources/views/operations/settings/partials/work-template-settings.blade.php` | Keep for advanced/admin; library becomes primary |
| RO apply modal | `workspace-modal/host.blade.php` (“Common Job”) | Rename; add review strip for incomplete |
| Search API | `WorkTemplateSearchController` | Power library + picker |
| Apply action | `ApplyWorkTemplateAction` | Unchanged contract; UI only |
| Historical recall | `ResolveHistoricalWorkRecall`, `AllocateHistoricalLaborHours` | Surface in review apply; no new client-authoritative hours |
| Line readiness sync | `SyncLinePricingReadiness` | Save-as + editor must set bases correctly |
| Billable readiness | `BillableWorkReadiness` | Drive “needs review” badges / block quick-apply |
| Estimate instruments | `RepairOrderEstimateInstrumentProjection` | Preview incomplete margin |
| Acknowledge unknown cost | `AcknowledgeUnknownPartCostController` | Worksheet path remains; library must not invent new cost semantics |
| Capabilities | Existing `RepairOrdersManage` / settings capabilities | Prefer reuse (D21) |

**Do not invent:** parallel template tables, a second apply pipeline, client-side historical hour authority, package allocator, inventory side effects, or new commercial provider SDKs.

---

## Acceptance criteria (proposed)

### Library

1. First-class **Canned Jobs** nav entry; Settings no longer the only editor.
2. Search by title/description; filter by category and active/archived.
3. Create / edit / duplicate / retire-restore preserve apply-and-detach semantics.
4. Editor never stores unknown acquisition cost as verified `$0` (I0 regression).
5. Explicit zero sell requires intentional flag (I0 regression).

### Apply from RO

6. Picker label **Add Canned Job** (not Common Job).
7. **Quick apply** only when included lines pass readiness for customer-facing completeness (or shop-defined “complete enough” matching server `BillableWorkReadiness` for estimate scope).
8. **Review apply** when any unresolved sell, unknown cost without ack eligibility path, or historical prepare available — advisor sees incomplete pricing honestly.
9. Historical prepare still yields exact hundredths (e.g. 2.17+1.08); tampered client hours rejected.

### Save-as

10. Save from Repair Action strips customer PII, VIN/plate, approvals, payments, portal tokens.
11. Part costs default to unknown unless advisor opts into “last known estimate.”
12. Resulting template applies through the same `ApplyWorkTemplateAction` path.

### Specialized services

13. Engine Oil Service and Testing Package remain separate Add Work authorities.

### Regression

14. Full I0 Pest filter green; MySQL disposable helper green when `ARK_TEST_MYSQL=1`; focused CI does not fail disposable MySQL tests without opt-in.
15. No SaaS pin / deploy in the Phase 1 implementation PR unless separately authorized.

---

## Architectural risks

| Risk | Mitigation |
| --- | --- |
| Library teaches broken pricing again | Gate every create/edit/save-as path on `SyncLinePricingReadiness`; I0 regression suite required in PR |
| Quick-apply bypasses review | Server remains source of truth; UI convenience only |
| Duplicate template systems | Extend WorkTemplate only (draft ADR CJ-001) |
| Permission sprawl | Confirm D3/D4/D21 before new capabilities |
| Category taxonomy thrash | Lightweight keys Phase 1; no OEM catalog coupling |
| Historical UX regression | Reuse server re-resolve; no client-authoritative hours |
| Scope creep into Phase 2 packages | Explicit out-of-scope; stop if allocator requested |
| Product boundary | No proprietary parts/labor/SMS/payment SDKs in Core library |

---

## Suggested delivery slices (still Phase 1)

1. **1a — Naming + nav + library shell** (browse/search/retire) over existing templates  
2. **1b — Editor parity** with Settings line editor + I0 readiness honesty  
3. **1c — RO apply rename + review strip** wired to readiness  
4. **1d — Save-as from RO** with PII strip  

Each slice: Implement and PR; no deploy/pin unless authorized.

---

## Open owner decisions before kickoff

- D3 — create/save-as capability mapping  
- D4 — who may set/update price policy from RO  
- D6 — initial category list  
- D21 — confirm no new ArkCapability  

### Permission-model tension (resolve in Architecture Review)

| Source | Lean |
| --- | --- |
| Hub [`PERMISSIONS_MATRIX.md`](https://github.com/EdwardSoaresJr/ark-core/blob/docs/canned-jobs-discovery-examples/docs/engineering/research/canned-jobs/PERMISSIONS_MATRIX.md) (PR #378) | Catalog create/edit often mapped toward `RepairOrdersManage` |
| ChatGPT architecture comments on #378 | Prefer **`SettingsManage`** (or explicit pricing capability) for **shop-wide catalog mutations**; avoid silently widening Settings CRUD via RO roles |

**Phase 1 must pick one rule** before library create/edit/retire/save-as/update-existing ships. Do not invent a parallel capability unless D21 says otherwise.

### Preview contract (resolve in Architecture Review)

When previewing from an open RO, use that RO’s frozen commercial/tax profile via existing `RepairOrderLinePricing` / calculator paths — not “latest shop settings only.” Library-without-RO preview remains indicative. Apply must revalidate; stale historical prepare forces review.

---

## Recommendation

Authorize **Phase 1 Product (Canned Jobs Library UX)** as the next implementation program after Architecture Review. Keep Phase 2 package/vendor/sublet work closed. Do not deploy I0 or Phase 1 to production or advance SaaS Core pins in this proposal.

**Release: PR OPEN (docs proposal).** Implementation not started.
