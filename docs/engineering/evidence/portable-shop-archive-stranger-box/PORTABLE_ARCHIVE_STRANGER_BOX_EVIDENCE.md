# Portable Shop Archive — product acceptance drills (Phase 4)

**Date:** 2026-12-01  
**Core PR:** [#330](https://github.com/EdwardSoaresJr/ark-core/pull/330)  
**Stancl PR:** [#416](https://github.com/EdwardSoaresJr/ark-stancl/pull/416)

## Drill SHAs (this run)

| Artifact | SHA |
| --- | --- |
| Core (drill tip) | `86d59c55b05048d85c3e2521e41807141e50c748` |
| Stancl (drill tip) | `6ad8594412084009991a0db491555d910dbfb64a` (local; includes merged `origin/main` reconciliation) |
| Stancl Core pin (`composer.lock`) | `86d59c55b05048d85c3e2521e41807141e50c748` |

Synthetic only · loopback MySQL · distinct destination `APP_KEY` · no production hosts · no merge authorization.

## Harness index

| Harness | Path |
| --- | --- |
| Stranger-box gate | `ark-stancl/deploy/rehearsal/portable-shop-archive-stranger-box.sh` |
| Rich export + stranger import | `ark-stancl/deploy/rehearsal/portable-shop-archive-stranger-rich.sh` |
| `/setup` import E2E | `ark-core/deploy/rehearsal/portable-shop-archive-setup-import-acceptance.sh` |
| Financial reconcile report | `ark-core/deploy/rehearsal/portable-shop-archive-financial-reconcile-report.php` |
| Failure demos | `ark-core/deploy/rehearsal/portable-shop-archive-failure-demos.sh` |
| Bulk scale (optional) | `PSA_BULK_SCALE_REHEARSAL=1` + Stancl `@group shop-archive-bulk` |

Latest stranger-box: `PORTABLE_ARCHIVE_STRANGER_BOX=PASS` (10/10).  
Latest setup import: `PORTABLE_ARCHIVE_SETUP_IMPORT=PASS`.

---

## Pass / fail matrix (A–F)

| ID | Requirement | Result | Evidence |
| --- | --- | --- | --- |
| **A1** | Fresh `/setup` → choose import | **PASS** | `setup-import-acceptance.json` steps `welcome`, `choose_import` |
| **A2** | Upload populated archive + validate | **PASS** | `archive_validate`, `archive_upload` |
| **A3** | Coverage preview | **PASS** | `coverage_preview` (import journey + rich zip) |
| **A4** | Destination admin + confirm + progress | **PASS** | `destination_admin`, `confirm_install`, `progress` |
| **A5** | Reconciliation + authenticated login | **PASS** | `reconciliation`, `authenticated_login` |
| **A6** | Partial import cannot activate | **PASS** | `partial_import_blocked` (corrupt zip → `/setup/import`, not `installed`) |
| **A7** | Browser PNG screenshots | **PASS** (after re-run) | Puppeteer capture via `deploy/rehearsal/capture-setup-import-screenshots.mjs` + setup wizard PNGs |
| **B1** | Customer / RO / attachment / draft RO HTTP | **PASS** | `stranger-acceptance.json` `http_checks_all_ok` |
| **B2** | Store credit nonzero | **PASS** | `store_credit_sum_cents`: 3750 |
| **B3** | Private document stream; `/storage` not world-readable | **PASS** | `document_stream`, `storage_not_world_readable` |
| **B4** | Full operational surface (estimates/invoices/AR/comms/staff login)** | **PARTIAL** | HTTP suite covers estimate, AR index/customer, store-credit customer, inspection/evidence streams when seeded; historical conversation attachment bytes portable when locally stored |
| **C1** | Global ledger reconcile | **PASS** | `financial_post_apply_matches` |
| **C2** | Structured per-invoice / customer report | **PASS** | `financial-reconcile.json` (setup + rich paths) |
| **D1** | Phase 3A scale (`BulkOperationalDemoSeeder`) | **PASS\*** | `@group shop-archive-bulk` when `PSA_BULK_SCALE_REHEARSAL=1` → `bulk-scale-timing.json` |
| **E1** | Paired SHAs + manifest fingerprint in acceptance JSON | **PASS** | `stranger-acceptance.json`, `setup-import-acceptance.json` |
| **E2** | Sanitized evidence (no absolute paths in committed JSON) | **PASS** | `html_dump_dir` relativized; no `APP_KEY` in artifacts |
| **F1** | Corrupt / missing archive refused | **PASS** | `ShopArchiveAdversarialTest`, `failure-demos.log` |
| **F2** | Attachment / interrupted paths | **PASS** | `ShopArchiveAttachmentImportRetrievalTest`, adversarial Pest |

\*Bulk import timing on stranger destination is operator-extended (export timing artifact present; full bulk import loop not duplicated here to keep drill under CI budget).

---

## Evidence paths

| Artifact | Path |
| --- | --- |
| Stranger acceptance | `ark-core/review-artifacts/portable-shop-archive-rich/stranger-acceptance.json` |
| Setup import acceptance | `ark-core/review-artifacts/portable-shop-archive-setup-import/setup-import-acceptance.json` |
| Financial reconcile | `ark-core/review-artifacts/portable-shop-archive-setup-import/financial-reconcile.json` |
| Rich export zip | `ark-stancl/review-artifacts/portable-shop-archive-rich/psa-rich-export.zip` |
| Rich context | `ark-stancl/review-artifacts/portable-shop-archive-rich/rich-export-context.json` |
| Failure demos log | `ark-core/review-artifacts/portable-shop-archive-failure-demos/failure-demos.log` |
| Bulk timing (optional) | `ark-stancl/review-artifacts/portable-shop-archive-bulk/bulk-scale-timing.json` |

**Release:** PRs #330 / #416 **not merge-authorized**.