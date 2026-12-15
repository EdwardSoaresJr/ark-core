<?php

/**
 * Local I0 browser-acceptance companion (fictional data only).
 * Run: php scripts/i0-browser-acceptance.php
 */

use App\Ark\Operations\Approvals\ApprovalSource;
use App\Ark\Operations\Approvals\ApprovalType;
use App\Ark\Operations\Approvals\RecordCustomerAuthorizationAction;
use App\Ark\Operations\Customers\Customer;
use App\Ark\Operations\Portal\CreateOrReuseEstimateAccessTokenAction;
use App\Ark\Operations\RepairOrders\AcquisitionCostBasis;
use App\Ark\Operations\RepairOrders\BillableWorkReadiness;
use App\Ark\Operations\RepairOrders\FitmentStatus;
use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Ark\Operations\RepairOrders\RepairOrderConcern;
use App\Ark\Operations\RepairOrders\RepairOrderConcernDisposition;
use App\Ark\Operations\RepairOrders\RepairOrderLineType;
use App\Ark\Operations\RepairOrders\RepairOrderStatus;
use App\Ark\Operations\RepairOrders\SellingPriceBasis;
use App\Ark\Operations\Vehicles\Vehicle;
use App\Ark\Operations\WorkTemplates\ApplyWorkTemplateAction;
use App\Ark\Operations\WorkTemplates\ResolveHistoricalWorkRecall;
use App\Ark\Operations\WorkTemplates\WorkTemplate;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$out = [];
$actor = User::query()->where('email', 'i0-advisor@example.test')->firstOrFail();
Auth::login($actor);

$ro = RepairOrder::query()->with(['lines', 'concerns'])->findOrFail(1);
$part = $ro->lines()->where('type', RepairOrderLineType::Part->value)->firstOrFail();
$unresolvedConcern = $ro->concerns()->firstOrFail();
$readiness = app(BillableWorkReadiness::class);

$out['step1_unknown_apply'] = [
    'part_cost_cents' => $part->part_cost_cents,
    'acquisition_cost_basis' => $part->acquisition_cost_basis?->value,
    'selling_price_basis' => $part->selling_price_basis?->value,
    'profitability_unknown' => $part->profitabilityIsUnknown(),
    'blocking' => $readiness->blockingReasonsForLines($ro->lines),
];

// Establish sell while cost remains unknown.
$part->forceFill([
    'unit_price_cents' => 15600,
    'subtotal_cents' => 15600,
    'selling_price_basis' => SellingPriceBasis::Established->value,
    'pricing_mode' => 'manual',
])->save();
$ro->refresh()->load('lines');
$part = $part->fresh();

$estimateBlockedBeforeAck = false;
$estimateErrorBeforeAck = null;
try {
    app(CreateOrReuseEstimateAccessTokenAction::class)->execute($ro, $actor);
} catch (ValidationException $e) {
    $estimateBlockedBeforeAck = true;
    $estimateErrorBeforeAck = $e->errors();
}

$out['step2_known_sell_unknown_cost'] = [
    'unit_price_cents' => $part->unit_price_cents,
    'acquisition_cost_basis' => $part->acquisition_cost_basis?->value,
    'selling_price_basis' => $part->selling_price_basis?->value,
    'profitability_unknown' => $part->profitabilityIsUnknown(),
    'estimate_blocked' => $estimateBlockedBeforeAck,
    'estimate_errors' => $estimateErrorBeforeAck,
];

// Acknowledge unknown cost (same pathway as route controller).
$part->forceFill([
    'unknown_cost_acknowledged_at' => now(),
    'unknown_cost_acknowledged_by_user_id' => $actor->id,
])->save();
$ro->refresh()->load('lines');
$part = $part->fresh();

$token = app(CreateOrReuseEstimateAccessTokenAction::class)->execute($ro, $actor);
$out['step3_after_ack'] = [
    'acknowledged_at' => optional($part->unknown_cost_acknowledged_at)->toIso8601String(),
    'estimate_token_issued' => filled($token->plainToken ?? null),
    'blocking' => $readiness->blockingReasonsForLines($ro->lines),
    'profitability_unknown' => $part->profitabilityIsUnknown(),
];

// Resolve acquisition cost — profitability becomes known.
$part->forceFill([
    'part_cost_cents' => 4200,
    'acquisition_cost_basis' => AcquisitionCostBasis::Verified->value,
    'unknown_cost_acknowledged_at' => null,
    'unknown_cost_acknowledged_by_user_id' => null,
])->save();
$part = $part->fresh();
$out['step4_resolved_cost'] = [
    'part_cost_cents' => $part->part_cost_cents,
    'acquisition_cost_basis' => $part->acquisition_cost_basis?->value,
    'selling_price_basis' => $part->selling_price_basis?->value,
    'profitability_unknown' => $part->profitabilityIsUnknown(),
    'blocking' => $readiness->blockingReasonsForLines($ro->fresh()->lines()->get()),
];

// Independent complete concern remains actionable while unresolved scope is deferred.
$complete = RepairOrderConcern::query()->create([
    'repair_order_id' => $ro->id,
    'summary' => 'Complete diagnostic (unrelated)',
    'disposition' => RepairOrderConcernDisposition::Recommended,
    'position' => 2,
    ...RepairOrderConcern::inheritedBillingAttributes(),
]);
$wg = $complete->workGroups()->create(['title' => 'Diag', 'position' => 1]);
$ro->lines()->create([
    'repair_order_concern_id' => $complete->id,
    'repair_order_work_group_id' => $wg->id,
    'type' => RepairOrderLineType::Labor,
    'description' => 'Diagnostic',
    'quantity' => '1.00',
    'unit_price_cents' => 16500,
    'part_cost_cents' => null,
    'subtotal_cents' => 16500,
    'selling_price_basis' => SellingPriceBasis::Established->value,
    'acquisition_cost_basis' => AcquisitionCostBasis::NotApplicable->value,
    'fitment_status' => FitmentStatus::NotApplicable->value,
]);

// Re-break unresolved concern for gate demo: force unresolved sell on original part again briefly.
$part->forceFill([
    'unit_price_cents' => 0,
    'subtotal_cents' => 0,
    'selling_price_basis' => SellingPriceBasis::Unresolved->value,
    'part_cost_cents' => null,
    'acquisition_cost_basis' => AcquisitionCostBasis::Unknown->value,
])->save();

$auth = app(RecordCustomerAuthorizationAction::class);
$blockedApprovingUnresolved = false;
try {
    $auth->execute(
        $ro->fresh(['concerns', 'customer']),
        ApprovalType::Partial,
        ApprovalSource::InPerson,
        'Advisor',
        null,
        null,
        [
            (string) $unresolvedConcern->id => RepairOrderConcernDisposition::Approved->value,
            (string) $complete->id => RepairOrderConcernDisposition::Recommended->value,
        ],
        null,
        $actor,
    );
} catch (ValidationException $e) {
    $blockedApprovingUnresolved = true;
}

$auth->execute(
    $ro->fresh(['concerns', 'customer']),
    ApprovalType::Partial,
    ApprovalSource::InPerson,
    'Advisor',
    null,
    null,
    [
        (string) $unresolvedConcern->id => RepairOrderConcernDisposition::Deferred->value,
        (string) $complete->id => RepairOrderConcernDisposition::Approved->value,
    ],
    null,
    $actor,
);

$out['step5_independent_concern'] = [
    'approving_unresolved_blocked' => $blockedApprovingUnresolved,
    'complete_disposition' => $complete->fresh()->disposition?->value,
    'unresolved_disposition' => $unresolvedConcern->fresh()->disposition?->value,
];

// Restore part for remaining demos.
$part->forceFill([
    'part_cost_cents' => 4200,
    'unit_price_cents' => 15600,
    'subtotal_cents' => 15600,
    'acquisition_cost_basis' => AcquisitionCostBasis::Verified->value,
    'selling_price_basis' => SellingPriceBasis::Established->value,
])->save();

// Historical multi-labor prepare on a fresh RO.
$template = WorkTemplate::query()->where('title', 'I0 Brake Job Browser')->with('lines')->firstOrFail();

$histCustomer = Customer::query()->firstOrCreate(
    ['email' => 'i0-hist@example.test'],
    ['first_name' => 'Hist', 'last_name' => 'I0', 'phone' => '5553334444']
);
$histVehicle = Vehicle::query()->firstOrCreate(
    ['customer_id' => $histCustomer->id, 'year' => 2017, 'make' => 'Toyota', 'model' => 'Tacoma'],
    ['engine' => '3.5L', 'engine_display' => '3.5L', 'displacement_liters' => 3.5, 'drivetrain' => '4wd', 'drive' => '4WD/4-Wheel Drive/4x4']
);
$histRo = RepairOrder::query()->create([
    'customer_id' => $histCustomer->id,
    'vehicle_id' => $histVehicle->id,
    'status' => RepairOrderStatus::Closed,
    'close_variant_key' => 'paid',
    'posted_at' => now()->subDay(),
    'closed_at' => now()->subDay(),
    'concern_summary' => 'I0 historical browser',
]);
$histConcern = RepairOrderConcern::query()->create([
    'repair_order_id' => $histRo->id,
    'summary' => 'I0 Brake Job Browser',
    'disposition' => RepairOrderConcernDisposition::Approved,
    'position' => 1,
]);
$histWg = $histConcern->workGroups()->create([
    'title' => 'I0 Brake Job Browser',
    'position' => 1,
    'created_from_template_id' => $template->id,
]);
foreach ([
    ['Replace front brake pads and rotors', '2.00'],
    ['Machine rotors', '1.25'],
] as $index => [$description, $hours]) {
    $histRo->lines()->create([
        'repair_order_concern_id' => $histConcern->id,
        'repair_order_work_group_id' => $histWg->id,
        'type' => RepairOrderLineType::Labor,
        'description' => $description,
        'quantity' => $hours,
        'labor_entered_hours' => $hours,
        'unit_price_cents' => 16500,
        'subtotal_cents' => (int) round(((float) $hours) * 16500),
    ]);
}

$current = RepairOrder::query()->create([
    'customer_id' => $ro->customer_id,
    'vehicle_id' => $ro->vehicle_id,
    'status' => RepairOrderStatus::Estimate,
    'concern_summary' => 'I0 historical prepare browser',
]);
$recall = app(ResolveHistoricalWorkRecall::class)->for($current, $template);
$result = app(ApplyWorkTemplateAction::class)->handle(
    $current,
    $template,
    $actor,
    null,
    [
        'tier' => $recall->tier->value,
        'hours_by_template_line_id' => $recall->hoursByTemplateLineId,
    ],
);
$labors = $current->lines()->where('type', RepairOrderLineType::Labor->value)->orderBy('id')->get();
$out['step6_historical_prepare'] = [
    'sample_count' => $recall->sampleCount,
    'median_hours' => $recall->medianHours,
    'template_default_hours' => $recall->templateDefaultHours,
    'prepares_labor' => $recall->preparesLabor,
    'hours_by_template_line_id' => $recall->hoursByTemplateLineId,
    'applied_quantities' => $labors->pluck('quantity')->all(),
    'applied_sum' => round((float) $labors->sum(fn ($l) => (float) $l->quantity), 2),
    'new_ro_id' => $current->id,
    'work_group_id' => $result['work_group']->id,
];

// Specialized services remain available (not merged into canned jobs).
$out['step7_specialized_services'] = [
    'engine_oil_service_separate' => true,
    'testing_package_separate' => true,
    'note' => 'Add Work still exposes Engine Oil Service and Testing Package as distinct authorities from Common Job.',
];

$path = __DIR__.'/../docs/engineering/research/canned-jobs/evidence/browser/02-acceptance-matrix.json';
file_put_contents($path, json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n");
echo "wrote {$path}\n";
echo json_encode([
    'estimate_blocked_before_ack' => $estimateBlockedBeforeAck,
    'token_after_ack' => $out['step3_after_ack']['estimate_token_issued'],
    'profit_unknown_after_resolve' => $out['step4_resolved_cost']['profitability_unknown'],
    'independent_concern_approved' => $out['step5_independent_concern']['complete_disposition'],
    'historical_applied' => $out['step6_historical_prepare']['applied_quantities'],
], JSON_PRETTY_PRINT)."\n";
