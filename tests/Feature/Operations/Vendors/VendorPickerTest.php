<?php

use App\Ark\Operations\Vendors\Actions\DeactivateVendor;
use App\Ark\Operations\Vendors\Vendor;
use App\Ark\Runtime\Authorization\ArkRole;
use Database\Seeders\ArkAuthorizationSeeder;

beforeEach(function (): void {
    $this->seed(ArkAuthorizationSeeder::class);
    $this->advisor = actingAsLearnCurrentStaff(ArkRole::Advisor);
});

test('vendor picker search only lists active vendors unless include_id requests a linked inactive row', function (): void {
    $active = Vendor::query()->create(['name' => 'Active Parts Co']);
    $inactive = Vendor::query()->create(['name' => 'Retired Machine Shop']);
    app(DeactivateVendor::class)->handle($inactive);

    $payload = $this->actingAs($this->advisor)
        ->getJson(route('operations.vendors.search', ['q' => 'Parts']))
        ->assertOk()
        ->json();

    expect(collect($payload['vendors'])->pluck('id')->all())->toContain($active->id)
        ->and(collect($payload['vendors'])->pluck('id')->all())->not->toContain($inactive->id);

    $withInactive = $this->actingAs($this->advisor)
        ->getJson(route('operations.vendors.search', ['q' => '', 'include_id' => $inactive->id]))
        ->assertOk()
        ->json();

    expect(collect($withInactive['vendors'])->pluck('id')->all())->toContain($inactive->id);
});

test('vendor picker inline create returns a picker row and surfaces normalized duplicates', function (): void {
    $existing = Vendor::query()->create(['name' => 'WorldPac']);

    $blocked = $this->actingAs($this->advisor)
        ->postJson(route('operations.vendors.store'), ['name' => '  worldpac  '])
        ->assertUnprocessable()
        ->json();

    expect($blocked['matches'])->not->toBeEmpty()
        ->and($blocked['matches'][0]['id'])->toBe($existing->id);

    $created = $this->actingAs($this->advisor)
        ->postJson(route('operations.vendors.store'), ['name' => 'Penkhus Motor'])
        ->assertCreated()
        ->json();

    expect($created)->toMatchArray([
        'name' => 'Penkhus Motor',
        'active' => true,
    ])
        ->and($created['id'])->toBeInt();

    $this->actingAs($this->advisor)
        ->postJson(route('operations.vendors.store'), [
            'name' => '  worldpac  ',
            'confirm_duplicate' => true,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['name']);
});