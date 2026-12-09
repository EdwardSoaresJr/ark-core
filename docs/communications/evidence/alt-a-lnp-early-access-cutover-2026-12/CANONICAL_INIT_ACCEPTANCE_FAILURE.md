# Critical acceptance failure — missing existing-data canonical initialization

**Date:** 2026-12-09  
**Tenant:** LugsNPlugs `5a2384d9-0669-46eb-b747-2b851cb46262`  
**Live revisions (unchanged by this investigation):** Stancl `ecca208b…` / Core `531e2aa3…`  
**Production mutation:** **None** (read-only diagnostics + isolated rehearsal only)

---

## 1. Verdict

Canonical authority **activation succeeded as a write/presentation gate**, but the cutover **omitted the existing-data initialization step**.

| Symptom | Cause |
| --- | --- |
| Multiple Inbox rows per customer | Gate ON disables `CommunicationsWorkspaceListDedupe`; list is `authorities()` = `canonical_conversation_id IS NULL` |
| 0 bindings / 0 redirects after deploy | Schema only; no bulk `forCustomer` / adoption / bind pass |
| Fragmented SMS history | Customer hub + phone sibling both stamped with same `customer_id`, messages split across storage rows |

This is **not** a UI redesign issue and **not** fixed by waiting for future inbound traffic. Lazy adoption only runs when `ConversationResolver::forCustomer` is invoked for that customer.

Projection under Alternative A is **correct once redirects/bindings exist**. Without initialization it correctly shows every non-redirected authority — which surfaces the pre-existing hub+phone fragmentation that ListDedupe previously collapsed.

---

## 2. Production diagnostics (read-only) — named customers

| Customer | id | Phone | Hub | Phone row | Hub msgs | Phone msgs | Hub status | Phone status | Redirect | Binding |
| --- | ---: | --- | ---: | ---: | ---: | ---: | --- | --- | --- | --- |
| Steven Posson | 464 | 8056742959 | 938 `customer:464` | 860 | 4 | 4 | resolved | resolved | none | none |
| Shelly Bradt | 499 | 7192872571 | 954 `customer:499` | 935 | 6 | 4 | resolved | resolved | none | none |
| Deiondrik Garrett | 504 | 7027715384 | 1049 `customer:504` | 1048 | 2 | 1 | **open** / shop | resolved | none | none |

Live inventory (same DB): conversations 946, messages 2504, call_sessions 2198, bindings 0, redirects 0.  
Customers with both hub + phone sibling unredirected: **99**.

Call sessions for these phones largely have `conversation_id` null (timeline still attaches via `customer_id` / phone rules).

---

## 3. Correction (architecture frozen)

### Command

```bash
# Dry-run (default)
php artisan tenants:run communications:initialize-canonical-authorities \
  --tenants=5a2384d9-0669-46eb-b747-2b851cb46262 --dry-run

# Apply only with explicit owner authorization (LNP only)
php artisan tenants:run communications:initialize-canonical-authorities \
  --tenants=5a2384d9-0669-46eb-b747-2b851cb46262 --apply
```

Requires live gate already ON for LNP (current production state). Uses existing:

- `ConversationResolver::forCustomer`
- `ConversationAdoption` (redirect + `adoptFromEndpoint` binding; **messages stay on storage rows**)
- `ConversationChannelBindings`
- `ConversationCommunicationActivity::preserveFrom`
- Stamped `customer_id` ownership beats mutable address rematch; foreign links refused
- Ambiguous shared contacts skipped for review

### Deterministic reconciles (no message moves)

| Concern | Rule |
| --- | --- |
| Status | If hub is resolved/archived/spam and any adopted sibling is **open** → reopen hub (preserve attention). All resolved → stay resolved (no artificial resurfacing). |
| Unread | Per-user hub `read_through_at = MAX(hub + siblings)`; sibling read rows retained |
| Assignment | Copy sibling owner onto hub only when hub owner null |
| Calls | Set `call_sessions.conversation_id` to unambiguous phone storage id when null |
| Warranty / supplier | Untouched (not customer hubs; ambiguous emails skipped) |

### Code delivered in this workspace (not production-deployed)

- `app/Ark/Operations/Conversations/InitializeCanonicalAuthorities.php`
- `app/Console/Commands/InitializeCanonicalAuthoritiesCommand.php`
- Adoption/resolver stamped-sibling hardening
- `tests/Feature/Communications/InitializeCanonicalAuthoritiesTest.php` — **8 passed / 30 assertions**

---

## 4. Isolated rehearsal (fresh production dump)

| Item | Value |
| --- | --- |
| Source | Read-only `mysqldump --single-transaction` of live LNP DB |
| Artifact | `/tmp/ark-lnp-canonical-init-rehearsal/lnp-live.sql.gz` (37M) |
| Restore DB | `ark_lnp_canonical_init_1796831585` (local isolated MySQL) |
| Apply | `communications:initialize-canonical-authorities --apply` with gate ON |

### Before → after (tenant totals)

| Metric | Before | After |
| --- | ---: | ---: |
| conversations (storage rows) | 946 | 1339 (hubs ensured for customers lacking hubs; identity-only hubs stay out of discoverable lanes) |
| messages | 2504 | **2504** (unchanged) |
| call_sessions | 2198 | **2198** |
| attachments | 47 | **47** |
| recordings | 4 | **4** |
| active bindings | 0 | 1334 |
| redirects | 0 | 263 |
| discoverable authorities (approx lane rule) | 942 | **775** |
| call_sessions with conversation_id | 0 (named set largely null) | 1764 linked |
| ambiguous skipped | — | 5 unmatched endpoints + 2 call sessions |

Idempotent re-apply: **497 already_initialized**, zero further writes.

### Named customers after apply

| Customer | Visible authorities | Authority | Redirected storage | Msgs in tree | Inbox first page | Endpoint on list |
| --- | ---: | ---: | --- | ---: | --- | --- |
| Posson | **1** | 938 | 860 → 938 | 8 | yes | no |
| Bradt | **1** | 954 | 935 → 954 | 10 | yes | no |
| Garrett | **1** | 1049 **open/shop** | 1048 → 1049 | 3 | yes | no |

Unified thread projection (selected hub): Posson 50 events (sms+calls+RO context); Bradt 18; Garrett 19 (includes voicemail + estimate).  
Phone/email bindings active on each hub (`source=customer`).

### Inbox performance (local rehearsal host)

| Path | Result |
| --- | --- |
| Inbox list (50) | ~581 ms wall (local Mac → local MySQL; cold) |
| Open Garrett thread | ~615 ms / 19 events |

Production host performance still needs a post-apply measurement on `ark-saas-prod-1` after authorized apply. Architecture ceiling remains ≤500ms for comparable projection paths under production hardware.

---

## 5. Ambiguous identities (manual review — not guessed)

Left untouched in rehearsal:

| Kind | Id | Address |
| --- | ---: | --- |
| unmatched phone | 192 | 7202995253 |
| unmatched phone | 494 | 7192297894 |
| unmatched phone | 755 | 7192002623 |
| unmatched phone | 922 | 7193238976 |
| unmatched email | 923 | mpeel67@gmail.com |
| call_session | 688, 692 | ambiguous phone backfill |

---

## 6. Proposed production apply (NOT authorized)

1. Fresh encrypted host backup (deploy/backup or nightly) — optional but recommended immediately before apply.  
2. Confirm env still:
   ```
   ARK_COMMS_CANONICAL_AUTHORITY=true
   ARK_COMMS_CANONICAL_AUTHORITY_TENANTS=5a2384d9-0669-46eb-b747-2b851cb46262
   ```
3. Ship Core revision containing `InitializeCanonicalAuthorities` via Stancl pin (separate release) **or** hot-path only if owner authorizes a Core pin that includes this command.  
4. On `ark-saas-prod-1`:
   ```bash
   runuser -u ark -- php artisan tenants:run communications:initialize-canonical-authorities \
     --tenants=5a2384d9-0669-46eb-b747-2b851cb46262 --dry-run
   runuser -u ark -- php artisan tenants:run communications:initialize-canonical-authorities \
     --tenants=5a2384d9-0669-46eb-b747-2b851cb46262 --apply
   ```
5. Verify named customers: one authority each; bindings/redirects non-zero; message counts unchanged; Garrett remains open.  
6. Other tenants: gate remains OFF — command must not be run for them.

**Rollback:** redirects/bindings are additive. Gate off restores ListDedupe presentation without discarding rows; application rollback to prior Core pin stops new writes. Do not `migrate:rollback` communications schema.

---

## 7. Stop

**No production data mutation and no deployment of this correction was performed.**

Await explicit owner authorization to:

1. Merge/publish the Core revision that contains `communications:initialize-canonical-authorities`, and  
2. Apply it to LugsNPlugs only.

Release: **IMPLEMENTED** (correction + dry-run evidence; production apply blocked pending authorization)
