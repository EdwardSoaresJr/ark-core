@php
    $audience = $audience ?? [
        'advisor' => true,
        'technician' => (bool) ($private ?? true),
        'customer' => ! (bool) ($private ?? true),
    ];

    $labels = [];
    if ($audience['advisor'] ?? false) {
        $labels[] = ['label' => 'Advisor', 'color' => 'green'];
    }
    if ($audience['technician'] ?? false) {
        $labels[] = ['label' => 'Technician', 'color' => 'azure'];
    }
    if ($audience['customer'] ?? false) {
        $labels[] = ['label' => 'Customer', 'color' => 'pink'];
    }
    if ($labels === []) {
        $labels[] = ['label' => 'Advisor', 'color' => 'green'];
    }
@endphp

@foreach ($labels as $chip)
    <span class="badge bg-{{ $chip['color'] }}-lt">{{ $chip['label'] }}</span>
@endforeach
