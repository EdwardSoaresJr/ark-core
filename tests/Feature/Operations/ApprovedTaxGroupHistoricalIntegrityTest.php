<?php

use App\Ark\Operations\Approvals\ApprovalSource;
use App\Ark\Operations\Documents\EstimateDocument;
use App\Ark\Operations\EstimatePricing\FinancialTreatment;
use App\Ark\Operations\Financial\EstimateTotalsCalculator;
use App\Ark\Operations\Financial\FinancialDocumentType;
use App\Ark\Operations\Financial\GenerateInvoiceSnapshotAction;
use App\Ark\Operations\Financial\LedgerEntryType;
use App\Ark\Operations\Financial\PaymentMethod;
use App\Ark\Operations\Financial\RecordLedgerEntryAction;
use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Ark\Operations\RepairOrders\RepairOrderAuthorizationStoreController;
use App\Ark\Operations\RepairOrders\RepairOrderConcern;
use App\Ark\Operations\RepairOrders\RepairOrderConcernDisposition;
use App\Ark\Operations\RepairOrders\RepairOrderConcurrency;
use App\Ark\Operations\RepairOrders\RepairOrderLine;
use App\Ark\Operations\RepairOrders\RepairOrderLineType;
use App\Ark\Operations\RepairOrders\RepairOrderStatus;
use App\Ark\Operations\RepairOrders\ScopeEntryKind;
use App\Ark\Operations\RepairOrders\WorkCompletionAuthorization;
use App\Ark\Operations\Settings\ShopSettings;
use App\Ark\Runtime\Authorization\ArkRole;
use Database\Seeders\ArkAuthorizationSeeder;
use Database\Seeders\RepairOrderStatusCatalogSeeder;
use Database\Seeders\ShopSettingsSeeder;

beforeEach(function (): void {
    $this->seed(ArkAuthorizationSeeder::class);
    $this->seed(RepairOrderStatusCatalogSeeder::class);
    $this->seed(ShopSettingsSeeder::class);

    ShopSettings::current()->forceFill([
        'tax_enabled' => true,
        'tax_label' => 'Sales Tax',
        'default_tax_rate' => '10.000',
        'taxable_labor' => false,
        'taxable_parts' => true,
        'taxable_shop_fees' => false,
        'shop_fee_enabled' => false,
        'portal_signature_required' => false,
        'tax_profiles' => [[
            'key' => 'shop-default',
            'name' => 'Shop default',
            'is_default' => true,
            'is_active' => true,
            'taxable_labor' => false,
            'taxable_parts' => true,
            'taxable_shop_fees' => false,
            'components' => [
                ['id' => 'state', 'jurisdiction_id' => 'state', 'name' => 'State', 'rate' => '4.000', 'jurisdiction_type' => 'state', 'is_active' => true, 'sort_order' => 1],
                ['id' => 'city', 'jurisdiction_id' => 'city', 'name' => 'City', 'rate' => '6.000', 'jurisdiction_type' => 'city', 'is_active' => true, 'sort_order' => 2],
            ],
        ], [
            'key' => 'alt-4',
            'name' => 'Alternative 4%',
            'is_default' => false,
            'is_active' => true,
            'taxable_labor' => false,
            'taxable_parts' => true,
            'taxable_shop_fees' => false,
            'components' => [
                ['id' => 'state', 'jurisdiction_id' => 'state', 'name' => 'State', 'rate' => '4.000', 'jurisdiction_type' => 'state', 'is_active' => true, 'sort_order' => 1],
            ],
        ]],
        'tax_jurisdictions' => [
            ['id' => 'state', 'name' => 'State', 'rate' => '4.000', 'jurisdiction_type' => 'state', 'is_active' => true],
            ['id' => 'city', 'name' => 'City', 'rate' => '6.000', 'jurisdiction_type' => 'city', 'is_active' => true],
        ],
    ])->save();
});

/**
 * Junie P1 reproduction fixture: two $100 parts (default 10% + alt 4%) → approved $214.00.
 *
 * @return array{
 *     actor: mixed,
 *     repair_order: RepairOrder,
 *     concern: RepairOrderConcern,
 *     default_part: RepairOrderLine,
 *     alt_part: RepairOrderLine,
 *     subtotal_cents: int,
 *     tax_cents: int,
 *     total_cents: int,
 * }
 */
/**
 * @param  int  $expectedAltTaxCents  Alt group tax on a $100 part at the catalog rate in effect at selection.
 */
function approvedAltTaxGroupFixture(bool $authorize = true, int $expectedAltTaxCents = 400): array
{
    $advisor = actingAsLearnCurrentStaff(ArkRole::Advisor);
    $repairOrder = repairOrderForEstimateWorkspace();

    test()->actingAs($advisor)
        ->post(route('operations.repair-orders.concerns.store', $repairOrder), [
            'scope_entry_kind' => ScopeEntryKind::CustomerRequested->value,
            'summary' => 'P1 tax group integrity',
            'observed_summary' => 'P1 tax group integrity',
        ])
        ->assertRedirect();

    $concern = RepairOrderConcern::query()
        ->where('repair_order_id', $repairOrder->id)
        ->latest('id')
        ->firstOrFail();

    foreach (['Default-tax part', 'Alt-tax part'] as $description) {
        test()->actingAs($advisor)->post(route('operations.repair-orders.lines.store', $repairOrder), [
            'repair_order_concern_id' => $concern->id,
            'type' => 'part',
            'description' => $description,
            'quantity' => '1.00',
            'unit_price' => '100.00',
            'part_cost' => '40.00',
            'pricing_mode' => 'manual',
            'unit_price_override' => '1',
        ])->assertRedirect();
    }

    $defaultPart = RepairOrderLine::query()
        ->where('repair_order_id', $repairOrder->id)
        ->where('description', 'Default-tax part')
        ->firstOrFail();
    $altPart = RepairOrderLine::query()
        ->where('repair_order_id', $repairOrder->id)
        ->where('description', 'Alt-tax part')
        ->firstOrFail();

    $settings = ShopSettings::current();
    $altPart->update([
        'financial_treatment' => (new FinancialTreatment(
            taxMode: FinancialTreatment::TAX_GROUP,
            taxGroupKey: 'alt-4',
        ))->forPersist($settings)->toStoredOverrides(),
    ]);

    $repairOrder = $repairOrder->fresh(['lines', 'concerns', 'customer']);
    app(EstimateTotalsCalculator::class)->recalculateRepairOrder($repairOrder);

    $defaultPart = $defaultPart->fresh();
    $altPart = $altPart->fresh();

    $expectedTax = 1000 + $expectedAltTaxCents;
    $expectedTotal = 20000 + $expectedTax;

    expect((int) $defaultPart->tax_cents)->toBe(1000)
        ->and((int) $altPart->tax_cents)->toBe($expectedAltTaxCents)
        ->and((int) $defaultPart->subtotal_cents + (int) $altPart->subtotal_cents)->toBe(20000)
        ->and((int) $defaultPart->tax_cents + (int) $altPart->tax_cents)->toBe($expectedTax)
        ->and((int) $defaultPart->total_cents + (int) $altPart->total_cents)->toBe($expectedTotal);

    if ($authorize) {
        $concern->update(['disposition' => RepairOrderConcernDisposition::Approved]);
        $repairOrder->update(['status' => RepairOrderStatus::WaitingApproval]);

        test()->actingAs($advisor)
            ->post(route('operations.repair-orders.authorization.store', $repairOrder), [
                'source' => ApprovalSource::InPerson->value,
                'approved_by' => 'Junie P1 closure',
                RepairOrderConcurrency::FIELD => (int) $repairOrder->fresh()->estimate_version,
                RepairOrderAuthorizationStoreController::PRESENTED_CHANGES_FIELD => app(WorkCompletionAuthorization::class)
                    ->pendingChangesFingerprint($repairOrder->fresh(['lines.concern', 'concerns'])),
            ])
            ->assertRedirect();

        $repairOrder = $repairOrder->fresh(['lines', 'concerns', 'customer']);
        app(EstimateTotalsCalculator::class)->recalculateRepairOrder($repairOrder);
        $defaultPart = $defaultPart->fresh();
        $altPart = $altPart->fresh();

        expect((int) $defaultPart->tax_cents + (int) $altPart->tax_cents)->toBe($expectedTax)
            ->and((int) $defaultPart->total_cents + (int) $altPart->total_cents)->toBe($expectedTotal);
    }

    return [
        'actor' => $advisor,
        'repair_order' => $repairOrder->fresh(['lines', 'concerns', 'customer', 'vehicle']),
        'concern' => $concern->fresh(),
        'default_part' => $defaultPart->fresh(),
        'alt_part' => $altPart->fresh(),
        'subtotal_cents' => 20000,
        'tax_cents' => $expectedTax,
        'total_cents' => $expectedTotal,
    ];
}

function mutateAltTaxGroupCatalogToThirteenPercent(): void
{
    $settings = ShopSettings::current();
    $settings->forceFill([
        'default_tax_rate' => '10.000',
        'tax_jurisdictions' => [
            ['id' => 'state', 'name' => 'State', 'rate' => '13.000', 'jurisdiction_type' => 'state', 'is_active' => true],
            ['id' => 'city', 'name' => 'City', 'rate' => '6.000', 'jurisdiction_type' => 'city', 'is_active' => true],
        ],
        'tax_profiles' => [[
            'key' => 'shop-default',
            'name' => 'Shop default',
            'is_default' => true,
            'is_active' => true,
            'taxable_labor' => false,
            'taxable_parts' => true,
            'taxable_shop_fees' => false,
            'components' => [
                ['id' => 'state', 'jurisdiction_id' => 'state', 'name' => 'State', 'rate' => '4.000', 'jurisdiction_type' => 'state', 'is_active' => true, 'sort_order' => 1],
                ['id' => 'city', 'jurisdiction_id' => 'city', 'name' => 'City', 'rate' => '6.000', 'jurisdiction_type' => 'city', 'is_active' => true, 'sort_order' => 2],
            ],
        ], [
            'key' => 'alt-4',
            'name' => 'Alternative now 13%',
            'is_default' => false,
            'is_active' => true,
            'taxable_labor' => false,
            'taxable_parts' => true,
            'taxable_shop_fees' => false,
            'components' => [
                ['id' => 'state', 'jurisdiction_id' => 'state', 'name' => 'State', 'rate' => '13.000', 'jurisdiction_type' => 'state', 'is_active' => true, 'sort_order' => 1],
            ],
        ]],
    ])->save();
}

function approvedPartsTaxTotal(RepairOrderLine $defaultPart, RepairOrderLine $altPart): array
{
    $defaultPart = $defaultPart->fresh();
    $altPart = $altPart->fresh();

    return [
        'subtotal' => (int) $defaultPart->subtotal_cents + (int) $altPart->subtotal_cents,
        'tax' => (int) $defaultPart->tax_cents + (int) $altPart->tax_cents,
        'total' => (int) $defaultPart->total_cents + (int) $altPart->total_cents,
    ];
}

test('H07 approved alternative tax group unchanged after jurisdiction rate changes', function (): void {
    $fixture = approvedAltTaxGroupFixture();
    mutateAltTaxGroupCatalogToThirteenPercent();

    app(EstimateTotalsCalculator::class)->recalculateRepairOrder(
        $fixture['repair_order']->fresh(['lines', 'concerns', 'customer']),
    );

    $totals = approvedPartsTaxTotal($fixture['default_part'], $fixture['alt_part']);
    expect($totals['subtotal'])->toBe(20000)
        ->and($totals['tax'])->toBe(1400)
        ->and($totals['total'])->toBe(21400)
        ->and((int) $fixture['alt_part']->fresh()->tax_cents)->toBe(400)
        ->and(data_get($fixture['alt_part']->fresh()->financial_treatment, 'tax_group_snapshot.components.0.rate'))
        ->toBe('4.000');
});

test('H08 approved alternative tax group unchanged after membership changes', function (): void {
    $fixture = approvedAltTaxGroupFixture();

    ShopSettings::current()->forceFill([
        'tax_profiles' => [[
            'key' => 'shop-default',
            'name' => 'Shop default',
            'is_default' => true,
            'is_active' => true,
            'taxable_labor' => false,
            'taxable_parts' => true,
            'taxable_shop_fees' => false,
            'components' => [
                ['id' => 'state', 'jurisdiction_id' => 'state', 'name' => 'State', 'rate' => '4.000', 'jurisdiction_type' => 'state', 'is_active' => true, 'sort_order' => 1],
                ['id' => 'city', 'jurisdiction_id' => 'city', 'name' => 'City', 'rate' => '6.000', 'jurisdiction_type' => 'city', 'is_active' => true, 'sort_order' => 2],
            ],
        ], [
            'key' => 'alt-4',
            'name' => 'Alternative membership rewrite',
            'is_default' => false,
            'is_active' => true,
            'taxable_labor' => false,
            'taxable_parts' => true,
            'taxable_shop_fees' => false,
            'components' => [
                ['id' => 'state', 'jurisdiction_id' => 'state', 'name' => 'State', 'rate' => '4.000', 'jurisdiction_type' => 'state', 'is_active' => true, 'sort_order' => 1],
                ['id' => 'city', 'jurisdiction_id' => 'city', 'name' => 'City', 'rate' => '9.000', 'jurisdiction_type' => 'city', 'is_active' => true, 'sort_order' => 2],
            ],
        ]],
        'tax_jurisdictions' => [
            ['id' => 'state', 'name' => 'State', 'rate' => '4.000', 'jurisdiction_type' => 'state', 'is_active' => true],
            ['id' => 'city', 'name' => 'City', 'rate' => '9.000', 'jurisdiction_type' => 'city', 'is_active' => true],
        ],
    ])->save();

    app(EstimateTotalsCalculator::class)->recalculateRepairOrder(
        $fixture['repair_order']->fresh(['lines', 'concerns', 'customer']),
    );

    expect(approvedPartsTaxTotal($fixture['default_part'], $fixture['alt_part'])['total'])->toBe(21400)
        ->and((int) $fixture['alt_part']->fresh()->tax_cents)->toBe(400)
        ->and(count(data_get($fixture['alt_part']->fresh()->financial_treatment, 'tax_group_snapshot.components', [])))->toBe(1);
});

test('H09 concern-level tax group overrides receive equivalent protection', function (): void {
    $advisor = actingAsLearnCurrentStaff(ArkRole::Advisor);
    $repairOrder = repairOrderForEstimateWorkspace();

    test()->actingAs($advisor)
        ->post(route('operations.repair-orders.concerns.store', $repairOrder), [
            'scope_entry_kind' => ScopeEntryKind::CustomerRequested->value,
            'summary' => 'Concern override',
            'observed_summary' => 'Concern override',
        ])
        ->assertRedirect();

    $concern = RepairOrderConcern::query()->where('repair_order_id', $repairOrder->id)->latest('id')->firstOrFail();
    $settings = ShopSettings::current();
    $concern->update([
        'financial_treatment' => (new FinancialTreatment(
            taxMode: FinancialTreatment::TAX_GROUP,
            taxGroupKey: 'alt-4',
        ))->forPersist($settings)->toStoredOverrides(),
    ]);

    test()->actingAs($advisor)->post(route('operations.repair-orders.lines.store', $repairOrder), [
        'repair_order_concern_id' => $concern->id,
        'type' => 'part',
        'description' => 'Concern-taxed part',
        'quantity' => '1.00',
        'unit_price' => '100.00',
        'part_cost' => '40.00',
        'pricing_mode' => 'manual',
        'unit_price_override' => '1',
    ])->assertRedirect();

    $part = RepairOrderLine::query()->where('description', 'Concern-taxed part')->firstOrFail();
    app(EstimateTotalsCalculator::class)->recalculateRepairOrder($repairOrder->fresh(['lines', 'concerns', 'customer']));
    expect((int) $part->fresh()->tax_cents)->toBe(400);

    $concern->update(['disposition' => RepairOrderConcernDisposition::Approved]);
    $repairOrder->update(['status' => RepairOrderStatus::WaitingApproval]);
    test()->actingAs($advisor)
        ->post(route('operations.repair-orders.authorization.store', $repairOrder), [
            'source' => ApprovalSource::InPerson->value,
            'approved_by' => 'Concern H09',
            RepairOrderConcurrency::FIELD => (int) $repairOrder->fresh()->estimate_version,
            RepairOrderAuthorizationStoreController::PRESENTED_CHANGES_FIELD => app(WorkCompletionAuthorization::class)
                ->pendingChangesFingerprint($repairOrder->fresh(['lines.concern', 'concerns'])),
        ])
        ->assertRedirect();

    mutateAltTaxGroupCatalogToThirteenPercent();
    app(EstimateTotalsCalculator::class)->recalculateRepairOrder($repairOrder->fresh(['lines', 'concerns', 'customer']));

    expect((int) $part->fresh()->tax_cents)->toBe(400)
        ->and(data_get($concern->fresh()->financial_treatment, 'tax_group_snapshot.components.0.rate'))->toBe('4.000');
});

test('H10 line overrides retain precedence and historical protection over concern', function (): void {
    $advisor = actingAsLearnCurrentStaff(ArkRole::Advisor);
    $repairOrder = repairOrderForEstimateWorkspace();

    test()->actingAs($advisor)
        ->post(route('operations.repair-orders.concerns.store', $repairOrder), [
            'scope_entry_kind' => ScopeEntryKind::CustomerRequested->value,
            'summary' => 'Line vs concern',
            'observed_summary' => 'Line vs concern',
        ])
        ->assertRedirect();

    $concern = RepairOrderConcern::query()->where('repair_order_id', $repairOrder->id)->latest('id')->firstOrFail();
    $settings = ShopSettings::current();
    $concern->update([
        'financial_treatment' => (new FinancialTreatment(
            taxMode: FinancialTreatment::TAX_GROUP,
            taxGroupKey: 'alt-4',
        ))->forPersist($settings)->toStoredOverrides(),
    ]);

    test()->actingAs($advisor)->post(route('operations.repair-orders.lines.store', $repairOrder), [
        'repair_order_concern_id' => $concern->id,
        'type' => 'part',
        'description' => 'Line non-taxable override',
        'quantity' => '1.00',
        'unit_price' => '100.00',
        'part_cost' => '40.00',
        'pricing_mode' => 'manual',
        'unit_price_override' => '1',
    ])->assertRedirect();

    $part = RepairOrderLine::query()->where('description', 'Line non-taxable override')->firstOrFail();
    $part->update([
        'financial_treatment' => (new FinancialTreatment(taxMode: FinancialTreatment::TAX_NON_TAXABLE))->toStoredOverrides(),
    ]);

    app(EstimateTotalsCalculator::class)->recalculateRepairOrder($repairOrder->fresh(['lines', 'concerns', 'customer']));
    expect((int) $part->fresh()->tax_cents)->toBe(0);

    $concern->update(['disposition' => RepairOrderConcernDisposition::Approved]);
    $repairOrder->update(['status' => RepairOrderStatus::WaitingApproval]);
    test()->actingAs($advisor)
        ->post(route('operations.repair-orders.authorization.store', $repairOrder), [
            'source' => ApprovalSource::InPerson->value,
            'approved_by' => 'H10',
            RepairOrderConcurrency::FIELD => (int) $repairOrder->fresh()->estimate_version,
            RepairOrderAuthorizationStoreController::PRESENTED_CHANGES_FIELD => app(WorkCompletionAuthorization::class)
                ->pendingChangesFingerprint($repairOrder->fresh(['lines.concern', 'concerns'])),
        ])
        ->assertRedirect();

    mutateAltTaxGroupCatalogToThirteenPercent();
    app(EstimateTotalsCalculator::class)->recalculateRepairOrder($repairOrder->fresh(['lines', 'concerns', 'customer']));

    expect((int) $part->fresh()->tax_cents)->toBe(0)
        ->and(data_get($part->fresh()->financial_treatment, 'tax_mode'))->toBe(FinancialTreatment::TAX_NON_TAXABLE);
});

test('H11 deactivation of referenced jurisdiction or tax group does not silently reprice approved work', function (): void {
    $fixture = approvedAltTaxGroupFixture();

    ShopSettings::current()->forceFill([
        'tax_jurisdictions' => [
            ['id' => 'state', 'name' => 'State', 'rate' => '13.000', 'jurisdiction_type' => 'state', 'is_active' => false],
            ['id' => 'city', 'name' => 'City', 'rate' => '6.000', 'jurisdiction_type' => 'city', 'is_active' => true],
        ],
        'tax_profiles' => [[
            'key' => 'shop-default',
            'name' => 'Shop default',
            'is_default' => true,
            'is_active' => true,
            'taxable_labor' => false,
            'taxable_parts' => true,
            'taxable_shop_fees' => false,
            'components' => [
                ['id' => 'city', 'jurisdiction_id' => 'city', 'name' => 'City', 'rate' => '6.000', 'jurisdiction_type' => 'city', 'is_active' => true, 'sort_order' => 1],
            ],
        ], [
            'key' => 'alt-4',
            'name' => 'Alternative deactivated',
            'is_default' => false,
            'is_active' => false,
            'taxable_labor' => false,
            'taxable_parts' => true,
            'taxable_shop_fees' => false,
            'components' => [
                ['id' => 'state', 'jurisdiction_id' => 'state', 'name' => 'State', 'rate' => '13.000', 'jurisdiction_type' => 'state', 'is_active' => true, 'sort_order' => 1],
            ],
        ]],
    ])->save();

    app(EstimateTotalsCalculator::class)->recalculateRepairOrder(
        $fixture['repair_order']->fresh(['lines', 'concerns', 'customer']),
    );

    expect(approvedPartsTaxTotal($fixture['default_part'], $fixture['alt_part'])['total'])->toBe(21400)
        ->and((int) $fixture['alt_part']->fresh()->tax_cents)->toBe(400);
});

test('H12 reopening recalculating and rendering approved work preserves authorized financial treatment', function (): void {
    $fixture = approvedAltTaxGroupFixture();
    mutateAltTaxGroupCatalogToThirteenPercent();

    $repairOrder = $fixture['repair_order']->fresh(['lines', 'concerns', 'customer', 'vehicle']);
    $repairOrder->update(['status' => RepairOrderStatus::InProgress]);
    app(EstimateTotalsCalculator::class)->recalculateRepairOrder($repairOrder->fresh(['lines', 'concerns', 'customer']));

    test()->actingAs($fixture['actor'])
        ->post(route('operations.repair-orders.estimate-documents.store', $repairOrder), [
            RepairOrderConcurrency::FIELD => (int) $repairOrder->fresh()->estimate_version,
        ])
        ->assertRedirect();

    $estimate = EstimateDocument::query()
        ->where('repair_order_id', $repairOrder->id)
        ->where('document_type', FinancialDocumentType::Estimate->value)
        ->latest('id')
        ->firstOrFail();

    $totals = approvedPartsTaxTotal($fixture['default_part'], $fixture['alt_part']);
    expect($totals['total'])->toBe(21400)
        ->and((int) data_get($estimate->snapshot_json, 'totals.tax_cents'))->toBe(1400)
        ->and((int) data_get($estimate->snapshot_json, 'totals.total_cents'))->toBe(21400);
});

test('H13 final invoice after catalog modification matches approved treatment without revision', function (): void {
    $fixture = approvedAltTaxGroupFixture();
    mutateAltTaxGroupCatalogToThirteenPercent();

    app(EstimateTotalsCalculator::class)->recalculateRepairOrder(
        $fixture['repair_order']->fresh(['lines', 'concerns', 'customer']),
    );

    $repairOrder = $fixture['repair_order']->fresh(['lines.concern', 'concerns', 'customer', 'vehicle']);
    $repairOrder->update(['status' => RepairOrderStatus::ReadyPickup]);
    $invoice = app(GenerateInvoiceSnapshotAction::class)->execute($repairOrder);

    expect((int) data_get($invoice->snapshot_json, 'totals.subtotal_before_tax_cents'))->toBe(20000)
        ->and((int) data_get($invoice->snapshot_json, 'totals.tax_cents'))->toBe(1400)
        ->and((int) data_get($invoice->snapshot_json, 'totals.total_cents'))->toBe(21400)
        ->and(approvedPartsTaxTotal($fixture['default_part'], $fixture['alt_part'])['total'])->toBe(21400);
});

test('H14 explicit legitimate revisions follow the existing approval workflow', function (): void {
    $fixture = approvedAltTaxGroupFixture();
    $repairOrder = $fixture['repair_order'];
    $altPart = $fixture['alt_part'];

    // Authorized quantity increase requires supplemental authorization — not silent catalog reprice.
    $altPart->update(['quantity' => '2.00', 'subtotal_cents' => 20000]);
    app(EstimateTotalsCalculator::class)->recalculateRepairOrder($repairOrder->fresh(['lines', 'concerns', 'customer']));

    $pending = app(WorkCompletionAuthorization::class)
        ->workOutsideApprovedSalesCents($repairOrder->fresh(['lines.concern', 'concerns']));

    expect($pending)->toBeGreaterThan(0);

    test()->actingAs($fixture['actor'])
        ->post(route('operations.repair-orders.authorization.store', $repairOrder), [
            'source' => ApprovalSource::InPerson->value,
            'approved_by' => 'H14 revision',
            RepairOrderConcurrency::FIELD => (int) $repairOrder->fresh()->estimate_version,
            RepairOrderAuthorizationStoreController::PRESENTED_CHANGES_FIELD => app(WorkCompletionAuthorization::class)
                ->pendingChangesFingerprint($repairOrder->fresh(['lines.concern', 'concerns'])),
        ])
        ->assertRedirect();

    $altPart = $altPart->fresh();
    expect((int) $altPart->subtotal_cents)->toBe(20000)
        ->and((int) $altPart->tax_cents)->toBe(800); // still 4% of $200 from stamped group
});

test('H15 new repair orders correctly use updated catalog settings', function (): void {
    mutateAltTaxGroupCatalogToThirteenPercent();

    $fresh = approvedAltTaxGroupFixture(authorize: false, expectedAltTaxCents: 1300);
    expect((int) $fresh['alt_part']->tax_cents)->toBe(1300)
        ->and((int) $fresh['default_part']->tax_cents)->toBe(1000)
        ->and(data_get($fresh['alt_part']->financial_treatment, 'tax_group_snapshot.components.0.rate'))
        ->toBe('13.000');
});

test('H16 deposits partial payments receipts and balances remain intact after catalog change', function (): void {
    $fixture = approvedAltTaxGroupFixture();
    $repairOrder = $fixture['repair_order']->fresh(['lines.concern', 'concerns', 'customer', 'vehicle']);
    $repairOrder->update(['status' => RepairOrderStatus::ReadyPickup]);
    app(GenerateInvoiceSnapshotAction::class)->execute($repairOrder);

    $paymentCents = 5000;
    app(RecordLedgerEntryAction::class)->recordPayment($repairOrder->fresh(), $paymentCents, PaymentMethod::Cash);
    $beforeBalance = $repairOrder->fresh()->balanceDue()->balanceDueCents;
    $beforeLedger = (int) $repairOrder->fresh()->ledgerEntries()->where('entry_type', LedgerEntryType::Payment)->sum('amount_cents');

    mutateAltTaxGroupCatalogToThirteenPercent();
    app(EstimateTotalsCalculator::class)->recalculateRepairOrder($repairOrder->fresh(['lines', 'concerns', 'customer']));

    expect($repairOrder->fresh()->balanceDue()->balanceDueCents)->toBe($beforeBalance)
        ->and((int) $repairOrder->fresh()->ledgerEntries()->where('entry_type', LedgerEntryType::Payment)->sum('amount_cents'))
        ->toBe($beforeLedger)
        ->and(approvedPartsTaxTotal($fixture['default_part'], $fixture['alt_part'])['total'])->toBe(21400);
});

test('H17 previously finalized invoices remain unchanged after catalog modification', function (): void {
    $fixture = approvedAltTaxGroupFixture();
    $repairOrder = $fixture['repair_order']->fresh(['lines.concern', 'concerns', 'customer', 'vehicle']);
    $repairOrder->update(['status' => RepairOrderStatus::ReadyPickup]);
    $invoice = app(GenerateInvoiceSnapshotAction::class)->execute($repairOrder);
    $invoiceId = $invoice->id;
    $snapshot = $invoice->snapshot_json;

    mutateAltTaxGroupCatalogToThirteenPercent();
    app(EstimateTotalsCalculator::class)->recalculateRepairOrder($repairOrder->fresh(['lines', 'concerns', 'customer']));

    $reloaded = EstimateDocument::query()->findOrFail($invoiceId);
    expect($reloaded->snapshot_json)->toBe($snapshot)
        ->and((int) data_get($reloaded->snapshot_json, 'totals.total_cents'))->toBe(21400)
        ->and((int) data_get($reloaded->snapshot_json, 'totals.tax_cents'))->toBe(1400);
});
