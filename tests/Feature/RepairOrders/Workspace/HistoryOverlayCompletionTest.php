<?php

require_once __DIR__.'/WorkspaceFixtures.php';

use App\Ark\Operations\Documents\EstimateDocument;
use App\Ark\Operations\Financial\FinancialDocumentType;
use App\Ark\Operations\Inspections\Inspection;
use App\Ark\Operations\Inspections\InspectionItem;
use App\Ark\Operations\Inspections\InspectionItemMeasurement;
use App\Ark\Operations\Inspections\InspectionItemPhoto;
use App\Ark\Operations\Inspections\InspectionTemplate;
use App\Ark\Operations\Recommendations\DismissRecommendationAction;
use App\Ark\Operations\Recommendations\Recommendation;
use App\Ark\Operations\Recommendations\RecommendationLifecycle;
use App\Ark\Operations\Recommendations\RecommendationResolvedReason;
use App\Ark\Operations\Recommendations\ResolveRecommendationAction;
use App\Ark\Operations\RepairOrders\HistoricalPriceNotice;
use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Ark\Operations\RepairOrders\RepairOrderConcern;
use App\Ark\Operations\RepairOrders\RepairOrderConcernDisposition;
use App\Ark\Operations\RepairOrders\RepairOrderLine;
use App\Ark\Operations\RepairOrders\RepairOrderLineType;
use App\Ark\Operations\Labor\LaborAuthority;
use App\Ark\Operations\Settings\ShopSettings;
use App\Ark\Operations\RepairOrders\RepairOrderStatus;
use App\Ark\Operations\RepairOrders\Workspace\RepairOrderServiceHistoryPresenter;
use App\Ark\Operations\ScopedNotes\ScopedNote;
use App\Ark\Operations\ScopedNotes\ScopedNoteLink;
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

function overlayJson($test, $repairOrder, array $query = []): array
{
    return $test->getJson(route('operations.repair-orders.history-overlay', array_merge(['repairOrder' => $repairOrder], $query)))->assertOk()->json();
}

function priorVisit(RepairOrder $current, string $concern, string $openedAt, ?int $mileage): RepairOrder
{
    return RepairOrder::query()->create([
        'customer_id' => $current->customer_id,
        'vehicle_id' => $current->vehicle_id,
        'status' => RepairOrderStatus::Estimate,
        'concern_summary' => $concern,
        'opened_at' => $openedAt,
        'mileage_in' => $mileage,
    ]);
}

test('repairs rows show date, mileage, number, status, summary, totals, and links to the historic estimate and invoice', function () {
    $current = workspaceRepairOrder();
    [$prior] = workspacePriorVisitWithDeferred($current);
    $prior->forceFill(['mileage_in' => 61000, 'mileage_out' => 61010])->save();

    EstimateDocument::query()->create(['repair_order_id' => $prior->id, 'document_type' => FinancialDocumentType::Estimate, 'document_number' => 9001, 'status' => 'sent', 'snapshot_json' => []]);
    $invoice = EstimateDocument::query()->create(['repair_order_id' => $prior->id, 'document_type' => FinancialDocumentType::Invoice, 'document_number' => 9002, 'status' => 'issued', 'snapshot_json' => []]);

    $html = overlayJson($this, $current, ['tab' => 'repairs'])['html'];

    expect($html)->toContain('RO #'.$prior->repair_order_id)
        ->toContain('61,000 mi')
        ->toContain('data-history-total')
        ->toContain('Prior service')
        ->toContain('View estimate')->toContain('Print estimate')
        ->toContain('View invoice')->toContain('Print invoice')
        ->toContain(route('operations.repair-orders.estimate-documents.show', [$prior, $invoice]))
        ->toContain('Rear pad labor')->toContain('$260.00')
        ->toContain('Mileage in 61,000')->toContain('out 61,010')
        ->and($html)->toContain('target="_blank"');
});

test('repairs can be filtered by date range and mileage without leaving the repair order', function () {
    $current = workspaceRepairOrder();
    $old = priorVisit($current, 'Old oil change', '2025-01-15 10:00:00', 40000);
    $mid = priorVisit($current, 'Mid brake job', '2025-06-15 10:00:00', 55000);
    $new = priorVisit($current, 'New tire rotation', '2026-03-15 10:00:00', 70000);
    $has = fn (array $payload, RepairOrder $ro): bool => str_contains($payload['html'], 'data-history-repair="'.$ro->repair_order_id.'"');

    $all = overlayJson($this, $current, ['tab' => 'repairs']);
    expect($has($all, $old))->toBeTrue()->and($has($all, $mid))->toBeTrue()->and($has($all, $new))->toBeTrue();

    $dates = overlayJson($this, $current, ['tab' => 'repairs', 'from' => '2025-03-01', 'to' => '2025-12-31']);
    expect($has($dates, $old))->toBeFalse()->and($has($dates, $mid))->toBeTrue()->and($has($dates, $new))->toBeFalse()
        ->and($dates['filters'])->toMatchArray(['from' => '2025-03-01', 'to' => '2025-12-31']);

    // The "to" date includes that whole day.
    $sameDay = overlayJson($this, $current, ['tab' => 'repairs', 'from' => '2025-06-15', 'to' => '2025-06-15']);
    expect($has($sameDay, $mid))->toBeTrue()->and($has($sameDay, $old))->toBeFalse();

    $miles = overlayJson($this, $current, ['tab' => 'repairs', 'mileage_min' => '50000', 'mileage_max' => '60000']);
    expect($has($miles, $mid))->toBeTrue()->and($has($miles, $old))->toBeFalse()->and($has($miles, $new))->toBeFalse();

    $minOnly = overlayJson($this, $current, ['tab' => 'repairs', 'mileage_min' => '60000']);
    expect($has($minOnly, $new))->toBeTrue()->and($has($minOnly, $mid))->toBeFalse();

    // Filters combine with text search and keep pagination counts honest.
    $combined = overlayJson($this, $current, ['tab' => 'repairs', 'mileage_min' => '50000', 'q' => 'tire']);
    expect($has($combined, $new))->toBeTrue()->and($has($combined, $mid))->toBeFalse();

    // Swapped ranges are corrected and nonsense is ignored rather than failing the overlay.
    $swapped = overlayJson($this, $current, ['tab' => 'repairs', 'mileage_min' => '60000', 'mileage_max' => '50000']);
    expect($has($swapped, $mid))->toBeTrue()->and($swapped['filters'])->toMatchArray(['mileage_min' => 50000, 'mileage_max' => 60000]);
    $junk = overlayJson($this, $current, ['tab' => 'repairs', 'from' => 'not-a-date', 'mileage_min' => 'abc']);
    expect($has($junk, $old))->toBeTrue()->and($junk['filters'])->toMatchArray(['from' => null, 'mileage_min' => null]);

    $empty = overlayJson($this, $current, ['tab' => 'repairs', 'from' => '2030-01-01']);
    expect($empty['html'])->toContain('No previous repairs match those filters');

    // The same filters narrow inspections through their repair order.
    $template = InspectionTemplate::query()->create(['name' => 'Multi-point']);
    Inspection::query()->create(['repair_order_id' => $old->id, 'inspection_template_id' => $template->id]);
    Inspection::query()->create(['repair_order_id' => $new->id, 'inspection_template_id' => $template->id]);
    $inspections = overlayJson($this, $current, ['tab' => 'inspections', 'from' => '2026-01-01']);
    expect(substr_count($inspections['html'], 'data-history-inspection="'))->toBe(1)
        ->and($inspections['html'])->toContain('RO #'.$new->repair_order_id);
});

test('the overlay shell wires the filters and focus handling without any navigation', function () {
    $current = workspaceRepairOrder();

    $page = $this->get(route('operations.repair-orders.show', $current))->assertOk();
    $page->assertSee('data-history-filters', false)
        ->assertSee('x-model="mileageMin"', false)
        ->assertSee('x-model="from"', false)
        ->assertSee('x-ref="content"', false);

    $js = file_get_contents(base_path('resources/js/ark-ro-workspace-contacts.js'));
    expect($js)->toContain('params.set(key, String(value).trim())')
        ->toContain('restoreFocus')
        ->not->toContain('window.location');
});

test('an inspection expands to its findings, measurements, and photographs behind the authenticated photo route', function () {
    $current = workspaceRepairOrder();
    $prior = priorVisit($current, 'Brake inspection visit', '2026-01-10 09:00:00', 52000);
    $template = InspectionTemplate::query()->create(['name' => 'Multi-point']);
    $inspection = Inspection::query()->create(['repair_order_id' => $prior->id, 'inspection_template_id' => $template->id, 'completed_at' => now()->subMonths(2)]);
    $item = InspectionItem::query()->create([
        'inspection_id' => $inspection->id,
        'category' => 'brakes',
        'label' => 'Front brake pads',
        'observed_state' => 'needs_attention',
        'notes' => 'Pads glazed and thin.',
        'position' => 1,
    ]);
    InspectionItem::query()->create(['inspection_id' => $inspection->id, 'category' => 'brakes', 'label' => 'Old superseded finding', 'observed_state' => 'pass', 'position' => 2, 'superseded_at' => now()]);
    InspectionItemMeasurement::query()->create(['inspection_item_id' => $item->id, 'name' => 'Pad thickness', 'value' => '2.5', 'unit' => 'mm', 'position' => 1]);
    $photo = InspectionItemPhoto::query()->create(['inspection_item_id' => $item->id, 'purpose' => 'internal', 'storage_path' => 'inspection/test.jpg', 'content_type' => 'image/jpeg', 'original_name' => 'pads.jpg', 'byte_size' => 10]);

    $payload = RepairOrderServiceHistoryPresenter::inspectionDetail($inspection->fresh());
    $photoUrl = route('operations.repair-orders.inspection.photos.show', [$prior, $photo]);

    expect($payload['findings'])->toHaveCount(1)
        ->and($payload['findings'][0])->toMatchArray(['label' => 'Front brake pads', 'state' => 'Needs Attention', 'notes' => 'Pads glazed and thin.'])
        ->and($payload['findings'][0]['measurements'])->toBe([['name' => 'Pad thickness', 'value' => '2.5 mm']])
        ->and($payload['findings'][0]['photos'][0]['url'])->toBe($photoUrl);

    $html = overlayJson($this, $current, ['tab' => 'inspections'])['html'];
    expect($html)->toContain('data-history-finding="'.$item->id.'"')
        ->toContain('Front brake pads')->toContain('Pads glazed and thin.')
        ->toContain('Pad thickness: ')->toContain('2.5 mm')
        ->toContain($photoUrl)
        ->toContain('1 finding')
        ->not->toContain('Old superseded finding');

    // The photo URL is the staff-only route: signed-out and permission-less users do not get it.
    auth()->logout();
    $this->get($photoUrl)->assertRedirect();
    $this->actingAs(User::factory()->create())->get($photoUrl)->assertForbidden();
});

test('a new vehicle note is created and linked to the current repair order in one operation', function () {
    $current = workspaceRepairOrder();
    $store = route('operations.repair-orders.scoped-notes.store', $current);

    $payload = $this->postJson($store, ['scope' => 'vehicle', 'body' => 'Wheel locks in glovebox.', 'link_to_repair_order' => '1', 'snapshot' => '1'])
        ->assertCreated()->json();

    expect($payload['message'])->toContain('this repair order');
    $note = ScopedNote::query()->sole();
    expect($note->scope_type->value)->toBe('vehicle')->and((int) $note->scope_id)->toBe($current->vehicle_id);
    $link = ScopedNoteLink::query()->sole();
    expect($link->repair_order_id)->toBe($current->id)->and($link->scoped_note_id)->toBe($note->id)->and($link->snapshot_body)->toBe('Wheel locks in glovebox.');

    // Without the box ticked, the note is saved to the vehicle only.
    $this->postJson($store, ['scope' => 'vehicle', 'body' => 'Vehicle-only note.'])->assertCreated();
    expect(ScopedNote::query()->count())->toBe(2)->and(ScopedNoteLink::query()->count())->toBe(1);

    $html = overlayJson($this, $current, ['tab' => 'notes'])['html'];
    expect($html)->toContain('Wheel locks in glovebox.')->toContain('Vehicle-only note.')->toContain('On this RO');

    // Selecting an existing vehicle note and linking it is a separate, idempotent action.
    $vehicleOnly = ScopedNote::query()->where('body', 'Vehicle-only note.')->sole();
    $linkUrl = route('operations.repair-orders.scoped-notes.link', [$current, $vehicleOnly->id]);
    $this->postJson($linkUrl)->assertOk();
    $this->postJson($linkUrl)->assertOk();
    expect(ScopedNoteLink::query()->count())->toBe(2)->and(ScopedNote::query()->count())->toBe(2);

    // A rejected note (blank body) creates nothing at all.
    $this->postJson($store, ['scope' => 'vehicle', 'body' => '', 'link_to_repair_order' => '1'])->assertUnprocessable();
    expect(ScopedNote::query()->count())->toBe(2)->and(ScopedNoteLink::query()->count())->toBe(2);
});

test('deferred work is added once, as a recommendation, with price changes surfaced and nothing authorized', function () {
    $current = workspaceRepairOrder();
    [, $deferred] = workspacePriorVisitWithDeferred($current);
    $url = route('operations.repair-orders.deferred-work.add-to-estimate', [$current, $deferred]);

    $this->post($url)->assertRedirect()->assertSessionHas('status', fn (string $status): bool => str_contains($status, 'the customer still has to approve it') && str_contains($status, 'not copied; review them'));
    $this->post($url)->assertRedirect()->assertSessionHas('status', 'Already on this estimate.');

    $added = RepairOrderConcern::query()->where('repair_order_id', $current->id)->sole();
    expect($added->disposition)->toBe(RepairOrderConcernDisposition::Recommended)
        ->and(RepairOrderConcern::query()->where('repair_order_id', $current->id)->count())->toBe(1);

    // The historical price is never silently reused: the line is priced from current rates and a private
    // staff note records the old amount and that pricing needs review.
    $labor = RepairOrderLine::query()->where('repair_order_concern_id', $added->id)->where('type', RepairOrderLineType::Labor)->sole();
    $expectedRate = app(LaborAuthority::class)->policyRateCentsFor((string) $labor->labor_category_key, $added->laborBillingPostureKey(), ShopSettings::current());
    expect($labor->unit_price_cents)->toBe($expectedRate)->and($labor->labor_rate_cents)->toBe($expectedRate);
    $note = RepairOrderLine::query()->where('repair_order_concern_id', $added->id)->where('type', RepairOrderLineType::Note)->sole();
    expect($note->description)->toContain('Pricing review required')->toContain('$260.00')
        ->and($note->isVisibleToCustomer())->toBeFalse();
    expect($labor->subtotal_cents)->toBe((int) round($expectedRate * (float) $labor->quantity));

    // The advisor reprices the added work: the overlay now shows the difference against the historical amount.
    RepairOrderLine::query()->where('repair_order_concern_id', $added->id)->where('type', RepairOrderLineType::Labor)->update(['total_cents' => 31000]);
    $html = overlayJson($this, $current->fresh(), ['tab' => 'deferred'])['html'];
    expect($html)->toContain('data-history-price-differs')->toContain('$310.00 on this estimate vs $260.00 when deferred');

    // The wording helper only warns when the amounts differ.
    expect(HistoricalPriceNotice::message(26000, 26000))->not->toContain('Price differs')
        ->and(HistoricalPriceNotice::message(26000, 28000))->toContain('$280.00')->toContain('$260.00')->toContain('still has to approve');
});

test('a completed, cancelled, or re-deferred item follows its state and can never be added while it is not open', function () {
    $current = workspaceRepairOrder();
    $make = fn (string $title) => Recommendation::query()->create([
        'customer_id' => $current->customer_id,
        'vehicle_id' => $current->vehicle_id,
        'title' => $title,
        'lifecycle' => RecommendationLifecycle::Open,
        'discovered_at' => now()->subMonth(),
        'source_kind' => 'advisor',
    ]);
    $done = $make('Cabin filter');
    $cancelled = $make('Wiper blades');
    $open = $make('Coolant flush');
    [, $concern] = workspacePriorVisitWithDeferred($current, 'Rear pads near minimum');

    expect(overlayJson($this, $current, ['tab' => 'deferred'])['counts']['deferred'])->toBe(4);

    app(ResolveRecommendationAction::class)->handle($done, RecommendationResolvedReason::Performed, $this->advisor);
    app(DismissRecommendationAction::class)->handle($cancelled, $this->advisor, 'declined');

    $html = overlayJson($this, $current, ['tab' => 'deferred'])['html'];
    expect($html)->toContain('Coolant flush')->toContain('Rear pads near minimum')->not->toContain('Cabin filter')->not->toContain('Wiper blades');

    // Adding a resolved or dismissed recommendation is refused and creates no work.
    foreach ([$done, $cancelled] as $closed) {
        $this->post(route('operations.repair-orders.recommendations.add-to-estimate', [$current, $closed]))->assertSessionHasErrors('recommendation');
    }
    expect(RepairOrderConcern::query()->where('repair_order_id', $current->id)->count())->toBe(0);

    // A deferred concern that is approved or declined later stops being offered and cannot be added...
    $concern->forceFill(['disposition' => RepairOrderConcernDisposition::Declined])->save();
    expect(overlayJson($this, $current, ['tab' => 'deferred'])['html'])->not->toContain('Rear pads near minimum');
    $this->post(route('operations.repair-orders.deferred-work.add-to-estimate', [$current, $concern]))->assertSessionHasErrors('concern');

    // ...and when it is deferred again it is offered again, still only once.
    $concern->forceFill(['disposition' => RepairOrderConcernDisposition::Deferred])->save();
    expect(overlayJson($this, $current, ['tab' => 'deferred'])['html'])->toContain('Rear pads near minimum');
    $this->post(route('operations.repair-orders.deferred-work.add-to-estimate', [$current, $concern]));
    $this->post(route('operations.repair-orders.deferred-work.add-to-estimate', [$current, $concern]))->assertSessionHas('status', 'Already on this estimate.');
    $this->post(route('operations.repair-orders.recommendations.add-to-estimate', [$current, $open]));
    $this->post(route('operations.repair-orders.recommendations.add-to-estimate', [$current, $open]))->assertSessionHas('status', 'Already on this estimate.');

    expect(RepairOrderConcern::query()->where('repair_order_id', $current->id)->count())->toBe(2)
        ->and($open->fresh()->lifecycle)->toBe(RecommendationLifecycle::Open);
});
