# Owner Inbox architectural contract

**Status:** Owner-established behavioral requirements (2026-12).  
**Authority:** Project owner.  
**Implementation:** Not authorized by this document alone. Preferred direction is Alternative A; concrete stages live in [alternative-a-implementation-plan.md](alternative-a-implementation-plan.md) (awaiting owner acceptance before product work). Research evidence: [comparative-architecture-study-2026-12.md](comparative-architecture-study-2026-12.md).  
**Index:** [README.md](README.md)

This document records **behavioral requirements**. It does not prescribe schema migrations, new tables, or a specific refactor sequence.

---

## Owner-approved behavioral requirements

1. **One unified Inbox thread per unambiguous customer or contact.** When identity is unambiguous, advisors see one persistent Inbox entry for that person or organization relationship.
2. **One unified thread per unmatched normalized phone number, email address, or external channel identity.** Until a customer or address-book association exists, the unmatched address or channel identity is itself the thread identity.
3. **Customers and address book entries are optional associations.** Communications may exist without a customer profile. Association is added when identity becomes known.
4. **Calls, SMS, MMS, voicemail, email, Messenger, portal messages, and internal notes are communication events within unified histories.** They are not separate Inbox ontologies or conversation boundaries.
5. **Customer profile information connects communication identities.** Profiles link phones, emails, and channel identities; they do not multiply threads.
6. **Historical communication ownership survives phone and email changes.** Changing a customer’s phone or email must not orphan or reassign prior history incorrectly.
7. **Reassigned contact information must never inherit another customer's owned history.** Moving a number or email onto a different customer must not silently attach the previous owner’s thread.
8. **Unknown communications can become associated as customer profiles are established.** Claim/associate forward; do not invent destructive merges without separate authorization.
9. **Suppliers and warranty companies do not require customer or address book records.** Vendor and warranty threads remain first-class communication identities without forcing a Customer record.
10. **One consistent composer across all conversation types.** Advisors must not land in a call-only or channel-only composer that blocks the ordinary reply path for the same identity.
11. **One authoritative conversation state and assignment.** Status, waiting-on / turn, and ownership have a single source of truth per unified thread.
12. **Grouping must occur before pagination.** Identity collapse cannot be a presentation afterthought after a page of rows is cut.
13. **Administrative updates must not artificially resurface communications.** Profile edits, stamps, and housekeeping must not bump activity clocks or Needs Attention without real communication activity.
14. **Tenant isolation remains mandatory.** No cross-tenant conversation, message, call, or identity leakage.
15. **Preserve existing sub-500ms conversation loading and switching performance.** Do not regress current measured performance for opening and switching conversations.
16. **Twilio remains a transport adapter.** Transport must not define Inbox identity or product vocabulary.
17. **Repair orders and vehicles provide context, not conversation boundaries.** RO and vehicle links enrich the thread; they do not split or own it.
18. **Internal note mentions must generate reliable staff notifications.** Mentions are operational signals, not decorative markup.
19. **Architecture must accommodate inbound email, Facebook Messenger, and improved portal communications.** New channels attach as events on the same identity model.

---

## Distinction: requirements vs implementation proposals

| Kind | Where it lives | Authorization |
| --- | --- | --- |
| Behavioral musts (this file) | Owner contract | Binding for design review; does not by itself authorize code |
| Frozen doctrine (Six Ones, foundational doctrine) | Existing `docs/communications/*` doctrine files | Remains in force; owner contract aligns product intent with those principles |
| Research evidence and alternatives | [comparative-architecture-study-2026-12.md](comparative-architecture-study-2026-12.md) | Informational |
| **Alternative A** (retain infrastructure; consolidate conversation authority) | [alternative-a-implementation-plan.md](alternative-a-implementation-plan.md) | **Preferred direction**; plan awaits owner acceptance before Stage 1 product PRs |
| Additive schema justified in the plan | Implementation plan Stage 1 | Requires explicit approval per migration pack |
| Destructive reconciliation / Chatwoot embed | Explicitly out of scope until separately authorized | Not approved by documentation alone |

---

## Alignment notes (non-normative)

- Aligns with [communications-foundational-doctrine-v1.md](communications-foundational-doctrine-v1.md) (Twilio as transport; conversation as authority) and [ark-conversations-v1.md](ark-conversations-v1.md) (One Relationship / One Thread / One Story).
- Current deployed behavior still falls short on unified list identity, call-as-list-kind, and post-pagination dedupe. Evidence is in the comparative study, not restated here as doctrine change.
