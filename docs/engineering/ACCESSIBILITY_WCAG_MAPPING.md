# WCAG 2.2 AA Requirements Mapping

**Canonical standard:** [ACCESSIBILITY.md](./ACCESSIBILITY.md)  
**Official source:** [W3C WCAG 2.2](https://www.w3.org/TR/WCAG22/)

This mapping translates WCAG 2.2 Level A and AA success criteria into ARK engineering expectations. It does not replace the W3C text. When in doubt, the official criterion wins.

**Legend**

- **Mandatory** — Required for ARK-controlled UI targeting WCAG 2.2 AA.
- **Recommended** — Usability improvement or AAA-oriented practice; not an automatic release blocker.
- **Conditional** — Applies when the feature exists on the surface under test.

## Perceivable

| ID | Name | Level | ARK status | Engineering notes |
|---|---|---|---|---|
| 1.1.1 | Non-text Content | A | Mandatory | Alt text / decorative handling for images, icons, charts ARK renders |
| 1.2.1–1.2.5 | Time-based Media | A/AA | Conditional | Only when ARK ships audio/video; provide captions/alternatives as applicable |
| 1.3.1 | Info and Relationships | A | Mandatory | Semantic structure, labels, tables, lists |
| 1.3.2 | Meaningful Sequence | A | Mandatory | Reading/focus order matches meaning |
| 1.3.3 | Sensory Characteristics | A | Mandatory | Instructions must not rely on shape/color/location alone |
| 1.3.4 | Orientation | AA | Mandatory | Do not lock portrait/landscape unless essential |
| 1.3.5 | Identify Input Purpose | AA | Mandatory | Autocomplete / input purpose where collecting common user data |
| 1.4.1 | Use of Color | A | Mandatory | Color not the only error/state cue |
| 1.4.2 | Audio Control | A | Conditional | Autoplaying audio must be controllable |
| 1.4.3 | Contrast (Minimum) | AA | Mandatory | Text contrast; includes light/dark and brand-derived text |
| 1.4.4 | Resize Text | AA | Mandatory | Usable at 200% text size |
| 1.4.5 | Images of Text | AA | Mandatory | Prefer real text; exceptions for logos/essential branding |
| 1.4.10 | Reflow | AA | Mandatory | 320 CSS px reflow for text content |
| 1.4.11 | Non-text Contrast | AA | Mandatory | UI controls, focus indicators, graphics needed to understand content |
| 1.4.12 | Text Spacing | AA | Mandatory | No loss when user adjusts spacing metrics |
| 1.4.13 | Content on Hover or Focus | AA | Conditional | Dismissible, hoverable, persistent tooltips/popovers ARK shows |

## Operable

| ID | Name | Level | ARK status | Engineering notes |
|---|---|---|---|---|
| 2.1.1 | Keyboard | A | Mandatory | Full task completion by keyboard |
| 2.1.2 | No Keyboard Trap | A | Mandatory | Except managed modal traps with documented exit |
| 2.1.4 | Character Key Shortcuts | A | Conditional | Single-key shortcuts must be remappable/disableable if present |
| 2.2.1 | Timing Adjustable | A | Conditional | Session/time limits adjustable when ARK imposes them |
| 2.2.2 | Pause, Stop, Hide | A | Conditional | Moving/blinking/scrolling content controls |
| 2.3.1 | Three Flashes or Below Threshold | A | Mandatory | No violating flashes |
| 2.4.1 | Bypass Blocks | A | Mandatory | Skip link or landmark equivalent on multi-region pages |
| 2.4.2 | Page Titled | A | Mandatory | Descriptive document titles |
| 2.4.3 | Focus Order | A | Mandatory | Logical focus order |
| 2.4.4 | Link Purpose (In Context) | A | Mandatory | Understandable link names |
| 2.4.5 | Multiple Ways | AA | Conditional | Site-level findability (CMS/sites); less relevant to single-purpose flows |
| 2.4.6 | Headings and Labels | AA | Mandatory | Descriptive headings/labels |
| 2.4.7 | Focus Visible | AA | Mandatory | Visible focus indicator |
| 2.4.11 | Focus Not Obscured (Minimum) | AA | Mandatory | Focused item not entirely hidden by sticky UI |
| 2.4.12 | Focus Not Obscured (Enhanced) | AAA | Recommended | Prefer fully visible focused items |
| 2.4.13 | Focus Appearance | AAA | Recommended | Stronger focus styling beyond minimum |
| 2.5.1 | Pointer Gestures | A | Conditional | Path-based gestures need single-pointer alternative |
| 2.5.2 | Pointer Cancellation | A | Mandatory | Prefer activation on up-event with abort/undo |
| 2.5.3 | Label in Name | A | Mandatory | Accessible name contains visible label text |
| 2.5.4 | Motion Actuation | A | Conditional | Device motion not required without alternative |
| 2.5.7 | Dragging Movements | AA | Conditional | Drag-only UI needs a non-drag alternative |
| 2.5.8 | Target Size (Minimum) | AA | Mandatory | Minimum target size/spacing for pointer targets |

## Understandable

| ID | Name | Level | ARK status | Engineering notes |
|---|---|---|---|---|
| 3.1.1 | Language of Page | A | Mandatory | `lang` on document |
| 3.1.2 | Language of Parts | AA | Conditional | Mark language changes in ARK content |
| 3.2.1 | On Focus | A | Mandatory | Focus must not surprise-change context |
| 3.2.2 | On Input | A | Mandatory | Changing a control must not unexpected-submit/navigate without notice |
| 3.2.3 | Consistent Navigation | AA | Conditional | Repeated nav consistent on multi-page surfaces |
| 3.2.4 | Consistent Identification | AA | Mandatory | Same component = same name/identification |
| 3.2.6 | Consistent Help | A | Conditional | Help mechanisms consistent when provided |
| 3.3.1 | Error Identification | A | Mandatory | Detectable, described errors |
| 3.3.2 | Labels or Instructions | A | Mandatory | Labels/instructions before input |
| 3.3.3 | Error Suggestion | AA | Mandatory | Suggestions when known and secure |
| 3.3.4 | Error Prevention (Legal, Financial, Data) | AA | Conditional | Confirm/review for payments and high-stakes submissions |
| 3.3.7 | Redundant Entry | A | Conditional | Avoid re-entry of previously provided info in multi-step flows |
| 3.3.8 | Accessible Authentication (Minimum) | AA | Mandatory | Auth must not rely solely on cognitive function tests ARK controls |
| 3.3.9 | Accessible Authentication (Enhanced) | AAA | Recommended | Prefer password managers / copy-paste friendly flows |

## Robust

| ID | Name | Level | ARK status | Engineering notes |
|---|---|---|---|---|
| 4.1.1 | Parsing | — | Obsolete in WCAG 2.2 | Prefer valid, resilient markup; do not treat as separate SC |
| 4.1.2 | Name, Role, Value | A | Mandatory | Correct roles/states/properties for custom widgets |
| 4.1.3 | Status Messages | AA | Mandatory | Status/loading/success via accessible announcements |

## ARK-specific application notes

1. **Tenant brand colors** — Treat derived brand text/link/button colors as subject to 1.4.3 and 1.4.11. Platform contrast derivation is mandatory where ARK chooses the pairing.
2. **Calendars and booking widgets** — Keyboard grid navigation, selected/disabled state announcement, and focus restoration are mandatory under 2.1.1, 4.1.2, and 2.4.3.
3. **Modals / drawers** — Focus trap + restore maps to 2.1.2 and 2.4.3; Escape/close labeling maps to 4.1.2.
4. **Reduced motion** — Not a numbered WCAG SC alone; treat as mandatory ARK engineering requirement aligned with vestibular accessibility practice and 2.3.x intent for non-essential motion.
5. **AAA criteria** listed as Recommended unless a surface owner elevates them.

## Evidence expectations

To support a surface-level “targets WCAG 2.2 AA” engineering statement:

- Automated axe (or equivalent) report for the surface version
- Completed manual checklist excerpt for changed flows
- Debt register entries for known gaps with severity and owner

Full public conformance claims require a broader evaluation beyond this mapping alone.
