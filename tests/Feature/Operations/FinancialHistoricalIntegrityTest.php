<?php

use App\Ark\Operations\Approvals\ApprovalSource;
use App\Ark\Operations\Documents\EstimateDocument;
use App\Ark\Operations\EstimatePricing\FinancialTreatment;
use App\Ark\Operations\EstimatePricing\ShopTaxCatalog;
use App\Ark\Operations\EstimatePricing\TaxProfile;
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
        'shop_fee_enabled' => true,
        'shop_fee_mode' => 'percent',
        'shop_fee_rate' => '5.000',
        'shop_fee_applies_to' => 'both',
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
                ['id' => 'state', 'name' => 'State', 'rate' => '4.000', 'jurisdiction_type' => 'state', 'is_active' => true, 'sort_order' => 1],
                ['id' => 'city', 'name' => 'City', 'rate' => '6.000', 'jurisdiction_type' => 'city', 'is_active' => true, 'sort_order' => 2],
            ],
        ], [
            'key' => 'state-only',
            'name' => 'State only',
            'is_default' => false,
            'is_active' => true,
            'taxable_labor' => false,
            'taxable_parts' => true,
            'taxable_shop_fees' => false,
            'components' => [
                ['id' => 'state', 'name' => 'State', 'rate' => '4.000', 'jurisdiction_type' => 'state', 'is_active' => true, 'sort_order' => 1],
            ],
        ]],
        'tax_jurisdictions' => [
            ['id' => 'state', 'name' => 'State', 'rate' => '4.000', 'jurisdiction_type' => 'state', 'is_active' => true],
            ['id' => 'city', 'name' => 'City', 'rate' => '6.000', 'jurisdiction_type' => 'city', 'is_active' => true],
        ],
    ])->save();
});

/**
 * @return array<string, mixed>
 */
function financialLineHistoricalFingerprint(RepairOrderLine $line): array
{
    return [
        'tax_cents' => (int) $line->tax_cents,
        'shop_fee_cents' => (int) $line->shop_fee_cents,
        'total_cents' => (int) $line->total_cents,
        'tax_mode' => data_get($line->financial_treatment, 'tax_mode'),
        'tax_group_key' => data_get($line->financial_treatment, 'tax_group_key'),
        'last_resolved' => data_get($line->financial_treatment, 'last_resolved'),
    ];
}

function financialAuthorizeOpenRepairOrder(RepairOrder $repairOrder, mixed $actor): RepairOrder
{
    $repairOrder->concerns()->update(['disposition' => RepairOrderConcernDisposition::Approved]);
    $repairOrder->update(['status' => RepairOrderStatus::WaitingApproval]);

    test()->actingAs($actor)
        ->post(route('operations.repair-orders.authorization.store', $repairOrder), [
            'source' => ApprovalSource::InPerson->value,
            'approved_by' => 'Historical integrity',
            RepairOrderConcurrency::FIELD => (int) $repairOrder->fresh()->estimate_version,
            RepairOrderAuthorizationStoreController::PRESENTED_CHANGES_FIELD => app(WorkCompletionAuthorization::class)
                ->pendingChangesFingerprint($repairOrder->fresh(['lines.concern', 'concerns'])),
        ])
        ->assertRedirect();

    return $repairOrder->fresh(['lines', 'concerns', 'customer', 'vehicle']);
}

/**
 * @return array{
 *     repair_order: RepairOrder,
 *     lines: array<string, RepairOrderLine>,
 *     estimate: EstimateDocument,
 *     invoice: EstimateDocument,
 *     line_fingerprints: array<int, array<string, mixed>>,
 *     estimate_snapshot: array<string, mixed>,
 *     invoice_snapshot: array<string, mixed>,
 *     balance_due_cents: int,
 *     ledger_total_cents: int,
 * }
 */
function financialHistoricalLifecycleFixture(): array
{
    $advisor = actingAsLearnCurrentStaff(ArkRole::Advisor);
    $repairOrder = repairOrderForEstimateWorkspace();

    test()->actingAs($advisor)
        ->post(route('operations.repair-orders.concerns.store', $repairOrder), [
            'scope_entry_kind' => ScopeEntryKind::CustomerRequested->value,
            'summary' => 'Historical concern',
            'observed_summary' => 'Historical concern',
        ])
        ->assertRedirect();

    $concern = RepairOrderConcern::query()
        ->where('repair_order_id', $repairOrder->id)
        ->latest('id')
        ->firstOrFail();

    test()->actingAs($advisor)->post(route('operations.repair-orders.lines.store', $repairOrder), [
        'repair_order_concern_id' => $concern->id,
        'type' => 'labor',
        'description' => 'Labor',
        'quantity' => '1.00',
        'labor_entered_hours' => '1.00',
        'unit_price' => '100.00',
    ])->assertRedirect();

    test()->actingAs($advisor)->post(route('operations.repair-orders.lines.store', $repairOrder), [
        'repair_order_concern_id' => $concern->id,
        'type' => 'part',
        'description' => 'Default-tax part',
        'quantity' => '1.00',
        'unit_price' => '100.00',
        'part_cost' => '40.00',
        'pricing_mode' => 'manual',
        'unit_price_override' => '1',
    ])->assertRedirect();

    test()->actingAs($advisor)->post(route('operations.repair-orders.lines.store', $repairOrder), [
        'repair_order_concern_id' => $concern->id,
        'type' => 'part',
        'description' => 'State-only part',
        'quantity' => '1.00',
        'unit_price' => '100.00',
        'part_cost' => '40.00',
        'pricing_mode' => 'manual',
        'unit_price_override' => '1',
    ])->assertRedirect();

    $statePart = RepairOrderLine::query()
        ->where('repair_order_id', $repairOrder->id)
        ->where('description', 'State-only part')
        ->firstOrFail();
    $statePart->update([
        'financial_treatment' => (new FinancialTreatment(
            taxMode: FinancialTreatment::TAX_GROUP,
            taxGroupKey: 'state-only',
        ))->toArray(),
    ]);

    $repairOrder = $repairOrder->fresh(['lines', 'concerns', 'customer', 'vehicle']);
    app(EstimateTotalsCalculator::class)->recalculateRepairOrder($repairOrder);

    $lines = [
        'labor' => RepairOrderLine::query()->where('repair_order_id', $repairOrder->id)->where('type', RepairOrderLineType::Labor->value)->firstOrFail(),
        'default_part' => RepairOrderLine::query()->where('description', 'Default-tax part')->firstOrFail(),
        'state_part' => $statePart->fresh(),
    ];

    expect((int) $lines['default_part']->tax_cents)->toBe(1000)
        ->and((int) $lines['state_part']->tax_cents)->toBe(400);

    $repairOrder = financialAuthorizeOpenRepairOrder($repairOrder, $advisor);
    app(EstimateTotalsCalculator::class)->recalculateRepairOrder($repairOrder->fresh(['lines', 'concerns', 'customer']));
    $lines['state_part'] = $lines['state_part']->fresh();

    expect((int) $lines['state_part']->tax_cents)->toBe(400);

    test()->actingAs($advisor)
        ->post(route('operations.repair-orders.estimate-documents.store', $repairOrder), [
            RepairOrderConcurrency::FIELD => (int) $repairOrder->estimate_version,
        ])
        ->assertRedirect();

    $estimate = EstimateDocument::query()
        ->where('repair_order_id', $repairOrder->id)
        ->where('document_type', FinancialDocumentType::Estimate->value)
        ->latest('id')
        ->firstOrFail();

    $repairOrder->update(['status' => RepairOrderStatus::ReadyPickup]);
    $invoice = app(GenerateInvoiceSnapshotAction::class)->execute(
        $repairOrder->fresh(['lines.concern', 'concerns', 'customer', 'vehicle']),
    );

    $paymentCents = (int) floor($repairOrder->fresh()->balanceDue()->balanceDueCents / 3);
    expect($paymentCents)->toBeGreaterThan(0);
    app(RecordLedgerEntryAction::class)->recordPayment($repairOrder->fresh(), $paymentCents, PaymentMethod::Cash);

    $repairOrder = $repairOrder->fresh(['lines', 'concerns', 'customer']);
    $ledgerTotal = (int) $repairOrder->ledgerEntries()->where('entry_type', LedgerEntryType::Payment)->sum('amount_cents');

    $fingerprints = [];
    foreach ($repairOrder->lines as $line) {
        $fingerprints[$line->id] = financialLineHistoricalFingerprint($line->fresh());
    }

    return [
        'repair_order' => $repairOrder,
        'lines' => $lines,
        'estimate' => $estimate->fresh(),
        'invoice' => $invoice->fresh(),
        'line_fingerprints' => $fingerprints,
        'estimate_snapshot' => $estimate->snapshot_json,
        'invoice_snapshot' => $invoice->snapshot_json,
        'balance_due_cents' => $repairOrder->balanceDue()->balanceDueCents,
        'ledger_total_cents' => $ledgerTotal,
    ];
}

// Per-jurisdiction HALF_UP vs combined-rate: max per-line divergence is floor(N/2) cents for N components.
// Legacy/terminal/issued-document ROs are not silently repriced once stamped.
test('H01 issued estimate and invoice snapshots stay frozen when shop tax catalog changes', function (): void {
    $fixture = financialHistoricalLifecycleFixture();
    $repairOrder = $fixture['repair_order'];
    $estimateId = $fixture['estimate']->id;
    $invoiceId = $fixture['invoice']->id;

    $settings = ShopSettings::current();
    $settings->forceFill([
        'default_tax_rate' => '40.000',
        'tax_jurisdictions' => [
            ['id' => 'state', 'name' => 'State', 'rate' => '20.000', 'jurisdiction_type' => 'state', 'is_active' => true],
            ['id' => 'city', 'name' => 'City', 'rate' => '20.000', 'jurisdiction_type' => 'city', 'is_active' => true],
        ],
        'tax_profiles' => [[
            'key' => 'shop-default',
            'name' => 'Rewritten default',
            'is_default' => true,
            'is_active' => true,
            'taxable_labor' => false,
            'taxable_parts' => true,
            'taxable_shop_fees' => false,
            'components' => [
                ['id' => 'state', 'jurisdiction_id' => 'state', 'name' => 'State', 'rate' => '20.000', 'jurisdiction_type' => 'state', 'is_active' => true, 'sort_order' => 1],
            ],
        ], [
            'key' => 'state-only',
            'name' => 'State only',
            'is_default' => false,
            'is_active' => true,
            'taxable_labor' => false,
            'taxable_parts' => true,
            'taxable_shop_fees' => false,
            'components' => [
                ['id' => 'state', 'jurisdiction_id' => 'state', 'name' => 'State', 'rate' => '99.000', 'jurisdiction_type' => 'state', 'is_active' => true, 'sort_order' => 1],
            ],
        ]],
    ])->save();

    $estimateReloaded = EstimateDocument::query()->findOrFail($estimateId);
    $invoiceReloaded = EstimateDocument::query()->findOrFail($invoiceId);

    expect($estimateReloaded->snapshot_json)->toBe($fixture['estimate_snapshot'])
        ->and($invoiceReloaded->snapshot_json)->toBe($fixture['invoice_snapshot'])
        ->and((int) data_get($invoiceReloaded->snapshot_json, 'totals.tax_cents'))
        ->toBe((int) data_get($fixture['invoice_snapshot'], 'totals.tax_cents'));

    $stateLineId = (int) $fixture['lines']['state_part']->id;
    $stateLineSnap = collect(data_get($fixture['invoice_snapshot'], 'concerns', []))
        ->flatMap(fn (array $concern): array => $concern['lines'] ?? [])
        ->firstWhere('id', $stateLineId);

    expect($stateLineSnap)->not->toBeNull()
        ->and((int) ($stateLineSnap['tax_cents'] ?? 0))->toBe(400)
        ->and(collect(data_get($stateLineSnap, 'financial_treatment.last_resolved.components', []))->sum('tax_cents'))->toBe(400);

    $repairOrder->update(['status' => RepairOrderStatus::Closed]);
    app(EstimateTotalsCalculator::class)->recalculateRepairOrder($repairOrder->fresh(['lines', 'concerns', 'customer']));

    $repairOrder = $repairOrder->fresh(['lines']);
    foreach ($fixture['line_fingerprints'] as $lineId => $before) {
        $line = $repairOrder->lines->firstWhere('id', (int) $lineId);
        expect($line)->not->toBeNull()
            ->and(financialLineHistoricalFingerprint($line))->toBe($before);
    }

    expect($repairOrder->fresh()->balanceDue()->balanceDueCents)->toBe($fixture['balance_due_cents'])
        ->and((int) $repairOrder->ledgerEntries()->where('entry_type', LedgerEntryType::Payment)->sum('amount_cents'))
        ->toBe($fixture['ledger_total_cents']);
});

test('migration harvest path links legacy profiles and stamped RO tax survives catalog rewrite', function (): void {
    $legacyProfiles = [[
        'key' => 'legacy-combined',
        'name' => 'Legacy combined',
        'is_default' => true,
        'is_active' => true,
        'taxable_labor' => false,
        'taxable_parts' => true,
        'taxable_shop_fees' => false,
        'components' => [
            ['id' => 'legacy-state', 'name' => 'State', 'rate' => '2.900', 'jurisdiction_type' => 'state', 'is_active' => true, 'sort_order' => 1],
            ['id' => 'legacy-city', 'name' => 'City', 'rate' => '5.300', 'jurisdiction_type' => 'city', 'is_active' => true, 'sort_order' => 2],
        ],
    ]];

    ShopSettings::current()->forceFill([
        'tax_enabled' => true,
        'tax_label' => 'Legacy',
        'default_tax_rate' => '8.200',
        'tax_jurisdictions' => null,
        'tax_profiles' => $legacyProfiles,
    ])->saveQuietly();

    $migration = include base_path('database/migrations/2026_12_13_100000_tax_jurisdictions_and_financial_treatment.php');
    $migration->up();

    $settings = ShopSettings::current()->fresh();
    $harvested = ShopTaxCatalog::jurisdictionsFromShopSettings($settings);
    $profile = ShopTaxCatalog::profilesFromShopSettings($settings)[0];

    expect($harvested)->toHaveCount(2)
        ->and(ShopTaxCatalog::combinedRate($profile))->toBe('8.200')
        ->and($profile['components'][0]['jurisdiction_id'] ?? null)->toBe('legacy-state')
        ->and($settings->tax_jurisdictions)->not->toBeNull();

    $advisor = actingAsLearnCurrentStaff(ArkRole::Advisor);
    $repairOrder = repairOrderForEstimateWorkspace();
    $concern = RepairOrderConcern::query()->create([
        'repair_order_id' => $repairOrder->id,
        'summary' => 'Stamped catalog',
        'disposition' => RepairOrderConcernDisposition::Approved,
    ]);
    RepairOrderLine::query()->create([
        'repair_order_id' => $repairOrder->id,
        'repair_order_concern_id' => $concern->id,
        'type' => RepairOrderLineType::Part,
        'description' => 'Part',
        'quantity' => '1.00',
        'unit_price_cents' => 10000,
        'subtotal_cents' => 10000,
        'tax_cents' => 0,
        'total_cents' => 10000,
    ]);

    $repairOrder = $repairOrder->fresh(['lines', 'concerns', 'customer']);
    app(EstimateTotalsCalculator::class)->recalculateRepairOrder($repairOrder);
    $taxBeforeStamp = (int) $repairOrder->lines()->sum('tax_cents');
    expect($taxBeforeStamp)->toBe(820);

    $stamp = TaxProfile::fromShopSettings($settings);
    $repairOrder->forceFill(['tax_profile' => $stamp->toArray()])->save();

    ShopSettings::current()->forceFill([
        'default_tax_rate' => '99.000',
        'tax_profiles' => [[
            'key' => 'wild',
            'name' => 'Wild',
            'is_default' => true,
            'is_active' => true,
            'taxable_parts' => true,
            'taxable_labor' => false,
            'taxable_shop_fees' => false,
            'components' => [
                ['id' => 'x', 'jurisdiction_id' => 'x', 'name' => 'Wild', 'rate' => '99.000', 'jurisdiction_type' => 'other', 'is_active' => true, 'sort_order' => 1],
            ],
        ]],
        'tax_jurisdictions' => [
            ['id' => 'x', 'name' => 'Wild', 'rate' => '99.000', 'jurisdiction_type' => 'other', 'is_active' => true],
        ],
    ])->save();

    app(EstimateTotalsCalculator::class)->recalculateRepairOrder($repairOrder->fresh(['lines', 'concerns', 'customer']));
    $taxAfterCatalogEdit = (int) $repairOrder->fresh()->lines()->sum('tax_cents');

    expect($taxAfterCatalogEdit)->toBe($taxBeforeStamp)
        ->and($repairOrder->fresh()->tax_profile)->not->toBeNull();
});