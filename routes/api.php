<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

use App\Http\Controllers\Api\MobileAdminBorrowController;
use App\Http\Controllers\Api\MobileBorrowController;
use App\Http\Controllers\Api\MobileReportController;
use App\Http\Controllers\Api\MobileMaintenanceController;
use App\Http\Controllers\Api\MobileRoomInspectionController;
use App\Http\Controllers\Api\MobileSemesterInspectionController;
use App\Http\Controllers\Api\MicrosoftAuthController;

/*
|--------------------------------------------------------------------------
| MOBILE REPORTING API
|--------------------------------------------------------------------------
*/

Route::get(

    '/rooms',

    [MobileReportController::class, 'rooms']

);

Route::get(

    '/equipment/{roomId}',

    [MobileReportController::class, 'equipment']

);

Route::get(
    '/report-equipment/qr/{qr}',
    [MobileReportController::class, 'equipmentByQr']
)->where('qr', '.*')->middleware('throttle:30,1');

Route::get(

    '/suggested-issues/{equipmentId}',

    [MobileReportController::class, 'suggestedIssues']

);

Route::get(
    '/global-suggested-issues',
    [MobileReportController::class, 'globalSuggestedIssues']
);

Route::get(
    '/issue-checks/{equipmentId}',
    [MobileReportController::class, 'issueChecks']
)->whereNumber('equipmentId')->middleware('throttle:60,1');

Route::post(
    '/report-checks/self-fixed',
    [MobileReportController::class, 'selfFixed']
)->middleware('throttle:20,1');

Route::post(
    '/reporter/verify',
    [MobileReportController::class, 'verifyReporter']
)->middleware('throttle:20,1');

Route::post(
    '/reporter/logout',
    [MobileReportController::class, 'logoutReporter']
);

Route::post(
    '/reporter/forgot-pin',
    [MobileReportController::class, 'forgotPin']
)->middleware('throttle:10,1');

// Borrow routes must be registered before /reporter/{employeeId}.
Route::get(
    '/reporter/borrow/bootstrap',
    [MobileBorrowController::class, 'bootstrap']
)->middleware('throttle:30,1');

Route::get(
    '/reporter/borrow/status',
    [MobileBorrowController::class, 'status']
)->middleware('throttle:30,1');

Route::get(
    '/reporter/borrow/qr/{qr}',
    [MobileBorrowController::class, 'equipmentByQr']
)->where('qr', '.*')->middleware('throttle:60,1');

Route::post(
    '/reporter/borrow',
    [MobileBorrowController::class, 'store']
)->middleware('throttle:10,1');

Route::post(
    '/reporter/borrow/urgent-request',
    [MobileBorrowController::class, 'storeUrgentRequest']
)->middleware('throttle:10,1');

Route::put(
    '/reporter/borrow/{slipNo}',
    [MobileBorrowController::class, 'update']
)->middleware('throttle:15,1');

Route::post(
    '/reporter/borrow/{slipNo}/cancel',
    [MobileBorrowController::class, 'cancel']
)->middleware('throttle:15,1');

Route::get(

    '/reporter/{employeeId}',

    [MobileReportController::class, 'reporter']

)->middleware('throttle:60,1');

Route::get(
    '/reporter/{employeeId}/assigned-equipment',
    [MobileReportController::class, 'assignedEquipment']
)->middleware('throttle:30,1');

Route::post(
    '/submit-report',
    [MobileReportController::class, 'submitReport']
)->middleware('throttle:20,1');

Route::prefix('maintenance')->group(function () {

    // ==========================================
    // MICROSOFT LOGIN
    // ==========================================

    Route::post(
        '/login',
        [MicrosoftAuthController::class, 'login']
    );

    Route::middleware('auth:sanctum')->post(
        '/logout',
        [MicrosoftAuthController::class, 'logout']
    );

    Route::middleware(['auth:sanctum', 'maintenance'])->group(function () {

        // List / dashboard endpoints (register before parameterized routes)
        Route::get(
            '/equipments',
            [MobileMaintenanceController::class, 'listEquipment']
        );

        Route::get(
            '/histories',
            [MobileMaintenanceController::class, 'listHistory']
        );

        Route::get(
            '/schedules',
            [MobileMaintenanceController::class, 'listSchedules']
        );

        Route::get(
            '/recent',
            [MobileMaintenanceController::class, 'recent']
        );

        Route::get(
            '/reports',
            [MobileMaintenanceController::class, 'listReports']
        );

        Route::get(
            '/reports/{id}',
            [MobileMaintenanceController::class, 'showReport']
        );

        Route::get(
            '/reports/{id}/replacement-stock',
            [MobileMaintenanceController::class, 'replacementStock']
        )->whereNumber('id');

        Route::post(
            '/reports/{id}/status',
            [MobileMaintenanceController::class, 'updateReportStatus']
        );

        Route::get(
            '/equipment/{id}/profile',
            [MobileMaintenanceController::class, 'equipmentProfile']
        )->whereNumber('id');

        Route::get(
            '/equipment/{qr}',
            [MobileMaintenanceController::class, 'equipment']
        )->where('qr', '.*');

        Route::put(
            '/equipment/{id}',
            [MobileMaintenanceController::class, 'updateEquipment']
        );

        Route::get(
            '/history/{equipmentId}',
            [MobileMaintenanceController::class, 'history']
        );

        Route::post(
            '/history',
            [MobileMaintenanceController::class, 'storeHistory']
        );

        Route::get(
            '/schedule/{equipmentId}',
            [MobileMaintenanceController::class, 'schedule']
        );

        Route::post(
            '/schedule',
            [MobileMaintenanceController::class, 'storeSchedule']
        );

        Route::put(
            '/schedule/{scheduleId}',
            [MobileMaintenanceController::class, 'updateSchedule']
        );

        Route::post(
            '/schedule/{scheduleId}/complete',
            [MobileMaintenanceController::class, 'completeSchedule']
        );

        Route::get(
            '/semester-inspections',
            [MobileSemesterInspectionController::class, 'index']
        );

        Route::get(
            '/semester-inspections/{id}',
            [MobileSemesterInspectionController::class, 'show']
        )->whereNumber('id');

        Route::get(
            '/semester-inspections/{id}/by-qr',
            [MobileSemesterInspectionController::class, 'resolveByQr']
        )->whereNumber('id');

        Route::post(
            '/semester-inspections/{id}/inspect/{itemId}',
            [MobileSemesterInspectionController::class, 'inspect']
        )->whereNumber('id')->whereNumber('itemId');

        Route::get(
            '/room-inspections',
            [MobileRoomInspectionController::class, 'index']
        );

        Route::get(
            '/room-inspections/{id}',
            [MobileRoomInspectionController::class, 'show']
        )->whereNumber('id');

        Route::post(
            '/room-inspections/{id}/inspect',
            [MobileRoomInspectionController::class, 'inspect']
        )->whereNumber('id');

    });

});

Route::prefix('admin/borrowing')->middleware(['auth:sanctum'])->group(function () {
    Route::get('/queue', [MobileAdminBorrowController::class, 'queue']);
    Route::post('/{slipNo}/release/scan', [MobileAdminBorrowController::class, 'verifyReleaseQr']);
    Route::post('/{slipNo}/release/complete', [MobileAdminBorrowController::class, 'completeRelease']);
    Route::post('/{slipNo}/return/scan', [MobileAdminBorrowController::class, 'verifyReturnQr']);
    Route::post('/{slipNo}/return/complete', [MobileAdminBorrowController::class, 'completeBulkReturn']);
});

