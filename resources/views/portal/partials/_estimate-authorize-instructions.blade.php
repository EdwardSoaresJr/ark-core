@props([
    'class' => '',
])

<div {{ $attributes->merge(['class' => 'portal-estimate-callout '.$class]) }}>
    <p class="portal-estimate-callout__title">How to approve your estimate</p>
    <ol class="portal-estimate-callout__list">
        <li>
            For each repair, choose
            <span class="font-semibold">Approve</span> (do it now),
            <span class="font-semibold">Defer</span> (not now - keep it for later),
            or <span class="font-semibold">Decline</span> (do not do this work).
        </li>
        <li>Tap the button at the bottom to send your choices.</li>
    </ol>
</div>
