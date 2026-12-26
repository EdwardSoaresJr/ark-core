# Native Messenger — release artifacts (no production deploy)

## Core

| Field | Value |
| --- | --- |
| PR | https://github.com/EdwardSoaresJr/ark-core/pull/364 (**MERGED**) |
| Merge SHA | `2230c5fbfff85ae05b8445613493fa01cc371793` |
| GHCR image | `ghcr.io/edwardsoaresjr/ark-core@sha256:05ef1fc4ce82d7ce19684a9e6533eeb7d8ec0084587cd4c148babbd441897394` |
| GHCR tags | `2230c5fbfff8`, `2230c5fbfff85ae05b8445613493fa01cc371793` |
| Rollback image | previous LNP `ghcr.io/edwardsoaresjr/ark-core@sha256:…` from last healthy deploy |

Local gates: Messenger Pest suite green; `assert-no-communications` green. Focused CI regressions vs main were pre-existing website/RO panel label drifts (baselined).

## Stancl / Shop

| Field | Value |
| --- | --- |
| PR | https://github.com/EdwardSoaresJr/ark-stancl/pull/527 (**OPEN**) |
| Branch | `feat/native-messenger-channel` |
| Tip | `fcd50993a4de2b73b6133b224d23e6035e591150` |
| Core pin | `ark/core` `dev-pin` → `2230c5fbfff85ae05b8445613493fa01cc371793` (git source + zip dist; **not** a path symlink) |
| Packaged verification | `vendor/ark/core` is a real checkout at that SHA; `OutboundMessengerTransport` present; `MessengerHostedIntegrationTest` **13/13** (109 assertions) |

Hosted image for cutover (later): `ark-hosted` built from this Core pin per Landlord amd64 procedure. **Not built/deployed in this prep.**

### Governance Phase 1A CI

Triggered because `RealCopyPurge.php` changed. Multiple PR gate jobs (`Governance Phase 1A`, `Sites CMS release gate`, `Shop archive export gate`) fail in ~2s with **empty steps** and no runner assignment.

Annotation on failed check-run:

> The job was not started because recent account payments have failed or your spending limit needs to be increased.

Classification: **GitHub Actions billing / runner infrastructure**, not an application regression. Local Phase 1A governance filter (including `RealCopyPurgeTest`) is the applicable gate until Actions billing is restored.

## Additive migrations

1. Core tenant: `2026_12_10_120000_add_messenger_page_id_to_customers.php`
2. Stancl central: `2026_12_09_190000_create_shop_messenger_tables.php`
3. Stancl central: `2026_12_10_100000_messenger_compliance_and_facebook_user.php`
4. Shop tenant: `2026_12_10_100000_create_saas_messenger_event_claims.php`

## Environment (central)

```bash
META_MESSENGER_APP_ID=
META_MESSENGER_APP_SECRET=
META_MESSENGER_CONFIG_ID=
META_MESSENGER_VERIFY_TOKEN=
META_MESSENGER_GRAPH_VERSION=v21.0
META_MESSENGER_HUMAN_AGENT_ENABLED=false
ARK_SAAS_MESSENGER=true
```

Activate Communications feature `messenger` **only** for LugsNPlugs.

## Central URLs (landlord host)

- `GET|POST /webhooks/meta/messenger`
- `GET /oauth/meta/messenger/callback`
- `POST /webhooks/meta/messenger/deauthorize` (form `signed_request`)
- `POST /webhooks/meta/messenger/data-deletion` (form `signed_request`)
- `GET /webhooks/meta/messenger/data-deletion/{code}`

## Reliability / compliance completed in this prep

- Atomic inbound + outbound-echo dedup via `saas_messenger_event_claims` `insertOrIgnore` under concurrent webhooks
- Page connect/replace refuses another tenant’s existing Page subscription
- Meta `signed_request` deauthorize + data-deletion callbacks; deletion confirmation URL + persisted processing status
- Inbound attachment download/storage/retry; outbound attachments within channel Graph delivery
- Delivery / read receipt projection via existing `saas_message_deliveries` + WorkspaceSignals

Human Agent remains env-gated off pending Meta approval.

## Rollback

1. Previous hosted image
2. `ARK_SAAS_MESSENGER=false` and/or deactivate shop `messenger` feature
3. Do not drop identity/history columns as operational rollback

## Remaining Meta external blockers

1. Business Verification + Advanced Access for `pages_show_list`, `pages_messaging`, `pages_manage_metadata`
2. Live Meta app + env on landlord (secrets never in chat)
3. Development-mode role eligibility for Page + test participants until Advanced Access
4. Privacy policy URL + App Review screencast
5. Human Agent remains disabled pending separate approval
6. GitHub Actions billing/spending limit must be restored before PR checks can go green on GitHub (local gates already run)
