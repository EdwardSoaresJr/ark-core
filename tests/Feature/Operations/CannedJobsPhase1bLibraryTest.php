<?php

use App\Ark\Operations\RepairOrders\RepairOrderLineType;
use App\Ark\Operations\Settings\ShopSettings;
use App\Ark\Operations\WorkTemplates\WorkTemplate;
use App\Ark\Operations\WorkTemplates\WorkTemplateCategory;
use App\Ark\Operations\WorkTemplates\WorkTemplateCategoryCatalog;
use App\Ark\Runtime\Authorization\ArkCapability;
use App\Ark\Runtime\Authorization\ArkRole;
use App\Ark\Runtime\Database\SchemaPresence;
use App\Models\User;
use Database\Seeders\ArkAuthorizationSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function (): void {
    $this->seed(ArkAuthorizationSeeder::class);
    WorkTemplateCategoryCatalog::seedDefaults();
});

function phase1bStaff(array $permissions = [], ?ArkRole $role = null): User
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

function phase1bJob(string $title, array $overrides = []): WorkTemplate
{
    $template = WorkTemplate::query()->create(array_merge([
        'title' => $title,
        'description' => $overrides['description'] ?? 'Pads',
        'internal_note' => $overrides['internal_note'] ?? null,
        'position' => $overrides['position'] ?? 1,
        'category_id' => $overrides['category_id'] ?? null,
        'lock_version' => 1,
    ], array_intersect_key($overrides, array_flip(['retired_at']))));

    $template->lines()->create([
        'type' => RepairOrderLineType::Labor,
        'description' => $overrides['line'] ?? 'Replace pads',
        'quantity' => '1.00',
        'unit_price_cents' => $overrides['unit_price_cents'] ?? 12500,
        'position' => 1,
    ]);

    return $template->fresh(['lines', 'category']);
}

function phase1bCreatePayload(array $overrides = []): array
{
    return array_merge([
        'title' => 'Front brake service',
        'description' => 'Pads and rotors',
        'internal_note' => 'Torque wheels',
        'recommendation_intent' => 'maintenance',
        'lines' => [
            ['type' => 'labor', 'description' => 'Replace pads', 'quantity' => '1.50'],
        ],
    ], $overrides);
}

test('library paginates searches filters and keeps picker search unchanged', function (): void {
    $admin = phase1bStaff(role: ArkRole::Admin);
    $brakes = WorkTemplateCategory::query()->where('key', 'brakes')->firstOrFail();

    foreach (range(1, 51) as $index) {
        phase1bJob(sprintf('Job %02d', $index), [
            'category_id' => $index === 1 ? $brakes->id : null,
            'internal_note' => $index === 2 ? 'hidden note alpha' : null,
            'line' => $index === 3 ? 'unique line zeta' : 'Replace pads',
            'position' => $index,
        ]);
    }
    phase1bJob('Literal 100%_pad', ['line' => 'wildcard line']);

    $this->actingAs($admin)
        ->get(route('operations.canned-jobs.index'))
        ->assertOk()
        ->assertSee('Job 01')
        ->assertDontSee('Job 51')
        ->assertSee('Uncategorized');

    $this->actingAs($admin)
        ->get(route('operations.canned-jobs.index', ['page' => 2]))
        ->assertOk()
        ->assertSee('Job 51');

    $this->actingAs($admin)
        ->get(route('operations.canned-jobs.index', ['q' => 'hidden note alpha']))
        ->assertOk()
        ->assertSee('Job 02')
        ->assertDontSee('Job 01');

    $this->actingAs($admin)
        ->get(route('operations.canned-jobs.index', ['q' => 'unique line zeta']))
        ->assertOk()
        ->assertSee('Job 03');

    $this->actingAs($admin)
        ->get(route('operations.canned-jobs.index', ['q' => '100%_pad']))
        ->assertOk()
        ->assertSee('Literal 100%_pad')
        ->assertDontSee('Job 01');

    $this->actingAs($admin)
        ->get(route('operations.canned-jobs.index', ['category' => 'brakes']))
        ->assertOk()
        ->assertSee('Job 01')
        ->assertDontSee('Job 02');

    $this->actingAs($admin)
        ->get(route('operations.canned-jobs.index', ['category' => 'uncategorized']))
        ->assertOk()
        ->assertSee('Job 02')
        ->assertDontSee('Job 01');

    $this->actingAs($admin)
        ->getJson(route('operations.work-templates.search', ['q' => 'hidden note alpha']))
        ->assertOk()
        ->assertJsonPath('templates.0.title', 'Job 02')
        ->assertJsonMissingPath('templates.0.lines');
});

test('default categories seed idempotently and preserve shop edits', function (): void {
    expect(WorkTemplateCategory::query()->count())->toBe(12);

    $brakes = WorkTemplateCategory::query()->where('key', 'brakes')->firstOrFail();
    $brakes->forceFill(['name' => 'Brake work', 'position' => 40, 'archived_at' => now()])->save();

    WorkTemplateCategoryCatalog::seedDefaults();
    $this->artisan('migrate', ['--force' => true])->assertSuccessful();

    $brakes = $brakes->fresh();
    expect(WorkTemplateCategory::query()->count())->toBe(12)
        ->and($brakes->name)->toBe('Brake work')
        ->and($brakes->position)->toBe(40)
        ->and($brakes->isArchived())->toBeTrue()
        ->and($brakes->key)->toBe('brakes');
});

test('existing jobs stay uncategorized and usable', function (): void {
    $admin = phase1bStaff(role: ArkRole::Admin);
    $job = phase1bJob('Front Brake Service');

    expect($job->category_id)->toBeNull();

    $this->actingAs($admin)
        ->get(route('operations.canned-jobs.index', ['category' => 'uncategorized']))
        ->assertOk()
        ->assertSee('Front Brake Service')
        ->assertSee('Uncategorized');

    $this->actingAs($admin)
        ->getJson(route('operations.work-templates.search', ['q' => 'Front Brake']))
        ->assertOk()
        ->assertJsonFragment(['title' => 'Front Brake Service']);
});

test('manage can create rename reorder archive and restore categories including Other', function (): void {
    $admin = phase1bStaff(role: ArkRole::Admin);
    $other = WorkTemplateCategory::query()->where('key', 'other')->firstOrFail();

    $this->actingAs($admin)
        ->get(route('operations.canned-jobs.categories.index'))
        ->assertOk()
        ->assertSee('Diagnostics', false)
        ->assertSee('Back to Library', false);

    $this->actingAs($admin)
        ->post(route('operations.canned-jobs.categories.store'), ['name' => ' Courtesy '])
        ->assertRedirect(route('operations.canned-jobs.categories.index'));

    $courtesy = WorkTemplateCategory::query()->where('name', 'Courtesy')->firstOrFail();
    expect($courtesy->key)->not->toBeIn(['all', 'uncategorized']);

    $this->actingAs($admin)
        ->post(route('operations.canned-jobs.categories.store'), ['name' => 'courtesy'])
        ->assertSessionHasErrors('name');

    $this->actingAs($admin)
        ->patch(route('operations.canned-jobs.categories.update', $courtesy), ['name' => 'Courtesy checks'])
        ->assertRedirect();
    expect($courtesy->fresh()->key)->toBe($courtesy->key)
        ->and($courtesy->fresh()->name)->toBe('Courtesy checks');

    $this->actingAs($admin)
        ->patch(route('operations.canned-jobs.categories.reorder'), [
            'category_id' => $courtesy->id,
            'direction' => 'up',
        ])
        ->assertRedirect();

    $this->actingAs($admin)
        ->patch(route('operations.canned-jobs.categories.archive', $other))
        ->assertRedirect();
    expect($other->fresh()->isArchived())->toBeTrue();

    $this->actingAs($admin)
        ->patch(route('operations.canned-jobs.categories.restore', $other))
        ->assertRedirect();
    expect($other->fresh()->isArchived())->toBeFalse();
});

test('create-only users assign active categories during reviewed create and cannot recategorize', function (): void {
    $creator = phase1bStaff([ArkCapability::CannedJobsCreate->value]);
    $brakes = WorkTemplateCategory::query()->where('key', 'brakes')->firstOrFail();

    $review = $this->actingAs($creator)
        ->post(route('operations.canned-jobs.store'), phase1bCreatePayload([
            'category_id' => $brakes->id,
        ]))
        ->assertOk()
        ->assertSee('Brakes');

    preg_match('/name="review_token" value="([a-f0-9]{64})"/', $review->getContent(), $match);
    expect($match[1] ?? null)->not->toBeNull();

    $this->actingAs($creator)
        ->post(route('operations.canned-jobs.store'), phase1bCreatePayload([
            'category_id' => $brakes->id,
            'review_token' => $match[1],
        ]))
        ->assertRedirect();

    $job = WorkTemplate::query()->where('title', 'Front brake service')->firstOrFail();
    expect((int) $job->category_id)->toBe((int) $brakes->id);

    $this->actingAs($creator)
        ->put(route('operations.canned-jobs.update', $job), [
            'title' => $job->title,
            'category_id' => '',
            'updated_at' => $job->updated_at?->toJSON(),
            'lock_version' => $job->lock_version,
            'lines' => [['id' => $job->lines->first()->id, 'type' => 'labor', 'description' => 'Replace pads', 'quantity' => '1.50']],
        ])
        ->assertForbidden();

    expect((int) $job->fresh()->category_id)->toBe((int) $brakes->id);
});

test('category tampering and archive between review and confirmation do not create a job', function (): void {
    $creator = phase1bStaff([ArkCapability::CannedJobsCreate->value]);
    $brakes = WorkTemplateCategory::query()->where('key', 'brakes')->firstOrFail();
    $cooling = WorkTemplateCategory::query()->where('key', 'cooling_system')->firstOrFail();

    $review = $this->actingAs($creator)
        ->post(route('operations.canned-jobs.store'), phase1bCreatePayload(['category_id' => $brakes->id]))
        ->assertOk();
    preg_match('/name="review_token" value="([a-f0-9]{64})"/', $review->getContent(), $match);

    $this->actingAs($creator)
        ->post(route('operations.canned-jobs.store'), phase1bCreatePayload([
            'category_id' => $cooling->id,
            'review_token' => $match[1],
        ]))
        ->assertForbidden();
    expect(WorkTemplate::query()->where('title', 'Front brake service')->exists())->toBeFalse();

    $review = $this->actingAs($creator)
        ->post(route('operations.canned-jobs.store'), phase1bCreatePayload(['category_id' => $brakes->id]))
        ->assertOk();
    preg_match('/name="review_token" value="([a-f0-9]{64})"/', $review->getContent(), $match);
    $brakes->forceFill(['archived_at' => now()])->save();

    $this->actingAs($creator)
        ->from(route('operations.canned-jobs.create'))
        ->post(route('operations.canned-jobs.store'), phase1bCreatePayload([
            'category_id' => $brakes->id,
            'review_token' => $match[1],
        ]))
        ->assertSessionHasErrors('category_id');
    expect(WorkTemplate::query()->where('title', 'Front brake service')->exists())->toBeFalse();
});

test('duplicate from an archived category defaults to uncategorized and keeps money blank without pricing', function (): void {
    $creator = phase1bStaff([ArkCapability::CannedJobsCreate->value]);
    $brakes = WorkTemplateCategory::query()->where('key', 'brakes')->firstOrFail();
    $job = phase1bJob('Archived source', ['category_id' => $brakes->id, 'unit_price_cents' => 9900]);
    $brakes->forceFill(['archived_at' => now()])->save();

    $review = $this->actingAs($creator)
        ->post(route('operations.canned-jobs.duplicate', $job))
        ->assertOk()
        ->assertSee('Uncategorized');
    preg_match('/name="review_token" value="([a-f0-9]{64})"/', $review->getContent(), $match);

    $this->actingAs($creator)
        ->post(route('operations.canned-jobs.duplicate', $job), [
            'title' => 'Archived source (copy)',
            'description' => 'Pads',
            'internal_note' => null,
            'recommendation_intent' => 'maintenance',
            'category_id' => '',
            'review_token' => $match[1],
            'lines' => [
                ['type' => 'labor', 'description' => 'Replace pads', 'quantity' => '1.00'],
            ],
        ])
        ->assertRedirect();

    $copy = WorkTemplate::query()->where('title', 'Archived source (copy)')->firstOrFail();
    expect($copy->category_id)->toBeNull()
        ->and($copy->lines->first()->unit_price_cents)->toBeNull();
});

test('manage can keep an archived assignment and bulk move jobs atomically', function (): void {
    $manager = phase1bStaff([
        ArkCapability::CannedJobsManage->value,
        ArkCapability::CannedJobsCreate->value,
    ]);
    $brakes = WorkTemplateCategory::query()->where('key', 'brakes')->firstOrFail();
    $first = phase1bJob('Bulk one', ['category_id' => $brakes->id]);
    $second = phase1bJob('Bulk two');
    $brakes->forceFill(['archived_at' => now()])->save();

    $this->actingAs($manager)
        ->put(route('operations.canned-jobs.update', $first), [
            'title' => 'Bulk one edited',
            'description' => $first->description,
            'category_id' => $brakes->id,
            'updated_at' => $first->updated_at?->toJSON(),
            'lock_version' => $first->lock_version,
            'lines' => [[
                'id' => $first->lines->first()->id,
                'type' => 'labor',
                'description' => 'Replace pads',
                'quantity' => '1.00',
            ]],
        ])
        ->assertRedirect(route('operations.canned-jobs.show', $first));

    expect($first->fresh()->title)->toBe('Bulk one edited')
        ->and((int) $first->fresh()->category_id)->toBe((int) $brakes->id)
        ->and((int) $first->fresh()->lines->first()->unit_price_cents)->toBe(12500);

    $this->actingAs($manager)
        ->post(route('operations.canned-jobs.bulk-category'), [
            'ids' => [$first->id, $second->id],
            'lock_versions' => [
                $first->id => $first->fresh()->lock_version,
                $second->id => $second->lock_version,
            ],
            'category_id' => '',
            'confirmed' => '1',
            'q' => 'Bulk',
            'category' => 'uncategorized',
        ])
        ->assertRedirect(route('operations.canned-jobs.index', [
            'q' => 'Bulk',
            'category' => 'uncategorized',
        ]));

    expect($first->fresh()->category_id)->toBeNull()
        ->and($second->fresh()->category_id)->toBeNull()
        ->and((int) $first->fresh()->lines->first()->unit_price_cents)->toBe(12500)
        ->and($first->fresh()->lines->first()->id)->toBe($first->lines->first()->id);

    $stale = $second->fresh();
    $this->actingAs($manager)
        ->post(route('operations.canned-jobs.bulk-category'), [
            'ids' => [$first->id, $second->id],
            'lock_versions' => [
                $first->id => $first->fresh()->lock_version,
                $second->id => ((int) $stale->lock_version) - 1,
            ],
            'category_id' => WorkTemplateCategory::query()->where('key', 'maintenance')->value('id'),
            'confirmed' => '1',
        ])
        ->assertStatus(409);

    expect($first->fresh()->category_id)->toBeNull()
        ->and($second->fresh()->category_id)->toBeNull();
});

test('forged bulk selections and unauthorized actors cannot assign categories', function (): void {
    $manager = phase1bStaff([ArkCapability::CannedJobsManage->value]);
    $creator = phase1bStaff([ArkCapability::CannedJobsCreate->value]);
    $settingsOnly = phase1bStaff([ArkCapability::SettingsManage->value]);
    $job = phase1bJob('Secure job');
    $brakes = WorkTemplateCategory::query()->where('key', 'brakes')->firstOrFail();

    $this->actingAs($creator)
        ->post(route('operations.canned-jobs.bulk-category'), [
            'ids' => [$job->id],
            'lock_versions' => [$job->id => $job->lock_version],
            'category_id' => $brakes->id,
            'confirmed' => '1',
        ])
        ->assertForbidden();

    $this->actingAs($settingsOnly)
        ->post(route('operations.canned-jobs.categories.store'), ['name' => 'Nope'])
        ->assertForbidden();

    $this->actingAs($manager)
        ->post(route('operations.canned-jobs.bulk-category'), [
            'ids' => [$job->id, 999999],
            'lock_versions' => [$job->id => $job->lock_version, 999999 => 1],
            'category_id' => $brakes->id,
            'confirmed' => '1',
        ])
        ->assertSessionHasErrors('ids');

    $this->actingAs($manager)
        ->post(route('operations.canned-jobs.bulk-category'), [
            'ids' => [$job->id, $job->id],
            'lock_versions' => [$job->id => $job->lock_version],
            'category_id' => $brakes->id,
            'confirmed' => '1',
        ])
        ->assertSessionHasErrors('ids');

    expect($job->fresh()->category_id)->toBeNull();
});

test('retired visibility forged status and settings pointer stay gated', function (): void {
    $manager = phase1bStaff([ArkCapability::CannedJobsManage->value]);
    $advisor = phase1bStaff(role: ArkRole::Advisor);
    $admin = phase1bStaff(role: ArkRole::Admin);
    $retired = phase1bJob('Retired alignment ZX9', ['retired_at' => now()]);

    $this->actingAs($advisor)
        ->get(route('operations.canned-jobs.index', ['status' => 'retired']))
        ->assertForbidden();

    $this->actingAs($advisor)
        ->get(route('operations.canned-jobs.index', ['q' => 'ZX9']))
        ->assertOk()
        ->assertDontSee('Retired alignment ZX9');

    $this->actingAs($advisor)
        ->get(route('operations.canned-jobs.show', $retired))
        ->assertForbidden();

    $this->actingAs($manager)
        ->get(route('operations.canned-jobs.index', ['status' => 'retired']))
        ->assertOk()
        ->assertSee('Retired alignment ZX9');

    $this->actingAs($admin)
        ->get(route('operations.settings.shop.edit', ['section' => 'workflow', 'workflow-tab' => 'saved-work']))
        ->assertOk()
        ->assertSee('Open Canned Jobs')
        ->assertDontSee('Create Common Job')
        ->assertDontSee('Shop library');
});

test('legacy settings alias redirects to the canned jobs show page', function (): void {
    $admin = phase1bStaff(role: ArkRole::Admin);

    $this->actingAs($admin)
        ->post(route('operations.settings.shop.work-templates.store'), phase1bCreatePayload([
            'title' => 'Alias job',
            'lines' => [['type' => 'labor', 'description' => 'Inspect', 'quantity' => '1']],
        ]))
        ->assertRedirect();

    $job = WorkTemplate::query()->where('title', 'Alias job')->firstOrFail();

    $this->actingAs($admin)
        ->post(route('operations.settings.shop.work-templates.store'), phase1bCreatePayload([
            'title' => 'Alias job two',
            'lines' => [['type' => 'labor', 'description' => 'Inspect', 'quantity' => '1']],
        ]))
        ->assertRedirect(route('operations.canned-jobs.show', WorkTemplate::query()->where('title', 'Alias job two')->firstOrFail()));

    expect($job->title)->toBe('Alias job');
});

test('category changes do not alter labor rates or catalog money', function (): void {
    $manager = phase1bStaff([ArkCapability::CannedJobsManage->value]);
    $job = phase1bJob('Rate isolation');
    $before = ShopSettings::current()->laborCategories();
    $brakes = WorkTemplateCategory::query()->where('key', 'brakes')->firstOrFail();

    $this->actingAs($manager)
        ->patch(route('operations.canned-jobs.categories.update', $brakes), [
            'name' => 'Brake service',
            'labor_categories' => [['key' => 'diagnostic', 'rate' => '1.00']],
        ])
        ->assertRedirect();

    $this->actingAs($manager)
        ->put(route('operations.canned-jobs.update', $job), [
            'title' => $job->title,
            'description' => $job->description,
            'category_id' => $brakes->id,
            'updated_at' => $job->updated_at?->toJSON(),
            'lock_version' => $job->lock_version,
            'unit_price' => '1.00',
            'lines' => [[
                'id' => $job->lines->first()->id,
                'type' => 'labor',
                'description' => 'Replace pads',
                'quantity' => '1.00',
            ]],
        ])
        ->assertRedirect();

    expect(ShopSettings::current()->laborCategories())->toBe($before)
        ->and((int) $job->fresh()->lines->first()->unit_price_cents)->toBe(12500)
        ->and((int) $job->fresh()->category_id)->toBe((int) $brakes->id);
});

function phase1bDropCategoryColumn(): void
{
    Schema::disableForeignKeyConstraints();

    try {
        Schema::table('work_templates', function ($table): void {
            $table->dropForeign(['category_id']);
        });
    } catch (Throwable) {
    }

    try {
        Schema::table('work_templates', function ($table): void {
            $table->dropIndex('work_tpl_category_idx');
        });
    } catch (Throwable) {
    }

    if (Schema::hasColumn('work_templates', 'category_id')) {
        Schema::table('work_templates', function ($table): void {
            $table->dropColumn('category_id');
        });
    }

    Schema::enableForeignKeyConstraints();
    SchemaPresence::flush();
}

test('missing category table and missing category column fail safely', function (): void {
    $admin = phase1bStaff(role: ArkRole::Admin);
    $job = phase1bJob('Schema gap');

    phase1bDropCategoryColumn();

    expect(WorkTemplateCategoryCatalog::schemaReady())->toBeFalse()
        ->and(WorkTemplateCategoryCatalog::tableReady())->toBeTrue()
        ->and(WorkTemplateCategoryCatalog::columnReady())->toBeFalse();

    $this->actingAs($admin)
        ->get(route('operations.canned-jobs.index'))
        ->assertOk()
        ->assertSee('Schema gap')
        ->assertSee('Uncategorized')
        ->assertDontSee('Categories');

    $this->actingAs($admin)
        ->get(route('operations.canned-jobs.categories.index'))
        ->assertNotFound();

    $this->actingAs($admin)
        ->from(route('operations.canned-jobs.create'))
        ->post(route('operations.canned-jobs.store'), phase1bCreatePayload([
            'title' => 'Reviewed category gap',
            'category_id' => 1,
        ]))
        ->assertSessionHasErrors('category_id');
    expect(WorkTemplate::query()->where('title', 'Reviewed category gap')->exists())->toBeFalse();

    $this->actingAs($admin)
        ->post(route('operations.canned-jobs.store'), phase1bCreatePayload([
            'title' => 'Compatible create',
        ]))
        ->assertRedirect();
    expect(WorkTemplate::query()->where('title', 'Compatible create')->exists())->toBeTrue();

    Schema::drop('work_template_categories');
    SchemaPresence::flush();

    expect(WorkTemplateCategoryCatalog::tableReady())->toBeFalse();

    $this->actingAs($admin)
        ->get(route('operations.canned-jobs.show', $job))
        ->assertOk()
        ->assertSee('Uncategorized');

    $this->actingAs($admin)
        ->getJson(route('operations.work-templates.search', ['q' => 'Schema gap']))
        ->assertOk()
        ->assertJsonFragment(['title' => 'Schema gap']);
});

test('missing category table alone keeps jobs readable as uncategorized', function (): void {
    $admin = phase1bStaff(role: ArkRole::Admin);
    $job = phase1bJob('Table gap');

    Schema::disableForeignKeyConstraints();
    Schema::drop('work_template_categories');
    Schema::enableForeignKeyConstraints();
    SchemaPresence::flush();

    expect(WorkTemplateCategoryCatalog::tableReady())->toBeFalse()
        ->and(WorkTemplateCategoryCatalog::columnReady())->toBeTrue()
        ->and(WorkTemplateCategoryCatalog::schemaReady())->toBeFalse();

    $this->actingAs($admin)
        ->get(route('operations.canned-jobs.index'))
        ->assertOk()
        ->assertSee('Table gap')
        ->assertSee('Uncategorized')
        ->assertDontSee('Categories');

    $this->actingAs($admin)
        ->get(route('operations.canned-jobs.categories.index'))
        ->assertNotFound();

    $this->actingAs($admin)
        ->from(route('operations.canned-jobs.create'))
        ->post(route('operations.canned-jobs.store'), phase1bCreatePayload([
            'title' => 'Reviewed table gap',
            'category_id' => 1,
        ]))
        ->assertSessionHasErrors('category_id');

    $this->actingAs($admin)
        ->get(route('operations.canned-jobs.show', $job))
        ->assertOk()
        ->assertSee('Uncategorized');
});

test('separate shop databases keep overlapping category identifiers isolated', function (): void {
    $original = config('database.default');

    config([
        'database.connections.tenant_a' => [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
            'foreign_key_constraints' => true,
        ],
        'database.connections.tenant_b' => [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
            'foreign_key_constraints' => true,
        ],
    ]);

    try {
        $this->artisan('migrate', ['--database' => 'tenant_a', '--force' => true]);
        $this->artisan('migrate', ['--database' => 'tenant_b', '--force' => true]);

        DB::setDefaultConnection('tenant_a');
        SchemaPresence::flush();
        WorkTemplateCategoryCatalog::seedDefaults();
        $categoryA = WorkTemplateCategory::query()->where('key', 'brakes')->firstOrFail();
        $jobA = phase1bJob('Tenant A brakes', ['category_id' => $categoryA->id]);

        DB::setDefaultConnection('tenant_b');
        SchemaPresence::flush();
        WorkTemplateCategoryCatalog::seedDefaults();
        $categoryB = WorkTemplateCategory::query()->where('key', 'brakes')->firstOrFail();
        phase1bJob('Tenant B brakes', ['category_id' => $categoryB->id]);

        expect($categoryA->id)->toBe($categoryB->id)
            ->and($jobA->id)->toBe(WorkTemplate::query()->where('title', 'Tenant B brakes')->value('id'))
            ->and(WorkTemplate::query()->where('title', 'Tenant A brakes')->exists())->toBeFalse()
            ->and(WorkTemplateCategory::query()->whereKey($categoryA->id)->value('key'))->toBe('brakes');

        DB::setDefaultConnection('tenant_a');
        SchemaPresence::flush();
        expect(WorkTemplate::query()->whereKey($jobA->id)->value('title'))->toBe('Tenant A brakes')
            ->and(WorkTemplate::query()->where('title', 'Tenant B maintenance')->exists())->toBeFalse();
    } finally {
        DB::setDefaultConnection($original);
        config(['database.default' => $original]);
        SchemaPresence::flush();
    }
});

test('pagination remains stable for identical titles', function (): void {
    $admin = phase1bStaff(role: ArkRole::Admin);

    foreach (range(1, 51) as $index) {
        phase1bJob('Same title', ['position' => $index]);
    }

    $first = $this->actingAs($admin)->get(route('operations.canned-jobs.index'))->assertOk();
    $second = $this->actingAs($admin)->get(route('operations.canned-jobs.index', ['page' => 2]))->assertOk();

    preg_match_all('/canned-jobs\\/(\\d+)/', $first->getContent(), $firstIds);
    preg_match_all('/canned-jobs\\/(\\d+)/', $second->getContent(), $secondIds);

    $pageOne = array_values(array_unique($firstIds[1]));
    $pageTwo = array_values(array_unique($secondIds[1]));

    expect($pageOne)->toHaveCount(50)
        ->and($pageTwo)->not->toBeEmpty()
        ->and(array_intersect($pageOne, $pageTwo))->toBe([]);

    $filtered = $this->actingAs($admin)
        ->get(route('operations.canned-jobs.index', ['q' => 'Same title', 'page' => 2]))
        ->assertOk();
    expect($filtered->getContent())->toContain('q=Same%20title')
        ->and($filtered->getContent())->toContain('Same title');
});

test('category authorization rejects forged and unauthorized http mutations', function (): void {
    $none = phase1bStaff();
    $creator = phase1bStaff([ArkCapability::CannedJobsCreate->value]);
    $pricer = phase1bStaff([ArkCapability::CannedJobsPricing->value]);
    $settingsOnly = phase1bStaff([ArkCapability::SettingsManage->value]);
    $manager = phase1bStaff([ArkCapability::CannedJobsManage->value]);
    $job = phase1bJob('Guarded job');
    $brakes = WorkTemplateCategory::query()->where('key', 'brakes')->firstOrFail();
    $cooling = WorkTemplateCategory::query()->where('key', 'cooling_system')->firstOrFail();

    $this->actingAs($none)->get(route('operations.canned-jobs.index'))->assertForbidden();
    $this->actingAs($creator)->get(route('operations.canned-jobs.categories.index'))->assertForbidden();
    $this->actingAs($creator)->post(route('operations.canned-jobs.categories.store'), ['name' => 'Nope'])->assertForbidden();
    $this->actingAs($pricer)->post(route('operations.canned-jobs.categories.store'), ['name' => 'Priced'])->assertForbidden();
    $this->actingAs($settingsOnly)->post(route('operations.canned-jobs.bulk-category'), [
        'ids' => [$job->id],
        'lock_versions' => [$job->id => $job->lock_version],
        'category_id' => $brakes->id,
        'confirmed' => '1',
    ])->assertForbidden();

    $cooling->forceFill(['archived_at' => now()])->save();
    $this->actingAs($creator)
        ->from(route('operations.canned-jobs.create'))
        ->post(route('operations.canned-jobs.store'), phase1bCreatePayload([
            'category_id' => $cooling->id,
        ]))
        ->assertSessionHasErrors('category_id');

    $this->actingAs($manager)
        ->put(route('operations.canned-jobs.update', $job), [
            'title' => $job->title,
            'category_id' => 999999,
            'updated_at' => $job->updated_at?->toJSON(),
            'lock_version' => $job->lock_version,
            'lines' => [['id' => $job->lines->first()->id, 'type' => 'labor', 'description' => 'Replace pads', 'quantity' => '1.00']],
        ])
        ->assertSessionHasErrors('category_id');
    expect($job->fresh()->category_id)->toBeNull();

    $this->actingAs($manager)
        ->put(route('operations.canned-jobs.update', $job), [
            'title' => 'Should not save',
            'category_id' => $brakes->id,
            'updated_at' => $job->updated_at?->toJSON(),
            'lock_version' => 99,
            'lines' => [['id' => $job->lines->first()->id, 'type' => 'labor', 'description' => 'Replace pads', 'quantity' => '1.00']],
        ])
        ->assertStatus(409);
    expect($job->fresh()->title)->toBe('Guarded job');

    $manager->revokePermissionTo(ArkCapability::CannedJobsManage->value);
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $this->actingAs($manager->fresh())
        ->post(route('operations.canned-jobs.categories.store'), ['name' => 'Revoked'])
        ->assertForbidden();
});

test('create-only review replay and settings alias keep category and redirect to the library', function (): void {
    $creator = phase1bStaff([ArkCapability::CannedJobsCreate->value]);
    $brakes = WorkTemplateCategory::query()->where('key', 'brakes')->firstOrFail();

    $review = $this->actingAs($creator)
        ->post(route('operations.settings.shop.work-templates.store'), phase1bCreatePayload([
            'title' => 'Alias reviewed',
            'category_id' => $brakes->id,
        ]))
        ->assertOk()
        ->assertSee('Brakes');
    preg_match('/name="review_token" value="([a-f0-9]{64})"/', $review->getContent(), $match);

    $this->actingAs($creator)
        ->post(route('operations.settings.shop.work-templates.store'), phase1bCreatePayload([
            'title' => 'Alias reviewed',
            'category_id' => $brakes->id,
            'review_token' => $match[1],
        ]))
        ->assertRedirect();

    $job = WorkTemplate::query()->where('title', 'Alias reviewed')->firstOrFail();
    expect((int) $job->category_id)->toBe((int) $brakes->id);

    $this->actingAs($creator)
        ->post(route('operations.canned-jobs.store'), phase1bCreatePayload([
            'title' => 'Alias reviewed',
            'category_id' => $brakes->id,
            'review_token' => $match[1],
        ]))
        ->assertForbidden();
    expect(WorkTemplate::query()->where('title', 'Alias reviewed')->count())->toBe(1);
});

test('duplicate from an active category keeps the reviewed category', function (): void {
    $creator = phase1bStaff([ArkCapability::CannedJobsCreate->value]);
    $brakes = WorkTemplateCategory::query()->where('key', 'brakes')->firstOrFail();
    $job = phase1bJob('Active source', ['category_id' => $brakes->id]);

    $review = $this->actingAs($creator)
        ->post(route('operations.canned-jobs.duplicate', $job), ['category_id' => $brakes->id])
        ->assertOk()
        ->assertSee('Brakes');
    preg_match('/name="review_token" value="([a-f0-9]{64})"/', $review->getContent(), $match);

    $this->actingAs($creator)
        ->post(route('operations.canned-jobs.duplicate', $job), [
            'title' => 'Active source (copy)',
            'description' => 'Pads',
            'internal_note' => null,
            'recommendation_intent' => 'maintenance',
            'category_id' => $brakes->id,
            'review_token' => $match[1],
            'lines' => [
                ['type' => 'labor', 'description' => 'Replace pads', 'quantity' => '1.00'],
            ],
        ])
        ->assertRedirect(route('operations.canned-jobs.show', WorkTemplate::query()->where('title', 'Active source (copy)')->firstOrFail()));

    $copy = WorkTemplate::query()->where('title', 'Active source (copy)')->firstOrFail();
    expect((int) $copy->category_id)->toBe((int) $brakes->id)
        ->and($copy->lines->first()->unit_price_cents)->toBeNull();
});

test('empty catalog and no-match states name the condition', function (): void {
    $admin = phase1bStaff(role: ArkRole::Admin);

    $this->actingAs($admin)
        ->get(route('operations.canned-jobs.index'))
        ->assertOk()
        ->assertSee('No canned jobs yet.')
        ->assertSee('New Canned Job');

    phase1bJob('Only job');

    $this->actingAs($admin)
        ->get(route('operations.canned-jobs.index', ['q' => 'no-such-job']))
        ->assertOk()
        ->assertSee('No canned jobs match these filters.')
        ->assertSee('Clear Search');
});

test('reserved category keys stay unavailable', function (): void {
    $admin = phase1bStaff(role: ArkRole::Admin);

    $this->actingAs($admin)
        ->post(route('operations.canned-jobs.categories.store'), ['name' => 'All'])
        ->assertRedirect();

    $created = WorkTemplateCategory::query()->where('name', 'All')->firstOrFail();
    expect($created->key)->not->toBeIn(['all', 'uncategorized']);
});
