<?php

use App\Ark\Runtime\Authorization\ArkRole;
use App\Models\User;
use Database\Seeders\ArkAuthorizationSeeder;

beforeEach(function (): void {
    $this->seed(ArkAuthorizationSeeder::class);
});

test('the stations page shows the extensions layout without inventing hosted phone records', function (): void {
    $admin = User::factory()->create(['name' => 'ARK Admin'])->assignRole(ArkRole::Admin->value);

    $html = $this->actingAs($admin)
        ->get(route('operations.shop.communications'))
        ->assertOk()
        ->getContent();

    expect($html)
        ->toContain('data-shop-extensions')
        ->toContain('Phone System')
        ->toContain('Stations &amp; Phones')
        ->toContain('Extensions')
        ->toContain('Total stations')
        ->toContain('Search name or extension')
        ->toContain('Ring group')
        ->toContain('No stations yet')
        ->toContain('Add a Station')
        ->toContain('Extension numbering not recorded')
        ->toContain('Edit extension')
        ->toContain('No station is recorded, so the edit drawer cannot open.')
        ->toContain('Assigned employee not recorded')
        ->toContain('Extension not recorded')
        ->toContain('Connected device not recorded')
        ->toContain('Call settings not recorded')
        ->toContain('Devices')
        ->toContain('No station is recorded, so assigned devices cannot open.')
        ->toContain('Assigned devices not recorded')
        ->toContain('Device registration not recorded')
        ->toContain('MAC address not recorded')
        ->toContain('Browser calling not recorded')
        ->toContain('Incoming ring not recorded')
        ->toContain('Call handling')
        ->toContain('No station is recorded, so call handling cannot open.')
        ->toContain('Ring devices not recorded')
        ->toContain('Ring duration not recorded')
        ->toContain('Forward all calls not recorded')
        ->toContain('No answer routing not recorded')
        ->toContain('Busy routing not recorded')
        ->toContain('Offline routing not recorded')
        ->toContain('Working hours not recorded')
        ->toContain('Physical workstations stay in Core')
        ->toContain('Phone device provisioning belongs to ARK Shop')
        ->not->toContain('Molly Soares')
        ->not->toContain('Test call')
        ->not->toContain('Yealink')
        ->not->toContain('25 seconds');
});
