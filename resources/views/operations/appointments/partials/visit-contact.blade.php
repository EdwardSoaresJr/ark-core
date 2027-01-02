@if ($callUrl || (($withNavigate ?? false) && $mapsUrl))
    <div class="ark-actions ark-actions--top">
        @if ($callUrl)
            <a href="{{ $callUrl }}" class="btn"><x-tabler.icon name="phone" />Call</a>
        @endif
        @if ($textUrl)
            <a href="{{ $textUrl }}" class="btn"><x-tabler.icon name="message" />Text</a>
        @endif
        @if (($withNavigate ?? false) && $mapsUrl)
            <a href="{{ $mapsUrl }}" class="btn" target="_blank" rel="noopener noreferrer"><x-tabler.icon name="navigation" />Navigate</a>
        @endif
    </div>
@endif
