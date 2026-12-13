# Owner acceptance R5 — PR #373 persistent modal restore

**Captured:** 2026-12-12 (local)  
**Branch:** `feat/ro-financial-controls`  
**Worktree:** `/Users/edwardsoares/Herd/ark-core-ro-financial`  
**Prior tip (failed):** `1a5e7698`  
**Production:** not used · **Deploy:** none  
**VizyPay RC (immutable):** Stancl `482cbe5a` · Core `295599dc`

## Root cause

`resources/js/ark-ro-workspace-memory.js` `restoreRoWorkspaceMemory()` re-injected `editing_line` from `sessionStorage` (`ark:ro-memory:{roId}`) onto a clean RO URL via `window.location.replace(...)`.

That is active restoration of stale authoring state, not a leftover query string.

Modal Cancel/Close also left `?editing_line=` in the URL and did not clear the remembered editor, so the next clean navigation still had memory to restore from.

## Fix

1. Stop re-injecting `editing_line` from session memory. Clean URLs clear `memory.editingLine` instead.
2. Scroll restore uses the **explicit** URL `editing_line` only.
3. `clearRoEditingLineMemory()` on Cancel/Close/successful line save.
4. Modal `close()` for `edit-line` clears the query param and memory.

Unsaved-change protection and worksheet collaboration are unchanged.

## Browser matrix (same Herd session, seeded stale memory)

| Step | Result |
|---|---|
| Seed `editingLine=76` then open clean `/app/repair-orders/16` | URL stays clean; modal closed; memory cleared |
| Pencil labor → Cancel | Modal closes; no confirm; memory null |
| Refresh clean URL | No modal |
| Pencil part → Cancel | Clean close |
| Explicit `?editing_line=76` | Edit Labor opens |
| Navigate to clean URL (strip + Enter equivalent) | Clean URL remains; no modal |
| Edit description → Cancel | Confirm; reject keeps edits; accept closes |

Screenshots: `r5-explicit-editing-line-76.png`, `r5-clean-ro-no-modal.png`

## Tests

```text
node --test resources/js/ark-ro-workspace-memory.test.js \
  tests/JavaScript/ark-ro-workspace-memory-restore.test.mjs
```

## Release boundary

- PR #373 remains open; owner acceptance still failed until re-walk.
- No merge, deploy, Forward, or supplier directory.
