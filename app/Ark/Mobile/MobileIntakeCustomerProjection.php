<?php

namespace App\Ark\Mobile;

use App\Ark\Operations\Booking\ServiceAddress;
use App\Ark\Operations\Customers\Customer;
use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Ark\Operations\Vehicles\Vehicle;

final class MobileIntakeCustomerProjection
{
    /**
     * @return array<string, mixed>
     */
    public function searchResult(Customer $customer): array
    {
        return [
            'id' => $customer->id,
            'name' => $customer->name,
            'phone' => $customer->phone,
            'display_phone' => $customer->display_phone,
            'email' => $customer->email,
            'customer_type' => $customer->customer_type ?: 'Retail',
            ...$this->addressFields($customer),
            'vehicles' => $customer->vehicles
                ->map(fn (Vehicle $vehicle): array => MobileIntakeVehicleProjection::summary($vehicle))
                ->values()
                ->all(),
            'open_repair_orders' => $customer->repairOrders
                ->map(fn (RepairOrder $repairOrder): array => [
                    'repair_order_id' => $repairOrder->repair_order_id,
                    'status' => $repairOrder->status->value,
                    'status_label' => $repairOrder->status->label(),
                    'vehicle_label' => $repairOrder->vehicle?->display_name ?? 'Vehicle',
                ])
                ->values()
                ->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function detail(Customer $customer): array
    {
        return [
            'customer' => [
                'id' => $customer->id,
                'name' => $customer->name,
                'first_name' => $customer->first_name,
                'last_name' => $customer->last_name,
                'phone' => $customer->phone,
                'display_phone' => $customer->display_phone,
                'email' => $customer->email,
                'customer_type' => $customer->customer_type ?: 'Retail',
                ...$this->addressFields($customer),
                'vehicles' => $customer->vehicles
                    ->sortByDesc('id')
                    ->map(fn (Vehicle $vehicle): array => MobileIntakeVehicleProjection::summary($vehicle))
                    ->values()
                    ->all(),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function created(Customer $customer): array
    {
        return [
            'customer' => [
                'id' => $customer->id,
                'name' => $customer->name,
                'first_name' => $customer->first_name,
                'last_name' => $customer->last_name,
                'phone' => $customer->phone,
                'display_phone' => $customer->display_phone,
                'email' => $customer->email,
                'customer_type' => $customer->customer_type ?: 'Retail',
                ...$this->addressFields($customer),
                'vehicles' => [],
            ],
        ];
    }

    /**
     * Customer record address is mailing/billing identity, not the visit service location.
     *
     * @return array<string, mixed>
     */
    private function addressFields(Customer $customer): array
    {
        $mailing = ServiceAddress::fromCustomer($customer);

        return [
            'address_line_1' => $customer->address_line_1,
            'address_line_2' => $customer->address_line_2,
            'city' => $customer->city,
            'state' => $customer->state,
            'postal_code' => $customer->postal_code,
            'mailing_address' => $mailing,
            'mailing_address_label' => ServiceAddress::label($mailing),
            'address_role' => 'mailing',
            'address_role_label' => 'Mailing / billing',
            'suggested_service_address' => $mailing,
        ];
    }
}
