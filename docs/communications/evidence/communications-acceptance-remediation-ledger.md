# Communications acceptance remediation ledger

**Status:** Final acceptance evidence is incomplete. Independent confirmation is pending. This ledger does not declare PASS.  
**Authority:** Owner final communications release acceptance workstream, 2026-12-20. The second independent acceptance audit returned FAIL. This workstream recorded the H-08 owner decision. It did not start another communications refactor.  
**Baseline Core:** `52a62486397727de6182bebb9b5a25e13f367039`  
**Baseline SaaS:** `1890a605ab7b6ae4f5a354ad01a084905769bba6`  
**Re-audit Core:** `ad4910e3e3044e257e7adbbb4edf62d109b68827`  
**Re-audit SaaS:** `8365fece025cfd2b8b2e2bbec5fe3b099ac9c4b4`  
**Published Core runtime:** `75fbe0cb44624631b3e14f46e303537c2f5503f8`  
**Core scan descendant:** `b03cb977a8215d2c54503094b6e1db60bb65a432` allowlists the H-08 fixture idempotency key. `git diff 75fbe0cb..b03cb977 -- app packages resources config routes` is empty.  
**Core ledger descendant:** docs-only commits after `b03cb977` record this ledger. They do not change `app`, `tests`, `packages`, `resources`, `config`, or `routes`. The SaaS pin stays on the runtime SHA.  
**Published SaaS:** `2ece5bd94e64d7f75f5b6bdcbb80fffc6409958f`  
**Published pin:** `75fbe0cb44624631b3e14f46e303537c2f5503f8`  
**SaaS lock sha256:** `bcc5d5bfff13e3e909203c67f5e7b2762df9558023fef5f115db438826111bde`  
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
| Prior published runtime | `6216bb802522fba1fa9285437e817957ec265204` | `7b05f472ca677c7ec9dee3173e88491489e27bc5` | `6216bb802522fba1fa9285437e817957ec265204` |
| H-08 runtime | `75fbe0cb44624631b3e14f46e303537c2f5503f8` | `2ece5bd94e64d7f75f5b6bdcbb80fffc6409958f` | `75fbe0cb44624631b3e14f46e303537c2f5503f8` |
| Scan descendant | `b03cb977a8215d2c54503094b6e1db60bb65a432` | unchanged | runtime pin unchanged |
| Ledger descendant | docs-only after `b03cb977` | unchanged | runtime pin unchanged |
| Production | Not authorized | Not authorized | Do not deploy from this workstream |

Core `75fbe0cb` keeps the `6216bb80` reminder-key and document-email corrections, and adds `applyPosture: false` on automated appointment reminder SMS.

## H-08 owner decision

Owner decision, 2026-12-20:

- Waiting on Customer remains an explicit staff workflow action.
- Sending an outbound message alone does not change conversation posture.
- An incoming customer reply reactivates a waiting conversation.
- Internal notes and automated communications do not alter posture.

`docs/communications/ark-conversations-h0-floor-validation-v1.md` now matches that decision.

Local verification on the Core worktree that produced `75fbe0cb`:

- `CommunicationsActionInboxTest` and `AppointmentSmsTest` on the worktree and on clean clone `/tmp/ark-core-comms-75fb`: 12 passed, 93 assertions.
- Related posture files: 14 passed, 71 assertions.
- Clean clone `PublicCoreCommercialBoundaryTest`: 2 passed, 25 assertions.
- Clean clone boundary script with `APP_ENV=testing`: exit 0, 1919 remaining.
- Browser fixture `127.0.0.1:8033` with `ARK_COMMS_CANONICAL_AUTHORITY=true`: staff SMS and an internal note left Waiting; explicit Waiting moved Phase 8801 to Waiting; a customer reply returned Phase 8801 to Needs attention. Unmatched phone `7195550000` also returned to Needs attention after the customer reply. The browser customer replies were ingested through `InboundSmsConversationIngress` because the fixture has no `TWILIO_AUTH_TOKEN`. No live customer form, verification code, or lead was submitted.

## Clean installation

Clean clones of the H-08 candidate:

| Check | Result |
| --- | --- |
| Core clone `/tmp/ark-core-comms-75fb` | `composer install` succeeded. HEAD `75fbe0cb44624631b3e14f46e303537c2f5503f8`. Lock sha256 `08102deda1cc8d41a2cc09cf325c3aa0e39762c172f6f8f0329345a5d0ac29f9`. |
| Core `composer validate` | Same pre-existing lock warning as the prior runtime. Install still succeeded. |
| SaaS clone `/tmp/ark-stancl-comms-2ece` | `composer install --prefer-source` succeeded after copying the prior clone `.env` and creating cache paths. HEAD `2ece5bd94e64d7f75f5b6bdcbb80fffc6409958f`. Lock sha256 `bcc5d5bfff13e3e909203c67f5e7b2762df9558023fef5f115db438826111bde`. |
| Installed Core | `vendor/ark/core` is `75fbe0cb44624631b3e14f46e303537c2f5503f8`. |
| SaaS `composer validate` | Lock is consistent. |
| Runtime binding | `VoiceCallApi` resolves to `Central\Shop\Communications\GovernedTwilioVoiceApi`. |
| Overlay | No vendor overlay, path substitution, or copied dependency was used as release evidence. |
| Prior Core clone `/tmp/ark-core-comms-6216` | Historical. HEAD `6216bb80`. |
| Prior SaaS clone `/tmp/ark-stancl-comms-7b05` | Historical. HEAD `7b05f472`, pin `6216bb80`. |

## Closure reruns

H-08 pin results below. They are not an independent acceptance audit.

| Suite | Result |
| --- | --- |
| Core Communications plus `CallRecordingPlaybackTest` on `/tmp/ark-core-comms-75fb` | 774 tests, 771 passed, 3 skipped, 4489 assertions. The 3 skips match the prior Puppeteer geometry skips. |
| `PublicCoreCommercialBoundaryTest` | 2 passed, 25 assertions |
| Boundary script with `APP_ENV=testing` route list | exit 0, 1919 remaining |
| Hosted SaaS communications, 18 files on `/tmp/ark-stancl-comms-2ece` | OK, 106 tests, 2217 assertions. |
| Package communications files listed below | 97 tests, 96 passed, 1 skipped, 684 assertions. The skip is the MySQL bytes case when `ARK_TEST_MYSQL` is unset. |
| `CallRecordingBytesMigrationTest` with isolated MySQL `127.0.0.1:13306` | 2 passed, 4 assertions. |
| Core GitHub checks on `b03cb977` | focused, security, targeted, lint, communications-boundary, package, and gitleaks passed. |
| SaaS GitHub `phpunit-sites` and `phpunit-shop-archive` on `2ece5bd9` | Jobs did not start. Annotation: recent account payments failed or the spending limit needs to be increased. |

Package files: `ManagedTextingActivationTest`, `ShopTextingCoreTest`, `InboundTextingRegressionTest`, `HostedTranscriptImportTest`, `ByoTextingInboxTest`, `HostedMailShopSettingsTest`, `CallRecordingBytesMigrationTest`.

## Findings

| ID | Status | Root cause | Corrective action | Repository and files | Candidate | Automated verification | Runtime verification | Remaining limitation |
| --- | --- | --- | --- | --- | --- | --- | --- | --- |
| H-01 | REMEDIATED | The re-audit candidate could not be installed from GitHub, and Core still contained Twilio send implementations. | Published the Core runtime and pinned it from SaaS through Composer. | Core PR 407. SaaS `composer.json`, `composer.lock`. | Prior pin `6216bb80`. H-08 pin `75fbe0cb` after the SaaS pin commit. | Prior clean installs. Hosted suite 106 tests, 2217 assertions on the prior pin. | Clean SaaS install of the prior pin resolved governed voice. | Historical `saas_text_*` reads remain until production reconciliation. Independent confirmation is pending. |
| H-02 | VERIFIED | Provider registration previously did not prove runtime delivery. | Preserved. No new provider was added. | Core provider delivery tests. | Unchanged runtime decision. | Prior independent pass retained. | Not re-exercised in a browser this workstream. | Test providers only. |
| H-03 | VERIFIED | Outbound SMS needed a durable row and a stable key before send. | Preserved. Appointment reminders use distinct keys so the second reminder is not treated as a replay. | `app/Ark/Operations/Appointments/AppointmentSmsDelivery.php` | `75fbe0cb` | Focused H-08 appointment test passed. | Not a production send. | Interrupt-after-accept classification remains as previously recorded. |
| H-04 | VERIFIED | Hosted email reply needed the Core reply contract. | Preserved. | SaaS email reply path. | Prior pin. | Hosted suite passed on the prior pin, including inbound email. | Hosted email reply was not browser-exercised on a hosted candidate. | Staging measurement is still unauthorized. |
| H-05 | VERIFIED | Local conversation loading had to stay under 500 ms. | Preserved. | Core Inbox read path. | Prior local measurement. | Prior independent local measurement retained. | Hosted timing was not remeasured. | Hosted timing is M-11. |
| H-06 | OPEN | `cursor-comms` authenticates, then the payment gate rejects `communications` with exit 126. | Prepared a read-only gate addition. Did not install it. Did not bypass it. | SaaS `review-artifacts/communications-h06-diagnostics-2026-12-20/` | Not installed. | Rechecked 2026-12-20: `communications lugsnplugs.arksms.com` returned `ark-saas-prod-payment-gate: communications is not allowed`, exit 126. | No production aggregates were collected. | Owner must approve and install the checklist operation. |
| H-07 | VERIFIED | Hosted communications suite had to pass on the combined candidate. | Re-ran the suite on the H-08 pin. | SaaS hosted communications tests. | SaaS `2ece5bd9`, pin `75fbe0cb`. | OK, 106 tests, 2217 assertions. | Recording playback is L-03. | GitHub sites and shop-archive jobs did not start. |
| H-08 | REMEDIATED | Floor-validation expected a staff reply to show Waiting on Customer. The owner kept explicit staff Waiting. Automated reminder SMS assigned an owner and changed `posture_changed_at`. | Floor-validation now matches the owner decision. Automated appointment reminders record with `applyPosture: false`. | `AppointmentSmsDelivery.php`. `ConversationRecorder.php`. `SendOutboundMessageAction.php`. Floor-validation and path classification. | `75fbe0cb` | H-08 inbox and appointment tests passed. Related posture tests passed. | Local browser fixture with canonical authority showed explicit Waiting, unchanged Waiting after note and staff SMS, and Needs attention after the customer reply. | Independent confirmation is pending. Hosted measurement is blocked. |
| H-09 | VERIFIED | Core communications suite had to pass. | Re-ran it on the clean H-08 candidate. | `tests/Feature/Communications`, `tests/Feature/Operations/CallRecordingPlaybackTest.php` | `75fbe0cb` | 771 passed, 3 skipped, 4489 assertions. | Local only. | Geometry skips are not playback proof. Playback is L-03. |
| H-10 | VERIFIED | Inbound email must mark seen only after a durable record. | Preserved. | Core receive path. | Unchanged decision. | Prior independent pass retained. | Not re-browsed. | |
| M-01 | VERIFIED | Email identity had to be stable. | Preserved. | `EmailMessageIdentity`. | Unchanged decision. | Prior independent pass retained. | | Dual-write remains for historical readers. |
| M-02 | VERIFIED | Reply attachments had to persist. | Preserved. Transcript import also copies attachment bytes. | Core attachment rows. SaaS `ImportHostedTextTranscript`. | Pin `75fbe0cb`. | Package communications suite passed, including `HostedTranscriptImportTest`. | | Production import was not applied. |
| M-03 | VERIFIED | Inbound email had to broadcast. | Preserved. | Core receive broadcast. | Unchanged decision. | Prior independent pass retained. | | |
| M-04 | VERIFIED | Website lead SMS had to use resolver readiness. | Preserved. | Lead confirmation send gate. | Unchanged decision. | Prior independent pass retained. | | |
| M-05 | VERIFIED | Appointment email had to record conversation history. | Preserved. Reminder SMS keys distinguish day-before and hours-before. Automated reminders do not alter posture. | `AppointmentSmsDelivery.php` | `75fbe0cb` | Appointment reminder posture test passed. | | |
| M-06 | VERIFIED | Mail readiness and local email timing. | Preserved. | Schema presence and Inbox reads. | Unchanged decision. | Prior independent pass retained. | | Hosted timing remains M-11. |
| M-07 | OPEN | Inbox projection remains unsplit. | No extraction. This workstream did not start a broad refactor. | Inbox presenter. | Unchanged. | Local timings previously stayed under the schema delay. | | Owner has not accepted leaving the presenter unsplit. |
| M-08 | REMEDIATED | Core `app/` contained working Twilio SMS and voice clients. | Removed those Core implementations. Hosted Twilio voice stays in ARK Shop. Standalone Core binds `NotConfiguredVoiceCallApi`. Compatibility webhook controllers remain. Live numbers and provider webhooks were not changed. | Core no longer contains `TwilioVoiceApi.php` or `TwilioOutboundSmsTransport.php`. SaaS `packages/ark-shop/src/Voice/TwilioVoiceApi.php`. `central/Providers/CommercialServiceProvider.php` binds `GovernedTwilioVoiceApi` in `boot()`. Core `app/Providers/AppServiceProvider.php` binds `NotConfiguredVoiceCallApi`. | `75fbe0cb`. | `PublicCoreCommercialBoundaryTest` passed on the clean H-08 clone. | Clean H-08 clone has no Core Twilio sender. Hosted `VoiceCallApi` resolves to `GovernedTwilioVoiceApi`. | Existing webhook URLs remain. No provider reconfiguration was required. |
| M-09 | VERIFIED | Platform Inbox must not become a second authority. | Preserved. `platformInbox()` stays false. | Managed communications gate. | Unchanged decision. | Prior independent pass retained. | | Platform presenter classes remain in the tree. |
| M-10 | VERIFIED | Unrouted inbound mail had to be quarantined. | Preserved. Unrouted inbound texts stay in `saas_text_unrouted`. | Hosted inbound routing. Path classification. | Pin `75fbe0cb`. | Hosted suite passed on the H-08 pin. | | |
| M-11 | OPEN | Hosted candidate timing was not measured. | Prepared the candidate. Did not deploy staging. | Staging host `157.230.172.143`. | Candidate is published. | No hosted p50 or p95. | Rechecked 2026-12-20: staging `cursor-comms` returned Permission denied (publickey). Offered key `SHA256:Gf8Ts4twmgqBPXA7qJVQcfDZKRrgU0lM92UC6ohw06A`. | Owner must restore that existing public key, then authorize staging deployment. |
| M-12 | VERIFIED | Allowlist wording had to match the delivery resolver. | Preserved. | Boundary allowlist comment. | Unchanged decision. | Boundary script exit 0 on the H-08 clone. | | |
| L-01 | VERIFIED | Mobile Inbox had to keep Archive and Spam reachable. | Preserved. | Inbox toolbar. | Unchanged layout. | Prior independent browser pass retained. | | |
| L-02 | VERIFIED | All list had to show the Email label. | Preserved. | Inbox list. | Unchanged layout. | Prior independent browser pass retained. | | |
| L-03 | REMEDIATED | The earlier fixture had no recording, so playback returned 404. | Used a non-customer 2-second 440 Hz fixture, 2827 bytes, `audio/mpeg`. | Local fixture only. Playback route `/app/telephony/call-sessions/{id}/recording`. | Prior runtime. The local server served the Core worktree. | `CallRecordingPlaybackTest` passed inside the H-08 Core suite. MySQL bytes upgrade passed on `127.0.0.1:13306` against the H-08 pin. | Advisor playback returned 200, `audio/mpeg`, ID3 bytes, duration 2 seconds, and the player advanced on desktop and a 390px viewport. Technician playback returned 403. Guest playback redirected to login. Missing recording returned 404 and showed no player. | Fixture is local and uncommitted. Independent confirmation is pending. |
| L-04 | VERIFIED | Alternate provider challenge. | Preserved. | Provider delivery tests. | Unchanged decision. | Prior independent pass retained. | | |
| L-05 | VERIFIED | Email reply requires an idempotency key. | Preserved. `CustomerOutboundMailTest` now supplies the required key. Authentication was not weakened. | Core outbound mail tests. | `b03cb977` | Security CI passed. | | |
| I-01 | VERIFIED | All list includes archived, call, and email rows. | Preserved. | Inbox list. | Unchanged. | Prior independent pass retained. | | |
| I-02 | VERIFIED | Standalone email composer fields. | Preserved. | Inbox composer. | Unchanged. | Prior independent pass retained. | | Hosted managed mail stays inactive until authorized. |
| I-03 | VERIFIED | Standalone SMS unavailable falls back to an internal note. | Preserved. | Inbox composer. | Unchanged. | Prior independent pass retained. | | |
| I-04 | VERIFIED | Three-lane Inbox remains. | Preserved. | Inbox workspace. | Unchanged. | Prior independent pass retained. H-08 browser check still showed list, conversation, and shop context on desktop. | | No redesign. |
| I-05 | VERIFIED | Dirty checkouts must stay unused. | Preserved. | Core `feature/canned-jobs-phase-1b`. SaaS `feat/phone-system-management`. | | | | |
| I-06 | OPEN | Live SHA and production counts were not readable through the diagnostics identity. | Same H-06 gate change. | Production `165.22.174.183`. | Not installed. | Exit 126. | No live SHA was collected. | Owner diagnostics approval. |

## Path classification

Documented in `docs/communications/evidence/communications-path-classification-2026-12-20.md`.

Customer conversation paths write Core history. Authentication codes, consent keywords other than HELP, TwiML protocol replies, staff inspection notices, advisor escalations, and document email stay off the Inbox rewrite path. HELP inbound is stored. An appointment hours-before reminder is no longer dropped as a replay of the day-before reminder. Document email records history with `applyPosture: false`. Automated appointment reminder SMS records history with `applyPosture: false`.

## Historical reconciliation

Non-production rehearsal is `HostedTranscriptImportTest` on the H-08 pin. Dry-run counts and writes nothing. Apply imports once by provider id. A second import imports zero. Attachment bytes, original timestamps, delivery status, customer association, and Core show/fetch reads are preserved. Import does not rewrite live Waiting posture. Transcript tables do not store call recordings.

Fallbacks may be retired only after every hosted shop has a dry-run, an authorized apply, Core reads of those provider ids, a second import that adds nothing, and a separate owner authorization to remove the fallbacks. Production `--apply` was not run.

## Password harness

`HostedMailShopSettingsTest` previously called `OpenShop` with an owner password. `packages/ark-shop/src/Hosted/OpenShop.php` rejects an owner password. That is the application rule. The failure was a fixture defect. The published test opens each shop with an activation token and no password. The authentication rule was not changed. The package suite on the H-08 pin passed, including `HostedMailShopSettingsTest`.

## Owner actions

1. Review and, if approved, install the H-06 checklist in `review-artifacts/communications-h06-diagnostics-2026-12-20/`. Then run the read-only `communications lugsnplugs.arksms.com` operation.
2. On staging `157.230.172.143`, restore the existing `cursor-comms` public key `SHA256:Gf8Ts4twmgqBPXA7qJVQcfDZKRrgU0lM92UC6ohw06A` in `/home/cursor-comms/.ssh/authorized_keys`. Keep any forced-command restriction. Do not rotate the key. Do not broaden access.
3. Restore GitHub billing so SaaS `phpunit-sites` and `phpunit-shop-archive` can start, then rerun those failed checks.
4. After that access is restored, authorize staging deployment of the exact combined candidate before any hosted timing measurement.
5. Authorize production transcript import separately. Do not retire historical fallbacks before the retirement conditions above.
6. Commission the independent confirmation. Do not treat this ledger as PASS.

## Staging readiness

The H-08 Core runtime is published. Staging is not ready. The existing diagnostics key is refused, production communications diagnostics remain blocked, GitHub billing still prevents the SaaS workflow jobs from starting, and staging deployment is not authorized.

## Production migration prerequisites

- Independent confirmation of this candidate
- Approved read-only production diagnostics and H-06 counts
- Restored restricted staging SSH
- Restored GitHub Actions billing and rerun of the failed SaaS checks
- Authorized staging deployment and hosted timing
- Separate authorization before transcript import `--apply`
- Fallback retirement only after reconciliation
- No production deploy from this workstream

Release state remains PR OPEN. This ledger does not declare release readiness.
