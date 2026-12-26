# Native Messenger — release artifacts (no production deploy)

## Core

| Field | Value |
| --- | --- |
| PR | https://github.com/EdwardSoaresJr/ark-core/pull/364 (**MERGED**) |
| Merge SHA | `2230c5fbfff85ae05b8445613493fa01cc371793` |
| GHCR image | `ghcr.io/edwardsoaresjr/ark-core@sha256:05ef1fc4ce82d7ce19684a9e6533eeb7d8ec0084587cd4c148babbd441897394` |
| GHCR tags | `2230c5fbfff8`, `2230c5fbfff85ae05b8445613493fa01cc371793` |
| Rollback image | previous LNP `ghcr.io/edwardsoaresjr/ark-core@sha256:…` from last healthy deploy |

Local gates: Messenger Pest suite green; `assert-no-communications` green.

## Stancl / Shop

| Field | Value |
| --- | --- |
| PR | https://github.com/EdwardSoaresJr/ark-stancl/pull/527 (**OPEN**) |
| Branch | `feat/native-messenger-channel` |
| Tip | `df3956759bc4cb80d5f28ecee5cf2786e55125db` |
| Core pin | `ark/core` → `2230c5fbfff85ae05b8445613493fa01cc371793` (packaged git/zip; **not** symlink) |
| Graph default | **v27.0** (`META_MESSENGER_GRAPH_VERSION`) |
| Packaged verification | `MessengerHostedIntegrationTest` **13/13** on real `vendor/ark/core` |

Hosted image for cutover: Landlord amd64 build from this pin — **not built/deployed** without owner authorization.

### GitHub Actions

Governance / Sites CMS / Shop archive PR jobs fail in ~2s with empty steps. Check-run annotation: account payments failed or spending limit needs increase. **Billing infrastructure**, not application regression. Local Phase 1A governance filter: 39 tests / 418 assertions. Protections left intact (no admin merge / no disabled checks).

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
META_MESSENGER_GRAPH_VERSION=v27.0
META_MESSENGER_HUMAN_AGENT_ENABLED=false
ARK_SAAS_MESSENGER=true
```

Activate Communications feature `messenger` **only** for LugsNPlugs after authorized deploy.

## Central URLs (landlord host `arksms.com`)

- `GET|POST /webhooks/meta/messenger`
- `GET /oauth/meta/messenger/callback`
- `POST /webhooks/meta/messenger/deauthorize`
- `POST /webhooks/meta/messenger/data-deletion`
- `GET /webhooks/meta/messenger/data-deletion/{code}`

**Live probe (pre-deploy):** these paths currently return **404** on `arksms.com` / `staging.arksms.com` because #527 is not deployed.

Privacy policy for Meta app: `https://arksms.com/privacy` (HTTP 200).

## Reliability completed in candidate

Atomic mid/echo dedup; Page isolation; signed_request deauth/data-deletion + status; inbound/outbound attachments; delivery/read via `saas_message_deliveries`. Human Agent env-gated off.

## Remaining external blockers

1. Owner Facebook login to finish Meta App Dashboard configuration
2. Business Verification + Advanced Access (`pages_show_list`, `pages_messaging`, `pages_manage_metadata`)
3. Secrets into `/etc/ark-stancl/secrets.env` (authorized write only)
4. GitHub Actions billing restore before green PR checks / merge without bypass
5. Explicit deploy authorization + LugsNPlugs-only activation
6. Human Agent separate Meta approval
