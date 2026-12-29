<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsurePasswordChanged
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->must_change_password) {
            if ($request->is('api/*') || $request->expectsJson()) {
                if (! $request->is('api/auth/user', 'api/auth/password', 'api/auth/logout')) {
                    return response()->json([
                        'message' => 'Anda wajib mengganti kata sandi awal terlebih dahulu.',
                        'must_change_password' => true,
                    ], 403);
                }

                return $next($request);
            }

            if (! $request->routeIs('change-password')) {
                return redirect('/change-password');
            }
        }

        return $next($request);
    }
}
