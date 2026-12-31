<?php

namespace App\Services;

use App\Models\Product;
use App\Models\PurchaseTransaction;
use App\Models\WarehouseRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class PurchaseReceiving
{
    public const OUT_FOR_DELIVERY_STATUS = 'Menuju Alamat Gudang CV Alpharo (Out for Delivery)';

    public const ACTIVE_SHIPPING_STATUSES = [
        'Dikirim ke Gudang CV',
        'Barang Pengganti Dikirim',
        'Diterima Sebagian',
    ];

    public static function isReadyForReceiving(?array $supplierProgress): bool
    {
        $supplierStatus = (string) ($supplierProgress['supplier_status'] ?? '');
        if (! in_array($supplierStatus, self::ACTIVE_SHIPPING_STATUSES, true)) {
            return false;
        }

        if (! empty($supplierProgress['warehouse_arrived'])) {
            return true;
        }

        $shippingStatus = strtolower(trim((string) data_get($supplierProgress, 'delivery_info.shipping_status', '')));
        if ($shippingStatus === '') {
            return false;
        }

        return str_contains($shippingStatus, 'menuju alamat gudang')
            || str_contains($shippingStatus, 'out for delivery')
            || str_contains($shippingStatus, 'tiba di gudang')
            || str_contains($shippingStatus, 'tiba di area bongkar muat');
    }

    public function receive(Request $request, string $identifier): JsonResponse
    {
        if (is_string($request->input('items'))) {
            $decoded = json_decode($request->input('items'), true);
            if (is_array($decoded)) {
                $request->merge(['items' => $decoded]);
            }
        }
        $data = $request->validate([
            'version' => 'required|integer|min:0', 'idempotency_key' => 'required|uuid',
            'received_date' => 'nullable|date|before_or_equal:'.now(config('app.business_timezone'))->toDateString(), 'notes' => 'nullable|string|max:5000',
            'items' => 'required|array|min:1|max:200', 'items.*.line_index' => 'required|integer|min:0|max:199|distinct',
            'items.*.accepted_qty' => 'required|integer|min:0|max:1000000', 'items.*.rejected_qty' => 'required|integer|min:0|max:1000000',
            'items.*.reason' => 'nullable|string|max:2000',
            'proof_photo' => 'nullable|file|mimes:jpg,jpeg,png,webp|max:5120',
            'proof_photos' => 'nullable|array|max:3',
            'proof_photos.*' => 'file|mimes:jpg,jpeg,png,webp|max:5120',
        ]);
        $proofFiles = [];
        $uploadedMany = $request->file('proof_photos');
        if (is_array($uploadedMany)) {
            foreach ($uploadedMany as $file) {
                if ($file) {
                    $proofFiles[] = $file;
                }
            }
        }
        $singleProof = $request->file('proof_photo');
        if ($singleProof && count($proofFiles) < 3) {
            $proofFiles[] = $singleProof;
        }
        $proofFiles = array_slice($proofFiles, 0, 3);
        // Normalize only business values. The same payload may be retried with its original stale version.
        $lines = collect($data['items'])->sortBy('line_index')->map(fn ($line) => ['line_index' => (int) $line['line_index'],
            'accepted_qty' => (int) $line['accepted_qty'], 'rejected_qty' => (int) $line['rejected_qty'], 'reason' => trim($line['reason'] ?? '')])->values()->all();
        $hash = hash('sha256', json_encode(['items' => $lines, 'received_date' => $data['received_date'] ?? null, 'notes' => trim($data['notes'] ?? '')]));

        return InventoryTransaction::run(function () use ($request, $identifier, $data, $lines, $hash, $proofFiles) {
            $byCode = PurchaseTransaction::where('purchase_code', $identifier)->lockForUpdate()->first();
            $byId = ctype_digit($identifier) ? PurchaseTransaction::whereKey($identifier)->lockForUpdate()->first() : null;
            abort_if($byCode && $byId && $byCode->id !== $byId->id, 409, 'Referensi PO ambigu. Gunakan kode PO yang tidak bertabrakan dengan ID.');
            $purchase = $byCode ?? $byId;
            abort_unless($purchase, 404, 'PO tidak ditemukan.');
            $purchase->load('receipts.lines');
            $existing = $purchase->receipts->firstWhere('idempotency_key', $data['idempotency_key']);
            if ($existing) {
                abort_unless(hash_equals($existing->payload_hash, $hash), 409, 'Kunci penerimaan sudah digunakan untuk data berbeda.');

                return response()->json(['success' => true, 'data' => ['purchase' => $purchase, 'receipt' => $existing, 'items_received' => [], 'replayed' => true]]);
            }
            abort_unless((int) $purchase->progress_version === (int) $data['version'], 409, 'PO berubah. Muat ulang sebelum mencatat penerimaan.');
            abort_if($purchase->status === 'DITERIMA_GUDANG', 409, 'PO sudah diterima seluruhnya.');
            abort_if(in_array($purchase->status, ['DIBATALKAN', 'DITOLAK', 'CANCELLED'], true), 409, 'PO dibatalkan atau ditolak dan tidak dapat diterima.');
            $currentSupplierStatus = (string) ($purchase->supplier_progress['supplier_status'] ?? 'Menunggu Konfirmasi');
            abort_if(
                $purchase->pending_followup || in_array($currentSupplierStatus, ['Ketidaksesuaian Fisik (Menunggu Retur)', 'Ketidaksesuaian', 'Ditolak Supplier', 'Barang Pengganti Dipesan'], true),
                409,
                'Barang yang ditolak sedang menunggu pengiriman ulang dari Supplier sebelum dapat diterima kembali.'
            );
            abort_unless(
                self::isReadyForReceiving($purchase->supplier_progress),
                409,
                'Penerimaan atau penolakan barang hanya dapat dilakukan saat status pengiriman sudah Menuju Alamat Gudang.'
            );
            $summary = collect($purchase->receiptSummary())->keyBy('line_index');
            $positive = 0;
            $rejected = 0;
            $products = [];
            foreach ($lines as $line) {
                $expected = $summary->get($line['line_index']);
                abort_unless($expected, 422, 'Baris penerimaan tidak ada pada PO.');
                abort_if($expected['remaining_qty'] < $line['accepted_qty'] + $line['rejected_qty'], 422, 'Jumlah diperiksa melebihi sisa barang pada PO.');
                abort_if($line['rejected_qty'] > 0 && $line['reason'] === '', 422, 'Alasan wajib untuk barang yang ditolak.');
                $product = Product::where('sku', $expected['sku'])->lockForUpdate()->first();
                abort_unless($product, 422, 'SKU PO belum terhubung ke katalog aktif. Perbaiki master barang terlebih dahulu.');
                $products[$line['line_index']] = $product;
                $positive += $line['accepted_qty'] + $line['rejected_qty'];
                $rejected += $line['rejected_qty'];
            }
            abort_if($positive === 0, 422, 'Isi setidaknya satu barang yang diterima atau ditolak.');
            $storedPhotos = [];
            $safeCode = preg_replace('/[^A-Za-z0-9_-]/', '_', $purchase->purchase_code) ?: 'PO';
            foreach ($proofFiles as $proofFile) {
                $extension = strtolower($proofFile->getClientOriginalExtension() ?: $proofFile->extension() ?: 'jpg');
                $storedPhotos[] = [
                    'path' => $proofFile->storeAs('purchase-receipt-photos', $safeCode.'_'.Str::uuid().'.'.$extension, OperationalStorage::privateDiskName()),
                    'name' => $proofFile->getClientOriginalName(),
                    'mime' => $proofFile->getMimeType() ?: 'image/jpeg',
                ];
            }
            $firstPhoto = $storedPhotos[0] ?? null;
            $receipt = $purchase->receipts()->create([
                'idempotency_key' => $data['idempotency_key'], 'payload_hash' => $hash, 'received_date' => $data['received_date'] ?? now(config('app.business_timezone'))->toDateString(),
                'received_by_id' => $request->user()->id, 'notes' => trim($data['notes'] ?? ''),
                'proof_photo_path' => $firstPhoto['path'] ?? null,
                'proof_photo_name' => $firstPhoto['name'] ?? null,
                'proof_photo_mime' => $firstPhoto['mime'] ?? null,
                'proof_photos' => $storedPhotos !== [] ? $storedPhotos : null,
            ]);
            $received = [];
            foreach ($lines as $line) {
                if ($line['accepted_qty'] + $line['rejected_qty'] === 0) {
                    continue;
                }
                $expected = $summary[$line['line_index']];
                $product = $products[$line['line_index']];
                $receipt->lines()->create([...$line, 'product_id' => $product->id, 'sku' => $product->sku, 'name' => $expected['name'], 'unit' => $expected['unit']]);
                if ($line['accepted_qty'] > 0) {
                    // Refresh also protects legacy duplicate SKU lines in the same PO.
                    $product->refresh();
                    $before = (int) $product->stock;
                    $after = $before + $line['accepted_qty'];
                    abort_if($after > 1_000_000_000, 422, 'Stok fisik melebihi batas sistem.');
                    $product->update(['stock' => $after, 'status' => Product::stockStatus($after, (int) $product->min_stock)]);
                    StockLedger::record($product, $before, $after, $request->user(), 'RECEIPT', 'purchase_receipt', (string) $receipt->id, 'Penerimaan '.$purchase->purchase_code);
                    $received[] = ['sku' => $product->sku, 'name' => $product->name, 'qty_received' => $line['accepted_qty'], 'current_stock' => $after];
                }
            }
            $purchase->unsetRelation('receipts')->load('receipts.lines');
            $remaining = collect($purchase->receiptSummary())->sum('remaining_qty');
            $beforeProgress = $purchase->supplier_progress ?? [];
            $purchase->pending_followup = $rejected > 0;
            $purchase->status = $rejected > 0 ? 'PERLU_TINDAK_LANJUT' : ($remaining === 0 ? 'DITERIMA_GUDANG' : 'DITERIMA_SEBAGIAN');
            $nextProgress = [
                ...$beforeProgress,
                'supplier_status' => $rejected > 0
                    ? 'Ketidaksesuaian Fisik (Menunggu Retur)'
                    : ($remaining === 0 ? 'Diterima Gudang (Lengkap & Sesuai)' : 'Diterima Sebagian'),
                'warehouse_arrived' => $rejected === 0,
                'received_at' => $rejected === 0 && $remaining === 0 ? $receipt->received_date : ($beforeProgress['received_at'] ?? null),
            ];
            if ($rejected > 0) {
                $discrepancyItems = collect($lines)
                    ->filter(fn ($line) => $line['rejected_qty'] > 0)
                    ->map(function ($line) use ($summary) {
                        $expected = $summary[$line['line_index']];

                        return [
                            'sku' => $expected['sku'] ?? null,
                            'barang' => $expected['name'] ?? '',
                            'unit' => $expected['unit'] ?? 'UNIT',
                            'damaged_qty' => $line['rejected_qty'],
                            'total_qty' => $expected['expected_qty'] ?? $line['rejected_qty'],
                            'notes' => $line['reason'],
                        ];
                    })
                    ->values()
                    ->all();
                $discrepancyReason = collect($discrepancyItems)
                    ->map(fn ($item) => $item['barang'].' ('.$item['damaged_qty'].' '.$item['unit'].'): '.$item['notes'])
                    ->implode('; ');
                $deliveryInfo = is_array($beforeProgress['delivery_info'] ?? null) ? $beforeProgress['delivery_info'] : [];
                $deliveryInfo['shipping_status'] = 'Ketidaksesuaian Fisik (Menunggu Retur)';
                $deliveryInfo['notes'] = $discrepancyReason;
                $milestones = is_array($deliveryInfo['milestones'] ?? null) ? $deliveryInfo['milestones'] : [];
                array_unshift($milestones, [
                    'timestamp' => now(config('app.business_timezone'))->format('d M Y H:i').' WIB',
                    'status' => 'Barang Ditolak Gudang (Menunggu Pengiriman Ulang)',
                    'location' => 'Gudang CV Alpharo Artha Jaya',
                    'notes' => $discrepancyReason,
                    'updated_by' => $request->user()->name,
                ]);
                $deliveryInfo['milestones'] = $milestones;
                $nextProgress['delivery_info'] = $deliveryInfo;
                $nextProgress['discrepancy_reason'] = $discrepancyReason;
                $nextProgress['discrepancy_reported_at'] = $receipt->received_date;
                $nextProgress['discrepancy_items'] = $discrepancyItems;
            }
            $purchase->supplier_progress = $nextProgress;
            $purchase->progress_version++;
            $purchase->progress_history = [...($purchase->progress_history ?? []), [
                'action' => 'receipt', 'receipt_id' => $receipt->id, 'version' => $purchase->progress_version,
                'user_id' => $request->user()->id, 'user' => $request->user()->name, 'role' => 'WAREHOUSE', 'timestamp' => now()->toIso8601String(),
                'before' => $beforeProgress, 'after' => $purchase->supplier_progress,
            ]];
            $purchase->save();
            $mr = WarehouseRequest::whereKey($purchase->warehouse_request_id)->first();
            if ($mr) {
                $mr->update(['status' => $purchase->pending_followup ? 'PERLU_TINDAK_LANJUT' : ($remaining === 0 ? 'SELESAI' : 'DITERIMA_SEBAGIAN')]);
            }
            app(SalesOrderInventory::class)->reallocateDrafts($mr?->sales_order_id);

            return response()->json(['success' => true, 'data' => ['purchase' => $purchase, 'receipt' => $receipt->load('lines'), 'items_received' => $received]]);
        });
    }
}
