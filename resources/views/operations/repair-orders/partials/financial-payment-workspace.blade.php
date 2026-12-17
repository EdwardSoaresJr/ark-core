@php
    $captureAttempts = $financial['paymentCaptureAttempts'] ?? [];
    $readiness = app(\App\Ark\Operations\Payments\Capture\PaymentCaptureReadinessProjection::class)->current();
    $ledgerKind = ($financial['paymentWorkspaceMode'] ?? null) === 'invoice' || ($financial['canRecordPayment'] ?? false)
        ? 'payment'
        : 'deposit';
    $canLedger = ($financial['canRecordPayment'] ?? false) || ($financial['canRecordManualDeposit'] ?? false);
    $workspaceLabel = (string) ($financial['paymentWorkspaceLabel'] ?? ($ledgerKind === 'payment' ? 'Pay invoice' : 'Collect deposit / advance'));
    // Suggested/shop policy is the default keypad amount. Hard ceiling remains remaining authorized
    // (or suggested advance when nothing is authorized).
    $suggestedAmount = $ledgerKind === 'payment'
        ? (string) ($financial['collectibleAvailableDecimal'] ?? $financial['settlementBalanceDueDecimal'] ?? $financial['balanceDueDecimal'] ?? '')
        : (string) ($financial['remainingSuggestedDepositDecimal']
            ?? $financial['remainingCollectableDepositDecimal']
            ?? '');
    $maxDepositAmount = $ledgerKind === 'deposit'
        ? (string) ($financial['remainingCollectableDepositDecimal']
            ?? $financial['remainingSuggestedDepositDecimal']
            ?? '')
        : (string) ($financial['collectibleAvailableDecimal'] ?? $financial['settlementBalanceDueDecimal'] ?? $financial['balanceDueDecimal'] ?? '');
    $devices = $readiness['devices'] ?? [];
    $publicConfig = $readiness['public_config'] ?? null;
    $captureReady = (bool) ($readiness['ready'] ?? false);
    $processorChoices = array_values(array_filter(
        $readiness['processor_choices'] ?? [],
        fn ($choice) => is_array($choice) && ($choice['available'] ?? false),
    ));
    $preferredProcessor = $readiness['preferred_processor'] ?? null;
    $preferredProcessorAvailable = collect($processorChoices)->contains(
        fn ($choice) => ($choice['id'] ?? null) === $preferredProcessor,
    );
    $recoveryProcessor = (! $preferredProcessorAvailable && count($processorChoices) === 1)
        ? $processorChoices[0]
        : null;
    if (! $captureReady && is_array($recoveryProcessor) && is_array($recoveryProcessor['public_config'] ?? null)) {
        $publicConfig = $recoveryProcessor['public_config'];
    }
    $collectibleDecimal = $maxDepositAmount !== '' ? $maxDepositAmount : $suggestedAmount;
    $collectibleCents = (int) round(((float) $collectibleDecimal) * 100);
    $cardCollectionReady = ($captureReady || $recoveryProcessor !== null) && $collectibleCents > 0;
    $canManageProcessorPreference = (bool) Auth::user()?->can(\App\Ark\Runtime\Authorization\ArkCapability::SettingsManage->value);
    $processorPublicConfigs = [];
    foreach ($processorChoices as $choice) {
        if (is_array($choice['public_config'] ?? null)) {
            $processorPublicConfigs[(string) $choice['id']] = $choice['public_config'];
        }
    }
    $methodAvailability = \App\Ark\Operations\Payments\Capture\PaymentMethodAvailability::fromReadiness($readiness);
    $supportsTerminal = (bool) ($methodAvailability['terminal']['available'] ?? false);
    $supportsKeyed = (bool) ($methodAvailability['keyed']['available'] ?? false);
    $defaultMethod = $supportsTerminal ? 'terminal' : ($supportsKeyed ? 'keyed' : 'cash');
    $readers = array_values(array_map(
        static fn (array $device): array => [
            'device_ref' => $device['device_ref'],
            'label' => $device['label'],
            'available' => (bool) ($device['ready'] ?? true),
        ],
        $devices,
    ));
    $readerStorageKey = 'ark:payment-reader:'.(\App\Ark\Install\InstallationIdentity::read() ?? request()->getHost());
    $terminalWait = null;
    foreach ($captureAttempts as $attempt) {
        if (($attempt['terminal']['blocks_form'] ?? false) === true) {
            $terminalWait = $attempt;
            break;
        }
    }
    $terminal = $terminalWait['terminal'] ?? null;
    $transactionBound = in_array($terminal['phase'] ?? '', ['presenting', 'waiting', 'processing', 'reconciliation'], true);
    $workspaceOpen = $transactionBound
        || $errors->has('amount')
        || $errors->has('capture')
        || $errors->has('deposit_confirmed')
        || $errors->has('payment_method');
    $manualMethods = \App\Ark\Operations\Financial\ManualPaymentMethods::current();
    $paidDateToday = now()->timezone(config('app.display_timezone'))->toDateString();
    $paidDateTodayLabel = now()->timezone(config('app.display_timezone'))->format('M j, Y');
    $paidOn = old('paid_at');
    $workspaceErrors = collect(['capture', 'amount', 'deposit_confirmed', 'payment_method'])
        ->flatMap(fn (string $key) => $errors->get($key))
        ->filter(fn ($message) => filled($message))
        ->unique()
        ->values();
@endphp

<div
    data-payment-workspace
    data-payment-workspace-suggested="{{ $suggestedAmount }}"
    @if ($maxDepositAmount !== '')
        data-payment-workspace-max="{{ $maxDepositAmount }}"
    @endif
    x-data="arkPaymentCapture({
        workspace: true,
        open: @js($workspaceOpen),
        suggestedAmount: @js($suggestedAmount),
        maxAmount: @js($maxDepositAmount !== '' ? $maxDepositAmount : null),
        publicConfig: @js($publicConfig),
        processorPublicConfigs: @js($processorPublicConfigs),
        collectibleCents: @js($collectibleCents),
        balanceUrl: @js(route('operations.repair-orders.payment-balance.show', $repairOrder)),
        estimateVersion: @js((int) $estimateVersion),
        defaultMethod: @js($defaultMethod),
        readers: @js($readers),
        readerStorageKey: @js($readerStorageKey),
        manualMethods: @js($manualMethods),
        paidDateToday: @js($paidDateToday),
        paidDateTodayLabel: @js($paidDateTodayLabel),
        paidOn: @js(is_string($paidOn) ? $paidOn : ''),
        cardContainerId: 'ark-payment-capture-card-{{ $repairOrder->getKey() }}',
        terminal: @js($terminal),
        methodAvailability: @js($methodAvailability),
        billingCountry: @js($readiness['billing_country'] ?? 'US'),
        hasServerError: @js($workspaceErrors->isNotEmpty()),
    })"
>
    <button
        type="button"
        class="btn btn-primary w-100"
        data-payment-workspace-open
        @click="openWorkspace()"
    >
        {{ $workspaceLabel }}
    </button>

    {{-- ark-payment-capture.js shows and hides this overlay and raises the rail above the page while it is open. --}}
    <div
        x-cloak
        class="ops-workspace-modal"
        data-payment-workspace-modal
        role="dialog"
        aria-modal="true"
        aria-labelledby="payment-workspace-title-{{ $repairOrder->getKey() }}"
        data-payment-workspace-dismiss="{{ $transactionBound ? 'locked' : 'free' }}"
        :data-payment-workspace-dismiss="transactionBound() ? 'locked' : 'free'"
        @keydown.escape.window="requestClose($event)"
        @keydown.window="pressAmountKey($event)"
    >
        <button
            type="button"
            class="ops-workspace-modal__backdrop"
            aria-label="Close"
            @click="requestClose($event)"
        ></button>
        <div class="card shadow-lg position-relative w-100" style="max-width: 44rem; max-height: calc(100dvh - 1rem)" @click.stop>
            <div class="card-header">
                <h2 id="payment-workspace-title-{{ $repairOrder->getKey() }}" class="card-title">{{ $workspaceLabel }}</h2>
                <button type="button" class="btn-close ms-auto" aria-label="Close" x-show="!transactionBound()" @click="requestClose($event)"></button>
            </div>

            {{-- Bootstrap display utilities are !important and would defeat x-show, so shown/hidden blocks wrap their flex layout. --}}
            <div class="card-body d-flex flex-column gap-2 overflow-auto" style="min-height: 0">
                <div
                    class="alert alert-danger mb-0"
                    role="alert"
                    tabindex="-1"
                    data-payment-workspace-error
                    x-show="workspaceErrorVisible()"
                    @if ($workspaceErrors->isEmpty()) x-cloak @endif
                >
                    @foreach ($workspaceErrors as $message)
                        <p class="mb-0 fw-semibold">{{ $message }}</p>
                    @endforeach
                    <p class="mb-0 fw-semibold" x-show="amountExceedsMax()" x-cloak data-payment-workspace-max-error>
                        @if ($ledgerKind === 'payment')
                            Amount exceeds the settlement balance{{ $maxDepositAmount !== '' ? ' ($'.$maxDepositAmount.')' : '' }}.
                        @else
                            Amount exceeds the remaining authorized maximum{{ $maxDepositAmount !== '' ? ' ($'.$maxDepositAmount.')' : '' }}.
                        @endif
                    </p>
                    <p class="mb-0 fw-semibold" x-show="cardError" x-cloak x-text="cardError"></p>
                </div>
                <div
                    data-terminal-payment
                    data-terminal-payment-phase="{{ $terminal['phase'] ?? '' }}"
                    role="status"
                    aria-live="polite"
                    x-show="terminalPhase"
                    x-cloak
                    :data-terminal-payment-phase="terminalPhase"
                >
                    <div class="d-flex flex-column align-items-center gap-3 py-4 text-center">
                    <p class="h3 mb-0" data-terminal-payment-headline x-text="terminalHeadline">{{ $terminal['headline'] ?? '' }}</p>
                    <p class="display-5 fw-bold ark-money mb-0" data-terminal-payment-amount x-text="terminalAmount || amount">{{ $terminal['amount'] ?? '' }}</p>
                    <div class="spinner-border text-primary" style="width: 3.5rem; height: 3.5rem" role="presentation" data-terminal-payment-spinner x-show="terminalSpinning" @unless($terminal['spinning'] ?? false) x-cloak @endunless></div>
                    <p class="fw-medium mb-0" x-show="terminalNote" x-text="terminalNote">{{ $terminal['note'] ?? '' }}</p>
                    <p class="text-secondary mb-0" x-show="terminalDetail" x-text="terminalDetail">{{ $terminal['detail'] ?? '' }}</p>
                    <button
                        type="button"
                        class="btn btn-outline-secondary"
                        data-payment-workspace-cancel
                        @if (filled($terminal['cancel_url'] ?? null)) data-payment-cancel-url="{{ $terminal['cancel_url'] }}" @endif
                        @unless (filled($terminal['cancel_url'] ?? null)) hidden @endunless
                        :disabled="busy || !terminalCancelUrl"
                        @click="cancelTerminal()"
                    >
                        Cancel terminal
                    </button>
                    </div>
                </div>

                <div x-show="!terminalPhase" @if ($terminal) x-cloak @endif>
                <div class="d-flex flex-column gap-2">
                @unless ($terminal)
                    @if ($collectibleCents < 1)
                        <p class="small text-secondary mb-0" data-payment-zero-balance>
                            Nothing is due. Card entry stays closed until a collectible balance returns.
                        </p>
                    @elseif ($recoveryProcessor !== null)
                        <p class="small text-secondary mb-0" data-processor-recovery>{{ $preferredProcessor === 'ark_pay' ? 'ARK Pay' : ($preferredProcessor === 'square' ? 'Square' : 'The preferred card processor') }} is unavailable. {{ $recoveryProcessor['label'] }} is still available for this payment. The shop preference is unchanged until staff save a replacement.</p>
                        @if ($canManageProcessorPreference)
                            <form method="POST" action="{{ route('operations.settings.shop.card-processor.update') }}" data-processor-preference-recovery>
                                @csrf
                                @method('PATCH')
                                <input type="hidden" name="processor" value="{{ $recoveryProcessor['id'] }}">
                                <button type="submit" class="btn btn-outline-primary btn-sm">Use {{ $recoveryProcessor['label'] }} for future payments</button>
                            </form>
                        @endif
                    @elseif (! $captureReady && ($financial['canTakePaymentCapture'] ?? false) && filled($readiness['message'] ?? null))
                        <p class="small text-secondary mb-0" data-card-processing-notice>
                            {{ $readiness['message'] }}
                            @if ($canLedger)
                                Recorded payment methods still work.
                            @endif
                        </p>
                    @endif
                    @foreach ($captureAttempts as $attempt)
                        @if (($attempt['needsReconciliation'] ?? false) && filled($attempt['reconcileUrl'] ?? null))
                            <form method="POST" action="{{ $attempt['reconcileUrl'] }}" class="border rounded p-2" data-payment-reconcile>
                                @csrf
                                <p class="small mb-2">Card capture {{ $attempt['publicId'] }} needs reconciliation. Do not collect this amount again until the processor outcome is confirmed.</p>
                                <button type="submit" class="btn btn-outline-secondary btn-sm">Check processor outcome</button>
                                @can(\App\Ark\Runtime\Authorization\ArkCapability::FinancialManage->value)
                                    <label class="form-label small mt-2">If the processor collected more than is due</label>
                                    <select name="disposition" class="form-select form-select-sm">
                                        <option value="keep_credit">Keep excess as account credit</option>
                                        <option value="refund">Hold excess for refund review</option>
                                    </select>
                                @endcan
                            </form>
                        @endif
                    @endforeach

                    <div>
                        <label class="subheader d-block text-center" for="payment-workspace-amount-{{ $repairOrder->getKey() }}">Amount</label>
                        <div class="d-flex align-items-baseline justify-content-center gap-1">
                            <span class="fs-2 fw-bold">$</span>
                            <input
                                id="payment-workspace-amount-{{ $repairOrder->getKey() }}"
                                class="form-control-plaintext display-6 fw-bold ark-money text-center p-0"
                                data-payment-workspace-amount
                                inputmode="decimal"
                                autocomplete="off"
                                :value="amount"
                                @input="onAmountTyped($event)"
                            >
                        </div>
                    </div>

                    <div class="d-grid gap-1" style="grid-template-columns: repeat(3, minmax(0, 1fr))" data-payment-workspace-keypad>
                        @foreach (['1', '2', '3', '4', '5', '6', '7', '8', '9', '.', '0', 'backspace'] as $key)
                            <button type="button" class="btn btn-outline-secondary py-2 fs-4 fw-bold ark-money" @click="pressAmount(@js($key))">
                                {{ $key === 'backspace' ? 'Delete' : $key }}
                            </button>
                        @endforeach
                    </div>

                    <div class="d-flex flex-wrap gap-2" role="group" aria-label="Payment method">
                        <button
                            type="button"
                            class="btn flex-fill"
                            data-payment-method="terminal"
                            :class="terminalMethodClass()"
                            :aria-pressed="method === 'terminal' && methodAvailability.terminal.available"
                            :aria-disabled="! methodAvailability.terminal.available"
                            @click="selectTerminal()"
                        >Reader</button>
                        <button
                            type="button"
                            class="btn flex-fill"
                            data-payment-method="keyed"
                            :class="keyedMethodClass()"
                            :aria-pressed="method === 'keyed' && methodAvailability.keyed.available"
                            :aria-disabled="! methodAvailability.keyed.available"
                            @click="selectKeyed()"
                        >Keyed card</button>
                        @if ($canLedger)
                            <button type="button" class="btn flex-fill" :class="method === 'cash' ? 'btn-primary' : 'btn-outline-secondary'" :aria-pressed="method === 'cash'" @click="method = 'cash'">Cash</button>
                        @endif
                    </div>

                    @if ($canLedger && $manualMethods !== [])
                        <div class="d-flex flex-wrap gap-2" role="group" aria-label="Other payment methods">
                            @foreach ($manualMethods as $manualMethod)
                                <button type="button" class="btn flex-fill" :class="method === @js($manualMethod['key']) ? 'btn-primary' : 'btn-outline-secondary'" :aria-pressed="method === @js($manualMethod['key'])" @click="method = @js($manualMethod['key'])">{{ $manualMethod['label'] }}</button>
                            @endforeach
                        </div>
                    @endif

                    <div class="d-flex flex-column align-items-center" data-payment-paid-date-picker @click.outside="closePaidDate()">
                        <p class="small text-secondary mb-0" x-show="! isLedgerMethod()" x-cloak data-payment-paid-date-automatic>
                            Payment date: Automatically recorded
                        </p>
                        <button
                            type="button"
                            class="btn btn-link btn-sm"
                            data-payment-paid-date
                            x-show="isLedgerMethod()"
                            @click="togglePaidDate()"
                            :disabled="transactionBound()"
                            :aria-expanded="paidDateOpen"
                        >
                            Payment date <span class="ms-1" x-text="paidDateLabel()">{{ $paidDateTodayLabel }}</span>
                        </button>
                        <div class="card card-sm mt-1" style="width: 16rem" x-show="isLedgerMethod() && paidDateOpen" x-cloak>
                            <div class="card-body p-2">
                                <div class="d-flex align-items-center justify-content-between gap-2 mb-1">
                                    <button type="button" class="btn btn-sm btn-icon btn-ghost-secondary" aria-label="Previous month" @click="shiftCalendar(-1)">
                                        <x-tabler.icon name="arrow-left" />
                                    </button>
                                    <span class="small fw-bold" x-text="calendarTitle()"></span>
                                    <button type="button" class="btn btn-sm btn-icon btn-ghost-secondary" aria-label="Next month" @click="shiftCalendar(1)" :disabled="!canShiftCalendar(1)">
                                        <x-tabler.icon name="arrow-right" />
                                    </button>
                                </div>
                                <div class="d-grid text-center subheader" style="grid-template-columns: repeat(7, minmax(0, 1fr))" aria-hidden="true">
                                    <span>S</span><span>M</span><span>T</span><span>W</span><span>T</span><span>F</span><span>S</span>
                                </div>
                                <div class="d-grid gap-1" style="grid-template-columns: repeat(7, minmax(0, 1fr))">
                                    <template x-for="(cell, index) in calendarCells()" :key="index">
                                        <button
                                            type="button"
                                            class="btn btn-sm px-0"
                                            :class="cell.selected ? 'btn-primary' : 'btn-ghost-secondary'"
                                            :disabled="!cell.inMonth || cell.disabled"
                                            x-text="cell.label"
                                            @click="choosePaidDate(cell.iso)"
                                        ></button>
                                    </template>
                                </div>
                            </div>
                        </div>
                    </div>

                    @if ($cardCollectionReady)
                        <form
                            method="POST"
                            action="{{ route('operations.repair-orders.payment-capture.store', $repairOrder) }}"
                            data-refresh-scope="rail"
                            x-show="method === 'terminal' || method === 'keyed'"
                            @submit.prevent="submitWorkspace($event)"
                        >
                            @csrf
                            <input type="hidden" name="{{ App\Ark\Operations\RepairOrders\RepairOrderConcurrency::FIELD }}" value="{{ $estimateVersion }}">
                            <input type="hidden" name="context_kind" value="{{ $ledgerKind }}">
                            <input type="hidden" name="amount" value="{{ $suggestedAmount }}">
                            <input type="hidden" name="paid_at" value="">
                            <input type="hidden" name="capture_method" x-bind:value="method === 'keyed' ? 'keyed' : 'terminal'">
                            <input type="hidden" name="device_ref" x-bind:value="method === 'terminal' ? deviceRef : ''">
                            <input type="hidden" name="source_token" x-bind:value="sourceToken">
                            @php
                                $showProcessorChoice = count($processorChoices) > 1
                                    || (! $preferredProcessorAvailable && count($processorChoices) === 1);
                                $selectedProcessor = $preferredProcessorAvailable
                                    ? $preferredProcessor
                                    : ($processorChoices[0]['id'] ?? null);
                            @endphp
                            @if ($showProcessorChoice)
                                <label class="d-block mb-2">
                                    <span class="form-label">Card processor for this payment</span>
                                    <select name="processor" class="form-select" data-payment-processor-choice @change="selectProcessor($event.target.value)">
                                        @foreach ($processorChoices as $choice)
                                            <option value="{{ $choice['id'] }}" @selected($selectedProcessor === $choice['id'])>
                                                {{ $choice['label'] }}{{ ! empty($choice['recommended']) ? ' (recommended)' : '' }}
                                            </option>
                                        @endforeach
                                    </select>
                                    <span class="form-hint">This choice applies only to this payment. It does not change the shop preference.</span>
                                </label>
                            @endif
                            @if (app()->environment('local', 'testing') && ($readiness['provider'] ?? null) !== 'square')
                                <input type="hidden" name="stub_scenario" value="{{ request('stub_scenario', 'immediate_success') }}">
                            @endif

                            <template x-if="method === 'terminal'">
                                <label class="d-block">
                                    <span class="form-label">Reader</span>
                                    {{-- The transparent select over the display keeps native keyboard and touch selection; the display adds the device id line. --}}
                                    <span class="form-select position-relative d-block" data-payment-reader-control>
                                        <span class="d-block" aria-hidden="true" data-payment-reader-display>
                                            <span class="d-block text-truncate fw-medium" x-text="readerDisplay().primary">Choose a reader</span>
                                            <span class="d-block text-truncate small text-secondary font-monospace" x-text="readerDisplay().secondary"></span>
                                        </span>
                                        <select class="position-absolute top-0 start-0 w-100 h-100 opacity-0" style="cursor: pointer" x-model="deviceRef" @change="rememberReader()" data-payment-reader-select>
                                        <option value="" :selected="deviceRef === ''">Choose a reader</option>
                                        @foreach ($readers as $reader)
                                            @if ($reader['available'])
                                                <option value="{{ $reader['device_ref'] }}" data-payment-reader-label="{{ $reader['label'] }}">{{ $reader['label'] }}</option>
                                            @else
                                                <option value="{{ $reader['device_ref'] }}" data-payment-reader-label="{{ $reader['label'] }}" disabled>{{ $reader['label'] }} (offline)</option>
                                            @endif
                                        @endforeach
                                        </select>
                                    </span>
                                    <span class="d-block small text-warning" x-text="readerNotice()"></span>
                                </label>
                            </template>

                            <template x-if="method === 'keyed' && publicConfig">
                                <div :id="cardContainerId" class="form-control" style="min-height: 48px"></div>
                            </template>

                            <button
                                type="submit"
                                class="btn btn-primary btn-lg w-100 mt-3"
                                :disabled="busy || !amountCanSubmit() || (method === 'terminal' && !selectedReader())"
                            >
                                <span x-show="method === 'terminal'" x-text="presentToReaderLabel(amount)" data-payment-reader-button>Present to reader</span>
                                <span x-show="method === 'keyed'" x-text="'Take $' + amount">Take payment</span>
                            </button>
                        </form>
                    @endif

                    @if ($canLedger)
                        <form
                            method="POST"
                            action="{{ ($financial['canRecordPayment'] ?? false) ? route('operations.repair-orders.payment.update', $repairOrder) : route('operations.repair-orders.deposit.update', $repairOrder) }}"
                            data-worksheet-continuity
                            data-refresh-scope="rail"
                            x-show="isLedgerMethod()"
                            @submit.prevent="submitWorkspace($event)"
                        >
                            @csrf
                            @method('PATCH')
                            <input type="hidden" name="{{ App\Ark\Operations\RepairOrders\RepairOrderConcurrency::FIELD }}" value="{{ $estimateVersion }}">
                            <input type="hidden" name="{{ App\Ark\Operations\Financial\FinancialSubmissionIntentGate::FIELD }}" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
                            @unless ($financial['canRecordPayment'] ?? false)
                                <input type="hidden" name="deposit_confirmed" value="0">
                            @endunless
                            <input type="hidden" name="amount" value="{{ $suggestedAmount }}">
                            <input type="hidden" name="payment_method" value="cash">
                            <input type="hidden" name="paid_at" value="">

                            <label class="visually-hidden" for="payment-reference-{{ $repairOrder->getKey() }}">Reference</label>
                            <input id="payment-reference-{{ $repairOrder->getKey() }}" name="reference" type="text" value="{{ old('reference') }}" placeholder="Reference / note (optional)" class="form-control mb-2">

                            <button type="submit" class="btn btn-primary btn-lg w-100" :disabled="busy || !amountCanSubmit()">
                                @if ($financial['canRecordPayment'] ?? false)
                                    <span x-text="'Record $' + amount">Record Payment</span>
                                @else
                                    <span x-text="method === 'cash' ? ('Record $' + amount + ' cash') : ('Record $' + amount)">Record deposit in ledger</span>
                                @endif
                            </button>
                        </form>
                    @endif
                @endunless
                </div>
                </div>
            </div>
        </div>

        {{-- Informational / onboarding dialog — never presented as an enabled payment submit. --}}
        <div
            class="ops-workspace-modal"
            style="z-index: 140"
            x-show="availabilityDialogOpen"
            x-cloak
            role="dialog"
            aria-modal="true"
            aria-labelledby="ark-pay-availability-title-{{ $repairOrder->getKey() }}"
            @keydown.escape.window="closeAvailabilityDialog()"
        >
            <button type="button" class="ops-workspace-modal__backdrop" aria-label="Close" @click="closeAvailabilityDialog()"></button>
            <div class="card shadow-lg position-relative mx-3" style="max-width: 28rem; width: 100%" @click.stop>
                <div class="card-header">
                    <h3 id="ark-pay-availability-title-{{ $repairOrder->getKey() }}" class="card-title mb-0" x-text="availabilityDialogTitle">Payment method unavailable</h3>
                    <button type="button" class="btn-close ms-auto" aria-label="Close" @click="closeAvailabilityDialog()"></button>
                </div>
                <div class="card-body d-flex flex-column gap-3">
                    <p class="mb-0" x-text="availabilityDialogBody"></p>
                    <div class="d-flex flex-wrap gap-2 justify-content-end">
                        <button type="button" class="btn btn-outline-secondary" @click="closeAvailabilityDialog()" x-text="availabilityDialogSecondaryLabel">Not now</button>
                        <template x-if="availabilityDialogLearnMoreUrl">
                            <a class="btn btn-outline-primary" :href="availabilityDialogLearnMoreUrl" target="_blank" rel="noopener noreferrer" x-text="availabilityDialogLearnMoreLabel">Learn more</a>
                        </template>
                        <template x-if="availabilityDialogPrimaryUrl">
                            <a class="btn btn-primary" :href="availabilityDialogPrimaryUrl" x-text="availabilityDialogPrimaryLabel">Get started with ARK Pay</a>
                        </template>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
