@props(['title' => null, 'printing' => false, 'ui' => 'tabler', 'documentSurface' => false])

@php
use App\Ark\Operations\Communications\AdvisorCommsPressure;
use App\Ark\Operations\Communications\CommsChannelStripResolver;
use App\Ark\Operations\Communications\CommunicationsNavPressure;
use App\Ark\Operations\Communications\CommsPressureSettings;
use App\Ark\Operations\Staff\StaffNavigation;
use App\Ark\Operations\Telephony\IncomingCallBroadcast;
use App\Ark\Operations\Telephony\TelephonyCallFlowSettings;
use App\Ark\Operations\Workstations\WorkstationPresence;
use App\Ark\Runtime\Authorization\DevRolePretend;

    $accentHtml = auth()->user()?->accentHtmlAttributes() ?? ['data-accent' => 'ark2'];
    $commsPressureSettings = CommsPressureSettings::fromShopSettings();
    $commsAccountabilityEnabled = $commsPressureSettings->attentionGateEnabled();
    // One attention cache key for rail badge + channel strip + Needs You list.
    $previousLastSeen = request()->attributes->get('operations.previous_last_seen_at');
    $previousLastSeenAt = $previousLastSeen instanceof \Illuminate\Support\Carbon
        ? $previousLastSeen
        : (is_string($previousLastSeen) ? \Illuminate\Support\Carbon::parse($previousLastSeen) : null);
    $commsPressure = auth()->user()?->can(App\Ark\Runtime\Authorization\ArkCapability::OperationsAccess->value)
        ? app(AdvisorCommsPressure::class)->resolve(auth()->user(), $previousLastSeenAt)
        : ['count' => 0, 'summary' => [], 'attention_url' => \App\Ark\Operations\Communications\CommunicationsNeedsYou::url(), 'has_live_calls' => false];
    $commsNavPressure = auth()->user()?->can(App\Ark\Runtime\Authorization\ArkCapability::OperationsAccess->value)
        ? app(CommunicationsNavPressure::class)->resolve(auth()->user(), $previousLastSeenAt)
        : ['nav_pressure_count' => 0, 'summary' => [], 'workboard_counts' => []];
    $commsNavCount = (int) ($commsNavPressure['nav_pressure_count'] ?? 0);
    // Primary Communications nav opens All Inbox. Needs attention stays on the pressure bar / badge deep links.
    $navSections = StaffNavigation::sections(
        auth()->user(),
        request(),
        \App\Ark\Operations\Communications\CommunicationsInbox::url(),
    );
    $phoneBar = auth()->user()
        ? StaffNavigation::phoneBar($navSections, $commsNavCount)
        : [];
    $commsNavSummary = is_array($commsNavPressure['summary'] ?? null) ? $commsNavPressure['summary'] : [];
    $commsNavPressureClass = $commsNavCount > 0
        ? match (true) {
            ($commsPressure['has_live_calls'] ?? false) => 'ops-rail-link--pressure-live',
            ($commsNavSummary['since_last_shift_count'] ?? 0) > 0 => 'ops-rail-link--pressure-shift',
            default => 'ops-rail-link--pressure',
        }
        : '';
    $canManageRepairOrders = auth()->user()?->can('repair_orders.manage') ?? false;
    $displayTheme = auth()->user()?->displayTheme()->value ?? 'system';
    $devRolePretendActive = DevRolePretend::isActive();
    $staffFrontDoorUrl = \App\Ark\Operations\Staff\StaffFrontDoor::landingUrl();
    $commsChannelTabs = app(CommsChannelStripResolver::class)->tabsFor(auth()->user(), $previousLastSeenAt);
    $showTopbarCommsStrip = $commsChannelTabs !== [] && ! request()->routeIs('operations.communications.*');
    $workstationPresence = WorkstationPresence::resolve(request());
    $accountMenu = auth()->user() ? StaffNavigation::accountMenu(auth()->user(), $workstationPresence) : [];
    // Authenticated staff pages use the Tabler shell only. Independently branded documents load document.css.
    // See docs/engineering/TABLER.md and docs/engineering/TABLER_LEGACY_ASSET_RETIREMENT.md.
    $usesTabler = true;
    $staffStyles = ['resources/css/staff-behavior.css', 'resources/css/tabler.css'];
    if ($documentSurface) {
        $staffStyles[] = 'resources/css/document.css';
    }
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" @foreach ($accentHtml as $attribute => $value) {{ $attribute }}="{{ $value }}" @endforeach>
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <meta name="ark-ui-tenant-key" content="{{ \App\Ark\Runtime\Preferences\UiPreferenceScope::tenantKey(request()) }}">
        @include('partials.operations.display-theme-boot', ['displayTheme' => $displayTheme])
        @can(App\Ark\Runtime\Authorization\ArkCapability::OperationsAccess->value)
            <meta name="ark-comms-interrupt-url" content="{{ route('operations.comms.interrupts') }}">
            <meta name="ark-staff-presence-heartbeat-url" content="{{ route('operations.staff.presence.heartbeat') }}">
            <meta name="ark-incoming-call-dismiss-url" content="{{ route('operations.telephony.incoming-call.dismiss') }}">
            <meta name="ark-website-lead-interrupt-dismiss-url" content="{{ route('operations.leads.website-interrupt.dismiss') }}">
            <meta name="ark-portal-interrupt-dismiss-url" content="{{ route('operations.portal.customer-activity-interrupt.dismiss') }}">
            <meta name="ark-call-queue-url" content="{{ route('operations.telephony.call-queue') }}">
            <meta name="ark-call-queue-mark-worked-url" content="{{ str_replace('0', '__CALL_SESSION__', route('operations.telephony.call-queue.worked', ['callSession' => 0])) }}">
            <meta name="ark-call-queue-claim-url" content="{{ str_replace('0', '__CALL_SESSION__', route('operations.telephony.calls.claim', ['callSession' => 0])) }}">
            <meta name="ark-telephony-callback-url" content="{{ route('operations.telephony.callback') }}">
            <meta name="ark-comms-mark-read-url" content="{{ str_replace('0', '__CONVERSATION__', route('operations.conversations.read', ['conversation' => 0])) }}">
            <meta name="ark-current-user-id" content="{{ auth()->id() }}">
            <meta name="ark-comms-browser-notifications" content="{{ $commsPressureSettings->browserNotificationsEnabled() ? '1' : '0' }}">
            <meta name="ark-comms-attention-gate-enabled" content="{{ $commsAccountabilityEnabled ? '1' : '0' }}">
            <meta name="ark-owned-popup-timeout-seconds" content="{{ $commsPressureSettings->ownedPopupTimeoutSeconds() }}">
            <meta name="ark-workstation-privacy-active" content="0">
            @if (IncomingCallBroadcast::enabled() && filled(config('broadcasting.connections.reverb.key')))
                <meta name="ark-reverb-app-key" content="{{ config('broadcasting.connections.reverb.key') }}">
            @endif
        @endcan

        <title>{{ \App\Support\Branding\Branding::tabTitle() }}</title>

        @include('partials.branding._favicons')

        @fonts
        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=figtree:400,500,600,700,800&display=swap" rel="stylesheet" />
        @stack('commercial-scripts')
        @include('partials.shop-channel')
        @vite(array_merge($staffStyles, ['resources/js/app.js', 'resources/js/tabler.js']))
    </head>
    <body>
        @if (\App\Ark\Runtime\DemoInstall::isDemo())
            @include('demo.bar')
        @endif
        @include('components.operations.shell.tabler')

        @if ($printing)
            {{-- Print helpers are scripts and hidden print layouts; they inject their visible prompts into Tabler hosts on the page. --}}
            @include('components.operations.print-helpers')
        @endif
    </body>
</html>
