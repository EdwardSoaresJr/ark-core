@php
    /** @var string $url */
    /** @var callable $hidden */
    $lane = (string) ($lane ?? 'needs');
    $canOrganize = ! empty($canOrganize);
    $canPinPersonal = ! empty($canPinPersonal);
    $canPinShop = ! empty($canPinShop);
    $pinPersonal = ! empty($pinPersonal);
    $pinShop = ! empty($pinShop);
@endphp

@if ($canOrganize)
    @if ($lane === 'archived')
        <form method="POST" action="{{ $url }}">
            @csrf
            {!! $hidden('restore_archive') !!}
            <button type="submit" class="dropdown-item">
                <x-tabler.icon name="archive-off" class="me-2" />
                Restore from Archive
            </button>
        </form>
    @elseif ($lane === 'spam')
        <form method="POST" action="{{ $url }}">
            @csrf
            {!! $hidden('restore_spam') !!}
            <button type="submit" class="dropdown-item">
                <x-tabler.icon name="shield-off" class="me-2" />
                Restore from Spam
            </button>
        </form>
    @else
        <form method="POST" action="{{ $url }}">
            @csrf
            {!! $hidden('archive') !!}
            <button type="submit" class="dropdown-item">
                <x-tabler.icon name="archive" class="me-2" />
                Archive
            </button>
        </form>
        <form method="POST" action="{{ $url }}">
            @csrf
            {!! $hidden('spam') !!}
            <button type="submit" class="dropdown-item">
                <x-tabler.icon name="shield-x" class="me-2" />
                Mark as Spam
            </button>
        </form>
    @endif
@endif

@if (($canPinPersonal || $canPinShop) && $canOrganize)
    <div class="dropdown-divider"></div>
@endif

@if ($canPinPersonal)
    <form method="POST" action="{{ $url }}">
        @csrf
        {!! $hidden($pinPersonal ? 'unpin_personal' : 'pin_personal') !!}
        <button type="submit" class="dropdown-item">
            <x-tabler.icon name="pin" class="me-2" />
            {{ $pinPersonal ? 'Unpin for me' : 'Pin for me' }}
        </button>
    </form>
@endif

@if ($canPinShop)
    <form method="POST" action="{{ $url }}">
        @csrf
        {!! $hidden($pinShop ? 'unpin_shop' : 'pin_shop') !!}
        <button type="submit" class="dropdown-item">
            <x-tabler.icon name="pin" class="me-2" />
            {{ $pinShop ? 'Unpin for shop' : 'Pin for shop' }}
        </button>
    </form>
@endif
