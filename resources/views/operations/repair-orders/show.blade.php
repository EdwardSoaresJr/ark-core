<x-operations.app title="Repair Order - RO #{{ $repairOrder->repair_order_id }}" :printing="true" ui="tabler">
    @php
        $isTerminal = $repairOrder->isTerminal();
        $statusCatalog = app(\App\Ark\Operations\RepairOrders\Status\RepairOrderStatusCatalog::class);
        $lifecycleOptions = app(\App\Ark\Operations\RepairOrders\Status\RepairOrderStatusCatalog::class)
            ->allowedTargetSlugs($repairOrder->status->value, auth()->user());
        $closeVariantOptions = $statusCatalog->allowedCloseVariants($repairOrder->status, auth()->user());
    @endphp
    @php
        $repairOrderShowJs = public_path('js/ark/repair-order-show.js');
        $repairOrderShowJsSource = is_file($repairOrderShowJs)
            ? str_replace("\r\n", "\n", (string) file_get_contents($repairOrderShowJs))
            : '';
    @endphp
    <script type="application/json" id="ark-repair-order-page">{!! json_encode([
        'repairOrderId' => (string) $repairOrder->repair_order_id,
        'csrfToken' => csrf_token(),
    ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES) !!}</script>
    <script>{!! $repairOrderShowJsSource !!}</script>

    @php
        $partsTechLauncher = app(App\Ark\Operations\Parts\PartsTechCatalogLauncher::class);
        $partstechPoNumber = $partsTechLauncher->poNumber($repairOrder);
        $partstechPrepareUrl = $partsTechLauncher->usesRemoteCartPreparation(auth()->user())
            ? route('operations.repair-orders.partstech.prepare', $repairOrder)
            : '';
        $canImportPartstechQuote = $partsTechLauncher->usesRemoteCartPreparation(auth()->user());
        $repairOrder->loadMissing(['customer', 'assignedTechnician', 'appointments.workstation', 'concerns.lines']);
        $partstechShopSettings = App\Ark\Operations\Settings\ShopSettings::current();
        $defaultPartsMatrixKey = $partstechShopSettings->defaultPartsMatrix()['key'];
        $partstechCatalogUrl = $partsTechLauncher->launchUrl($repairOrder);
        $partstechBlockedReason = $partsTechLauncher->blockedReason($repairOrder);
        $partstechCatalogWarning = $partsTechLauncher->catalogWarning($repairOrder);
        $partsCatalogs = app(App\Ark\Operations\Parts\PartsCatalogConnections::class)
            ->forRepairOrder($repairOrder, auth()->user());
        $laborGuideConcernId = $repairOrder->concerns->count() === 1
            ? $repairOrder->concerns->first()->id
            : null;
        $rteLaborGuide = app(App\Ark\Operations\LaborGuides\Rte\RteLaborGuideContext::class)
            ->forRepairOrder($repairOrder, $laborGuideConcernId);
        $rteLaborConcerns = $repairOrder->concerns
            ->map(fn ($concern): array => [
                'id' => $concern->id,
                'summary' => $concern->summary,
            ])
            ->values()
            ->all();
        $laborGuides = app(App\Ark\Operations\LaborGuides\LaborGuideConnections::class)
            ->forRepairOrder($repairOrder, $laborGuideConcernId, $rteLaborGuide);
        $estimateToolbarPersistUrl = route('operations.estimate-toolbar.default');
        $partsCatalogDefault = App\Ark\Runtime\Preferences\EstimateToolbarPreference::resolve(
            auth()->user(),
            App\Ark\Runtime\Preferences\EstimateToolbarPreference::KIND_PARTS,
            collect($partsCatalogs)
                ->filter(fn (array $catalog): bool => ($catalog['mode'] ?? 'catalog') === 'catalog' && $catalog['can_open'])
                ->pluck('key')
                ->all()
                ?: collect($partsCatalogs)->filter(fn (array $catalog): bool => $catalog['can_open'])->pluck('key')->all()
                ?: array_column($partsCatalogs, 'key'),
        );
        $laborGuideDefault = App\Ark\Runtime\Preferences\EstimateToolbarPreference::resolve(
            auth()->user(),
            App\Ark\Runtime\Preferences\EstimateToolbarPreference::KIND_LABOR,
            array_column($laborGuides, 'key'),
        );
        $estimatingTools = $isTerminal ? null : [
            'parts_catalogs' => $partsCatalogs,
            'parts_catalog_default' => $partsCatalogDefault,
            'labor_guides' => $laborGuides,
            'labor_guide_default' => $laborGuideDefault,
            'cart' => $canImportPartstechQuote
                && (auth()->user()?->can(App\Ark\Runtime\Authorization\ArkCapability::RepairOrdersManage->value) ?? false),
        ];
    @endphp
    @php
        $roBuilderView = request()->query('view') === 'builder';
    @endphp
    <section
        data-worksheet-root
        data-ark-ro-workspace
        @if ($roBuilderView) data-ro-builder @endif
        @if (session('ark_line_id')) data-ark-line-id="{{ session('ark_line_id') }}" @endif
        @if (session(\App\Ark\Operations\RepairOrders\WorksheetContinuity::SESSION_SCOPE)) data-continuity-scope="{{ session(\App\Ark\Operations\RepairOrders\WorksheetContinuity::SESSION_SCOPE) }}" @endif
        @if (session(\App\Ark\Operations\RepairOrders\WorksheetContinuity::SESSION_CONCERN)) data-continuity-concern-id="{{ session(\App\Ark\Operations\RepairOrders\WorksheetContinuity::SESSION_CONCERN) }}" @endif
        x-data="Object.assign(arkWorksheetCollaboration({
            repairOrderId: @js($repairOrder->repair_order_id),
            estimateVersion: @js($estimateVersion),
            currentUserId: @js(auth()->id()),
            estimateVersionField: @js(App\Ark\Operations\RepairOrders\RepairOrderConcurrency::FIELD),
            surface: @js($worksheetSurface),
            conflictFragment: 'estimate-lines',
            heartbeatUrl: @js(route('operations.repair-orders.worksheet-sessions.heartbeat', $repairOrder)),
            releaseUrl: @js(route('operations.repair-orders.worksheet-sessions.release', $repairOrder)),
            broadcastEnabled: @js(App\Ark\Operations\RepairOrders\RepairOrderEstimateBroadcast::enabled()),
            broadcastChannel: @js(App\Ark\Operations\RepairOrders\RepairOrderEstimateBroadcast::channelName($repairOrder->repair_order_id)),
        }), arkWorksheetContinuity({
            worksheetScopeId: 'estimate-lines',
            continuityPanelIds: ['worksheet-status-flash', 'ro-identity-band', 'ro-inspection-tab-signal', 'visit-reason', 'estimate-builder-rail', 'estimate-total-panel', 'review-toolbar', 'workspace-modal-host', 'ro-workspace-overlays', 'ro-orientation-header', 'ark-page-context'],
            conflictFragment: 'estimate-lines',
            refreshScopeMap: {
                worksheet: 'estimate-lines',
                rail: 'estimate-builder-rail',
                toolbar: 'review-toolbar',
                financial: 'estimate-builder-rail',
            },
        }), {
            partsMatrices: @js($partsMatrices),
            defaultPartsMatrixKey: @js($defaultPartsMatrixKey),
            partstechCatalogUrl: @js($partstechCatalogUrl),
            partstechPrepareUrl: @js($partstechPrepareUrl),
            partstechPoNumber: @js($partstechPoNumber),
            partstechCatalogWarning: @js($partstechCatalogWarning),
            partstechNotice: '',
            partstechCartLocked: false,
            partstechBlockingReference: '',
            partstechCatalogOpening: false,
            partstechPullLoading: false,
            partstechPullStatus: '',
            partstechPreferredConcernId: '',
            partstechCatalogWindow: null,
            partstechPoWatchTimer: null,
            partstechLastStampedOrders: 0,
            partstechPoWatchUntil: 0,
            partstechOpenedCatalogUrl: '',
            partstechPoCopied: false,
            laborGuideNotice: '',
            partsCatalogMenu: false,
            partsCatalogDefaultKey: @js($partsCatalogDefault),
            partsCatalogSelectedKey: @js($partsCatalogDefault),
            partsCatalogItems: @js($partsCatalogs),
            partsCatalogActionLabel: '',
            laborGuideMenu: false,
            laborGuideDefaultKey: @js($laborGuideDefault),
            laborGuideItems: @js($laborGuides),
            estimateToolbarPersistUrl: @js($estimateToolbarPersistUrl),
            estimateContext: null,
            clearLaborGuideNotice() {
                this.laborGuideNotice = '';
            },
            partsCatalogSelected() {
                const catalogs = this.partsCatalogItems.filter((item) => item.mode === 'catalog');

                if (catalogs.length) {
                    return catalogs.find((item) => item.key === this.partsCatalogSelectedKey) || catalogs[0] || null;
                }

                return this.partsCatalogItems.find((item) => item.key === this.partsCatalogSelectedKey) || this.partsCatalogItems[0] || null;
            },
            partsCatalogByKey(key) {
                return this.partsCatalogItems.find((item) => item.key === key) || null;
            },
            activatePartsCatalogItem(item) {
                if (! item) {
                    return;
                }

                if (item.mode === 'link') {
                    this.openPartsCatalog(item.key);
                    this.partsCatalogMenu = false;

                    return;
                }

                this.selectPartsCatalog(item.key);
            },
            selectPartsCatalog(key) {
                if (! this.partsCatalogByKey(key)) {
                    return;
                }

                this.partsCatalogSelectedKey = key;
                this.partsCatalogMenu = false;
            },
            laborGuidePrimary() {
                return this.laborGuideItems.find((item) => item.key === this.laborGuideDefaultKey) || this.laborGuideItems[0] || null;
            },
            laborGuideSecondary() {
                const key = this.laborGuidePrimary()?.key;

                return this.laborGuideItems.filter((item) => item.key !== key);
            },
            focusLaborGuideConcern() {
                const sections = [...document.querySelectorAll('section[id^=concern-]')]
                    .filter((el) => /^concern-\d+$/.test(el.id));

                if (sections.length === 0 || ! this.rteLabor) {
                    return;
                }

                const nearest = sections
                    .map((el) => ({ el, top: el.getBoundingClientRect().top }))
                    .sort((a, b) => Math.abs(a.top - 140) - Math.abs(b.top - 140))[0];
                const id = Number(nearest.el.id.replace('concern-', ''));

                if (Number.isFinite(id)) {
                    this.rteLabor.concernId = id;
                }
            },
            runLaborGuideItem(item) {
                if (! item) {
                    return;
                }

                this.focusLaborGuideConcern();
                this.laborGuideMenu = false;

                if (item.kind === 'rte') {
                    this.openRteLaborGuide();

                    return;
                }

                if (item.labor_guide) {
                    this.openLaborGuide(
                        item.labor_guide.url,
                        item.labor_guide.vin,
                        item.labor_guide.notice,
                        item.labor_guide.windowName,
                    );
                }
            },
            setEstimateToolbarDefault(kind, key) {
                if (kind === 'parts_catalog') {
                    this.partsCatalogDefaultKey = key;
                    this.partsCatalogSelectedKey = key;
                    this.partsCatalogMenu = false;
                } else {
                    this.laborGuideDefaultKey = key;
                    this.laborGuideMenu = false;
                }

                const token = document.querySelector('meta[name=csrf-token]')?.content || '';

                fetch(this.estimateToolbarPersistUrl, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        Accept: 'application/json',
                        'X-CSRF-TOKEN': token,
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    body: JSON.stringify({ kind, key }),
                }).catch(() => {});
            },
            initEstimateContextFromHash() {
                const hash = (window.location.hash || '').replace(/^#/, '');

                if (hash === 'auth' || hash === 'authorization-rail') {
                    this.estimateContext = 'auth';
                } else if (hash === 'portal' || hash === 'portal-rail' || hash === 'customer-view') {
                    this.estimateContext = 'portal';
                } else if (hash === 'parts' || hash === 'parts-rail') {
                    this.estimateContext = 'parts';
                }
            },
            toggleEstimateContext(name) {
                this.estimateContext = this.estimateContext === name ? null : name;
            },
            openPartsCatalog(key, forceCartSwitch = false, concernId = null) {
                const catalog = this.partsCatalogByKey(key);
                this.partsCatalogActionLabel = catalog?.label || '';

                if (key === 'partstech') {
                    return this.openPartsTechCatalog(forceCartSwitch, concernId);
                }

                if (catalog?.launch) {
                    this.openLaborGuide(
                        catalog.launch.url,
                        catalog.launch.vin,
                        catalog.launch.notice,
                        catalog.launch.windowName || (catalog.mode === 'link' ? '_blank' : null),
                    );
                }
            },
            pullPartsCatalogQuote(key) {
                if (key !== 'partstech' || this.partsCatalogSelectedKey !== 'partstech') {
                    return;
                }

                const catalog = this.partsCatalogByKey(key);
                this.partsCatalogActionLabel = catalog?.cart_label || catalog?.label || '';

                this.$dispatch(
                    'ark:partstech-pull-quote',
                    this.partstechPreferredConcernId ? { concernId: this.partstechPreferredConcernId } : {},
                );
            },
            partsTechCatalogUrlWithConcern(catalogUrl, concernId) {
                if (! catalogUrl || ! concernId) {
                    return catalogUrl;
                }

                try {
                    const url = new URL(catalogUrl);

                    url.searchParams.set('concern_id', String(concernId));

                    return url.toString();
                } catch {
                    return catalogUrl;
                }
            },
            async openPartsTechCatalog(forceCartSwitch = false, concernId = null) {
                if (! this.partstechCatalogUrl || this.partstechCatalogOpening || this.partstechPullLoading) {
                    return;
                }

                this.partstechPreferredConcernId = concernId != null && concernId !== ''
                    ? String(concernId)
                    : '';

                this.partstechPoCopied = false;

                if (this.partstechPoNumber) {
                    try {
                        await navigator.clipboard.writeText(this.partstechPoNumber);
                        this.partstechPoCopied = true;
                    } catch {
                        this.partstechPoCopied = false;
                    }
                }

                let catalogUrl = this.partstechCatalogUrl;
                const preferredConcernId = this.partstechPreferredConcernId || null;

                let stampedOrderCount = 0;

                if (this.partstechPrepareUrl) {
                    this.partstechCatalogOpening = true;

                    try {
                        const response = await fetch(this.partstechPrepareUrl, {
                            method: 'POST',
                            credentials: 'same-origin',
                            headers: {
                                Accept: 'application/json',
                                'Content-Type': 'application/json',
                                'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content || '',
                            },
                            body: JSON.stringify({
                                force_cart_switch: forceCartSwitch,
                                concern_id: preferredConcernId,
                            }),
                        });

                        const payload = await response.json().catch(() => ({}));

                        if (payload?.cart_locked) {
                            this.partstechCartLocked = true;
                            this.partstechBlockingReference = payload?.blocking_cart_reference || '';
                            this.partstechNotice = payload?.message || 'PartsTech is busy on another repair order.';

                            return;
                        }

                        if (! response.ok && ! payload?.catalog_url) {
                            this.partstechNotice = payload?.message || 'PartsTech Catalog is unavailable.';

                            return;
                        }

                        this.partstechCartLocked = false;
                        this.partstechBlockingReference = '';

                        if (payload?.catalog_url) {
                            catalogUrl = payload.catalog_url;
                        }

                        stampedOrderCount = Number(payload?.stamped_order_count || 0);

                        if (! response.ok || payload?.prepared === false) {
                            const loginHint = payload?.partstech_login
                                ? 'Sign into PartsTech in your browser as ' + payload.partstech_login + '. '
                                : 'Sign into PartsTech using the same login ARK uses for your profile (or shop default). ';

                            this.partstechNotice = payload?.message || (loginHint + 'Confirm PO shows ' + (this.partstechPoNumber || 'R{RO}') + ' after ARK prepares the cart.');
                        } else {
                            const notices = [];

                            if (payload?.partstech_login) {
                                const seat = payload?.partstech_login_source === 'user'
                                    ? 'Using your PartsTech account (' + payload.partstech_login + ')'
                                    : 'Using the shop PartsTech account (' + payload.partstech_login + ')';
                                notices.push(seat + ' · PO ' + (payload.cart_reference || this.partstechPoNumber || 'R{RO}'));
                            }

                            if (Array.isArray(payload?.warnings)) {
                                payload.warnings.forEach((warning) => {
                                    if (warning) {
                                        notices.push(warning);
                                    }
                                });
                            }

                            this.partstechNotice = notices.join(' ');
                        }
                    } catch {
                        this.partstechNotice = 'Could not reach ARK to prepare the PartsTech cart. Opening catalog anyway.';
                    } finally {
                        this.partstechCatalogOpening = false;
                    }
                }

                catalogUrl = this.partsTechCatalogUrlWithConcern(catalogUrl, preferredConcernId);

                if (this.partstechCatalogWarning && ! this.partstechCartLocked && ! this.partstechNotice) {
                    this.partstechNotice = this.partstechCatalogWarning;
                }

                if (! this.partstechCartLocked) {
                    this.partstechNotice = this.partsTechPastePoNotice(this.partstechNotice);
                }

                this.partstechOpenedCatalogUrl = catalogUrl;
                this.partstechLastStampedOrders = stampedOrderCount;
                this.partstechCatalogWindow = window.open(catalogUrl, 'ark-partstech-catalog');
                window.dispatchEvent(new CustomEvent('ark:partstech-launched', {
                    detail: { repairOrderId: @js($repairOrder->id), concernId: preferredConcernId, catalogWindow: this.partstechCatalogWindow },
                }));
                this.startPartsTechPoWatch();
            },
            partsTechPastePoNotice(existing) {
                const po = this.partstechPoNumber || 'R{RO}';
                const paste = this.partstechPoCopied
                    ? po + ' is copied. Paste it into PartsTech PO Number if the box is empty. After the first part, refresh PartsTech once if it still is.'
                    : 'Copy ' + po + ' and paste it into PartsTech PO Number. After the first part, refresh PartsTech once if the box is still empty.';

                return existing ? (existing + ' ' + paste) : paste;
            },
            startPartsTechPoWatch() {
                this.stopPartsTechPoWatch();

                if (! this.partstechPrepareUrl) {
                    return;
                }

                this.partstechPoWatchUntil = Date.now() + (4 * 60 * 1000);
                this.partstechPoWatchTimer = window.setInterval(() => {
                    this.syncPartsTechCheckoutPo();
                }, 1500);
            },
            stopPartsTechPoWatch() {
                if (this.partstechPoWatchTimer) {
                    window.clearInterval(this.partstechPoWatchTimer);
                    this.partstechPoWatchTimer = null;
                }
            },
            async syncPartsTechCheckoutPo() {
                if (Date.now() > this.partstechPoWatchUntil) {
                    this.stopPartsTechPoWatch();
                    return;
                }

                if (this.partstechCatalogWindow && this.partstechCatalogWindow.closed) {
                    this.stopPartsTechPoWatch();
                    return;
                }

                if (! this.partstechPrepareUrl || this.partstechCatalogOpening) {
                    return;
                }

                try {
                    const response = await fetch(this.partstechPrepareUrl, {
                        method: 'POST',
                        credentials: 'same-origin',
                        headers: {
                            Accept: 'application/json',
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content || '',
                        },
                        body: JSON.stringify({
                            stamp_only: true,
                            concern_id: this.partstechPreferredConcernId || null,
                        }),
                    });

                    const payload = await response.json().catch(() => ({}));

                    if (payload?.cart_locked) {
                        this.stopPartsTechPoWatch();
                        return;
                    }

                    const stamped = Number(payload?.stamped_order_count || 0);

                    if (stamped > this.partstechLastStampedOrders) {
                        this.partstechLastStampedOrders = stamped;
                        const po = this.partstechPoNumber || 'R{RO}';
                        this.partstechNotice = po + ' is on the PartsTech order. Refresh the PartsTech tab if PO Number is still empty.';
                    }
                } catch {
                    // Keep watching while the catalog tab is open.
                }
            },
            async switchPartsTechToThisRo() {
                await this.openPartsTechCatalog(true, this.partstechPreferredConcernId || null);
            },
            clearPartstechNotice() {
                this.partstechNotice = '';
                this.partstechCartLocked = false;
                this.partstechBlockingReference = '';
            },
            openLaborGuideFromTrigger(trigger) {
                if (! trigger?.dataset?.laborGuide) {
                    return;
                }

                let payload = {};

                try {
                    payload = JSON.parse(trigger.dataset.laborGuide);
                } catch {
                    return;
                }

                this.openLaborGuide(
                    payload.url || null,
                    payload.vin || null,
                    payload.notice || null,
                    payload.windowName || null,
                );
            },
            openLaborGuide(url, vin, notice, windowName) {
                if (! url) {
                    return;
                }

                const clipboardVin = typeof vin === 'string' ? vin.trim() : '';

                if (clipboardVin !== '') {
                    try {
                        navigator.clipboard.writeText(clipboardVin);
                    } catch {
                        // Clipboard is optional; launch still proceeds.
                    }
                }

                if (notice) {
                    window.dispatchEvent(new CustomEvent('ark:labor-guide-notice', {
                        detail: { message: notice },
                    }));
                }

                if (windowName === '_blank') {
                    const opened = window.open(url, '_blank');

                    if (opened) {
                        opened.opener = null;
                    }

                    return;
                }

                window.open(url, windowName || 'ark-labor-guide', 'noopener,noreferrer');
            },
            rteLabor: window.arkRteLaborGuide(@js([
                'available' => $rteLaborGuide['available'],
                'blockedReason' => $rteLaborGuide['blocked_reason'],
                'vehicleLabel' => $rteLaborGuide['vehicle_label'],
                'vehicleEngineLabel' => $rteLaborGuide['vehicle_engine_label'] ?? null,
                'modelYear' => $rteLaborGuide['model_year'],
                'defaultCarIdCode' => $rteLaborGuide['default_car_id_code'],
                'carCandidates' => $rteLaborGuide['car_candidates'],
                'defaultConcernId' => $laborGuideConcernId ?? ($rteLaborConcerns[0]['id'] ?? null),
                'concerns' => $rteLaborConcerns,
                'searchUrl' => route('operations.repair-orders.rte-labor.search', $repairOrder),
                'applyUrl' => route('operations.repair-orders.rte-labor.apply', $repairOrder),
                'estimateVersionField' => App\Ark\Operations\RepairOrders\RepairOrderConcurrency::FIELD,
                'estimateVersion' => $estimateVersion,
                'defaultHoursBasis' => App\Ark\Operations\LaborGuides\Rte\RteLaborHoursBasis::default()->value,
            ])),
            openRteLaborGuide() {
                this.rteLabor.openPanel();
            },
        })"
        x-init="initWorksheetCollaboration(); initEstimateContextFromHash()"
        @ark:partstech-warning.window="partstechNotice = $event.detail.message || ''; partstechCartLocked = Boolean($event.detail.cartLocked)"
        @ark:partstech-pull-quote-state.window="partstechPullLoading = Boolean($event.detail?.loading); partstechPullStatus = $event.detail?.status || ''"
        @ark:labor-guide-notice.window="laborGuideNotice = $event.detail.message || ''"
        @ark:partstech-open.window="openPartsCatalog('partstech', false, $event.detail?.concernId ?? null)"
        @keydown.escape.window="partsCatalogMenu = false; laborGuideMenu = false"
    >
        @php
            $visitCommands = [
                'repairOrder' => $repairOrder,
                'isTerminal' => $isTerminal,
                'lifecycleOptions' => $lifecycleOptions,
                'closeVariantOptions' => $closeVariantOptions,
                'technicians' => $technicians,
                'soloOwnerShop' => $soloOwnerShop,
                'estimateVersion' => $estimateVersion,
                'financial' => $financial,
                'balanceProjection' => $balanceProjection ?? null,
                'canAuthorRepairOrder' => $canAuthorRepairOrder ?? false,
            ];
            $statusSelectShown = ! $isTerminal
                && (bool) auth()->user()?->canAny([\App\Ark\Runtime\Authorization\ArkCapability::RepairOrdersManage->value, \App\Ark\Runtime\Authorization\ArkCapability::RepairOrdersLifecycle->value]);
        @endphp
        {{-- The top bar carries the RO number and the Visit actions; the Customer, Vehicle and Visit panel begins the page. --}}
        <x-tabler.page
            layout="fluid"
            :title="'RO #'.$repairOrder->repair_order_id"
            :breadcrumbs="[['label' => 'Repair Orders', 'url' => auth()->user()?->can(\App\Ark\Runtime\Authorization\ArkCapability::RepairOrdersView->value) ? route('operations.repair-orders.index') : null]]"
            actions-label="Repair Order Commands"
        >
            @unless ($statusSelectShown)
                <x-slot:meta>
                    <span class="badge bg-secondary-lt" data-ro-status>{{ $repairOrder->statusDisplayLabel() }}</span>
                </x-slot:meta>
            @endunless
            <x-slot:actions>
                <x-tabler.page-action :href="\App\Ark\Operations\Workboard\ShopBoardReturn::url()" icon="arrow-left" label="Shop Board" data-ro-topbar-back />
                @include('operations.repair-orders.partials.repair-order-visit-actions', $visitCommands)
            </x-slot:actions>
            <div x-show="partstechCatalogOpening || partstechPullLoading" x-cloak role="status" aria-live="polite">
                <div class="alert alert-info d-flex align-items-center gap-2">
                    <span class="spinner-border spinner-border-sm" aria-hidden="true"></span>
                    <span x-text="partstechCatalogOpening
                        ? ('Preparing ' + (partsCatalogActionLabel || 'PartsTech') + ' cart…')
                        : (partstechPullStatus || ('Pulling ' + (partsCatalogActionLabel || 'PT Cart') + '…'))"></span>
                </div>
            </div>

        @include('operations.repair-orders.partials.worksheet-busy-overlay')

        {{-- ark-worksheet-continuity.js prepends its client notices here as Tabler alerts. --}}
        <div id="worksheet-status-flash">
            @if (session('error'))
                <div class="alert alert-danger" role="alert">
                    {{ session('error') }}
                </div>
            @endif

            @if (session('status'))
                @php
                    $worksheetStatus = (string) session('status');
                    $worksheetStatusSuccess = strcasecmp($worksheetStatus, 'Saved') === 0
                        || str_contains(strtolower($worksheetStatus), 'sent')
                        || str_contains(strtolower($worksheetStatus), 'emailed');
                @endphp
                <div
                    data-worksheet-server-status
                    role="status"
                    class="alert {{ $worksheetStatusSuccess ? 'alert-success' : 'alert-warning' }}"
                >
                    {{ $worksheetStatus }}
                </div>
            @endif

            @if (session(\App\Ark\Operations\EstimatePricing\SynchronizeRepairOrderBillingMinimums::SESSION_NOTICES))
                @foreach ((array) session(\App\Ark\Operations\EstimatePricing\SynchronizeRepairOrderBillingMinimums::SESSION_NOTICES) as $notice)
                    <div class="alert alert-info" role="status" data-billing-minimum-notice>
                        {{ $notice['label'] ?? 'Billing' }} minimum recalculated:
                        +{{ $notice['from_hours'] ?? '0.00' }} hr → +{{ $notice['to_hours'] ?? '0.00' }} hr
                    </div>
                @endforeach
            @endif

            @if (session('worksheet_focus_concern_id'))
                <span data-worksheet-focus-concern="{{ session('worksheet_focus_concern_id') }}" hidden></span>
            @endif

            @if ($errors->has('lifecycle'))
                <div class="alert alert-danger" role="alert">
                    {{ $errors->first('lifecycle') }}
                </div>
            @endif
        </div>

        <div x-show="partstechNotice" x-cloak role="status">
            <div class="alert alert-warning d-flex align-items-start gap-3">
                <div class="flex-fill min-w-0">
                    <p class="mb-0" x-text="partstechNotice"></p>
                    <p x-show="partstechCartLocked" x-cloak class="small mt-1 mb-0">
                        PartsTech is currently working with <span x-text="partstechBlockingReference || 'another RO'"></span>. Switch to this RO if you are done with that cart, or pull that quote first.
                    </p>
                    <button
                        x-show="partstechCartLocked"
                        x-cloak
                        type="button"
                        class="btn btn-warning btn-sm mt-2"
                        @click="switchPartsTechToThisRo()"
                    >Switch PartsTech to This RO</button>
                </div>
                <button type="button" class="btn btn-ghost-warning btn-sm" @click="clearPartstechNotice()">Dismiss</button>
            </div>
        </div>

        <div x-show="laborGuideNotice" x-cloak role="status">
            <div class="alert alert-info d-flex align-items-start gap-3">
                <p class="flex-fill mb-0" x-text="laborGuideNotice"></p>
                <button type="button" class="btn btn-ghost-info btn-sm" @click="clearLaborGuideNotice()">Dismiss</button>
            </div>
        </div>

        @include('operations.repair-orders.partials.repair-order-worksheet-collaboration-banners')

        @if ($roBuilderView)
            @include('operations.repair-orders.partials.repair-order-builder-send', [
                'repairOrder' => $repairOrder,
                'totals' => $totals,
            ])
            @include('operations.repair-orders.partials.repair-order-builder-authorization', [
                'repairOrder' => $repairOrder,
                'totals' => $totals,
            ])
            @include('operations.repair-orders.partials.repair-order-builder-drawers', [
                'repairOrder' => $repairOrder,
                'totals' => $totals,
                'estimateVersion' => $estimateVersion,
                'isTerminal' => $isTerminal,
                'technicians' => $technicians ?? collect(),
            ])
        @endif

        @include('operations.repair-orders.partials.repair-order-adaptive-header', [
            'repairOrder' => $repairOrder,
            'totals' => $totals,
            'estimateVersion' => $estimateVersion,
            'visitCommands' => $visitCommands,
            'surface' => $roBuilderView ? 'builder' : 'workspace',
        ])

        <div class="ops-estimate-layout gap-2 mt-2">
            <div class="ops-estimate-main min-w-0">
                <x-operations.repair-order-workspace-tabs
                    workspaceMode="review"
                    :builderView="$roBuilderView"
                    :repairOrder="$repairOrder"
                    :totals="$totals"
                    :estimateVersion="$estimateVersion"
                    :isTerminal="$isTerminal"
                    :partsBlockingCount="$partsBlockingCount"
                    :partsReadinessCounts="$partsReadinessCounts"
                    :approvedConcerns="$approvedConcerns"
                    :priorVehicleFutureWorkCount="$priorVehicleFutureWorkCount"
                    :recordedFindingCount="$recordedFindingCount ?? 0"
                    :recommendationOpenCount="$recommendationAwareness['open_count'] ?? 0"
                    :recommendationSafetyCount="$recommendationAwareness['safety_count'] ?? 0"
                >
                {{-- Import / Preview / Customer View relocated: Tools, portal panel, context strip. --}}
                @include('operations.repair-orders.partials.repair-order-estimate-toolbar-actions', [
                    'repairOrder' => $repairOrder,
                    'mode' => 'edit',
                    'isTerminal' => $isTerminal,
                ])

                @if ($roBuilderView)
                    @include('operations.repair-orders.partials.repair-order-builder-job-actions', [
                        'isTerminal' => $isTerminal,
                    ])
                @endif

                @include('operations.repair-orders.partials.repair-order-visit-reason', [
                    'repairOrder' => $repairOrder,
                    'isTerminal' => $isTerminal,
                    'estimateVersion' => $estimateVersion,
                ])

                <div id="estimate-lines" class="scroll-mt-6" :class="worksheetBusyPending ? 'opacity-75 pe-none' : ''">
                    @php
                        $jobSectionDefaults = \App\Ark\Runtime\Preferences\RepairOrderJobSectionPreference::defaults(auth()->user());
                    @endphp
                    @include('operations.repair-orders.partials.repair-order-estimate-workspace-header', [
                        'jobSectionDefaults' => $jobSectionDefaults,
                        'repairOrder' => $repairOrder,
                        'totals' => $totals,
                        'partsBlockingCount' => $partsBlockingCount ?? 0,
                    ])

                    @include('operations.repair-orders.partials.repair-order-estimate-context-strip', [
                        'repairOrder' => $repairOrder,
                        'totals' => $totals,
                        'isTerminal' => $isTerminal,
                        'estimateVersion' => $estimateVersion,
                        'recommendationAwareness' => $recommendationAwareness ?? null,
                        'partsBlockingCount' => $partsBlockingCount ?? 0,
                        'partsReadinessCounts' => $partsReadinessCounts ?? [],
                    ])

                    @if (($engineOilServices ?? collect())->isNotEmpty())
                        @include('operations.repair-orders.partials.repair-order-engine-oil-panel', [
                            'repairOrder' => $repairOrder,
                            'engineOilServices' => $engineOilServices ?? collect(),
                            'estimateVersion' => $estimateVersion,
                            'presentationOnly' => true,
                        ])
                    @endif

                    @if (($testingAuthorizations ?? collect())->isNotEmpty())
                        @include('operations.repair-orders.partials.repair-order-testing-package-panel', [
                            'repairOrder' => $repairOrder,
                            'testingAuthorizations' => $testingAuthorizations ?? collect(),
                            'estimateVersion' => $estimateVersion,
                            'isTerminal' => $isTerminal,
                            'presentationOnly' => true,
                        ])
                    @endif

                    @php
                        $evidenceItemsCount = ($evidenceGallery['items'] ?? collect())->count();
                    @endphp
                    @if ($evidenceItemsCount > 0)
                        <div class="mb-3">
                            <button
                                type="button"
                                class="btn btn-sm"
                                data-workspace-modal-trigger="evidence"
                                @click="window.dispatchEvent(new CustomEvent('ark-workspace-modal-open', { detail: { task: 'evidence', invokeEl: $event.currentTarget } }))"
                            >
                                Photos ({{ $evidenceItemsCount }})
                            </button>
                        </div>
                    @endif

                    @unless ($isTerminal)
                        {{-- Add Work lives on the contextual footer - one primary CTA per viewport. --}}
                    @endunless

                    @include('operations.repair-orders.partials.workspace-modal.host', [
                        'repairOrder' => $repairOrder,
                        'isTerminal' => $isTerminal,
                        'estimateVersion' => $estimateVersion,
                        'editingLineId' => $editingLineId,
                        'engineOilServices' => $engineOilServices ?? collect(),
                        'testingAuthorizations' => $testingAuthorizations ?? collect(),
                        'evidenceGallery' => $evidenceGallery ?? ['items' => collect(), 'concerns' => collect()],
                        'customerDocuments' => $customerDocuments ?? collect(),
                        'attachableDocuments' => $attachableDocuments ?? collect(),
                        'totals' => $totals,
                        'partsMatrices' => $partsMatrices,
                        'laborCategories' => $laborCategories,
                        'defaultLaborRate' => $defaultLaborRate,
                        'defaultNotesPrivate' => $defaultNotesPrivate,
                        'partstechShopSettings' => $partstechShopSettings,
                        'technicians' => $technicians ?? collect(),
                    ])

                    @include('operations.repair-orders.partials.repair-order-workspace-overlays', ['repairOrder' => $repairOrder])

                    <div data-worksheet-procurement>
                        @if (app(\App\Ark\Operations\Parts\LinkedPartsQuotes::class)->available())
                            @include('operations.repair-orders.partials.repair-order-linked-quote', [
                                'repairOrder' => $repairOrder,
                            ])
                        @endif
                        @unless ($canImportPartstechQuote || $isTerminal)
                            @if ($partsTechLauncher->usesPlatform())
                                <p class="small text-secondary mb-2" data-worksheet-procurement-hint>
                                    {{ $partsTechLauncher->blockedReason($repairOrder) }}
                                </p>
                            @elseif ($partsTechLauncher->configured())
                                <p class="small text-secondary mb-2" data-worksheet-procurement-hint>
                                    PartsTech pull quote requires a shop username and password in <a href="{{ route('operations.settings.shop.edit', ['section' => 'partstech']) }}">Settings → PartsTech</a>.
                                </p>
                            @endif
                        @endunless

                        @if (! $isTerminal)
                            @include('operations.repair-orders.partials.repair-order-dealer-quote-capture', [
                                'repairOrder' => $repairOrder,
                                'estimateVersion' => $estimateVersion,
                            ])
                        @endif
                    </div>

                        @php
                            // Priority order (Must Do → Should Do → Could Do → Information Only), then advisor position.
                            $worksheetConcerns = App\Ark\Operations\RepairOrders\RecommendationPresentation::sortedModels($repairOrder->concerns);
                            $concernFinancialMayCustomize = \App\Ark\Runtime\Authorization\PricingAuthority::allows(auth()->user())
                                || (auth()->user()?->can('settings.manage') ?? false);
                            $concernBillingOptions = \App\Ark\Operations\EstimatePricing\CanonicalBillingClassCatalog::selectableForConcerns($partstechShopSettings);
                            $concernBillingPresentations = \App\Ark\Operations\EstimatePricing\ConcernBillingOptionPresentations::forRepairOrder(
                                $repairOrder,
                                $partstechShopSettings,
                                $concernBillingOptions,
                            );
                        @endphp
                        @php
                            $phoneApprovedTotals = app(\App\Ark\Operations\Financial\EstimateTotalsCalculator::class)->approvedTotalsForRead($repairOrder);
                            $phoneCanProduce = auth()->user()?->can(\App\Ark\Runtime\Authorization\ArkCapability::RepairOrdersManage->value)
                                || auth()->user()?->can(\App\Ark\Runtime\Authorization\ArkCapability::ProductionAccess->value);
                            $phoneCanSeeFinancials = (bool) auth()->user()?->can(\App\Ark\Runtime\Authorization\ArkCapability::FinancialView->value);
                            $phoneCanViewEstimates = (bool) auth()->user()?->can(\App\Ark\Runtime\Authorization\ArkCapability::EstimatesView->value);
                            $phoneCanCloseout = (bool) auth()->user()?->can(\App\Ark\Runtime\Authorization\ArkCapability::RepairOrdersCloseout->value);
                            $phoneInspection = \App\Ark\Operations\Inspections\InspectionCoverageProjection::for($repairOrder, auth()->user());
                        @endphp
                        <div class="ark-ro-phone-jobs mb-3" data-ro-phone-jobs>
                            @forelse ($worksheetConcerns as $phoneConcern)
                                @php
                                    $phoneConcernApproved = $phoneConcern->disposition === \App\Ark\Operations\RepairOrders\RepairOrderConcernDisposition::Approved;
                                    $phoneConcernStatus = $phoneConcern->productionStatus();
                                    $phoneConcernLine = $phoneConcern->lines->first()?->description;
                                    $phoneLaborLines = $phoneConcern->lines->filter(fn ($line) => $line->type === \App\Ark\Operations\RepairOrders\RepairOrderLineType::Labor);
                                    $phonePartLines = $phoneConcern->lines->filter(fn ($line) => $line->type === \App\Ark\Operations\RepairOrders\RepairOrderLineType::Part);
                                    $phoneLaborHours = $phoneLaborLines->sum(fn ($line) => (float) $line->quantity);
                                    $phoneLaborCents = (int) $phoneLaborLines->sum(fn ($line) => (int) $line->total_cents);
                                    $phonePartsCents = (int) $phonePartLines->sum(fn ($line) => (int) $line->total_cents);
                                    $phoneLaborHoursLabel = rtrim(rtrim(number_format($phoneLaborHours, 2), '0'), '.').' '.($phoneLaborHours == 1.0 ? 'hr' : 'hrs');
                                    $phonePartsLabel = $phonePartLines->pluck('description')->filter()->implode(', ');
                                @endphp
                                <article class="card mb-3" data-view-job="{{ $phoneConcern->id }}">
                                    <div class="card-body">
                                        <div class="d-flex justify-content-between gap-3">
                                            <h2 class="card-title mb-1">{{ $phoneConcern->summary }}</h2>
                                            <span class="badge {{ $phoneConcernApproved ? 'bg-green-lt' : 'bg-secondary-lt' }}">{{ $phoneConcern->disposition?->label() ?? 'Draft' }}</span>
                                        </div>
                                        <p class="text-secondary mb-1" data-ro-phone-job-meta>
                                            @if (filled($phoneConcernLine))
                                                {{ $phoneConcernLine }} ·
                                            @endif
                                            {{ $repairOrder->assignedTechnician?->name ?: 'Unassigned' }} · {{ $phoneConcernStatus->label() }}
                                        </p>
                                        <div class="d-flex justify-content-between gap-3" data-ro-phone-labor>
                                            <span>Labor · {{ $phoneLaborLines->isEmpty() ? 'No labor recorded' : $phoneLaborHoursLabel }}</span>
                                            @if ($phoneCanSeeFinancials)
                                                <strong>{{ $totals->format($phoneLaborCents) }}</strong>
                                            @endif
                                        </div>
                                        <div class="d-flex justify-content-between gap-3" data-ro-phone-parts>
                                            <span>Parts · {{ $phonePartLines->isEmpty() ? 'No parts recorded' : ($phonePartsLabel !== '' ? $phonePartsLabel : 'Parts recorded') }}</span>
                                            @if ($phoneCanSeeFinancials)
                                                <strong>{{ $totals->format($phonePartsCents) }}</strong>
                                            @endif
                                        </div>
                                        @if ($phoneCanSeeFinancials)
                                        <div class="d-flex justify-content-between gap-3">
                                            <span>Job subtotal</span>
                                            <strong>{{ $totals->format($totals->concernSubtotalCents($phoneConcern->id)) }}</strong>
                                        </div>
                                        @endif
                                        <div class="btn-list mt-3">
                                            <a href="{{ route('operations.repair-orders.jobs.show', [$repairOrder, $phoneConcern]) }}" class="btn">View job</a>
                                            @if ($phoneConcernStatus === \App\Ark\Operations\RepairOrders\ScopeProductionStatus::Completed)
                                                <a href="{{ route('operations.repair-orders.verification', $repairOrder) }}" class="btn">View verification</a>
                                            @endif
                                            @if ($phoneConcernApproved)
                                                <a href="{{ route('operations.repair-orders.jobs.approved', [$repairOrder, $phoneConcern]) }}" class="btn">Work approved</a>
                                            @endif
                                            @if (! $repairOrder->isTerminal() && $phoneConcernApproved && $phoneConcernStatus === \App\Ark\Operations\RepairOrders\ScopeProductionStatus::Pending && $phoneCanProduce)
                                                <form method="post" action="{{ route('operations.repair-orders.concerns.production-status', [$repairOrder, $phoneConcern]) }}">
                                                    @csrf
                                                    @method('PATCH')
                                                    <input type="hidden" name="opened_estimate_version" value="{{ $estimateVersion }}">
                                                    <button type="submit" name="production_status" value="in_progress" class="btn btn-primary">Start job</button>
                                                </form>
                                            @endif
                                            @if (! $repairOrder->isTerminal() && $phoneConcernApproved && $phoneConcernStatus === \App\Ark\Operations\RepairOrders\ScopeProductionStatus::InProgress && $phoneCanProduce)
                                                <a href="{{ route('operations.repair-orders.jobs.show', [$repairOrder, $phoneConcern, 'complete' => 1]) }}" class="btn btn-primary">Complete job</a>
                                            @endif
                                        </div>
                                    </div>
                                </article>
                            @empty
                                <div class="card mb-3">
                                    <div class="card-body text-secondary">No jobs on this repair order.</div>
                                </div>
                            @endforelse

                            <section class="card mb-3" data-ro-phone-inspection>
                                <div class="card-header">
                                    <h2 class="card-title">Inspection</h2>
                                    <div class="card-actions">
                                        <a href="{{ route('operations.repair-orders.inspection.show', $repairOrder) }}">View all</a>
                                    </div>
                                </div>
                                <div class="card-body">
                                    <div class="d-flex flex-wrap gap-3 mb-2" data-ro-phone-inspection-counts>
                                        <span>{{ $phoneInspection['checked'] }} checked</span>
                                        <span>{{ $phoneInspection['remaining'] }} remaining</span>
                                        <span>{{ $phoneInspection['attention_count'] }} attention</span>
                                    </div>
                                    <div class="small text-secondary" data-ro-phone-inspection-status>
                                        {{ ($recordedFindingCount ?? 0) === 1 ? '1 recorded finding' : (($recordedFindingCount ?? 0).' recorded findings') }}
                                        @if (! $phoneInspection['started'])
                                            · Inspection not started
                                        @endif
                                    </div>
                                </div>
                            </section>

                            @if ($phoneCanSeeFinancials)
                            <section class="card mb-3" data-ro-phone-approved-subtotal>
                                <div class="card-body d-flex justify-content-between align-items-center gap-3">
                                    <div>
                                        <div class="fw-semibold">Approved subtotal</div>
                                        <div class="small text-secondary">Before taxes and fees</div>
                                    </div>
                                    <div class="text-end">
                                        <div class="fw-semibold">{{ $phoneApprovedTotals->format($phoneApprovedTotals->subtotalBeforeTaxCents()) }}</div>
                                        <a href="#estimate-total-panel" class="ark-ro-summary-link" data-ro-summary-toggle aria-controls="estimate-builder-rail" aria-expanded="false">View totals</a>
                                    </div>
                                </div>
                            </section>
                            @endif

                            <div class="btn-list">
                                <a href="{{ route('operations.repair-orders.visit.diagnosis', $repairOrder) }}" class="btn btn-sm">Diagnosis</a>
                                <a href="{{ route('operations.repair-orders.visit.supplement', $repairOrder) }}" class="btn btn-sm">Review estimate</a>
                                <a href="{{ route('operations.repair-orders.visit.approved', $repairOrder) }}" class="btn btn-sm">Work approved</a>
                                <a href="{{ route('operations.repair-orders.verification', $repairOrder) }}" class="btn btn-sm">Repair verification</a>
                                @if ($phoneCanCloseout)
                                    <a href="{{ route('operations.repair-orders.visit.payment', $repairOrder) }}" class="btn btn-sm">Collect payment</a>
                                @endif
                                <a href="{{ route('operations.repair-orders.visit.complete', $repairOrder) }}" class="btn btn-sm">Visit complete</a>
                                @if ($phoneCanViewEstimates)
                                    <a href="{{ route('operations.repair-orders.customer-preview', $repairOrder) }}" class="btn btn-sm">Customer preview</a>
                                @endif
                            </div>
                        </div>
                        {{-- Worksheet continuity places new concern sections by this parent's id, so they stay its direct children. --}}
                        <div id="worksheet-concerns" class="d-flex flex-column gap-3">
                        @forelse ($worksheetConcerns as $concern)
                            @php
                                $concernPartsMatrixKey = $concern->defaultPartsMatrix($partstechShopSettings, $repairOrder->customer)['key'];
                                $concernLaborDefaults = $partstechShopSettings->laborDefaultsForConcern(
                                    $concern->billing_posture,
                                    $repairOrder->customer,
                                );
                                $concernDefaultLaborRate = $concernLaborDefaults['rate'];
                                $concernDefaultLaborCategoryKey = $concernLaborDefaults['category_key'];
                            @endphp
                            @php
                                $jobWorksheetLines = $concern->lines->filter(
                                    fn ($line) => $line->shouldDisplayOnEstimateWorksheet()
                                );
                                $jobLaborHours = $jobWorksheetLines
                                    ->filter(fn ($line) => $line->type === \App\Ark\Operations\RepairOrders\RepairOrderLineType::Labor)
                                    ->sum(fn ($line) => (float) $line->quantity);
                                $jobPartCount = $jobWorksheetLines
                                    ->filter(fn ($line) => $line->type === \App\Ark\Operations\RepairOrders\RepairOrderLineType::Part)
                                    ->count();
                                $jobExceptions = $concern->relationLoaded('authorizationExceptions')
                                    ? $concern->authorizationExceptions
                                    : collect();
                                $jobDetailsOpen = in_array('details', $jobSectionDefaults, true);
                                $jobLinesOpen = in_array('lines', $jobSectionDefaults, true);
                                $jobActivityOpen = in_array('activity', $jobSectionDefaults, true)
                                    || $jobExceptions->isNotEmpty()
                                    || (string) old('authorization_exception_concern_id') === (string) $concern->id;
                                $jobDetailsSummary = filled($concern->verified_findings)
                                    ? \Illuminate\Support\Str::limit((string) $concern->verified_findings, 80)
                                    : (filled($concern->customer_states) ? \Illuminate\Support\Str::limit((string) $concern->customer_states, 80) : 'Narrative');
                                $jobLinesSummary = trim(($jobLaborHours > 0 ? rtrim(rtrim(number_format($jobLaborHours, 2, '.', ''), '0'), '.').' hr' : '').($jobLaborHours > 0 && $jobPartCount > 0 ? ' · ' : '').($jobPartCount > 0 ? $jobPartCount.' '.($jobPartCount === 1 ? 'part' : 'parts') : ''));
                                if ($jobLinesSummary === '') {
                                    $jobLinesSummary = $jobWorksheetLines->count().' '.($jobWorksheetLines->count() === 1 ? 'line' : 'lines');
                                }
                                $jobActivitySummary = $jobExceptions->isNotEmpty()
                                    ? $jobExceptions->count().' authorization '.($jobExceptions->count() === 1 ? 'exception' : 'exceptions')
                                    : $concern->disposition->label();
                                $jobCostUnknown = \App\Ark\Operations\RepairOrders\RepairOrderLineItemPresentation::canSeeLineFinancials(auth()->user())
                                    && $jobWorksheetLines->contains(
                                        fn ($line) => \App\Ark\Operations\RepairOrders\RepairOrderLineItemPresentation::lineCostIsUnknown($line),
                                    );
                                $jobWarning = collect([
                                    $jobExceptions->isNotEmpty() ? 'Authorization exception recorded on this job.' : null,
                                    $jobCostUnknown ? 'Job margin unavailable' : null,
                                ])->filter()->implode(' ');
                                $jobWarning = $jobWarning !== '' ? $jobWarning : null;
                            @endphp
                            <x-ark.ro.job
                                id="concern-{{ $concern->id }}"
                                class="scroll-mt-24"
                                :concern-id="$concern->id"
                                :details-summary="$jobDetailsSummary"
                                :lines-summary="$jobLinesSummary"
                                :activity-summary="$jobActivitySummary"
                                :details-open="$jobDetailsOpen"
                                :lines-open="$jobLinesOpen"
                                :activity-open="$jobActivityOpen"
                                :warning="$jobWarning"
                                :warning-quiet="$jobExceptions->isEmpty()"
                                data-concern-priority="{{ $concern->presentation()->key() }}"
                                data-concern-disposition="{{ $concern->disposition->value }}"
                                data-concern-ordinal="{{ $loop->iteration }}"
                            >
                                <x-slot:header>
                                    <x-operations.scope-header
                                        ui="tabler"
                                        class="ops-concern-header-accent"
                                        :continuity-region="'concern-money-'.$concern->id"
                                        :title="$concern->summary"
                                        :total="$totals->format($totals->concernSubtotalCents($concern->id))"
                                        :eyebrow="'Concern '.$loop->iteration.(($isTerminal || ! $concern->shouldSurfaceRecommendationStatus()) ? ' · '.$concern->presentation()->staffLabel() : '')"
                                        eyebrow-class="text-secondary"
                                    >
                                        <x-slot:subline>
                                            @include('operations.repair-orders.partials.repair-order-concern-meaning-subline', [
                                                'concern' => $concern,
                                            ])
                                        </x-slot:subline>
                                        <x-slot:status>
                                            @include('operations.repair-orders.partials.repair-order-concern-disposition-decision', [
                                                'concern' => $concern,
                                                'ui' => 'tabler',
                                                'showDecision' => $isTerminal,
                                            ])
                                        </x-slot:status>
                                        <x-slot:toolbar>
                                                <a
                                                    href="{{ route('operations.repair-orders.jobs.show', [$repairOrder, $concern]) }}"
                                                    class="btn btn-sm"
                                                    data-view-job="{{ $concern->id }}"
                                                >View job</a>
                                        @unless ($isTerminal)
                                                @include('operations.repair-orders.partials.repair-order-concern-scope-settings', [
                                                    'repairOrder' => $repairOrder,
                                                    'concern' => $concern,
                                                    'isTerminal' => $isTerminal,
                                                    'estimateVersion' => $estimateVersion,
                                                    'concernDefaultLaborRate' => $concernDefaultLaborRate,
                                                    'canMoveScopeToNewRo' => ! ($financial['hasIssuedInvoice'] ?? false),
                                                    'partsCatalogs' => $partsCatalogs,
                                                    'partsCatalogDefault' => $partsCatalogDefault,
                                                    'concernFinancialMayCustomize' => $concernFinancialMayCustomize,
                                                    'concernBillingOptions' => $concernBillingOptions,
                                                    'concernBillingPresentations' => $concernBillingPresentations,
                                                    'canAuthorRepairOrder' => $canAuthorRepairOrder,
                                                ])
                                        @endunless
                                        </x-slot:toolbar>
                                    </x-operations.scope-header>
                                </x-slot:header>

                                <x-slot:details>
                                    @include('operations.repair-orders.partials.repair-order-concern-narrative-card', [
                                        'repairOrder' => $repairOrder,
                                        'concern' => $concern,
                                        'isTerminal' => $isTerminal,
                                        'estimateVersion' => $estimateVersion,
                                    ])
                                </x-slot:details>

                                <x-slot:lines>
                                    @include('operations.repair-orders.partials.repair-order-concern-work-section', [
                                        'repairOrder' => $repairOrder,
                                        'concern' => $concern,
                                        'isTerminal' => $isTerminal,
                                        'editingLineId' => $editingLineId,
                                        'totals' => $totals,
                                        'taxLabel' => $taxLabel,
                                        'estimateVersion' => $estimateVersion,
                                        'concernDefaultLaborRate' => $concernDefaultLaborRate,
                                        'concernDefaultLaborCategoryKey' => $concernDefaultLaborCategoryKey,
                                        'concernPartsMatrixKey' => $concernPartsMatrixKey,
                                        'partsMatrices' => $partsMatrices,
                                        'laborCategories' => $laborCategories,
                                        'defaultLaborRate' => $defaultLaborRate,
                                        'defaultNotesPrivate' => $defaultNotesPrivate,
                                        'technicians' => $technicians ?? collect(),
                                    ])
                                </x-slot:lines>

                                <x-slot:activity>
                                    @include('operations.repair-orders.partials.repair-order-concern-authorization-exception', [
                                        'repairOrder' => $repairOrder,
                                        'concern' => $concern,
                                        'isTerminal' => $isTerminal,
                                        'estimateVersion' => $estimateVersion,
                                        'totals' => $totals,
                                    ])
                                    @include('operations.repair-orders.partials.repair-order-concern-disposition-decision', [
                                        'concern' => $concern,
                                        'ui' => 'tabler',
                                        'showDecision' => true,
                                    ])
                                </x-slot:activity>

                                <x-slot:actions>
                                    @include('operations.repair-orders.partials.repair-order-concern-job-actions', [
                                        'concern' => $concern,
                                        'isTerminal' => $isTerminal,
                                    ])
                                </x-slot:actions>
                            </x-ark.ro.job>
                        @empty
                            @if ($isTerminal)
                                <div class="card card-body text-secondary">No scopes on this estimate.</div>
                            @endif
                        @endforelse
                        </div>
                        @php
                            $workspaceNoteLines = $repairOrder->lines->filter(
                                fn ($line) => $line->type === \App\Ark\Operations\RepairOrders\RepairOrderLineType::Note
                            );
                        @endphp
                        <section class="card mt-3" data-ro-technician-notes>
                            <div class="card-header">
                                <h2 class="card-title">Technician notes</h2>
                                <div class="card-actions">{{ $workspaceNoteLines->count() }}</div>
                            </div>
                            <div class="list-group list-group-flush">
                                @forelse ($workspaceNoteLines as $noteLine)
                                    <div class="list-group-item" data-ro-technician-note="{{ $noteLine->id }}">
                                        <div>{{ $noteLine->description }}</div>
                                        <div class="small text-secondary">{{ $noteLine->is_private ? 'Private note' : 'Customer-visible note' }}</div>
                                    </div>
                                @empty
                                    <div class="list-group-item text-secondary">No technician notes on this repair order.</div>
                                @endforelse
                            </div>
                        </section>
                </div>
                </x-operations.repair-order-workspace-tabs>
            </div>

            <aside id="estimate-builder-rail" class="ops-review-rail ops-review-rail--pinned gap-3">
                @unless ($roBuilderView)
                    <div class="ark-ro-summary-bar" data-ro-summary-bar>
                        <strong>Totals and closeout</strong>
                        <button type="button" class="btn-close" aria-label="Close totals" data-ro-summary-close></button>
                    </div>
                @endunless
                @php
                    $taxJurisdictionInteractive = App\Ark\Operations\Settings\ShopSettings::current()->tax_enabled
                        && collect(App\Ark\Operations\EstimatePricing\ShopTaxCatalog::profilesFromShopSettings(App\Ark\Operations\Settings\ShopSettings::current()))
                            ->contains(fn (array $profile): bool => (bool) ($profile['is_active'] ?? true))
                        && ! $isTerminal
                        && blank($repairOrder->closed_at)
                        && ($canAuthorRepairOrder ?? false);
                @endphp
                @if ($roBuilderView)
                    @include('operations.repair-orders.partials.repair-order-builder-summary', [
                        'repairOrder' => $repairOrder,
                        'totals' => $totals,
                    ])
                @endif

                <x-operations.estimate-totals-panel
                    id="estimate-total-panel"
                    :totals="$totals"
                    :tax-label="$taxLabel"
                    :financial="$financial['showFinancialRail'] ? $financial : null"
                    :repair-order="$repairOrder"
                    :approval-forecast="$approvalForecast ?? null"
                    :lines-needing-authorization="$linesNeedingAuthorization ?? collect()"
                    :tax-jurisdiction-interactive="$taxJurisdictionInteractive"
                >
                    @unless ($financial['showFinancialRail'])
                        <p class="small text-secondary mb-0">
                            {{ session('status') ? session('status').' Totals refreshed.' : ($repairOrder->lines->isNotEmpty() ? 'Review concerns and line totals before approval.' : 'Add at least one estimate line before approval review.') }}
                        </p>
                    @endunless

                    @if ($financial['showFinancialRail'])
                        <x-slot:closeout>
                            @include('operations.repair-orders.partials.financial-payment-strip', [
                                'repairOrder' => $repairOrder,
                                'financial' => $financial,
                                'estimateVersion' => $estimateVersion,
                            ])
                            @include('operations.repair-orders.partials.financial-rail')
                        </x-slot:closeout>
                    @endif
                </x-operations.estimate-totals-panel>

                @include('operations.repair-orders.partials.repair-order-workspace-authorization-history', [
                    'repairOrder' => $repairOrder,
                    'totals' => $totals,
                ])

                @include('operations.repair-orders.partials.repair-order-workspace-assigned-technician', [
                    'repairOrder' => $repairOrder,
                    'technicians' => $technicians ?? collect(),
                    'estimateVersion' => $estimateVersion,
                ])

                @include('operations.repair-orders.partials.tax-jurisdiction-modal', [
                    'repairOrder' => $repairOrder,
                    'estimateVersion' => $estimateVersion,
                ])

                @if (($operationalJourney ?? null) !== null)
                    <div class="card mb-3">
                        <div class="card-body">
                            @include('operations.repair-orders.partials.operational-journey-card', [
                                'operationalJourney' => $operationalJourney,
                                'journeyComparison' => $journeyComparison ?? null,
                            ])
                        </div>
                    </div>
                @endif

                @if (($openFollowUps ?? []) !== [] || ($openTasks ?? []) !== [])
                    <div class="card">
                        @include('operations.work.partials.advisor-work-context-panel', [
                            'followUps' => $openFollowUps ?? [],
                            'tasks' => $openTasks ?? [],
                        ])
                    </div>
                @endif
            </aside>
            @unless ($roBuilderView)
                <div class="ark-ro-summary-backdrop" data-ro-summary-close aria-hidden="true"></div>
            @endunless
        </div>

        @include('operations.repair-orders.partials.repair-order-partstech-cart-manager', [
            'repairOrder' => $repairOrder,
            'estimateVersion' => $estimateVersion,
            'canImportQuote' => (bool) ($estimatingTools['cart'] ?? false),
        ])

        @include('operations.repair-orders.partials.repair-order-rte-labor-panel', [
            'rteLaborGuide' => $rteLaborGuide,
            'rteLaborConcerns' => $rteLaborConcerns,
        ])

        @include('operations.documents.partials.inline-pdf-viewer')

        @include('operations.repair-orders.partials.repair-order-orientation-header', [
            'repairOrder' => $repairOrder,
            'currentSituation' => $currentSituation ?? null,
            'workspaceStrip' => $workspaceStrip,
            'repairOrderFooter' => $repairOrderFooter ?? null,
            'nextAction' => $nextAction ?? null,
            'approvalPosture' => $approvalPosture ?? null,
            'approvedConcerns' => $approvedConcerns ?? null,
            'deferredConcerns' => $deferredConcerns ?? null,
            'recommendedConcerns' => $recommendedConcerns ?? null,
            'lastApprovalEvent' => $lastApprovalEvent ?? null,
            // The sidebar also holds assignment and follow-ups, so tablets always get a way in.
            'footerSummaryToggle' => $roBuilderView ? false : (($phoneCanSeeFinancials || $phoneCanViewEstimates || $phoneCanCloseout) ? 'always' : 'tablet'),
        ])


        </x-tabler.page>
    </section>
</x-operations.app>
