<?php

use App\Http\Controllers\Api\AccountController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CustomerController;
use App\Http\Controllers\Api\DocumentTemplateController;
use App\Http\Controllers\Api\DriverController;
use App\Http\Controllers\Api\InventoryMovementController;
use App\Http\Controllers\Api\InvoiceDeliveryController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\OrderDocumentController;
use App\Http\Controllers\Api\PaymentController;
use App\Http\Controllers\Api\ProductController;
use App\Http\Controllers\Api\PublicPortalOrderController;
use App\Http\Controllers\Api\PurchaseController;
use App\Http\Controllers\Api\PurchasePaymentController;
use App\Http\Controllers\Api\PurchaseProgressController;
use App\Http\Controllers\Api\RegionController;
use App\Http\Controllers\Api\SalesOrderController;
use App\Http\Controllers\Api\SpjController;
use App\Http\Controllers\Api\SupplierController;
use App\Http\Controllers\Api\WarehouseShipmentController;
use App\Http\Middleware\EnsureApiAccess;
use App\Http\Middleware\EnsurePasswordChanged;
use Illuminate\Support\Facades\Route;

// Public Auth Routes
Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:auth-login')->name('api.auth.login');
Route::post('/auth/forgot-password', [AuthController::class, 'forgotPassword'])->middleware('throttle:auth-login')->name('api.auth.forgot-password');
Route::post('/auth/reset-password', [AuthController::class, 'resetPassword'])->middleware('throttle:auth-login')->name('api.auth.reset-password');

// Only geographical reference data is public. Operational records require a session/token and role.
Route::get('/regions', [RegionController::class, 'index'])->name('api.regions.index');
Route::get('/regions/tree', [RegionController::class, 'tree'])->name('api.regions.tree');

// Midtrans server-to-server notification webhook (authenticated via SHA-512 signature_key).
Route::post('/payments/midtrans/notification', [PaymentController::class, 'midtransWebhook'])
    ->middleware('throttle:midtrans-webhook')
    ->name('api.payments.midtrans.notification');

// Customer portal catalog & order/Midtrans payment lookup (payment active only after Finance sends invoice).
Route::get('/public/catalog', [PublicPortalOrderController::class, 'catalog'])
    ->middleware('throttle:portal-catalog')->name('api.public.catalog');
Route::get('/public/customers', [PublicPortalOrderController::class, 'customers'])
    ->middleware('throttle:portal-catalog')->name('api.public.customers');
Route::post('/public/orders', [PublicPortalOrderController::class, 'store'])
    ->middleware('throttle:portal-create-order')->name('api.public.orders.store');
Route::get('/public/orders/{orderNumber}', [PublicPortalOrderController::class, 'show'])
    ->middleware('throttle:portal-order-lookup')->name('api.public.orders.show');
Route::post('/public/orders/{orderNumber}/verify-access', [PublicPortalOrderController::class, 'verifyAccess'])
    ->middleware('throttle:portal-verify-access')->name('api.public.orders.verify-access');
Route::post('/public/orders/{orderNumber}/pay', [PublicPortalOrderController::class, 'createPayment'])
    ->middleware('throttle:portal-payment')->name('api.public.orders.pay');
Route::post('/public/orders/{orderNumber}/proof', [PublicPortalOrderController::class, 'submitProof'])
    ->middleware('throttle:portal-submit-proof')->name('api.public.orders.proof');
Route::get('/public/orders/{orderNumber}/proof-file', [PublicPortalOrderController::class, 'proofFile'])
    ->middleware('throttle:portal-order-lookup')->name('api.public.orders.proof-file');
Route::post('/public/orders/{orderNumber}/check-status', [PublicPortalOrderController::class, 'checkStatus'])
    ->middleware('throttle:portal-payment')->name('api.public.orders.check-status');
Route::post('/public/orders/{orderNumber}/confirm-receipt', [PublicPortalOrderController::class, 'confirmReceipt'])
    ->middleware('throttle:portal-confirm-receipt')->name('api.public.orders.confirm-receipt');
Route::get('/public/orders/{orderNumber}/receipt-photo', [PublicPortalOrderController::class, 'receiptPhoto'])
    ->middleware('throttle:portal-order-lookup')->name('api.public.orders.receipt-photo');

Route::middleware(['auth:sanctum', EnsurePasswordChanged::class, EnsureApiAccess::class])->group(function () {
    Route::get('/customers', [CustomerController::class, 'index']);
    Route::post('/customers', [CustomerController::class, 'store']);
    Route::get('/customers/{identifier}', [CustomerController::class, 'show']);
    Route::put('/customers/{identifier}', [CustomerController::class, 'update']);
    Route::delete('/customers/{identifier}', [CustomerController::class, 'destroy']);
    Route::post('/purchases/{code}/supplier-progress', [PurchaseProgressController::class, 'store']);

    Route::get('/orders', [SalesOrderController::class, 'index']);
    Route::put('/orders/{number}', [SalesOrderController::class, 'update']);
    Route::delete('/orders/{order}', [SalesOrderController::class, 'destroy']);
    Route::post('/orders/{order}/submit', [SalesOrderController::class, 'submit']);
    Route::post('/orders/{order}/request-warehouse', [SalesOrderController::class, 'requestWarehouse']);
    Route::post('/orders/{order}/stock-check', [SalesOrderController::class, 'stockCheck']);
    Route::post('/orders/{order}/approve', [SalesOrderController::class, 'approve']);
    Route::post('/orders/{order}/revise', [SalesOrderController::class, 'revise']);
    Route::post('/orders/{order}/reject', [SalesOrderController::class, 'reject']);
    Route::post('/orders/{order}/remind-marketing', [SalesOrderController::class, 'remindMarketing']);
    Route::post('/orders/{order}/invoice', [SalesOrderController::class, 'invoice']);
    Route::get('/orders/{order}/invoice/download', [SalesOrderController::class, 'downloadInvoice'])->name('api.orders.invoice.download');
    Route::get('/orders/{order}/invoice/delivery', [InvoiceDeliveryController::class, 'show']);
    Route::post('/orders/{order}/invoice/delivery', [InvoiceDeliveryController::class, 'store']);
    Route::delete('/orders/{order}/invoice/delivery', [InvoiceDeliveryController::class, 'destroy']);
    Route::get('/orders/{order}/payments', [PaymentController::class, 'forOrder']);
    Route::post('/orders/{order}/payments/instruction', [PaymentController::class, 'createInstruction']);
    Route::post('/orders/{order}/payments/manual-settlement', [PaymentController::class, 'manualSettlement']);
    Route::get('/orders/{order}/payments/proofs/{proof}/file', [PaymentController::class, 'proofFile']);
    Route::post('/orders/{order}/payments/proofs/{proof}/reject', [PaymentController::class, 'rejectProof']);
    Route::get('/payments', [PaymentController::class, 'index'])->name('api.payments.index');
    Route::post('/payments/{payment}/sync', [PaymentController::class, 'sync'])->name('api.payments.sync');
    Route::post('/payments/{payment}/resend-confirmation', [PaymentController::class, 'resendConfirmation'])->name('api.payments.resend-confirmation');

    Route::get('/notifications', [NotificationController::class, 'index'])->name('api.notifications.index');
    Route::post('/notifications/read', [NotificationController::class, 'markRead'])->name('api.notifications.read');
    Route::post('/notifications/dismiss', [NotificationController::class, 'dismiss'])->name('api.notifications.dismiss');

    // Products & Inventory Catalog
    Route::get('/inventory/movements', [InventoryMovementController::class, 'index']);
    Route::post('/products/{id}/restore', [ProductController::class, 'restore']);
    Route::get('/products', [ProductController::class, 'index'])->name('api.products.index');
    Route::get('/products/template', [ProductController::class, 'downloadTemplate'])->name('api.products.template');
    Route::get('/products/rkas-seed', [ProductController::class, 'rkasSeed'])->name('api.products.rkas-seed');
    Route::get('/products/categories', [ProductController::class, 'getCategories'])->name('api.products.categories');
    Route::post('/products/categories', [ProductController::class, 'storeCategory'])->name('api.products.categories.store');
    Route::put('/products/categories/{id}', [ProductController::class, 'updateCategory'])->name('api.products.categories.update');
    Route::delete('/products/categories/{id}', [ProductController::class, 'destroyCategory'])->name('api.products.categories.destroy');

    Route::get('/products/units', [ProductController::class, 'getUnits'])->name('api.products.units');
    Route::post('/products/units', [ProductController::class, 'storeUnit'])->name('api.products.units.store');
    Route::put('/products/units/{id}', [ProductController::class, 'updateUnit'])->name('api.products.units.update');
    Route::delete('/products/units/{id}', [ProductController::class, 'destroyUnit'])->name('api.products.units.destroy');

    Route::post('/products/import', [ProductController::class, 'import'])->middleware('throttle:heavy-document-ops')->name('api.products.import');
    Route::get('/products/{id}', [ProductController::class, 'show'])->name('api.products.show');
    Route::post('/products', [ProductController::class, 'store'])->name('api.products.store');
    Route::put('/products/{id}', [ProductController::class, 'update'])->name('api.products.update');
    Route::delete('/products/{id}', [ProductController::class, 'destroy'])->name('api.products.destroy');

    // Suppliers (Full Master CRUD)
    Route::get('/suppliers', [SupplierController::class, 'index'])->name('api.suppliers.index');
    Route::post('/suppliers', [SupplierController::class, 'store'])->name('api.suppliers.store');
    Route::get('/suppliers/{id}', [SupplierController::class, 'show'])->name('api.suppliers.show');
    Route::put('/suppliers/{id}', [SupplierController::class, 'update'])->name('api.suppliers.update');
    Route::delete('/suppliers/{id}', [SupplierController::class, 'destroy'])->name('api.suppliers.destroy');

    // Drivers (Master Driver Armada Internal)
    Route::get('/drivers', [DriverController::class, 'index'])->name('api.drivers.index');
    Route::post('/drivers', [DriverController::class, 'store'])->name('api.drivers.store');
    Route::put('/drivers/{driver}', [DriverController::class, 'update'])->name('api.drivers.update');
    Route::delete('/drivers/{driver}', [DriverController::class, 'destroy'])->name('api.drivers.destroy');

    // Warehouse Requests (Material Request) & Outbound Shipments (CAPS-30)
    Route::get('/warehouse/requests', [PurchaseController::class, 'getWarehouseRequests'])->name('api.warehouse.requests.index');
    Route::post('/warehouse/requests', [PurchaseController::class, 'storeWarehouseRequest'])->name('api.warehouse.requests.store');
    Route::post('/warehouse/requests/{code}/cancel', [PurchaseController::class, 'cancelWarehouseRequest']);
    Route::get('/warehouse/shipments', [WarehouseShipmentController::class, 'index'])->name('api.warehouse.shipments.index');
    Route::post('/warehouse/orders/{order}/approve-stock', [SalesOrderController::class, 'approveWarehouseStock'])->name('api.warehouse.orders.approve-stock');
    Route::post('/warehouse/orders/{order}/ship', [WarehouseShipmentController::class, 'ship'])->name('api.warehouse.orders.ship');
    Route::patch('/warehouse/shipments/{shipment}/status', [WarehouseShipmentController::class, 'updateStatus'])->name('api.warehouse.shipments.status');
    Route::get('/warehouse/shipments/{shipment}/receipt-photo', [WarehouseShipmentController::class, 'receiptPhoto'])->name('api.warehouse.shipments.receipt-photo');

    // Purchases (Transaksi Pembelian & Pembayaran Supplier via Midtrans)
    Route::get('/purchases', [PurchaseController::class, 'getPurchases'])->name('api.purchases.index');
    Route::post('/purchases', [PurchaseController::class, 'storePurchase'])->name('api.purchases.store');
    Route::post('/purchases/{code}/cancel', [PurchaseController::class, 'cancelPurchase'])->name('api.purchases.cancel');
    Route::post('/purchases/{id}/receive', [PurchaseController::class, 'receivePurchaseShipment'])->name('api.purchases.receive');
    Route::get('/purchases/{id}/receipts/{receipt}/photo', [PurchaseController::class, 'receiptPhoto'])->name('api.purchases.receipts.photo');
    Route::post('/purchases/{purchase}/supplier-invoice', [PurchasePaymentController::class, 'sendInvoice'])->name('api.purchases.supplier-invoice');
    Route::get('/purchases/{purchase}/payments', [PurchasePaymentController::class, 'forPurchase'])->name('api.purchases.payments.index');
    Route::post('/purchases/{purchase}/payments/instruction', [PurchasePaymentController::class, 'createInstruction'])->name('api.purchases.payments.instruction');
    Route::post('/purchases/{purchase}/payments/proof', [PurchasePaymentController::class, 'submitProof'])->name('api.purchases.payments.proof');
    Route::get('/purchases/{purchase}/payments/proofs/{proof}/file', [PurchasePaymentController::class, 'proofFile'])->name('api.purchases.payments.proof-file');
    Route::post('/purchases/{purchase}/payments/proofs/{proof}/approve', [PurchasePaymentController::class, 'approveProof'])->name('api.purchases.payments.proof-approve');
    Route::post('/purchases/{purchase}/payments/proofs/{proof}/reject', [PurchasePaymentController::class, 'rejectProof'])->name('api.purchases.payments.proof-reject');
    Route::post('/purchases/{purchase}/payments/check-status', [PurchasePaymentController::class, 'checkStatus'])->name('api.purchases.payments.check-status');
    Route::get('/purchase-payments', [PurchasePaymentController::class, 'index'])->name('api.purchase-payments.index');
    Route::post('/purchase-payments/{purchasePayment}/sync', [PurchasePaymentController::class, 'sync'])->name('api.purchase-payments.sync');

    // Document Templates & Downloads (Accessible for authenticated or direct download)
    Route::get('/document-templates', [DocumentTemplateController::class, 'index'])->name('api.templates.index');
    Route::get('/document-templates/{id}', [DocumentTemplateController::class, 'show'])->name('api.templates.show');
    Route::get('/document-templates/{id}/download-blank', [DocumentTemplateController::class, 'downloadBlank'])->name('api.templates.download-blank');
    Route::get('/document-templates/{id}/download-master', [DocumentTemplateController::class, 'downloadMaster'])->name('api.templates.download-master');

    Route::get('/documents', [OrderDocumentController::class, 'index'])->name('api.documents.index');
    Route::get('/documents/{id}/download', [OrderDocumentController::class, 'download'])->name('api.documents.download');

    // Auth, Accounts & Template Administration
    Route::get('/auth/user', [AuthController::class, 'user'])->name('api.auth.user');
    Route::put('/auth/password', [AuthController::class, 'updatePassword'])->name('api.auth.password');
    Route::post('/auth/logout', [AuthController::class, 'logout'])->name('api.auth.logout');
    Route::get('/admin/accounts', [AccountController::class, 'index'])->name('api.admin.accounts.index');
    Route::post('/admin/accounts', [AccountController::class, 'store'])->name('api.admin.accounts.store');
    Route::patch('/admin/accounts/{user}', [AccountController::class, 'update'])->name('api.admin.accounts.update');
    Route::delete('/admin/accounts/{user}', [AccountController::class, 'destroy'])->name('api.admin.accounts.destroy');

    Route::post('/document-templates/{id}/upload', [DocumentTemplateController::class, 'upload'])->name('api.templates.upload');
    Route::post('/document-templates/{id}/toggle-status', [DocumentTemplateController::class, 'toggleStatus'])->name('api.templates.toggle-status');

    // Document Generation & Scans
    Route::post('/documents/generate', [OrderDocumentController::class, 'generate'])->name('api.documents.generate');
    Route::post('/documents/upload-scan', [OrderDocumentController::class, 'uploadScan'])->name('api.documents.upload-scan');
    Route::delete('/documents/{id}', [OrderDocumentController::class, 'destroy'])->name('api.documents.destroy');

    // SPJ Integrated Routes (Operational, Read, Generate & Updates)
    Route::prefix('spj')->group(function () {
        Route::get('/projects', [SpjController::class, 'getProjects'])->name('api.spj.projects.index');
        Route::get('/projects/{id}', [SpjController::class, 'getProject'])->name('api.spj.projects.show');
        Route::get('/projects/{id}/documents', [SpjController::class, 'getDocuments'])->name('api.spj.documents.index');
        Route::get('/projects/{id}/documents/{docKey}', [SpjController::class, 'getDocument'])->name('api.spj.documents.show');
        Route::get('/projects/{id}/documents/{docKey}/download', [SpjController::class, 'downloadDocument'])->name('api.spj.documents.download');
        Route::get('/projects/{id}/documents/bukti_foto/photos/{file}', [SpjController::class, 'downloadPhoto'])
            ->where('file', 'photo_[a-f0-9]{32}\.(jpg|png)')
            ->name('api.spj.documents.photo');

        Route::put('/projects/{id}', [SpjController::class, 'updateProject'])->name('api.spj.projects.update');
        Route::put('/projects/{id}/documents/{docKey}', [SpjController::class, 'updateDocument'])->name('api.spj.documents.update');
        Route::post('/projects/{id}/documents/{docKey}/generate', [SpjController::class, 'generateDocument'])->name('api.spj.documents.generate');
        Route::post('/projects/{id}/mark-ready', [SpjController::class, 'markReady'])->name('api.spj.mark-ready');
        Route::post('/projects/{id}/verify-realization', [SpjController::class, 'verifyRealization'])->name('api.spj.verify-realization');
        Route::post('/projects/{id}/bundle', [SpjController::class, 'downloadBundle'])->middleware('throttle:heavy-document-ops')->name('api.spj.bundle');
        Route::post('/projects/{id}/bulk-generate', [SpjController::class, 'bulkGenerate'])->middleware('throttle:heavy-document-ops')->name('api.spj.bulk-generate');
        Route::post('/projects/{id}/documents/{docKey}/upload-external', [SpjController::class, 'uploadExternal'])->name('api.spj.documents.upload-external');
    });

});
