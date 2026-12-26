<?php

use App\Ark\Operations\Financial\EstimateTotalsCalculator;
use App\Ark\Operations\Financial\FinancialSubmissionIntentGate;
use App\Ark\Operations\Financial\ManualPaymentMethods;
use App\Ark\Operations\Financial\PaymentMethod;
use App\Ark\Operations\Financial\RepairOrderFinancialPresenter;
use App\Ark\Operations\Financial\RepairOrderLedgerEntry;
use App\Ark\Operations\Settings\ShopSettings;
use App\Ark\Operations\Payments\Capture\PaymentCaptureAttempt;
use App\Ark\Operations\Payments\Capture\PaymentCaptureAttemptStatus;
use App\Ark\Operations\Payments\Capture\PaymentCaptureReadinessProjection;
use App\Ark\Runtime\Authorization\ArkRole;
use App\Models\User;
use Database\Seeders\ArkAuthorizationSeeder;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

beforeEach(function () {
    PaymentCaptureReadinessProjection::resetMemo();
    $this->seed(ArkAuthorizationSeeder::class);
});

test('take payment is one workspace and the amount comes from the server presentation', function () {
    $this->actingAs(User::factory()->create()->assignRole(ArkRole::Advisor->value));
    $repairOrder = financialCloseoutRepairOrder();
    $presenter = app(RepairOrderFinancialPresenter::class)->for(
        $repairOrder->fresh(),
        app(EstimateTotalsCalculator::class)->totalsFor($repairOrder->fresh()),
    );
    $suggested = (string) ($presenter['remainingSuggestedDepositDecimal'] ?? $presenter['remainingCollectableDepositDecimal'] ?? '');

    $this->get(route('operations.repair-orders.show', $repairOrder))
        ->assertOk()
        ->assertSee('data-payment-workspace-open', false)
        ->assertSee('data-payment-workspace-keypad', false)
        ->assertSee('data-payment-workspace-suggested="'.$suggested.'"', false)
        ->assertSee('Record Deposit in Ledger', false)
        ->assertSee(route('operations.repair-orders.deposit.update', $repairOrder), false)
        ->assertDontSee(route('operations.repair-orders.payment.update', $repairOrder), false);
});

test('an issued invoice keeps cash on the ledger payment path', function () {
    $this->actingAs(User::factory()->create()->assignRole(ArkRole::Advisor->value));
    $repairOrder = financialCloseoutRepairOrder();
    issueFinalInvoiceFor($repairOrder);
    $repairOrder = $repairOrder->fresh();
    $presenter = app(RepairOrderFinancialPresenter::class)->for(
        $repairOrder,
        app(EstimateTotalsCalculator::class)->totalsFor($repairOrder),
    );

    $this->get(route('operations.repair-orders.show', $repairOrder->fresh()))
        ->assertOk()
        ->assertSee('data-payment-workspace-suggested="'.$presenter['settlementBalanceDueDecimal'].'"', false)
        ->assertSee('Record Payment', false)
        ->assertSee('name="paid_at"', false)
        ->assertSee('data-payment-paid-date-picker', false)
        ->assertSee('data-payment-paid-date', false)
        ->assertSee(now()->timezone(config('app.display_timezone'))->format('M j, Y'), false)
        ->assertSee(route('operations.repair-orders.payment.update', $repairOrder), false)
        ->assertDontSee(route('operations.repair-orders.deposit.update', $repairOrder), false);
});

function paymentWorkspaceText(string $html): string
{
    $document = new DOMDocument;
    libxml_use_internal_errors(true);
    $document->loadHTML($html);
    libxml_clear_errors();

    $workspace = (new DOMXPath($document))->query('//*[@data-payment-workspace]')->item(0);

    expect($workspace)->toBeInstanceOf(DOMElement::class);

    return preg_replace('/\s+/', ' ', $workspace->textContent);
}

test('take payment without integrated card processing shows recorded methods and no processor notice', function () {
    $this->actingAs(User::factory()->create()->assignRole(ArkRole::Advisor->value));
    $repairOrder = financialCloseoutRepairOrder();
    issueFinalInvoiceFor($repairOrder);

    $response = $this->get(route('operations.repair-orders.show', $repairOrder->fresh()))
        ->assertOk()
        ->assertDontSee('data-card-processing-notice', false)
        ->assertSee('data-payment-method="terminal"', false)
        ->assertSee('data-payment-method="keyed"', false)
        ->assertSee('>Cash</button>', false)
        ->assertSee('>Check</button>', false)
        ->assertSee('>External Card</button>', false)
        ->assertSee('>EFT</button>', false)
        ->assertSee('Payment date', false);
    $readiness = app(PaymentCaptureReadinessProjection::class)->current();

    expect(paymentWorkspaceText($response->getContent()))->not->toContain('Platform')
        ->and($readiness['ready'])->toBeFalse()
        ->and($readiness['status'])->toBe('cloud_disconnected')
        ->and($readiness['message'])->toBeNull();
});

test('take payment notes an unreachable card processor without calling it a payment failure', function () {
    enableHostedPlatformPayments();
    Http::fake(['https://cloud.test/*' => fn () => throw new ConnectionException('down')]);
    $this->actingAs(User::factory()->create()->assignRole(ArkRole::Advisor->value));
    $repairOrder = financialCloseoutRepairOrder();
    issueFinalInvoiceFor($repairOrder);

    $response = $this->get(route('operations.repair-orders.show', $repairOrder->fresh()))
        ->assertOk()
        ->assertSee('data-card-processing-notice', false)
        ->assertSee('>Cash</button>', false)
        ->assertSee('>External Card</button>', false);
    $text = paymentWorkspaceText($response->getContent());

    expect($text)->toContain('Card processing is temporarily unavailable. Recorded payment methods still work.')
        ->and($text)->not->toContain('Platform')
        ->and($response->getContent())->not->toMatch('/<div class="alert alert-warning[^"]*">\s*Card processing/')
        ->and(app(PaymentCaptureReadinessProjection::class)->current()['status'])->toBe('cloud_disconnected');
});

test('a rejected amount reopens the workspace with the error inside it', function () {
    $this->actingAs(User::factory()->create()->assignRole(ArkRole::Advisor->value));
    $repairOrder = financialCloseoutRepairOrder();
    $show = route('operations.repair-orders.show', $repairOrder);

    $html = $this->followingRedirects()->from($show)->patch(route('operations.repair-orders.deposit.update', $repairOrder), [
        'amount' => '0',
        'payment_method' => PaymentMethod::Cash->value,
        'reference' => 'Synthetic check 42',
        'deposit_confirmed' => '1',
        \App\Ark\Operations\RepairOrders\RepairOrderConcurrency::FIELD => $repairOrder->estimate_version,
        FinancialSubmissionIntentGate::FIELD => (string) Str::uuid(),
    ])->assertOk()->getContent();
    $message = 'The amount field must be at least 0.01.';

    $document = new DOMDocument;
    libxml_use_internal_errors(true);
    $document->loadHTML($html);
    libxml_clear_errors();
    $xpath = new DOMXPath($document);
    $workspace = $xpath->query('//*[@data-payment-workspace]')->item(0);
    $modal = $xpath->query('.//*[@data-payment-workspace-modal]', $workspace)->item(0);

    $error = $xpath->query('.//*[@data-payment-workspace-error]', $modal)->item(0);

    expect($workspace->getAttribute('x-data'))->toContain('open: true')
        ->and($modal->getAttribute('data-payment-workspace-dismiss'))->toBe('free')
        ->and($error)->toBeInstanceOf(DOMElement::class)
        ->and($error->textContent)->toContain($message)
        ->and($modal->textContent)->toContain($message)
        ->and($xpath->query('.//input[@name="reference"]', $modal)->item(0)->getAttribute('value'))->toBe('Synthetic check 42')
        ->and(RepairOrderLedgerEntry::query()->where('repair_order_id', $repairOrder->id)->count())->toBe(0);
});

test('a live reader wait stays in the workspace and cannot be dismissed casually', function () {
    $repairOrder = financialCloseoutRepairOrder();
    issueFinalInvoiceFor($repairOrder);

    $repairOrder->forceFill([
        'repair_order_id' => $repairOrder->id + 900000,
    ])->save();

    $attempt = PaymentCaptureAttempt::query()->create([
        'public_id' => (string) Str::uuid(),
        'repair_order_id' => $repairOrder->id,
        'customer_id' => $repairOrder->customer_id,
        'amount_cents' => 43538,
        'currency' => 'USD',
        'context_kind' => 'payment',
        'capture_method' => 'terminal',
        'status' => PaymentCaptureAttemptStatus::Pending->value,
        'idempotency_key' => 'core-'.Str::uuid(),
        'device_ref' => 'stub-front-counter',
        'initiated_at' => now(),
    ]);

    $this->actingAs(User::factory()->create()->assignRole(ArkRole::Advisor->value))
        ->get(route('operations.repair-orders.show', $repairOrder->fresh()))
        ->assertOk()
        ->assertSee('data-payment-workspace-dismiss="locked"', false)
        ->assertSee('Waiting for customer', false)
        ->assertSee('Cancel Terminal', false)
        ->assertSee(route('operations.repair-orders.payment-capture.cancel', [$repairOrder, $attempt->id]), false)
        ->assertDontSee('data-payment-workspace-keypad', false)
        ->assertDontSee('action="'.route('operations.repair-orders.payment-capture.store', $repairOrder).'"', false);
});

test('take payment seeds check, external card, and eft under cash', function () {
    $this->actingAs(User::factory()->create()->assignRole(ArkRole::Advisor->value));
    $repairOrder = financialCloseoutRepairOrder();

    $this->get(route('operations.repair-orders.show', $repairOrder))
        ->assertOk()
        ->assertSee('>Check</button>', false)
        ->assertSee('>External Card</button>', false)
        ->assertSee('>EFT</button>', false)
        ->assertDontSee('>Other</button>', false);
});

test('a shop can rename, add, and remove the methods under cash', function () {
    $this->actingAs(User::factory()->create()->assignRole(ArkRole::Admin->value));

    $this->get(route('operations.settings.shop.edit', ['section' => 'payments']))
        ->assertOk()
        ->assertSee('Other Ways to Pay')
        ->assertSee('Check', false);

    $this->patch(route('operations.settings.shop.manual-payment-methods.update'), [
        'methods' => [
            ['key' => 'check', 'label' => 'Cheque'],
            ['key' => '', 'label' => 'Fleet'],
        ],
    ])->assertRedirect(route('operations.settings.shop.edit', ['section' => 'payments']));

    expect(ShopSettings::current()->manual_payment_methods)->toBe([
        ['key' => 'check', 'label' => 'Cheque'],
        ['key' => 'fleet', 'label' => 'Fleet'],
    ]);

    $this->actingAs(User::factory()->create()->assignRole(ArkRole::Advisor->value));
    $repairOrder = financialCloseoutRepairOrder();

    $this->get(route('operations.repair-orders.show', $repairOrder))
        ->assertOk()
        ->assertSee('>Cheque</button>', false)
        ->assertSee('>Fleet</button>', false)
        ->assertDontSee('>External Card</button>', false)
        ->assertDontSee('>EFT</button>', false);
});

test('seeded and shop methods record on the existing ledger path', function () {
    $this->actingAs(User::factory()->create()->assignRole(ArkRole::Advisor->value));
    $repairOrder = financialCloseoutRepairOrder();

    $this->patch(route('operations.repair-orders.deposit.update', $repairOrder), [
        'amount' => '10.00',
        'payment_method' => PaymentMethod::Eft->value,
        'deposit_confirmed' => '1',
        FinancialSubmissionIntentGate::FIELD => financialSubmissionKey(),
    ])->assertRedirect();

    $eft = RepairOrderLedgerEntry::query()->where('repair_order_id', $repairOrder->id)->first();
    expect($eft->payment_method)->toBe(PaymentMethod::Eft)
        ->and(ManualPaymentMethods::label($eft->payment_method))->toBe('EFT');

    ShopSettings::current()->update([
        'manual_payment_methods' => ManualPaymentMethods::normalize([
            ['key' => '', 'label' => 'Fleet'],
        ]),
    ]);

    $this->patch(route('operations.repair-orders.deposit.update', $repairOrder->fresh()), [
        'amount' => '5.00',
        'payment_method' => 'fleet',
        'deposit_confirmed' => '1',
        FinancialSubmissionIntentGate::FIELD => financialSubmissionKey(),
    ])->assertRedirect();

    $fleet = RepairOrderLedgerEntry::query()
        ->where('repair_order_id', $repairOrder->id)
        ->where('amount_cents', 500)
        ->first();
    expect($fleet->payment_method)->toBe('fleet')
        ->and(ManualPaymentMethods::label($fleet->payment_method))->toBe('Fleet');

    $this->patch(route('operations.repair-orders.deposit.update', $repairOrder->fresh()), [
        'amount' => '1.00',
        'payment_method' => 'financing',
        'deposit_confirmed' => '1',
        FinancialSubmissionIntentGate::FIELD => financialSubmissionKey(),
    ])->assertSessionHasErrors('payment_method');

    $this->patch(route('operations.repair-orders.deposit.update', $repairOrder->fresh()), [
        'amount' => '1.00',
        'payment_method' => PaymentMethod::Cash->value,
        'deposit_confirmed' => '1',
        FinancialSubmissionIntentGate::FIELD => financialSubmissionKey(),
    ])->assertRedirect();

    $cash = RepairOrderLedgerEntry::query()
        ->where('repair_order_id', $repairOrder->id)
        ->where('amount_cents', 100)
        ->first();
    expect($cash->payment_method)->toBe(PaymentMethod::Cash);
});
