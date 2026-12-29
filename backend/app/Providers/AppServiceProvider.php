<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Events\DiagnosingHealth;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;
use RuntimeException;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Disable HTML <link rel="modulepreload"> fan-out so single-process local servers
        // (php artisan serve on Windows) never face concurrent loopback socket bursts (ERR_NO_BUFFER_SPACE).
        Vite::usePreloadTagAttributes(false);

        RateLimiter::for('auth-login', function (Request $request) {
            return Limit::perMinute(10)->by('auth-login|'.$request->ip());
        });

        RateLimiter::for('portal-create-order', function (Request $request) {
            return Limit::perMinute(10)->by('portal-order|'.$request->ip());
        });

        RateLimiter::for('portal-verify-access', function (Request $request) {
            $orderKey = strtolower((string) $request->route('orderNumber', 'global'));

            return Limit::perMinute(10)->by('portal-verify|'.$request->ip().'|'.$orderKey);
        });

        RateLimiter::for('portal-confirm-receipt', function (Request $request) {
            $orderKey = strtolower((string) $request->route('orderNumber', 'global'));

            return Limit::perMinute(10)->by('portal-receipt|'.$request->ip().'|'.$orderKey);
        });

        RateLimiter::for('portal-submit-proof', function (Request $request) {
            $orderKey = strtolower((string) $request->route('orderNumber', $request->route('token', 'global')));

            return Limit::perMinute(10)->by('portal-proof|'.$request->ip().'|'.$orderKey);
        });

        RateLimiter::for('portal-catalog', function (Request $request) {
            return Limit::perMinute(60)->by('portal-catalog|'.$request->ip());
        });

        RateLimiter::for('portal-order-lookup', function (Request $request) {
            return Limit::perMinute(30)->by('portal-lookup|'.$request->ip());
        });

        RateLimiter::for('portal-payment', function (Request $request) {
            return Limit::perMinute(20)->by('portal-payment|'.$request->ip());
        });

        RateLimiter::for('heavy-document-ops', function (Request $request) {
            $key = $request->user()?->id ? 'user:'.$request->user()->id : 'ip:'.$request->ip();

            return Limit::perMinute(15)->by('heavy-ops|'.$key);
        });

        RateLimiter::for('midtrans-webhook', function (Request $request) {
            return Limit::perMinute(120)->by('midtrans-webhook|'.$request->ip());
        });

        Event::listen(DiagnosingHealth::class, function () {
            DB::select('SELECT 1');
            $storageApp = storage_path('app');
            if (! is_dir($storageApp) || ! is_writable($storageApp)) {
                throw new RuntimeException('Storage directory is not writable.');
            }
        });
    }
}
