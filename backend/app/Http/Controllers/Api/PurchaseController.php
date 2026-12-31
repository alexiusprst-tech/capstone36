<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\PurchasePayment;
use App\Models\PurchasePaymentProof;
use App\Models\PurchaseReceipt;
use App\Models\PurchaseTransaction;
use App\Models\SalesOrder;
use App\Models\Supplier;
use App\Models\WarehouseRequest;
use App\Services\DocumentNumberGenerator;
use App\Services\InventoryTransaction;
use App\Services\OperationalStorage;
use App\Services\OrderProcurement;
use App\Services\PurchaseReceiving;
use App\Services\SalesOrderInventory;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PurchaseController extends Controller
{
    public function getWarehouseRequests(Request $request): JsonResponse
    {
        $data = $request->validate(['search' => 'nullable|string|max:255', 'status' => 'nullable|string|max:50']);
        $query = WarehouseRequest::with('order');
        if (! empty($data['status'])) {
            $query->where('status', $data['status']);
        }
        if (! empty($data['search'])) {
            $like = DB::connection()->getDriverName() === 'pgsql' ? 'ilike' : 'like';
            $query->where(function ($q) use ($data, $like) {
                $q->where('request_code', $like, '%'.$data['search'].'%')
                    ->orWhere('project_name', $like, '%'.$data['search'].'%')
                    ->orWhere('purpose', $like, '%'.$data['search'].'%');
            });
        }

        return response()->json(['success' => true, 'data' => $query->latest('id')->get()]);
    }

    public function storeWarehouseRequest(Request $request): JsonResponse
    {
        $data = $request->validate([
            'sales_order_id' => 'nullable|integer',
            'order_number' => 'nullable|string|max:80',
            'purpose' => 'required|string|max:500', 'notes' => 'nullable|string|max:5000',
            'items' => 'required|array|min:1|max:200', 'items.*.sku' => 'required|string|max:50|distinct:ignore_case',
            'items.*.qty' => 'required|integer|min:1|max:1000000',
            'items.*.est_price' => 'nullable|numeric|decimal:0,2|min:0|max:1000000000',
            'items.*.est_discount' => 'nullable|numeric|decimal:0,2|min:0|max:1000000000',
            'procurement_draft' => 'sometimes|required|array:transaction_date,supplier_id,payment_method,discount',
            'procurement_draft.transaction_date' => 'required_with:procurement_draft|date_format:Y-m-d',
            'procurement_draft.supplier_id' => 'required_with:procurement_draft|integer',
            'procurement_draft.payment_method' => 'nullable|in:Transfer,VA / QRIS,Virtual Account,QRIS',
            'procurement_draft.discount' => 'nullable|numeric|decimal:0,2|min:0|max:1000000000000',
        ]);
        $record = InventoryTransaction::run(
            fn (): WarehouseRequest => $this->createWarehouseRequestRecord($request, $data)
        );

        return response()->json(['success' => true, 'data' => $record], 201);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function createWarehouseRequestRecord(Request $request, array $data): WarehouseRequest
    {
        $hasOrderRef = ! empty($data['sales_order_id']) || ! empty($data['order_number']);
        $order = null;
        $needs = collect();
        $pending = [];
        $products = collect();

        if ($hasOrderRef) {
            $foundOrder = SalesOrder::query()
                ->when(
                    ! empty($data['sales_order_id']),
                    fn ($q) => $q->whereKey($data['sales_order_id']),
                    fn ($q) => $q->where('order_number', $data['order_number'])
                )
                ->lockForUpdate()
                ->first();
            if (! $foundOrder instanceof SalesOrder || $foundOrder->status !== 'Draft') {
                abort(422, 'Pilih pesanan Draft yang tersimpan di server.');
            }
            $order = $foundOrder;
            abort_if(! empty($data['order_number']) && $order->order_number !== $data['order_number'], 422, 'Referensi pesanan tidak sama.');
            $inventory = app(SalesOrderInventory::class);
            $inventory->allocate($order);
            $needs = collect($inventory->summaries(collect([$order]))[$order->id]['items'])->keyBy('sku');
            $pending = $this->pendingQuantities($order->id);
        } else {
            $skus = collect($data['items'])->pluck('sku')->all();
            $products = Product::whereIn('sku', $skus)->orderBy('id')->lockForUpdate()->get()->keyBy('sku');
        }

        $draft = null;
        if (array_key_exists('procurement_draft', $data)) {
            $supplier = Supplier::whereKey($data['procurement_draft']['supplier_id'])->where('is_active', true)->lockForUpdate()->first();
            if (! $supplier instanceof Supplier) {
                abort(422, 'Pilih supplier aktif yang terdaftar.');
            }
            $draft = [
                'purchase_code' => DocumentNumberGenerator::purchaseCode(),
                'transaction_date' => $data['procurement_draft']['transaction_date'],
                'supplier_id' => $supplier->id, 'default_supplier' => $supplier->name,
                'payment_method' => 'Transfer',
            ];
        }

        $items = [];
        $total = 0;
        foreach ($data['items'] as $line) {
            if ($order instanceof SalesOrder) {
                $need = $needs->get($line['sku']);
                abort_unless(is_array($need) && ! empty($need['catalogFound']), 422, 'SKU harus terdaftar pada pesanan dan katalog.');
                $availableNeed = max(0, $need['shortage'] - ($pending[$line['sku']] ?? 0));
                abort_if((int) $line['qty'] > $availableNeed, 422, 'Jumlah pengadaan melebihi kekurangan yang belum diajukan. Muat ulang pesanan.');
                $itemName = $need['name'];
                $itemUnit = $need['unit'];
            } else {
                $product = $products->get($line['sku']);
                if (! $product instanceof Product) {
                    abort(422, 'SKU harus terdaftar pada katalog barang aktif.');
                }
                $itemName = $product->name;
                $itemUnit = $product->unit;
            }
            $price = (int) round(($line['est_price'] ?? 0) * 100);
            $lineDiscount = (int) round(($line['est_discount'] ?? 0) * 100);
            abort_if($lineDiscount > $price, 422, 'Diskon per satuan tidak boleh melebihi harga barang.');
            $subtotal = (int) $line['qty'] * ($price - $lineDiscount);
            $total += $subtotal;
            abort_if($total > 100_000_000_000_000, 422, 'Estimasi biaya melebihi batas sistem.');
            $items[] = ['sku' => $line['sku'], 'name' => $itemName, 'unit' => $itemUnit, 'qty' => (int) $line['qty'], 'est_price' => $price / 100, 'est_discount' => $lineDiscount / 100, 'subtotal' => $subtotal / 100];
        }

        if ($draft !== null) {
            $transactionDiscount = (int) round(($data['procurement_draft']['discount'] ?? 0) * 100);
            abort_if($transactionDiscount > $total, 422, 'Diskon transaksi tidak boleh melebihi jumlah harga barang.');
            $draft['subtotal'] = $total / 100;
            $draft['discount'] = $transactionDiscount / 100;
            $total -= $transactionDiscount;
            $draft['total_price'] = $total / 100;
        }

        return WarehouseRequest::create([
            'request_code' => DocumentNumberGenerator::materialRequestCode(), 'request_date' => now(config('app.business_timezone'))->toDateString(),
            'sales_order_id' => $order?->id, 'order_items_hash' => $order instanceof SalesOrder ? WarehouseRequest::itemsHash($order->items) : null,
            'requested_by_id' => $request->user()->id, 'requested_by' => $request->user()->name,
            'project_id' => $order instanceof SalesOrder ? ($order->details['projectId'] ?? null) : null,
            'project_name' => $order instanceof SalesOrder ? ($order->details['projectName'] ?? null) : null,
            'purpose' => $data['purpose'], 'status' => 'MENUNGGU_FINANCE', 'total_est_cost' => $total / 100,
            'items' => $items, 'notes' => $data['notes'] ?? null,
            'procurement_draft' => $draft,
            'purchase_code' => null,
        ])->load('order');
    }

    public function cancelWarehouseRequest(string $code): JsonResponse
    {
        $record = InventoryTransaction::run(function () use ($code): WarehouseRequest {
            $record = WarehouseRequest::where('request_code', $code)->lockForUpdate()->firstOrFail();
            if (! $record instanceof WarehouseRequest) {
                abort(404, 'Pengajuan Gudang tidak ditemukan.');
            }
            abort_if(
                $record->purchase_code || PurchaseTransaction::where('warehouse_request_id', $record->id)
                    ->whereNotIn('status', ['DIBATALKAN', 'CANCELLED'])->exists(),
                409,
                'Pengajuan sudah memiliki PO aktif dan tidak dapat dibatalkan.'
            );
            abort_if($record->status === 'DIBATALKAN', 409, 'Pengajuan sudah dibatalkan.');
            $record->update(['status' => 'DIBATALKAN']);

            return $record->load('order');
        });

        return response()->json(['success' => true, 'data' => $record]);
    }

    public function cancelPurchase(Request $request, string $code): JsonResponse
    {
        $data = $request->validate([
            'reason' => ['nullable', 'string', 'max:2000'],
        ]);
        $reason = trim((string) ($data['reason'] ?? '')) ?: 'PO dibatalkan oleh Finance untuk pengalihan pengadaan.';

        $purchase = InventoryTransaction::run(function () use ($request, $code, $reason): PurchaseTransaction {
            $purchase = PurchaseTransaction::where('purchase_code', $code)->lockForUpdate()->firstOrFail();
            abort_if(in_array($purchase->status, ['DIBATALKAN', 'CANCELLED'], true), 409, 'PO ini sudah dibatalkan.');
            abort_if($purchase->status === 'DITERIMA_GUDANG', 409, 'PO yang sudah diterima Gudang tidak dapat dibatalkan.');
            abort_if($purchase->isPaid(), 409, 'PO yang sudah lunas dibayar tidak dapat dibatalkan.');
            abort_if(collect($purchase->receiptSummary())->sum('accepted_qty') > 0, 409, 'PO dengan penerimaan barang sebagian tidak dapat dibatalkan.');

            $current = $purchase->supplier_progress ?? ['supplier_status' => 'Menunggu Konfirmasi'];
            $supplierStatus = (string) ($current['supplier_status'] ?? 'Menunggu Konfirmasi');
            abort_if(
                in_array($supplierStatus, ['Dikirim ke Gudang CV', 'Barang Pengganti Dikirim'], true),
                409,
                'PO yang sedang dalam pengiriman fisik oleh Supplier tidak dapat dibatalkan.'
            );

            $nextProgress = [
                ...$current,
                'supplier_status' => 'PO Dibatalkan (Dialihkan Finance)',
                'cancellation_reason' => $reason,
                'warehouse_arrived' => false,
            ];
            $purchase->status = 'DIBATALKAN';
            $purchase->pending_followup = false;
            $purchase->supplier_progress = $nextProgress;
            $purchase->progress_version++;
            $purchase->progress_history = [...($purchase->progress_history ?? []), [
                'action' => 'cancel',
                'version' => $purchase->progress_version,
                'user_id' => $request->user()->id,
                'user' => $request->user()->name,
                'role' => strtoupper((string) $request->user()->role),
                'timestamp' => now()->toIso8601String(),
                'before' => $current,
                'after' => $nextProgress,
            ]];
            $purchase->save();

            PurchasePayment::where('purchase_transaction_id', $purchase->id)
                ->where('status', 'pending')
                ->update(['status' => 'cancelled']);

            if ($purchase->warehouse_request_id) {
                $mr = WarehouseRequest::whereKey($purchase->warehouse_request_id)->lockForUpdate()->first();
                if ($mr && ! in_array($mr->status, ['SELESAI', 'DIBATALKAN'], true)) {
                    $draft = is_array($mr->procurement_draft) ? $mr->procurement_draft : null;
                    if ($draft !== null) {
                        $draft['purchase_code'] = DocumentNumberGenerator::purchaseCode();
                    }
                    $mr->update([
                        'status' => 'MENUNGGU_FINANCE',
                        'purchase_code' => null,
                        'procurement_draft' => $draft,
                    ]);
                }
            }

            return $purchase->load('receipts.lines');
        });

        return response()->json([
            'success' => true,
            'message' => 'PO berhasil dibatalkan dan pengajuan Gudang dibuka kembali.',
            'data' => $purchase,
        ]);
    }

    private function pendingQuantities(int $orderId): array
    {
        return app(OrderProcurement::class)->summaries([$orderId])[$orderId]['pending'];
    }

    public function getPurchases(Request $request): JsonResponse
    {
        $data = $request->validate(['search' => 'nullable|string|max:255']);
        $query = PurchaseTransaction::with('receipts.lines')
            ->addSelect([
                'proof_status' => PurchasePaymentProof::select('purchase_payment_proofs.status')
                    ->join('purchase_payments', 'purchase_payments.id', '=', 'purchase_payment_proofs.purchase_payment_id')
                    ->whereColumn('purchase_payments.purchase_transaction_id', 'purchase_transactions.id')
                    ->orderByDesc('purchase_payment_proofs.id')
                    ->limit(1),
            ]);
        if (strtoupper((string) $request->user()->role) === 'SUPPLIER') {
            $supplier = Supplier::resolveForUser($request->user());
            $supplier ? $query->where(fn ($q) => $q->where('supplier_id', $supplier->id)->orWhere(fn ($legacy) => $legacy->whereNull('supplier_id')->where('default_supplier', $supplier->name))) : $query->whereRaw('1 = 0');
        }
        if (! empty($data['search'])) {
            $like = DB::connection()->getDriverName() === 'pgsql' ? 'ilike' : 'like';
            $matchingRequestIds = WarehouseRequest::where('purpose', $like, '%'.$data['search'].'%')->pluck('id');
            $query->where(function ($q) use ($data, $matchingRequestIds, $like) {
                foreach (['purchase_code', 'invoice_number', 'project_name', 'default_supplier', 'notes'] as $field) {
                    $q->orWhere($field, $like, '%'.$data['search'].'%');
                }
                if ($matchingRequestIds->isNotEmpty()) {
                    $q->orWhereIn('warehouse_request_id', $matchingRequestIds);
                }
            });
        }
        $purchases = $query->latest('id')->get();
        $orders = WarehouseRequest::with('order')->whereIn('id', $purchases->pluck('warehouse_request_id'))->get()->keyBy('id');
        foreach ($purchases as $purchase) {
            if (! $purchase instanceof PurchaseTransaction) {
                continue;
            }
            $req = $orders->get($purchase->warehouse_request_id);
            $req = $req instanceof WarehouseRequest ? $req : null;
            $purchase->setAttribute('order_number', $req?->order?->order_number);
            $purchase->setAttribute('request_purpose', $req?->purpose);
        }

        return response()->json(['success' => true, 'data' => $purchases]);
    }

    public function storePurchase(Request $request): JsonResponse
    {
        $data = $request->validate([
            'purchase_code' => 'nullable|string|max:80|regex:/^[A-Za-z][A-Za-z0-9-]{0,79}$/|unique:purchase_transactions,purchase_code', 'transaction_date' => 'required|date',
            'invoice_number' => 'nullable|string|max:100', 'supplier_id' => 'nullable|integer', 'default_supplier' => 'nullable|string|max:255',
            'warehouse_request_id' => 'required_without:warehouse_request_code|nullable|integer', 'warehouse_request_code' => 'required_without:warehouse_request_id|nullable|string|max:100',
            'discount' => 'nullable|numeric|decimal:0,2|min:0|max:1000000000000', 'payment_method' => 'nullable|string|max:50', 'notes' => 'nullable|string|max:5000',
            'items' => 'required|array|min:1|max:200', 'items.*.sku' => 'required|string|max:50|distinct:ignore_case',
            'items.*.barang' => 'nullable|string|max:300', 'items.*.unit' => 'nullable|string|max:50', 'items.*.supplier' => 'nullable|string|max:255',
            'items.*.qty' => 'required|integer|min:1|max:1000000', 'items.*.harga_beli' => 'required|numeric|decimal:0,2|min:0|max:1000000000',
            'items.*.diskon_percent' => 'nullable|numeric|min:0|max:100', 'items.*.diskon_nominal' => 'nullable|numeric|decimal:0,2|min:0|max:1000000000',
        ]);
        $purchase = InventoryTransaction::run(
            fn (): PurchaseTransaction => $this->createPurchaseRecord($request, $data)
        );

        return response()->json(['success' => true, 'data' => $purchase], 201);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function createPurchaseRecord(Request $request, array $data): PurchaseTransaction
    {
        abort_if(! empty($data['purchase_code']) && PurchaseTransaction::where('purchase_code', $data['purchase_code'])->exists(), 409, 'Kode PO sudah digunakan. Muat ulang sebelum menerbitkan PO.');
        $mr = WarehouseRequest::query()
            ->when(
                ! empty($data['warehouse_request_id']),
                fn ($q) => $q->whereKey($data['warehouse_request_id']),
                fn ($q) => $q->where('request_code', $data['warehouse_request_code'])
            )
            ->lockForUpdate()
            ->first();
        if (! $mr instanceof WarehouseRequest) {
            abort(422, 'Pengajuan Gudang tidak ditemukan.');
        }
        abort_if(
            $mr->purchase_code || PurchaseTransaction::where('warehouse_request_id', $mr->id)
                ->whereNotIn('status', ['DIBATALKAN', 'CANCELLED'])->exists(),
            409,
            'Pengajuan Gudang sudah diterbitkan PO.'
        );
        abort_if(! empty($data['warehouse_request_code']) && $data['warehouse_request_code'] !== $mr->request_code, 422, 'Referensi pengajuan tidak sama.');
        abort_unless($mr->status === 'MENUNGGU_FINANCE', 422, 'Pengajuan Gudang tidak lagi menunggu proses Finance.');

        $order = null;
        if ($mr->sales_order_id !== null) {
            $foundOrder = SalesOrder::whereKey($mr->sales_order_id)->lockForUpdate()->first();
            if (! $foundOrder instanceof SalesOrder || $foundOrder->status !== 'Draft' || $mr->order_items_hash !== WarehouseRequest::itemsHash($foundOrder->items)) {
                abort(422, 'Kebutuhan pesanan berubah atau pengajuan lama belum terhubung. Batalkan lalu ajukan kembali dari pesanan.');
            }
            $order = $foundOrder;
        }

        $supplierQuery = Supplier::where('is_active', true);
        ! empty($data['supplier_id']) ? $supplierQuery->whereKey($data['supplier_id']) : $supplierQuery->where('name', $data['default_supplier'] ?? '');
        $suppliers = $supplierQuery->lockForUpdate()->get();
        abort_unless($suppliers->count() === 1, 422, 'Pilih satu Supplier aktif yang terdaftar.');
        $supplier = $suppliers->first();
        if (! $supplier instanceof Supplier) {
            abort(422, 'Pilih satu Supplier aktif yang terdaftar.');
        }
        abort_if(! empty($data['default_supplier']) && $data['default_supplier'] !== $supplier->name, 422, 'Supplier tidak sama dengan pilihan master.');

        $expected = collect($mr->items)->keyBy('sku');
        if ($order instanceof SalesOrder) {
            app(SalesOrderInventory::class)->allocate($order);
            $shortages = collect(app(SalesOrderInventory::class)->summaries(collect([$order]))[$order->id]['items'])->keyBy('sku');
            foreach ($expected as $line) {
                abort_if((int) $line['qty'] > ($shortages->get($line['sku'])['shortage'] ?? 0), 422, 'Kekurangan stok sudah berubah. Warehouse perlu membatalkan dan menyesuaikan pengajuan.');
            }
        }
        abort_unless(count($data['items']) === $expected->count(), 422, 'PO harus memuat seluruh barang dari pengajuan Gudang.');

        $items = [];
        $subtotal = 0;
        foreach ($data['items'] as $line) {
            $required = $expected->get($line['sku']);
            abort_unless(is_array($required) && (int) $required['qty'] === (int) $line['qty'], 422, 'SKU dan jumlah PO harus sama dengan pengajuan Gudang.');
            abort_if(isset($line['unit']) && $line['unit'] !== $required['unit'], 422, 'Satuan PO tidak sama dengan pengajuan.');
            abort_if(! empty($line['supplier']) && $line['supplier'] !== $supplier->name, 422, 'Satu PO hanya untuk Supplier yang dipilih.');
            $product = Product::where('sku', $line['sku'])->lockForUpdate()->first();
            if (! $product instanceof Product) {
                abort(422, 'Barang pengajuan tidak tersedia pada katalog aktif.');
            }
            $price = (int) round($line['harga_beli'] * 100);
            $discount = isset($line['diskon_nominal']) ? (int) round($line['diskon_nominal'] * 100) : (int) round($price * ($line['diskon_percent'] ?? 0) / 100);
            abort_if($discount > $price, 422, 'Diskon per unit tidak boleh melebihi harga beli.');
            $value = (int) $line['qty'] * ($price - $discount);
            $subtotal += $value;
            abort_if($subtotal > 100_000_000_000_000, 422, 'Nilai pembelian melebihi batas sistem.');
            $items[] = ['sku' => $product->sku, 'barang' => $required['name'], 'unit' => $required['unit'], 'supplier' => $supplier->name,
                'qty' => (int) $line['qty'], 'harga_beli' => $price / 100, 'diskon_nominal' => $discount / 100,
                'diskon_percent' => $price ? $discount * 100 / $price : 0, 'subtotal' => $value / 100];
            $product->update(['last_buy_price' => $price / 100, 'hpp' => $product->hpp > 0 ? $product->hpp : $price / 100]);
        }

        $discount = (int) round(($data['discount'] ?? 0) * 100);
        abort_if($discount > $subtotal, 422, 'Diskon transaksi melebihi subtotal.');
        $purchase = PurchaseTransaction::create([
            'purchase_code' => $data['purchase_code'] ?? DocumentNumberGenerator::purchaseCode(), 'transaction_date' => $data['transaction_date'],
            'invoice_number' => $data['invoice_number'] ?? null, 'project_id' => $mr->project_id, 'project_name' => $mr->project_name,
            'supplier_id' => $supplier->id, 'default_supplier' => $supplier->name, 'warehouse_request_id' => $mr->id, 'warehouse_request_code' => $mr->request_code,
            'subtotal' => $subtotal / 100, 'discount' => $discount / 100, 'total_price' => ($subtotal - $discount) / 100,
            'payment_method' => 'Transfer', 'status' => 'DIPESAN', 'supplier_progress' => ['supplier_status' => 'Menunggu Konfirmasi'],
            'progress_version' => 1, 'items' => $items, 'created_by' => $request->user()->name, 'notes' => $data['notes'] ?? null,
        ]);
        $mr->update(['status' => 'DIPROSES_PEMBELIAN', 'purchase_code' => $purchase->purchase_code]);
        $purchase->load('receipts.lines');
        $purchase->setAttribute('order_number', $order?->order_number);
        $purchase->setAttribute('request_purpose', $mr->purpose);

        return $purchase;
    }

    public function receivePurchaseShipment(Request $request, string $id): JsonResponse
    {
        return app(PurchaseReceiving::class)->receive($request, $id);
    }

    public function receiptPhoto(Request $request, string $id, PurchaseReceipt $receipt): StreamedResponse
    {
        $purchase = PurchaseTransaction::where('purchase_code', $id)
            ->orWhere(fn ($q) => ctype_digit($id) ? $q->whereKey((int) $id) : $q->whereRaw('1 = 0'))
            ->firstOrFail();
        if (! $purchase instanceof PurchaseTransaction) {
            abort(404, 'PO tidak ditemukan.');
        }
        abort_unless((int) $receipt->purchase_transaction_id === (int) $purchase->id, 404, 'Bukti foto penerimaan tidak ditemukan pada PO ini.');

        if (strtoupper((string) $request->user()?->role) === 'SUPPLIER') {
            $supplier = Supplier::resolveForUser($request->user());
            abort_unless($supplier && $supplier->ownsPurchase($purchase), 403, 'PO ini bukan milik Supplier Anda.');
        }

        $photos = $receipt->storedProofPhotos();
        $index = max(0, (int) $request->query('index', 0));
        $photo = $photos[$index] ?? null;

        $disk = OperationalStorage::privateDisk();
        if (! $disk instanceof FilesystemAdapter) {
            abort(500, 'Penyimpanan bukti foto tidak tersedia.');
        }

        abort_unless(
            $photo !== null && $disk->exists($photo['path']),
            404,
            'File bukti foto tidak ditemukan.'
        );

        return $disk->response(
            $photo['path'],
            $photo['name'] ?: basename($photo['path']),
            [
                'Content-Type' => $photo['mime'] ?: 'application/octet-stream',
                'Cache-Control' => 'private, no-store',
                'X-Content-Type-Options' => 'nosniff',
            ]
        );
    }
}
