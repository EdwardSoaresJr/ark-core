<?php

namespace App\Ark\Operations\Intake;

use App\Ark\Operations\Leads\LeadConverter;
use App\Ark\Operations\RepairOrders\RepairOrderVisitMode;
use App\Ark\Operations\Settings\ShopSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AdvisorIntakeStoreController
{
    public function __construct(
        private readonly AdvisorIntakeService $intake,
        private readonly LeadConverter $leadConverter,
    ) {}

    public function __invoke(Request $request): RedirectResponse
    {
        $billingClassNames = collect(\App\Ark\Operations\EstimatePricing\CanonicalBillingClassCatalog::selectableForCustomers(ShopSettings::current()))
            ->pluck('name')
            ->filter()
            ->values()
            ->all();

        $data = $request->validate([
            'customer_id' => ['required', 'integer', 'exists:customers,id'],
            'vehicle_id' => ['required', 'integer', 'exists:vehicles,id'],
            'visit_reason' => ['nullable', 'string', 'max:5000'],
            'mileage_in' => ['nullable', 'integer', 'min:0', 'max:9999999'],
            'visit_mode' => ['required', Rule::enum(RepairOrderVisitMode::class)],
            'billing_class' => ['nullable', Rule::in($billingClassNames)],
            'lead_id' => ['nullable', 'integer', 'exists:leads,id'],
            'appointment_id' => ['nullable', 'integer', 'exists:appointments,id'],
        ]);

        $visitMode = RepairOrderVisitMode::from((string) $request->input('visit_mode'));
        $billingClass = trim((string) $request->input('billing_class', ''));

        $data['waiting_here'] = $visitMode === RepairOrderVisitMode::WaitingHere;
        $data['drop_off'] = $visitMode === RepairOrderVisitMode::DropOff;
        $data['needs_shuttle'] = $visitMode === RepairOrderVisitMode::NeedsShuttle;
        $data['tow_incoming'] = $visitMode === RepairOrderVisitMode::TowIncoming;
        $data['on_site'] = $visitMode === RepairOrderVisitMode::OnSite;
        $data['billing_class'] = $billingClass !== '' ? $billingClass : null;
        $data['fleet'] = strcasecmp($billingClass, 'Fleet') === 0;
        $data['warranty'] = strcasecmp($billingClass, 'Warranty') === 0;

        $repairOrder = $this->intake->create($data, $request->user());

        $this->leadConverter->convertFromRepairOrder(
            $repairOrder,
            $request->integer('lead_id') ?: null,
            $request->user(),
        );

        $closeIntakeWorkspaceId = IntakeWorkspaceSession::idFromRequestOrInput($request);

        return redirect()
            ->route('operations.repair-orders.show', $repairOrder)
            ->withFragment('visit-reason')
            ->with('status', 'RO #'.$repairOrder->repair_order_id.' opened - estimate is empty until you add work.')
            ->with('workspace_close_intake_ws', $closeIntakeWorkspaceId);
    }
}
