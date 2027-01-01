<x-operations.app title="Shop Dashboard" ui="tabler">
    <x-tabler.page layout="fluid" title="Shop Scoreboard" actions-label="Scoreboard Shortcuts">
        @php
            $shopName = \App\Ark\Operations\Settings\ShopSettings::current()->displayName();
            $periodShortcuts = [
                'today' => 'Day',
                'this_week' => 'Week',
                'this_month' => 'Month',
            ];
        @endphp

        <div class="ark-shop-dashboard" data-ark-scoreboard>
            <header class="ark-shop-dashboard__header">
                <div>
                    <p class="ark-shop-dashboard__shop">{{ $shopName }}</p>
                    <h1 class="ark-shop-dashboard__title">Shop Dashboard</h1>
                </div>
                <div class="ark-shop-dashboard__actions">
                    <a class="btn btn-outline-secondary ark-shop-dashboard__board" href="{{ route('operations.workboard') }}">
                        <x-tabler.icon name="layout-grid" />
                        Shop Board
                    </a>
                    @can(App\Ark\Runtime\Authorization\ArkCapability::RepairOrdersManage->value)
                        <a class="btn btn-primary" href="{{ route('operations.intake.create') }}">
                            <x-tabler.icon name="plus" />
                            Create RO
                        </a>
                    @endcan
                    @can('settings.manage')
                        <a class="btn btn-outline-secondary" href="{{ route('operations.settings.shop.edit', ['section' => 'excellence']) }}">
                            <x-tabler.icon name="settings" />
                            Targets
                        </a>
                    @endcan
                </div>
            </header>

            @include('operations.dashboard.tabs', ['ui' => 'tabler', 'dashboardTabsStyle' => 'underline'])

            <form method="GET" action="{{ route('operations.owner.scoreboard') }}" class="ark-scoreboard-period" data-scoreboard-period-form>
                @if ($focus)
                    <input type="hidden" name="focus" value="{{ $focus }}">
                @endif
                @if ($focus === 'aging')
                    <input type="hidden" name="days" value="{{ $agingDays }}">
                @endif
                <div class="btn-group" role="group" aria-label="Scoreboard period">
                    @foreach ($periodShortcuts as $periodOption => $periodLabel)
                        <a
                            href="{{ route('operations.owner.scoreboard', array_filter(['period' => $periodOption, 'focus' => $focus, 'days' => $focus === 'aging' ? $agingDays : null])) }}"
                            class="btn btn-sm {{ $periodKey === $periodOption ? 'btn-primary' : 'btn-outline-secondary' }}"
                        >{{ $periodLabel }}</a>
                    @endforeach
                </div>
                <label class="form-label mb-0 text-nowrap" for="scoreboard-period">Period</label>
                <select id="scoreboard-period" name="period" class="form-select" onchange="this.form.submit()">
                    @foreach ($snapshot['periods'] as $option)
                        <option value="{{ $option['key'] }}" @selected($option['key'] === $periodKey)>{{ $option['label'] }}</option>
                    @endforeach
                </select>
            </form>

            @include('operations.scoreboard.partials.board', ['ui' => 'tabler'])

            @if ($dashboard)
                <div class="mt-3">
                    @include('operations.dashboard.partials.preserved-financials', ['dashboard' => $dashboard])
                </div>
            @endif

            @if ($drilldown)
                @include('operations.scoreboard.partials.drilldown')
            @endif
        </div>
    </x-tabler.page>
</x-operations.app>
