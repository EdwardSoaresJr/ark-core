# Meta Messenger webhook verification sequence

Run **after** Stancl #527 is deployed to the central landlord host and `META_MESSENGER_*` secrets are on the server. Do not run against production until owner authorizes that deploy.

Central host: `arksms.com` (not shop vanity domains).

## 0. Preconditions

- [ ] Hosted package includes routes: `/webhooks/meta/messenger`, `/oauth/meta/messenger/callback`, deauthorize, data-deletion
- [ ] `curl -sI https://arksms.com/webhooks/meta/messenger` is no longer 404
- [ ] `META_MESSENGER_APP_ID`, `APP_SECRET`, `CONFIG_ID`, `VERIFY_TOKEN`, `GRAPH_VERSION=v27.0` loaded from secrets (never Git)
- [ ] App Dashboard webhook callback URL set to `https://arksms.com/webhooks/meta/messenger`
- [ ] Verify token in Dashboard equals `META_MESSENGER_VERIFY_TOKEN`

## 1. App-level webhook challenge

1. In Meta App Dashboard → Webhooks (Page object), set callback URL + verify token.
2. Click **Verify and save**.
3. Expect Meta GET with `hub.mode=subscribe`, `hub.verify_token`, `hub.challenge`.
4. ARK must echo the challenge with HTTP 200.
5. If verification fails: confirm route on central host, token match, TLS, no shop-domain rewrite.

## 2. Subscribe Page fields (app + Page)

App and Page `subscribed_fields`:

- `messages`
- `message_echoes`
- `message_deliveries`
- `message_reads`

Page install is performed by ARK on Connect (`POST /{page-id}/subscribed_apps`). App-level subscription alone is insufficient.

## 3. Signature check

Send a test Page message from an eligible Facebook user (dev roles until Advanced Access).

- Expect `X-Hub-Signature-256` validated with App Secret.
- Invalid signature → 401/reject; valid → 200 quickly (processing may be async).

## 4. Inbound functional checks (LugsNPlugs only)

1. Activate Communications feature `messenger` for LugsNPlugs only.
2. Owner: **Connect Facebook** → authorize Page.
3. Customer (role-eligible): send text to Page → appears in Inbox once.
4. Send text + multiple photos → timeline shows attachments without duplicate rows for the same Facebook `mid`.
5. Staff reply within 24h → customer receives; native echo does not duplicate the outbound.
6. Confirm delivery/read projection updates when Meta sends those events.
7. Disconnect / Reconnect same Page without affecting other tenants.

## 5. Compliance callbacks

Configure in App Dashboard (Facebook Login / settings):

- Deauthorize: `https://arksms.com/webhooks/meta/messenger/deauthorize`
- Data deletion: `https://arksms.com/webhooks/meta/messenger/data-deletion`

Verify Meta posts `signed_request`; ARK returns confirmation URL including status code path.

## 6. Stop conditions

- Do not publish the app or submit incomplete App Review evidence.
- Do not enable `META_MESSENGER_HUMAN_AGENT_ENABLED` until Meta approves Human Agent.
- Do not activate Messenger for any shop other than LugsNPlugs during early access.
