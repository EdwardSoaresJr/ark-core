# Focused send-path failure classification

Evidence from the remediation Core and SaaS worktrees on 2026-12-19/20. This is not the full Communications suite classification. Independent re-audit has not verified this record.

| Test | Observed failure | Classification | Evidence |
| --- | --- | --- | --- |
| `SendPaymentLinkTest` SMS cases | HTTP 200, `message_id` null, fake transport unused | Refactor regression in test expectation after delivery authority change | Earlier hosted posture enabled platform send. Tests now follow the Core lifecycle. Focused rerun passed. |
| `SendDepositRequestTest` SMS cases | Same pattern | Refactor regression in test expectation after delivery authority change | Same correction. Focused rerun passed. |
| `SendEstimateLinkTest` failed text | Expected 0 messages, got 1 | Durable lifecycle change | Persist-before-send keeps a failed outbound intent. Test asserts failed delivery status and stable key. Focused rerun passed. |
| `ConversationQuickReplyTest` hub affordance | `Attach Picture?` absent | Test infrastructure defect | Composer attach control renders only when SMS is ready. Binding the fake made the existing assertion pass. |
| `OutboundSmsVisibilityTest` hub SID | Expected `SMoutboundhub`, got `SMfake0001` | Test infrastructure defect | Test called `bindFakeOutboundSms()` with the default SID and asserted a different SID. |
| `CommunicationsWorkspaceSprintTest` website lead cases | `public.leads.store` 404 | Confirmed pre-existing application or fixture defect, outside delivery authority | `LeadThanksProjectionTest` also 404s. |
| `CommunicationsWorkspaceSprintTest` conversation payment | 422 | Confirmed pre-existing fixture defect | Customer portal payments are not enabled. |
| Package `ShopTextingCoreTest` disabled send | Missing-key refusal before disabled-mode refusal | Test expectation lagged the required idempotency key | Test now supplies a key and still asserts disabled mode and missing entitlement send nothing. |
| Package `ShopTextingCoreTest` record mode | One Core message, expected zero | Durable intent is not customer contact | Record mode now leaves a failed Core intent with no provider id and no transcript row. |
| Package `ManagedTextingActivationTest` managed send | StatusCallback absent | Hosted transport froze the callback before routes existed | Callback is resolved at send time. Managed send rerun passed and still posts from the shop number. |
| Package `InboundTextingRegressionTest` ordinary inbound | `contact_address` `customer:1` | Current Core customer-hub identity | Matched inbound already records on `customer:{id}` on baseline Core. Participant still owns the customer. |
| Package `VoicemailPlaybackTest` inbox card | Retired call-audio class | Test expectation lagged current Core call markup | Assertion now matches the current Core voicemail player. Call library still plays without calling Twilio. |
| Package `ByoProvidersEnterpriseTest` | `tenant()` undefined in Core Pest | Harness mismatch | Those cases need the SaaS runtime. They were not treated as Core Inbox proof. |
| Package `CallRecordingBytesMigrationTest` | Skipped | Missing disposable MySQL flag | Skip remains. `ARK_TEST_MYSQL` was not set. |
| `CustomerHubEmailReplyFromSmsThreadTest` | Hub email missing after SMS-thread reload | Relationship timeline scoped to the phone endpoint only | Known-customer threads now load the customer relationship history. Hosted rerun passed. |
| `PublicCoreCommercialBoundaryTest` | `api.twilio.com` in Twilio leftovers | M-08 remaining boundary defect | Baseline Core already contained those URLs. The test was not weakened. Latest isolated rerun on Core pin target `ad4910e3`: 2 tests, 1 passed, 1 failed. |
| Package `HostedMailShopSettingsTest` | `A shop owner password is not accepted here.` | Pre-existing harness mismatch, outside this communications candidate | Baseline SaaS `OpenShop` already rejects an owner password, and the baseline test still supplies one. The remediation did not change either file. |
