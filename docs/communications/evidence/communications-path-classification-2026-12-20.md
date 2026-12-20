# Communications path classification

Closure workstream, 2026-12-20. This records the remaining paths named by the independent re-audit. It does not declare acceptance.

Customer conversation communications write Core conversation history. Other classes keep delivery, consent, security, or quarantine records and do not become Inbox messages.

| Path | Class | History | Tracking | Disposition |
| --- | --- | --- | --- | --- |
| Staff SMS, MMS, and email replies | Customer conversation | Core `ConversationMessage` before delivery | Delivery status on the Core row | Required |
| Ordinary inbound customer SMS | Customer conversation | Core conversation via hosted webhook or Core ingress | Provider message id | Required |
| HELP / INFO from a customer | Customer conversation plus carrier protocol reply | Inbound HELP is stored on the Core conversation. The TwiML `<Message>` reply is the carrier response, not a staff conversation message. | Consent ledger when enabled; webhook response | Silent-loss gap closed for the inbound text |
| STOP / START and other consent keywords | Authentication and consent | Intentionally omitted from the conversation timeline | Customer consent status and `SmsOptOut` / opt-in events | Intentional exception. Existing tests require no timeline pollution. |
| TwiML `<Message>` keyword replies | Provider protocol response | Not a Core outbound row. Twilio delivers the webhook response. | HTTP webhook response | Intentional exception |
| Automatic directions reply to a customer text | Customer conversation | `ProcessMessageActionReplyAction` records a system outbound Core row before send | Stable action key | Required |
| Review-request SMS | Customer conversation | `SendReviewRequestSmsAction` uses the durable outbound conversation send | `review-request:{repairOrder}` | Required |
| Appointment confirmation, cancel, and reschedule SMS | Customer conversation | Recorded on the conversation before send | `appointment-sms:{id}:{action}`; reminders add `:day_before` or `:hours_before` so the second reminder is not treated as a replay | Required |
| Website lead confirmation SMS | Customer conversation | System outbound Core row before send | `website-lead-confirmation:{lead}` | Required |
| Missed-call rescue SMS | Customer conversation | System outbound Core row before send | `missed-call-rescue:{session}` | Required |
| Appointment confirmation email | Customer conversation | Recorded on the conversation | `appointment-{id}-confirmation` | Required, previously verified |
| Portal sign-in code and phone verification SMS | Authentication and security | Not written to the customer Inbox | Stable idempotency keys `portal-challenge:{id}` and `phone-verification:{phone}:{hash}`; hosted delivery still meters usage | Intentional exception. These are identity messages, not conversation turns. Codes are not stored in Inbox history. |
| Estimate, invoice, statement, and document email | Transactional | Document delivery records, not Inbox rewrites | Existing mail keys | Intentional exception |
| Inspection walk-link SMS and email | Internal system notification | Sent to a staff phone or staff email, not the customer Inbox | `inspection-walk:{repairOrder}:{user}:{url}` | Intentional exception |
| Advisor escalation SMS | Internal system notification | Sent to advisor phones | `comms-escalation:{kind}:{reference}:{advisor}` | Intentional exception |
| Unrouted inbound texts | Not this shop's conversation | Quarantined in `saas_text_unrouted` | Reason, MessageSid, and shop identity. The unrouted listing shortens bodies. | Not silent loss. The text is kept outside the Inbox because it is not this shop's conversation. |
| Historical `saas_text_*` reads | Compatibility fallback | Readable until import covers the provider id | Transcript tables | Temporary. Import copies attachments, timestamps, delivery status, and participant links into Core. |
| Hosted send with an un-normalizable phone | Customer conversation send | Refused before pending history or provider send | Failure returned to the caller | Silent-loss gap closed |

## Historical fallback retirement

Fallback reads of `saas_text_threads` and `saas_text_messages` can be retired only after all of the following are true for every hosted shop:

1. A dry-run import reports the transcript counts.
2. An authorized apply imports every normalizable provider id once.
3. Core conversation reads return those provider ids, attachment bytes, delivery status, and original timestamps.
4. A second import imports zero additional messages.
5. A separate owner authorization removes the list, show, attachment, mark-read, and restricted-operations fallbacks.

Production import `--apply` was not run.

## H-08 workflow contradiction

The closure proposal says a meaningful staff reply should move an active conversation to Waiting, and a later customer reply should return it to the active shop turn.

Existing definitions disagree with each other:

- `ConversationPosture` records the current approved workflow: inbound customer activity sets Waiting on Shop. A staff send assigns the owner and does not move the thread to Waiting. Waiting means staff explicitly marked the thread as waiting on the customer.
- `CommunicationsActionInboxTest` requires that an outbound owner record does not close Needs attention. Explicit follow-up is what moves the lane to Waiting.
- Frozen conversation doctrine separates Status from Turn, and says advisors do not flip Turns manually. Turns are computed from authority.
- `docs/communications/ark-conversations-h0-floor-validation-v1.md` expects an advisor SMS reply after an inbound call to show Waiting on Customer, and a later customer text to show Waiting on Shop.

A later customer response already returns the conversation to Waiting on Shop through `ConversationPosture::recordInbound()`. The unresolved question is whether a staff reply should compute Waiting on Customer, or whether Waiting remains an explicit staff follow-up action.

This workstream does not change that workflow. Owner resolution is required before any Waiting transition is implemented.

## Recording associations

The hosted transcript tables store SMS bodies and attachments. They do not store call recordings. Recording bytes remain on `saas_call_recordings` and call sessions. The transcript import does not invent recording rows.
