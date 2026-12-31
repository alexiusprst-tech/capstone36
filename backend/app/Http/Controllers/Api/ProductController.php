<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductUnit;
use App\Models\PurchaseTransaction;
use App\Models\SalesOrder;
use App\Models\WarehouseRequest;
use App\Services\InventoryTransaction;
use App\Services\SalesOrderInventory;
use App\Services\StockLedger;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ProductController extends Controller
{
    /**
     * Get paginated products with search, filtering, and sorting.
     */
    public function index(Request $request): JsonResponse
    {
        $search = trim((string) $request->query('search', ''));
        $category = trim((string) $request->query('category', ''));
        $unit = trim((string) $request->query('unit', ''));
        $status = trim((string) $request->query('status', ''));
        $archived = filter_var($request->query('archived', false), FILTER_VALIDATE_BOOL);
        $sortBy = (string) $request->query('sort_by', 'sku');
        $sortDir = strtolower((string) $request->query('sort_dir', 'asc')) === 'desc' ? 'desc' : 'asc';
        $perPage = (int) $request->query('per_page', 10);

        // Allowed sort columns to prevent SQL injection
        $allowedSorts = ['id', 'sku', 'name', 'category', 'unit', 'stock', 'last_buy_price', 'hpp', 'sell_price', 'status', 'created_at', 'deleted_at'];
        if (! in_array($sortBy, $allowedSorts, true)) {
            $sortBy = 'sku';
        }

        $query = $archived ? Product::onlyTrashed() : Product::query();

        if ($search) {
            $like = DB::connection()->getDriverName() === 'pgsql' ? 'ilike' : 'like';
            $query->where(function ($q) use ($search, $like) {
                $q->where('sku', $like, "%{$search}%")
                    ->orWhere('name', $like, "%{$search}%")
                    ->orWhere('category', $like, "%{$search}%")
                    ->orWhere('unit', $like, "%{$search}%")
                    ->orWhere('description', $like, "%{$search}%");
            });
        }

        if ($category && $category !== 'Semua Kategori') {
            $query->where('category', $category);
        }

        if ($unit && $unit !== 'Semua Satuan') {
            $query->where('unit', $unit);
        }

        if ($status && $status !== 'Semua Status') {
            $query->where('status', $status);
        }

        $totalStock = (clone $query)->sum('stock');
        $totalItems = (clone $query)->count();

        if ($perPage === -1 || $perPage > 500) {
            $products = $query->orderBy($sortBy, $sortDir)->limit(5000)->get();
            $paginated = [
                'current_page' => 1,
                'data' => $products,
                'from' => $products->count() > 0 ? 1 : 0,
                'last_page' => 1,
                'per_page' => $products->count(),
                'to' => $products->count(),
                'total' => $totalItems,
            ];
        } else {
            $paginated = $query->orderBy($sortBy, $sortDir)->paginate(max(1, $perPage));
        }

        $items = is_array($paginated) ? $paginated['data'] : $paginated->items();
        $currentPage = is_array($paginated) ? $paginated['current_page'] : $paginated->currentPage();
        $lastPage = is_array($paginated) ? $paginated['last_page'] : $paginated->lastPage();
        $perPageCount = is_array($paginated) ? $paginated['per_page'] : $paginated->perPage();
        $from = is_array($paginated) ? $paginated['from'] : ($paginated->firstItem() ?? 0);
        $to = is_array($paginated) ? $paginated['to'] : ($paginated->lastItem() ?? 0);
        $allocated = DB::table('sales_order_allocations')->whereIn('product_id', collect($items)->pluck('id'))
            ->groupBy('product_id')->selectRaw('product_id, SUM(qty) as allocated')->pluck('allocated', 'product_id');
        $archivedTotal = (int) Product::onlyTrashed()->count();
        foreach ($items as $product) {
            $product->setAttribute('is_archived', $product->trashed());
            $product->setAttribute('allocated_stock', (int) ($allocated[$product->id] ?? 0));
            $product->setAttribute('available_stock', max(0, $product->stock - ($allocated[$product->id] ?? 0)));
        }

        return response()->json([
            'success' => true,
            'data' => $items,
            'meta' => [
                'current_page' => $currentPage,
                'last_page' => $lastPage,
                'per_page' => $perPageCount,
                'total' => $totalItems,
                'from' => $from,
                'to' => $to,
                'total_stock' => (int) $totalStock,
                'archived_total' => $archivedTotal,
            ],
        ]);
    }

    /**
     * Store a new product.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'sku' => 'required|string|max:50|unique:products,sku',
            'name' => 'required|string|max:255',
            'category' => 'required|string|max:150',
            'unit' => 'required|string|max:50',
            'description' => 'nullable|string',
            'stock' => 'nullable|integer|min:0|max:1000000000',
            'min_stock' => 'nullable|integer|min:0|max:1000000000',
            'last_buy_price' => 'nullable|numeric|decimal:0,2|min:0|max:1000000000000',
            'hpp' => 'nullable|numeric|decimal:0,2|min:0|max:1000000000000',
            'sell_price' => 'nullable|numeric|decimal:0,2|min:0|max:1000000000000',
            'status' => 'nullable|string|max:30',
        ]);

        $validated['stock'] = $validated['stock'] ?? 0;
        $validated['min_stock'] = $validated['min_stock'] ?? 10;
        foreach (['last_buy_price', 'hpp', 'sell_price'] as $price) {
            $validated[$price] = $validated[$price] ?? 0;
        }
        $actor = $request->user();
        $actorName = $actor?->name ?? 'Pengguna';
        $validated['status'] = Product::stockStatus($validated['stock'], $validated['min_stock']);
        $validated['created_by'] = $actorName;
        $validated['updated_by'] = $actorName;

        $product = InventoryTransaction::run(function () use ($validated, $actor) {
            abort_if(Product::withTrashed()->where('sku', $validated['sku'])->exists(), 409, 'SKU sudah digunakan. Muat ulang katalog sebelum menambah barang.');
            ProductCategory::firstOrCreate(['name' => $validated['category']]);
            ProductUnit::firstOrCreate(['name' => $validated['unit']]);
            $product = Product::create($validated);
            StockLedger::record($product, 0, $product->stock, $actor, 'OPENING', 'product', (string) $product->id, 'Saldo awal barang.');
            app(SalesOrderInventory::class)->reallocateDrafts();

            return $product;
        });

        return response()->json([
            'success' => true,
            'message' => 'Barang berhasil ditambahkan.',
            'data' => $product,
        ], 201);
    }

    /**
     * Show a product.
     */
    public function show(int $id): JsonResponse
    {
        $product = Product::findOrFail($id);

        return response()->json([
            'success' => true,
            'data' => $product,
        ]);
    }

    /**
     * Update an existing product.
     */
    public function update(Request $request, int $id): JsonResponse
    {
        $product = Product::findOrFail($id);

        $validated = $request->validate([
            'sku' => "required|string|max:50|unique:products,sku,{$id}",
            'name' => 'required|string|max:255',
            'category' => 'required|string|max:150',
            'unit' => 'required|string|max:50',
            'description' => 'nullable|string',
            'stock' => 'sometimes|integer|min:0|max:1000000000',
            'min_stock' => 'sometimes|integer|min:0|max:1000000000',
            'last_buy_price' => 'nullable|numeric|decimal:0,2|min:0|max:1000000000000',
            'hpp' => 'nullable|numeric|decimal:0,2|min:0|max:1000000000000',
            'sell_price' => 'nullable|numeric|decimal:0,2|min:0|max:1000000000000',
            'status' => 'nullable|string|max:30',
            'adjustment_reason' => 'nullable|string|max:1000',
        ]);

        $actor = $request->user();
        $validated['updated_by'] = $actor?->name ?? 'Pengguna';
        foreach (['last_buy_price', 'hpp', 'sell_price'] as $price) {
            if (array_key_exists($price, $validated) && $validated[$price] === null) {
                $validated[$price] = 0;
            }
        }
        $reason = $validated['adjustment_reason'] ?? 'Perubahan stok melalui pengelolaan barang.';
        unset($validated['adjustment_reason']);

        InventoryTransaction::run(function () use ($product, $validated, $reason, $actor) {
            $locked = Product::whereKey($product->id)->lockForUpdate()->firstOrFail();
            $allocated = (int) DB::table('sales_order_allocations')->where('product_id', $locked->id)->sum('qty');
            abort_if(($validated['stock'] ?? $locked->stock) < $allocated, 409, 'Stok fisik tidak boleh kurang dari alokasi aktif.');
            abort_if($validated['sku'] !== $locked->sku, 409, 'SKU permanen setelah barang disimpan dan tidak dapat diubah.');
            abort_if($validated['unit'] !== $locked->unit && ($allocated > 0 || $this->hasOpenProcurement($locked->sku)), 409, 'Satuan barang tidak dapat diubah selama ada alokasi atau pengadaan aktif.');
            ProductCategory::firstOrCreate(['name' => $validated['category']]);
            ProductUnit::firstOrCreate(['name' => $validated['unit']]);
            $before = $locked->stock;
            $validated['status'] = Product::stockStatus($validated['stock'] ?? $locked->stock, $validated['min_stock'] ?? $locked->min_stock);
            $locked->update($validated);
            if ($before !== $locked->stock) {
                StockLedger::record($locked, $before, $locked->stock, $actor, 'ADJUSTMENT', 'product', (string) $locked->id, $reason);
                app(SalesOrderInventory::class)->reallocateDrafts();
            }
        });
        $product->refresh();

        return response()->json([
            'success' => true,
            'message' => 'Data barang berhasil diperbarui.',
            'data' => $product,
        ]);
    }

    /**
     * Delete a product.
     */
    public function destroy(int $id): JsonResponse
    {
        $product = Product::findOrFail($id);
        $sku = $product->sku;
        InventoryTransaction::run(function () use ($product) {
            $locked = Product::whereKey($product->id)->lockForUpdate()->firstOrFail();
            abort_if(DB::table('sales_order_allocations')->where('product_id', $locked->id)->exists(), 409, 'Barang sedang dialokasikan ke pesanan dan tidak dapat dihapus.');
            abort_if($this->hasOpenProcurement($locked->sku), 409, 'Barang masih digunakan pengadaan aktif dan tidak dapat diarsipkan.');
            abort_if($this->hasActiveSalesOrder($locked->sku), 409, 'Barang masih tercantum pada pesanan aktif dan tidak dapat diarsipkan.');
            $locked->delete();
        });

        return response()->json([
            'success' => true,
            'message' => "Barang {$sku} berhasil diarsipkan. Riwayat stok tetap tersimpan.",
        ]);
    }

    public function restore(int $id): JsonResponse
    {
        $product = InventoryTransaction::run(function () use ($id) {
            $product = Product::onlyTrashed()->whereKey($id)->lockForUpdate()->firstOrFail();
            ProductCategory::firstOrCreate(['name' => $product->category]);
            ProductUnit::firstOrCreate(['name' => $product->unit]);
            $product->restore();
            app(SalesOrderInventory::class)->reallocateDrafts();

            return $product;
        });

        return response()->json(['success' => true, 'message' => 'Barang berhasil dipulihkan.', 'data' => $product]);
    }

    /**
     * Get categories list with counts.
     */
    public function getCategories(): JsonResponse
    {
        $categories = ProductCategory::orderBy('name')->get();

        // Count products per category
        $counts = Product::select('category', DB::raw('count(*) as count'))
            ->groupBy('category')
            ->pluck('count', 'category');

        $result = $categories->map(function ($cat) use ($counts) {
            return [
                'id' => $cat->id,
                'name' => $cat->name,
                'code' => $cat->code,
                'description' => $cat->description,
                'count' => $counts[$cat->name] ?? 0,
            ];
        });

        // Include categories referenced by products without mutating the database on GET.
        foreach ($counts as $catName => $count) {
            if (! $categories->contains('name', $catName)) {
                $result->push([
                    'id' => null,
                    'name' => $catName,
                    'code' => null,
                    'description' => null,
                    'count' => $count,
                ]);
            }
        }

        return response()->json([
            'success' => true,
            'data' => $result->sortBy('name')->values(),
        ]);
    }

    /**
     * Store a category.
     */
    public function storeCategory(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:150|unique:product_categories,name',
            'code' => 'nullable|string|max:50',
            'description' => 'nullable|string',
        ]);

        $category = ProductCategory::create($validated);

        return response()->json([
            'success' => true,
            'message' => 'Kategori berhasil dibuat.',
            'data' => $category,
        ], 201);
    }

    /**
     * Update a category.
     */
    public function updateCategory(Request $request, int $id): JsonResponse
    {
        $category = ProductCategory::findOrFail($id);
        $oldName = $category->name;

        $validated = $request->validate([
            'name' => "required|string|max:150|unique:product_categories,name,{$id}",
            'code' => 'nullable|string|max:50',
            'description' => 'nullable|string',
        ]);

        DB::transaction(function () use ($category, $oldName, $validated) {
            $category->update($validated);

            if ($oldName !== $validated['name']) {
                Product::withTrashed()->where('category', $oldName)->update(['category' => $validated['name']]);
            }
        });

        return response()->json([
            'success' => true,
            'message' => 'Kategori berhasil diperbarui.',
            'data' => $category,
        ]);
    }

    /**
     * Delete a category.
     */
    public function destroyCategory(int $id): JsonResponse
    {
        $category = ProductCategory::findOrFail($id);
        $productCount = Product::withTrashed()->where('category', $category->name)->count();

        if ($productCount > 0) {
            return response()->json([
                'success' => false,
                'message' => "Tidak dapat menghapus kategori karena masih digunakan oleh {$productCount} barang.",
            ], 422);
        }

        $category->delete();

        return response()->json([
            'success' => true,
            'message' => 'Kategori berhasil dihapus.',
        ]);
    }

    /**
     * Get units list with counts.
     */
    public function getUnits(): JsonResponse
    {
        $units = ProductUnit::orderBy('name')->get();

        $counts = Product::select('unit', DB::raw('count(*) as count'))
            ->groupBy('unit')
            ->pluck('count', 'unit');

        $result = $units->map(function ($u) use ($counts) {
            return [
                'id' => $u->id,
                'name' => $u->name,
                'description' => $u->description,
                'count' => $counts[$u->name] ?? 0,
            ];
        });

        // Include units referenced by products without mutating the database on GET.
        foreach ($counts as $unitName => $count) {
            if (! $units->contains('name', $unitName)) {
                $result->push([
                    'id' => null,
                    'name' => $unitName,
                    'description' => null,
                    'count' => $count,
                ]);
            }
        }

        return response()->json([
            'success' => true,
            'data' => $result->sortBy('name')->values(),
        ]);
    }

    /**
     * Store a unit.
     */
    public function storeUnit(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:50|unique:product_units,name',
            'description' => 'nullable|string',
        ]);

        $unit = ProductUnit::create($validated);

        return response()->json([
            'success' => true,
            'message' => 'Satuan berhasil dibuat.',
            'data' => $unit,
        ], 201);
    }

    /**
     * Update a unit.
     */
    public function updateUnit(Request $request, int $id): JsonResponse
    {
        $unit = ProductUnit::findOrFail($id);
        $oldName = $unit->name;

        $validated = $request->validate([
            'name' => "required|string|max:50|unique:product_units,name,{$id}",
            'description' => 'nullable|string',
        ]);

        InventoryTransaction::run(function () use ($unit, $oldName, $validated) {
            if ($oldName !== $validated['name']) {
                foreach (Product::withTrashed()->where('unit', $oldName)->orderBy('id')->lockForUpdate()->get() as $product) {
                    abort_if(DB::table('sales_order_allocations')->where('product_id', $product->id)->exists() || $this->hasOpenProcurement($product->sku) || $this->hasActiveSalesOrder($product->sku), 409, 'Satuan barang tidak dapat diubah selama ada alokasi, pesanan, atau pengadaan aktif.');
                }
                Product::withTrashed()->where('unit', $oldName)->update(['unit' => $validated['name']]);
            }
            $unit->update($validated);
        });

        return response()->json([
            'success' => true,
            'message' => 'Satuan berhasil diperbarui.',
            'data' => $unit,
        ]);
    }

    /**
     * Delete a unit.
     */
    public function destroyUnit(int $id): JsonResponse
    {
        $unit = ProductUnit::findOrFail($id);
        $productCount = Product::withTrashed()->where('unit', $unit->name)->count();

        if ($productCount > 0) {
            return response()->json([
                'success' => false,
                'message' => "Tidak dapat menghapus satuan karena masih digunakan oleh {$productCount} barang.",
            ], 422);
        }

        $unit->delete();

        return response()->json([
            'success' => true,
            'message' => 'Satuan berhasil dihapus.',
        ]);
    }

    /**
     * Bulk import validated products.
     */
    public function import(Request $request): JsonResponse
    {
        $request->validate([
            'items' => 'required|array|min:1|max:10000',
            'items.*.sku' => 'nullable|string|max:50',
            'items.*.stock' => 'nullable|integer|min:0|max:1000000000',
            'items.*.min_stock' => 'nullable|integer|min:0|max:1000000000',
            'items.*.last_buy_price' => 'nullable|numeric|decimal:0,2|min:0|max:1000000000000',
            'items.*.hpp' => 'nullable|numeric|decimal:0,2|min:0|max:1000000000000',
            'items.*.sell_price' => 'nullable|numeric|decimal:0,2|min:0|max:1000000000000',
            'items.*.price' => 'nullable|numeric|decimal:0,2|min:0|max:1000000000000',
            'items.*.name' => 'required|string|max:255',
            'items.*.category' => 'required|string|max:150',
            'items.*.unit' => 'required|string|max:50',
            'duplicate_mode' => 'nullable|string|in:update,skip,auto_id',
        ]);

        $items = $request->input('items', []);
        $duplicateMode = (string) $request->input('duplicate_mode', 'update');
        $actor = $request->user();
        $user = $actor?->name ?? 'Import Excel';

        $imported = 0;
        $updated = 0;
        $skipped = 0;
        $now = now();

        InventoryTransaction::run(function () use ($items, $duplicateMode, $actor, $user, $now, &$imported, &$updated, &$skipped) {
            // A deadlock retry must not carry counts from a rolled-back attempt.
            $imported = $updated = $skipped = 0;
            // Collect unique categories and units
            $categories = [];
            $units = [];

            foreach ($items as $item) {
                $cat = trim((string) ($item['category'] ?? ''));
                $unit = trim((string) ($item['unit'] ?? ''));
                if ($cat !== '') {
                    $categories[$cat] = true;
                }
                if ($unit !== '') {
                    $units[$unit] = true;
                }
            }

            foreach (array_keys($categories) as $catName) {
                ProductCategory::firstOrCreate(['name' => $catName]);
            }

            foreach (array_keys($units) as $unitName) {
                ProductUnit::firstOrCreate(['name' => $unitName]);
            }

            // Existing SKUs
            /** @var Collection<int, Product> $lockedProducts */
            $lockedProducts = Product::withTrashed()->orderBy('id')->lockForUpdate()->get();
            $existingSkus = $lockedProducts->pluck('id', 'sku')->all();
            // MySQL's SKU unique index is case insensitive. Resolve the saved SKU before guards/upsert.
            $canonicalSkus = $lockedProducts->mapWithKeys(fn ($product) => [mb_strtolower($product->sku) => $product->sku])->all();
            $allocations = DB::table('sales_order_allocations')->groupBy('product_id')->selectRaw('product_id, SUM(qty) as qty')->pluck('qty', 'product_id');
            $openProcurementSkus = $this->openProcurementSkus();

            $upsertRows = [];

            foreach ($items as $idx => $item) {
                $sku = trim((string) ($item['sku'] ?? $item['id'] ?? ''));
                $name = trim((string) ($item['name'] ?? ''));
                $category = trim((string) ($item['category'] ?? 'Umum'));
                $unit = trim((string) ($item['unit'] ?? 'PCS'));
                $stock = (int) ($item['stock'] ?? 0);
                $minStock = (int) ($item['min_stock'] ?? 10);
                $lastBuy = (float) ($item['last_buy_price'] ?? 0);
                $hpp = (float) ($item['hpp'] ?? 0);
                $sellPrice = (float) ($item['sell_price'] ?? $item['price'] ?? 0);
                $description = $item['description'] ?? null;
                $status = Product::stockStatus($stock, $minStock);

                if ($sku === '') {
                    $sequence = count($existingSkus) + $idx + 1;
                    do {
                        $sku = 'BRG-'.str_pad((string) $sequence++, 6, '0', STR_PAD_LEFT);
                    } while (isset($existingSkus[$sku]));
                }

                $sku = $canonicalSkus[mb_strtolower($sku)] ?? $sku;

                $isExisting = isset($existingSkus[$sku]);
                if ($isExisting && $duplicateMode === 'update') {
                    /** @var ?Product $existing */
                    $existing = $lockedProducts->firstWhere('sku', $sku);
                    abort_if($existing !== null && $existing->trashed(), 409, 'SKU '.$sku.' telah diarsipkan. Pulihkan barang sebelum mengimpor ulang.');
                    abort_if($stock < ($allocations[$existingSkus[$sku]] ?? 0), 409, 'Stok impor tidak boleh kurang dari alokasi aktif untuk '.$sku.'.');
                    abort_if($existing !== null && $existing->unit !== $unit && (($allocations[$existing->id] ?? 0) > 0 || isset($openProcurementSkus[$sku])), 409, 'Satuan barang tidak dapat diubah selama ada alokasi atau pengadaan aktif.');
                }

                if ($isExisting && $duplicateMode === 'skip') {
                    $skipped++;

                    continue;
                }

                if ($isExisting && $duplicateMode === 'auto_id') {
                    $sku = 'BRG-'.uniqid();
                    $isExisting = false;
                }

                if ($isExisting) {
                    $updated++;
                } else {
                    $imported++;
                    $existingSkus[$sku] = 0;
                    $canonicalSkus[mb_strtolower($sku)] = $sku;
                }

                $upsertRows[$sku] = [
                    'sku' => $sku,
                    'name' => $name,
                    'category' => $category,
                    'unit' => $unit,
                    'description' => $description,
                    'stock' => $stock,
                    'min_stock' => $minStock,
                    'last_buy_price' => $lastBuy,
                    'hpp' => $hpp,
                    'sell_price' => $sellPrice,
                    'status' => $status,
                    'created_by' => $user,
                    'updated_by' => $user,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            if (! empty($upsertRows)) {
                foreach (array_chunk(array_values($upsertRows), 400) as $chunk) {
                    Product::upsert($chunk, ['sku'], [
                        'name', 'category', 'unit', 'description', 'stock', 'min_stock',
                        'last_buy_price', 'hpp', 'sell_price', 'status', 'updated_by', 'updated_at',
                    ]);
                }
                $oldBySku = $lockedProducts->keyBy('sku');
                foreach (Product::whereIn('sku', array_keys($upsertRows))->get() as $product) {
                    $old = $oldBySku->get($product->sku);
                    if (! $old || $old->stock !== $product->stock) {
                        StockLedger::record($product, $old?->stock ?? 0, $product->stock, $actor, $old ? 'ADJUSTMENT' : 'OPENING', 'import', null, 'Impor katalog barang.');
                    }
                }
                app(SalesOrderInventory::class)->reallocateDrafts();
            }
        });

        return response()->json([
            'success' => true,
            'message' => "Proses import selesai. Berhasil: {$imported} baru, {$updated} diperbarui, {$skipped} dilewati.",
            'data' => [
                'imported' => $imported,
                'updated' => $updated,
                'skipped' => $skipped,
                'total' => $imported + $updated,
            ],
        ]);
    }

    /**
     * @return array<string, true>
     */
    private function openProcurementSkus(): array
    {
        $skus = [];
        foreach (PurchaseTransaction::whereNotIn('status', ['DITERIMA_GUDANG', 'DIBATALKAN'])->get(['items']) as $purchase) {
            foreach ((array) $purchase->items as $item) {
                if (! empty($item['sku'])) {
                    $skus[(string) $item['sku']] = true;
                }
            }
        }
        foreach (WarehouseRequest::whereNotIn('status', ['SELESAI', 'DIBATALKAN'])->get(['items']) as $request) {
            foreach ((array) $request->items as $item) {
                if (! empty($item['sku'])) {
                    $skus[(string) $item['sku']] = true;
                }
            }
        }

        return $skus;
    }

    private function hasOpenProcurement(string $sku): bool
    {
        return isset($this->openProcurementSkus()[$sku]);
    }

    private function hasActiveSalesOrder(string $sku): bool
    {
        $needle = mb_strtolower($sku);
        foreach (SalesOrder::whereNotIn('status', ['Selesai', 'Ditolak'])->get(['items']) as $order) {
            foreach ((array) $order->items as $item) {
                if (mb_strtolower((string) ($item['sku'] ?? '')) === $needle) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Download Excel template.
     */
    public function downloadTemplate(): BinaryFileResponse|JsonResponse
    {
        $paths = [
            public_path('templates/data_barang_template (2).xlsx'),
            base_path('../data_barang_template (2).xlsx'),
            base_path('../data_barang_20261014_103611.xlsx'),
        ];

        foreach ($paths as $path) {
            if (file_exists($path)) {
                return response()->download($path, 'data_barang_template (2).xlsx', [
                    'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                ]);
            }
        }

        return response()->json(['error' => 'File template tidak ditemukan'], 404);
    }

    /**
     * Serve the private RKAS catalog seed strictly to authenticated WAREHOUSE users.
     */
    public function rkasSeed(): JsonResponse
    {
        $path = database_path('data/products_seed.json');
        if (! is_file($path)) {
            return response()->json(['error' => 'Data RKAS lokal tidak ditemukan.'], 404);
        }

        $decoded = json_decode((string) file_get_contents($path), true);
        if (! is_array($decoded)) {
            return response()->json(['error' => 'Format data RKAS tidak valid.'], 500);
        }

        return response()->json($decoded);
    }
}
