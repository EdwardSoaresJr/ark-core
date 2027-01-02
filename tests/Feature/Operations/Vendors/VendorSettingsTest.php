<?php

use App\Ark\Operations\Vendors\Enums\VendorCategory;
use App\Ark\Operations\Vendors\Vendor;
use App\Models\User;
use Database\Seeders\ArkAuthorizationSeeder;

beforeEach(function (): void {
    $this->seed(ArkAuthorizationSeeder::class);
    $this->manager = User::factory()->create()->givePermissionTo('operations.access', 'settings.manage');
});

test('guests cannot manage vendors settings', function (): void {
    $this->get(route('operations.settings.vendors.index'))->assertRedirect();
});

test('settings manager can list search create edit deactivate and reactivate vendors', function (): void {
    $this->actingAs($this->manager)
        ->get(route('operations.settings.vendors.index'))
        ->assertOk()
        ->assertSee('Add Vendor')
        ->assertSee('data-vendors-guidance', false)
        ->assertSee('Shop vendors for parts and sublet work. Permanent records for repair orders and future purchasing.');

    $this->actingAs($this->manager)
        ->get(route('operations.settings.vendors.create'))
        ->assertOk()
        ->assertSee('data-vendor-form-guidance', false)
        ->assertSee('Only the name is required. Add account and contact details when they help the shop.');

    $this->actingAs($this->manager)
        ->post(route('operations.settings.vendors.store'), [
            'name' => 'WorldPac',
            'category' => VendorCategory::PartsDistributor->value,
            'account_number' => 'WP-42',
            'contact_name' => 'Alex Parts',
            'phone' => '555-0100',
            'email' => 'parts@worldpac.example',
        ])
        ->assertRedirect(route('operations.settings.vendors.index'))
        ->assertSessionHasNoErrors();

    $vendor = Vendor::query()->where('name', 'WorldPac')->firstOrFail();
    expect($vendor->category)->toBe(VendorCategory::PartsDistributor)
        ->and($vendor->account_number)->toBe('WP-42')
        ->and($vendor->isActive())->toBeTrue();

    $this->actingAs($this->manager)
        ->get(route('operations.settings.vendors.index', ['q' => 'WorldPac']))
        ->assertOk()
        ->assertSee('WorldPac');

    $this->actingAs($this->manager)
        ->get(route('operations.settings.vendors.edit', $vendor))
        ->assertOk();

    $this->actingAs($this->manager)
        ->patch(route('operations.settings.vendors.update', $vendor), [
            'name' => 'WorldPac Denver',
            'category' => VendorCategory::PartsSupplier->value,
            'account_number' => 'WP-99',
        ])
        ->assertRedirect(route('operations.settings.vendors.index'))
        ->assertSessionHasNoErrors();

    expect($vendor->fresh()->name)->toBe('WorldPac Denver')
        ->and($vendor->fresh()->category)->toBe(VendorCategory::PartsSupplier);

    $this->actingAs($this->manager)
        ->post(route('operations.settings.vendors.deactivate', $vendor))
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect($vendor->fresh()->isActive())->toBeFalse();

    $this->actingAs($this->manager)
        ->get(route('operations.settings.vendors.index', ['status' => 'inactive']))
        ->assertOk()
        ->assertSee('WorldPac Denver');

    $this->actingAs($this->manager)
        ->post(route('operations.settings.vendors.reactivate', $vendor))
        ->assertRedirect(route('operations.settings.vendors.index', ['status' => 'active']))
        ->assertSessionHasNoErrors();

    expect($vendor->fresh()->isActive())->toBeTrue();
});

test('settings vendor save rejects duplicate normalized names', function (): void {
    Vendor::query()->create(['name' => 'NAPA Auto Parts']);

    $this->actingAs($this->manager)
        ->from(route('operations.settings.vendors.create'))
        ->post(route('operations.settings.vendors.store'), [
            'name' => '  napa   auto   parts ',
        ])
        ->assertRedirect(route('operations.settings.vendors.create'))
        ->assertSessionHasErrors('name');

    expect(Vendor::query()->count())->toBe(1);

    $vendor = Vendor::query()->firstOrFail();

    $this->actingAs($this->manager)
        ->from(route('operations.settings.vendors.edit', $vendor))
        ->patch(route('operations.settings.vendors.update', $vendor), [
            'name' => 'O\'Reilly',
        ])
        ->assertSessionHasNoErrors();

    $other = Vendor::query()->create(['name' => 'AutoZone']);

    $this->actingAs($this->manager)
        ->from(route('operations.settings.vendors.edit', $vendor))
        ->patch(route('operations.settings.vendors.update', $vendor), [
            'name' => 'autozone',
        ])
        ->assertRedirect(route('operations.settings.vendors.edit', $vendor))
        ->assertSessionHasErrors('name');
});