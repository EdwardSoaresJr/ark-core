# I0 Financial Integrity — Remediation Ledger (PR #381)

**Starting reviewed HEAD:** `49954440338770f6eb4138bd0ae1269898b43cd8`  
**Architecture review:** PASS (final)  
**Junie Independent QA:** PASS — [junie-independent-qa/](./junie-independent-qa/)  
**Accepted application SHA:** `49d21cddf47e468787d8fe537696caa5abae610d`  
**Last application source change:** `4c2a269fc9809b8b57d44b9d469a9187127bc654` (F8)  
**Final branch tip:** see PR #381 HEAD (docs-only after accepted application SHA; Junie evidence `361e0fce`, release prep `8d0f60e4`+)  
**Branch:** `feature/canned-jobs-i0-integrity`  
**Worktree:** `/Users/edwardsoares/Herd/ark-core-i0-integrity`  
**Canonical main:** `23229430e53741b40bc9bcbf951b093071aa5ec9` (merge-base; no intervening main commits)  
**Scope:** I0 financial integrity only. No library UX, inventory, Oil/Testing merge, SaaS pin, merge, deploy, or Business Planner integration without owner authorization.

Prior discovery evidence (PR #378) is preserved separately and is not restated as original findings here.

---

## Findings

### F1 — Posting path completeness
| Field | Detail |
| --- | --- |
| Severity | High |
| Corrected behavior | `RepairOrderPosting::blockingReason()` is the single financial readiness authority for `post()`, `postWhenReady()`, `readyToPost()`, and FinancialPresenter `canPost`. |
| Regression tests | `postWhenReady shares I0 finalization guard with post`; `posting is blocked by I0 readiness with invoice paid and unresolved approved work` (asserts exact reason `Selling price is unresolved` after invoice+pay+mutate); deferred unresolved does not block approved finalization |
| Verification | Pass (Pest) |
| Remaining limitations | None known for posting entry points reviewed |

### F2 — Unknown acquisition cost acknowledgment semantics
| Field | Detail |
| --- | --- |
| Severity | High |
| Corrected behavior | Ack requires open editable RO, ownership, actor, explicitly `unknown` shop-supplied basis, null `part_cost_cents`, and established (or intentional-zero) sell. Cleared on material identity/sell/qty/cost classification change. |
| Verification | Pass (Pest) |
| Remaining limitations | Legacy unclassified (null basis) lines must be classified to Unknown before ack |

### F3 — Historical comparability + allocation
| Field | Detail |
| --- | --- |
| Severity | High |
| Corrected behavior | Order-sensitive normalized labor description signatures; integer hundredths allocation (2.17 / 1.08). |
| Verification | Pass (Pest); browser companion matrix |

### F4 — Customer-facing token / document integrity
| Field | Detail |
| --- | --- |
| Severity | High |
| Corrected behavior | Live portal re-asserts customer-estimate readiness; blocked banner suppresses quote totals and authorize controls; PDF gated (`estimatePdfAvailable=false`, PDF routes refuse unresolved live estimates); customer-safe copy only (no acquisition-cost / readiness internals). Historical issued documents are not rewritten by live estimate mutation. |
| Changed files | `PortalEstimatePage.php`, `PortalEstimatePdfController.php`, `estimate.blade.php`, authorize controller, `BillableWorkReadiness` |
| Regression tests | existing-token authorize block; `portal blocked view suppresses live quote totals and pdf availability` |
| Verification | Pass (Pest) |
| Remaining limitations | Live worksheet: unresolved included work blocks the live estimate document rather than silently omitting lines. Pre-existing portal remaining-balance deposit failure is listed in `.github/regression-known-failures.txt` and fails on clean `49954440` |

### F5 — Gross profit / COGS honesty (parts)
| Field | Detail |
| --- | --- |
| Severity | High |
| Corrected behavior | Unknown-cost parts excluded from established GP; margin `Incomplete`; known subset still shown. |
| Verification | Pass (Pest); expected-value suite |

### F5b — Direct labor cost / labor GP honesty (re-review)
| Field | Detail |
| --- | --- |
| Severity | High |
| Original behavior | Unavailable technician `labor_cost_cents` treated as zero → artificial 100% labor margin and inflated overall GP. |
| Root cause | `laborMetrics()` coalesced null rate to $0 COGS. |
| Corrected behavior | Distinguishes: known rate (incl. explicit 0), unknown/unconfigured (null or unassigned), no billed labor (N/A complete). Owner-performed uses the same Staff Settings `labor_cost_cents` authority when the owner is assigned — not assumed free, no duplicate compensation system. When labor cost unknown: labor GP/margin and profit/hour are Incomplete; overall Margin Incomplete; parts GP and ELR remain available when independently calculable. Profitability incompleteness does not gate authorize/invoice/pay/post. |
| Financial authorities reviewed | `RepairOrderEstimateInstrumentProjection`, Staff Settings `User.labor_cost_cents`, `OperationalReportTotals` (tracks `labor_sales_missing_cost_cents`; still COALESCE rate to 0 in some posted cost sums — documented discrepancy, not rewritten in I0), EstimateTotals / FinancialPresenter posting eligibility |
| Changed files | `RepairOrderEstimateInstrumentProjection.php` |
| Regression tests | `unknown direct labor cost does not establish 100 percent labor margin`; `explicit zero technician labor cost establishes zero direct labor cost`; independent expected-value suite |
| Verification | Pass (Pest) |
| Remaining limitations | Broader Business Planner / operational-report labor-cost COALESCE audit deferred |

### F7 — Intentional zero-dollar selling prices (re-review)
| Field | Detail |
| --- | --- |
| Severity | High |
| Original behavior | New part with unit price `0` could classify as intentional zero without an explicit advisor decision. |
| Corrected behavior | `attributesForNewPart` / sync paths: blank/null or zero without `intentionalZeroSell` → `selling_price_basis=unresolved`. Explicit flag or retained prior IntentionalZero preserves legitimate complimentary/warranty zeros. Fitment resets on material part identity change; acquisition-cost classification not silently rewritten on unrelated edits. |
| Changed files | `SyncLinePricingReadiness.php` |
| Regression tests | `new part explicit zero sell without intentional flag stays unresolved`; MySQL disposable helper asserts same |
| Verification | Pass (Pest + MySQL) |

### F6 — Evidence / browser honesty
| Field | Detail |
| --- | --- |
| Severity | Medium |
| Corrected behavior | Distinguishes Pest, scripted companion (`i0-browser-acceptance.php`, `i0-browser-e2e-closeout.php`), and interactive browser. E2E closeout on fictional RO #8: sell → fitment → ack → cost → authorize → invoice → pay → post (`browser/06-e2e-closeout.json`). Oil Service and Testing Package remain separate Add Work authorities. |
| Verification | Scripted E2E closeout pass; interactive login/worksheet observation; Junie Independent QA outstanding |
| Remaining limitations | Interactive screenshot capture intermittent (black frames); machine-checkable closeout JSON is authoritative for the 15-step financial path |

### F8 — Partial gross profit presentation (final architecture P2)
| Field | Detail |
| --- | --- |
| Severity | Medium (display semantics; non-bypass) |
| Original behavior | Incomplete aggregate rendered as `Gross profit: $N known`, inviting mistaking known-subset sum for established total RO GP. |
| Corrected behavior | When parts or labor costs incomplete: **Gross profit: Incomplete** plus separate **Known-cost contribution (partial)** for the known-subset sum (known parts GP + known labor GP + shop fees). Unknown-cost sales excluded from established GP. Missing cost distinguished from established zero. Footer documents fees and unknown-cost treatment. Known Parts GP, Labor GP (when available), ELR, Incomplete margin/profit-hour preserved. |
| Changed files | `RepairOrderEstimateInstrumentProjection.php` |
| Regression tests | Updated aggregate parts GP test; `incomplete margin inspect never presents partial known contribution as total gross profit` |
| Verification | Pass (Pest) |
| Remaining limitations | Broader profitability architecture unchanged |

---

## Independent expected-value coverage

Explicit cases (independently calculated expected cents/margins):

1. Known parts + unknown labor  
2. Unknown parts + known labor  
3. Both unknown  
4. Both known  
5. Explicit zero direct labor cost  
6. Owner-performed with configured staff rate  
7. Labor-only  
8. Parts-only  
9. Customer-supplied  
10. Discounted labor sell  
11. Zero-dollar warranty / complimentary  
12. Mixed known + unknown parts  

Test: `independent expected values cover known unknown labor parts customer-supplied warranty and discounts`

---

## Test commands and results

### Baseline (committed candidate)

```bash
php artisan test --filter="CannedJobsI0IntegrityTest|AllocateHistoricalLaborHoursTest|HistoricalWorkRecallTest|WorkTemplatesTest|RepairOrderEstimateInstrumentProjectionTest"
```

| Metric | Value |
| --- | --- |
| Result | passed |
| Tests | 63 |
| Assertions | 269 |
| Duration | ~56.7 s |
| DB | sqlite `:memory:` (phpunit.xml force) |
| Against | post–F8 correction candidate (before/at push) |

### Broader related filter

```bash
php artisan test --filter="RepairOrderPosting|GenerateInvoice|PortalEstimateAuthorization|AcknowledgeUnknown|HistoricalWorkRecall|WorkTemplate|OilService|TestingPackage|PartsMatrix|BillableWork"
```

| Metric | Value |
| --- | --- |
| Result | 86 passed / 3 failed / 89 total (prior remediation pass; same three failures) |
| Failures | Listed in `.github/regression-known-failures.txt`: portal remaining-balance deposit; Oil sticker print Process exception; PartsMatrixTune. Clean-base `49954440` vs candidate: identical failure set — not introduced by I0. |

### MySQL (disposable)

```bash
ARK_TEST_MYSQL=1 \
ARK_TEST_MYSQL_HOST=127.0.0.1 \
ARK_TEST_MYSQL_PORT=3306 \
ARK_TEST_MYSQL_USERNAME=ark_test_i0 \
ARK_TEST_MYSQL_PASSWORD='<local disposable>' \
ARK_TEST_MYSQL_DATABASE_PREFIX=ark_test_i0 \
composer test:mysql -- --filter=CannedJobsI0MysqlIntegrityTest
```

| Metric | Value |
| --- | --- |
| Result | passed |
| Tests | 1 |
| Assertions | 7 |
| Duration | ~9.2 s |
| Engine | MySQL 8.4.8 (Herd local) |
| Database | disposable `ark_test_i0_<nonce>` (created and dropped by runner) |

---

## Migration / rollback

- Additive I0 columns/casts only; no destructive transforms.
- Legacy null readiness grandfathered as established/complete for gates.
- Intentional historical zeros not auto-reclassified.
- Rollback: reverse additive migration; application code must ship with schema.
- **No production migrations performed.**

---

## Junie Independent QA

**Status: PASS** at accepted application SHA `49d21cdd`.

| Artifact | Link |
| --- | --- |
| Report | [junie-independent-qa/I0_JUNIE_INDEPENDENT_QA_REPORT.md](./junie-independent-qa/I0_JUNIE_INDEPENDENT_QA_REPORT.md) |
| Machine-readable ledger | [junie-independent-qa/adversarial_results.json](./junie-independent-qa/adversarial_results.json) |
| Release prep reconciliation | [junie-independent-qa/I0_RELEASE_PREPARATION.md](./junie-independent-qa/I0_RELEASE_PREPARATION.md) |
| Pre-QA handoff | [I0_JUNIE_QA_HANDOFF.md](./I0_JUNIE_QA_HANDOFF.md) |

D1–D17, B1–B12: all **PASS** in `adversarial_results.json`. A–G: all checked complete in Junie report.

**Focused-test reconciliation:** Cursor multi-suite filter = **63** tests. Junie narrative claimed **62** on `CannedJobsI0IntegrityTest.php` alone — that count/titles do not match the current 21 tests in that file; do not treat Junie’s Pest transcript as the count authority. Defect/bypass pass evidence is the adversarial ledger.

**App freeze:** no `app/` / `resources/` / `database/` changes after `49d21cdd` (branch tip adds docs-only Junie evidence).

---

## Release recommendation

**CLOSED — MERGED TO MAIN** as `9001a41711faacf01245cc8a540c5bf667ece4ef` (PR #381).

Accepted application SHA `49d21cdd`; CI MySQL skip `7ed3d4b4`. Final closure: [I0_CLOSURE.md](./I0_CLOSURE.md). Next phase proposal: [../NEXT_PHASE_PROPOSAL.md](../NEXT_PHASE_PROPOSAL.md).

Production deploy and SaaS Core pin were **not** advanced. Do not begin Phase 1 implementation until Architecture Review of the next-phase proposal + owner authorization.
