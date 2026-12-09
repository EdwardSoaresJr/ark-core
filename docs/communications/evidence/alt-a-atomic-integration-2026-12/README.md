# Alternative A — Atomic integration release candidate

Date: 2026-12-08  
Integration PR: [#359](https://github.com/EdwardSoaresJr/ark-core/pull/359)  
Branch: `release/comms-alt-a-atomic-integration`  
Stage 3 source tip: `ac2d24e1e404cdc69f3c1207a38495628783ba0f`  
Integration candidate tip: `273b11fb478e97b8d6a19bae917706ba7cffe9f1`  
Stacked history preserved (do not merge independently): #355 / #356 / #357

Gate: **BLOCKED** until required checks are green on #359 and owner accepts.  
No production migrate / reconcile / deploy / merge.

## Tree integrity

`git merge-base --is-ancestor ac2d24e1 HEAD` holds. The integration branch started as an exact checkout of the Stage 3 tip; subsequent commits on this branch are integration validation only (failure comparison evidence, pre-migration paging correction, obsolete `call=` redirect assertions, main merge for conflict resolution).

## Main baseline vs candidate (previously reported 86 / 20)

Re-ran the Stage 1 focused failing suites and Stage 2 focused failing suites locally on unchanged `origin/main` and on the integration candidate.

### Stage 1 suite set (28 files from CI FAIL headers)

| | main | candidate (pre-nudge-fix-fix) |
| --- | ---: | ---: |
| tests | 298 | 298 |
| passed | 216 | 214 |
| failed + errors | 80 | 82 |

- **Pre-existing on both:** 80  
- **Candidate-induced (closed):** 2 — `CommunicationsAdvisorNudgeTest` call-note redirects expected `call=` but Stage 2 redirects to `conversation=` after association. Assertions aligned.  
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

### Focused CI vs known-failure baseline (post main-merge tip)

On tip `8a45a337` before the WorkspaceActions assertion fix:

- 1158 focused tests, 82 failing; known baseline lists 81 in these files  
- **Regressions (not in baseline):** 1 — `CommunicationsWorkspaceActionsTest::advisor can log call note against phone conversation`  
- Evidence: expected `call=1`, actual `conversation=1` (`call-note-regression.log`)  
- Main still redirects unassociated/`call=` deep links via `CommunicationsWorkspaceRedirect::forCallSession` without the Stage 2 conversation association path; candidate associates the session and redirects to the conversation authority (same class of fix as the nudge tests). Assertion corrected; association asserted.

### Pre-existing failures (documented, not dismissed)

Local attention-workspace HTML tests that still fail on **both** main and candidate (call list-kind presentation / mark-handled nudges in Attention UI) remain classified as pre-existing vs this candidate. CI known baseline retains 81 entries including station/Dragon/shop-workspace suites that fail identically without this branch.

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

Hosted inventory (Stancl tenant `acbe964a-…`, prior stabilization): `../alt-a-stabilization-2026-12/upgrade-rollback.json` — pre-migration call preserved on customer timeline with gate on/off.

## Integrated local suite

Upgrade + ownership + Stage 1/2/3 + progressive + channel contracts (`suites-upgrade-acceptance.log`): **65 passed**.  

Broader Alt-A + nudge suite earlier: **103 passed**, 4 failed — the four failures are the pre-existing Attention HTML call-kind cases above (`suites-integrated-summary.json`).  
Perf gate: **6 passed** (≤160 retained) — `perf-gate.log`

## Hosted preview (tip overlay)

URL: https://lnpa031.ark-a03-1.test/app/communications/inbox  

Pin: rsync overlay of Conversations / Communications / Timeline / CallSessionTimeline from this tip onto Stancl `vendor/ark/core` (composer pin remains `890cacf1` for rollback compare). No production host change.

Dual-session notification + filter timings (`http/notif-run.log`): **PASS**  
- Molly unread rose without refresh (`3 → 4`)  
- Newest mention deep-linked to RO Team (`repair-orders/1?comms_mode=team&message=…`) because hub `conversation=4` maps to exactly one RO — accepted `StaffNotificationsController::markRead` preference; Inbox deep link retained when unambiguous RO is absent  
- All Inbox timings well under 500ms (list/open/switch ≈0.14s; lane filters ≈0.19–0.21s)

Perf compare vs composer pin (`perf/run.log`): candidate remains well under 500ms on all measured routes.

## Required checks (#359 vs main)

| Check | Result on `8a45a337` (pre WorkspaceActions fix) | Expected on `273b11fb` |
| --- | --- | --- |
| communications-boundary | pass | pass |
| gitleaks | pass | pass |
| lint | pass | pass |
| security | pass | pass |
| targeted | pass | pass |
| focused | **fail** — 1 candidate-induced call-note redirect assertion | **pass** after assertion alignment (known baseline failures remain listed, not regressions) |

Re-verify `gh pr checks 359` on tip `273b11fb` after push.
