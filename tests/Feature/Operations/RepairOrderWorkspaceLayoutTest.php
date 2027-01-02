<?php

use App\Ark\Operations\Workstations\WorkstationPresence;
use App\Ark\Runtime\Authorization\ArkRole;
use App\Models\User;
use Database\Seeders\ArkAuthorizationSeeder;

beforeEach(function (): void {
    $this->seed(ArkAuthorizationSeeder::class);
    session([WorkstationPresence::SESSION_BIND_DISMISSED => true]);
});

function workspaceLayoutDom(string $html): DOMXPath
{
    $document = new DOMDocument;
    libxml_use_internal_errors(true);
    $document->loadHTML($html);
    libxml_clear_errors();

    return new DOMXPath($document);
}

test('each job shortcut matches an action inside the parts and labor section and hides while it is open', function (): void {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $repairOrder = repairOrderForEstimateWorkspace();
    concernForEstimateWorkspace($repairOrder);

    $dom = workspaceLayoutDom($this->actingAs($advisor)
        ->get(route('operations.repair-orders.show', $repairOrder))
        ->assertOk()
        ->getContent());
    $css = (string) file_get_contents(resource_path('css/ark-ro-workspace.css'));

    foreach (['saved-work', 'labor', 'part', 'sublet', 'note', 'evidence'] as $type) {
        $inside = $dom->query('//details[@data-job-section="lines"]//button[@data-compose-type="'.$type.'"]');
        $shortcut = $dom->query('//div[@data-ro-job-actions]/button[@data-ro-job-add="'.$type.'"]');

        expect($inside->length)->toBe(1)
            ->and($shortcut->length)->toBe(1)
            ->and($shortcut->item(0)->getAttribute('@click'))->toBe($inside->item(0)->getAttribute('@click'))
            ->and($css)->toContain('.ark-job-ui:has(> details[data-job-section="lines"][open] [data-compose-type="'.$type.'"]) [data-ro-job-add="'.$type.'"]');
    }

    expect($dom->query('//*[@data-ro-work-heading]//*[@data-ro-job-defaults]')->length)->toBe(1);
});

test('narrow screens open the same financial sidebar from the footer', function (): void {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $repairOrder = repairOrderForEstimateWorkspace();

    $dom = workspaceLayoutDom($this->actingAs($advisor)
        ->get(route('operations.repair-orders.show', $repairOrder))
        ->assertOk()
        ->getContent());

    $toggle = $dom->query('//footer[@data-ro-footer]//button[@data-ro-summary-toggle]');

    expect($toggle->length)->toBe(1)
        ->and($toggle->item(0)->getAttribute('aria-controls'))->toBe('estimate-builder-rail')
        ->and($dom->query('//*[@id="estimate-builder-rail"]/*[@data-ro-summary-bar]//button[@data-ro-summary-close]')->length)->toBe(1)
        ->and($dom->query('//*[@id="estimate-total-panel"]')->length)->toBe(1)
        ->and((string) file_get_contents(resource_path('css/tabler.css')))->toContain("@import './ark-ro-workspace.css';")
        ->and((string) file_get_contents(resource_path('js/app.js')))->toContain('initRoSummaryDrawer();');
});

test('the builder deep link shows the live jobs and totals with its drawers', function (): void {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $repairOrder = repairOrderForEstimateWorkspace();
    concernForEstimateWorkspace($repairOrder);

    $dom = workspaceLayoutDom($this->actingAs($advisor)
        ->get(route('operations.repair-orders.show', ['repairOrder' => $repairOrder, 'view' => 'builder']))
        ->assertOk()
        ->getContent());

    expect($dom->query('//footer[@data-ro-footer]//button[@data-ro-summary-toggle]')->length)->toBe(1)
        ->and($dom->query('//*[@id="estimate-builder-rail"]//*[@data-ro-builder-payers]')->length)->toBe(1)
        ->and($dom->query('//*[@data-ro-builder-job-actions]//*[@data-ro-builder-select-parts or @data-ro-builder-edit-labor]')->length)->toBe(2)
        ->and((string) file_get_contents(resource_path('css/ark-theme.css')))->not->toContain('[data-ro-builder] #estimate-lines');
});

test('subpage docks fold secondary actions into one menu on phones', function (): void {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $repairOrder = repairOrderForEstimateWorkspace();

    $dom = workspaceLayoutDom($this->actingAs($advisor)
        ->get(route('operations.repair-orders.release.show', $repairOrder))
        ->assertOk()
        ->getContent());

    expect($dom->query('//aside[@data-ro-dock-subpage]//button[@data-ro-footer-more-toggle]')->length)->toBe(1)
        ->and($dom->query('//*[@id="ro-footer-more"]/a')->length)->toBeGreaterThan(0);
});

test('the shop name, inspection state and shortened footer labels stay discoverable', function (): void {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $repairOrder = repairOrderForEstimateWorkspace();
    $shop = \App\Ark\Operations\Settings\ShopSettings::current()->displayName();

    $dom = workspaceLayoutDom($this->actingAs($advisor)
        ->get(route('operations.repair-orders.show', $repairOrder))
        ->assertOk()
        ->getContent());

    expect($dom->query('//*[@id="ark-sidebar-menu"]//*[@data-ark-sidebar-shop]')->item(0)?->textContent)->toContain($shop)
        ->and($dom->query('//*[@data-ro-header-details]//*[@data-ro-header-shop]')->item(0)?->textContent)->toContain($shop)
        ->and($dom->query('//button[@data-workspace-tab="inspect"]')->item(0)?->getAttribute('title'))->toStartWith('Inspection · ')
        ->and($dom->query('//footer[@data-ro-footer]//button[@aria-label="+ Add Document"]')->length)->toBe(1);
});

test('the scrolled header keeps every action reachable from its overflow menu', function (): void {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $repairOrder = repairOrderForEstimateWorkspace();

    $dom = workspaceLayoutDom($this->actingAs($advisor)
        ->get(route('operations.repair-orders.show', $repairOrder))
        ->assertOk()
        ->getContent());

    $menu = '//header[@data-ro-header-condensed]//*[@data-ro-header-more]';
    $folded = $dom->query('//header[@data-ro-header-condensed]//a[@data-ro-header-fold]');

    expect($folded->length)->toBe(3)
        ->and($dom->query($menu.'/button[@aria-label="More repair order actions"][@aria-expanded="false"]')->length)->toBe(1)
        ->and($dom->query($menu.'//button')->length)->toBe(3)
        ->and($dom->query('//header[@data-ro-header-condensed]//a[@data-ro-builder-send and not(@data-ro-header-fold)]')->length)->toBe(1);

    foreach ($folded as $link) {
        $level = $link->getAttribute('data-ro-header-fold');
        expect($dom->query($menu.'//a[@data-ro-header-folded="'.$level.'"]')->item(0)?->getAttribute('href'))->toBe($link->getAttribute('href'));
    }
});

test('an unknown job margin is a quiet note while authorization exceptions stay prominent', function (): void {
    $render = fn (bool $quiet, string $warning) => workspaceLayoutDom(\Illuminate\Support\Facades\Blade::render(
        '<x-ark.ro.job concern-id="7" :warning="$warning" :warning-quiet="$quiet"><x-slot:header>Job</x-slot:header><x-slot:details>D</x-slot:details><x-slot:lines>L</x-slot:lines><x-slot:activity>A</x-slot:activity></x-ark.ro.job>',
        ['warning' => $warning, 'quiet' => $quiet],
    ));

    $quiet = $render(true, 'Job margin unavailable');
    $loud = $render(false, 'Authorization exception recorded on this job.');

    expect($quiet->query('//details[@data-job-section="lines"]/summary/span[@data-ro-job-warning="7"]')->item(0)?->textContent)->toBe('Job margin unavailable')
        ->and($quiet->query('//*[contains(@class, "alert-warning")]')->length)->toBe(0)
        ->and($loud->query('//div[contains(@class, "alert-warning")][@data-ro-job-warning="7"]')->length)->toBe(1);
});
