<?php

use App\Ark\Runtime\Authorization\ArkRole;
use App\Models\User;
use Database\Seeders\ArkAuthorizationSeeder;

test('learn ark print selection page lists visible guides', function () {
    $this->seed(ArkAuthorizationSeeder::class);
    $this->actingAs(User::factory()->create()->assignRole(ArkRole::Admin->value));

    $this->get(route('operations.learn.print'))
        ->assertOk()
        ->assertSee('data-learn-print-guidance', false)
        ->assertSee('Select the guides you want on paper. Whole sections or individual topics - your choice.')
        ->assertSee('Print '.\App\Support\Branding\Branding::learnName())
        ->assertSee('Five Steps to Healthier Margins')
        ->assertSee('Advisor Basics')
        ->assertSee('Preview &amp; Print', false);
});

test('learn ark print preview renders only selected authorized guides', function () {
    $this->seed(ArkAuthorizationSeeder::class);
    $this->actingAs(User::factory()->create()->assignRole(ArkRole::Admin->value));

    $this->get(route('operations.learn.print', [
        'pick' => [
            'owner:daily-kpis',
            'advisor:repair-actions',
        ],
    ]))
        ->assertOk()
        ->assertSee('KPIs to Review Daily')
        ->assertSee('Repair Actions')
        ->assertSee('Gross margin')
        ->assertDontSee('Five Steps to Healthier Margins');
});

test('advisors cannot print owner guides', function () {
    $this->seed(ArkAuthorizationSeeder::class);
    $this->actingAs(User::factory()->create()->assignRole(ArkRole::Advisor->value));

    $this->get(route('operations.learn.print', [
        'pick' => ['owner:daily-kpis'],
    ]))->assertNotFound();

    $this->get(route('operations.learn.print', [
        'pick' => ['advisor:repair-actions'],
    ]))
        ->assertOk()
        ->assertSee('Repair Actions');
});

test('learn ark index links to print selection', function () {
    $this->seed(ArkAuthorizationSeeder::class);
    $this->actingAs(User::factory()->create()->assignRole(ArkRole::Advisor->value));

    $this->get(route('operations.learn.index'))
        ->assertRedirect(route('operations.learn.show', ['role' => 'advisor', 'article' => 'getting-started']));

    $this->get(route('operations.learn.show', ['role' => 'advisor', 'article' => 'getting-started']))
        ->assertOk()
        ->assertSee('Print Guides');
});
