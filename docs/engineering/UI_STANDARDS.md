# Staff UI standards

Canonical presentation for the authenticated shop application. This file is development guidance. It does not restate the product boundary.

Staff pages use the Tabler shell and ARK branding. Customer portal pages, public websites, printable documents, wall displays, and other independently branded surfaces keep their own themes.

## Layout

Every reachable staff page opts in:

```blade
<x-operations.app title="Customers" ui="tabler">
    <x-tabler.page layout="fluid" title="Customers">
```

Use the workspace layouts in [TABLER.md](TABLER.md): `fluid`, `focused`, `split`, or `canvas`. Put the page title and actions in `<x-tabler.page>`. Do not add a second heading row above the content.

New pages reuse shared Tabler components. Do not add page-specific stylesheets or a second layout system.

## Components

| Pattern | Canonical markup |
| --- | --- |
| Page header and actions | `<x-tabler.page>` with `<x-tabler.page-action>` |
| Cards and section headings | `.card`, `.card-header`, `.card-title`, `.subheader` |
| Buttons | `.btn`, `.btn-primary` for the one main action, `.btn-list` |
| Fields and selectors | `.form-label`, `.form-control`, `.form-select`, `.form-check` |
| Tables and money | `.table.table-vcenter.card-table`, `.ark-money` for figures |
| Tabs | `.nav-tabs` or `.nav-pills` |
| Dialogs and drawers | Tabler `.modal` / `data-bs-*`, or `<x-tabler.workspace-modal>` |
| Contextual help | `<x-operations.question-help>` or `<x-tabler.help-tip>` |
| Status | `.badge`, `<x-tabler.status-badge>` |
| Empty results | `<x-tabler.empty-state>` |

## Capitalization

User-facing labels, navigation, buttons, field labels, tabs, and section headings use Title Case: Pricing Guide, Manage Groups, Gross Profit Adjustment, Live Price Preview, Payment Methods, Parts Catalogs, Time Clock, Tech Production, Save Draft, Review & Activate.

Explanatory prose, helper text, empty-state sentences, and instructional placeholders stay in sentence case. Short field-name placeholders such as First Name may use Title Case. Keep acronyms, brand names, customer data, and technician-entered content unchanged.

Correct the source string. Do not apply a global CSS `text-transform` rule.

## ARKademy

ARKademy pages use the same Tabler shell. A deep link such as `/app/learn/admin/parts-pricing` shows that guide first. Training navigation, progress, media, and print selection stay available beside or after the article. The printable guide sheet keeps `layouts.learn-print`.

## Remaining exceptions

Do not remove `app.css` from Tabler pages while these remain:

- Shop Settings Communications body and conversation event rows, owned by the communications workstream, still render in `.ark-legacy` islands.
- Printable estimate bodies, repair-order print helpers, and the PartsTech toolbar group stay in islands so printing and catalog colors do not change.
- Unreachable legacy views (`operations/intake/index`, conversation reply, communications attention, communications workboard, briefing, advisor triage) are not staff destinations. Remove them in a cleanup change rather than migrating them.
- Customer portal, public website, installer, guest sign-in, wall displays, and the ARKademy print sheet are independently branded.
- Communications lane labels such as `Needs attention`, the internal-note badge `Staff only`, and composer labels such as `Internal note` stay in the communications workstream contract, including mobile projections and lane comparisons. Staff chrome around those lanes still uses the Tabler shell.
- Report and briefing metric labels such as `Car count` and `Invoice total` stay in the reporting projections. Estimate and invoice rail figures such as `Invoice total`, `Estimate total`, `Owe today`, and `Suggested deposit` keep those metric names. Report section headings and staff table headers around those figures use Title Case.

`StaffUiConsistencyTest` fails when a reachable staff view omits `ui="tabler"`, when ARKademy leaves the Tabler shell, or when a stylesheet forces Title Case with `text-transform`.
