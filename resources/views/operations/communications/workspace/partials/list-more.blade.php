@props([
    'selection' => [],
    'ownerFilter' => 'everyone',
    'listNext' => null,
    'listShown' => 0,
    'listTotal' => null,
])
<a
    href="{{ route('operations.communications.inbox', array_merge($selection, ['owner' => $ownerFilter, 'shown' => (int) $listNext])) }}"
    class="list-group-item list-group-item-action text-center text-secondary small"
    data-comms-list-more
    data-shown="{{ (int) $listNext }}"
>
    Show more @if ($listTotal !== null)<span class="ms-1">{{ (int) $listShown }} of {{ (int) $listTotal }}</span>@endif
</a>
