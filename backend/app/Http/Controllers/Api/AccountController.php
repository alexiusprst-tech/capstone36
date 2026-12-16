<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class AccountController extends Controller
{
    private const ROLES = [
        'MARKETING',
        'DIREKTUR',
        'ADMINISTRASI',
        'WAREHOUSE',
        'FINANCE',
        'CLIENT',
        'SUPPLIER',
    ];

    public function index(Request $request): JsonResponse
    {
        $this->ensureDirector($request);

        return response()->json([
            'users' => User::query()
                ->orderBy('name')
                ->get(['id', 'name', 'email', 'role', 'must_change_password', 'created_at']),
            'creatable_roles' => self::ROLES,
            'default_initial_password' => 'password123',
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $this->ensureDirector($request);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:'.User::class],
            'role' => ['required', 'string', Rule::in(self::ROLES)],
            'password' => ['nullable', 'string', Password::defaults()],
            'customer_id' => ['nullable', 'integer', 'exists:customers,id'],
            'supplier_id' => ['nullable', 'integer', 'exists:suppliers,id'],
        ]);

        $usedDefaultPassword = blank($validated['password'] ?? null);
        $validated['password'] = $usedDefaultPassword ? 'password123' : $validated['password'];
        $validated['must_change_password'] = true;

        if ($validated['role'] === 'CLIENT' && empty($validated['customer_id'])) {
            $matches = Customer::query()->whereRaw('LOWER(email) = ?', [$validated['email']])->limit(2)->pluck('id');
            if ($matches->count() === 1) {
                $validated['customer_id'] = $matches->first();
            }
        }
        if ($validated['role'] === 'SUPPLIER' && empty($validated['supplier_id'])) {
            $matches = Supplier::query()->whereRaw('LOWER(email) = ?', [$validated['email']])->limit(2)->pluck('id');
            if ($matches->count() === 1) {
                $validated['supplier_id'] = $matches->first();
            }
        }

        $user = User::create($validated);

        return response()->json([
            'user' => $user->only(['id', 'name', 'email', 'role', 'must_change_password', 'created_at']),
            'default_password_used' => $usedDefaultPassword,
        ], 201);
    }

    public function destroy(Request $request, User $user): JsonResponse
    {
        $this->ensureDirector($request);

        if ((int) $request->user()?->id === (int) $user->id) {
            abort(422, 'Anda tidak dapat menghapus akun yang sedang digunakan.');
        }

        if (strtoupper((string) $user->role) === 'DIREKTUR' && User::where('role', 'DIREKTUR')->count() <= 1) {
            abort(422, 'Minimal harus ada satu akun Direktur aktif di sistem.');
        }

        try {
            $user->tokens()->delete();
            $user->delete();
        } catch (QueryException) {
            abort(409, 'Akun ini tidak dapat dihapus karena masih terikat pada riwayat transaksi operasional.');
        }

        return response()->json([
            'success' => true,
            'message' => "Akun {$user->name} berhasil dihapus.",
        ]);
    }

    private function ensureDirector(Request $request): void
    {
        $role = strtoupper((string) ($request->user()?->role ?? ''));
        abort_unless($role === 'DIREKTUR', 403, 'Akses kelola akun hanya untuk Direktur.');
    }
}
