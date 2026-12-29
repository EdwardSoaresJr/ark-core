@props([
    'text' => null,
    'label' => 'Help',
    'title' => null,
    'learnMore' => null,
    'learnMoreLabel' => 'Learn More',
])

@php
    $helpId = 'ark-question-help-'.substr(md5(($label ?? 'help').($title ?? '').($text ?? '').uniqid('', true)), 0, 10);
@endphp

<span
    {{ $attributes->class(['ark-help-tip', 'ark-help-tip--interactive']) }}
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
        class="ark-help-tip__trigger"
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
        class="ark-help-tip__content"
        role="tooltip"
        x-ref="content"
        x-show="open"
        x-cloak
        x-bind:style="panelStyle"
    >
        @if (filled($title))
            <span class="ark-help-tip__title">{{ $title }}</span>
        @endif
        @if ($text !== null)
            {{ $text }}
        @else
            {{ $slot }}
        @endif
        @if (filled($learnMore))
            <a class="ark-help-tip__more" href="{{ $learnMore }}">{{ $learnMoreLabel }}</a>
        @endif
        <button type="button" class="ark-help-tip__close" @click.prevent="close()" aria-label="Dismiss Help">Close</button>
    </span>
</span>
