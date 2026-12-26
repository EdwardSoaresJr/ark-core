# Native Messenger — release preparation (no deploy)

Prepared for LugsNPlugs early-access acceptance after Meta app configuration and authorized cutover. **Do not cut over without owner authorization.**

## Repositories

| Repo | Branch | Commit | PR | Role |
| --- | --- | --- | --- | --- |
| ark-core | `main` | `2230c5fbfff85ae05b8445613493fa01cc371793` | [#364](https://github.com/EdwardSoaresJr/ark-core/pull/364) **MERGED** | Transport, Page+PSID, 24h window |
| ark-stancl | `feat/native-messenger-channel` | `df3956759bc4cb80d5f28ecee5cf2786e55125db` | [#527](https://github.com/EdwardSoaresJr/ark-stancl/pull/527) **OPEN** | Registry, OAuth, webhooks, Graph, Connect UI, Core pin, Graph v27.0 |

Published Core image: `ghcr.io/edwardsoaresjr/ark-core@sha256:05ef1fc4ce82d7ce19684a9e6533eeb7d8ec0084587cd4c148babbd441897394`.

Stancl merge blocked on GitHub Actions **billing** (empty-step failures). Local gates green. Do not bypass required checks.

## Additive migrations

| Location | Migration | Effect |
| --- | --- | --- |
| Core (tenant) | `2026_12_10_120000_add_messenger_page_id_to_customers.php` | `customers.messenger_page_id` |
| Stancl (central) | `2026_12_09_190000_create_shop_messenger_tables.php` | Page registry + OAuth states |
| Stancl (central) | `2026_12_10_100000_messenger_compliance_and_facebook_user.php` | ASID + data-deletion status |
| Shop (tenant) | `2026_12_10_100000_create_saas_messenger_event_claims.php` | Atomic webhook claims |

## Environment (central)

```bash
META_MESSENGER_APP_ID=
META_MESSENGER_APP_SECRET=
META_MESSENGER_CONFIG_ID=
META_MESSENGER_VERIFY_TOKEN=
META_MESSENGER_GRAPH_VERSION=v27.0
META_MESSENGER_HUMAN_AGENT_ENABLED=false
ARK_SAAS_MESSENGER=true
```

After deploy: activate `messenger` **only** for LugsNPlugs via CommunicationsActivation.

## Central routes

Must exist on `arksms.com` after Stancl cutover (currently 404 pre-deploy). See `RELEASE_ARTIFACTS.md`.

## Status vs plan

| Requirement | Status |
| --- | --- |
| Delivery / read receipts | Implemented (`saas_message_deliveries`) |
| Outbound attachments | Implemented |
| Deauth / data-deletion | `signed_request` + persisted status |
| Human Agent | Env-gated off |
| Live Meta app + LNP Connect acceptance | Blocked on owner Facebook login + deploy |

## ARKademy

Drafts for editorial review: `docs/communications/evidence/native-messenger-2026-12/arkademy-drafts/` and Learn blades in Core [#366](https://github.com/EdwardSoaresJr/ark-core/pull/366). Screenshots pending live acceptance.
