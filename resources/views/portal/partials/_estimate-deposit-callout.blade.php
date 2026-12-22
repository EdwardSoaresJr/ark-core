@props([
    'eligibility',
    'class' => '',
])

@php
    $eligibility = is_array($eligibility) ? $eligibility : [];
@endphp

@if (($eligibility['show_payment'] ?? false) || filled($eligibility['body'] ?? null))
    <div {{ $attributes->merge(['class' => 'portal-estimate-callout '.$class]) }}>
        <p class="portal-estimate-callout__title">{{ $eligibility['headline'] ?? '' }}</p>
        <p class="portal-estimate-callout__body">{{ $eligibility['body'] ?? '' }}</p>
        @if (($eligibility['show_payment'] ?? false) && filled($eligibility['action_label'] ?? null))
            <a href="#portal-estimate-deposit" class="portal-estimate-callout__action">
                {{ $eligibility['action_label'] }}
            </a>
        @endif
    </div>
@endif
