<?php

use App\Ark\Runtime\Authorization\ArkRole;
use App\Models\User;
use Database\Seeders\ArkAuthorizationSeeder;

beforeEach(function (): void {
    $this->seed(ArkAuthorizationSeeder::class);
    $this->admin = User::factory()->create()->assignRole(ArkRole::Admin->value);
});

test('shop settings landing shows searchable groups and keeps existing destinations', function () {
    $html = $this->actingAs($this->admin)
        ->get(route('operations.settings.shop.edit'))
        ->assertOk()
        ->assertSee('data-settings-hub', false)
        ->assertSee('Search shop settings...')
        ->assertSee('Shop settings')
        ->assertSee('Shop setup')
        ->assertSee('Business details')
        ->assertSee('Hours &amp; holidays', false)
        ->assertSee('Bays &amp; equipment', false)
        ->assertSee('Team')
        ->assertSee('Employees')
        ->assertSee('Roles &amp; permissions', false)
        ->assertSee('Inherited role permissions stay locked.')
        ->assertSee('Time clock')
        ->assertSee('Repair orders')
        ->assertSee('Labor rates')
        ->assertSee('Parts pricing')
        ->assertSee('Taxes &amp; shop fees', false)
        ->assertSee('Deposits')
        ->assertSee('Communications')
        ->assertSee('Phone system')
        ->assertSee('Text &amp; email', false)
        ->assertSee('Notification templates')
        ->assertSee('Intelligence')
        ->assertSee('More settings')
        ->assertSee('Appointments &amp; Setup', false)
        ->assertSee('Documents / Disclaimers')
        ->assertSee('Workflow Defaults')
        ->assertSee('Label Printing')
        ->assertSee(route('operations.time-clock.index'), false)
        ->assertSee(route('operations.shop.communications'), false)
        ->assertSee(route('operations.owner.call-intelligence'), false)
        ->assertSee('Save Shop Identity')
        ->assertSee('Shop Settings Sections')
        ->getContent();

    expect($html)->toContain('data-settings-hub-item="Business details"')
        ->and($html)->toContain('data-settings-hub-item="Labor rates"')
        ->and($html)->toContain('data-settings-hub-item="Parts pricing"')
        ->and($html)->toContain('data-settings-hub-item="Deposits"');
});

test('shop settings deep links still open the requested section', function () {
    $this->actingAs($this->admin)
        ->get(route('operations.settings.shop.edit', ['section' => 'hours']))
        ->assertOk()
        ->assertSee('data-settings-section="hours"', false)
        ->assertSee('Business Hours');

    $this->actingAs($this->admin)
        ->get(route('operations.settings.shop.edit', ['section' => 'financial', 'financial-tab' => 'deposits']))
        ->assertOk()
        ->assertSee('data-settings-section="financial"', false)
        ->assertSee('id="financial-panel-deposits"', false);
});

test('staff settings hub hides employee controls the user cannot manage', function () {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);

    $this->actingAs($advisor)
        ->get(route('operations.settings.shop.edit'))
        ->assertRedirect();
});

test('shop settings hub leads the setup group with entries a hosted product adds', function () {
    \Illuminate\Support\Facades\View::composer('operations.settings.partials.settings-hub', function ($view): void {
        $view->with('settingsHubExtras', [[
            'label' => 'Resume shop setup',
            'detail' => '1 of 7 guided steps reviewed',
            'search' => 'onboarding',
            'href' => '/app/setup/wizard',
        ]]);
    });

    $html = $this->actingAs($this->admin)->get(route('operations.settings.shop.edit'))->assertOk()
        ->assertSeeInOrder(['data-settings-hub-group="shop-setup"', 'href="/app/setup/wizard"', '1 of 7 guided steps reviewed', 'data-settings-hub-item="Business details"'], false)
        ->getContent();

    expect(substr_count($html, 'data-settings-hub-item="Resume shop setup"'))->toBe(1);
});
