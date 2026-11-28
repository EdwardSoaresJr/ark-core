# Sprint A — browser acceptance (local ark-core.test)

Date: 2026-11-28

## Results

| Check | Result |
| --- | --- |
| Inbox Compose → New Message compose workflow | PASS (Compose is a link to `/app/communications/compose`; page shows SMS/Email + Open conversation) |
| Compose does not open global Search | PASS |
| Needs / Waiting / Resolved lanes; no All pill | PASS |
| Context rail Customer / Conversation (State) / Vehicle & visit | PASS |
| RO context preserved on selected thread | PASS (#93 · 2021 Toyota Tacoma) |
| SMS composer availability without authorized transport | PASS (SMS tab disabled on standalone Core without Platform send / configured transport) |
| Calls & VM / History nav present | PASS (not exercised end-to-end in this pass) |
| No unexpected customer SMS sent | PASS (no send attempted) |

Screenshots: `screenshots/01-compose-new-message.png`, `screenshots/02-inbox-thread-context.png`.

Managed Platform delivery/consent equivalence covered by automated `CommunicationsSprintACorrectionsTest` (Http-faked Platform inbox).
