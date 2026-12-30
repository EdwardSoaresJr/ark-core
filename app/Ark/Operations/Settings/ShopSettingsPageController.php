<?php

namespace App\Ark\Operations\Settings;

use App\Ark\Operations\Diagnostics\OperationalClockProjection;
use App\Ark\Operations\EstimatePricing\LaborPoliciesMatrixProjection;
use App\Ark\Operations\EstimatePricing\LaborPolicyResolverPreview;
use App\Ark\Operations\EstimatePricing\LaborWorkTypeMatrixProjection;
use App\Ark\Operations\RepairOrders\ConcernBillingPosture;
use App\Ark\Operations\Inspections\InspectionTemplateCatalog;
use App\Ark\Operations\Messaging\MessagingHealth;
use App\Ark\Operations\Messaging\Messenger\MessengerHealth;
use App\Ark\Operations\Printing\QzPrintingSettingsReference;
use App\Ark\Operations\RepairOrders\Status\RepairOrderStatusCatalog;
use App\Ark\Operations\ShopExcellence\ShopExcellenceTargets;
use App\Ark\Operations\Staff\StaffMemberController;
use App\Ark\Operations\Telephony\TelephonyEndpoint;
use App\Ark\Operations\Telephony\TelephonyEndpointType;
use App\Ark\Operations\Telephony\TelephonyExtension;
use App\Ark\Operations\Telephony\TelephonyExtensionDeviceType;
use App\Ark\Operations\Telephony\TelephonyHealth;
use App\Ark\Operations\Workboard\JobBoardLaneCatalog;
use App\Ark\Operations\Workstations\Workstation;
use App\Ark\Platform\Mail\ManagedMailGate;
use App\Ark\Platform\Payments\ManagedPaymentsGate;
use App\Ark\Platform\SaasProviderConfigurationGate;
use App\Ark\Platform\Voice\ManagedVoiceGate;
use App\Ark\Runtime\Authorization\ArkRole;
use App\Ark\Runtime\DemoInstall;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ShopSettingsPageController
{
    public function edit(Request $request): View|RedirectResponse
    {
        if ($request->query('section') === 'ark-cloud') {
            return SaasProviderConfigurationGate::refuseBoxPairing();
        }

        if ($request->query('section') === 'communications') {
            if (! SaasProviderConfigurationGate::allowsCommunicationsProviderSettings()) {
                return SaasProviderConfigurationGate::refuseCommunicationsProviderSettings();
            }

            if ($request->query('communications-tab') === 'ark-voice') {
                return redirect()->route('operations.shop.communications');
            }
        }

        if ($request->query('section') === 'public-surface') {
            return redirect()->route('operations.settings.shop.edit', ['section' => 'general']);
        }

        $initialSection = $request->query('section');
        if (DemoInstall::isDemo() && $initialSection === 'ark-cloud') {
            $initialSection = null;
        }
        $allowedSections = ['general', 'hours', 'financial', 'payments', 'partstech', 'overhead', 'excellence', 'estimates', 'workflow', 'operations', 'service-operations', 'printing', 'staff', 'runtime-health'];
        if (SaasProviderConfigurationGate::allowsCommunicationsProviderSettings()) {
            $allowedSections[] = 'communications';
        }

        if (! in_array($initialSection, $allowedSections, true)) {
            $initialSection = $request->old('_member') !== null || $request->old('roles') !== null
                ? 'staff'
                : null;
        }

        return view('operations.settings.shop', [
            'settings' => ShopSettings::current(),
            'staff' => StaffMemberController::list(),
            'staffRoles' => ArkRole::staffAssignable(),
            'initialSection' => $initialSection,
            'qzPrintingReference' => QzPrintingSettingsReference::forSettingsPage(),
            'telephonyHealth' => TelephonyHealth::forCurrentShop(),
            'messagingHealth' => app(MessagingHealth::class),
            'messengerHealth' => MessengerHealth::forCurrentShop(),
            'shopIntegrations' => ShopIntegrationCredentials::forCurrentShop(),
            'telephonyEndpoints' => TelephonyEndpoint::query()->with('user')->orderBy('position')->orderBy('id')->get(),
            'telephonyEndpointTypes' => TelephonyEndpointType::cases(),
            'telephonyExtensions' => TelephonyExtension::query()->with('user')->orderBy('extension')->get(),
            'telephonyExtensionDeviceTypes' => TelephonyExtensionDeviceType::cases(),
            'excellenceTargets' => ShopExcellenceTargets::current(),
            'excellenceTargetReview' => ShopExcellenceTargets::lastTargetReview(),
            'overheadWorksheetMonthlyFixedCostsCents' => ShopExcellenceTargets::overheadWorksheetMonthlyFixedCostsCents(),
            'statusCatalogFormData' => app(RepairOrderStatusCatalog::class)->settingsFormData(),
            'jobBoardLanes' => app(JobBoardLaneCatalog::class)->all(),
            'inspectionTemplates' => InspectionTemplateCatalog::settingsFormData(),
            'operationalClock' => OperationalClockProjection::resolve(),
            'laborPoliciesMatrix' => ($laborPoliciesMatrix = app(LaborPoliciesMatrixProjection::class)->build()),
            'laborWorkTypeMatrix' => app(LaborWorkTypeMatrixProjection::class)->build(),
            'laborPolicyPreview' => app(LaborPolicyResolverPreview::class)->for(
                $request->query('lp_posture'),
                $request->query('lp_class'),
            ),
            'laborStandardPreview' => app(LaborPolicyResolverPreview::class)->for(
                ConcernBillingPosture::CustomerPay->value,
                $laborPoliciesMatrix['shop_default']['operation_class_key'] ?? null,
            ),
            'scheduleBays' => Workstation::query()
                ->where('accepts_scheduled_work', true)
                ->where('is_active', true)
                ->orderBy('name')
                ->get(),
            'scheduleTechnicians' => app(\App\Ark\Operations\Appointments\AppointmentStaffOptions::class)->technicians(),
            'serviceTrucks' => \App\Ark\Runtime\Database\SchemaPresence::hasTable('service_trucks')
                ? \App\Ark\Operations\Scheduling\ServiceTruck::query()->orderBy('name')->get()
                : collect(),
            'scheduleBlocks' => \App\Ark\Runtime\Database\SchemaPresence::hasTable('schedule_blocks')
                ? \App\Ark\Operations\Scheduling\ScheduleBlock::query()->orderBy('starts_at')->get()
                : collect(),
            'platformPaymentsCapture' => ManagedPaymentsGate::platformCapture(),
            'platformMailSend' => ManagedMailGate::platformSend(),
            'platformVoiceManaged' => ManagedVoiceGate::platformVoiceReady(),
        ]);
    }
}
