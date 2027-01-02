@props(['tone' => 'neutral', 'icon' => null])

<span {{ $attributes->class(['ark-badge', "ark-tone--{$tone}"]) }}>@if ($icon)<x-tabler.icon :name="$icon" />@endif{{ $slot }}</span>
