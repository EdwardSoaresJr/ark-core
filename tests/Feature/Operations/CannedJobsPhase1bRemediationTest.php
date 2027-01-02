<?php

use App\Ark\Operations\Customers\Customer;
use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Ark\Operations\RepairOrders\RepairOrderLineType;
use App\Ark\Operations\RepairOrders\RepairOrderStatus;
use App\Ark\Operations\Settings\ShopSettings;
use App\Ark\Operations\Vehicles\Vehicle;
use App\Ark\Operations\WorkTemplates\ApplyWorkTemplateAction;
use App\Ark\Operations\WorkTemplates\CannedJobCreateReview;
use App\Ark\Operations\WorkTemplates\WorkTemplate;
use App\Ark\Operations\WorkTemplates\WorkTemplateCategory;
use App\Ark\Operations\WorkTemplates\WorkTemplateCategoryCatalog;
use App\Ark\Runtime\Authorization\ArkCapability;
use App\Ark\Runtime\Authorization\ArkRole;
use App\Ark\Runtime\Database\SchemaPresence;
use App\Models\User;
use Database\Seeders\ArkAuthorizationSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\Support\Phase1bArchiveRace;

beforeEach(function (): void {
    $this->seed(ArkAuthorizationSeeder::class);
    WorkTemplateCategoryCatalog::seedDefaults();
});

function phase1bRemediationStaff(array $permissions = [], ?ArkRole $role = null): User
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

function phase1bRemediationJob(string $title, array $overrides = []): WorkTemplate
{
    $template = WorkTemplate::query()->create([
        'title' => $title,
        'description' => $overrides['description'] ?? 'Pads',
        'internal_note' => $overrides['internal_note'] ?? null,
        'position' => $overrides['position'] ?? 1,
        'category_id' => $overrides['category_id'] ?? null,
        'lock_version' => 1,
    ]);

    $template->lines()->create([
        'type' => RepairOrderLineType::Labor,
        'description' => 'Replace pads',
        'quantity' => $overrides['quantity'] ?? '1.00',
        'unit_price_cents' => $overrides['unit_price_cents'] ?? 12500,
        'position' => 1,
    ]);

    return $template->fresh(['lines', 'category']);
}

function phase1bRemediationPayload(array $overrides = []): array
{
    return array_merge([
        'title' => 'Front brake service',
        'description' => 'Pads and rotors',
        'internal_note' => 'Torque wheels',
        'recommendation_intent' => 'maintenance',
        'recommendation_posture' => 'should_do',
        'lines' => [
            ['type' => 'labor', 'description' => 'Replace pads', 'quantity' => '1.50'],
            ['type' => 'part', 'description' => 'Pads', 'quantity' => '0'],
        ],
    ], $overrides);
}

/**
 * @return list<mixed>
 */
function phase1bMalformedIdentifiers(): array
{
    return ['1.5', '1e2', '01', '+3', '-1', ' 1a', 'true', true, false, ['1'], '999999999999999999999', '0'];
}

test('malformed category identifiers and lock versions are rejected without writes', function (): void {
    $manager = phase1bRemediationStaff([
        ArkCapability::CannedJobsManage->value,
        ArkCapability::CannedJobsCreate->value,
        ArkCapability::CannedJobsPricing->value,
    ]);
    $creator = phase1bRemediationStaff([ArkCapability::CannedJobsCreate->value]);
    $brakes = WorkTemplateCategory::query()->where('key', 'brakes')->firstOrFail();
    $first = phase1bRemediationJob('Alpha job', ['category_id' => $brakes->id]);
    $second = phase1bRemediationJob('Beta job');

    foreach (phase1bMalformedIdentifiers() as $malformed) {
        $this->actingAs($creator)
            ->from(route('operations.canned-jobs.create'))
            ->post(route('operations.canned-jobs.store'), phase1bRemediationPayload([
                'title' => 'Malformed create',
                'category_id' => $malformed,
            ]))
            ->assertSessionHasErrors('category_id');

        $this->actingAs($manager)
            ->from(route('operations.canned-jobs.show', $first))
            ->put(route('operations.canned-jobs.update', $first), [
                'title' => 'Should not save',
                'category_id' => $malformed,
                'updated_at' => $first->updated_at?->toJSON(),
                'lock_version' => $first->lock_version,
                'lines' => [[
                    'id' => $first->lines->first()->id,
                    'type' => 'labor',
                    'description' => 'Replace pads',
                    'quantity' => '1.00',
                ]],
            ])
            ->assertSessionHasErrors('category_id');

        $this->actingAs($manager)
            ->from(route('operations.canned-jobs.show', $first))
            ->put(route('operations.canned-jobs.update', $first), [
                'title' => 'Should not save version',
                'category_id' => $brakes->id,
                'updated_at' => $first->updated_at?->toJSON(),
                'lock_version' => $malformed,
                'lines' => [[
                    'id' => $first->lines->first()->id,
                    'type' => 'labor',
                    'description' => 'Replace pads',
                    'quantity' => '1.00',
                ]],
            ])
            ->assertSessionHasErrors('lock_version');

        $this->actingAs($manager)
            ->post(route('operations.canned-jobs.bulk-category'), [
                'ids' => [$malformed],
                'lock_versions' => ['1' => $first->lock_version],
                'category_id' => $brakes->id,
                'confirmed' => '1',
            ])
            ->assertSessionHasErrors('ids');

        $this->actingAs($manager)
            ->post(route('operations.canned-jobs.bulk-category'), [
                'ids' => [$first->id, $second->id],
                'lock_versions' => [
                    $first->id => $first->lock_version,
                    $second->id => $malformed,
                ],
                'category_id' => '',
                'confirmed' => '1',
            ])
            ->assertSessionHasErrors('lock_version');

        $this->actingAs($manager)
            ->from(route('operations.canned-jobs.categories.index'))
            ->patch(route('operations.canned-jobs.categories.reorder'), [
                'category_id' => $malformed,
                'direction' => 'up',
            ])
            ->assertSessionHasErrors('category_id');
    }

    $this->actingAs($creator)
        ->from(route('operations.canned-jobs.create'))
        ->post(route('operations.canned-jobs.store'), phase1bRemediationPayload([
            'category_id' => (string) $brakes->id,
        ]))
        ->assertOk();

    expect($first->fresh()->title)->toBe('Alpha job')
        ->and((int) $first->fresh()->category_id)->toBe((int) $brakes->id)
        ->and($second->fresh()->category_id)->toBeNull()
        ->and(WorkTemplate::query()->where('title', 'Malformed create')->exists())->toBeFalse()
        ->and(WorkTemplate::query()->where('title', 'Should not save')->exists())->toBeFalse();
});

test('review fingerprints do not collapse malformed and valid category values', function (): void {
    $review = app(CannedJobCreateReview::class);
    $valid = phase1bRemediationPayload(['category_id' => 3]);
    $fraction = phase1bRemediationPayload(['category_id' => '3.0']);
    $scientific = phase1bRemediationPayload(['category_id' => '3e0']);

    expect($review->fingerprint($valid))->not->toBe($review->fingerprint($fraction))
        ->and($review->fingerprint($valid))->not->toBe($review->fingerprint($scientific))
        ->and($review->fingerprint($fraction))->not->toBe($review->fingerprint($scientific));
});

test('legitimate html digit strings remain accepted for category and version inputs', function (): void {
    $manager = phase1bRemediationStaff([
        ArkCapability::CannedJobsManage->value,
        ArkCapability::CannedJobsCreate->value,
    ]);
    $brakes = WorkTemplateCategory::query()->where('key', 'brakes')->firstOrFail();
    $job = phase1bRemediationJob('Digit job');

    $this->actingAs($manager)
        ->post(route('operations.canned-jobs.store'), phase1bRemediationPayload([
            'title' => 'Digit create',
            'category_id' => (string) $brakes->id,
        ]))
        ->assertRedirect();

    $created = WorkTemplate::query()->where('title', 'Digit create')->firstOrFail();
    expect((int) $created->category_id)->toBe((int) $brakes->id);

    $this->actingAs($manager)
        ->put(route('operations.canned-jobs.update', $job), [
            'title' => 'Digit job edited',
            'description' => $job->description,
            'category_id' => (string) $brakes->id,
            'updated_at' => $job->updated_at?->toJSON(),
            'lock_version' => (string) $job->lock_version,
            'lines' => [[
                'id' => (string) $job->lines->first()->id,
                'type' => 'labor',
                'description' => 'Replace pads',
                'quantity' => '1.00',
            ]],
        ])
        ->assertRedirect();

    $this->actingAs($manager)
        ->post(route('operations.canned-jobs.bulk-category'), [
            'ids' => [(string) $job->id],
            'lock_versions' => [(string) $job->id => (string) $job->fresh()->lock_version],
            'category_id' => '',
            'confirmed' => '1',
        ])
        ->assertRedirect();

    expect($job->fresh()->title)->toBe('Digit job edited')
        ->and($job->fresh()->category_id)->toBeNull();
});

test('category keys stay within 64 characters and remain immutable', function (): void {
    $admin = phase1bRemediationStaff(role: ArkRole::Admin);
    $long = str_repeat('D', 80);
    $this->actingAs($admin)
        ->post(route('operations.canned-jobs.categories.store'), ['name' => $long])
        ->assertRedirect();

    $created = WorkTemplateCategory::query()->where('name', trim($long))->firstOrFail();
    expect(strlen($created->key))->toBeLessThanOrEqual(64);

    $this->actingAs($admin)
        ->post(route('operations.canned-jobs.categories.store'), ['name' => '!!!'])
        ->assertRedirect();
    $punctuation = WorkTemplateCategory::query()->where('name', '!!!')->firstOrFail();
    expect($punctuation->key)->not->toBeIn(['all', 'uncategorized'])
        ->and(strlen($punctuation->key))->toBeLessThanOrEqual(64);

    $this->actingAs($admin)
        ->post(route('operations.canned-jobs.categories.store'), ['name' => 'Café brakes'])
        ->assertRedirect();
    $unicode = WorkTemplateCategory::query()->where('name', 'Café brakes')->firstOrFail();
    expect($unicode->key)->not->toBe('')
        ->and(strlen($unicode->key))->toBeLessThanOrEqual(64);

    $this->actingAs($admin)
        ->post(route('operations.canned-jobs.categories.store'), ['name' => 'Foo Bar'])
        ->assertRedirect();
    $this->actingAs($admin)
        ->post(route('operations.canned-jobs.categories.store'), ['name' => 'Foo-Bar'])
        ->assertRedirect();
    $keys = WorkTemplateCategory::query()->whereIn('name', ['Foo Bar', 'Foo-Bar'])->pluck('key');
    expect($keys->unique()->count())->toBe(2)
        ->and($keys->every(fn (string $key): bool => strlen($key) <= 64))->toBeTrue();

    $original = $created->key;
    $this->actingAs($admin)
        ->patch(route('operations.canned-jobs.categories.update', $created), ['name' => 'Renamed long category'])
        ->assertRedirect();
    expect($created->fresh()->key)->toBe($original);
});

test('duplicate positions recover and move up still changes order', function (): void {
    $admin = phase1bRemediationStaff(role: ArkRole::Admin);
    $indexes = collect(Schema::getIndexes('work_template_categories'))->pluck('name');
    if ($indexes->contains('work_tpl_cat_position_unique')) {
        Schema::table('work_template_categories', function ($table): void {
            $table->dropUnique('work_tpl_cat_position_unique');
        });
    }

    $ordered = WorkTemplateCategory::query()->ordered()->get();
    $first = $ordered[0];
    $second = $ordered[1];
    $first->forceFill(['position' => 4])->save();
    $second->forceFill(['position' => 4])->save();

    $this->actingAs($admin)
        ->patch(route('operations.canned-jobs.categories.reorder'), [
            'category_id' => (string) $second->id,
            'direction' => 'up',
        ])
        ->assertRedirect();

    $after = WorkTemplateCategory::query()->ordered()->get();
    $secondIndex = $after->search(fn (WorkTemplateCategory $category): bool => (int) $category->id === (int) $second->id);
    $firstIndex = $after->search(fn (WorkTemplateCategory $category): bool => (int) $category->id === (int) $first->id);
    expect($secondIndex)->toBeInt()
        ->and($firstIndex)->toBeInt()
        ->and($secondIndex)->toBeLessThan($firstIndex)
        ->and($after->pluck('position')->unique()->count())->toBe($after->count());
});

test('back from create review restores the entered definition and rejects the abandoned token', function (): void {
    $creator = phase1bRemediationStaff([
        ArkCapability::CannedJobsCreate->value,
        ArkCapability::CannedJobsPricing->value,
    ]);
    $brakes = WorkTemplateCategory::query()->where('key', 'brakes')->firstOrFail();
    $payload = phase1bRemediationPayload([
        'title' => 'Keep this title',
        'description' => 'Keep this description',
        'internal_note' => 'Keep this note',
        'category_id' => $brakes->id,
        'lines' => [
            ['type' => 'labor', 'description' => 'Inspect', 'quantity' => '0', 'unit_price' => '10.00', 'part_cost' => ''],
            ['type' => 'part', 'description' => 'Filter', 'quantity' => '', 'unit_price' => '', 'part_cost' => '2.50'],
        ],
    ]);

    $review = $this->actingAs($creator)
        ->post(route('operations.canned-jobs.store'), $payload)
        ->assertOk()
        ->assertSee('Keep this title')
        ->assertSee('· 0');
    preg_match('/name="review_token" value="([a-f0-9]{64})"/', $review->getContent(), $match);
    preg_match('/href="([^"]*resume=1[^"]*)"/', $review->getContent(), $back);

    $resume = $this->actingAs($creator)
        ->get($back[1])
        ->assertOk()
        ->assertSee('Keep this title')
        ->assertSee('Keep this description')
        ->assertSee('Keep this note')
        ->assertSee('value="'.$brakes->id.'" selected', false)
        ->assertSee('10.00')
        ->assertSee('2.50');

    expect($resume->getContent())->toContain('Inspect')
        ->and($resume->getContent())->toContain('Filter')
        ->and($resume->getContent())->toContain('\\u0022quantity\\u0022:\\u00220\\u0022');

    $this->actingAs($creator)
        ->post(route('operations.canned-jobs.store'), array_merge($payload, [
            'review_token' => $match[1],
        ]))
        ->assertForbidden();
    expect(WorkTemplate::query()->where('title', 'Keep this title')->exists())->toBeFalse();

    $again = $this->actingAs($creator)
        ->post(route('operations.canned-jobs.store'), array_merge($payload, [
            'title' => 'Keep this title corrected',
        ]))
        ->assertOk();
    preg_match('/name="review_token" value="([a-f0-9]{64})"/', $again->getContent(), $fresh);

    $this->actingAs($creator)
        ->post(route('operations.canned-jobs.store'), array_merge($payload, [
            'title' => 'Keep this title corrected',
            'review_token' => $fresh[1],
        ]))
        ->assertRedirect();

    $job = WorkTemplate::query()->where('title', 'Keep this title corrected')->firstOrFail();
    expect($job->description)->toBe('Keep this description')
        ->and($job->internal_note)->toBe('Keep this note')
        ->and((int) $job->category_id)->toBe((int) $brakes->id)
        ->and((float) $job->lines->first()->quantity)->toBe(0.0)
        ->and((int) $job->lines->first()->unit_price_cents)->toBe(1000);
});

test('create resume does not restore unauthorized catalog money', function (): void {
    $creator = phase1bRemediationStaff([ArkCapability::CannedJobsCreate->value]);
    $payload = phase1bRemediationPayload(['title' => 'Blank money draft']);

    $this->actingAs($creator)
        ->post(route('operations.canned-jobs.store'), $payload)
        ->assertOk();

    $draft = session(CannedJobCreateReview::DRAFT_KEY);
    $draft['payload']['lines'][0]['unit_price'] = '99.00';
    $draft['payload']['lines'][0]['part_cost'] = '12.00';
    session([CannedJobCreateReview::DRAFT_KEY => $draft]);

    $this->actingAs($creator)
        ->get(route('operations.canned-jobs.create', ['resume' => 1]))
        ->assertOk()
        ->assertSee('data-canned-job-create-guidance', false)
        ->assertSee('Review the complete definition before the first save.')
        ->assertSee('Blank money draft')
        ->assertDontSee('99.00')
        ->assertDontSee('12.00');
});

test('duplicate review back returns to the source job with the chosen category', function (): void {
    $creator = phase1bRemediationStaff([ArkCapability::CannedJobsCreate->value]);
    $brakes = WorkTemplateCategory::query()->where('key', 'brakes')->firstOrFail();
    $cooling = WorkTemplateCategory::query()->where('key', 'cooling_system')->firstOrFail();
    $job = phase1bRemediationJob('Duplicate source', ['category_id' => $brakes->id]);

    $review = $this->actingAs($creator)
        ->post(route('operations.canned-jobs.duplicate', $job), ['category_id' => $cooling->id])
        ->assertOk()
        ->assertSee('Cooling System');
    preg_match('/name="review_token" value="([a-f0-9]{64})"/', $review->getContent(), $match);
    preg_match('/href="([^"]*duplicate_category='.$cooling->id.'[^"]*)"/', $review->getContent(), $back);

    $this->actingAs($creator)
        ->get(html_entity_decode($back[1]))
        ->assertOk()
        ->assertSee('Duplicate source')
        ->assertSee('value="'.$cooling->id.'" selected', false);

    $this->actingAs($creator)
        ->post(route('operations.canned-jobs.duplicate', $job), [
            'title' => 'Duplicate source (copy)',
            'description' => 'Pads',
            'internal_note' => null,
            'recommendation_intent' => 'maintenance',
            'category_id' => $cooling->id,
            'review_token' => $match[1],
            'lines' => [
                ['type' => 'labor', 'description' => 'Replace pads', 'quantity' => '1.00'],
            ],
        ])
        ->assertForbidden();
    expect(WorkTemplate::query()->where('title', 'Duplicate source (copy)')->exists())->toBeFalse();
});

test('recovery repairs missing constraints and preserves shop category state', function (): void {
    $admin = phase1bRemediationStaff(role: ArkRole::Admin);
    $brakes = WorkTemplateCategory::query()->where('key', 'brakes')->firstOrFail();
    $indexes = collect(Schema::getIndexes('work_template_categories'))->pluck('name');
    if ($indexes->contains('work_tpl_cat_position_unique')) {
        Schema::table('work_template_categories', function ($table): void {
            $table->dropUnique('work_tpl_cat_position_unique');
        });
    }
    $brakes->forceFill(['name' => 'Brake service', 'archived_at' => now(), 'position' => 9])->save();
    WorkTemplateCategory::query()->where('key', 'other')->update(['position' => 9]);

    Schema::disableForeignKeyConstraints();
    try {
        Schema::table('work_templates', function ($table): void {
            $table->dropForeign('work_tpl_category_fk');
        });
    } catch (Throwable) {
    }
    try {
        Schema::table('work_templates', function ($table): void {
            $table->dropIndex('work_tpl_category_idx');
        });
    } catch (Throwable) {
    }
    Schema::enableForeignKeyConstraints();
    SchemaPresence::flush();

    $migration = require database_path('migrations/2026_12_17_010000_canned_jobs_phase_1b_category_recovery.php');
    $migration->up();
    $migration->up();

    $indexes = collect(Schema::getIndexes('work_templates'));
    $foreign = collect(Schema::getForeignKeys('work_templates'));
    expect($indexes->contains(fn (array $index): bool => in_array('category_id', $index['columns'] ?? [], true)))->toBeTrue()
        ->and($foreign->contains(fn (array $key): bool => in_array('category_id', $key['columns'] ?? [], true)))->toBeTrue()
        ->and($brakes->fresh()->name)->toBe('Brake service')
        ->and($brakes->fresh()->isArchived())->toBeTrue()
        ->and(WorkTemplateCategory::query()->pluck('position')->unique()->count())->toBe(WorkTemplateCategory::query()->count());

    WorkTemplateCategory::query()->where('key', 'diagnostics')->delete();
    WorkTemplateCategory::query()->create([
        'key' => 'shop_custom',
        'name' => 'Diagnostics',
        'position' => 20,
        'is_system' => false,
    ]);
    WorkTemplateCategoryCatalog::seedDefaults();
    $seeded = WorkTemplateCategory::query()->where('key', 'diagnostics')->firstOrFail();
    expect($seeded->name)->not->toBe('Diagnostics')
        ->and(WorkTemplateCategory::query()->where('key', 'brakes')->value('name'))->toBe('Brake service');

    $this->actingAs($admin)
        ->get(route('operations.canned-jobs.index'))
        ->assertOk();
});

test('missing category column can be recovered and apply still works without category schema', function (): void {
    $admin = phase1bRemediationStaff(role: ArkRole::Admin);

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
    Schema::table('work_templates', function ($table): void {
        $table->dropColumn('category_id');
    });
    Schema::enableForeignKeyConstraints();
    SchemaPresence::flush();

    expect(WorkTemplateCategoryCatalog::columnReady())->toBeFalse();
    $jobId = DB::table('work_templates')->insertGetId([
        'title' => 'Apply gap',
        'description' => 'Pads',
        'position' => 1,
        'lock_version' => 1,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    DB::table('work_template_lines')->insert([
        'work_template_id' => $jobId,
        'type' => 'labor',
        'description' => 'Replace pads',
        'quantity' => '1.00',
        'unit_price_cents' => 12500,
        'position' => 1,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $job = WorkTemplate::query()->with('lines')->findOrFail($jobId);
    expect($job->lines)->not->toBeEmpty();

    ShopSettings::current()->update(['parts_matrices' => ShopSettings::DEFAULT_PARTS_MATRICES]);
    $customer = Customer::query()->create([
        'first_name' => 'Template',
        'last_name' => 'Customer',
        'phone' => '555-0400',
    ]);
    $vehicle = Vehicle::query()->create([
        'customer_id' => $customer->id,
        'year' => 2018,
        'make' => 'Ford',
        'model' => 'F-150',
    ]);
    $repairOrder = RepairOrder::query()->create([
        'customer_id' => $customer->id,
        'vehicle_id' => $vehicle->id,
        'status' => RepairOrderStatus::Estimate,
        'concern_summary' => 'Saved work test',
        'commercial_pricing_profile' => null,
    ]);

    $result = app(ApplyWorkTemplateAction::class)->handle($repairOrder, $job->fresh('lines'), $admin);
    expect($result)->not->toBeNull()
        ->and($repairOrder->fresh()->concerns()->count())->toBeGreaterThan(0);

    $migration = require database_path('migrations/2026_12_17_010000_canned_jobs_phase_1b_category_recovery.php');
    $migration->up();
    SchemaPresence::flush();

    expect(Schema::hasColumn('work_templates', 'category_id'))->toBeTrue()
        ->and(WorkTemplateCategoryCatalog::schemaReady())->toBeTrue();

    $this->actingAs($admin)
        ->get(route('operations.canned-jobs.show', $job))
        ->assertOk()
        ->assertSee('data-canned-job-show-guidance', false)
        ->assertSee('Saved canned job definition.')
        ->assertSee('Uncategorized');
});

test('orphan category ids stop recovery instead of discarding assignments', function (): void {
    $job = phase1bRemediationJob('Orphan assignment', [
        'category_id' => WorkTemplateCategory::query()->where('key', 'brakes')->value('id'),
    ]);

    Schema::disableForeignKeyConstraints();
    $before = Schema::getForeignKeys('work_templates');
    foreach ($before as $foreign) {
        if (! in_array('category_id', $foreign['columns'] ?? [], true)) {
            continue;
        }
        try {
            Schema::table('work_templates', function ($table) use ($foreign): void {
                $table->dropForeign($foreign['name'] ?: ['category_id']);
            });
        } catch (Throwable) {
            Schema::table('work_templates', function ($table): void {
                $table->dropForeign(['category_id']);
            });
        }
    }
    $remaining = collect(Schema::getForeignKeys('work_templates'))
        ->filter(fn (array $foreign): bool => in_array('category_id', $foreign['columns'] ?? [], true))
        ->values()
        ->all();
    expect($remaining)->toBe([]);
    DB::table('work_templates')->where('id', $job->id)->update(['category_id' => 999999]);
    SchemaPresence::flush();

    $migration = require database_path('migrations/2026_12_17_010000_canned_jobs_phase_1b_category_recovery.php');

    expect(fn () => $migration->up())->toThrow(RuntimeException::class);
    expect((int) $job->fresh()->category_id)->toBe(999999);
});

test('manage duplicate honors an explicit active category and keeps source defaults otherwise', function (): void {
    $manager = phase1bRemediationStaff([
        ArkCapability::CannedJobsManage->value,
        ArkCapability::CannedJobsCreate->value,
        ArkCapability::CannedJobsPricing->value,
    ]);
    $brakes = WorkTemplateCategory::query()->where('key', 'brakes')->firstOrFail();
    $cooling = WorkTemplateCategory::query()->where('key', 'cooling_system')->firstOrFail();
    $active = phase1bRemediationJob('Active manage source', ['category_id' => $brakes->id]);

    $this->actingAs($manager)
        ->post(route('operations.canned-jobs.duplicate', $active), ['category_id' => $cooling->id])
        ->assertRedirect();
    $chosen = WorkTemplate::query()->where('title', 'Active manage source (copy)')->firstOrFail();
    expect((int) $chosen->category_id)->toBe((int) $cooling->id)
        ->and((int) $chosen->lines->first()->unit_price_cents)->toBe(12500);

    $this->actingAs($manager)
        ->post(route('operations.canned-jobs.duplicate', $active))
        ->assertRedirect();
    $defaulted = WorkTemplate::query()->where('title', 'Active manage source (copy)')->orderByDesc('id')->firstOrFail();
    expect((int) $defaulted->category_id)->toBe((int) $brakes->id);

    $this->actingAs($manager)
        ->post(route('operations.canned-jobs.duplicate', $active), ['category_id' => ''])
        ->assertRedirect();
    $uncategorized = WorkTemplate::query()->where('title', 'Active manage source (copy)')->orderByDesc('id')->firstOrFail();
    expect($uncategorized->category_id)->toBeNull();
});

test('manage duplicate from an archived source defaults to uncategorized unless an active category is submitted', function (): void {
    $manager = phase1bRemediationStaff([
        ArkCapability::CannedJobsManage->value,
        ArkCapability::CannedJobsCreate->value,
    ]);
    $brakes = WorkTemplateCategory::query()->where('key', 'brakes')->firstOrFail();
    $cooling = WorkTemplateCategory::query()->where('key', 'cooling_system')->firstOrFail();
    $job = phase1bRemediationJob('Archived manage source', [
        'category_id' => $brakes->id,
        'unit_price_cents' => 9900,
    ]);
    $brakes->forceFill(['archived_at' => now()])->save();

    $this->actingAs($manager)
        ->post(route('operations.canned-jobs.duplicate', $job))
        ->assertRedirect();
    $defaulted = WorkTemplate::query()->where('title', 'Archived manage source (copy)')->firstOrFail();
    expect($defaulted->category_id)->toBeNull()
        ->and($defaulted->lines->first()->unit_price_cents)->toBeNull();

    $this->actingAs($manager)
        ->post(route('operations.canned-jobs.duplicate', $job), ['category_id' => $cooling->id])
        ->assertRedirect();
    $chosen = WorkTemplate::query()->where('title', 'Archived manage source (copy)')->orderByDesc('id')->firstOrFail();
    expect((int) $chosen->category_id)->toBe((int) $cooling->id)
        ->and($chosen->lines->first()->unit_price_cents)->toBeNull();
});

test('manage duplicate rejects archived invalid and newly archived destinations without a partial copy', function (): void {
    $manager = phase1bRemediationStaff([
        ArkCapability::CannedJobsManage->value,
        ArkCapability::CannedJobsCreate->value,
    ]);
    $brakes = WorkTemplateCategory::query()->where('key', 'brakes')->firstOrFail();
    $cooling = WorkTemplateCategory::query()->where('key', 'cooling_system')->firstOrFail();
    $job = phase1bRemediationJob('Reject manage source', ['category_id' => $brakes->id]);
    $cooling->forceFill(['archived_at' => now()])->save();

    $this->actingAs($manager)
        ->from(route('operations.canned-jobs.show', $job))
        ->post(route('operations.canned-jobs.duplicate', $job), ['category_id' => $cooling->id])
        ->assertSessionHasErrors('category_id');
    $this->actingAs($manager)
        ->from(route('operations.canned-jobs.show', $job))
        ->post(route('operations.canned-jobs.duplicate', $job), ['category_id' => '1e2'])
        ->assertSessionHasErrors('category_id');
    $this->actingAs($manager)
        ->from(route('operations.canned-jobs.show', $job))
        ->post(route('operations.canned-jobs.duplicate', $job), ['category_id' => 999999])
        ->assertSessionHasErrors('category_id');

    expect(WorkTemplate::query()->where('title', 'Reject manage source (copy)')->exists())->toBeFalse();
});

test('create-only duplicate still requires review before an explicit category is stored', function (): void {
    $creator = phase1bRemediationStaff([ArkCapability::CannedJobsCreate->value]);
    $brakes = WorkTemplateCategory::query()->where('key', 'brakes')->firstOrFail();
    $cooling = WorkTemplateCategory::query()->where('key', 'cooling_system')->firstOrFail();
    $job = phase1bRemediationJob('Reviewed manage distinction', ['category_id' => $brakes->id]);

    $review = $this->actingAs($creator)
        ->post(route('operations.canned-jobs.duplicate', $job), ['category_id' => $cooling->id])
        ->assertOk()
        ->assertSee('Cooling System');
    expect(WorkTemplate::query()->where('title', 'Reviewed manage distinction (copy)')->exists())->toBeFalse();

    preg_match('/name="review_token" value="([a-f0-9]{64})"/', $review->getContent(), $match);
    $this->actingAs($creator)
        ->post(route('operations.canned-jobs.duplicate', $job), [
            'title' => 'Reviewed manage distinction (copy)',
            'description' => 'Pads',
            'internal_note' => null,
            'recommendation_intent' => 'maintenance',
            'category_id' => $cooling->id,
            'review_token' => $match[1],
            'lines' => [
                ['type' => 'labor', 'description' => 'Replace pads', 'quantity' => '1.00'],
            ],
        ])
        ->assertRedirect();

    $copy = WorkTemplate::query()->where('title', 'Reviewed manage distinction (copy)')->firstOrFail();
    expect((int) $copy->category_id)->toBe((int) $cooling->id);
});

test('unique category constraint failures keep name and key validation messages distinct', function (): void {
    $brakes = WorkTemplateCategory::query()->where('key', 'brakes')->firstOrFail();

    $nameFailure = null;
    try {
        WorkTemplateCategory::query()->create([
            'key' => 'name_probe',
            'name' => 'BRAKES',
            'position' => ((int) WorkTemplateCategory::query()->max('position')) + 1,
            'is_system' => false,
        ]);
    } catch (QueryException $exception) {
        $nameFailure = $exception;
    }
    expect($nameFailure)->toBeInstanceOf(QueryException::class)
        ->and(WorkTemplateCategoryCatalog::isNameConstraint($nameFailure))->toBeTrue()
        ->and(WorkTemplateCategoryCatalog::isKeyConstraint($nameFailure))->toBeFalse();

    try {
        WorkTemplateCategoryCatalog::rejectDuplicateName($nameFailure);
        $this->fail('Duplicate category names must be rejected.');
    } catch (ValidationException $exception) {
        expect($exception->errors()['name'][0])->toBe('A category with that name already exists.');
    }

    $keyFailure = null;
    try {
        WorkTemplateCategory::query()->create([
            'key' => $brakes->key,
            'name' => 'Key probe',
            'position' => ((int) WorkTemplateCategory::query()->max('position')) + 1,
            'is_system' => false,
        ]);
    } catch (QueryException $exception) {
        $keyFailure = $exception;
    }
    expect($keyFailure)->toBeInstanceOf(QueryException::class)
        ->and(WorkTemplateCategoryCatalog::isKeyConstraint($keyFailure))->toBeTrue()
        ->and(WorkTemplateCategoryCatalog::isNameConstraint($keyFailure))->toBeFalse();

    try {
        WorkTemplateCategoryCatalog::rejectDuplicateName($keyFailure);
        $this->fail('Duplicate category keys must be rejected.');
    } catch (ValidationException $exception) {
        expect($exception->errors()['name'][0])->toBe('A category key could not be reserved. Try a different name.');
    }

    $admin = phase1bRemediationStaff(role: ArkRole::Admin);
    $this->actingAs($admin)
        ->from(route('operations.canned-jobs.categories.index'))
        ->post(route('operations.canned-jobs.categories.store'), ['name' => 'brakes'])
        ->assertSessionHasErrors(['name' => 'A category with that name already exists.']);

    expect(fn () => WorkTemplateCategoryCatalog::nextKey('Brakes', 1))
        ->toThrow(ValidationException::class, 'A category key could not be reserved. Try a different name.');
});

test('archive race evaluator reports a forbidden assignment from observed state', function (): void {
    $forbidden = Phase1bArchiveRace::evaluate([
        'assign_status' => 302,
        'archive_status' => 302,
        'assign_committed_at' => 20.0,
        'archive_committed_at' => 10.0,
        'job_category_id' => 3,
        'archived_category_id' => 3,
        'category_archived' => true,
        'previous_category_id' => null,
    ]);
    $preserved = Phase1bArchiveRace::evaluate([
        'assign_status' => 302,
        'archive_status' => 302,
        'assign_committed_at' => 10.0,
        'archive_committed_at' => 20.0,
        'job_category_id' => 3,
        'archived_category_id' => 3,
        'category_archived' => true,
        'previous_category_id' => null,
    ]);
    $rejected = Phase1bArchiveRace::evaluate([
        'assign_status' => 422,
        'archive_status' => 302,
        'assign_committed_at' => 20.0,
        'archive_committed_at' => 10.0,
        'job_category_id' => null,
        'archived_category_id' => 3,
        'category_archived' => true,
        'previous_category_id' => null,
    ]);

    $unknownOrder = Phase1bArchiveRace::evaluate([
        'assign_status' => 302,
        'archive_status' => 302,
        'assign_committed_at' => 10.0,
        'archive_committed_at' => 10.0,
        'job_category_id' => 3,
        'archived_category_id' => 3,
        'category_archived' => true,
        'previous_category_id' => null,
    ]);

    expect($forbidden['forbidden'])->toBeTrue()
        ->and($forbidden['order'])->toBe('archive_before_assignment')
        ->and($preserved['forbidden'])->toBeFalse()
        ->and($preserved['preserved_existing'])->toBeTrue()
        ->and($rejected['forbidden'])->toBeFalse()
        ->and($rejected['rejected_new_assignment'])->toBeTrue()
        ->and($unknownOrder['forbidden'])->toBeTrue()
        ->and($unknownOrder['order'])->toBe('same_timestamp');
});

test('manage bulk assignment accepts explicit eligible ids outside the current page selection', function (): void {
    $manager = phase1bRemediationStaff([
        ArkCapability::CannedJobsManage->value,
        ArkCapability::CannedJobsCreate->value,
    ]);
    $brakes = WorkTemplateCategory::query()->where('key', 'brakes')->firstOrFail();
    $first = phase1bRemediationJob('Bulk explicit one');
    $second = phase1bRemediationJob('Bulk explicit two');

    $this->actingAs($manager)
        ->post(route('operations.canned-jobs.bulk-category'), [
            'ids' => [$first->id, $second->id],
            'lock_versions' => [
                $first->id => $first->lock_version,
                $second->id => $second->lock_version,
            ],
            'category_id' => $brakes->id,
            'confirmed' => '1',
        ])
        ->assertRedirect();

    expect((int) $first->fresh()->category_id)->toBe((int) $brakes->id)
        ->and((int) $second->fresh()->category_id)->toBe((int) $brakes->id)
        ->and((int) $first->fresh()->lock_version)->toBe(2);
});

test('recovery migration down preserves category schema and the original down is destructive', function (): void {
    $job = phase1bRemediationJob('Rollback survivor', [
        'category_id' => WorkTemplateCategory::query()->where('key', 'brakes')->value('id'),
        'unit_price_cents' => 4400,
    ]);
    $money = (int) $job->lines->first()->unit_price_cents;

    $recovery = require database_path('migrations/2026_12_17_010000_canned_jobs_phase_1b_category_recovery.php');
    $recovery->down();
    SchemaPresence::flush();
    expect(Schema::hasTable('work_template_categories'))->toBeTrue()
        ->and(Schema::hasColumn('work_templates', 'category_id'))->toBeTrue()
        ->and((int) $job->fresh()->category_id)->toBeGreaterThan(0)
        ->and((int) $job->fresh()->lines->first()->unit_price_cents)->toBe($money);

    $original = file_get_contents(database_path('migrations/2026_12_16_230000_canned_jobs_phase_1b_categories.php'));
    expect($original)->toContain("dropColumn('category_id')")
        ->and($original)->toContain("dropIfExists('work_template_categories')");
});
