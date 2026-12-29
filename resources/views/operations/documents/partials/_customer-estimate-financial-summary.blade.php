@props([
    'summary',
    'variant' => 'portal',
    'financial' => null,
])

@php
    $isPdf = $variant === 'pdf';
    $mode = (string) ($summary['mode'] ?? 'approved_only');
    $sideBySide = (bool) ($summary['show_side_by_side'] ?? false);
    $approved = is_array($summary['approved'] ?? null) ? $summary['approved'] : null;
    $pending = is_array($summary['pending'] ?? null) ? $summary['pending'] : null;
    $showProjected = (bool) ($summary['show_projected'] ?? false);
    $needsAuthorization = filled($summary['needs_authorization'] ?? null);
@endphp

@if ($isPdf)
    <div @class([
        'customer-financial-summary',
        'customer-financial-summary--mixed' => $sideBySide,
        'customer-financial-summary--single' => ! $sideBySide,
    ])>
        @if ($sideBySide)
            <div class="customer-financial-summary__columns">
                @if ($approved)
                    <div class="customer-financial-summary__column">
                        <p class="customer-financial-summary__column-label">{{ $approved['column_label'] ?? 'Approved' }}</p>
                        <x-operations.estimate-totals-breakdown :breakdown="$approved" variant="pdf" />
                    </div>
                @endif
                @if ($pending)
                    <div class="customer-financial-summary__column">
                        <p class="customer-financial-summary__column-label">{{ $pending['column_label'] ?? 'Pending' }}</p>
                        <x-operations.estimate-totals-breakdown :breakdown="$pending" variant="pdf" />
                    </div>
                @endif
            </div>
        @else
            @if ($approved)
                <x-operations.estimate-totals-breakdown :breakdown="$approved" variant="pdf" />
            @elseif ($pending)
                <x-operations.estimate-totals-breakdown :breakdown="$pending" variant="pdf" />
            @endif
        @endif

        @if ($needsAuthorization)
            <div class="totals-row"><span>{{ $summary['needs_authorization_label'] ?? 'Changes awaiting your approval' }}</span><strong>{{ $summary['needs_authorization'] }}</strong></div>
        @endif

        @if ($showProjected)
            <div class="totals-row final"><span>{{ $summary['projected_label'] ?? 'If all pending work is approved' }}</span><span>{{ $summary['projected'] ?? '-' }}</span></div>
        @endif

        @if (is_array($financial))
            @if (($financial['deposits_applied_cents'] ?? 0) > 0)
                <div class="totals-row totals-row--credit"><span>Deposits</span><strong>−{{ $financial['deposits_applied'] }}</strong></div>
            @endif
            @if (($financial['payments_applied_cents'] ?? 0) > 0)
                <div class="totals-row totals-row--credit"><span>Payments</span><strong>−{{ $financial['payments_applied'] }}</strong></div>
            @endif
            @if (($financial['refunds_applied_cents'] ?? 0) > 0)
                <div class="totals-row"><span>Refunds</span><strong>+{{ $financial['refunds_applied'] }}</strong></div>
            @endif
            @if (($financial['credits_applied_cents'] ?? 0) > 0)
                <div class="totals-row totals-row--credit"><span>Store credit</span><strong>−{{ $financial['credits_applied'] }}</strong></div>
            @endif
            @if (($financial['write_offs_cents'] ?? 0) > 0)
                <div class="totals-row totals-row--credit"><span>Write-offs</span><strong>−{{ $financial['write_offs'] }}</strong></div>
            @endif
            @if (! empty($financial['collection_waiver_label']))
                <p class="footer-waiver-note">{{ $financial['collection_waiver_label'] }}</p>
            @endif
            @if (($financial['adjustments_cents'] ?? 0) !== 0)
                <div class="totals-row"><span>Adjustments</span><strong>{{ $financial['adjustments'] }}</strong></div>
            @endif
            @if (($financial['overpaid_cents'] ?? 0) > 0)
                <div class="totals-row final"><span>Credit due to customer</span><span>{{ $financial['overpaid'] }}</span></div>
            @else
                <div class="totals-row final"><span>{{ ! empty($financial['estimate_remaining']) ? 'Estimated remaining' : 'Balance due' }}</span><span>{{ $financial['balance_due'] }}</span></div>
            @endif
        @endif
    </div>
@else
    <div @class([
        'customer-financial-summary',
        'customer-financial-summary--mixed' => $sideBySide,
    ])>
        @if ($sideBySide)
            <div class="customer-financial-summary__columns grid gap-4">
                @if ($approved)
                    <dl class="customer-financial-summary__column space-y-2.5 text-sm">
                        <p class="text-[10px] font-bold uppercase tracking-[0.12em] text-slate-400">{{ $approved['column_label'] ?? 'Approved' }}</p>
                        <x-operations.estimate-totals-breakdown :breakdown="$approved" variant="portal" />
                    </dl>
                @endif
                @if ($pending)
                    <dl class="customer-financial-summary__column space-y-2.5 text-sm">
                        <p class="text-[10px] font-bold uppercase tracking-[0.12em] text-slate-400">{{ $pending['column_label'] ?? 'Pending' }}</p>
                        <x-operations.estimate-totals-breakdown :breakdown="$pending" variant="portal" />
                    </dl>
                @endif
            </div>
        @else
            <dl class="space-y-2.5 text-sm">
                @if ($approved)
                    <x-operations.estimate-totals-breakdown :breakdown="$approved" variant="portal" />
                @elseif ($pending)
                    <x-operations.estimate-totals-breakdown :breakdown="$pending" variant="portal" />
                @endif
            </dl>
        @endif

        @if ($needsAuthorization)
            <div class="mt-3 flex items-center justify-between gap-3 text-sm">
                <dt class="text-slate-600">{{ $summary['needs_authorization_label'] ?? 'Changes awaiting your approval' }}</dt>
                <dd class="font-semibold tabular-nums text-amber-800">{{ $summary['needs_authorization'] }}</dd>
            </div>
        @endif

        @if ($showProjected)
            <div class="portal-estimate-summary__total-row mt-3 flex items-center justify-between gap-3 rounded-lg border border-[#0099cc]/20 bg-[#0099cc]/5 px-3 py-3">
                <dt class="text-sm font-semibold text-slate-800">{{ $summary['projected_label'] ?? 'If all pending work is approved' }}</dt>
                <dd class="text-2xl font-black tabular-nums tracking-tight text-slate-950">{{ $summary['projected'] ?? '-' }}</dd>
            </div>
        @endif

        @if (filled($summary['discount_note'] ?? null))
            <p class="mt-3 text-xs leading-5 text-slate-500">{{ $summary['discount_note'] }}</p>
        @endif
    </div>
@endif
