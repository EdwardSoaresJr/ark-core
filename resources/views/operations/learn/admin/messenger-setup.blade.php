@php
    $messengerSettings = route('operations.settings.shop.edit', ['section' => 'communications']);
    $hostedMessengerUrl = \Illuminate\Support\Facades\Route::has('saas.messenger.index')
        ? route('saas.messenger.index')
        : null;
@endphp

<div class="ops-learn-prose">
    <p>Shop-facing Messenger connection lives under <a href="{{ $messengerSettings }}">Settings → Communications → Messenger</a>@if ($hostedMessengerUrl) and <a href="{{ $hostedMessengerUrl }}">Facebook Messenger</a> connect settings@endif. Customer threads share the same Inbox as SMS.</p>

    <h3>What ARK hosts for you</h3>
    <ul>
        <li><strong>Connect Facebook</strong> — shop owners authorize their Page through ARK’s central Meta app (Login for Business). They never paste App Secrets or Page tokens.</li>
        <li><strong>Inbox</strong> — inbound messages, echoes, photos, and files land on the conversation timeline with provider message tracking (no duplicate rows for the same Facebook message id).</li>
        <li><strong>Link Customer</strong> — unknown Messenger chats use <strong>Link Customer</strong> search + <strong>Confirm link</strong> on the queue/Inbox row.</li>
        <li><strong>24-hour window</strong> — free-form replies follow Meta’s standard window after the customer’s last message.</li>
    </ul>

    <h3 id="24-hour-window">24-hour window and Human Agent</h3>
    <p>Staff reply freely while the standard messaging window is open. <strong>Human Agent</strong> (extra reply days) is prepared in product but stays off until Meta approves that feature and ARK enables it. ARK does not offer policy message tags as a generic reopen control.</p>
    <p>Floor guides (drafts pending screenshot acceptance): owner connect / reconnect guides and advisor receive, link, and reply-window articles in {{ \App\Support\Branding\Branding::learnName() }}.</p>

    <h3>Admin health habits</h3>
    <ul>
        <li>Confirm Messenger status shows <strong>Connected</strong> with the correct Page name after go-live.</li>
        <li>If status is <strong>Reconnect required</strong>, use <strong>Reconnect</strong> — do not invent a second Meta app.</li>
        <li>Weekly check: send a test Page message from an eligible Facebook user and confirm Inbox + reply.</li>
    </ul>

    <h3>Related guides</h3>
    <p>Communications overview: <a href="{{ route('operations.learn.show', ['role' => 'owner', 'article' => 'communications-setup']) }}">Communications setup</a>.</p>
    <p>Advisor queue: <a href="{{ route('operations.learn.show', ['role' => 'advisor', 'article' => 'comms-queue']) }}">Comms Queue</a>.</p>
    <p>Same composer discipline: <a href="{{ route('operations.learn.show', ['role' => 'advisor', 'article' => 'texting-customers']) }}">Texting customers</a>.</p>
</div>
