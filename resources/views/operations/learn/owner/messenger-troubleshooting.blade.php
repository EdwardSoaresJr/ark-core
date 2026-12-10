<div class="ops-learn-prose">
    <p>Fix common Messenger connection problems without Meta Developer tools.</p>

    <h3>Quick checks</h3>
    <ul>
        <li><strong>Messenger is not available on this platform yet</strong> — ARK must finish platform setup. Contact ARK support.</li>
        <li><strong>No Connect Facebook button</strong> — confirm you are an owner/admin and Messenger is enabled for your shop.</li>
        <li><strong>Facebook error during Connect</strong> — use a Facebook user that can manage the Page; accept all requested permissions.</li>
        <li><strong>No available Facebook Pages</strong> — the account has no eligible Page, or the Page is already connected to another shop.</li>
        <li><strong>Reconnect required</strong> — use <strong>Reconnect</strong>.</li>
        <li><strong>Connected but no new messages</strong> — confirm the tester messaged the connected Page.</li>
        <li><strong>Cannot reply</strong> — the customer may be outside the 24-hour window; see <a href="{{ route('operations.learn.show', ['role' => 'advisor', 'article' => 'messenger-reply-windows']) }}">reply windows</a>.</li>
        <li><strong>Wrong customer</strong> — use <strong>Link Customer</strong> on the conversation.</li>
    </ul>

    <h3>What not to do</h3>
    <ul>
        <li>Do not paste App Secrets, Page tokens, or verify tokens into ARK.</li>
        <li>Do not create your own Meta Developer app for the shop.</li>
    </ul>

    <h3>Related</h3>
    <p><a href="{{ route('operations.learn.show', ['role' => 'owner', 'article' => 'connecting-facebook-messenger']) }}">Connecting Facebook Messenger</a></p>
    <p><a href="{{ route('operations.learn.show', ['role' => 'owner', 'article' => 'messenger-reconnect-disconnect']) }}">Reconnect or disconnect</a></p>
</div>
