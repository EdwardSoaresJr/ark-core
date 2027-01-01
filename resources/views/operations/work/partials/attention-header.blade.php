@php
    $shopName = \App\Ark\Operations\Settings\ShopSettings::current()->displayName();
    $scope = $attentionScope ?? 'shop';
    $selectedId = $attentionSelectedId ?? null;
    $mineUrl = route('operations.work.queue', array_merge(['queue' => $work_queue], array_filter([
        'scope' => 'mine',
        'item' => $selectedId,
    ])));
    $shopUrl = route('operations.work.queue', array_merge(['queue' => $work_queue], array_filter([
        'item' => $selectedId,
    ])));
@endphp
<header class="ark-attention-header" data-attention-header>
    <div class="ark-attention-header__copy">
        <p class="ark-attention-header__shop">{{ $shopName }}</p>
        <h1 class="ark-attention-header__title">Attention</h1>
    </div>
    @if (in_array($work_queue, [\App\Ark\Operations\Work\WorkQueue::Tasks, \App\Ark\Operations\Work\WorkQueue::FollowUps], true))
        <div class="ark-attention-header__scope" role="group" aria-label="Task scope">
            <a
                href="{{ $mineUrl }}"
                @class(['btn', 'btn-primary' => $scope === 'mine', 'btn-outline-secondary' => $scope !== 'mine'])
                @if ($scope === 'mine') aria-current="page" @endif
                data-attention-scope="mine"
            >My tasks</a>
            <a
                href="{{ $shopUrl }}"
                @class(['btn', 'btn-primary' => $scope !== 'mine', 'btn-outline-secondary' => $scope === 'mine'])
                @if ($scope !== 'mine') aria-current="page" @endif
                data-attention-scope="shop"
            >All shop</a>
        </div>
    @endif
</header>
