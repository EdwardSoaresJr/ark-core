<?php

use App\Ark\Operations\Documents\CustomerFacingDocumentBoundary;
use App\Ark\Operations\Documents\DocumentPdfPresenter;
use App\Ark\Operations\Documents\EstimateDocumentPdfSnapshot;
use App\Ark\Operations\Documents\EstimateDocumentService;
use App\Ark\Operations\Documents\NativePhpPdfRenderer;
use App\Ark\Operations\Portal\EstimateAccessToken;
use App\Ark\Operations\Portal\PortalEstimateSnapshot;
use App\Ark\Operations\RepairOrders\RepairOrderStatus;
use App\Ark\Operations\ScopedNotes\Actions\CreateScopedNote;
use App\Ark\Operations\ScopedNotes\Actions\LinkScopedNoteToRepairOrder;
use App\Ark\Operations\ScopedNotes\Enums\ScopedNoteScope;
use App\Ark\Operations\ScopedNotes\Enums\ScopedNoteVisibility;
use App\Ark\Operations\ScopedNotes\ScopedNoteCustomerBoundary;
use App\Ark\Operations\Settings\ShopSettings;
use Database\Seeders\ArkAuthorizationSeeder;

const INTERNAL_MARKER = 'ZX-INTERNAL-SECRET-7731';

beforeEach(function () {
    $this->seed(ArkAuthorizationSeeder::class);
    ShopSettings::current()->update(['portal_signature_required' => false]);
    $this->ro = repairOrderForCommunication(status: RepairOrderStatus::WaitingApproval)->fresh();

    // One internal note on every scope that touches the repair order, pinned, one linked with a snapshot.
    foreach ([
        [ScopedNoteScope::Vehicle, $this->ro->vehicle_id],
        [ScopedNoteScope::Customer, $this->ro->customer_id],
        [ScopedNoteScope::RepairOrder, $this->ro->id],
    ] as $index => [$scope, $id]) {
        $note = app(CreateScopedNote::class)->handle(null, $scope, $id, INTERNAL_MARKER.'-'.$scope->value, ScopedNoteVisibility::Internal, true);
        if ($index === 0) {
            app(LinkScopedNoteToRepairOrder::class)->handle($note, $this->ro, null, snapshot: true);
        }
    }
});

test('internal scoped notes never appear on the customer portal estimate', function () {
    $plainToken = str_repeat('e', 64);
    presentCustomerEstimate($this->ro);
    EstimateAccessToken::createForPlainToken($this->ro, $plainToken);

    $response = $this->get(route('portal.estimates.show', ['token' => $plainToken]));

    $response->assertOk();
    expect($response->getContent())->not->toContain(INTERNAL_MARKER);

    $pdf = $this->get(route('portal.estimates.pdf.view', ['token' => $plainToken]));
    expect((string) $pdf->getContent())->not->toContain(INTERNAL_MARKER);
});

test('internal scoped notes never reach the customer pdf or customer document snapshot', function () {
    $snapshot = app(PortalEstimateSnapshot::class)->forRepairOrder($this->ro);

    $document = app(EstimateDocumentService::class)->resolveForRepairOrder($this->ro, null);
    $html = view(NativePhpPdfRenderer::VIEW, ['document' => $document, 'snapshot' => $snapshot])->render();

    expect(json_encode($snapshot))->not->toContain(INTERNAL_MARKER)
        ->and($html)->not->toContain(INTERNAL_MARKER);
});

test('the customer facing boundary strips scoped note payloads at any depth even if a caller adds them', function () {
    $raw = app(EstimateDocumentPdfSnapshot::class)->resolve(app(EstimateDocumentService::class)->resolveForRepairOrder($this->ro, null));
    $raw['scoped_notes'] = [['body' => INTERNAL_MARKER]];
    $raw['pinned_alerts'] = [['body' => INTERNAL_MARKER]];
    $raw['repair_order']['scoped_note_links'] = [['snapshot_body' => INTERNAL_MARKER]];
    $raw['concerns'][0]['pinned_notes'] = [INTERNAL_MARKER];

    $sanitized = app(CustomerFacingDocumentBoundary::class)->sanitize($raw);
    $prepared = app(DocumentPdfPresenter::class)->prepareForCustomer($raw);

    expect(json_encode($sanitized))->not->toContain(INTERNAL_MARKER)
        ->and(json_encode($prepared))->not->toContain(INTERNAL_MARKER);
});

test('only explicitly customer authorized notes are ever offered to a customer surface', function () {
    $internal = app(CreateScopedNote::class)->handle(null, ScopedNoteScope::Vehicle, $this->ro->vehicle_id, 'internal default');
    $shared = app(CreateScopedNote::class)->handle(null, ScopedNoteScope::Vehicle, $this->ro->vehicle_id, 'explicit share', ScopedNoteVisibility::CustomerAuthorized, false, true);

    $visible = app(ScopedNoteCustomerBoundary::class)->customerVisible([$internal, $shared]);

    expect($visible)->toHaveCount(1)->and($visible[0]->id)->toBe($shared->id);

    $shared->forceFill(['archived_at' => now()])->save();
    expect(app(ScopedNoteCustomerBoundary::class)->customerVisible([$internal, $shared->fresh()]))->toBe([]);
});
