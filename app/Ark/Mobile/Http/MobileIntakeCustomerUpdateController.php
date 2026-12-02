<?php

namespace App\Ark\Mobile\Http;

use App\Ark\Mobile\MobileIntakeCustomerProjection;
use App\Ark\Mobile\MobileStaffAccess;
use App\Ark\Operations\Customers\Customer;
use App\Ark\Operations\Settings\ShopSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class MobileIntakeCustomerUpdateController
{
    public function __invoke(
        Request $request,
        Customer $customer,
        MobileStaffAccess $access,
        MobileIntakeCustomerProjection $projection,
    ): JsonResponse {
        abort_unless($access->canManageCustomers($request->user()), 403);

        $customerTypes = collect(\App\Ark\Operations\EstimatePricing\CanonicalBillingClassCatalog::selectableForCustomers(ShopSettings::current()))
            ->pluck('name')
            ->all();
        if (filled($customer->customer_type) && ! in_array($customer->customer_type, $customerTypes, true)) {
            $customerTypes[] = (string) $customer->customer_type;
        }

        $data = $request->validate([
            'first_name' => ['sometimes', 'required', 'string', 'max:255'],
            'last_name' => ['sometimes', 'required', 'string', 'max:255'],
            'phone' => ['sometimes', 'required', 'string', 'max:32'],
            'email' => ['sometimes', 'nullable', 'email', 'max:255'],
            'customer_type' => ['sometimes', 'nullable', Rule::in($customerTypes)],
            'address_line_1' => ['sometimes', 'nullable', 'string', 'max:255'],
            'address_line_2' => ['sometimes', 'nullable', 'string', 'max:255'],
            'city' => ['sometimes', 'nullable', 'string', 'max:255'],
            'state' => ['sometimes', 'nullable', 'string', 'max:32'],
            'postal_code' => ['sometimes', 'nullable', 'string', 'max:16'],
        ]);

        $customer->fill($data)->save();
        $customer->refresh();

        return response()->json([
            ...$projection->detail($customer),
            'message' => 'Customer updated.',
        ]);
    }
}
