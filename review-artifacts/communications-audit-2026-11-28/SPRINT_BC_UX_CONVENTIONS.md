# Communications Sprint B/C — UX conventions (proposal)

Status: design proposal only. Do not implement broad UX changes before owner visual approval.

Owner preference: Communications should behave like an advisor command center, not a generic email inbox. Keep RO-scoped quick actions. Resist full-screen-only flows.

## Product name

- One product name everywhere: **Communications**.
- Inbox is the workspace surface inside Communications, not a separate product.

## Attention model

- Clear separation between **Needs Attention** and other lanes (Waiting, Resolved).
- One understandable attention count (Needs Attention badge is the primary signal).
- `filter=all` remains a deep-link / test / deep navigation aid only — not a lane pill.

## Conversation list

- Dense list: who needs attention, last activity, lane/state, unread.
- Selecting a conversation shows: conversation, customer, associated vehicle, relevant RO.
- Preserve live updates without inventing delivery from queue acceptance.

## Composition

- Canonical composition workflow: Inbox Compose → `/app/communications/compose`, customer hub compose, RO quick reply.
- Sending must stay quick from RO and customer hub without forcing a full-screen experience.
- Delivery and consent status must remain visible beside the thread and in the context rail.
- Server-side messaging authorization and consent remain authoritative.

## Context rail

- Sections: **Customer**, **Conversation** (State / Owner / Follow-up), **Vehicle & visit**, Recent visits.
- Obsolete Who / Turn / Next section contract is retired; useful “State” restored under Conversation.
- Customer Hub / RO shortcuts must preserve conversation context.

## Settings

- Authorized staff (`settings.manage`) reach **Communication Controls** from Shop Settings and from Inbox actions when the hosted feature is enabled.

## Out of scope until approval

- Broad layout redesign, denser list visual treatment, attention-count rebranding, or removal of established call/voicemail/RO quick actions.
