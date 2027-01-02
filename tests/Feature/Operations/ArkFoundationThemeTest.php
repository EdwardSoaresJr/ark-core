<?php

use App\Ark\Operations\Workstations\WorkstationPresence;
use Database\Seeders\ArkAuthorizationSeeder;
use Illuminate\Foundation\Vite;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\HtmlString;

beforeEach(function (): void {
    $this->seed(ArkAuthorizationSeeder::class);
    session([WorkstationPresence::SESSION_BIND_DISMISSED => true]);

    $this->app->instance(Vite::class, new class extends Vite
    {
        public function __invoke($entrypoints, $buildDirectory = null)
        {
            return new HtmlString('<!-- vite: '.implode(',', (array) $entrypoints).' -->');
        }
    });
});

test('staff pages render the shared ARK foundation shell', function (): void {
    $this->actingAs(actingAsLearnCurrentAdvisor())
        ->get(route('operations.customers.search'))
        ->assertOk()
        ->assertSee('data-ark-foundation', false)
        ->assertSee('navbar navbar-vertical', false)
        ->assertSee('Search customers, vehicles or ROs...', false)
        ->assertSee('class="page-title">Customers</h2>', false);
});

test('the shared foundation theme applies mockup tokens beyond the dashboard', function (): void {
    $css = (string) file_get_contents(resource_path('css/ark-theme.css'));

    expect($css)
        ->toContain('--ark-sidebar: #101014;')
        ->toContain('--ark-canvas: #eaf2fc;')
        ->toContain('--ark-primary: #00747c;')
        ->toContain('[data-ark-foundation].page,')
        ->toContain('[data-ark-foundation] .btn-primary {')
        ->toContain('[data-ark-foundation] .table thead th {')
        ->toContain('[data-ark-foundation] .form-control,')
        ->toContain('.sr-only {')
        ->toContain('[data-procurement-select].form-select {')
        ->toContain('[data-ark-foundation] .ark-loading {')
        ->toContain('[data-ark-foundation] .ark-field {')
        ->toContain('body:has(.ark-shop-dashboard) #stancl-setup-prompt {')
        ->toContain('.ark-vehicle-release__confirm {')
        ->toContain('bottom: calc(var(--ops-ro-dock-reserve, 5.25rem) + var(--ark-phone-bar-offset, 3.65rem));')
        ->toContain('.ark-vehicle-release__confirm-note {')
        ->toContain('.ark-assign-appointment__actions {')
        ->toContain('.ark-schedule-phone__day {')
        ->toContain('.ark-visit__actions {')
        ->toContain('.ark-intake-checkin__actions {')
        ->toContain('.ark-intake-checkin__back {')
        ->toContain('.ark-visit-diagnosis__back {')
        ->toContain('.ark-visit-supplement__back {')
        ->toContain('.ark-visit-supplement__actions {')
        ->toContain('.ark-visit-approved__back {')
        ->toContain('.ark-visit-approved__actions {')
        ->toContain('.ark-visit-verification__back {')
        ->toContain('.ark-ro-verification-actions {')
        ->toContain('.ark-visit-payment__back {')
        ->toContain('.ark-visit-payment__actions {')
        ->toContain('.ark-visit-complete__actions {')
        ->toContain('[data-ro-phone-inspection-counts]')
        ->toContain('[data-ark-ro-workspace][data-worksheet-root] .ark-ro-phone-jobs .card {')
        ->toContain('margin-bottom: 0.28rem !important;')
        ->toContain('[data-ark-ro-workspace][data-worksheet-root] .ark-ro-workspace-tabs .nav-link {')
        ->toContain('[data-ark-ro-workspace][data-worksheet-root] .ark-ro-workspace-tabs [data-workspace-tab-count] {')
        ->toContain('[data-inspection-surface="standard"] [data-inspection-sections-toc] {')
        ->toContain('[data-inspection-surface="standard"] .ark-inspection-conditions {')
        ->toContain('grid-template-columns: repeat(3, minmax(0, 1fr));')
        ->toContain('.ark-inspection-workflow__back {')
        ->toContain('.ark-ro-job:not([data-job-complete-view]) > .ark-ro-job-phone-complete {')
        ->toContain('[data-job-complete-view] .ark-ro-job-focus__complete-footer {')
        ->toContain('.ark-ro-recommendation-add__back {')
        ->toContain('.ark-ro-finding__back {')
        ->toContain('.ark-ro-review__back {')
        ->toContain('.ark-ro-advisor__back {')
        ->toContain('.ark-ro-addon__back {')
        ->toContain('[data-recommendation-addon] {')
        ->toContain('.ark-ro-preview__back {')
        ->toContain('[data-customer-preview] {')
        ->toContain('[data-ro-builder-send-panel] .ark-ro-builder-drawer__footer {')
        ->toContain('[data-ro-builder-send-panel] [data-send-estimate-included] { order: 7; }')
        ->toContain('[data-ro-builder-send-panel] .ark-ro-builder-drawer__footer {
        order: 8;
        position: sticky;')
        ->toContain('[data-ro-builder-send-panel] [data-send-estimate-totals] { order: 2; }')
        ->toContain('[data-ro-builder-send-panel] [data-send-estimate-to] { order: 3; }')
        ->toContain('[data-ro-builder-send-panel] [data-send-estimate-message] { order: 6; }')
        ->toContain('[data-ro-builder-send-panel] [data-send-estimate-totals] .card-body > .d-flex.mb-2,')
        ->toContain('body:has([data-ro-adaptive-header]) .ark-page-context {')
        ->toContain('.ark-ro-adaptive-header__vehicle-meta {')
        ->toContain('.ark-vehicle-release:has([data-ro-adaptive-header]) {')
        ->toContain('body:has([data-vehicle-release]) .ark-ro-adaptive-header__people,')
        ->not->toContain('[data-ro-builder] #ro-orientation-header,')
        ->toContain('[data-recommendation-finding] {')
        ->toContain('[data-inspection-surface="standard"] [data-inspection-point] .row.g-2 {')
        ->toContain('background-color: var(--ark-primary, #00747c);')
        ->not->toContain('[data-ro-open-release] {
        display: none;');
});

test('foundation loading, field, and empty-state components keep labels and validation text', function (): void {
    $loading = Blade::render('<x-tabler.loading-state label="Loading customers" />');
    $field = Blade::render('<x-tabler.field name="phone" label="Phone" error="Enter a phone number."><input id="phone" class="form-control is-invalid"></x-tabler.field>');
    $empty = Blade::render('<x-tabler.empty-state icon="users">No customers match this search.</x-tabler.empty-state>');

    expect($loading)
        ->toContain('ark-loading')
        ->toContain('Loading customers')
        ->toContain('role="status"')
        ->and($field)
        ->toContain('Phone')
        ->toContain('Enter a phone number.')
        ->toContain('ark-field__error')
        ->and($empty)
        ->toContain('ark-empty')
        ->toContain('No customers match this search.');
});

test('the design system maps shared roles and renders metric and state components', function (): void {
    $this->actingAs(actingAsLearnCurrentAdvisor())
        ->get(route('operations.customers.search'))
        ->assertOk()
        ->assertSee('data-ark-ui', false);

    $metric = Blade::render('<x-tabler.metric label="Gross profit" tone="success" />');
    $state = Blade::render('<x-tabler.state kind="error" title="Could not load">Try again.</x-tabler.state>');

    expect((string) file_get_contents(resource_path('css/ark-theme.css')))
        ->toContain('--tblr-primary: var(--ark-action);')
        ->toContain('--tblr-secondary: var(--ark-muted);')
        ->and($metric)->toContain('ark-metric--success')->toContain('Unavailable')
        ->and($state)->toContain('role="alert"')->toContain('Could not load');
});
