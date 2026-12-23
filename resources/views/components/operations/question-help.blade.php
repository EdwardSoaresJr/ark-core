@props([
    'text' => null,
    'label' => 'Help',
    'title' => null,
    'learnMore' => null,
    'learnMoreLabel' => 'Learn more',
])

@php
    $helpId = 'ops-question-help-'.substr(md5(($label ?? 'help').($title ?? '').($text ?? '').uniqid('', true)), 0, 10);
@endphp

<span
    {{ $attributes->class(['ops-help-tip', 'ops-help-tip--interactive']) }}
    x-data="opsQuestionHelp()"
    x-bind:class="{ 'is-open': open }"
    @mouseenter="show()"
    @mouseleave="hideUnlessPinned()"
    @keydown.escape.window="close()"
    @click.outside="close()"
    data-question-help
>
    <button
        type="button"
        class="ops-help-tip__trigger"
        x-bind:aria-expanded="open.toString()"
        aria-controls="{{ $helpId }}"
        aria-label="{{ $label }}"
        @click.prevent="toggle()"
        @focus="show()"
    >
        <span aria-hidden="true">?</span>
    </button>
    <span
        id="{{ $helpId }}"
        class="ops-help-tip__content"
        role="tooltip"
        x-ref="content"
        x-show="open"
        x-cloak
        x-bind:style="panelStyle"
    >
        @if (filled($title))
            <span class="ops-help-tip__title">{{ $title }}</span>
        @endif
        @if ($text !== null)
            {{ $text }}
        @else
            {{ $slot }}
        @endif
        @if (filled($learnMore))
            <a class="ops-help-tip__more" href="{{ $learnMore }}">{{ $learnMoreLabel }}</a>
        @endif
        <button type="button" class="ops-help-tip__close" @click.prevent="close()" aria-label="Dismiss help">Close</button>
    </span>
</span>
