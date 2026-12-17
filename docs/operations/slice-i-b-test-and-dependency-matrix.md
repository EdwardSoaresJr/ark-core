# Slice I-B test and dependency matrix

**Status:** Source-grounded acceptance contract. Not implemented. I-B overlapping lifecycle and financial writer implementation remains HOLD until the accepted payment collection-reservation authority is integrated into canonical Core main. An open PR, staging branch, or local test result is insufficient.
**Canonical baseline:** `3359a555f096b1a683963e5a82d5a77a8e08f7df`
**Last reviewed #395 HEAD:** `6975306ee58d72f59e160341da16f0402c63df74`

SQLite-only coverage is insufficient for transaction and locking acceptance. Financial and lifecycle races require real MySQL concurrency tests.

## Payment dependency gate

| Check | Required evidence before overlapping I-B writers |
| --- | --- |
| Canonical main contains the accepted payment collection-reservation authority | `origin/main` SHA and merge commit |
| #395 or successor is merged to canonical main | Pull request state, not an open PR, staging branch, staging deploy, or local test result |
| I0 invoice readiness restored | `GenerateInvoiceSnapshotAction` calls `BillableWorkReadiness::assertRepairOrderReadyForFinalInvoice` |
| I-A presentation and authorization preserved | I-A presentation, fingerprint, and authorization tests still pass |
| Collection reservation present | Terminal close refuses open or uncertain reserved cents |
| Processor outcome classification present | Pending, accepted, reconciliation-required, succeeded, failed, canceled remain classified |
| Historical processor and merchant identity preserved | Capture rows retain processor and merchant identity |
| Ledger and refund integrity preserved | Payment reservation tests and ledger tests pass on the integrated main |
| Confirmed external charge reconciliation present | Reconciliation-required captures remain reserved until resolved |
| Repair-order financial lock present | Collection, invoice, ledger, revoke, and move serialize on the accepted lock |
| Idempotent settlement present | Duplicate settlement does not double-collect |

Until every row is verified on canonical main, I-B overlapping writer implementation stays HOLD. Documentation and this matrix may proceed.

## Dependency map

| Dependency | Role | I-B may |
| --- | --- | --- |
| Canonical main after I-A | Baseline | Document and prepare |
| #395 payment remediation | Collection reservation, lock, settlement, reconciliation | Wait. Do not modify. Do not cherry-pick. |
| I-A presentation | Customer history | Preserve. Do not reopen I-A. |
| I0 `BillableWorkReadiness` | Invoice and posting readiness | Reuse. Do not weaken. |
| I-C | Permissions and Estimate to In Progress | Keep separate |
| Four-state lifecycle / Shop Board | Later slices | Do not start |
| Issue #388 | Later attention work | Keep separate |
| Reopen | Slice O | Keep deferred |
| Canned Jobs Phase 1c #394 | Independent | Do not mix |

## Required acceptance cases

Each case is a requirement. None of these results exist until implementation and acceptance.

### Invoice issuance

| ID | Case | Required result |
| --- | --- | --- |
| IB-T01 | Manual issue by closeout advisor | Invoice issued through `GenerateInvoiceSnapshotAction`. I0 enforced. |
| IB-T02 | Manual mode Ready Pickup | Status becomes Ready Pickup. No automatic invoice. No `closed_at`. |
| IB-T03 | Automatic mode Ready Pickup | Invoice issued and status Ready Pickup in one successful transaction. No `closed_at`. |
| IB-T04 | Automatic issue I0 failure | Ready Pickup fails. Status unchanged. No `closed_at`. No partial invoice. Actionable reason shown. |
| IB-T05 | Automatic issue reservation or authorization failure | Same atomic rollback. |
| IB-T06 | Existing shop migration | `invoice_issue_mode` is `ready_pickup`. Automatic issuance remains. |
| IB-T07 | Fresh install | Default `ready_pickup`. |
| IB-T08 | Settings permission | Only `settings.manage` can change invoice issuance. |
| IB-T09 | PDF failure after issue | Invoice remains issued. PDF retry is available. UI does not claim the PDF exists. |
| IB-T10 | Complimentary assessment, no approved invoiceable work | No forced invoice. Completed No Charge allowed with performed-service evidence. |

### No-charge, no-sale, and opportunities

| ID | Case | Required result |
| --- | --- | --- |
| IB-T11 | Complimentary assessment performed | Completed No Charge. Not Lost. Evidence reused from existing records. |
| IB-T12 | Cancel before service | Closed No Sale. No invoice. No invented performed service. |
| IB-T13 | Authorized $0 work performed | $0 invoice issued. Settled with no balance. No payment, deposit, capture, or cash receipt fabricated. |
| IB-T14 | $0 settled versus cash paid | Advisor can distinguish the two postures. |
| IB-T15 | Warranty or comeback no charge | Completed No Charge. Existing billing posture retained. Direct costs preserved. |
| IB-T16 | Paid diagnostic, declined repairs | Paid close. Diagnostic revenue recognized. Declined opportunity retained. |
| IB-T17 | Paid diagnostic, deferred repairs | Paid close. Deferred opportunity retained. |
| IB-T18 | Paid repair, unanswered recommendations | Paid close. Recommendations remain Recommended and unbilled. |
| IB-T19 | Additional Recommended work added after authorization | Previously authorized work can finish. New work stays out of approved totals, invoice, payment request, and authorized production. |
| IB-T20 | Close with unanswered recommendations | Recommendations are not rewritten to Declined or Deferred. I-A presentation and authorization history remain. |

### Closeout, posting, and Lost

| ID | Case | Required result |
| --- | --- | --- |
| IB-T21 | Paid close success | Closed Paid, zero balance, posted sales, `posted_at` set, one transaction. |
| IB-T22 | Paid close posting failure | Close fails. Repair order is not left closed, paid, and unposted. |
| IB-T23 | On-account close success | Closed On Account. `posted_at` and `posted_to_receivables_at` both set in the same transaction. |
| IB-T24 | On-account AR or sales posting failure | Close fails. No closed unposted receivable left behind. |
| IB-T25 | $1,000 on-account unpaid invoice | Posted sales, ARO, posted count, and applicable gross profit include the sale. Cash collected does not increase until collection. |
| IB-T26 | Subsequent AR collection | Cash increases. Receivable decreases. Original `posted_at` unchanged. Sales not recognized twice. |
| IB-T27 | Partial deposit then invoice | Deposit applies. Remaining balance correct. Sales recognition waits for the accepted close/post rules. |
| IB-T28 | Partial payment | Balance remains. Paid close refused. On-account close allowed when otherwise eligible. |
| IB-T29 | Taxes, discounts, shop fees | Posted pre-tax sales match the frozen invoice definition. Tax is not counted as pre-tax sales. |
| IB-T30 | Refunds and write-offs after recognition | Cash, receivable, and write-off reporting stay consistent. Original sales recognition date remains. |
| IB-T31 | Unfinished authorized work, Paid and On Account | Acknowledgment required. Actor, reason, time, and unfinished items recorded. Work is not marked complete by acknowledgment. |
| IB-T32 | Lost or Closed No Sale with unpaid issued invoice | Refused. Receivable remains visible. No automatic waiver. |
| IB-T33 | Historical closed paid unposted repair order | Explicit post recovery still works. Migration does not rewrite the row. |

### Permissions, catalog, and custom terminals

| ID | Case | Required result |
| --- | --- | --- |
| IB-T34 | Desktop terminal close without closeout | Refused. |
| IB-T35 | Mobile terminal close without closeout | Refused. |
| IB-T36 | Today close-lost without closeout | Refused. |
| IB-T37 | Review-request paid close without closeout | Refused. |
| IB-T38 | Queue or direct HTTP terminal close | Same server-side gates. Hidden buttons are not authorization. |
| IB-T39 | Removed catalog close transition | Request refused. Compatibility fallback does not restore the edge. |
| IB-T40 | Custom terminal close | Closeout authority, invoice rules, posting, and reservation apply. |
| IB-T41 | Custom non-terminal transition | Catalog and applicable closeout rules apply. |
| IB-T42 | Closed repair order | Remains terminal. No reopen path. Waiver copy does not instruct staff to reopen. |

### Payment, refund, void, and races

| ID | Case | Required result |
| --- | --- | --- |
| IB-T43 | Open processor collection reservation | Terminal close refused. |
| IB-T44 | Uncertain `ReconciliationRequired` capture | Terminal close refused. |
| IB-T45 | Confirmed external charge reconciliation | Settlement remains idempotent. Collectible amount stays truthful. |
| IB-T46 | Invoice refund above remaining collected money | Refused. |
| IB-T47 | Prior refunds | Remaining refundable amount accounts for them. |
| IB-T48 | Processor-settled capture void attempt | Refused. |
| IB-T49 | Duplicate closeout requests | One terminal result. No double post or double AR. |
| IB-T50 | Competing closeout actors | One winner. Loser fails closed. |
| IB-T51 | Close versus payment race | MySQL lock serialization. No over-collection. No close with unresolved reservation. |
| IB-T52 | Close versus refund or void race | Same serialization. |
| IB-T53 | Close versus authorization revoke or concern move | Reservation capacity remains collectible or the mutation fails. |
| IB-T54 | Retreat after revoke | Uses lifecycle transition. No direct `waiting_approval` write. Presentation history preserved. |

### Isolation, migration, reporting, and regression

| ID | Case | Required result |
| --- | --- | --- |
| IB-T55 | Tenant isolation | One shop cannot read or close another shop's repair orders or settings. |
| IB-T56 | Migration upgrade | Existing shops receive `ready_pickup`. Historical financial rows unchanged. |
| IB-T57 | Fresh install | Setting present and defaulted. |
| IB-T58 | Migration retry | Idempotent. No duplicate column or default rewrite of shop choice after the shop has saved a mode. |
| IB-T59 | Migration rollback safety | Rollback does not destroy invoices, ledger rows, presentation revisions, or historical close facts. |
| IB-T60 | Reporting consumers | Posted sales, ARO, gross profit, car count, payment reconciliation, AR, unpaid pickup, end of day, and closure lists agree with the recognition contract. |
| IB-T61 | `closed_at` readers | Ready Pickup is not treated as Closed. See the reader audit. |
| IB-T62 | I0 regression | Invoice, posting, and customer estimate readiness unchanged except where I-B explicitly tightens closeout. |
| IB-T63 | I-A regression | Presentation, fingerprint, authorization, revoke, and confidentiality still hold. |
| IB-T64 | Canned Jobs regression | Existing Canned Jobs integrity suites still pass. |
| IB-T65 | Ledger, AR, reservation, authorization, reporting, hosted boot | Relevant existing suites pass against the implementation baseline. |

## Browser evidence required after implementation

Desktop and mobile:

- Automatic invoice mode
- Manual invoice mode
- Close Paid, Close On Account, Completed No Charge, Close No Sale, Mark Lost where applicable
- Blocked actions with actionable reasons
- Invoice, posting, or closeout failure recovery
- Zero-dollar settled posture distinct from cash paid
- Settings Invoice issuance control

Browser evidence uses seeded or synthetic data. No live customer forms, verification codes, or payments.

## Historical inventory

The read-only inventory in [slice-i-b-historical-impact-inventory.md](slice-i-b-historical-impact-inventory.md) is required before any historical recovery. Recovery is not part of I-B implementation acceptance.
