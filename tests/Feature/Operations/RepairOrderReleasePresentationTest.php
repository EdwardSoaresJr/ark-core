<?php

use App\Ark\Runtime\Authorization\ArkRole;
use App\Models\User;
use Database\Seeders\ArkAuthorizationSeeder;
use Database\Seeders\RepairOrderStatusCatalogSeeder;

beforeEach(function () {
    $this->seed(ArkAuthorizationSeeder::class);
    $this->seed(RepairOrderStatusCatalogSeeder::class);
    $this->advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $this->actingAs($this->advisor);
});

test('an unpaid issued invoice keeps vehicle release blocked and labels the document as an invoice', function () {
    $repairOrder = financialCloseoutRepairOrder();
    issueFinalInvoiceFor($repairOrder);

    $this->get(route('operations.repair-orders.release.show', $repairOrder->fresh()))
        ->assertOk()
        ->assertSee('View invoice')
        ->assertDontSee('View receipt')
        ->assertSee('Collect the full balance due before closing paid')
        ->assertSee('data-release-confirm-button disabled', false);

    $concern = $repairOrder->fresh()->concerns()->firstOrFail();
    $this->get(route('operations.repair-orders.jobs.show', [$repairOrder->fresh(), $concern]))
        ->assertOk()
        ->assertSee('View invoice')
        ->assertDontSee('View receipt');
});

test('paid release stays blocked until mileage out is recorded', function () {
    $repairOrder = financialCloseoutRepairOrder();
    issueFinalInvoiceFor($repairOrder);
    payRepairOrderInFull($repairOrder->fresh());
    $repairOrder->forceFill(['mileage_out' => null])->save();

    $this->get(route('operations.repair-orders.release.show', $repairOrder->fresh()))
        ->assertOk()
        ->assertSee('Enter mileage out before moving to Closed.')
        ->assertSee('data-release-confirm-button disabled', false);
});

test('a paid invoice labels the issued document as a receipt and allows paid release', function () {
    $repairOrder = financialCloseoutRepairOrder();
    issueFinalInvoiceFor($repairOrder);
    payRepairOrderInFull($repairOrder->fresh());

    $this->get(route('operations.repair-orders.release.show', $repairOrder->fresh()))
        ->assertOk()
        ->assertSee('View receipt')
        ->assertDontSee('Collect the full balance due before closing paid')
        ->assertSee('Confirm vehicle release')
        ->assertSee('Open payment workspace')
        ->assertSee('Send estimate');
});

test('a technician can open vehicle release without advisor send or payment actions', function () {
    $repairOrder = financialCloseoutRepairOrder();
    issueFinalInvoiceFor($repairOrder);
    $technician = User::factory()->create()->assignRole(ArkRole::Technician->value);

    $this->actingAs($technician)
        ->get(route('operations.repair-orders.release.show', $repairOrder->fresh()))
        ->assertOk()
        ->assertDontSee('View invoice')
        ->assertDontSee('data-ro-builder-send', false)
        ->assertDontSee('data-ro-builder-authorization', false)
        ->assertDontSee('data-ro-builder-preview', false)
        ->assertDontSee('Open payment workspace')
        ->assertDontSee('Confirm vehicle release');
});

test('an unpaid issued invoice labels visit complete as an invoice and hides it from technicians', function () {
    $repairOrder = financialCloseoutRepairOrder();
    issueFinalInvoiceFor($repairOrder);

    $this->get(route('operations.repair-orders.visit.complete', $repairOrder->fresh()))
        ->assertOk()
        ->assertSee('View invoice')
        ->assertDontSee('View receipt');

    $technician = User::factory()->create()->assignRole(ArkRole::Technician->value);
    $this->actingAs($technician)
        ->get(route('operations.repair-orders.visit.complete', $repairOrder->fresh()))
        ->assertOk()
        ->assertDontSee('View invoice')
        ->assertDontSee('View receipt');
});
