<?php

use Illuminate\Http\Client\Request as OutgoingRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

// Test entry point for Playwright's isolated server. Production uses public/index.php.
if (PHP_SAPI !== 'cli-server' || getenv('APP_ENV') !== 'testing' || getenv('UI_TEST_MANUAL_DEMO') !== '1') {
    http_response_code(404);
    return;
}

$backend = dirname(__DIR__, 2).'/backend';
$uri = rawurldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));
if ($uri !== '/' && is_file($backend.'/public'.$uri)) {
    return false;
}

require $backend.'/vendor/autoload.php';
$app = require $backend.'/bootstrap/app.php';
$app->booted(static function () {
    $storage = dirname(__DIR__).'/.ui-review/inertia-ui/private';
    config(['filesystems.disks.local.root' => $storage, 'spj.storage_root' => $storage.'/spj']);
    Http::preventStrayRequests();
    Http::fake(['https://api.sandbox.midtrans.com/v2/charge' => static function (OutgoingRequest $request) {
        $order = $request['transaction_details'];
        $details = $request['payment_type'] === 'qris'
            ? ['actions' => [['name' => 'generate-qr-code', 'url' => 'https://api.sandbox.midtrans.com/v2/qris/ui-fixture/qr-code']]]
            : ['va_numbers' => [['bank' => $request['bank_transfer']['bank'], 'va_number' => '112233445566']]];
        return Http::response([
            ...$details, 'status_code' => '201', 'transaction_status' => 'pending',
            'order_id' => $order['order_id'], 'gross_amount' => (string) $order['gross_amount'],
            'transaction_id' => 'ui-'.$order['order_id'], 'currency' => 'IDR',
        ]);
    }]);
});
$app->handleRequest(Request::capture());
