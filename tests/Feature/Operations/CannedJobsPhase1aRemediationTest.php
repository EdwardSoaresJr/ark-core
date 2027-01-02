<?php

use App\Ark\Operations\WorkTemplates\CannedJobCatalogWriter;
use App\Ark\Operations\WorkTemplates\CannedJobCreateReview;
use App\Ark\Operations\WorkTemplates\CatalogMoney;
use App\Ark\Operations\WorkTemplates\WorkTemplate;
use App\Ark\Runtime\Authorization\AdditiveAuthorizationSynchronizer;
use App\Ark\Runtime\Authorization\ArkCapability;
use App\Ark\Runtime\Authorization\ArkRole;
use App\Ark\Runtime\Authorization\CannedJobsAuthorizationBackfill;
use App\Models\User;
use Database\Seeders\ArkAuthorizationSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Symfony\Component\HttpKernel\Exception\HttpException;

beforeEach(function (): void {
    $this->seed(ArkAuthorizationSeeder::class);
});

function remediationStaff(array $permissions = [], ?ArkRole $role = null): User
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

function remediationPricedJob(): WorkTemplate
{
    $template = WorkTemplate::query()->create([
        'title' => 'Priced brakes',
        'description' => 'Pads',
        'position' => 1,
    ]);
    $template->lines()->create([
        'type' => 'labor',
        'description' => 'Labor',
        'quantity' => '1.50',
        'unit_price_cents' => 18500,
        'position' => 1,
    ]);
    $template->lines()->create([
        'type' => 'part',
        'description' => 'Pads',
        'quantity' => '1.00',
        'unit_price_cents' => 8999,
        'part_cost_cents' => 4250,
        'position' => 2,
    ]);

    return $template->fresh('lines');
}

function remediationUpdatePayload(WorkTemplate $template, array $overrides = []): array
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

function remediationReviewToken(string $html): string
{
    expect(preg_match('/name="review_token" value="([a-f0-9]{64})"/', $html, $match))->toBe(1);

    return $match[1];
}

function remediationCreatePayload(array $overrides = []): array
{
    return array_merge([
        'title' => 'Create only job',
        'description' => 'Review me',
        'recommendation_intent' => 'maintenance',
        'lines' => [
            ['type' => 'labor', 'description' => 'Inspect', 'quantity' => '1.00'],
        ],
    ], $overrides);
}

function remediationDuplicateConfirmPayload(array $overrides = []): array
{
    return array_merge([
        'title' => 'Priced brakes (copy)',
        'description' => 'Pads',
        'recommendation_intent' => 'maintenance',
        'recommendation_posture' => '',
        'lines' => [
            ['type' => 'labor', 'description' => 'Labor', 'quantity' => '1.50', 'unit_price' => '', 'part_cost' => ''],
            ['type' => 'part', 'description' => 'Pads', 'quantity' => '1.00', 'unit_price' => '', 'part_cost' => ''],
        ],
    ], $overrides);
}

test('backfill failure injection rolls grants and the marker back together', function (): void {
    DB::table('ark_authorization_backfills')->delete();

    $author = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $author->givePermissionTo(ArkCapability::SettingsManage->value);
    $author->unsetRelation('roles')->unsetRelation('permissions');
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    expect($author->fresh()->can(ArkCapability::CannedJobsCreate->value))->toBeFalse();

    try {
        app(CannedJobsAuthorizationBackfill::class)->run(function (): void {
            throw new RuntimeException('injected backfill failure');
        });
        $this->fail('Expected the injected backfill failure.');
    } catch (RuntimeException $exception) {
        expect($exception->getMessage())->toBe('injected backfill failure');
    }

    expect(DB::table('ark_authorization_backfills')->where('key', CannedJobsAuthorizationBackfill::MARKER)->exists())->toBeFalse()
        ->and(DB::table('ark_authorization_backfills')->where('key', CannedJobsAuthorizationBackfill::CLAIM)->exists())->toBeFalse()
        ->and($author->fresh()->hasDirectPermission(ArkCapability::CannedJobsCreate->value))->toBeFalse()
        ->and($author->fresh()->can(ArkCapability::CannedJobsCreate->value))->toBeFalse();
});

test('backfill retry after a failed run completes and a second run is idempotent', function (): void {
    DB::table('ark_authorization_backfills')->delete();

    $author = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $author->givePermissionTo(ArkCapability::SettingsManage->value);

    try {
        app(CannedJobsAuthorizationBackfill::class)->run(function (): void {
            throw new RuntimeException('injected backfill failure');
        });
    } catch (RuntimeException) {
    }

    $first = app(CannedJobsAuthorizationBackfill::class)->run();
    $second = app(CannedJobsAuthorizationBackfill::class)->run();

    expect($first['ran'])->toBeTrue()
        ->and($first['already_complete'])->toBeFalse()
        ->and($second['ran'])->toBeFalse()
        ->and($second['already_complete'])->toBeTrue()
        ->and(DB::table('ark_authorization_backfills')->where('key', CannedJobsAuthorizationBackfill::MARKER)->count())->toBe(1)
        ->and($author->fresh()->can(ArkCapability::CannedJobsCreate->value))->toBeTrue()
        ->and($author->fresh()->can(ArkCapability::CannedJobsManage->value))->toBeTrue()
        ->and($author->fresh()->can(ArkCapability::CannedJobsPricing->value))->toBeTrue();
});

test('completed backfill does not regrant deliberately revoked catalog permissions', function (): void {
    DB::table('ark_authorization_backfills')->delete();

    $author = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $author->givePermissionTo(ArkCapability::SettingsManage->value);

    app(CannedJobsAuthorizationBackfill::class)->run();

    $author->revokePermissionTo(ArkCapability::CannedJobsCreate->value);
    $author->revokePermissionTo(ArkCapability::CannedJobsManage->value);
    $author->revokePermissionTo(ArkCapability::CannedJobsPricing->value);
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    $again = app(CannedJobsAuthorizationBackfill::class)->run();
    app(AdditiveAuthorizationSynchronizer::class)->sync();

    expect($again['already_complete'])->toBeTrue()
        ->and($author->fresh()->can(ArkCapability::CannedJobsCreate->value))->toBeFalse()
        ->and($author->fresh()->can(ArkCapability::CannedJobsManage->value))->toBeFalse()
        ->and($author->fresh()->can(ArkCapability::CannedJobsPricing->value))->toBeFalse()
        ->and($author->fresh()->can(ArkCapability::SettingsManage->value))->toBeTrue();
});

test('backfill keeps an existing canned job role deny effective', function (): void {
    $adminRole = Role::findByName(ArkRole::Admin->value, 'web');
    $adminRole->revokePermissionTo(ArkCapability::CannedJobsManage->value);
    DB::table('ark_role_permission_denies')->insert([
        'role' => ArkRole::Admin->value,
        'permission' => ArkCapability::CannedJobsManage->value,
        'reason' => 'shop removed manage',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    DB::table('ark_authorization_backfills')->where('key', CannedJobsAuthorizationBackfill::MARKER)->delete();

    $plainAdvisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $admin = User::factory()->create()->assignRole(ArkRole::Admin->value);

    app(CannedJobsAuthorizationBackfill::class)->run();
    $summary = app(AdditiveAuthorizationSynchronizer::class)->sync();

    expect($summary['grants_skipped_deny'])->toContain(ArkRole::Admin->value.':'.ArkCapability::CannedJobsManage->value)
        ->and($adminRole->fresh()->hasPermissionTo(ArkCapability::CannedJobsManage->value))->toBeFalse()
        ->and($admin->fresh()->can(ArkCapability::CannedJobsManage->value))->toBeFalse()
        ->and($plainAdvisor->fresh()->can(ArkCapability::CannedJobsManage->value))->toBeFalse();
});

test('create-only review confirmation is required and a bare review flag cannot bypass it', function (): void {
    $creator = remediationStaff([ArkCapability::CannedJobsCreate->value]);

    $this->actingAs($creator)
        ->post(route('operations.canned-jobs.store'), remediationCreatePayload(['review_confirmed' => '1']))
        ->assertOk()
        ->assertSee('Review Canned Job')
        ->assertSee('data-canned-job-review-guidance', false)
        ->assertSee('Confirm the complete definition before saving. Editing after save requires Manage canned jobs.');

    expect(WorkTemplate::query()->where('title', 'Create only job')->exists())->toBeFalse();

    $this->actingAs($creator)
        ->post(route('operations.canned-jobs.store'), remediationCreatePayload([
            'review_token' => str_repeat('a', 64),
        ]))
        ->assertForbidden();

    expect(WorkTemplate::query()->where('title', 'Create only job')->exists())->toBeFalse();
});

test('create-only confirmation rejects stale altered and replayed submissions', function (): void {
    $creator = remediationStaff([ArkCapability::CannedJobsCreate->value]);

    $review = $this->actingAs($creator)
        ->post(route('operations.canned-jobs.store'), remediationCreatePayload())
        ->assertOk();
    $token = remediationReviewToken($review->getContent());

    $this->actingAs($creator)
        ->post(route('operations.canned-jobs.store'), remediationCreatePayload([
            'title' => 'Altered title',
            'review_token' => $token,
        ]))
        ->assertForbidden();

    expect(WorkTemplate::query()->where('title', 'Altered title')->exists())->toBeFalse()
        ->and(WorkTemplate::query()->where('title', 'Create only job')->exists())->toBeFalse();

    $fresh = $this->actingAs($creator)
        ->post(route('operations.canned-jobs.store'), remediationCreatePayload())
        ->assertOk();
    $freshToken = remediationReviewToken($fresh->getContent());

    $this->actingAs($creator)
        ->withSession([
            'canned_jobs.create_review' => array_merge(session('canned_jobs.create_review'), ['expires_at' => now()->subMinute()->getTimestamp()]),
        ])
        ->post(route('operations.canned-jobs.store'), remediationCreatePayload(['review_token' => $freshToken]))
        ->assertForbidden();

    expect(WorkTemplate::query()->where('title', 'Create only job')->exists())->toBeFalse();

    $successReview = $this->actingAs($creator)
        ->post(route('operations.canned-jobs.store'), remediationCreatePayload())
        ->assertOk();
    $successToken = remediationReviewToken($successReview->getContent());

    $this->actingAs($creator)
        ->post(route('operations.canned-jobs.store'), remediationCreatePayload(['review_token' => $successToken]))
        ->assertRedirect();

    $this->actingAs($creator)
        ->post(route('operations.canned-jobs.store'), remediationCreatePayload(['review_token' => $successToken]))
        ->assertForbidden();

    expect(WorkTemplate::query()->where('title', 'Create only job')->count())->toBe(1);
});

test('create-only duplicate confirmation is bound to the source version', function (): void {
    $creator = remediationStaff([ArkCapability::CannedJobsCreate->value]);
    $template = remediationPricedJob();

    $review = $this->actingAs($creator)
        ->post(route('operations.canned-jobs.duplicate', $template))
        ->assertOk();
    $token = remediationReviewToken($review->getContent());

    $template->increment('lock_version');

    $this->actingAs($creator)
        ->post(route('operations.canned-jobs.duplicate', $template), remediationDuplicateConfirmPayload([
            'review_token' => $token,
        ]))
        ->assertForbidden();

    expect(WorkTemplate::query()->where('title', 'Priced brakes (copy)')->exists())->toBeFalse();

    $fresh = $this->actingAs($creator)
        ->post(route('operations.canned-jobs.duplicate', $template->fresh()))
        ->assertOk();
    $freshToken = remediationReviewToken($fresh->getContent());

    $this->actingAs($creator)
        ->post(route('operations.canned-jobs.duplicate', $template), remediationDuplicateConfirmPayload([
            'review_token' => $freshToken,
        ]))
        ->assertRedirect();

    $this->actingAs($creator)
        ->post(route('operations.canned-jobs.duplicate', $template), remediationDuplicateConfirmPayload([
            'review_token' => $freshToken,
        ]))
        ->assertForbidden();

    expect(WorkTemplate::query()->where('title', 'Priced brakes (copy)')->count())->toBe(1);
});

test('duplicate copy refuses an intervening source edit inside the protected write', function (): void {
    $creator = remediationStaff([ArkCapability::CannedJobsCreate->value]);
    $template = remediationPricedJob();
    $expectedVersion = (int) $template->lock_version;
    $expectedUpdatedAt = $template->updated_at?->toJSON();

    $template->title = 'Edited after review';
    $template->lock_version = $expectedVersion + 1;
    $template->save();

    try {
        app(CannedJobCatalogWriter::class)->duplicate($template->fresh(), $creator, $expectedVersion, $expectedUpdatedAt);
        $this->fail('Expected the intervening source edit to abort the copy.');
    } catch (HttpException $exception) {
        expect($exception->getStatusCode())->toBe(403);
    }

    expect(WorkTemplate::query()->where('title', 'Edited after review (copy)')->exists())->toBeFalse()
        ->and(WorkTemplate::query()->where('title', 'Priced brakes (copy)')->exists())->toBeFalse();
});

test('a consumed review token row cannot be reused', function (): void {
    $creator = remediationStaff([ArkCapability::CannedJobsCreate->value]);

    $review = $this->actingAs($creator)
        ->post(route('operations.canned-jobs.store'), remediationCreatePayload())
        ->assertOk();
    $token = remediationReviewToken($review->getContent());

    $this->actingAs($creator)
        ->post(route('operations.canned-jobs.store'), remediationCreatePayload(['review_token' => $token]))
        ->assertRedirect();

    expect(DB::table('ark_canned_job_review_tokens')->where('token_hash', hash('sha256', $token))->whereNotNull('consumed_at')->count())->toBe(1);

    $this->actingAs($creator)
        ->withSession([
            'canned_jobs.create_review' => [
                'token_hash' => hash('sha256', $token),
                'user_id' => $creator->id,
                'action' => 'create',
                'source_id' => null,
                'lock_version' => null,
                'updated_at' => null,
                'payload_hash' => app(CannedJobCreateReview::class)->fingerprint(remediationCreatePayload()),
                'expires_at' => now()->addMinutes(10)->getTimestamp(),
            ],
        ])
        ->post(route('operations.canned-jobs.store'), remediationCreatePayload(['review_token' => $token]))
        ->assertForbidden();

    expect(WorkTemplate::query()->where('title', 'Create only job')->count())->toBe(1);
});

test('catalog money parser keeps blank unknown and explicit zero distinct', function (): void {
    expect(CatalogMoney::centsOrNull(null))->toBeNull()
        ->and(CatalogMoney::centsOrNull(''))->toBeNull()
        ->and(CatalogMoney::centsOrNull('   '))->toBeNull()
        ->and(CatalogMoney::centsOrNull('0'))->toBe(0)
        ->and(CatalogMoney::centsOrNull('0.00'))->toBe(0)
        ->and(CatalogMoney::centsOrNull('12.50'))->toBe(1250);
});

test('catalog money parser rejects malformed negative and over-precise amounts', function (string $raw): void {
    CatalogMoney::centsOrNull($raw);
})->with([
    '$12.50',
    '1,249.50',
    '-1.00',
    '12.555',
    'abc',
    '12.',
    '.50',
    '01.00',
    '1e2',
    '42949673.00',
])->throws(ValidationException::class);

test('invalid catalog money is rejected on create update and duplicate without partial persistence', function (): void {
    $manager = remediationStaff([
        ArkCapability::CannedJobsCreate->value,
        ArkCapability::CannedJobsManage->value,
        ArkCapability::CannedJobsPricing->value,
    ]);
    $creator = remediationStaff([
        ArkCapability::CannedJobsCreate->value,
        ArkCapability::CannedJobsPricing->value,
    ]);
    $template = remediationPricedJob();
    $beforeTitle = $template->title;
    $beforePrice = (int) $template->lines[0]->unit_price_cents;

    $this->actingAs($manager)
        ->from(route('operations.canned-jobs.create'))
        ->post(route('operations.canned-jobs.store'), [
            'title' => 'Bad create money',
            'recommendation_intent' => 'maintenance',
            'lines' => [
                ['type' => 'labor', 'description' => 'Inspect', 'quantity' => '1.00', 'unit_price' => '$10.00'],
            ],
        ])
        ->assertSessionHasErrors('lines.0.unit_price');

    expect(WorkTemplate::query()->where('title', 'Bad create money')->exists())->toBeFalse();

    $payload = remediationUpdatePayload($template);
    $payload['title'] = 'Should not persist';
    $payload['lines'][0]['unit_price'] = '12.555';

    $this->actingAs($manager)
        ->from(route('operations.canned-jobs.show', $template))
        ->put(route('operations.canned-jobs.update', $template), $payload)
        ->assertSessionHasErrors('lines.0.unit_price');

    expect($template->fresh()->title)->toBe($beforeTitle)
        ->and((int) $template->fresh('lines')->lines[0]->unit_price_cents)->toBe($beforePrice);

    $review = $this->actingAs($creator)
        ->post(route('operations.canned-jobs.store'), [
            'title' => 'Zero review job',
            'recommendation_intent' => 'maintenance',
            'lines' => [
                ['type' => 'part', 'description' => 'Pad', 'quantity' => '1.00', 'unit_price' => '0.00', 'part_cost' => ''],
            ],
        ])
        ->assertOk()
        ->assertSee('$0.00')
        ->assertSee('cost blank');

    $token = remediationReviewToken($review->getContent());

    $this->actingAs($creator)
        ->post(route('operations.canned-jobs.store'), [
            'title' => 'Zero review job',
            'recommendation_intent' => 'maintenance',
            'review_token' => $token,
            'lines' => [
                ['type' => 'part', 'description' => 'Pad', 'quantity' => '1.00', 'unit_price' => '0.00', 'part_cost' => ''],
            ],
        ])
        ->assertRedirect();

    $zero = WorkTemplate::query()->where('title', 'Zero review job')->firstOrFail();
    expect((int) $zero->lines->first()->unit_price_cents)->toBe(0)
        ->and($zero->lines->first()->part_cost_cents)->toBeNull();

    $duplicateReview = $this->actingAs($creator)
        ->post(route('operations.canned-jobs.duplicate', $template))
        ->assertOk();
    $duplicateToken = remediationReviewToken($duplicateReview->getContent());

    $this->actingAs($creator)
        ->post(route('operations.canned-jobs.duplicate', $template), remediationDuplicateConfirmPayload([
            'review_token' => $duplicateToken,
            'lines' => [
                ['type' => 'labor', 'description' => 'Labor', 'quantity' => '1.50', 'unit_price' => '1,249.50', 'part_cost' => ''],
                ['type' => 'part', 'description' => 'Pads', 'quantity' => '1.00', 'unit_price' => '', 'part_cost' => ''],
            ],
        ]))
        ->assertSessionHasErrors('lines.0.unit_price');

    expect(WorkTemplate::query()->where('title', 'Priced brakes (copy)')->exists())->toBeFalse();

    $unauthorized = remediationStaff([
        ArkCapability::CannedJobsCreate->value,
        ArkCapability::CannedJobsManage->value,
    ]);

    $this->actingAs($unauthorized)
        ->post(route('operations.canned-jobs.store'), [
            'title' => 'Unauthorized invalid money',
            'recommendation_intent' => 'maintenance',
            'lines' => [
                ['type' => 'part', 'description' => 'Pad', 'quantity' => '1', 'unit_price' => 'abc'],
            ],
        ])
        ->assertForbidden();

    expect(WorkTemplate::query()->where('title', 'Unauthorized invalid money')->exists())->toBeFalse();

    $this->actingAs($unauthorized)
        ->put(route('operations.canned-jobs.update', $template), remediationUpdatePayload($template, [
            'title' => 'Unauthorized update',
            'lines' => array_replace_recursive(remediationUpdatePayload($template)['lines'], [
                0 => ['unit_price' => 'not-money'],
            ]),
        ]))
        ->assertSessionHasErrors('lines.0.unit_price');

    expect($template->fresh()->title)->toBe($beforeTitle);
});

test('writer rejects malformed money without persisting a canned job', function (): void {
    $manager = remediationStaff([
        ArkCapability::CannedJobsCreate->value,
        ArkCapability::CannedJobsManage->value,
        ArkCapability::CannedJobsPricing->value,
    ]);

    try {
        app(CannedJobCatalogWriter::class)->create([
            'title' => 'Writer reject',
            'description' => null,
            'internal_note' => null,
            'recommendation_intent' => 'maintenance',
            'recommendation_priority' => null,
            'information_only' => false,
            'lines' => [
                ['type' => 'labor', 'description' => 'Inspect', 'quantity' => '1.00', 'unit_price' => '1e2'],
            ],
        ], $manager);
        $this->fail('Expected malformed catalog money to be rejected.');
    } catch (ValidationException) {
    }

    expect(WorkTemplate::query()->where('title', 'Writer reject')->exists())->toBeFalse();
});
