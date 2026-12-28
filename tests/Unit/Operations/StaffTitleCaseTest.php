<?php

test('staff labels use the corrected Title Case', function (string $path, array $labels): void {
    $source = file_get_contents(dirname(__DIR__, 3).'/'.$path);
    expect($source)->toBeString();

    // Inspection category names are stored matching values, separate from display labels.
    if ($path === 'app/Ark/Operations/Inspections/InspectionPhysicalSectionMap.php') {
        expect($source)->toContain("'categories' => ['Rear axle']");
        $source = str_replace("'categories' => ['Rear axle']", '', $source);
    }

    foreach ($labels as [$previous, $expected]) {
        expect($source)->toContain($expected);
        foreach (["'", '"', '>'] as $open) {
            foreach (["'", '"', '<'] as $close) {
                $legacy = $open.$previous.$close;
                expect($source)->not->toContain($legacy);
            }
        }
    }
})->with([
    'app/Ark/Mobile/MobileCustomerWorkspaceLayoutEngine.php' => ['app/Ark/Mobile/MobileCustomerWorkspaceLayoutEngine.php', [
        ['Check In customer', 'Check-In Customer'],
    ]],
    'app/Ark/Mobile/MobileCustomerWorkspaceProjection.php' => ['app/Ark/Mobile/MobileCustomerWorkspaceProjection.php', [
        ['Schedule appointment', 'Schedule Appointment'],
        ['Send estimate', 'Send Estimate'],
        ['Send inspection', 'Send Inspection'],
        ['Send payment link', 'Send Payment Link'],
    ]],
    'app/Ark/Mobile/MobileOrientationProjection.php' => ['app/Ark/Mobile/MobileOrientationProjection.php', [
        ['All apps', 'All Apps'],
        ['My work', 'My Work'],
        ['New intake', 'New Intake'],
    ]],
    'app/Ark/Mobile/MobileVehicleWorkspaceProjection.php' => ['app/Ark/Mobile/MobileVehicleWorkspaceProjection.php', [
        ['Open repair order', 'Open Repair Order'],
        ['Text customer', 'Text Customer'],
    ]],
    'app/Ark/Mobile/RepairOrderWorkspaceIntelligenceProjection.php' => ['app/Ark/Mobile/RepairOrderWorkspaceIntelligenceProjection.php', [
        ['Review estimate scope', 'Review Estimate Scope'],
    ]],
    'app/Ark/Operations/Briefing/Rules/CustomerWaitingResponseBriefingRule.php' => ['app/Ark/Operations/Briefing/Rules/CustomerWaitingResponseBriefingRule.php', [
        ['Reply to customer', 'Reply to Customer'],
    ]],
    'app/Ark/Operations/Briefing/Rules/LargeEstimateAgingBriefingRule.php' => ['app/Ark/Operations/Briefing/Rules/LargeEstimateAgingBriefingRule.php', [
        ['Review estimate', 'Review Estimate'],
    ]],
    'app/Ark/Operations/Briefing/Rules/RevenueMovementBriefingRule.php' => ['app/Ark/Operations/Briefing/Rules/RevenueMovementBriefingRule.php', [
        ['View end of day', 'View End of Day'],
    ]],
    'app/Ark/Operations/Briefing/Rules/WaitingPartsBriefingRule.php' => ['app/Ark/Operations/Briefing/Rules/WaitingPartsBriefingRule.php', [
        ['Open repair order', 'Open Repair Order'],
    ]],
    'app/Ark/Operations/EstimatePricing/LineFinancialOptionsPresenter.php' => ['app/Ark/Operations/EstimatePricing/LineFinancialOptionsPresenter.php', [
        ['Exclude from shop fee calculation', 'Exclude from Shop Fee Calculation'],
        ['Include in shop fee calculation', 'Include in Shop Fee Calculation'],
        ['Shop default', 'Shop Default'],
    ]],
    'app/Ark/Operations/Inspections/InspectionPhysicalSectionMap.php' => ['app/Ark/Operations/Inspections/InspectionPhysicalSectionMap.php', [
        ['Back on the ground', 'Back on the Ground'],
        ['On the lift', 'On the Lift'],
        ['Rear axle', 'Rear Axle'],
        ['Road test', 'Road Test'],
    ]],
    'app/Ark/Operations/Intake/VisitCheckInAction.php' => ['app/Ark/Operations/Intake/VisitCheckInAction.php', [
        ['New visit', 'New Visit'],
    ]],
    'app/Ark/Operations/LaborGuides/Rte/RepairTimeEngine.php' => ['app/Ark/Operations/LaborGuides/Rte/RepairTimeEngine.php', [
        ['Labor times', 'Labor Times'],
    ]],
    'app/Ark/Operations/Leads/WebsiteLeadRequestPresentation.php' => ['app/Ark/Operations/Leads/WebsiteLeadRequestPresentation.php', [
        ['Preferred visit', 'Preferred Visit'],
    ]],
    'app/Ark/Operations/PartsPricing/PartsPricingPresets.php' => ['app/Ark/Operations/PartsPricing/PartsPricingPresets.php', [
        ['Pricing group', 'Pricing Group'],
    ]],
    'app/Ark/Operations/PartsPricing/PartsPricingScenarioComparator.php' => ['app/Ark/Operations/PartsPricing/PartsPricingScenarioComparator.php', [
        ['Category pricing strategy', 'Category Pricing Strategy'],
        ['Hybrid Progressive Pricing adjusted toward a blended margin target', 'Hybrid Progressive Pricing Adjusted Toward a Blended Margin Target'],
        ['Target Gross Margin pricing', 'Target Gross Margin Pricing'],
    ]],
    'app/Ark/Operations/RepairOrders/OperationalIdentityPresenter.php' => ['app/Ark/Operations/RepairOrders/OperationalIdentityPresenter.php', [
        ['Mileage in', 'Mileage In'],
        ['Mileage out', 'Mileage Out'],
        ['Reach via', 'Reach Via'],
    ]],
    'app/Ark/Operations/RepairOrders/RepairOrderEstimateInstrumentProjection.php' => ['app/Ark/Operations/RepairOrders/RepairOrderEstimateInstrumentProjection.php', [
        ['Customer approval', 'Customer Approval'],
        ['Parts procurement', 'Parts Procurement'],
        ['Repair order profitability', 'Repair Order Profitability'],
    ]],
    'app/Ark/Operations/RepairOrders/RepairOrderLineItemPresentation.php' => ['app/Ark/Operations/RepairOrders/RepairOrderLineItemPresentation.php', [
        ['Customer price', 'Customer Price'],
        ['Gross margin', 'Gross Margin'],
        ['Next action', 'Next Action'],
        ['Order status', 'Order Status'],
        ['Pricing category', 'Pricing Category'],
        ['Pricing method', 'Pricing Method'],
        ['Quote supplier', 'Quote Supplier'],
        ['Save old part', 'Save Old Part'],
        ['Shop fee', 'Shop Fee'],
        ['Unit cost', 'Unit Cost'],
    ]],
    'app/Ark/Operations/RepairOrders/RepairOrderLinePartMetadata.php' => ['app/Ark/Operations/RepairOrders/RepairOrderLinePartMetadata.php', [
        ['Part source', 'Part Source'],
        ['Part type', 'Part Type'],
        ['Warranty impact', 'Warranty Impact'],
    ]],
    'app/Ark/Operations/RepairOrders/RepairOrderPrintMenuProjection.php' => ['app/Ark/Operations/RepairOrders/RepairOrderPrintMenuProjection.php', [
        ['Check In sheet', 'Check-In Sheet'],
        ['Tech sheet', 'Tech Sheet'],
    ]],
    'app/Ark/Operations/Scoreboard/ShopOperatingScoreboardPeriod.php' => ['app/Ark/Operations/Scoreboard/ShopOperatingScoreboardPeriod.php', [
        ['Last 30 days', 'Last 30 Days'],
        ['Last 7 days', 'Last 7 Days'],
        ['Last 90 days', 'Last 90 Days'],
        ['This month', 'This Month'],
        ['This week', 'This Week'],
    ]],
    'app/Ark/Operations/WorkTemplates/WorkTemplatePreviewController.php' => ['app/Ark/Operations/WorkTemplates/WorkTemplatePreviewController.php', [
        ['New concern', 'New Concern'],
    ]],
    'resources/js/ark-conversation-quick-reply.js' => ['resources/js/ark-conversation-quick-reply.js', [
        ['Open photo', 'Open Photo'],
    ]],
    'resources/js/ark-deposit-breakdown.js' => ['resources/js/ark-deposit-breakdown.js', [
        ['Close deposit breakdown', 'Close Deposit Breakdown'],
    ]],
    'resources/js/ark-learn-progress.js' => ['resources/js/ark-learn-progress.js', [
        ['Full guide', 'Full Guide'],
    ]],
    'resources/js/ark-workspace-tabs.js' => ['resources/js/ark-workspace-tabs.js', [
        ['Close workspace', 'Close Workspace'],
        ['Recognize customer', 'Recognize Customer'],
        ['Unsaved changes', 'Unsaved Changes'],
    ]],
    'resources/views/components/operations/print-helpers.blade.php' => ['resources/views/components/operations/print-helpers.blade.php', [
        ['Check RO printer', 'Check RO Printer'],
        ['Check key tag printer', 'Check Key Tag Printer'],
        ['Check printers', 'Check Printers'],
    ]],
    'resources/views/components/operations/question-help.blade.php' => ['resources/views/components/operations/question-help.blade.php', [
        ['Learn more', 'Learn More'],
    ]],
    'resources/views/components/tabler/page-context.blade.php' => ['resources/views/components/tabler/page-context.blade.php', [
        ['More page actions', 'More Page Actions'],
    ]],
    'resources/views/operations/canned-jobs/show.blade.php' => ['resources/views/operations/canned-jobs/show.blade.php', [
        ['Review duplicate', 'Review Duplicate'],
    ]],
    'resources/views/operations/communications/workspace/partials/organize-actions.blade.php' => ['resources/views/operations/communications/workspace/partials/organize-actions.blade.php', [
        ['Pin for me', 'Pin for Me'],
        ['Pin for shop', 'Pin for Shop'],
        ['Unpin for me', 'Unpin for Me'],
        ['Unpin for shop', 'Unpin for Shop'],
    ]],
    'resources/views/operations/communications/workspace/partials/section-nav.blade.php' => ['resources/views/operations/communications/workspace/partials/section-nav.blade.php', [
        ['Filters active', 'Filters Active'],
    ]],
    'resources/views/operations/directory/organizations/show.blade.php' => ['resources/views/operations/directory/organizations/show.blade.php', [
        ['Internal notes', 'Internal Notes'],
        ['Linked customer', 'Linked Customer'],
    ]],
    'resources/views/operations/directory/people/show.blade.php' => ['resources/views/operations/directory/people/show.blade.php', [
        ['Internal notes', 'Internal Notes'],
    ]],
    'resources/views/operations/intake/create.blade.php' => ['resources/views/operations/intake/create.blade.php', [
        ['Check in Navigation', 'Check-In Navigation'],
    ]],
    'resources/views/operations/owner/partials/call-intelligence-coaching-debrief.blade.php' => ['resources/views/operations/owner/partials/call-intelligence-coaching-debrief.blade.php', [
        ['Clear Pinned Follow-up After Saving', 'Clear Pinned Follow-Up After Saving'],
    ]],
    'resources/views/operations/owner/partials/call-intelligence-follow-up-pin.blade.php' => ['resources/views/operations/owner/partials/call-intelligence-follow-up-pin.blade.php', [
        ['Pin follow-up', 'Pin Follow-Up'],
    ]],
    'resources/views/operations/partials/work-tab-queues.blade.php' => ['resources/views/operations/partials/work-tab-queues.blade.php', [
        ['Add follow-up', 'Add Follow-Up'],
        ['Add task', 'Add Task'],
    ]],
    'resources/views/operations/printing/setup.blade.php' => ['resources/views/operations/printing/setup.blade.php', [
        ['Set up Printing', 'Set Up Printing'],
    ]],
    'resources/views/operations/repair-orders/inspection/partials/recent-findings.blade.php' => ['resources/views/operations/repair-orders/inspection/partials/recent-findings.blade.php', [
        ['Browse older findings by category', 'Browse Older Findings by Category'],
    ]],
    'resources/views/operations/repair-orders/partials/ark-line-financial-controls-script.blade.php' => ['resources/views/operations/repair-orders/partials/ark-line-financial-controls-script.blade.php', [
        ['Select shop fee', 'Select Shop Fee'],
        ['Select tax treatment', 'Select Tax Treatment'],
    ]],
    'resources/views/operations/repair-orders/partials/contact-overrides.blade.php' => ['resources/views/operations/repair-orders/partials/contact-overrides.blade.php', [
        ['Send to person', 'Send to Person'],
    ]],
    'resources/views/operations/repair-orders/partials/repair-order-comms-workflow-log.blade.php' => ['resources/views/operations/repair-orders/partials/repair-order-comms-workflow-log.blade.php', [
        ['Workflow note', 'Workflow Note'],
    ]],
    'resources/views/operations/repair-orders/partials/repair-order-concern-warranty-control.blade.php' => ['resources/views/operations/repair-orders/partials/repair-order-concern-warranty-control.blade.php', [
        ['Edit override', 'Edit Override'],
        ['Override for this concern', 'Override for This Concern'],
    ]],
    'resources/views/operations/repair-orders/partials/repair-order-concern-work-section.blade.php' => ['resources/views/operations/repair-orders/partials/repair-order-concern-work-section.blade.php', [
        ['Add Canned Job to this concern', 'Add Canned Job to This Concern'],
    ]],
    'resources/views/operations/repair-orders/partials/repair-order-footer-estimating-tools.blade.php' => ['resources/views/operations/repair-orders/partials/repair-order-footer-estimating-tools.blade.php', [
        ['Review and import the PartsTech cart for this RO', 'Review and Import the PartsTech Cart for This RO'],
    ]],
    'resources/views/operations/repair-orders/partials/repair-order-identity-customer-inline.blade.php' => ['resources/views/operations/repair-orders/partials/repair-order-identity-customer-inline.blade.php', [
        ['Open another repair order for this customer and vehicle', 'Open Another Repair Order for This Customer and Vehicle'],
    ]],
    'resources/views/operations/repair-orders/partials/repair-order-identity-panel.blade.php' => ['resources/views/operations/repair-orders/partials/repair-order-identity-panel.blade.php', [
        ['Open another repair order for this customer and vehicle', 'Open Another Repair Order for This Customer and Vehicle'],
    ]],
    'resources/views/operations/repair-orders/partials/repair-order-line-card.blade.php' => ['resources/views/operations/repair-orders/partials/repair-order-line-card.blade.php', [
        ['Print label', 'Print Label'],
        ['Print labels', 'Print Labels'],
    ]],
    'resources/views/operations/repair-orders/partials/repair-order-mileage-inline.blade.php' => ['resources/views/operations/repair-orders/partials/repair-order-mileage-inline.blade.php', [
        ['Mileage in', 'Mileage In'],
        ['Mileage out', 'Mileage Out'],
    ]],
    'resources/views/operations/repair-orders/partials/repair-order-partstech-cart-manager.blade.php' => ['resources/views/operations/repair-orders/partials/repair-order-partstech-cart-manager.blade.php', [
        ['Manage the linked PartsTech quote for this RO', 'Manage the Linked PartsTech Quote for This RO'],
    ]],
    'resources/views/operations/repair-orders/partials/repair-order-rail-tab-parts.blade.php' => ['resources/views/operations/repair-orders/partials/repair-order-rail-tab-parts.blade.php', [
        ['Print label', 'Print Label'],
        ['Print labels', 'Print Labels'],
    ]],
    'resources/views/operations/repair-orders/partials/repair-order-rail-tab-recommendations.blade.php' => ['resources/views/operations/repair-orders/partials/repair-order-rail-tab-recommendations.blade.php', [
        ['Mark Follow-up Done', 'Mark Follow-Up Done'],
    ]],
    'resources/views/operations/reports/operational.blade.php' => ['resources/views/operations/reports/operational.blade.php', [
        ['End of Day card', 'End of Day Card'],
    ]],
    'resources/views/operations/reports/partials/margin-health-tab.blade.php' => ['resources/views/operations/reports/partials/margin-health-tab.blade.php', [
        ['Weekly owner review', 'Weekly Owner Review'],
    ]],
    'resources/views/operations/scoreboard/partials/board.blade.php' => ['resources/views/operations/scoreboard/partials/board.blade.php', [
        ['How dollar close is counted', 'How Dollar Close Is Counted'],
        ['Lost repair orders', 'Lost Repair Orders'],
        ['Needs a person', 'Needs a Person'],
    ]],
    'resources/views/operations/settings/partials/ark-platform-settings.blade.php' => ['resources/views/operations/settings/partials/ark-platform-settings.blade.php', [
        ['Estimate delivery', 'Estimate Delivery'],
        ['Final invoice delivery', 'Final Invoice Delivery'],
    ]],
    'resources/views/operations/settings/partials/business-hours-settings.blade.php' => ['resources/views/operations/settings/partials/business-hours-settings.blade.php', [
        ['Appointment scheduling', 'Appointment Scheduling'],
    ]],
    'resources/views/operations/settings/partials/call-intelligence-settings.blade.php' => ['resources/views/operations/settings/partials/call-intelligence-settings.blade.php', [
        ['Call intelligence', 'Call Intelligence'],
    ]],
    'resources/views/operations/settings/partials/communications-channels-settings.blade.php' => ['resources/views/operations/settings/partials/communications-channels-settings.blade.php', [
        ['Manage Facebook connection', 'Manage Facebook Connection'],
    ]],
    'resources/views/operations/settings/partials/labor-work-type-matrix.blade.php' => ['resources/views/operations/settings/partials/labor-work-type-matrix.blade.php', [
        ['Add billing class', 'Add Billing Class'],
        ['Add work type', 'Add Work Type'],
        ['Billing class name', 'Billing Class Name'],
        ['Work type name', 'Work Type Name'],
    ]],
    'resources/views/operations/settings/partials/loaded-labor-cost-calculator.blade.php' => ['resources/views/operations/settings/partials/loaded-labor-cost-calculator.blade.php', [
        ['Effective wage cost', 'Effective Wage Cost'],
        ['Floor-equivalent production cost', 'Floor-Equivalent Production Cost'],
    ]],
    'resources/views/operations/settings/partials/parts-matrices-panel.blade.php' => ['resources/views/operations/settings/partials/parts-matrices-panel.blade.php', [
        ['Default matrix', 'Default Matrix'],
        ['Parts GP health', 'Parts GP Health'],
    ]],
    'resources/views/operations/settings/partials/parts-pricing-panel.blade.php' => ['resources/views/operations/settings/partials/parts-pricing-panel.blade.php', [
        ['Billing channel', 'Billing Channel'],
        ['Excluded costs and preserved selling prices', 'Excluded Costs and Preserved Selling Prices'],
        ['Learn more', 'Learn More'],
        ['Part lines for review', 'Part Lines for Review'],
        ['Price change by acquisition cost', 'Price Change by Acquisition Cost'],
        ['Pricing group', 'Pricing Group'],
        ['Repair order impact', 'Repair Order Impact'],
        ['Repair orders for review', 'Repair Orders for Review'],
        ['Review flags', 'Review Flags'],
    ]],
    'resources/views/operations/settings/partials/printing-qz-certificates.blade.php' => ['resources/views/operations/settings/partials/printing-qz-certificates.blade.php', [
        ['Cert path', 'Cert Path'],
        ['Key path', 'Key Path'],
        ['Local QZ proof page', 'Local QZ Proof Page'],
        ['Private key', 'Private Key'],
        ['Set up Printing', 'Set Up Printing'],
        ['Signing health check', 'Signing Health Check'],
        ['Trust root', 'Trust Root'],
    ]],
    'resources/views/operations/settings/partials/runtime-health.blade.php' => ['resources/views/operations/settings/partials/runtime-health.blade.php', [
        ['Host source', 'Host Source'],
        ['PHP default timezone', 'PHP Default Timezone'],
        ['Shop display timezone', 'Shop Display Timezone'],
        ['WebSocket host', 'WebSocket Host'],
    ]],
    'resources/views/operations/settings/partials/shop-csv-import.blade.php' => ['resources/views/operations/settings/partials/shop-csv-import.blade.php', [
        ['Download CSV template', 'Download CSV Template'],
    ]],
    'resources/views/operations/settings/partials/shop-excellence-targets.blade.php' => ['resources/views/operations/settings/partials/shop-excellence-targets.blade.php', [
        ['Dollar close', 'Dollar Close'],
        ['Median cycle', 'Median Cycle'],
        ['Stall age', 'Stall Age'],
    ]],
    'resources/views/operations/settings/partials/shop-overhead-calculator.blade.php' => ['resources/views/operations/settings/partials/shop-overhead-calculator.blade.php', [
        ['Fixed costs monthly total', 'Fixed Costs Monthly Total'],
        ['Merchant financing', 'Merchant Financing'],
        ['Monthly billable hours', 'Monthly Billable Hours'],
        ['Monthly overhead pool', 'Monthly Overhead Pool'],
        ['Monthly overhead total', 'Monthly Overhead Total'],
        ['Office and advisor payroll', 'Office and Advisor Payroll'],
        ['Payment costs subtotal', 'Payment Costs Subtotal'],
        ['Processing fees', 'Processing Fees'],
        ['Technician wages', 'Technician Wages'],
    ]],
    'resources/views/operations/settings/partials/tax-profiles-panel.blade.php' => ['resources/views/operations/settings/partials/tax-profiles-panel.blade.php', [
        ['Deactivate profile', 'Deactivate Profile'],
        ['Reactivate profile', 'Reactivate Profile'],
    ]],
    'resources/views/operations/settings/partials/workflow-intake-defaults.blade.php' => ['resources/views/operations/settings/partials/workflow-intake-defaults.blade.php', [
        ['Worksheet notes', 'Worksheet Notes'],
    ]],
    'resources/views/operations/settings/shop.blade.php' => ['resources/views/operations/settings/shop.blade.php', [
        ['Billing class disclaimers', 'Billing Class Disclaimers'],
        ['Certificates & setup', 'Certificates & Setup'],
        ['Printers & labels', 'Printers & Labels'],
        ['Runtime health', 'Runtime Health'],
    ]],
    'resources/views/operations/timeline/partials/event-bubble.blade.php' => ['resources/views/operations/timeline/partials/event-bubble.blade.php', [
        ['Delivery details', 'Delivery Details'],
        ['Technical details', 'Technical Details'],
    ]],
    'resources/views/operations/today/partials/recommendation-card.blade.php' => ['resources/views/operations/today/partials/recommendation-card.blade.php', [
        ['Close lost', 'Close Lost'],
    ]],
    'resources/views/operations/work/queue.blade.php' => ['resources/views/operations/work/queue.blade.php', [
        ['Add follow-up', 'Add Follow-Up'],
        ['Add task', 'Add Task'],
    ]],
    'resources/views/profile/partials/update-profile-identity-form.blade.php' => ['resources/views/profile/partials/update-profile-identity-form.blade.php', [
        ['Cell phone', 'Cell Phone'],
    ]],
]);


test('dynamic staff action labels preserve Title Case', function (): void {
    $root = dirname(__DIR__, 3);
    $work = file_get_contents($root.'/resources/views/operations/work/partials/advisor-work-item-quick-add.blade.php');
    expect($work)->toContain("\$summaryLabel = \$isFollowUp ? 'Follow-Up' : 'Task';")
        ->toContain('aria-label="Cancel {{ $summaryLabel }}"')
        ->toContain('Save {{ $summaryLabel }}');

    $mileage = file_get_contents($root.'/resources/views/operations/repair-orders/partials/repair-order-mileage-inline.blade.php');
    expect($mileage)->toContain('aria-label="Edit {{ $field[\'name\'] }}"')
        ->not->toContain("strtolower(\$field['name'])");
});
