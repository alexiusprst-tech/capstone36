<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\InvoicePayment;
use App\Models\InvoicePaymentProof;
use App\Models\SalesOrder;
use App\Services\InvoicePaymentService;
use App\Services\MidtransClient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PaymentController extends Controller
{
    public function __construct(
        private InvoicePaymentService $payments,
        private MidtransClient $midtrans,
    ) {}

    /**
     * List Midtrans payment attempts & verified payments (CAPS-29 / CAPS-33).
     */
    public function index(Request $request): JsonResponse
    {
        // Auto-expire overdue pending attempts before listing.
        InvoicePayment::where('status', 'pending')
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', now())
            ->update(['status' => 'expired']);

        $status = strtolower((string) $request->query('status', ''));
        $search = trim((string) $request->query('search', ''));

        $query = InvoicePayment::with('order:id,order_number,details,invoice,status')->latest('id');
        if ($status === 'failed') {
            $query->whereIn('status', ['failed', 'cancelled']);
        } elseif (in_array($status, ['paid', 'pending', 'expired', 'cancelled'], true)) {
            $query->where('status', $status);
        }
        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('invoice_number', 'like', "%{$search}%")
                    ->orWhere('provider_order_id', 'like', "%{$search}%")
                    ->orWhere('va_number', 'like', "%{$search}%")
                    ->orWhereHas('order', fn ($oq) => $oq->where('order_number', 'like', "%{$search}%"));
            });
        }

        if (strtoupper((string) $request->user()->role) === 'FINANCE') {
            $query->addSelect(['proof_status' => InvoicePaymentProof::select('status')
                ->whereColumn('invoice_payment_id', 'invoice_payments.id')->latest('id')->limit(1)]);
        }
        $rows = $query->limit(200)->get()->map(fn (InvoicePayment $p) => [
            ...$this->payments->present($p), 'proofStatus' => $p->proof_status,
        ])->values();

        $all = InvoicePayment::select(['status', 'amount'])->get();

        return response()->json([
            'success' => true,
            'data' => $rows,
            'meta' => [
                'manualDemoEnabled' => $this->payments->manualDemoEnabled(),
                'midtransConfigured' => $this->midtrans->isConfigured(),
                'midtransEnvironment' => config('services.midtrans.is_production') ? 'production' : 'sandbox',
                'totalPaidAmount' => (int) $all->where('status', 'paid')->sum('amount'),
                'counts' => [
                    'all' => $all->count(),
                    'paid' => $all->where('status', 'paid')->count(),
                    'pending' => $all->where('status', 'pending')->count(),
                    'expired' => $all->where('status', 'expired')->count(),
                    'failed' => $all->whereIn('status', ['failed', 'cancelled'])->count(),
                ],
            ],
        ]);
    }

    /**
     * List payment attempts for a specific sales order.
     */
    public function forOrder(Request $request, SalesOrder $order): JsonResponse
    {
        $latest = $this->payments->latestForOrder($order);
        $attempts = InvoicePayment::where('sales_order_id', $order->id)
            ->latest('id')
            ->get()
            ->map(fn (InvoicePayment $p) => $this->payments->present($p))
            ->values();

        return response()->json([
            'success' => true,
            'data' => [
                'latest' => $latest ? $this->payments->present($latest) : null,
                'attempts' => $attempts,
                'proof' => strtoupper((string) $request->user()->role) === 'FINANCE' ? $this->payments->latestProof($order) : null,
                'isPaid' => $order->isPaid(),
                'manualDemoEnabled' => $this->payments->manualDemoEnabled(),
            ],
        ]);
    }

    /**
     * Finance creates or re-issues a Midtrans VA/QRIS instruction for an unpaid invoice (CAPS-28 / CAPS-33).
     */
    public function createInstruction(Request $request, SalesOrder $order): JsonResponse
    {
        $data = $request->validate([
            'method' => ['required', Rule::in(['Virtual Account', 'QRIS', 'va', 'qris'])],
            'bank' => ['nullable', Rule::in(MidtransClient::SUPPORTED_VA_BANKS)],
            'force_new' => ['sometimes', 'boolean'],
        ]);

        $payment = $this->payments->createInstruction(
            $order,
            $data['method'],
            $data['bank'] ?? null,
            $request->user()->id,
            (bool) ($data['force_new'] ?? false),
        );

        return response()->json([
            'success' => true,
            'message' => 'Instruksi pembayaran Midtrans berhasil disiapkan.',
            'data' => $this->payments->present($payment),
        ], 201);
    }

    public function manualSettlement(Request $request, SalesOrder $order): JsonResponse
    {
        abort_unless($this->payments->manualDemoEnabled(), 403, 'Pelunasan manual demo tidak aktif.');
        $data = $request->validate([
            'invoiceNumber' => ['required', 'string', 'max:100'],
            'amount' => ['required', 'integer', 'min:1'],
            'proofId' => ['required', 'integer', 'min:1'],
        ]);
        $payment = $this->payments->settleManually($order, $request->user(), $data['invoiceNumber'], (int) $data['amount'], (int) $data['proofId']);

        return response()->json([
            'success' => true, 'data' => $this->payments->present($payment),
            'message' => 'Invoice tercatat lunas secara manual untuk demo.',
        ]);
    }

    public function proofFile(SalesOrder $order, InvoicePaymentProof $proof): StreamedResponse
    {
        abort_unless($proof->payment()->where('sales_order_id', $order->id)->exists(), 404);

        return $this->payments->streamProofResponse($proof);
    }

    public function rejectProof(Request $request, SalesOrder $order, InvoicePaymentProof $proof): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);
        $rejected = $this->payments->rejectProof($order, $proof, $request->user(), $data['reason']);

        return response()->json(['success' => true, 'data' => $rejected->summary(), 'message' => 'Bukti dikembalikan kepada Customer.']);
    }

    /**
     * Finance triggers live status verification against Midtrans API (CAPS-31).
     */
    public function sync(InvoicePayment $payment): JsonResponse
    {
        $updated = $this->payments->syncStatus($payment);

        return response()->json([
            'success' => true,
            'message' => $updated->status === 'paid'
                ? 'Pembayaran terverifikasi LUNAS dari Midtrans.'
                : 'Status pembayaran berhasil disinkronkan dari Midtrans.',
            'data' => $this->payments->present($updated),
        ]);
    }

    /**
     * Finance retries sending the payment confirmation email when initial post-commit send failed (TC31 / CAPS-29).
     */
    public function resendConfirmation(InvoicePayment $payment): JsonResponse
    {
        $result = $this->payments->resendConfirmation($payment);

        return response()->json([
            'success' => true,
            'message' => $result['message'],
            'data' => $this->payments->present($result['payment']),
        ]);
    }

    /**
     * Public Midtrans HTTP notification webhook endpoint (signature-verified — CAPS-31).
     */
    public function midtransWebhook(Request $request): JsonResponse
    {
        $result = $this->payments->handleWebhook($request->all());

        return response()->json([
            'success' => $result['http_status'] < 400,
            'decision' => $result['decision'],
            'message' => $result['message'],
        ], $result['http_status']);
    }
}
