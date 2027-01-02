<div class="ark-iconline">
    <x-tabler.icon name="map-pin" />
    <div>
        @if ($visitAddress !== '')
            <strong>{{ $streetLine !== '' ? $streetLine : $cityLine }}</strong>
            @if ($streetLine !== '' && $cityLine !== '')
                <span class="ark-iconline__detail">{{ $cityLine }}</span>
            @endif
        @else
            <span class="ark-iconline__detail">Location not recorded</span>
        @endif
    </div>
</div>
