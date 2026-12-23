<tr @class(['opacity-50' => ! $line['included_by_default']]) data-deposit-line>
    <td>
        <input
            type="checkbox"
            class="form-check-input m-0 align-middle"
            aria-label="Include {{ $line['description'] }}"
            data-deposit-line-checkbox
            data-amount-cents="{{ $line['amount_cents'] }}"
            data-sell-cents="{{ $line['sell_cents'] ?? 0 }}"
            data-tax-cents="{{ $line['tax_cents'] ?? 0 }}"
            data-fee-cents="{{ $line['shop_fee_cents'] ?? 0 }}"
            data-percent="{{ $line['percent'] ?? 100 }}"
            data-line-kind="{{ $line['line_kind'] }}"
            data-category="{{ $line['category'] }}"
            data-include-tax-and-fees="{{ ($line['include_tax_and_fees'] ?? true) ? '1' : '0' }}"
            @checked($line['included_by_default'])
        >
    </td>
    <td>
        {{ $line['description'] }}
        <div class="small text-secondary">{{ $line['category_label'] }}</div>
    </td>
    <td class="text-end ark-money">{{ $line['sell'] }}</td>
    <td class="text-end ark-money">{{ $line['discount'] ?? '-' }}</td>
    <td class="text-end ark-money">{{ $line['tax'] ?? '-' }}</td>
    <td class="text-end ark-money">{{ $line['shop_fee'] ?? '-' }}</td>
    <td class="text-end fw-bold ark-money" data-deposit-line-amount>{{ $line['amount'] }}</td>
</tr>
