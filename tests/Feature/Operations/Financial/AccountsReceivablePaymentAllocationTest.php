<?php

use App\Ark\Operations\Financial\AllocateCustomerPaymentAction;
use App\Ark\Operations\Financial\BalanceDueCalculator;
use App\Ark\Operations\Financial\CustomerPaymentReceipt;
use App\Ark\Operations\Financial\InvoiceStatus;
use App\Ark\Operations\Financial\LedgerEntryType;
use App\Ark\Operations\Financial\OverpaymentDisposition;
use App\Ark\Operations\Financial\PaymentMethod;
use App\Ark\Operations\Financial\VoidCustomerPaymentReceiptAction;
use App\Ark\Operations\RepairOrders\RepairOrderLifecycleTransition;
use App\Ark\Operations\RepairOrders\RepairOrderStatus;
use App\Ark\Operations\RepairOrders\Status\RepairOrderStatusCatalog;
use App\Ark\Operations\RepairOrders\Status\RepairOrderStatusCatalogDefaults;
use App\Ark\Runtime\Authorization\ArkRole;
use App\Models\User;
use Database\Seeders\ArkAuthorizationSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->seed(ArkAuthorizationSeeder::class);
    RepairOrderStatusCatalogDefaults::sync(app(RepairOrderStatusCatalog::class));
    $this->advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $this->admin = User::factory()->create()->assignRole(ArkRole::Admin->value);
    $this->actingAs($this->advisor);
});

test('one check payment allocates across multiple invoices and leaves the remainder unpaid', function () {
    [$roA, $invoiceA] = arOnAccountInvoiceForCustomer();
    $customer = $roA->customer;
    [$roB, $invoiceB] = arOnAccountInvoiceForCustomer($customer);
    [$roC, $invoiceC] = arOnAccountInvoiceForCustomer($customer);

    expect(app(BalanceDueCalculator::class)->forRepairOrder($roA)->balanceDueCents)->toBe(15000)
        ->and(app(BalanceDueCalculator::class)->forRepairOrder($roB)->balanceDueCents)->toBe(15000)
        ->and(app(BalanceDueCalculator::class)->forRepairOrder($roC)->balanceDueCents)->toBe(15000);

    $intent = (string) Str::uuid();
    $receipt = app(AllocateCustomerPaymentAction::class)->execute(
        $customer->fresh(),
        30000,
        PaymentMethod::Check,
        [
            ['invoice_id' => $invoiceA->id, 'amount_cents' => 15000],
            ['invoice_id' => $invoiceB->id, 'amount_cents' => 15000],
        ],
        $intent,
        $this->advisor,
        'CHK-300',
    );

    expect($receipt->amount_cents)->toBe(30000)
        ->and($receipt->allocated_cents)->toBe(30000)
        ->and($receipt->unapplied_cents)->toBe(0)
        ->and($receipt->ledgerEntries()->where('entry_type', LedgerEntryType::Payment)->count())->toBe(2)
        ->and(app(BalanceDueCalculator::class)->forRepairOrder($roA->fresh())->balanceDueCents)->toBe(0)
        ->and(app(BalanceDueCalculator::class)->forRepairOrder($roB->fresh())->balanceDueCents)->toBe(0)
        ->and(app(BalanceDueCalculator::class)->forRepairOrder($roC->fresh())->balanceDueCents)->toBe(15000)
        ->and(app(BalanceDueCalculator::class)->issuedInvoice($roA->fresh())->status)->toBe(InvoiceStatus::Paid->value)
        ->and(app(BalanceDueCalculator::class)->issuedInvoice($roC->fresh())->status)->toBe(InvoiceStatus::Issued->value);

    $replay = app(AllocateCustomerPaymentAction::class)->execute(
        $customer->fresh(),
        30000,
        PaymentMethod::Check,
        [
            ['invoice_id' => $invoiceA->id, 'amount_cents' => 15000],
            ['invoice_id' => $invoiceB->id, 'amount_cents' => 15000],
        ],
        $intent,
        $this->advisor,
        'CHK-300',
    );

    expect($replay->id)->toBe($receipt->id)
        ->and(CustomerPaymentReceipt::query()->count())->toBe(1)
        ->and(app(BalanceDueCalculator::class)->forRepairOrder($roC->fresh())->balanceDueCents)->toBe(15000);
});

test('partial allocation and check remainder become store credit when disposition keeps credit', function () {
    [$repairOrder, $invoice] = arOnAccountInvoiceForCustomer();

    $receipt = app(AllocateCustomerPaymentAction::class)->execute(
        $repairOrder->customer,
        20000,
        PaymentMethod::Check,
        [['invoice_id' => $invoice->id, 'amount_cents' => 10000]],
        (string) Str::uuid(),
        $this->advisor,
        'CHK-PARTIAL',
        null,
        OverpaymentDisposition::KeepCredit,
    );

    expect($receipt->allocated_cents)->toBe(10000)
        ->and($receipt->unapplied_cents)->toBe(10000)
        ->and($receipt->change_cents)->toBe(0)
        ->and($receipt->amount_cents)->toBe($receipt->allocated_cents + $receipt->unapplied_cents + $receipt->change_cents)
        ->and(app(BalanceDueCalculator::class)->forRepairOrder($repairOrder->fresh())->balanceDueCents)->toBe(5000)
        ->and((int) $repairOrder->customer->fresh()->store_credit_balance_cents)->toBe(10000);
});

test('cash overpayment records explicit change when disposition returns change', function () {
    [$repairOrder, $invoice] = arOnAccountInvoiceForCustomer();

    $receipt = app(AllocateCustomerPaymentAction::class)->execute(
        $repairOrder->customer,
        20000,
        PaymentMethod::Cash,
        [['invoice_id' => $invoice->id, 'amount_cents' => 15000]],
        (string) Str::uuid(),
        $this->advisor,
        'CASH-CHANGE',
        null,
        OverpaymentDisposition::ReturnChange,
    );

    expect($receipt->amount_cents)->toBe(20000)
        ->and($receipt->allocated_cents)->toBe(15000)
        ->and($receipt->unapplied_cents)->toBe(0)
        ->and($receipt->change_cents)->toBe(5000)
        ->and($receipt->amount_cents)->toBe($receipt->allocated_cents + $receipt->unapplied_cents + $receipt->change_cents)
        ->and((int) $repairOrder->customer->fresh()->store_credit_balance_cents)->toBe(0)
        ->and(app(BalanceDueCalculator::class)->forRepairOrder($repairOrder->fresh())->balanceDueCents)->toBe(0);
});

test('cash overpayment can keep account credit when staff chooses keep credit', function () {
    [$repairOrder, $invoice] = arOnAccountInvoiceForCustomer();

    $receipt = app(AllocateCustomerPaymentAction::class)->execute(
        $repairOrder->customer,
        20000,
        PaymentMethod::Cash,
        [['invoice_id' => $invoice->id, 'amount_cents' => 15000]],
        (string) Str::uuid(),
        $this->advisor,
        'CASH-CREDIT',
        null,
        OverpaymentDisposition::KeepCredit,
    );

    expect($receipt->change_cents)->toBe(0)
        ->and($receipt->unapplied_cents)->toBe(5000)
        ->and((int) $repairOrder->customer->fresh()->store_credit_balance_cents)->toBe(5000);
});

test('check excess refund disposition records pending refund liability not change or credit', function () {
    [$repairOrder, $invoice] = arOnAccountInvoiceForCustomer();

    $receipt = app(AllocateCustomerPaymentAction::class)->execute(
        $repairOrder->customer,
        20000,
        PaymentMethod::Check,
        [['invoice_id' => $invoice->id, 'amount_cents' => 15000]],
        (string) Str::uuid(),
        $this->advisor,
        'CHK-REFUND',
        null,
        OverpaymentDisposition::Refund,
    );

    expect($receipt->allocated_cents)->toBe(15000)
        ->and($receipt->unapplied_cents)->toBe(0)
        ->and($receipt->change_cents)->toBe(0)
        ->and($receipt->refund_pending_cents)->toBe(5000)
        ->and($receipt->amount_cents)->toBe($receipt->balancedAmountCents())
        ->and((int) $repairOrder->customer->fresh()->store_credit_balance_cents)->toBe(0)
        ->and($receipt->notes)->toContain('pending refund');

    $confirmed = app(\App\Ark\Operations\Financial\ConfirmCustomerPaymentRefundAction::class)->execute(
        $receipt->fresh(),
        'CHK-RETURNED-4411',
        $this->advisor,
        \App\Ark\Operations\Financial\ConfirmCustomerPaymentRefundAction::EVIDENCE_MANUAL_RETURN,
    );

    expect($confirmed->refund_pending_cents)->toBe(0)
        ->and($confirmed->change_cents)->toBe(5000)
        ->and($confirmed->amount_cents)->toBe($confirmed->balancedAmountCents())
        ->and($confirmed->refund_evidence_kind)->toBe('manual_return')
        ->and($confirmed->refund_evidence_reference)->toBe('CHK-RETURNED-4411')
        ->and($confirmed->refund_confirmed_at)->not->toBeNull()
        ->and($confirmed->refund_confirmed_by)->toBe($this->advisor->id)
        ->and($confirmed->notes)->toContain('CHK-RETURNED-4411');
});

test('card pending refunds cannot be cleared by a manually typed reference', function () {
    [$repairOrder, $invoice] = arOnAccountInvoiceForCustomer();

    $receipt = app(AllocateCustomerPaymentAction::class)->execute(
        $repairOrder->customer,
        20000,
        PaymentMethod::Card,
        [['invoice_id' => $invoice->id, 'amount_cents' => 15000]],
        (string) Str::uuid(),
        $this->advisor,
        'CARD-PENDING-REFUND',
        null,
        OverpaymentDisposition::Refund,
    );

    expect($receipt->refund_pending_cents)->toBe(5000)
        ->and($receipt->change_cents)->toBe(0);

    expect(fn () => app(\App\Ark\Operations\Financial\ConfirmCustomerPaymentRefundAction::class)->execute(
        $receipt->fresh(),
        'staff says VizyPay refunded it',
        $this->advisor,
    ))->toThrow(\Illuminate\Validation\ValidationException::class);

    expect($receipt->fresh()->refund_pending_cents)->toBe(5000)
        ->and($receipt->fresh()->change_cents)->toBe(0)
        ->and($receipt->fresh()->refund_confirmed_at)->toBeNull();
});

test('overpayment without disposition is rejected when customer default is ask', function () {
    [$repairOrder, $invoice] = arOnAccountInvoiceForCustomer();

    expect(fn () => app(AllocateCustomerPaymentAction::class)->execute(
        $repairOrder->customer,
        20000,
        PaymentMethod::Check,
        [['invoice_id' => $invoice->id, 'amount_cents' => 15000]],
        (string) Str::uuid(),
        $this->advisor,
        'CHK-ASK',
    ))->toThrow(\Illuminate\Validation\ValidationException::class);
});

test('return-when-possible customer default forces an explicit choice on noncash tender', function () {
    [$repairOrder, $invoice] = arOnAccountInvoiceForCustomer();
    $repairOrder->customer->forceFill([
        'overpayment_disposition_default' => OverpaymentDisposition::ReturnChange,
    ])->save();

    expect(fn () => app(AllocateCustomerPaymentAction::class)->execute(
        $repairOrder->customer->fresh(),
        20000,
        PaymentMethod::Check,
        [['invoice_id' => $invoice->id, 'amount_cents' => 15000]],
        (string) Str::uuid(),
        $this->advisor,
        'CHK-RETURN-DEFAULT',
    ))->toThrow(\Illuminate\Validation\ValidationException::class);
});

test('account credit cannot be spent beyond the locked customer balance', function () {
    [$roA, $invoiceA] = arOnAccountInvoiceForCustomer();
    $customer = $roA->customer;
    $customer->forceFill(['store_credit_balance_cents' => 5000])->save();
    [$roB, $invoiceB] = arOnAccountInvoiceForCustomer($customer);

    app(\App\Ark\Operations\Financial\ApplyCustomerStoreCreditAction::class)->execute(
        $customer->fresh(),
        [['invoice_id' => $invoiceA->id, 'amount_cents' => 5000]],
        (string) Str::uuid(),
        $this->advisor,
        'CREDIT-SPEND-ALL',
    );

    expect((int) $customer->fresh()->store_credit_balance_cents)->toBe(0);

    expect(fn () => app(\App\Ark\Operations\Financial\ApplyCustomerStoreCreditAction::class)->execute(
        $customer->fresh(),
        [['invoice_id' => $invoiceB->id, 'amount_cents' => 5000]],
        (string) Str::uuid(),
        $this->advisor,
        'CREDIT-OVERSPEND',
    ))->toThrow(\Illuminate\Validation\ValidationException::class);

    expect(app(BalanceDueCalculator::class)->forRepairOrder($roB->fresh())->balanceDueCents)->toBe(15000)
        ->and($roB->fresh()->ledgerEntries()->where('entry_type', LedgerEntryType::StoreCreditApplication)->count())->toBe(0);
});

test('account credit cannot overpay an invoice balance under lock', function () {
    [$repairOrder, $invoice] = arOnAccountInvoiceForCustomer();
    $customer = $repairOrder->customer;
    $customer->forceFill(['store_credit_balance_cents' => 20000])->save();

    app(\App\Ark\Operations\Financial\ApplyCustomerStoreCreditAction::class)->execute(
        $customer->fresh(),
        [['invoice_id' => $invoice->id, 'amount_cents' => 15000]],
        (string) Str::uuid(),
        $this->advisor,
        'CREDIT-FULL-INVOICE',
    );

    expect(app(BalanceDueCalculator::class)->forRepairOrder($repairOrder->fresh())->balanceDueCents)->toBe(0)
        ->and((int) $customer->fresh()->store_credit_balance_cents)->toBe(5000);

    expect(fn () => app(\App\Ark\Operations\Financial\ApplyCustomerStoreCreditAction::class)->execute(
        $customer->fresh(),
        [['invoice_id' => $invoice->id, 'amount_cents' => 100]],
        (string) Str::uuid(),
        $this->advisor,
        'CREDIT-OVERPAY',
    ))->toThrow(\Illuminate\Validation\ValidationException::class);

    expect(app(BalanceDueCalculator::class)->forRepairOrder($repairOrder->fresh())->balanceDueCents)->toBe(0)
        ->and((int) $customer->fresh()->store_credit_balance_cents)->toBe(5000)
        ->and($repairOrder->fresh()->ledgerEntries()->where('entry_type', LedgerEntryType::StoreCreditApplication)->count())->toBe(1);
});

test('retained account credit applies to a later invoice without a new charge', function () {
    [$roA, $invoiceA] = arOnAccountInvoiceForCustomer();
    $customer = $roA->customer;

    app(AllocateCustomerPaymentAction::class)->execute(
        $customer,
        20000,
        PaymentMethod::Check,
        [['invoice_id' => $invoiceA->id, 'amount_cents' => 15000]],
        (string) Str::uuid(),
        $this->advisor,
        'CHK-CREDIT-SEED',
        null,
        OverpaymentDisposition::KeepCredit,
    );

    expect((int) $customer->fresh()->store_credit_balance_cents)->toBe(5000)
        ->and(app(BalanceDueCalculator::class)->forRepairOrder($roA->fresh())->balanceDueCents)->toBe(0);

    [$roB, $invoiceB] = arOnAccountInvoiceForCustomer($customer);

    $applied = app(\App\Ark\Operations\Financial\ApplyCustomerStoreCreditAction::class)->execute(
        $customer->fresh(),
        [['invoice_id' => $invoiceB->id, 'amount_cents' => 5000]],
        (string) Str::uuid(),
        $this->advisor,
        'CREDIT-APPLY',
    );

    expect($applied->payment_method)->toBe(PaymentMethod::StoreCredit)
        ->and($applied->amount_cents)->toBe(5000)
        ->and($applied->allocated_cents)->toBe(5000)
        ->and($applied->change_cents)->toBe(0)
        ->and($applied->refund_pending_cents)->toBe(0)
        ->and((int) $customer->fresh()->store_credit_balance_cents)->toBe(0)
        ->and(app(BalanceDueCalculator::class)->forRepairOrder($roB->fresh())->balanceDueCents)->toBe(10000)
        ->and($roB->fresh()->ledgerEntries()->where('entry_type', LedgerEntryType::StoreCreditApplication)->count())->toBe(1)
        ->and($roB->fresh()->ledgerEntries()->where('entry_type', LedgerEntryType::Payment)->count())->toBe(0);
});

test('reusing an intent key with different payment details is rejected', function () {
    [$repairOrder, $invoice] = arOnAccountInvoiceForCustomer();
    $intent = (string) Str::uuid();

    app(AllocateCustomerPaymentAction::class)->execute(
        $repairOrder->customer,
        15000,
        PaymentMethod::Check,
        [['invoice_id' => $invoice->id, 'amount_cents' => 15000]],
        $intent,
        $this->advisor,
        'CHK-ORIG',
    );

    expect(fn () => app(AllocateCustomerPaymentAction::class)->execute(
        $repairOrder->customer,
        10000,
        PaymentMethod::Check,
        [['invoice_id' => $invoice->id, 'amount_cents' => 10000]],
        $intent,
        $this->advisor,
        'CHK-DIFF',
    ))->toThrow(\Illuminate\Validation\ValidationException::class);

    expect(CustomerPaymentReceipt::query()->count())->toBe(1)
        ->and(app(BalanceDueCalculator::class)->forRepairOrder($repairOrder->fresh())->balanceDueCents)->toBe(0);
});

test('voiding a receipt reverses allocations and store credit', function () {
    [$repairOrder, $invoice] = arOnAccountInvoiceForCustomer();

    $receipt = app(AllocateCustomerPaymentAction::class)->execute(
        $repairOrder->customer,
        15000,
        PaymentMethod::Check,
        [['invoice_id' => $invoice->id, 'amount_cents' => 15000]],
        (string) Str::uuid(),
        $this->advisor,
        'CHK-VOID',
    );

    expect(app(BalanceDueCalculator::class)->forRepairOrder($repairOrder->fresh())->balanceDueCents)->toBe(0);

    $this->actingAs($this->admin);
    app(VoidCustomerPaymentReceiptAction::class)->execute($receipt->fresh(), $this->admin);

    expect($receipt->fresh()->isVoided())->toBeTrue()
        ->and(app(BalanceDueCalculator::class)->forRepairOrder($repairOrder->fresh())->balanceDueCents)->toBe(15000)
        ->and(app(BalanceDueCalculator::class)->issuedInvoice($repairOrder->fresh())->status)->toBe(InvoiceStatus::Issued->value);
});

test('receive payment form posts a multi-invoice allocation through the AR UI', function () {
    [$roA, $invoiceA] = arOnAccountInvoiceForCustomer();
    $customer = $roA->customer;
    [$roB, $invoiceB] = arOnAccountInvoiceForCustomer($customer);

    $this->get(route('operations.financials.accounts-receivable.receive-payment.create', $customer))
        ->assertOk()
        ->assertSee('Receive Payment')
        ->assertSee('data-ar-receive-guidance', false)
        ->assertSee('Apply one payment across one or more outstanding invoices. When tender exceeds the selected invoices, choose whether to keep account credit, return change, or refund.');

    $this->post(route('operations.financials.accounts-receivable.receive-payment.store', $customer), [
        'amount' => '300.00',
        'payment_method' => PaymentMethod::Check->value,
        'reference' => 'CHK-UI',
        \App\Ark\Operations\RepairOrders\WorksheetMutationIdempotency::FIELD => (string) Str::uuid(),
        'allocations' => [
            ['invoice_id' => $invoiceA->id, 'selected' => '1', 'amount' => '150.00'],
            ['invoice_id' => $invoiceB->id, 'selected' => '1', 'amount' => '150.00'],
        ],
    ])->assertRedirect(route('operations.financials.accounts-receivable.customer', $customer));

    expect(app(BalanceDueCalculator::class)->forRepairOrder($roA->fresh())->balanceDueCents)->toBe(0)
        ->and(app(BalanceDueCalculator::class)->forRepairOrder($roB->fresh())->balanceDueCents)->toBe(0);
});

test('receive payment defaults and rejects paid-on dates using the shop day after UTC midnight', function () {
    Carbon::setTestNow(Carbon::parse('2026-12-28 00:59:00', 'UTC'));

    try {
        [$repairOrder, $invoice] = arOnAccountInvoiceForCustomer();
        $customer = $repairOrder->customer;

        $this->get(route('operations.financials.accounts-receivable.receive-payment.create', $customer))
            ->assertOk()
            ->assertSee('value="2026-12-27"', false)
            ->assertSee('max="2026-12-27"', false)
            ->assertDontSee('value="2026-12-28"', false)
            ->assertDontSee('max="2026-12-28"', false);

        $this->from(route('operations.financials.accounts-receivable.receive-payment.create', $customer))
            ->post(route('operations.financials.accounts-receivable.receive-payment.store', $customer), [
                'amount' => '150.00',
                'payment_method' => PaymentMethod::Cash->value,
                'paid_at' => '2026-12-28',
                'reference' => 'QA shop-day tomorrow',
                \App\Ark\Operations\RepairOrders\WorksheetMutationIdempotency::FIELD => (string) Str::uuid(),
                'allocations' => [
                    ['invoice_id' => $invoice->id, 'selected' => '1', 'amount' => '150.00'],
                ],
            ])
            ->assertSessionHasErrors('paid_at');

        $this->post(route('operations.financials.accounts-receivable.receive-payment.store', $customer), [
            'amount' => '150.00',
            'payment_method' => PaymentMethod::Cash->value,
            'paid_at' => '2026-12-27',
            'reference' => 'QA shop-day today',
            \App\Ark\Operations\RepairOrders\WorksheetMutationIdempotency::FIELD => (string) Str::uuid(),
            'allocations' => [
                ['invoice_id' => $invoice->id, 'selected' => '1', 'amount' => '150.00'],
            ],
        ])->assertRedirect(route('operations.financials.accounts-receivable.customer', $customer));

        $receipt = CustomerPaymentReceipt::query()->where('reference', 'QA shop-day today')->sole();
        $expected = \App\Ark\Operations\RepairOrders\RepairOrderPaymentPaidAt::fromDateInput('2026-12-27');

        expect($receipt->recorded_at?->equalTo($expected))->toBeTrue()
            ->and(app(BalanceDueCalculator::class)->forRepairOrder($repairOrder->fresh())->balanceDueCents)->toBe(0);
    } finally {
        Carbon::setTestNow();
    }
});
