<?php

use App\Ark\Operations\Business\BusinessWorkspaceAccess;
use App\Ark\Operations\RepairOrders\RepairActionOwnerType;
use App\Ark\Operations\RepairOrders\RepairOrderConcernDisposition;
use App\Ark\Operations\RepairOrders\RepairOrderStatus;
use App\Ark\Operations\RepairOrders\RepairOrderWorkGroup;
use App\Ark\Operations\Staff\StaffFrontDoor;
use App\Ark\Operations\Today\Surface\TodayLens;
use App\Ark\Operations\Today\Surface\TodayProjectionBuilder;
use App\Ark\Runtime\Authorization\ArkCapability;
use App\Ark\Runtime\Authorization\ArkRole;
use App\Models\User;
use Database\Seeders\ArkAuthorizationSeeder;
use Database\Seeders\RepairOrderStatusCatalogSeeder;
use Illuminate\Support\Carbon;

beforeEach(function () {
    $this->seed(ArkAuthorizationSeeder::class);
    $this->seed(RepairOrderStatusCatalogSeeder::class);
    Carbon::setTestNow(Carbon::parse('2026-06-27 08:00:00', config('app.timezone')));
});

afterEach(function () {
    Carbon::setTestNow();
});

test('staff front door lands on today for every role', function () {
    expect(StaffFrontDoor::landingRouteName(actingAsLearnCurrentAdvisor()))->toBe('operations.today');
    expect(StaffFrontDoor::landingRouteName(actingAsLearnCurrentStaff(ArkRole::Technician)))->toBe('operations.today');
    expect(StaffFrontDoor::landingRouteName(
        User::factory()->create()->assignRole(ArkRole::Admin->value)
    ))->toBe('operations.today');
});

test('advisor today is shop dashboard without pressure theater', function () {
    $advisor = actingAsLearnCurrentAdvisor();
    $repairOrder = repairOrderForCommunication(RepairOrderStatus::WaitingApproval, 'Dash Customer');

    $concern = $repairOrder->concerns()->first();
    if ($concern !== null) {
        $concern->forceFill(['disposition' => RepairOrderConcernDisposition::Recommended->value])->save();
    }

    $projection = app(TodayProjectionBuilder::class)->forUser($advisor);

    expect($projection->lens)->toBe(TodayLens::Advisor)
        ->and($projection->showsShopDashboard())->toBeTrue()
        ->and($projection->shopDashboard)->not->toBeNull()
        ->and($projection->shopDashboard->carCount)->toBeGreaterThan(0)
        ->and($projection->nonEmptySections())->toBeEmpty();

    $pendingDrill = route('operations.repair-orders.index', [
        'open' => '1',
        'disposition' => RepairOrderConcernDisposition::Recommended->value,
    ]);
    $statusDrill = route('operations.repair-orders.index', [
        'open' => '1',
        'status' => RepairOrderStatus::WaitingApproval->value,
    ]);

    $this->actingAs($advisor)
        ->get(route('operations.today'))
        ->assertOk()
        ->assertSee('Shop Dashboard')
        ->assertSee('Estimates to finish')
        ->assertSee('Needs attention')
        ->assertSee('Service Schedule')
        ->assertSee('No bays are configured for scheduled work.')
        ->assertSee(e($statusDrill), false)
        ->assertDontSee('ops-today-cockpit', false)
        ->assertDontSee('Market pressure')
        ->assertDontSee('Why today?')
        ->assertDontSee('Pending Sales');

    $this->actingAs($advisor)
        ->get(route('operations.owner.scoreboard'))
        ->assertOk()
        ->assertSee('Car Count')
        ->assertSee('Pending Sales')
        ->assertSee('Declined ($)')
        ->assertSee('Approved Sales')
        ->assertSee('Approved sales per open RO')
        ->assertDontSee('>ARO<', false)
        ->assertSee('Close Ratio')
        ->assertSee(e($pendingDrill), false);
});

test('admin today is shop dashboard not owner metrics dump', function () {
    $owner = User::factory()->create(['name' => 'Alex Rivera'])->assignRole(ArkRole::Admin->value);
    completeRequiredLearnFor($owner);

    repairOrderForCommunication(RepairOrderStatus::InProgress, 'Owner Dash Customer');

    $projection = app(TodayProjectionBuilder::class)->forUser($owner);

    expect($projection->lens)->toBe(TodayLens::Owner)
        ->and($projection->showsShopDashboard())->toBeTrue();

    $this->actingAs($owner)
        ->get(route('operations.today'))
        ->assertOk()
        ->assertSee('Shop Dashboard')
        ->assertSee('Estimates to finish')
        ->assertDontSee('Pending Sales')
        ->assertDontSee('Market pressure')
        ->assertDontSee('This week')
        ->assertDontSee('Publish P0171');
});

test('technician lens still surfaces assigned work lanes', function () {
    $technician = actingAsLearnCurrentStaff(ArkRole::Technician);

    $repairOrder = repairOrderForCommunication(RepairOrderStatus::InProgress, 'Tech Customer');
    $repairOrder->forceFill(['assigned_technician_id' => $technician->id])->save();
    RepairOrderWorkGroup::query()->create([
        'repair_order_concern_id' => $repairOrder->concerns()->first()->id,
        'title' => 'Assigned production',
        'position' => 1,
        'owner_type' => RepairActionOwnerType::Technician,
        'owner_user_id' => $technician->id,
    ]);

    $projection = app(TodayProjectionBuilder::class)->forUser($technician);

    expect($projection->lens)->toBe(TodayLens::Technician)
        ->and($projection->showsShopDashboard())->toBeFalse();

    $titles = array_map(static fn ($section) => $section->title, $projection->nonEmptySections());

    expect($titles)->toContain('Assigned Work');

    $this->actingAs($technician)
        ->get(route('operations.today'))
        ->assertOk()
        ->assertSee('Assigned Work')
        ->assertDontSee('Shop Dashboard')
        ->assertSee(route('operations.repair-orders.show', $repairOrder), false);
});

test('technician lanes render as tabler cards with their rows, counts, and links', function () {
    $technician = actingAsLearnCurrentStaff(ArkRole::Technician);

    $repairOrder = repairOrderForCommunication(RepairOrderStatus::WaitingParts, 'Tech Customer');
    $repairOrder->forceFill(['assigned_technician_id' => $technician->id])->save();

    $sections = app(TodayProjectionBuilder::class)->forUser($technician)->nonEmptySections();
    $assigned = collect($sections)->firstWhere('key', 'blocked_jobs');

    expect($assigned)->not->toBeNull();

    $document = new DOMDocument;
    libxml_use_internal_errors(true);
    $document->loadHTML($this->actingAs($technician)->get(route('operations.today'))->assertOk()->getContent());
    libxml_clear_errors();
    $xpath = new DOMXPath($document);
    $lane = $xpath->query('//section[@data-today-lane="'.$assigned->key.'"]')->item(0);

    expect(trim($xpath->query('//h2[contains(concat(" ", @class, " "), " page-title ")]')->item(0)->firstChild->textContent))->toBe('Today')
        ->and($xpath->query('//*[@id="ark-page-context"]//a[@href="'.route('operations.workboard').'"]')->length)->toBeGreaterThan(0)
        ->and($xpath->query('//*[@data-today-lanes]//*[contains(concat(" ", @class, " "), " ark-legacy ")]')->length)->toBe(0)
        ->and($xpath->query('//section[@data-today-lane]')->length)->toBe(count($sections))
        ->and($lane)->toBeInstanceOf(DOMElement::class)
        ->and(trim($xpath->query('.//*[@data-today-lane-count]', $lane)->item(0)->textContent))->toBe((string) $assigned->totalCount)
        ->and($xpath->query('.//a[@data-today-action][@href="'.route('operations.repair-orders.show', $repairOrder).'"]', $lane)->length)->toBe(1)
        ->and($xpath->query('.//a[@data-today-action]', $lane)->length)->toBe(count($assigned->actions));

    if (filled($assigned->viewAllUrl)) {
        expect($xpath->query('.//*[contains(concat(" ", @class, " "), " card-actions ")]/a[@href="'.e($assigned->viewAllUrl).'"]', $lane)->length)->toBe(1);
    }
});

test('a technician with no assigned work sees the caught up card', function () {
    $technician = actingAsLearnCurrentStaff(ArkRole::Technician);

    expect(app(TodayProjectionBuilder::class)->forUser($technician)->nonEmptySections())->toBeEmpty();

    $this->actingAs($technician)
        ->get(route('operations.today'))
        ->assertOk()
        ->assertSee('data-today-caught-up', false)
        ->assertSee('You&apos;re caught up.', false)
        ->assertDontSee('data-today-lane=', false);
});

test('business cockpit remains permission gated', function () {
    $owner = User::factory()->create(['name' => 'Alex Rivera'])->assignRole(ArkRole::Admin->value);
    completeRequiredLearnFor($owner);

    expect(BusinessWorkspaceAccess::allows($owner))->toBeTrue();

    $this->actingAs($owner)
        ->get(route('operations.business'))
        ->assertOk()
        ->assertSee('Business')
        ->assertSee('data-business-guidance', false)
        ->assertSee('Market, growth, and yesterday. Operational work lives on Today. This cockpit is for shop health.');

    $technician = actingAsLearnCurrentStaff(ArkRole::Technician);
    expect(BusinessWorkspaceAccess::allows($technician))->toBeFalse();

    $this->actingAs($technician)
        ->get(route('operations.business'))
        ->assertForbidden();
});

test('shop dashboard close ratio uses approved over total written', function () {
    $advisor = actingAsLearnCurrentAdvisor();

    $approvedRo = repairOrderForCommunication(RepairOrderStatus::InProgress, 'Approved Dash');
    $approvedConcern = $approvedRo->concerns()->first();
    expect($approvedConcern)->not->toBeNull();
    $approvedConcern->forceFill(['disposition' => RepairOrderConcernDisposition::Approved->value])->save();

    $projection = app(TodayProjectionBuilder::class)->forUser($advisor);
    $dash = $projection->shopDashboard;

    expect($dash)->not->toBeNull()
        ->and($dash->carCount)->toBeGreaterThan(0)
        ->and($dash->kpis)->toHaveCount(6)
        ->and($dash->kpis[0]['url'])->toContain('open=1')
        ->and($dash->kpis[1]['url'])->toContain('disposition=recommended')
        ->and($dash->kpis[3]['url'])->toContain('disposition=approved');

    $labels = array_column($dash->kpis, 'label');
    expect($labels)->toBe([
        'Car Count',
        'Pending Sales',
        'Declined Sales',
        'Approved Sales',
        'Approved sales per open RO',
        'Close Ratio',
    ])
        ->and($dash->kpis[4]['hint'])->toBe('Approved sales ÷ open repair orders');
});

test('shop dashboard chart ranks volume first and marks the peak cluster', function () {
    $advisor = actingAsLearnCurrentAdvisor();

    repairOrderForCommunication(RepairOrderStatus::Estimate, 'Estimate One');
    repairOrderForCommunication(RepairOrderStatus::Estimate, 'Estimate Two');
    repairOrderForCommunication(RepairOrderStatus::WaitingApproval, 'Approval One');
    repairOrderForCommunication(RepairOrderStatus::WaitingApproval, 'Approval Two');
    repairOrderForCommunication(RepairOrderStatus::InProgress, 'Progress One');

    $dash = app(TodayProjectionBuilder::class)->forUser($advisor)->shopDashboard;

    expect($dash)->not->toBeNull()
        ->and($dash->rangeLabel)->toBe('Open queue')
        ->and($dash->asOfLabel)->not->toBeEmpty()
        ->and($dash->asOfDate)->toBe('2026-06-27');

    $chartKeys = array_column($dash->chartRows, 'key');
    $statusKeys = array_column($dash->statusRows, 'key');

    expect($chartKeys[0])->toBe(RepairOrderStatus::Estimate->value)
        ->and($chartKeys[1])->toBe(RepairOrderStatus::WaitingApproval->value)
        ->and(array_search(RepairOrderStatus::Estimate->value, $statusKeys, true))
        ->toBeLessThan(array_search(RepairOrderStatus::InProgress->value, $statusKeys, true));

    $peakKeys = array_column(
        array_values(array_filter(
            $dash->chartRows,
            static fn (array $row): bool => $row['peak'],
        )),
        'key',
    );

    expect($peakKeys)->toEqual([
        RepairOrderStatus::Estimate->value,
        RepairOrderStatus::WaitingApproval->value,
    ])
        ->and($dash->concentrationLine)->toBe('4 of 5 in Building Estimate and Waiting Approval');

    foreach ($dash->chartRows as $index => $row) {
        if ($index > 0) {
            expect($row['car_count'])->toBeLessThanOrEqual($dash->chartRows[$index - 1]['car_count']);
        }
    }

    $this->actingAs($advisor)
        ->get(route('operations.today'))
        ->assertOk()
        ->assertSee('Estimates to finish')
        ->assertSee('Awaiting approval')
        ->assertSee('Approved work')
        ->assertSee('Ready for pickup')
        ->assertSee('Needs attention')
        ->assertSee('Service Schedule')
        ->assertSeeText("Today's appointments")
        ->assertSee('ark-shop-dashboard__appointments', false)
        ->assertSee('Open Estimates')
        ->assertSee('Review Approvals')
        ->assertSee('View Approved Jobs')
        ->assertSee('View Pickup Queue')
        ->assertDontSee('The cards split in-shop work from pickup')
        ->assertSee('data-dashboard-card="estimate"', false)
        ->assertDontSee('Repair Order Workflow')
        ->assertDontSee('Sales by Status')
        ->assertDontSee('Average RO')
        ->assertDontSee('Awaiting customer decision')
        ->assertDontSee('ops-shop-dash-rest__item', false)
        ->assertDontSee('Car count by status')
        ->assertDontSee('ops-shop-dash-next__track', false)
        ->assertDontSee('title="Phone"', false)
        ->assertDontSee('title="Open matching repair orders"', false);

    $pickupQueue = route('operations.repair-orders.index', ['pickup' => 'all']);
    $approvedJobs = route('operations.repair-orders.index', [
        'open' => '1',
        'disposition' => RepairOrderConcernDisposition::Approved->value,
    ]);

    $this->get(route('operations.today'))
        ->assertSee(e($pickupQueue), false)
        ->assertSee(e($approvedJobs), false);

    $this->get(route('operations.owner.scoreboard'))
        ->assertOk()
        ->assertSee('Repair Order Workflow')
        ->assertSee('5 open repair orders by current status')
        ->assertSee('Financial Overview')
        ->assertSee('Sales by Status')
        ->assertSee('Approved / RO')
        ->assertSee('Approved sales includes all approved dollars on open repair orders. The cards highlight approved work still in the shop and work on pickup-ready repair orders.');
});

test('repair order index filters open queue by disposition for dashboard drill-down', function () {
    $advisor = actingAsLearnCurrentAdvisor();

    $pending = repairOrderForCommunication(RepairOrderStatus::WaitingApproval, 'Pending Drill');
    $pending->concerns()->first()?->forceFill([
        'disposition' => RepairOrderConcernDisposition::Recommended->value,
    ])->save();

    $approved = repairOrderForCommunication(RepairOrderStatus::InProgress, 'Approved Drill');
    $approved->concerns()->first()?->forceFill([
        'disposition' => RepairOrderConcernDisposition::Approved->value,
    ])->save();

    $this->actingAs($advisor)
        ->get(route('operations.repair-orders.index', [
            'open' => '1',
            'disposition' => RepairOrderConcernDisposition::Recommended->value,
        ]))
        ->assertOk()
        ->assertSee('Pending Drill')
        ->assertDontSee('Approved Drill');
});

test('briefing route redirects to today', function () {
    $this->actingAs(actingAsLearnCurrentAdvisor())
        ->get(route('operations.briefing'))
        ->assertRedirect(route('operations.today'));
});

test('business workspace access matches route authorization', function () {
    $advisor = actingAsLearnCurrentAdvisor();
    expect(BusinessWorkspaceAccess::allows($advisor))->toBeTrue();

    $this->actingAs($advisor)
        ->get(route('operations.business'))
        ->assertOk();

    $stripped = User::factory()->create(['name' => 'No Biz']);
    completeRequiredLearnFor($stripped);
    $stripped->givePermissionTo([
        ArkCapability::ProductionAccess->value,
        ArkCapability::OperationsAccess->value,
    ]);

    expect(BusinessWorkspaceAccess::allows($stripped))->toBeFalse();

    $this->actingAs($stripped)
        ->get(route('operations.business'))
        ->assertForbidden();
});
