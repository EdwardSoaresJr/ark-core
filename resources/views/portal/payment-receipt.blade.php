<x-portal.app>
    <section class="customer-panel">
        <p class="text-sm font-semibold uppercase tracking-wide text-slate-500">Payment receipt</p>
        <h1 class="mt-3 text-2xl font-semibold tracking-tight text-slate-950">{{ $amount }} received</h1>
        <div class="mt-4 space-y-2 text-sm leading-6 text-slate-600">
            <p><span class="font-semibold text-slate-900">{{ $repairOrder->vehicle->display_name }}</span></p>
            <p>Repair order #{{ $repairOrder->repair_order_id }}</p>
            <p>Recorded {{ $receipt->recorded_at?->timezone(config('app.timezone'))->format('M j, Y g:i A') }}</p>
            @if (filled($processorLabel ?? null))
                <p>Payment method {{ $processorLabel }}</p>
            @endif
            @if (filled($remainingBalance ?? null))
                <p>Remaining balance {{ $remainingBalance }}</p>
            @endif
            @if (filled($creditDue ?? null))
                <p>Credit due {{ $creditDue }}</p>
            @endif
            @if (filled($receipt->reference))
                <p>Reference {{ $receipt->reference }}</p>
            @endif
        </div>
        @if ($returnToPayment ?? false)
            <p class="mt-6">
                <a href="{{ route('portal.invoice-pay.show', ['token' => $token]) }}" class="text-sm font-semibold text-slate-900 underline">Return to payment</a>
            </p>
        @endif
    </section>
</x-portal.app>
