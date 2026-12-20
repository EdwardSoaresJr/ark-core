# Communications acceptance remediation ledger

**Status:** Open. Stopped at the independent re-audit gate. Independent re-audit has not run.  
**Authority:** Owner workstream 2026-12-19, after the independent communications acceptance audit returned FAIL.  
**Baseline Core:** `52a62486397727de6182bebb9b5a25e13f367039`  
**Baseline SaaS:** `1890a605ab7b6ae4f5a354ad01a084905769bba6`  
**Baseline SaaS Core pin:** `6d389619b79837d077dbe86a3fef4d369016c2cf`  
**Candidate Core implementation:** `6ea0fa829ad8e86e2aceb6bc275cc40277d9ec43`  
**Candidate Core pin target:** `ad4910e3e3044e257e7adbbb4edf62d109b68827`  
**Candidate SaaS implementation:** `16eb70f5216907a532ba546b3dcc49c793d9f912`  
**Candidate SaaS pin commit:** `8365fece025cfd2b8b2e2bbec5fe3b099ac9c4b4`  
**Candidate pin:** `ad4910e3e3044e257e7adbbb4edf62d109b68827`  
**Worktrees:** Core `feat/comms-architecture-remediation` from the audited Core SHA. SaaS `feat/comms-architecture-remediation` from the audited SaaS SHA. Dirty checkouts were not used as source.  
**Publication:** The Core candidate is not published. A GitHub Composer install cannot fetch `ad4910e3` until that commit is published. Local combined testing used a vendor overlay of that Core tree.  
**Ledger note:** The commit that records these final pin SHAs and the exact combined rerun is a later docs-only Core commit. It does not change the pinned runtime.  
**Architecture:** Not declared complete. Historical hosted transcript reads remain a compatibility fallback until import. Core Twilio leftovers remain. Production history was not read. A connected Platform install may still deliver through `PlatformOutboundSmsTransport`; conversation history for that send is the Core row.

This ledger tracks every finding from the independent acceptance audit. An implementation description is not verification. `VERIFIED` requires independent evidence. `ACCEPTED RISK` requires explicit owner approval.

Allowed final statuses: `OPEN`, `REMEDIATED`, `VERIFIED`, `ACCEPTED RISK`, `NOT APPLICABLE`.

## Sequencing

| Step | Core | SaaS | Pin |
| --- | --- | --- | --- |
| Baseline | `52a62486` | `1890a605` | Keep `6d389619` until a candidate Core SHA exists and hosted email/SMS contracts are aligned |
| Candidate | `ad4910e3e3044e257e7adbbb4edf62d109b68827` | `8365fece025cfd2b8b2e2bbec5fe3b099ac9c4b4` | Advanced to `ad4910e3e3044e257e7adbbb4edf62d109b68827` after local compatibility passed |
| Production | Not authorized | Not authorized | Do not deploy from this workstream |

## Findings

Each finding starts `OPEN`. Root cause, correction, tests, and runtime evidence are filled as work proceeds.

| ID | Severity | Status | Original evidence | Root cause | Correction | Repo / files | PR | Tests | Runtime | Limits |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| H-01 | High | REMEDIATED | Phase B remaining; SaaS pin `6d389619`; PR 527 open | Hosted SMS, voice, and email were not adapted onto the Core contracts | Hosted shops set `communications_authority` false. Hosted SMS uses `HostedShopSmsTransport` behind the Core port. Hosted email replies use `ConversationEmailReplies` as `ConversationEmailReplySender`. Hosted inbound SMS records through Core ingress. The staff Inbox reads Core. | Core + SaaS | | Exact combined rerun against Core `ad4910e3` and SaaS `8365fece`: 106 tests, 2217 assertions, OK. Package contract rerun: 91 tests, 616 assertions. | Local hosted HTTP only | Independent re-audit has not verified. The unpublished Core SHA cannot be fetched by GitHub Composer until publication. |
| H-02 | High | REMEDIATED | Fake SMS provider made `channelConfigured` true while transport stayed unconfigured | Registry discovery was not the send authority | `CommunicationsDeliveryResolver` selects the last configured provider whose implementation can deliver. Platform send uses `PlatformOutboundSmsTransport`. Readiness and send share that resolver. Channel adapters do not send. | Core `CommunicationsDeliveryResolver`, `CommunicationChannelRegistry` | | `CommunicationsProviderDeliveryTest` passed in the Communications suite rerun | | Independent re-audit has not verified |
| H-03 | High | REMEDIATED | Platform-authority send could deliver without a Core conversation row | Platform transcript and Core mirror were competing conversation authorities | Decision: migrate conversation authority to Core. Do not enable the Core mirror to conceal a second Inbox. Core always records outbound and inbound conversation SMS. `platformInbox()` is retired. Platform send may remain a transport and still writes the Core row. Hosted client, booking, and held-release paths record Core before or with delivery. Historical transcript reads remain compatibility only. | Core gate, lifecycle, send paths; SaaS hosted client, booking, held texts, import | | `PlatformCommunicationsAuthorityTest`; package contract rerun 91 passed; remaining package communications 69 passed, 1 skipped | Local only | Historical `saas_text_*` read fallback remains until import. Production import was not run. Platform send remains a transport. Independent re-audit has not verified |
| H-04 | High | REMEDIATED | Core composer posts subject/cc/bcc/attachments; SaaS reply validates body only | Hosted reply controller lagged the Core composer. Shop footer rewrite also dropped Cc and Bcc. | SaaS reply accepts subject, Cc, Bcc, attachments, and a required key. `EntitledTransactionalMail` and `ShopTemplatedMailTransport` keep Cc and Bcc on the delivered message. | SaaS `EmailReplyController`, `ConversationEmailReplies`, `EntitledTransactionalMail`, `ShopTemplatedMailTransport` | | SaaS `InboundEmailTest` asserted Postmark Cc, Bcc, subject, attachment name, and stored metadata | Local hosted browser composer shows the same fields. No customer send. | Independent re-audit has not verified |
| H-05 | High | REMEDIATED | Email threads 1133.9 ms and 1564.4 ms locally | Repeated uncached `Schema::hasColumn` during mail readiness | Mail and mailbox readiness use `SchemaPresence`. Warm local fixture email threads measured 36.2 ms and 38.6 ms. | Core `InstallationMailConfiguration`, `InstallationImapConfiguration`, `ShopSettings` | | Local fixture remeasure recorded in `communications-remediation-performance-2026-12-19.md` | Local SQLite HTTP only | Hosted p50 was not remeasured. Independent re-audit has not verified |
| H-06 | High | OPEN | Audit used local fixtures only | Production history and billing were outside authorized audit scope | No production records were read. Required read-only aggregates are listed in `communications-data-integrity-remaining-2026-12-19.md`, including hosted transcript versus Core counts. | | | Local transcript import test passed | | Needs owner-authorized read-only production evidence. Do not import production history without a separate write authorization |
| H-07 | High | REMEDIATED | RecordingDurabilityTest pending; MessageDeliveryTest cost `observed` | Earlier MessageDelivery errors were a missing stable send key. Default 256M exhausted on the 20 MB archive. | No pricing change. Focused SaaS rerun used `memory_limit=2048M`. Cost status remains the documented commercial behavior. | SaaS `MessageDeliveryTest`, `RecordingDurabilityTest` | | SaaS focused rerun: 35 tests, 542 assertions, OK | | Independent re-audit has not verified. Playback 404 remains L-03 |
| H-08 | High | REMEDIATED | Staff outbound does not store Waiting; SaaS comment disagrees | Audit expected auto-Waiting; approved posture does not | `ConversationPosture` keeps the approved rule: inbound waits on the shop; staff send assigns the owner and does not move the thread to Waiting. SaaS email reply comment matches that rule. | Core `ConversationPosture`; SaaS `ConversationEmailReplies` | | `NativeInboxEmailReplyTest` asserts staff send does not set Waiting on the customer; SaaS inbound reply returns the thread to shop | Local Inbox still shows Needs attention after customer inbound | Independent re-audit has not verified |
| H-09 | High | REMEDIATED | Core Communications suite 38 failed, 6 errors, 18 skipped | Pre-existing Inbox, fixture, hosted-phone, and skip defects were left unclassified | Each audit failure, error, and skip is classified. Geometry skips when Puppeteer is absent. | Core tests and Inbox presentation | | Communications plus call playback with Puppeteer: 772 passed, 0 failed, 0 skipped, 4497 assertions | | Independent re-audit has not verified. Hosted suites are separate. `PublicCoreCommercialBoundaryTest` still fails under M-08. |
| H-10 | High | REMEDIATED | IMAP marks seen after `record()` including null | Seen was treated as processing complete | Fetch marks seen only when `InboundEmailRecordResult::mayMarkSeen()`. | Core `FetchInstallationInboxCommand`, `RecordInboundConversationEmail`, `InboundEmailRecordResult` | | `NativeInboxEmailReceiveTest` | | Independent re-audit has not verified |
| M-01 | Medium | REMEDIATED | Core writes `message_id` and `email_message_id`; SaaS threads on `email_message_id` | Duplicate email identity keys | Reads use `EmailMessageIdentity`, preferring `email_message_id` and falling back to historical `message_id`. New writes still store both keys so historical readers keep working. | Core `EmailMessageIdentity` | | `NativeInboxEmailReceiveTest` | | Dual-write remains until historical readers are gone. Independent re-audit has not verified |
| M-02 | Medium | REMEDIATED | Native sent attachments stored as filename/mime only | Outbound files were not persisted | Native and hosted replies persist attachment rows and local files. | Core `SendNativeConversationEmailReply`; SaaS `ConversationEmailReplies` | | `NativeInboxEmailReplyTest`; SaaS `InboundEmailTest` | | Independent re-audit has not verified |
| M-03 | Medium | REMEDIATED | Inbound IMAP record does not broadcast | Receive path omitted the existing broadcaster | Successful inbound recording broadcasts `ConversationMessageReceived`. | Core `RecordInboundConversationEmail` | | `NativeInboxEmailReceiveTest` asserts the event | | Independent re-audit has not verified |
| M-04 | Medium | REMEDIATED | Website lead SMS gates on `twilioConfigured()` | Provider-specific readiness outside the send port | Lead confirmation uses resolver `smsReady()`. Remaining `twilioConfigured()` calls are telephony adapter internals, not Inbox send readiness. | Core `SendWebsiteLeadConfirmationAction` | | `WebsiteLeadConfirmationTest` in earlier focused rerun | | Independent re-audit has not verified |
| M-05 | Medium | REMEDIATED | Appointment email is not recorded on the conversation | Appointment mail stayed outside conversation history | Appointment confirmation records one conversation email with a stable key. Other transactional notices stay outside Inbox conversion. | Core `AppointmentEmailDelivery` | | `AppointmentEmailConversationTest` | | Independent re-audit has not verified |
| M-06 | Medium | REMEDIATED | Schema checks on the Inbox path | Repeated schema inspection | Inbox mail readiness uses `SchemaPresence`. | Core `SchemaPresence` | | Local email thread remeasure | | Independent re-audit has not verified |
| M-07 | Medium | REMEDIATED | Projection grew from 3680 to 3785 lines | Presentation responsibilities accumulated | Accounted. Projection is 3829 lines. The measured email delay was schema inspection, not a missing class split. No extraction was made solely to reduce file size. | Core `CommunicationsWorkspaceProjection` | | Local fixture remeasure | Local SQLite only | Extract only if a later change shows a maintainability or performance gain |
| M-08 | Medium | OPEN | Core still binds Twilio send and webhook routes | Managed leftovers remain in standalone Core | Accounted, not extracted. Hosted numbers still call Core Twilio webhook URLs. Changing those URLs would require provider reconfiguration, which is not authorized. `TwilioVoiceApi` and `TwilioOutboundSmsTransport` still contain `api.twilio.com`. Standalone Core does not advertise SMS. | Core routes and provider | | `PublicCoreCommercialBoundaryTest` fails on those two files. Baseline Core already contained the URLs. The test was not weakened. Boundary script exit 0, 1926 remaining. | | Boundary extraction remains. Competing Twilio leftovers are a remaining limitation |
| M-09 | Medium | REMEDIATED | `platformInbox()` uses a second presenter | Hosted and platform list paths diverged | Live second presenter is retired. `platformInbox()` always returns false, so staff Inbox, fragment, and platform SMS timeline reads use Core. Platform presenter classes remain in the tree and are unreachable while that gate is false. | Core workspace controllers | | Authority and Byo inbox tests assert `platformInbox()` false | | Classes remain until a later extraction. Independent re-audit has not verified |
| M-10 | Medium | REMEDIATED | Unknown hosted inbound mail returns 200 and keeps envelope only | Unrouted mail is acknowledged without a recoverable body | Unrouted and not-activated mail is quarantined encrypted, logged, and not written into a shop. | SaaS `InboundMailWebhookController` | | SaaS `InboundEmailTest`, `CommunicationsActivationTest` | | Independent re-audit has not verified |
| M-11 | Medium | OPEN | Hosted performance was not remeasured | No hosted candidate runtime | Accounted. Hosted p50 was not remeasured. Production was not used. Local SQLite timings are not hosted proof. | SaaS | | | | Needs a hosted candidate remeasure outside production, or an owner-authorized read-only hosted timing |
| M-12 | Medium | REMEDIATED | Allowlist comment still describes the old SMS readiness rule | Boundary script lagged the registry | Allowlist comment now says `messagingReady()` presents the selected delivery provider. | Core `assert-no-communications.php` | | `CommunicationsBoundaryTest` passed | | Independent re-audit has not verified |
| L-01 | Low | REMEDIATED | Mobile Archive and Spam chips overflow | Archive and Spam sat outside the scrolling toolbar | Those folder actions now sit in the scrolling toolbar. | Core `section-nav.blade.php` | | `CommunicationsWorkspaceShellTest` | Local 390px browser: Archive and Spam were reachable by scrolling the toolbar and opened their folders | Independent re-audit has not verified |
| L-02 | Low | REMEDIATED | Vendor email row lacks an Email label | Unmatched email presentation | Unmatched email rows show the Email label. | Core Inbox list | | `NativeInboxEmailReceiveTest` | Local Inbox showed Email on `phaseb.vendor@example.test` | Independent re-audit has not verified |
| L-03 | Low | REMEDIATED | Call fixture has empty recording URL; playback 404 | Fixture has no recording | Accounted. Missing fixture recording is not a playback regression. `CallRecordingPlaybackTest` covers unavailable and playable Core playback. Package voicemail playback asserts the current Core player and does not call Twilio. | Recording playback | | `CallRecordingPlaybackTest` passed in the 772-test rerun. `VoicemailPlaybackTest` passed | Local browser playback of an empty fixture URL remains the missing-recording response | Browser playback of an available Core fixture recording is still unproven |
| L-04 | Low | REMEDIATED | Phase A fake provider test is discovery-only | Registration was not send substitution | Alternate SMS, email, and voice providers are resolved and exercised through application services and Inbox display. | Core `CommunicationsProviderDeliveryTest` | | Provider delivery tests | | Independent re-audit has not verified |
| L-05 | Low | REMEDIATED | Native email fallback key is minute-scoped | Missing composer key | Native and hosted email replies require a stable idempotency key. | Core `SendNativeConversationEmailReply`; SaaS reply controller | | `NativeInboxEmailReplyTest` rejects a missing key | | Independent re-audit has not verified |
| I-01 | Informational | OPEN | All and History completeness changes | Intended Phase A behavior | Preserve | Core Inbox | | | Local All list still shows archived, call, and email rows | |
| I-02 | Informational | OPEN | Standalone email send | Intended Phase A capability | Preserve | Core native email | | | Local composer shows Subject, Cc, Bcc, attachments | Hosted managed mail stays inactive until authorized |
| I-03 | Informational | OPEN | Standalone SMS remains unavailable | Honest unconfigured state | Preserve | Core composer | | | Local SMS thread showed SMS unavailable | |
| I-04 | Informational | OPEN | Three-lane layout preserved | Visual acceptance passed | Preserve | Inbox views | | | Local desktop Inbox still shows list, conversation, and shop context | No redesign |
| I-05 | Informational | OPEN | Dirty trees were not audit source | Active engineering work left in place | Preserve | Dirty Core and SaaS checkouts | | | Dirty Core remains `feature/canned-jobs-phase-1b`; dirty SaaS remains `feat/phone-system-management` | |
| I-06 | Informational | OPEN | Production docs name `5f41c129`; origin/main is `1890a605` | Live SHA was not re-read | | SaaS docs | | | | Needs authorized live read |

## Combined candidate evidence

Exact combined candidate: Core `ad4910e3e3044e257e7adbbb4edf62d109b68827`, SaaS `8365fece025cfd2b8b2e2bbec5fe3b099ac9c4b4`, pin `ad4910e3e3044e257e7adbbb4edf62d109b68827`. Local testing used a vendor overlay of that Core tree.

| Suite | Result |
| --- | --- |
| Core Communications plus `CallRecordingPlaybackTest` with Puppeteer on `ad4910e3` | 772 passed, 4497 assertions |
| Core boundary script | exit 0, 1926 remaining |
| Core `PublicCoreCommercialBoundaryTest` | 1 passed, 1 failed on leftover `api.twilio.com` |
| SaaS hosted communications on the exact pin | 106 passed, 2217 assertions |
| Package contracts `ManagedTextingActivationTest`, `ShopTextingCoreTest`, `InboundTextingRegressionTest`, `HostedTranscriptImportTest`, `ByoTextingInboxTest` | 91 passed, 616 assertions |
| Remaining package communications | 69 passed, 1 skipped, 577 assertions |
| Package `HostedMailShopSettingsTest` | Pre-existing password harness failure. Not a communications candidate regression. |

None of these results are independent verification.

## Owner decisions still open

- Production release
- Publishing the Core candidate so a hosted Composer install can fetch the advanced pin
- Hosted inbound email or Inbox email-reply activation
- Owner-authorized historical transcript import
- Twilio leftover extraction and webhook URL change
- Messenger activation
- Any production DNS, mail routing, credential, or provider change
- Read-only production history and billing evidence
- Any `ACCEPTED RISK` status
