@props(['icon', 'clearUrl' => null, 'detail' => null])

<div class="card ark-empty">
    <div class="empty">
        <div class="empty-icon">
            <x-tabler.icon :name="$icon" />
        </div>
        <p class="empty-title ark-empty__title">{{ $slot }}</p>
        @if (filled($detail))
            <p class="empty-subtitle">{{ $detail }}</p>
        @endif
        @if ($clearUrl !== null || isset($action))
            <div class="empty-action">
                @if ($clearUrl !== null)
                    <a href="{{ $clearUrl }}" class="btn">Clear Search</a>
                @endif
                {{ $action ?? '' }}
            </div>
        @endif
    </div>
</div>
