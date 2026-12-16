# DRAFT-ADR-CJ-008 — Identity-safe catalog line updates

**Status:** Required 1a guardrail. Implementation unauthorized.  
**Context:** `WorkTemplateSettingsController::update` deletes and recreates lines, so line ids do not survive an edit.

**Decision:** Updates lock the template, reconcile by `work_template_lines.id`, preserve money on that id for manage-only actors, reject stale tokens, forged ids, and transplanted money, and roll back the whole write on authorization failure. Money never follows list index after reorder.

Omitted money preserves stored cents. Blank money on an existing priced line without pricing is a clear and returns 403. Type changes that would drop or rewrite stored money without pricing return 403.

**Consequences:** Manage without pricing can edit structure without transplanting catalog prices. `pricing.override` still cannot authorize catalog writes.

Detail: [PHASE_1A_LINE_IDENTITY.md](../PHASE_1A_LINE_IDENTITY.md).
