# Alternative A — Atomic integration release candidate

Date: 2026-12-08  
Integration PR: [#359](https://github.com/EdwardSoaresJr/ark-core/pull/359)  
Branch: `release/comms-alt-a-atomic-integration`  
Stage 3 source tip: `ac2d24e1e404cdc69f3c1207a38495628783ba0f`  
Integration candidate tip: `eccc48148f4ef2c09c55ef9e790d77d0c321455c`  
Stacked history preserved (do not merge independently): #355 / #356 / #357

Gate: **BLOCKED** until required checks are green on #359 and owner accepts.  
No production migrate / reconcile / deploy / merge.

## Tree integrity

`git merge-base --is-ancestor ac2d24e1 HEAD` holds for this branch at creation. The integration branch started as an exact checkout of the Stage 3 tip; subsequent commits on this branch are integration validation only (failure comparison evidence, pre-migration paging correction, obsolete nudge redirect assertions).

## Main baseline vs candidate (previously reported 86 / 20)

Re-ran the Stage 1 focused failing suites and Stage 2 focused failing suites locally on unchanged `origin/main` and on the integration candidate.

### Stage 1 suite set (28 files from CI FAIL headers)

| | main | candidate (pre-nudge-fix-fix) |
| --- | ---: | ---: |
| tests | 298 | 298 |
| passed | 216 | 214 |
| failed + errors | 80 | 82 |

- **Pre-existing on both:** 80  
- **Candidate-induced:** 2 — `CommunicationsAdvisorNudgeTest` call-note redirects expected `call=` but Stage 2 correctly redirects to `conversation=` after association. **Corrected** by updating assertions (documented retirement of `call=` list deep links).  
- **Fixed vs main:** 0  

Details: `main-vs-candidate-stage1-comparison.json`

### Stage 2 suite set (9 files from CI FAIL headers)

| | main | candidate |
| --- | ---: | ---: |
| tests | 82 | 82 |
| passed | 65 | 65 |
| failed + errors | 17 | 17 |

- **Pre-existing on both:** 17  
- **Candidate-induced:** 0  

Details: `main-vs-candidate-stage2-comparison.json`

### Pre-existing failures (documented, not dismissed)

Local attention-workspace HTML tests that still fail on **both** main and candidate (call list-kind presentation / mark-handled nudges in Attention UI) remain classified as pre-existing vs this candidate. They are not Alt-A regressions introduced by the integration tip. CI’s broader 86/20 counts also include station/Dragon binding errors and other suites that fail identically without this branch.

## Existing-data activity and pagination

Migration adds nullable `conversations.last_communication_at` without backfill. Demonstrated defect: SQL keyset that used only the stamped clock disagreed with message-fallback `sort_at` for null-clock rows.

**Correction (authoritative list owner):** order and append cursors use  
`COALESCE(conversations.last_communication_at, historical message/call aggregate)`  
via the existing dual-join activity path — not presentation dedupe, not a second conversation authority.

Pest: `InboxActivitySemanticsTest::pre-migration null last_communication_at pages by real message history without duplicates`

Proves:

- Historical phone rows with null clocks remain discoverable and activity-ordered  
- First page + `inboxAppendPage` have no missing/duplicate keys  
- Empty identity-only hubs stay excluded  
- Administrative resolve/updated_at does not resurface above newer history  
- Owned pre-migration calls (`conversation_id` null, `customer_id` set) remain on that customer after hub claim  

## Integrated local suite

Relevant Alt-A + upgrade + nudge suite: **103 passed**, 4 failed — the four failures are the pre-existing Attention HTML call-kind cases above.  
Perf gate: **6 passed** (≤160 retained) — `perf-gate.log`  
Summary: `suites-integrated-summary.json`

## Hosted preview

https://lnpa031.ark-a03-1.test/app/communications/inbox  

Pin workflow: overlay/serve this integration tip locally (same Stancl tenant used for Alt-A acceptance). No production host change.

## Required checks (#359 vs main)

Record after push; required: communications-boundary, focused, gitleaks, lint, security, targeted.
