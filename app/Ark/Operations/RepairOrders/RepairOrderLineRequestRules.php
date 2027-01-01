<?php

namespace App\Ark\Operations\RepairOrders;

use App\Ark\Operations\EstimatePricing\FinancialTreatment;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Shared web validation for repair-order line create and update.
 */
final class RepairOrderLineRequestRules
{
    /**
     * @return array<string, mixed>
     */
    public static function forWeb(Request $request, RepairOrder $repairOrder, bool $forUpdate = false): array
    {
        $rules = [
            'repair_order_concern_id' => [
                'required',
                Rule::exists('repair_order_concerns', 'id')->where('repair_order_id', $repairOrder->id),
            ],
            ...RepairOrderWorkGroupLineValidator::attachRules($request, $repairOrder),
            'type' => ['required', Rule::enum(RepairOrderLineType::class)],
            'description' => [
                'required',
                'string',
                Rule::when($request->input('type') === RepairOrderLineType::Note->value, 'max:2000', 'max:255'),
            ],
            'is_private' => ['nullable', 'boolean'],
            'visible_to_advisor' => ['nullable', 'boolean'],
            'visible_to_technician' => ['nullable', 'boolean'],
            'visible_to_customer' => ['nullable', 'boolean'],
            'quantity' => RepairOrderLineType::quantityRules($request),
            'part_cost' => ['nullable', 'numeric', 'min:0', 'max:999999.99'],
            'unit_price' => ['nullable', 'numeric', 'min:0', 'max:999999.99'],
            'pricing_mode' => ['nullable', Rule::in(['matrix', 'manual'])],
            'pricing_matrix_key' => ['nullable', 'string', 'max:255'],
            'pricing_matrix_explicit' => ['nullable', 'boolean'],
            'unit_price_override' => ['nullable', 'boolean'],
            'customer_description' => ['nullable', 'string', 'max:255'],
            'vendor_id' => ['nullable', 'integer', 'min:1'],
            'vendor_name' => ['nullable', 'string', 'max:255'],
            'part_number' => ['nullable', 'string', 'max:255'],
            'sourcing_notes' => ['nullable', 'string', 'max:1000'],
            ...RepairOrderLinePartMetadata::validationRules($request),
            'has_core' => ['nullable', 'boolean'],
            'save_old_part' => ['nullable', 'boolean'],
            ...RepairOrderLineLaborInput::rules($request),
            ...FinancialTreatment::validationRules($request),
        ];

        $rules['return_to'] = ['nullable', Rule::in(['job', 'builder'])];

        if ($forUpdate) {
            $rules['return_mode'] = ['nullable', Rule::in(['review'])];
        } else {
            $rules[WorksheetMutationIdempotency::FIELD] = ['nullable', 'string', 'max:80'];
        }

        return $rules;
    }
}
