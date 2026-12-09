# Alternative A Stage 1 — targeted corrections (pre-merge)

**PR:** [#355](https://github.com/EdwardSoaresJr/ark-core/pull/355)  
**Base SHA reviewed:** `23d75d6e`  
**Scope:** Correct concrete Stage 1 defects only. No production migrate / reconcile / deploy.

## Defects corrected

### 1. Historical ownership vs active routing

- `ConversationAddressReassignment` ends the active binding and archives the endpoint surface address as `{normalized}#hist:{id}` so `conv_surface_addr_unique` still holds.
- Historical `canonical_conversation_id` redirects are preserved permanently; messages stay on endpoint storage.
- Released phone/email can open a fresh unmatched authority; that thread does not inherit prior customer history.
- Next-address bind uses the explicit `$next*` argument (never re-reads stale Customer fields mid-update).

### 2. Binding ownership

- `ConversationChannelBindings::bind` never transfers on source labels; foreign active owners are refused.
- `adoptFromEndpoint` is the only path that may end an unmatched self-binding during customer adoption.
- `forCustomer` cannot steal an existing active binding or claim shared identifiers.
- DB unique `(channel_surface, normalized_address, active_slot)` enforces one active routing owner (MySQL + SQLite; ended rows use `active_slot = null`).

### 3. Atomic activity clock

- `ConversationCommunicationActivity::touch` uses a single conditional `UPDATE` (`NULL` or older than event).
- Out-of-order / concurrent events cannot move the clock backward.
- Admin resolve/assign do not touch the clock.
- `preserveFrom` copies endpoint historical activity onto the hub during adoption.

### 4. Canonical authority completeness

- `ConversationWork` mutates status/assignment via `authority()` before posture writes.
- Timeline / deep-link redirect / staff notifications resolve to the canonical hub.
- Read-path redirect resolution remains on when `ARK_COMMS_CANONICAL_AUTHORITY=false` so ownership of communications received while enabled is not compromised.

## Local acceptance

```bash
composer dump-autoload -o
php artisan test --filter='CanonicalConversationAuthorityStage1|CanonicalAuthorityCorrections'
```

Result (this correction pass): **16 passed** (6 Stage 1 lifecycle + 10 corrections), assertions covering:

- Phone + email reassignment with **rendered timeline** before/after
- Steal refusal / unmatched adoption / concurrent second bind refusal
- Atomic monotonic activity + admin ops do not advance + preserve on adopt
- Resolve / assign / deep link from redirected endpoint hit hub; gate-off reads still follow redirects

## Migrations

| File | Role |
| --- | --- |
| `2026_12_08_100000_add_conversation_canonical_authority.php` | A+B+C including `active_slot` for fresh installs |
| `2026_12_08_110000_add_conversation_binding_active_slot.php` | Backfill + unique for DBs that already applied A+B+C without `active_slot` |

**Not authorized:** production apply.

## Next

Stage 2 stacked PR [#356](https://github.com/EdwardSoaresJr/ark-core/pull/356): identity-first SQL pagination, unified timeline, universal composer, remove call list kinds + permanent ListDedupe, hosted Stancl lifecycle, performance evidence.
