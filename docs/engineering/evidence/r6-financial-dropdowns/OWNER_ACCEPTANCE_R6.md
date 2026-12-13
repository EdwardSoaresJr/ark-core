# Owner acceptance R6 — PR #373 financial dropdown consistency

**Captured:** 2026-12-12 (local)  
**Branch:** `feat/ro-financial-controls`  
**Worktree:** `/Users/edwardsoares/Herd/ark-core-ro-financial`  
**Tip SHA:** `1bef7776733c62d6a08c01fe58310bce6b8439f7`  
**Herd:** http://ark-ro-financial.test  
**RO:** #16 · lines #76 (labor) · #77 (part)  
**Production:** not used · **Deploy:** none · **Merge:** none  
**VizyPay RC (immutable):** Stancl `482cbe5a` · Core `295599dc`

## Defect

Sales Tax used a search combobox; Shop Fee used a native `<select>`. Visual chrome and dismissal behavior did not match. Inspecting either control could feel sticky, and Escape risked dismissing the parent editor before the open listbox.

## Fix

One shared listbox (`.ops-fin-dropdown`) drives both controls via `arkLineFinancialControls`:

- Identical trigger height, padding, border, typography, chevron, focus ring
- Full selected labels (wrapping value text)
- Search only when tax options exceed 8; fee list never searches
- Light + dark theme CSS
- One open menu at a time; re-click / outside pointer / Escape (capture) / sibling open dismiss without changing values
- Escape closes the financial menu before the concern popover or workspace modal
- Hidden tax/fee fields keep dirty tracking honest — inspect + cancel does not confirm

Also applied to labor edit and line-create authoring (non-note types).

## Browser matrix (actual interaction)

| Step | Part #77 | Labor #76 | Concern Tax & fee |
|---|---|---|---|
| Open Sales tax | OK | OK | OK |
| Re-click trigger dismiss | OK · value unchanged | OK | — |
| Outside pointer dismiss · modal/popover stays | OK | OK | Escape leaves popover open |
| Escape dismiss · parent stays | OK | OK | OK (menu null, popover still expanded) |
| Switch Sales tax → Shop fee | OK | OK | OK |
| Inspect both · Cancel editor | No confirm · modal closed | No confirm · modal closed | — |
| Chrome parity (height/pad/font, no `<select>`) | 32px / 4px 8px / 14px | same | same |

Recording: `r6-dismissal-matrix.webm`  
Stills: `r6-part77-fee-open.png`, `r6-labor76-fee-open.png`, `r6-concern-fee-open.png`, `r6-browser-part77-fee-open.png`  
Recorder: `record-matrix.mjs` (Playwright against Herd; not a CI gate)

## Tests

```text
node --test resources/js/ark-line-financial-dropdown.test.js \
  resources/js/ark-workspace-modal-dismissal.test.js
php artisan test --filter=FinancialTreatmentInheritance
```

## Release boundary

- PR #373 remains open; owner acceptance still incomplete until the owner re-walks.
- No merge, deploy, Forward activation, or supplier implementation.
