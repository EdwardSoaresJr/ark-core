<?php

use App\Ark\Operations\RepairOrders\RepairOrderConcern;
use App\Ark\Operations\RepairOrders\RepairOrderConcernDisposition;
use App\Ark\Operations\RepairOrders\RepairOrderLine;
use App\Ark\Operations\RepairOrders\RepairOrderLineType;
use App\Ark\Runtime\Authorization\ArkRole;
use App\Ark\Operations\Workstations\WorkstationPresence;
use App\Models\User;
use Database\Seeders\ArkAuthorizationSeeder;

beforeEach(function (): void {
    $this->seed(ArkAuthorizationSeeder::class);
    session([WorkstationPresence::SESSION_BIND_DISMISSED => true]);
});

test('the repair order workspace opens the estimate builder without dropping existing controls', function (): void {
    $advisor = User::factory()->create(['name' => 'Lane Advisor'])->assignRole(ArkRole::Advisor->value);
    $repairOrder = repairOrderForEstimateWorkspace();
    $concern = concernForEstimateWorkspace($repairOrder);
    $concern->forceFill([
        'summary' => 'Front brake service',
        'disposition' => RepairOrderConcernDisposition::Recommended,
    ])->save();

    $this->actingAs($advisor)
        ->get(route('operations.repair-orders.show', $repairOrder))
        ->assertOk()
        ->assertDontSee('data-ro-open-builder', false)
        ->assertDontSee('RO Builder')
        ->assertSee('Preview')
        ->assertSee('Send estimate')
        ->assertSee('Work', false)
        ->assertSee('Repair order #'.$repairOrder->repair_order_id);

    $html = $this->actingAs($advisor)
        ->get(route('operations.repair-orders.show', ['repairOrder' => $repairOrder, 'view' => 'builder']))
        ->assertOk()
        ->getContent();

    expect($html)
        ->toContain('data-ro-builder')
        ->toContain('data-ro-builder-header')
        ->toContain('Repair order #'.$repairOrder->repair_order_id)
        ->not->toContain('RO Builder')
        ->not->toContain('data-ro-builder-saved')
        ->toContain(route('operations.repair-orders.portal-preview', $repairOrder))
        ->toContain('Preview')
        ->toContain('Send estimate')
        ->toContain('Send via')
        ->toContain('Included')
        ->toContain('Internal notes stay private')
        ->toContain('data-send-estimate-private')
        ->toContain('data-send-estimate-included')
        ->toContain('Full preview')
        ->toContain('data-ro-builder-send-panel')
        ->toContain('data-ro-builder-authorization-panel')
        ->toContain('Authorization review')
        ->toContain('Customer portal')
        ->toContain('View approved work')
        ->toContain('Decisions by job')
        ->toContain('View signed record not recorded')
        ->toContain('Customer response not recorded')
        ->toContain('Rosa Garcia')
        ->toContain('2018 Honda Accord')
        ->toContain('data-ro-builder-mileage')
        ->toContain('Mileage not recorded')
        ->toContain('data-ro-builder-advisor')
        ->toContain('Unassigned')
        ->toContain('Retail')
        ->toContain('data-ro-builder-job-actions')
        ->toContain('data-ro-job="'.$concern->id.'"')
        ->toContain('Front brake service')
        ->toContain('Job details')
        ->toContain('+ Labor')
        ->toContain('Recommended')
        ->toContain('Canned jobs')
        ->toContain('Add job')
        ->toContain('Job preview not recorded')
        ->toContain('No canned job is selected')
        ->toContain('Line cost')
        ->toContain('Line total')
        ->toContain('Estimate total')
        ->toContain('Order summary')
        ->not->toContain('Estimate summary')
        ->not->toContain('data-ro-builder-jobs')
        ->toContain('Payers')
        ->toContain('Manage payers')
        ->toContain('Customer only')
        ->toContain('Split payment not recorded')
        ->toContain('Claim #')
        ->toContain('Customer share')
        ->toContain('Deductible not recorded')
        ->toContain('Eligible amount')
        ->toContain('Projected warranty payment')
        ->toContain('Uncovered work')
        ->toContain('No payment recorded')
        ->toContain('data-ro-builder-drawers')
        ->toContain('data-ro-builder-add-drawer')
        ->toContain('Canned jobs')
        ->toContain('Custom job')
        ->toContain('Inspection findings')
        ->toContain('Select parts')
        ->toContain('Updating this line will not place an order.')
        ->toContain('Unit cost')
        ->toContain('Unit price')
        ->toContain('Matrix price')
        ->toContain('Manual price')
        ->toContain('Pricing mode not recorded')
        ->toContain('Proposed not recorded')
        ->toContain('Apply override is unused')
        ->toContain('Edit labor')
        ->toContain('Labor details')
        ->toContain('Guide time not recorded')
        ->toContain('Customer-facing description not recorded')
        ->toContain('Internal notes not recorded')
        ->toContain('Assigned technician')
        ->toContain('data-ro-builder-labor-technician-form')
        ->toContain('form="ro-builder-labor-update"')
        ->toContain('Split labor is not recorded')
        ->toContain('Labor total')
        ->toContain('Save labor')
        ->toContain('value="">Not recorded</option>')
        ->toContain('Pricing and discounts')
        ->toContain('Line item')
        ->toContain('Estimate total')
        ->toContain('labor_amount')
        ->toContain('Order profitability')
        ->toContain('Internal only')
        ->toContain('Effective labor rate')
        ->toContain('Direct cost')
        ->toContain('Labor margin')
        ->toContain('Parts margin')
        ->toContain('Estimate')
        ->toContain('Inspection')
        ->toContain('Parts')
        ->toContain('Recommendations')
        ->toContain('Communications')
        ->toContain('History')
        ->toContain('data-workspace-tab-panel="parts"')
        ->toContain('Order summary')
        ->toContain('Authorization history')
        ->toContain('data-identity-band')
        ->toContain('Repair order #'.$repairOrder->repair_order_id)
        ->toContain('Work');
});

test('the estimate builder keeps add job and canned jobs on the existing workspace modals', function (): void {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $repairOrder = repairOrderForEstimateWorkspace();

    $this->actingAs($advisor)
        ->get(route('operations.repair-orders.show', ['repairOrder' => $repairOrder, 'view' => 'builder']))
        ->assertOk()
        ->assertSee('data-ro-builder-add-job', false)
        ->assertSee('data-workspace-modal-trigger="add-work"', false)
        ->assertSee('data-ro-builder-canned', false)
        ->assertSee('data-workspace-modal-trigger="saved-work"', false)
        ->assertSee('data-workspace-add-work-chooser', false);
});

test('the estimate builder add job drawer returns a custom job to the builder', function (): void {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $repairOrder = repairOrderForEstimateWorkspace();

    $this->actingAs($advisor)
        ->post(route('operations.repair-orders.concerns.store', $repairOrder), [
            'summary' => 'Cabin air filter',
            'customer_states' => 'Musty air from the vents',
            'opened_estimate_version' => $repairOrder->estimate_version,
            'return_to' => 'builder',
        ])
        ->assertRedirect(route('operations.repair-orders.show', ['repairOrder' => $repairOrder, 'view' => 'builder']));

    $this->actingAs($advisor)
        ->get(route('operations.repair-orders.show', ['repairOrder' => $repairOrder, 'view' => 'builder']))
        ->assertOk()
        ->assertSee('Cabin air filter');
});

test('the estimate builder custom job can be added as recommended work', function (): void {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $repairOrder = repairOrderForEstimateWorkspace();

    $this->actingAs($advisor)
        ->get(route('operations.repair-orders.show', ['repairOrder' => $repairOrder, 'view' => 'builder']))
        ->assertOk()
        ->assertSee('Job type')
        ->assertSee('Customer note (optional)');

    $this->actingAs($advisor)
        ->post(route('operations.repair-orders.concerns.store', $repairOrder), [
            'summary' => 'Wiper blades',
            'customer_states' => 'Streaking in the rain',
            'disposition' => RepairOrderConcernDisposition::Recommended->value,
            'opened_estimate_version' => $repairOrder->estimate_version,
            'return_to' => 'builder',
        ])
        ->assertRedirect(route('operations.repair-orders.show', ['repairOrder' => $repairOrder, 'view' => 'builder']));

    $concern = $repairOrder->concerns()->where('summary', 'Wiper blades')->first();

    expect($concern)->not->toBeNull()
        ->and($concern->disposition)->toBe(RepairOrderConcernDisposition::Recommended)
        ->and($concern->customer_states)->toBe('Streaking in the rain');
});

test('the order profitability drawer keeps billed hours on the same estimate totals as labor sales', function (): void {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $repairOrder = repairOrderForEstimateWorkspace();
    $approved = RepairOrderConcern::query()->create([
        'repair_order_id' => $repairOrder->id,
        'summary' => 'Approved brakes',
        'disposition' => RepairOrderConcernDisposition::Approved,
        'position' => 1,
    ]);
    $recommended = RepairOrderConcern::query()->create([
        'repair_order_id' => $repairOrder->id,
        'summary' => 'Recommended wipers',
        'disposition' => RepairOrderConcernDisposition::Recommended,
        'position' => 2,
    ]);
    RepairOrderLine::query()->create([
        'repair_order_id' => $repairOrder->id,
        'repair_order_concern_id' => $approved->id,
        'type' => RepairOrderLineType::Labor,
        'description' => 'Inspect pads',
        'quantity' => '1.00',
        'unit_price_cents' => 15000,
        'subtotal_cents' => 15000,
        'total_cents' => 15000,
    ]);
    RepairOrderLine::query()->create([
        'repair_order_id' => $repairOrder->id,
        'repair_order_concern_id' => $recommended->id,
        'type' => RepairOrderLineType::Labor,
        'description' => 'Replace wiper blades',
        'quantity' => '1.00',
        'unit_price_cents' => 16500,
        'subtotal_cents' => 16500,
        'total_cents' => 16500,
    ]);

    $html = $this->actingAs($advisor)
        ->get(route('operations.repair-orders.show', ['repairOrder' => $repairOrder, 'view' => 'builder']))
        ->assertOk()
        ->getContent();

    expect($html)
        ->toContain('Order profitability')
        ->toContain('Gross profit')
        ->toContain('Unknown')
        ->toContain('Gross margin')
        ->toContain('1 h')
        ->toContain('$150.00/hr')
        ->not->toContain('$75.00/hr');
});

test('the estimate builder hides part cost from staff without financial access', function (): void {
    $technician = User::factory()->create()->assignRole(ArkRole::Technician->value);
    $repairOrder = repairOrderForEstimateWorkspace();
    concernForEstimateWorkspace($repairOrder);

    $response = $this->actingAs($technician)
        ->get(route('operations.repair-orders.show', ['repairOrder' => $repairOrder, 'view' => 'builder']));

    if ($response->status() === 403) {
        $response->assertForbidden();

        return;
    }

    $response->assertOk()
        ->assertDontSee('name="part_cost"', false)
        ->assertDontSee('data-ro-builder-profit-drawer', false);
});

test('the estimate builder keeps Manage payers compact enough for the desktop first viewport', function (): void {
    $theme = (string) file_get_contents(resource_path('css/ark-theme.css'));
    $drawers = (string) file_get_contents(resource_path('views/operations/repair-orders/partials/repair-order-builder-drawers.blade.php'));

    expect($theme)
        ->toContain('[data-ro-builder-payers-drawer] .ark-ro-builder-drawer__footer {')
        ->toContain('[data-ro-builder-payers-drawer] .ark-ro-builder-drawer__body {')
        ->toContain('@media (max-width: 991.98px)')
        ->toContain('[data-ro-builder-payers-drawer] .table-sm > :not(caption) > * > * {')
        ->and($drawers)
        ->toContain('ark-ro-builder-drawer__body')
        ->toContain('data-ro-builder-payers-drawer');
});

test('the estimate builder keeps Select parts compact enough for the desktop first viewport', function (): void {
    $theme = (string) file_get_contents(resource_path('css/ark-theme.css'));

    expect($theme)
        ->toContain('[data-ro-builder-parts-drawer] .ark-ro-builder-drawer__panel {')
        ->toContain('[data-ro-builder-parts-drawer] .form-control,')
        ->toContain('[data-ro-builder-parts-drawer] .mt-3 {');
});

test('the estimate builder gives Edit labor room and keeps Add labor on its own tab', function (): void {
    $theme = (string) file_get_contents(resource_path('css/ark-theme.css'));
    $drawers = (string) file_get_contents(resource_path('views/operations/repair-orders/partials/repair-order-builder-drawers.blade.php'));

    expect($theme)
        ->not->toContain('[data-ro-builder-labor-drawer]')
        ->toContain('@media (min-width: 992px) and (max-height: 850px)')
        ->and($drawers)
        ->toContain('data-ro-builder-labor-add-tab')
        ->toContain('data-ro-builder-labor-add x-show="adding || ! currentLabor()"');
});

test('the estimate builder keeps Pricing and discounts compact enough for the desktop first viewport', function (): void {
    $theme = (string) file_get_contents(resource_path('css/ark-theme.css'));

    expect($theme)
        ->toContain('[data-ro-builder-pricing-drawer] .ark-ro-builder-drawer__footer {')
        ->toContain('[data-ro-builder-pricing-drawer] .table-sm > :not(caption) > * > * {')
        ->toContain('[data-ro-builder-pricing-drawer] .btn-sm {');
});

test('the estimate builder shows Authorization review decisions as badges', function (): void {
    $theme = (string) file_get_contents(resource_path('css/ark-theme.css'));
    $review = (string) file_get_contents(resource_path('views/operations/repair-orders/partials/repair-order-builder-authorization.blade.php'));

    expect($theme)
        ->not->toContain('[data-ro-builder-authorization-panel]')
        ->and($review)
        ->toContain('<x-tabler.badge :tone="$reviewDisposition->tone()"')
        ->toContain('ark-filters" data-ro-builder-authorization-filters')
        ->toContain("x-show=\"visible('{{ \$reviewDisposition->value }}')\"");
});

test('the estimate builder keeps Send estimate Message and the first Included row on the desktop first viewport', function (): void {
    $theme = (string) file_get_contents(resource_path('css/ark-theme.css'));

    expect($theme)
        ->toContain('Included heading and the first included row')
        ->toContain('[data-ro-builder-send-panel] [data-send-estimate-included] .list-group-item {')
        ->toContain('[data-ro-builder-send-panel] [data-send-estimate-to] .btn {')
        ->toContain('@media (min-width: 992px) and (max-height: 850px)');
});
