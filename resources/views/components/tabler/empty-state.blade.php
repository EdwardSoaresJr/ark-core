@props(['icon', 'clearUrl' => null])

<div class="card ark-empty">
    <div class="empty">
        <div class="empty-icon">
            <x-tabler.icon :name="$icon" />
        </div>
        <p class="empty-title ark-empty__title">{{ $slot }}</p>
        @if ($clearUrl !== null)
            <div class="empty-action">
                <a href="{{ $clearUrl }}" class="btn">Clear Search</a>
            </div>
        @endif
    </div>
</div>
