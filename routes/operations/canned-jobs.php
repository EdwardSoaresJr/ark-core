<?php

use App\Ark\Operations\WorkTemplates\CannedJobBulkCategoryController;
use App\Ark\Operations\WorkTemplates\CannedJobCatalogController;
use App\Ark\Operations\WorkTemplates\CannedJobCategoryController;
use App\Ark\Operations\WorkTemplates\WorkTemplateSettingsController;
use App\Ark\Runtime\Authorization\ArkCapability;
use App\Ark\Runtime\Authorization\CannedJobCatalogAccess;
use Illuminate\Support\Facades\Route;

$browse = 'permission:'.CannedJobCatalogAccess::browseMiddleware();
$create = 'permission:'.ArkCapability::CannedJobsCreate->value;
$manage = 'permission:'.ArkCapability::CannedJobsManage->value;

Route::any('/app/settings/staff/role-defaults', fn () => abort(404));

Route::get('/app/canned-jobs', [CannedJobCatalogController::class, 'index'])
    ->middleware($browse)
    ->name('operations.canned-jobs.index');
Route::get('/app/canned-jobs/create', [CannedJobCatalogController::class, 'create'])
    ->middleware($create)
    ->name('operations.canned-jobs.create');
Route::post('/app/canned-jobs', [WorkTemplateSettingsController::class, 'store'])
    ->middleware($create)
    ->name('operations.canned-jobs.store');
Route::get('/app/canned-jobs/categories', [CannedJobCategoryController::class, 'index'])
    ->middleware($manage)
    ->name('operations.canned-jobs.categories.index');
Route::post('/app/canned-jobs/categories', [CannedJobCategoryController::class, 'store'])
    ->middleware($manage)
    ->name('operations.canned-jobs.categories.store');
Route::patch('/app/canned-jobs/categories/reorder', [CannedJobCategoryController::class, 'reorder'])
    ->middleware($manage)
    ->name('operations.canned-jobs.categories.reorder');
Route::patch('/app/canned-jobs/categories/{category}', [CannedJobCategoryController::class, 'update'])
    ->middleware($manage)
    ->name('operations.canned-jobs.categories.update');
Route::patch('/app/canned-jobs/categories/{category}/archive', [CannedJobCategoryController::class, 'archive'])
    ->middleware($manage)
    ->name('operations.canned-jobs.categories.archive');
Route::patch('/app/canned-jobs/categories/{category}/restore', [CannedJobCategoryController::class, 'restore'])
    ->middleware($manage)
    ->name('operations.canned-jobs.categories.restore');
Route::post('/app/canned-jobs/bulk-category', CannedJobBulkCategoryController::class)
    ->middleware($manage)
    ->name('operations.canned-jobs.bulk-category');
Route::get('/app/canned-jobs/{workTemplate}', [CannedJobCatalogController::class, 'show'])
    ->middleware($browse)
    ->name('operations.canned-jobs.show');
Route::put('/app/canned-jobs/{workTemplate}', [WorkTemplateSettingsController::class, 'update'])
    ->middleware($manage)
    ->name('operations.canned-jobs.update');
Route::post('/app/canned-jobs/{workTemplate}/duplicate', [WorkTemplateSettingsController::class, 'duplicate'])
    ->middleware($create)
    ->name('operations.canned-jobs.duplicate');
Route::patch('/app/canned-jobs/{workTemplate}/retire', [WorkTemplateSettingsController::class, 'retire'])
    ->middleware($manage)
    ->name('operations.canned-jobs.retire');
Route::patch('/app/canned-jobs/{workTemplate}/restore', [WorkTemplateSettingsController::class, 'restore'])
    ->middleware($manage)
    ->name('operations.canned-jobs.restore');

Route::post('/app/settings/shop/work-templates', [WorkTemplateSettingsController::class, 'store'])
    ->middleware($create)
    ->name('operations.settings.shop.work-templates.store');
Route::put('/app/settings/shop/work-templates/{workTemplate}', [WorkTemplateSettingsController::class, 'update'])
    ->middleware($manage)
    ->name('operations.settings.shop.work-templates.update');
Route::post('/app/settings/shop/work-templates/{workTemplate}/duplicate', [WorkTemplateSettingsController::class, 'duplicate'])
    ->middleware($create)
    ->name('operations.settings.shop.work-templates.duplicate');
Route::patch('/app/settings/shop/work-templates/{workTemplate}/retire', [WorkTemplateSettingsController::class, 'retire'])
    ->middleware($manage)
    ->name('operations.settings.shop.work-templates.retire');
Route::patch('/app/settings/shop/work-templates/{workTemplate}/restore', [WorkTemplateSettingsController::class, 'restore'])
    ->middleware($manage)
    ->name('operations.settings.shop.work-templates.restore');
