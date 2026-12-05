# Book APT branding resolution (Phase 1C)

## Modes

| `branding_mode` | Behavior |
| --- | --- |
| `` (empty / legacy) | Factory `#14304d` still means inherit Sites/customer brand. Any other `header_color` is treated as custom. Existing tenants unchanged. |
| `inherit` | Always follow customer/Sites `--public-brand` / on-brand tokens. |
| `custom` | Use booking `header_color` even when it equals `#14304d`. |

## Optional overrides

When set (valid `#rrggbb`): `accent_color`, `ink_color`.  
When set (non-empty): `font_family`.  
Otherwise inherit Sites/customer theme variables, then safe fallbacks.

## Shell continuity

Resolved `--akb-brand` / `--akb-link` also set `--public-brand` / `--public-link` on the booking page so the surrounding customer shell matches the form.

## Embed

Floating button continues to use stored `header_color` (unchanged contract).

## LugsNPlugs reference values (tenant example only)

Cerulean `#007DA6`, Goldenrod `#E6A000`, Charcoal `#171717`, Figtree. Not global ARK defaults.
