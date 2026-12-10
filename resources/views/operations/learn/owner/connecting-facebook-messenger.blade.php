@php
    $communications = route('operations.settings.shop.edit', ['section' => 'communications']);
    $hostedMessengerUrl = \Illuminate\Support\Facades\Route::has('saas.messenger.index')
        ? route('saas.messenger.index')
        : null;
@endphp

<div class="ops-learn-prose">
    <p>Connect your shop Facebook Page so Messenger chats appear in the same ARK Inbox as texts. You do not paste tokens — ARK’s hosted service handles Meta.</p>

    <h3>Steps</h3>
    <ol>
        <li>Open <a href="{{ $communications }}">Settings → Communications</a> and the <strong>Messenger</strong> tab.</li>
        <li>@if ($hostedMessengerUrl)<a href="{{ $hostedMessengerUrl }}">Open Messenger settings</a>@else Choose <strong>Open Messenger settings</strong>@endif.</li>
        <li>Select <strong>Connect Facebook</strong>.</li>
        <li>Sign into Facebook and approve Page messaging permissions.</li>
        <li>If Facebook lists more than one Page, choose the Page for this shop.</li>
        <li>Confirm status shows <strong>Connected</strong> with the Page name.</li>
    </ol>

    <x-operations.learn.figure
        role="owner"
        article="connecting-facebook-messenger"
        file="messenger-connected-status.png"
        alt="Facebook Messenger settings showing Connected status and Page name"
        caption="Connected means the Page is linked — tokens never appear on this screen."
    />

    <h3>Related</h3>
    <p><a href="{{ route('operations.learn.show', ['role' => 'owner', 'article' => 'messenger-reconnect-disconnect']) }}">Reconnecting or disconnecting</a></p>
    <p><a href="{{ route('operations.learn.show', ['role' => 'owner', 'article' => 'messenger-troubleshooting']) }}">Troubleshooting</a></p>
    <p><a href="{{ route('operations.learn.show', ['role' => 'advisor', 'article' => 'messenger-receive-reply']) }}">Receiving and replying</a> (advisors)</p>

    <h3>Not available yet</h3>
    <p><strong>Human Agent</strong> multi-day replies after the 24-hour window stay off until Meta approves that feature for ARK.</p>
</div>
