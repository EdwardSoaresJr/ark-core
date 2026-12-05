# Full-page vs pop-up comparison

| Concern | Full `/book` | Website pop-up |
|---------|--------------|----------------|
| Font | Figtree via Sites/customer theme | Same stack + Google Figtree load inside iframe |
| Appearance | `html.dark` from site cookie | `appearance=light\|dark` query from parent |
| Header | Quiet `akb-header--progress` + intro H1 | Same quiet progress chrome (no solid brand bar) |
| Site chrome | Sites header/footer | None (modal only) |
| Next/Back | Page footer actions | Sticky embed footer; not clipped (desktop/mobile verified) |
| Steps | services → details → … | Same progressive disclosure |

Screenshots: `../fullpage/` and `../popup/`.
