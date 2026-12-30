<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\BootstrapController;
use App\Http\Controllers\Api\FabaAdjustmentController;
use App\Http\Controllers\Api\FabaApprovalController;
use App\Http\Controllers\Api\FabaMovementApprovalController;
use App\Http\Controllers\Api\FabaOptionsController;
use App\Http\Controllers\Api\FabaProductionController;
use App\Http\Controllers\Api\FabaRecapController;
use App\Http\Controllers\Api\FabaUtilizationController;
use App\Http\Controllers\Api\ProfileController;
use App\Http\Controllers\Api\WasteHaulingController;
use App\Http\Controllers\Api\WasteRecordController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::prefix('auth')->group(function () {
        Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:6,1')->name('api.v1.auth.login');

        Route::middleware(['auth.api'])->group(function () {
            Route::post('/logout', [AuthController::class, 'logout'])->name('api.v1.auth.logout');

            Route::get('/me', [AuthController::class, 'me'])->name('api.v1.auth.me');
        });
    });

    Route::middleware(['auth.api', 'tenant.schema', 'operational.atomic'])->group(function () {

        Route::get('/workday/insights', [\App\Http\Controllers\WasteManagement\WorkdayController::class, 'insights'])->name('api.v1.insights');
        Route::post('/workday/{plan}/handover', [\App\Http\Controllers\WasteManagement\WorkdayController::class, 'handover'])->whereUuid('plan')->name('api.v1.handover');
        Route::get('/waste-records/export/csv', [\App\Http\Controllers\WasteManagement\WasteRecordsController::class, 'exportCsv'])->middleware(['permission:waste_records.view_all|waste_records.view_own', 'permission:b3_reports.export']);
        Route::get('/faba/production/export/csv', [\App\Http\Controllers\WasteManagement\FabaProductionMovementsController::class, 'exportCsv'])->middleware(['permission:faba_production.view', 'permission:faba_reports.export']);
        Route::get('/faba/utilization/export/csv', [\App\Http\Controllers\WasteManagement\FabaUtilizationMovementsController::class, 'exportCsv'])->middleware(['permission:faba_utilization.view', 'permission:faba_reports.export']);
        Route::prefix('hauling-plans')->name('api.v1.hauling-plans.')->group(function () {
            $controller = \App\Http\Controllers\WasteManagement\WasteHaulingPlansController::class;
            Route::get('/', [$controller, 'index'])->middleware('permission:waste_hauling.view_all|waste_hauling.view_own|waste_hauling.approve|waste_hauling.reject')->name('index');
            Route::post('/', [$controller, 'store'])->middleware('permission:hauling_plans.manage')->name('store');
            Route::get('/{wasteHaulingPlan}', [$controller, 'show'])->middleware('permission:waste_hauling.view_all|waste_hauling.view_own|waste_hauling.approve|waste_hauling.reject')->name('show');
            Route::post('/{wasteHaulingPlan}/approve', [$controller, 'approve'])->middleware('permission:waste_hauling.approve')->name('approve');
            Route::post('/{wasteHaulingPlan}/reject', [$controller, 'reject'])->middleware('permission:waste_hauling.reject')->name('reject');
            Route::post('/{wasteHaulingPlan}/schedule', [$controller, 'schedule'])->middleware('permission:hauling_plans.manage|waste_hauling.approve|waste_hauling.reject')->name('schedule');
            Route::post('/{wasteHaulingPlan}/close', [$controller, 'close'])->middleware('permission:waste_hauling.approve')->name('close');
        });

        Route::get('/geo/config', [\App\Http\Controllers\WasteManagement\GeoController::class, 'config']);
        Route::post('/geo/{event}/{reference}', [\App\Http\Controllers\WasteManagement\GeoController::class, 'apiStore']);
        Route::get('/geo/photo/{tag}', [\App\Http\Controllers\WasteManagement\GeoController::class, 'apiPhoto'])->whereNumber('tag');
        Route::get('/users', [\App\Http\Controllers\Api\MobileReferenceController::class, 'users']);
        Route::get('/users/{id}', [\App\Http\Controllers\Api\MobileReferenceController::class, 'user']);
        Route::get('/roles', [\App\Http\Controllers\Api\MobileReferenceController::class, 'roles']);
        Route::get('/roles/{id}', [\App\Http\Controllers\Api\MobileReferenceController::class, 'role']);
        Route::get('/faba/reports/{report}.{format}', [\App\Http\Controllers\Api\MobileReportsController::class, 'report']);
        Route::get('/faba/utilization/{utilization}/attachment', [\App\Http\Controllers\Api\MobileReportsController::class, 'attachment']);
        Route::get('/master-data/categories', [\App\Http\Controllers\Api\MobileWasteCategoryController::class, 'index'])->middleware('permission:waste_categories.view');
        Route::post('/master-data/categories', [\App\Http\Controllers\Api\MobileWasteCategoryController::class, 'store'])->middleware('permission:waste_categories.create');
        Route::get('/master-data/categories/{category}', [\App\Http\Controllers\Api\MobileWasteCategoryController::class, 'show'])->middleware('permission:waste_categories.view');
        Route::put('/master-data/categories/{category}', [\App\Http\Controllers\Api\MobileWasteCategoryController::class, 'update'])->middleware('permission:waste_categories.edit');
        Route::get('/master-data/characteristics', [\App\Http\Controllers\Api\MobileWasteCharacteristicController::class, 'index'])->middleware('permission:waste_characteristics.view');
        Route::post('/master-data/characteristics', [\App\Http\Controllers\Api\MobileWasteCharacteristicController::class, 'store'])->middleware('permission:waste_characteristics.create');
        Route::get('/master-data/characteristics/{characteristic}', [\App\Http\Controllers\Api\MobileWasteCharacteristicController::class, 'show'])->middleware('permission:waste_characteristics.view');
        Route::put('/master-data/characteristics/{characteristic}', [\App\Http\Controllers\Api\MobileWasteCharacteristicController::class, 'update'])->middleware('permission:waste_characteristics.edit');
        Route::get('/master-data/types', [\App\Http\Controllers\Api\MobileWasteTypeController::class, 'index'])->middleware('permission:waste_types.view');
        Route::post('/master-data/types', [\App\Http\Controllers\Api\MobileWasteTypeController::class, 'store'])->middleware('permission:waste_types.create');
        Route::get('/master-data/types/{wasteType}', [\App\Http\Controllers\Api\MobileWasteTypeController::class, 'show'])->middleware('permission:waste_types.view');
        Route::put('/master-data/types/{wasteType}', [\App\Http\Controllers\Api\MobileWasteTypeController::class, 'update'])->middleware('permission:waste_types.edit');
        Route::get('/master-data/vendors', [\App\Http\Controllers\Api\MobileVendorController::class, 'index'])->middleware('permission:vendors.view');
        Route::post('/master-data/vendors', [\App\Http\Controllers\Api\MobileVendorController::class, 'store'])->middleware('permission:vendors.create');
        Route::get('/master-data/vendors/{vendor}', [\App\Http\Controllers\Api\MobileVendorController::class, 'show'])->middleware('permission:vendors.view');
        Route::put('/master-data/vendors/{vendor}', [\App\Http\Controllers\Api\MobileVendorController::class, 'update'])->middleware('permission:vendors.edit');

        Route::get('/me', [BootstrapController::class, 'me'])->name('api.v1.me');
        Route::get('/mobile/operations', [\App\Http\Controllers\Api\MobileOperationsController::class, 'summary']);
        Route::get('/mobile/plan-candidates', [\App\Http\Controllers\Api\MobileOperationsController::class, 'candidates']);
        Route::get('/dashboard', [BootstrapController::class, 'dashboard'])->name('api.v1.dashboard');
        Route::get('/lookups', [BootstrapController::class, 'lookups'])->name('api.v1.lookups');

        Route::prefix('profile')->group(function () {
            Route::get('/', [ProfileController::class, 'show'])->name('api.v1.profile.show');
            Route::patch('/', [ProfileController::class, 'update'])->name('api.v1.profile.update');
            Route::put('/password', [ProfileController::class, 'updatePassword'])->name('api.v1.profile.password.update');
        });

        Route::prefix('waste-records')->group(function () {
            Route::get('/', [WasteRecordController::class, 'index'])->name('api.v1.waste-records.index');
            Route::post('/', [WasteRecordController::class, 'store'])->name('api.v1.waste-records.store');
            Route::get('/pending-approval', [WasteRecordController::class, 'pendingApproval'])->name('api.v1.waste-records.pending-approval');
            Route::get('/{wasteRecord}', [WasteRecordController::class, 'show'])->name('api.v1.waste-records.show');
            Route::put('/{wasteRecord}', [WasteRecordController::class, 'update'])->name('api.v1.waste-records.update');
            Route::delete('/{wasteRecord}', [WasteRecordController::class, 'destroy'])->name('api.v1.waste-records.destroy');
            Route::post('/{wasteRecord}/submit', [WasteRecordController::class, 'submit'])->name('api.v1.waste-records.submit');
            Route::post('/{wasteRecord}/approve', [WasteRecordController::class, 'approve'])->name('api.v1.waste-records.approve');
            Route::post('/{wasteRecord}/reject', [WasteRecordController::class, 'reject'])->name('api.v1.waste-records.reject');
            Route::post('/{wasteRecord}/return-to-draft', [WasteRecordController::class, 'returnToDraft'])->name('api.v1.waste-records.return-to-draft');
        });

        Route::prefix('waste-haulings')->group(function () {
            Route::get('/{wasteHauling}/attachment', [WasteHaulingController::class, 'attachment'])->name('api.v1.waste-haulings.attachment');
            Route::get('/', [WasteHaulingController::class, 'index'])->name('api.v1.waste-haulings.index');
            Route::post('/', [WasteHaulingController::class, 'store'])->name('api.v1.waste-haulings.store');
            Route::get('/pending-approval', [WasteHaulingController::class, 'pendingApproval'])->name('api.v1.waste-haulings.pending-approval');
            Route::get('/history/{wasteRecord}', [WasteHaulingController::class, 'history'])->name('api.v1.waste-haulings.history');
            Route::get('/{wasteHauling}', [WasteHaulingController::class, 'show'])->name('api.v1.waste-haulings.show');
            Route::post('/{wasteHauling}/approve', [WasteHaulingController::class, 'approve'])->name('api.v1.waste-haulings.approve');
            Route::post('/{wasteHauling}/reject', [WasteHaulingController::class, 'reject'])->name('api.v1.waste-haulings.reject');
            Route::post('/{wasteHauling}/cancel', [WasteHaulingController::class, 'cancel'])->name('api.v1.waste-haulings.cancel');
        });

        Route::prefix('faba')->group(function () {
            Route::get('/options', FabaOptionsController::class)->name('api.v1.faba.lookups');
            Route::get('/dashboard', [FabaRecapController::class, 'dashboard'])->name('api.v1.faba.dashboard');

            Route::prefix('production')->group(function () {
                Route::get('/', [FabaProductionController::class, 'index'])->name('api.v1.faba.production.index');
                Route::post('/', [FabaProductionController::class, 'store'])->name('api.v1.faba.production.store');
                Route::get('/{production}', [FabaProductionController::class, 'show'])->name('api.v1.faba.production.show');
                Route::put('/{production}', [FabaProductionController::class, 'update'])->name('api.v1.faba.production.update');
                Route::delete('/{production}', [FabaProductionController::class, 'destroy'])->name('api.v1.faba.production.destroy');
            });

            Route::prefix('utilization')->group(function () {
                Route::get('/', [FabaUtilizationController::class, 'index'])->name('api.v1.faba.utilization.index');
                Route::post('/', [FabaUtilizationController::class, 'store'])->name('api.v1.faba.utilization.store');
                Route::get('/{utilization}', [FabaUtilizationController::class, 'show'])->name('api.v1.faba.utilization.show');
                Route::put('/{utilization}', [FabaUtilizationController::class, 'update'])->name('api.v1.faba.utilization.update');
                Route::delete('/{utilization}', [FabaUtilizationController::class, 'destroy'])->name('api.v1.faba.utilization.destroy');
            });

            Route::prefix('adjustments')->group(function () {
                Route::get('/', [FabaAdjustmentController::class, 'index'])->name('api.v1.faba.adjustments.index');
                Route::post('/', [FabaAdjustmentController::class, 'store'])->name('api.v1.faba.adjustments.store');
                Route::get('/{adjustment}', [FabaAdjustmentController::class, 'show'])->name('api.v1.faba.adjustments.show');
                Route::put('/{adjustment}', [FabaAdjustmentController::class, 'update'])->name('api.v1.faba.adjustments.update');
                Route::delete('/{adjustment}', [FabaAdjustmentController::class, 'destroy'])->name('api.v1.faba.adjustments.destroy');
            });

            Route::prefix('recaps')->group(function () {
                Route::get('/monthly', [FabaRecapController::class, 'monthly'])->name('api.v1.faba.recaps.monthly');
                Route::get('/yearly', [FabaRecapController::class, 'yearly'])->name('api.v1.faba.recaps.yearly');
                Route::get('/vendors', [FabaRecapController::class, 'vendors'])->name('api.v1.faba.recaps.vendors');
                Route::get('/balance', [FabaRecapController::class, 'balance'])->name('api.v1.faba.recaps.balance');
                Route::get('/stock-card', [FabaRecapController::class, 'stockCard'])->name('api.v1.faba.recaps.stock-card');
                Route::post('/opening-balance', [FabaRecapController::class, 'storeOpeningBalance'])->name('api.v1.faba.recaps.opening-balance.store');
                Route::post('/tps-capacity', [FabaRecapController::class, 'storeTpsCapacity'])->name('api.v1.faba.recaps.tps-capacity.store');
            });

            Route::prefix('approvals')->group(function () {
                Route::get('/', [FabaApprovalController::class, 'index'])->name('api.v1.faba.approvals.index');
                Route::get('/history', [FabaApprovalController::class, 'history'])->name('api.v1.faba.approvals.history');
                Route::post('/submit', [FabaApprovalController::class, 'submit'])->name('api.v1.faba.approvals.submit');
                Route::get('/{year}/{month}', [FabaApprovalController::class, 'review'])->name('api.v1.faba.approvals.review');
                Route::post('/{year}/{month}/approve', [FabaApprovalController::class, 'approve'])->name('api.v1.faba.approvals.approve');
                Route::post('/{year}/{month}/reject', [FabaApprovalController::class, 'reject'])->name('api.v1.faba.approvals.reject');
                Route::post('/{year}/{month}/reopen', [FabaApprovalController::class, 'reopen'])->name('api.v1.faba.approvals.reopen');
            });

            Route::prefix('movements')->group(function () {
                Route::get('/pending-approval', [FabaMovementApprovalController::class, 'pending'])->name('api.v1.faba.movements.pending-approval');
                Route::post('/{movement}/approve', [FabaMovementApprovalController::class, 'approve'])->name('api.v1.faba.movements.approve');
                Route::post('/{movement}/reject', [FabaMovementApprovalController::class, 'reject'])->name('api.v1.faba.movements.reject');
            });
        });
    });
});
