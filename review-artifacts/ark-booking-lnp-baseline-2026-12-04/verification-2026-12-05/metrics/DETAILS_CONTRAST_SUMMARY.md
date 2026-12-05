# Service details contrast — post-fix (2026-12-05)

Measured on `lnpbaseline.ark-demo-local.test` after appearance-token injection via CustomerTheme light/dark authorities + ThemeColor::untilContrast for booking card/soft surfaces.

Threshold: normal text ≥ 4.5:1 (WCAG AA).

Effective foreground/background sampled from computed styles (element opaque background preferred).

## Full-page — light Service details

| Element | FG | BG | Ratio | AA |
|--|--|--|--|--|
| basket-label (Your visit) | #686868 | #f7f7f7 | 5.20:1 | pass |
| basket-chip | #171717 | #ffffff | 17.93:1 | pass |
| basket-chip-remove | #686868 | #ffffff | 5.57:1 | pass |
| add-a-service | #00779e | #f7f7f7 | 4.74:1 | pass |
| service-detail-heading | #171717 | #ffffff | 17.93:1 | pass |
| remove-service | #686868 | #ffffff | 5.57:1 | pass |
| question-label | #171717 | #ffffff | 17.93:1 | pass |
| optional-field-label | #686868 | #ffffff | 5.57:1 | pass |
| option-selected | #ffffff | #007da6 | 4.68:1 | pass |
| option-unselected | #171717 | #ffffff | 17.93:1 | pass |
| progress-indicator | #686868 | #ffffff | 5.57:1 | pass |
| back-action | #171717 | #f7f7f7 | 16.73:1 | pass |
| next-action | #ffffff | #007da6 | 4.68:1 | pass |
| input-placeholder | #686868 | #ffffff | 5.57:1 | pass |

## Full-page — dark Service details

| Element | FG | BG | Ratio | AA |
|--|--|--|--|--|
| basket-label (Your visit) | #cccccc | #181818 | 11.06:1 | pass |
| basket-chip | #f5f5f5 | #181818 | 16.29:1 | pass |
| basket-chip-remove | #cccccc | #181818 | 11.06:1 | pass |
| add-a-service | #3397b8 | #181818 | 5.29:1 | pass |
| service-detail-heading | #f5f5f5 | #202222 | 14.67:1 | pass |
| remove-service | #3397b8 | #202222 | 4.77:1 | pass |
| question-label | #cccccc | #202222 | 9.96:1 | pass |
| optional-field-label | #cccccc | #202222 | 9.96:1 | pass |
| option-selected | #ffffff | #007da6 | 4.68:1 | pass |
| option-unselected | #f5f5f5 | #121212 | 17.18:1 | pass |
| progress-indicator | #cccccc | #202222 | 9.96:1 | pass |
| back-action | #f5f5f5 | #202222 | 14.67:1 | pass |
| next-action | #ffffff | #007da6 | 4.68:1 | pass |
| input-placeholder | #cccccc | #181818 | 11.06:1 | pass |

## Screenshots captured

| Surface | File |
|--|--|
| Dark pop-up Service details (multi) | `popup/desktop-dark-details-multi.png` |
| Dark pop-up scrolled (nav visible) | `popup/desktop-dark-details-multi-scrolled-nav.png` |
| Light pop-up Service details (multi) | `popup/desktop-light-details-multi.png` |
| Mobile dark pop-up details | `popup/mobile-dark-details-multi.png` |
| Mobile light pop-up details | `popup/mobile-light-details-multi.png` |
| Dark full-page details | `fullpage/desktop-dark-details-multi.png` |
| Light full-page details | `fullpage/desktop-light-details-multi.png` |

## Verdict

All listed Service-details interactive text samples meet ≥ 4.5:1 in light and dark. No LugsNPlugs-specific hardcoding in generic booking CSS; links raised via Core `ThemeColor::untilContrast` against CustomerTheme surfaces.
