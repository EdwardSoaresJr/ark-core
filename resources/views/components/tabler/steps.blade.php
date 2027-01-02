@props(['steps', 'current', 'label' => 'Steps'])

{{-- Progress through a short flow. $steps maps a key to [label, icon]; steps before $current read as complete. --}}
@php
    $stepKeys = array_keys($steps);
    $currentIndex = array_search($current, $stepKeys, true);
@endphp
<ol {{ $attributes->class(['ark-steps']) }} aria-label="{{ $label }}" style="--ark-steps: {{ count($steps) }}">
    @foreach ($steps as $stepKey => [$stepLabel, $stepIcon])
        @php
            $stepDone = $currentIndex !== false && $loop->index < $currentIndex;
            $stepNow = $currentIndex === $loop->index;
        @endphp
        <li @class(['is-complete' => $stepDone, 'is-current' => $stepNow]) @if ($stepNow) aria-current="step" @endif>
            <span class="ark-steps__icon" aria-hidden="true"><x-tabler.icon :name="$stepDone ? 'check' : $stepIcon" /></span>
            <span>{{ $stepLabel }}</span>
        </li>
    @endforeach
</ol>
