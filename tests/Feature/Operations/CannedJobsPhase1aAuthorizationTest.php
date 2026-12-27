<?php

use App\Ark\Operations\Customers\Customer;
use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Ark\Operations\RepairOrders\RepairOrderConcern;
use App\Ark\Operations\RepairOrders\RepairOrderConcernDisposition;
use App\Ark\Operations\RepairOrders\RepairOrderLineType;
use App\Ark\Operations\RepairOrders\RepairOrderStatus;
use App\Ark\Operations\Vehicles\Vehicle;
use App\Ark\Operations\WorkTemplates\WorkTemplate;
use App\Ark\Runtime\Authorization\ArkCapability;
use App\Ark\Runtime\Authorization\ArkRole;
use App\Models\User;
use Database\Seeders\ArkAuthorizationSeeder;

beforeEach(function (): void {
    $this->seed(ArkAuthorizationSeeder::class);
});

function cannedJobsStaff(array $permissions = [], ?ArkRole $role = null): User
{
    $user = User::factory()->create();

    if ($role !== null) {
        $user->assignRole($role->value);
    } else {
        $user->givePermissionTo(ArkCapability::OperationsAccess->value);
    }

    if ($permissions !== []) {
        $user->givePermissionTo($permissions);
    }

    return $user->fresh();
}

function cannedJobRepairOrder(): RepairOrder
{
    $customer = Customer::query()->create([
        'first_name' => 'Canned',
        'last_name' => 'Jobs',
        'phone' => '555-0199',
    ]);
    $vehicle = Vehicle::query()->create([
        'customer_id' => $customer->id,
        'year' => 2019,
        'make' => 'Toyota',
        'model' => 'Camry',
    ]);

    return RepairOrder::query()->create([
        'customer_id' => $customer->id,
        'vehicle_id' => $vehicle->id,
        'status' => RepairOrderStatus::Estimate,
        'concern_summary' => 'Canned job apply isolation',
        'commercial_pricing_profile' => null,
    ]);
}

function pricedCannedJob(string $title = 'Priced brakes'): WorkTemplate
{
    $template = WorkTemplate::query()->create([
        'title' => $title,
        'description' => 'Pads',
        'position' => 1,
    ]);
    $template->lines()->create([
        'type' => RepairOrderLineType::Labor,
        'description' => 'Labor',
        'quantity' => '1.50',
        'unit_price_cents' => 18500,
        'position' => 1,
    ]);
    $template->lines()->create([
        'type' => RepairOrderLineType::Part,
        'description' => 'Pads',
        'quantity' => '1.00',
        'unit_price_cents' => 8999,
        'part_cost_cents' => 4250,
        'position' => 2,
    ]);

    return $template->fresh('lines');
}

function cannedJobUpdatePayload(WorkTemplate $template, array $overrides = []): array
{
    $lines = $template->lines->map(fn ($line) => [
        'id' => $line->id,
        'type' => $line->type->value,
        'description' => $line->description,
        'quantity' => (string) $line->quantity,
        'unit_price' => $line->unit_price_cents !== null ? number_format($line->unit_price_cents / 100, 2, '.', '') : '',
        'part_cost' => $line->part_cost_cents !== null ? number_format($line->part_cost_cents / 100, 2, '.', '') : '',
    ])->all();

    return array_merge([
        'title' => $template->title,
        'description' => $template->description,
        'internal_note' => $template->internal_note,
        'recommendation_intent' => 'maintenance',
        'updated_at' => $template->updated_at?->toJSON(),
        'lock_version' => (int) ($template->lock_version ?? 1),
        'lines' => $lines,
    ], $overrides);
}

test('ark capability includes the three canned job permissions', function (): void {
    expect(ArkCapability::CannedJobsCreate->value)->toBe('canned_jobs.create')
        ->and(ArkCapability::CannedJobsManage->value)->toBe('canned_jobs.manage')
        ->and(ArkCapability::CannedJobsPricing->value)->toBe('canned_jobs.pricing');
});

test('admin authors keep catalog create edit and pricing after upgrade defaults', function (): void {
    $admin = cannedJobsStaff(role: ArkRole::Admin);

    expect($admin->can(ArkCapability::CannedJobsCreate->value))->toBeTrue()
        ->and($admin->can(ArkCapability::CannedJobsManage->value))->toBeTrue()
        ->and($admin->can(ArkCapability::CannedJobsPricing->value))->toBeTrue();

    $this->actingAs($admin)
        ->get(route('operations.canned-jobs.index'))
        ->assertOk()
        ->assertSee('Canned Jobs');
});

test('ordinary advisors and technicians do not gain catalog write', function (): void {
    $advisor = cannedJobsStaff(role: ArkRole::Advisor);
    $technician = cannedJobsStaff(role: ArkRole::Technician);

    expect($advisor->can(ArkCapability::CannedJobsCreate->value))->toBeFalse()
        ->and($advisor->can(ArkCapability::PricingOverride->value))->toBeTrue()
        ->and($technician->can(ArkCapability::RepairOrdersManage->value))->toBeFalse();

    $this->actingAs($advisor)
        ->post(route('operations.canned-jobs.store'), [
            'title' => 'Nope',
            'lines' => [['type' => 'labor', 'description' => 'x']],
        ])
        ->assertForbidden();

    $this->actingAs($technician)
        ->get(route('operations.canned-jobs.index'))
        ->assertForbidden();
});

test('catalog index is reachable with canned job caps and without repair order manage', function (): void {
    $manager = cannedJobsStaff([ArkCapability::CannedJobsManage->value]);

    $this->actingAs($manager)
        ->get(route('operations.canned-jobs.index'))
        ->assertOk();

    $this->actingAs($manager)
        ->getJson(route('operations.work-templates.search', ['q' => 'brake']))
        ->assertForbidden();
});

test('apply picker recall and unknown-cost stay restricted to repair order manage', function (): void {
    $manager = cannedJobsStaff([ArkCapability::CannedJobsManage->value]);
    $template = pricedCannedJob();
    $repairOrder = cannedJobRepairOrder();
    $concern = RepairOrderConcern::query()->create([
        'repair_order_id' => $repairOrder->id,
        'summary' => 'Unknown cost',
        'disposition' => RepairOrderConcernDisposition::Recommended,
        'position' => 1,
        ...RepairOrderConcern::inheritedBillingAttributes(),
    ]);
    $line = $repairOrder->lines()->create([
        'repair_order_concern_id' => $concern->id,
        'type' => RepairOrderLineType::Part,
        'description' => 'Unknown cost pad',
        'quantity' => '1.00',
        'unit_price_cents' => 0,
    ]);

    $this->actingAs($manager)
        ->post(route('operations.repair-orders.work-templates.apply', $repairOrder), [
            'work_template_id' => $template->id,
        ])
        ->assertForbidden();

    $this->actingAs($manager)
        ->get(route('operations.repair-orders.work-templates.historical-recall', [$repairOrder, $template]))
        ->assertForbidden();

    $this->actingAs($manager)
        ->post(route('operations.repair-orders.lines.acknowledge-unknown-cost', [$repairOrder, $line]))
        ->assertForbidden();
});

test('create only users review before save and cannot edit after', function (): void {
    $creator = cannedJobsStaff([ArkCapability::CannedJobsCreate->value]);

    $this->actingAs($creator)
        ->post(route('operations.canned-jobs.store'), [
            'title' => 'Create only job',
            'description' => 'Review me',
            'recommendation_intent' => 'maintenance',
            'lines' => [
                ['type' => 'labor', 'description' => 'Inspect', 'quantity' => '1.00'],
            ],
        ])
        ->assertOk()
        ->assertSee('Review Canned Job')
        ->assertSee('Create only job')
        ->assertDontSee('Edit Canned Job');

    expect(WorkTemplate::query()->where('title', 'Create only job')->exists())->toBeFalse();

    $review = $this->actingAs($creator)
        ->post(route('operations.canned-jobs.store'), [
            'title' => 'Create only job',
            'description' => 'Review me',
            'recommendation_intent' => 'maintenance',
            'lines' => [
                ['type' => 'labor', 'description' => 'Inspect', 'quantity' => '1.00'],
            ],
        ]);
    preg_match('/name="review_token" value="([a-f0-9]{64})"/', $review->getContent(), $tokenMatch);

    $this->actingAs($creator)
        ->post(route('operations.canned-jobs.store'), [
            'title' => 'Create only job',
            'description' => 'Review me',
            'recommendation_intent' => 'maintenance',
            'review_token' => $tokenMatch[1] ?? '',
            'lines' => [
                ['type' => 'labor', 'description' => 'Inspect', 'quantity' => '1.00'],
            ],
        ])
        ->assertRedirect();

    $template = WorkTemplate::query()->where('title', 'Create only job')->firstOrFail();

    $this->actingAs($creator)
        ->get(route('operations.canned-jobs.show', $template))
        ->assertOk()
        ->assertSee('Editing it requires Manage canned jobs')
        ->assertDontSee('Edit Canned Job')
        ->assertDontSee('Retire');

    $this->actingAs($creator)
        ->put(route('operations.canned-jobs.update', $template), cannedJobUpdatePayload($template, [
            'title' => 'Hacked',
        ]))
        ->assertForbidden();

    expect($template->fresh()->title)->toBe('Create only job');
});

test('create without pricing stores null money and rejects forged prices', function (): void {
    $creator = cannedJobsStaff([
        ArkCapability::CannedJobsCreate->value,
        ArkCapability::CannedJobsManage->value,
    ]);

    $this->actingAs($creator)
        ->post(route('operations.canned-jobs.store'), [
            'title' => 'Blank money',
            'recommendation_intent' => 'maintenance',
            'lines' => [
                ['type' => 'part', 'description' => 'Pad', 'quantity' => '1'],
            ],
        ])
        ->assertRedirect();

    $template = WorkTemplate::query()->where('title', 'Blank money')->firstOrFail();
    expect($template->lines->first()->unit_price_cents)->toBeNull()
        ->and($template->lines->first()->part_cost_cents)->toBeNull();

    $this->actingAs($creator)
        ->post(route('operations.canned-jobs.store'), [
            'title' => 'Forged money',
            'recommendation_intent' => 'maintenance',
            'lines' => [
                ['type' => 'part', 'description' => 'Pad', 'quantity' => '1', 'unit_price' => '10.00'],
            ],
        ])
        ->assertForbidden();

    expect(WorkTemplate::query()->where('title', 'Forged money')->exists())->toBeFalse();
});

test('pricing override cannot mutate catalog money', function (): void {
    $user = cannedJobsStaff([
        ArkCapability::CannedJobsManage->value,
        ArkCapability::PricingOverride->value,
    ], ArkRole::Advisor);
    $template = pricedCannedJob();
    $payload = cannedJobUpdatePayload($template);
    $payload['lines'][0]['unit_price'] = '1.00';

    $this->actingAs($user)
        ->put(route('operations.canned-jobs.update', $template), $payload)
        ->assertForbidden();

    expect((int) $template->fresh('lines')->lines[0]->unit_price_cents)->toBe(18500);
});

test('manage without pricing preserves prices on omitted money and rejects clears', function (): void {
    $manager = cannedJobsStaff([ArkCapability::CannedJobsManage->value]);
    $template = pricedCannedJob();
    $payload = cannedJobUpdatePayload($template);
    $payload['title'] = 'Renamed brakes';
    unset($payload['lines'][0]['unit_price'], $payload['lines'][0]['part_cost'], $payload['lines'][1]['unit_price'], $payload['lines'][1]['part_cost']);

    $this->actingAs($manager)
        ->put(route('operations.canned-jobs.update', $template), $payload)
        ->assertRedirect();

    $fresh = $template->fresh('lines');
    expect($fresh->title)->toBe('Renamed brakes')
        ->and((int) $fresh->lines[0]->unit_price_cents)->toBe(18500)
        ->and((int) $fresh->lines[1]->part_cost_cents)->toBe(4250);

    $clear = cannedJobUpdatePayload($fresh);
    $clear['lines'][1]['part_cost'] = '';

    $this->actingAs($manager)
        ->put(route('operations.canned-jobs.update', $fresh), $clear)
        ->assertForbidden();

    expect((int) $fresh->fresh('lines')->lines[1]->part_cost_cents)->toBe(4250);
});

test('reorder keeps money on the original line ids', function (): void {
    $manager = cannedJobsStaff([ArkCapability::CannedJobsManage->value]);
    $template = pricedCannedJob();
    $payload = cannedJobUpdatePayload($template);
    $payload['lines'] = array_reverse($payload['lines']);
    unset($payload['lines'][0]['unit_price'], $payload['lines'][0]['part_cost'], $payload['lines'][1]['unit_price'], $payload['lines'][1]['part_cost']);

    $this->actingAs($manager)
        ->put(route('operations.canned-jobs.update', $template), $payload)
        ->assertRedirect();

    $fresh = $template->fresh('lines');
    $labor = $fresh->lines->firstWhere('description', 'Labor');
    $part = $fresh->lines->firstWhere('description', 'Pads');

    expect((int) $labor->unit_price_cents)->toBe(18500)
        ->and((int) $part->unit_price_cents)->toBe(8999)
        ->and((int) $part->part_cost_cents)->toBe(4250)
        ->and($fresh->lines->first()->description)->toBe('Pads');
});

test('forged prices mixed with a title change roll back', function (): void {
    $manager = cannedJobsStaff([ArkCapability::CannedJobsManage->value]);
    $template = pricedCannedJob();
    $payload = cannedJobUpdatePayload($template);
    $payload['title'] = 'Should not persist';
    $payload['lines'][0]['unit_price'] = '1.00';

    $this->actingAs($manager)
        ->put(route('operations.canned-jobs.update', $template), $payload)
        ->assertForbidden();

    $fresh = $template->fresh('lines');
    expect($fresh->title)->toBe('Priced brakes')
        ->and((int) $fresh->lines[0]->unit_price_cents)->toBe(18500);
});

test('duplicate foreign and unknown line ids fail with no write', function (): void {
    $manager = cannedJobsStaff([ArkCapability::CannedJobsManage->value]);
    $template = pricedCannedJob();
    $other = pricedCannedJob('Other job');

    $duplicate = cannedJobUpdatePayload($template);
    $duplicate['title'] = 'Dup ids';
    $duplicate['lines'][1]['id'] = $duplicate['lines'][0]['id'];

    $this->actingAs($manager)
        ->put(route('operations.canned-jobs.update', $template), $duplicate)
        ->assertSessionHasErrors('lines');

    $foreign = cannedJobUpdatePayload($template);
    $foreign['title'] = 'Foreign';
    $foreign['lines'][0]['id'] = $other->lines[0]->id;

    $this->actingAs($manager)
        ->put(route('operations.canned-jobs.update', $template), $foreign)
        ->assertForbidden();

    expect($template->fresh()->title)->toBe('Priced brakes');
});

test('unknown line id fails with no write', function (): void {
    $manager = cannedJobsStaff([ArkCapability::CannedJobsManage->value]);
    $template = pricedCannedJob();
    $payload = cannedJobUpdatePayload($template);
    $payload['title'] = 'Unknown id';
    $payload['lines'][0]['id'] = 999999;

    $this->actingAs($manager)
        ->put(route('operations.canned-jobs.update', $template), $payload)
        ->assertForbidden();

    expect($template->fresh()->title)->toBe('Priced brakes')
        ->and($template->fresh('lines')->lines->pluck('id')->all())->toBe($template->lines->pluck('id')->all());
});

test('stale concurrency token fails with no write', function (): void {
    $manager = cannedJobsStaff([ArkCapability::CannedJobsManage->value]);
    $template = pricedCannedJob();
    $payload = cannedJobUpdatePayload($template);
    $payload['updated_at'] = now()->subDay()->toJSON();
    $payload['title'] = 'Stale';

    $this->actingAs($manager)
        ->put(route('operations.canned-jobs.update', $template), $payload)
        ->assertStatus(409);

    expect($template->fresh()->title)->toBe('Priced brakes');
});

test('part to labor type change without pricing is rejected', function (): void {
    $manager = cannedJobsStaff([ArkCapability::CannedJobsManage->value]);
    $template = pricedCannedJob();
    $payload = cannedJobUpdatePayload($template);
    $payload['lines'][1]['type'] = 'labor';
    unset($payload['lines'][1]['unit_price'], $payload['lines'][1]['part_cost']);

    $this->actingAs($manager)
        ->put(route('operations.canned-jobs.update', $template), $payload)
        ->assertForbidden();

    expect($template->fresh('lines')->lines[1]->type)->toBe(RepairOrderLineType::Part);
});

test('hour changes do not rewrite stored unit prices', function (): void {
    $manager = cannedJobsStaff([ArkCapability::CannedJobsManage->value]);
    $template = pricedCannedJob();
    $payload = cannedJobUpdatePayload($template);
    $payload['lines'][0]['quantity'] = '2.25';
    unset($payload['lines'][0]['unit_price'], $payload['lines'][1]['unit_price'], $payload['lines'][1]['part_cost']);

    $this->actingAs($manager)
        ->put(route('operations.canned-jobs.update', $template), $payload)
        ->assertRedirect();

    $fresh = $template->fresh('lines');
    expect((float) $fresh->lines[0]->quantity)->toBe(2.25)
        ->and((int) $fresh->lines[0]->unit_price_cents)->toBe(18500);
});

test('duplicate without pricing copies structure and blanks money', function (): void {
    $creator = cannedJobsStaff([
        ArkCapability::CannedJobsCreate->value,
        ArkCapability::CannedJobsManage->value,
    ]);
    $template = pricedCannedJob();

    $this->actingAs($creator)
        ->post(route('operations.canned-jobs.duplicate', $template))
        ->assertRedirect();

    $copy = WorkTemplate::query()->where('title', 'Priced brakes (copy)')->firstOrFail();
    expect($copy->lines)->toHaveCount(2)
        ->and($copy->lines[0]->unit_price_cents)->toBeNull()
        ->and($copy->lines[1]->part_cost_cents)->toBeNull()
        ->and($copy->lines[0]->id)->not->toBe($template->lines[0]->id);
});

test('master admin flag does not bypass catalog routes', function (): void {
    $user = cannedJobsStaff();
    $user->forceFill(['is_master_admin' => true])->save();

    $this->actingAs($user->fresh())
        ->get(route('operations.canned-jobs.index'))
        ->assertForbidden();
});

test('direct catalog urls enforce browse and write capabilities', function (string $actor, int $indexStatus): void {
    $user = match ($actor) {
        'technician' => cannedJobsStaff(role: ArkRole::Technician),
        'advisor' => cannedJobsStaff(role: ArkRole::Advisor),
        'create-only' => cannedJobsStaff([ArkCapability::CannedJobsCreate->value]),
        'manage-only' => cannedJobsStaff([ArkCapability::CannedJobsManage->value]),
        'pricing-only' => cannedJobsStaff([ArkCapability::CannedJobsPricing->value]),
        'pricing-override' => cannedJobsStaff([ArkCapability::PricingOverride->value]),
    };
    $template = pricedCannedJob($actor.' job');

    $this->actingAs($user)
        ->get(route('operations.canned-jobs.index'))
        ->assertStatus($indexStatus);

    $this->actingAs($user)
        ->get(route('operations.canned-jobs.show', $template))
        ->assertStatus($indexStatus);

    if ($actor !== 'create-only') {
        $this->actingAs($user)
            ->post(route('operations.canned-jobs.store'), [
                'title' => 'Blocked '.$actor,
                'recommendation_intent' => 'maintenance',
                'lines' => [['type' => 'labor', 'description' => 'Nope', 'quantity' => '1']],
            ])
            ->assertForbidden();
    }

    if ($actor !== 'manage-only') {
        $this->actingAs($user)
            ->put(route('operations.canned-jobs.update', $template), cannedJobUpdatePayload($template, [
                'title' => 'Blocked update',
            ]))
            ->assertForbidden();
    }
})->with([
    'technician' => ['technician', 403],
    'advisor' => ['advisor', 200],
    'create-only' => ['create-only', 200],
    'manage-only' => ['manage-only', 200],
    'pricing-only' => ['pricing-only', 200],
    'pricing-override' => ['pricing-override', 403],
]);

test('catalog-only managers can update definitions on catalog and settings aliases without settings', function (): void {
    $manager = cannedJobsStaff([ArkCapability::CannedJobsManage->value]);
    $template = pricedCannedJob();

    $this->actingAs($manager)
        ->put(route('operations.settings.shop.work-templates.update', $template), cannedJobUpdatePayload($template, [
            'title' => 'Alias rename',
        ]))
        ->assertRedirect();

    expect($template->fresh()->title)->toBe('Alias rename');
});

test('settings template aliases return 403 without the matching capability', function (): void {
    $advisor = cannedJobsStaff(role: ArkRole::Advisor);
    $template = pricedCannedJob();

    $this->actingAs($advisor)
        ->post(route('operations.settings.shop.work-templates.store'), [
            'title' => 'Nope',
            'lines' => [['type' => 'labor', 'description' => 'x']],
        ])
        ->assertForbidden();

    $this->actingAs($advisor)
        ->put(route('operations.settings.shop.work-templates.update', $template), cannedJobUpdatePayload($template))
        ->assertForbidden();
});

test('create-only users cannot retire restore or duplicate-write before review', function (): void {
    $creator = cannedJobsStaff([ArkCapability::CannedJobsCreate->value]);
    $template = pricedCannedJob();

    $this->actingAs($creator)
        ->patch(route('operations.canned-jobs.retire', $template))
        ->assertForbidden();

    $this->actingAs($creator)
        ->patch(route('operations.canned-jobs.restore', $template))
        ->assertForbidden();

    $this->actingAs($creator)
        ->post(route('operations.canned-jobs.duplicate', $template))
        ->assertOk()
        ->assertSee('Review Canned Job')
        ->assertSee('Priced brakes (copy)');

    expect(WorkTemplate::query()->where('title', 'Priced brakes (copy)')->exists())->toBeFalse();

    $duplicateReview = $this->actingAs($creator)
        ->post(route('operations.canned-jobs.duplicate', $template));
    preg_match('/name="review_token" value="([a-f0-9]{64})"/', $duplicateReview->getContent(), $duplicateToken);

    $this->actingAs($creator)
        ->post(route('operations.canned-jobs.duplicate', $template), [
            'review_token' => $duplicateToken[1] ?? '',
            'title' => 'Priced brakes (copy)',
            'description' => 'Pads',
            'recommendation_intent' => 'maintenance',
            'recommendation_posture' => '',
            'lines' => [
                ['type' => 'labor', 'description' => 'Labor', 'quantity' => '1.50', 'unit_price' => '', 'part_cost' => ''],
                ['type' => 'part', 'description' => 'Pads', 'quantity' => '1.00', 'unit_price' => '', 'part_cost' => ''],
            ],
        ])
        ->assertRedirect();

    $copy = WorkTemplate::query()->where('title', 'Priced brakes (copy)')->firstOrFail();
    expect($copy->lines[0]->unit_price_cents)->toBeNull();
});

test('identical stored money is allowed without catalog pricing', function (): void {
    $manager = cannedJobsStaff([ArkCapability::CannedJobsManage->value]);
    $template = pricedCannedJob();

    $this->actingAs($manager)
        ->put(route('operations.canned-jobs.update', $template), cannedJobUpdatePayload($template, [
            'title' => 'Same money',
        ]))
        ->assertRedirect();

    $fresh = $template->fresh('lines');
    expect($fresh->title)->toBe('Same money')
        ->and((int) $fresh->lines[0]->unit_price_cents)->toBe(18500)
        ->and((int) $fresh->lines[1]->part_cost_cents)->toBe(4250);
});

test('money from one line cannot be transplanted onto another without pricing', function (): void {
    $manager = cannedJobsStaff([ArkCapability::CannedJobsManage->value]);
    $template = pricedCannedJob();
    $payload = cannedJobUpdatePayload($template);
    $payload['title'] = 'Transplant';
    $payload['lines'] = array_reverse($payload['lines']);
    $payload['lines'][0]['unit_price'] = '185.00';
    $payload['lines'][0]['part_cost'] = '42.50';
    $payload['lines'][1]['unit_price'] = '89.99';
    $payload['lines'][1]['part_cost'] = '';

    $this->actingAs($manager)
        ->put(route('operations.canned-jobs.update', $template), $payload)
        ->assertForbidden();

    $fresh = $template->fresh('lines');
    expect($fresh->title)->toBe('Priced brakes')
        ->and((int) $fresh->lines->firstWhere('description', 'Labor')->unit_price_cents)->toBe(18500)
        ->and((int) $fresh->lines->firstWhere('description', 'Pads')->unit_price_cents)->toBe(8999);
});

test('authorization failure mid-reconcile inserts and deletes nothing', function (): void {
    $manager = cannedJobsStaff([ArkCapability::CannedJobsManage->value]);
    $template = pricedCannedJob();
    $payload = cannedJobUpdatePayload($template);
    $payload['title'] = 'Partial';
    $payload['lines'][0]['unit_price'] = '1.00';
    $payload['lines'][] = [
        'type' => 'note',
        'description' => 'Should not insert',
        'quantity' => '1',
    ];

    $ids = $template->lines->pluck('id')->all();

    $this->actingAs($manager)
        ->put(route('operations.canned-jobs.update', $template), $payload)
        ->assertForbidden();

    $fresh = $template->fresh('lines');
    expect($fresh->title)->toBe('Priced brakes')
        ->and($fresh->lines->pluck('id')->all())->toBe($ids);
});

test('concurrent second save after first commit conflicts', function (): void {
    $manager = cannedJobsStaff([ArkCapability::CannedJobsManage->value]);
    $template = pricedCannedJob();
    $stale = cannedJobUpdatePayload($template);

    $this->actingAs($manager)
        ->put(route('operations.canned-jobs.update', $template), cannedJobUpdatePayload($template, [
            'title' => 'First writer',
        ]))
        ->assertRedirect();

    $stale['title'] = 'Second writer';

    $this->actingAs($manager)
        ->put(route('operations.canned-jobs.update', $template->fresh('lines')), $stale)
        ->assertStatus(409);

    expect($template->fresh()->title)->toBe('First writer');
});

test('new lines without pricing store null money and reject forged prices', function (): void {
    $manager = cannedJobsStaff([ArkCapability::CannedJobsManage->value]);
    $template = pricedCannedJob();
    $payload = cannedJobUpdatePayload($template);
    unset($payload['lines'][0]['unit_price'], $payload['lines'][1]['unit_price'], $payload['lines'][1]['part_cost']);
    $payload['lines'][] = [
        'type' => 'part',
        'description' => 'New unpriced pad',
        'quantity' => '1.00',
    ];

    $this->actingAs($manager)
        ->put(route('operations.canned-jobs.update', $template), $payload)
        ->assertRedirect();

    $fresh = $template->fresh('lines');
    $added = $fresh->lines->firstWhere('description', 'New unpriced pad');
    expect($added)->not->toBeNull()
        ->and($added->unit_price_cents)->toBeNull()
        ->and($added->part_cost_cents)->toBeNull()
        ->and((int) $fresh->lines->firstWhere('description', 'Labor')->unit_price_cents)->toBe(18500);

    $forged = cannedJobUpdatePayload($fresh);
    unset($forged['lines'][0]['unit_price'], $forged['lines'][1]['unit_price'], $forged['lines'][1]['part_cost']);
    $forged['lines'][] = [
        'type' => 'fee',
        'description' => 'Forged fee',
        'quantity' => '1',
        'unit_price' => '12.00',
    ];

    $this->actingAs($manager)
        ->put(route('operations.canned-jobs.update', $fresh), $forged)
        ->assertForbidden();

    expect($fresh->fresh('lines')->lines->firstWhere('description', 'Forged fee'))->toBeNull();
});

test('pricing authority may change and clear catalog money on a stable line id', function (): void {
    $pricer = cannedJobsStaff([
        ArkCapability::CannedJobsManage->value,
        ArkCapability::CannedJobsPricing->value,
    ]);
    $template = pricedCannedJob();
    $payload = cannedJobUpdatePayload($template);
    $payload['lines'][0]['unit_price'] = '200.00';
    $payload['lines'][1]['part_cost'] = '';

    $this->actingAs($pricer)
        ->put(route('operations.canned-jobs.update', $template), $payload)
        ->assertRedirect();

    $fresh = $template->fresh('lines');
    expect((int) $fresh->lines[0]->unit_price_cents)->toBe(20000)
        ->and($fresh->lines[1]->part_cost_cents)->toBeNull()
        ->and($fresh->lines[0]->id)->toBe($template->lines[0]->id);
});

test('technicians still cannot apply canned jobs', function (): void {
    $technician = cannedJobsStaff(role: ArkRole::Technician);
    $template = pricedCannedJob();
    $repairOrder = cannedJobRepairOrder();

    $this->actingAs($technician)
        ->post(route('operations.repair-orders.work-templates.apply', $repairOrder), [
            'work_template_id' => $template->id,
        ])
        ->assertForbidden();
});
