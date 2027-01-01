{{--
    The Shop Settings section menu. With no $current it switches sections inside the Shop Settings page
    (Alpine `active` / `setActive`). With $current set, it is shown on a settings page of its own and
    every item is a link, the current one highlighted. Website and Booking Builder are pages of a
    hosting product (ARK Sites, ARK Shop); they appear only where that product registered the route.
--}}
@php
    $current ??= null;
    $productUrl = fn (string $route): ?string => \Illuminate\Support\Facades\Route::has($route) ? route($route) : null;
    $saasProviderSettings = \App\Ark\Platform\SaasProviderConfigurationGate::allowsCommunicationsProviderSettings();
    $hostedShop = \App\Ark\Runtime\HostedRuntime::isHostedProduct();
    $financialChildren = [
        ['tab' => 'labor', 'label' => 'Labor Rates'],
        ['tab' => 'tax', 'label' => 'Tax Rules'],
        ['tab' => 'shop-fees', 'label' => 'Shop Fees'],
        ['tab' => 'deposits', 'label' => 'Deposits'],
        ['tab' => 'parts', 'label' => 'Parts Pricing'],
    ];
    $financialHref = fn (string $tab): string => route('operations.settings.shop.edit', ['section' => 'financial', 'financial-tab' => $tab]);
    // Keys, routes, and permissions are unchanged. Financial Rules expands into its existing destinations.
    $settingsNav = [
        'General' => [
            ['key' => 'general', 'label' => 'Shop Identity'],
            ['key' => 'hours', 'label' => 'Business Hours'],
            ['key' => 'operations', 'label' => 'Appointments & Setup'],
            ['key' => 'service-operations', 'label' => 'Service Operations'],
            ['key' => 'staff', 'label' => 'Staff', 'can' => App\Ark\Runtime\Authorization\ArkCapability::StaffManage->value],
        ],
        'Shop Operations' => [
            ['key' => 'financial', 'label' => 'Financial Rules', 'children' => $financialChildren],
            ['key' => 'vendors', 'label' => 'Vendors', 'href' => route('operations.settings.vendors.index')],
            ['key' => 'estimates', 'label' => 'Documents / Disclaimers'],
        ],
        'Optional Features' => [
            ['key' => 'website', 'label' => 'Website', 'href' => $productUrl('sites.settings.index'), 'hidden' => $productUrl('sites.settings.index') === null, 'can' => App\Ark\Runtime\Authorization\ArkCapability::SettingsManage->value],
            ['key' => 'booking-builder', 'label' => 'Booking Builder', 'href' => $productUrl('booking.builder'), 'hidden' => $productUrl('booking.builder') === null, 'can' => App\Ark\Runtime\Authorization\ArkCapability::SettingsManage->value],
            ['key' => 'booking', 'label' => 'Booking Settings', 'href' => route('operations.settings.booking')],
            ['key' => 'payments', 'label' => 'Payment Methods'],
            ['key' => 'partstech', 'label' => 'Parts Catalogs'],
            ['key' => 'email', 'label' => 'Email', 'hidden' => $hostedShop],
            ['key' => 'communications', 'label' => 'Communications', 'hidden' => ! $saasProviderSettings],
            [
                'key' => 'communication-controls',
                'label' => 'Communication Controls',
                'href' => $productUrl('saas.communication-controls.index'),
                'hidden' => $productUrl('saas.communication-controls.index') === null
                    || ! (bool) config('saas.communication_controls.enabled', false),
                'can' => App\Ark\Runtime\Authorization\ArkCapability::SettingsManage->value,
            ],
        ],
        'Advanced' => [
            ['key' => 'overhead', 'label' => 'Shop Overhead'],
            ['key' => 'excellence', 'label' => 'Owner Targets & Reporting'],
            ['key' => 'workflow', 'label' => 'Workflow Defaults'],
            ['key' => 'printing', 'label' => 'Label Printing'],
            ['key' => 'stations', 'label' => 'Stations & Phones', 'href' => route('operations.shop.communications'), 'hidden' => $hostedShop],
            ['key' => 'portability', 'label' => 'Data portability', 'href' => $productUrl('saas.portability.index'), 'hidden' => $productUrl('saas.portability.index') === null || ! class_exists(\Ark\Saas\Portability\PortabilityStore::class) || ! \Ark\Saas\Portability\PortabilityStore::allowed(auth()->user())],
            ['key' => 'diagnostics', 'label' => 'Run Diagnostics', 'href' => $productUrl('saas.diagnostics.index'), 'hidden' => $productUrl('saas.diagnostics.index') === null || ! class_exists(\Ark\Saas\Diagnostics\DiagnosticAccess::class) || \Ark\Saas\Diagnostics\DiagnosticAccess::scope(auth()->user()) === null],
        ],
    ];
    $settingsNav = array_map(fn (array $items): array => array_values(array_filter(
        $items,
        fn (array $item): bool => ! ($item['hidden'] ?? false) && (! isset($item['can']) || auth()->user()?->can($item['can'])),
    )), $settingsNav);
    $settingsNav = array_filter($settingsNav);
    $linkTo = fn (array $item): string => $item['href'] ?? route('operations.settings.shop.edit', ['section' => $item['key']]);
    $requestedFinancialTab = request()->query('financial-tab');
@endphp

<style>
    .ark-settings-nav .ark-settings-nav__group {
        letter-spacing: .04em;
        font-weight: 600;
    }
    .ark-settings-nav .ark-settings-nav__parent {
        display: flex;
        align-items: center;
        justify-content: space-between;
        width: 100%;
        gap: .5rem;
        font-weight: 600;
    }
    .ark-settings-nav .ark-settings-nav__child {
        padding-left: 1.6rem;
        font-size: .875rem;
    }
    .ark-settings-nav .ark-settings-nav__child.active,
    .ark-settings-nav .list-group-item.active {
        box-shadow: inset 3px 0 var(--tblr-primary, #206bc4);
    }
    @media (max-width: 991.98px) {
        .ark-settings-nav-drawer {
            position: fixed;
            inset: 0;
            z-index: 1040;
        }
        .ark-settings-nav-drawer__backdrop {
            position: absolute;
            inset: 0;
            background: rgb(15 23 42 / .35);
        }
        .ark-settings-nav-drawer__panel {
            position: absolute;
            top: 0;
            left: 0;
            height: 100%;
            width: min(18rem, 92vw);
            overflow: auto;
            background: var(--tblr-bg-surface, #fff);
            box-shadow: 8px 0 24px rgb(15 23 42 / .16);
        }
    }
</style>

<div class="col-12 d-lg-none" @if ($current === null) x-show="active !== 'hub'" @endif>
    @if ($current === null)
        <button type="button" class="btn btn-outline-secondary w-100 mb-2" @click="settingsNavOpen = true" aria-controls="settings-nav-drawer" :aria-expanded="settingsNavOpen.toString()">Settings Menu</button>
    @endif
    <label for="settings-section" class="form-label">Section</label>
    @if ($current === null)
        <select id="settings-section" class="form-select" :value="active === 'financial' ? ('financial:' + financialTab) : active" @change="
            const option = $event.target.selectedOptions[0];
            if (option.dataset.href) { window.location.assign(option.dataset.href); return; }
            if (option.dataset.financialTab) { setFinancialSection(option.dataset.financialTab); return; }
            setActive($event.target.value);
        ">
            @foreach ($settingsNav as $group => $items)
                <optgroup label="{{ $group }}">
                    @foreach ($items as $item)
                        @if (! empty($item['children']))
                            @foreach ($item['children'] as $child)
                                <option value="financial:{{ $child['tab'] }}" data-financial-tab="{{ $child['tab'] }}">{{ $item['label'] }} · {{ $child['label'] }}</option>
                            @endforeach
                        @else
                            <option value="{{ $item['key'] }}" @isset($item['href']) data-href="{{ $item['href'] }}" @endisset>{{ $item['label'] }}</option>
                        @endif
                    @endforeach
                </optgroup>
            @endforeach
        </select>
    @else
        <select id="settings-section" class="form-select" onchange="window.location.assign(this.value)">
            @foreach ($settingsNav as $group => $items)
                <optgroup label="{{ $group }}">
                    @foreach ($items as $item)
                        @if (! empty($item['children']))
                            @foreach ($item['children'] as $child)
                                <option value="{{ $financialHref($child['tab']) }}" @selected($current === 'financial' && $requestedFinancialTab === $child['tab'])>{{ $item['label'] }} · {{ $child['label'] }}</option>
                            @endforeach
                        @else
                            <option value="{{ $linkTo($item) }}" @selected($item['key'] === $current)>{{ $item['label'] }}</option>
                        @endif
                    @endforeach
                </optgroup>
            @endforeach
        </select>
    @endif
</div>
<div class="col-12 col-lg-3 col-xxl-2 d-none d-lg-block" @if ($current === null) x-show="active !== 'hub'" @endif>
    <nav class="card sticky-lg-top ark-settings-nav" style="top: 1rem" aria-label="Shop Settings Sections">
        @include('operations.settings.partials.section-nav-items', [
            'settingsNav' => $settingsNav,
            'current' => $current,
            'linkTo' => $linkTo,
            'financialHref' => $financialHref,
        ])
    </nav>
</div>
@if ($current === null)
    <div class="ark-settings-nav-drawer d-lg-none" id="settings-nav-drawer" x-show="settingsNavOpen" x-cloak @keydown.escape.window="settingsNavOpen = false">
        <div class="ark-settings-nav-drawer__backdrop" @click="settingsNavOpen = false"></div>
        <nav class="ark-settings-nav-drawer__panel ark-settings-nav" aria-label="Shop Settings Sections Menu" @click="if ($event.target.closest('button.list-group-item, a.list-group-item')) settingsNavOpen = false">
            <div class="d-flex justify-content-between align-items-center p-3 border-bottom">
                <div class="fw-semibold">Shop Settings</div>
                <button type="button" class="btn btn-sm btn-outline-secondary" @click="settingsNavOpen = false">Close</button>
            </div>
            @include('operations.settings.partials.section-nav-items', [
                'settingsNav' => $settingsNav,
                'current' => $current,
                'linkTo' => $linkTo,
                'financialHref' => $financialHref,
            ])
        </nav>
    </div>
@endif
