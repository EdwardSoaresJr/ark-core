<?php

use App\Ark\Operations\ShopExcellence\OwnerWorkspaceAccess;
use App\Ark\Operations\Telephony\RecordingDisableGuard;
use App\Ark\Runtime\Authorization\ArkRole;
use App\Models\User;
use Database\Seeders\ArkAuthorizationSeeder;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->seed(ArkAuthorizationSeeder::class);
});

test('ordinary staff cannot disable recording that is already on', function () {
    $staff = User::factory()->create(['is_active' => true]);
    $staff->assignRole(ArkRole::Advisor->value);

    expect(OwnerWorkspaceAccess::allows($staff))->toBeFalse();

    RecordingDisableGuard::apply(
        ['record_inbound_calls' => false, 'record_outbound_calls' => true],
        ['record_inbound_calls' => true, 'record_outbound_calls' => true],
        $staff,
        'lawful consent exception for this install',
    );
})->throws(ValidationException::class);

test('admin can disable recording with an auditable reason', function () {
    $admin = User::factory()->create(['is_active' => true]);
    $admin->assignRole(ArkRole::Admin->value);

    $result = RecordingDisableGuard::apply(
        ['record_inbound_calls' => false, 'record_outbound_calls' => true],
        ['record_inbound_calls' => true, 'record_outbound_calls' => true],
        $admin,
        'Customer requested no recording for this shop',
    );

    expect($result['record_inbound_calls'])->toBeFalse()
        ->and($result['record_outbound_calls'])->toBeTrue();
});

test('admin disable without a reason is rejected', function () {
    $admin = User::factory()->create(['is_active' => true]);
    $admin->assignRole(ArkRole::Admin->value);

    RecordingDisableGuard::apply(
        ['record_inbound_calls' => false, 'record_outbound_calls' => true],
        ['record_inbound_calls' => true, 'record_outbound_calls' => true],
        $admin,
        'short',
    );
})->throws(ValidationException::class);
