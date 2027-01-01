<x-portal.app>
    @php
        $shopPhone = $snapshot['shop']['phone_display'] ?? $snapshot['shop']['phone'] ?? null;
        $shopPhoneTel = preg_replace('/\D+/', '', (string) ($snapshot['shop']['phone'] ?? $shopPhone ?? ''));
        $concerns = \App\Ark\Operations\RepairOrders\RecommendationPresentation::sortedSnapshotConcerns($snapshot['concerns'] ?? []);
        $totals = $snapshot['totals'] ?? [];
        $financialSummary = \App\Ark\Operations\Financial\CustomerEstimateStatusAwareTotalsPresentation::fromSnapshot($snapshot);
        $totalsBreakdown = is_array($financialSummary['approved'] ?? null)
            ? $financialSummary['approved']
            : (is_array($financialSummary['pending'] ?? null)
                ? $financialSummary['pending']
                : \App\Ark\Operations\Financial\CustomerEstimateTotalsPresentation::fromSnapshotTotals(
                    $totals,
                    data_get($snapshot, 'customer.customer_type') ?? $repairOrder->customer?->customer_type,
                ));
        $approvalForecast = is_array($snapshot['approval_forecast'] ?? null)
            ? $snapshot['approval_forecast']
            : null;
        $mobileTotalLabel = match (true) {
            (bool) ($financialSummary['show_projected'] ?? false) => $financialSummary['projected_label'] ?? 'Projected total',
            filled($totalsBreakdown['total_label'] ?? null) => $totalsBreakdown['total_label'],
            default => 'Total',
        };
        $mobileTotalAmount = match (true) {
            (bool) ($financialSummary['show_projected'] ?? false) => $financialSummary['projected'] ?? ($totalsBreakdown['total'] ?? '-'),
            default => $totalsBreakdown['total'] ?? '-',
        };
        $payingRemaining = (bool) ($payingRemaining ?? false);
        $depositAmountCents = (int) ($portalAuthorization['deposit_amount_cents'] ?? $portalAuthorization['approved_amount_cents'] ?? 0);
        $depositAmountLabel = is_array($portalAuthorization)
            ? ($portalAuthorization['deposit_amount'] ?? $portalAuthorization['approved_amount'] ?? null)
            : null;
        $showDeposit = $depositEnabled
            && is_array($portalAuthorization)
            && $depositAmountCents > 0
            && ! $depositCollected;

        $estimateStep = match (true) {
            $showDeposit => 'pay_deposit',
            is_array($portalAuthorization),
            $latestRecordedApproval && ! $canAuthorize,
            $presentedWorkIsFullyApproved && ! $canAuthorize => 'done',
            $canAuthorize => 'authorize',
            default => 'review',
        };
        $presentedVehicleName = (string) (data_get($snapshot, 'vehicle.display_name') ?: ($repairOrder->vehicle?->display_name ?? 'Vehicle'));
        $approvedConcerns = $concerns->filter(fn ($concern): bool => is_array($concern) && ($concern['disposition'] ?? '') === 'approved');
        $pendingDecisionConcerns = $concerns->filter(fn ($concern): bool => is_array($concern) && ($concern['disposition'] ?? '') === 'recommended');
        $hasApprovedWork = $approvedConcerns->isNotEmpty();
        $decisionHeading = ($canAuthorize && $hasApprovedWork) ? 'Review additional work' : 'Repair estimate';
        $approvedWorkLabel = $approvedConcerns
            ->map(fn ($concern): string => (string) ($concern['customer_title'] ?? $concern['summary'] ?? ''))
            ->filter()
            ->implode(', ');
        $additionalTotalLabel = $pendingDecisionConcerns->isNotEmpty()
            ? ($financialSummary['pending']['total'] ?? $pendingDecisionConcerns->first()['charge_subtotal'] ?? $pendingDecisionConcerns->first()['subtotal'] ?? null)
            : null;
    @endphp

    <section @class([
        'portal-estimate-shell customer-panel customer-panel--flush overflow-hidden',
        'portal-estimate-shell--mobile-bar' => $concerns->isNotEmpty() || $canAuthorize || $showDeposit,
        'portal-estimate-shell--decision' => $canAuthorize,
    ]) data-customer-decision="{{ $canAuthorize ? '1' : '0' }}">
        <div class="portal-estimate-hero border-b border-slate-200/80 px-4 py-6 sm:px-6 lg:px-8 lg:py-7">
            @if ($staffPreview ?? false)
                <div class="portal-estimate-staff-banner mb-5 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-950">
                    <p class="font-semibold">Staff preview</p>
                    <p class="mt-1 text-amber-900/90">This view is not logged as a customer opening the estimate.</p>
                    @if (filled($jobReturnUrl ?? null))
                        <p class="mt-2"><a href="{{ $jobReturnUrl }}" data-job-preview-return>Back to job</a></p>
                    @endif
                    @if (! ($canAuthorize ?? false))
                        <p class="mt-1 text-amber-900/90">The customer cannot approve this preview. Present the current commercial revision before the customer can authorize.</p>
                    @endif
                </div>
            @endif

            <div class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between sm:gap-6">
                <div class="min-w-0">
                    @if ($canAuthorize)
                        <h1 class="text-2xl font-bold tracking-tight text-slate-950 sm:text-[1.75rem] lg:text-[2rem]">{{ $decisionHeading }}</h1>
                        @if (filled($customerFirstName ?? null))
                            <p class="mt-1 text-base font-semibold text-slate-800">Hi {{ $customerFirstName }}</p>
                        @endif
                        <p class="mt-1 text-sm text-slate-600">{{ $presentedVehicleName }} · RO #{{ $repairOrder->repair_order_id }}</p>
                    @else
                        <p class="text-[11px] font-bold uppercase tracking-[0.16em] text-[color:var(--public-link)]">Repair estimate</p>
                        <h1 class="mt-1.5 text-2xl font-bold tracking-tight text-slate-950 sm:text-[1.75rem] lg:text-[2rem]">{{ $presentedVehicleName }}</h1>
                    @endif
                </div>

                @if ($estimatePdfAvailable ?? false)
                    <div class="shrink-0 sm:pt-1">
                        @include('portal.partials._estimate-pdf-actions', ['token' => $token, 'repairOrder' => $repairOrder])
                    </div>
                @endif
            </div>

            <div class="mt-4 flex flex-wrap items-center gap-2">
                <span class="rounded-full border border-slate-200 bg-white px-3 py-1 text-xs font-semibold text-slate-700">
                    RO #{{ $repairOrder->repair_order_id }}
                </span>
                @if (filled($preparedOn))
                    <span class="rounded-full border border-slate-200 bg-white px-3 py-1 text-xs font-semibold text-slate-700">
                        Prepared {{ $preparedOn }}
                    </span>
                @endif
                @if (filled($customerStatusLabel ?? null))
                    @php
                        $statusLower = strtolower($customerStatusLabel);
                        $statusBadgeClass = str_contains($statusLower, 'await')
                            ? 'bg-amber-100 text-amber-900 ring-1 ring-amber-200/80'
                            : (str_contains($statusLower, 'approv')
                                ? 'bg-emerald-100 text-emerald-900 ring-1 ring-emerald-200/80'
                                : 'bg-slate-100 text-slate-700 ring-1 ring-slate-200/80');
                    @endphp
                    <span class="rounded-full px-3 py-1 text-[10px] font-bold uppercase tracking-wide {{ $statusBadgeClass }}">
                        {{ $customerStatusLabel }}
                    </span>
                @endif
            </div>

            <div class="mt-5">
                @include('portal.partials._estimate-step-indicator', [
                    'current' => $estimateStep,
                    'depositEnabled' => $depositEnabled,
                    'payingRemaining' => $payingRemaining,
                ])
            </div>

            @if (! empty($presentationAwaitsShopUpdate ?? false))
                <div class="mt-5 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-950" role="status">
                    <p class="font-semibold">The shop updated this estimate</p>
                    <p class="mt-1">You can review the last presented revision. Approval is available after the shop confirms the current commercial revision.</p>
                </div>
            @endif

            @if (! empty($customerFacingBlocked ?? false))
                <div class="mt-5 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-950" role="alert">
                    <p class="font-semibold">This estimate is being updated by the shop</p>
                    <p class="mt-1">Some recommended work still needs pricing confirmation before you can review or authorize it. Please contact the shop if you need help.</p>
                    {{-- Do not list internal acquisition-cost or readiness details to customers. --}}
                </div>
            @elseif ($canAuthorize)
                @include('portal.partials._estimate-authorize-instructions', [
                    'depositEnabled' => $depositEnabled,
                    'class' => 'mt-5',
                ])
                @if ($hasApprovedWork)
                    <p class="mt-3 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-900" data-already-approved>
                        Your {{ $approvedWorkLabel !== '' ? $approvedWorkLabel : 'approved' }} work is already approved.
                    </p>
                @endif
            @endif

            @if (is_array($portalAuthorization))
                @php
                    $approvedAmountLabel = $portalAuthorization['approved_amount'] ?? null;
                    $vehicleLabel = $presentedVehicleName;
                    $thankYouLead = filled($customerFirstName ?? null)
                        ? 'Thank you, '.$customerFirstName.' -'
                        : 'Thank you -';
                    $justSubmittedIntro = filled($approvedAmountLabel)
                        ? $thankYouLead.' we received your approval for '.$approvedAmountLabel.' in repairs for your '.$vehicleLabel.'.'
                        : $thankYouLead.' we received your approval for your '.$vehicleLabel.'.';
                @endphp
                @include('portal.partials._authorization-record', [
                    'record' => \App\Ark\Operations\Portal\PortalCustomerAuthorizationPresentation::fromSessionFlash($portalAuthorization),
                    'title' => ($authorizationFromSession ?? false) ? 'You’re all set' : 'We have your approval',
                    'intro' => ($authorizationFromSession ?? false)
                        ? $justSubmittedIntro
                        : 'Thanks - your estimate choices are already with us.',
                    'class' => 'mt-6',
                ])
                @if ($showDeposit && filled($depositAmountLabel))
                    @include('portal.partials._estimate-deposit-callout', [
                        'depositAmount' => $depositAmountLabel,
                        'payingRemaining' => $payingRemaining,
                        'class' => 'mt-4',
                    ])
                @endif
                @include('portal.partials._authorization-next-steps', [
                    'shopPhone' => $shopPhone,
                    'showDeposit' => $showDeposit,
                    'depositAmount' => $depositAmountLabel,
                    'payingRemaining' => $payingRemaining,
                ])
            @elseif ($latestRecordedApproval && ! $canAuthorize)
                @include('portal.partials._authorization-record', [
                    'record' => \App\Ark\Operations\Portal\PortalCustomerAuthorizationPresentation::fromApprovalEvent($latestRecordedApproval),
                    'title' => 'We have your approval',
                    'intro' => 'We’ve recorded the work you authorized with your advisor.',
                    'class' => 'mt-6',
                ])
                @if ($showDeposit && filled($depositAmountLabel))
                    @include('portal.partials._estimate-deposit-callout', [
                        'depositAmount' => $depositAmountLabel,
                        'payingRemaining' => $payingRemaining,
                        'class' => 'mt-4',
                    ])
                @endif
                @include('portal.partials._authorization-next-steps', [
                    'shopPhone' => $shopPhone,
                    'showDeposit' => $showDeposit,
                    'depositAmount' => $depositAmountLabel,
                    'payingRemaining' => $payingRemaining,
                ])
            @elseif ($presentedWorkIsFullyApproved && ! $canAuthorize)
                <div class="mt-6 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-900">
                    <p class="font-semibold">Work approved</p>
                    <p class="mt-1">We’ve recorded the work you authorized with your advisor.</p>
                </div>
                @include('portal.partials._authorization-next-steps', [
                    'shopPhone' => $shopPhone,
                    'showDeposit' => $showDeposit,
                    'depositAmount' => $depositAmountLabel,
                    'payingRemaining' => $payingRemaining,
                ])
            @endif

            @if (($approvedWorkAwaitingApproval ?? []) !== [])
                <div class="mt-3 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-950" data-approved-work-awaiting-approval>
                    <p class="font-semibold">Changes waiting for your approval</p>
                    <p class="mt-1">Your advisor added or changed work on repairs you already approved. These changes are not approved yet. Your earlier approval stays on file.</p>
                    <ul class="mt-2 space-y-1">
                        @foreach ($approvedWorkAwaitingApproval as $awaitingLine)
                            <li class="flex items-baseline justify-between gap-3">
                                <span class="min-w-0">{{ $awaitingLine['description'] }}@if ($awaitingLine['is_increase']) <span class="text-amber-800">· price increase</span>@endif</span>
                                <span class="shrink-0 font-semibold tabular-nums">{{ $awaitingLine['is_increase'] ? '+' : '' }}{{ $awaitingLine['amount'] }}</span>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @if (($approvedWorkRemovedSinceApproval ?? []) !== [])
                <div class="mt-3 rounded-lg border border-slate-200 bg-slate-50 px-4 py-3 text-sm text-slate-700" data-approved-work-removed>
                    <p class="font-semibold">Removed after your approval</p>
                    <p class="mt-1">You approved these, and they are no longer on this estimate. You will not be charged for them. Your earlier approval stays on file.</p>
                    <ul class="mt-2 space-y-1">
                        @foreach ($approvedWorkRemovedSinceApproval as $removedLine)
                            <li class="flex items-baseline justify-between gap-3">
                                <span class="min-w-0 line-through">{{ $removedLine['description'] }}</span>
                                <span class="shrink-0 tabular-nums">{{ $removedLine['amount'] }}</span>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @php
                $notice = is_array($paymentNotice ?? null) ? $paymentNotice : null;
                $noticeKind = $notice['kind'] ?? null;
            @endphp
            @if ($noticeKind === 'complete')
                <div class="mt-3 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-900">
                    <p class="font-semibold">{{ $notice['title'] }}</p>
                    @if (filled($notice['body'] ?? null))
                        <p class="mt-1">{{ $notice['body'] }}</p>
                    @endif
                    @if (filled($shopDisplayName ?? null))
                        <p class="mt-2">
                            {{ $shopDisplayName }} has your approval and payment. We’ll take it from here and keep you updated along the way.
                        </p>
                    @endif
                </div>
            @elseif ($noticeKind === 'partial')
                <div class="mt-3 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-900">
                    <p class="font-semibold">{{ $notice['title'] }}</p>
                    @if (filled($notice['body'] ?? null))
                        <p class="mt-1">{{ $notice['body'] }}</p>
                    @endif
                    @if (filled($notice['remaining_line'] ?? null))
                        <p class="mt-2 font-semibold tabular-nums text-emerald-950">{{ $notice['remaining_line'] }}</p>
                    @endif
                </div>
            @elseif ($noticeKind === 'balance_due')
                <p class="mt-3 rounded-lg border border-slate-200 bg-slate-50 px-4 py-3 text-sm font-semibold text-slate-900">
                    {{ $notice['title'] }}
                </p>
            @elseif ($depositCollected)
                <div class="mt-3 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-900">
                    <p class="font-semibold">Payment received</p>
                    <p class="mt-1">Thank you - we received your payment.</p>
                </div>
            @endif

            @if (
                filled($shopHeadline ?? null)
                && (
                    is_array($portalAuthorization)
                    || ($latestRecordedApproval && ! $canAuthorize)
                    || ($presentedWorkIsFullyApproved && ! $canAuthorize)
                    || $noticeKind === 'complete'
                    || $noticeKind === 'partial'
                )
            )
                <p class="mt-4 text-center text-xs leading-5 text-slate-500">
                    <span class="font-semibold text-slate-700">{{ $shopDisplayName }}</span>
                    <span class="mx-1.5 text-slate-300" aria-hidden="true">·</span>
                    {{ $shopHeadline }}
                </p>
            @endif
        </div>

        @if (! empty($customerFacingBlocked ?? false))
            <div class="space-y-4 px-4 py-5 sm:px-6 lg:px-8">
                @include('portal.partials._estimate-visit-context', [
                    'snapshot' => $snapshot,
                    'repairOrder' => $repairOrder,
                ])
                <p class="text-sm text-slate-600">
                    Pricing for recommended work is still being prepared. Totals and authorization will return once the shop finishes updating this estimate.
                </p>
                {{-- Prior locked approvals may still collect deposit without relying on live unresolved totals. --}}
                @if ($showDeposit && is_array($portalAuthorization ?? null))
                    <div class="mt-4">
                        @include('portal.partials._estimate-deposit-panel', [
                            'token' => $token,
                            'portalAuthorization' => $portalAuthorization,
                            'square' => $square,
                            'staffPreview' => $staffPreview ?? false,
                            'payingRemaining' => $payingRemaining,
                        ])
                    </div>
                @endif
            </div>
        @elseif ($concerns->isEmpty())
            <div class="space-y-4 px-4 py-5 sm:px-6 lg:px-8">
                @include('portal.partials._estimate-visit-context', [
                    'snapshot' => $snapshot,
                    'repairOrder' => $repairOrder,
                ])

                <p class="text-sm text-slate-600">
                    {{ filled($snapshot['intake']['concern_summary'] ?? null) ? $snapshot['intake']['concern_summary'] : 'Estimate details are being prepared.' }}
                </p>
            </div>

            <div class="border-t border-slate-100 px-4 py-5 sm:px-6 lg:px-8">
                @include('portal.partials._estimate-summary-panel', [
                    'financialSummary' => $financialSummary,
                ])
            </div>

            @if ($canAuthorize || $showDeposit)
                <div class="border-t border-slate-100 px-4 pb-6 sm:px-6 lg:px-8">
                    @if ($canAuthorize)
                        @include('portal.partials._estimate-authorization-form', [
                            'snapshot' => $snapshot,
                            'pendingConcerns' => $pendingConcerns,
                            'authorizationForm' => $authorizationForm,
                            'authorizationMode' => $authorizationMode,
                            'token' => $token,
                            'customerName' => $customerName,
                            'signatureRequired' => $signatureRequired,
                            'authorizationLanguage' => $authorizationLanguage,
                            'discountNote' => $financialSummary['discount_note'] ?? null,
                            'depositEnabled' => $depositEnabled,
                            'presentationRevisionId' => $presentationRevisionId ?? null,
                            'presentationFingerprint' => $presentationFingerprint ?? null,
                        ])
                    @endif

                    @if ($showDeposit)
                        @include('portal.partials._estimate-deposit-panel', [
                            'token' => $token,
                            'portalAuthorization' => $portalAuthorization,
                            'square' => $square,
                            'staffPreview' => $staffPreview ?? false,
                            'payingRemaining' => $payingRemaining,
                        ])
                    @endif
                </div>
            @endif
        @else
            @if ($canAuthorize)
                <div
                    class="portal-estimate-authorize-shell"
                    x-data="arkPortalEstimateForm({
                        authorization: {
                            concerns: @js($authorizationForm->authorizationConcerns),
                            initialDispositions: @js($authorizationForm->initialDispositions),
                        },
                        signatureRequired: @js($signatureRequired),
                        depositEnabled: @js($depositEnabled),
                    })"
                    @if ($signatureRequired)
                        x-init="init()"
                    @endif
                >
            @endif

            <div class="customer-page-split customer-page-split--portal px-4 py-6 sm:px-6 lg:px-8 lg:py-7">
                <div class="customer-page-split__primary space-y-6">
                    @if ($showDeposit && ! $canAuthorize)
                        @include('portal.partials._estimate-deposit-panel', [
                            'token' => $token,
                            'portalAuthorization' => $portalAuthorization,
                            'square' => $square,
                            'staffPreview' => $staffPreview ?? false,
                            'payingRemaining' => $payingRemaining,
                        ])
                    @endif

                    @include('portal.partials._estimate-visit-context', [
                        'snapshot' => $snapshot,
                        'repairOrder' => $repairOrder,
                    ])

                    <div data-recommended-work>
                        <div class="flex items-end justify-between gap-3">
                            <h2 class="text-[11px] font-bold uppercase tracking-[0.14em] text-slate-500">Recommended Work</h2>
                            <span class="text-xs font-semibold tabular-nums text-slate-500">{{ $concerns->count() }} {{ $concerns->count() === 1 ? 'service' : 'services' }}</span>
                        </div>
                        <div class="mt-4 space-y-3">
                            @foreach ($concerns as $index => $concern)
                                @include('portal.partials._estimate-concern-card', [
                                    'concern' => $concern,
                                    'snapshot' => $snapshot,
                                    'serviceNumber' => $index + 1,
                                    'suppressPendingLabel' => $canAuthorize,
                                    'evidenceByConcern' => $evidenceByConcern ?? [],
                                    'showLineDetails' => $canAuthorize,
                                ])
                            @endforeach
                        </div>

                        @if (($generalEvidence ?? collect())->isNotEmpty())
                            <div class="mt-6">
                                <h3 class="text-[11px] font-bold uppercase tracking-[0.14em] text-slate-500">Additional evidence</h3>
                                @include('operations.evidence.partials.evidence-items', ['items' => $generalEvidence])
                            </div>
                        @endif

                        @if ($canAuthorize && filled($additionalTotalLabel))
                            <div class="mt-4 flex items-center justify-between rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3" data-additional-total>
                                <span class="text-sm font-semibold text-emerald-950">Additional total</span>
                                <span class="text-base font-black tabular-nums text-emerald-950">{{ $additionalTotalLabel }}</span>
                            </div>
                        @endif
                    </div>

                    @if ($canAuthorize)
                        <div class="portal-estimate-summary-mobile md:hidden">
                            <div class="customer-panel portal-estimate-summary-wrap w-full">
                                @include('portal.partials._estimate-summary-panel', [
                                    'financialSummary' => $financialSummary,
                                ])
                            </div>
                        </div>
                    @endif

                    @if ($canAuthorize)
                        <div id="portal-estimate-authorize">
                            @include('portal.partials._estimate-authorization-form', [
                                'snapshot' => $snapshot,
                                'pendingConcerns' => $pendingConcerns,
                                'authorizationForm' => $authorizationForm,
                                'authorizationMode' => $authorizationMode,
                                'token' => $token,
                                'customerName' => $customerName,
                                'signatureRequired' => $signatureRequired,
                                'authorizationLanguage' => $authorizationLanguage,
                                'discountNote' => $financialSummary['discount_note'] ?? null,
                                'alpineScope' => 'root',
                                'depositEnabled' => $depositEnabled,
                                'presentationRevisionId' => $presentationRevisionId ?? null,
                                'presentationFingerprint' => $presentationFingerprint ?? null,
                            ])
                        </div>
                    @endif
                </div>

                <aside @class([
                    'customer-page-split__rail min-w-0 space-y-6 md:self-start',
                    'hidden md:block' => $canAuthorize,
                ])>
                    <div class="customer-panel customer-panel--sticky portal-estimate-summary-wrap">
                        @include('portal.partials._estimate-summary-panel', [
                            'financialSummary' => $financialSummary,
                        ])
                    </div>
                </aside>
            </div>

            @if ($concerns->isNotEmpty() || $canAuthorize || $showDeposit)
                <div class="portal-estimate-mobile-bar lg:hidden" aria-label="{{ $showDeposit ? ($payingRemaining ? 'Pay remaining' : 'Pay deposit') : ($canAuthorize ? 'Approved total' : 'Total') }}">
                    <div class="portal-estimate-mobile-bar__inner flex items-center justify-between gap-4">
                        <div class="min-w-0">
                            @if ($showDeposit && filled($depositAmountLabel))
                                <p class="text-[10px] font-bold uppercase tracking-[0.12em] text-amber-700">{{ $payingRemaining ? 'Remaining balance' : 'Deposit due' }}</p>
                                <p class="text-xl font-black tabular-nums tracking-tight text-slate-950">{{ $depositAmountLabel }}</p>
                            @elseif ($canAuthorize)
                                <p class="text-[10px] font-bold uppercase tracking-[0.12em] text-slate-500">Approved total</p>
                                <p class="text-xl font-black tabular-nums tracking-tight text-slate-950" x-text="approvedTotalLabel()"></p>
                            @else
                                <p class="text-[10px] font-bold uppercase tracking-[0.12em] text-slate-500">{{ $mobileTotalLabel }}</p>
                                <p class="text-xl font-black tabular-nums tracking-tight text-slate-950">{{ $mobileTotalAmount }}</p>
                            @endif
                        </div>
                        @if ($showDeposit && filled($depositAmountLabel))
                            <a
                                href="#portal-estimate-deposit"
                                class="inline-flex min-h-11 shrink-0 items-center justify-center rounded-lg bg-amber-600 px-5 text-sm font-semibold text-white shadow-sm hover:bg-amber-700"
                            >
                                Pay now
                            </a>
                        @elseif ($canAuthorize)
                            <a
                                href="#portal-estimate-authorize"
                                class="inline-flex min-h-11 shrink-0 items-center justify-center rounded-[var(--public-radius-control)] bg-[color:var(--public-brand)] px-5 text-sm font-semibold text-[color:var(--public-on-brand)] shadow-sm hover:bg-[color:var(--public-brand-hover)]"
                            >
                                Approve
                            </a>
                        @endif
                    </div>
                </div>
            @endif

            @if ($canAuthorize)
                </div>
            @endif
        @endif

        <div class="portal-estimate-footer-band border-t border-slate-100 px-4 py-5 sm:px-6 lg:px-8">
            @include('portal.partials._estimate-important-information', [
                'footer' => $snapshot['document_footer'] ?? [],
            ])

            @include('portal.partials.vehicle-records-link', [
                'vehicleRecordsLink' => $vehicleRecordsLink ?? null,
                'vehicleName' => $presentedVehicleName,
            ])

            @include('portal.partials._shop-contact-card', [
                'shopPhone' => $shopPhone,
                'shopPhoneTel' => $shopPhoneTel,
                'class' => 'mt-4',
            ])
        </div>
    </section>
</x-portal.app>
