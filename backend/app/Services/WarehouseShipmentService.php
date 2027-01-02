<?php

namespace App\Services;

use App\Models\Driver;
use App\Models\Product;
use App\Models\SalesOrder;
use App\Models\SalesOrderShipment;
use App\Models\SpjProject;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class WarehouseShipmentService
{
    public const DEFAULT_COURIER = 'Armada Internal CV Alpharo';

    public function __construct(
        private SpjReadiness $readiness,
        private SalesOrderInventory $inventory,
        private SpjService $spjService,
    ) {}

    /**
     * Summarize ordered, shipped, received, and remaining quantities across all shipment batches of an order.
     *
     * @param  Collection<int, SalesOrderShipment>  $orderShipments
     * @return array<string, mixed>
     */
    public function summarizeOrderShipments(SalesOrder $order, Collection $orderShipments): array
    {
        $normalizedOrderItems = $this->normalizeOrderItems($order->items ?? []);
        $orderedBySku = [];
        $metaBySku = [];
        foreach ($normalizedOrderItems as $line) {
            $sku = $line['sku'];
            $orderedBySku[$sku] = ($orderedBySku[$sku] ?? 0) + (int) $line['qty'];
            $metaBySku[$sku] ??= $line;
        }

        $shippedBySku = [];
        $receivedBySku = [];
        foreach ($orderShipments as $batch) {
            $isReceived = $batch->status === 'Diterima' && $batch->received_at !== null;
            foreach (is_array($batch->items_snapshot) ? $batch->items_snapshot : [] as $snap) {
                $sku = (string) ($snap['sku'] ?? $snap['code'] ?? '');
                $qty = max(0, (int) ($snap['qty'] ?? $snap['quantity'] ?? 0));
                if ($sku === '' || $qty <= 0) {
                    continue;
                }
                $shippedBySku[$sku] = ($shippedBySku[$sku] ?? 0) + $qty;
                if ($isReceived) {
                    $receivedBySku[$sku] = ($receivedBySku[$sku] ?? 0) + $qty;
                }
            }
        }

        $remainingBySku = [];
        foreach ($orderedBySku as $sku => $orderedQty) {
            $remainingBySku[$sku] = max(0, $orderedQty - ($shippedBySku[$sku] ?? 0));
        }

        $orderedTotal = array_sum($orderedBySku);
        $shippedTotal = min($orderedTotal, array_sum($shippedBySku));
        $receivedTotal = min($orderedTotal, array_sum($receivedBySku));
        $remainingTotal = array_sum($remainingBySku);
        $maxBatch = (int) ($orderShipments->max(fn (SalesOrderShipment $s) => (int) ($s->batch_number ?: 1)) ?? 0);
        $totalBatches = $orderShipments->count();
        $receivedBatches = $orderShipments->filter(fn (SalesOrderShipment $s) => $s->status === 'Diterima' && $s->received_at !== null)->count();

        return [
            'meta_by_sku' => $metaBySku,
            'ordered_by_sku' => $orderedBySku,
            'shipped_by_sku' => $shippedBySku,
            'received_by_sku' => $receivedBySku,
            'remaining_by_sku' => $remainingBySku,
            'ordered_total_qty' => $orderedTotal,
            'shipped_total_qty' => $shippedTotal,
            'received_total_qty' => $receivedTotal,
            'remaining_total_qty' => $remainingTotal,
            'total_batches' => $totalBatches,
            'received_batches' => $receivedBatches,
            'next_batch_number' => max($maxBatch + 1, $totalBatches + 1),
            'all_shipped' => $orderedTotal > 0 && $remainingTotal === 0,
            'all_delivered_and_received' => $orderedTotal > 0
                && $remainingTotal === 0
                && $totalBatches > 0
                && $receivedBatches === $totalBatches,
        ];
    }

    public function list(): array
    {
        $paidOrders = SpjReadiness::paidOrders()
            ->with('customer:id,code,name,address,phone')
            ->orderByDesc('id')
            ->get();

        $shipments = SalesOrderShipment::with([
            'salesOrder.customer:id,code,name,address,phone',
            'dispatcher:id,name',
        ])
            ->orderByDesc('dispatched_at')
            ->orderByDesc('id')
            ->get();

        $shipmentsByOrderId = $shipments->groupBy('sales_order_id');
        $summariesByOrderId = [];
        $queueOrders = $paidOrders->filter(function (SalesOrder $order) use ($shipmentsByOrderId, &$summariesByOrderId) {
            $orderShipments = $shipmentsByOrderId->get($order->id, collect());
            $summary = $this->summarizeOrderShipments($order, $orderShipments);
            $summariesByOrderId[$order->id] = $summary;

            return $summary['remaining_total_qty'] > 0;
        })->values();

        $queueOrderNumbers = $queueOrders->pluck('order_number')->filter()->unique()->values();
        $shippedOrderNumbers = $shipments->toBase()
            ->map(fn (SalesOrderShipment $s) => $s->salesOrder?->order_number)
            ->filter()
            ->diff($queueOrderNumbers)
            ->unique()
            ->values();

        $projectsByOrder = collect();
        if ($queueOrderNumbers->isNotEmpty()) {
            $projectsByOrder = $projectsByOrder->merge(
                SpjProject::with('documents')
                    ->whereIn('metadata->source_order_number', $queueOrderNumbers)
                    ->get()
                    ->toBase()
                    ->keyBy(fn (SpjProject $p) => (string) ($p->metadata['source_order_number'] ?? ''))
            );
        }
        if ($shippedOrderNumbers->isNotEmpty()) {
            $projectsByOrder = $projectsByOrder->merge(
                SpjProject::with(['documents' => fn ($q) => $q->where('doc_key', 'surat_jalan')])
                    ->whereIn('metadata->source_order_number', $shippedOrderNumbers)
                    ->get()
                    ->toBase()
                    ->keyBy(fn (SpjProject $p) => (string) ($p->metadata['source_order_number'] ?? ''))
            );
        }

        $stockSummaries = $queueOrders->isNotEmpty()
            ? $this->inventory->summaries($queueOrders)
            : [];

        $queueSkus = $queueOrders->flatMap(fn (SalesOrder $o) => array_keys($summariesByOrderId[$o->id]['remaining_by_sku'] ?? []))->unique()->values();
        $productsBySku = $queueSkus->isNotEmpty()
            ? Product::whereIn('sku', $queueSkus)->get()->keyBy('sku')
            : collect();
        $allActiveAllocations = $productsBySku->isNotEmpty()
            ? DB::table('sales_order_allocations')
                ->join('sales_orders', 'sales_orders.id', '=', 'sales_order_allocations.sales_order_id')
                ->whereIn('sales_order_allocations.product_id', $productsBySku->pluck('id'))
                ->whereNotIn('sales_orders.status', ['Draft', 'Ditolak'])
                ->select('sales_order_allocations.sales_order_id', 'sales_order_allocations.product_id', 'sales_order_allocations.qty')
                ->get()
            : collect();

        $totalAllocatedByProduct = $allActiveAllocations->groupBy('product_id')->map(fn ($rows) => (int) $rows->sum('qty'));
        $ownAllocationLookup = [];
        foreach ($allActiveAllocations as $allocRow) {
            $ownAllocationLookup[$allocRow->sales_order_id][$allocRow->product_id] = (int) $allocRow->qty;
        }

        $queue = $queueOrders->map(function (SalesOrder $order) use (
            $projectsByOrder,
            $stockSummaries,
            $summariesByOrderId,
            $productsBySku,
            $totalAllocatedByProduct,
            $ownAllocationLookup
        ) {
            /** @var SpjProject|null $project */
            $project = $projectsByOrder->get($order->order_number);
            $inspection = $project
                ? $this->readiness->inspectForOrder($project, $order, $project->documents)
                : ['ready' => false, 'eligible' => false, 'missing' => ['Proyek SPJ belum tersedia untuk pesanan ini.'], 'version' => null];

            $spjReady = (bool) ($inspection['ready'] || $inspection['eligible']);
            $stockSummary = $stockSummaries[$order->id] ?? ['status' => 'Menunggu Stok', 'items' => []];
            $summary = $summariesByOrderId[$order->id];
            $sjMeta = $this->resolveSuratJalanMeta($project);

            $remainingItems = [];
            foreach ($summary['remaining_by_sku'] as $sku => $remainingQty) {
                if ($remainingQty <= 0) {
                    continue;
                }
                $meta = $summary['meta_by_sku'][$sku] ?? ['sku' => $sku, 'name' => $sku, 'unit' => 'UNIT', 'specs' => ''];
                /** @var Product|null $product */
                $product = $productsBySku->get($sku);
                $ownAlloc = $product ? (int) ($ownAllocationLookup[$order->id][$product->id] ?? 0) : 0;
                $otherAlloc = $product ? max(0, (int) ($totalAllocatedByProduct[$product->id] ?? 0) - $ownAlloc) : 0;
                $usableStock = $product ? max(0, (int) $product->stock - $otherAlloc) : 0;
                $availableToShip = min($remainingQty, $usableStock);

                $remainingItems[] = [
                    'sku' => $sku,
                    'name' => $meta['name'],
                    'unit' => $meta['unit'],
                    'specs' => $meta['specs'],
                    'ordered_qty' => (int) ($summary['ordered_by_sku'][$sku] ?? $remainingQty),
                    'shipped_qty' => (int) ($summary['shipped_by_sku'][$sku] ?? 0),
                    'remaining_qty' => $remainingQty,
                    'available_to_ship_qty' => $availableToShip,
                    'qty' => $remainingQty,
                ];
            }

            $totalAvailableToShip = (int) collect($remainingItems)->sum('available_to_ship_qty');
            $fullStockReady = $remainingItems !== [] && collect($remainingItems)->every(
                fn (array $it) => $it['available_to_ship_qty'] >= $it['remaining_qty']
            );
            $stockReady = $totalAvailableToShip > 0;
            $nextBatch = (int) $summary['next_batch_number'];
            $suggestedTracking = $nextBatch === 1
                ? $order->order_number
                : "{$order->order_number}-T{$nextBatch}";

            return [
                'sales_order_id' => $order->id,
                'order_number' => $order->order_number,
                'invoice_number' => $order->invoice['invoiceNumber'] ?? $order->order_number,
                'paid_at' => $order->invoice['paidAt'] ?? null,
                'customer_name' => $order->details['clientName'] ?? $order->customer?->name ?? '-',
                'project_name' => $order->details['projectName'] ?? $project?->project_name ?? '-',
                'destination_address' => $this->resolveDestinationAddress($order, $project),
                'contact_phone' => trim((string) ($order->details['customerProfile']['phone'] ?? $order->customer?->phone ?? '')),
                'pic_name' => trim((string) ($order->details['penanggungJawabNama'] ?? $project?->pic_name ?? '')),
                'grand_total' => (float) $order->grand_total,
                'payment_status' => 'Lunas',
                'spj_project_id' => $project?->project_id,
                'spj_ready' => $spjReady,
                'spj_bundle_version' => $inspection['version'],
                'missing_requirements' => $spjReady ? [] : array_values($inspection['missing'] ?? []),
                'stock_ready' => $stockReady,
                'full_stock_ready' => $fullStockReady,
                'stock_items' => $stockSummary['items'] ?? [],
                'items' => $remainingItems,
                'ordered_total_qty' => $summary['ordered_total_qty'],
                'shipped_total_qty' => $summary['shipped_total_qty'],
                'total_qty' => $summary['remaining_total_qty'],
                'available_to_ship_total_qty' => $totalAvailableToShip,
                'is_partial' => $summary['shipped_total_qty'] > 0 && $summary['remaining_total_qty'] > 0,
                'next_batch_number' => $nextBatch,
                'total_batches' => $summary['total_batches'],
                'default_courier_name' => self::DEFAULT_COURIER,
                'surat_jalan_number' => $sjMeta['surat_jalan_number'],
                'default_driver_name' => $sjMeta['default_driver_name'],
                'suggested_tracking_number' => $suggestedTracking,
                'surat_jalan_pdf_url' => ($spjReady && $project)
                    ? route('api.spj.documents.download', [
                        'id' => $project->project_id,
                        'docKey' => 'surat_jalan',
                        'format' => 'pdf',
                    ])
                    : null,
            ];
        })->values()->all();

        $presentedShipments = $shipments->map(function (SalesOrderShipment $shipment) use ($projectsByOrder) {
            $order = $shipment->salesOrder;
            $project = $order ? $projectsByOrder->get($order->order_number) : null;

            return $this->presentShipment($shipment, $order, $project);
        })->values()->all();

        return [
            'queue' => $queue,
            'shipments' => $presentedShipments,
            'counts' => [
                'ready_to_ship' => collect($queue)->where('spj_ready', true)->where('stock_ready', true)->count(),
                'awaiting_spj' => collect($queue)->where('spj_ready', false)->count(),
                'shipped' => collect($presentedShipments)->where('status', 'Dikirim')->count(),
                'delivered' => collect($presentedShipments)->whereIn('status', ['Tiba di Lokasi', 'Diterima'])->count(),
            ],
        ];
    }

    public function ship(string $orderIdentifier, array $data, User $actor): array
    {
        return InventoryTransaction::run(function () use ($orderIdentifier, $data, $actor) {
            $order = SalesOrder::with('customer:id,code,name,address,phone')
                ->where('order_number', $orderIdentifier)
                ->lockForUpdate()
                ->first();

            if (! $order && ctype_digit($orderIdentifier)) {
                $order = SalesOrder::with('customer:id,code,name,address,phone')
                    ->whereKey((int) $orderIdentifier)
                    ->lockForUpdate()
                    ->first();
            }

            abort_unless($order !== null, 404, 'Pesanan tidak ditemukan.');

            $existingShipments = SalesOrderShipment::where('sales_order_id', $order->id)
                ->orderBy('batch_number')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $summary = $this->summarizeOrderShipments($order, $existingShipments);

            if ($summary['ordered_total_qty'] <= 0) {
                throw ValidationException::withMessages([
                    'items' => 'Rincian barang pada pesanan kosong.',
                ]);
            }

            if ($summary['remaining_total_qty'] <= 0) {
                throw ValidationException::withMessages([
                    'order' => 'Pesanan ini sudah dicatat pengirimannya secara penuh.',
                ]);
            }

            $isVerifiedPaid = SpjReadiness::paidOrders()->whereKey($order->id)->exists();
            if (! $isVerifiedPaid) {
                throw ValidationException::withMessages([
                    'payment' => 'Pengiriman ditolak: pelunasan invoice pesanan belum terverifikasi Lunas.',
                ]);
            }

            /** @var SpjProject|null $project */
            $project = SpjProject::where('metadata->source_order_number', $order->order_number)
                ->lockForUpdate()
                ->first();

            if (! $project) {
                throw ValidationException::withMessages([
                    'spj' => 'Pengiriman ditolak: proyek SPJ untuk pesanan ini belum tersedia.',
                ]);
            }

            $lockedDocuments = $project->documents()->orderBy('id')->lockForUpdate()->get();
            $sealedBundle = $this->readiness->sealForOrder($project, $order, $lockedDocuments, $actor->id);

            $shipBySku = [];
            if (array_key_exists('items', $data) && is_array($data['items'])) {
                foreach ($data['items'] as $reqLine) {
                    $sku = trim((string) ($reqLine['sku'] ?? ''));
                    $qty = (int) ($reqLine['qty'] ?? 0);
                    if ($sku === '' || ! array_key_exists($sku, $summary['remaining_by_sku'])) {
                        throw ValidationException::withMessages([
                            'items' => "SKU {$sku} tidak terdaftar pada rincian pesanan ini.",
                        ]);
                    }
                    if ($qty < 0) {
                        throw ValidationException::withMessages([
                            'items' => "Jumlah kirim SKU {$sku} tidak boleh negatif.",
                        ]);
                    }
                    $shipBySku[$sku] = ($shipBySku[$sku] ?? 0) + $qty;
                }

                foreach ($shipBySku as $sku => $qty) {
                    $remaining = (int) ($summary['remaining_by_sku'][$sku] ?? 0);
                    if ($qty > $remaining) {
                        throw ValidationException::withMessages([
                            'items' => "Jumlah kirim SKU {$sku} ({$qty}) melebihi sisa pesanan yang belum dikirim ({$remaining}).",
                        ]);
                    }
                }

                $shipBySku = array_filter($shipBySku, fn (int $q) => $q > 0);
                if ($shipBySku === []) {
                    throw ValidationException::withMessages([
                        'items' => 'Masukkan minimal 1 unit barang untuk diberangkatkan pada tahap pengiriman ini.',
                    ]);
                }
            } else {
                $shipBySku = array_filter($summary['remaining_by_sku'], fn (int $q) => $q > 0);
            }

            $allOrderSkus = array_keys($summary['ordered_by_sku']);
            $products = Product::whereIn('sku', $allOrderSkus)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('sku');

            $committedOtherAllocations = $products->isNotEmpty()
                ? DB::table('sales_order_allocations')
                    ->join('sales_orders', 'sales_orders.id', '=', 'sales_order_allocations.sales_order_id')
                    ->whereIn('sales_order_allocations.product_id', $products->pluck('id'))
                    ->where('sales_order_allocations.sales_order_id', '!=', $order->id)
                    ->whereNotIn('sales_orders.status', ['Draft', 'Ditolak'])
                    ->groupBy('sales_order_allocations.product_id')
                    ->selectRaw('sales_order_allocations.product_id as product_id, SUM(sales_order_allocations.qty) as allocated')
                    ->pluck('allocated', 'product_id')
                : collect();

            foreach ($shipBySku as $sku => $requiredQty) {
                /** @var Product|null $product */
                $product = $products->get($sku);
                if (! $product) {
                    throw ValidationException::withMessages([
                        'items' => "SKU barang {$sku} tidak ditemukan di katalog aktif.",
                    ]);
                }
                $reservedForOthers = (int) ($committedOtherAllocations[$product->id] ?? 0);
                $usablePhysicalStock = max(0, (int) $product->stock - $reservedForOthers);
                if ($usablePhysicalStock < $requiredQty) {
                    throw ValidationException::withMessages([
                        'items' => "Stok fisik {$product->name} ({$product->sku}) tidak mencukupi: tersedia bebas {$usablePhysicalStock}, dibutuhkan {$requiredQty}.",
                    ]);
                }
            }

            $project->setRelation('documents', $lockedDocuments);
            $sjMeta = $this->resolveSuratJalanMeta($project);

            $businessNow = now(config('app.business_timezone', 'Asia/Jakarta'));
            $batchNumber = (int) $summary['next_batch_number'];
            $shipmentNumber = DocumentNumberGenerator::shipmentNumber();
            $resolvedTracking = $batchNumber === 1
                ? $order->order_number
                : "{$order->order_number}-T{$batchNumber}";

            $destinationAddress = trim((string) ($data['destination_address'] ?? '')) !== ''
                ? trim((string) $data['destination_address'])
                : $this->resolveDestinationAddress($order, $project);

            $driverName = ($sjMeta['default_driver_name'] ?: null)
                ?: (trim((string) ($data['driver_name'] ?? '')) ?: null);
            $notes = trim((string) ($data['notes'] ?? '')) ?: null;
            $dispatchedAt = now();

            $dispatchedItemsSnapshot = [];
            foreach ($shipBySku as $sku => $shipQty) {
                $meta = $summary['meta_by_sku'][$sku] ?? ['sku' => $sku, 'name' => $sku, 'unit' => 'UNIT', 'specs' => ''];
                $dispatchedItemsSnapshot[] = [
                    'sku' => $sku,
                    'name' => $meta['name'],
                    'qty' => $shipQty,
                    'ordered_qty' => (int) ($summary['ordered_by_sku'][$sku] ?? $shipQty),
                    'unit' => $meta['unit'],
                    'specs' => $meta['specs'],
                ];
            }

            $shipment = SalesOrderShipment::create([
                'shipment_number' => $shipmentNumber,
                'sales_order_id' => $order->id,
                'batch_number' => $batchNumber,
                'spj_ready_bundle_id' => $sealedBundle['id'] ?? null,
                'spj_bundle_version' => $sealedBundle['version'] ?? null,
                'status' => 'Dikirim',
                'courier_name' => self::DEFAULT_COURIER,
                'tracking_number' => $resolvedTracking,
                'driver_name' => $driverName,
                'destination_address' => $destinationAddress,
                'items_snapshot' => $dispatchedItemsSnapshot,
                'notes' => $notes,
                'dispatched_by' => $actor->id,
                'dispatched_at' => $dispatchedAt,
            ]);

            foreach ($shipBySku as $sku => $requiredQty) {
                /** @var Product $product */
                $product = $products->get($sku);
                $before = (int) $product->stock;
                $after = $before - $requiredQty;

                $product->update([
                    'stock' => $after,
                    'status' => Product::stockStatus($after, (int) $product->min_stock),
                ]);

                StockLedger::record(
                    $product,
                    $before,
                    $after,
                    $actor,
                    'SHIPMENT',
                    'sales_order_shipment',
                    $shipment->shipment_number,
                    $batchNumber > 1
                        ? "Pengiriman Tahap {$batchNumber} {$order->order_number}"
                        : 'Pengiriman '.$order->order_number
                );
            }

            $newRemainingBySku = [];
            foreach ($summary['remaining_by_sku'] as $sku => $remBefore) {
                $newRemainingBySku[$sku] = max(0, $remBefore - ($shipBySku[$sku] ?? 0));
            }
            $allShippedNow = array_sum($newRemainingBySku) === 0;

            DB::table('sales_order_allocations')->where('sales_order_id', $order->id)->delete();
            if (! $allShippedNow) {
                foreach ($newRemainingBySku as $sku => $remQty) {
                    if ($remQty <= 0) {
                        continue;
                    }
                    /** @var Product|null $prod */
                    $prod = $products->get($sku);
                    if (! $prod) {
                        continue;
                    }
                    $reservedOthers = (int) ($committedOtherAllocations[$prod->id] ?? 0);
                    $keepAlloc = min($remQty, max(0, (int) $prod->stock - $reservedOthers));
                    if ($keepAlloc > 0) {
                        DB::table('sales_order_allocations')->insert([
                            'sales_order_id' => $order->id,
                            'product_id' => $prod->id,
                            'qty' => $keepAlloc,
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                    }
                }
            }
            $this->inventory->reallocateDrafts();

            $cleanedWhData = collect($project->warehouse_data ?? [])
                ->except(['tracking_url', 'vehicle_plate'])
                ->all();

            $project->update([
                'warehouse_status' => $allShippedNow ? 'DALAM_PERJALANAN' : 'DIKIRIM_SEBAGIAN',
                'warehouse_data' => [
                    ...$cleanedWhData,
                    'shipment_id' => $shipment->id,
                    'shipment_number' => $shipment->shipment_number,
                    'batch_number' => $batchNumber,
                    'is_partial_delivery' => ! $allShippedNow || $batchNumber > 1,
                    'courier_name' => $shipment->courier_name,
                    'tracking_number' => $shipment->tracking_number,
                    'driver_name' => $shipment->driver_name ?? '',
                    'delivery_date' => $businessNow->format('Y-m-d'),
                    'dispatched_at' => $dispatchedAt->toIso8601String(),
                ],
            ]);

            $freshProject = $project->fresh('documents');
            $suratJalanDoc = $freshProject->documents->firstWhere('doc_key', 'surat_jalan');
            if ($suratJalanDoc && $suratJalanDoc->status === 'FINAL') {
                $extraForm = $driverName ? ['nama_supir' => $driverName] : [];
                $this->spjService->generateDocument($freshProject, 'surat_jalan', $extraForm);
            }

            $dispatchedQtyNow = array_sum($shipBySku);
            $isStaged = ! $allShippedNow || $batchNumber > 1;
            $stageLabel = $isStaged ? "Barang Dikirim Gudang (Tahap {$batchNumber})" : 'Barang Dikirim Gudang';
            $stageNotes = $isStaged
                ? "Pengiriman Tahap {$batchNumber} ({$dispatchedQtyNow} unit) melalui {$shipment->courier_name} (No. Resi: {$shipment->tracking_number})."
                : "Dikirim melalui {$shipment->courier_name} (No. Resi: {$shipment->tracking_number}).";

            $order->version++;
            $order->history = [...($order->history ?? []), [
                'id' => $order->version,
                'stage' => $stageLabel,
                'userId' => $actor->id,
                'user' => $actor->name,
                'role' => 'WAREHOUSE',
                'timestamp' => $dispatchedAt->toIso8601String(),
                'status' => 'completed',
                'notes' => $stageNotes,
            ]];
            $order->save();

            $shipment->setRelation('dispatcher', $actor);

            return $this->presentShipment($shipment, $order, $freshProject);
        });
    }

    public function markArrived(string $shipmentIdentifier, User $actor): array
    {
        return InventoryTransaction::run(function () use ($shipmentIdentifier, $actor) {
            $shipment = SalesOrderShipment::with('dispatcher:id,name')
                ->where('shipment_number', $shipmentIdentifier)
                ->lockForUpdate()
                ->first();

            if (! $shipment && ctype_digit($shipmentIdentifier)) {
                $shipment = SalesOrderShipment::with('dispatcher:id,name')
                    ->whereKey((int) $shipmentIdentifier)
                    ->lockForUpdate()
                    ->first();
            }

            abort_unless($shipment !== null, 404, 'Data pengiriman tidak ditemukan.');

            if ($shipment->status !== 'Dikirim') {
                throw ValidationException::withMessages([
                    'status' => 'Status tiba di lokasi sudah pernah ditetapkan atau pengiriman telah selesai.',
                ]);
            }

            $order = SalesOrder::with('customer:id,code,name,address,phone')
                ->whereKey($shipment->sales_order_id)
                ->lockForUpdate()
                ->firstOrFail();

            $project = SpjProject::with('documents')
                ->where('metadata->source_order_number', $order->order_number)
                ->lockForUpdate()
                ->first();

            $arrivedAt = now();

            $shipment->update([
                'status' => 'Tiba di Lokasi',
                'arrived_at' => $arrivedAt,
            ]);

            if ($project) {
                $project->update([
                    'warehouse_data' => [
                        ...($project->warehouse_data ?? []),
                        'shipment_status' => 'Tiba di Lokasi',
                        'arrived_at' => $arrivedAt->toIso8601String(),
                    ],
                ]);
            }

            $batchNo = (int) ($shipment->batch_number ?: 1);
            $order->version++;
            $order->history = [...($order->history ?? []), [
                'id' => $order->version,
                'stage' => $batchNo > 1 ? "Barang Tiba di Lokasi Tujuan (Tahap {$batchNo})" : 'Barang Tiba di Lokasi Tujuan',
                'userId' => $actor->id,
                'user' => $actor->name,
                'role' => 'WAREHOUSE',
                'timestamp' => $arrivedAt->toIso8601String(),
                'status' => 'completed',
                'notes' => 'Armada pengantar internal CV Alpharo telah tiba di lokasi tujuan.',
            ]];
            $order->save();

            return $this->presentShipment($shipment, $order, $project);
        });
    }

    /**
     * @param  array<string, string>  $extraHeaders
     */
    public function streamReceiptPhotoResponse(SalesOrderShipment $shipment, array $extraHeaders = []): StreamedResponse
    {
        $path = (string) ($shipment->receipt_photo_path ?? '');
        $disk = Storage::disk('local');
        abort_unless($path !== '' && $disk->exists($path), 404, 'Foto bukti penerimaan tidak tersedia.');
        $mime = $shipment->receipt_photo_mime === 'image/png' ? 'image/png' : 'image/jpeg';
        $extension = $mime === 'image/png' ? 'png' : 'jpg';

        return $disk->response($path, 'bukti-penerimaan-'.$shipment->id.'.'.$extension, [
            'Content-Type' => $mime,
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            ...$extraHeaders,
        ]);
    }

    public function confirmCustomerReceipt(
        SalesOrder $order,
        string $recipientName,
        ?string $recipientPhone = null,
        ?string $receiptNotes = null,
        ?UploadedFile $receiptPhoto = null,
        ?int $shipmentId = null,
    ): array {
        $storedPhotoPath = null;

        try {
            return InventoryTransaction::run(function () use ($order, $recipientName, $recipientPhone, $receiptNotes, $receiptPhoto, $shipmentId, &$storedPhotoPath) {
                $lockedOrder = SalesOrder::with('customer:id,code,name,address,phone')
                    ->whereKey($order->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $allShipments = SalesOrderShipment::with('dispatcher:id,name')
                    ->where('sales_order_id', $lockedOrder->id)
                    ->orderBy('batch_number')
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get();

                abort_if($allShipments->isEmpty(), 409, 'Pesanan belum dikirim oleh Gudang sehingga penerimaan belum dapat dikonfirmasi.');

                /** @var SalesOrderShipment|null $shipment */
                $shipment = $shipmentId !== null
                    ? $allShipments->firstWhere('id', $shipmentId)
                    : ($allShipments->first(fn (SalesOrderShipment $s) => $s->received_at === null && in_array($s->status, ['Dikirim', 'Tiba di Lokasi'], true))
                        ?? $allShipments->last());

                abort_unless($shipment !== null, 404, 'Tahap pengiriman tidak ditemukan pada pesanan ini.');

                if ($shipment->received_at !== null || $shipment->status === 'Diterima') {
                    abort(409, 'Penerimaan barang untuk tahap pengiriman ini sudah pernah dikonfirmasi sebelumnya.');
                }

                if (! in_array($shipment->status, ['Dikirim', 'Tiba di Lokasi'], true)) {
                    abort(409, 'Status pengiriman saat ini belum memenuhi syarat konfirmasi penerimaan.');
                }

                $project = SpjProject::with('documents')
                    ->where('metadata->source_order_number', $lockedOrder->order_number)
                    ->lockForUpdate()
                    ->first();

                $receivedAt = now();
                $cleanName = trim($recipientName);
                $cleanPhone = $recipientPhone !== null && trim($recipientPhone) !== '' ? trim($recipientPhone) : null;
                $cleanNotes = $receiptNotes !== null && trim($receiptNotes) !== '' ? trim($receiptNotes) : null;
                $photoMime = null;

                if ($receiptPhoto !== null) {
                    $stored = $receiptPhoto->store('shipment-receipt-photos', 'local');
                    abort_unless(is_string($stored) && $stored !== '', 503, 'Penyimpanan foto bukti penerimaan gagal. Silakan coba lagi.');
                    $storedPhotoPath = $stored;
                    $photoMime = $receiptPhoto->getMimeType() === 'image/png' ? 'image/png' : 'image/jpeg';
                }

                $shipment->update([
                    'status' => 'Diterima',
                    'arrived_at' => $shipment->arrived_at ?? $receivedAt,
                    'received_at' => $receivedAt,
                    'received_by_name' => $cleanName,
                    'received_by_phone' => $cleanPhone,
                    'receipt_notes' => $cleanNotes,
                    'receipt_photo_path' => $storedPhotoPath,
                    'receipt_photo_mime' => $photoMime,
                ]);

                $updatedSummary = $this->summarizeOrderShipments($lockedOrder, $allShipments);
                $allDeliveredAndReceived = (bool) $updatedSummary['all_delivered_and_received'];

                if ($project) {
                    $project->update([
                        'warehouse_status' => $allDeliveredAndReceived ? 'TERKIRIM' : 'DITERIMA_SEBAGIAN',
                        'warehouse_data' => [
                            ...($project->warehouse_data ?? []),
                            'shipment_status' => $allDeliveredAndReceived ? 'Diterima' : 'Diterima Sebagian',
                            'received_qty' => $updatedSummary['received_total_qty'],
                            'ordered_qty' => $updatedSummary['ordered_total_qty'],
                            'arrived_at' => ($shipment->arrived_at ?? $receivedAt)->toIso8601String(),
                            'received_at' => $receivedAt->toIso8601String(),
                            'received_by_name' => $cleanName,
                            'received_by_phone' => $cleanPhone,
                            'receipt_notes' => $cleanNotes,
                            'has_receipt_photo' => $storedPhotoPath !== null,
                        ],
                    ]);
                }

                if ($allDeliveredAndReceived) {
                    $lockedOrder->status = 'Selesai';
                }

                $batchNo = (int) ($shipment->batch_number ?: 1);
                $isStaged = ! $allDeliveredAndReceived || $allShipments->count() > 1;
                $lockedOrder->version++;
                $lockedOrder->history = [...($lockedOrder->history ?? []), [
                    'id' => $lockedOrder->version,
                    'stage' => $isStaged ? "Barang Diterima Pemesan (Tahap {$batchNo})" : 'Barang Diterima Pemesan',
                    'userId' => null,
                    'user' => $cleanName.' (Customer)',
                    'role' => 'CLIENT',
                    'timestamp' => $receivedAt->toIso8601String(),
                    'status' => 'completed',
                    'notes' => $cleanNotes ?: ($storedPhotoPath !== null
                        ? "Konfirmasi penerimaan barang beserta bukti foto tercatat oleh {$cleanName} melalui Portal Customer ({$updatedSummary['received_total_qty']}/{$updatedSummary['ordered_total_qty']} unit)."
                        : "Konfirmasi penerimaan barang tercatat oleh {$cleanName} melalui Portal Customer ({$updatedSummary['received_total_qty']}/{$updatedSummary['ordered_total_qty']} unit)."),
                ]];
                $lockedOrder->save();

                return $this->presentShipment($shipment, $lockedOrder, $project);
            });
        } catch (Throwable $error) {
            if ($storedPhotoPath !== null) {
                Storage::disk('local')->delete($storedPhotoPath);
            }
            throw $error;
        }
    }

    private function resolveSuratJalanMeta(?SpjProject $project): array
    {
        if (! $project) {
            return [
                'surat_jalan_number' => '',
                'default_driver_name' => '',
            ];
        }

        $docs = $project->relationLoaded('documents') ? $project->documents : $project->documents()->get();
        $sjDoc = $docs->firstWhere('doc_key', 'surat_jalan');
        $sjForm = is_array($sjDoc?->form_data) ? $sjDoc->form_data : [];

        $sjNumber = trim((string) (($sjForm['doc_number'] ?? '') ?: ($sjDoc?->doc_number ?? '')))
            ?: ('SURAT_JALAN-'.$project->project_id.'/'.now()->format('Y'));

        $sjDriver = trim((string) (($sjForm['nama_supir'] ?? '') ?: ($project->warehouse_data['driver_name'] ?? '')));
        if ($sjDriver === '' && Schema::hasTable('drivers')) {
            $sjDriver = trim((string) (Driver::active()->orderBy('name')->value('name') ?? ''));
        }

        return [
            'surat_jalan_number' => $sjNumber,
            'default_driver_name' => $sjDriver,
        ];
    }

    private function normalizeOrderItems(array $rawItems): array
    {
        return collect($rawItems)->map(function ($line) {
            $qty = (int) ($line['qty'] ?? $line['quantity'] ?? 0);

            return [
                'sku' => (string) ($line['sku'] ?? $line['code'] ?? ''),
                'name' => (string) ($line['name'] ?? $line['item_name'] ?? 'Barang Pesanan'),
                'qty' => $qty,
                'unit' => (string) ($line['unit'] ?? 'UNIT'),
                'specs' => trim((string) ($line['specs'] ?? '')),
            ];
        })->filter(fn (array $item) => $item['qty'] > 0)->values()->all();
    }

    private function resolveDestinationAddress(SalesOrder $order, ?SpjProject $project): string
    {
        $candidates = [
            $order->details['customerProfile']['address'] ?? null,
            $order->details['customerProfile']['letterheadAddress'] ?? null,
            $project?->metadata['customer_address'] ?? null,
            $order->customer?->address ?? null,
        ];

        foreach ($candidates as $candidate) {
            $trimmed = trim((string) $candidate);
            if ($trimmed !== '') {
                return $trimmed;
            }
        }

        return 'Alamat pengiriman mengikuti data instansi pemesan';
    }

    private function presentShipment(SalesOrderShipment $shipment, ?SalesOrder $order, ?SpjProject $project): array
    {
        $items = is_array($shipment->items_snapshot) ? $shipment->items_snapshot : [];
        $sjMeta = $this->resolveSuratJalanMeta($project);
        $batchNumber = (int) ($shipment->batch_number ?: 1);

        return [
            'id' => $shipment->id,
            'shipment_number' => $shipment->shipment_number,
            'batch_number' => $batchNumber,
            'batch_label' => 'Tahap '.$batchNumber,
            'sales_order_id' => $shipment->sales_order_id,
            'order_number' => $order?->order_number ?? '-',
            'invoice_number' => $order?->invoice['invoiceNumber'] ?? $order?->order_number ?? '-',
            'customer_name' => $order?->details['clientName'] ?? $order?->customer?->name ?? $project?->customer_name ?? '-',
            'project_name' => $order?->details['projectName'] ?? $project?->project_name ?? '-',
            'spj_project_id' => $project?->project_id,
            'spj_bundle_version' => $shipment->spj_bundle_version,
            'surat_jalan_number' => $sjMeta['surat_jalan_number'],
            'status' => $shipment->status,
            'courier_name' => $shipment->courier_name,
            'tracking_number' => $shipment->tracking_number,
            'driver_name' => $shipment->driver_name,
            'destination_address' => $shipment->destination_address,
            'items' => $items,
            'total_qty' => collect($items)->sum('qty'),
            'notes' => $shipment->notes,
            'dispatched_by' => $shipment->dispatched_by,
            'dispatched_by_name' => $shipment->dispatcher?->name ?? 'Petugas Gudang',
            'dispatched_at' => $shipment->dispatched_at?->toIso8601String(),
            'arrived_at' => $shipment->arrived_at?->toIso8601String(),
            'received_at' => $shipment->received_at?->toIso8601String(),
            'received_by_name' => $shipment->received_by_name,
            'received_by_phone' => $shipment->received_by_phone,
            'receipt_notes' => $shipment->receipt_notes,
            'has_receipt_photo' => filled($shipment->receipt_photo_path),
            'receipt_photo_url' => filled($shipment->receipt_photo_path)
                ? route('api.warehouse.shipments.receipt-photo', ['shipment' => $shipment->id], false)
                : null,
            'surat_jalan_pdf_url' => $project
                ? route('api.spj.documents.download', [
                    'id' => $project->project_id,
                    'docKey' => 'surat_jalan',
                    'format' => 'pdf',
                ])
                : null,
        ];
    }
}
