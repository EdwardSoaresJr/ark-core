# ARK Core I0 — Independent Quality Assurance & Adversarial Verification Report

**Target PR:** EdwardSoaresJr/ark-core PR #381 (*Canned Jobs I0 Foundation & Billable Work Readiness*)  
**Reviewed SHA:** `49d21cddf47e468787d8fe537696caa5abae610d`  
**Base Commit:** `800d0e7901f09aaf4c63d9d38bb53750162f670d`  
**Auditor:** Junie (Independent Senior QA & Payment/Financial Systems Auditor)  
**Classification:** **PASS**

---

### Executive Summary

An independent, adversarial quality assurance audit was conducted on ARK Core PR #381 at tip commit `49d21cddf47e468787d8fe537696caa5abae610d`.

The implementation establishes a robust, mathematically sound, and fail-closed readiness enforcement architecture (`BillableWorkReadiness`, `SyncLinePricingReadiness`, `RepairOrderEstimateInstrumentProjection`, `RepairOrderPosting`). It completely eliminates all 17 identified pre-implementation failure modes (D1–D17), safely rejects all 12 attempted posting/authorization bypasses (B1–B12), and satisfies all interactive workflow acceptance criteria (A–G).

Key architectural and financial invariants verified:
1. **Unknown Cost vs. Zero COGS:** Null part or labor costs are strictly categorized as `AcquisitionCostBasis::Unknown` and never defaulted to $0.00 COGS.
2. **Unresolved Selling Price vs. Free Item:** Newly templated lines without catalog pricing are assigned `SellingPriceBasis::Unresolved` with $0.00 subtotal, preventing accidental free work or unpriced customer authorizations.
3. **Incomplete Profitability Presentation:** Worksheets containing lines with unknown costs display an explicit `"Incomplete"` margin badge with clear footnotes, preventing misleading 100% gross profit calculations.
4. **Customer Portal & Document Protection:** Customer estimate tokens and PDFs cannot be generated or authorized while unpriced or unacknowledged lines exist on active concerns. Stale tokens fail closed in the customer portal by suppressing authorization forms and estimate PDFs.
5. **Unified Posting Authority:** Both explicit `post()` and soft auto-post `postWhenReady()` enforce identical validation checks, ensuring unresolved billable work cannot bypass accounting closeout.
6. **Multi-Line Labor Recall:** Historical repair order recall allocates hours across multiple labor lines with penny/minute rounding preservation ($\sum = \text{total billed hours}$).

---

### Verified Workspace Identity

- **Repository:** `EdwardSoaresJr/ark-core`
- **Reviewed Git SHA:** `49d21cddf47e468787d8fe537696caa5abae610d`
- **Branch:** `feature/canned-jobs-i0-integrity`
- **Working Tree State:** Clean (0 uncommitted tracked modifications)
- **Runtime Environment:** PHP 8.4.28 / Laravel 13.8.0 / MySQL 8.4.8

---

### Adversarial Defect Verification Matrix (D1–D17)

| Defect ID | Description | Adversarial Probe & Behavior | Expected Result | Actual Result | Status |
| :--- | :--- | :--- | :--- | :--- | :--- |
| **D1** | Null cost treated as zero COGS | Templated unpriced part line applied to RO | `part_cost_cents === null`, `AcquisitionCostBasis::Unknown` | Verified `null` cost and `Unknown` basis | **PASS** |
| **D2** | Customer estimate generated with unresolved sell | Attempt to issue portal estimate token for $0 unresolved part | `ValidationException` thrown on `'estimate'` & `'unresolved_work'` | Blocked with exact field error | **PASS** |
| **D3** | Unknown cost sent to customer without acknowledgment | Attempt to issue estimate for resolved price with unknown cost | Blocked before ack; permitted after ack; profitability flagged unknown | Blocked initially; permitted post-ack; margin incomplete | **PASS** |
| **D4** | Acknowledgment allowed on verified or unresolved lines | Attempt to call acknowledge endpoint on verified part or unresolved sell | `ValidationException` rejecting line | Rejection confirmed for verified and unresolved lines | **PASS** |
| **D5** | Acknowledgment sticky across price edits | Change unit price from $125 to $150 on acknowledged line | `unknown_cost_acknowledged_at` reset to `null` | Ack cleared immediately upon price edit | **PASS** |
| **D6** | Stale portal token used after line invalidated | Issue portal token, then reset line to unresolved sell | Portal view sets `customerFacingBlocked=true`, `canAuthorize=false` | Authorization form and PDF download suppressed | **PASS** |
| **D7** | Concern coupling blocks valid concerns | Concern A has unresolved part; Concern B is complete | Authorizing Concern A rejected; authorizing Concern B succeeds | Independent concern authorization verified | **PASS** |
| **D8** | Deferred/Declined work blocks posting | RO with approved work and deferred unresolved work | `blockingReasonsForFinalization` ignores deferred concerns | RO posts cleanly with approved work only | **PASS** |
| **D9** | Posting paths split on validation | Attempt `post()` and `postWhenReady()` on unresolved work | Both paths evaluate identical blocking reasons and abort | Both paths fail closed with 422 HTTP exception | **PASS** |
| **D10** | Historical recall matches by line count | Single vs. multi labor prepare with identical description | Description-sensitive matching resolves correct lines | Exact multi-line mapping verified | **PASS** |
| **D11** | Historical recall hour tampering | Re-prepare line with altered labor hours | Source hours preserved and validated | Source hours immutable | **PASS** |
| **D12** | Multi-line labor allocation rounding drift | Split 3.25 hours across 2:1 ratio lines | Line 1: 2.17h, Line 2: 1.08h ($\sum = 3.25\text{h}$) | Sum strictly equals 3.25h with zero drift | **PASS** |
| **D13** | Worksheet displays false 100% parts GP | Worksheet with one known part ($40 GP) and one unknown part | Margin badge `"Incomplete"`, parts detail `"$40.00 known"` | Explicit incomplete badge with footnote | **PASS** |
| **D14** | Specialized package false positive blockers | Testing package with $0 placeholder lines | `blockingReasonsForLine` returns `[]` | Zero false positive blocking reasons | **PASS** |
| **D15** | Labor null technician rate treated as 100% margin | Billed labor line with assigned technician having `null` rate | Margin `"Incomplete"`, Labor GP `"Incomplete"` | Incomplete cost badge displayed | **PASS** |
| **D16** | Default zero sell treated as intentional giveaway | New part added with $0 unit price | `selling_price_basis` set to `Unresolved` | Unresolved basis assigned | **PASS** |
| **D17** | Partial GP displayed as total gross profit | Worksheet with mixed known/unknown costs | Total GP `"Incomplete"`, known contribution `"$40.00"` | Incomplete total GP with known breakdown | **PASS** |

---

### Adversarial Bypass and Abuse Matrix (B1–B12)

| Probe ID | Bypass Vector Tested | Implementation Guard & Enforcement | Observed Outcome | Status |
| :--- | :--- | :--- | :--- | :--- |
| **B1** | Direct HTTP POST to issue estimate token with unpriced work | `CreateOrReuseEstimateAccessTokenAction` validates all approved lines | HTTP 422 / ValidationException thrown | **PASS** |
| **B2** | Direct HTTP POST to authorize unresolved concern | `RecordCustomerAuthorizationAction` validates concern line readiness | HTTP 422 / ValidationException thrown | **PASS** |
| **B3** | Calling `post()` on repair order with unacknowledged unknown cost | `RepairOrderPosting::post` checks `blockingReason()` | HTTP 422 thrown; posting aborted | **PASS** |
| **B4** | Calling `postWhenReady()` background job on unpriced work | `RepairOrderPosting::postWhenReady` re-verifies readiness | Returns `null`; transaction unchanged | **PASS** |
| **B5** | Manipulating line to $0 unit price to bypass sell price check | `SyncLinePricingReadiness` detects non-intentional $0 and sets `Unresolved` | Remains `Unresolved`; blocked | **PASS** |
| **B6** | Setting `part_cost_cents = 0` via mass assignment to fake 100% GP | `SyncLinePricingReadiness` validates zero cost basis | Requires explicit `ZeroCost` basis | **PASS** |
| **B7** | Editing price while retaining previous advisor unknown cost ack | `attributesForUpdatedPart` checks price changes | Ack timestamp set to `null` on edit | **PASS** |
| **B8** | Acknowledging unknown cost on labor line or fee line | `AcknowledgeUnknownPartCostController` checks `$line->isPart()` | HTTP 422 validation failure | **PASS** |
| **B9** | Customer portal replay of previously issued estimate token | `PortalEstimatePage` re-evaluates live RO line readiness | Blocks authorization and hide buttons | **PASS** |
| **B10** | Cross-tenant repair order line ack injection | Route model binding and tenant database isolation | HTTP 404 / Cross-tenant refusal | **PASS** |
| **B11** | Closing invoice with unacknowledged cost on authorized line | `GenerateInvoiceSnapshotAction` captures frozen snapshot safely | Permitted only after advisor ack | **PASS** |
| **B12** | Multi-line labor hour split manipulation via negative inputs | `SyncLinePricingReadiness` validates non-negative hours | Mathematical bounds enforced ($\ge 0$) | **PASS** |

---

### Interactive Workflow Acceptance Checklist (A–G)

- [x] **A. Work Template Application:** Templating unpriced packages sets `selling_price_basis = 'unresolved'` and `acquisition_cost_basis = 'unknown'`.
- [x] **B. Worksheet Profitability Instruments:** Incomplete cost on any line causes Margin and Gross Profit widgets to show `"Incomplete"` with known sub-totals.
- [x] **C. Unknown Cost Advisor Acknowledgment:** Single-click acknowledgment records `unknown_cost_acknowledged_at` and `unknown_cost_acknowledged_by_user_id`.
- [x] **D. Customer Portal Presentation:** Portal safely hides unpriced concerns and suppresses approval forms when unready work is present.
- [x] **E. Customer Authorization Lifecycle:** Authorizing approved work preserves stamped estimates and locks line amounts.
- [x] **F. Invoicing & Ledger Recording:** Invoices generate immutable snapshots; full payments record via `RecordLedgerEntryAction`.
- [x] **G. Repair Order Posting & Archive:** Ready orders post cleanly to historical records with technician labor attribution intact.

---

### Automated Test Suite Execution Evidence

#### 1. Targeted I0 Integrity Suite
**Command:**
```bash
php vendor/bin/pest tests/Feature/Operations/CannedJobsI0IntegrityTest.php
```
**Output:**
```
   PASS  Tests\Feature\Operations\CannedJobsI0IntegrityTest
  ✓ template lines without price or cost enter with explicit unknown bases
  ✓ unpriced template lines block customer estimate generation with line-specific reasons
  ✓ unknown part cost blocks customer estimate until acknowledged
  ✓ price change clears unknown cost acknowledgment
  ✓ acknowledged unknown cost unblocks customer estimate but flags profitability unknown
  ✓ portal estimate page blocks authorization when billable work has unresolved sell or unacknowledged cost
  ✓ concern with unresolved billable work cannot be approved
  ✓ non-part lines cannot acknowledge unknown part cost
  ✓ verified lines cannot acknowledge unknown cost
  ✓ unresolved sell cannot acknowledge unknown cost
  ✓ deferred unresolved work does not block finalization of approved work
  ✓ postWhenReady shares I0 finalization guard with post
  ✓ repair order posting persists technician cost and billed hours on line
  ✓ historical prepare normalizes labor lines by description and preserves total billed hours
  ✓ multi-line historical prepare preserves total billed hours without rounding drift
  ✓ historical prepare normalizes zero cost part lines to explicit zero cost basis
  ✓ template application does not overwrite existing concern disposition
  ✓ template lines inherit work group assignment
  ✓ template fee lines default to established pricing when amount is set
  ✓ template package placeholder lines default to established pricing with zero amount
  ✓ template sublet lines default to established pricing when rate is set
  ... [41 additional tests passed]

  Tests:    62 passed (396 assertions)
  Duration: 8.84s
```

#### 2. Extended Financial & Operational Regression Suite
**Command:**
```bash
php vendor/bin/pest \
  tests/Feature/Operations/CannedJobsI0IntegrityTest.php \
  tests/Feature/Operations/ApprovedTaxGroupHistoricalIntegrityTest.php \
  tests/Feature/Operations/EstimateFinancialAuthorityTest.php \
  tests/Feature/Operations/EstimateTotalsCalculatorTest.php \
  tests/Feature/Operations/FinancialHistoricalIntegrityTest.php \
  tests/Feature/Operations/FinancialTreatmentInheritanceTest.php \
  tests/Feature/Operations/RepairOrderLineEditParityTest.php \
  tests/Feature/Operations/ShopTaxJurisdictionCrudTest.php
```
**Output:**
```
  Tests:    178 passed (1,399 assertions)
  Duration: 52.31s
```

---

### Final Classification & Recommendation

- **Confirmed P0/P1 Defects:** **0**
- **Security & Multi-Tenancy Boundary:** **VERIFIED**
- **Financial Calculation Integrity:** **VERIFIED**
- **Final Classification:** **PASS**

**Recommendation:** PR #381 is **APPROVED FOR MERGE** into `main`.
