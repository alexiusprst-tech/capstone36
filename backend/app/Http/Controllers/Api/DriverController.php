<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Driver;
use App\Models\SalesOrderShipment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class DriverController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $includeInactive = filter_var($request->query('include_inactive', false), FILTER_VALIDATE_BOOL);

        $drivers = Driver::query()
            ->when(! $includeInactive, fn ($q) => $q->active())
            ->orderByDesc('is_active')
            ->orderBy('name')
            ->get()
            ->map(fn (Driver $driver) => $this->present($driver))
            ->values();

        return response()->json([
            'success' => true,
            'data' => $drivers,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $this->validatePayload($request);
        $name = trim($validated['name']);

        $driver = DB::transaction(function () use ($validated, $name) {
            Driver::query()->orderByDesc('id')->limit(1)->lockForUpdate()->get();
            $this->assertUniqueName($name);

            return Driver::create([
                'name' => $name,
                'phone' => $this->nullableTrim($validated['phone'] ?? null),
                'is_active' => array_key_exists('is_active', $validated) ? (bool) $validated['is_active'] : true,
            ]);
        }, 3);

        return response()->json([
            'success' => true,
            'message' => "Driver {$driver->name} berhasil ditambahkan.",
            'data' => $this->present($driver),
        ], 201);
    }

    public function update(Request $request, Driver $driver): JsonResponse
    {
        $validated = $this->validatePayload($request);
        $name = trim($validated['name']);

        DB::transaction(function () use ($driver, $validated, $name) {
            $locked = Driver::whereKey($driver->id)->lockForUpdate()->firstOrFail();
            $this->assertUniqueName($name, $locked->id);

            $locked->update([
                'name' => $name,
                'phone' => $this->nullableTrim($validated['phone'] ?? null),
                'is_active' => array_key_exists('is_active', $validated) ? (bool) $validated['is_active'] : $locked->is_active,
            ]);
        }, 3);

        return response()->json([
            'success' => true,
            'message' => "Data driver {$driver->name} berhasil diperbarui.",
            'data' => $this->present($driver->fresh()),
        ]);
    }

    public function destroy(Driver $driver): JsonResponse
    {
        $name = $driver->name;
        DB::transaction(function () use ($driver) {
            $locked = Driver::whereKey($driver->id)->lockForUpdate()->firstOrFail();
            if (Schema::hasTable('sales_order_shipments')) {
                $inActiveShipment = SalesOrderShipment::query()
                    ->whereNull('received_at')
                    ->whereRaw('LOWER(driver_name) = ?', [mb_strtolower($locked->name)])
                    ->exists();
                abort_if($inActiveShipment, 409, 'Driver masih tercatat pada pengiriman aktif yang belum selesai diterima.');
            }
            $locked->delete();
        }, 3);

        return response()->json([
            'success' => true,
            'message' => "Driver {$name} berhasil dihapus dari daftar aktif.",
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validatePayload(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'phone' => ['nullable', 'string', 'max:40'],
            'is_active' => ['nullable', 'boolean'],
        ], [
            'name.required' => 'Nama driver wajib diisi.',
            'name.min' => 'Nama driver minimal 2 karakter.',
            'name.max' => 'Nama driver maksimal 120 karakter.',
            'phone.max' => 'Nomor telepon driver maksimal 40 karakter.',
        ]);
    }

    private function assertUniqueName(string $name, ?int $ignoreId = null): void
    {
        $exists = Driver::query()
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
            ->when($ignoreId !== null, fn ($q) => $q->whereKeyNot($ignoreId))
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages([
                'name' => "Driver dengan nama {$name} sudah terdaftar.",
            ]);
        }
    }

    private function nullableTrim(mixed $value): ?string
    {
        $trimmed = trim((string) ($value ?? ''));

        return $trimmed === '' ? null : $trimmed;
    }

    /**
     * @return array<string, mixed>
     */
    private function present(Driver $driver): array
    {
        return [
            'id' => $driver->id,
            'name' => $driver->name,
            'phone' => $driver->phone,
            'is_active' => (bool) $driver->is_active,
        ];
    }
}
