@php
    use App\Ark\Operations\Messaging\Messenger\MessengerChannelConnection;

    $channelConnection = MessengerChannelConnection::forCurrentShop();
    $shopConnection = $channelConnection->shopConnection();
    $statusTone = $channelConnection->statusTone();
    $webhookToneClasses = [
        'success' => 'alert-success',
        'warning' => 'alert-warning',
        'danger' => 'alert-danger',
        'muted' => 'alert-secondary',
    ];
    $hostedMessengerUrl = \Illuminate\Support\Facades\Route::has('saas.messenger.index')
        && ($hostedMessengerConnectEnabled ?? false)
            ? route('saas.messenger.index')
            : null;
@endphp

<form
    method="POST"
    action="{{ route('operations.settings.shop.telephony.update') }}"
    class="d-flex flex-column gap-3"
>
    @csrf
    @method('PATCH')
    <input type="hidden" name="communications_tab" value="messenger">

    <div class="border rounded p-3 d-flex flex-column gap-3">
        <div class="border-bottom pb-3">
            <div class="subheader">Facebook Messenger</div>
            <p class="text-secondary small mb-0">
                Messenger conversations stay in the same Inbox as texts and email.
            </p>
        </div>

        <div class="alert mb-0 {{ $webhookToneClasses[$statusTone] ?? $webhookToneClasses['muted'] }}">
            <p class="small fw-bold text-uppercase mb-1">Status</p>
            <p class="fw-semibold mb-2">{{ $channelConnection->statusLabel() }}</p>
            @if ($hostedMessengerUrl)
                <p class="small text-secondary mb-0">
                    Connect or reconnect the shop Facebook Page from Messenger settings.
                </p>
            @else
                <p class="small text-secondary mb-0">
                    Connecting a Facebook Page requires ARK’s hosted Messenger service. Standalone Core keeps historical Messenger threads readable when a customer is linked.
                </p>
            @endif
        </div>

        @if ($hostedMessengerUrl)
            <div>
                <a href="{{ $hostedMessengerUrl }}" class="btn btn-primary">
                    {{ $shopConnection->isConfigured() ? __('Manage Facebook connection') : __('Connect Facebook') }}
                </a>
            </div>
        @endif

        <label class="form-check mb-0">
            <input
                type="checkbox"
                name="channels[messenger][enabled]"
                value="1"
                class="form-check-input"
                @checked(old('channels.messenger.enabled', $shopConnection->isEnabled()))
            >
            <span class="form-check-label">
                Show Messenger in Inbox filters
            </span>
        </label>
    </div>

    <div class="d-flex flex-wrap align-items-center justify-content-end gap-2">
        <button type="submit" class="btn btn-primary">
            Save channel settings
        </button>
    </div>
</form>
