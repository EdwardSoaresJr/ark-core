# Native Messenger — release preparation (no deploy)

Prepared for LugsNPlugs early-access acceptance after Core merge + Stancl pin + Meta app configuration. **Do not cut over without owner authorization.**

## Repositories

| Repo | Branch | Commit | PR | Role |
| --- | --- | --- | --- | --- |
| ark-core | `main` | `2230c5fbfff85ae05b8445613493fa01cc371793` | [#364](https://github.com/EdwardSoaresJr/ark-core/pull/364) **MERGED** | Transport contract, Page+PSID identity, 24h window |
| ark-stancl | `feat/native-messenger-channel` | `fcd50993a4de2b73b6133b224d23e6035e591150` | [#527](https://github.com/EdwardSoaresJr/ark-stancl/pull/527) **OPEN** | Central registry, OAuth, webhooks, Graph, Connect UI, feature gate; Core pin to merge SHA |

Stancl pins packaged `ark/core` at the merged Core SHA (no local symlink). Validated with a real `vendor/ark/core` checkout and `MessengerHostedIntegrationTest` 13/13.

Published Core image: `ghcr.io/edwardsoaresjr/ark-core@sha256:05ef1fc4ce82d7ce19684a9e6533eeb7d8ec0084587cd4c148babbd441897394`.

## Additive migrations

| Location | Migration | Effect |
| --- | --- | --- |
| Core (tenant DB) | `2026_12_10_120000_add_messenger_page_id_to_customers.php` | Nullable `customers.messenger_page_id` + index |
| Stancl (central DB) | `2026_12_09_190000_create_shop_messenger_tables.php` | `shop_messenger_pages`, `shop_messenger_oauth_states` |
| Stancl (central DB) | `2026_12_10_100000_messenger_compliance_and_facebook_user.php` | Facebook ASID + data-deletion request status |
| Shop (tenant DB) | `2026_12_10_100000_create_saas_messenger_event_claims.php` | Atomic webhook mid / echo dedup claims |

Shops on the previous release keep working: columns/tables are additive; Messenger stays off until env + shop activation.

## Environment (central / landlord only)

```bash
META_MESSENGER_APP_ID=
META_MESSENGER_APP_SECRET=
META_MESSENGER_CONFIG_ID=
META_MESSENGER_VERIFY_TOKEN=
META_MESSENGER_GRAPH_VERSION=v21.0
META_MESSENGER_HUMAN_AGENT_ENABLED=false
ARK_SAAS_MESSENGER=true
```

Early access: after deploy, activate Facebook Messenger **only** for the LugsNPlugs tenant via Headquarters / `stancl:comms-activation` (existing CommunicationsActivation). Other shops must not be activated.

## Central routes (hosted runtime)

Must be reachable on the **central** landlord host (not shop vanity domains):

- `GET|POST /webhooks/meta/messenger`
- `GET /oauth/meta/messenger/callback`
- `POST /webhooks/meta/messenger/deauthorize`
- `POST /webhooks/meta/messenger/data-deletion`
- `GET /webhooks/meta/messenger/data-deletion/{code}`

Shop UI: `/app/settings/messenger` (404 unless `Communications::on('messenger')`).

## Rollback

1. Application: return to previous hosted image / release (Landlord shop-release rollback).
2. Feature: set `ARK_SAAS_MESSENGER=false` and/or deactivate the shop’s `messenger` Communications feature (immediate hide of Connect + transport).
3. Data: do **not** drop `messenger_page_id` or central registry rows as part of operational rollback; historical conversations remain.

## Status vs original plan

| Requirement | Status |
| --- | --- |
| Delivery / read receipt projection | Implemented via `saas_message_deliveries` + WorkspaceSignals |
| Outbound Messenger attachments | Implemented within existing channel Graph delivery |
| Data-deletion / deauthorize | Meta `signed_request` callbacks; credentials cleared; confirmation URL + persisted status |
| Human Agent 7-day replies | Prepared in Core; env-gated off; not live |
| Policy message tags as Composer reopen | Intentionally refused |
| Multi-Page per shop | One Page per shop (v1) |

## Performance

No Graph calls on Inbox list/thread/context. Identity and window use local DB only. Baseline Communications performance posture preserved.

## Acceptance gate (after authorized deploy + Meta setup)

LugsNPlugs: Connect → authorize Page → inbound → ARK reply → Facebook receive → native Inbox echo → customer association → disconnect/reconnect same Page.

## Owner Meta first action

See [meta-messenger-owner-setup.md](../../meta-messenger-owner-setup.md): create or open the single ARK **Business** type Meta app (do not paste secrets into chat).
