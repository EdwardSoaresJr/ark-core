# Phase 1c architecture — Canned Job selection, preview, and application

**Status:** Recommended for owner architecture approval. Decisions are not accepted. Not implemented.  
**Canonical baseline:** `635e4d4f6e18b61f2415096ce10554bc60142c13`  
**Depends on:** Phase 1b merged on that SHA, I0, Phase 1a, and the current RO Builder apply path.  
**Does not authorize:** Phase 1c application implementation, merge, deploy, live migration, or a hosted Core pin.

Phase 1b closure documentation is a separate documentation change. This packet treats the merged library as current source.

## Packet

1. [PHASE_1C_INVENTORY.md](PHASE_1C_INVENTORY.md) — current picker, apply, financial, and authorization source
2. [PHASE_1C_INDUSTRY.md](PHASE_1C_INDUSTRY.md) — verified competitor workflow evidence
3. [PHASE_1C_ARCHITECTURE.md](PHASE_1C_ARCHITECTURE.md) — recommended workflow, contracts, wireframes, slices, and stop conditions
4. [PHASE_1C_ACCEPTANCE.md](PHASE_1C_ACCEPTANCE.md) — proposed acceptance criteria and desktop/mobile matrix
5. [PHASE_1C_OWNER_DECISIONS.md](PHASE_1C_OWNER_DECISIONS.md) — recommended decisions that remain open

## Scope

Phase 1c is selection, preview, and application of existing Canned Jobs onto a repair order.

Phase 1d remains saving existing repair order work as a Canned Job.  
Phase 2 remains fixed-price packages and mixed financial allocation.

Apply-and-detach stays mandatory. A Canned Job is a reusable starting point. Later library edits must not rewrite applied repair order work.

Code work, if later authorized, stays limited to the RO picker, search, preview, application validation, and dead-call cleanup. `ApplyWorkTemplateAction` remains the writer.
