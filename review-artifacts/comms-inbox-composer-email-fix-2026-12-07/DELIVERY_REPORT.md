# Communications Inbox — Composer Layout & Email Eligibility

Disposable owner review for two corrective defects. Synthetic fixtures only.

## Review environment

- URL: https://ark-comms-inbox-fix.test
- Login: `advisor@comms-inbox-fix.test` / `password`
- Operator PIN (if prompted): `1234`
- Long-history (composer overflow): `/app/communications/inbox?filter=all&conversation=1`
- Short-history control: `/app/communications/inbox?filter=all&conversation=2`
- Local email replies simulated when `COMMS_INBOX_FIX_REVIEW=1` (never for hosted SaaS)

## Root causes

### Defect 1 — Composer clipped outside viewport

The thread card used `overflow-hidden` + `flex-fill` without being a column flex container. Long timelines grew the message list; the card clipped the composer so channel tabs remained visible while the input/Send controls were cut off.

### Defect 2 — Email disabled despite customer email

Three stacked issues:

1. **Core compose targets:** When a dedicated phone endpoint existed, the customer hub was skipped entirely, so a customer email on file never produced an Email compose target.
2. **Core phone-first endpoints:** Thread open used timeline-evidenced endpoints only, so email destinations missing from the loaded page window never appeared; `email_reply_url` also fell back to the phone conversation.
3. **Shop `emailReplyUrl`:** Returned a URL only for Email-surface conversations, even though `ConversationEmailReplies::send` already accepts Customer hubs. Platform projection also overwrote Core’s resolved email endpoint with the opened (often phone) conversation.

## Ownership

| Change | Repo |
| --- | --- |
| Thread flex layout / composer pin | ARK Core |
| Compose-target + blade eligibility + Platform email endpoint selection | ARK Core |
| `emailReplyUrl` for Customer hubs | ARK Shop (`ark-stancl`) |

## Implementation summary

**Core**

- Thread card: `d-flex flex-column`; composer `flex-shrink-0`; CSS pins header/composer and lets the timeline own overflow.
- Hub contributes Email when phone is already covered by a dedicated SMS endpoint.
- Customer-owned threads load full endpoints; ensure hub when customer has email.
- Email tab no longer disabled merely because the opened thread is SMS; destination choice mirrors SMS.
- Platform uses `email_conversation` for `email_reply_url`.

**Shop**

- `WorkspaceSignals::emailReplyUrl` allows Customer hubs with a valid customer email (aligned with send path).

## Verification

### Automated (Core)

`php bin/pest` on:

- `tests/Feature/Communications/InboxComposerLayoutAndEmailEligibilityTest.php`
- `tests/Feature/Communications/CommunicationsWorkspaceSignalsTest.php`
- `tests/Feature/Communications/UnifiedCustomerConversationProjectionTest.php`
- `tests/Feature/Communications/CustomerConversationContinuityWorkspaceTest.php`

Result: **31 passed**

### Automated (Shop)

`php vendor/bin/phpunit tests/Feature/WorkspaceSignalsTest.php --filter=email_replies`

Result: **OK (1 test, 19 assertions)**

### Visual (Chromium + WebKit)

See `screenshots/` and `visual-report.json`. Chromium desktop/mobile show Email enabled with Send email pinned for the long-history fixture. WebKit desktop/mobile report composer + email input/send visible after CSS rebuild.

## Remaining limitations / risks

- Full production enablement on LugsNPlugs needs **both** Core and Shop releases (Shop still owns managed email delivery).
- `COMMS_INBOX_FIX_REVIEW` is local-only; leave unset in hosted SaaS.
- Core without Shop still disables Email with “Email replies are not set up for this shop.” when no host signals provide a reply URL — that is correct.
- Do not merge/deploy until owner visual acceptance.
