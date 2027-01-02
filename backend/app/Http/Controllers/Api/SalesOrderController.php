<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\InvoiceDelivery;
use App\Models\Product;
use App\Models\PurchaseTransaction;
use App\Models\SalesOrder;
use App\Models\SpjProject;
use App\Models\WarehouseRequest;
use App\Services\CustomerPortalAccessService;
use App\Services\DocumentNumberGenerator;
use App\Services\FinanceInvoiceDocument;
use App\Services\InventoryTransaction;
use App\Services\InvoiceDeliveryService;
use App\Services\InvoiceEmailSender;
use App\Services\OrderProcurement;
use App\Services\SalesOrderInventory;
use App\Services\SalesTax;
use App\Services\SpjLetterhead;
use App\Services\SpjProjectFromOrder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class SalesOrderController extends Controller
{
    private array $procurement = [];

    public function __construct(private SalesOrderInventory $inventory) {}

    public function index(Request $request): JsonResponse
    {
        $this->allow($request, ['MARKETING', 'DIREKTUR', 'FINANCE', 'WAREHOUSE', 'ADMINISTRASI']);

        $orders = SalesOrder::query()
            ->orderByDesc('details->date')
            ->orderByDesc('id')
            ->get();
        $summaries = $this->inventory->summaries($orders);
        $this->procurement = app(OrderProcurement::class)->summaries($orders->pluck('id')->all());

        return response()->json(['data' => $orders->map(fn ($order) => $this->present($order, $summaries[$order->id]))]);
    }

    public function update(Request $request, string $number): JsonResponse
    {
        $this->allow($request, ['MARKETING']);
        abort_unless(preg_match('/^[A-Za-z0-9-]{1,80}$/', $number), 422, 'Nomor pesanan tidak valid.');
        $rawDetails = $request->input('details');
        if (is_array($rawDetails) && array_key_exists('customerProfile', $rawDetails)) {
            $rawProfile = $rawDetails['customerProfile'];
            $rawDetails['customerProfile'] = is_array($rawProfile)
                ? collect($rawProfile)->only(SpjLetterhead::FIELDS)->all()
                : null;
            $request->merge(['details' => $rawDetails]);
        }
        $data = $request->validate([
            ...SpjLetterhead::rules('details.customerProfile'),
            'version' => ['required', 'integer', 'min:0'],
            'details' => ['required', 'array'],
            'details.clientName' => ['required', 'string', 'max:255'],
            'details.projectName' => ['required', 'string', 'max:255'],
            'details.clientId' => ['required', 'integer', 'exists:customers,id'],
            'details.projectId' => ['nullable', 'string', 'max:80'],
            'details.description' => ['nullable', 'string', 'max:5000'],
            'details.notes' => ['nullable', 'string', 'max:5000'],
            'details.date' => ['nullable', 'date'],
            'details.company' => ['nullable', 'string', 'max:255'],
            'details.marketingName' => ['nullable', 'string', 'max:255'],
            'details.namaKegiatan' => ['nullable', 'string', 'max:255'],
            'details.rincianKegiatan' => ['nullable', 'string', 'max:5000'],
            'details.kodeRekening' => ['nullable', 'string', 'max:100'],
            'details.nomorRekening' => ['nullable', 'string', 'max:100'],
            'details.bankPenerima' => ['nullable', 'string', 'max:255'],
            'details.tahunAnggaran' => ['nullable', 'string', 'max:20'],
            'details.sumberDana' => ['nullable', 'string', 'max:100'],
            'details.kategori' => ['nullable', 'string', 'max:100'],
            'details.paguAnggaran' => ['nullable', 'numeric', 'min:0', 'max:1000000000000'],
            'details.tglMulai' => ['nullable', 'date'],
            'details.estimasiSelesai' => ['nullable', 'date'],
            'details.penanggungJawabNama' => ['nullable', 'string', 'max:255'],
            'details.penanggungJawabJabatan' => ['nullable', 'string', 'max:255'],
            'details.penanggungJawabNip' => ['nullable', 'string', 'max:100'],
            'details.kotaTandaTangan' => ['nullable', 'string', 'max:100'],
            'details.docNumbers' => ['nullable', 'array:penawaran,suratJalan,faktur,kuitansi'],
            'details.docNumbers.*' => ['nullable', 'string', 'max:100'],
            'items' => ['required', 'array', 'min:1', 'max:200'],
            'items.*.sku' => ['required', 'string', 'max:50'],
            'items.*.name' => ['required', 'string', 'max:255'],
            'items.*.unit' => ['required', 'string', 'max:50'],
            'items.*.specs' => ['nullable', 'string', 'max:5000'],
            'items.*.qty' => ['required', 'integer', 'min:1', 'max:1000000'],
            'items.*.price' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:1000000000'],
        ]);
        $order = InventoryTransaction::run(function () use ($request, $number, $data) {
            $customer = Customer::whereKey($data['details']['clientId'])->lockForUpdate()->firstOrFail();
            // The unique order number also prevents duplicate inserts from separate browsers.
            $order = SalesOrder::firstOrCreate(['order_number' => $number], [
                'created_by' => $request->user()->id, 'details' => [], 'items' => [],
                'subtotal' => 0, 'tax' => 0, 'grand_total' => 0, 'history' => [],
            ]);
            $order = SalesOrder::whereKey($order->id)->lockForUpdate()->firstOrFail();
            abort_unless($order->status === 'Draft', 409, 'Rincian pesanan terkunci setelah diajukan.');
            abort_if(! empty($order->history) && $data['version'] !== $order->version, 409, 'Data pesanan berubah. Muat ulang sebelum menyimpan.');
            $stripHeavy = static function (array $details): array {
                if (isset($details['customerProfile']) && is_array($details['customerProfile'])) {
                    unset($details['customerProfile']['logoDataUrl']);
                }

                return $details;
            };
            $before = ['details' => $stripHeavy($order->details ?? []), 'items' => $order->items, 'subtotal' => $order->subtotal, 'tax' => $order->tax, 'grandTotal' => $order->grand_total];
            $isExistingOrder = ! empty($order->items);
            $isUnreviewedPortalOrder = ($order->details['source'] ?? null) === 'public_portal'
                && empty($order->details['stockReservedByMarketing']);
            $lastStage = collect($order->history)->last()['stage'] ?? null;
            $isDirectorRevision = array_key_exists('directorRevisionPending', $order->details ?? [])
                ? ! empty($order->details['directorRevisionPending'])
                : ($order->status === 'Draft' && filled($order->approval_notes) && $lastStage === 'Dikembalikan Direktur untuk Revisi');
            $canFullCatalogEdit = ! $isExistingOrder || $isUnreviewedPortalOrder || $isDirectorRevision;
            $catalog = Product::whereIn('sku', array_column($data['items'], 'sku'))->get()->keyBy(fn ($product) => strtolower($product->sku));

            if (! $canFullCatalogEdit) {
                $existingItems = array_values($order->items);
                abort_unless(count($data['items']) === count($existingItems), 422, 'Pada mode edit pesanan, hanya jumlah barang (qty) yang dapat diubah.');
                $items = [];
                foreach ($existingItems as $idx => $existingItem) {
                    $incoming = $data['items'][$idx] ?? null;
                    abort_unless(is_array($incoming) && strcasecmp((string) ($existingItem['sku'] ?? ''), (string) ($incoming['sku'] ?? '')) === 0, 422, 'Pada mode edit pesanan, jenis barang tidak dapat diubah; hanya jumlah barang (qty) yang dapat diperbarui.');
                    $qty = (int) $incoming['qty'];
                    $price = (float) ($existingItem['price'] ?? 0);
                    $items[] = [
                        'sku' => $existingItem['sku'],
                        'name' => $existingItem['name'],
                        'unit' => $existingItem['unit'],
                        'specs' => $existingItem['specs'] ?? '',
                        'qty' => $qty,
                        'price' => $price,
                        'total' => $qty * (int) round($price * 100) / 100,
                    ];
                }
            } else {
                $items = collect($data['items'])->map(function ($item) use ($catalog) {
                    $product = $catalog->get(strtolower($item['sku']));
                    abort_unless($product instanceof Product, 422, 'Semua barang pesanan wajib dipilih dari Master Katalog yang aktif (barang custom tidak diperbolehkan).');
                    abort_if(strcasecmp($product->unit, $item['unit']) !== 0, 422, 'Satuan pesanan harus mengikuti master barang.');
                    $price = (float) ($product->sell_price ?? 0);
                    abort_if($price <= 0, 422, "Barang {$product->name} belum memiliki harga jual resmi pada katalog.");
                    $priceCents = (int) round($price * 100);

                    return [
                        'sku' => $product->sku, 'name' => $product->name, 'unit' => $product->unit,
                        'specs' => $item['specs'] ?? '',
                        'qty' => (int) $item['qty'], 'price' => $price,
                        'total' => (int) $item['qty'] * $priceCents / 100,
                    ];
                })->all();
            }
            $subtotalCents = 0;
            if (WarehouseRequest::itemsHash($order->items) !== WarehouseRequest::itemsHash($items)) {
                $requests = WarehouseRequest::where('sales_order_id', $order->id)->pluck('id');
                abort_if(PurchaseTransaction::whereIn('warehouse_request_id', $requests)
                    ->whereNotIn('status', ['DITERIMA_GUDANG', 'DIBATALKAN', 'CANCELLED'])->exists(), 409,
                    'Barang atau jumlah belum dapat diubah selama PO terkait masih berjalan.');
            }
            foreach ($items as $item) {
                $subtotalCents += $item['qty'] * (int) round($item['price'] * 100);
                abort_if($subtotalCents > 100_000_000_000_000, 422, 'Nilai pesanan melebihi batas sistem.');
            }
            $allowedDetailFields = [
                'clientId', 'clientName', 'projectName', 'projectId', 'description', 'notes', 'date',
                'address', 'contactPerson', 'phone', 'email',
                'company', 'marketingName', 'namaKegiatan', 'rincianKegiatan', 'kodeRekening',
                'nomorRekening', 'bankPenerima', 'tahunAnggaran', 'sumberDana', 'kategori',
                'paguAnggaran', 'tglMulai', 'estimasiSelesai', 'penanggungJawabNama',
                'penanggungJawabJabatan', 'penanggungJawabNip', 'kotaTandaTangan', 'docNumbers', 'customerProfile',
            ];
            if (isset($data['details']['docNumbers'])) {
                $data['details']['docNumbers'] = self::sanitizeDocNumbers($data['details']['docNumbers']);
            }
            if (! $isExistingOrder) {
                $order->details = collect($data['details'])->only($allowedDetailFields)->all();
                $order->customer_id = $customer->id;
                $details = $order->details;
                $details['clientId'] = $customer->id;
                $details['clientName'] = $customer->name;
                $details['customerProfile'] = [...collect($customer->present())->only(SpjLetterhead::FIELDS)->all(), ...($data['details']['customerProfile'] ?? []), 'code' => $customer->code, 'name' => $customer->name];
                $order->details = $details;
            } elseif ($canFullCatalogEdit) {
                $lockedCustomer = $customer;
                $customerChanged = (int) $order->customer_id !== (int) $lockedCustomer->id;
                $existingDetails = $order->details ?? [];
                $incomingDetails = collect($data['details'])->only($allowedDetailFields)->all();
                $merged = [...$existingDetails, ...$incomingDetails];
                $order->customer_id = $lockedCustomer->id;
                $merged['clientId'] = $lockedCustomer->id;
                $merged['clientName'] = $lockedCustomer->name;
                if (! empty($existingDetails['projectId'])) {
                    $merged['projectId'] = $existingDetails['projectId'];
                }
                $incomingProfile = is_array($data['details']['customerProfile'] ?? null) ? $data['details']['customerProfile'] : [];
                $incomingProfileMatches = empty($incomingProfile['code'])
                    || strcasecmp((string) $incomingProfile['code'], (string) $lockedCustomer->code) === 0;
                if ($customerChanged) {
                    $merged['address'] = $lockedCustomer->address ?? '';
                    $merged['phone'] = $lockedCustomer->phone ?? '';
                    $merged['email'] = $lockedCustomer->email ?? '';
                    $merged['contactPerson'] = $lockedCustomer->contact_person ?? '';
                    $merged['kotaTandaTangan'] = ($incomingDetails['kotaTandaTangan'] ?? null) ?: ($lockedCustomer->city ?? 'Jakarta Timur');
                    $merged['penanggungJawabNama'] = ($incomingDetails['penanggungJawabNama'] ?? null) ?: ($lockedCustomer->contact_person ?? '');
                }
                $merged['customerProfile'] = [
                    ...collect($lockedCustomer->present())->only(SpjLetterhead::FIELDS)->all(),
                    ...($customerChanged ? [] : ($existingDetails['customerProfile'] ?? [])),
                    ...(($customerChanged && ! $incomingProfileMatches) ? [] : $incomingProfile),
                    'code' => $lockedCustomer->code,
                    'name' => $lockedCustomer->name,
                ];
                if ($customerChanged) {
                    $merged['customerProfile'] = [
                        ...$merged['customerProfile'],
                        ...collect($lockedCustomer->present())->only(SpjLetterhead::FIELDS)->all(),
                        'code' => $lockedCustomer->code,
                        'name' => $lockedCustomer->name,
                    ];
                }
                if (($existingDetails['source'] ?? null) === 'public_portal') {
                    $merged['source'] = 'public_portal';
                    $merged['stockReservedByMarketing'] = true;
                }
                if ($isDirectorRevision) {
                    $merged['directorRevisionPending'] = true;
                }
                $order->details = $merged;
            } else {
                $spjMetadataFields = [
                    'description', 'notes', 'marketingName', 'namaKegiatan', 'rincianKegiatan',
                    'kodeRekening', 'nomorRekening', 'bankPenerima', 'tahunAnggaran', 'sumberDana',
                    'kategori', 'paguAnggaran', 'tglMulai', 'estimasiSelesai', 'penanggungJawabNama',
                    'penanggungJawabJabatan', 'penanggungJawabNip', 'kotaTandaTangan', 'docNumbers',
                ];
                $details = [
                    ...($order->details ?? []),
                    ...collect($data['details'])->only($spjMetadataFields)->all(),
                ];
                if (($details['source'] ?? null) === 'public_portal' && empty($details['stockReservedByMarketing'])) {
                    $details['stockReservedByMarketing'] = true;
                }
                $order->details = $details;
            }
            $normalizedDetails = $order->details ?? [];
            $normalizedDetails['kategori'] = SpjProjectFromOrder::STANDARD_CATEGORY;
            $order->details = $normalizedDetails;
            $order->items = $items;
            $order->fill(SalesTax::totals($subtotalCents));
            $this->inventory->allocate($order);
            $stockAfterEdit = $this->inventory->summaries(collect([$order]))[$order->id];
            if ($order->warehouse_approved_at !== null && $stockAfterEdit['status'] !== 'Siap Diajukan') {
                $order->warehouse_approved_at = null;
                $order->warehouse_approved_by = null;
            }
            $this->record($order, $request, 'Draft Disimpan', $isExistingOrder
                ? 'Jumlah barang pesanan diperbarui oleh Marketing.'
                : 'Rincian pesanan disimpan oleh Marketing.');
            $history = $order->history;
            $history[array_key_last($history)]['before'] = $before;
            $history[array_key_last($history)]['after'] = ['details' => $stripHeavy($order->details ?? []), 'items' => $order->items, 'subtotal' => $order->subtotal, 'tax' => $order->tax, 'grandTotal' => $order->grand_total];
            $order->history = $history;
            $order->save();
            app(SpjProjectFromOrder::class)->sync($order);

            return $order;
        });

        return response()->json(['data' => $this->present($order)]);
    }

    public function destroy(Request $request, SalesOrder $order): JsonResponse
    {
        $this->allow($request, ['MARKETING']);
        InventoryTransaction::run(function () use ($order) {
            $order = SalesOrder::whereKey($order->id)->lockForUpdate()->firstOrFail();
            abort_unless($order->status === 'Draft', 409, 'Pesanan yang telah diajukan tidak dapat dihapus.');
            abort_if(WarehouseRequest::where('sales_order_id', $order->id)->exists(), 409, 'Pesanan memiliki riwayat pengadaan dan tidak dapat dihapus.');
            $this->inventory->release($order);
            $this->cleanupUnbundledSpjProjects($order);
            $order->delete();
            $this->inventory->reallocateDrafts();
        });

        return response()->json(['success' => true]);
    }

    public function submit(Request $request, SalesOrder $order): JsonResponse
    {
        $this->allow($request, ['MARKETING']);
        $data = $request->validate(['version' => ['required', 'integer', 'min:1']]);

        return $this->transition($order, function ($order) use ($request, $data) {
            abort_unless($order->status === 'Draft', 409, 'Pesanan telah diajukan; pengajuan ulang tidak diizinkan.');
            abort_unless($order->version === $data['version'], 409, 'Rincian pesanan berubah. Periksa ulang sebelum mengajukan.');
            abort_if($order->warehouse_requested_at !== null && $order->warehouse_approved_at === null, 409, 'Pesanan masih menunggu ACC kesiapan stok dari Warehouse sebelum dapat diajukan ke Direktur.');
            $this->inventory->assertReady($order);
            $details = $order->details ?? [];
            if (! empty($details['directorRevisionPending'])) {
                $details['directorRevisionPending'] = false;
                $order->details = $details;
            }
            $requiresDirector = $order->requiresDirectorApproval();
            $order->status = $requiresDirector ? 'Menunggu Verifikasi' : 'Siap Invoice';
            $order->submitted_by = $request->user()->id;
            $order->submitted_at = now();
            if (! $requiresDirector) {
                $order->approved_by = null;
                $order->approved_at = null;
                $order->approval_notes = null;
            }
            $this->record(
                $order,
                $request,
                'Pengajuan Persetujuan',
                $requiresDirector
                    ? 'Stok terpenuhi. Nilai pesanan >= Rp 5.000.000 menunggu persetujuan Direktur sebelum invoice.'
                    : 'Stok terpenuhi. Nilai pesanan di bawah Rp 5.000.000 langsung diteruskan ke Finance (Siap Invoice).'
            );
            app(SpjProjectFromOrder::class)->sync($order);
        });
    }

    public function requestWarehouse(Request $request, SalesOrder $order): JsonResponse
    {
        $this->allow($request, ['MARKETING']);

        return $this->transition($order, function ($order) use ($request) {
            abort_unless($order->status === 'Draft', 409, 'Hanya pesanan Draft yang dapat diajukan ke Warehouse.');
            if (($order->details['source'] ?? null) === 'public_portal' && empty($order->details['stockReservedByMarketing'])) {
                $details = $order->details;
                $details['stockReservedByMarketing'] = true;
                $order->details = $details;
            }
            $this->inventory->allocate($order);
            $summary = $this->inventory->summaries(collect([$order]))[$order->id];
            abort_if($summary['status'] === 'Siap Diajukan', 409, 'Stok pesanan sudah terpenuhi penuh; silakan langsung ajukan ke Direktur.');
            abort_if($order->warehouse_requested_at !== null && $order->warehouse_approved_at === null, 409, 'Pesanan sudah diajukan ke Warehouse dan sedang menunggu pemenuhan stok.');

            $order->warehouse_requested_at = now();
            $order->warehouse_requested_by = $request->user()->id;
            $order->warehouse_approved_at = null;
            $order->warehouse_approved_by = null;
            $this->record($order, $request, 'Diajukan ke Warehouse', 'Stok gudang belum mencukupi; Marketing mengajukan pemenuhan stok ke Warehouse.');
        });
    }

    public function approveWarehouseStock(Request $request, SalesOrder $order): JsonResponse
    {
        $this->allow($request, ['WAREHOUSE']);

        return $this->transition($order, function ($order) use ($request) {
            abort_unless($order->status === 'Draft', 409, 'Hanya pesanan Draft yang dapat di-ACC kesiapan stoknya oleh Warehouse.');
            abort_unless($order->warehouse_requested_at !== null, 409, 'Pesanan belum diajukan Marketing ke Warehouse.');
            abort_if($order->warehouse_approved_at !== null, 409, 'Kesiapan stok pesanan ini sudah di-ACC oleh Warehouse.');
            $this->inventory->allocate($order);
            $this->inventory->assertReady($order);

            $order->warehouse_approved_at = now();
            $order->warehouse_approved_by = $request->user()->id;
            $this->record($order, $request, 'Stok Di-ACC Warehouse', 'Warehouse mengonfirmasi seluruh stok barang pesanan telah tersedia dan siap diajukan Marketing ke Direktur.');
        });
    }

    public function stockCheck(Request $request, SalesOrder $order): JsonResponse
    {
        $this->allow($request, ['MARKETING']);

        return $this->transition($order, function ($order) use ($request) {
            abort_unless($order->status === 'Draft', 409, 'Alokasi pesanan yang telah diajukan terkunci.');
            if (($order->details['source'] ?? null) === 'public_portal' && empty($order->details['stockReservedByMarketing'])) {
                $details = $order->details;
                $details['stockReservedByMarketing'] = true;
                $order->details = $details;
            }
            $this->inventory->allocate($order);
            $summary = $this->inventory->summaries(collect([$order]))[$order->id];
            if ($order->warehouse_approved_at !== null && $summary['status'] !== 'Siap Diajukan') {
                $order->warehouse_approved_at = null;
                $order->warehouse_approved_by = null;
            }
            $this->record($order, $request, 'Pemeriksaan Alokasi Stok', 'Ketersediaan stok gudang dibaca dan alokasi pesanan diperbarui oleh sistem.');
        });
    }

    public function approve(Request $request, SalesOrder $order): JsonResponse
    {
        $this->allow($request, ['DIREKTUR']);
        $data = $request->validate(['notes' => ['nullable', 'string', 'max:2000']]);

        return $this->transition($order, function ($order) use ($request, $data) {
            abort_unless($order->status === 'Menunggu Verifikasi', 409, 'Pesanan tidak sedang menunggu persetujuan Direktur.');
            $this->inventory->assertReady($order);
            $order->status = 'Siap Invoice';
            $order->approved_by = $request->user()->id;
            $order->approved_at = now();
            $order->approval_notes = $data['notes'] ?? 'Disetujui oleh Direktur.';
            $this->record($order, $request, 'Disetujui Direktur', $order->approval_notes);
        });
    }

    public function revise(Request $request, SalesOrder $order): JsonResponse
    {
        $this->allow($request, ['DIREKTUR']);
        $data = $request->validate(['notes' => ['required', 'string', 'max:2000']]);
        $notes = trim($data['notes']);
        abort_if($notes === '', 422, 'Catatan instruksi revisi wajib diisi oleh Direktur.');

        return $this->transition($order, function ($order) use ($request, $notes) {
            abort_unless($order->status === 'Menunggu Verifikasi', 409, 'Pesanan tidak sedang menunggu persetujuan Direktur.');
            $order->status = 'Draft';
            $order->submitted_by = null;
            $order->submitted_at = null;
            $order->approved_by = null;
            $order->approved_at = null;
            $order->approval_notes = $notes;
            $details = $order->details ?? [];
            $details['directorRevisionPending'] = true;
            if (($details['source'] ?? null) === 'public_portal' && empty($details['stockReservedByMarketing'])) {
                $details['stockReservedByMarketing'] = true;
            }
            $order->details = $details;
            $this->inventory->allocate($order);
            $this->record($order, $request, 'Dikembalikan Direktur untuk Revisi', $notes);
        });
    }

    public function reject(Request $request, SalesOrder $order): JsonResponse
    {
        $this->allow($request, ['MARKETING']);
        $data = $request->validate(['notes' => ['nullable', 'string', 'max:2000']]);
        $notes = trim((string) ($data['notes'] ?? '')) ?: 'Pengajuan pesanan ditolak oleh Marketing.';

        return $this->transition($order, function ($order) use ($request, $notes) {
            abort_unless($order->status === 'Draft', 409, 'Hanya pesanan berstatus Draft yang dapat ditolak oleh Marketing.');
            $requests = WarehouseRequest::where('sales_order_id', $order->id)->lockForUpdate()->pluck('id');
            abort_if(
                $requests->isNotEmpty() && PurchaseTransaction::whereIn('warehouse_request_id', $requests)
                    ->whereNotIn('status', ['DIBATALKAN', 'CANCELLED'])->exists(),
                409,
                'Pesanan yang sudah memiliki PO pengadaan aktif tidak dapat ditolak.'
            );

            if ($requests->isNotEmpty()) {
                WarehouseRequest::whereIn('id', $requests)
                    ->whereNotIn('status', ['SELESAI', 'DIBATALKAN'])
                    ->update(['status' => 'DIBATALKAN', 'purchase_code' => null]);
            }

            $this->inventory->release($order);
            $this->cleanupUnbundledSpjProjects($order);
            $order->status = 'Ditolak';
            $order->warehouse_requested_at = null;
            $order->warehouse_approved_at = null;
            $details = $order->details ?? [];
            $details['directorRevisionPending'] = false;
            $details['rejectionReason'] = $notes;
            $details['rejectedAt'] = now()->toIso8601String();
            $details['rejectedBy'] = $request->user()->name;
            $order->details = $details;
            $this->record($order, $request, 'Pesanan Ditolak Marketing', $notes);
            $this->inventory->reallocateDrafts();
        });
    }

    private function cleanupUnbundledSpjProjects(SalesOrder $order): void
    {
        if (! Schema::hasTable('spj_projects')) {
            return;
        }

        $linkedProjects = SpjProject::query()
            ->where(function ($q) use ($order) {
                $q->where('metadata->source_order_number', $order->order_number);
                if (! empty($order->details['projectId'])) {
                    $q->orWhere('project_id', $order->details['projectId']);
                }
            })
            ->lockForUpdate()
            ->get();

        $pathsToDelete = [];
        foreach ($linkedProjects as $project) {
            $hasBundle = Schema::hasTable('spj_ready_bundles')
                && DB::table('spj_ready_bundles')->where('spj_project_id', $project->id)->exists();
            if (! $hasBundle) {
                foreach ($project->documents()->get(['file_path', 'source_file_path', 'form_data']) as $doc) {
                    foreach ([$doc->file_path, $doc->source_file_path] as $relPath) {
                        if (is_string($relPath) && trim($relPath) !== '') {
                            $pathsToDelete[] = ltrim(str_replace('\\', '/', trim($relPath)), '/');
                        }
                    }
                    $photos = is_array($doc->form_data['photos'] ?? null) ? $doc->form_data['photos'] : [];
                    foreach ($photos as $photo) {
                        $photoPath = is_array($photo) ? ($photo['path'] ?? null) : null;
                        if (is_string($photoPath) && trim($photoPath) !== '') {
                            $pathsToDelete[] = ltrim(str_replace('\\', '/', trim($photoPath)), '/');
                        }
                    }
                }
                $project->documents()->delete();
                $project->delete();
            }
        }

        if ($pathsToDelete !== []) {
            $uniquePaths = array_values(array_unique($pathsToDelete));
            DB::afterCommit(static function () use ($uniquePaths): void {
                $storageRoot = realpath((string) config('spj.storage_root', storage_path('app')));
                if ($storageRoot === false) {
                    return;
                }
                foreach ($uniquePaths as $relPath) {
                    if (str_contains($relPath, '..')) {
                        continue;
                    }
                    $candidate = $storageRoot.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $relPath);
                    if (is_file($candidate)) {
                        $realFile = realpath($candidate);
                        if ($realFile !== false && str_starts_with($realFile, $storageRoot.DIRECTORY_SEPARATOR)) {
                            @unlink($realFile);
                        }
                    }
                }
            });
        }
    }

    public function remindMarketing(Request $request, SalesOrder $order): JsonResponse
    {
        $this->allow($request, ['FINANCE']);
        $data = $request->validate(['notes' => ['nullable', 'string', 'max:1000']]);

        return $this->transition($order, function ($order) use ($request, $data) {
            abort_if($order->invoice === null, 409, 'Invoice pesanan belum diterbitkan.');
            abort_if($order->isPaid(), 409, 'Invoice pesanan sudah lunas.');

            $invoiceNo = $order->invoice['invoiceNumber'] ?? $order->order_number;
            $dueDate = $order->invoice['dueDate'] ?? '-';
            $notes = trim((string) ($data['notes'] ?? ''))
                ?: "Finance mengirimkan pengingat penagihan untuk invoice {$invoiceNo} (Jatuh tempo: {$dueDate}).";

            $details = $order->details ?? [];
            $details['lastPaymentReminderAt'] = now()->toIso8601String();
            $details['lastPaymentReminderBy'] = $request->user()->name;
            $details['lastPaymentReminderNote'] = $notes;
            $order->details = $details;
            $this->record($order, $request, 'Pengingat Pembayaran ke Marketing', $notes);
        });
    }

    public function invoice(Request $request, SalesOrder $order, InvoiceDeliveryService $deliveries): JsonResponse
    {
        $this->allow($request, ['FINANCE']);
        $data = $request->validate([
            'invoiceDate' => ['required', 'date_format:Y-m-d'],
            'dueDate' => ['required', 'date_format:Y-m-d', 'after_or_equal:invoiceDate'],
            'paymentType' => ['nullable', Rule::in(['Penuh'])],
            'terminCount' => ['nullable', 'integer', 'in:1'],
        ]);

        $autoSend = InvoiceEmailSender::usesDefaultRecipient();
        $token = $autoSend ? bin2hex(random_bytes(32)) : '';
        $attempt = null;
        $response = $this->transition($order, function ($order) use ($request, $data, $autoSend, $token, $deliveries, &$attempt) {
            abort_if($order->invoice !== null, 409, 'Invoice pesanan sudah diterbitkan.');
            abort_unless($order->status === 'Siap Invoice' && $order->isApprovedForInvoice(), 409, 'Invoice hanya dapat diterbitkan setelah pengajuan dan persetujuan valid.');
            $this->inventory->assertReady($order);
            $finalDetails = $this->invoiceDetails($order);
            $finalDetails['customerProfile']['contactPerson'] ??= Customer::whereKey($order->customer_id)->value('contact_person');
            $order->invoice = [
                ...$finalDetails,
                'id' => 'server-'.$order->id, 'invoiceNumber' => DocumentNumberGenerator::invoiceNumber($order->id),
                'invoiceDate' => $data['invoiceDate'], 'dueDate' => $data['dueDate'],
                'issuedBy' => $request->user()->name, 'paymentMethods' => ['Virtual Account', 'QRIS'],
                'paidAmount' => 0, 'remainingAmount' => $order->grand_total,
                'status' => 'Belum Dibayar', 'paymentType' => 'Penuh', 'terminCount' => 1, 'termins' => [],
            ];
            $order->status = 'Menunggu Pembayaran';
            $this->record($order, $request, 'Invoice Diterbitkan', $order->invoice['invoiceNumber'].' diterbitkan oleh Finance.');
            if ($autoSend) {
                try {
                    $attempt = $deliveries->reserve($order, $request->user()->id, $token);
                } catch (HttpExceptionInterface $error) {
                    if (! in_array($error->getStatusCode(), [409, 422], true)) {
                        throw $error;
                    }
                    // Keep the issued invoice when the delivery prerequisites are incomplete.
                }
            }
        });

        if ($autoSend) {
            $result = $attempt ? $deliveries->deliver($attempt, $token) : null;
            $response->setData([...$response->getData(true), 'delivery' => [
                'sent' => ($result['status'] ?? null) === 200,
                'recipient' => InvoiceEmailSender::recipientFor(null),
            ]]);
        }

        return $response;
    }

    private static function cleanDocNumber(?string $no): ?string
    {
        if ($no === null) {
            return null;
        }

        return preg_replace_callback(
            '/^server-(\d+)\//i',
            static fn (array $m) => str_pad($m[1], 3, '0', STR_PAD_LEFT).'/',
            trim($no)
        );
    }

    /**
     * @return array<string, mixed>|null
     */
    private static function sanitizeDocNumbers(mixed $docNumbers): ?array
    {
        if (! is_array($docNumbers)) {
            return null;
        }

        return collect($docNumbers)->map(static fn ($val) => is_string($val) ? self::cleanDocNumber($val) : $val)->all();
    }

    /**
     * @param  array<string, mixed>|null  $invoice
     * @return array<string, mixed>|null
     */
    private static function sanitizeInvoicePayload(?array $invoice): ?array
    {
        if ($invoice === null) {
            return null;
        }

        if (isset($invoice['receipt']) && is_array($invoice['receipt'])) {
            foreach (['number', 'salesInvoiceNumber'] as $key) {
                if (isset($invoice['receipt'][$key]) && is_string($invoice['receipt'][$key])) {
                    $invoice['receipt'][$key] = self::cleanDocNumber($invoice['receipt'][$key]);
                }
            }
        }

        return $invoice;
    }

    private function invoiceDetails(SalesOrder $order): array
    {
        $details = $order->details;

        return [
            'orderNumber' => $order->order_number, 'clientId' => $order->customer_id, 'clientName' => $details['clientName'] ?? null,
            'projectId' => $details['projectId'] ?? null, 'projectName' => $details['projectName'] ?? null,
            'receipt' => [
                'number' => self::cleanDocNumber($details['docNumbers']['kuitansi'] ?? null), 'salesInvoiceNumber' => self::cleanDocNumber($details['docNumbers']['faktur'] ?? null),
                'activity' => $details['namaKegiatan'] ?? null, 'activityDetail' => $details['rincianKegiatan'] ?? null,
                'fundingSource' => $details['sumberDana'] ?? null, 'fiscalYear' => $details['tahunAnggaran'] ?? null,
            ],
            'customerProfile' => collect($details['customerProfile'] ?? [])->only(['address', 'phone', 'contactPerson'])->all(),
            'penanggungJawabNama' => $details['penanggungJawabNama'] ?? null, 'penanggungJawabJabatan' => $details['penanggungJawabJabatan'] ?? null,
            'items' => $order->items, 'subtotal' => $order->subtotal, 'tax' => $order->tax, 'totalAmount' => $order->grand_total,
        ];
    }

    public function downloadInvoice(Request $request, string $order): Response
    {
        $this->allow($request, ['FINANCE', 'MARKETING', 'DIREKTUR', 'ADMINISTRASI', 'CLIENT']);
        $salesOrder = SalesOrder::where('order_number', $order)->first();
        if (! $salesOrder && ctype_digit($order)) {
            $salesOrder = SalesOrder::find($order);
        }
        abort_unless($salesOrder, 404, 'Pesanan tidak ditemukan.');

        if (strtoupper((string) $request->user()?->role) === 'CLIENT') {
            $salesOrder->loadMissing('customer:id,email');
            $access = app(CustomerPortalAccessService::class);
            $ownsOrder = $access->isAuthenticatedCustomerOwner($request->user(), $salesOrder->customer_id, $salesOrder->customer);
            abort_unless($ownsOrder, 403, 'Akses invoice tidak diizinkan.');
            $hasDeliveries = Schema::hasTable('invoice_deliveries')
                && InvoiceDelivery::where('sales_order_id', $salesOrder->id)->exists();
            abort_if($hasDeliveries && ! $access->canExposeDeliveredInvoice($salesOrder), 403, 'Akses pengiriman invoice sudah dicabut atau kedaluwarsa.');
        }

        abort_unless($salesOrder->invoice !== null, 404, 'Invoice belum diterbitkan untuk pesanan ini.');
        // Invoices issued before CAPS-25 rely on the original, locked order details.
        $baseDetails = $this->invoiceDetails($salesOrder);
        $storedInvoice = self::sanitizeInvoicePayload($salesOrder->invoice) ?? [];
        $invoice = [...$baseDetails, ...$storedInvoice];
        if (isset($baseDetails['receipt']) || isset($storedInvoice['receipt'])) {
            $invoice['receipt'] = [
                ...($baseDetails['receipt'] ?? []),
                ...(is_array($storedInvoice['receipt'] ?? null) ? $storedInvoice['receipt'] : []),
            ];
        }

        $format = $request->validate(['format' => ['sometimes', Rule::in(['pdf', 'docx'])]])['format'] ?? 'pdf';
        $invoice['invoiceNumber'] ??= $salesOrder->order_number;
        $filename = 'Invoice_'.$invoice['invoiceNumber'].'.'.$format;
        $disposition = $format === 'pdf' && ($request->boolean('preview') || $request->boolean('stream')) ? 'inline' : 'attachment';

        return response(app(FinanceInvoiceDocument::class)->render($invoice, $format), 200, [
            'Content-Type' => $format === 'pdf' ? 'application/pdf' : 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'Cache-Control' => 'private, no-store',
            'Content-Disposition' => "{$disposition}; filename=\"{$filename}\"",
        ]);
    }

    private function transition(SalesOrder $order, callable $change): JsonResponse
    {
        $order = InventoryTransaction::run(function () use ($order, $change) {
            $locked = SalesOrder::whereKey($order->id)->lockForUpdate()->firstOrFail();
            $change($locked);

            return $locked;
        });

        return response()->json(['data' => $this->present($order)]);
    }

    private function allow(Request $request, array $roles): void
    {
        abort_unless(in_array(strtoupper((string) $request->user()?->role), $roles, true), 403, 'Peran Anda tidak berhak melakukan tindakan ini.');
    }

    private function record(SalesOrder $order, Request $request, string $stage, string $notes): void
    {
        $order->version++;
        $order->history = [...($order->history ?? []), [
            'id' => $order->version, 'stage' => $stage, 'userId' => $request->user()->id,
            'user' => $request->user()->name, 'role' => strtoupper($request->user()->role),
            'timestamp' => now()->toIso8601String(), 'status' => 'completed', 'notes' => $notes,
        ]];
        $order->save();
    }

    private function present(SalesOrder $order, ?array $stock = null): array
    {
        $stock ??= $this->inventory->summaries(collect([$order]))[$order->id];
        $procurement = $this->procurement[$order->id] ?? app(OrderProcurement::class)->summaries([$order->id])[$order->id];
        $pending = $procurement['pending'];
        foreach ($stock['items'] as &$item) {
            $item['pendingProcurementQty'] = (int) ($pending[$item['sku']] ?? 0);
            $item['unrequestedShortage'] = max(0, $item['shortage'] - $item['pendingProcurementQty']);
        }
        unset($item);
        $stock['ready'] = $stock['status'] === 'Siap Diajukan';

        $lastRevision = collect($order->history)->last(fn ($event) => ($event['stage'] ?? null) === 'Dikembalikan Direktur untuk Revisi');
        $details = $order->details ?? [];
        if (isset($details['docNumbers'])) {
            $details['docNumbers'] = self::sanitizeDocNumbers($details['docNumbers']);
        }

        return [...$details,
            'clientId' => $order->customer_id,
            'id' => 'server-'.$order->id, 'serverId' => $order->id, 'serverManaged' => true, 'version' => $order->version,
            'orderNumber' => $order->order_number, 'status' => $order->status, 'items' => $order->items,
            'subtotal' => $order->subtotal, 'tax' => $order->tax, 'grandTotal' => $order->grand_total,
            'createdById' => $order->created_by, 'submittedById' => $order->submitted_by,
            'submittedBy' => collect($order->history)->last(fn ($event) => $event['stage'] === 'Pengajuan Persetujuan')['user']
                ?? ((($details['source'] ?? null) === 'public_portal') ? ($details['contactPerson'] ?? null) : null),
            'submittedAt' => $order->submitted_at?->toIso8601String(),
            'warehouseRequestedAt' => $order->warehouse_requested_at?->toIso8601String(),
            'warehouseRequestedById' => $order->warehouse_requested_by,
            'warehouseRequestedBy' => collect($order->history)->last(fn ($event) => ($event['stage'] ?? null) === 'Diajukan ke Warehouse')['user'] ?? null,
            'warehouseApprovedAt' => $order->warehouse_approved_at?->toIso8601String(),
            'warehouseApprovedById' => $order->warehouse_approved_by,
            'warehouseApprovedBy' => collect($order->history)->last(fn ($event) => ($event['stage'] ?? null) === 'Stok Di-ACC Warehouse')['user'] ?? null,
            'approvedById' => $order->approved_by, 'approvalDate' => $order->approved_at?->toIso8601String(),
            'approvedBy' => collect($order->history)->last(fn ($event) => $event['stage'] === 'Disetujui Direktur')['user'] ?? null,
            'revisionRequestedAt' => $lastRevision['timestamp'] ?? null,
            'revisionRequestedBy' => $lastRevision['user'] ?? null,
            'revisionNotes' => $order->status === 'Draft' ? ($lastRevision['notes'] ?? null) : null,
            'stockReadiness' => $stock,
            'procurement' => $procurement['requests'],
            'approvalNotes' => $order->approval_notes, 'timeline' => $order->history, 'invoice' => self::sanitizeInvoicePayload($order->invoice),
        ];
    }
}
