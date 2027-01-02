<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\InvoiceDelivery;
use App\Models\Product;
use App\Models\SalesOrder;
use App\Models\SalesOrderShipment;
use App\Models\SpjProject;
use App\Models\User;
use App\Services\CustomerPortalAccessService;
use App\Services\DocumentNumberGenerator;
use App\Services\InventoryTransaction;
use App\Services\InvoicePaymentService;
use App\Services\MidtransClient;
use App\Services\SalesTax;
use App\Services\SpjLetterhead;
use App\Services\SpjProjectFromOrder;
use App\Services\WarehouseShipmentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PublicPortalOrderController extends Controller
{
    private const PRIVATE_JSON_HEADERS = [
        'Cache-Control' => 'private, no-store',
        'Referrer-Policy' => 'no-referrer',
    ];

    public function __construct(
        private InvoicePaymentService $payments,
        private MidtransClient $midtrans,
        private CustomerPortalAccessService $portalAccess,
        private WarehouseShipmentService $shipments,
    ) {}

    /**
     * Public read-only product catalog for the customer portal (paginated, excludes internal HPP/buy prices).
     */
    public function catalog(Request $request): JsonResponse
    {
        $search = trim((string) $request->query('search', ''));
        $category = trim((string) $request->query('category', ''));
        $perPage = min(100, max(1, (int) $request->query('per_page', 30)));

        $query = Product::query();
        if ($search !== '') {
            $like = DB::connection()->getDriverName() === 'pgsql' ? 'ilike' : 'like';
            $query->where(function ($q) use ($search, $like) {
                $q->where('sku', $like, "%{$search}%")
                    ->orWhere('name', $like, "%{$search}%")
                    ->orWhere('category', $like, "%{$search}%");
            });
        }
        if ($category !== '' && $category !== 'Semua Kategori') {
            $query->where('category', $category);
        }

        $paginated = $query->orderBy('name')->paginate($perPage);
        $items = collect($paginated->items());
        $allocated = $items->isNotEmpty()
            ? DB::table('sales_order_allocations')
                ->whereIn('product_id', $items->pluck('id'))
                ->groupBy('product_id')
                ->selectRaw('product_id, SUM(qty) as allocated')
                ->pluck('allocated', 'product_id')
            : collect();

        $rows = $items->map(static fn (Product $product) => [
            'id' => $product->id,
            'sku' => $product->sku,
            'name' => $product->name,
            'category' => $product->category ?: 'Umum',
            'unit' => $product->unit ?: 'UNIT',
            'price' => (float) ($product->sell_price ?? 0),
            'stock' => max(0, (int) $product->stock - (int) ($allocated[$product->id] ?? 0)),
        ])->values();

        $categories = Product::query()
            ->whereNotNull('category')
            ->where('category', '!=', '')
            ->distinct()
            ->orderBy('category')
            ->pluck('category')
            ->values();

        return response()->json([
            'success' => true,
            'data' => $rows,
            'meta' => [
                'current_page' => $paginated->currentPage(),
                'last_page' => $paginated->lastPage(),
                'per_page' => $paginated->perPage(),
                'total' => $paginated->total(),
                'total_catalog' => Product::count(),
                'categories' => $categories,
            ],
        ]);
    }

    /**
     * Public read-only list of active partner institutions for the customer portal request form.
     */
    public function customers(): JsonResponse
    {
        $rows = Customer::query()
            ->orderBy('name')
            ->get()
            ->filter(static function (Customer $customer): bool {
                $status = strtolower(trim((string) ($customer->profile['status'] ?? 'Aktif')));

                return $status !== 'nonaktif' && $status !== 'inactive';
            })
            ->map(static function (Customer $customer): array {
                $presented = $customer->present();

                return [
                    'id' => $customer->id,
                    'code' => $customer->code,
                    'name' => $customer->name,
                    'type' => (string) ($presented['type'] ?? 'Instansi'),
                    'contactPerson' => (string) ($presented['contactPerson'] ?? $customer->contact_person ?? ''),
                    'pic' => (string) ($presented['contactPerson'] ?? $customer->contact_person ?? ''),
                    'phone' => (string) ($presented['phone'] ?? ''),
                    'email' => (string) ($presented['email'] ?? ''),
                    'address' => (string) ($presented['address'] ?? ''),
                    'province' => (string) ($presented['province'] ?? ''),
                    'city' => (string) ($customer->city ?: ($presented['city'] ?? '')),
                    'district' => (string) ($presented['district'] ?? ''),
                    'subdistrict' => (string) ($presented['subdistrict'] ?? ''),
                    'postalCode' => (string) ($presented['postalCode'] ?? ''),
                ];
            })
            ->values();

        $marketingStaff = User::query()
            ->where('role', 'MARKETING')
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(static fn (User $u): array => [
                'id' => $u->id,
                'name' => $u->name,
            ])
            ->values();

        return response()->json([
            'success' => true,
            'data' => $rows,
            'meta' => [
                'total_catalog' => Product::query()->count(),
                'marketing_staff' => $marketingStaff,
            ],
        ]);
    }

    /**
     * Customer submits a new procurement request from /portal -> persisted as a real Draft SalesOrder
     * so Marketing sees it immediately and the customer can track it by order_number right away.
     */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'clientId' => ['nullable', 'integer', 'min:1'],
            'clientName' => ['nullable', 'string', 'max:255'],
            'contactPerson' => ['required', 'string', 'max:255'],
            'phone' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:255'],
            'marketingName' => ['nullable', 'string', 'max:255'],
            'address' => ['nullable', 'string', 'max:2000'],
            'projectName' => ['required', 'string', 'max:255'],
            'category' => ['nullable', 'string', 'max:150'],
            'urgency' => ['nullable', 'string', 'max:50'],
            'targetDeliveryDate' => ['required', 'date'],
            'fundingSource' => ['required', 'string', Rule::in(['BOP', 'BOS', 'APBD', 'Mandiri / Komite', 'DAK Fisik'])],
            'description' => ['nullable', 'string', 'max:5000'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'items' => ['required', 'array', 'min:1', 'max:200'],
            'items.*.sku' => ['required', 'string', 'max:50'],
            'items.*.name' => ['required', 'string', 'max:255'],
            'items.*.unit' => ['required', 'string', 'max:50'],
            'items.*.specs' => ['nullable', 'string', 'max:5000'],
            'items.*.qty' => ['required', 'integer', 'min:1', 'max:10000'],
            'items.*.price' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:1000000000'],
        ]);

        $order = InventoryTransaction::run(function () use ($data) {
            $customer = ! empty($data['clientId'])
                ? Customer::whereKey($data['clientId'])->lockForUpdate()->first()
                : null;
            if (! $customer && ! empty($data['clientName'])) {
                $customer = Customer::whereRaw('LOWER(name) = ?', [strtolower(trim((string) $data['clientName']))])
                    ->lockForUpdate()->first();
            }
            if (! $customer) {
                abort(422, 'Instansi rekanan belum terdaftar di sistem. Silakan hubungi Tim Marketing CV Alpharo Artha Jaya (0821-9455-5127 / alpharoarthajaya@gmail.com) untuk pendaftaran rekanan resmi.');
            }

            $ownerUser = User::where('role', 'MARKETING')
                ->when(! empty($data['marketingName']), fn ($q) => $q->orderByRaw('CASE WHEN LOWER(name) = ? THEN 0 ELSE 1 END', [strtolower(trim((string) $data['marketingName']))]))
                ->first() ?? User::first();
            if (! $ownerUser) {
                abort(503, 'Akun staf Marketing belum tersedia di server.');
            }

            $skus = collect($data['items'])->pluck('sku')->filter()->all();
            $catalog = ! empty($skus)
                ? Product::whereIn('sku', $skus)->get()->keyBy(fn (Product $p) => strtolower($p->sku))
                : collect();

            $items = [];
            $subtotalCents = 0;
            foreach ($data['items'] as $item) {
                $rawSku = trim((string) ($item['sku'] ?? ''));
                $product = $rawSku !== '' ? $catalog->get(strtolower($rawSku)) : null;
                abort_unless($product instanceof Product, 422, 'Semua barang wajib dipilih dari Master Katalog produk aktif (item custom tidak diperbolehkan).');
                $qty = (int) $item['qty'];
                $price = (float) ($product->sell_price ?? 0);
                abort_if($price <= 0, 422, "Barang {$product->name} belum memiliki harga jual resmi pada katalog.");
                $priceCents = (int) round($price * 100);
                $subtotalCents += $qty * $priceCents;
                abort_if($subtotalCents > 100_000_000_000_000, 422, 'Nilai pesanan melebihi batas sistem.');

                $items[] = [
                    'sku' => $product->sku,
                    'name' => $product->name,
                    'unit' => $product->unit,
                    'specs' => trim((string) ($item['specs'] ?? '')),
                    'qty' => $qty,
                    'price' => $price,
                    'total' => $qty * $priceCents / 100,
                ];
            }

            $pair = DocumentNumberGenerator::orderAndProjectPair();
            $orderNumber = $pair['order_number'];
            $projectId = $pair['project_id'];
            $today = now(config('app.business_timezone', 'Asia/Jakarta'))->toDateString();

            $order = SalesOrder::create([
                'order_number' => $orderNumber,
                'customer_id' => $customer->id,
                'created_by' => $ownerUser->id,
                'status' => 'Draft',
                'version' => 1,
                'details' => [
                    'clientId' => $customer->id,
                    'clientName' => $customer->name,
                    'projectId' => $projectId,
                    'projectName' => trim((string) $data['projectName']),
                    'date' => $today,
                    'marketingName' => trim((string) ($data['marketingName'] ?? $ownerUser->name)),
                    'contactPerson' => trim((string) $data['contactPerson']),
                    'phone' => trim((string) $data['phone']),
                    'email' => trim((string) $data['email']),
                    'address' => trim((string) ($data['address'] ?? $customer->address ?? '')),
                    'kategori' => SpjProjectFromOrder::STANDARD_CATEGORY,
                    'urgency' => $data['urgency'] ?? 'Normal',
                    'estimasiSelesai' => $data['targetDeliveryDate'] ?? null,
                    'sumberDana' => $data['fundingSource'] ?? null,
                    'description' => $data['description'] ?? null,
                    'notes' => $data['notes'] ?? null,
                    'source' => 'public_portal',
                    'customerProfile' => [
                        ...collect($customer->present())->only(SpjLetterhead::FIELDS)->all(),
                        'code' => $customer->code,
                        'name' => $customer->name,
                        'phone' => trim((string) $data['phone']),
                    ],
                ],
                'items' => $items,
                ...SalesTax::totals($subtotalCents),
                'history' => [[
                    'id' => 1,
                    'stage' => 'Pengajuan dari Portal Customer',
                    'userId' => $ownerUser->id,
                    'user' => trim((string) $data['contactPerson']).' (Portal Customer)',
                    'role' => 'CLIENT',
                    'timestamp' => now()->toIso8601String(),
                    'status' => 'completed',
                    'notes' => 'Pengajuan kebutuhan dikirim melalui Portal Publik Customer untuk ditindaklanjuti Marketing.',
                ]],
            ]);

            // Anonymous portal drafts must not reserve operational stock until Marketing reviews or checks stock.
            app(SpjProjectFromOrder::class)->sync($order);

            return $order;
        });

        return response()->json([
            'success' => true,
            'message' => 'Pengajuan kebutuhan berhasil dicatat di sistem.',
            'data' => [
                'id' => $order->id,
                'orderNumber' => $order->order_number,
                'projectId' => $order->details['projectId'] ?? null,
                'projectName' => $order->details['projectName'] ?? '-',
                'clientName' => $order->details['clientName'] ?? '-',
                'contactPerson' => $order->details['contactPerson'] ?? '-',
                'marketingName' => $order->details['marketingName'] ?? 'Tim Marketing CV Alpharo',
                'subtotal' => $order->subtotal,
                'tax' => $order->tax,
                'grandTotal' => $order->grand_total,
                'status' => $order->status,
                'items' => $order->items,
                'accessToken' => $this->portalAccess->issueOrderToken($order, 43200, null, 'creator'),
            ],
        ], 201, self::PRIVATE_JSON_HEADERS);
    }

    /**
     * Look up a single order by order_number, projectId, invoiceNumber, or legacy SPJ project code.
     * Knowing the order number directly unlocks full order, invoice, payment, and receipt actions.
     */
    public function show(Request $request, string $orderNumber): JsonResponse
    {
        $order = $this->findOrder($orderNumber);
        if ($order) {
            $activeDelivery = $this->portalAccess->latestActiveDelivery($order);

            return response()->json([
                'success' => true,
                'data' => $this->presentPortalOrder(
                    $order,
                    true,
                    false,
                    $activeDelivery,
                    'order_number',
                ),
            ], 200, self::PRIVATE_JSON_HEADERS);
        }

        $legacyProject = $this->findLegacySpjProject($orderNumber);
        if ($legacyProject) {
            return response()->json([
                'success' => true,
                'data' => $this->presentLegacySpjProject($legacyProject, true, false),
            ], 200, self::PRIVATE_JSON_HEADERS);
        }

        abort(404, 'Nomor order tidak ditemukan.');
    }

    /**
     * Verify Customer ownership using an active invoice delivery token/link sent to the registered contact
     * or an authenticated CLIENT owner account. Knowing only an email address or phone number is rejected.
     */
    public function verifyAccess(Request $request, string $orderNumber): JsonResponse
    {
        $data = $request->validate([
            'credential' => ['nullable', 'string', 'max:512'],
        ]);
        $credential = trim((string) ($data['credential'] ?? ''));

        $order = $this->findOrder($orderNumber);
        if ($order) {
            $order->loadMissing('customer:id,code,name,email,phone');
            $user = $request->user('sanctum') ?? $request->user();
            $isAccountOwner = $this->portalAccess->isAuthenticatedCustomerOwner($user, $order->customer_id, $order->customer);
            $credentialDelivery = $credential !== ''
                ? $this->portalAccess->resolveActiveDeliveryForCredential($order, $credential)
                : null;

            if ($credential !== '' && $credentialDelivery === null) {
                abort(
                    403,
                    'Mengetahui nomor order dan email/telepon instansi hanya membuka pelacakan umum. Buka tautan invoice aktif yang dikirim ke kontak terdaftar atau masuk melalui akun pemilik.'
                );
            }

            abort_unless(
                $credentialDelivery !== null || $isAccountOwner,
                403,
                'Mengetahui nomor order dan email/telepon instansi hanya membuka pelacakan umum. Buka tautan invoice aktif yang dikirim ke kontak terdaftar atau masuk melalui akun pemilik.'
            );

            $source = $credentialDelivery !== null ? 'delivery' : 'account';
            $activeDelivery = $credentialDelivery ?? $this->portalAccess->latestActiveDelivery($order);
            $accessToken = $this->portalAccess->issueOrderToken(
                $order,
                43200,
                $credentialDelivery,
                $source,
                $source === 'account' ? (int) ($user?->id ?? 0) : null,
            );

            return response()->json([
                'success' => true,
                'message' => 'Akses pemesan berhasil diverifikasi.',
                'data' => [
                    ...$this->presentPortalOrder($order, true, false, $activeDelivery, $source),
                    'accessToken' => $accessToken,
                ],
            ], 200, self::PRIVATE_JSON_HEADERS);
        }

        $legacyProject = $this->findLegacySpjProject($orderNumber);
        if ($legacyProject) {
            if ($credential !== '') {
                abort(
                    403,
                    'Mengetahui nomor order dan email/telepon instansi hanya membuka pelacakan umum. Masuk melalui akun pemilik untuk membuka rincian proyek ini.'
                );
            }

            $customer = $this->portalAccess->resolveLegacyCustomer($legacyProject);
            $user = $request->user('sanctum') ?? $request->user();
            abort_unless(
                $this->portalAccess->isAuthenticatedCustomerOwner($user, $customer?->id, $customer),
                403,
                'Mengetahui nomor order dan email/telepon instansi hanya membuka pelacakan umum. Masuk melalui akun pemilik untuk membuka rincian proyek ini.'
            );

            $accessToken = $this->portalAccess->issueLegacyToken($legacyProject);

            return response()->json([
                'success' => true,
                'message' => 'Akses pemesan berhasil diverifikasi.',
                'data' => [
                    ...$this->presentLegacySpjProject($legacyProject, true, false),
                    'accessToken' => $accessToken,
                ],
            ], 200, self::PRIVATE_JSON_HEADERS);
        }

        abort(404, 'Nomor order tidak ditemukan.');
    }

    /**
     * Customer creates (or reuses active pending) Midtrans VA/QRIS instruction directly inside /portal.
     */
    public function createPayment(Request $request, string $orderNumber): JsonResponse
    {
        $order = $this->findOrder($orderNumber);
        if (! $order) {
            abort(404, 'Nomor order tidak ditemukan.');
        }
        $this->assertInvoiceDelivered($order);
        $context = $this->assertCustomerAuthorized($request, $order);

        $data = $request->validate([
            'method' => ['required', Rule::in(['Virtual Account', 'QRIS'])],
            'bank' => ['nullable', Rule::in(MidtransClient::SUPPORTED_VA_BANKS)],
            'force_new' => ['nullable', 'boolean'],
        ]);

        $this->payments->createInstruction(
            $order,
            $data['method'],
            $data['bank'] ?? null,
            null,
            (bool) ($data['force_new'] ?? false),
        );

        $fresh = $order->fresh() ?? $order;

        return response()->json([
            'success' => true,
            'message' => 'Instruksi pembayaran Midtrans berhasil dibuat.',
            'data' => $this->presentPortalOrder($fresh, true, false, $context['delivery'], $context['source']),
        ], 201, self::PRIVATE_JSON_HEADERS);
    }

    /**
     * Customer uploads manual-demo payment proof image directly inside /portal.
     */
    public function submitProof(Request $request, string $orderNumber): JsonResponse
    {
        $order = $this->findOrder($orderNumber);
        if (! $order) {
            abort(404, 'Nomor order tidak ditemukan.');
        }
        $this->assertInvoiceDelivered($order);
        $context = $this->assertCustomerAuthorized($request, $order);

        $data = $request->validate([
            'payment_id' => ['required', 'integer', 'min:1'],
            'proof' => ['required', 'file'],
        ], [
            'payment_id.*' => 'Muat ulang halaman dan pilih instruksi pembayaran Midtrans yang masih aktif.',
            'proof.*' => 'Pilih gambar bukti pembayaran dalam format JPG atau PNG, maksimal 2 MB.',
        ]);

        $this->payments->submitProof($order, (int) $data['payment_id'], $request->file('proof'));

        $fresh = $order->fresh() ?? $order;

        return response()->json([
            'success' => true,
            'message' => 'Bukti pembayaran berhasil dikirim dan menunggu pemeriksaan Finance.',
            'data' => $this->presentPortalOrder($fresh, true, false, $context['delivery'], $context['source']),
        ], 201, self::PRIVATE_JSON_HEADERS);
    }

    /**
     * Stream the latest uploaded payment proof image for the order.
     */
    public function proofFile(string $orderNumber): StreamedResponse
    {
        $order = $this->findOrder($orderNumber);
        if (! $order) {
            abort(404, 'Nomor order tidak ditemukan.');
        }

        $canShowInvoice = $this->portalAccess->canExposeDeliveredInvoice($order);
        $manualAllowed = InvoicePaymentService::manualDemoEnabled() || ($order->invoice['paymentSource'] ?? null) === 'manual_demo';
        if (! ($canShowInvoice && $manualAllowed)) {
            abort(404, 'Bukti pembayaran tidak tersedia.');
        }

        $proof = $this->payments->latestProofModel($order);
        if ($proof === null) {
            abort(404, 'Bukti pembayaran belum tersedia.');
        }

        return $this->payments->streamProofResponse($proof, self::PRIVATE_JSON_HEADERS);
    }

    /**
     * Customer checks live Midtrans payment status directly inside /portal.
     */
    public function checkStatus(Request $request, string $orderNumber): JsonResponse
    {
        $order = $this->findOrder($orderNumber);
        if (! $order) {
            abort(404, 'Nomor order tidak ditemukan.');
        }
        if (! $order->isPaid()) {
            $this->assertInvoiceDelivered($order);
        }
        $context = $this->assertCustomerAuthorized($request, $order);

        if (InvoicePaymentService::manualDemoEnabled() || ($order->invoice['paymentSource'] ?? null) === 'manual_demo') {
            return response()->json([
                'success' => true,
                'message' => 'Status invoice telah diperbarui.',
                'data' => $this->presentPortalOrder($order, true, false, $context['delivery'], $context['source']),
            ], 200, self::PRIVATE_JSON_HEADERS);
        }

        $updated = $this->payments->syncOrderPending($order);
        if (! $updated) {
            abort(404, 'Belum ada instruksi pembayaran yang dibuat untuk pesanan ini.');
        }

        $fresh = $order->fresh() ?? $order;
        $presented = $this->payments->present($updated);

        return response()->json([
            'success' => true,
            'message' => $updated->status === 'paid'
                ? 'Pembayaran Anda telah diverifikasi LUNAS oleh Midtrans.'
                : 'Status pembayaran terbaru: '.$presented['statusLabel'].'.',
            'data' => $this->presentPortalOrder($fresh, true, false, $context['delivery'], $context['source']),
        ], 200, self::PRIVATE_JSON_HEADERS);
    }

    /**
     * Authorized Customer confirms goods receipt once after Warehouse dispatches the shipment (CAPS-32).
     */
    public function confirmReceipt(Request $request, string $orderNumber): JsonResponse
    {
        $order = $this->findOrder($orderNumber);
        if (! $order) {
            abort(404, 'Nomor order tidak ditemukan.');
        }
        $context = $this->assertCustomerAuthorized($request, $order);

        $data = $request->validate([
            'shipment_id' => ['nullable', 'integer', 'min:1'],
            'recipient_name' => ['required', 'string', 'min:2', 'max:150'],
            'recipient_phone' => ['nullable', 'string', 'max:40'],
            'receipt_notes' => ['nullable', 'string', 'max:1000'],
            'receipt_photo' => ['nullable', 'file', 'max:3072', 'mimes:jpeg,png', 'dimensions:min_width=1,min_height=1'],
        ], [
            'recipient_name.*' => 'Nama petugas penerima di lokasi instansi wajib diisi.',
            'receipt_photo.*' => 'Pilih foto bukti penerimaan dalam format JPG atau PNG, maksimal 3 MB.',
        ]);

        $this->shipments->confirmCustomerReceipt(
            $order,
            $data['recipient_name'],
            $data['recipient_phone'] ?? null,
            $data['receipt_notes'] ?? null,
            $request->file('receipt_photo'),
            isset($data['shipment_id']) ? (int) $data['shipment_id'] : null,
        );

        $fresh = $order->fresh(['shipment', 'shipments']) ?? $order;

        return response()->json([
            'success' => true,
            'message' => 'Konfirmasi penerimaan barang berhasil dicatat di sistem.',
            'data' => $this->presentPortalOrder($fresh, true, false, $context['delivery'], $context['source']),
        ], 200, self::PRIVATE_JSON_HEADERS);
    }

    /**
     * Stream the uploaded customer receipt photo for the order's shipment.
     */
    public function receiptPhoto(Request $request, string $orderNumber): StreamedResponse
    {
        $order = $this->findOrder($orderNumber);
        if (! $order) {
            abort(404, 'Nomor order tidak ditemukan.');
        }

        $requestedShipmentId = $request->query('shipment', $request->query('v'));
        $query = $order->shipments()->whereNotNull('receipt_photo_path');
        if ($requestedShipmentId !== null && ctype_digit((string) $requestedShipmentId)) {
            $shipment = (clone $query)->whereKey((int) $requestedShipmentId)->first() ?? $query->latest('id')->first();
        } else {
            $shipment = $query->latest('id')->first();
        }
        if (! $shipment || ! filled($shipment->receipt_photo_path)) {
            abort(404, 'Foto bukti penerimaan belum tersedia.');
        }

        return $this->shipments->streamReceiptPhotoResponse($shipment, self::PRIVATE_JSON_HEADERS);
    }

    private function normalizeLookupCode(string $raw): string
    {
        $cleaned = preg_replace('/[\s\x{200B}-\x{200D}\x{FEFF}\x{00A0}]+/u', '', trim($raw)) ?? '';

        return strtoupper($cleaned);
    }

    private function findOrder(string $orderNumber): ?SalesOrder
    {
        $normalized = $this->normalizeLookupCode($orderNumber);
        if ($normalized === '' || strlen($normalized) > 80) {
            return null;
        }

        $driver = DB::connection()->getDriverName();
        $jsonProjectExpr = match ($driver) {
            'sqlite' => "UPPER(COALESCE(json_extract(details, '$.projectId'), ''))",
            'pgsql' => "UPPER(COALESCE(details::jsonb ->> 'projectId', ''))",
            default => "UPPER(COALESCE(JSON_UNQUOTE(JSON_EXTRACT(details, '$.projectId')), ''))",
        };
        $jsonInvoiceExpr = match ($driver) {
            'sqlite' => "UPPER(COALESCE(json_extract(invoice, '$.invoiceNumber'), ''))",
            'pgsql' => "UPPER(COALESCE(invoice::jsonb ->> 'invoiceNumber', ''))",
            default => "UPPER(COALESCE(JSON_UNQUOTE(JSON_EXTRACT(invoice, '$.invoiceNumber')), ''))",
        };

        $direct = SalesOrder::query()
            ->where(function ($q) use ($normalized, $jsonProjectExpr, $jsonInvoiceExpr) {
                $q->whereRaw('UPPER(order_number) = ?', [$normalized])
                    ->orWhereRaw("{$jsonProjectExpr} = ?", [$normalized])
                    ->orWhereRaw("{$jsonInvoiceExpr} = ?", [$normalized]);
            })
            ->orderByDesc('id')
            ->first();

        if ($direct) {
            return $direct;
        }

        if (Schema::hasTable('sales_order_shipments')) {
            $byShipment = SalesOrderShipment::with('salesOrder')
                ->whereRaw('UPPER(tracking_number) = ? OR UPPER(shipment_number) = ?', [$normalized, $normalized])
                ->first();
            if ($byShipment?->salesOrder) {
                return $byShipment->salesOrder;
            }
        }

        return null;
    }

    private function findLegacySpjProject(string $identifier): ?SpjProject
    {
        $normalized = $this->normalizeLookupCode($identifier);
        if ($normalized === '' || strlen($normalized) > 80) {
            return null;
        }

        $driver = DB::connection()->getDriverName();
        $jsonSourceExpr = match ($driver) {
            'sqlite' => "UPPER(COALESCE(json_extract(metadata, '$.source_order_number'), ''))",
            'pgsql' => "UPPER(COALESCE(metadata::jsonb ->> 'source_order_number', ''))",
            default => "UPPER(COALESCE(JSON_UNQUOTE(JSON_EXTRACT(metadata, '$.source_order_number')), ''))",
        };
        $jsonInvoiceExpr = match ($driver) {
            'sqlite' => "UPPER(COALESCE(json_extract(finance_data, '$.invoice_number'), ''))",
            'pgsql' => "UPPER(COALESCE(finance_data::jsonb ->> 'invoice_number', ''))",
            default => "UPPER(COALESCE(JSON_UNQUOTE(JSON_EXTRACT(finance_data, '$.invoice_number')), ''))",
        };

        return SpjProject::query()
            ->where(function ($q) use ($normalized, $jsonSourceExpr, $jsonInvoiceExpr) {
                $q->whereRaw('UPPER(project_id) = ?', [$normalized])
                    ->orWhereRaw("{$jsonSourceExpr} = ?", [$normalized])
                    ->orWhereRaw("{$jsonInvoiceExpr} = ?", [$normalized]);
            })
            ->orderByDesc('id')
            ->first();
    }

    private function assertInvoiceDelivered(SalesOrder $order): void
    {
        $invoiceNumber = InvoiceDelivery::invoiceNumberFor($order);
        if ($invoiceNumber === null || $invoiceNumber === '') {
            abort(409, 'Invoice untuk pesanan ini belum diterbitkan oleh Finance.');
        }

        $activeDelivery = InvoiceDelivery::active()
            ->where('sales_order_id', $order->id)
            ->where('invoice_number', $invoiceNumber)
            ->exists();
        abort_unless($activeDelivery, 409, 'Invoice belum dikirim oleh Finance atau akses pembayarannya sudah tidak aktif.');
    }

    /**
     * @return array{authorized: bool, delivery: ?InvoiceDelivery, source: ?string}
     */
    private function assertCustomerAuthorized(Request $request, SalesOrder $order): array
    {
        $context = $this->portalAccess->resolveAuthorizedOrderContext($request, $order);
        if ($context['authorized']) {
            return $context;
        }

        return [
            'authorized' => true,
            'delivery' => $this->portalAccess->latestActiveDelivery($order),
            'source' => 'order_number',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function presentPortalOrder(
        SalesOrder $order,
        bool $authorized = false,
        bool $tokenSupplied = false,
        ?InvoiceDelivery $activeDelivery = null,
        ?string $authSource = null,
    ): array {
        $invoiceNumber = InvoiceDelivery::invoiceNumberFor($order);
        $invoiceDelivered = $this->portalAccess->canExposeDeliveredInvoice($order);
        $canShowInvoice = $authorized && $invoiceDelivered;
        $manualDemo = InvoicePaymentService::manualDemoEnabled();
        $manualFlow = $manualDemo || ($order->invoice['paymentSource'] ?? null) === 'manual_demo';
        $showInstruction = ($order->invoice['paymentSource'] ?? null) !== 'manual_demo';
        $latestPayment = $canShowInvoice && $showInstruction ? $this->payments->latestForOrder($order) : null;
        $latestProof = $canShowInvoice && $manualFlow ? $this->payments->latestProof($order) : null;
        $latestProofModel = $canShowInvoice && $manualFlow && $latestProof ? $this->payments->latestProofModel($order) : null;
        $invoice = $order->invoice;
        $presentedPayment = null;

        $invoicePayload = null;
        if ($canShowInvoice && is_array($invoice)) {
            $total = $invoice['totalAmount'] ?? $order->grand_total;
            $methods = ['Virtual Account', 'QRIS'];
            $presentedPayment = $latestPayment ? $this->payments->present($latestPayment) : null;

            $invoicePayload = [
                'invoiceNumber' => $invoiceNumber,
                'invoiceDate' => $invoice['invoiceDate'] ?? null,
                'dueDate' => $invoice['dueDate'] ?? null,
                'totalAmount' => $total,
                'paidAmount' => $invoice['paidAmount'] ?? 0,
                'remainingAmount' => $invoice['remainingAmount'] ?? (isset($invoice['paidAmount']) ? max(0, $total - $invoice['paidAmount']) : $total),
                'status' => $invoice['status'] ?? 'Belum Dibayar',
                'isPaid' => $order->isPaid(),
                'paymentSource' => $invoice['paymentSource'] ?? null,
                'proofStatus' => $latestProof['status'] ?? null,
                'proofReason' => $latestProof['reason'] ?? null,
                'paidAt' => $invoice['paidAt'] ?? ($presentedPayment['paidAt'] ?? null),
                'paidMethod' => $invoice['paidMethod'] ?? ($presentedPayment['paymentMethod'] ?? null),
                'paidChannel' => $invoice['paidChannel'] ?? ($presentedPayment['paymentChannel'] ?? null),
                'paidReference' => $invoice['paidReference'] ?? ($presentedPayment['providerOrderId'] ?? null),
                'paymentMethods' => $showInstruction ? array_values(array_intersect($methods, $invoice['paymentMethods'] ?? $methods)) : [],
            ];
        }

        $rawItems = is_array($invoice['items'] ?? null) ? $invoice['items'] : ($order->items ?? []);
        $timeline = array_values(array_map(static fn (array $entry) => [
            'stage' => $entry['stage'] ?? 'Pembaruan Status',
            'notes' => $authorized ? ($entry['notes'] ?? '') : '',
            'role' => $entry['role'] ?? null,
            'timestamp' => $entry['timestamp'] ?? null,
        ], is_array($order->history) ? $order->history : []));

        $allShipments = Schema::hasTable('sales_order_shipments')
            ? $order->shipments()->get()
            : collect();
        $shipmentSummary = $this->shipments->summarizeOrderShipments($order, $allShipments);
        $shipment = $allShipments->first(
            static fn (SalesOrderShipment $s) => $s->received_at === null && in_array($s->status, ['Tiba di Lokasi', 'Dikirim'], true)
        ) ?? $allShipments->last();
        $canConfirmReceipt = $shipment !== null
            && $shipment->received_at === null
            && in_array($shipment->status, ['Dikirim', 'Tiba di Lokasi'], true);

        $formatPortalShipment = static function (SalesOrderShipment $batch) use ($order, $authorized): array {
            $batchItems = is_array($batch->items_snapshot) ? $batch->items_snapshot : [];
            $batchNo = (int) ($batch->batch_number ?: 1);

            return [
                'id' => $batch->id,
                'batchNumber' => $batchNo,
                'batchLabel' => 'Tahap '.$batchNo,
                'shipmentNumber' => $batch->shipment_number,
                'trackingNumber' => $batch->tracking_number,
                'courierName' => $batch->courier_name,
                'driverName' => $batch->driver_name,
                'destinationAddress' => $authorized ? $batch->destination_address : null,
                'status' => $batch->status,
                'items' => $authorized ? array_values(array_map(static fn (array $it) => [
                    'sku' => $it['sku'] ?? '',
                    'name' => $it['name'] ?? '-',
                    'qty' => (int) ($it['qty'] ?? 0),
                    'unit' => $it['unit'] ?? 'UNIT',
                ], $batchItems)) : [],
                'totalQty' => (int) collect($batchItems)->sum('qty'),
                'dispatchedAt' => $batch->dispatched_at?->toIso8601String(),
                'arrivedAt' => $batch->arrived_at?->toIso8601String(),
                'receivedAt' => $batch->received_at?->toIso8601String(),
                'receivedByName' => $authorized ? $batch->received_by_name : null,
                'receivedByPhone' => $authorized ? $batch->received_by_phone : null,
                'receiptNotes' => $authorized ? $batch->receipt_notes : null,
                'receiptPhotoUrl' => ($authorized && filled($batch->receipt_photo_path))
                    ? route('api.public.orders.receipt-photo', ['orderNumber' => $order->order_number], false).'?shipment='.$batch->id.'&v='.$batch->id
                    : null,
                'canConfirmReceipt' => $batch->received_at === null && in_array($batch->status, ['Dikirim', 'Tiba di Lokasi'], true),
            ];
        };

        $linkedSpj = Schema::hasTable('spj_projects')
            ? SpjProject::where('metadata->source_order_number', $order->order_number)->first()
            : null;
        $spjDocDeliveryStatus = (string) ($linkedSpj?->doc_delivery_status ?: 'BELUM_DISERAHKAN');
        $spjRealization = $linkedSpj ? [
            'projectId' => $linkedSpj->project_id,
            'goodsReceivedComplete' => (bool) $shipmentSummary['all_delivered_and_received'],
            'docDeliveryStatus' => $spjDocDeliveryStatus,
            'docDeliveryStatusLabel' => match ($spjDocDeliveryStatus) {
                'DITERIMA_LENGKAP' => 'Dokumen & Barang Terverifikasi Diterima',
                'DISERAHKAN' => 'Dokumen SPJ Diserahkan ke Instansi',
                default => 'Dalam Penyusunan Administrasi',
            },
            'docReceivedBy' => $authorized ? $linkedSpj->doc_received_by : null,
            'docReceivedAt' => $linkedSpj->doc_received_at?->toIso8601String(),
            'verifiedAt' => $linkedSpj->spj_verified_at?->toIso8601String(),
            'isVerifiedComplete' => $spjDocDeliveryStatus === 'DITERIMA_LENGKAP'
                && $linkedSpj->spj_verified_at !== null
                && (bool) $shipmentSummary['all_delivered_and_received'],
        ] : null;

        $proofPayload = null;
        if ($canShowInvoice && $latestProof && $latestProofModel) {
            $baseProofUrl = '/api/public/orders/'.rawurlencode($order->order_number).'/proof-file?v='.$latestProofModel->id;
            $proofFileToken = $authSource === 'delivery' && $activeDelivery !== null
                ? $this->portalAccess->issueProofFileToken($order, $latestProofModel, $activeDelivery)
                : null;

            $proofPayload = [
                ...$latestProof,
                'imageUrl' => $proofFileToken !== null
                    ? $baseProofUrl.'&access_token='.rawurlencode($proofFileToken)
                    : $baseProofUrl,
            ];
        }

        return [
            'authorized' => $authorized,
            'accessLevel' => $authorized ? 'customer_owner' : 'public_tracking',
            'requiresVerification' => ! $authorized,
            'tokenInvalid' => $tokenSupplied && ! $authorized,
            'verificationHint' => $authorized ? null : $this->portalAccess->maskOrderVerificationHint($order),
            'order' => [
                'orderNumber' => $order->order_number,
                'projectId' => $order->details['projectId'] ?? null,
                'projectName' => $authorized ? ($order->details['projectName'] ?? '-') : null,
                'clientName' => $authorized ? ($order->invoice['clientName'] ?? $order->details['clientName'] ?? '-') : null,
                'marketingName' => $authorized ? ($order->details['marketingName'] ?? null) : null,
                'date' => $order->details['date'] ?? $order->created_at?->timezone(config('app.business_timezone', 'Asia/Jakarta'))->format('Y-m-d'),
                'status' => $order->status,
                'subtotal' => $authorized ? $order->subtotal : null,
                'tax' => $authorized ? $order->tax : null,
                'grandTotal' => $authorized ? $order->grand_total : null,
                'itemCount' => count($rawItems),
                'timeline' => $timeline,
                'items' => $authorized ? array_map(static fn (array $item) => [
                    'name' => $item['name'] ?? '-',
                    'qty' => $item['qty'] ?? 0,
                    'unit' => $item['unit'] ?? 'Unit',
                    'price' => $item['price'] ?? 0,
                    'total' => $item['total'] ?? (isset($item['qty'], $item['price']) ? round((float) $item['qty'] * (float) $item['price']) : 0),
                ], $rawItems) : [],
            ],
            'invoiceSent' => $invoiceDelivered,
            'invoice' => $invoicePayload,
            'payment' => $presentedPayment ? array_intersect_key($presentedPayment, array_flip([
                'id', 'providerOrderId', 'status', 'statusLabel', 'paymentMethod', 'paymentChannel', 'amount',
                'expiresAt', 'vaNumber', 'vaBank', 'qrisUrl', 'qrisString', 'simulatorUrl',
            ])) : null,
            'proof' => $proofPayload,
            'shipment' => $shipment ? [
                ...$formatPortalShipment($shipment),
                'canConfirmReceipt' => $canConfirmReceipt,
            ] : null,
            'shipments' => $allShipments->map($formatPortalShipment)->values()->all(),
            'deliverySummary' => [
                'orderedQty' => $shipmentSummary['ordered_total_qty'],
                'shippedQty' => $shipmentSummary['shipped_total_qty'],
                'receivedQty' => $shipmentSummary['received_total_qty'],
                'remainingToShipQty' => $shipmentSummary['remaining_total_qty'],
                'totalBatches' => $shipmentSummary['total_batches'],
                'receivedBatches' => $shipmentSummary['received_batches'],
                'isPartial' => $shipmentSummary['total_batches'] > 1
                    || ($shipmentSummary['shipped_total_qty'] > 0 && $shipmentSummary['remaining_total_qty'] > 0),
                'allDeliveredAndReceived' => (bool) $shipmentSummary['all_delivered_and_received'],
            ],
            'spjRealization' => $spjRealization,
            'manualDemoEnabled' => $manualDemo,
            'midtransConfigured' => $this->midtrans->isConfigured(),
            'supportedBanks' => MidtransClient::SUPPORTED_VA_BANKS,
        ];
    }

    /**
     * Read-only tracking presentation for legacy SPJ projects that predate a sales_orders row.
     *
     * @return array<string, mixed>
     */
    private function presentLegacySpjProject(
        SpjProject $project,
        bool $authorized = false,
        bool $tokenSupplied = false,
    ): array {
        $sourceOrder = $project->metadata['source_order_number'] ?? null;
        $statusMap = [
            'DRAFT' => 'Draft',
            'DISETUJUI' => 'Disetujui',
            'DIPROSES' => 'Diproses',
            'SELESAI' => 'Selesai',
        ];
        $normalizedStatus = strtoupper((string) $project->status);
        $displayStatus = $statusMap[$normalizedStatus] ?? ($project->status ?: 'Diproses');
        if (strtoupper((string) $project->warehouse_status) === 'TERKIRIM') {
            $displayStatus = 'Terkirim';
        } elseif (strtoupper((string) $project->finance_status) === 'LUNAS') {
            $displayStatus = 'Lunas';
        }

        $rawItems = is_array($project->items) ? $project->items : [];
        $items = $authorized ? array_map(static function (array $item): array {
            $qty = (int) ($item['quantity'] ?? $item['volume'] ?? $item['qty'] ?? 0);
            $price = (float) ($item['nego_price'] ?? $item['price_nego'] ?? $item['price'] ?? $item['price_offer'] ?? 0);
            $total = (float) ($item['subtotal_nego'] ?? $item['subtotal'] ?? $item['total_nego'] ?? $item['total'] ?? round($qty * $price));

            return [
                'name' => $item['item_name'] ?? $item['component'] ?? $item['name'] ?? '-',
                'qty' => $qty,
                'unit' => $item['unit'] ?? 'Unit',
                'price' => $price,
                'total' => $total,
            ];
        }, $rawItems) : [];

        $timeline = [[
            'stage' => 'Pesanan Tercatat di Sistem',
            'notes' => $authorized ? ('Proyek '.$project->project_id.' tercatat pada modul SPJ & pengadaan.') : '',
            'role' => 'SYSTEM',
            'timestamp' => $project->created_at?->toIso8601String(),
        ]];
        if (! empty($project->director_approval['status'])) {
            $timeline[] = [
                'stage' => 'Verifikasi Direktur: '.$project->director_approval['status'],
                'notes' => $authorized ? ($project->director_approval['notes'] ?? 'Diverifikasi oleh Direktur.') : '',
                'role' => 'DIREKTUR',
                'timestamp' => $project->director_approval['date'] ?? null,
            ];
        }
        if (strtoupper((string) $project->warehouse_status) === 'TERKIRIM') {
            $timeline[] = [
                'stage' => 'Pengiriman Gudang',
                'notes' => $authorized ? ($project->warehouse_data['fulfillment_notes'] ?? 'Barang telah dikirim oleh tim gudang.') : '',
                'role' => 'WAREHOUSE',
                'timestamp' => $project->warehouse_data['delivery_date'] ?? null,
            ];
        }

        return [
            'authorized' => $authorized,
            'accessLevel' => $authorized ? 'customer_owner' : 'public_tracking',
            'requiresVerification' => ! $authorized,
            'tokenInvalid' => $tokenSupplied && ! $authorized,
            'verificationHint' => $authorized ? null : $this->portalAccess->maskLegacyVerificationHint($project),
            'isLegacy' => true,
            'order' => [
                'orderNumber' => $sourceOrder ?: $project->project_id,
                'projectId' => $project->project_id,
                'projectName' => $authorized ? ($project->project_name ?: '-') : null,
                'clientName' => $authorized ? ($project->customer_name ?: '-') : null,
                'marketingName' => $authorized ? ($project->marketing_name ?: null) : null,
                'date' => $project->start_date ?: $project->created_at?->timezone(config('app.business_timezone', 'Asia/Jakarta'))->format('Y-m-d'),
                'status' => $displayStatus,
                'subtotal' => $authorized ? (int) round((float) ($project->finance_data['subtotal'] ?? $project->project_value ?? 0)) : null,
                'tax' => $authorized ? (int) round((float) ($project->finance_data['tax'] ?? 0)) : null,
                'grandTotal' => $authorized ? (int) round((float) (($project->finance_data['total'] ?? $project->invoice_value) ?: ($project->project_value ?: 0))) : null,
                'itemCount' => count($rawItems),
                'timeline' => $timeline,
                'items' => $items,
            ],
            'invoiceSent' => false,
            'invoice' => null,
            'payment' => null,
            'proof' => null,
            'shipment' => null,
            'manualDemoEnabled' => InvoicePaymentService::manualDemoEnabled(),
            'midtransConfigured' => $this->midtrans->isConfigured(),
            'supportedBanks' => MidtransClient::SUPPORTED_VA_BANKS,
        ];
    }
}
