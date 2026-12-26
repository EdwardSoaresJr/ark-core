@php
    $shopName = \App\Ark\Operations\Settings\ShopSettings::current()->displayName();
@endphp

<x-portal.app>
    <section class="customer-panel">
        <p class="text-sm font-semibold uppercase tracking-wide text-slate-500">{{ $shopName }}</p>
        <h1 class="mt-3 text-2xl font-semibold tracking-tight text-slate-950">Online payment is not available</h1>

        <div class="mt-4 space-y-2 text-sm leading-6 text-slate-600">
            @if (! empty($repairOrder?->vehicle))
                <p><span class="font-semibold text-slate-900">{{ $repairOrder->vehicle->display_name }}</span></p>
            @endif
            @if (! empty($repairOrder?->repair_order_id))
                <p>Repair order #{{ $repairOrder->repair_order_id }}</p>
            @endif
            @if (! empty($balanceDue))
                <p class="text-lg font-black text-slate-950">{{ $amountLabel ?? 'Balance due' }}: {{ $balanceDue }}</p>
            @endif
            <p>
                This shop is not accepting card payments through this link right now. No charge was attempted.
                Call or text the shop to arrange payment.
            </p>
        </div>

        <div class="mt-6 flex flex-wrap gap-3">
            @if (! empty($shopPhoneTel))
                <a class="shop-button" href="tel:{{ $shopPhoneTel }}">Call or text {{ $shopPhone ?? $shopPhoneTel }}</a>
            @endif
            <a class="shop-button shop-button--quiet" href="{{ url('/book') }}">Request an appointment</a>
        </div>
    </section>
</x-portal.app>
