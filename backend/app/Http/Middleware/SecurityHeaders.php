<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $response->headers->set('X-Frame-Options', 'SAMEORIGIN', false);
        $response->headers->set('X-Content-Type-Options', 'nosniff', false);
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin', false);
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=()', false);
        $devOrigin = '';
        if (app()->environment(['local', 'testing']) && is_file(public_path('hot'))) {
            $hotUrl = trim((string) @file_get_contents(public_path('hot')));
            if ($hotUrl !== '' && filter_var($hotUrl, FILTER_VALIDATE_URL)) {
                $parts = parse_url($hotUrl);
                $host = ($parts['scheme'] ?? 'http').'://'.($parts['host'] ?? '127.0.0.1').(isset($parts['port']) ? ':'.$parts['port'] : '');
                $devOrigin = ' '.$host;
            }
        }

        $scriptEval = app()->environment(['local', 'testing']) ? " 'unsafe-eval'" : '';
        $wsSchemes = $devOrigin !== '' ? ' ws: wss:' : '';

        $response->headers->set(
            'Content-Security-Policy',
            "default-src 'self'; base-uri 'self'; frame-ancestors 'self'; object-src 'none'; "
            ."script-src 'self' 'unsafe-inline'{$scriptEval}{$devOrigin}; "
            ."style-src 'self' 'unsafe-inline' https://fonts.googleapis.com{$devOrigin}; "
            ."font-src 'self' data: https://fonts.gstatic.com; "
            ."img-src 'self' data: blob: https:{$devOrigin}; "
            ."frame-src 'self' blob: https://www.google.com https://maps.google.com; "
            ."connect-src 'self'{$wsSchemes} https://api.sandbox.midtrans.com https://api.midtrans.com{$devOrigin};",
            false
        );

        if ($request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains', false);
        }

        return $response;
    }
}
