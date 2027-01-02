@php
    use App\Ark\Operations\Settings\ShopSettings;

    $shopName = ShopSettings::current()->shop_name ?: 'Shop';
    $customerName = trim(($repairOrder->customer?->first_name ?? '').' '.($repairOrder->customer?->last_name ?? '')) ?: 'Customer';
    $customerPhone = $repairOrder->customer?->phone;
    $customerEmail = trim((string) ($repairOrder->customer?->email ?? ''));
    $vehicleTitle = $repairOrder->vehicle?->display_name ?? 'Vehicle';
    $canShare = $repairOrder->lines->isNotEmpty();
    $previewUrl = route('operations.repair-orders.portal-preview', $repairOrder);
    $builderUrl = route('operations.repair-orders.show', ['repairOrder' => $repairOrder, 'view' => 'builder']);
    $defaultMessage = 'Hi '.$customerName.', please review your estimate and select the work you would like us to complete.';
    $openSend = request()->query('panel') === 'send';
    $inspectionPhotoCount = \App\Ark\Operations\Inspections\InspectionItem::query()
        ->whereHas('inspection', fn ($query) => $query->where('repair_order_id', $repairOrder->id))
        ->whereHas('photos')
        ->count();
@endphp
@can(App\Ark\Runtime\Authorization\ArkCapability::RepairOrdersManage->value)
    <div
        class="ark-ro-builder-drawer"
        data-ro-builder-send-panel
        x-data="{
            open: @js($openSend) || window.location.hash === '#send',
            via: @js(filled($customerPhone) ? 'text' : 'email'),
            message: @js($defaultMessage),
            close() {
                this.open = false;
                if (window.location.hash === '#send') {
                    history.replaceState(null, '', @js($builderUrl));
                }
            },
            openExistingSend() {
                this.$root.querySelector('[data-portal-send-menu] button')?.click();
            },
        }"
        x-on:ark-ro-builder-open-send.window="open = true"
        x-show="open"
        x-cloak
    >
        <div class="ark-ro-builder-drawer__backdrop" x-on:click="close()"></div>
        <aside class="ark-ro-builder-drawer__panel" role="dialog" aria-labelledby="ro-builder-send-title">
            <div class="ark-ro-builder-drawer__header">
                <div>
                    <a href="{{ $previewUrl }}" class="small" data-ro-builder-send-preview>Preview</a>
                    <div class="small text-secondary">{{ $shopName }}</div>
                    <h2 class="h2 mb-0" id="ro-builder-send-title">Send estimate <span class="badge bg-secondary-lt">Draft</span></h2>
                    <div class="text-secondary">RO #{{ $repairOrder->repair_order_id }} · {{ $vehicleTitle }}</div>
                </div>
                <button type="button" class="btn btn-sm" x-on:click="close()" aria-label="Close send estimate">Close</button>
            </div>

            <div class="card mb-3" data-send-estimate-to>
                <div class="card-header">
                    <h3 class="card-title">To</h3>
                </div>
                <div class="card-body">
                    <div class="fw-semibold">{{ $customerName }}</div>
                    <div class="d-flex flex-wrap align-items-center gap-2 mt-2">
                        <div class="small text-secondary">Send via</div>
                        <div class="btn-group" role="group" aria-label="Send channel">
                            <button type="button" class="btn" :class="via === 'text' ? 'btn-primary' : ''" x-on:click="via = 'text'" @disabled(! filled($customerPhone))>Text</button>
                            <button type="button" class="btn" :class="via === 'email' ? 'btn-primary' : ''" x-on:click="via = 'email'" @disabled(! filled($customerEmail))>Email</button>
                        </div>
                        <div class="small text-secondary" x-show="via === 'text'">{{ filled($customerPhone) ? $customerPhone : 'No phone recorded' }}</div>
                        <div class="small text-secondary" x-show="via === 'email'" x-cloak>{{ filled($customerEmail) ? $customerEmail : 'No email recorded' }}</div>
                    </div>
                </div>
            </div>

            <div class="card mb-3" data-send-estimate-totals>
                <div class="card-body">
                    <div class="d-flex justify-content-between gap-3 mb-2">
                        <div>
                            <div class="fw-semibold">{{ $shopName }}</div>
                            <div class="small text-secondary">{{ $customerName }} · {{ $vehicleTitle }}</div>
                        </div>
                        <div class="fw-semibold">Estimate #{{ $repairOrder->repair_order_id }}</div>
                    </div>
                    @foreach ($repairOrder->concerns->sortBy('position') as $sendConcern)
                        <div class="d-flex justify-content-between gap-3 py-1">
                            <span>{{ $sendConcern->summary }}</span>
                            <span class="ark-money">{{ $totals->format($totals->concernSubtotalCents($sendConcern->id)) }}</span>
                        </div>
                    @endforeach
                    <div class="d-flex justify-content-between gap-3 border-top pt-2 mt-2">
                        <span>Subtotal</span>
                        <span class="ark-money">{{ $totals->format($totals->subtotalBeforeTaxCents()) }}</span>
                    </div>
                    <div class="d-flex justify-content-between gap-3 py-1">
                        <span>Tax</span>
                        <span class="ark-money">{{ $totals->format($totals->taxCents()) }}</span>
                    </div>
                    <div class="d-flex justify-content-between gap-3 fw-bold bg-success-lt rounded px-2 py-2 mt-1">
                        <span>Total</span>
                        <span class="ark-money">{{ $totals->format($totals->totalCents()) }}</span>
                    </div>
                    <a href="{{ $previewUrl }}" class="btn btn-sm mt-3" target="_blank" rel="noopener noreferrer">Full preview</a>
                </div>
            </div>

            <div class="mb-3" data-send-estimate-options>
                <label class="form-label" for="ro-builder-send-approval">Approval</label>
                <select id="ro-builder-send-approval" class="form-select" disabled>
                    <option>Approve individual jobs</option>
                </select>
            </div>
            <div class="mb-3" data-send-estimate-deposit>
                <label class="form-label" for="ro-builder-send-deposit">Deposit</label>
                <select id="ro-builder-send-deposit" class="form-select" disabled>
                    <option>No deposit requested</option>
                </select>
            </div>
            <div class="card mb-3" data-send-estimate-message>
                <div class="card-header">
                    <h3 class="card-title">Message</h3>
                </div>
                <div class="card-body">
                    <label class="visually-hidden" for="ro-builder-send-message">Message</label>
                    <textarea id="ro-builder-send-message" class="form-control" rows="3" x-model="message"></textarea>
                    <a href="{{ $previewUrl }}" class="d-flex justify-content-between align-items-center mt-3">
                        <span>
                            <span class="fw-medium d-block">Secure estimate link</span>
                            <span class="small text-secondary">{{ $totals->format($totals->totalCents()) }}</span>
                        </span>
                        <span aria-hidden="true">›</span>
                    </a>
                    <div class="small text-secondary mt-2">Secure review link included.</div>
                </div>
            </div>

            <div class="card mb-3" data-send-estimate-included>
                <div class="card-header">
                    <h3 class="card-title">Included</h3>
                </div>
                <div class="list-group list-group-flush">
                    @forelse ($repairOrder->concerns->sortBy('position') as $includedConcern)
                        <div class="list-group-item">{{ $includedConcern->summary }}</div>
                    @empty
                        <div class="list-group-item text-secondary">No estimate jobs yet.</div>
                    @endforelse
                    <div class="list-group-item">
                        {{ $inspectionPhotoCount > 0 ? $inspectionPhotoCount.' inspection '.($inspectionPhotoCount === 1 ? 'photo' : 'photos') : 'No inspection photo recorded' }}
                    </div>
                </div>
            </div>

            <p class="small text-secondary mb-2" data-send-estimate-private>Internal notes stay private.</p>

            @unless ($canShare)
                <div class="alert alert-warning">Add estimate lines before sharing a portal link.</div>
            @endunless

            <div class="mt-3" data-ro-builder-send-existing>
                @include('operations.repair-orders.partials.estimate-portal-link', [
                    'repairOrder' => $repairOrder,
                    'isTerminal' => $repairOrder->isTerminal(),
                ])
            </div>

            <div class="ark-ro-builder-drawer__footer">
                <button type="button" class="btn" x-on:click="close()">Cancel</button>
                <button
                    type="button"
                    class="btn btn-primary"
                    data-ro-builder-send-confirm
                    x-on:click="openExistingSend()"
                    @disabled(! $canShare)
                >
                    Send estimate
                </button>
            </div>
        </aside>
    </div>
@endcan
