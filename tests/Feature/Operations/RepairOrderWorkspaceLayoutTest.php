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

test('the builder view keeps its own summary without the drawer', function (): void {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $repairOrder = repairOrderForEstimateWorkspace();

    $this->actingAs($advisor)
        ->get(route('operations.repair-orders.show', ['repairOrder' => $repairOrder, 'view' => 'builder']))
        ->assertOk()
        ->assertDontSee('data-ro-summary-bar', false)
        ->assertDontSee('class="btn btn-sm ark-ro-summary-toggle', false);
});
