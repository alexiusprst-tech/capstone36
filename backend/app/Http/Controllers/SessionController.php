<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Laravel\Sanctum\PersonalAccessToken;

class SessionController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
        ]);

        $credentials['email'] = strtolower(trim($credentials['email']));

        if (! Auth::guard('web')->attempt($credentials)) {
            throw ValidationException::withMessages(['email' => ['Email atau kata sandi tidak sesuai.']]);
        }

        $request->session()->regenerate();
        Inertia::clearHistory();
        $user = Auth::guard('web')->user();

        // Keep bearer authentication for the existing transaction API consumers.
        $ttlMinutes = (int) config('sanctum.expiration', 720);
        $expiresAt = $ttlMinutes > 0 ? now()->addMinutes($ttlMinutes) : null;

        return response()->json([
            'user' => $user->only('id', 'name', 'email', 'role', 'must_change_password', 'customer_id', 'supplier_id'),
            'token' => $user->createToken('web-api', ['*'], $expiresAt)->plainTextToken,
        ]);
    }

    public function destroy(Request $request): JsonResponse
    {
        $user = $request->user('web') ?? $request->user('sanctum');

        // Revoke the token presented by this browser (or session-minted web-api tokens on cookie-only logout).
        $token = $request->bearerToken();
        if ($token) {
            $accessToken = PersonalAccessToken::findToken($token);
            if ($accessToken && $user) {
                $user->tokens()->whereKey($accessToken->getKey())->delete();
            } else {
                $accessToken?->delete();
            }
        } elseif ($user) {
            $user->tokens()->where('name', 'web-api')->delete();
        }

        Auth::guard('web')->logout();
        Auth::forgetGuards();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        Inertia::clearHistory();

        return response()->json(['message' => 'Successfully logged out.']);
    }
}
