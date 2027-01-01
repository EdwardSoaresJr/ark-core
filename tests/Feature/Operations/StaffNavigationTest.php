<?php

use App\Ark\Operations\Learn\ArkademyUrls;
use App\Ark\Operations\Settings\ShopSettings;
use App\Ark\Operations\Staff\NullStaffNavigationAugmentor;
use App\Ark\Operations\Staff\StaffNavigation;
use App\Ark\Operations\Staff\StaffNavigationAugmentor;
use App\Ark\Operations\Workstations\WorkstationPresence;
use App\Ark\Runtime\Authorization\ArkRole;
use App\Models\User;
use Database\Seeders\ArkAuthorizationSeeder;
use Illuminate\Foundation\Vite;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\HtmlString;

beforeEach(function (): void {
    $this->seed(ArkAuthorizationSeeder::class);
    ShopSettings::current()->update(['appointments_enabled' => true]);
    ShopSettings::forgetCurrent();
    session([WorkstationPresence::SESSION_BIND_DISMISSED => true]);

    $this->app->instance(Vite::class, new class extends Vite
    {
        public function __invoke($entrypoints, $buildDirectory = null)
        {
            return new HtmlString('');
        }
    });
});

/**
 * @return array<string, list<string>>
 */
function navigationKeys(?User $user, ?Request $request = null): array
{
    $keys = [];

    foreach (StaffNavigation::sections($user, $request ?? request(), 'https://shop.test/attention') as $section) {
        $keys[$section['label'] ?? ''] = array_column($section['items'], 'key');
    }

    return $keys;
}

function requestFor(string $url): Request
{
    $request = Request::create($url);
    $request->setRouteResolver(fn () => app('router')->getRoutes()->match($request));

    return $request;
}

/**
 * Section labels and [url, label] pairs in the order a shell renders them.
 *
 * @return list<string|array{0: string, 1: string}>
 */
function renderedNavigation(string $html, string $start, string $end, string $sectionPattern, string $itemPattern): array
{
    $from = strpos($html, $start);
    expect($from)->not->toBeFalse();
    $nav = substr($html, $from, strpos($html, $end, $from) - $from);

    preg_match_all("/{$sectionPattern}|{$itemPattern}/s", $nav, $matches, PREG_SET_ORDER);

    return array_map(
        fn (array $match): string|array => ($match['section'] ?? '') !== ''
            ? html_entity_decode($match['section'])
            : [html_entity_decode($match['url']), html_entity_decode(trim(strip_tags($match['label'])))],
        $matches,
    );
}

/**
 * @return list<string|array{0: string, 1: string}>
 */
function modelNavigation(User $user, string $communicationsUrl): array
{
    $expected = [];

    foreach (StaffNavigation::sections($user, request(), $communicationsUrl) as $section) {
        if ($section['label'] !== null) {
            $expected[] = $section['label'];
        }

        foreach ($section['items'] as $item) {
            $expected[] = [$item['url'], $item['label']];
        }
    }

    return $expected;
}

test('each role sees its destinations in order', function (callable $makeUser, array $expected): void {
    expect(navigationKeys($makeUser()))->toBe($expected);
})->with([
    'admin' => [fn () => User::factory()->create()->assignRole(ArkRole::Admin->value), [
        '' => ['dashboard', 'time-clock'],
        'Operations' => ['job-board', 'work-queues', 'schedule', 'check-in', 'communications'],
        'Records' => ['repair-orders', 'canned-jobs', 'vehicles', 'customers', 'contacts'],
        'Financials' => ['accounts-receivable'],
        'Business' => ['cockpit', 'reports', 'day-review', 'tech-production'],
        'System' => ['stations', 'settings'],
    ]],
    'advisor' => [fn () => User::factory()->create()->assignRole(ArkRole::Advisor->value), [
        '' => ['dashboard', 'time-clock'],
        'Operations' => ['job-board', 'work-queues', 'schedule', 'check-in', 'communications'],
        'Records' => ['repair-orders', 'canned-jobs', 'vehicles', 'customers', 'contacts'],
        'Financials' => ['accounts-receivable'],
        'Business' => ['cockpit', 'reports'],
    ]],
    'technician' => [fn () => User::factory()->create()->assignRole(ArkRole::Technician->value), [
        '' => ['dashboard', 'time-clock'],
        'Operations' => ['workboard'],
        'Records' => ['repair-orders'],
    ]],
    'customer' => [fn () => User::factory()->create()->assignRole(ArkRole::Customer->value), []],
    'production access only' => [fn () => User::factory()->create()->givePermissionTo('production.access'), [
        '' => ['dashboard'],
        'Operations' => ['workboard'],
    ]],
    'scoreboard only' => [fn () => User::factory()->create()->givePermissionTo('scoreboard.operational.view'), [
        '' => ['dashboard'],
    ]],
    'repair order viewer only' => [fn () => User::factory()->create()->givePermissionTo('repair_orders.view'), [
        'Records' => ['repair-orders'],
    ]],
    'signed out' => [fn () => null, []],
]);

test('ARKademy is listed for staff only when navigation is configured to show it', function (): void {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $technician = User::factory()->create()->assignRole(ArkRole::Technician->value);

    expect(navigationKeys($advisor))->not->toHaveKey('System')
        ->and(navigationKeys($technician))->not->toHaveKey('System');

    config(['ark.arkademy_in_navigation' => true]);

    expect(navigationKeys($advisor)['System'])->toBe(['learn'])
        ->and(navigationKeys($technician)['System'])->toBe(['learn']);

    $this->actingAs($advisor)->followingRedirects()->get(route('operations.learn.index'))->assertOk();
});

test('a section with no destination for the user is left out of both shells', function (): void {
    $user = User::factory()->create()->givePermissionTo('settings.manage');
    $this->actingAs($user);

    expect(navigationKeys($user))->toBe(['System' => ['stations', 'settings']]);

    expect(Blade::render('<x-operations.app ui="tabler">body</x-operations.app>'))
        ->toContain('<div class="nav-section-title">System</div>')
        ->not->toContain('<div class="nav-section-title">Business</div>');
});

test('schedule follows the appointments setting', function (): void {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    ShopSettings::current()->update(['appointments_enabled' => false]);
    ShopSettings::forgetCurrent();

    expect(navigationKeys($advisor)['Operations'])->toBe(['job-board', 'work-queues', 'check-in', 'communications']);
});

test('the destination for the current route is the only active one', function (string $url, string $activeKey): void {
    $admin = User::factory()->create()->assignRole(ArkRole::Admin->value);

    $active = [];
    foreach (StaffNavigation::sections($admin, requestFor($url), 'https://shop.test/attention') as $section) {
        foreach ($section['items'] as $item) {
            if ($item['active']) {
                $active[] = $item['key'];
            }
        }
    }

    expect($active)->toBe([$activeKey]);
})->with([
    'today' => [fn () => route('operations.today'), 'dashboard'],
    'workboard' => [fn () => route('operations.workboard'), 'job-board'],
    'appointment list' => [fn () => route('operations.appointments.index'), 'schedule'],
    'work queue' => [fn () => route('operations.work.queue', 'decisions'), 'work-queues'],
    'repair order list' => [fn () => route('operations.repair-orders.index'), 'repair-orders'],
    'customer hub' => [fn () => route('operations.customers.show', 1), 'customers'],
    'vehicle search' => [fn () => route('operations.vehicles.search'), 'vehicles'],
    'bookend' => [fn () => route('operations.owner.bookend'), 'day-review'],
    'settings' => [fn () => route('operations.settings.shop.edit'), 'settings'],
]);

test('both shells render exactly the shared sections', function (callable $makeUser): void {
    $user = $makeUser();
    $this->actingAs($user);
    $tablerHtml = Blade::render('<x-operations.app ui="tabler">body</x-operations.app>');
    preg_match('/href="([^"]+)"[^>]*data-ops-comms-nav-link/', $tablerHtml, $communications);
    $expected = modelNavigation($user, html_entity_decode($communications[1] ?? ''));

    $tabler = renderedNavigation(
        $tablerHtml,
        'id="ark-sidebar-menu"',
        '</ul>',
        '<div class="nav-section-title">(?<section>[^<]+)<\/div>',
        '<a\s+href="(?<url>[^"]+)"\s+class="nav-link".*?<span class="nav-link-title">(?<label>[^<]+)<\/span>',
    );

    expect($expected)->not->toBeEmpty()
        ->and($tabler)->toBe($expected)
        ->and($tablerHtml)->not->toContain('ops-rail-nav');
})->with([
    'admin' => fn () => User::factory()->create()->assignRole(ArkRole::Admin->value),
    'advisor' => fn () => User::factory()->create()->assignRole(ArkRole::Advisor->value),
    'technician' => fn () => User::factory()->create()->assignRole(ArkRole::Technician->value),
    'production access only' => fn () => User::factory()->create()->givePermissionTo('production.access'),
    'advisor with settings' => fn () => User::factory()->create()->assignRole(ArkRole::Advisor->value)->givePermissionTo('settings.manage'),
]);

test('each shell marks the current destination', function (): void {
    config(['ark.arkademy_in_navigation' => true]);
    $admin = User::factory()->create()->assignRole(ArkRole::Admin->value);

    $this->actingAs($admin)
        ->followingRedirects()
        ->get(route('operations.learn.index'))
        ->assertOk()
        ->assertSee('href="'.ArkademyUrls::staffNavUrl().'"', false)
        ->assertSee('aria-current="page"', false);

    $this->actingAs($admin)
        ->get(route('operations.customers.search'))
        ->assertOk()
        ->assertSeeInOrder(['<li class="nav-item active">', 'href="'.route('operations.customers.search').'"', 'aria-current="page"'], false);
});

test('every destination has a Tabler sidebar icon', function (): void {
    config(['ark.arkademy_in_navigation' => true]);

    $admin = User::factory()->create()->assignRole(ArkRole::Admin->value);
    $this->actingAs($admin);

    $keys = collect(navigationKeys($admin))->flatten()->unique();

    expect($keys)->not->toBeEmpty();

    $html = Blade::render('<x-operations.app ui="tabler">body</x-operations.app>');

    foreach (StaffNavigation::sections($admin, request(), 'https://shop.test/attention') as $section) {
        foreach ($section['items'] as $item) {
            expect($item['icon'] ?? null)->not->toBeEmpty();
            expect($html)->toContain('nav-link-icon');
        }
    }
});

test('both account menus render the shared entries', function (): void {
    $admin = User::factory()->create(['is_master_admin' => true])->assignRole(ArkRole::Admin->value);
    $admin->setOperatorPin('4821');
    $admin->save();
    $this->actingAs($admin);

    $entries = StaffNavigation::accountMenu($admin, WorkstationPresence::resolve(request()));

    expect(array_column($entries, 'key'))->toBe(['change-pin', 'profile', 'theme', 'dev-role', 'sign-out']);

    foreach (['<x-operations.app ui="tabler">body</x-operations.app>'] as $shell) {
        $html = Blade::render($shell);

        expect($html)
            ->toContain('data-profile-pin-url="'.route('profile.edit', ['tab' => 'workstation-pin']).'"')
            ->toContain('href="'.route('profile.edit').'"')
            ->toContain('window.arkToggleTheme()')
            ->toContain('action="'.route('dev-role-pretend.technician').'"')
            ->toContain('action="'.route('logout').'"')
            ->not->toContain('data-ark-workstation-switch');
    }
});

test('standalone Core uses the null navigation augmentor by default', function (): void {
    expect(app(StaffNavigationAugmentor::class))
        ->toBeInstanceOf(NullStaffNavigationAugmentor::class);

    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);

    expect(navigationKeys($advisor)['Operations'])->toBe(['job-board', 'work-queues', 'schedule', 'check-in', 'communications']);
});

test('a request-scoped augmentor can insert destinations without Core learning their meaning', function (): void {
    $this->app->scoped(
        StaffNavigationAugmentor::class,
        fn (): StaffNavigationAugmentor => new class implements StaffNavigationAugmentor
        {
            public function augment(array $sections, ?User $user, Request $request): array
            {
                foreach ($sections as &$section) {
                    if (($section['label'] ?? null) !== 'Operations') {
                        continue;
                    }

                    $items = [];
                    foreach ($section['items'] as $item) {
                        $items[] = $item;
                        if ($item['key'] === 'schedule') {
                            $items[] = [
                                'key' => 'my-day',
                                'label' => 'My Day',
                                'url' => 'https://shop.test/app/my-day',
                                'icon' => 'calendar-event',
                                'active' => false,
                                'live_count' => false,
                            ];
                        }
                    }
                    $section['items'] = $items;
                }
                unset($section);

                return $sections;
            }
        },
    );

    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);

    expect(navigationKeys($advisor)['Operations'])
        ->toBe(['job-board', 'work-queues', 'schedule', 'my-day', 'check-in', 'communications']);
});

test('advisors and technicians see the repair order board under one name', function (): void {
    $labels = function (User $user): array {
        $found = [];
        foreach (StaffNavigation::sections($user, request(), 'https://shop.test/attention') as $section) {
            foreach ($section['items'] as $item) {
                $found[$item['key']] = $item['label'];
            }
        }

        return $found;
    };

    $advisor = $labels(User::factory()->create()->assignRole(ArkRole::Advisor->value));
    $technician = $labels(User::factory()->create()->assignRole(ArkRole::Technician->value));

    expect($advisor['job-board'])->toBe('Shop Board')
        ->and($technician['workboard'])->toBe('Shop Board')
        ->and($technician)->not->toHaveKey('work-queues')
        ->and($advisor['work-queues'])->toBe('Attention');
});

test('the phone bar keeps permitted destinations and the inbox count', function (): void {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $technician = User::factory()->create()->assignRole(ArkRole::Technician->value);

    $advisorBar = StaffNavigation::phoneBar(
        StaffNavigation::sections($advisor, requestFor(route('operations.today')), 'https://shop.test/inbox'),
        5,
    );
    $technicianBar = StaffNavigation::phoneBar(
        StaffNavigation::sections($technician, requestFor(route('operations.settings.shop.edit')), 'https://shop.test/inbox'),
        5,
    );

    expect(array_column($advisorBar, 'label'))->toBe(['Dashboard', 'Shop Board', 'Schedule', 'Inbox', 'More'])
        ->and($advisorBar[0]['active'])->toBeTrue()
        ->and($advisorBar[3]['count'])->toBe(5)
        ->and(array_column($technicianBar, 'label'))->toBe(['Dashboard', 'Shop Board', 'More'])
        ->and($technicianBar[2]['active'])->toBeTrue();

    $this->actingAs($advisor);
    $html = Blade::render('<x-operations.app ui="tabler">body</x-operations.app>');

    expect($html)->toContain('data-ark-phone-bar')
        ->toContain('>Dashboard</span>')
        ->toContain('>More</span>');
});
