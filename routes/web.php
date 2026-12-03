<?php

use App\Http\Controllers\DepreciationController;
use App\Http\Controllers\DisposalController;
use App\Http\Controllers\IarController;
use App\Http\Controllers\InventoryReportController;
use App\Http\Controllers\MasterDataController;
use App\Http\Controllers\PhysicalCountController;
use App\Http\Controllers\PpeController;
use App\Http\Controllers\PpeCountController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\PropertyPdfController;
use App\Http\Controllers\PurchaseOrderController;
use App\Http\Controllers\RisController;
use App\Http\Controllers\SemiExpendableController;
use App\Http\Controllers\SemiExpendableCountController;
use App\Http\Controllers\SettingsController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::get('/dashboard', function () {
    \Illuminate\Support\Facades\Gate::authorize('viewAny', \App\Models\PropertyRecord::class);

    return view('dashboard');
})->middleware(['auth', 'verified'])->name('dashboard');

Route::middleware('auth')->group(function () {
    Route::get('/disposal', [DisposalController::class, 'index'])->name('disposal.index');
    Route::get('/disposal/loss/{lossReport}/pdf', [PropertyPdfController::class, 'loss'])->name('disposal.loss.pdf');
    Route::get('/disposal/iirup/{disposal}/pdf', [PropertyPdfController::class, 'iirup'])->name('disposal.iirup.pdf');
    Route::get('/disposal/waste/{document}/pdf', [PropertyPdfController::class, 'wmr'])->name('disposal.waste.pdf');
    Route::get('/disposal/loss/create', [DisposalController::class, 'createLoss'])->name('disposal.loss.create');
    Route::post('/disposal/loss', [DisposalController::class, 'storeLoss'])->name('disposal.loss.store');
    Route::get('/disposal/loss/{lossReport}', [DisposalController::class, 'showLoss'])->name('disposal.loss.show');
    Route::post('/disposal/loss/{lossReport}/submit', [DisposalController::class, 'submitLoss'])->name('disposal.loss.submit');
    Route::post('/disposal/loss/{lossReport}/approve', [DisposalController::class, 'approveLoss'])->name('disposal.loss.approve');
    Route::post('/disposal/loss/{lossReport}/reverse', [DisposalController::class, 'reverseLoss'])->name('disposal.loss.reverse');
    Route::post('/disposal/loss/{lossReport}/relief', [DisposalController::class, 'recordRelief'])->name('disposal.loss.relief');
    Route::post('/disposal/loss/{lossReport}/relief/reverse', [DisposalController::class, 'reverseRelief'])->name('disposal.loss.relief.reverse');
    Route::get('/disposal/iirup/create', [DisposalController::class, 'createDisposal'])->name('disposal.iirup.create');
    Route::post('/disposal/iirup', [DisposalController::class, 'storeDisposal'])->name('disposal.iirup.store');
    Route::get('/disposal/iirup/{disposal}', [DisposalController::class, 'showDisposal'])->name('disposal.iirup.show');
    Route::post('/disposal/iirup/{disposal}/submit', [DisposalController::class, 'submitDisposal'])->name('disposal.iirup.submit');
    Route::post('/disposal/iirup/{disposal}/review', [DisposalController::class, 'reviewDisposal'])->name('disposal.iirup.review');
    Route::post('/disposal/iirup/{disposal}/approve', [DisposalController::class, 'approveDisposal'])->name('disposal.iirup.approve');
    Route::post('/disposal/iirup/{disposal}/reverse', [DisposalController::class, 'reverseDisposal'])->name('disposal.iirup.reverse');
    Route::get('/disposal/waste/create', [DisposalController::class, 'createWaste'])->name('disposal.waste.create');
    Route::post('/disposal/waste', [DisposalController::class, 'storeWaste'])->name('disposal.waste.store');
    Route::get('/disposal/waste/{document}', [DisposalController::class, 'showWaste'])->name('disposal.waste.show');
    Route::post('/disposal/waste/{document}/submit', [DisposalController::class, 'submitWaste'])->name('disposal.waste.submit');
    Route::post('/disposal/waste/{document}/approve', [DisposalController::class, 'approveWaste'])->name('disposal.waste.approve');
    Route::post('/disposal/waste/{document}/reverse', [DisposalController::class, 'reverseWaste'])->name('disposal.waste.reverse');
    Route::get('/ppe', [PpeController::class, 'index'])->name('ppe.index');
    Route::get('/ppe/registry', [PpeController::class, 'registry'])->name('ppe.registry');
    Route::get('/ppe/{propertyRecord}/card.pdf', [PropertyPdfController::class, 'card'])->name('ppe.card.pdf');
    Route::get('/ppe/{propertyRecord}/ledger.pdf', [PropertyPdfController::class, 'ppelc'])->name('ppe.ledger.pdf');
    Route::get('/ppe/counts/{physicalCount}/pdf', [PropertyPdfController::class, 'count'])->name('ppe.counts.pdf');
    Route::get('/ppe/documents/{document}/pdf', [PropertyPdfController::class, 'ppeDocument'])->name('ppe.documents.pdf');
    Route::get('/ppe/depreciation/schedule', [DepreciationController::class, 'schedule'])->name('ppe.depreciation.schedule');
    Route::post('/ppe/depreciation/{depreciationEntry}/reverse', [DepreciationController::class, 'reverse'])->name('ppe.depreciation.reverse');
    Route::post('/ppe/{propertyRecord}/activate-depreciation', [DepreciationController::class, 'activate'])->name('ppe.depreciation.activate');
    Route::get('/ppe/counts', [PpeCountController::class, 'index'])->name('ppe.counts.index');
    Route::get('/ppe/counts/create', [PpeCountController::class, 'create'])->name('ppe.counts.create');
    Route::post('/ppe/counts', [PpeCountController::class, 'store'])->name('ppe.counts.store');
    Route::post('/ppe/counts/{physicalCount}/submit', [PpeCountController::class, 'submit'])->name('ppe.counts.submit');
    Route::post('/ppe/counts/{physicalCount}/approve', [PpeCountController::class, 'approve'])->name('ppe.counts.approve');
    Route::post('/ppe/counts/{physicalCount}/reverse-adjustment', [PpeCountController::class, 'reverseAdjustment'])->name('ppe.counts.reverse-adjustment');
    Route::get('/ppe/counts/{physicalCount}', [PpeCountController::class, 'show'])->name('ppe.counts.show');
    Route::get('/ppe/documents/create', [PpeController::class, 'create'])->name('ppe.documents.create');
    Route::post('/ppe/documents', [PpeController::class, 'store'])->name('ppe.documents.store');
    Route::post('/ppe/documents/{document}/reverse', [PpeController::class, 'reverse'])->name('ppe.documents.reverse');
    Route::get('/ppe/documents/{document}', [PpeController::class, 'document'])->name('ppe.documents.show');
    Route::get('/ppe/{propertyRecord}', [PpeController::class, 'show'])->name('ppe.show');
    Route::get('/semi-expendable', [SemiExpendableController::class, 'index'])->name('semi-expendable.index');
    Route::get('/semi-expendable/registry', [SemiExpendableController::class, 'registry'])->name('semi-expendable.registry');
    Route::get('/semi-expendable/registry/pdf', [PropertyPdfController::class, 'regspi'])->name('semi-expendable.registry.pdf');
    Route::get('/semi-expendable/counts', [SemiExpendableCountController::class, 'index'])->name('semi-expendable.counts.index');
    Route::get('/semi-expendable/counts/create', [SemiExpendableCountController::class, 'create'])->name('semi-expendable.counts.create');
    Route::post('/semi-expendable/counts', [SemiExpendableCountController::class, 'store'])->name('semi-expendable.counts.store');
    Route::post('/semi-expendable/counts/{physicalCount}/reverse', [SemiExpendableCountController::class, 'reverse'])->name('semi-expendable.counts.reverse');
    Route::get('/semi-expendable/counts/{physicalCount}', [SemiExpendableCountController::class, 'show'])->name('semi-expendable.counts.show');
    Route::get('/semi-expendable/counts/{physicalCount}/pdf', [PropertyPdfController::class, 'count'])->name('semi-expendable.counts.pdf');
    Route::get('/semi-expendable/documents/{document}/pdf', [PropertyPdfController::class, 'custody'])->name('semi-expendable.documents.pdf');
    Route::get('/semi-expendable/documents/create', [SemiExpendableController::class, 'create'])->name('semi-expendable.documents.create');
    Route::post('/semi-expendable/documents', [SemiExpendableController::class, 'store'])->name('semi-expendable.documents.store');
    Route::post('/semi-expendable/documents/{document}/reverse', [SemiExpendableController::class, 'reverse'])->name('semi-expendable.documents.reverse');
    Route::get('/semi-expendable/documents/{document}', [SemiExpendableController::class, 'document'])->name('semi-expendable.documents.show');
    Route::get('/semi-expendable/{propertyRecord}', [SemiExpendableController::class, 'show'])->name('semi-expendable.show');
    Route::post('/iars/{iar}/reconcile-semi', [SemiExpendableController::class, 'reconcile'])->name('iars.reconcile-semi');
    Route::post('/iars/{iar}/reconcile-ppe', [SemiExpendableController::class, 'reconcilePpe'])->name('iars.reconcile-ppe');
    Route::resource('iars', IarController::class)->only(['index', 'create', 'store', 'show']);
    Route::get('/iars/{iar}/pdf', [IarController::class, 'pdf'])->name('iars.pdf');
    Route::post('/iars/{iar}/advance', [IarController::class, 'advance'])->name('iars.advance');
    Route::post('/iars/{iar}/reverse', [IarController::class, 'reverse'])->name('iars.reverse');
    Route::resource('ris', RisController::class)->only(['index', 'create', 'store', 'show'])->parameters(['ris' => 'ris']);
    Route::get('/ris/{ris}/pdf', [RisController::class, 'pdf'])->name('ris.pdf');
    Route::post('/ris/{ris}/advance', [RisController::class, 'advance'])->name('ris.advance');
    Route::post('/ris/{ris}/issue', [RisController::class, 'issue'])->name('ris.issue');
    Route::post('/ris/{ris}/reverse', [RisController::class, 'reverse'])->name('ris.reverse');
    Route::get('/reports/stock-card', [InventoryReportController::class, 'stockCard'])->name('reports.stock-card');
    Route::get('/reports/stock-card/pdf', [InventoryReportController::class, 'stockCardPdf'])->name('reports.stock-card.pdf');
    Route::get('/reports/supplies-ledger', [InventoryReportController::class, 'suppliesLedger'])->name('reports.supplies-ledger');
    Route::get('/reports/supplies-ledger/pdf', [InventoryReportController::class, 'suppliesLedgerPdf'])->name('reports.supplies-ledger.pdf');
    Route::get('/reports/rsmi', [InventoryReportController::class, 'rsmi'])->name('reports.rsmi');
    Route::get('/reports/rsmi/pdf', [InventoryReportController::class, 'rsmiPdf'])->name('reports.rsmi.pdf');
    Route::resource('physical-counts', PhysicalCountController::class)->only(['index', 'create', 'store', 'show']);
    Route::get('/physical-counts/{physical_count}/pdf', [PhysicalCountController::class, 'pdf'])->name('physical-counts.pdf');
    Route::post('/physical-counts/{physical_count}/submit', [PhysicalCountController::class, 'submit'])->name('physical-counts.submit');
    Route::post('/physical-counts/{physical_count}/approve', [PhysicalCountController::class, 'approve'])->name('physical-counts.approve');
    Route::post('/physical-counts/{physical_count}/reverse-adjustment', [PhysicalCountController::class, 'reverseAdjustment'])->name('physical-counts.reverse-adjustment');
    Route::get('/purchase-orders', [PurchaseOrderController::class, 'index'])->name('purchase-orders.index');
    Route::get('/purchase-orders/create', [PurchaseOrderController::class, 'create'])->name('purchase-orders.create');
    Route::get('/purchase-orders/template', [PurchaseOrderController::class, 'template'])->name('purchase-orders.template');
    Route::post('/purchase-orders/start', [PurchaseOrderController::class, 'start'])->name('purchase-orders.start');
    Route::get('/purchase-orders/preview', [PurchaseOrderController::class, 'preview'])->name('purchase-orders.preview');
    Route::post('/purchase-orders/confirm', [PurchaseOrderController::class, 'confirm'])->name('purchase-orders.confirm');
    Route::post('/purchase-orders/cancel', [PurchaseOrderController::class, 'cancel'])->name('purchase-orders.cancel');
    Route::get('/purchase-orders/{purchaseOrder}/original', [PurchaseOrderController::class, 'download'])->name('purchase-orders.original');
    Route::get('/purchase-orders/{purchaseOrder}', [PurchaseOrderController::class, 'show'])->name('purchase-orders.show');
    Route::resource('master-data/{type}/records', MasterDataController::class)
        ->except('show')
        ->parameters(['records' => 'record'])
        ->names('master-data');
    Route::get('/settings', [SettingsController::class, 'edit'])->name('settings.edit');
    Route::put('/settings', [SettingsController::class, 'update'])->name('settings.update');
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

require __DIR__.'/auth.php';
