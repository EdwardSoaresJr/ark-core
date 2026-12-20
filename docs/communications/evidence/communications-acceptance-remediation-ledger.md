# Communications acceptance remediation ledger

**Status:** Closure evidence collected. Independent confirmation is pending. This ledger does not declare PASS.  
**Authority:** Owner final closure workstream, 2026-12-20. The second independent acceptance audit returned FAIL. This workstream closed the remaining findings. It did not start another communications refactor.  
**Baseline Core:** `52a62486397727de6182bebb9b5a25e13f367039`  
**Baseline SaaS:** `1890a605ab7b6ae4f5a354ad01a084905769bba6`  
**Re-audit Core:** `ad4910e3e3044e257e7adbbb4edf62d109b68827`  
**Re-audit SaaS:** `8365fece025cfd2b8b2e2bbec5fe3b099ac9c4b4`  
**Published Core runtime:** `6216bb802522fba1fa9285437e817957ec265204`  
**Core ledger descendant:** docs-only commits after `6216bb80` record this ledger. They do not change `app`, `tests`, `packages`, `resources`, `config`, or `routes`. The SaaS pin stays on the runtime SHA.  
**Published SaaS:** `7b05f472ca677c7ec9dee3173e88491489e27bc5`  
**Published pin:** `6216bb802522fba1fa9285437e817957ec265204`  
**Core pull request:** https://github.com/EdwardSoaresJr/ark-core/pull/407  
**SaaS pull request:** https://github.com/EdwardSoaresJr/ark-stancl/pull/592  
**Worktrees:** Core `feat/comms-architecture-remediation`. SaaS `feat/comms-architecture-remediation`. Dirty checkouts were not used as source.  
**Merge and deploy:** Neither pull request is merged. Production was not deployed. Production transcript import `--apply` was not run.

Allowed statuses: `OPEN`, `REMEDIATED`, `VERIFIED`, `ACCEPTED RISK`, `NOT APPLICABLE`. `REMEDIATED` means the closure workstream recorded a correction and local or clean-install evidence. It is not independent acceptance. No finding is `ACCEPTED RISK`.

Preserved without reopening: Core owns the staff Inbox and canonical shop conversation history; hosted and Platform transports do not establish a competing conversation authority; provider registration supports runtime delivery; outbound operations use durable records and stable idempotency; the three-lane Inbox layout is unchanged.

## Sequencing

| Step | Core | SaaS | Pin |
| --- | --- | --- | --- |
| Re-audit candidate | `ad4910e3` | `8365fece` | `ad4910e3` |
| Published runtime | `6216bb802522fba1fa9285437e817957ec265204` | `7b05f472ca677c7ec9dee3173e88491489e27bc5` | `6216bb802522fba1fa9285437e817957ec265204` |
| Ledger descendant | docs-only after `6216bb80` | unchanged | runtime pin unchanged |
| Production | Not authorized | Not authorized | Do not deploy from this workstream |

Core `6216bb80` is the runtime descendant of `d9d2357f`. `git diff 560a6794..6216bb80 -- app` is limited to `AppointmentSmsDelivery.php`, `ConversationRecorder.php`, and `DocumentEmailDelivery.php`. SaaS `7b05f472` changes only `composer.json` and `composer.lock`.

## Clean installation

Clean clones, not the worktree vendor trees:

| Check | Result |
| --- | --- |
| Core clone `/tmp/ark-core-comms-6216` | `composer install` succeeded. HEAD `6216bb802522fba1fa9285437e817957ec265204`. Lock sha256 `08102deda1cc8d41a2cc09cf325c3aa0e39762c172f6f8f0329345a5d0ac29f9`. |
| Core `composer validate` | `composer.json` is valid. Lock file is not up to date with `composer.json`. This predates the closure commits. Install still succeeded. |
| SaaS clone `/tmp/ark-stancl-comms-7b05` | `composer install --prefer-source` succeeded. HEAD `7b05f472ca677c7ec9dee3173e88491489e27bc5`. Lock sha256 `785e79bc6a21988a07a929c2761296e76d3e0bd5def1e56c19c636a618cb00dc`. |
| Installed Core | `vendor/ark/core` is `6216bb802522fba1fa9285437e817957ec265204`. |
| SaaS `composer validate` | Lock is consistent. Pre-existing unbound `ark/shop` and `ark/sites` warnings remain. |
| Runtime binding | `VoiceCallApi` resolves to `Central\Shop\Communications\GovernedTwilioVoiceApi`. |
| Overlay | No vendor overlay, path substitution, or copied dependency was used as release evidence. |

A dist fallback during an earlier worktree update broke the Core classmap scan of `tests/ParallelTestingConfiguration.php`. The clean SaaS evidence uses `--prefer-source`. GitHub zip archives omit `/tests` through export-ignore.

## Closure reruns

These results are from the clean published candidate. They are not an independent acceptance audit.

| Suite | Result |
| --- | --- |
| Core Communications plus `CallRecordingPlaybackTest` | 773 tests, 770 passed, 3 skipped, 4468 assertions. The 3 skips are `InboxComposerLayoutGeometryTest`. Puppeteer is absent. |
| `PublicCoreCommercialBoundaryTest` | 2 passed, 25 assertions |
| Boundary script with `APP_ENV=testing` route list | exit 0, 1919 remaining |
| Hosted SaaS communications, 18 files | OK, 106 tests, 2217 assertions |
| Package communications files listed below | 97 tests, 96 passed, 1 skipped, 684 assertions. The skip is the MySQL bytes case when `ARK_TEST_MYSQL` is unset. |
| `HostedMailShopSettingsTest` and `HostedTranscriptImportTest` | 3 passed, 62 assertions |
| `CallRecordingBytesMigrationTest` with isolated MySQL `127.0.0.1:13306` | 2 passed, 4 assertions |
| Core GitHub checks on `6216bb80` | focused, security, targeted, lint, communications-boundary, package, and gitleaks passed |
| SaaS GitHub `phpunit-sites` and `phpunit-shop-archive` | Jobs did not start. Annotation: recent account payments failed or the spending limit needs to be increased. |

Package files: `ManagedTextingActivationTest`, `ShopTextingCoreTest`, `InboundTextingRegressionTest`, `HostedTranscriptImportTest`, `ByoTextingInboxTest`, `HostedMailShopSettingsTest`, `CallRecordingBytesMigrationTest`.

## Findings

| ID | Status | Root cause | Corrective action | Repository and files | Candidate | Automated verification | Runtime verification | Remaining limitation |
| --- | --- | --- | --- | --- | --- | --- | --- | --- |
| H-01 | REMEDIATED | The re-audit candidate could not be installed from GitHub, and Core still contained Twilio send implementations. | Published the Core runtime and pinned it from SaaS through Composer. | Core PR 407. SaaS `composer.json`, `composer.lock`. | Core `6216bb80`. SaaS `7b05f472`. | Clean installs above. Hosted suite 106 tests, 2217 assertions. | Clean SaaS install resolves governed voice. | Historical `saas_text_*` reads remain until production reconciliation. Independent confirmation is pending. |
| H-02 | VERIFIED | Provider registration previously did not prove runtime delivery. | Preserved. No new provider was added. | Core provider delivery tests. | Unchanged runtime decision. | Prior independent pass retained. Runtime of that contract did not change in `6216bb80`. | Not re-exercised in a browser this closure. | Test providers only. |
| H-03 | VERIFIED | Outbound SMS needed a durable row and a stable key before send. | Preserved. Appointment reminders now use distinct keys so the second reminder is not treated as a replay. | `app/Ark/Operations/Appointments/AppointmentSmsDelivery.php` | `6216bb80` | Focused Core CI passed. Clean communications suite passed. | Not a production send. | Interrupt-after-accept classification remains as previously recorded. |
| H-04 | VERIFIED | Hosted email reply needed the Core reply contract. | Preserved. | SaaS email reply path. | Pin `6216bb80`. | Hosted suite passed, including inbound email. | Hosted email reply was not browser-exercised on a hosted candidate. | Staging measurement is still unauthorized. |
| H-05 | VERIFIED | Local conversation loading had to stay under 500 ms. | Preserved. | Core Inbox read path. | Prior local measurement. | Prior independent local measurement retained. | Hosted timing was not remeasured. | Hosted timing is M-11. |
| H-06 | OPEN | `cursor-comms` authenticates, then the payment gate rejects `communications` with exit 126. | Prepared a read-only gate addition. Did not install it. Did not bypass it. | SaaS `review-artifacts/communications-h06-diagnostics-2026-12-20/` | Not installed. | Rechecked 2026-12-20: `communications lugsnplugs.arksms.com` returned `ark-saas-prod-payment-gate: communications is not allowed`, exit 126. | No production aggregates were collected. | Owner must approve and install the checklist operation. |
| H-07 | VERIFIED | Hosted communications suite had to pass on the combined candidate. | Re-ran the suite on the new pin. | SaaS hosted communications tests. | SaaS `7b05f472`, pin `6216bb80`. | OK, 106 tests, 2217 assertions. | Recording playback is L-03. | GitHub sites and shop-archive jobs did not start. |
| H-08 | OPEN | The closure proposal and the approved posture disagree. | Did not change Waiting behavior. Presented the contradiction. | `app/Ark/Operations/Conversations/ConversationPosture.php`. `docs/communications/evidence/communications-path-classification-2026-12-20.md`. | Unchanged. | Existing posture tests were not rewritten. | No SMS or email Waiting transition was added. | Owner must choose the approved workflow. |
| H-09 | VERIFIED | Core communications suite had to pass. | Re-ran it on the clean candidate. | `tests/Feature/Communications`, `tests/Feature/Operations/CallRecordingPlaybackTest.php` | `6216bb80` | 770 passed, 3 skipped, 4468 assertions. | Local only. | Geometry skips are not playback proof. Playback is L-03. |
| H-10 | VERIFIED | Inbound email must mark seen only after a durable record. | Preserved. | Core receive path. | Unchanged decision. | Prior independent pass retained. | Not re-browsed. | |
| M-01 | VERIFIED | Email identity had to be stable. | Preserved. | `EmailMessageIdentity`. | Unchanged decision. | Prior independent pass retained. | | Dual-write remains for historical readers. |
| M-02 | VERIFIED | Reply attachments had to persist. | Preserved. Transcript import also copies attachment bytes. | Core attachment rows. SaaS `ImportHostedTextTranscript`. | Pin `6216bb80`. | `HostedTranscriptImportTest` passed. | | Production import was not applied. |
| M-03 | VERIFIED | Inbound email had to broadcast. | Preserved. | Core receive broadcast. | Unchanged decision. | Prior independent pass retained. | | |
| M-04 | VERIFIED | Website lead SMS had to use resolver readiness. | Preserved. | Lead confirmation send gate. | Unchanged decision. | Prior independent pass retained. | | |
| M-05 | VERIFIED | Appointment email had to record conversation history. | Preserved. Reminder SMS keys now distinguish day-before and hours-before. | `AppointmentSmsDelivery.php` | `6216bb80` | Focused CI passed. | | |
| M-06 | VERIFIED | Mail readiness and local email timing. | Preserved. | Schema presence and Inbox reads. | Unchanged decision. | Prior independent pass retained. | | Hosted timing remains M-11. |
| M-07 | OPEN | Inbox projection remains unsplit. | No extraction. This closure did not start a broad refactor. | Inbox presenter. | Unchanged. | Local timings previously stayed under the schema delay. | | Owner has not accepted leaving the presenter unsplit. |
| M-08 | REMEDIATED | Core `app/` contained working Twilio SMS and voice clients. | Removed those Core implementations. Hosted Twilio voice stays in ARK Shop. Standalone Core binds `NotConfiguredVoiceCallApi`. Compatibility webhook controllers remain. Live numbers and provider webhooks were not changed. | Core no longer contains `TwilioVoiceApi.php` or `TwilioOutboundSmsTransport.php`. SaaS `packages/ark-shop/src/Voice/TwilioVoiceApi.php`. `central/Providers/CommercialServiceProvider.php` binds `GovernedTwilioVoiceApi` in `boot()`. Core `app/Providers/AppServiceProvider.php` binds `NotConfiguredVoiceCallApi`. | Core `6216bb80`. SaaS `7b05f472`. | `PublicCoreCommercialBoundaryTest` passed. The test was not weakened. | Clean install has no Core Twilio sender. | Existing webhook URLs remain. No provider reconfiguration was required. |
| M-09 | VERIFIED | Platform Inbox must not become a second authority. | Preserved. `platformInbox()` stays false. | Managed communications gate. | Unchanged decision. | Prior independent pass retained. | | Platform presenter classes remain in the tree. |
| M-10 | VERIFIED | Unrouted inbound mail had to be quarantined. | Preserved. Unrouted inbound texts stay in `saas_text_unrouted`. | Hosted inbound routing. Path classification. | Pin `6216bb80`. | Hosted suite passed. | | |
| M-11 | OPEN | Hosted candidate timing was not measured. | Prepared the candidate. Did not deploy staging. | Staging host `157.230.172.143`. | Candidate is published. | No hosted p50 or p95. | Staging `cursor-comms` returned Permission denied (publickey). Offered key `SHA256:Gf8Ts4twmgqBPXA7qJVQcfDZKRrgU0lM92UC6ohw06A`. | Owner must restore that existing public key, then authorize staging deployment. |
| M-12 | VERIFIED | Allowlist wording had to match the delivery resolver. | Preserved. | Boundary allowlist comment. | Unchanged decision. | Boundary script exit 0. | | |
| L-01 | VERIFIED | Mobile Inbox had to keep Archive and Spam reachable. | Preserved. | Inbox toolbar. | Unchanged layout. | Prior independent browser pass retained. | | |
| L-02 | VERIFIED | All list had to show the Email label. | Preserved. | Inbox list. | Unchanged layout. | Prior independent browser pass retained. | | |
| L-03 | REMEDIATED | The earlier fixture had no recording, so playback returned 404. | Used a non-customer 2-second 440 Hz fixture, 2827 bytes, `audio/mpeg`. | Local fixture only. Playback route `/app/telephony/call-sessions/{id}/recording`. | Runtime `6216bb80`. The local server served the Core worktree, whose application matches that runtime. | `CallRecordingPlaybackTest` passed inside the Core suite. MySQL bytes upgrade passed on `127.0.0.1:13306`. | Advisor playback returned 200, `audio/mpeg`, ID3 bytes, duration 2 seconds, and the player advanced on desktop and a 390px viewport. Technician playback returned 403. Guest playback redirected to login. Missing recording returned 404 and showed no player. | Fixture is local and uncommitted. Independent confirmation is pending. |
| L-04 | VERIFIED | Alternate provider challenge. | Preserved. | Provider delivery tests. | Unchanged decision. | Prior independent pass retained. | | |
| L-05 | VERIFIED | Email reply requires an idempotency key. | Preserved. `CustomerOutboundMailTest` now supplies the required key. Authentication was not weakened. | Core outbound mail tests. | `6216bb80` | Security CI passed. | | |
| I-01 | VERIFIED | All list includes archived, call, and email rows. | Preserved. | Inbox list. | Unchanged. | Prior independent pass retained. | | |
| I-02 | VERIFIED | Standalone email composer fields. | Preserved. | Inbox composer. | Unchanged. | Prior independent pass retained. | | Hosted managed mail stays inactive until authorized. |
| I-03 | VERIFIED | Standalone SMS unavailable falls back to an internal note. | Preserved. | Inbox composer. | Unchanged. | Prior independent pass retained. | | |
| I-04 | VERIFIED | Three-lane Inbox remains. | Preserved. | Inbox workspace. | Unchanged. | Prior independent pass retained. Recording check this closure still showed list, conversation, and shop context on desktop. | | No redesign. |
| I-05 | VERIFIED | Dirty checkouts must stay unused. | Preserved. | Core `feature/canned-jobs-phase-1b`. SaaS `feat/phone-system-management`. | | | | |
| I-06 | OPEN | Live SHA and production counts were not readable through the diagnostics identity. | Same H-06 gate change. | Production `165.22.174.183`. | Not installed. | Exit 126. | No live SHA was collected. | Owner diagnostics approval. |

## Path classification

Documented in `docs/communications/evidence/communications-path-classification-2026-12-20.md`.

Customer conversation paths write Core history. Authentication codes, consent keywords other than HELP, TwiML protocol replies, staff inspection notices, advisor escalations, and document email stay off the Inbox rewrite path. HELP inbound is stored. An appointment hours-before reminder is no longer dropped as a replay of the day-before reminder. Document email records history with `applyPosture: false`.

Silent-loss corrections in `6216bb80`:

- `AppointmentSmsDelivery` appends `:day_before` or `:hours_before`.
- `ConversationRecorder::recordRepairOrderEmail` and `DocumentEmailDelivery` pass `applyPosture: false`.

## H-08 contradiction

`ConversationPosture` records the approved workflow: a staff send assigns the owner and does not move the thread to Waiting. Waiting means staff explicitly marked the thread as waiting on the customer. A later customer response already returns the conversation to Waiting on Shop.

`docs/communications/ark-conversations-h0-floor-validation-v1.md` expects an advisor reply to show Waiting on Customer.

This workstream did not change that workflow.

## Historical reconciliation

Non-production rehearsal is `HostedTranscriptImportTest` on the clean pin. Dry-run counts and writes nothing. Apply imports once by provider id. A second import imports zero. Attachment bytes, original timestamps, delivery status, customer association, and Core show/fetch reads are preserved. Import does not rewrite live Waiting posture. Transcript tables do not store call recordings.

Fallbacks may be retired only after every hosted shop has a dry-run, an authorized apply, Core reads of those provider ids, a second import that adds nothing, and a separate owner authorization to remove the fallbacks. Production `--apply` was not run.

## Password harness

`HostedMailShopSettingsTest` previously called `OpenShop` with an owner password. `packages/ark-shop/src/Hosted/OpenShop.php` rejects an owner password. That is the application rule. The failure was a fixture defect. The published test opens each shop with an activation token and no password. The authentication rule was not changed. The clean rerun passed.

## Owner actions

1. Resolve H-08: keep explicit staff Waiting, or adopt the floor-validation Waiting-on-Customer reply.
2. Review and, if approved, install the H-06 checklist in `review-artifacts/communications-h06-diagnostics-2026-12-20/`. Then run the read-only `communications lugsnplugs.arksms.com` operation.
3. On staging `157.230.172.143`, restore the existing `cursor-comms` public key `SHA256:Gf8Ts4twmgqBPXA7qJVQcfDZKRrgU0lM92UC6ohw06A` in `/home/cursor-comms/.ssh/authorized_keys`. Keep any forced-command restriction. Do not rotate the key.
4. Authorize staging deployment before any hosted timing measurement.
5. Restore GitHub billing so SaaS `phpunit-sites` and `phpunit-shop-archive` can start.
6. Authorize production transcript import separately. Do not retire historical fallbacks before the retirement conditions above.
7. Commission the independent confirmation. Do not treat this ledger as PASS.

## Staging readiness

The combined candidate is published and cleanly installable. Staging is not ready. The existing diagnostics key is refused, and staging deployment is not authorized.

## Production migration prerequisites

- Independent confirmation of this candidate
- Owner resolution of H-08
- Approved read-only production diagnostics and H-06 counts
- Authorized staging deployment and hosted timing
- Separate authorization before transcript import `--apply`
- Fallback retirement only after reconciliation
- No production deploy from this workstream

Release state remains PR OPEN. This ledger does not declare release readiness.
