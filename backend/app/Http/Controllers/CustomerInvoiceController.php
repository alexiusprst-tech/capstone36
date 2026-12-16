<?php

namespace App\Http\Controllers;

use App\Models\InvoiceDelivery;
use App\Models\SalesOrder;
use App\Services\CustomerPortalAccessService;
use App\Services\InvoiceEmailSender;
use App\Services\InvoicePaymentService;
use App\Services\MidtransClient;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class CustomerInvoiceController extends Controller
{
    private const HEADERS = [
        'Cache-Control' => 'private, no-store',
        'Referrer-Policy' => 'no-referrer',
        'X-Robots-Tag' => 'noindex, nofollow',
    ];

    public function __construct(
        private InvoicePaymentService $payments,
        private MidtransClient $midtrans,
        private CustomerPortalAccessService $portalAccess,
    ) {}

    public function __invoke(Request $request, string $token): Response
    {
        $resolved = $this->resolveActiveOrder($token);
        if (! $resolved) {
            return response('Tautan invoice tidak tersedia.', 404, self::HEADERS);
        }

        $order = $resolved['order'];
        if ($request->hasSession()) {
            $request->session()->put('customer_invoice_tokens.'.$order->id, strtolower($token));
        }
        $latestPayment = $this->payments->latestForOrder($order);
        $manualFlow = InvoicePaymentService::manualDemoEnabled() || ($order->invoice['paymentSource'] ?? null) === 'manual_demo';
        $cookieValue = $this->portalAccess->buildOrderDeliveryCookieValue($request, $order, $token);

        return response()->view('invoice.customer', [
            'token' => $token,
            'invoice' => $this->invoiceData($order, $latestPayment ? $this->payments->present($latestPayment) : null),
            'manualDemoEnabled' => InvoicePaymentService::manualDemoEnabled(),
            'proof' => $manualFlow ? $this->payments->latestProof($order) : null,
            'midtransConfigured' => $this->midtrans->isConfigured(),
            'supportedBanks' => MidtransClient::SUPPORTED_VA_BANKS,
            'notice' => $request->query('notice'),
            'errorNotice' => $request->query('error'),
        ], 200, self::HEADERS)->cookie(
            CustomerPortalAccessService::PORTAL_COOKIE_NAME,
            $cookieValue,
            60 * 24,
            '/',
            null,
            $request->isSecure(),
            true,
            false,
            'Lax',
        );
    }

    public function createPayment(Request $request, string $token): Response|RedirectResponse
    {
        $resolved = $this->resolveActiveOrder($token);
        if (! $resolved) {
            return response('Tautan invoice tidak tersedia.', 404, self::HEADERS);
        }

        $data = $request->validate([
            'method' => ['required', Rule::in(['Virtual Account', 'QRIS'])],
            'bank' => ['nullable', Rule::in(MidtransClient::SUPPORTED_VA_BANKS)],
            'force_new' => ['nullable', 'boolean'],
        ]);

        try {
            $this->payments->createInstruction(
                $resolved['order'],
                $data['method'],
                $data['bank'] ?? null,
                null,
                (bool) ($data['force_new'] ?? false),
            );

            return redirect()->to(route('invoice.customer.access', ['token' => $token, 'notice' => 'Instruksi pembayaran Midtrans berhasil dibuat.']))
                ->withHeaders(self::HEADERS);
        } catch (HttpExceptionInterface $error) {
            return redirect()->to(route('invoice.customer.access', ['token' => $token, 'error' => $error->getMessage()]))
                ->withHeaders(self::HEADERS);
        }
    }

    public function submitProof(Request $request, string $token): Response|RedirectResponse
    {
        $resolved = $this->resolveActiveOrder($token);
        if (! $resolved) {
            return response('Tautan invoice tidak tersedia.', 404, self::HEADERS);
        }

        $validator = Validator::make($request->all(), [
            'payment_id' => ['required', 'integer', 'min:1'],
            'proof' => ['required', 'file'],
        ], [
            'payment_id.*' => 'Muat ulang invoice dan pilih instruksi pembayaran aktif.',
            'proof.*' => 'Pilih gambar bukti pembayaran dalam format JPG atau PNG, maksimal 2 MB.',
        ]);
        if ($validator->fails()) {
            return redirect()->route('invoice.customer.access', ['token' => $token, 'error' => $validator->errors()->first()])
                ->withHeaders(self::HEADERS);
        }

        try {
            $this->payments->submitProof($resolved['order'], (int) $request->input('payment_id'), $request->file('proof'));
        } catch (ValidationException $error) {
            return redirect()->route('invoice.customer.access', ['token' => $token, 'error' => $error->validator->errors()->first('proof')])
                ->withHeaders(self::HEADERS);
        } catch (HttpExceptionInterface $error) {
            return redirect()->route('invoice.customer.access', ['token' => $token, 'error' => $error->getMessage()])
                ->withHeaders(self::HEADERS);
        }

        return redirect()->route('invoice.customer.access', ['token' => $token])->withHeaders(self::HEADERS);
    }

    public function proofFile(string $token): Response|StreamedResponse
    {
        $resolved = $this->resolveActiveOrder($token);
        if (! $resolved) {
            return response('Tautan invoice tidak tersedia.', 404, self::HEADERS);
        }

        $order = $resolved['order'];
        $manualFlow = InvoicePaymentService::manualDemoEnabled() || ($order->invoice['paymentSource'] ?? null) === 'manual_demo';
        if (! $manualFlow) {
            return response('Bukti pembayaran tidak tersedia.', 404, self::HEADERS);
        }

        $proof = $this->payments->latestProofModel($order);
        if (! $proof) {
            return response('Bukti pembayaran belum tersedia.', 404, self::HEADERS);
        }

        return $this->payments->streamProofResponse($proof, self::HEADERS);
    }

    public function checkStatus(string $token): Response|RedirectResponse
    {
        $resolved = $this->resolveActiveOrder($token);
        if (! $resolved) {
            return response('Tautan invoice tidak tersedia.', 404, self::HEADERS);
        }

        if (InvoicePaymentService::manualDemoEnabled() || ($resolved['order']->invoice['paymentSource'] ?? null) === 'manual_demo') {
            return redirect()->to(route('invoice.customer.access', ['token' => $token]))->withHeaders(self::HEADERS);
        }

        try {
            $updated = $this->payments->syncOrderPending($resolved['order']);
            if (! $updated) {
                return redirect()->to(route('invoice.customer.access', ['token' => $token, 'error' => 'Belum ada instruksi pembayaran yang dibuat.']))
                    ->withHeaders(self::HEADERS);
            }
            $msg = $updated->status === 'paid'
                ? 'Pembayaran Anda telah diverifikasi LUNAS.'
                : 'Status pembayaran terbaru: '.$this->payments->present($updated)['statusLabel'].'.';

            return redirect()->to(route('invoice.customer.access', ['token' => $token, 'notice' => $msg]))
                ->withHeaders(self::HEADERS);
        } catch (HttpExceptionInterface $error) {
            return redirect()->to(route('invoice.customer.access', ['token' => $token, 'error' => $error->getMessage()]))
                ->withHeaders(self::HEADERS);
        }
    }

    /**
     * @return array{delivery: InvoiceDelivery, order: SalesOrder}|null
     */
    private function resolveActiveOrder(string $token): ?array
    {
        $delivery = strlen($token) === 64 && ctype_xdigit($token)
            ? InvoiceDelivery::active()->with(['order', 'customer:id,email'])->where('token_hash', hash('sha256', $token))->first()
            : null;
        $order = $delivery?->order;
        if (! $order || ! $delivery->customer
            || ! InvoiceEmailSender::recipientMatches($delivery, $delivery->customer->email)
            || (int) $delivery->customer_id !== (int) $order->customer_id
            || $delivery->invoice_number !== InvoiceDelivery::invoiceNumberFor($order)) {
            return null;
        }

        return ['delivery' => $delivery, 'order' => $order];
    }

    /**
     * @param  array<string, mixed>|null  $payment
     * @return array<string, mixed>
     */
    private function invoiceData(SalesOrder $order, ?array $payment): array
    {
        $invoice = $order->invoice;
        $total = $invoice['totalAmount'] ?? $order->grand_total;
        $methods = ['Virtual Account', 'QRIS'];

        return [
            'invoiceNumber' => InvoiceDelivery::invoiceNumberFor($order),
            'orderNumber' => $order->order_number,
            'clientName' => $invoice['clientName'] ?? $order->details['clientName'] ?? '',
            'invoiceDate' => $invoice['invoiceDate'] ?? null,
            'dueDate' => $invoice['dueDate'] ?? null,
            'totalAmount' => $total,
            'remainingAmount' => $invoice['remainingAmount'] ?? (isset($invoice['paidAmount']) ? max(0, $total - $invoice['paidAmount']) : null),
            'status' => $invoice['status'] ?? null,
            'isPaid' => $order->isPaid(),
            'paymentSource' => $invoice['paymentSource'] ?? null,
            'paidAt' => $invoice['paidAt'] ?? ($payment['paidAt'] ?? null),
            'paidMethod' => $invoice['paidMethod'] ?? ($payment['paymentMethod'] ?? null),
            'paidChannel' => $invoice['paidChannel'] ?? ($payment['paymentChannel'] ?? null),
            'paidReference' => $invoice['paidReference'] ?? ($payment['providerOrderId'] ?? null),
            'paymentMethods' => array_values(array_intersect($methods, $invoice['paymentMethods'] ?? $methods)),
            'paymentInstruction' => $payment,
            'items' => array_map(static fn (array $item) => [
                'name' => $item['name'] ?? null, 'qty' => $item['qty'] ?? null,
                'unit' => $item['unit'] ?? null, 'price' => $item['price'] ?? null,
                'total' => $item['total'] ?? (isset($item['qty'], $item['price']) ? $item['qty'] * (int) round($item['price'] * 100) / 100 : null),
            ], $invoice['items'] ?? $order->items),
        ];
    }
}
