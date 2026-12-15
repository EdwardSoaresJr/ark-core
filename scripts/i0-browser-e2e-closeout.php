<?php

/**
 * Local fictional closeout companion for I0 browser acceptance (RO #8 by default).
 * Interactive screenshots capture worksheet states; this script advances financial authority.
 */

use App\Ark\Operations\Approvals\ApprovalSource;
use App\Ark\Operations\Approvals\ApprovalType;
use App\Ark\Operations\Approvals\RecordCustomerAuthorizationAction;
use App\Ark\Operations\Financial\EstimateTotalsCalculator;
use App\Ark\Operations\Financial\GenerateInvoiceSnapshotAction;
use App\Ark\Operations\Portal\CreateOrReuseEstimateAccessTokenAction;
use App\Ark\Operations\RepairOrders\AcquisitionCostBasis;
use App\Ark\Operations\RepairOrders\FitmentStatus;
use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Ark\Operations\RepairOrders\RepairOrderConcernDisposition;
use App\Ark\Operations\RepairOrders\RepairOrderPosting;
use App\Ark\Operations\RepairOrders\RepairOrderStatus;
use App\Ark\Operations\RepairOrders\SellingPriceBasis;
use App\Models\User;
use Illuminate\Support\Facades\Auth;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

require_once __DIR__.'/../tests/Support/FinancialCloseout.php';

$roId = (int) ($argv[1] ?? 8);
$actor = User::query()->where('email', 'i0-advisor@example.test')->firstOrFail();
$actor->forceFill(['labor_cost_cents' => 4500])->save();
Auth::login($actor);

$ro = RepairOrder::query()->with(['lines', 'concerns'])->findOrFail($roId);
$ro->forceFill(['assigned_technician_id' => $actor->id])->save();
$part = $ro->lines->first(fn ($line) => $line->isPart());
abort_if($part === null, 1, 'Part line missing');

$out = [];

$part->forceFill([
    'unit_price_cents' => 15600,
    'subtotal_cents' => 15600,
    'total_cents' => 15600,
    'selling_price_basis' => SellingPriceBasis::Established->value,
    'fitment_status' => FitmentStatus::Confirmed->value,
    'pricing_mode' => 'manual',
    'acquisition_cost_basis' => AcquisitionCostBasis::Unknown->value,
])->save();
app(EstimateTotalsCalculator::class)->recalculateRepairOrder($ro->fresh());
$part = $part->fresh();
$out['after_sell'] = [
    'unit_price_cents' => $part->unit_price_cents,
    'fitment' => $part->fitment_status?->value,
    'profitability_unknown' => $part->profitabilityIsUnknown(),
];

$part->forceFill([
    'unknown_cost_acknowledged_at' => now(),
    'unknown_cost_acknowledged_by_user_id' => $actor->id,
])->save();
$token = app(CreateOrReuseEstimateAccessTokenAction::class)->execute($ro->fresh(), $actor);
$out['after_ack'] = [
    'acknowledged' => $part->fresh()->unknown_cost_acknowledged_at !== null,
    'token_issued' => filled($token->plainToken),
    'profitability_unknown' => $part->fresh()->profitabilityIsUnknown(),
];

$part->forceFill([
    'part_cost_cents' => 4200,
    'acquisition_cost_basis' => AcquisitionCostBasis::Verified->value,
    'unknown_cost_acknowledged_at' => null,
    'unknown_cost_acknowledged_by_user_id' => null,
])->save();
app(EstimateTotalsCalculator::class)->recalculateRepairOrder($ro->fresh());
$part = $part->fresh();
$out['after_cost'] = [
    'part_cost_cents' => $part->part_cost_cents,
    'profitability_unknown' => $part->profitabilityIsUnknown(),
    'gross_margin_percent' => $part->grossMarginPercentage(),
];

$concern = $ro->fresh()->concerns->firstOrFail();
app(RecordCustomerAuthorizationAction::class)->execute(
    $ro->fresh(['concerns', 'customer']),
    ApprovalType::Partial,
    ApprovalSource::InPerson,
    'I0 Browser',
    null,
    null,
    [(string) $concern->id => RepairOrderConcernDisposition::Approved->value],
    null,
    $actor,
);

$ro = $ro->fresh();
$ro->forceFill(['status' => RepairOrderStatus::ReadyPickup])->save();
app(GenerateInvoiceSnapshotAction::class)->execute($ro->fresh(), $actor);
payRepairOrderInFull($ro->fresh());

$ready = $ro->fresh(['lines.concern', 'concerns']);
$posting = app(RepairOrderPosting::class);
$out['before_post'] = [
    'blocking_reason' => $posting->blockingReason($ready),
    'ready_to_post' => $ready->readyToPost(),
];
$posted = $posting->post($ready, $actor);
$out['after_post'] = [
    'posted_at' => optional($posted->posted_at)?->toIso8601String(),
];

$path = dirname(__DIR__).'/docs/engineering/research/canned-jobs/evidence/browser/06-e2e-closeout.json';
file_put_contents($path, json_encode($out, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR)."\n");
echo json_encode($out, JSON_PRETTY_PRINT)."\n";
