@php
    $audience = $audience ?? [
        'advisor' => true,
        'technician' => false,
        'customer' => false,
    ];
    $inputId = $inputId ?? 'note-audience-'.uniqid();
    $fields = $fields ?? [];
    $advisorField = $fields['advisor'] ?? 'visible_to_advisor';
    $technicianField = $fields['technician'] ?? 'visible_to_technician';
    $customerField = $fields['customer'] ?? 'visible_to_customer';
@endphp

<div
    x-data="{
        advisor: @js((bool) ($audience['advisor'] ?? true)),
        technician: @js((bool) ($audience['technician'] ?? false)),
        customer: @js((bool) ($audience['customer'] ?? false)),
        audienceHint: '',
        _hintTimer: null,
        guardAudience(which) {
            if (this.advisor || this.technician || this.customer) {
                this.audienceHint = '';
                return;
            }

            this[which] = true;
            this.audienceHint = 'Choose another view first, then you can turn this one off.';
            clearTimeout(this._hintTimer);
            this._hintTimer = setTimeout(() => { this.audienceHint = ''; }, 4000);
        }
    }"
    data-note-privacy-field
>
    <input type="hidden" name="{{ $advisorField }}" :value="advisor ? '1' : '0'">
    <input type="hidden" name="{{ $technicianField }}" :value="technician ? '1' : '0'">
    <input type="hidden" name="{{ $customerField }}" :value="customer ? '1' : '0'">

    <div class="form-label">Visible To</div>
    <div class="form-selectgroup">
        @foreach ([
            'advisor' => ['Advisor', 'Repair Order', 'green'],
            'technician' => ['Technician', 'Tech Sheet', 'azure'],
            'customer' => ['Customer', 'Estimate / Portal', 'red'],
        ] as $view => [$viewLabel, $viewWhere, $viewColor])
            <label class="form-selectgroup-item" for="{{ $inputId }}-{{ $view }}">
                <input
                    id="{{ $inputId }}-{{ $view }}"
                    type="checkbox"
                    x-model="{{ $view }}"
                    x-on:change="guardAudience('{{ $view }}')"
                    class="form-selectgroup-input"
                >
                <span class="form-selectgroup-label">
                    <span class="badge bg-{{ $viewColor }}-lt">{{ $viewLabel }}</span>
                    <span class="d-block small text-secondary mt-1">{{ $viewWhere }}</span>
                </span>
            </label>
        @endforeach
    </div>
    <div x-show="audienceHint" x-cloak x-text="audienceHint" class="small text-warning mt-1" role="status"></div>
</div>
