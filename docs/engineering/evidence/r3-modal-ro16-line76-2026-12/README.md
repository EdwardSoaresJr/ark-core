# R3 modal stability — RO #16 line #76 (exact failing URL)

URL: http://ark-ro-financial.test/app/repair-orders/16?editing_line=76

## Root cause
`http://ark-ro-financial.test` is **not a secure context** (`isSecureContext === false`), so `crypto.randomUUID` is undefined.

`arkWorksheetCollaboration` → `resolveWorksheetSessionToken()` called `crypto.randomUUID()` unguarded. That threw during worksheet `x-data` `Object.assign(...)`, so:

1. Worksheet Alpine never mounted (`editLine`, `partsMatrices` missing).
2. Line editor `arkPartPricing(..., partsMatrices, ...)` then threw `partsMatrices is not defined`.
3. Edit Labor modal rendered as inert HTML with a dead reactive tree — owner-visible instability / unusable editor.

RO #1 part checks could appear “stable” while RO #16 labor (this URL) failed hard because collaboration init runs on every RO show, and labor editing depends on a fully mounted pricing component.

## Fix
- Guarded UUID generation for non-secure HTTP (Herd).
- Inline `@js($partsMatrices)` into line-editor `x-data` (defense in depth).
- Keep dialog/content geometry stable; skip scroll-restore while modal open.

## 60s interaction (line 76)
- Dialog/content size constant: **720×844** (0 flips, 0 content flips)
- Alpine labor API present on every sample (70/70)
- Typed description, changed hours (2.00 ↔ 1.40), toggled advanced, closed, pencil-reopened, changed rate
- JS errors: none
- `isSecureContext: false`, `crypto.randomUUID: undefined` — fallback used

## Artifacts
- `00-before-fix-dead-alpine-short-modal.png` — pre-fix short inert modal
- `01-url-open-line76-alpine-healthy.png` — post-fix reactive labor editor
- `02-after-60s-interaction-stable.png` — still stable after interaction
- `04-line76-60s-recording.mp4` — 70s evidence reel (before/after + interaction)
