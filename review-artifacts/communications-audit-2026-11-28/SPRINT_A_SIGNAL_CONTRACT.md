# Sprint A — projection and signal contract

## Decision

Adapt `PlatformCommunicationsInboxProjection` to the existing canonical `CommunicationsWorkspaceSignals` contract. Do not build a second inbox or duplicate Shop consent/delivery business logic in Core.

## Signals restored on managed inbox

| Signal | Source on Platform inbox |
| --- | --- |
| Message delivery status | Platform message `delivery_status` / `error_code` (presented via `CommunicationsWorkspaceSignalPresenter`) |
| Consent / opt-out / unavailable | Bound `CommunicationsWorkspaceSignals::contactPermission` when a Core `Conversation` exists |
| Notices | `signals->notices()` on workspace |
| Live updates | `signals->liveEvents()` + poll signature includes signal signature and delivery status |
| Channel / send readiness | `CoreCommunicationsWorkspaceSignals::messagingReady()` (Platform send **or** configured `OutboundSmsTransport`; not consent) |
| Email reply URL | `signals->emailReplyUrl` when Core conversation exists |

## Explicit non-goals

- Do not invent delivery from successful queue submission.
- Do not enable SMS UI from Core Twilio env alone when Platform/transport is not ready.
- Do not expose restricted messaging actions because the frontend indicates availability.
- Core mirror is not used to fabricate Platform delivery rows; Platform status is authoritative for Platform events. Shop `MessageDeliveries` may enrich the hosted transcript before projection.

## Context / filters

- Retire unused Who / Turn / Next section payload from Platform projection.
- Context rail labels: Customer / Conversation / Vehicle & visit.
- Restore Conversation **State** (lane label) without clutter.
- `filter=all`: deep-link only; no redundant nav pill.
