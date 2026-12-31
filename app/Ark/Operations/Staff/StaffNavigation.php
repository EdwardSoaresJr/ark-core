<?php

namespace App\Ark\Operations\Staff;

use App\Ark\Operations\Business\BusinessWorkspaceAccess;
use App\Ark\Operations\Labor\TechnicianTimeClockProjection;
use App\Ark\Operations\Learn\ArkademyUrls;
use App\Ark\Operations\Scoreboard\ShopOperatingScoreboardAccess;
use App\Ark\Operations\Settings\ShopSettings;
use App\Ark\Operations\Work\WorkQueue;
use App\Ark\Operations\Workstations\WorkstationPresence;
use App\Ark\Runtime\Authorization\ArkCapability;
use App\Ark\Runtime\Authorization\CannedJobCatalogAccess;
use App\Ark\Runtime\Authorization\DevRolePretend;
use App\Ark\Runtime\DemoInstall;
use App\Ark\Runtime\HostedRuntime;
use App\Models\User;
use App\Support\Branding\Branding;
use Illuminate\Http\Request;

/**
 * The staff navigation. The legacy rail and the Tabler sidebar both render these sections, and both account menus
 * render these entries; each shell chooses its own markup and icons.
 */
final class StaffNavigation
{
    /**
     * Sections in display order. Each holds only the items the user may see, and a section with no visible item is
     * left out. `key` names the destination for icons and tests; `icon` is its Tabler icon. The shell supplies the
     * communications destination, which depends on the user's attention queue.
     *
     * @return list<array{label: ?string, items: list<array{key: string, label: string, url: string, icon: string, active: bool, live_count: bool}>}>
     */
    public static function sections(?User $user, Request $request, string $communicationsUrl): array
    {
        $can = fn (ArkCapability $capability): bool => $user?->can($capability->value) ?? false;
        $operates = $can(ArkCapability::OperationsAccess);
        $produces = $can(ArkCapability::ProductionAccess);
        $managesSettings = $can(ArkCapability::SettingsManage);
        $managesCustomers = $can(ArkCapability::CustomersManage);
        $managesDirectory = $can(ArkCapability::DirectoryManage);
        $viewsRepairOrders = $can(ArkCapability::RepairOrdersView);
        $browsesCannedJobs = CannedJobCatalogAccess::canBrowse($user);
        $usesBusinessWorkspace = BusinessWorkspaceAccess::allows($user);
        $usesOwnerWorkspace = $user?->canAccessOwnerWorkspace() ?? false;
        $showsArkademy = ($produces || $operates) && ! DemoInstall::isDemo() && config('ark.arkademy_in_navigation');

        $sections = [
            [
                'label' => null,
                'visible' => $produces || ShopOperatingScoreboardAccess::allows($user),
                'items' => [
                    self::item('dashboard', 'Dashboard', 'dashboard', route('operations.dashboard'), ['operations.dashboard', 'operations.today', 'operations.briefing', 'operations.owner.scoreboard'], true),
                    self::item('time-clock', 'Time Clock', 'clock', route('operations.time-clock.index'), ['operations.time-clock.*'], TechnicianTimeClockProjection::canAccess($user)),
                ],
            ],
            [
                'label' => 'Operations',
                'visible' => $operates || $produces,
                'items' => [
                    self::item('job-board', 'Shop Board', 'layout-grid', route('operations.index'), ['operations.index', 'operations.workboard'], $operates),
                    self::item('workboard', 'Shop Board', 'layout-grid', route('operations.workboard'), ['operations.workboard'], $produces && ! $operates),
                    self::item('work-queues', 'Attention', 'list-check', route('operations.work.queue', WorkQueue::Tasks), ['operations.work.queue'], $operates),
                    self::item('schedule', 'Schedule', 'calendar', route('operations.appointments.index'), ['operations.appointments.*'], $operates && ShopSettings::current()->appointmentsEnabled()),
                    self::item('check-in', 'Check In', 'check', route('operations.intake.create'), ['operations.check-in', 'operations.intake.*'], $can(ArkCapability::RepairOrdersManage)),
                    self::item('communications', 'Communications', 'message', $communicationsUrl, ['operations.communications.*'], $operates, liveCount: true),
                ],
            ],
            [
                'label' => 'Records',
                'visible' => true,
                'items' => [
                    self::item('repair-orders', 'Repair Orders', 'file-text', route('operations.repair-orders.index'), ['operations.repair-orders.*'], $viewsRepairOrders),
                    self::item('canned-jobs', 'Canned Jobs', 'list-check', route('operations.canned-jobs.index'), ['operations.canned-jobs.*'], $browsesCannedJobs),
                    self::item('vehicles', 'Vehicles', 'car', route('operations.vehicles.search'), ['operations.vehicles.*'], $managesCustomers),
                    self::item('customers', 'Customers', 'users', route('operations.customers.search'), ['operations.customers.*'], $managesCustomers),
                    self::item('contacts', 'Contacts', 'address-book', route('operations.directory.index'), ['operations.directory.*'], $managesDirectory),
                ],
            ],
            [
                'label' => 'Financials',
                'visible' => $can(ArkCapability::FinancialView),
                'items' => [
                    self::item('accounts-receivable', 'Accounts Receivable', 'receipt', route('operations.financials.accounts-receivable.index'), ['operations.financials.accounts-receivable.*'], $can(ArkCapability::FinancialView)),
                ],
            ],
            [
                'label' => 'Business',
                'visible' => $usesBusinessWorkspace || $managesSettings,
                'items' => [
                    self::item('cockpit', 'Cockpit', 'gauge', route('operations.business'), ['operations.business'], $usesBusinessWorkspace),
                    self::item('reports', 'Reports', 'chart-bar', route('operations.reports.index'), ['operations.reports.*'], $can(ArkCapability::FinancialView)),
                    self::item('day-review', 'Day Review', 'calendar-stats', route('operations.owner.day-review'), ['operations.owner.day-review', 'operations.owner.bookend'], $usesOwnerWorkspace),
                    self::item('tech-production', 'Tech Production', 'tool', route('operations.owner.technician-production.index'), ['operations.owner.technician-production.*'], $usesOwnerWorkspace),
                ],
            ],
            [
                'label' => 'System',
                'visible' => true,
                'items' => [
                    self::item('learn', Branding::learnName(), 'school', ArkademyUrls::staffNavUrl(), ['operations.learn.*'], $showsArkademy),
                    self::item(
                        'stations',
                        'Stations & Phones',
                        'device-desktop',
                        route('operations.shop.communications'),
                        ['operations.shop.*'],
                        $managesSettings && ! HostedRuntime::isHostedProduct(),
                    ),
                    self::item('settings', 'Settings', 'settings', route('operations.settings.shop.edit'), ['operations.settings.*'], $managesSettings),
                ],
            ],
        ];

        $visible = [];

        foreach ($sections as $section) {
            if (! $section['visible']) {
                continue;
            }

            $items = [];

            foreach ($section['items'] as $item) {
                if ($item['visible']) {
                    $items[] = [
                        'key' => $item['key'],
                        'label' => $item['label'],
                        'url' => $item['url'],
                        'icon' => $item['icon'],
                        'active' => $request->routeIs(...$item['patterns']),
                        'live_count' => $item['live_count'],
                    ];
                }
            }

            if ($items !== []) {
                $visible[] = ['label' => $section['label'], 'items' => $items];
            }
        }

        return app(StaffNavigationAugmentor::class)->augment($visible, $user, $request);
    }

    /**
     * Phone bar destinations taken from the same visible staff navigation. More is always present and opens that menu.
     *
     * @param  list<array{label: ?string, items: list<array{key: string, label: string, url: string, icon: string, active: bool, live_count: bool}>}>  $sections
     * @return list<array{key: string, label: string, url: ?string, icon: string, active: bool, count: int, menu: bool}>
     */
    public static function phoneBar(array $sections, int $inboxCount): array
    {
        $byKey = [];

        foreach ($sections as $section) {
            foreach ($section['items'] as $item) {
                $byKey[$item['key']] = $item;
            }
        }

        $items = [];

        if (isset($byKey['dashboard'])) {
            $items[] = self::phoneItem('dashboard', 'Dashboard', 'dashboard', $byKey['dashboard']);
        }

        $board = $byKey['job-board'] ?? $byKey['workboard'] ?? null;

        if ($board !== null) {
            $items[] = self::phoneItem('shop-board', 'Shop Board', 'car', $board);
        }

        if (isset($byKey['schedule'])) {
            $items[] = self::phoneItem('schedule', 'Schedule', 'calendar', $byKey['schedule']);
        }

        if (isset($byKey['communications'])) {
            $messages = self::phoneItem('messages', 'Inbox', 'mail', $byKey['communications']);
            $messages['count'] = max(0, $inboxCount);
            $items[] = $messages;
        }

        $primaryActive = false;

        foreach ($items as $item) {
            if ($item['active']) {
                $primaryActive = true;
                break;
            }
        }

        $items[] = [
            'key' => 'more',
            'label' => 'More',
            'url' => null,
            'icon' => 'dots',
            'active' => ! $primaryActive,
            'count' => 0,
            'menu' => true,
        ];

        return $items;
    }

    /**
     * @param  array{url: string, active: bool}  $source
     * @return array{key: string, label: string, url: string, icon: string, active: bool, count: int, menu: bool}
     */
    private static function phoneItem(string $key, string $label, string $icon, array $source): array
    {
        return [
            'key' => $key,
            'label' => $label,
            'url' => $source['url'],
            'icon' => $icon,
            'active' => $source['active'],
            'count' => 0,
            'menu' => false,
        ];
    }

    /**
     * Account menu entries in display order. `kind` tells the shell how to render the entry: a link (`url`), a form
     * that posts to `url`, or a client action handled by the shell's scripts.
     *
     * @return list<array{key: string, kind: 'link'|'post'|'action', label: string, url?: string, alternate_label?: string}>
     */
    public static function accountMenu(User $user, WorkstationPresence $presence): array
    {
        $entries = [];

        if ($presence->workstation !== null) {
            $entries[] = ['key' => 'switch-station', 'kind' => 'action', 'label' => 'Switch Station'];
        }

        if ($user->hasOperatorPin()) {
            $entries[] = ['key' => 'change-pin', 'kind' => 'action', 'label' => 'Change Station PIN', 'url' => route('profile.edit', ['tab' => 'workstation-pin'])];
        }

        $entries[] = ['key' => 'profile', 'kind' => 'link', 'label' => 'Profile', 'url' => route('profile.edit')];
        $entries[] = ['key' => 'theme', 'kind' => 'action', 'label' => 'Dark Mode', 'alternate_label' => 'Light Mode'];

        if (DevRolePretend::switcherVisible($user)) {
            $entries[] = DevRolePretend::isActive()
                ? ['key' => 'dev-role', 'kind' => 'post', 'label' => 'Return to Admin Access', 'url' => route('dev-role-pretend.clear')]
                : ['key' => 'dev-role', 'kind' => 'post', 'label' => 'Test as Technician', 'url' => route('dev-role-pretend.technician')];
        }

        $entries[] = ['key' => 'sign-out', 'kind' => 'post', 'label' => 'Sign Out', 'url' => route('logout')];

        return $entries;
    }

    /**
     * @param  list<string>  $patterns
     * @return array{key: string, label: string, url: string, icon: string, patterns: list<string>, live_count: bool, visible: bool}
     */
    private static function item(string $key, string $label, string $icon, string $url, array $patterns, bool $visible, bool $liveCount = false): array
    {
        return [
            'key' => $key,
            'label' => $label,
            'url' => $url,
            'icon' => $icon,
            'patterns' => $patterns,
            'live_count' => $liveCount,
            'visible' => $visible,
        ];
    }
}
