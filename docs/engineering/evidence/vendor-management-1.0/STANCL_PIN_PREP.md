# Stancl dependency update — prepared, not applied

## Pin target (after Core merge)

| Field | Value |
| --- | --- |
| Core merge SHA | `9b229261f2bf177f3b820a2bc6eba39066bc3830` |
| Feature tip inside merge | `a7563df384750031a430595e7895ee79f78e4a7b` |
| Prior production Core tip | `800d0e7901f09aaf4c63d9d38bb53750162f670d` |
| Prior Stancl pin (production) | `b11435f88201c876a785bf9f5bfb01576328a8a8` |

Moving the Stancl `pin` to `9b229261…` is a **separate ARK Shop change**. Merging Core does not move the pin.

## Hold

**Staging is reserved for VizyPay demonstration and certification readiness.**

Do **not**:

- Update the Stancl production or staging pin for Vendor Management yet
- Run hosted shop-release / migrate Vendor Management on staging
- Deploy to production
- Change payment configuration or VizyPay certification RC

When VizyPay releases staging for normal development, follow `STAGING_RELEASE_PREP.md` verification (migration counts, supplier name preservation, part/sublet authoring, vendor-only pricing, Square readiness), then open the Stancl pin PR.

## Suggested Shop PR title (later)

`Pin Core 9b229261 for Vendor Management 1.0 (staging after VizyPay hold)`
