<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\FiltersMidtransPayments;
use App\Http\Controllers\Controller;
use App\Models\PurchasePayment;
use App\Models\PurchasePaymentProof;
use App\Models\PurchaseTransaction;
use App\Models\Supplier;
use App\Services\MidtransClient;
use App\Services\PurchasePaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PurchasePaymentController extends Controller
{
    use FiltersMidtransPayments;

    public function __construct(
        private PurchasePaymentService $payments,
        private MidtransClient $midtrans,
    ) {}

    /**
     * Supplier submits an official invoice for a confirmed Purchase Order so Finance can pay it via Midtrans.
     */
    public function sendInvoice(Request $request, PurchaseTransaction $purchase): JsonResponse
    {
        $this->assertSupplierOwnsPurchase($request, $purchase);

        $data = $request->validate([
            'invoice_number' => ['required', 'string', 'max:100'],
            'invoice_date' => ['required', 'date_format:Y-m-d'],
            'due_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:invoice_date'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $updated = $this->payments->sendSupplierInvoice(
            $purchase,
            $data,
            $request->user()->id,
            $request->user()->name,
        );

        return response()->json([
            'success' => true,
            'message' => 'Invoice tagihan PO berhasil dikirim ke Finance untuk diproses pembayarannya.',
            'data' => $updated,
        ]);
    }

    /**
     * List all Midtrans supplier PO payment attempts & verified payments (INTERNAL + scoped SUPPLIER).
     */
    public function index(Request $request): JsonResponse
    {
        $now = now();
        $status = strtolower((string) $request->query('status', ''));
        $search = trim((string) $request->query('search', ''));
        $role = strtoupper((string) $request->user()->role);
        $canViewPaymentTokens = in_array($role, ['FINANCE', 'SUPPLIER'], true);

        $base = PurchasePayment::query();
        if ($role === 'SUPPLIER') {
            $supplier = $this->resolveSupplier($request);
            if (! $supplier) {
                $base->whereRaw('1 = 0');
            } else {
                $base->where(function ($q) use ($supplier) {
                    $q->where('supplier_id', $supplier->id)
                        ->orWhereHas('purchase', fn ($pq) => $pq->where('supplier_id', $supplier->id)
                            ->orWhere(fn ($legacy) => $legacy->whereNull('supplier_id')->where('default_supplier', $supplier->name)));
                });
            }
        }

        $query = (clone $base)
            ->with(['purchase:id,purchase_code,default_supplier,project_name,status,payment_status,total_price', 'proofs.reviewer:id,name'])
            ->latest('id');

        if (in_array($role, ['FINANCE', 'SUPPLIER', 'DIREKTUR'], true)) {
            $query->select('purchase_payments.*')->addSelect([
                'proof_status' => PurchasePaymentProof::select('status')
                    ->whereColumn('purchase_payment_id', 'purchase_payments.id')
                    ->latest('id')
                    ->limit(1),
            ]);
        }

        $this->applyEffectivePaymentStatusFilter($query, $status, $now);
        if ($search !== '') {
            $like = DB::connection()->getDriverName() === 'pgsql' ? 'ilike' : 'like';
            $query->where(function ($q) use ($search, $like) {
                $q->where('purchase_code', $like, "%{$search}%")
                    ->orWhere('supplier_invoice_number', $like, "%{$search}%")
                    ->orWhere('provider_order_id', $like, "%{$search}%")
                    ->orWhere('va_number', $like, "%{$search}%")
                    ->orWhereHas('purchase', fn ($pq) => $pq->where('default_supplier', $like, "%{$search}%"));
            });
        }

        $rows = $query->limit(200)->get()->map(fn (PurchasePayment $p) => [
            ...$this->presentForRole($p, $canViewPaymentTokens),
            'proofStatus' => $p->proof_status ?? null,
        ])->values();

        return response()->json([
            'success' => true,
            'data' => $rows,
            'meta' => $this->buildPaymentListMeta(
                $base,
                $now,
                $this->payments->manualDemoEnabled(),
                $this->midtrans,
            ),
        ]);
    }

    /**
     * Get payment attempts, proof summary & latest instruction for a specific Purchase Order.
     */
    public function forPurchase(Request $request, PurchaseTransaction $purchase): JsonResponse
    {
        $role = strtoupper((string) $request->user()->role);
        if ($role === 'SUPPLIER') {
            $this->assertSupplierOwnsPurchase($request, $purchase);
        }
        $canViewPaymentTokens = in_array($role, ['FINANCE', 'SUPPLIER'], true);

        $latest = $this->payments->latestForPurchase($purchase);
        $attempts = PurchasePayment::where('purchase_transaction_id', $purchase->id)
            ->with('proofs.reviewer:id,name')
            ->latest('id')
            ->get()
            ->map(fn (PurchasePayment $p) => $this->presentForRole($p, $canViewPaymentTokens))
            ->values();

        $canSeeProof = in_array($role, ['FINANCE', 'SUPPLIER', 'DIREKTUR'], true);

        return response()->json([
            'success' => true,
            'data' => [
                'latest' => $latest ? $this->presentForRole($latest, $canViewPaymentTokens) : null,
                'attempts' => $attempts,
                'proof' => $canSeeProof ? $this->payments->latestProof($purchase) : null,
                'isPaid' => $purchase->isPaid(),
                'paymentStatus' => $purchase->payment_status ?: ($purchase->supplier_invoice_sent_at ? 'UNPAID' : 'UNINVOICED'),
                'supplierInvoice' => $purchase->toArray()['supplier_invoice'] ?? null,
                'manualDemoEnabled' => $this->payments->manualDemoEnabled(),
                'midtransConfigured' => $this->midtrans->isConfigured(),
            ],
        ]);
    }

    /**
     * Finance creates (or reuses active pending) Midtrans VA/QRIS instruction to pay Supplier PO invoice.
     */
    public function createInstruction(Request $request, PurchaseTransaction $purchase): JsonResponse
    {
        $data = $request->validate([
            'method' => ['required', 'in:Virtual Account,QRIS,va,qris'],
            'bank' => ['nullable', 'in:bca,bni,bri,permata'],
            'force_new' => ['sometimes', 'boolean'],
        ]);

        $payment = $this->payments->createInstruction(
            $purchase,
            $data['method'],
            $data['bank'] ?? null,
            $request->user()->id,
            (bool) ($data['force_new'] ?? false),
        );

        return response()->json([
            'success' => true,
            'message' => 'Instruksi pembayaran PO ke Supplier berhasil disiapkan.',
            'data' => $this->payments->present($payment),
            'purchase' => $purchase->fresh('receipts.lines'),
        ], 201);
    }

    /**
     * Finance uploads payment proof (JPG/PNG <= 2 MB) for an active PO payment instruction.
     */
    public function submitProof(Request $request, PurchaseTransaction $purchase): JsonResponse
    {
        $data = $request->validate([
            'payment_id' => ['required', 'integer', 'min:1'],
        ]);
        $file = $request->file('proof');
        abort_unless($file !== null, 422, 'Pilih gambar bukti pembayaran (JPG atau PNG, maksimal 2 MB).');

        $proof = $this->payments->submitProof($purchase, (int) $data['payment_id'], $file, $request->user());

        $freshPurchase = $purchase->fresh('receipts.lines');
        $freshPurchase?->setAttribute('proof_status', $proof->status);

        return response()->json([
            'success' => true,
            'message' => 'Bukti pembayaran berhasil dikirim dan menunggu pemeriksaan Supplier.',
            'data' => [
                'proof' => $proof->summary(),
                'purchase' => $freshPurchase,
            ],
        ], 201);
    }

    /**
     * Stream private proof file to authorized internal roles or the owning Supplier.
     */
    public function proofFile(Request $request, PurchaseTransaction $purchase, PurchasePaymentProof $proof): StreamedResponse
    {
        if (strtoupper((string) $request->user()->role) === 'SUPPLIER') {
            $this->assertSupplierOwnsPurchase($request, $purchase);
        }

        abort_unless($proof->payment()->where('purchase_transaction_id', $purchase->id)->exists(), 404);

        return $this->payments->streamProofResponse($proof);
    }

    /**
     * Owning Supplier approves Finance's payment proof and marks the PO invoice as PAID.
     */
    public function approveProof(Request $request, PurchaseTransaction $purchase, PurchasePaymentProof $proof): JsonResponse
    {
        $this->assertSupplierOwnsPurchase($request, $purchase);
        abort_unless($proof->payment()->where('purchase_transaction_id', $purchase->id)->exists(), 404);

        $data = $request->validate([
            'invoiceNumber' => ['required', 'string', 'max:100'],
            'amount' => ['required', 'integer', 'min:1'],
        ]);

        $payment = $this->payments->approveProof(
            $purchase,
            $proof,
            $request->user(),
            $data['invoiceNumber'],
            (int) $data['amount'],
        );

        $freshPurchase = $purchase->fresh('receipts.lines');
        $freshPurchase?->setAttribute('proof_status', 'approved');

        return response()->json([
            'success' => true,
            'message' => 'Bukti pembayaran Finance disetujui dan tagihan PO tercatat LUNAS.',
            'data' => $this->payments->present($payment),
            'purchase' => $freshPurchase,
        ]);
    }

    /**
     * Owning Supplier rejects Finance's payment proof so Finance can upload a replacement.
     */
    public function rejectProof(Request $request, PurchaseTransaction $purchase, PurchasePaymentProof $proof): JsonResponse
    {
        $this->assertSupplierOwnsPurchase($request, $purchase);
        abort_unless($proof->payment()->where('purchase_transaction_id', $purchase->id)->exists(), 404);

        $data = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
        ]);

        $rejected = $this->payments->rejectProof($purchase, $proof, $request->user(), trim($data['reason']));

        $freshPurchase = $purchase->fresh('receipts.lines');
        $freshPurchase?->setAttribute('proof_status', $rejected->status);

        return response()->json([
            'success' => true,
            'message' => 'Bukti pembayaran dikembalikan kepada Finance untuk diperbaiki.',
            'data' => $rejected->summary(),
            'purchase' => $freshPurchase,
        ]);
    }

    /**
     * Finance syncs a single PurchasePayment attempt against Midtrans Status API.
     */
    public function sync(PurchasePayment $purchasePayment): JsonResponse
    {
        $updated = $this->payments->syncStatus($purchasePayment);

        return response()->json([
            'success' => true,
            'message' => $updated->status === 'paid'
                ? 'Pembayaran PO ke Supplier terverifikasi LUNAS dari Midtrans.'
                : 'Status pembayaran PO berhasil disinkronkan dari Midtrans.',
            'data' => $this->payments->present($updated),
            'purchase' => $updated->purchase()->with('receipts.lines')->first(),
        ]);
    }

    /**
     * Finance checks all active pending payment attempts for a Purchase Order against Midtrans.
     */
    public function checkStatus(PurchaseTransaction $purchase): JsonResponse
    {
        $updated = $this->payments->syncPurchasePending($purchase);
        abort_unless($updated, 404, 'Belum ada instruksi pembayaran yang dibuat untuk PO ini.');

        return response()->json([
            'success' => true,
            'message' => $updated->status === 'paid'
                ? 'Pembayaran PO ke Supplier terverifikasi LUNAS oleh Midtrans.'
                : 'Status pembayaran terbaru: '.$this->payments->present($updated)['statusLabel'].'.',
            'data' => $this->payments->present($updated),
            'purchase' => $purchase->fresh('receipts.lines'),
        ]);
    }

    private function resolveSupplier(Request $request): ?Supplier
    {
        return Supplier::resolveForUser($request->user());
    }

    private function assertSupplierOwnsPurchase(Request $request, PurchaseTransaction $purchase): void
    {
        $supplier = $this->resolveSupplier($request);
        abort_unless(
            $supplier && $supplier->ownsPurchase($purchase),
            403,
            'PO ini bukan milik Supplier Anda.'
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function presentForRole(PurchasePayment $payment, bool $canViewPaymentTokens): array
    {
        $presented = $this->payments->present($payment);
        if (! $canViewPaymentTokens && ($presented['status'] ?? null) === 'pending') {
            $presented['vaNumber'] = null;
            $presented['qrisUrl'] = null;
            $presented['qrisString'] = null;
            $presented['simulatorUrl'] = null;
        }

        return $presented;
    }
}
