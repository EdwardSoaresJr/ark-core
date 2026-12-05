# Website fidelity findings — LugsNPlugs baseline replica

## Verdict

After restoring archive `lnp-baseline-revision-website-final-acceptance-20261204T202058Z` (SHA256 `6b380197…`) into isolated synthetic tenant `lnpbaseline.ark-demo-local.test` and aligning the Sites CSS scoping + production Vite build, the local marketing homepage, service, warranty, footer, and light/dark surfaces now match the accepted live website structure, tokens, photography, and chrome.

ARK Booking at `/book` inherits the same Sites header/footer, logo, cerulean/goldenrod/charcoal tokens, and Figtree typography.

## Newer authoritative baseline?

No. Production host `ark-saas-prod-1` and closeout docs still name `lnp-baseline-revision-website-final-acceptance-20261204T202058Z` as current authoritative. No newer owner-accepted website revision was found.

## Restoration identity

| Item | Value |
|--|--|
| Archive | `lnp-baseline-revision-website-final-acceptance-20261204T202058Z` |
| Archive SHA256 | `6b38019758ed839ef3901ff00694508323e7ff35473ff6bf1ecd8c42ba911987` |
| data.json SHA256 | `c92763944e29b39ddf5c86a3c96c45c9cfde3694e5baba128f1cf5aef5c600f9` |
| Compatible app revision | `5c01b913071aedf44b8afccdf5a5c9bb69f43fbc` |
| Import result | 60 pages, 60 designs, 36 media, 2 layout parts, 149 redirects |
| Local tenant | `c9d205a9-1d3c-469c-bb58-b6c04c09d314` |
| Review URL | http://lnpbaseline.ark-demo-local.test/ |
| Booking URL | http://lnpbaseline.ark-demo-local.test/book |

## Root causes that blocked first-pass fidelity

These were **application/environment** issues — the website archive was not modified.

1. **Media written to the wrong worktree storage**  
   Import ran under `ark-stancl-book-apt-1c` while Herd initially served `ark-stancl-demo-comms`. Assets 404’d until media was copied into the serving tenant storage.

2. **Missing `sites_layout_parts` migrations on the synthetic tenant**  
   Import silently skipped layout parts when tables were absent (`layouts=2` reported from archive count). After migrating `2026_12_02_120000_create_sites_website_layout` (+ draft/published settings) and re-importing, header/footer chrome returned.

3. **Vite CSS mismatch**  
   Local demo build (`app-CM_XxP7S.css`) lacked the production Sites presentation cascade. Copied production `public/build` (`app-f0sAy_zr.css`) from the compatible host.

4. **`sites-cms` `PageDesignRenderer::scopeCss` ignored chrome prefix**  
   Older local `ark/sites-cms` hard-prefixed all CSS with `.arksites-design`, but website chrome lives **outside** that wrapper. Icons/buttons exploded to ~1400px header height. Production `scopeCss($css, $prefix, $allowFixed)` respects `.arksites-chrome-header`. Local renderer patched from production for this replica.

## Remaining visual discrepancies (documented, not website mutations)

| Discrepancy | Notes |
|--|--|
| PublicDemo notice bar | Expected on synthetic local replica; production has no demo banner. |
| Synthetic phone `(719) 555-0140` | Isolation safeguard; production uses live shop number. |
| Address/hours in chrome | Local shop settings synthetic; production Chelton Loop contact remains in CMS page bodies. |
| Herd Studio overlay | Local-only developer chrome in screenshots. |
| Booking product shell | `/book` correctly uses Sites chrome + cerulean; some form control borders still use slate `#0f172a` in booking CSS — product polish remaining (not marketing website). |
| App revision mix | Serving Phase 1C Sites/Booking packages + production Vite build + production `scopeCss`. Compatible archive revision remains `5c01b913`. |
| Dark-mode shell navy (fixed) | Served Core `CustomerTheme` still used administrative slate dark surfaces (`#0f172a` / `#1d2537`). Production / current Core uses charcoal `#121212`. Patched local served Core theme to charcoal so dark appearance matches live LNP — not a CMS archive issue. |

## Evidence tree

- `live/` — production https://lugsnplugs.com screenshots (desktop/phone, light/dark)
- `local/` — restored replica screenshots
- `compare/side-by-side-*.png` — paired comparisons
- `meta/` — archive APPLICATION/INTEGRITY/RESTORE record

## Isolation safeguards

- Synthetic tenant + PublicDemo (demo verification channel)
- `MAIL_MAILER=log`
- No production customer/credential import
- No writes to live lugsnplugs.com CMS
- Import destination is local UUID only (RecoveryGuardrails block production LNP without explicit flag)
