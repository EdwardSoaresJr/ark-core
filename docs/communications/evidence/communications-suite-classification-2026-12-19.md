# Communications suite classification

Core remediation worktree, 2026-12-19/20. Independent re-audit has not verified this record.

## Current suite

`PUPPETEER_NODE_MODULES` pointed at an existing Puppeteer install. Chrome and Node were present.

`PUPPETEER_NODE_MODULES="/Users/edwardsoares/Herd/ark-core/node_modules" php artisan test tests/Feature/Communications --compact`

Latest candidate rerun with Puppeteer, including `CallRecordingPlaybackTest`: 772 tests, 772 passed, 4497 assertions, 0 failed, 0 errors, 0 skipped. That run used the same Core tree later committed as `6ea0fa829ad8e86e2aceb6bc275cc40277d9ec43`.

Post-commit hosted evidence against that Core tree and SaaS pin `6ea0fa82`: hosted communications 106 tests, 2217 assertions, OK; package contracts 91 passed, 616 assertions; remaining package communications 69 passed, 1 skipped, 577 assertions. Boundary script exit 0, 1926 remaining.

Earlier remediation rerun of `tests/Feature/Communications` alone: 764 tests, 764 passed, 4412 assertions.

A rerun without Puppeteer recorded 764 tests, 761 passed, 3 skipped. Those three skips are the geometry cases below. They passed when Puppeteer was available.

The audit baseline was 748 tests, 686 passed, 38 failed, 6 errors, 18 skipped. The current directory contains additional tests written during remediation. Passing this suite is not independent verification.

## Audit failures and errors

The audit recorded that the same failure files also failed on `6d389619` and on audited Core `52a62486`. Pre-existing status did not make them acceptable. Each case below now passes in the remediation suite.

| Test | Classification | Root cause and correction |
| --- | --- | --- |
| Advisor nudge: mark handled for unhandled completed call | Confirmed pre-existing application defect | Completed inbound calls without `worked_at` did not open shop work, so Needs was empty. `CallSession::opensShopWork()` now includes those unhandled completed calls. Customer-surface threads also look up the call by conversation and customer. |
| Advisor nudge: call channel label | Confirmed pre-existing application defect | List presentation replaced `Call` with `Phone`. Call-latest rows keep `channel_label` `Call`. |
| Advisor nudge: dismissed nudge stays hidden | Confirmed pre-existing application defect | Dismiss posted `section=attention` and redirected with the old All default, so the follow-up assertion missed the Needs workspace. Attention redirects now return to Needs, and the test expects that URL. |
| Advisor nudge: missed call priority | Confirmed pre-existing application defect | Same missing nudge panel and call lookup as the completed-call case. Context rail again renders the existing nudge panel. |
| Attention tuning: SMS analysis draft | Confirmed pre-existing application defect | Customer-surface reply action was Mark read, so analysis drafts were skipped. Reply now uses the SMS composer when the thread can accept SMS. |
| Attention tuning: analysis insight panel | Confirmed pre-existing application defect | Insight lookup ignored customer-surface conversations. Lookup now includes conversation id, customer id, and SMS phone. |
| Attention tuning: dismissed mark handled reveals analysis | Confirmed pre-existing application defect | Same insight lookup and Needs redirect. |
| Waiting queue does not auto-open | Obsolete test expectation | Waiting no longer auto-opens a conversation. The empty state is the list with nothing selected. |
| Explicit open loads relationship workspace | Obsolete test expectation | “No current visit” and “Open conversation” live on the selected conversation chrome, not the empty Waiting workspace. |
| Shop communications readiness and coverage cases | Test infrastructure defect | Standalone Core hides phone provisioning unless hosted tenancy allows it. Hosted fixtures now enable that gate and SIP configuration. Standalone refusal remains the product rule. |
| Shop workstation, extension, device, MAC, and provisioning cases | Mix of pre-existing application defects and obsolete copy | Extension errors were not rendered. Name-only person add required a MAC. Device page hid idle status, omitted MAC, and exposed the SIP password in the projection body. Retired labels were updated to the current shop copy. |
| Handled call stays in inbox | Confirmed pre-existing application defect | Handled-call lookup did not follow the session conversation or customer conversation. |
| Inbound MMS image attachments | Confirmed pre-existing application defect plus obsolete markup | Unsigned webhook returned 401. After a signed post, Core recorded provider media without a stored file, and the thread rendered unpresented attachment metadata as unavailable. The webhook now records media metadata. The workspace renders a stored attachment through the authorized attachment route and does not expose the provider URL. Provider media retrieval remains on the hosted adapter. The assertion now checks the current Tabler image and the authorized URL. |
| Stations and phones Tabler shell | Test infrastructure defect | Same hosted phone fixture requirement as the shop workspace cases. |
| Website lead needs attention and intake cases | Test infrastructure defect | Public leads require a published localhost website and a valid form render stamp. Missing stamp was treated as spam. |
| Advisor reply keeps Needs attention | Confirmed expected posture, previously failing for fixture/send setup | Staff send assigns the owner and does not auto-move the thread to Waiting. |
| Customer inbound SMS returns to Needs | Confirmed pre-existing application defect | A reply with different wording opened a second SMS lead. An open lead on the thread now owns the reply. |
| Lead selection redirects to conversation | Confirmed pre-existing application defect | Same website publication and stamp fixture. |
| Estimate and payment from conversation | Test infrastructure defect | Payment fixture now connects platform payments without switching SMS authority, and fakes payments plus Twilio. |
| Discovered device assign cases | Test infrastructure defect | Hosted phone fixtures were missing. |
| Shop assign extension first contact | Obsolete test expectation | First-contact readiness says “Extension assigned”. The assertion now checks that Assign extension is absent. |
| Native email provider stays unconfigured | Refactor regression, later removed | Scoped mail memoization made Phase A readiness fail only on the remediation tree. Memoization was removed. |

Shop workspace errors on the earlier remediation rerun were missing device rows or missing SIP registrar configuration after standalone provisioning refused the write. Those hosted fixtures now pass.

## Remediation-only failures also closed

These failed on the remediation tree before the full suite went green. They were not in the audit’s 38.

| Test | Classification | Correction |
| --- | --- | --- |
| Hosted repair-order send and missed-call rescue | Refactor regression in test expectation | Platform send is the selected authority. Tests assert the platform post and no second Core SMS row. |
| Mark call handled redirect | Obsolete test expectation after attention redirect change | Attention mark-handled returns to Needs. |
| Person name-only add redirect | Obsolete test expectation | Successful store without a workstation returns to shop communications. |
| Reopen from attention section | Obsolete test expectation | Reopen sets shop turn. Attention reopen returns to Needs. The live work form still posts the current filter. |

## Skips

| Tests | Classification | Disposition |
| --- | --- | --- |
| 15 `CommunicationWorkboardTest` cases | Obsolete test expectation | The workboard page redirects to Needs. The cases were rewritten to signed inbound SMS, Needs attention, current Check In, and the remaining projection/fragment/nav-pressure contracts. They now run and pass. |
| 3 `InboxComposerLayoutGeometryTest` cases | Environment-dependent test | They skip when Puppeteer is absent from the worktree. With `PUPPETEER_NODE_MODULES` set, all three ran and passed. |
| MySQL concurrency | Environment-dependent when MySQL is absent | `CustomerConversationConcurrencyTest` ran in the green suite against local MySQL. |

## Remaining limits

- This is the remediation author’s rerun, not the independent re-audit.
- Hosted SaaS communications suites were not re-run in this classification.
- Geometry depends on Puppeteer being available to the test process.
