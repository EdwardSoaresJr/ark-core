@php
    $shopName = \App\Ark\Operations\Settings\ShopSettings::current()->displayName();
@endphp
<header class="ark-customer-header" data-customer-header>
    <div class="ark-customer-header__copy">
        <a href="{{ route('operations.customers.search') }}" class="ark-customer-header__back">
            <x-tabler.icon name="arrow-left" />
            Customers
        </a>
        <p class="ark-customer-header__shop">{{ $shopName }}</p>
        <h1 class="ark-customer-header__title">{{ $customer->name }}</h1>
    </div>
    @can(App\Ark\Runtime\Authorization\ArkCapability::CustomersManage->value)
        <div class="ark-customer-header__actions">
            @if ($hubCallHref)
                <a href="{{ $hubCallHref }}" class="btn btn-outline-secondary">
                    <x-tabler.icon name="phone" />
                    Call
                </a>
            @endif
            @if (filled($customer->phone))
                <a href="{{ $hubTextHref }}" class="btn btn-outline-secondary">
                    <x-tabler.icon name="message" />
                    Text
                </a>
            @endif
            @if (\App\Ark\Operations\OperationsFeatures::appointmentsEnabled())
                <a
                    href="{{ \App\Ark\Operations\Appointments\ScheduleUrl::to(array_filter([
                        'customer' => $customer->id,
                        'vehicle' => request()->integer('vehicle') ?: null,
                    ])) }}"
                    class="btn btn-outline-secondary"
                >
                    <x-tabler.icon name="calendar" />
                    Schedule
                </a>
            @endif
            <button
                type="button"
                class="btn btn-outline-secondary"
                x-on:click="window.dispatchEvent(new CustomEvent('ark-workspace-modal-open', { detail: { task: 'hub-customer', invokeEl: $event.currentTarget } }))"
            >
                <x-tabler.icon name="pencil" />
                Edit
            </button>
            <a href="{{ route('operations.intake.create', ['customer_id' => $customer->id]) }}" class="btn btn-primary">
                <x-tabler.icon name="plus" />
                Create RO
            </a>
        </div>
    @endcan
</header>
