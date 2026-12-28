<?php

use App\Ark\Operations\Approvals\ApprovalEvent;
use App\Ark\Operations\Customers\Customer;
use App\Ark\Operations\Portal\EstimateAccessToken;
use App\Ark\Operations\RepairOrders\AcquisitionCostBasis;
use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Ark\Operations\RepairOrders\RepairOrderConcern;
use App\Ark\Operations\RepairOrders\RepairOrderConcernDisposition;
use App\Ark\Operations\RepairOrders\RepairOrderLine;
use App\Ark\Operations\RepairOrders\RepairOrderLineType;
use App\Ark\Operations\RepairOrders\RepairOrderStatus;
use App\Ark\Operations\RepairOrders\SellingPriceBasis;
use App\Ark\Operations\RepairOrders\WorksheetMutationIdempotency;
use App\Ark\Operations\Settings\ShopSettings;
use App\Ark\Operations\Vehicles\Vehicle;
use App\Ark\Operations\WorkTemplates\WorkTemplate;
use App\Ark\Operations\WorkTemplates\WorkTemplateApplyFingerprint;
use App\Ark\Operations\WorkTemplates\WorkTemplateCategory;
use App\Ark\Operations\WorkTemplates\WorkTemplateCategoryCatalog;
use App\Ark\Runtime\Authorization\ArkCapability;
use App\Ark\Runtime\Authorization\ArkRole;
use App\Models\User;
use Database\Seeders\ArkAuthorizationSeeder;
use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    $this->seed(ArkAuthorizationSeeder::class);
    WorkTemplateCategoryCatalog::seedDefaults();
    ShopSettings::current()->update([
        'parts_matrices' => ShopSettings::DEFAULT_PARTS_MATRICES,
    ]);
});

function phase1cAdvisor(): User
{
    return User::factory()->create()->assignRole(ArkRole::Advisor->value);
}

function phase1cRepairOrder(RepairOrderStatus $status = RepairOrderStatus::Estimate): RepairOrder
{
    $customer = Customer::query()->create([
        'first_name' => 'Picker',
        'last_name' => 'Customer',
        'phone' => '555-0410',
    ]);
    $vehicle = Vehicle::query()->create([
        'customer_id' => $customer->id,
        'year' => 2019,
        'make' => 'Subaru',
        'model' => 'Outback',
    ]);

    return RepairOrder::query()->create([
        'customer_id' => $customer->id,
        'vehicle_id' => $vehicle->id,
        'status' => $status,
        'concern_summary' => 'Canned job picker',
        'commercial_pricing_profile' => null,
    ]);
}

function phase1cJob(string $title, array $overrides = []): WorkTemplate
{
    $template = WorkTemplate::query()->create([
        'title' => $title,
        'description' => $overrides['description'] ?? 'Pads and rotors',
        'internal_note' => $overrides['internal_note'] ?? null,
        'position' => $overrides['position'] ?? 1,
        'category_id' => $overrides['category_id'] ?? null,
        'lock_version' => 1,
    ]);

    $template->lines()->create([
        'type' => RepairOrderLineType::Labor,
        'description' => $overrides['labor'] ?? 'Replace front brake pads',
        'quantity' => '1.50',
        'position' => 1,
    ]);
    $template->lines()->create([
        'type' => RepairOrderLineType::Part,
        'description' => $overrides['part'] ?? 'Front brake pads',
        'quantity' => '1.00',
        'unit_price_cents' => array_key_exists('unit_price_cents', $overrides) ? $overrides['unit_price_cents'] : null,
        'part_cost_cents' => array_key_exists('part_cost_cents', $overrides) ? $overrides['part_cost_cents'] : null,
        'position' => 2,
    ]);
    $template->lines()->create([
        'type' => RepairOrderLineType::Fee,
        'description' => 'Shop supplies',
        'quantity' => '1.00',
        'unit_price_cents' => null,
        'position' => 3,
    ]);
    $template->lines()->create([
        'type' => RepairOrderLineType::Note,
        'description' => 'Inspect hardware',
        'quantity' => '1.00',
        'position' => 4,
    ]);

    return $template->fresh(['lines', 'category']);
}

test('picker search returns summaries, library fields, categories, and pages', function (): void {
    $advisor = phase1cAdvisor();
    $brakes = WorkTemplateCategory::query()->where('key', 'brakes')->firstOrFail();
    phase1cJob('Front Brake Service', [
        'category_id' => $brakes->id,
        'internal_note' => 'hidden note alpha',
        'part' => 'unique line zeta',
    ]);
    phase1cJob('Cabin Filter', ['position' => 2, 'labor' => 'Replace cabin filter', 'part' => 'Cabin filter']);

    foreach (range(1, 26) as $index) {
        phase1cJob(sprintf('Paged Job %02d', $index), ['position' => 10 + $index]);
    }

    $this->actingAs($advisor)
        ->getJson(route('operations.work-templates.search', ['q' => 'hidden note alpha']))
        ->assertOk()
        ->assertJsonPath('filter.state', 'ok')
        ->assertJsonPath('templates.0.title', 'Front Brake Service')
        ->assertJsonPath('templates.0.category_label', 'Brakes')
        ->assertJsonMissingPath('templates.0.lines')
        ->assertJsonMissingPath('templates.0.internal_note');

    $this->actingAs($advisor)
        ->getJson(route('operations.work-templates.search', ['q' => 'unique line zeta']))
        ->assertOk()
        ->assertJsonPath('templates.0.title', 'Front Brake Service');

    $this->actingAs($advisor)
        ->getJson(route('operations.work-templates.search', ['category' => 'brakes']))
        ->assertOk()
        ->assertJsonPath('templates.0.title', 'Front Brake Service')
        ->assertJsonMissing(['title' => 'Cabin Filter']);

    $this->actingAs($advisor)
        ->getJson(route('operations.work-templates.search', ['category' => 'uncategorized', 'q' => 'Cabin']))
        ->assertOk()
        ->assertJsonPath('templates.0.title', 'Cabin Filter');

    $first = $this->actingAs($advisor)
        ->getJson(route('operations.work-templates.search'))
        ->assertOk()
        ->assertJsonPath('has_more', true)
        ->assertJsonCount(25, 'templates');

    $this->actingAs($advisor)
        ->getJson(route('operations.work-templates.search', ['page' => 2]))
        ->assertOk()
        ->assertJsonPath('page', 2);

    expect($first->json('templates.0'))->not->toHaveKey('lines');
});

test('invalid category filter does not fall back to all jobs', function (): void {
    $advisor = phase1cAdvisor();
    phase1cJob('Front Brake Service');

    $this->actingAs($advisor)
        ->getJson(route('operations.work-templates.search', ['category' => 'not-a-category']))
        ->assertOk()
        ->assertJsonPath('filter.state', 'invalid')
        ->assertJsonPath('filter.message', 'That category is not available.')
        ->assertJsonCount(0, 'templates');
});

test('archived category jobs stay selectable and labeled', function (): void {
    $advisor = phase1cAdvisor();
    $brakes = WorkTemplateCategory::query()->where('key', 'brakes')->firstOrFail();
    $brakes->forceFill(['archived_at' => now()])->save();
    phase1cJob('Front Brake Service', ['category_id' => $brakes->id]);
    $retired = phase1cJob('Retired Brake Job', ['category_id' => $brakes->id, 'position' => 2]);
    $retired->retire();

    $this->actingAs($advisor)
        ->getJson(route('operations.work-templates.search', ['category' => 'brakes']))
        ->assertOk()
        ->assertJsonPath('filter.state', 'ok')
        ->assertJsonPath('templates.0.title', 'Front Brake Service')
        ->assertJsonPath('templates.0.category_label', 'Brakes (Archived)')
        ->assertJsonMissing(['title' => 'Retired Brake Job']);

    $this->actingAs($advisor)
        ->getJson(route('operations.work-templates.search'))
        ->assertOk()
        ->assertJsonFragment(['category_label' => 'Brakes (Archived)']);
});

test('structural preview shows destination lines and incomplete pricing without dollars', function (): void {
    $advisor = phase1cAdvisor();
    $repairOrder = phase1cRepairOrder();
    $concern = RepairOrderConcern::query()->create([
        'repair_order_id' => $repairOrder->id,
        'summary' => 'Brake noise',
        'disposition' => RepairOrderConcernDisposition::Recommended,
        'position' => 1,
    ]);
    $template = phase1cJob('Front Brake Service', ['internal_note' => 'Staff note']);

    $response = $this->actingAs($advisor)
        ->getJson(route('operations.repair-orders.work-templates.preview', [
            'repairOrder' => $repairOrder,
            'workTemplate' => $template,
            'concern_id' => $concern->id,
        ]))
        ->assertOk()
        ->assertJsonPath('preview.destination.label', 'Brake noise')
        ->assertJsonPath('preview.lines.1.unknown_cost', true)
        ->assertJsonPath('preview.lines.1.unresolved_sell', true)
        ->assertJsonPath('preview.internal_note', 'Staff note')
        ->assertJsonMissingPath('preview.lines.1.unit_price_cents')
        ->assertJsonMissingPath('preview.lines.1.part_cost_cents');

    expect($response->json('preview.lines'))->toHaveCount(4)
        ->and(collect($response->json('preview.lines'))->pluck('type')->all())->toBe(['labor', 'part', 'fee', 'note'])
        ->and($response->json('preview_fingerprint'))->toBe(WorkTemplateApplyFingerprint::for($template->fresh(['lines', 'category'])))
        ->and($repairOrder->fresh()->concerns)->toHaveCount(1)
        ->and($repairOrder->fresh()->lines)->toHaveCount(0);
});

test('stale template lines and retirement reject apply before writing', function (): void {
    $advisor = phase1cAdvisor();
    $repairOrder = phase1cRepairOrder();
    $template = phase1cJob('Front Brake Service');
    $fields = cannedJobApplyFields($advisor, $repairOrder, $template);

    $template->lines()->where('type', RepairOrderLineType::Labor->value)->update([
        'description' => 'Changed after preview',
    ]);

    $this->actingAs($advisor)
        ->from(route('operations.repair-orders.show', $repairOrder))
        ->post(route('operations.repair-orders.work-templates.apply', $repairOrder), [
            'work_template_id' => $template->id,
            ...$fields,
        ])
        ->assertSessionHasErrors('preview_fingerprint');

    expect($repairOrder->fresh()->concerns)->toHaveCount(0);

    $freshFields = cannedJobApplyFields($advisor, $repairOrder, $template->fresh());
    $before = (int) $template->fresh()->lock_version;
    $template->retire();
    expect((int) $template->fresh()->lock_version)->toBe($before);

    $this->actingAs($advisor)
        ->getJson(route('operations.repair-orders.work-templates.preview', [$repairOrder, $template]))
        ->assertNotFound();

    $this->actingAs($advisor)
        ->from(route('operations.repair-orders.show', $repairOrder))
        ->post(route('operations.repair-orders.work-templates.apply', $repairOrder), [
            'work_template_id' => $template->id,
            ...$freshFields,
        ])
        ->assertSessionHasErrors('work_template_id');

    expect($repairOrder->fresh()->lines)->toHaveCount(0);
});

test('duplicate application requires confirmation and ignores removed repair actions', function (): void {
    $advisor = phase1cAdvisor();
    $repairOrder = phase1cRepairOrder();
    $template = phase1cJob('Front Brake Service');

    $this->actingAs($advisor)
        ->post(route('operations.repair-orders.work-templates.apply', $repairOrder), [
            'work_template_id' => $template->id,
            ...cannedJobApplyFields($advisor, $repairOrder, $template),
        ])
        ->assertRedirect();

    $group = $repairOrder->fresh()->concerns->first()->workGroups->first();

    $this->actingAs($advisor)
        ->getJson(route('operations.repair-orders.work-templates.preview', [$repairOrder, $template]))
        ->assertOk()
        ->assertJsonPath('duplicates.0.repair_action', 'Front Brake Service');

    $this->actingAs($advisor)
        ->from(route('operations.repair-orders.show', $repairOrder))
        ->post(route('operations.repair-orders.work-templates.apply', $repairOrder), [
            'work_template_id' => $template->id,
            ...cannedJobApplyFields($advisor, $repairOrder, $template),
        ])
        ->assertSessionHasErrors('confirm_duplicate');

    expect($repairOrder->fresh()->concerns->first()->workGroups)->toHaveCount(1);

    $this->actingAs($advisor)
        ->post(route('operations.repair-orders.work-templates.apply', $repairOrder), [
            'work_template_id' => $template->id,
            'confirm_duplicate' => '1',
            ...cannedJobApplyFields($advisor, $repairOrder, $template),
        ])
        ->assertRedirect();

    expect($repairOrder->fresh()->concerns)->toHaveCount(2);

    $repairOrder->fresh()->concerns->each(function (RepairOrderConcern $concern): void {
        $concern->workGroups()->each(function ($workGroup): void {
            $workGroup->lines()->update(['repair_order_work_group_id' => null]);
            $workGroup->delete();
        });
    });

    $this->actingAs($advisor)
        ->getJson(route('operations.repair-orders.work-templates.preview', [$repairOrder, $template]))
        ->assertOk()
        ->assertJsonCount(0, 'duplicates');

    $this->actingAs($advisor)
        ->post(route('operations.repair-orders.work-templates.apply', $repairOrder), [
            'work_template_id' => $template->id,
            ...cannedJobApplyFields($advisor, $repairOrder, $template),
        ])
        ->assertRedirect();
});

test('idempotent replay returns the first application after the template changes', function (): void {
    $advisor = phase1cAdvisor();
    $repairOrder = phase1cRepairOrder();
    $template = phase1cJob('Front Brake Service');
    $payload = [
        'work_template_id' => $template->id,
        WorksheetMutationIdempotency::FIELD => 'phase-1c-replay',
        ...cannedJobApplyFields($advisor, $repairOrder, $template),
    ];

    $this->actingAs($advisor)
        ->post(route('operations.repair-orders.work-templates.apply', $repairOrder), $payload)
        ->assertRedirect();

    $template->lines()->where('type', RepairOrderLineType::Part->value)->update([
        'description' => 'Changed after apply',
    ]);

    $this->actingAs($advisor)
        ->post(route('operations.repair-orders.work-templates.apply', $repairOrder), [
            'work_template_id' => $template->id,
            WorksheetMutationIdempotency::FIELD => 'phase-1c-replay',
        ])
        ->assertRedirect();

    expect($repairOrder->fresh()->concerns)->toHaveCount(1)
        ->and($repairOrder->fresh()->lines()->where('description', 'Front brake pads')->exists())->toBeTrue()
        ->and($repairOrder->fresh()->lines()->where('description', 'Changed after apply')->exists())->toBeFalse();
});

test('apply keeps existing concern attachment, draft transition, and i0 bases', function (): void {
    $advisor = phase1cAdvisor();
    $repairOrder = phase1cRepairOrder(RepairOrderStatus::Draft);
    $concern = RepairOrderConcern::query()->create([
        'repair_order_id' => $repairOrder->id,
        'summary' => 'Customer brake noise',
        'disposition' => RepairOrderConcernDisposition::Recommended,
        'recommendation_intent' => 'diagnostic',
        'position' => 1,
    ]);
    $template = phase1cJob('Front Brake Service');

    $this->actingAs($advisor)
        ->post(route('operations.repair-orders.work-templates.apply', $repairOrder), [
            'work_template_id' => $template->id,
            'repair_order_concern_id' => $concern->id,
            ...cannedJobApplyFields($advisor, $repairOrder, $template),
        ])
        ->assertRedirect();

    $part = RepairOrderLine::query()
        ->where('repair_order_id', $repairOrder->id)
        ->where('type', RepairOrderLineType::Part->value)
        ->firstOrFail();

    expect($repairOrder->fresh()->status->is(RepairOrderStatus::Estimate))->toBeTrue()
        ->and($repairOrder->fresh()->concerns)->toHaveCount(1)
        ->and($concern->fresh()->workGroups)->toHaveCount(1)
        ->and($concern->fresh()->recommendationIntent()?->value)->toBe('diagnostic')
        ->and($part->acquisition_cost_basis)->toBe(AcquisitionCostBasis::Unknown)
        ->and($part->selling_price_basis)->toBe(SellingPriceBasis::Unresolved)
        ->and($part->part_cost_cents)->toBeNull();
});

test('failed apply writes nothing and catalog users cannot preview', function (): void {
    $advisor = phase1cAdvisor();
    $repairOrder = phase1cRepairOrder();
    $template = phase1cJob('Broken Job');
    $template->lines()->create([
        'type' => RepairOrderLineType::Sublet,
        'description' => 'Outside machine shop',
        'quantity' => '1.00',
        'position' => 5,
    ]);

    $this->actingAs($advisor)
        ->post(route('operations.repair-orders.work-templates.apply', $repairOrder), [
            'work_template_id' => $template->id,
            ...cannedJobApplyFields($advisor, $repairOrder, $template->fresh(['lines', 'category'])),
        ])
        ->assertStatus(500);

    expect($repairOrder->fresh()->concerns)->toHaveCount(0)
        ->and($repairOrder->fresh()->lines)->toHaveCount(0);

    $catalog = User::factory()->create();
    $catalog->givePermissionTo([
        ArkCapability::OperationsAccess->value,
        ArkCapability::CannedJobsManage->value,
    ]);

    $this->actingAs($catalog)
        ->getJson(route('operations.repair-orders.work-templates.preview', [$repairOrder, $template]))
        ->assertForbidden();
});

test('apply does not mint a customer token, approval, or communication', function (): void {
    $advisor = phase1cAdvisor();
    $repairOrder = phase1cRepairOrder();
    $template = phase1cJob('Front Brake Service');
    $tokensBefore = EstimateAccessToken::query()->count();
    $approvalsBefore = ApprovalEvent::query()->count();

    $this->actingAs($advisor)
        ->post(route('operations.repair-orders.work-templates.apply', $repairOrder), [
            'work_template_id' => $template->id,
            ...cannedJobApplyFields($advisor, $repairOrder, $template),
        ])
        ->assertRedirect();

    expect(EstimateAccessToken::query()->count())->toBe($tokensBefore)
        ->and(ApprovalEvent::query()->count())->toBe($approvalsBefore)
        ->and($repairOrder->fresh()->status->is(RepairOrderStatus::Estimate))->toBeTrue();
});

test('search and preview stay bounded for large canned job libraries', function (): void {
    $advisor = phase1cAdvisor();
    $repairOrder = phase1cRepairOrder();
    $measurements = [];

    foreach ([100, 1000, 5000] as $size) {
        WorkTemplate::query()->delete();
        $now = now();
        $rows = [];
        foreach (range(1, $size) as $index) {
            $rows[] = [
                'title' => sprintf('Library Job %04d', $index),
                'description' => 'Routine service',
                'position' => $index,
                'lock_version' => 1,
                'recommendation_intent' => 'maintenance',
                'information_only' => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        foreach (array_chunk($rows, 250) as $chunk) {
            DB::table('work_templates')->insert($chunk);
        }

        $ids = WorkTemplate::query()->orderBy('id')->pluck('id');
        $lineRows = [];
        foreach ($ids as $id) {
            $lineRows[] = [
                'work_template_id' => $id,
                'type' => RepairOrderLineType::Labor->value,
                'description' => 'Perform library service',
                'quantity' => '1.00',
                'position' => 1,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        foreach (array_chunk($lineRows, 250) as $chunk) {
            DB::table('work_template_lines')->insert($chunk);
        }

        $template = WorkTemplate::query()->orderBy('id')->firstOrFail();

        $searchStarted = hrtime(true);
        $search = measureQueries(fn () => $this->actingAs($advisor)
            ->getJson(route('operations.work-templates.search', ['q' => 'Library Job 00']))
            ->assertOk());
        $searchMs = (hrtime(true) - $searchStarted) / 1_000_000;

        $previewStarted = hrtime(true);
        $preview = measureQueries(fn () => $this->actingAs($advisor)
            ->getJson(route('operations.repair-orders.work-templates.preview', [$repairOrder, $template]))
            ->assertOk());
        $previewMs = (hrtime(true) - $previewStarted) / 1_000_000;

        $measurements[$size] = [
            'search_queries' => $search['count'],
            'search_ms' => round($searchMs, 1),
            'search_bytes' => strlen($search['result']->getContent()),
            'preview_queries' => $preview['count'],
            'preview_ms' => round($previewMs, 1),
            'preview_bytes' => strlen($preview['result']->getContent()),
        ];

        expect($search['result']->json('templates'))->toHaveCount(25)
            ->and($search['result']->json('templates.0'))->not->toHaveKey('lines')
            ->and($search['count'])->toBeLessThan(20)
            ->and($preview['count'])->toBeLessThan(20);
    }

    file_put_contents(storage_path('app/phase-1c-performance.json'), json_encode($measurements, JSON_PRETTY_PRINT));
    fwrite(STDOUT, 'PHASE1C_PERFORMANCE '.json_encode($measurements).PHP_EOL);
});

test('repair order picker markup supports canned job keyboard and stacked mobile layout', function (): void {
    $advisor = phase1cAdvisor();
    $repairOrder = phase1cRepairOrder();
    phase1cJob('Front Brake Service');

    $html = $this->actingAs($advisor)
        ->get(route('operations.repair-orders.show', $repairOrder))
        ->assertOk()
        ->assertSee('Canned Job', false)
        ->assertSee('Search Canned Jobs', false)
        ->assertSee('Job title, part, or note', false)
        ->assertSee('aria-label="Canned Jobs"', false)
        ->assertSee('onSearchKey', false)
        ->assertSee('workspace-saved-work-category', false)
        ->assertSee('filterMessage', false)
        ->assertSee('hasMore && ! loading', false)
        ->assertSee('! loading && ! errorMessage && filterState', false)
        ->assertSee('Cancel', false)
        ->assertDontSee('historical-recall/assist', false)
        ->assertDontSee('Common Job', false)
        ->getContent();

    $dom = new DOMDocument;
    libxml_use_internal_errors(true);
    $dom->loadHTML($html);
    libxml_clear_errors();
    $picker = (new DOMXPath($dom))->query('//form[@data-workspace-modal-form="saved-work"]')->item(0);

    expect($picker)->not->toBeNull();
    expect($dom->saveHTML($picker))->not->toContain('Dragon reviewing');

    expect($html)->toContain('form-select')
        ->and($html)->toContain('Engine Oil Service')
        ->and($html)->toContain('Testing Package');
});

test('missing and malformed apply fields are rejected before any write', function (): void {
    $advisor = phase1cAdvisor();
    $repairOrder = phase1cRepairOrder();
    $template = phase1cJob('Front Brake Service');
    $fields = cannedJobApplyFields($advisor, $repairOrder, $template);

    $this->actingAs($advisor)
        ->from(route('operations.repair-orders.show', $repairOrder))
        ->post(route('operations.repair-orders.work-templates.apply', $repairOrder), [
            'work_template_id' => $template->id,
            'lock_version' => $fields['lock_version'],
        ])
        ->assertSessionHasErrors('preview_fingerprint');

    $this->actingAs($advisor)
        ->from(route('operations.repair-orders.show', $repairOrder))
        ->post(route('operations.repair-orders.work-templates.apply', $repairOrder), [
            'work_template_id' => $template->id,
            'lock_version' => $fields['lock_version'],
            'preview_fingerprint' => 'not-a-fingerprint',
        ])
        ->assertSessionHasErrors('preview_fingerprint');

    $this->actingAs($advisor)
        ->from(route('operations.repair-orders.show', $repairOrder))
        ->post(route('operations.repair-orders.work-templates.apply', $repairOrder), [
            'work_template_id' => $template->id,
            'preview_fingerprint' => $fields['preview_fingerprint'],
        ])
        ->assertSessionHasErrors('lock_version');

    $this->actingAs($advisor)
        ->from(route('operations.repair-orders.show', $repairOrder))
        ->post(route('operations.repair-orders.work-templates.apply', $repairOrder), [
            'lock_version' => $fields['lock_version'],
            'preview_fingerprint' => $fields['preview_fingerprint'],
        ])
        ->assertSessionHasErrors('work_template_id');

    expect($repairOrder->fresh()->concerns)->toHaveCount(0)
        ->and($repairOrder->fresh()->lines)->toHaveCount(0);
});

test('fingerprint keeps writer-distinct quantities, nulls, zeros, notes, and category state', function (): void {
    $template = phase1cJob('Front Brake Service', [
        'internal_note' => 'Staff note',
        'unit_price_cents' => null,
        'part_cost_cents' => null,
    ]);
    $baseline = WorkTemplateApplyFingerprint::for($template);

    $part = $template->lines->firstWhere('type', RepairOrderLineType::Part);
    $part->forceFill(['part_cost_cents' => 0])->save();
    $zeroCost = WorkTemplateApplyFingerprint::for($template->fresh(['lines', 'category']));
    $part->forceFill(['part_cost_cents' => null, 'unit_price_cents' => 0])->save();
    $zeroSell = WorkTemplateApplyFingerprint::for($template->fresh(['lines', 'category']));
    $part->forceFill(['unit_price_cents' => null, 'quantity' => '1.10'])->save();
    $quantity = WorkTemplateApplyFingerprint::for($template->fresh(['lines', 'category']));
    $template->forceFill(['internal_note' => 'Changed note'])->save();
    $note = WorkTemplateApplyFingerprint::for($template->fresh(['lines', 'category']));
    $template->forceFill(['information_only' => true, 'recommendation_priority' => null])->save();
    $posture = WorkTemplateApplyFingerprint::for($template->fresh(['lines', 'category']));

    $brakes = WorkTemplateCategory::query()->where('key', 'brakes')->firstOrFail();
    $template->forceFill(['category_id' => $brakes->id, 'information_only' => false])->save();
    $assigned = WorkTemplateApplyFingerprint::for($template->fresh(['lines', 'category']));
    $brakes->forceFill(['name' => 'Brake service'])->save();
    $renamed = WorkTemplateApplyFingerprint::for($template->fresh(['lines', 'category']));
    $brakes->forceFill(['archived_at' => now()])->save();
    $archived = WorkTemplateApplyFingerprint::for($template->fresh(['lines', 'category']));
    $template->retire();
    $retired = WorkTemplateApplyFingerprint::for($template->fresh(['lines', 'category']));

    expect($zeroCost)->not->toBe($baseline)
        ->and($zeroSell)->not->toBe($zeroCost)
        ->and($quantity)->not->toBe($zeroSell)
        ->and($note)->not->toBe($quantity)
        ->and($posture)->not->toBe($note)
        ->and($assigned)->not->toBe($posture)
        ->and($renamed)->not->toBe($assigned)
        ->and($archived)->not->toBe($renamed)
        ->and($retired)->not->toBe($archived)
        ->and(WorkTemplateApplyFingerprint::canonical($template->fresh(['lines', 'category'])))
        ->toContain('"part_cost_cents":null')
        ->toContain('"quantity":"1.10"');
});

test('a cached apply replay does not survive a missing work group', function (): void {
    $advisor = phase1cAdvisor();
    $repairOrder = phase1cRepairOrder();
    $template = phase1cJob('Front Brake Service');
    $payload = [
        'work_template_id' => $template->id,
        WorksheetMutationIdempotency::FIELD => 'phase-1c-rolled-back',
        ...cannedJobApplyFields($advisor, $repairOrder, $template),
    ];

    $this->actingAs($advisor)
        ->post(route('operations.repair-orders.work-templates.apply', $repairOrder), $payload)
        ->assertRedirect();

    $group = $repairOrder->fresh()->concerns->first()->workGroups->first();
    $group->lines()->update(['repair_order_work_group_id' => null]);
    $group->delete();

    $this->actingAs($advisor)
        ->post(route('operations.repair-orders.work-templates.apply', $repairOrder), $payload)
        ->assertRedirect();

    expect($repairOrder->fresh()->concerns()->whereHas('workGroups')->count())->toBe(1);
});

test('duplicate provenance ignores a concern moved to another repair order', function (): void {
    $advisor = phase1cAdvisor();
    $repairOrder = phase1cRepairOrder();
    $other = phase1cRepairOrder();
    $template = phase1cJob('Front Brake Service');

    $this->actingAs($advisor)
        ->post(route('operations.repair-orders.work-templates.apply', $repairOrder), [
            'work_template_id' => $template->id,
            ...cannedJobApplyFields($advisor, $repairOrder, $template),
        ])
        ->assertRedirect();

    $concern = $repairOrder->fresh()->concerns->first();
    $concern->forceFill(['repair_order_id' => $other->id])->save();

    $this->actingAs($advisor)
        ->getJson(route('operations.repair-orders.work-templates.preview', [$repairOrder, $template]))
        ->assertOk()
        ->assertJsonCount(0, 'duplicates');

    $this->actingAs($advisor)
        ->post(route('operations.repair-orders.work-templates.apply', $repairOrder), [
            'work_template_id' => $template->id,
            'confirm_duplicate' => '1',
            ...cannedJobApplyFields($advisor, $repairOrder, $template),
        ])
        ->assertRedirect();

    expect($repairOrder->fresh()->concerns)->toHaveCount(1)
        ->and($other->fresh()->concerns)->toHaveCount(1);
});

test('repair order actors can apply without library management and preview omits private money', function (): void {
    $advisor = phase1cAdvisor();
    $repairOrder = phase1cRepairOrder();
    $template = phase1cJob('Front Brake Service', [
        'unit_price_cents' => 18900,
        'part_cost_cents' => 4200,
    ]);

    expect($advisor->can(ArkCapability::RepairOrdersManage->value))->toBeTrue()
        ->and($advisor->can(ArkCapability::CannedJobsManage->value))->toBeFalse();

    $preview = $this->actingAs($advisor)
        ->getJson(route('operations.repair-orders.work-templates.preview', [$repairOrder, $template]))
        ->assertOk()
        ->json();

    $encoded = json_encode($preview);
    expect($encoded)->not->toContain('part_cost')
        ->and($encoded)->not->toContain('unit_price')
        ->and($encoded)->not->toContain('margin')
        ->and($encoded)->not->toContain('4200')
        ->and($encoded)->not->toContain('18900');

    $this->actingAs($advisor)
        ->post(route('operations.repair-orders.work-templates.apply', $repairOrder), [
            'work_template_id' => $template->id,
            'lock_version' => $preview['lock_version'],
            'preview_fingerprint' => $preview['preview_fingerprint'],
        ])
        ->assertRedirect();

    $catalog = User::factory()->create();
    $catalog->givePermissionTo([
        ArkCapability::OperationsAccess->value,
        ArkCapability::CannedJobsManage->value,
    ]);

    $this->actingAs($catalog)
        ->post(route('operations.repair-orders.work-templates.apply', $repairOrder), [
            'work_template_id' => $template->id,
            'lock_version' => $preview['lock_version'],
            'preview_fingerprint' => $preview['preview_fingerprint'],
        ])
        ->assertForbidden();
});
