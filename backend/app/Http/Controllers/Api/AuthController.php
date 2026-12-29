<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

class AuthController extends Controller
{
    /**
     * Authenticate an existing user and generate a personal access token.
     */
    public function login(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
        ]);

        $email = strtolower(trim($validated['email']));
        $user = User::where('email', $email)->first();

        $valid = $user && Hash::check($validated['password'], $user->password);

        if (! $valid) {
            throw ValidationException::withMessages([
                'email' => ['Email atau kata sandi tidak sesuai.'],
            ]);
        }

        $token = $user->createToken('auth-token')->plainTextToken;

        return response()->json([
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role,
                'must_change_password' => (bool) $user->must_change_password,
            ],
            'token' => $token,
        ]);
    }

    /**
     * Log the current user out by revoking the current access token.
     */
    public function logout(Request $request): JsonResponse
    {
        /** @var User|null $user */
        $user = $request->user();

        if ($user) {
            $user->currentAccessToken()?->delete();
        }

        $bearer = $request->bearerToken();
        if ($bearer) {
            PersonalAccessToken::findToken($bearer)?->delete();
        }

        Auth::forgetGuards();

        return response()->json([
            'message' => 'Successfully logged out.',
        ]);
    }

    /**
     * Get the authenticated user details.
     */
    public function user(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json([
            'user' => $user?->only([
                'id',
                'name',
                'email',
                'role',
                'must_change_password',
                'customer_id',
                'supplier_id',
                'password_changed_at',
                'created_at',
            ]),
        ]);
    }

    /**
     * Update the authenticated user's password and revoke other active API tokens.
     */
    public function updatePassword(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => [
                'required',
                'string',
                'confirmed',
                'different:current_password',
                Password::min(8)->mixedCase()->numbers()->symbols(),
            ],
        ], [
            'password.min' => 'Kata sandi baru minimal 8 karakter.',
            'password.mixed' => 'Kata sandi baru harus mengandung huruf kapital dan huruf kecil.',
            'password.numbers' => 'Kata sandi baru harus mengandung minimal 1 angka.',
            'password.symbols' => 'Kata sandi baru harus mengandung minimal 1 simbol/karakter khusus.',
            'password.different' => 'Kata sandi baru harus berbeda dari kata sandi saat ini.',
            'password.confirmed' => 'Konfirmasi kata sandi baru tidak cocok.',
        ]);

        /** @var User $user */
        $user = $request->user();
        if (! Hash::check($validated['current_password'], $user->password)) {
            throw ValidationException::withMessages([
                'current_password' => ['Kata sandi saat ini tidak sesuai.'],
            ]);
        }

        $user->password = $validated['password'];
        $user->must_change_password = false;
        $user->password_changed_at = now();
        $user->save();

        $currentToken = $user->currentAccessToken();
        $currentTokenId = $currentToken instanceof PersonalAccessToken ? $currentToken->id : null;
        $query = $user->tokens();
        if ($currentTokenId !== null) {
            $query->where('id', '!=', $currentTokenId);
        }
        $query->delete();

        return response()->json([
            'success' => true,
            'message' => 'Kata sandi berhasil diperbarui.',
            'user' => $user->only('id', 'name', 'email', 'role', 'must_change_password'),
        ]);
    }

    /**
     * Issue a single-use password reset token (60-minute TTL) without enumerating accounts.
     */
    public function forgotPassword(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'string', 'email'],
        ]);

        $email = strtolower(trim($validated['email']));
        $user = User::where('email', $email)->first();

        if ($user) {
            $plainToken = Str::random(64);
            DB::table('password_reset_tokens')->updateOrInsert(
                ['email' => $email],
                [
                    'token' => Hash::make($plainToken),
                    'created_at' => now(),
                ]
            );

            try {
                $resetUrl = rtrim((string) config('app.url', 'http://localhost:8000'), '/').'/login?reset_token='.urlencode($plainToken).'&email='.urlencode($email);
                Mail::raw(
                    "Permintaan reset kata sandi akun ERP CV Alpharo Artha Jaya.\n\nToken Reset: {$plainToken}\nTautan Reset: {$resetUrl}\n\nToken berlaku selama 60 menit. Abaikan pesan ini bila Anda tidak merasa meminta reset kata sandi.",
                    function ($message) use ($user) {
                        $message->to($user->email, $user->name)
                            ->subject('Reset Kata Sandi ERP CV Alpharo Artha Jaya');
                    }
                );
            } catch (\Throwable $error) {
                Log::warning('Password reset email dispatch failed.', [
                    'user_id' => $user->id,
                    'error' => $error->getMessage(),
                ]);
            }
        }

        return response()->json([
            'success' => true,
            'message' => 'Jika email terdaftar, instruksi reset kata sandi telah dicatat.',
        ]);
    }

    /**
     * Complete a password reset using a valid, unexpired, single-use token.
     */
    public function resetPassword(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'string', 'email'],
            'token' => ['required', 'string', 'max:255'],
            'password' => [
                'required',
                'string',
                'confirmed',
                Password::min(8)->mixedCase()->numbers()->symbols(),
            ],
        ]);

        $email = strtolower(trim($validated['email']));
        $record = DB::table('password_reset_tokens')->where('email', $email)->first();

        $expired = ! $record || ! $record->created_at || now()->subMinutes(60)->isAfter($record->created_at);
        if ($expired || ! Hash::check($validated['token'], (string) $record->token)) {
            throw ValidationException::withMessages([
                'token' => ['Token reset kata sandi tidak valid atau sudah kedaluwarsa.'],
            ]);
        }

        $user = User::where('email', $email)->first();
        if (! $user) {
            throw ValidationException::withMessages([
                'email' => ['Akun tidak ditemukan.'],
            ]);
        }

        DB::transaction(function () use ($user, $email, $validated) {
            $user->password = $validated['password'];
            $user->must_change_password = false;
            $user->password_changed_at = now();
            $user->save();
            $user->tokens()->delete();
            if (Schema::hasTable('sessions')) {
                DB::table('sessions')->where('user_id', $user->id)->delete();
            }
            DB::table('password_reset_tokens')->where('email', $email)->delete();
        });

        return response()->json([
            'success' => true,
            'message' => 'Kata sandi berhasil direset. Silakan masuk kembali.',
        ]);
    }
}
