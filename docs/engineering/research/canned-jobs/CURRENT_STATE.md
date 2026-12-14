# Current source findings

Status: preliminary static inspection at Core 9b229261f2bf177f3b820a2bc6eba39066bc3830. Browser behavior and current main must be independently checked.

Source namespace: [WorkTemplates](https://github.com/EdwardSoaresJr/ark-core/tree/9b229261f2bf177f3b820a2bc6eba39066bc3830/app/Ark/Operations/WorkTemplates).

- WorkTemplate: title, description, internal note, recommendation intent/priority, information-only, ordering, retirement. Active search matches title/description. Preview includes line type, description and quantity/hours.
- WorkTemplateLine: type, description, quantity, unit price cents, part cost cents, position. No vendor, part number, category or vehicle applicability fields on these models as inspected.
- WorkTemplateSettingsController: create/update/duplicate/retire/restore; accepts labor, part, fee, note. No sublet in its current validation.
- ApplyWorkTemplateAction: creates ordinary concern/work group/RO lines and retains template provenance. Applies existing line pricing and totals services, records events, updates estimate lifecycle/documents/invoice. Does not intend later template edits to rewrite RO work. Existing internal note gets private audience attributes.
- Apply action substitutes '0' when part cost is null; investigate whether unknown cost becomes misleading zero cost or approval-ready work. Do not call it a proven user-facing defect without testing.
- Apply action appears to pass the same historical labor override to each labor blueprint; verify whether multi-line totals can duplicate aggregate hours.
- Labor default category/rate and explicit template prices interact with ordinary pricing authority; inspect exact behavior, including program prices, matrix, tax and fees.
- Related components: WorkTemplateSearchController, ApplyWorkTemplateController, HistoricalWorkRecallController, ResolveHistoricalWorkRecall, HistoricalMatchTier, HistoricalDrivetrainKey, HistoricalWorkRecallProjection; DemoWorkTemplatesSeeder, DemoHistoricalWorkRecallSeeder.
- Related tests: WorkTemplatesTest, HistoricalWorkRecallTest, LaborRateAuthorityTest, HistoricalDrivetrainKeyTest.
- UI labels observed in search: Common Jobs, Saved Work, Work Templates. Current management route family /app/settings/shop/work-templates.
- Not verified: save from existing RO, fixed package pricing, actual permissions, mobile workflow, UI click counts, migration effects, approval guards and compatibility with recently merged Vendor Management.

Trace routes, schema, views, JS, pricing, authorization, tenant boundaries and actual browser workflows. Compare latest main with this snapshot; record any changes. Keep historical recall observational, never OEM/book time.
