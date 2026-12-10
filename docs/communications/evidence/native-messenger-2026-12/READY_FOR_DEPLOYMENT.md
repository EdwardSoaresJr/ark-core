# Native Messenger — release preparation (no deploy)

Prepared for LugsNPlugs early-access acceptance after Core + Stancl PRs merge and Meta app configuration. **Do not cut over without owner authorization.**

## Repositories

| Repo | Branch | Commit | PR | Role |
| --- | --- | --- | --- | --- |
| ark-core | `feat/native-messenger-channel` | `d96e646eb6ca88204a467602c6ae64dd41e3dc3f` | [#364](https://github.com/EdwardSoaresJr/ark-core/pull/364) | Transport contract, Page+PSID identity, 24h window |
| ark-stancl | `feat/native-messenger-channel` | `01fb15da7a64dfea8f64a699ae50766b18b3b1c5` | [#527](https://github.com/EdwardSoaresJr/ark-stancl/pull/527) | Central registry, OAuth, webhooks, Graph, Connect UI, feature gate |

Stancl must pin `ark/core` to the **merged** Core SHA (no local symlink). Packaging verification without that pin will not see `OutboundMessengerTransport`. A follow-up Stancl pin PR is required after Core #364 merges.

## Additive migrations

| Location | Migration | Effect |
| --- | --- | --- |
| Core (tenant DB) | `2026_12_10_120000_add_messenger_page_id_to_customers.php` | Nullable `customers.messenger_page_id` + index |
| Stancl (central DB) | `2026_12_09_190000_create_shop_messenger_tables.php` | `shop_messenger_pages`, `shop_messenger_oauth_states` |

Shops on the previous release keep working: columns/tables are additive; Messenger stays off until env + shop activation.

## Environment (central / landlord only)

```bash
META_MESSENGER_APP_ID=
META_MESSENGER_APP_SECRET=
META_MESSENGER_CONFIG_ID=
META_MESSENGER_VERIFY_TOKEN=
META_MESSENGER_GRAPH_VERSION=v27.0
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

## Unimplemented / deferred vs original plan

| Requirement | Status |
| --- | --- |
| Delivery / read receipt UI updates | Webhook fields subscribed; events currently ignored (no status projection) |
| Outbound Messenger attachments | Refused at Graph delivery (inbound attachment download exists) |
| Data-deletion callback | Returns confirmation URL/code; does not purge tenant Messenger history yet |
| Human Agent 7-day replies | Prepared in Core; env-gated off; Graph MESSAGE_TAG path not live |
| Policy message tags as Composer reopen | Intentionally refused |
| Multi-Page per shop | One Page per shop (v1) |

## Performance

No Graph calls on Inbox list/thread/context. Identity and window use local DB only. Baseline Communications performance posture preserved.

## Acceptance gate (after authorized deploy + Meta setup)

LugsNPlugs: Connect → authorize Page → inbound → ARK reply → Facebook receive → native Inbox echo → customer association → disconnect/reconnect same Page.

## Owner Meta first action

See interactive guidance in the release response: create or open the single ARK **Business** type Meta app (do not paste secrets into chat).
