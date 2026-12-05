# Book APT branding precedence (Phase 1B proposal)

Backward compatible. Does **not** rewrite tenants whose `header_color` equals historical factory `#14304d`.

## Resolution order (customer-facing `--akb-*`)

1. **Explicit booking `header_color`** that is **not** `#14304d` → use as `--akb-brand` (tenant override).
2. **Factory `#14304d`** → inherit customer/Sites `--public-brand` / `--public-on-brand` when available (existing Phase 1A behavior).
3. **Optional** `accent_color`, `ink_color`, `font_family` from booking settings when set; otherwise inherit Sites/customer theme vars when present; otherwise safe fallbacks (`#171717` ink, system/Figtree stack).
4. Embed floating button continues to use raw stored `header_color` (unchanged contract).

## LugsNPlugs review tenant values (example only)

| Token | Value |
| --- | --- |
| Primary | `#007DA6` |
| Accent | `#E6A000` (decorative; primary CTAs remain cerulean) |
| Ink | `#171717` |
| Font | Figtree |

Not global ARK defaults. Other tenants are unaffected unless they set these fields.
