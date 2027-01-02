@php
    $canManageStaff = auth()->user()?->can(\App\Ark\Runtime\Authorization\ArkCapability::StaffManage->value) ?? false;
    $canOpenIntelligence = auth()->user()?->canAccessOwnerWorkspace() ?? false;
    $communicationsSettings = \App\Ark\Platform\SaasProviderConfigurationGate::allowsCommunicationsProviderSettings();
    $hostedShop = \App\Ark\Runtime\HostedRuntime::isHostedProduct();
    $productUrl = fn (string $route): ?string => \Illuminate\Support\Facades\Route::has($route) ? route($route) : null;

    $hubGroups = [
        [
            'key' => 'shop-setup',
            'title' => 'Shop setup',
            'detail' => 'Core shop information and operations.',
            'tone' => 'teal',
            'icon' => 'building',
            'items' => [
                // Hosted products add their own setup entry here.
                ...($settingsHubExtras ?? []),
                ['label' => 'Business details', 'detail' => 'Shop name, address, contact info, and branding', 'search' => 'business details shop name address contact branding logo identity', 'section' => 'general'],
                ['label' => 'Hours & holidays', 'detail' => 'Business hours, special hours, and holiday closures', 'search' => 'hours holidays business hours closures', 'section' => 'hours'],
                ['label' => 'Bays & equipment', 'detail' => 'Service bays, lifts, and shop equipment', 'search' => 'bays equipment lifts trucks service operations', 'section' => 'service-operations'],
            ],
        ],
        [
            'key' => 'team',
            'title' => 'Team',
            'detail' => 'People, access, and time tracking.',
            'tone' => 'blue',
            'icon' => 'users',
            'items' => array_values(array_filter([
                $canManageStaff ? ['label' => 'Employees', 'detail' => 'Add and manage shop employees', 'search' => 'employees staff team logins', 'section' => 'staff'] : null,
                $canManageStaff ? ['label' => 'Roles & permissions', 'detail' => 'Access levels and what team members can do. Inherited role permissions stay locked.', 'search' => 'roles permissions inherited locked access', 'section' => 'staff'] : null,
                ['label' => 'Time clock', 'detail' => 'Clock in and out, staff time, and corrections', 'search' => 'time clock clock in out', 'href' => route('operations.time-clock.index')],
            ])),
        ],
        [
            'key' => 'repair-orders',
            'title' => 'Repair orders',
            'detail' => 'Pricing, taxes, and payment requirements.',
            'tone' => 'green',
            'icon' => 'receipt',
            'items' => [
                ['label' => 'Labor rates', 'detail' => 'Labor categories, rates, and shop labor settings', 'search' => 'labor rates categories matrix', 'financial' => 'labor'],
                ['label' => 'Parts pricing', 'detail' => 'Parts markups, sources, and pricing rules', 'search' => 'parts pricing markups matrices', 'financial' => 'parts'],
                ['label' => 'Taxes & shop fees', 'detail' => 'Sales tax, environmental fees, and other shop fees', 'search' => 'taxes shop fees sales tax', 'financial' => 'tax'],
                ['label' => 'Deposits', 'detail' => 'Deposit requirements, amounts, and payment options', 'search' => 'deposits payment requirements', 'financial' => 'deposits'],
            ],
        ],
        [
            'key' => 'communications',
            'title' => 'Communications',
            'detail' => 'Customer contact and automated messaging.',
            'tone' => 'orange',
            'icon' => 'message',
            'items' => array_values(array_filter([
                $communicationsSettings
                    ? ['label' => 'Phone system', 'detail' => 'Shop phone number, call routing, and greetings', 'search' => 'phone system voice routing greetings stations', 'section' => 'communications']
                    : ['label' => 'Phone system', 'detail' => 'Shop phone number, call routing, and greetings', 'search' => 'phone system voice routing greetings stations', 'href' => route('operations.shop.communications')],
                ! $hostedShop
                    ? ['label' => 'Text & email', 'detail' => 'Text messaging, email settings, and sender identity', 'search' => 'text email smtp sender', 'section' => 'email']
                    : ($communicationsSettings
                        ? ['label' => 'Text & email', 'detail' => 'Text messaging, email settings, and sender identity', 'search' => 'text email sender', 'section' => 'communications']
                        : null),
                $communicationsSettings
                    ? ['label' => 'Notification templates', 'detail' => 'Message templates for estimates, status, and reminders', 'search' => 'notification templates quick reply messages', 'section' => 'communications']
                    : ['label' => 'Notification templates', 'detail' => 'Message templates for estimates, status, and reminders', 'search' => 'notification templates messages email', 'section' => $hostedShop ? 'estimates' : 'email'],
                $canOpenIntelligence
                    ? ['label' => 'Intelligence', 'detail' => 'Call summaries and customer communication tools', 'search' => 'intelligence call summaries ai', 'href' => route('operations.owner.call-intelligence')]
                    : null,
            ])),
        ],
    ];

    $moreSettings = array_values(array_filter([
        ['label' => 'Appointments & Setup', 'search' => 'appointments setup booking bays', 'section' => 'operations'],
        ['label' => 'Documents / Disclaimers', 'search' => 'documents disclaimers estimates', 'section' => 'estimates'],
        ['label' => 'Shop Fees', 'search' => 'shop fees', 'financial' => 'shop-fees'],
        ['label' => 'Vendors', 'search' => 'vendors', 'href' => route('operations.settings.vendors.index')],
        ['label' => 'Booking Settings', 'search' => 'booking settings', 'href' => route('operations.settings.booking')],
        $productUrl('sites.settings.index') ? ['label' => 'Website', 'search' => 'website', 'href' => $productUrl('sites.settings.index')] : null,
        $productUrl('booking.builder') ? ['label' => 'Booking Builder', 'search' => 'booking builder', 'href' => $productUrl('booking.builder')] : null,
        ['label' => 'Payment Methods', 'search' => 'payment methods', 'section' => 'payments'],
        ['label' => 'Parts Catalogs', 'search' => 'parts catalogs partstech', 'section' => 'partstech'],
        ['label' => 'Shop Overhead', 'search' => 'overhead', 'section' => 'overhead'],
        ['label' => 'Owner Targets & Reporting', 'search' => 'owner targets reporting excellence', 'section' => 'excellence'],
        ['label' => 'Workflow Defaults', 'search' => 'workflow defaults inspections saved work', 'section' => 'workflow'],
        ['label' => 'Label Printing', 'search' => 'label printing printers', 'section' => 'printing'],
        ['label' => 'Runtime Health', 'search' => 'runtime health diagnostics', 'section' => 'runtime-health'],
    ]));
@endphp

<div class="ark-settings-hub" x-show="active === 'hub'" data-settings-hub>
    <header class="ark-settings-hub__header">
        <p class="ark-settings-hub__shop">{{ \App\Ark\Operations\Settings\ShopSettings::current()->displayName() }}</p>
        <h1 class="ark-settings-hub__title-page">Shop settings</h1>
    </header>
    <label class="visually-hidden" for="shop-settings-search">Search shop settings</label>
    <div class="ark-settings-hub__search">
        <input
            id="shop-settings-search"
            type="search"
            class="form-control"
            placeholder="Search shop settings..."
            x-model="settingsQuery"
            autocomplete="off"
        >
    </div>

    <div class="ark-settings-hub__groups">
        @foreach ($hubGroups as $group)
            <section class="card ark-settings-hub__group ark-settings-hub__group--{{ $group['tone'] }}" data-settings-hub-group="{{ $group['key'] }}">
                <div class="card-body">
                    <h2 class="ark-settings-hub__title">
                        <x-tabler.icon :name="$group['icon']" />
                        {{ $group['title'] }}
                    </h2>
                    <p class="ark-settings-hub__detail">{{ $group['detail'] }}</p>
                    <div class="list-group list-group-flush">
                        @foreach ($group['items'] as $item)
                            @php
                                $search = $item['label'].' '.$item['detail'].' '.$item['search'];
                            @endphp
                            @if (isset($item['href']))
                                <a
                                    href="{{ $item['href'] }}"
                                    class="list-group-item list-group-item-action ark-settings-hub__item"
                                    data-settings-hub-item="{{ $item['label'] }}"
                                    x-show="matchesSetting(@js($search))"
                                >
                                    <span>
                                        <span class="ark-settings-hub__item-label">{{ $item['label'] }}</span>
                                        <span class="ark-settings-hub__item-detail">{{ $item['detail'] }}</span>
                                    </span>
                                    <span aria-hidden="true">›</span>
                                </a>
                            @elseif (isset($item['financial']))
                                <button
                                    type="button"
                                    class="list-group-item list-group-item-action ark-settings-hub__item"
                                    data-settings-hub-item="{{ $item['label'] }}"
                                    x-show="matchesSetting(@js($search))"
                                    @click="setFinancialSection(@js($item['financial']))"
                                >
                                    <span>
                                        <span class="ark-settings-hub__item-label">{{ $item['label'] }}</span>
                                        <span class="ark-settings-hub__item-detail">{{ $item['detail'] }}</span>
                                    </span>
                                    <span aria-hidden="true">›</span>
                                </button>
                            @else
                                <button
                                    type="button"
                                    class="list-group-item list-group-item-action ark-settings-hub__item"
                                    data-settings-hub-item="{{ $item['label'] }}"
                                    x-show="matchesSetting(@js($search))"
                                    @click="setActive(@js($item['section']))"
                                >
                                    <span>
                                        <span class="ark-settings-hub__item-label">{{ $item['label'] }}</span>
                                        <span class="ark-settings-hub__item-detail">{{ $item['detail'] }}</span>
                                    </span>
                                    <span aria-hidden="true">›</span>
                                </button>
                            @endif
                        @endforeach
                    </div>
                </div>
            </section>
        @endforeach
    </div>

    <section class="card mt-3" data-settings-hub-more>
        <div class="card-body">
            <h2 class="ark-settings-hub__title">More settings</h2>
            <p class="ark-settings-hub__detail">Every other permitted setting, integration, and existing deep link.</p>
            <div class="ark-settings-hub__more">
                @foreach ($moreSettings as $item)
                    @if (isset($item['href']))
                        <a href="{{ $item['href'] }}" class="btn btn-sm btn-outline-secondary" x-show="matchesSetting(@js($item['label'].' '.$item['search']))">{{ $item['label'] }}</a>
                    @elseif (isset($item['financial']))
                        <button type="button" class="btn btn-sm btn-outline-secondary" x-show="matchesSetting(@js($item['label'].' '.$item['search']))" @click="setFinancialSection(@js($item['financial']))">{{ $item['label'] }}</button>
                    @else
                        <button type="button" class="btn btn-sm btn-outline-secondary" x-show="matchesSetting(@js($item['label'].' '.$item['search']))" @click="setActive(@js($item['section']))">{{ $item['label'] }}</button>
                    @endif
                @endforeach
            </div>
        </div>
    </section>
</div>
