@php
    use App\Ark\Operations\RepairOrders\ScopeEntryKind;
    use App\Ark\ShopMemory\ShopMemoryFeatures;
    use App\Ark\ShopMemory\ShopMemoryProviderCatalog;

    $isTerminal = $isTerminal ?? false;
    $editingLineId = $editingLineId ?? null;
    $engineOilServices = $engineOilServices ?? collect();
    $testingAuthorizations = $testingAuthorizations ?? collect();
    $evidenceGallery = $evidenceGallery ?? ['items' => collect(), 'concerns' => collect()];
    $evidenceItems = $evidenceGallery['items'] ?? collect();
    $customerDocuments = $customerDocuments ?? collect();
    $attachableDocuments = $attachableDocuments ?? collect();
    $evidenceConcerns = $evidenceGallery['concerns'] ?? collect();

    $defaultEntryKind = ScopeEntryKind::CustomerRequested;
    $problemLanguageEnabled = ShopMemoryFeatures::providerEnabled(ShopMemoryProviderCatalog::HISTORICAL_CONCERN)
        || ShopMemoryFeatures::providerEnabled(ShopMemoryProviderCatalog::TECHNICIAN_OBSERVATION)
        || ShopMemoryFeatures::providerEnabled(ShopMemoryProviderCatalog::INSPECTION_FINDING)
        || ShopMemoryFeatures::providerEnabled(ShopMemoryProviderCatalog::CUSTOMER_INTAKE);
    $aiRewriteEnabled = ShopMemoryFeatures::aiRewriteEnabled();
    $vocabularyUrl = route('operations.repair-orders.concerns.vocabulary-suggest', $repairOrder);
    $concernMemoryUrl = route('operations.repair-orders.concern-memory-suggest', $repairOrder);
    $intakeConfig = [
        'suggestUrl' => $problemLanguageEnabled ? $concernMemoryUrl : $vocabularyUrl,
        'suggestMode' => $problemLanguageEnabled ? 'shop_memory' : 'vocabulary',
        'defaultEntryKind' => $defaultEntryKind->value,
        'eventUrl' => route('operations.shop-memory.suggestion-events.store'),
        'rewriteUrl' => route('operations.repair-orders.ai-rewrite', $repairOrder),
        'aiRewriteEnabled' => $aiRewriteEnabled,
        'repairOrderId' => $repairOrder->id,
        'surface' => 'add_concern',
        'priorVisits' => $priorVisitMentions['suggestions'] ?? [],
    ];

    $initialTask = null;
    $initialContext = [];

    if ($editingLineId) {
        $editingLine = $repairOrder->lines->firstWhere('id', $editingLineId);
        $initialTask = 'edit-line';
        $initialContext = [
            'lineId' => $editingLineId,
            'lineLabel' => $editingLine?->type?->staffLabel() ?? 'Line',
            'lineType' => $editingLine?->type?->value,
        ];
    } elseif ($errors->has('summary') || $errors->has('observed_summary') || $errors->has('scope_entry_kind')) {
        $initialTask = 'concern';
    } elseif (old('type') && filled(old('repair_order_concern_id'))) {
        $type = (string) old('type');
        if (in_array($type, ['labor', 'part', 'sublet', 'note'], true)) {
            $initialTask = $type;
            $initialContext = [
                'lineType' => $type,
                'concernId' => (int) old('repair_order_concern_id'),
            ];
            if (filled(old('repair_order_work_group_id'))) {
                $initialContext['workGroupId'] = (int) old('repair_order_work_group_id');
            }
        }
    } elseif (old('title') && $errors->any()) {
        $initialTask = 'repair-action';
        $initialContext = [
            'concernId' => (int) old('repair_order_concern_id', 0),
        ];
    } elseif ($errors->has('visit_reason')) {
        $initialTask = 'visit-reason';
    } elseif ($errors->has('review_request')) {
        $initialTask = 'review-request';
        $initialContext = [
            'closePaid' => (string) old('close_paid', '') === '1',
        ];
    } elseif ($errors->hasAny(['customer_states', 'verified_findings', 'dtcs_summary', 'recommendation', 'summary'])
        && filled(old('summary'))) {
        $initialTask = 'concern-narrative';
    }

    $reviewRequest = $reviewRequest ?? app(\App\Ark\Operations\Messaging\ReviewRequestProjection::class)->for($repairOrder);
    $workspaceModalFragment = (bool) ($workspaceModalFragment ?? false);
    $deferWorkspaceModalPanels = ! $workspaceModalFragment
        && $initialTask === null
        && ! $errors->any();
    $workspaceModalSrc = $deferWorkspaceModalPanels
        ? route('operations.repair-orders.workspace-modal', $repairOrder)
        : null;
@endphp


@if ($workspaceModalFragment)
    @include('operations.repair-orders.partials.workspace-modal.host-panels')
@else
    <x-tabler.workspace-modal
        :initial-task="$isTerminal ? null : $initialTask"
        :initial-context="$isTerminal ? [] : $initialContext"
        :data-workspace-modal-src="$workspaceModalSrc"
    >
        @unless ($deferWorkspaceModalPanels)
            @include('operations.repair-orders.partials.workspace-modal.host-panels')
        @endunless
    </x-tabler.workspace-modal>
@endif
