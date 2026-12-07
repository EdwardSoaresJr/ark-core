# Accessibility Manual Verification Checklist

**Canonical standard:** [ACCESSIBILITY.md](./ACCESSIBILITY.md)  
**Companion:** Automated axe/Playwright checks (product repos) — complementary, not a substitute.

Use this checklist for new or modified user interfaces. Record surface, URL/build, appearance (light/dark), date, and tester.

## Distinguishing automated vs manual

| Check type | What it covers | What it misses |
|---|---|---|
| Automated (axe-core etc.) | Many markup/contrast/name/role issues | Keyboard task completion, SR phrasing, focus restore quality, calendar UX, cognitive load |
| Manual (this doc) | Real interaction and AT behavior | Exhaustive markup linting at scale |

Both are required for UI that customers or staff use to complete tasks.

## Environment baselines

- **Desktop keyboard:** latest stable Chrome or Safari; keyboard only (no pointer).
- **Screen reader:** VoiceOver + Safari on macOS (primary ARK manual baseline).
- **Viewport / reflow:** 1280×720 nominal, then 320 CSS px width.
- **Text resize:** browser or OS text scaling to approximately 200%.
- **Appearances:** light and dark (explicit toggle and/or `prefers-color-scheme` / product appearance controls).
- **Touch:** phone-sized viewport or device; primary booking/portal tasks.

## A. Keyboard-only navigation

- [ ] All interactive controls reachable with Tab / Shift+Tab / arrows where expected
- [ ] No unexpected keyboard traps outside modal patterns
- [ ] Primary task completable without a pointer
- [ ] Skip link or landmark bypass works on multi-region pages
- [ ] Custom widgets (tabs, menus, calendars) follow expected key behavior

## B. Visible focus and focus order

- [ ] Focus indicator always visible on focused controls
- [ ] Focus order matches visual/reading order
- [ ] Focused control is not fully obscured by sticky headers/footers/modals
- [ ] After dynamic updates, focus lands in a sensible place

## C. VoiceOver + Safari (macOS)

- [ ] Page/view announces a sensible title/heading context
- [ ] Landmarks/regions are navigable
- [ ] Buttons/links announce correct names and states
- [ ] Form fields announce label, type, required, and invalid states
- [ ] Status/loading/error messages are announced (live regions or focus moves)

## D. Forms, validation, and error recovery

- [ ] Every field has a visible label or durable accessible name
- [ ] Instructions appear before first failure when needed
- [ ] Submit with empty/invalid data: errors identified per field
- [ ] Error text is associated with the control (not color-only)
- [ ] User can correct and resubmit without losing unrelated input unexpectedly
- [ ] Authentication flows allow paste/autofill; no inaccessible sole challenge when ARK controls auth

## E. Modal opening, closing, and focus restoration

- [ ] Opening moves focus into the dialog/drawer
- [ ] Focus stays within the modal while open (documented trap)
- [ ] Escape and explicit close control work
- [ ] Close restores focus to the control that opened the modal
- [ ] Background content is inert to AT while open

## F. Calendar navigation (Book APT and similar)

- [ ] Month/year controls operable by keyboard
- [ ] Day grid navigable; selected/disabled/today states perceivable
- [ ] Choosing a date updates accessible state and moves task forward
- [ ] Time selection is keyboard operable with clear selected state

## G. Text resizing (200%) and reflow (320 CSS px)

- [ ] At ~200% text size, content remains readable and operable
- [ ] No essential clipped text or overlapping controls
- [ ] At 320 CSS px width, text blocks reflow without requiring two-axis scrolling (except exempt tables/maps/etc.)
- [ ] Sticky UI does not permanently hide focused or essential content

## H. Mobile touch interactions

- [ ] Primary actions have adequate target size/spacing
- [ ] Gestures required for essential tasks have a single-pointer alternative
- [ ] Mobile menus open/close accessibly and return focus appropriately

## I. Light and dark appearance

- [ ] Text and control contrast remain acceptable in both appearances
- [ ] Focus indicators remain visible in both appearances
- [ ] Brand-derived colors do not produce unreadable text/links/buttons
- [ ] Status colors are not the only state cue

## J. Images, media, and status

- [ ] Informative images have meaningful alternatives
- [ ] Decorative images are hidden from AT
- [ ] Loading/empty/success statuses are perceivable without vision alone
- [ ] Non-essential motion respects reduced-motion preferences

## Result recording

For each failed item, record:

1. Surface / screen / component
2. Steps to reproduce
3. Severity: **blocker** (task impossible), **serious**, **moderate**, **minor**
4. WCAG criterion ID(s) if known
5. Owner and remediation status (fixed / tracked debt / deferred with rationale)

Attach automated report IDs/paths when available. Do not mark a surface “conformant” from this checklist alone without broader evidence.
