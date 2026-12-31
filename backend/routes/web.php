<?php

use App\Http\Controllers\CustomerInvoiceController;
use App\Http\Controllers\PageController;
use App\Http\Controllers\SessionController;
use App\Http\Middleware\EnsurePageRole;
use App\Http\Middleware\EnsurePasswordChanged;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/', fn (Request $request) => redirect(
    config('pages.homes.'.$request->user()?->role, '/portal'),
));

Route::post('/login', [SessionController::class, 'store'])->middleware('throttle:auth-login');
Route::post('/logout', [SessionController::class, 'destroy'])->middleware('auth');

// Keep bearer links out of session history and the internal Inertia application.
Route::get('/invoice-access/{token}', CustomerInvoiceController::class)
    ->withoutMiddleware('web')->name('invoice.customer.access');
Route::post('/invoice-access/{token}/pay', [CustomerInvoiceController::class, 'createPayment'])
    ->withoutMiddleware('web')->middleware('throttle:portal-payment')->name('invoice.customer.pay');
Route::post('/invoice-access/{token}/proof', [CustomerInvoiceController::class, 'submitProof'])
    ->withoutMiddleware('web')->middleware('throttle:portal-submit-proof')->name('invoice.customer.proof');
Route::get('/invoice-access/{token}/proof-file', [CustomerInvoiceController::class, 'proofFile'])
    ->withoutMiddleware('web')->middleware('throttle:portal-order-lookup')->name('invoice.customer.proof-file');
Route::post('/invoice-access/{token}/check-status', [CustomerInvoiceController::class, 'checkStatus'])
    ->withoutMiddleware('web')->middleware('throttle:portal-payment')->name('invoice.customer.check');

Route::get('/templates/{filename}', function (string $filename) {
    $cleanFilename = basename(urldecode($filename));
    $allowed = ['data_barang_template (2).xlsx', 'data_barang_template.xlsx'];
    abort_unless(in_array($cleanFilename, $allowed, true), 404, 'Berkas template data barang tidak ditemukan.');

    $paths = [
        public_path('templates/'.$cleanFilename),
        public_path('templates/data_barang_template (2).xlsx'),
        base_path('../data_barang_template (2).xlsx'),
    ];

    foreach ($paths as $path) {
        if (file_exists($path)) {
            return response()->download($path, 'data_barang_template (2).xlsx', [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ]);
        }
    }

    abort(404, 'Berkas template data barang tidak ditemukan.');
})->middleware(['auth', EnsurePasswordChanged::class])->where('filename', '.*');

foreach (config('pages.routes') as $page) {
    if (isset($page['redirect'])) {
        Route::redirect($page['path'], $page['redirect']);

        continue;
    }

    $route = Route::get($page['path'], PageController::class)->name($page['name']);
    if ($page['role']) {
        $route->middleware(['auth', EnsurePasswordChanged::class, EnsurePageRole::class.':'.$page['role']]);
    } elseif (! empty($page['auth'])) {
        $route->middleware(['auth', EnsurePasswordChanged::class]);
    }
}
