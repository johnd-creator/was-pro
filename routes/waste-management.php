<?php

use App\Http\Controllers\WasteManagement\DashboardController;
use App\Http\Controllers\WasteManagement\FabaAdjustmentsController;
use App\Http\Controllers\WasteManagement\FabaDashboardController;
use App\Http\Controllers\WasteManagement\FabaMonthlyApprovalsController;
use App\Http\Controllers\WasteManagement\FabaMovementApprovalsController;
use App\Http\Controllers\WasteManagement\FabaProductionMovementsController;
use App\Http\Controllers\WasteManagement\FabaRecapsController;
use App\Http\Controllers\WasteManagement\FabaReportsController;
use App\Http\Controllers\WasteManagement\FabaUtilizationMovementsController;
use App\Http\Controllers\WasteManagement\MasterData\CategoriesController;
use App\Http\Controllers\WasteManagement\MasterData\CharacteristicsController;
use App\Http\Controllers\WasteManagement\MasterData\TypesController;
use App\Http\Controllers\WasteManagement\MasterData\VendorsController;
use App\Http\Controllers\WasteManagement\WasteBalanceController;
use App\Http\Controllers\WasteManagement\WasteHaulingsController;
use App\Http\Controllers\WasteManagement\WasteRecordsController;
use Illuminate\Support\Facades\Route;

// Waste Management Routes
Route::middleware(['auth', 'verified'])->prefix('waste-management')->name('waste-management.')->group(function () {

    Route::get('/master-data', [\App\Http\Controllers\WasteManagement\WorkdayController::class, 'readiness'])->middleware('permission:waste_types.view')->name('readiness');
    Route::get('/workday/insights', [\App\Http\Controllers\WasteManagement\WorkdayController::class, 'insights'])->name('insights');
    Route::post('/workday/{plan}/handover', [\App\Http\Controllers\WasteManagement\WorkdayController::class, 'handover'])->whereUuid('plan')->name('handover');
    Route::get('/geo/settings', [\App\Http\Controllers\WasteManagement\GeoController::class, 'settings'])->name('geo.settings');
    Route::put('/geo/settings', [\App\Http\Controllers\WasteManagement\GeoController::class, 'save'])->name('geo.save');
    Route::post('/geo/{event}/{reference}', [\App\Http\Controllers\WasteManagement\GeoController::class, 'store'])->name('geo.store');
    Route::get('/geo/photo/{tag}', [\App\Http\Controllers\WasteManagement\GeoController::class, 'photo'])->whereNumber('tag')->name('geo.photo');
    Route::get('/notifications', [\App\Http\Controllers\WasteManagement\OperationalInboxController::class, 'index'])->name('notifications.index');
    Route::patch('/notifications/{notification}', [\App\Http\Controllers\WasteManagement\OperationalInboxController::class, 'update'])->name('notifications.update');

    // AK-03: team directory and assisted password recovery, local organization only.
    Route::get('/team', [\App\Http\Controllers\WasteManagement\TeamDirectoryController::class, 'index'])->middleware('permission:team.view')->name('team.index');
    Route::post('/team/{user}/send-password-reset', [\App\Http\Controllers\WasteManagement\TeamDirectoryController::class, 'sendReset'])
        ->middleware('permission:users.send_password_reset')->name('team.send-password-reset');

    Route::prefix('master-data/faba/{kind}')->whereIn('kind', ['destinations', 'purposes'])->name('master-data.faba.')->group(function () {
        Route::get('/', [\App\Http\Controllers\WasteManagement\MasterData\FabaMastersController::class, 'index'])->middleware('permission:faba_master.view')->name('index');
        Route::post('/', [\App\Http\Controllers\WasteManagement\MasterData\FabaMastersController::class, 'store'])->middleware('permission:faba_master.create')->name('store');
        Route::put('/{record}', [\App\Http\Controllers\WasteManagement\MasterData\FabaMastersController::class, 'update'])->middleware('permission:faba_master.edit')->name('update');
    });

    Route::get('/audit', [\App\Http\Controllers\WasteManagement\OperationalAuditController::class, 'index'])->middleware('permission:operational_audit.view')->name('audit.index');

    // B3 analytics (AK-02): analytics, reports, balance and exports are separated
    // from record visibility. Exports require both the read and the export right.
    Route::middleware(['permission:b3_dashboard.view'])->group(function () {
        Route::get('/b3/dashboard', [\App\Http\Controllers\WasteManagement\B3DashboardController::class, 'index'])->name('b3.dashboard');
    });
    Route::middleware(['permission:b3_reports.view'])->group(function () {
        Route::get('/reports', [\App\Http\Controllers\WasteManagement\WasteReportsController::class, 'index'])->name('reports.index');
        Route::middleware(['permission:b3_reports.export'])->group(function () {
            Route::get('/reports/balance.xlsx', [\App\Http\Controllers\WasteManagement\WasteReportsController::class, 'balanceXlsx'])->name('reports.balance.xlsx');
            Route::get('/reports/balance.pdf', [\App\Http\Controllers\WasteManagement\WasteReportsController::class, 'balancePdf'])->name('reports.balance.pdf');
            Route::get('/reports/storage.xlsx', [\App\Http\Controllers\WasteManagement\WasteReportsController::class, 'storageXlsx'])->name('reports.storage.xlsx');
            Route::get('/reports/storage.pdf', [\App\Http\Controllers\WasteManagement\WasteReportsController::class, 'storagePdf'])->name('reports.storage.pdf');
        });
    });
    Route::middleware(['permission:b3_balance.view'])->group(function () {
        Route::get('/balance', [WasteBalanceController::class, 'index'])->name('balance.index');
        Route::middleware(['permission:b3_reports.export'])->group(function () {
            Route::get('/balance/export/csv', [WasteBalanceController::class, 'exportCsv'])->name('balance.export.csv');
        });
    });
    // Dashboard
    Route::middleware(['permission:dashboard.view'])
        ->get('/dashboard', [DashboardController::class, 'index'])
        ->name('dashboard');

    Route::prefix('faba')->name('faba.')->group(function () {
        Route::middleware(['permission:faba_dashboard.view'])
            ->get('/dashboard', [FabaDashboardController::class, 'index'])
            ->name('dashboard');

        Route::prefix('production')->name('production.')->group(function () {
            Route::middleware(['permission:faba_production.view'])
                ->get('/', [FabaProductionMovementsController::class, 'index'])
                ->name('index');
            Route::middleware(['permission:faba_production.create'])
                ->get('/create', [FabaProductionMovementsController::class, 'create'])
                ->name('create');
            Route::middleware(['permission:faba_production.create'])
                ->post('/', [FabaProductionMovementsController::class, 'store'])
                ->name('store');
            Route::middleware(['permission:faba_production.view', 'permission:faba_reports.export'])
                ->get('/export/csv', [FabaProductionMovementsController::class, 'exportCsv'])
                ->name('export.csv');
            Route::middleware(['permission:faba_production.view'])
                ->get('/{production}', [FabaProductionMovementsController::class, 'show'])
                ->name('show');
            Route::middleware(['permission:faba_production.edit'])
                ->get('/{production}/edit', [FabaProductionMovementsController::class, 'edit'])
                ->name('edit');
            Route::middleware(['permission:faba_production.edit'])
                ->put('/{production}', [FabaProductionMovementsController::class, 'update'])
                ->name('update');
            Route::middleware(['permission:faba_production.delete'])
                ->delete('/{production}', [FabaProductionMovementsController::class, 'destroy'])
                ->name('destroy');
        });

        Route::prefix('utilization')->name('utilization.')->group(function () {
            Route::middleware(['permission:faba_utilization.view'])
                ->get('/', [FabaUtilizationMovementsController::class, 'index'])
                ->name('index');
            Route::middleware(['permission:faba_utilization.create'])
                ->get('/create', [FabaUtilizationMovementsController::class, 'create'])
                ->name('create');
            Route::middleware(['permission:faba_utilization.create'])
                ->post('/', [FabaUtilizationMovementsController::class, 'store'])
                ->name('store');
            Route::middleware(['permission:faba_utilization.view', 'permission:faba_reports.export'])
                ->get('/export/csv', [FabaUtilizationMovementsController::class, 'exportCsv'])
                ->name('export.csv');
            Route::middleware(['permission:faba_utilization.view'])
                ->get('/{utilization}', [FabaUtilizationMovementsController::class, 'show'])
                ->name('show');
            Route::middleware(['permission:faba_utilization.edit'])
                ->get('/{utilization}/edit', [FabaUtilizationMovementsController::class, 'edit'])
                ->name('edit');
            Route::middleware(['permission:faba_utilization.edit'])
                ->put('/{utilization}', [FabaUtilizationMovementsController::class, 'update'])
                ->name('update');
            Route::middleware(['permission:faba_utilization.delete'])
                ->delete('/{utilization}', [FabaUtilizationMovementsController::class, 'destroy'])
                ->name('destroy');
        });

        Route::prefix('adjustments')->name('adjustments.')->group(function () {
            Route::middleware(['permission:faba_adjustments.view'])
                ->get('/', [FabaAdjustmentsController::class, 'index'])
                ->name('index');
            Route::middleware(['permission:faba_adjustments.create'])
                ->get('/create', [FabaAdjustmentsController::class, 'create'])
                ->name('create');
            Route::middleware(['permission:faba_adjustments.create'])
                ->post('/', [FabaAdjustmentsController::class, 'store'])
                ->name('store');
            Route::middleware(['permission:faba_adjustments.view'])
                ->get('/{adjustment}', [FabaAdjustmentsController::class, 'show'])
                ->name('show');
            Route::middleware(['permission:faba_adjustments.edit'])
                ->get('/{adjustment}/edit', [FabaAdjustmentsController::class, 'edit'])
                ->name('edit');
            Route::middleware(['permission:faba_adjustments.edit'])
                ->put('/{adjustment}', [FabaAdjustmentsController::class, 'update'])
                ->name('update');
            Route::middleware(['permission:faba_adjustments.delete'])
                ->delete('/{adjustment}', [FabaAdjustmentsController::class, 'destroy'])
                ->name('destroy');
        });

        Route::prefix('recaps')->name('recaps.')->group(function () {
            Route::middleware(['permission:faba_recaps.view'])
                ->get('/monthly', [FabaRecapsController::class, 'monthly'])
                ->name('monthly');
            Route::middleware(['permission:faba_recaps.view'])
                ->get('/yearly', [FabaRecapsController::class, 'yearly'])
                ->name('yearly');
            Route::middleware(['permission:faba_recaps.view'])
                ->get('/vendors', [FabaRecapsController::class, 'vendors'])
                ->name('vendors');
            Route::middleware(['permission:faba_recaps.view'])
                ->get('/balance', [FabaRecapsController::class, 'balance'])
                ->name('balance');
            Route::middleware(['permission:faba_recaps.view'])
                ->get('/stock-card', [FabaRecapsController::class, 'stockCard'])
                ->name('stockCard');
            Route::middleware(['permission:faba_opening_balance.manage'])
                ->post('/opening-balance', [FabaRecapsController::class, 'storeOpeningBalance'])
                ->name('openingBalance.store');
            Route::middleware(['permission:faba_opening_balance.manage'])
                ->post('/tps-capacity', [FabaRecapsController::class, 'storeTpsCapacity'])
                ->name('tpsCapacity.store');
        });

        Route::prefix('approvals')->name('approvals.')->group(function () {
            Route::middleware(['permission:faba_approvals.view'])
                ->get('/', [FabaMonthlyApprovalsController::class, 'index'])
                ->name('index');
            Route::middleware(['permission:faba_approvals.view'])
                ->get('/history', [FabaMonthlyApprovalsController::class, 'history'])
                ->name('history');
            Route::middleware(['permission:faba_approvals.view'])
                ->get('/{year}/{month}', [FabaMonthlyApprovalsController::class, 'review'])
                ->name('review');
            Route::middleware(['permission:faba_approvals.submit'])
                ->post('/submit', [FabaMonthlyApprovalsController::class, 'submit'])
                ->name('submit');
            Route::middleware(['permission:faba_approvals.approve'])
                ->post('/{year}/{month}/approve', [FabaMonthlyApprovalsController::class, 'approve'])
                ->name('approve');
            Route::middleware(['permission:faba_approvals.reject'])
                ->post('/{year}/{month}/reject', [FabaMonthlyApprovalsController::class, 'reject'])
                ->name('reject');
            Route::middleware(['permission:faba_approvals.reopen'])
                ->post('/{year}/{month}/reopen', [FabaMonthlyApprovalsController::class, 'reopen'])
                ->name('reopen');
        });

        Route::prefix('movements')->name('movements.')->group(function () {
            Route::middleware(['permission:faba_approvals.approve'])
                ->post('/{movement}/approve', [FabaMovementApprovalsController::class, 'approve'])
                ->name('approve');
            Route::middleware(['permission:faba_approvals.reject'])
                ->post('/{movement}/reject', [FabaMovementApprovalsController::class, 'reject'])
                ->name('reject');
        });

        Route::prefix('reports')->name('reports.')->group(function () {
            Route::middleware(['permission:faba_reports.export'])
                ->get('/', [FabaReportsController::class, 'index'])
                ->name('index');
            Route::middleware(['permission:faba_reports.export'])
                ->get('/monthly.xlsx', [FabaReportsController::class, 'monthlyXlsx'])
                ->name('monthly.xlsx');
            Route::middleware(['permission:faba_reports.export'])
                ->get('/monthly.pdf', [FabaReportsController::class, 'monthlyPdf'])
                ->name('monthly.pdf');
            Route::middleware(['permission:faba_reports.export'])
                ->get('/yearly.xlsx', [FabaReportsController::class, 'yearlyXlsx'])
                ->name('yearly.xlsx');
            Route::middleware(['permission:faba_reports.export'])
                ->get('/yearly.pdf', [FabaReportsController::class, 'yearlyPdf'])
                ->name('yearly.pdf');
            Route::middleware(['permission:faba_reports.export'])
                ->get('/vendors.xlsx', [FabaReportsController::class, 'vendorsXlsx'])
                ->name('vendors.xlsx');
            Route::middleware(['permission:faba_reports.export'])
                ->get('/vendors.pdf', [FabaReportsController::class, 'vendorsPdf'])
                ->name('vendors.pdf');
            Route::middleware(['permission:faba_reports.export'])
                ->get('/internal-destinations.xlsx', [FabaReportsController::class, 'internalDestinationsXlsx'])
                ->name('internal-destinations.xlsx');
            Route::middleware(['permission:faba_reports.export'])
                ->get('/internal-destinations.pdf', [FabaReportsController::class, 'internalDestinationsPdf'])
                ->name('internal-destinations.pdf');
            Route::middleware(['permission:faba_reports.export'])
                ->get('/purposes.xlsx', [FabaReportsController::class, 'purposesXlsx'])
                ->name('purposes.xlsx');
            Route::middleware(['permission:faba_reports.export'])
                ->get('/purposes.pdf', [FabaReportsController::class, 'purposesPdf'])
                ->name('purposes.pdf');
            Route::middleware(['permission:faba_reports.export'])
                ->get('/stock-card.xlsx', [FabaReportsController::class, 'stockCardXlsx'])
                ->name('stock-card.xlsx');
            Route::middleware(['permission:faba_reports.export'])
                ->get('/stock-card.pdf', [FabaReportsController::class, 'stockCardPdf'])
                ->name('stock-card.pdf');
            Route::middleware(['permission:faba_reports.export'])
                ->get('/anomalies.xlsx', [FabaReportsController::class, 'anomaliesXlsx'])
                ->name('anomalies.xlsx');
            Route::middleware(['permission:faba_reports.export'])
                ->get('/anomalies.pdf', [FabaReportsController::class, 'anomaliesPdf'])
                ->name('anomalies.pdf');
            Route::middleware(['permission:faba_reports.export'])
                ->get('/analysis-matrix.xlsx', [FabaReportsController::class, 'analysisMatrixXlsx'])
                ->name('analysis-matrix.xlsx');
            Route::middleware(['permission:faba_reports.export'])
                ->get('/analysis-matrix.pdf', [FabaReportsController::class, 'analysisMatrixPdf'])
                ->name('analysis-matrix.pdf');
        });
    });

    // Master Data Routes
    Route::prefix('master-data')->name('master-data.')->group(function () {
        Route::middleware(['permission:waste_sources.view'])->get('/sources', [\App\Http\Controllers\WasteManagement\MasterData\SourcesController::class, 'index'])->name('sources.index');
        Route::middleware(['permission:waste_sources.create'])->post('/sources', [\App\Http\Controllers\WasteManagement\MasterData\SourcesController::class, 'store'])->name('sources.store');
        Route::middleware(['permission:waste_sources.edit'])->put('/sources/{source}', [\App\Http\Controllers\WasteManagement\MasterData\SourcesController::class, 'update'])->name('sources.update');
        // Categories
        Route::middleware(['permission:waste_categories.view'])
            ->get('/categories', [CategoriesController::class, 'index'])
            ->name('categories.index');

        Route::middleware(['permission:waste_categories.create'])
            ->post('/categories', [CategoriesController::class, 'store'])
            ->name('categories.store');

        Route::middleware(['permission:waste_categories.edit'])
            ->put('/categories/{category}', [CategoriesController::class, 'update'])
            ->name('categories.update');

        Route::middleware(['permission:waste_categories.delete'])
            ->delete('/categories/{category}', [CategoriesController::class, 'destroy'])
            ->name('categories.destroy');

        // Characteristics
        Route::middleware(['permission:waste_characteristics.view'])
            ->get('/characteristics', [CharacteristicsController::class, 'index'])
            ->name('characteristics.index');

        Route::middleware(['permission:waste_characteristics.create'])
            ->post('/characteristics', [CharacteristicsController::class, 'store'])
            ->name('characteristics.store');

        Route::middleware(['permission:waste_characteristics.edit'])
            ->put('/characteristics/{characteristic}', [CharacteristicsController::class, 'update'])
            ->name('characteristics.update');

        Route::middleware(['permission:waste_characteristics.delete'])
            ->delete('/characteristics/{characteristic}', [CharacteristicsController::class, 'destroy'])
            ->name('characteristics.destroy');

        // Waste Types
        Route::middleware(['permission:waste_types.view'])
            ->get('/types', [TypesController::class, 'index'])
            ->name('types.index');

        Route::middleware(['permission:waste_types.create'])
            ->post('/types', [TypesController::class, 'store'])
            ->name('types.store');

        Route::middleware(['permission:waste_types.edit'])
            ->put('/types/{wasteType}', [TypesController::class, 'update'])
            ->name('types.update');

        Route::middleware(['permission:waste_types.delete'])
            ->delete('/types/{wasteType}', [TypesController::class, 'destroy'])
            ->name('types.destroy');

        Route::post('/vendor-agreements', [\App\Http\Controllers\WasteManagement\MasterData\VendorAgreementsController::class, 'store'])->middleware('permission:vendors.create')->name('vendor-agreements.store');
        Route::put('/vendor-agreements/{agreement}', [\App\Http\Controllers\WasteManagement\MasterData\VendorAgreementsController::class, 'update'])->middleware('permission:vendors.edit')->name('vendor-agreements.update');

        // Vendors
        Route::middleware(['permission:vendors.view'])
            ->get('/vendors', [VendorsController::class, 'index'])
            ->name('vendors.index');

        Route::middleware(['permission:vendors.create'])
            ->post('/vendors', [VendorsController::class, 'store'])
            ->name('vendors.store');

        Route::middleware(['permission:vendors.edit'])
            ->put('/vendors/{vendor}', [VendorsController::class, 'update'])
            ->name('vendors.update');

        Route::middleware(['permission:vendors.delete'])
            ->delete('/vendors/{vendor}', [VendorsController::class, 'destroy'])
            ->name('vendors.destroy');
    });

    // Waste Records Routes
    Route::prefix('records')->name('records.')->group(function () {
        // Index
        Route::middleware(['permission:waste_records.view_all|waste_records.view_own'])
            ->get('/', [WasteRecordsController::class, 'index'])
            ->name('index');

        // Create
        Route::middleware(['permission:waste_records.create'])
            ->get('/create', [WasteRecordsController::class, 'create'])
            ->name('create');

        Route::middleware(['permission:waste_records.create'])
            ->post('/', [WasteRecordsController::class, 'store'])
            ->name('store');

        // Pending Approval
        Route::middleware(['permission:waste_records.approve|waste_records.reject'])
            ->get('/pending-approval', [WasteRecordsController::class, 'pendingApproval'])
            ->name('pending-approval');

        // Export (AK-02: read scope plus explicit export right)
        Route::middleware(['permission:waste_records.view_all|waste_records.view_own', 'permission:b3_reports.export'])
            ->get('/export/csv', [WasteRecordsController::class, 'exportCsv'])
            ->name('export.csv');

        // Show
        Route::middleware(['permission:waste_records.view_all|waste_records.view_own'])
            ->get('/{wasteRecord}', [WasteRecordsController::class, 'show'])
            ->name('show');

        // Edit
        Route::middleware(['permission:waste_records.edit_own|waste_records.edit_all'])
            ->get('/{wasteRecord}/edit', [WasteRecordsController::class, 'edit'])
            ->name('edit');

        Route::middleware(['permission:waste_records.edit_own|waste_records.edit_all'])
            ->put('/{wasteRecord}', [WasteRecordsController::class, 'update'])
            ->name('update');

        // Delete
        Route::middleware(['permission:waste_records.delete'])
            ->delete('/{wasteRecord}', [WasteRecordsController::class, 'destroy'])
            ->name('destroy');

        // Workflow Actions
        Route::middleware(['permission:waste_records.submit'])
            ->post('/{wasteRecord}/submit', [WasteRecordsController::class, 'submit'])
            ->name('submit');

        Route::middleware(['permission:waste_records.approve'])
            ->post('/{wasteRecord}/approve', [WasteRecordsController::class, 'approve'])
            ->name('approve');

        Route::middleware(['permission:waste_records.reject'])
            ->post('/{wasteRecord}/reject', [WasteRecordsController::class, 'reject'])
            ->name('reject');

        Route::middleware(['permission:waste_records.submit'])
            ->post('/{wasteRecord}/return-to-draft', [WasteRecordsController::class, 'returnToDraft'])
            ->name('return-to-draft');
    });

    Route::prefix('hauling-plans')->name('hauling-plans.')->group(function () {
        $controller = \App\Http\Controllers\WasteManagement\WasteHaulingPlansController::class;
        Route::get('/', [$controller, 'index'])->middleware('permission:waste_hauling.view_all|waste_hauling.view_own|waste_hauling.approve|waste_hauling.reject')->name('index');
        Route::post('/', [$controller, 'store'])->middleware('permission:hauling_plans.manage')->name('store');
        Route::get('/{wasteHaulingPlan}', [$controller, 'show'])->middleware('permission:waste_hauling.view_all|waste_hauling.view_own|waste_hauling.approve|waste_hauling.reject')->name('show');
        Route::post('/{wasteHaulingPlan}/approve', [$controller, 'approve'])->middleware('permission:waste_hauling.approve')->name('approve');
        Route::post('/{wasteHaulingPlan}/reject', [$controller, 'reject'])->middleware('permission:waste_hauling.reject')->name('reject');
        Route::post('/{wasteHaulingPlan}/schedule', [$controller, 'schedule'])->middleware('permission:waste_hauling.submit|waste_hauling.approve|waste_hauling.reject')->name('schedule');
        Route::post('/{wasteHaulingPlan}/close', [$controller, 'close'])->middleware('permission:waste_hauling.approve')->name('close');
    });

    Route::prefix('haulings')->name('haulings.')->group(function () {
        Route::middleware(['permission:waste_hauling.view_all|waste_hauling.view_own|waste_hauling.approve|waste_hauling.reject'])
            ->get('/{wasteHauling}/attachment', [WasteHaulingsController::class, 'attachment'])->name('attachment');
        Route::middleware(['permission:waste_hauling.view_all|waste_hauling.view_own'])
            ->get('/', [WasteHaulingsController::class, 'index'])
            ->name('index');

        Route::middleware(['permission:waste_hauling.create'])
            ->get('/create', [WasteHaulingsController::class, 'create'])
            ->name('create');

        Route::middleware(['permission:waste_hauling.submit'])
            ->post('/', [WasteHaulingsController::class, 'store'])
            ->name('store');

        Route::middleware(['permission:waste_hauling.approve|waste_hauling.reject'])
            ->get('/pending-approval', [WasteHaulingsController::class, 'pendingApproval'])
            ->name('pending-approval');

        Route::middleware(['permission:waste_hauling.view_all|waste_hauling.view_own|waste_hauling.approve|waste_hauling.reject'])
            ->get('/{wasteHauling}', [WasteHaulingsController::class, 'show'])
            ->name('show');

        Route::middleware(['permission:waste_hauling.approve'])
            ->post('/{wasteHauling}/approve', [WasteHaulingsController::class, 'approve'])
            ->name('approve');

        Route::middleware(['permission:waste_hauling.reject'])
            ->post('/{wasteHauling}/reject', [WasteHaulingsController::class, 'reject'])
            ->name('reject');

        Route::middleware(['permission:waste_hauling.cancel'])
            ->post('/{wasteHauling}/cancel', [WasteHaulingsController::class, 'cancel'])
            ->name('cancel');
    });
});
