# I0 Financial Integrity — Remediation Ledger (PR #381)

**Starting HEAD (reviewed):** `a4dcf20edc63724c78bb4755254e57f267f1fb49`  
**Branch:** `feature/canned-jobs-i0-integrity`  
**Worktree:** `/Users/edwardsoares/Herd/ark-core-i0-integrity`  
**Canonical main at branch point:** `23229430e53741b40bc9bcbf951b093071aa5ec9`  
**Scope:** ChatGPT Architecture Review remediation on PR #381 (I0 only). No library UX, inventory, Oil/Testing merge, SaaS pin, merge, or deploy.

Prior discovery evidence (PR #378) is preserved separately and is not restated as original findings here.

---

## Findings

### F1 — Posting path completeness
| Field | Detail |
| --- | --- |
| Severity | High |
| Original behavior | `post()` gated I0 readiness via `blockingReason()`; `postWhenReady()` / UI `canPost` could diverge from that authority. |
| Reproduction | Paid + invoiced RO with unresolved approved part; call `postWhenReady()` and FinancialPresenter `canPost`. |
| Root cause | Dual readiness pathways (`readyToPost` / presenter heuristic vs posting service). |
| Corrected behavior | `RepairOrderPosting::blockingReason()` is the single financial readiness authority. `post()`, `postWhenReady()`, `RepairOrder::readyToPost()`, and FinancialPresenter `canPost` all use it. Deferred/declined unresolved work is excluded via finalization scope. Payment recording is unchanged when posting is soft-blocked. |
| Changed files | `RepairOrderPosting.php`, `RepairOrder.php`, `RepairOrderFinancialPresenter.php` |
| Regression tests | `postWhenReady shares I0 finalization guard with post`; `deferred unresolved work does not block finalization of approved work` |
| Verification | Pass (Pest) |
| Remaining limitations | None known for posting entry points reviewed |

### F2 — Unknown acquisition cost acknowledgment semantics
| Field | Detail |
| --- | --- |
| Severity | High |
| Original behavior | Controller stamped acknowledgment after part-type + RO ownership checks; null basis could be treated loosely. |
| Reproduction | Acknowledge verified / intentional-zero / customer-supplied / legacy-null / unresolved-sell lines. |
| Root cause | Insufficient eligibility policy. |
| Corrected behavior | Requires open editable RO, ownership, authenticated actor, explicitly `unknown` shop-supplied acquisition basis, null `part_cost_cents`, and established (or intentional-zero) sell. Rejects without mutation otherwise. Ack cleared on material sell/qty/part identity/description or cost classification change (`SyncLinePricingReadiness`). Ack does not establish cost or GP. |
| Changed files | `AcknowledgeUnknownPartCostController.php`, `SyncLinePricingReadiness.php`, part edit UI partials |
| Regression tests | `acknowledgment rejects verified intentional-zero customer-supplied and unresolved sell`; known-sell unknown-cost gate tests |
| Verification | Pass (Pest) |
| Remaining limitations | Legacy unclassified (null basis) lines must be classified to Unknown before ack — intentional, not auto-mutated |

### F3 — Historical comparability + allocation
| Field | Detail |
| --- | --- |
| Severity | High |
| Original behavior | Single-labor historical groups comparable by line count alone; floating allocation edge cases. |
| Reproduction | Template labor A vs historical labor B (different description) with same vehicle → previously prepared; 1.00+0.50 → 3.25 median. |
| Root cause | Weak `structureIsComparable`; float remainder risk. |
| Corrected behavior | Equal count never sufficient; order-sensitive normalized labor description signatures required. Non-comparable history is reference-only (no prepare). Allocation uses integer hundredths with deterministic remainder (2.17 / 1.08). Apply rejects tampered client hours; prepared hours use `labor_hours_overridden`. |
| Changed files | `ResolveHistoricalWorkRecall.php`, `AllocateHistoricalLaborHours.php`, `ApplyWorkTemplateController.php` |
| Regression tests | `AllocateHistoricalLaborHoursTest`; `single-labor historical groups require matching description before prepare`; historical prepare + tamper tests |
| Verification | Pass (Pest); browser matrix applied 2.17/1.08 |
| Remaining limitations | Description signature is conservative when operation IDs are absent; may under-prepare rather than invent certainty |

### F4 — Customer-facing token / document integrity
| Field | Detail |
| --- | --- |
| Severity | High |
| Original behavior | Token creation guarded; existing tokens could still present newly unresolved work. |
| Reproduction | Issue token → mutate line to unresolved sell → reopen portal → authorize. |
| Root cause | Live portal path lacked continuous readiness re-check. |
| Corrected behavior | Portal page re-asserts customer-estimate readiness for non-staff token views; blocks authorize UI with customer-safe copy (no acquisition-cost details). Authorize controller also asserts. Concern-level: unresolved blocked, unrelated complete concern can approve. Deferred unresolved does not block approved finalization. |
| Changed files | `PortalEstimatePage.php`, `PortalEstimateAuthorizeController.php`, `estimate.blade.php`, `BillableWorkReadiness.php` |
| Regression tests | `existing customer estimate token cannot authorize after work becomes unresolved`; authorization independence + estimate token tests |
| Verification | Pass (Pest) |
| Remaining limitations | Live worksheet architecture: unresolved work blocks the estimate document rather than silently omitting lines. Historical invoice snapshots unchanged. Pre-existing known failure: portal remaining-balance deposit UI test (listed in `.github/regression-known-failures.txt`; fails on clean `a4dcf20e` as well — not introduced by I0) |

### F5 — Gross profit / COGS honesty
| Field | Detail |
| --- | --- |
| Severity | High |
| Original behavior | Line meter/inspect improved; worksheet aggregate margin still treated null cost as $0 COGS (e.g. $300 sell / $60 known → $240 “GP”). |
| Reproduction | Part A $100/$60 known + Part B $200 unknown → instrument Margin showed established percent. |
| Root cause | `RepairOrderEstimateInstrumentProjection::partsMetrics` summed null cost as 0. |
| Corrected behavior | Unknown-cost parts excluded from established GP; margin value `Incomplete` + badge `Incomplete cost`; inspect shows known subtotals and unknown-cost sell with explicit incomplete footer. Line-level unknown meter retained. Posted operational reports already used `INCOMPLETE_DATA` for unmatched cost. |
| Changed files | `RepairOrderEstimateInstrumentProjection.php`, `RepairOrderLineItemPresentation.php` |
| Regression tests | `aggregate parts gross profit is not established when an unknown-cost part is present` |
| Verification | Pass (Pest); interactive browser observed Margin Incomplete on RO #7 |
| Remaining limitations | Legacy posted zeros are not retroactively reclassified |

### F6 — Evidence / browser honesty
| Field | Detail |
| --- | --- |
| Severity | Medium |
| Original behavior | Prior acceptance relied on HTML greps; screenshots unreliable/black. |
| Corrected behavior | Distinguishes automated Pest, scripted companion matrix, and interactive browser. New screenshot: `browser/05-ro7-incomplete-margin.png` showing Margin Incomplete on live worksheet. |
| Verification | Partial interactive pass (login → RO worksheet → Incomplete margin visible; history modal interrupted full click-through of edit/ack/invoice). Full financial closeout path covered by Pest. |
| Remaining limitations | Full 15-step interactive closeout not completed in-browser this pass; Junie Independent QA outstanding |

---

## Test commands and results

### Baseline (required)

```bash
php artisan test --filter="CannedJobsI0IntegrityTest|AllocateHistoricalLaborHoursTest|HistoricalWorkRecallTest|WorkTemplatesTest|RepairOrderEstimateInstrumentProjectionTest"
```

| Metric | Value |
| --- | --- |
| Result | passed |
| Tests | 56 |
| Assertions | 186 |
| Duration | ~52.1 s |
| DB | sqlite `:memory:` (phpunit.xml force) |
| Against WIP before commit | yes |

### Broader related filter

```bash
php artisan test --filter="RepairOrderPosting|GenerateInvoice|PortalEstimateAuthorization|AcknowledgeUnknown|HistoricalWorkRecall|WorkTemplate|OilService|TestingPackage|PartsMatrix|BillableWork"
```

| Metric | Value |
| --- | --- |
| Result | 86 passed / 3 failed / 89 total |
| Duration | ~93 s |
| Failures | All listed in `.github/regression-known-failures.txt` (Oil sticker print Process exception; PartsMatrixTune; portal remaining-balance deposit). Verified deposit failure on clean HEAD `a4dcf20e` without remediation. |

### MySQL

Project `phpunit.xml` forces sqlite. I0 paths use portable Eloquent (no dialect-specific SQL). Dedicated MySQL Pest re-run not executed under the forced sqlite harness; additive I0 migration remains non-destructive. Limitation recorded — not claimed as MySQL-proven suite green.

---

## Migration / rollback

- Additive I0 columns/casts only; no destructive transforms.
- Legacy null readiness grandfathered as established/complete for gates.
- Intentional historical zeros not auto-reclassified.
- Rollback: reverse additive migration; application code must ship with schema.
- **No production migrations performed.**

---

## Release recommendation

**CONDITIONAL PASS** — ChatGPT-requested remediations implemented and Pest-verified; interactive browser partial; **Junie Independent QA outstanding**. Do not merge/deploy/SaaS-pin until Architecture re-review + Junie QA.

**Awaiting ChatGPT Architecture Review and Junie Independent QA**
