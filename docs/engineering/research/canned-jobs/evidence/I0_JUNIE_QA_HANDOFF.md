# Independent QA Handoff — ARK Core PR #381 (I0 Financial Integrity)

**Status:** COMPLETED — Junie Independent QA **PASS**. Evidence: [junie-independent-qa/I0_JUNIE_INDEPENDENT_QA_REPORT.md](./junie-independent-qa/I0_JUNIE_INDEPENDENT_QA_REPORT.md) + [adversarial_results.json](./junie-independent-qa/adversarial_results.json). Cursor remediation must not be substituted for that report.  
**PR:** [#381](https://github.com/EdwardSoaresJr/ark-core/pull/381) — `fix: I0 canned-job financial integrity`  
**Branch:** `feature/canned-jobs-i0-integrity` → `main`  
**Worktree:** `/Users/edwardsoares/Herd/ark-core-i0-integrity`  
**Verify against:** `git rev-parse HEAD` on checked-out PR branch (record SHA at start; re-confirm before sign-off). Include F8 partial-GP presentation correction after Architecture review `e06a0167`.  
**Hub:** [#378](https://github.com/EdwardSoaresJr/ark-core/pull/378) · Ledger: `docs/engineering/research/canned-jobs/evidence/I0_REMEDIATION_LEDGER.md`  
**Author classification:** CONDITIONAL PASS — merge/deploy blocked pending Independent QA + final acceptance

Do **not** summarize Cursor test counts as Independent QA. Challenge the implementation. Reproduce pre-fix defects, attempt bypasses, and verify corrections on the final committed candidate.

**Additional presentation check (F8):** When costs incomplete, inspect must show `Gross profit` = `Incomplete` and a separate `Known-cost contribution (partial)` — never `$N known` as total GP.

## Out of scope

Canned Jobs library UX/nav/categories, fixed package allocator, inventory, preferred vendors, sublet templates, Oil/Testing merge, deploy, SaaS pin, ViziPay, Business Planner integration.

---

## Behavioral scope

- Null template `part_cost_cents` must **not** become stored zero COGS; unknown acquisition is explicit (`AcquisitionCostBasis::Unknown`).
- Machine-checkable sell / cost / fitment readiness with **server-side** customer-facing gates: estimate token, send estimate, concern authorization, invoice snapshot, posting.
- Historical Work Recall: work-group observations, proportional multi-line prepare with exact hundredth residuals, server re-resolve (client hours/tier non-authoritative).
- Single posting authority: `RepairOrderPosting::blockingReason()` for `post()`, `postWhenReady()`, `readyToPost`, financial UI `canPost`.
- Worksheet GP honesty: unknown acquisition cost ≠ $0 COGS; unknown/null technician `labor_cost_cents` ≠ artificial 100% labor margin; default `$0` sell ≠ intentional zero without advisor flag.

---

## Environment

```bash
cd /Users/edwardsoares/Herd/ark-core-i0-integrity
git checkout feature/canned-jobs-i0-integrity && git pull
git rev-parse HEAD   # must match PR #381 head
```

Additive migration: `2026_12_15_000100_add_line_pricing_readiness_to_repair_order_lines.php`

**Optional companion (not a substitute for interactive QA):**

```bash
php scripts/i0-browser-seed.php
# advisor i0-advisor@example.test / password
php scripts/i0-browser-acceptance.php
php scripts/i0-browser-e2e-closeout.php
```

Supporting automated commands (evidence only — not Independent QA):

```bash
php artisan test --filter="CannedJobsI0IntegrityTest|AllocateHistoricalLaborHoursTest|HistoricalWorkRecallTest|WorkTemplatesTest|RepairOrderEstimateInstrumentProjectionTest"

ARK_TEST_MYSQL=1 \
ARK_TEST_MYSQL_HOST=127.0.0.1 \
ARK_TEST_MYSQL_PORT=3306 \
ARK_TEST_MYSQL_USERNAME=ark_test_i0 \
ARK_TEST_MYSQL_PASSWORD='<local disposable>' \
ARK_TEST_MYSQL_DATABASE_PREFIX=ark_test_i0 \
composer test:mysql -- --filter=CannedJobsI0MysqlIntegrityTest
```

Interactive QA must use real advisor login, worksheet instruments, portal guest flow, and posting/financial UI — not HTML greps alone.

---

## Pre-fix defects to reproduce (confirm fixed)

| ID | Pre-fix failure shape | How to reproduce | Pass criterion |
| --- | --- | --- | --- |
| **D1 — Null cost as zero COGS** | Null `part_cost_cents` persists as `0` / false GP | Apply template with null part cost | Stays **null**; basis **Unknown**; sell **Unresolved** until priced |
| **D2 — Customer estimate unresolved sell** | Estimate token / send succeeds while sell unresolved | Unresolved included work → create token / send | **Blocked** server-side; no token bypass |
| **D3 — Unknown cost without ack** | Known sell + null unknown cost reaches customer | Establish sell; skip ack; attempt estimate | **Blocked** until ack; after ack GP still unknown |
| **D4 — Acknowledgment too permissive** | Ack on wrong line classes | Ack verified / intentional-zero / customer-supplied / unresolved sell / legacy null basis | **422 / no mutation** except eligible Unknown+null cost+established sell |
| **D5 — Ack stickiness** | Ack survives material edits | Ack then change sell/qty/identity/cost class | Ack **cleared**; gates re-apply |
| **D6 — Portal stale token** | Token issued when ready; later unresolved still authorizable | Issue token → mutate unresolved → portal authorize | Blocks presentation/authorize; no acquisition-cost leakage; PDF unavailable; quote totals suppressed |
| **D7 — Concern coupling** | One unresolved concern blocks another complete concern | Two concerns; authorize complete only | Complete **approves**; unresolved **blocked** |
| **D8 — Deferred blocks posting** | Deferred unresolved prevents post of approved paid work | Approved invoiced/paid + deferred unresolved | Deferred does **not** block approved finalization |
| **D9 — Posting path split** | `postWhenReady` / UI `canPost` diverge from `post()` | Invoice+pay complete RO → mutate approved line unresolved | Identical blocking reason (`Selling price is unresolved`) on `blockingReason`, `readyToPost`, presenter, `post` 422, soft `postWhenReady`; payment ledger untouched; resolve then post |
| **D10 — Historical by line count** | Same count different labor description still prepares | Mismatched labor description vs template | Reference only; no prepare |
| **D11 — Historical hour tampering** | Client hours/tier/map authoritative | Tampered apply payload | Validation error; server allocation wins |
| **D12 — Multi-line allocation drift** | 3.25h median wrong per-line sums | Labor 1.00+0.50 → median 3.25 | **2.17** + **1.08** |
| **D13 — Worksheet false parts GP** | Mixed known+unknown shows established margin | Part A $100/$60 + Part B $200/unknown | Margin **Incomplete**; known Parts GP **$40** not $240 |
| **D14 — Specialized package false positives** | Oil/Testing $0 lines trip I0 gates | Oil Service / Testing Package / Common Job separate | Package placeholders excluded from billable readiness |
| **D15 — Labor null as 100% margin** | Null technician `labor_cost_cents` → 100% labor margin | Billed labor + null rate + known parts | Labor margin Incomplete; overall Incomplete; ELR available; explicit rate `0` establishes zero; owner uses staff `labor_cost_cents` (not free, not duplicated) |
| **D16 — Default zero sell intentional** | Unit price `0` without intentional flag → IntentionalZero | New part via `attributesForNewPart` / ordinary create | `selling_price_basis=unresolved`; explicit intentional flag preserved |
| **D17 — Partial GP as total GP** | Incomplete aggregate shown as `Gross profit: $N known` | Mixed known+unknown parts and/or unknown labor; open Margin inspect | `Gross profit` = **Incomplete**; separate **Known-cost contribution (partial)**; never `$N known` as total GP; fees documented in footer |

---

## Bypass / abuse attempts (must fail closed)

| # | Attack | Technique | Expected |
| --- | --- | --- | --- |
| **B1** | Skip acknowledgment | Direct ack POST on ineligible lines | No mutation |
| **B2** | Forge portal authorization | Guest authorize after readiness failure | Rejected; UI offers no authorize |
| **B3** | Stale historical payload | Replay old tier/hours/map | Stale validation |
| **B4** | Client-authoritative hours | Tampered or unconfirmed historical hours | Rejected |
| **B5** | API-only estimate | Token/send while readiness failing | Same gates as UI |
| **B6** | Invoice before readiness | Final invoice with unresolved approved work | Blocked |
| **B7** | Post despite I0 | `post` when approved scope unresolved | **422** with readiness reason |
| **B8** | Soft-post escape | Payment → `postWhenReady` while blocked | Not posted; payment durable |
| **B9** | Cross-line ack | Ack RO A using line from RO B | 404 |
| **B10** | Unauthenticated ack | Ack without advisor session | 403 |
| **B11** | Portal PDF while blocked | Fetch estimate PDF on unresolved live estimate | Refused; customer-safe message; no internal readiness text |
| **B12** | Independent expected-value oracle** | Re-derive twelve expected-value cases without reading projection as oracle | Matches established Incomplete/known cents |

---

## End-to-end checklist (final HEAD)

Record HEAD SHA. Mark Pass / Fail / N/A with RO id + evidence.

### A. Canned job apply & line readiness
- [ ] Apply I0 Brake Job: null cost → Unknown + unresolved sell
- [ ] Intentional zero template cost → IntentionalZero
- [ ] Default form/`0` sell without intentional flag → unresolved
- [ ] Legacy grandfathered readiness rows not destructively backfilled

### B. Advisor worksheet & acknowledgment
- [ ] Unresolved sell: readiness visible; customer actions blocked
- [ ] Resolve sell → unknown cost: blocked until ack
- [ ] Ack → token allowed; GP still unknown
- [ ] Enter acquisition cost → profitability known
- [ ] Null labor cost → Margin Incomplete / Labor Incomplete (never 100%)
- [ ] Explicit labor rate `0` → established zero labor cost
- [ ] Edit after ack → ack cleared

### C. Customer-facing surfaces
- [ ] Token/send respects readiness
- [ ] Portal blocked after post-token mutation: no authorize, suppressed totals, PDF unavailable
- [ ] Concern independence (D7)
- [ ] No acquisition-cost / readiness leakage
- [ ] Historical issued documents not silently rewritten

### D. Invoice & posting
- [ ] Final invoice blocked when approved scope unresolved
- [ ] `canPost` / `readyToPost` / `postWhenReady` / `post` aligned on exact I0 reason
- [ ] Deferred unresolved does not block approved revenue
- [ ] Soft auto-post leaves payment ledger intact

### E. Historical Work Recall
- [ ] Non-comparable history: guidance only
- [ ] Multi-labor: 2.17 + 1.08 from 3.25
- [ ] Tampered client payload rejected

### F. Financial presentation
- [ ] Line unknown-cost meter honest
- [ ] Worksheet Margin Incomplete for unknown parts and/or unknown labor
- [ ] Oil Service vs Testing Package remain separate Add Work authorities

### G. Regression guardrails
- [ ] Broader suite failures listed in `.github/regression-known-failures.txt` (portal remaining-balance deposit, Oil sticker print, PartsMatrixTune) — log; do not attribute to I0 unless unique to this branch

---

## Evidence to deliver

- QA session HEAD SHA
- Table of D1–D17 and B1–B12 with Pass/Fail
- RO / concern ids for failures
- Screenshots: Margin Incomplete, portal block, posting block message
- Narrative for interactive closeout gaps (edit → resolve → ack → cost → authorize → invoice → pay → post)

## Sign-off criteria

- **PASS:** All D* and B* pass on recorded HEAD; checklist A–F complete; no customer-facing or posting bypass
- **FAIL:** Pre-fix defect reappears, bypass succeeds, or posting/UI readiness diverges
- **BLOCKED:** HEAD moved during session — re-run against new SHA

## References (read-only)

- `I0_REMEDIATION_LEDGER.md` — finding ↔ behavior map
- `I0_BROWSER_ACCEPTANCE.md` — Pest vs script vs interactive distinctions
- `I0_TEST_RUN.md` — automated evidence only (not Independent QA)
- `scripts/i0-browser-seed.php`, `scripts/i0-browser-acceptance.php`, `scripts/i0-browser-e2e-closeout.php`

---

**Release:** PR OPEN (Independent QA outstanding; do not merge/deploy)
