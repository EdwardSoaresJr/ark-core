@php
    use App\Ark\Operations\Messaging\RepairOrderConversationSendProjection;
    use App\Ark\Operations\Settings\ShopSettings;

    $sendProjection = app(RepairOrderConversationSendProjection::class)->forRepairOrder($repairOrder, auth()->user());
    $estimateSend = $sendProjection['estimate'];
    $shopName = ShopSettings::current()->shop_name ?: 'Shop';
    $customerName = trim(($repairOrder->customer?->first_name ?? '').' '.($repairOrder->customer?->last_name ?? '')) ?: 'Customer';
    $customerPhone = $repairOrder->customer?->phone;
    $customerEmail = trim((string) ($repairOrder->customer?->email ?? ''));
    $vehicleTitle = $repairOrder->vehicle?->display_name ?? 'Vehicle';
    $canShare = $repairOrder->lines->isNotEmpty();
    $previewUrl = route('operations.repair-orders.portal-preview', $repairOrder);
    $sendUrl = route('operations.repair-orders.conversation-actions.send-estimate', $repairOrder);
    $builderUrl = route('operations.repair-orders.show', ['repairOrder' => $repairOrder, 'view' => 'builder']);
    $defaultMessage = 'Hi '.$customerName.', please review your estimate and select the work you would like us to complete.';
    $openSend = request()->query('panel') === 'send';
@endphp
@can(App\Ark\Runtime\Authorization\ArkCapability::RepairOrdersManage->value)
    <div
        class="ark-ro-builder-drawer"
        data-ro-builder-send-panel
        x-data="{
            open: @js($openSend) || window.location.hash === '#send',
            channel: @js($estimateSend['can_sms'] ? 'sms' : 'email'),
            message: @js($defaultMessage),
            sending: false,
            error: '',
            success: '',
            close() {
                this.open = false;
                if (window.location.hash === '#send') {
                    history.replaceState(null, '', @js($builderUrl));
                }
            },
            async send() {
                this.sending = true;
                this.error = '';
                this.success = '';
                try {
                    const response = await fetch(@js($sendUrl), {
                        method: 'POST',
                        headers: {
                            Accept: 'application/json',
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content ?? '',
                            'X-Requested-With': 'XMLHttpRequest',
                        },
                        credentials: 'same-origin',
                        body: JSON.stringify({
                            delivery: this.channel,
                            message: this.message,
                        }),
                    });
                    const payload = await response.json().catch(() => ({}));
                    if (! response.ok) {
                        throw new Error(payload.message || 'Estimate could not be sent.');
                    }
                    this.success = payload.message || 'Estimate sent.';
                } catch (exception) {
                    this.error = exception?.message || 'Estimate could not be sent.';
                } finally {
                    this.sending = false;
                }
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
                    <div class="small text-secondary">RO #{{ $repairOrder->repair_order_id }} · {{ $customerName }}</div>
                    <h2 class="h2 mb-0" id="ro-builder-send-title">Send estimate</h2>
                    <div class="text-secondary">{{ $vehicleTitle }}</div>
                </div>
                <button type="button" class="btn btn-sm" x-on:click="close()" aria-label="Close send estimate">Close</button>
            </div>

            <div class="card mb-3">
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
                    <div class="d-flex justify-content-between gap-3 fw-bold">
                        <span>Total</span>
                        <span class="ark-money">{{ $totals->format($totals->totalCents()) }}</span>
                    </div>
                    <a href="{{ $previewUrl }}" class="btn btn-sm mt-3" target="_blank" rel="noopener noreferrer" data-ro-builder-send-preview>Full preview</a>
                </div>
            </div>

            <div class="mb-3">
                <div class="form-label">Send via</div>
                <div class="btn-group" role="group" aria-label="Send channel">
                    <button type="button" class="btn" :class="channel === 'sms' ? 'btn-primary' : ''" x-on:click="channel = 'sms'" @disabled(! $estimateSend['can_sms'])>Text</button>
                    <button type="button" class="btn" :class="channel === 'email' ? 'btn-primary' : ''" x-on:click="channel = 'email'" @disabled(! $estimateSend['can_email'])>Email</button>
                </div>
                <div class="small text-secondary mt-2" x-show="channel === 'sms'">{{ filled($customerPhone) ? $customerPhone : 'No phone recorded' }}</div>
                <div class="small text-secondary mt-2" x-show="channel === 'email'" x-cloak>{{ filled($customerEmail) ? $customerEmail : 'No email recorded' }}</div>
            </div>

            <div class="mb-3">
                <label class="form-label" for="ro-builder-send-approval">Approval</label>
                <select id="ro-builder-send-approval" class="form-select" disabled>
                    <option>Approve individual jobs</option>
                </select>
            </div>
            <div class="mb-3">
                <label class="form-label" for="ro-builder-send-deposit">Deposit</label>
                <select id="ro-builder-send-deposit" class="form-select" disabled>
                    <option>No deposit requested</option>
                </select>
            </div>
            <div class="mb-3">
                <label class="form-label" for="ro-builder-send-message">Message</label>
                <textarea id="ro-builder-send-message" class="form-control" rows="3" x-model="message"></textarea>
                <div class="small text-secondary mt-1">Secure review link included. Internal notes stay private.</div>
            </div>

            @unless ($canShare)
                <div class="alert alert-warning">Add estimate lines before sharing a portal link.</div>
            @endunless
            @if (filled($estimateSend['send_block_reason'] ?? null))
                <div class="alert alert-warning">{{ $estimateSend['send_block_reason'] }}</div>
            @endif
            <div class="alert alert-danger" x-show="error" x-text="error" x-cloak></div>
            <div class="alert alert-success" x-show="success" x-text="success" x-cloak></div>

            <div class="ark-ro-builder-drawer__footer">
                <button type="button" class="btn" x-on:click="close()">Cancel</button>
                <button
                    type="button"
                    class="btn btn-primary"
                    data-ro-builder-send-confirm
                    x-on:click="send()"
                    :disabled="sending || ! @js($canShare)"
                >
                    <span x-show="! sending">Send estimate</span>
                    <span x-show="sending" x-cloak>Sending…</span>
                </button>
            </div>

            <div class="mt-3">
                @include('operations.repair-orders.partials.estimate-portal-link', [
                    'repairOrder' => $repairOrder,
                    'isTerminal' => $repairOrder->isTerminal(),
                ])
            </div>
        </aside>
    </div>
@endcan
