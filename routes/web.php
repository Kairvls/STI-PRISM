<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AdminController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use Illuminate\Support\Facades\Auth;
use App\Http\Controllers\Auth\MicrosoftController;
use App\Http\Controllers\IssueCheckController;
use App\Http\Controllers\MaintenanceController;
use App\Http\Controllers\SemesterInspectionController;
use App\Http\Controllers\PropertyAssignmentController;
use App\Http\Controllers\ComputerSetController;
use App\Http\Controllers\DepartmentController;
use App\Http\Controllers\PersonController;
use App\Http\Controllers\PersonnelDirectoryController;
use App\Http\Controllers\InfrastructureController;
use App\Http\Controllers\QRController;
use App\Http\Controllers\PurchaserController;
use App\Http\Controllers\RisController;
use App\Http\Controllers\RoomInspectionController;
use App\Http\Controllers\RequestForCheckController;
use App\Http\Controllers\AuthorityToPurchaseController;
use App\Http\Controllers\ReplacementRequestController;
use App\Http\Controllers\PresidentController;
use App\Http\Controllers\AccountingController;
use App\Http\Controllers\ReceivingController;
use App\Http\Controllers\ReceivingReportController;
use App\Http\Controllers\LiquidationReportController;
use App\Http\Controllers\ProcurementRecordPackageController;
use App\Http\Controllers\MessageController;
use App\Http\Controllers\BrandController;
use App\Http\Controllers\UomController;
use App\Http\Controllers\ItemCategoryController;
use App\Http\Controllers\ItemSubCategoryController;
use App\Http\Controllers\FileMaintenanceController;
use App\Http\Controllers\AccountSettingsController;
/*
|--------------------------------------------------------------------------
| LANDING PAGE
| Served by ReporterController@index so rooms, equipment,
| and live campus stats reach landing/index.blade.php
|--------------------------------------------------------------------------
*/

/*
|--------------------------------------------------------------------------
| LOGIN PAGE
|--------------------------------------------------------------------------
*/

/*Route::get('/login', function () {

    return view('auth.login');

})->name('login');*/

/*
|--------------------------------------------------------------------------
| DASHBOARD
|--------------------------------------------------------------------------
*/

Route::get('/dashboard', function () {

    if (\App\Support\OicSession::hasSession()) {
        $oic = \App\Support\OicSession::active();
        if ($oic) {
            return redirect(\App\Support\OicSession::scopeHomeUrl((string) $oic->oic_scope));
        }
        \App\Support\OicSession::clear();
        \Illuminate\Support\Facades\Auth::guard('web')->logout();
        request()->session()->invalidate();
        request()->session()->regenerateToken();

        return redirect()->route('oic.login')
            ->with('error', 'Your Officer-in-Charge pass has expired or been revoked.');
    }

    // Only authenticated users can reach this due to middleware('auth').
    $user = auth()->user();
    $path = \App\Support\RoleAccess::loginDestination($user);

    if ($path === null || $path === '/') {
        \Illuminate\Support\Facades\Auth::guard('web')->logout();
        request()->session()->invalidate();
        request()->session()->regenerateToken();

        return redirect('/')
            ->with('error', \App\Support\RoleAccess::dormantPortalMessage());
    }

    return redirect($path);

})->middleware(['auth'])->name('dashboard');

/*
|--------------------------------------------------------------------------
| PROFILE
|--------------------------------------------------------------------------
*/

Route::middleware('auth')->group(function () {

    Route::get('/profile', [ProfileController::class, 'edit'])
        ->name('profile.edit');

    Route::patch('/profile', [ProfileController::class, 'update'])
        ->name('profile.update');

    Route::delete('/profile', [ProfileController::class, 'destroy'])
        ->name('profile.destroy');

    Route::get('/notifications/{id}/open', [\App\Http\Controllers\NotificationController::class, 'open'])
        ->whereNumber('id')
        ->name('notifications.open');

    // Old shared URL. Send the person to the request page for the portal they are in.
    Route::get('/requests/{requestNo}', function (string $requestNo) {
        $url = \App\Support\RequestExplorer::showUrl($requestNo);

        abort_if($url === null, 404);

        return redirect($url);
    })
        ->where('requestNo', 'PR-\\d{4,6}-\\d{1,6}')
        ->name('requests.show');

    // Paper-form preview for pipeline / Request No. Open links (any authorized portal role).
    Route::get('/procurement/documents/{type}/{id}/preview', [\App\Http\Controllers\ProcurementRecordPackageController::class, 'sharedPreviewDocument'])
        ->where('type', 'ris|atp|rfc|dv|rr|liq|canvass')
        ->whereNumber('id')
        ->name('procurement.documents.preview');

    Route::get('/procurement/canvass-attachments/{attachmentId}/preview', [\App\Http\Controllers\ProcurementRecordPackageController::class, 'sharedPreviewCanvassAttachment'])
        ->whereNumber('attachmentId')
        ->name('procurement.canvass-attachments.preview');

});





// =====================================================
// SHARED ADMINISTRATOR / SCHOOL ADMINISTRATOR MODULES
// Procurement Requests, Sign RIS, Signature History and the
// equipment / schedules / movements / procurement monitors.
// Registered under both /admin (oversight) and /school-admin.
// =====================================================

$schoolAdminModuleRoutes = function () {

    Route::get(
        '/operations/equipment',
        [\App\Http\Controllers\AdminOperationsController::class, 'equipment']
    )->name('operations.equipment');

    Route::get(
        '/operations/equipment/{id}',
        [\App\Http\Controllers\AdminOperationsController::class, 'showEquipment']
    )->whereNumber('id')->name('operations.equipment.show');

    Route::post(
        '/operations/equipment/{id}/mark-found',
        [\App\Http\Controllers\AdminOperationsController::class, 'markEquipmentFound']
    )->whereNumber('id')->name('operations.equipment.mark-found');

    Route::post(
        '/operations/equipment/{id}/request-replacement',
        [\App\Http\Controllers\AdminOperationsController::class, 'requestEquipmentReplacement']
    )->whereNumber('id')->name('operations.equipment.request-replacement');

    Route::post(
        '/operations/equipment/{id}/write-off',
        [\App\Http\Controllers\AdminOperationsController::class, 'writeOffEquipment']
    )->whereNumber('id')->name('operations.equipment.write-off');

    Route::get(
        '/operations/equipment/{id}/lifecycle',
        [MaintenanceController::class, 'equipmentLifecycle']
    )->whereNumber('id')->name('operations.equipment.lifecycle');

    // Equipment history: same page as /maintenance/equipment/history
    Route::get(
        '/equipment/history',
        [MaintenanceController::class, 'equipmentHistory']
    )->name('equipment-history.index');

    Route::get(
        '/operations/schedules',
        [\App\Http\Controllers\AdminOperationsController::class, 'schedules']
    )->name('operations.schedules');

    Route::get(
        '/operations/movements',
        [\App\Http\Controllers\AdminOperationsController::class, 'movements']
    )->name('operations.movements');

    Route::get(
        '/operations/borrowing',
        [\App\Http\Controllers\AdminOperationsController::class, 'borrowing']
    )->name('operations.borrowing');

    Route::get(
        '/operations/procurement',
        [\App\Http\Controllers\AdminOperationsController::class, 'procurement']
    )->name('operations.procurement');

    Route::get(
        '/operations/procurement/{risId}/pipeline',
        [\App\Http\Controllers\AdminOperationsController::class, 'procurementPipeline']
    )->whereNumber('risId')->name('operations.procurement.pipeline');

    Route::get(
        '/operations/documents/{type}/{id}',
        [\App\Http\Controllers\AdminOperationsController::class, 'viewDocument']
    )->whereNumber('id')->where('type', 'ris|atp|rfc|dv|rr|liq')->name('operations.document');

    Route::get(
        '/canvass-review',
        [\App\Http\Controllers\CanvassReviewController::class, 'index']
    )->name('canvass-review.index');

    Route::get(
        '/canvass-review/export-pdf',
        [\App\Http\Controllers\CanvassReviewController::class, 'exportPdf']
    )->name('canvass-review.export-pdf');

    Route::get(
        '/approval-summary',
        [\App\Http\Controllers\CanvassReviewController::class, 'summaryReport']
    )->name('approval-summary.index');

    Route::get(
        '/approval-summary/export-pdf',
        [\App\Http\Controllers\CanvassReviewController::class, 'exportSummaryPdf']
    )->name('approval-summary.export-pdf');

    Route::get(
        '/canvass-review/{canvassId}',
        [\App\Http\Controllers\CanvassReviewController::class, 'show']
    )->whereNumber('canvassId')->name('canvass-review.show');

    Route::get(
        '/canvass-review/{canvassId}/print',
        [\App\Http\Controllers\CanvassReviewController::class, 'print']
    )->whereNumber('canvassId')->name('canvass-review.print');

    Route::get(
        '/canvass-review/attachments/{attachmentId}/preview',
        [\App\Http\Controllers\CanvassController::class, 'previewAttachment']
    )->whereNumber('attachmentId')->name('canvass-review.attachments.preview');

    Route::get(
        '/canvass-review/attachments/{attachmentId}/download',
        [\App\Http\Controllers\CanvassController::class, 'downloadAttachment']
    )->whereNumber('attachmentId')->name('canvass-review.attachments.download');

    Route::get(
        '/procurement-review',
        [AdminController::class, 'procurementReview']
    )->name('procurement-review');

    Route::get(
        '/procurement-review/ris',
        [AdminController::class, 'risApprovals']
    )->name('procurement-review.ris');

    Route::get(
        '/procurement-review/ris/{ris}/direct-approval-proof',
        [AdminController::class, 'downloadDirectApprovalProof']
    )->whereNumber('ris')->name('procurement-review.ris.direct-approval-proof');

    Route::get(
        '/procurement-review/ris/{ris}/forward-attachment',
        [AdminController::class, 'downloadForwardAttachment']
    )->whereNumber('ris')->name('procurement-review.ris.forward-attachment');

    Route::get(
        '/procurement-review/ris/{ris}/forward-attachment/{attachment}',
        [AdminController::class, 'downloadForwardAttachmentFile']
    )->whereNumber('ris')->where('attachment', '[0-9]+|legacy')->name('procurement-review.ris.forward-attachment.file');

    Route::get(
        '/procurement-review/ris/{ris}/print',
        [AdminController::class, 'printRis']
    )->name('procurement-review.ris.print');

    Route::get(
        '/procurement-review/export-pdf',
        [AdminController::class, 'exportProcurementRisPdf']
    )->name('procurement-review.export-pdf');

    Route::get(
        '/ris/attachments/{attachmentId}/download',
        [RisController::class, 'downloadAttachment']
    )->name('ris.attachments.download');

    Route::get(
        '/ris/attachments/{attachmentId}/preview',
        [RisController::class, 'previewAttachment']
    )->name('ris.attachments.preview');

    Route::get(
        '/ris/revisions/{revisionId}/images/{index}',
        [RisController::class, 'revisionImage']
    )->whereNumber(['revisionId', 'index'])->name('ris.revision-image');

    Route::get(
        '/ris/{ris}/details',
        [AdminController::class, 'risDetails']
    )->name('ris.details');

    Route::get(
        '/digital-signatures/sign-ris',
        [AdminController::class, 'signRis']
    )->name('digital-signatures.sign-ris');

    Route::get(
        '/digital-signatures/sign-ris/export-pdf',
        [AdminController::class, 'exportSignRisPdf']
    )->name('digital-signatures.sign-ris.export-pdf');

    Route::get(
        '/digital-signatures/history',
        [AdminController::class, 'signatureHistory']
    )->name('digital-signatures.history');

    Route::get(
        '/digital-signatures/history/export-pdf',
        [AdminController::class, 'exportSignatureHistoryPdf']
    )->name('digital-signatures.history.export-pdf');
};

// RIS decisions: School Administrator only (the Administrator portal is view-only).
$schoolAdminRisActionRoutes = function () {

    Route::post(
        '/canvass-review/{canvassId}/start-review',
        [\App\Http\Controllers\CanvassReviewController::class, 'startReview']
    )->whereNumber('canvassId')->name('canvass-review.start-review');

    Route::post(
        '/canvass-review/{canvassId}/items/{itemId}/approve',
        [\App\Http\Controllers\CanvassReviewController::class, 'approveItem']
    )->whereNumber(['canvassId', 'itemId'])->name('canvass-review.items.approve');

    Route::post(
        '/canvass-review/{canvassId}/items/{itemId}/return',
        [\App\Http\Controllers\CanvassReviewController::class, 'returnItem']
    )->whereNumber(['canvassId', 'itemId'])->name('canvass-review.items.return');

    Route::post(
        '/canvass-review/{canvassId}/items/{itemId}/reject',
        [\App\Http\Controllers\CanvassReviewController::class, 'rejectItem']
    )->whereNumber(['canvassId', 'itemId'])->name('canvass-review.items.reject');

    Route::post(
        '/canvass-review/{canvassId}/bulk-approve',
        [\App\Http\Controllers\CanvassReviewController::class, 'bulkApprove']
    )->whereNumber('canvassId')->name('canvass-review.bulk-approve');

    Route::post(
        '/canvass-review/{canvassId}/bulk-return',
        [\App\Http\Controllers\CanvassReviewController::class, 'bulkReturn']
    )->whereNumber('canvassId')->name('canvass-review.bulk-return');

    Route::post(
        '/canvass-review/{canvassId}/bulk-reject',
        [\App\Http\Controllers\CanvassReviewController::class, 'bulkReject']
    )->whereNumber('canvassId')->name('canvass-review.bulk-reject');

    Route::post(
        '/canvass-review/{canvassId}/forward-to-president',
        [\App\Http\Controllers\CanvassReviewController::class, 'forwardToPresident']
    )->whereNumber('canvassId')->name('canvass-review.forward-to-president');

    Route::post(
        '/digital-signatures/sign-ris/budget-limit',
        [AdminController::class, 'updateRisBudgetLimit']
    )->name('digital-signatures.sign-ris.budget-limit');

    Route::post(
        '/procurement-review/ris/accept-bulk',
        [AdminController::class, 'bulkAcceptRis']
    )->name('procurement-review.ris.accept-bulk');

    Route::post(
        '/procurement-review/ris/{ris}/accept',
        [AdminController::class, 'acceptRis']
    )->name('procurement-review.ris.accept');

    Route::post(
        '/procurement-review/ris/{ris}/approve',
        [AdminController::class, 'approveRis']
    )->name('procurement-review.ris.approve');

    Route::get(
        '/procurement-review/ris/{ris}/direct-approve-form',
        [AdminController::class, 'directApproveForm']
    )->name('procurement-review.ris.direct-approve-form');

    Route::post(
        '/procurement-review/ris/{ris}/direct-approve',
        [AdminController::class, 'directApproveRis']
    )->name('procurement-review.ris.direct-approve');

    Route::post(
        '/procurement-review/ris/{ris}/reject',
        [AdminController::class, 'rejectRis']
    )->name('procurement-review.ris.reject');

    Route::post(
        '/procurement-review/ris/{ris}/review',
        [AdminController::class, 'startRisReview']
    )->name('procurement-review.ris.review');

    Route::post(
        '/procurement-review/ris/{ris}/final-reject',
        [AdminController::class, 'finalRejectRis']
    )->name('procurement-review.ris.final-reject');

    Route::post(
        '/digital-signatures/ris/decide',
        [AdminController::class, 'decideRis']
    )->name('digital-signatures.ris.decide');

    Route::post(
        '/digital-signatures/ris/{ris}/return-purchaser',
        [AdminController::class, 'returnRisToPurchaser']
    )->name('digital-signatures.ris.return-purchaser');

    Route::post(
        '/digital-signatures/ris/{ris}/return-revision',
        [AdminController::class, 'returnRisForRevision']
    )->name('digital-signatures.ris.return-revision');

    Route::post(
        '/digital-signatures/ris/{ris}/reopen-canvass',
        [AdminController::class, 'reopenRisCanvass']
    )->name('digital-signatures.ris.reopen-canvass');

    Route::post(
        '/digital-signatures/saved-signatures',
        [AdminController::class, 'storeSavedSignature']
    )->name('digital-signatures.saved-signatures.store');

    Route::delete(
        '/digital-signatures/saved-signatures/{signature}',
        [AdminController::class, 'destroySavedSignature']
    )->whereNumber('signature')->name('digital-signatures.saved-signatures.destroy');
};

// =====================================================
// ADMIN ROUTES
// =====================================================

Route::get('/admin/login', [AuthenticatedSessionController::class, 'createAdmin'])
    ->middleware('throttle:20,1')
    ->name('admin.login');

// =====================================================
// OFFICER-IN-CHARGE (OIC) KEY PASS LOGIN (NO MFA)
// =====================================================
Route::get('/oic/login', [\App\Http\Controllers\OicAuthController::class, 'showLogin'])
    ->name('oic.login');
Route::post('/oic/login', [\App\Http\Controllers\OicAuthController::class, 'login'])
    ->middleware('throttle:5,1')
    ->name('oic.login.store');
Route::post('/oic/signature', [\App\Http\Controllers\OicAuthController::class, 'saveSignature'])
    ->middleware('auth')
    ->name('oic.signature.save');

$requestExplorerRoute = function (string $name) {
    Route::get('/requests/{requestNo}', [\App\Http\Controllers\RequestExplorerController::class, 'show'])
        ->where('requestNo', 'PR-\\d{4,6}-\\d{1,6}')
        ->name($name);
};

Route::middleware(['auth', 'admin'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () use ($schoolAdminModuleRoutes, $requestExplorerRoute) {

        $requestExplorerRoute('requests.show');

        $schoolAdminModuleRoutes();

        // ==========================================
        // DASHBOARD
        // ==========================================

        Route::get(
            '/dashboard',
            [AdminController::class, 'dashboard']
        )->name('dashboard');

        Route::get(
            '/dashboard/preview/{type}/{id}',
            [AdminController::class, 'dashboardPreview']
        )->where('type', 'report|borrow|schedule|equipment|inspection')->whereNumber('id')->name('dashboard.preview');

        Route::get(
            '/profile',
            [AccountSettingsController::class, 'profile']
        )->name('profile');

        Route::post(
            '/profile',
            [AccountSettingsController::class, 'updateProfile']
        )->name('profile.update');

        Route::post(
            '/profile/picture',
            [AccountSettingsController::class, 'updateProfilePicture']
        )->name('profile.picture');

        Route::delete(
            '/profile/picture',
            [AccountSettingsController::class, 'removeProfilePicture']
        )->name('profile.picture.remove');

        Route::get(
            '/security',
            [AccountSettingsController::class, 'security']
        )->name('security');

        Route::put(
            '/security/password',
            [AccountSettingsController::class, 'updatePassword']
        )->name('security.password');

        // ==========================================
        // OPERATIONS (true admin monitor + act)
        // ==========================================

        Route::get(
            '/operations',
            [\App\Http\Controllers\AdminOperationsController::class, 'overview']
        )->name('operations.overview');

        Route::get(
            '/operations/building-layout',
            [\App\Http\Controllers\AdminOperationsController::class, 'buildingLayout']
        )->name('operations.building-layout');
        Route::get(
            '/operations/building-layout/status',
            [\App\Http\Controllers\AdminOperationsController::class, 'buildingLayoutStatus']
        )->name('operations.building-layout.status');
        Route::get(
            '/operations/building-layout/rooms/{room}',
            [\App\Http\Controllers\AdminOperationsController::class, 'buildingLayoutRoomDetail']
        )->name('operations.building-layout.room');

        Route::get(
            '/operations/back-orders',
            [\App\Http\Controllers\BackOrderController::class, 'index']
        )->name('back-orders.index');

        Route::get(
            '/operations/back-orders/{id}/files/{kind}/{index}',
            [\App\Http\Controllers\BackOrderController::class, 'file']
        )->whereNumber(['id', 'index'])->whereIn('kind', ['proof', 'refund', 'replacement'])->name('back-orders.file');

        Route::get(
            '/operations/reports',
            [\App\Http\Controllers\AdminOperationsController::class, 'reports']
        )->name('operations.reports');

        Route::post(
            '/operations/reports/{reportId}',
            [\App\Http\Controllers\AdminOperationsController::class, 'updateReport']
        )->whereNumber('reportId')->name('operations.reports.update');

        // ==========================================
        // REQUEST FOR CHECK / LIQUIDATION
        // ==========================================

        Route::get(
            '/request-check',
            [AdminController::class, 'requestCheck']
        )->name('rfc.index');

        Route::post(
            '/request-check/{id}/start-review',
            [AdminController::class, 'startRfcReview']
        )->name('rfc.start-review');

        Route::post(
            '/request-check/{id}/approve',
            [AdminController::class, 'approveRfc']
        )->name('rfc.approve');

        Route::post(
            '/request-check/{id}/reject',
            [AdminController::class, 'rejectRfc']
        )->name('rfc.reject');

        Route::post(
            '/request-check/{id}/revise',
            [AdminController::class, 'reviseRfc']
        )->name('rfc.revise');

        Route::get('/liquidation-reports', [AdminController::class, 'liquidationReports'])->name('liq.index');
        Route::post('/liquidation-reports/{id}/start-review', [AdminController::class, 'startLiqReview'])->name('liq.start-review');
        Route::post('/liquidation-reports/{id}/approve', [AdminController::class, 'approveLiq'])->name('liq.approve');
        Route::post('/liquidation-reports/{id}/reject', [AdminController::class, 'rejectLiq'])->name('liq.reject');
        Route::post('/liquidation-reports/{id}/revise', [AdminController::class, 'reviseLiq'])->name('liq.revise');
        Route::get('/liquidation-reports/{id}/export-xlsx', [LiquidationReportController::class, 'exportExcel'])->name('liq.export-xlsx');
        Route::get('/liquidation-reports/{id}/export-docx', [LiquidationReportController::class, 'exportWord'])->name('liq.export-docx');

        // ==========================================
        // NOTIFICATIONS
        // ==========================================

        Route::get(
            '/notifications',
            [AdminController::class, 'notifications']
        )->name('notifications');

        Route::get(
            '/notifications/create',
            [AdminController::class, 'createNotification']
        )->name('notifications.create');

        Route::get(
            '/notifications/view',
            [AdminController::class, 'viewNotification']
        )->name('notifications.view');

        Route::get(
            '/notifications/sent-history',
            [AdminController::class, 'sentNotificationHistory']
        )->name('notifications.sent-history');

        // ==========================================
        // USERS
        // ==========================================

        Route::get(
            '/users',
            [AdminController::class, 'users']
        )->name('users');

        Route::get(
            '/users/create',
            [AdminController::class, 'createUser']
        )->name('users.create');

        Route::post(
            '/users/store',
            [AdminController::class, 'storeUser']
        )->name('users.store');

        Route::post(
            '/users/{userId}/roles',
            [AdminController::class, 'updateUserRoles']
        )->whereNumber('userId')->name('users.roles');

        Route::post(
            '/users/{userId}/email',
            [AdminController::class, 'updateUserEmail']
        )->whereNumber('userId')->name('users.email');

        Route::post(
            '/users/{userId}/procurement-access',
            [AdminController::class, 'updateUserProcurementAccess']
        )->whereNumber('userId')->name('users.procurement-access');

        Route::patch(
            '/users/{userId}/deactivate',
            [AdminController::class, 'deactivateUser']
        )->whereNumber('userId')->name('users.deactivate');

        Route::patch(
            '/users/{userId}/reactivate',
            [AdminController::class, 'reactivateUser']
        )->whereNumber('userId')->name('users.reactivate');

        Route::get(
            '/users/edit',
            [AdminController::class, 'editUser']
        )->name('users.edit');

        Route::get(
            '/users/view',
            [AdminController::class, 'viewUser']
        )->name('users.view');

        Route::get(
            '/users/reset-password',
            [AdminController::class, 'resetPassword']
        )->name('users.reset-password');

        Route::get(
            '/users/activity-logs',
            [AdminController::class, 'userActivityLogs']
        )->name('users.activity-logs');

        // ==========================================
        // EQUIPMENT REPORTERS (faculty and staff who report equipment issues)
        // ==========================================

        Route::get('/reporters', [MaintenanceController::class, 'reporters'])->name('reporters.index');
        Route::get('/reporters/export-pdf', [MaintenanceController::class, 'exportReportersPdf'])->name('reporters.export-pdf');
        Route::get('/reporters/{id}/audit-pack', [MaintenanceController::class, 'exportReporterAuditPack'])->whereNumber('id')->name('reporters.audit-pack');
        Route::post('/reporters/store', [MaintenanceController::class, 'storeReporter'])->name('reporters.store');
        Route::post('/reporters/update', [MaintenanceController::class, 'updateReporter'])->name('reporters.update');
        Route::post('/reporters/delete', [MaintenanceController::class, 'deleteReporter'])->name('reporters.delete');
        Route::get('/reporters/import/template', [MaintenanceController::class, 'downloadReporterTemplate'])->name('reporters.import.template');
        Route::post('/reporters/import/preview', [MaintenanceController::class, 'previewReporterImport'])->name('reporters.import.preview');
        Route::post('/reporters/import', [MaintenanceController::class, 'importReporters'])->name('reporters.import');
        Route::patch('/reporters/{id}/deactivate', [MaintenanceController::class, 'deactivateReporter'])->whereNumber('id')->name('reporters.deactivate');
        Route::patch('/reporters/{id}/reactivate', [MaintenanceController::class, 'reactivateReporter'])->whereNumber('id')->name('reporters.reactivate');
        Route::post('/reporters/{id}/pin', [MaintenanceController::class, 'setReporterPin'])->whereNumber('id')->name('reporters.pin');
        Route::post('/reporters/pins/generate-missing', [MaintenanceController::class, 'generateMissingReporterPins'])->name('reporters.pins.generate-missing');

        // ==========================================
        // FACILITIES: building rooms layout, rooms, departments
        // ==========================================

        Route::get('/infrastructure', [InfrastructureController::class, 'index'])->name('infrastructure.index');
        Route::get('/infrastructure/status', [InfrastructureController::class, 'buildingStatus'])->name('infrastructure.status');
        Route::put('/infrastructure/status-palette', [InfrastructureController::class, 'updateStatusPalette'])->name('infrastructure.status-palette.update');
        Route::put('/infrastructure/default-floor', [InfrastructureController::class, 'updateDefaultFloor'])->name('infrastructure.default-floor.update');
        Route::get('/infrastructure/campus', [InfrastructureController::class, 'loadCampus'])->name('infrastructure.campus.load');
        Route::post('/infrastructure/campus', [InfrastructureController::class, 'storeCampus'])->name('infrastructure.campus.store');
        Route::post('/infrastructure/campus/unlock-verify', [InfrastructureController::class, 'verifySetupUnlockCredential'])->name('infrastructure.campus.unlock-verify');
        Route::post('/infrastructure/save-layout', [InfrastructureController::class, 'saveLayout'])->name('infrastructure.layout.save');
        Route::match(['put', 'patch'], '/infrastructure/rooms/{room}', [InfrastructureController::class, 'updateRoom'])->name('infrastructure.rooms.update');
        Route::delete('/infrastructure/rooms/{room}', [InfrastructureController::class, 'archiveRoom'])->name('infrastructure.rooms.archive');
        Route::get('/infrastructure/rooms/{room}/equipment', [InfrastructureController::class, 'roomEquipment'])->name('infrastructure.room-equipment');
        Route::get('/infrastructure/rooms/{room}/inspector', [InfrastructureController::class, 'roomInspector'])->name('infrastructure.rooms.inspector');
        Route::post('/infrastructure/rooms/{room}/image', [InfrastructureController::class, 'uploadRoomImage'])->name('infrastructure.rooms.image.upload');
        Route::delete('/infrastructure/rooms/{room}/image', [InfrastructureController::class, 'deleteRoomImage'])->name('infrastructure.rooms.image.delete');
        Route::get('/infrastructure/rooms/{room}/placeable-stock', [InfrastructureController::class, 'placeableStock'])->name('infrastructure.rooms.placeable-stock');
        Route::post('/infrastructure/rooms/{room}/place-from-storage', [InfrastructureController::class, 'placeFromStorage'])->name('infrastructure.rooms.place-from-storage');
        Route::get('/infrastructure/rooms/{room}/layout', [InfrastructureController::class, 'getLayout'])->name('infrastructure.room-layout');
        Route::post('/infrastructure/rooms/{room}/transfer-equipment', [InfrastructureController::class, 'transferRoomEquipment'])->name('infrastructure.rooms.transfer-equipment');
        Route::post('/infrastructure/rooms/{room}/workstation-slots', [InfrastructureController::class, 'storeWorkstationSlots'])->name('infrastructure.workstation-slots.store');
        Route::patch('/infrastructure/workstation-slots/{workstationSlot}/coordinates', [InfrastructureController::class, 'updateCoordinates'])->name('infrastructure.workstation-slots.coordinates');
        Route::post('/infrastructure/equipment', [InfrastructureController::class, 'storeEquipment'])->name('infrastructure.equipment.store');
        Route::put('/infrastructure/equipment/{equipment}', [InfrastructureController::class, 'updateEquipment'])->name('infrastructure.equipment.update');
        Route::delete('/infrastructure/equipment/{equipment}', [InfrastructureController::class, 'archiveEquipment'])->name('infrastructure.equipment.archive');
        Route::post('/infrastructure/equipment/{equipment}/transfer', [InfrastructureController::class, 'transferEquipment'])->name('infrastructure.equipment.transfer');

        Route::get('/rooms', [MaintenanceController::class, 'roomsDirectory'])->name('rooms.index');
        Route::post('/rooms', [MaintenanceController::class, 'storeDirectoryRoom'])->name('rooms.store');
        Route::post('/rooms/merge', [MaintenanceController::class, 'mergeDuplicateRooms'])->name('rooms.merge');
        Route::post('/rooms/types', [MaintenanceController::class, 'storeRoomType'])->name('rooms.types.store');
        Route::put('/rooms/types/{id}', [MaintenanceController::class, 'updateRoomType'])->whereNumber('id')->name('rooms.types.update');
        Route::post('/rooms/types/{id}/archive', [MaintenanceController::class, 'archiveRoomType'])->whereNumber('id')->name('rooms.types.archive');
        Route::delete('/rooms/types/{id}', [MaintenanceController::class, 'destroyRoomType'])->whereNumber('id')->name('rooms.types.destroy');
        Route::get('/rooms/{id}/equipment', [MaintenanceController::class, 'roomEquipmentPeek'])->name('rooms.equipment');
        Route::post('/rooms/{id}', [MaintenanceController::class, 'updateDirectoryRoom'])->name('rooms.update');
        Route::post('/rooms/{id}/archive', [MaintenanceController::class, 'archiveDirectoryRoom'])->name('rooms.archive');

        Route::get('/departments', [DepartmentController::class, 'index'])->name('departments.index');
        Route::post('/departments', [DepartmentController::class, 'store'])->name('departments.store');
        Route::get('/departments/{department}', [DepartmentController::class, 'show'])->whereNumber('department')->name('departments.show');
        Route::put('/departments/{department}', [DepartmentController::class, 'update'])->whereNumber('department')->name('departments.update');
        Route::post('/departments/{department}/archive', [DepartmentController::class, 'archive'])->whereNumber('department')->name('departments.archive');
        Route::post('/departments/{department}/restore', [DepartmentController::class, 'restore'])->whereNumber('department')->name('departments.restore');
        Route::delete('/departments/{department}', [DepartmentController::class, 'destroy'])->whereNumber('department')->name('departments.destroy');
        Route::post('/departments/{department}/persons', [PersonController::class, 'assignDepartment'])->whereNumber('department')->name('departments.persons.assign');

        // Campus Persons master (identity source for reporters / property / users)
        Route::get('/persons', [PersonController::class, 'index'])->name('persons.index');
        Route::get('/persons/export-pdf', [PersonController::class, 'exportPdf'])->name('persons.export-pdf');
        Route::get('/persons/search', [PersonController::class, 'search'])->name('persons.search');
        Route::get('/persons/import/template', [PersonController::class, 'downloadImportTemplate'])->name('persons.import.template');
        Route::post('/persons/import/preview', [PersonController::class, 'previewImport'])->name('persons.import.preview');
        Route::post('/persons/import', [PersonController::class, 'import'])->name('persons.import');
        Route::post('/persons', [PersonController::class, 'store'])->name('persons.store');
        Route::get('/persons/{id}', [PersonController::class, 'show'])->whereNumber('id')->name('persons.show');
        Route::put('/persons/{id}', [PersonController::class, 'update'])->whereNumber('id')->name('persons.update');

        // Inventory: storage stock, adding equipment, editing, disposing and transfers
        Route::get('/inventory', [MaintenanceController::class, 'equipmentInventory'])->name('inventory.index');
        Route::get('/inventory/export-pdf', [MaintenanceController::class, 'exportEquipmentInventoryPdf'])->name('inventory.export-pdf');
        Route::get('/inventory/create', [MaintenanceController::class, 'createEquipment'])->name('inventory.create');
        Route::get('/inventory/receivable-lines', [MaintenanceController::class, 'receivableStockLines'])->name('inventory.receivable-lines');
        Route::post('/inventory/stock-pending', [MaintenanceController::class, 'stockPendingReceivables'])->name('inventory.stock-pending');
        Route::get('/inventory/open-balance', [MaintenanceController::class, 'equipmentOpenBalance'])->name('inventory.open-balance');
        Route::post('/inventory/store', [MaintenanceController::class, 'storeEquipment'])->name('inventory.store');
        Route::post('/inventory/batch-store', [MaintenanceController::class, 'storeEquipmentBatch'])->name('inventory.batch-store');
        Route::post('/inventory/store-rr-lines', [MaintenanceController::class, 'storeEquipmentFromRrLines'])->name('inventory.store-rr-lines');
        Route::post('/inventory/suppliers/quick-add', [MaintenanceController::class, 'quickAddSupplier'])->name('inventory.suppliers.quick-add');
        Route::post('/inventory/brands/quick-add', [MaintenanceController::class, 'quickAddBrand'])->name('inventory.brands.quick-add');
        Route::post('/inventory/models/quick-add', [MaintenanceController::class, 'quickAddModel'])->name('inventory.models.quick-add');
        Route::post('/inventory/update/{id}', [MaintenanceController::class, 'updateEquipment'])->whereNumber('id')->name('inventory.update');
        Route::post('/inventory/transfer', [MaintenanceController::class, 'transferEquipment'])->name('inventory.transfer');
        Route::post('/inventory/transfer-batch', [MaintenanceController::class, 'transferEquipmentBatch'])->name('inventory.transfer-batch');
        Route::post('/inventory/dispose', [MaintenanceController::class, 'storeDisposal'])->name('inventory.dispose');
        Route::post('/inventory/stock-movement', [MaintenanceController::class, 'postStockMovement'])->name('inventory.stock-movement');
        Route::post('/inventory/mark-replaced', [MaintenanceController::class, 'markEquipmentReplacedNoSuccessor'])->name('inventory.mark-replaced');
        Route::get('/inventory/transfer-requests', [MaintenanceController::class, 'transferRequests'])->name('inventory.transfer-requests');
        Route::post('/inventory/transfer-requests/{id}/approve', [MaintenanceController::class, 'approveTransferRequest'])->whereNumber('id')->name('inventory.transfer-requests.approve');
        Route::post('/inventory/transfer-requests/{id}/reject', [MaintenanceController::class, 'rejectTransferRequest'])->whereNumber('id')->name('inventory.transfer-requests.reject');
        Route::get('/inventory/deployed', [MaintenanceController::class, 'deployedStocks'])->name('inventory.deployed');
        Route::get('/inventory/deployed/export-pdf', [MaintenanceController::class, 'exportDeployedEquipmentPdf'])->name('inventory.deployed.export-pdf');

        // All equipment: full register (storage and deployed) with edit and dispose
        Route::get('/equipment/all', [MaintenanceController::class, 'equipmentInventory'])->name('equipment-all.index');

        // Disposal: dispose, restore, finalize and archive (Maintenance only views /maintenance/disposal)
        Route::get('/disposal', [MaintenanceController::class, 'disposal'])->name('disposal.index');
        Route::post('/disposal/store', [MaintenanceController::class, 'storeDisposal'])->name('disposal.store');
        Route::post('/disposal/restore', [MaintenanceController::class, 'restoreDisposal'])->name('disposal.restore');
        Route::post('/disposal/confirm', [MaintenanceController::class, 'confirmDisposal'])->name('disposal.confirm');
        Route::post('/disposal/archive', [MaintenanceController::class, 'archiveDisposal'])->name('disposal.archive');
        Route::post('/disposal/unarchive', [MaintenanceController::class, 'unarchiveDisposal'])->name('disposal.unarchive');
        Route::get('/disposal/requests', [MaintenanceController::class, 'disposalRequests'])->name('disposal.requests');
        Route::post('/disposal/requests/{id}/approve', [MaintenanceController::class, 'approveDisposalRequest'])->whereNumber('id')->name('disposal.requests.approve');
        Route::post('/disposal/requests/{id}/reject', [MaintenanceController::class, 'rejectDisposalRequest'])->whereNumber('id')->name('disposal.requests.reject');

        // Replacement log: how each "For Replacement" item was fulfilled (stock swap or procurement)
        Route::get('/equipment/replacements', [MaintenanceController::class, 'replacementLog'])->name('equipment.replacements');

        // Borrowing: lending equipment out and recording returns
        Route::get('/borrowing', [MaintenanceController::class, 'borrowing'])->name('borrowing.index');
        Route::get('/borrowing/summary', [MaintenanceController::class, 'borrowingSummary'])->name('borrowing.summary');
        Route::get('/borrowing/summary/export-pdf', [MaintenanceController::class, 'exportBorrowingSummaryPdf'])->name('borrowing.summary.export-pdf');
        Route::get('/equipment/summary', [MaintenanceController::class, 'equipmentSummary'])->name('equipment.summary');
        Route::get('/equipment/summary/export-pdf', [MaintenanceController::class, 'exportEquipmentSummaryPdf'])->name('equipment.summary.export-pdf');
        Route::get('/reports/sla-performance', [MaintenanceController::class, 'slaPerformance'])->name('reports.sla-performance');
        Route::get('/reports/sla-performance/export-pdf', [MaintenanceController::class, 'exportSlaPerformancePdf'])->name('reports.sla-performance.export-pdf');
        Route::get('/borrowing/borrowers', [MaintenanceController::class, 'borrowers'])->name('borrowing.borrowers');
        Route::get('/borrowing/borrowers/records', [MaintenanceController::class, 'borrowerRecords'])->name('borrowing.borrowers.records');
        Route::get('/borrowing/event-types', [MaintenanceController::class, 'eventTypes'])->name('borrowing.event-types');
        Route::post('/borrowing/event-types', [MaintenanceController::class, 'storeEventType'])->name('borrowing.event-types.store');
        Route::post('/borrowing/event-types/quick-add', [MaintenanceController::class, 'quickAddEventType'])->name('borrowing.event-types.quick-add');
        Route::put('/borrowing/event-types/{id}', [MaintenanceController::class, 'updateEventType'])->whereNumber('id')->name('borrowing.event-types.update');
        Route::post('/borrowing/event-types/{id}/archive', [MaintenanceController::class, 'archiveEventType'])->whereNumber('id')->name('borrowing.event-types.archive');
        Route::post('/borrowing/event-types/{id}/restore', [MaintenanceController::class, 'restoreEventType'])->whereNumber('id')->name('borrowing.event-types.restore');
        Route::post('/borrowing/event-names', [MaintenanceController::class, 'storeEventName'])->name('borrowing.event-names.store');
        Route::post('/borrowing/event-names/quick-add', [MaintenanceController::class, 'quickAddEventName'])->name('borrowing.event-names.quick-add');
        Route::post('/borrowing/event-names/{id}/archive', [MaintenanceController::class, 'archiveEventName'])->whereNumber('id')->name('borrowing.event-names.archive');
        Route::post('/borrowing/event-names/{id}/restore', [MaintenanceController::class, 'restoreEventName'])->whereNumber('id')->name('borrowing.event-names.restore');
        Route::post('/borrowing/store', [MaintenanceController::class, 'storeBorrowing'])->name('borrowing.store');
        Route::post('/borrowing/accept', [MaintenanceController::class, 'acceptOnlineBorrowing'])->name('borrowing.accept');
        Route::post('/borrowing/release', [MaintenanceController::class, 'releaseReadyBorrowing'])->name('borrowing.release');
        Route::post('/borrowing/{slipNo}/release/scan', [MaintenanceController::class, 'verifyBorrowReleaseQr'])->name('borrowing.release.scan');
        Route::post('/borrowing/{slipNo}/release/complete', [MaintenanceController::class, 'completeBorrowRelease'])->name('borrowing.release.complete');
        Route::post('/borrowing/{slipNo}/return/scan', [MaintenanceController::class, 'verifyBorrowReturnQr'])->name('borrowing.return.scan');
        Route::post('/borrowing/cancel-pickup', [MaintenanceController::class, 'cancelReadyBorrowing'])->name('borrowing.cancel-pickup');
        Route::post('/borrowing/deny', [MaintenanceController::class, 'denyOnlineBorrowing'])->name('borrowing.deny');
        Route::post('/borrowing/external-borrowers', [MaintenanceController::class, 'storeExternalBorrower'])->name('borrowing.external-borrowers.store');
        Route::post('/borrowing/return', [MaintenanceController::class, 'returnEquipment'])->name('borrowing.return');
        Route::post('/borrowing/reject-queued', [MaintenanceController::class, 'rejectQueuedReservations'])->name('borrowing.reject-queued');
        Route::post('/borrowing/{record}/settle-fee', [MaintenanceController::class, 'settleBorrowingFee'])->whereNumber('record')->name('borrowing.settle-fee');
        Route::post('/borrowing/block', [MaintenanceController::class, 'blockBorrower'])->name('borrowing.block');
        Route::post('/borrowing/unblock/{id}', [MaintenanceController::class, 'unblockBorrower'])->whereNumber('id')->name('borrowing.unblock');
        Route::post('/borrowing/overrides/{id}/approve', [MaintenanceController::class, 'approveBorrowerOverride'])->whereNumber('id')->name('borrowing.overrides.approve');
        Route::post('/borrowing/overrides/{id}/reject', [MaintenanceController::class, 'rejectBorrowerOverride'])->whereNumber('id')->name('borrowing.overrides.reject');
        Route::post('/borrowing/{id}/archive', [MaintenanceController::class, 'archiveBorrowing'])->name('borrowing.archive');
        Route::post('/borrowing/{id}/unarchive', [MaintenanceController::class, 'unarchiveBorrowing'])->name('borrowing.unarchive');

        // QR tools: generate, print and download equipment QR labels
        Route::get('/qr-tools', [QRController::class, 'qrTools'])->name('qr-tools.index');
        Route::post('/qr-tools/generate/{id}', [QRController::class, 'generateQr'])->whereNumber('id')->name('qr-tools.generate');
        Route::post('/qr-tools/generate-set/{id}', [QRController::class, 'generateComputerSetQr'])->whereNumber('id')->name('qr-tools.generate-set');
        Route::get('/qr-tools/print', [QRController::class, 'printLabels'])->name('qr-tools.print-batch');
        Route::get('/qr-tools/{code}/print', [QRController::class, 'printLabel'])->name('qr-tools.print');
        Route::get('/qr-tools/{code}/pdf', [QRController::class, 'downloadQrPdf'])->name('qr-tools.pdf');
        Route::get('/qr-tools/{code}/png', [QRController::class, 'downloadQrPng'])->name('qr-tools.png');
        Route::get('/qr-tools/{code}/svg', [QRController::class, 'downloadQrSvg'])->name('qr-tools.svg');

        // Equipment categories
        Route::get('/equipment/categories', [MaintenanceController::class, 'equipmentCategories'])->name('equipment-categories.index');
        Route::post('/equipment/categories', [MaintenanceController::class, 'storeEquipmentCategory'])->name('equipment-categories.store');
        Route::put('/equipment/categories/{id}', [MaintenanceController::class, 'updateEquipmentCategory'])->whereNumber('id')->name('equipment-categories.update');
        Route::delete('/equipment/categories/{id}', [MaintenanceController::class, 'deleteEquipmentCategory'])->whereNumber('id')->name('equipment-categories.destroy');
        Route::get('/equipment/categories/{id}/types', [MaintenanceController::class, 'categoryTypes'])->whereNumber('id')->name('equipment-categories.types.index');
        Route::post('/equipment/categories/{id}/types', [MaintenanceController::class, 'storeCategoryType'])->whereNumber('id')->name('equipment-categories.types.store');
        Route::put('/equipment/categories/{id}/types/{typeId}', [MaintenanceController::class, 'updateCategoryType'])->whereNumber('id')->whereNumber('typeId')->name('equipment-categories.types.update');
        Route::delete('/equipment/categories/{id}/types/{typeId}', [MaintenanceController::class, 'deleteCategoryType'])->whereNumber('id')->whereNumber('typeId')->name('equipment-categories.types.destroy');
        Route::post('/equipment/categories/brands', [MaintenanceController::class, 'storeCatalogBrand'])->name('equipment-categories.brands.store');
        Route::put('/equipment/categories/brands/{id}', [MaintenanceController::class, 'updateCatalogBrand'])->whereNumber('id')->name('equipment-categories.brands.update');
        Route::delete('/equipment/categories/brands/{id}', [MaintenanceController::class, 'destroyCatalogBrand'])->whereNumber('id')->name('equipment-categories.brands.destroy');
        Route::post('/equipment/categories/models', [MaintenanceController::class, 'storeCatalogModel'])->name('equipment-categories.models.store');
        Route::put('/equipment/categories/models/{id}', [MaintenanceController::class, 'updateCatalogModel'])->whereNumber('id')->name('equipment-categories.models.update');
        Route::delete('/equipment/categories/models/{id}', [MaintenanceController::class, 'destroyCatalogModel'])->whereNumber('id')->name('equipment-categories.models.destroy');
        Route::post('/inventory/equipment-types/quick-add', [MaintenanceController::class, 'quickAddCategoryType'])->name('inventory.equipment-types.quick-add');
        Route::post('/inventory/classifications/quick-add', [MaintenanceController::class, 'quickAddClassification'])->name('inventory.classifications.quick-add');

        // Suggested issues and the quick checks reporters go through for each
        Route::get('/equipment/suggested-issues', [MaintenanceController::class, 'suggestedIssues'])->name('suggested-issues.index');
        Route::post('/equipment/suggested-issues', [MaintenanceController::class, 'storeSuggestedIssue'])->name('suggested-issues.store');
        Route::put('/equipment/suggested-issues/{id}', [MaintenanceController::class, 'updateSuggestedIssue'])->whereNumber('id')->name('suggested-issues.update');
        Route::delete('/equipment/suggested-issues/{id}', [MaintenanceController::class, 'deleteSuggestedIssue'])->whereNumber('id')->name('suggested-issues.destroy');
        Route::get('/equipment/suggested-issues/{issueId}/checks', [IssueCheckController::class, 'index'])->whereNumber('issueId')->name('suggested-issues.checks.index');
        Route::post('/equipment/suggested-issues/{issueId}/checks', [IssueCheckController::class, 'store'])->whereNumber('issueId')->name('suggested-issues.checks.store');
        Route::put('/equipment/suggested-issues/{issueId}/checks/{checkId}', [IssueCheckController::class, 'update'])->whereNumber(['issueId', 'checkId'])->name('suggested-issues.checks.update');
        Route::delete('/equipment/suggested-issues/{issueId}/checks/{checkId}', [IssueCheckController::class, 'destroy'])->whereNumber(['issueId', 'checkId'])->name('suggested-issues.checks.destroy');
        Route::post('/equipment/suggested-issues/{issueId}/checks/{checkId}/move', [IssueCheckController::class, 'move'])->whereNumber(['issueId', 'checkId'])->name('suggested-issues.checks.move');

        // Maintenance Schedule: same module as /maintenance/schedules (equipment, room and semestral types)
        Route::get('/lifespan-broadcasts', [MaintenanceController::class, 'lifespanBroadcasts'])->name('lifespan-broadcasts.index');
        Route::post('/lifespan-broadcasts/{equipment}', [MaintenanceController::class, 'updateLifespanBroadcast'])->whereNumber('equipment')->name('lifespan-broadcasts.update');
        Route::get('/schedules/all', [MaintenanceController::class, 'allSchedules'])->name('schedules.all');
        Route::get('/schedules', [MaintenanceController::class, 'schedules'])->name('schedules.index');
        Route::post('/schedules/store', [MaintenanceController::class, 'storeSchedule'])->name('schedules.store');
        Route::post('/schedules/complete', [MaintenanceController::class, 'completeSchedule'])->name('schedules.complete');
        Route::post('/schedules/reschedule', [MaintenanceController::class, 'rescheduleSchedule'])->name('schedules.reschedule');
        Route::delete('/schedules/delete', [MaintenanceController::class, 'deleteSchedule'])->name('schedules.delete');

        Route::get('/schedules/rooms', [RoomInspectionController::class, 'index'])->name('room-inspections.index');
        Route::post('/schedules/rooms', [RoomInspectionController::class, 'store'])->name('room-inspections.store');
        Route::get('/schedules/rooms/{id}/history', [RoomInspectionController::class, 'history'])->whereNumber('id')->name('room-inspections.history');
        Route::post('/schedules/rooms/{id}/inspect', [RoomInspectionController::class, 'inspect'])->whereNumber('id')->name('room-inspections.inspect');
        Route::post('/schedules/rooms/{id}/reschedule', [RoomInspectionController::class, 'reschedule'])->whereNumber('id')->name('room-inspections.reschedule');
        Route::delete('/schedules/rooms/{id}', [RoomInspectionController::class, 'destroy'])->whereNumber('id')->name('room-inspections.destroy');

        Route::get('/semester-inspections', [SemesterInspectionController::class, 'index'])->name('semester-inspections.index');
        Route::get('/semester-inspections/create', [SemesterInspectionController::class, 'create'])->name('semester-inspections.create');
        Route::post('/semester-inspections', [SemesterInspectionController::class, 'store'])->name('semester-inspections.store');
        Route::get('/semester-inspections/{id}', [SemesterInspectionController::class, 'show'])->whereNumber('id')->name('semester-inspections.show');
        Route::post('/semester-inspections/{id}/inspect/{itemId}', [SemesterInspectionController::class, 'inspect'])->whereNumber(['id', 'itemId'])->name('semester-inspections.inspect');
        Route::post('/semester-inspections/{id}/complete', [SemesterInspectionController::class, 'complete'])->whereNumber('id')->name('semester-inspections.complete');
        Route::post('/semester-inspections/{id}/cancel', [SemesterInspectionController::class, 'cancel'])->whereNumber('id')->name('semester-inspections.cancel');
        Route::post('/semester-inspections/{id}/archive', [SemesterInspectionController::class, 'archive'])->whereNumber('id')->name('semester-inspections.archive');
        Route::post('/semester-inspections/{id}/activate', [SemesterInspectionController::class, 'activate'])->whereNumber('id')->name('semester-inspections.activate');

        // Property assignment: same module as /maintenance/property-assignments
        Route::get('/property-assignments', [PropertyAssignmentController::class, 'index'])->name('property-assignments.index');
        Route::get('/property-assignments/people/create', [PropertyAssignmentController::class, 'createPerson'])->name('property-assignments.people.create');
        Route::post('/property-assignments/people', [PropertyAssignmentController::class, 'storePerson'])->name('property-assignments.people.store');
        Route::post('/property-assignments/people/import-reporters', [PropertyAssignmentController::class, 'importReporters'])->name('property-assignments.people.import');
        Route::get('/property-assignments/people/{custodian}', [PropertyAssignmentController::class, 'person'])->whereNumber('custodian')->name('property-assignments.person');
        Route::get('/property-assignments/people/{custodian}/edit', [PropertyAssignmentController::class, 'editPerson'])->whereNumber('custodian')->name('property-assignments.people.edit');
        Route::put('/property-assignments/people/{custodian}', [PropertyAssignmentController::class, 'updatePerson'])->whereNumber('custodian')->name('property-assignments.people.update');
        Route::get('/property-assignments/people/{custodian}/form', [PropertyAssignmentController::class, 'personForm'])->whereNumber('custodian')->name('property-assignments.person.form');
        Route::get('/property-assignments/rooms/{room}', [PropertyAssignmentController::class, 'room'])->whereNumber('room')->name('property-assignments.room');
        Route::post('/property-assignments/equipment/{equipment}', [PropertyAssignmentController::class, 'store'])->whereNumber('equipment')->name('property-assignments.store');
        Route::post('/property-assignments/batch', [PropertyAssignmentController::class, 'storeBatch'])->name('property-assignments.batch');
        Route::post('/property-assignments/computer-sets', [PropertyAssignmentController::class, 'storeComputerSet'])->name('property-assignments.computer-set');
        Route::post('/property-assignments/{assignment}/return', [PropertyAssignmentController::class, 'returnAssignment'])->whereNumber('assignment')->name('property-assignments.return');

        // Computer sets (COMPSET tag + nested equipment membership)
        Route::get('/computer-sets', [ComputerSetController::class, 'index'])->name('computer-sets.index');
        Route::get('/computer-sets/available-equipment', [ComputerSetController::class, 'availableEquipment'])->name('computer-sets.available');
        Route::get('/computer-sets/available-zones', [ComputerSetController::class, 'availableZones'])->name('computer-sets.zones');
        Route::post('/computer-sets', [ComputerSetController::class, 'store'])->name('computer-sets.store');
        Route::get('/computer-sets/{id}', [ComputerSetController::class, 'show'])->whereNumber('id')->name('computer-sets.show');
        Route::put('/computer-sets/{id}', [ComputerSetController::class, 'update'])->whereNumber('id')->name('computer-sets.update');
        Route::post('/computer-sets/{id}/transfer', [ComputerSetController::class, 'transferRoom'])->whereNumber('id')->name('computer-sets.transfer');
        Route::post('/computer-sets/{id}/members', [ComputerSetController::class, 'syncMembers'])->whereNumber('id')->name('computer-sets.members.sync');
        Route::post('/computer-sets/{id}/members/add', [ComputerSetController::class, 'addMember'])->whereNumber('id')->name('computer-sets.members.add');
        Route::post('/computer-sets/{id}/members/remove', [ComputerSetController::class, 'removeMember'])->whereNumber('id')->name('computer-sets.members.remove');
        Route::post('/computer-sets/{id}/members/deploy', [ComputerSetController::class, 'deployMember'])->whereNumber('id')->name('computer-sets.members.deploy');
        Route::post('/computer-sets/{id}/members/return', [ComputerSetController::class, 'returnMember'])->whereNumber('id')->name('computer-sets.members.return');
        Route::post('/computer-sets/{id}/members/replace', [ComputerSetController::class, 'replaceMember'])->whereNumber('id')->name('computer-sets.members.replace');

        // ==========================================
        // REPORTS
        // ==========================================

        Route::get(
            '/reports/make',
            [AdminController::class, 'makeReport']
        )->name('reports.make');

        Route::post(
            '/reports/make',
            [AdminController::class, 'storeMakeReport']
        )->name('reports.make.store');

        Route::get(
            '/reports',
            [AdminController::class, 'systemReports']
        )->name('reports.index');

        Route::get(
            '/reports/approval-logs',
            [AdminController::class, 'approvalLogs']
        )->name('reports.approval-logs');

        Route::get(
            '/reports/audit-logs',
            [AdminController::class, 'auditLogs']
        )->name('reports.audit-logs');

        Route::get(
            '/reports/maintenance-history',
            [AdminController::class, 'maintenanceHistory']
        )->name('reports.maintenance-history');

        Route::get(
            '/reports/receiving',
            [AdminController::class, 'receivingSummary']
        )->name('reports.receiving');

        Route::get(
            '/reports/procurement-history',
            [AdminController::class, 'procurementHistory']
        )->name('reports.procurement-history');

        Route::get(
            '/reports/user-login-logs',
            [AdminController::class, 'userLoginLogs']
        )->name('reports.user-login-logs');

        // ==========================================
        // SETTINGS
        // ==========================================

        Route::get(
            '/settings/campus-setup-pin',
            [AdminController::class, 'campusSetupPin']
        )->name('settings.campus-setup-pin');

        Route::post(
            '/settings/campus-setup-pin',
            [AdminController::class, 'updateCampusSetupPin']
        )->name('settings.campus-setup-pin.update');

        Route::get(
            '/settings/maintenance-settings',
            [AdminController::class, 'maintenanceSettings']
        )->name('settings.maintenance-settings');

        Route::get(
            '/settings/notification-settings',
            [AdminController::class, 'notificationSettings']
        )->name('settings.notification-settings');

        Route::get(
            '/settings/system-settings',
            [AdminController::class, 'systemSettings']
        )->name('settings.system-settings');

        Route::get(
            '/settings/borrow-fees',
            [AdminController::class, 'borrowFees']
        )->name('settings.borrow-fees');

        Route::post(
            '/settings/borrow-fees',
            [AdminController::class, 'updateBorrowFees']
        )->name('settings.borrow-fees.update');

        Route::post(
            '/settings/report-sla',
            [AdminController::class, 'updateReportSla']
        )->name('settings.report-sla.update');

        // ==========================================
        // QUICK ACCESS MODAL CONTENT (AJAX)
        // ==========================================

        Route::get(
            '/quick-access/procurement-content',
            [AdminController::class, 'quickAccessProcurementContent']
        )->name('quick-access.procurement-content');

        Route::get(
            '/quick-access/signris-content',
            [AdminController::class, 'quickAccessSignRisContent']
        )->name('quick-access.signris-content');

        Route::get(
            '/quick-access/history-content',
            [AdminController::class, 'quickAccessHistoryContent']
        )->name('quick-access.history-content');

        Route::get(
            '/quick-access/users-content',
            [AdminController::class, 'quickAccessUsersContent']
        )->name('quick-access.users-content');

        Route::get(
            '/quick-access/reports-content',
            [AdminController::class, 'quickAccessReportsContent']
        )->name('quick-access.reports-content');

        Route::get(
            '/quick-access/settings-content',
            [AdminController::class, 'quickAccessSettingsContent']
        )->name('quick-access.settings-content');

    });

// =====================================================
// SCHOOL ADMINISTRATOR ROUTES
// =====================================================

Route::middleware(['auth', 'school_admin'])
    ->prefix('school-admin')
    ->name('school-admin.')
    ->group(function () use ($schoolAdminModuleRoutes, $schoolAdminRisActionRoutes, $requestExplorerRoute) {

        $requestExplorerRoute('requests.show');

        Route::get(
            '/dashboard',
            [\App\Http\Controllers\SchoolAdminController::class, 'dashboard']
        )->name('dashboard');

        // Officer-in-Charge (OIC) Delegation Management
        Route::get('/oic', [\App\Http\Controllers\OicManagementController::class, 'index'])->name('oic.index');
        Route::post('/oic', [\App\Http\Controllers\OicManagementController::class, 'store'])->name('oic.store');
        Route::post('/oic/{oicId}/extend', [\App\Http\Controllers\OicManagementController::class, 'extend'])->whereNumber('oicId')->name('oic.extend');
        Route::post('/oic/{oicId}/revoke', [\App\Http\Controllers\OicManagementController::class, 'revoke'])->whereNumber('oicId')->name('oic.revoke');

        // Borrowing Fines & Penalty Management (with change history)
        Route::get('/borrowing-fees', [\App\Http\Controllers\SchoolAdminController::class, 'borrowFees'])->name('borrowing-fees.index');
        Route::post('/borrowing-fees', [\App\Http\Controllers\SchoolAdminController::class, 'updateBorrowFees'])->name('borrowing-fees.update');

        // Petty Cash & Reimbursement Approvals
        Route::get('/petty-cash', [\App\Http\Controllers\PettyCashController::class, 'adminIndex'])->name('pc.index');
        Route::post('/petty-cash/{id}/approve', [\App\Http\Controllers\PettyCashController::class, 'approve'])->whereNumber('id')->name('pc.approve');
        Route::post('/petty-cash/{id}/return', [\App\Http\Controllers\PettyCashController::class, 'returnForRevision'])->whereNumber('id')->name('pc.return');
        Route::post('/petty-cash/{id}/reject', [\App\Http\Controllers\PettyCashController::class, 'reject'])->whereNumber('id')->name('pc.reject');
        Route::get('/petty-cash/{id}/attachments/{attachmentId}', [\App\Http\Controllers\PettyCashController::class, 'downloadAttachment'])
            ->whereNumber(['id', 'attachmentId'])
            ->name('pc.attachment');

        Route::get(
            '/notifications',
            [\App\Http\Controllers\SchoolAdminController::class, 'notifications']
        )->name('notifications');

        Route::get(
            '/profile',
            [AccountSettingsController::class, 'profile']
        )->name('profile');

        Route::post(
            '/profile',
            [AccountSettingsController::class, 'updateProfile']
        )->name('profile.update');

        Route::post(
            '/profile/picture',
            [AccountSettingsController::class, 'updateProfilePicture']
        )->name('profile.picture');

        Route::delete(
            '/profile/picture',
            [AccountSettingsController::class, 'removeProfilePicture']
        )->name('profile.picture.remove');

        Route::get(
            '/security',
            [AccountSettingsController::class, 'security']
        )->name('security');

        Route::put(
            '/security/password',
            [AccountSettingsController::class, 'updatePassword']
        )->name('security.password');

        // Semester inspections: monitor only (running a campaign stays with Maintenance)
        Route::get(
            '/semester-inspections',
            [SemesterInspectionController::class, 'index']
        )->name('semester-inspections.index');

        Route::get(
            '/semester-inspections/{id}',
            [SemesterInspectionController::class, 'show']
        )->whereNumber('id')->name('semester-inspections.show');

        // Disposal: view only, finalized (Disposed) equipment
        Route::get(
            '/disposal',
            [MaintenanceController::class, 'disposal']
        )->name('disposal.index');

        // Departments: view only (Administrator manages create/edit/archive)
        Route::get('/departments', [DepartmentController::class, 'index'])->name('departments.index');
        Route::get('/departments/{department}', [DepartmentController::class, 'show'])
            ->whereNumber('department')
            ->name('departments.show');

        // Faculty & Staff: view-only identity (Administrator manages edits)
        Route::get('/persons/{id}', [PersonController::class, 'show'])
            ->whereNumber('id')
            ->name('persons.show');

        $schoolAdminModuleRoutes();
        $schoolAdminRisActionRoutes();

        // =====================================================
        // ATP / Purchase Orders / Request Checks
        // (moved from Accounting — School Administrator approves)
        // =====================================================

        Route::post(
            '/saved-signatures',
            [AccountingController::class, 'storeSavedSignature']
        )->name('saved-signatures.store');

        Route::delete(
            '/saved-signatures/{signature}',
            [AccountingController::class, 'destroySavedSignature']
        )->whereNumber('signature')->name('saved-signatures.destroy');

        Route::redirect('/authority-to-purchase', '/school-admin/request-check')->name('atp.index');
        Route::get('/authority-to-purchase/export-pdf', [AccountingController::class, 'exportAtpPdf'])->name('atp.export-pdf');
        Route::get('/authority-to-purchase/{id}/preview', [AccountingController::class, 'previewAtpForm'])
            ->whereNumber('id')
            ->name('atp.preview');
        Route::get('/authority-to-purchase/{id}', [AccountingController::class, 'showAtp'])->whereNumber('id')->name('atp.show');
        Route::post('/authority-to-purchase/{id}/approve', [AccountingController::class, 'approveAtp'])->whereNumber('id')->name('atp.approve');
        Route::post('/authority-to-purchase/{id}/revise', [AccountingController::class, 'reviseAtp'])->whereNumber('id')->name('atp.revise');

        // Purchase Orders retired — redirect day-to-day SA work to ATP review.
        Route::redirect('/purchase-orders', '/school-admin/authority-to-purchase')->name('purchase-orders.index');
        Route::get('/purchase-orders/{id}', fn () => redirect('/school-admin/authority-to-purchase'))->whereNumber('id')->name('purchase-orders.show');
        Route::post('/purchase-orders/{id}/approve', fn () => redirect('/school-admin/authority-to-purchase')->with('error', 'Purchase Orders are no longer used. Review each Authority to Purchase instead.'))->whereNumber('id')->name('purchase-orders.approve');
        Route::post('/purchase-orders/{id}/revise', fn () => redirect('/school-admin/authority-to-purchase')->with('error', 'Purchase Orders are no longer used. Review each Authority to Purchase instead.'))->whereNumber('id')->name('purchase-orders.revise');

        Route::get('/ris/{id}', [AccountingController::class, 'showRis'])->whereNumber('id')->name('ris.show');
        Route::get('/ris/{id}/attachments/{attachmentId}', [AccountingController::class, 'downloadRisAttachment'])
            ->whereNumber(['id', 'attachmentId'])
            ->name('ris.attachment');

        Route::get('/request-check', [AccountingController::class, 'requestCheck'])->name('rfc.index');
        Route::get('/request-check/export-pdf', [AccountingController::class, 'exportRfcPdf'])->name('rfc.export-pdf');
        Route::get('/request-check/{id}/preview', [AccountingController::class, 'previewRfcForm'])
            ->whereNumber('id')
            ->name('rfc.preview');
        Route::get('/request-check/{id}', [AccountingController::class, 'showRequestCheck'])->whereNumber('id')->name('rfc.show');
        Route::post('/request-check/{id}/approve', [AccountingController::class, 'approveRequestCheck'])->whereNumber('id')->name('rfc.approve');
        Route::post('/request-check/{id}/revise', [AccountingController::class, 'reviseRequestCheck'])->whereNumber('id')->name('rfc.revise');
        Route::post('/request-check/{id}/release-funds', [AccountingController::class, 'releaseFunds'])->whereNumber('id')->name('rfc.release-funds');
        Route::get('/request-check/{id}/attachments/{attachmentId}', [AccountingController::class, 'downloadRfcAttachment'])
            ->whereNumber(['id', 'attachmentId'])
            ->name('rfc.attachment');

        Route::get('/revision-images/{revisionId}/{index}', [\App\Http\Controllers\DocumentRevisionImageController::class, 'show'])
            ->whereNumber(['revisionId', 'index'])
            ->name('document-revision-image');
    });

// =====================================================
// SCHOOL SUPPLY / MATERIAL OFFICER ROUTES
// =====================================================

Route::middleware(['auth', 'supply_officer'])
    ->prefix('supply-officer')
    ->name('supply-officer.')
    ->group(function () use ($requestExplorerRoute) {
        $requestExplorerRoute('requests.show');

        Route::get('/dashboard', [\App\Http\Controllers\SupplyOfficerController::class, 'dashboard'])->name('dashboard');
        Route::get('/dashboard/preview/ris/{ris}', [\App\Http\Controllers\SupplyOfficerController::class, 'previewIncomingRis'])
            ->whereNumber('ris')
            ->name('dashboard.preview-ris');
        Route::get('/dashboard/preview/atp/{atp}', [\App\Http\Controllers\SupplyOfficerController::class, 'previewAtp'])
            ->whereNumber('atp')
            ->name('dashboard.preview-atp');
        Route::get('/notifications', [\App\Http\Controllers\SupplyOfficerController::class, 'notifications'])->name('notifications');
        Route::get('/incoming-ris', [\App\Http\Controllers\SupplyOfficerController::class, 'incomingRis'])->name('incoming-ris');
        Route::get('/incoming-ris/{risId}', [\App\Http\Controllers\SupplyOfficerController::class, 'showIncomingRis'])
            ->whereNumber('risId')
            ->name('incoming-ris.show');
        Route::get('/incoming-ris/{risId}/attachments/{attachmentId}', [\App\Http\Controllers\SupplyOfficerController::class, 'downloadIncomingRisAttachment'])
            ->whereNumber(['risId', 'attachmentId'])
            ->name('incoming-ris.attachment');

        Route::get('/profile', [AccountSettingsController::class, 'profile'])->name('profile');
        Route::post('/profile', [AccountSettingsController::class, 'updateProfile'])->name('profile.update');
        Route::post('/profile/picture', [AccountSettingsController::class, 'updateProfilePicture'])->name('profile.picture');
        Route::delete('/profile/picture', [AccountSettingsController::class, 'removeProfilePicture'])->name('profile.picture.remove');
        Route::get('/security', [AccountSettingsController::class, 'security'])->name('security');
        Route::put('/security/password', [AccountSettingsController::class, 'updatePassword'])->name('security.password');

        Route::get('/authority-to-purchase', [AuthorityToPurchaseController::class, 'index'])->name('atp.index');
        Route::get('/authority-to-purchase/create', [AuthorityToPurchaseController::class, 'create'])->name('atp.create');
        Route::post('/authority-to-purchase', [AuthorityToPurchaseController::class, 'store'])->name('atp.store');
        Route::get('/authority-to-purchase/export-blank-xlsx', [AuthorityToPurchaseController::class, 'exportBlankExcel'])->name('atp.export-blank-xlsx');
        Route::get('/authority-to-purchase/export-blank-docx', [AuthorityToPurchaseController::class, 'exportBlankWord'])->name('atp.export-blank-docx');
        Route::get('/authority-to-purchase/{id}', [AuthorityToPurchaseController::class, 'show'])->name('atp.show');
        Route::get('/authority-to-purchase/{id}/edit', [AuthorityToPurchaseController::class, 'edit'])->name('atp.edit');
        Route::put('/authority-to-purchase/{id}', [AuthorityToPurchaseController::class, 'update'])->name('atp.update');
        Route::post('/authority-to-purchase/{id}/submit', [AuthorityToPurchaseController::class, 'submit'])->name('atp.submit');
        Route::post('/authority-to-purchase/{id}/release-purchaser', [AuthorityToPurchaseController::class, 'releaseToPurchaser'])->name('atp.release-purchaser');
        Route::post('/authority-to-purchase/{id}/payment-path', [AuthorityToPurchaseController::class, 'choosePaymentPath'])->name('atp.payment-path');
        Route::post('/authority-to-purchase/ris/{risId}/payment-path', [AuthorityToPurchaseController::class, 'chooseGroupPaymentPath'])->name('atp.group-payment-path');
        Route::post('/authority-to-purchase/ris/{risId}/archive', [AuthorityToPurchaseController::class, 'archiveGroup'])->name('atp.group-archive');
        Route::post('/authority-to-purchase/ris/{risId}/restore', [AuthorityToPurchaseController::class, 'restoreGroup'])->name('atp.group-restore');
        Route::post('/authority-to-purchase/{id}/received-by', [AuthorityToPurchaseController::class, 'updateReceivedByName'])->name('atp.received-by');
        Route::post('/authority-to-purchase/{id}/archive', [AuthorityToPurchaseController::class, 'archive'])->name('atp.archive');
        Route::post('/authority-to-purchase/{id}/cancel-draft', [AuthorityToPurchaseController::class, 'cancelDraft'])->name('atp.cancel-draft');
        Route::post('/authority-to-purchase/{id}/restore', [AuthorityToPurchaseController::class, 'restore'])->name('atp.restore');
        Route::get('/authority-to-purchase/{id}/export-xlsx', [AuthorityToPurchaseController::class, 'exportExcel'])->name('atp.export-xlsx');
        Route::get('/authority-to-purchase/{id}/export-docx', [AuthorityToPurchaseController::class, 'exportWord'])->name('atp.export-docx');

        // Catalog quick-add used by ATP Unit dropdown (same as Purchaser RIS/ATP/RR).
        Route::post('/uom/quick-store', [\App\Http\Controllers\UomController::class, 'quickStore'])->name('uom.quick-store');
        Route::post('/brands/quick-store', [\App\Http\Controllers\BrandController::class, 'quickStore'])->name('brands.quick-store');
        Route::post('/items/quick-store', [\App\Http\Controllers\ItemController::class, 'quickStore'])->name('items.quick-store');

        Route::post(
            '/reviewer-reassign/{type}/{id}',
            \App\Http\Controllers\ReviewerReassignController::class
        )->whereIn('type', ['atp', 'ris', 'rfc', 'rr', 'liq', 'po'])
            ->name('reviewer.reassign');

        Route::post('/ris/saved-signatures', [RisController::class, 'storeSavedSignature'])->name('ris.saved-signatures.store');
        Route::delete('/ris/saved-signatures/{signature}', [RisController::class, 'destroySavedSignature'])
            ->whereNumber('signature')
            ->name('ris.saved-signatures.destroy');
        Route::get('/ris/attachments/{attachmentId}/download', [RisController::class, 'downloadAttachment'])->name('ris.attachments.download');
        Route::get('/revision-images/{revisionId}/{index}', [\App\Http\Controllers\DocumentRevisionImageController::class, 'show'])
            ->whereNumber(['revisionId', 'index'])
            ->name('document-revision-image');
    });

/*
|--------------------------------------------------------------------------
| LOGOUT
|--------------------------------------------------------------------------
*/

Route::post('/logout',
    [AuthenticatedSessionController::class, 'destroy']
)->middleware('auth')->name('logout');

/*
|--------------------------------------------------------------------------
| AUTH ROUTES
|--------------------------------------------------------------------------
*/







// =====================================================
// PUT HERE THE MAINTENANCE PERSONNEL ROUTES BELOW
// =====================================================

// MICROSOFT LOGIN

Route::get(
    '/auth/microsoft',
    [MicrosoftController::class, 'redirectToMicrosoft']
)->middleware('throttle:30,1')->name('auth.microsoft.redirect');

Route::get(
    '/auth/microsoft/callback',
    [MicrosoftController::class, 'handleMicrosoftCallback']
)->middleware('throttle:30,1')->name('auth.microsoft.callback');



// MAINTENANCE PERSONNEL

Route::middleware(['auth', 'maintenance'])->group(function () {

    Route::get(
        '/maintenance/dashboard',
        [MaintenanceController::class, 'dashboard']
    );

    Route::get(
        '/maintenance/dashboard/metrics',
        [MaintenanceController::class, 'dashboardMetrics']
    )->name('maintenance.dashboard.metrics');

    Route::get(
        '/maintenance/building-layout',
        [MaintenanceController::class, 'buildingLayout']
    )->name('maintenance.building-layout');

    Route::get(
        '/maintenance/building-layout/status',
        [\App\Http\Controllers\AdminOperationsController::class, 'buildingLayoutStatus']
    )->name('maintenance.building-layout.status');

    Route::get(
        '/maintenance/building-layout/rooms/{room}',
        [\App\Http\Controllers\AdminOperationsController::class, 'buildingLayoutRoomDetail']
    )->name('maintenance.building-layout.room');

    Route::get(
        '/maintenance/settings/profile',
        [AccountSettingsController::class, 'profile']
    )->name('maintenance.settings.profile');

    Route::post(
        '/maintenance/settings/profile',
        [AccountSettingsController::class, 'updateProfile']
    )->name('maintenance.settings.profile.update');

    Route::post(
        '/maintenance/settings/profile/picture',
        [AccountSettingsController::class, 'updateProfilePicture']
    )->name('maintenance.settings.profile.picture');

    Route::delete(
        '/maintenance/settings/profile/picture',
        [AccountSettingsController::class, 'removeProfilePicture']
    )->name('maintenance.settings.profile.picture.remove');

    Route::get(
        '/maintenance/settings/security',
        [AccountSettingsController::class, 'security']
    )->name('maintenance.settings.security');

    Route::put(
        '/maintenance/settings/security/password',
        [AccountSettingsController::class, 'updatePassword']
    )->name('maintenance.settings.security.password');

    Route::get(
        '/maintenance/reports/incoming',
        [MaintenanceController::class, 'incomingReports']
    );

    Route::get(
        '/maintenance/reports/urgent',
        [MaintenanceController::class, 'urgentReports']
    );

    Route::get(
        '/maintenance/reports/pending',
        [MaintenanceController::class, 'pendingReports']
    );

    Route::get(
        '/maintenance/reports/processing',
        [MaintenanceController::class, 'processingReports']
    );

    Route::get(
        '/maintenance/reports/resolved',
        [MaintenanceController::class, 'resolvedReports']
    );

    Route::get(
        '/maintenance/reports/replacement',
        [MaintenanceController::class, 'replacementReports']
    );

    Route::get(
        '/maintenance/reports/rejected',
        [MaintenanceController::class, 'rejectedReports']
    );
});



/*
|--------------------------------------------------------------------------
| MAINTENANCE REPORT MANAGEMENT
|--------------------------------------------------------------------------
*/

Route::middleware(['auth', 'maintenance'])->group(function () {

    /*
    |--------------------------------------------------------------------------
    | REPORT DASHBOARD
    |--------------------------------------------------------------------------
    */

    Route::get(
        '/maintenance/reports/incoming',
        [MaintenanceController::class, 'incomingReports']
    );

    Route::get(
        '/maintenance/reports/urgent',
        [MaintenanceController::class, 'urgentReports']
    );

    Route::get(
        '/maintenance/reports/pending',
        [MaintenanceController::class, 'pendingReports']
    );

    Route::get(
        '/maintenance/reports/processing',
        [MaintenanceController::class, 'processingReports']
    );

    Route::get(
        '/maintenance/reports/resolved',
        [MaintenanceController::class, 'resolvedReports']
    );

    Route::get(
        '/maintenance/reports/replacement',
        [MaintenanceController::class, 'replacementReports']
    );

    Route::get(
        '/maintenance/reports/rejected',
        [MaintenanceController::class, 'rejectedReports']
    );

    /*
    |--------------------------------------------------------------------------
    | REPORT OPERATIONS
    |--------------------------------------------------------------------------
    */

    Route::get(
        '/maintenance/reports/assign/{id}',
        [MaintenanceController::class, 'assignReportPage']
    );

    Route::post(
        '/maintenance/reports/assign/{id}',
        [MaintenanceController::class, 'assignReport'
    ]);

    Route::get(
        '/maintenance/reports/findings/{id}',
        [MaintenanceController::class, 'addFindings']
    );

    Route::get(
        '/maintenance/reports/update-status/{id}',
        [MaintenanceController::class, 'updateStatusPage']
    );

    Route::post(
        '/maintenance/reports/update-status/{id}',
        [MaintenanceController::class, 'updateStatus']
    );

    Route::get(
        '/maintenance/reports/{id}/replacement-stock',
        [MaintenanceController::class, 'replacementStock']
    )->whereNumber('id')->name('maintenance.reports.replacement-stock');

    Route::post(
        '/maintenance/reports/{id}/severity',
        [MaintenanceController::class, 'updateReportSeverity']
    )->whereNumber('id')->name('maintenance.reports.severity.update');

    Route::get(
        '/maintenance/reports/log',
        [MaintenanceController::class, 'createWalkInReport']
    )->name('maintenance.reports.log');

    Route::post(
        '/maintenance/reports/log',
        [MaintenanceController::class, 'storeReport']
    )->name('maintenance.reports.log.store');

});

Route::middleware(['auth', 'maintenance'])->group(function () {

    // =====================================================
    // TODAY'S REPORTS
    // =====================================================

    Route::get(
        '/maintenance/reports/today',
        [MaintenanceController::class, 'todayReports']
    );

    Route::get(
        '/maintenance/activities',
        [MaintenanceController::class, 'activities']
    )->name('maintenance.activities.index');

});


/*
|--------------------------------------------------------------------------
| REPORTER ROUTES
|--------------------------------------------------------------------------
*/

use App\Http\Controllers\ReporterController;

Route::get(
    '/',
    [ReporterController::class, 'index']
);

Route::view(
    '/reporter-faq',
    'landing.faq'
)->name('reporter.faq');

Route::view(
    '/campus-helpdesk',
    'landing.helpdesk'
)->name('reporter.helpdesk');

Route::get(
    '/submit-report',
    [ReporterController::class, 'submitReport']
);

Route::post(
    '/store-report',
    [ReporterController::class, 'storeReport']
)->middleware('throttle:20,1')->name('reports.store');

Route::post(
    '/reporter/verify',
    [ReporterController::class, 'verifyPin']
)->middleware('throttle:20,1')->name('reporter.pin.verify');

Route::get(
    '/reporter/session',
    [ReporterController::class, 'pinSession']
)->name('reporter.pin.session');

Route::post(
    '/reporter/exit',
    [ReporterController::class, 'exitPin']
)->name('reporter.pin.exit');

Route::post(
    '/reporter/pin/forgot',
    [ReporterController::class, 'forgotPin']
)->middleware('throttle:10,1')->name('reporter.pin.forgot');

Route::get(
    '/reporter/pin/reset/{token}',
    [ReporterController::class, 'showPinReset']
)->name('reporter.pin.reset');

Route::post(
    '/reporter/pin/reset/{token}',
    [ReporterController::class, 'completePinReset']
)->middleware('throttle:10,1')->name('reporter.pin.reset.complete');

Route::post(
    '/report-severity/preview',
    [ReporterController::class, 'previewSeverity']
)->middleware('throttle:60,1')->name('reports.severity.preview');

Route::get(
    '/get-equipment/{roomId}',
    [ReporterController::class, 'getEquipmentByRoom']
);


Route::get(
    '/equipment/{qrCode}',
    [MaintenanceController::class, 'equipmentByQr']
)->middleware('auth');


/*
|--------------------------------------------------------------------------
| REPORTER VALIDATION
|--------------------------------------------------------------------------
*/

Route::get(

    '/get-reporter/{employeeId}',

    [ReporterController::class, 'getReporter']

)->middleware('throttle:60,1');

Route::get(
    '/get-custodian/{employeeId}',
    [\App\Http\Controllers\PropertyAssignmentController::class, 'getCustodianByEmployee']
)->middleware('throttle:60,1');

Route::get(
    '/get-reporter/{employeeId}/assigned-equipment',
    [ReporterController::class, 'getAssignedEquipment']
)->middleware('throttle:30,1');



/*
|--------------------------------------------------------------------------
| REPORTER VALIDATION
|--------------------------------------------------------------------------
*/

//AUTO SUGGESTION
Route::get(
    '/get-suggestions/{equipmentId}',
    [ReporterController::class, 'getSuggestions']
);

Route::get(
    '/get-issue-checks/{equipmentId}',
    [ReporterController::class, 'getIssueChecks']
)->whereNumber('equipmentId')->middleware('throttle:60,1');

Route::post(
    '/reporter/self-fixed',
    [ReporterController::class, 'selfFixed']
)->middleware('throttle:20,1');

Route::get(
    '/reporter/borrow/bootstrap',
    [ReporterController::class, 'borrowBootstrap']
)->middleware('throttle:30,1')->name('reporter.borrow.bootstrap');

Route::get(
    '/reporter/borrow/status',
    [ReporterController::class, 'borrowStatus']
)->middleware('throttle:30,1')->name('reporter.borrow.status');

Route::get(
    '/reporter/report-equipment/qr/{qr}',
    [\App\Http\Controllers\Api\MobileReportController::class, 'equipmentByQr']
)->where('qr', '.*')->middleware('throttle:60,1')->name('reporter.report.qr');

Route::get(
    '/reporter/borrow/qr/{qr}',
    [ReporterController::class, 'borrowEquipmentByQr']
)->where('qr', '.*')->middleware('throttle:60,1')->name('reporter.borrow.qr');

Route::post(
    '/reporter/borrow',
    [ReporterController::class, 'storeTeacherBorrowing']
)->middleware('throttle:10,1')->name('reporter.borrow.store');

Route::post(
    '/reporter/borrow/urgent-request',
    [ReporterController::class, 'storeUrgentBorrowRequest']
)->middleware('throttle:10,1')->name('reporter.borrow.urgent-request');

Route::put(
    '/reporter/borrow/{slipNo}',
    [ReporterController::class, 'updateTeacherBorrowing']
)->middleware('throttle:15,1')->name('reporter.borrow.update');

Route::post(
    '/reporter/borrow/{slipNo}/cancel',
    [ReporterController::class, 'cancelTeacherBorrowing']
)->middleware('throttle:15,1')->name('reporter.borrow.cancel');


/*
|--------------------------------------------------------------------------
| SHARED WITH THE ADMIN PORTAL (Maintenance role or Administrator)
| All equipment register, deployed, disposal list, inspection monitor.
| Inventory lives at /admin/inventory (full) and /maintenance/equipment/inventory (transfer only).
|--------------------------------------------------------------------------
*/

Route::middleware(['auth', 'maintenance:admin'])->group(function () {

    // Shared report detail (Maintenance + Admin portals)
    Route::get(
        '/maintenance/reports/details/{id}',
        [MaintenanceController::class, 'reportDetails']
    );

    // All equipment register + deployed
    Route::get(
        '/maintenance/equipment/all',
        [MaintenanceController::class, 'equipmentInventory']
    );

    Route::get(
        '/maintenance/equipment/deployed',
        [MaintenanceController::class, 'deployedStocks']
    );

    Route::get(
        '/maintenance/equipment/audit-pack/{id}',
        [MaintenanceController::class, 'equipmentAuditPack']
    );

    // Disposed equipment list
    Route::get(
        '/maintenance/disposal',
        [MaintenanceController::class, 'disposal']
    );

    // Semester inspections: monitor only (running a campaign stays with Maintenance)
    Route::get(
        '/maintenance/semester-inspections',
        [SemesterInspectionController::class, 'index']
    )->name('maintenance.semester-inspections.index');

    Route::get(
        '/maintenance/semester-inspections/{id}',
        [SemesterInspectionController::class, 'show']
    )->whereNumber('id')->name('maintenance.semester-inspections.show');

    Route::get(
        '/maintenance/replacement-suggestions',
        [SemesterInspectionController::class, 'replacementSuggestions']
    )->name('maintenance.replacement-suggestions');

});

/*
|--------------------------------------------------------------------------
| EQUIPMENT DETAILS FOR ANY SIGNED-IN STAFF
| Report cards in the Purchaser and Admin portals open these.
|--------------------------------------------------------------------------
*/

Route::middleware(['auth'])->group(function () {

    Route::get(
        '/maintenance/equipment/view/{id}',
        [MaintenanceController::class, 'viewEquipment']
    );

    Route::get(
        '/maintenance/equipment/history/{id}',
        [MaintenanceController::class, 'getEquipmentHistory']
    );

    Route::get(
        '/maintenance/equipment/transfers/{id}',
        [MaintenanceController::class, 'getTransferHistory']
    );

    Route::get(
        '/maintenance/equipment/lifecycle/{id}',
        [MaintenanceController::class, 'equipmentLifecycle']
    );

    Route::get(
        '/maintenance/equipment/timeline/{id}',
        [MaintenanceController::class, 'equipmentTimeline']
    );

    Route::get(
        '/maintenance/equipment/qr-image/{code}',
        [QRController::class, 'qrImage']
    );

});

/*
|--------------------------------------------------------------------------
| MAINTENANCE ONLY
| Everything below until the prefixed maintenance group needs the Maintenance role.
|--------------------------------------------------------------------------
*/

Route::middleware(['auth', 'maintenance'])->group(function () {

Route::get(
    '/maintenance/reports',
    [MaintenanceController::class, 'allReports']
);


Route::post(
    '/maintenance/reports/archive/{id}',
    [MaintenanceController::class, 'archiveReport']
);

Route::post(
    '/maintenance/reports/restore/{id}',
    [MaintenanceController::class, 'restoreReport']
);



/*
|--------------------------------------------------------------------------
| EQUIPMENT MODULE
|--------------------------------------------------------------------------
*/

// Inventory for Maintenance: view storage stock and transfer it (adding/editing is in the admin portal)
Route::get(
    '/maintenance/equipment/inventory',
    [MaintenanceController::class, 'equipmentInventory']
);

Route::post(
    '/maintenance/equipment/inventory/status/{id}',
    [MaintenanceController::class, 'updateEquipmentStatus']
)->whereNumber('id');

Route::get(
    '/maintenance/equipment/inventory/export-pdf',
    [MaintenanceController::class, 'exportEquipmentInventoryPdf']
)->name('maintenance.equipment.inventory.export-pdf');

Route::get(
    '/maintenance/equipment/deployed/export-pdf',
    [MaintenanceController::class, 'exportDeployedEquipmentPdf']
)->name('maintenance.equipment.deployed.export-pdf');

Route::get(
    '/maintenance/equipment/transfer',
    [MaintenanceController::class, 'equipmentTransferHistory']
);

Route::post(
    '/maintenance/equipment/transfer',
    [MaintenanceController::class, 'transferEquipment']
);

Route::post(
    '/maintenance/equipment/transfer-batch',
    [MaintenanceController::class, 'transferEquipmentBatch']
);

// Transfers by non-administrators wait here for the Administrator's approval
Route::get(
    '/maintenance/equipment/transfer-requests',
    [MaintenanceController::class, 'transferRequests']
);

Route::post(
    '/maintenance/equipment/transfer-requests/{id}/cancel',
    [MaintenanceController::class, 'cancelTransferRequest']
)->whereNumber('id');

Route::post(
    '/maintenance/equipment/history/store',
    [MaintenanceController::class, 'storeMaintenanceHistory']
);



// ==============================
// QR ROUTES
// QR Tools lives at /admin/qr-tools; the dashboard camera scanner stays here.
// ==============================

Route::get('/maintenance/equipment/qr-tools', function (\Illuminate\Http\Request $request) {
    if (\App\Support\RoleAccess::isAdmin($request->user())) {
        return redirect()->route('admin.qr-tools.index', $request->query());
    }

    return redirect('/maintenance/dashboard')->with('status', 'QR Tools is now handled by the Administrator.');
});

Route::get(
    '/equipment/qr/{code}',
    [QRController::class, 'showByQrCode']
)->name('equipment.qr.history');

Route::post(
    '/maintenance/equipment/qr/scan',
    [QRController::class, 'scanQr']
)->name('maintenance.equipment.qr.scan');

// =====================================================
// EQUIPMENT CATEGORY ROUTES
// Lives at /admin/equipment/categories; old Maintenance links land there or on the dashboard.
// =====================================================

Route::get('/maintenance/equipment/categories', function (\Illuminate\Http\Request $request) {
    if (\App\Support\RoleAccess::isAdmin($request->user())) {
        return redirect()->route('admin.equipment-categories.index', $request->query());
    }

    return redirect('/maintenance/dashboard')->with('status', 'Equipment categories are now managed by the Administrator.');
});

// Suggested issues live at /admin/equipment/suggested-issues; old Maintenance links land there or on the dashboard.
Route::get('/maintenance/equipment/suggested-issues/{rest?}', function (\Illuminate\Http\Request $request, ?string $rest = null) {
    if (\App\Support\RoleAccess::isAdmin($request->user())) {
        return redirect(url('/admin/equipment/suggested-issues'.($rest ? '/'.$rest : '')).($request->getQueryString() ? '?'.$request->getQueryString() : ''));
    }

    return redirect('/maintenance/dashboard')->with('status', 'Suggested issues are now managed by the Administrator.');
})->where('rest', '[0-9]+/checks');

Route::get(
    '/maintenance/equipment/history',
    [MaintenanceController::class, 'equipmentHistory']
);


/*
|--------------------------------------------------------------------------
| BORROWING MODULE
| Lives at /admin/borrowing; old Maintenance links land there or on the dashboard.
|--------------------------------------------------------------------------
*/
Route::get('/maintenance/borrowing', function (\Illuminate\Http\Request $request) {
    if (\App\Support\RoleAccess::isAdmin($request->user())) {
        return redirect()->route('admin.borrowing.index', $request->query());
    }

    return redirect('/maintenance/dashboard')->with('status', 'Borrowing is now handled by the Administrator.');
});


Route::patch(
    '/maintenance/equipment/{equipment}',
    [InfrastructureController::class, 'updateEquipment']
)->name('maintenance.equipment.update');

/*
|--------------------------------------------------------------------------
| INFRASTRUCTURE
|--------------------------------------------------------------------------


Route::get(
    '/maintenance/infrastructure',
    [MaintenanceController::class, 'infrastructure']
);

Route::post(
    '/maintenance/buildings/store',
    [MaintenanceController::class, 'storeBuilding']
);

Route::post(
    '/maintenance/buildings/update/{id}',
    [MaintenanceController::class, 'updateBuilding']
);

Route::delete(
    '/maintenance/buildings/delete/{id}',
    [MaintenanceController::class, 'deleteBuilding']
);

Route::post(
    '/maintenance/floors/store',
    [MaintenanceController::class, 'storeFloor']
);

Route::post(
    '/maintenance/floors/update/{id}',
    [MaintenanceController::class, 'updateFloor']
);

Route::delete(
    '/maintenance/floors/delete/{id}',
    [MaintenanceController::class, 'deleteFloor']
);

Route::post(
    '/maintenance/rooms/store',
    [MaintenanceController::class, 'storeRoom']
);

Route::post(
    '/maintenance/rooms/update/{id}',
    [MaintenanceController::class, 'updateRoom']
);

Route::delete(
    '/maintenance/rooms/delete/{id}',
    [MaintenanceController::class, 'deleteRoom']
);



Route::get(
    '/maintenance/rooms/{id}',
    [MaintenanceController::class, 'roomDetails']
);*/

// =====================================================
// TODAY'S MAINTENANCE SCHEDULES
// =====================================================

Route::get(
    '/maintenance/schedules/today',
    [MaintenanceController::class, 'todaySchedules']
);


/*
|--------------------------------------------------------------------------
| CREATE SCHEDULE
|--------------------------------------------------------------------------
*/

Route::get(
    '/maintenance/lifespan-broadcasts',
    [MaintenanceController::class, 'lifespanBroadcasts']
)->name('maintenance.lifespan-broadcasts.index');

Route::post(
    '/maintenance/lifespan-broadcasts/{equipment}',
    [MaintenanceController::class, 'updateLifespanBroadcast']
)->whereNumber('equipment')->name('maintenance.lifespan-broadcasts.update');

Route::get(
    '/maintenance/schedules/all',
    [MaintenanceController::class, 'allSchedules']
);

Route::get(
    '/maintenance/schedules',
    [MaintenanceController::class, 'schedules']
);

Route::post(
    '/maintenance/schedules/store',
    [MaintenanceController::class, 'storeSchedule']
);

// Room inspections: recurring checks of a whole room (the "Room" type of Maintenance Schedule)
Route::get('/maintenance/schedules/rooms', [RoomInspectionController::class, 'index'])->name('maintenance.room-inspections.index');
Route::post('/maintenance/schedules/rooms', [RoomInspectionController::class, 'store'])->name('maintenance.room-inspections.store');
Route::get('/maintenance/schedules/rooms/{id}/history', [RoomInspectionController::class, 'history'])->whereNumber('id')->name('maintenance.room-inspections.history');
Route::post('/maintenance/schedules/rooms/{id}/inspect', [RoomInspectionController::class, 'inspect'])->whereNumber('id')->name('maintenance.room-inspections.inspect');
Route::post('/maintenance/schedules/rooms/{id}/reschedule', [RoomInspectionController::class, 'reschedule'])->whereNumber('id')->name('maintenance.room-inspections.reschedule');
Route::delete('/maintenance/schedules/rooms/{id}', [RoomInspectionController::class, 'destroy'])->whereNumber('id')->name('maintenance.room-inspections.destroy');

/*
|--------------------------------------------------------------------------
| SEMESTER CAMPUS INSPECTIONS
|--------------------------------------------------------------------------
*/

// Old create page; now opens the "New campaign" modal on the list
Route::get(
    '/maintenance/semester-inspections/create',
    [SemesterInspectionController::class, 'create']
)->name('maintenance.semester-inspections.create');

Route::post(
    '/maintenance/semester-inspections',
    [SemesterInspectionController::class, 'store']
)->name('maintenance.semester-inspections.store');

Route::post(
    '/maintenance/semester-inspections/{id}/inspect/{itemId}',
    [SemesterInspectionController::class, 'inspect']
)->whereNumber('id')->whereNumber('itemId')->name('maintenance.semester-inspections.inspect');

Route::post(
    '/maintenance/semester-inspections/{id}/complete',
    [SemesterInspectionController::class, 'complete']
)->whereNumber('id')->name('maintenance.semester-inspections.complete');

Route::post(
    '/maintenance/semester-inspections/{id}/cancel',
    [SemesterInspectionController::class, 'cancel']
)->whereNumber('id')->name('maintenance.semester-inspections.cancel');

Route::post(
    '/maintenance/semester-inspections/{id}/archive',
    [SemesterInspectionController::class, 'archive']
)->whereNumber('id')->name('maintenance.semester-inspections.archive');

Route::post(
    '/maintenance/semester-inspections/{id}/activate',
    [SemesterInspectionController::class, 'activate']
)->whereNumber('id')->name('maintenance.semester-inspections.activate');

Route::post(
    '/maintenance/replacement-suggestions/{equipmentId}',
    [SemesterInspectionController::class, 'markForReplacement']
)->whereNumber('equipmentId')->name('maintenance.replacement-suggestions.mark');

/*
|--------------------------------------------------------------------------
| COMPLETE SCHEDULE
|--------------------------------------------------------------------------
*/

Route::post(
    '/maintenance/schedules/complete/',
    [MaintenanceController::class, 'completeSchedule']
);

/*
|--------------------------------------------------------------------------
| RESCHEDULE
|--------------------------------------------------------------------------
*/

Route::post(
    '/maintenance/schedules/reschedule',
    [MaintenanceController::class, 'rescheduleSchedule']
);

/*
|--------------------------------------------------------------------------
| DELETE
|--------------------------------------------------------------------------
*/

Route::delete(
    '/maintenance/schedules/delete',
    [MaintenanceController::class, 'deleteSchedule']
);


/*
|--------------------------------------------------------------------------
| DISPOSAL
|--------------------------------------------------------------------------
| The Disposal module (restore, finalize, archive) lives under /admin/disposal.
| Maintenance disposals become requests the Administrator approves.
*/

Route::post(
    '/maintenance/disposal/store',
    [MaintenanceController::class, 'storeDisposal']
);

Route::post(
    '/maintenance/disposal/mark-replaced',
    [MaintenanceController::class, 'markEquipmentReplacedNoSuccessor']
)->name('maintenance.disposal.mark-replaced');

Route::get(
    '/maintenance/disposal/requests',
    [MaintenanceController::class, 'disposalRequests']
)->name('maintenance.disposal.requests');

Route::post(
    '/maintenance/disposal/requests/{id}/cancel',
    [MaintenanceController::class, 'cancelDisposalRequest']
)->whereNumber('id')->name('maintenance.disposal.requests.cancel');







// =====================================================
// NOTIFICATIONS PAGE
// =====================================================

Route::get(
    '/maintenance/notifications',
    [MaintenanceController::class, 'notifications']
);


// =====================================================
// MARK ALL AS READ
// KEEP STATIC ROUTE BEFORE DYNAMIC ROUTES
// =====================================================

Route::post(
    '/maintenance/notifications/mark-all-read',
    [MaintenanceController::class, 'markAllNotificationsAsRead']
);


// =====================================================
// OPEN SINGLE NOTIFICATION
// =====================================================

Route::get(
    '/maintenance/notifications/{id}/open',
    [MaintenanceController::class, 'openNotification']
);

});

Route::middleware([
    'auth',
    'maintenance',
])
    ->prefix('maintenance')
    ->name('maintenance.')
    ->group(function () use ($requestExplorerRoute) {

    $requestExplorerRoute('requests.show');

    // =====================================================
    // DASHBOARD
    // =====================================================

    Route::get(
        '/dashboard',
        [MaintenanceController::class, 'dashboard']
    )->name('dashboard');


    // =====================================================
    // NOTIFICATIONS PAGE
    // =====================================================

    Route::get(
        '/notifications',
        [MaintenanceController::class, 'notifications']
    )->name('notifications');


    // =====================================================
    // MARK ALL NOTIFICATIONS AS READ
    // =====================================================

    Route::post(
        '/notifications/mark-all-read',
        [
            MaintenanceController::class,
            'markAllNotificationsAsRead'
        ]
    )->name('notifications.mark-all-read');


    // =====================================================
    // OPEN NOTIFICATION
    // =====================================================

    Route::get(
        '/notifications/{id}/open',
        [
            MaintenanceController::class,
            'openNotification'
        ]
    )->name('notifications.open');

});

// Shared with the admin portal: people and property accountability.
Route::middleware([
    'auth',
    'maintenance:admin',
])
    ->prefix('maintenance')
    ->name('maintenance.')
    ->group(function () {

    // =====================================================
    // PROPERTY ASSIGNMENT (accountable person per item)
    // =====================================================

    Route::get(
        '/property-assignments',
        [PropertyAssignmentController::class, 'index']
    )->name('property-assignments.index');

    // Computer sets are Admin-only — send old Maintenance bookmarks to Admin.
    Route::get('/computer-sets/{rest?}', function (\Illuminate\Http\Request $request, ?string $rest = null) {
        $target = '/admin/computer-sets'.($rest ? '/'.$rest : '');
        $qs = $request->getQueryString();

        return redirect($target.($qs ? '?'.$qs : ''));
    })->where('rest', '.*')->name('computer-sets.redirect');

    Route::get('/personnel-directory', [PersonnelDirectoryController::class, 'index'])->name('personnel-directory.index');
    Route::get('/personnel-directory/export-pdf', [PersonnelDirectoryController::class, 'exportPdf'])->name('personnel-directory.export-pdf');

    Route::get('/persons/search', [PersonController::class, 'search'])->name('persons.search');

    Route::get(
        '/property-assignments/people/create',
        [PropertyAssignmentController::class, 'createPerson']
    )->name('property-assignments.people.create');

    Route::post(
        '/property-assignments/people',
        [PropertyAssignmentController::class, 'storePerson']
    )->name('property-assignments.people.store');

    Route::post(
        '/property-assignments/people/import-reporters',
        [PropertyAssignmentController::class, 'importReporters']
    )->name('property-assignments.people.import');

    Route::get(
        '/property-assignments/people/{custodian}',
        [PropertyAssignmentController::class, 'person']
    )->whereNumber('custodian')->name('property-assignments.person');

    Route::get(
        '/property-assignments/people/{custodian}/edit',
        [PropertyAssignmentController::class, 'editPerson']
    )->whereNumber('custodian')->name('property-assignments.people.edit');

    Route::put(
        '/property-assignments/people/{custodian}',
        [PropertyAssignmentController::class, 'updatePerson']
    )->whereNumber('custodian')->name('property-assignments.people.update');

    Route::get(
        '/property-assignments/people/{custodian}/form',
        [PropertyAssignmentController::class, 'personForm']
    )->whereNumber('custodian')->name('property-assignments.person.form');

    Route::get(
        '/property-assignments/rooms/{room}',
        [PropertyAssignmentController::class, 'room']
    )->whereNumber('room')->name('property-assignments.room');

    Route::post(
        '/equipment/{equipment}/assignments',
        [PropertyAssignmentController::class, 'store']
    )->whereNumber('equipment')->name('property-assignments.store');

    Route::post(
        '/property-assignments/batch',
        [PropertyAssignmentController::class, 'storeBatch']
    )->name('property-assignments.batch');

    Route::post(
        '/property-assignments/computer-sets',
        [PropertyAssignmentController::class, 'storeComputerSet']
    )->name('property-assignments.computer-set');

    Route::post(
        '/property-assignments/{assignment}/return',
        [PropertyAssignmentController::class, 'returnAssignment']
    )->whereNumber('assignment')->name('property-assignments.return');


    // =====================================================
    // LEGACY PROCUREMENT URLs → Purchaser portal
    // (workflow lives in Purchaser; multi-role users switch portals)
    // =====================================================

    $legacyProcurementRedirects = [
        'procurement' => 'purchaser/procurement',
        'ris' => 'purchaser/ris',
        'authority-to-purchase' => 'purchaser/authority-to-purchase',
        'request-check' => 'purchaser/request-check',
        'receiving-reports' => 'purchaser/receiving-reports',
        'liquidation-reports' => 'purchaser/liquidation-reports',
        'procurement-records' => 'purchaser/procurement-records',
        'suppliers' => 'purchaser/suppliers',
        'file-maintenance' => 'purchaser/file-maintenance',
        'brands' => 'purchaser/brands',
        'uom' => 'purchaser/uom',
        'categories' => 'purchaser/categories',
        'subcategories' => 'purchaser/subcategories',
    ];

    foreach ($legacyProcurementRedirects as $from => $to) {
        Route::any('/'.$from.'/{path?}', function (?string $path = null) use ($to) {
            $target = '/'.$to.($path !== null && $path !== '' ? '/'.$path : '');
            $query = request()->getQueryString();

            return redirect($query ? $target.'?'.$query : $target);
        })->where('path', '.*');
    }

});











// =====================================================
// PUT HERE THE PURCHASER ROUTES BELOW
// =====================================================


// =====================================================
// PURCHASER ROUTES
// =====================================================

Route::middleware([
    'auth',
    'purchaser',
])
    ->prefix('purchaser')
    ->name('purchaser.')
    ->group(function () use ($requestExplorerRoute) {

        $requestExplorerRoute('requests.show');

        // =====================================================
        // PURCHASER DASHBOARD
        // =====================================================

        Route::get(
            '/dashboard',
            [PurchaserController::class, 'dashboard']
        )->name('dashboard');

        Route::get(
            '/dashboard/preview/{type}/{id}',
            [PurchaserController::class, 'dashboardPreview']
        )->where('type', 'ris|atp|rfc|rr|liq')->whereNumber('id')->name('dashboard.preview');

        Route::get(
            '/notifications',
            [PurchaserController::class, 'notifications']
        )->name('notifications');

        Route::get('/profile', [AccountSettingsController::class, 'profile'])->name('profile');
        Route::post('/profile', [AccountSettingsController::class, 'updateProfile'])->name('profile.update');
        Route::post('/profile/picture', [AccountSettingsController::class, 'updateProfilePicture'])->name('profile.picture');
        Route::delete('/profile/picture', [AccountSettingsController::class, 'removeProfilePicture'])->name('profile.picture.remove');
        Route::get('/security', [AccountSettingsController::class, 'security'])->name('security');
        Route::put('/security/password', [AccountSettingsController::class, 'updatePassword'])->name('security.password');


        // =====================================================
        // PROCUREMENT WORKFLOW (shared with maintenance)
        // =====================================================

        require __DIR__.'/procurement-workflow.php';


        // =====================================================
        // PURCHASE HISTORY (per purchaser account)
        // =====================================================

        Route::get(
            '/history',
            [\App\Http\Controllers\PurchaserHistoryController::class, 'index']
        )->name('history.index');


        // =====================================================
        // BRAND DEFECT INSIGHTS (procurement forecasting)
        // =====================================================

        Route::get(
            '/brand-insights',
            [\App\Http\Controllers\BrandDefectInsightsController::class, 'index']
        )->name('brand-insights.index');

        Route::post(
            '/brand-insights/{brand}/avoid',
            [\App\Http\Controllers\BrandDefectInsightsController::class, 'toggleAvoid']
        )->whereNumber('brand')->name('brand-insights.avoid');

        Route::post(
            '/brand-insights/flag',
            [\App\Http\Controllers\BrandDefectInsightsController::class, 'flagByName']
        )->name('brand-insights.flag');


        // =====================================================
        // SUPPLIER DELIVERY INSIGHTS (bad-record ranking)
        // =====================================================

        Route::get(
            '/supplier-insights',
            [\App\Http\Controllers\SupplierDeliveryInsightsController::class, 'index']
        )->name('supplier-insights.index');

        Route::post(
            '/supplier-insights/{supplier}/caution',
            [\App\Http\Controllers\SupplierDeliveryInsightsController::class, 'toggleCaution']
        )->whereNumber('supplier')->name('supplier-insights.caution');


        // =====================================================
        // CASH INSTALLMENT TERMS (maintenance)
        // =====================================================

        Route::get(
            '/installment-terms',
            [\App\Http\Controllers\InstallmentTermController::class, 'index']
        )->name('installment-terms.index');

        Route::post(
            '/installment-terms',
            [\App\Http\Controllers\InstallmentTermController::class, 'store']
        )->name('installment-terms.store');

        Route::post(
            '/installment-terms/quick-store',
            [\App\Http\Controllers\InstallmentTermController::class, 'quickStore']
        )->name('installment-terms.quick-store');

        Route::put(
            '/installment-terms/{term}',
            [\App\Http\Controllers\InstallmentTermController::class, 'update']
        )->whereNumber('term')->name('installment-terms.update');

        Route::delete(
            '/installment-terms/{term}',
            [\App\Http\Controllers\InstallmentTermController::class, 'destroy']
        )->whereNumber('term')->name('installment-terms.destroy');

        Route::post(
            '/installment-terms/intervals/quick-store',
            [\App\Http\Controllers\InstallmentTermController::class, 'quickStoreInterval']
        )->name('installment-terms.intervals.quick-store');

        Route::post(
            '/installment-terms/intervals',
            [\App\Http\Controllers\InstallmentTermController::class, 'storeInterval']
        )->name('installment-terms.intervals.store');

        Route::put(
            '/installment-terms/intervals/{interval}',
            [\App\Http\Controllers\InstallmentTermController::class, 'updateInterval']
        )->whereNumber('interval')->name('installment-terms.intervals.update');

        Route::delete(
            '/installment-terms/intervals/{interval}',
            [\App\Http\Controllers\InstallmentTermController::class, 'destroyInterval']
        )->whereNumber('interval')->name('installment-terms.intervals.destroy');

        Route::get(
            '/payment-methods',
            [\App\Http\Controllers\PaymentMethodController::class, 'index']
        )->name('payment-methods.index');

        Route::post(
            '/payment-methods',
            [\App\Http\Controllers\PaymentMethodController::class, 'store']
        )->name('payment-methods.store');

        Route::put(
            '/payment-methods/{id}',
            [\App\Http\Controllers\PaymentMethodController::class, 'update']
        )->whereNumber('id')->name('payment-methods.update');

        Route::post(
            '/payment-methods/{id}/toggle',
            [\App\Http\Controllers\PaymentMethodController::class, 'toggleActive']
        )->whereNumber('id')->name('payment-methods.toggle');

        Route::delete(
            '/payment-methods/{id}',
            [\App\Http\Controllers\PaymentMethodController::class, 'destroy']
        )->whereNumber('id')->name('payment-methods.destroy');


        // =====================================================
        // PURCHASER URGENT REPORTS
        // =====================================================

        Route::get(
            '/reports/urgent',
            [PurchaserController::class, 'urgentReports']
        )->name('reports.urgent');

        Route::post(
            '/reports/urgent/{reportId}/accept',
            [PurchaserController::class, 'acceptUrgentReport']
        )->name('reports.urgent.accept');

        Route::post(
            '/reports/urgent/{reportId}/reject',
            [PurchaserController::class, 'rejectUrgentReport']
        )->name('reports.urgent.reject');

        Route::post(
            '/reports/urgent/{reportId}/resolve',
            [PurchaserController::class, 'resolveUrgentReport']
        )->name('reports.urgent.resolve');

        Route::post(
            '/reports/urgent/{reportId}/replacement',
            [PurchaserController::class, 'replaceUrgentReport']
        )->name('reports.urgent.replacement');

        Route::post(
            '/reports/urgent/{reportId}/archive',
            [PurchaserController::class, 'archiveUrgentReport']
        )->name('reports.urgent.archive');

        Route::post(
            '/reports/urgent/{reportId}/restore',
            [PurchaserController::class, 'restoreUrgentReport']
        )->name('reports.urgent.restore');

    });



// =====================================================
// PUT HERE THE PRESIDENT ROUTES BELOW
// =====================================================

// =====================================================
// PRESIDENT ROUTES
// =====================================================

Route::middleware([
    'auth',
    'president',
])
    ->prefix('president')
    ->name('president.')
    ->group(function () use ($requestExplorerRoute) {

        $requestExplorerRoute('requests.show');

        // =====================================================
        // DASHBOARD
        // =====================================================

        Route::get(
            '/dashboard',
            [PresidentController::class, 'dashboard']
        )->name('dashboard');

        // Officer-in-Charge (OIC) Delegation Management
        Route::get('/oic', [\App\Http\Controllers\OicManagementController::class, 'index'])->name('oic.index');
        Route::post('/oic', [\App\Http\Controllers\OicManagementController::class, 'store'])->name('oic.store');
        Route::post('/oic/{oicId}/extend', [\App\Http\Controllers\OicManagementController::class, 'extend'])->whereNumber('oicId')->name('oic.extend');
        Route::post('/oic/{oicId}/revoke', [\App\Http\Controllers\OicManagementController::class, 'revoke'])->whereNumber('oicId')->name('oic.revoke');

        // Petty Cash & Reimbursement Approvals
        Route::get('/petty-cash', [\App\Http\Controllers\PettyCashController::class, 'adminIndex'])->name('pc.index');
        Route::post('/petty-cash/{id}/approve', [\App\Http\Controllers\PettyCashController::class, 'approve'])->whereNumber('id')->name('pc.approve');
        Route::post('/petty-cash/{id}/return', [\App\Http\Controllers\PettyCashController::class, 'returnForRevision'])->whereNumber('id')->name('pc.return');
        Route::post('/petty-cash/{id}/reject', [\App\Http\Controllers\PettyCashController::class, 'reject'])->whereNumber('id')->name('pc.reject');
        Route::get('/petty-cash/{id}/attachments/{attachmentId}', [\App\Http\Controllers\PettyCashController::class, 'downloadAttachment'])
            ->whereNumber(['id', 'attachmentId'])
            ->name('pc.attachment');

        Route::get('/dashboard/preview/{type}/{id}', [PresidentController::class, 'dashboardPreview'])
            ->where('type', 'atp')
            ->whereNumber('id')
            ->name('dashboard.preview');

        // =====================================================
        // APPROVALS
        // =====================================================

        Route::get(
            '/approvals',
            [PresidentController::class, 'approvals']
        )->name('approvals');

        // =====================================================
        // CANVASS APPROVALS (Forwarded above budget limit)
        // =====================================================

        Route::get(
            '/canvass-review',
            [\App\Http\Controllers\CanvassReviewController::class, 'index']
        )->name('canvass-review.index');

        Route::get(
            '/canvass-review/export-pdf',
            [\App\Http\Controllers\CanvassReviewController::class, 'exportPdf']
        )->name('canvass-review.export-pdf');

        Route::get(
            '/canvass-review/{canvassId}',
            [\App\Http\Controllers\CanvassReviewController::class, 'show']
        )->whereNumber('canvassId')->name('canvass-review.show');

        Route::get(
            '/canvass-review/{canvassId}/print',
            [\App\Http\Controllers\CanvassReviewController::class, 'print']
        )->whereNumber('canvassId')->name('canvass-review.print');

        Route::get(
            '/canvass-review/attachments/{attachmentId}/preview',
            [\App\Http\Controllers\CanvassController::class, 'previewAttachment']
        )->whereNumber('attachmentId')->name('canvass-review.attachments.preview');

        Route::get(
            '/canvass-review/attachments/{attachmentId}/download',
            [\App\Http\Controllers\CanvassController::class, 'downloadAttachment']
        )->whereNumber('attachmentId')->name('canvass-review.attachments.download');

        Route::post(
            '/canvass-review/{canvassId}/start-review',
            [\App\Http\Controllers\CanvassReviewController::class, 'startReview']
        )->whereNumber('canvassId')->name('canvass-review.start-review');

        Route::post(
            '/canvass-review/{canvassId}/items/{itemId}/approve',
            [\App\Http\Controllers\CanvassReviewController::class, 'approveItem']
        )->whereNumber(['canvassId', 'itemId'])->name('canvass-review.items.approve');

        Route::post(
            '/canvass-review/{canvassId}/items/{itemId}/return',
            [\App\Http\Controllers\CanvassReviewController::class, 'returnItem']
        )->whereNumber(['canvassId', 'itemId'])->name('canvass-review.items.return');

        Route::post(
            '/canvass-review/{canvassId}/items/{itemId}/reject',
            [\App\Http\Controllers\CanvassReviewController::class, 'rejectItem']
        )->whereNumber(['canvassId', 'itemId'])->name('canvass-review.items.reject');

        Route::post(
            '/canvass-review/{canvassId}/bulk-approve',
            [\App\Http\Controllers\CanvassReviewController::class, 'bulkApprove']
        )->whereNumber('canvassId')->name('canvass-review.bulk-approve');

        Route::post(
            '/canvass-review/{canvassId}/bulk-return',
            [\App\Http\Controllers\CanvassReviewController::class, 'bulkReturn']
        )->whereNumber('canvassId')->name('canvass-review.bulk-return');

        Route::post(
            '/canvass-review/{canvassId}/bulk-reject',
            [\App\Http\Controllers\CanvassReviewController::class, 'bulkReject']
        )->whereNumber('canvassId')->name('canvass-review.bulk-reject');

        Route::get(
            '/approvals/history',
            [PresidentController::class, 'approvalHistory']
        )->name('approvals.history');

        Route::get(
            '/direct-approvals',
            [PresidentController::class, 'directApprovals']
        )->name('direct-approvals');

        Route::get(
            '/direct-approvals/{ris}/proof',
            [PresidentController::class, 'downloadDirectApprovalProof']
        )->whereNumber('ris')->name('direct-approvals.proof');

        Route::get(
            '/ris/{ris}/forward-attachment',
            [PresidentController::class, 'downloadForwardAttachment']
        )->whereNumber('ris')->name('ris.forward-attachment');

        Route::get(
            '/ris/{ris}/forward-attachment/{attachment}',
            [PresidentController::class, 'downloadForwardAttachmentFile']
        )->whereNumber('ris')->where('attachment', '[0-9]+|legacy')->name('ris.forward-attachment.file');

        Route::get(
            '/approvals/digital-signature',
            [PresidentController::class, 'digitalSignature']
        )->name('approvals.digital-signature');

        // =====================================================
        // REPORTS
        // =====================================================

        Route::get(
            '/reports/approved',
            [PresidentController::class, 'approvedReports']
        )->name('reports.approved');

        Route::get(
            '/reports/monthly-summary',
            [PresidentController::class, 'monthlySummary']
        )->name('reports.monthly-summary');

        Route::get('/procurement-records', [ProcurementRecordPackageController::class, 'presidentIndex'])->name('procurement-records.index');
        Route::get('/procurement-records/{package}/view/{type}/{docId}', [ProcurementRecordPackageController::class, 'presidentViewDocument'])->name('procurement-records.view');
        Route::get('/procurement-records/{package}/export/{type}/{docId}/{format}', [ProcurementRecordPackageController::class, 'presidentExportDocument'])->name('procurement-records.export');
        Route::get('/procurement-records/{package}/attachments/{attachmentId}', [ProcurementRecordPackageController::class, 'presidentDownloadAttachment'])->name('procurement-records.attachment');
        Route::get('/procurement-records/{id}', [ProcurementRecordPackageController::class, 'presidentShow'])->name('procurement-records.show');

        // =====================================================
        // APPROVAL DECISION ENDPOINTS
        // =====================================================

        Route::get(
            '/approvals/ris/{ris}/approve-form',
            [PresidentController::class, 'approveForm']
        )->name('approvals.ris.approve-form');

        Route::post(
            '/approvals/ris/decide',
            [PresidentController::class, 'decideRis']
        )->name('approvals.ris.decide');

        Route::post(
            '/approvals/ris/return-revision',
            [PresidentController::class, 'returnRisForRevision']
        )->name('approvals.ris.return-revision');

        Route::post(
            '/approvals/saved-signatures',
            [PresidentController::class, 'storeSavedSignature']
        )->name('approvals.saved-signatures.store');

        Route::delete(
            '/approvals/saved-signatures/{signature}',
            [PresidentController::class, 'destroySavedSignature']
        )->whereNumber('signature')->name('approvals.saved-signatures.destroy');

        Route::post(
            '/approvals/procurement/decide',
            [PresidentController::class, 'decideProcurement']
        )->name('approvals.procurement.decide');

        // =====================================================
        // NOTIFICATIONS
        // =====================================================

        Route::get(
            '/notifications',
            [PresidentController::class, 'notifications']
        )->name('notifications');

        Route::post(
            '/notifications/mark-all-read',
            [PresidentController::class, 'markAllNotificationsAsRead']
        )->name('notifications.mark-all-read');

        Route::get(
            '/notifications/rejection-history',
            [PresidentController::class, 'rejectionHistory']
        )->name('notifications.rejection-history');

        Route::get(
            '/notifications/{id}/open',
            [PresidentController::class, 'openNotification']
        )->whereNumber('id')->name('notifications.open');

        // =====================================================
        // PROFILE / SECURITY
        // =====================================================

        Route::get(
            '/profile',
            [AccountSettingsController::class, 'profile']
        )->name('profile');

        Route::post(
            '/profile',
            [AccountSettingsController::class, 'updateProfile']
        )->name('profile.update');

        Route::post(
            '/profile/picture',
            [AccountSettingsController::class, 'updateProfilePicture']
        )->name('profile.picture');

        Route::delete(
            '/profile/picture',
            [AccountSettingsController::class, 'removeProfilePicture']
        )->name('profile.picture.remove');

        Route::get(
            '/security',
            [AccountSettingsController::class, 'security']
        )->name('security');

        Route::put(
            '/security/password',
            [AccountSettingsController::class, 'updatePassword']
        )->name('security.password');
        
        // =====================================================
        // PRESIDENT: PRINTABLE RIS FOR APPROVAL PREVIEW
        // =====================================================
        Route::get(
            '/ris/attachments/{attachmentId}/download',
            [RisController::class, 'downloadAttachment']
        )->name('ris.attachments.download');

        Route::get(
            '/ris/attachments/{attachmentId}/preview',
            [RisController::class, 'previewAttachment']
        )->name('ris.attachments.preview');

        Route::get(
            '/ris/{ris}/print',
            [PresidentController::class, 'viewRis']
        )
            ->name('ris.print');

        // =====================================================
        // PRESIDENT: RIS VIEWER (for preview)
        // =====================================================
        Route::get(
            '/ris/{ris}/view',
            [PresidentController::class, 'viewRis']
        )
            ->name('ris.view');

        Route::get(
            '/ris/{ris}/details',
            [PresidentController::class, 'risDetails']
        )->name('ris.details');

        Route::post(
            '/ris/{ris}/send-to-admin',
            [PresidentController::class, 'sendToAdmin']
        )->name('ris.send-to-admin');
     
     });




// =====================================================
// PUT HERE THE ACCOUNTING ROUTES BELOW
// =====================================================

Route::middleware(['auth', 'accounting'])
    ->prefix('accounting')
    ->group(function () use ($requestExplorerRoute) {

        $requestExplorerRoute('accounting.requests.show');

        Route::get('/dashboard', [AccountingController::class, 'dashboard']);
        Route::get('/dashboard/preview/{type}/{id}', [AccountingController::class, 'dashboardPreview'])
            ->where('type', 'rfc|liq|atp')
            ->whereNumber('id')
            ->name('accounting.dashboard.preview');

        Route::post(
            '/saved-signatures',
            [AccountingController::class, 'storeSavedSignature']
        )->name('accounting.saved-signatures.store');

        Route::delete(
            '/saved-signatures/{signature}',
            [AccountingController::class, 'destroySavedSignature']
        )->whereNumber('signature')->name('accounting.saved-signatures.destroy');

        // ATP / PO / RFC moved to School Administrator — keep bookmarks working
        Route::redirect('/authority-to-purchase', '/school-admin/authority-to-purchase');
        Route::get('/authority-to-purchase/{id}', fn ($id) => redirect('/school-admin/authority-to-purchase/'.$id))->whereNumber('id');
        Route::redirect('/purchase-orders', '/school-admin/authority-to-purchase');
        Route::get('/purchase-orders/{id}', fn () => redirect('/school-admin/authority-to-purchase'))->whereNumber('id');
        Route::redirect('/request-check', '/school-admin/request-check');
        Route::get('/request-check/{id}', fn ($id) => redirect('/school-admin/request-check/'.$id))->whereNumber('id');
        Route::get('/ris/{id}', fn ($id) => redirect('/school-admin/ris/'.$id))->whereNumber('id');

        Route::get('/approved-packages', [AccountingController::class, 'approvedPackages'])->name('accounting.approved-packages.index');
        Route::post('/approved-packages/batch-check-release', [AccountingController::class, 'batchMarkCheckReady'])->name('accounting.approved-packages.batch-check-release');
        Route::post('/approved-packages/batch-check-released', [AccountingController::class, 'batchMarkCheckReleased'])->name('accounting.approved-packages.batch-check-released');
        Route::post('/approved-packages/{id}/check-release', [AccountingController::class, 'markCheckReady'])->whereNumber('id')->name('accounting.approved-packages.check-release');
        Route::post('/approved-packages/{id}/check-released', [AccountingController::class, 'markCheckReleased'])->whereNumber('id')->name('accounting.approved-packages.check-released');
        Route::get('/liquidation-reports', [AccountingController::class, 'liquidationReports'])->name('accounting.liq.index');
        Route::get('/liquidation-reports/{id}/paper', [AccountingController::class, 'showLiquidationPaper'])->whereNumber('id');
        Route::get('/liquidation-reports/{id}', [AccountingController::class, 'showLiquidation']);
        Route::post('/liquidation-reports/{id}/approve', [AccountingController::class, 'approveLiquidation']);
        Route::post('/liquidation-reports/{id}/revise', [AccountingController::class, 'reviseLiquidation']);
        Route::get('/liquidation-reports/{id}/attachments/{attachmentId}', [AccountingController::class, 'downloadLiqAttachment']);
        Route::get('/liquidation-reports/{id}/export-xlsx', [LiquidationReportController::class, 'exportExcel'])->name('accounting.liq.export-xlsx');
        Route::get('/liquidation-reports/{id}/export-docx', [LiquidationReportController::class, 'exportWord'])->name('accounting.liq.export-docx');

        Route::get('/revision-images/{revisionId}/{index}', [\App\Http\Controllers\DocumentRevisionImageController::class, 'show'])
            ->whereNumber(['revisionId', 'index'])
            ->name('accounting.document-revision-image');

        Route::get('/history', [AccountingController::class, 'history']);
        Route::get('/financial-records', [AccountingController::class, 'financialRecords']);
        Route::get('/procurement-records', [ProcurementRecordPackageController::class, 'accountingIndex'])->name('accounting.procurement-records.index');
        Route::get('/procurement-records/{package}/view/{type}/{docId}', [ProcurementRecordPackageController::class, 'accountingViewDocument'])->name('accounting.procurement-records.view');
        Route::get('/procurement-records/{package}/export/{type}/{docId}/{format}', [ProcurementRecordPackageController::class, 'accountingExportDocument'])->name('accounting.procurement-records.export');
        Route::get('/procurement-records/{package}/attachments/{attachmentId}', [ProcurementRecordPackageController::class, 'accountingDownloadAttachment'])->name('accounting.procurement-records.attachment');
        Route::get('/procurement-records/{id}', [ProcurementRecordPackageController::class, 'accountingShow'])->name('accounting.procurement-records.show');
        Route::post('/procurement-records/{id}/forward-president', [ProcurementRecordPackageController::class, 'forwardToPresident'])->name('accounting.procurement-records.forward');
        Route::get('/notifications', [AccountingController::class, 'notifications']);

        Route::get('/profile', [AccountSettingsController::class, 'profile'])->name('accounting.profile');
        Route::post('/profile', [AccountSettingsController::class, 'updateProfile'])->name('accounting.profile.update');
        Route::post('/profile/picture', [AccountSettingsController::class, 'updateProfilePicture'])->name('accounting.profile.picture');
        Route::delete('/profile/picture', [AccountSettingsController::class, 'removeProfilePicture'])->name('accounting.profile.picture.remove');
        Route::get('/security', [AccountSettingsController::class, 'security'])->name('accounting.security');
        Route::put('/security/password', [AccountSettingsController::class, 'updatePassword'])->name('accounting.security.password');


    });




// =====================================================
// PUT HERE THE RECEIVING ROUTES BELOW
// =====================================================

Route::middleware(['auth', 'receiving'])
    ->prefix('receiving')
    ->group(function () use ($requestExplorerRoute) {

        $requestExplorerRoute('receiving.requests.show');

        Route::get('/dashboard', [ReceivingController::class, 'dashboard']);

        Route::get('/dashboard/preview/rr/{id}', [ReceivingController::class, 'dashboardPreviewRr'])
            ->whereNumber('id')
            ->name('receiving.dashboard.preview-rr');

        Route::get('/dashboard/preview/rfc/{id}', [ReceivingController::class, 'dashboardPreviewRfc'])
            ->whereNumber('id')
            ->name('receiving.dashboard.preview-rfc');

        Route::get('/profile', [AccountSettingsController::class, 'profile'])->name('receiving.profile');
        Route::post('/profile', [AccountSettingsController::class, 'updateProfile'])->name('receiving.profile.update');
        Route::post('/profile/picture', [AccountSettingsController::class, 'updateProfilePicture'])->name('receiving.profile.picture');
        Route::delete('/profile/picture', [AccountSettingsController::class, 'removeProfilePicture'])->name('receiving.profile.picture.remove');
        Route::get('/security', [AccountSettingsController::class, 'security'])->name('receiving.security');
        Route::put('/security/password', [AccountSettingsController::class, 'updatePassword'])->name('receiving.security.password');

        Route::get('/quick-access/{section}', [ReceivingController::class, 'quickAccessContent']);

        Route::get('/reports', [ReceivingController::class, 'reports'])->name('receiving.rr.index');
        Route::post(
            '/saved-signatures',
            [ReceivingController::class, 'storeSavedSignature']
        )->name('receiving.saved-signatures.store');
        Route::delete(
            '/saved-signatures/{signature}',
            [ReceivingController::class, 'destroySavedSignature']
        )->whereNumber('signature')->name('receiving.saved-signatures.destroy');
        Route::post('/reports/{id}/start-review', [ReceivingController::class, 'startRrReview'])->name('receiving.rr.start-review');
        Route::post('/reports/batch-second-count', [ReceivingController::class, 'batchSecondCount'])->name('receiving.rr.batch-second-count');
        Route::post('/reports/{id}/second-count', [ReceivingController::class, 'secondCount'])->name('receiving.rr.second-count');
        Route::post('/reports/{id}/return', [ReceivingController::class, 'returnRr'])->name('receiving.rr.return');
        Route::post('/reports/{id}/revise', [ReceivingController::class, 'reviseRr'])->name('receiving.rr.revise');
        Route::get('/revision-images/{revisionId}/{index}', [\App\Http\Controllers\DocumentRevisionImageController::class, 'show'])
            ->whereNumber(['revisionId', 'index'])
            ->name('receiving.document-revision-image');

        Route::get('/back-orders', [\App\Http\Controllers\BackOrderController::class, 'index'])->name('receiving.back-orders.index');
        Route::get('/back-orders/{id}/files/{kind}/{index}', [\App\Http\Controllers\BackOrderController::class, 'file'])
            ->whereNumber(['id', 'index'])
            ->whereIn('kind', ['proof', 'refund', 'replacement'])
            ->name('receiving.back-orders.file');

        Route::get('/delivered-items', [ReceivingController::class, 'deliveredItems']);

        Route::get('/inventory-update', [ReceivingController::class, 'inventoryUpdate']);

        Route::get('/official-receipts', [ReceivingController::class, 'officialReceipts']);

        Route::get('/supplier-records', [ReceivingController::class, 'supplierRecords']);

        Route::get('/history', [ReceivingController::class, 'history']);

        Route::get('/logs', [ReceivingController::class, 'receivingLogs']);

        Route::get('/notifications', [ReceivingController::class, 'notifications']);

        Route::get('/ris/{ris}/print', [ReceivingController::class, 'printRis']);

        Route::get('/reports/{report}/print', [ReceivingController::class, 'printReport']);

        Route::get('/export-pdf', [ReceivingController::class, 'exportTablePdf']);

    });

// =====================================================
// PETTY CASH OFFICER PORTAL
// =====================================================

Route::middleware(['auth', 'petty_cash_officer'])
    ->prefix('petty-cash')
    ->name('petty-cash.')
    ->group(function () {
        Route::get('/dashboard', [\App\Http\Controllers\PettyCashController::class, 'officerDashboard'])->name('dashboard');
        Route::get('/', [\App\Http\Controllers\PettyCashController::class, 'officerIndex'])->name('index');
        Route::post('/{id}/ready', [\App\Http\Controllers\PettyCashController::class, 'markReady'])->whereNumber('id')->name('ready');
        Route::post('/{id}/release', [\App\Http\Controllers\PettyCashController::class, 'markReleased'])->whereNumber('id')->name('release');
        Route::post('/{id}/return', [\App\Http\Controllers\PettyCashController::class, 'returnForRevision'])->whereNumber('id')->name('return');
        Route::post('/{id}/reject', [\App\Http\Controllers\PettyCashController::class, 'reject'])->whereNumber('id')->name('reject');
        Route::post('/{id}/submit-liquidation', [\App\Http\Controllers\PettyCashController::class, 'officerSubmitLiquidation'])->whereNumber('id')->name('submit-liquidation');
        Route::post('/{id}/verify-liquidation', [\App\Http\Controllers\PettyCashController::class, 'verifyLiquidation'])->whereNumber('id')->name('verify-liquidation');
        Route::post('/{id}/return-liquidation', [\App\Http\Controllers\PettyCashController::class, 'returnLiquidation'])->whereNumber('id')->name('return-liquidation');
        Route::post('/settings', [\App\Http\Controllers\PettyCashController::class, 'updateSettings'])->name('settings');
        Route::get('/{id}/attachments/{attachmentId}', [\App\Http\Controllers\PettyCashController::class, 'downloadAttachment'])
            ->whereNumber(['id', 'attachmentId'])
            ->name('attachment');
    });

Route::middleware(['auth'])->get(
    '/maintenance/report-card/{id}',
    [MaintenanceController::class, 'reportCard']
)->name('maintenance.report.card');

// =====================================================
// MESSAGING ROUTES
// =====================================================

Route::middleware(['auth'])
    ->prefix('messages')
    ->name('messages.')
    ->group(function () {

        Route::get(
            '/conversations',
            [MessageController::class, 'index']
        )->name('conversations.index');

        Route::get(
            '/users',
            [MessageController::class, 'users']
        )->name('users');

        Route::get(
            '/conversations/{conversation}',
            [MessageController::class, 'show']
        )->name('conversations.show');

        Route::get(
            '/conversations/{conversation}/messages',
            [MessageController::class, 'messages']
        )->name('conversations.messages');

        Route::post(
            '/conversations/{conversation}/send',
            [MessageController::class, 'store']
        )->name('conversations.send');

        Route::post(
            '/share-document',
            [MessageController::class, 'shareDocument']
        )->name('share-document');

        // Any authenticated user can open a shared procurement form in a new tab (view, not download).
        Route::get(
            '/documents/{type}/{id}',
            [MessageController::class, 'viewSharedDocument']
        )->whereNumber('id')
            ->where('type', 'ris|atp|rfc|dv|rr|liq|lr')
            ->name('documents.show');

        Route::get(
            '/documents/{type}/{id}/status',
            [MessageController::class, 'sharedDocumentStatus']
        )->whereNumber('id')
            ->where('type', 'ris|atp|rfc|dv|rr|liq|lr')
            ->name('documents.status');

        Route::post(
            '/documents/{type}/{id}/approve',
            [MessageController::class, 'approveSharedDocument']
        )->whereNumber('id')
            ->where('type', 'ris|atp|rfc|dv|rr|liq|lr')
            ->name('documents.approve');

        Route::get(
            '/documents/{type}/{id}/print',
            [MessageController::class, 'printSharedDocument']
        )->whereNumber('id')
            ->where('type', 'ris|atp|rfc|dv|rr|liq|lr')
            ->name('documents.print');

        Route::post(
            '/conversations/{conversation}/read',
            [MessageController::class, 'markAsRead']
        )->name('conversations.read');

        Route::post(
            '/conversations',
            [MessageController::class, 'storeConversation']
        )->name('conversations.store');

        Route::post(
            '/conversations/group',
            [MessageController::class, 'storeGroupConversation']
        )->name('conversations.group.store');

        Route::post(
            '/conversations/{conversation}/mute',
            [MessageController::class, 'muteConversation']
        )->name('conversations.mute');

        Route::post(
            '/conversations/{conversation}/unmute',
            [MessageController::class, 'unmuteConversation']
        )->name('conversations.unmute');

        Route::post(
            '/conversations/{conversation}/hide',
            [MessageController::class, 'hideConversation']
        )->name('conversations.hide');

        Route::post(
            '/conversations/{conversation}/unhide',
            [MessageController::class, 'unhideConversation']
        )->name('conversations.unhide');


        Route::delete(
            '/conversations/{conversation}',
            [MessageController::class, 'destroy']
        )->name('conversations.destroy');

        Route::delete(
            '/conversations/{conversation}',
            [MessageController::class, 'destroy']
        )->name('conversations.destroy');

        Route::post(
            '/upload',
            [MessageController::class, 'uploadAttachment']
        )->name('upload');

        Route::get(
            '/conversations/{conversation}/messages/{message}/attachments/{attachment}/view',
            [MessageController::class, 'viewAttachment']
        )->name('attachment.view');

        Route::get(
            '/conversations/{conversation}/messages/{message}/attachments/{attachment}/download',
            [MessageController::class, 'downloadAttachment']
        )->name('attachment.download');

        Route::post(
            '/conversations/{conversation}/messages/{message}/delivered',
            [MessageController::class, 'markAsDelivered']
        )->name('delivered');

        Route::post(
            '/conversations/{conversation}/messages/{message}/reaction',
            [MessageController::class, 'reactToMessage']
        )->name('reaction');

        Route::patch(
            '/conversations/{conversation}/messages/{message}/edit',
            [MessageController::class, 'editMessage']
        )->name('message.edit');

        Route::post(
            '/conversations/{conversation}/messages/{message}/unsend',
            [MessageController::class, 'unsendMessage']
        )->name('message.unsend');

        Route::delete(
            '/conversations/{conversation}/messages/{message}/remove',
            [MessageController::class, 'removeMessageForUser']
        )->name('message.remove');

        Route::post(
            '/conversations/{conversation}/messages/{message}/pin',
            [MessageController::class, 'pinMessage']
        )->name('message.pin');

        Route::post(
            '/conversations/{conversation}/messages/{message}/forward',
            [MessageController::class, 'forwardMessage']
        )->name('message.forward');


        Route::post(
            '/sync-delivered',
            [MessageController::class, 'syncDeliveredMessages']
        )->name('sync-delivered');

        Route::get(
            '/unread-count',
            [MessageController::class, 'unreadCount']
        )->name('unread-count');

        Route::post(
            '/conversations/{conversation}/typing',
            [MessageController::class, 'typing']
        )->name('typing');

        Route::get(
            '/conversations/{conversation}/pinned',
            [MessageController::class, 'pinnedMessages']
        )->name('pinned');

        Route::post(
            '/conversations/{conversation}/members',
            [MessageController::class, 'addGroupMembers']
        )->name('conversations.members.add');


        // LEAVE GROUP
        Route::post(
            '/conversations/{conversation}/leave',
            [MessageController::class, 'leaveGroup']
        )->name('conversations.leave');

        Route::patch(
            '/conversations/{conversation}/name',
            [MessageController::class, 'renameGroup']
        )->name('messages.conversations.rename');

        Route::post(
            '/conversations/{conversation}/image',
            [MessageController::class, 'updateGroupImage']
        )->name('conversations.image.update');

        Route::post(
            '/calls/signal',
            [MessageController::class, 'callSignal']
        )->name('calls.signal');


    });

// =====================================================
// USER ONLINE STATUS HEARTBEAT
// =====================================================

Route::post('/user/heartbeat', function () {

    // =============================================
    // MAKE SURE USER IS LOGGED IN
    // =============================================

    if (!auth()->check()) {
        return response()->json([
            'success' => false,
        ], 401);
    }
    // =============================================
    // UPDATE LAST ACTIVE TIME DIRECTLY
    // =============================================
    \Illuminate\Support\Facades\DB::table('users_table')
        ->where('user_id', auth()->user()->user_id)
        ->update([
            'last_active_at' => now(),
        ]);


    return response()->json([
        'success' => true,
        'last_active_at' => now(),
    ]);

})->middleware('auth');

Route::get('/user/csrf-token', function () {
    return response()->json([
        'token' => csrf_token(),
    ]);
})->middleware('auth');

require __DIR__.'/auth.php';