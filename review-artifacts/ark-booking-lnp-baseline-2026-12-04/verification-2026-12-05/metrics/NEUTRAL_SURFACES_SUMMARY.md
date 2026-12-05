# Neutral surfaces verification — 2026-12-05

Serving: Herd `ark-demo-local` → `arkstancl_booking_clean`. Launcher: website Request Appointment (parent `dialog.ark-book-modal::backdrop`).

## Computed values

### dark
| Token | Value |
|--|--|
| Parent modal backdrop | `rgba(0, 0, 0, 0.65)` |
| Parent backdrop-filter | `blur(4px)` |
| Unselected card background | `rgb(32, 34, 34)` |
| Selected card background | `rgb(32, 34, 34)` |
| Selected card border | `rgb(0, 125, 166)` |
| Unselected card border | `rgb(56, 56, 56)` |
| Checkbox accent | `rgb(0, 125, 166)` |
| Primary button background | `rgb(0, 125, 166)` |
| Selected question-option background | `rgb(32, 34, 34)` |
| Selected question-option border | `rgb(0, 125, 166)` |
| Unselected question-option background | `rgb(32, 34, 34)` |
| Selected == unselected card bg | **YES** |

### light
| Token | Value |
|--|--|
| Parent modal backdrop | `rgba(0, 0, 0, 0.65)` |
| Parent backdrop-filter | `blur(4px)` |
| Unselected card background | `rgb(255, 255, 255)` |
| Selected card background | `rgb(255, 255, 255)` |
| Selected card border | `rgb(0, 125, 166)` |
| Unselected card border | `rgba(23, 23, 23, 0.12)` |
| Checkbox accent | `rgb(0, 125, 166)` |
| Primary button background | `rgb(0, 125, 166)` |
| Selected question-option background | `rgb(255, 255, 255)` |
| Selected question-option border | `rgb(0, 125, 166)` |
| Unselected question-option background | `rgb(255, 255, 255)` |
| Selected == unselected card bg | **YES** |

## Screenshots (full browser composition)

- `popup/desktop-dark-services-backdrop.png`
- `popup/desktop-dark-details-backdrop.png`
- `popup/desktop-light-services-backdrop.png`
- `popup/desktop-light-details-backdrop.png`
- `popup/mobile-dark-services-backdrop.png`
- `popup/mobile-light-services-backdrop.png`
- `fullpage/desktop-dark-services-selection.png`
- `fullpage/desktop-light-services-selection.png`

## Verdict

PASS — neutral black backdrop; identical selected/unselected card surfaces; brand on border/accent/primary only.