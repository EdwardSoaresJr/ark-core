# Unresolved risks and limitations

## Investigation limits

- Production host was not accessed. Cutover SHAs come from open Stancl PR #558 documentation.
- Tenant databases were not queried. Custom status inventories and open-RO distributions are unknown.
- Full Pest suite was not run for this documentation packet.
- Shop-Ware official help HTML was often unavailable; some Shop-Ware statements rest on indexed article text or third-party POS notes, labeled in industry research.
- AutoLeap help-center behavior was not verified.
- Competitor UIs were not clicked through.
- Stancl overlay was not exhaustively diffed for every communications send path; Core send actions were read on main and compared to pin token creation.

## Product risks if implementation starts too early

- Shipping four-state UI without presentation/release leaves the confidentiality defect in a prettier header.
- Filtering only the estimate token page leaves login Review estimate, hub, vehicle PDFs, short links, and preview-minted inspection/payment tokens as release bypasses.
- Completing the visit before fixing Ready Pickup / paid-close posting can hide I0 failures and drop posted sales.
- Close-menu cache that ignores variant can teach advisors that On account is unavailable when the server would accept it.
- Shipping release rules to hosted shops before I0 pin leaves unresolved prices visible.
- Dual-write bugs can desynchronize primary state and legacy slug; financial actions must fail closed on mismatch.
- Presentation classification that treats token existence as presentation preserves today’s leak. Classification that hides ambiguous in-flight Recommended work locks customers out mid-authorization. Follow [MIGRATION_STRATEGY.md](MIGRATION_STRATEGY.md).
- Combining Slice I integrity work with four-state migration delays security and financial fixes.
- Folding warranty coverage, invoice void, or full ledger redesign into the status project expands scope without being required for Alternative C.
- Custom status mapping guessed during migration can mis-close or hide work.
- Report cutover without a flag changes historical dashboard numbers.
- Rewriting reports onto new primary states without first fixing waiting-parts `===`, custom-slug `enum()`, and disagreeing open counts will mix old defects into the new architecture.
- Shipping estimate release while worksheet Approved still skips I0 leaves an advisor bypass of the same readiness rule customers already hit.
- Shipping four-state production while Repair Action `complete`, concern production, and procurement sync disagree keeps advisors maintaining contradictory bay facts.
- Dual disposition writers that stay dual after implementation can approve work without an audit event or coverage snapshot.
- Shipping a four-state board while technician My Bay, Today Assigned work, Shop Board `?tech=`, and Primary Technician disagree hides in-progress work from the people doing it.
- Running status-catalog sync after a shop deactivates a system lane can restore that lane.

## Architectural risks

- Derived Waiting Parts that is too aggressive parks active multi-RA jobs in the parts column.
- Optional labels that shops treat as required recreates status sprawl.
- QC as a default-on gate punishes solo shops.
- Reopen without invoice rules can mutate closed financials.
- Board drag added before authority checks recreates Shopmonkey’s convert-on-drop hazard in a milder form.

## Organizational risks

- Owner decisions D-01–D-22 are unsigned. Independent review accepted Alternative C as the foundation; that is not owner signature.
- Default-off auto WIP may surprise shops that currently rely on authorization advance to Ready for Work. D-16 is the setting.
- Canned Jobs Phase 1b is in flight; later lifecycle PRs must not share that branch or migrations.
- Pin advancement is a separate authorized release step.

## What this packet cannot decide

Whether LugsNPlugs currently wants QC, drag-and-drop, reopen, or shop auto-advance to WIP. Those are owner decisions. Whether production currently matches PR #558 requires an authorized host check. Live presentation-class distributions were not queried.
