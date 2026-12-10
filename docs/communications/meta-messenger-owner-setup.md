# Meta Messenger owner setup (ARK)

Single consolidated guide for the centrally managed ARK Meta application that powers hosted Facebook Messenger for shops (first acceptance tenant: LugsNPlugs).

Shop owners never enter tokens or configure developer settings. They use **Connect Facebook** in Settings → Communications / Messenger.

Distinguish:

- **Confirmed** — required by Meta’s public docs for Login for Business + Messenger Page messaging.
- **Dashboard-dependent** — exact labels, portfolio prompts, and review form fields can vary in the Meta App Dashboard; verify in the live console while configuring.

Official references (verify current wording before App Review):

- [Facebook Login for Business](https://developers.facebook.com/docs/facebook-login/facebook-login-for-business/)
- [Webhooks for Pages / Messenger](https://developers.facebook.com/docs/graph-api/webhooks/getting-started/webhooks-for-pages/)
- [Page subscribed_apps](https://developers.facebook.com/docs/graph-api/reference/page/subscribed_apps/)
- [Human Agent](https://developers.facebook.com/docs/features-reference/human-agent/)
- [App Review screen recordings](https://developers.facebook.com/docs/app-review/submission-guide/screen-recordings/)

## 1. Application and business portfolio

**Confirmed**

1. Create (or reuse) one Meta app of type **Business**.
2. Associate the app with an ARK-controlled **business portfolio** you fully control (separate from each shop’s portfolio).
3. Add products: **Facebook Login for Business**, **Messenger**, **Webhooks**.
4. Use case: tech provider / shop operations inbox — shops authorize their own Facebook Page so staff can reply to customer-initiated Messenger conversations inside ARK Inbox.

**Dashboard-dependent**

- Exact “use case” picker labels and Tech Provider / business verification wizards in Business Settings.

Do **not** create one Meta app per shop.

## 2. Login for Business configuration

**Confirmed**

1. In the App Dashboard, create a **Facebook Login for Business** configuration.
2. Access token type: **User access token** for the connect flow (Page tokens are then obtained from `/me/accounts`).
3. Assets: Facebook Pages the shop admin can manage for messaging.
4. Permissions in the configuration (minimum):
   - `pages_show_list`
   - `pages_messaging`
   - `pages_manage_metadata`
5. Save the configuration and copy the **config_id** into platform env as `META_MESSENGER_CONFIG_ID`.
6. Valid OAuth redirect URI (production central host):

```text
https://<central-landlord-host>/oauth/meta/messenger/callback
```

Local example: `https://ark-stancl.test/oauth/meta/messenger/callback` (or the Herd URL in use).

**Confirmed constraints**

- All permissions requested during login must be granted or Meta grants none.
- Serving businesses you do not own requires **Advanced Access** via App Review.
- Client businesses generally need a business portfolio (or willingness to create one) for Login for Business system-user style onboarding; ARK’s v1 uses user tokens + Page tokens from `/me/accounts`.

Do **not** request ads, Instagram, or unrelated Page permissions for this release.

## 3. Permissions and access levels

| Permission / feature | Why | Access |
| --- | --- | --- |
| `pages_show_list` | List Pages the admin can connect | Advanced Access for external shops |
| `pages_messaging` | Send/receive Messenger | Advanced Access for external shops |
| `pages_manage_metadata` | Subscribe Page webhooks (`subscribed_apps`) | Advanced Access for external shops |
| Human Agent (feature) | 7-day human-only replies after 24h window | **Separate** App Review; not enabled in product until approved |

Development mode: only roles/testers on the app and Pages can exercise messaging. Before public approval, ensure Page admins **and** test message participants meet Meta’s role restrictions.

## 4. Production callback and webhook URLs

Central landlord only (not per-shop domains):

| Purpose | Method | Path |
| --- | --- | --- |
| OAuth callback | GET | `/oauth/meta/messenger/callback` |
| Messenger webhook | GET verify + POST events | `/webhooks/meta/messenger` |
| Deauthorize | POST | `/webhooks/meta/messenger/deauthorize` |
| Data deletion | POST | `/webhooks/meta/messenger/data-deletion` |

Production hosts for ARK SaaS follow the live landlord domain used by hosted shops (not individual shop vanity domains).

## 5. Webhook verification and subscribed fields

**App-level Webhooks product**

1. Callback URL: `https://<central-landlord-host>/webhooks/meta/messenger`
2. Verify token: same value as `META_MESSENGER_VERIFY_TOKEN`
3. Object: **Page**
4. Subscribe fields (app + Page):
   - `messages`
   - `message_echoes`
   - `message_deliveries`
   - `message_reads`

**Page install (automatic in ARK)**

On successful Connect, ARK calls `POST /{page-id}/subscribed_apps` with those `subscribed_fields` using the Page access token. App-level subscription alone is not enough; Page install is required.

Signature validation uses `X-Hub-Signature-256` and `META_MESSENGER_APP_SECRET`.

## 6. Secure environment configuration

Set on the **central / landlord** runtime only:

```bash
META_MESSENGER_APP_ID=
META_MESSENGER_APP_SECRET=
META_MESSENGER_CONFIG_ID=
META_MESSENGER_VERIFY_TOKEN=
META_MESSENGER_GRAPH_VERSION=v27.0
# Optional; default false until Human Agent App Review is approved
META_MESSENGER_HUMAN_AGENT_ENABLED=false
```

Rules:

- Never put App Secret or Page tokens in tenant UI or shop `.env` for Connect.
- Page access tokens are encrypted in the central `shop_messenger_pages` registry.
- Failed token exchange or failed Page subscribe must not leave status `active` (enforced in connect service).

## 7. Privacy policy and data deletion

**Confirmed expectations for App Review / Tech Provider posture**

1. Public privacy policy URL covering Messenger content processed by ARK on behalf of shops. Live URL: `https://arksms.com/privacy`.
2. Explain data use: customer Messenger messages and attachments for shop operations; retention aligned with shop communications retention.
3. Implement Meta **deauthorize** and **data deletion** callbacks (wired to the paths above).
4. Disconnect preserves historical communications in the shop until ordinary retention/deletion applies; connecting a **different** Page does not inherit prior Page identities (identity is Page ID + PSID).

Exact privacy copy and legal review are owner/legal responsibilities.

## 8. Business and Tech Provider verification

**Confirmed**

- Business Verification is required for Advanced Access and for Human Agent.
- Serving many external businesses typically requires Tech Provider / related Meta compliance programs — complete the current dashboard checklist for your app category.

**Dashboard-dependent**

- Contract signing steps and Ongoing Review schedules after Advanced Access.

## 9. App Review submissions and screencasts

Submit Advanced Access for:

1. `pages_show_list`
2. `pages_messaging`
3. `pages_manage_metadata`

Screencast requirements (**confirmed** themes from Meta’s screen-recording guide):

1. Start logged out of the test Facebook account.
2. Show ARK shop Settings → **Connect Facebook**.
3. Show complete Facebook Login for Business grant of the permissions above.
4. Show Page selection (when more than one Page is returned).
5. Show Connected status with Page name (no tokens).
6. From a Messenger customer (role-eligible in development), send a message to the Page.
7. Show the message appear in ARK Inbox and a staff reply within the 24-hour window deliver to Messenger.
8. Optionally show Disconnect / Reconnect.

Do not demo policy message tags as generic reopen controls.

## 10. Human Agent (separate approval)

**Prepared in product, disabled by default.**

- Core enforces the standard 24-hour window for ordinary replies.
- `HUMAN_AGENT` is not exposed in Composer.
- Enabling requires Meta feature approval **and** `META_MESSENGER_HUMAN_AGENT_ENABLED=true`, with human-only eligibility (no automation).

Screencast for Human Agent (when submitting later):

1. Show a real staff Inbox reply after the customer’s last message is older than 24 hours.
2. Show human typing (not a bot/automation).
3. Tie the use case to unresolved shop support after hours / multi-day repair follow-up.

Do not submit Human Agent “just in case” with the initial pages_messaging review unless the gated UX is ready.

## 11. LugsNPlugs live acceptance checklist (pre-public)

1. Meta app in Development or Live with LNP Page admin as a role/tester as required.
2. Central env configured on the acceptance landlord.
3. Shop owner completes Connect Facebook → Page select → Connected.
4. Webhook verify succeeds; Page subscribed_apps succeeds.
5. Test participant eligible under Meta role rules sends inbound; Inbox records with `pageId:psid`.
6. Staff reply within 24h delivers; native Facebook Inbox echo does not create a second outbound send.
7. Disconnect blocks send; reconnect to same Page preserves identities; different Page does not inherit old PSIDs.
8. No production cutover until owner authorizes release protocol deploy.

## 12. What shops see

- Connect Facebook / Reconnect / Disconnect
- Connected Page name
- Connected or reconnect-required status and actionable errors
- Existing Inbox composer, timeline, and compact context panel

No manual token fields. No developer configuration.
