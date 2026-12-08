<?php

/**
 * Procurement workflow routes for the Purchaser portal.
 * Included inside the purchaser route group (prefix + name: purchaser.).
 */

use App\Http\Controllers\AuthorityToPurchaseController;
use App\Http\Controllers\BackOrderController;
use App\Http\Controllers\BrandController;
use App\Http\Controllers\CanvassController;
use App\Http\Controllers\DraftHandoverController;
use App\Http\Controllers\FileMaintenanceController;
use App\Http\Controllers\ItemCategoryController;
use App\Http\Controllers\ItemController;
use App\Http\Controllers\ItemSubCategoryController;
use App\Http\Controllers\LiquidationReportController;
use App\Http\Controllers\PettyCashController;
use App\Http\Controllers\ProcurementRecordPackageController;
use App\Http\Controllers\PurchaseOrderController;
use App\Http\Controllers\PurchaseRequestController;
use App\Http\Controllers\ReceivingReportController;
use App\Http\Controllers\ReplacementRequestController;
use App\Http\Controllers\RequestForCheckController;
use App\Http\Controllers\ReviewerReassignController;
use App\Http\Controllers\RisController;
use App\Http\Controllers\UomController;
use App\Support\ProcurementPortal;
use Illuminate\Support\Facades\Route;

// =====================================================
// PURCHASE REQUESTS (Pre-Canvass Approval by School Admin)
// =====================================================

Route::get('/purchase-requests', [PurchaseRequestController::class, 'index'])->name('pr.index');
Route::post('/purchase-requests', [PurchaseRequestController::class, 'store'])->name('pr.store');
Route::put('/purchase-requests/{id}', [PurchaseRequestController::class, 'update'])->whereNumber('id')->name('pr.update');
Route::post('/purchase-requests/{id}/archive', [PurchaseRequestController::class, 'archive'])->whereNumber('id')->name('pr.archive');
Route::post('/purchase-requests/{id}/restore', [PurchaseRequestController::class, 'restore'])->whereNumber('id')->name('pr.restore');

// =====================================================
// REPLACEMENT REQUESTS
// =====================================================

Route::get(
    '/procurement/replacement-requests',
    [ReplacementRequestController::class, 'index']
)->name('procurement.replacement-requests');

Route::get(
    '/procurement/replacement-requests/equipment/{equipmentId}',
    [ReplacementRequestController::class, 'equipment']
)->whereNumber('equipmentId')->name('procurement.replacement-requests.equipment');

Route::post(
    '/procurement/replacement-requests/{requestId}/approve',
    [ReplacementRequestController::class, 'approve']
)->name('procurement.replacement-requests.approve');

Route::post(
    '/procurement/replacement-requests/{requestId}/reject',
    [ReplacementRequestController::class, 'reject']
)->name('procurement.replacement-requests.reject');

Route::post(
    '/procurement/replacement-requests/{requestId}/archive',
    [ReplacementRequestController::class, 'archive']
)->name('procurement.replacement-requests.archive');

Route::post(
    '/procurement/replacement-requests/{requestId}/restore',
    [ReplacementRequestController::class, 'restore']
)->name('procurement.replacement-requests.restore');


// =====================================================
// PURCHASE CANVASS
// =====================================================

Route::get('/canvass', [CanvassController::class, 'index'])->name('canvass.index');
Route::get('/canvass/create', [CanvassController::class, 'create'])->name('canvass.create');
Route::post('/canvass', [CanvassController::class, 'store'])->name('canvass.store');
Route::get('/canvass/attachments/{attachmentId}/preview', [CanvassController::class, 'previewAttachment'])
    ->whereNumber('attachmentId')
    ->name('canvass.attachments.preview');
Route::get('/canvass/attachments/{attachmentId}/download', [CanvassController::class, 'downloadAttachment'])
    ->whereNumber('attachmentId')
    ->name('canvass.attachments.download');
Route::delete('/canvass/attachments/{attachmentId}', [CanvassController::class, 'destroyAttachment'])
    ->whereNumber('attachmentId')
    ->name('canvass.attachments.destroy');
Route::get('/canvass/{canvassId}', [CanvassController::class, 'show'])
    ->whereNumber('canvassId')
    ->name('canvass.show');
Route::get('/canvass/{canvassId}/edit', [CanvassController::class, 'edit'])
    ->whereNumber('canvassId')
    ->name('canvass.edit');
Route::put('/canvass/{canvassId}', [CanvassController::class, 'update'])
    ->whereNumber('canvassId')
    ->name('canvass.update');
Route::post('/canvass/{canvassId}/archive', [CanvassController::class, 'archive'])
    ->whereNumber('canvassId')
    ->name('canvass.archive');
Route::post('/canvass/{canvassId}/restore', [CanvassController::class, 'restore'])
    ->whereNumber('canvassId')
    ->name('canvass.restore');
Route::delete('/canvass/{canvassId}', [CanvassController::class, 'destroy'])
    ->whereNumber('canvassId')
    ->name('canvass.destroy');

// =====================================================
// PETTY CASH & REIMBURSEMENT
// =====================================================

Route::get('/petty-cash', [PettyCashController::class, 'index'])->name('pc.index');
Route::post('/petty-cash', [PettyCashController::class, 'store'])->name('pc.store');
Route::put('/petty-cash/{id}', [PettyCashController::class, 'update'])->whereNumber('id')->name('pc.update');
Route::post('/petty-cash/{id}/liquidate', [PettyCashController::class, 'submitLiquidation'])->whereNumber('id')->name('pc.liquidate');
Route::post('/petty-cash/{id}/archive', [PettyCashController::class, 'archive'])->whereNumber('id')->name('pc.archive');
Route::post('/petty-cash/{id}/restore', [PettyCashController::class, 'restore'])->whereNumber('id')->name('pc.restore');
Route::get('/petty-cash/{id}/attachments/{attachmentId}', [PettyCashController::class, 'downloadAttachment'])
    ->whereNumber(['id', 'attachmentId'])
    ->name('pc.attachment');


// =====================================================
// RIS
// =====================================================

Route::get('/ris', [RisController::class, 'index'])->name('ris.index');
Route::get('/ris/export-pdf', [\App\Http\Controllers\ProcurementListPdfController::class, 'ris'])->name('ris.export-pdf');
Route::post('/ris', [RisController::class, 'store'])->name('ris.store');
Route::post('/ris/saved-signatures', [RisController::class, 'storeSavedSignature'])->name('ris.saved-signatures.store');
Route::delete('/ris/saved-signatures/{signature}', [RisController::class, 'destroySavedSignature'])
    ->whereNumber('signature')
    ->name('ris.saved-signatures.destroy');
Route::get('/ris/attachments/{attachmentId}/download', [RisController::class, 'downloadAttachment'])
    ->name('ris.attachments.download');
Route::get('/ris/attachments/{attachmentId}/preview', [RisController::class, 'previewAttachment'])
    ->name('ris.attachments.preview');
Route::delete('/ris/attachments/{attachmentId}', [RisController::class, 'destroyAttachment'])
    ->name('ris.attachments.destroy');
Route::get('/ris/revisions/{revisionId}/images/{index}', [RisController::class, 'revisionImage'])
    ->whereNumber(['revisionId', 'index'])
    ->name('ris.revision-image');
Route::get('/revision-images/{revisionId}/{index}', [\App\Http\Controllers\DocumentRevisionImageController::class, 'show'])
    ->whereNumber(['revisionId', 'index'])
    ->name('document-revision-image');
Route::get('/ris/export-blank-xlsx', [RisController::class, 'exportBlankExcel'])->name('ris.export-blank-xlsx');
Route::get('/ris/export-blank-docx', [RisController::class, 'exportBlankWord'])->name('ris.export-blank-docx');
Route::put('/ris/{risId}', [RisController::class, 'update'])->name('ris.update');
Route::delete('/ris/{risId}', [RisController::class, 'destroy'])->name('ris.destroy');
Route::post('/ris/{risId}/submit', [RisController::class, 'submit'])->name('ris.submit');
Route::post('/ris/{risId}/resubmit', [RisController::class, 'resubmit'])->name('ris.resubmit');
Route::post('/ris/{risId}/send-to-supply', [RisController::class, 'sendToSupply'])->name('ris.send-to-supply');
Route::post('/ris/{risId}/archive', [RisController::class, 'archive'])->name('ris.archive');
Route::post('/ris/{risId}/restore', [RisController::class, 'restore'])->name('ris.restore');
Route::get('/ris/{risId}/print', [RisController::class, 'print'])->name('ris.print');
Route::get('/ris/{risId}/export-xlsx', [RisController::class, 'exportExcel'])->name('ris.export-xlsx');
Route::get('/ris/{risId}/export-docx', [RisController::class, 'exportWord'])->name('ris.export-docx');


// =====================================================
// AUTHORITY TO PURCHASE
// =====================================================

Route::get('/authority-to-purchase', [AuthorityToPurchaseController::class, 'index'])->name('atp.index');
Route::get('/authority-to-purchase/export-pdf', [\App\Http\Controllers\ProcurementListPdfController::class, 'atp'])->name('atp.export-pdf');
Route::get('/authority-to-purchase/create', [AuthorityToPurchaseController::class, 'create'])->name('atp.create');
Route::post('/authority-to-purchase', [AuthorityToPurchaseController::class, 'store'])->name('atp.store');
Route::get('/authority-to-purchase/export-blank-xlsx', [AuthorityToPurchaseController::class, 'exportBlankExcel'])->name('atp.export-blank-xlsx');
Route::get('/authority-to-purchase/export-blank-docx', [AuthorityToPurchaseController::class, 'exportBlankWord'])->name('atp.export-blank-docx');
Route::get('/authority-to-purchase/{id}', [AuthorityToPurchaseController::class, 'show'])->name('atp.show');
Route::get('/authority-to-purchase/{id}/edit', [AuthorityToPurchaseController::class, 'edit'])->name('atp.edit');
Route::put('/authority-to-purchase/{id}', [AuthorityToPurchaseController::class, 'update'])->name('atp.update');
Route::post('/authority-to-purchase/{id}/submit', [AuthorityToPurchaseController::class, 'submit'])->name('atp.submit');
Route::post('/authority-to-purchase/{id}/payment-path', [AuthorityToPurchaseController::class, 'choosePaymentPath'])->name('atp.payment-path');
Route::post('/authority-to-purchase/ris/{risId}/payment-path', [AuthorityToPurchaseController::class, 'chooseGroupPaymentPath'])->name('atp.group-payment-path');
Route::post('/authority-to-purchase/ris/{risId}/archive', [AuthorityToPurchaseController::class, 'archiveGroup'])->name('atp.group-archive');
Route::post('/authority-to-purchase/ris/{risId}/restore', [AuthorityToPurchaseController::class, 'restoreGroup'])->name('atp.group-restore');
Route::post('/authority-to-purchase/{id}/received-by', [AuthorityToPurchaseController::class, 'updateReceivedByName'])->name('atp.received-by');
Route::post('/authority-to-purchase/{id}/cash-installment-plan', [AuthorityToPurchaseController::class, 'planCashInstallment'])->name('atp.cash-installment-plan');
Route::post('/authority-to-purchase/{id}/archive', [AuthorityToPurchaseController::class, 'archive'])->name('atp.archive');
Route::post('/authority-to-purchase/{id}/restore', [AuthorityToPurchaseController::class, 'restore'])->name('atp.restore');
Route::get('/authority-to-purchase/{id}/export-xlsx', [AuthorityToPurchaseController::class, 'exportExcel'])->name('atp.export-xlsx');
Route::get('/authority-to-purchase/{id}/export-docx', [AuthorityToPurchaseController::class, 'exportWord'])->name('atp.export-docx');


// =====================================================
// PURCHASE ORDERS (group draft ATPs for Accounting)
// =====================================================

Route::get('/purchase-orders', [PurchaseOrderController::class, 'index'])->name('purchase-orders.index');
Route::get('/purchase-orders/{id}', [PurchaseOrderController::class, 'show'])->name('purchase-orders.show');
Route::get('/purchase-orders/{id}/edit', [PurchaseOrderController::class, 'edit'])->name('purchase-orders.edit');
Route::post('/purchase-orders/{id}/attach', [PurchaseOrderController::class, 'attach'])->name('purchase-orders.attach');
Route::post('/purchase-orders/{id}/detach', [PurchaseOrderController::class, 'detach'])->name('purchase-orders.detach');
Route::post('/purchase-orders/{id}/submit', [PurchaseOrderController::class, 'submit'])->name('purchase-orders.submit');
Route::post('/purchase-orders/{id}/payment-path', [PurchaseOrderController::class, 'paymentPath'])->name('purchase-orders.payment-path');
Route::post('/purchase-orders/{id}/archive', [PurchaseOrderController::class, 'archive'])->name('purchase-orders.archive');
Route::post('/purchase-orders/{id}/restore', [PurchaseOrderController::class, 'restore'])->name('purchase-orders.restore');


// =====================================================
// REQUEST FOR CHECK
// =====================================================

Route::get('/request-check', [RequestForCheckController::class, 'index'])->name('rfc.index');
Route::get('/request-check/export-pdf', [\App\Http\Controllers\ProcurementListPdfController::class, 'rfc'])->name('rfc.export-pdf');
Route::post('/request-check', [RequestForCheckController::class, 'store'])->name('rfc.store');
Route::post('/request-check/batch-store', [RequestForCheckController::class, 'batchStore'])->name('rfc.batch-store');
Route::get('/request-check/export-blank-xlsx', [RequestForCheckController::class, 'exportBlankExcel'])->name('rfc.export-blank-xlsx');
Route::get('/request-check/export-blank-docx', [RequestForCheckController::class, 'exportBlankWord'])->name('rfc.export-blank-docx');
Route::put('/request-check/{id}', [RequestForCheckController::class, 'update'])->name('rfc.update');
Route::post('/request-check/{id}/submit', [RequestForCheckController::class, 'submit'])->name('rfc.submit');
Route::post('/request-check/{id}/send-to-accounting', [RequestForCheckController::class, 'sendToAccounting'])->name('rfc.send-to-accounting');
Route::post('/request-check/{id}/archive', [RequestForCheckController::class, 'archive'])->name('rfc.archive');
Route::post('/request-check/{id}/restore', [RequestForCheckController::class, 'restore'])->name('rfc.restore');
Route::get('/request-check/{id}/attachments/{attachmentId}', [RequestForCheckController::class, 'downloadAttachment'])->name('rfc.attachment');
Route::get('/request-check/{id}/export-xlsx', [RequestForCheckController::class, 'exportExcel'])->name('rfc.export-xlsx');
Route::get('/request-check/{id}/export-docx', [RequestForCheckController::class, 'exportWord'])->name('rfc.export-docx');


// =====================================================
// RECEIVING REPORTS
// =====================================================

Route::get('/receiving-reports', [ReceivingReportController::class, 'index'])->name('rr.index');
Route::get('/receiving-reports/export-pdf', [\App\Http\Controllers\ProcurementListPdfController::class, 'rr'])->name('rr.export-pdf');
Route::post('/receiving-reports', [ReceivingReportController::class, 'store'])->name('rr.store');
Route::post('/receiving-reports/batch-submit', [ReceivingReportController::class, 'batchSubmit'])->name('rr.batch-submit');
Route::get('/receiving-reports/export-blank-xlsx', [ReceivingReportController::class, 'exportBlankExcel'])->name('rr.export-blank-xlsx');
Route::get('/receiving-reports/export-blank-docx', [ReceivingReportController::class, 'exportBlankWord'])->name('rr.export-blank-docx');
Route::put('/receiving-reports/{id}', [ReceivingReportController::class, 'update'])->name('rr.update');
Route::post('/receiving-reports/{id}/submit', [ReceivingReportController::class, 'submit'])->name('rr.submit');
Route::post('/receiving-reports/{id}/archive', [ReceivingReportController::class, 'archive'])->name('rr.archive');
Route::post('/receiving-reports/{id}/restore', [ReceivingReportController::class, 'restore'])->name('rr.restore');
Route::get('/receiving-reports/{id}/export-xlsx', [ReceivingReportController::class, 'exportExcel'])->name('rr.export-xlsx');
Route::get('/receiving-reports/{id}/export-docx', [ReceivingReportController::class, 'exportWord'])->name('rr.export-docx');


// =====================================================
// BACK ORDERS (short / damaged RR lines)
// =====================================================

Route::get('/back-orders', [BackOrderController::class, 'index'])->name('bo.index');
Route::get('/back-orders/export-pdf', [\App\Http\Controllers\ProcurementListPdfController::class, 'backOrders'])->name('bo.export-pdf');
Route::post('/back-orders/reasons', [BackOrderController::class, 'storeReason'])->name('bo.reasons.store');
Route::patch('/back-orders/reasons/{reasonId}', [BackOrderController::class, 'updateReason'])->whereNumber('reasonId')->name('bo.reasons.update');
Route::delete('/back-orders/reasons/{reasonId}', [BackOrderController::class, 'destroyReason'])->whereNumber('reasonId')->name('bo.reasons.destroy');
Route::post('/back-orders/{id}', [BackOrderController::class, 'update'])->whereNumber('id')->name('bo.update');
Route::post('/back-orders/{id}/refund', [BackOrderController::class, 'refund'])->whereNumber('id')->name('bo.refund');
Route::post('/back-orders/{id}/close-refund', [BackOrderController::class, 'closeRefund'])->whereNumber('id')->name('bo.close-refund');
Route::post('/back-orders/{id}/replace', [BackOrderController::class, 'replace'])->whereNumber('id')->name('bo.replace');
Route::post('/back-orders/{id}/undo-replacement', [BackOrderController::class, 'undoReplacement'])->whereNumber('id')->name('bo.undo-replacement');
Route::get('/back-orders/{id}/files/{kind}/{index}', [BackOrderController::class, 'file'])
    ->whereNumber(['id', 'index'])
    ->whereIn('kind', ['proof', 'refund', 'replacement'])
    ->name('bo.file');


// =====================================================
// LIQUIDATION REPORTS
// =====================================================

Route::get('/liquidation-reports', [LiquidationReportController::class, 'index'])->name('liq.index');
Route::get('/liquidation-reports/export-pdf', [\App\Http\Controllers\ProcurementListPdfController::class, 'liquidation'])->name('liq.export-pdf');
Route::post('/liquidation-reports', [LiquidationReportController::class, 'store'])->name('liq.store');
Route::get('/liquidation-reports/export-blank-xlsx', [LiquidationReportController::class, 'exportBlankExcel'])->name('liq.export-blank-xlsx');
Route::get('/liquidation-reports/export-blank-docx', [LiquidationReportController::class, 'exportBlankWord'])->name('liq.export-blank-docx');
Route::put('/liquidation-reports/{id}', [LiquidationReportController::class, 'update'])->name('liq.update');
Route::post('/liquidation-reports/{id}/submit', [LiquidationReportController::class, 'submit'])->name('liq.submit');
Route::post('/liquidation-reports/{id}/archive', [LiquidationReportController::class, 'archive'])->name('liq.archive');
Route::post('/liquidation-reports/{id}/restore', [LiquidationReportController::class, 'restore'])->name('liq.restore');
Route::get('/liquidation-reports/{id}/attachments/{attachmentId}', [LiquidationReportController::class, 'downloadAttachment'])->name('liq.attachment');
Route::get('/liquidation-reports/{id}/export-xlsx', [LiquidationReportController::class, 'exportExcel'])->name('liq.export-xlsx');
Route::get('/liquidation-reports/{id}/export-docx', [LiquidationReportController::class, 'exportWord'])->name('liq.export-docx');

// =====================================================
// DRAFT HANDOVER (pass a draft RIS / ATP / PO to a co-worker)
// =====================================================

Route::post('/handovers', [DraftHandoverController::class, 'store'])->name('handovers.store');
Route::post('/handovers/{handoverId}/accept', [DraftHandoverController::class, 'accept'])->whereNumber('handoverId')->name('handovers.accept');
Route::post('/handovers/{handoverId}/decline', [DraftHandoverController::class, 'decline'])->whereNumber('handoverId')->name('handovers.decline');
Route::post('/handovers/{handoverId}/cancel', [DraftHandoverController::class, 'cancel'])->whereNumber('handoverId')->name('handovers.cancel');
Route::post('/handovers/{handoverId}/dismiss', [DraftHandoverController::class, 'dismiss'])->whereNumber('handoverId')->name('handovers.dismiss');
Route::get('/handovers/{handoverId}/preview', [DraftHandoverController::class, 'preview'])->whereNumber('handoverId')->name('handovers.preview');


// =====================================================
// REVIEWER REASSIGN (purchaser only — while in review)
// =====================================================

Route::post(
    '/reviewer-reassign/{type}/{id}',
    ReviewerReassignController::class
)->whereIn('type', ['atp', 'ris', 'rfc', 'rr', 'liq', 'po'])
    ->name('reviewer.reassign');


// =====================================================
// COMPILED PROCUREMENT RECORDS
// =====================================================

Route::get('/procurement-records', [ProcurementRecordPackageController::class, 'index'])->name('procurement-records.index');
Route::get('/procurement-records/export-pdf', [\App\Http\Controllers\ProcurementListPdfController::class, 'procurementRecords'])->name('procurement-records.export-pdf');
Route::post('/procurement-records', [ProcurementRecordPackageController::class, 'store'])->name('procurement-records.store');
Route::get('/procurement-records/preview/{atp}/{type}/{docId}', [ProcurementRecordPackageController::class, 'purchaserPreviewDocument'])
    ->whereNumber(['atp', 'docId'])
    ->where('type', 'ris|atp|rfc|dv|rr|liq')
    ->name('procurement-records.preview');


// =====================================================
// SUPPLIERS
// =====================================================

Route::get('/suppliers', [\App\Http\Controllers\SupplierController::class, 'index'])->name('suppliers.index');
Route::get('/suppliers/export-pdf', [\App\Http\Controllers\ProcurementListPdfController::class, 'suppliers'])->name('suppliers.export-pdf');
Route::get('/suppliers/create', [\App\Http\Controllers\SupplierController::class, 'create'])->name('suppliers.create');
Route::post('/suppliers', [\App\Http\Controllers\SupplierController::class, 'store'])->name('suppliers.store');
Route::post('/suppliers/quick-store', [\App\Http\Controllers\SupplierController::class, 'quickStore'])->name('suppliers.quick-store');
Route::get('/suppliers/{supplier}', [\App\Http\Controllers\SupplierController::class, 'show'])->name('suppliers.show');
Route::get('/suppliers/{supplier}/edit', [\App\Http\Controllers\SupplierController::class, 'edit'])->name('suppliers.edit');
Route::put('/suppliers/{supplier}', [\App\Http\Controllers\SupplierController::class, 'update'])->name('suppliers.update');
Route::patch('/suppliers/{supplier}/activate', [\App\Http\Controllers\SupplierController::class, 'activate'])->name('suppliers.activate');
Route::patch('/suppliers/{supplier}/deactivate', [\App\Http\Controllers\SupplierController::class, 'deactivate'])->name('suppliers.deactivate');
Route::post('/suppliers/{supplier}/notes', [\App\Http\Controllers\SupplierController::class, 'storeNote'])->name('suppliers.notes.store');
Route::post('/suppliers/{supplier}/blacklist', [\App\Http\Controllers\SupplierController::class, 'blacklist'])->name('suppliers.blacklist');
Route::post('/suppliers/{supplier}/unblacklist', [\App\Http\Controllers\SupplierController::class, 'unblacklist'])->name('suppliers.unblacklist');


// =====================================================
// FILE MAINTENANCE
// =====================================================

Route::get('/file-maintenance', [FileMaintenanceController::class, 'index'])->name('file-maintenance.index');

Route::get('/brands', function () {
    return ProcurementPortal::redirect('file-maintenance.index', ['tab' => 'brands']);
})->name('brands.index');
Route::post('/brands', [BrandController::class, 'store'])->name('brands.store');
Route::post('/brands/quick-store', [BrandController::class, 'quickStore'])->name('brands.quick-store');
Route::put('/brands/{brand}', [BrandController::class, 'update'])->name('brands.update');
Route::delete('/brands/{brand}', [BrandController::class, 'destroy'])->name('brands.destroy');

Route::get('/items', function () {
    return ProcurementPortal::redirect('file-maintenance.index', ['tab' => 'items']);
})->name('items.index');
Route::post('/items', [ItemController::class, 'store'])->name('items.store');
Route::post('/items/quick-store', [ItemController::class, 'quickStore'])->name('items.quick-store');
Route::put('/items/{item}', [ItemController::class, 'update'])->name('items.update');
Route::delete('/items/{item}', [ItemController::class, 'destroy'])->name('items.destroy');

Route::get('/uom', function () {
    return ProcurementPortal::redirect('file-maintenance.index', ['tab' => 'uom']);
})->name('uom.index');
Route::post('/uom', [UomController::class, 'store'])->name('uom.store');
Route::post('/uom/quick-store', [UomController::class, 'quickStore'])->name('uom.quick-store');
Route::put('/uom/{uom}', [UomController::class, 'update'])->name('uom.update');
Route::delete('/uom/{uom}', [UomController::class, 'destroy'])->name('uom.destroy');

Route::get('/categories', function () {
    return ProcurementPortal::redirect('file-maintenance.index', ['tab' => 'categories']);
})->name('categories.index');
Route::post('/categories', [ItemCategoryController::class, 'store'])->name('categories.store');
Route::put('/categories/{category}', [ItemCategoryController::class, 'update'])->name('categories.update');
Route::delete('/categories/{category}', [ItemCategoryController::class, 'destroy'])->name('categories.destroy');

Route::get('/subcategories', function () {
    return ProcurementPortal::redirect('file-maintenance.index', ['tab' => 'subcategories']);
})->name('subcategories.index');
Route::post('/subcategories', [ItemSubCategoryController::class, 'store'])->name('subcategories.store');
Route::put('/subcategories/{subcategory}', [ItemSubCategoryController::class, 'update'])->name('subcategories.update');
Route::delete('/subcategories/{subcategory}', [ItemSubCategoryController::class, 'destroy'])->name('subcategories.destroy');
