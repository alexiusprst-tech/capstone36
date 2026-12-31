<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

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
                ->with(['customer:id,code,name', 'supplier:id,code,name'])
                ->orderBy('name')
                ->get(['id', 'name', 'email', 'role', 'customer_id', 'supplier_id', 'must_change_password', 'created_at']),
            'creatable_roles' => self::ROLES,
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
        if ($usedDefaultPassword) {
            $configuredInitialPassword = (string) config('auth.default_initial_password', '');
            if (app()->environment('production') && $configuredInitialPassword === '') {
                throw ValidationException::withMessages([
                    'password' => ['Kata sandi awal wajib diisi pada lingkungan produksi.'],
                ]);
            }
            $validated['password'] = $configuredInitialPassword !== '' ? $configuredInitialPassword : 'password123';
        }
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
        $user->load(['customer:id,code,name', 'supplier:id,code,name']);

        return response()->json([
            'user' => $user->only(['id', 'name', 'email', 'role', 'customer_id', 'supplier_id', 'customer', 'supplier', 'must_change_password', 'created_at']),
            'default_password_used' => $usedDefaultPassword,
        ], 201);
    }

    public function update(Request $request, User $user): JsonResponse
    {
        $this->ensureDirector($request);

        $role = strtoupper((string) $user->role);
        $validated = $request->validate([
            'customer_id' => ['nullable', 'integer', 'exists:customers,id'],
            'supplier_id' => ['nullable', 'integer', 'exists:suppliers,id'],
        ]);

        if ($role === 'CLIENT') {
            if (empty($validated['customer_id'])) {
                throw ValidationException::withMessages(['customer_id' => ['Pilih Instansi Client terkait.']]);
            }
            $user->customer_id = (int) $validated['customer_id'];
            $user->supplier_id = null;
        } elseif ($role === 'SUPPLIER') {
            if (empty($validated['supplier_id'])) {
                throw ValidationException::withMessages(['supplier_id' => ['Pilih Mitra Supplier terkait.']]);
            }
            $user->supplier_id = (int) $validated['supplier_id'];
            $user->customer_id = null;
        } else {
            abort(422, 'Hanya akun peran Client atau Supplier yang memiliki ikatan mitra eksternal.');
        }

        $user->save();
        $user->load(['customer:id,code,name', 'supplier:id,code,name']);

        return response()->json([
            'success' => true,
            'message' => "Ikatan mitra akun {$user->name} berhasil diperbarui.",
            'user' => $user->only(['id', 'name', 'email', 'role', 'customer_id', 'supplier_id', 'customer', 'supplier', 'must_change_password', 'created_at']),
        ]);
    }

    public function destroy(Request $request, User $user): JsonResponse
    {
        $this->ensureDirector($request);

        if ((int) $request->user()?->id === (int) $user->id) {
            abort(422, 'Anda tidak dapat menghapus akun yang sedang digunakan.');
        }

        try {
            DB::transaction(function () use ($user) {
                $lockedTarget = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
                if (strtoupper((string) $lockedTarget->role) === 'DIREKTUR') {
                    $directorCount = User::where('role', 'DIREKTUR')->lockForUpdate()->count();
                    abort_if($directorCount <= 1, 422, 'Minimal harus ada satu akun Direktur aktif di sistem.');
                }

                $lockedTarget->tokens()->delete();
                $lockedTarget->delete();
            }, 3);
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
