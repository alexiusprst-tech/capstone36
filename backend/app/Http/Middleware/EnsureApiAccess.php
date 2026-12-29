<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureApiAccess
{
    private const INTERNAL = ['MARKETING', 'WAREHOUSE', 'FINANCE', 'ADMINISTRASI', 'DIREKTUR'];

    public function handle(Request $request, Closure $next): Response
    {
        $role = strtoupper((string) $request->user()?->role);
        $read = in_array($request->method(), ['GET', 'HEAD', 'OPTIONS'], true);
        $module = $request->segment(2);
        $roles = match ($module) {
            'customers' => $read ? self::INTERNAL : ['MARKETING'],
            'products' => $request->is('api/products/rkas-seed')
                ? ['WAREHOUSE']
                : ($read ? self::INTERNAL : ['WAREHOUSE']),
            'inventory' => $read ? self::INTERNAL : [],
            'suppliers' => $read ? [...self::INTERNAL, 'SUPPLIER'] : ['FINANCE'],
            'drivers' => $read ? self::INTERNAL : ['WAREHOUSE', 'ADMINISTRASI'],
            'warehouse' => $read ? self::INTERNAL : ['WAREHOUSE'],
            'purchases' => $request->is('api/purchases/*/payments/proofs/*/file')
                ? ['FINANCE', 'SUPPLIER', 'DIREKTUR']
                : ($read ? [...self::INTERNAL, 'SUPPLIER'] : match (true) {
                    $request->is('api/purchases/*/receive') => ['WAREHOUSE'],
                    $request->is('api/purchases/*/supplier-progress') => ['WAREHOUSE', 'SUPPLIER', 'FINANCE'],
                    $request->is('api/purchases/*/supplier-invoice', 'api/purchases/*/payments/proofs/*/approve', 'api/purchases/*/payments/proofs/*/reject') => ['SUPPLIER'],
                    default => ['FINANCE'],
                }),
            'purchase-payments' => $read ? [...self::INTERNAL, 'SUPPLIER'] : ['FINANCE'],
            'spj' => $read
                ? self::INTERNAL
                : ($request->is('api/spj/projects/*/bundle') ? ['ADMINISTRASI', 'DIREKTUR'] : ['ADMINISTRASI']),
            'document-templates' => $read ? self::INTERNAL : ['ADMINISTRASI'],
            'documents' => $read
                ? self::INTERNAL
                : ($request->isMethod('DELETE') ? ['ADMINISTRASI'] : ['ADMINISTRASI', 'MARKETING', 'FINANCE']),
            'payments' => $read ? self::INTERNAL : ['FINANCE'],
            'notifications' => [...self::INTERNAL, 'SUPPLIER'],
            'orders' => $request->is('api/orders/*/payments/proofs/*/file')
                ? ['FINANCE', 'DIREKTUR']
                : ($request->is('api/orders/*/invoice/delivery', 'api/orders/*/remind-marketing', 'api/orders/*/payments/instruction', 'api/orders/*/payments/manual-settlement', 'api/orders/*/payments/proofs/*/*')
                    ? ['FINANCE']
                    : ($request->is('api/orders/*/payments') ? self::INTERNAL : null)),
            // These controllers enforce their more specific permissions themselves.
            'auth', 'admin' => null,
            default => [],
        };
        abort_if($roles !== null && ! in_array($role, $roles, true), 403, 'Peran Anda tidak berhak melakukan tindakan ini.');

        return $next($request);
    }
}
