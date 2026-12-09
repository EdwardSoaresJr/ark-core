# Alternative A Stage 1 — decisions and local acceptance

**Branch:** `feat/comms-alt-a-stage1-canonical-authority`  
**Docs pin:** `d54174d6` (architecture documentation merge)  
**Authorization:** Owner Alternative A implementation authorization (six decisions resolved).

## Resolved decisions (binding)

1. Canonical redirects first; historical message storage preserved; physical message moves not authorized.
2. Directory associations via existing `ConversationLink` only (no directory FKs on Conversation).
3. Platform SMS storage retained; channel bindings are authoritative for identity — no mirrored competing message store.
4. Calls & VM remains evidence surface; Inbox association uses `call_sessions.conversation_id` for timeline readiness (Stage 2 removes call list kind).
5. Shared/ambiguous phone/email require staff association; unambiguous matches auto-resolve.
6. Stage 1 schema pack A+B+C approved for development / non-production testing only.

## Schema pack shipped (local / non-prod)

| Pack | Change |
| --- | --- |
| A | `call_sessions.conversation_id` |
| B | `conversation_channel_bindings` |
| C | `conversations.canonical_conversation_id`, `conversations.last_communication_at` |

Migration: `database/migrations/2026_12_08_100000_add_conversation_canonical_authority.php`  
Gate: `config/ark-communications.php` → `ARK_COMMS_CANONICAL_AUTHORITY` (default true; set false to stop new writes).

**Not authorized:** production migrate, production reconcile, production deploy.

## Local acceptance (this checkout)

Command:

```bash
composer dump-autoload -o   # required if vendor previously pointed at another worktree
php artisan test --filter='CustomerCentricConversationIdentity|CustomerConversationHubLifecycle|CanonicalConversationAuthorityStage1|CommunicationsInboxPerformance'
```

Result (2026-12-08 local): **34 passed**, 152 assertions.

Lifecycle coverage in `CanonicalConversationAuthorityStage1Test`:

- Unmatched SMS + call + MMS → one phone authority; call gets `conversation_id`; activity clock set
- Customer create associates via redirect; messages remain on endpoint storage; hub becomes resolver target; endpoint excluded from Work lanes
- Phone reassignment does not inherit prior customer history
- Warranty email without Customer
- Optional directory link without splitting authority
- Ambiguous shared phone stays unmatched

## Performance

See [alt-a-stage1-performance-baseline-2026-12.md](alt-a-stage1-performance-baseline-2026-12.md).  
500ms is a ceiling, not permission to regress faster measured operations. Stage 2 must re-measure equivalent fixtures.

## Corrections (pre-merge)

Independent review defects fixed on this branch — see [alt-a-stage1-corrections-2026-12.md](alt-a-stage1-corrections-2026-12.md).

Additional command:

```bash
php artisan test --filter='CanonicalConversationAuthorityStage1|CanonicalAuthorityCorrections'
```

## Remaining blockers before Stage 2 product PR

- Stage 1 PR review + merge to main (docs+code), still **no production migrate**.
- Stage 2 must eliminate call Inbox list kind and permanent `CommunicationsWorkspaceListDedupe`, add identity-first SQL pagination, unified timeline/composer, hosted Stancl coverage, and re-measure performance.

