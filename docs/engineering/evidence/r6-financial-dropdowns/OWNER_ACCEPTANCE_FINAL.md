# Owner acceptance — PR #373 final

**Recorded:** 2026-12-12  
**PR:** https://github.com/EdwardSoaresJr/ark-core/pull/373  
**Owner-accepted UI SHA:** `500c54251450b8d9f1a070145b53b6ad5920c47a`  
**Branch:** `feat/ro-financial-controls`

## Decision

The owner completed R6 visual acceptance and approved the corrected financial-controls interface at the SHA above.

## Preserved corrections (R1–R6)

- Per-line and concern-level financial treatment
- Tax jurisdiction and tax group management
- Historical authorized tax treatment integrity
- Accurate financial previews
- Compact concern toolbar
- Explicit pencil edit actions
- Stable modal behavior
- Existing part selling price preservation
- Accurate unsaved-changes protection
- Clean editing URL and workspace state
- Consistent financial dropdown appearance and dismissal
- Integrated payment timestamp authority
- Contextual ARK Pay onboarding actions

## Release tip note

Post-acceptance CI gate alignment (test expectations + known-failure baseline cleanup for copy/catalog already accepted in product) may advance the PR head beyond the UI acceptance SHA. Product behavior accepted at `500c5425` is not reopened.

## Boundaries

- No Forward activation
- Immutable VizyPay certification RC unchanged: Core `295599dc` · Stancl `482cbe5a`
- No production deployment without a separate explicit owner authorization
