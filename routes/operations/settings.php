<?php

use App\Ark\Import\ShopCsv\ShopCsvImportController;
use App\Ark\Operations\Appointments\RemoveScheduleBayController;
use App\Ark\Operations\Appointments\StoreScheduleBayController;
use App\Ark\Operations\Appointments\UpdateScheduleBayController;
use App\Ark\Operations\Booking\Http\BookingSettingsController;
use App\Ark\Operations\Inspections\InspectionLifecyclePolicySettingsController;
use App\Ark\Operations\Inspections\InspectionTemplateSettingsController;
use App\Ark\Operations\RepairOrders\Status\RepairOrderStatusCatalogSettingsController;
use App\Ark\Operations\Settings\LaborMatrixSettingsController;
use App\Ark\Operations\Settings\LaborPolicySettingsController;
use App\Ark\Operations\Settings\ShopCommunicationsSettingsController;
use App\Ark\Operations\Settings\ShopFinancialSettingsController;
use App\Ark\Operations\Settings\ShopGeneralSettingsController;
use App\Ark\Operations\Settings\ShopIntegrationSettingsController;
use App\Ark\Operations\Settings\ShopOperationsSettingsController;
use App\Ark\Operations\Settings\ShopPlatformSettingsController;
use App\Ark\Operations\Settings\ShopSettingsPageController;
use App\Ark\Operations\Staff\StaffMemberController;
use App\Ark\Operations\Vendors\Http\VendorSettingsController;
use App\Ark\Operations\Telephony\SimulateIncomingCallController;
use App\Ark\Operations\Workboard\JobBoardLaneSettingsController;
use App\Ark\Platform\Http\PlatformConnectController;
use App\Ark\Runtime\Authorization\ArkCapability;
use Illuminate\Support\Facades\Route;

Route::middleware('permission:'.ArkCapability::SettingsManage->value)->group(function (): void {
    Route::get('/app/settings/shop', [ShopSettingsPageController::class, 'edit'])
        ->name('operations.settings.shop.edit');

    Route::middleware('permission:'.ArkCapability::StaffManage->value)->group(function (): void {
        Route::post('/app/settings/staff', [StaffMemberController::class, 'store'])
            ->name('operations.settings.staff.store');

        Route::patch('/app/settings/staff/{user}', [StaffMemberController::class, 'update'])
            ->whereNumber('user')
            ->name('operations.settings.staff.update');

        Route::patch('/app/settings/staff/{user}/deactivate', [StaffMemberController::class, 'deactivate'])
            ->whereNumber('user')
            ->name('operations.settings.staff.deactivate');

        Route::patch('/app/settings/staff/{user}/activate', [StaffMemberController::class, 'activate'])
            ->whereNumber('user')
            ->name('operations.settings.staff.activate');

        Route::post('/app/settings/staff/{user}/resend-invitation', [StaffMemberController::class, 'resendInvitation'])
            ->whereNumber('user')
            ->name('operations.settings.staff.resend-invitation');
    });

    Route::patch('/app/settings/shop/general', [ShopGeneralSettingsController::class, 'updateGeneral'])
        ->name('operations.settings.shop.general.update');

    Route::patch('/app/settings/shop/business-hours', [ShopGeneralSettingsController::class, 'updateBusinessHours'])
        ->name('operations.settings.shop.business-hours.update');

    Route::patch('/app/settings/shop/labor', [ShopFinancialSettingsController::class, 'updateLabor'])
        ->name('operations.settings.shop.labor.update');

    Route::get('/app/settings/shop/labor-matrix', [LaborMatrixSettingsController::class, 'show'])
        ->name('operations.settings.shop.labor-matrix.show');
    Route::patch('/app/settings/shop/labor-matrix/rate', [LaborMatrixSettingsController::class, 'updateRate'])
        ->name('operations.settings.shop.labor-matrix.rate');
    Route::patch('/app/settings/shop/labor-matrix/minimum', [LaborMatrixSettingsController::class, 'updateMinimum'])
        ->name('operations.settings.shop.labor-matrix.minimum');
    Route::patch('/app/settings/shop/labor-matrix/work-type-rounding', [LaborMatrixSettingsController::class, 'updateWorkTypeRounding'])
        ->name('operations.settings.shop.labor-matrix.work-type-rounding');
    Route::patch('/app/settings/shop/labor-matrix/rounding', [LaborMatrixSettingsController::class, 'updateCellRounding'])
        ->name('operations.settings.shop.labor-matrix.rounding');
    Route::post('/app/settings/shop/labor-matrix/work-types', [LaborMatrixSettingsController::class, 'storeWorkType'])
        ->name('operations.settings.shop.labor-matrix.work-types.store');
    Route::post('/app/settings/shop/labor-matrix/work-types/archive', [LaborMatrixSettingsController::class, 'archiveWorkType'])
        ->name('operations.settings.shop.labor-matrix.work-types.archive');
    Route::post('/app/settings/shop/labor-matrix/work-types/restore', [LaborMatrixSettingsController::class, 'restoreWorkType'])
        ->name('operations.settings.shop.labor-matrix.work-types.restore');
    Route::post('/app/settings/shop/labor-matrix/work-types/destroy', [LaborMatrixSettingsController::class, 'destroyWorkType'])
        ->name('operations.settings.shop.labor-matrix.work-types.destroy');
    Route::post('/app/settings/shop/labor-matrix/billing-classes', [LaborMatrixSettingsController::class, 'storeBillingClass'])
        ->name('operations.settings.shop.labor-matrix.billing-classes.store');
    Route::post('/app/settings/shop/labor-matrix/billing-classes/archive', [LaborMatrixSettingsController::class, 'archiveBillingClass'])
        ->name('operations.settings.shop.labor-matrix.billing-classes.archive');
    Route::post('/app/settings/shop/labor-matrix/billing-classes/restore', [LaborMatrixSettingsController::class, 'restoreBillingClass'])
        ->name('operations.settings.shop.labor-matrix.billing-classes.restore');
    Route::post('/app/settings/shop/labor-matrix/billing-classes/destroy', [LaborMatrixSettingsController::class, 'destroyBillingClass'])
        ->name('operations.settings.shop.labor-matrix.billing-classes.destroy');

    Route::patch('/app/settings/shop/labor-policies', [LaborPolicySettingsController::class, 'update'])
        ->name('operations.settings.shop.labor-policies.update');

    Route::patch('/app/settings/shop/tax', [ShopFinancialSettingsController::class, 'updateTax'])
        ->name('operations.settings.shop.tax.update');
    Route::post('/app/settings/shop/tax/profiles', [ShopFinancialSettingsController::class, 'storeTaxProfile'])
        ->name('operations.settings.shop.tax.profiles.store');
    Route::post('/app/settings/shop/tax/profiles/{profileKey}/components', [ShopFinancialSettingsController::class, 'storeTaxComponent'])
        ->where('profileKey', '[A-Za-z0-9][A-Za-z0-9_-]{0,63}')
        ->name('operations.settings.shop.tax.components.store');
    Route::patch('/app/settings/shop/tax/profiles/{profileKey}/active', [ShopFinancialSettingsController::class, 'updateTaxProfileActive'])
        ->where('profileKey', '[A-Za-z0-9][A-Za-z0-9_-]{0,63}')
        ->name('operations.settings.shop.tax.profiles.active');

    Route::post('/app/settings/shop/tax/jurisdictions', [ShopFinancialSettingsController::class, 'storeTaxJurisdiction'])
        ->name('operations.settings.shop.tax.jurisdictions.store');
    Route::patch('/app/settings/shop/tax/jurisdictions/{jurisdictionId}', [ShopFinancialSettingsController::class, 'updateTaxJurisdiction'])
        ->where('jurisdictionId', '[A-Za-z0-9][A-Za-z0-9_-]{0,63}')
        ->name('operations.settings.shop.tax.jurisdictions.update');
    Route::patch('/app/settings/shop/tax/jurisdictions/{jurisdictionId}/active', [ShopFinancialSettingsController::class, 'deactivateTaxJurisdiction'])
        ->where('jurisdictionId', '[A-Za-z0-9][A-Za-z0-9_-]{0,63}')
        ->name('operations.settings.shop.tax.jurisdictions.active');
    Route::delete('/app/settings/shop/tax/jurisdictions/{jurisdictionId}', [ShopFinancialSettingsController::class, 'destroyTaxJurisdiction'])
        ->where('jurisdictionId', '[A-Za-z0-9][A-Za-z0-9_-]{0,63}')
        ->name('operations.settings.shop.tax.jurisdictions.destroy');

    Route::patch('/app/settings/shop/fees', [ShopFinancialSettingsController::class, 'updateFees'])
        ->name('operations.settings.shop.fees.update');

    Route::patch('/app/settings/shop/deposits', [ShopFinancialSettingsController::class, 'updateDeposits'])
        ->name('operations.settings.shop.deposits.update');

    Route::get('/app/settings/shop/customer-types', [ShopFinancialSettingsController::class, 'showCustomerTypes'])
        ->name('operations.settings.shop.customer-types.show');
    Route::patch('/app/settings/shop/customer-types', [ShopFinancialSettingsController::class, 'updateCustomerTypes'])
        ->name('operations.settings.shop.customer-types.update');
    Route::post('/app/settings/shop/customer-types', [ShopFinancialSettingsController::class, 'storeCustomerType'])
        ->name('operations.settings.shop.customer-types.store');
    Route::patch('/app/settings/shop/customer-types/{classKey}', [ShopFinancialSettingsController::class, 'updateCustomerTypeItem'])
        ->where('classKey', '[A-Za-z][A-Za-z0-9_]{0,47}')
        ->name('operations.settings.shop.customer-types.item.update');
    Route::post('/app/settings/shop/customer-types/{classKey}/archive', [ShopFinancialSettingsController::class, 'archiveCustomerTypeItem'])
        ->where('classKey', '[A-Za-z][A-Za-z0-9_]{0,47}')
        ->name('operations.settings.shop.customer-types.item.archive');
    Route::post('/app/settings/shop/customer-types/{classKey}/restore', [ShopFinancialSettingsController::class, 'restoreCustomerTypeItem'])
        ->where('classKey', '[A-Za-z][A-Za-z0-9_]{0,47}')
        ->name('operations.settings.shop.customer-types.item.restore');
    Route::delete('/app/settings/shop/customer-types/{classKey}', [ShopFinancialSettingsController::class, 'destroyCustomerTypeItem'])
        ->where('classKey', '[A-Za-z][A-Za-z0-9_]{0,47}')
        ->name('operations.settings.shop.customer-types.item.destroy');

    Route::patch('/app/settings/shop/estimates', [ShopOperationsSettingsController::class, 'updateEstimates'])
        ->name('operations.settings.shop.estimates.update');

    Route::patch('/app/settings/shop/payments', [ShopIntegrationSettingsController::class, 'updatePayments'])
        ->name('operations.settings.shop.payments.update');

    Route::patch('/app/settings/shop/card-processor', \App\Ark\Operations\Settings\ShopCardProcessorPreferenceController::class)
        ->name('operations.settings.shop.card-processor.update');

    Route::patch('/app/settings/shop/manual-payment-methods', [ShopFinancialSettingsController::class, 'updateManualPaymentMethods'])
        ->name('operations.settings.shop.manual-payment-methods.update');

    Route::patch('/app/settings/shop/payment-billing-country', [ShopFinancialSettingsController::class, 'updatePaymentBillingCountry'])
        ->name('operations.settings.shop.payment-billing-country.update');

    Route::patch('/app/settings/shop/partstech', [ShopIntegrationSettingsController::class, 'updatePartsTech'])
        ->name('operations.settings.shop.partstech.update');

    Route::patch('/app/settings/shop/repairlink', [ShopIntegrationSettingsController::class, 'updateRepairLink'])
        ->name('operations.settings.shop.repairlink.update');

    Route::patch('/app/settings/shop/nexpart', [ShopIntegrationSettingsController::class, 'updateNexpart'])
        ->name('operations.settings.shop.nexpart.update');

    Route::patch('/app/settings/shop/catalog-links', [ShopIntegrationSettingsController::class, 'updateCatalogLinks'])
        ->name('operations.settings.shop.catalog-links.update');

    Route::patch('/app/settings/shop/email', [ShopIntegrationSettingsController::class, 'updateEmail'])
        ->name('operations.settings.shop.email.update');

    Route::patch('/app/settings/shop/installation-mail', [\App\Ark\Operations\Settings\InstallationMailSettingsController::class, 'update'])
        ->name('operations.settings.shop.installation-mail.update');

    Route::post('/app/settings/shop/installation-mail/test', [\App\Ark\Operations\Settings\InstallationMailSettingsController::class, 'test'])
        ->middleware('throttle:3,1')
        ->name('operations.settings.shop.installation-mail.test');

    Route::patch('/app/settings/shop/installation-mail/inbound', [\App\Ark\Operations\Settings\InstallationMailSettingsController::class, 'updateInbound'])
        ->name('operations.settings.shop.installation-mail.inbound');

    Route::post('/app/settings/shop/ark-cloud/connect', [ShopPlatformSettingsController::class, 'connect'])
        ->name('operations.settings.shop.ark-cloud.connect');

    Route::post('/app/settings/shop/ark-cloud/claim', [ShopPlatformSettingsController::class, 'claim'])
        ->name('operations.settings.shop.ark-cloud.claim');

    Route::post('/app/settings/shop/ark-cloud/disconnect', [ShopPlatformSettingsController::class, 'disconnect'])
        ->name('operations.settings.shop.ark-cloud.disconnect');

    Route::post('/app/settings/shop/ark-cloud/connect-manual', [PlatformConnectController::class, 'startManual'])
        ->name('operations.settings.shop.ark-cloud.connect-manual');

    Route::get('/app/cloud/connecting', [PlatformConnectController::class, 'connecting'])
        ->name('operations.cloud.connecting');

    Route::get('/app/cloud/connecting/poll', [PlatformConnectController::class, 'poll'])
        ->name('operations.cloud.poll');

    Route::post('/app/cloud/connect', [PlatformConnectController::class, 'start'])
        ->name('operations.cloud.connect');

    Route::get('/app/cloud/connect-after-setup', [PlatformConnectController::class, 'startAfterSetup'])
        ->name('operations.cloud.connect-after-setup');

    Route::post('/app/settings/shop/email/ark-mail/enable', [ShopIntegrationSettingsController::class, 'enableArkMail'])
        ->name('operations.settings.shop.email.ark-mail.enable');

    Route::post('/app/settings/shop/email/ark-mail/claim', [ShopIntegrationSettingsController::class, 'claimArkMail'])
        ->name('operations.settings.shop.email.ark-mail.claim');

    Route::post('/app/settings/shop/email/ark-mail/disconnect', [ShopIntegrationSettingsController::class, 'disconnectArkMail'])
        ->name('operations.settings.shop.email.ark-mail.disconnect');

    Route::patch('/app/settings/shop/customer-messaging', [ShopCommunicationsSettingsController::class, 'updateCustomerMessaging'])
        ->name('operations.settings.shop.customer-messaging.update');

    Route::patch('/app/settings/shop/telephony', [ShopCommunicationsSettingsController::class, 'updateTelephony'])
        ->name('operations.settings.shop.telephony.update');

    Route::post('/app/settings/telephony/test-incoming-call', SimulateIncomingCallController::class)
        ->name('operations.settings.telephony.test-incoming-call');

    Route::patch('/app/settings/shop/workflow', [ShopOperationsSettingsController::class, 'updateWorkflow'])
        ->name('operations.settings.shop.workflow.update');

    Route::patch('/app/settings/shop/appointments', [ShopOperationsSettingsController::class, 'updateAppointments'])
        ->name('operations.settings.shop.appointments.update');

    Route::patch('/app/settings/shop/service-operations', [\App\Ark\Operations\Settings\ServiceOperationsSettingsController::class, 'update'])
        ->name('operations.settings.shop.service-operations.update');
    Route::patch('/app/settings/shop/dashboard-schedule', [\App\Ark\Operations\Settings\ServiceOperationsSettingsController::class, 'updateDashboardSchedule'])
        ->name('operations.settings.shop.dashboard-schedule.update');
    Route::post('/app/settings/shop/service-trucks', [\App\Ark\Operations\Settings\ServiceOperationsSettingsController::class, 'storeTruck'])
        ->name('operations.settings.shop.service-trucks.store');
    Route::patch('/app/settings/shop/service-trucks/{truck}', [\App\Ark\Operations\Settings\ServiceOperationsSettingsController::class, 'updateTruck'])
        ->name('operations.settings.shop.service-trucks.update');
    Route::post('/app/settings/shop/schedule-blocks', [\App\Ark\Operations\Settings\ServiceOperationsSettingsController::class, 'storeBlock'])
        ->name('operations.settings.shop.schedule-blocks.store');
    Route::delete('/app/settings/shop/schedule-blocks/{block}', [\App\Ark\Operations\Settings\ServiceOperationsSettingsController::class, 'destroyBlock'])
        ->name('operations.settings.shop.schedule-blocks.destroy');

    Route::get('/app/settings/vendors', [VendorSettingsController::class, 'index'])
        ->name('operations.settings.vendors.index');
    Route::get('/app/settings/vendors/create', [VendorSettingsController::class, 'create'])
        ->name('operations.settings.vendors.create');
    Route::post('/app/settings/vendors', [VendorSettingsController::class, 'store'])
        ->name('operations.settings.vendors.store');
    Route::get('/app/settings/vendors/{vendor}/edit', [VendorSettingsController::class, 'edit'])
        ->name('operations.settings.vendors.edit');
    Route::patch('/app/settings/vendors/{vendor}', [VendorSettingsController::class, 'update'])
        ->name('operations.settings.vendors.update');
    Route::post('/app/settings/vendors/{vendor}/deactivate', [VendorSettingsController::class, 'deactivate'])
        ->name('operations.settings.vendors.deactivate');
    Route::post('/app/settings/vendors/{vendor}/reactivate', [VendorSettingsController::class, 'reactivate'])
        ->name('operations.settings.vendors.reactivate');

    Route::get('/app/settings/booking', [BookingSettingsController::class, 'edit'])
        ->name('operations.settings.booking');
    Route::patch('/app/settings/booking', [BookingSettingsController::class, 'update'])
        ->name('operations.settings.booking.update');
    Route::post('/app/settings/booking/closed-dates', [BookingSettingsController::class, 'storeClosedDate'])
        ->name('operations.settings.booking.closed-dates.store');
    Route::delete('/app/settings/booking/closed-dates/{exception}', [BookingSettingsController::class, 'destroyClosedDate'])
        ->name('operations.settings.booking.closed-dates.destroy');

    Route::post('/app/settings/shop/appointments/bays', StoreScheduleBayController::class)
        ->name('operations.settings.shop.appointments.bays.store');

    Route::patch('/app/settings/shop/appointments/bays/{workstation}', UpdateScheduleBayController::class)
        ->name('operations.settings.shop.appointments.bays.update');

    Route::delete('/app/settings/shop/appointments/bays/{workstation}', RemoveScheduleBayController::class)
        ->name('operations.settings.shop.appointments.bays.destroy');

    Route::get('/app/settings/shop/import/template', [ShopCsvImportController::class, 'template'])
        ->name('operations.settings.shop.import.template');

    Route::post('/app/settings/shop/import/preview', [ShopCsvImportController::class, 'preview'])
        ->name('operations.settings.shop.import.preview');

    Route::post('/app/settings/shop/import', [ShopCsvImportController::class, 'commit'])
        ->name('operations.settings.shop.import.commit');

    Route::post('/app/settings/shop/operational-profile', [ShopOperationsSettingsController::class, 'applyOperationalProfile'])
        ->name('operations.settings.shop.operational-profile.apply');

    Route::patch('/app/settings/shop/job-board-lanes', JobBoardLaneSettingsController::class)
        ->name('operations.settings.shop.job-board-lanes.update');

    Route::patch('/app/settings/shop/status-catalog', RepairOrderStatusCatalogSettingsController::class)
        ->name('operations.settings.shop.status-catalog.update');

    Route::patch('/app/settings/shop/inspection-lifecycle-policy', InspectionLifecyclePolicySettingsController::class)
        ->name('operations.settings.shop.inspection-lifecycle-policy.update');

    Route::patch('/app/settings/shop/inspection-templates', InspectionTemplateSettingsController::class)
        ->name('operations.settings.shop.inspection-templates.update');

    Route::patch('/app/settings/shop/excellence', [ShopOperationsSettingsController::class, 'updateExcellence'])
        ->name('operations.settings.shop.excellence.update');

    Route::patch('/app/settings/shop/printing', [ShopOperationsSettingsController::class, 'updatePrinting'])
        ->name('operations.settings.shop.printing.update');

    Route::patch('/app/settings/shop/overhead', [ShopOperationsSettingsController::class, 'updateOverhead'])
        ->name('operations.settings.shop.overhead.update');

    Route::patch('/app/settings/shop/parts-matrices/{matrixKey}', [ShopFinancialSettingsController::class, 'updatePartsMatrix'])
        ->name('operations.settings.shop.parts-matrices.update');

    Route::post('/app/settings/shop/parts-pricing/preview', [\App\Ark\Operations\Settings\PartsPricingSettingsController::class, 'preview'])
        ->name('operations.settings.shop.parts-pricing.preview');
    Route::post('/app/settings/shop/parts-pricing/part-preview', [\App\Ark\Operations\Settings\PartsPricingSettingsController::class, 'partPreview'])
        ->name('operations.settings.shop.parts-pricing.part-preview');
    Route::post('/app/settings/shop/parts-pricing/classify', [\App\Ark\Operations\Settings\PartsPricingSettingsController::class, 'classifyPreview'])
        ->name('operations.settings.shop.parts-pricing.classify');
    Route::post('/app/settings/shop/parts-pricing/categories/draft', [\App\Ark\Operations\Settings\PartsPricingSettingsController::class, 'saveCategoryDraft'])
        ->name('operations.settings.shop.parts-pricing.categories.draft');
    Route::post('/app/settings/shop/parts-pricing/categories/activate', [\App\Ark\Operations\Settings\PartsPricingSettingsController::class, 'activateCategoryPolicies'])
        ->name('operations.settings.shop.parts-pricing.categories.activate');
    Route::post('/app/settings/shop/parts-pricing/{matrixKey}/draft', [\App\Ark\Operations\Settings\PartsPricingSettingsController::class, 'saveDraft'])
        ->name('operations.settings.shop.parts-pricing.draft');
    Route::post('/app/settings/shop/parts-pricing/{matrixKey}/activate', [\App\Ark\Operations\Settings\PartsPricingSettingsController::class, 'activate'])
        ->name('operations.settings.shop.parts-pricing.activate');
    Route::post('/app/settings/shop/parts-pricing/simulate', [\App\Ark\Operations\Settings\PartsPricingSettingsController::class, 'simulate'])
        ->name('operations.settings.shop.parts-pricing.simulate');
    Route::post('/app/settings/shop/parts-pricing/compare', [\App\Ark\Operations\Settings\PartsPricingSettingsController::class, 'compare'])
        ->name('operations.settings.shop.parts-pricing.compare');
    Route::post('/app/settings/shop/parts-pricing/recommend', [\App\Ark\Operations\Settings\PartsPricingSettingsController::class, 'recommend'])
        ->name('operations.settings.shop.parts-pricing.recommend');

    Route::delete('/app/settings/shop/parts-matrices/{matrixKey}', [ShopFinancialSettingsController::class, 'destroyPartsMatrix'])
        ->name('operations.settings.shop.parts-matrices.destroy');

});
