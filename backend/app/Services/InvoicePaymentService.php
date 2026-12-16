<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\InvoiceDelivery;
use App\Models\InvoicePayment;
use App\Models\InvoicePaymentProof;
use App\Models\PaymentWebhookEvent;
use App\Models\PurchasePayment;
use App\Models\SalesOrder;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class InvoicePaymentService
{
    public static function manualDemoEnabled(): bool
    {
        return app()->environment('local', 'testing')
            && ! config('services.midtrans.is_production')
            && (bool) config('services.midtrans.manual_demo');
    }

    private function proofQuery(SalesOrder $order): Builder
    {
        return InvoicePaymentProof::query()->whereHas('payment', fn ($q) => $q
            ->where('sales_order_id', $order->id)->where('invoice_number', InvoiceDelivery::invoiceNumberFor($order)));
    }

    public function latestProof(SalesOrder $order): ?array
    {
        return $this->latestProofModel($order)?->summary();
    }

    public function latestProofModel(SalesOrder $order): ?InvoicePaymentProof
    {
        return $this->proofQuery($order)->latest('id')->first();
    }

    /**
     * @param  array<string, string>  $extraHeaders
     */
    public function streamProofResponse(InvoicePaymentProof $proof, array $extraHeaders = []): StreamedResponse
    {
        $disk = Storage::disk('local');
        abort_unless($disk->exists($proof->file_path), 404, 'File bukti tidak tersedia.');
        $extension = $proof->mime_type === 'image/png' ? 'png' : 'jpg';

        return $disk->response($proof->file_path, 'bukti-'.$proof->id.'.'.$extension, [
            'Content-Type' => $proof->mime_type,
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            ...$extraHeaders,
        ]);
    }

    public function submitProof(SalesOrder $order, int $paymentId, UploadedFile $file): InvoicePaymentProof
    {
        abort_unless(self::manualDemoEnabled(), 403);
        Validator::make(['proof' => $file], [
            'proof' => 'bail|required|file|max:2048|mimes:jpeg,png|dimensions:min_width=1,min_height=1',
        ], ['proof.*' => 'Pilih gambar JPG atau PNG yang dapat dibaca, maksimal 2 MB.'])->validate();
        $hash = hash_file('sha256', $file->getRealPath());
        $path = null;
        try {
            return DB::transaction(function () use ($order, $paymentId, $file, $hash, &$path) {
                $locked = SalesOrder::whereKey($order->id)->lockForUpdate()->firstOrFail();
                $payment = InvoicePayment::whereKey($paymentId)->where('sales_order_id', $locked->id)
                    ->where('invoice_number', InvoiceDelivery::invoiceNumberFor($locked))->lockForUpdate()->firstOrFail();
                $last = $this->proofQuery($locked)->latest('id')->first();
                if ($last && $last->status !== 'rejected') {
                    abort_unless($last->invoice_payment_id == $payment->id && hash_equals($last->file_sha256, $hash),
                        409, 'Bukti pembayaran sudah dikirim. Muat ulang untuk melihat hasil pemeriksaan.');

                    return $last;
                }
                abort_unless(! $locked->isPaid() && $locked->status === 'Menunggu Pembayaran'
                    && $payment->isActivePending() && $payment->provider === 'midtrans'
                    && ($payment->va_number || $payment->qris_url || $payment->qris_string)
                    && $payment->amount === (int) ($locked->invoice['totalAmount'] ?? $locked->grand_total),
                    409, 'Instruksi pembayaran sudah tidak aktif atau tagihan berubah. Muat ulang invoice.');
                $stored = $file->store('invoice-payment-proofs', 'local');
                abort_unless(is_string($stored) && $stored !== '', 503, 'Penyimpanan bukti pembayaran gagal. Silakan coba lagi.');
                $path = $stored;
                $payment->update(['requires_manual_review' => true]);

                return InvoicePaymentProof::create([
                    'invoice_payment_id' => $payment->id, 'file_path' => $stored, 'file_sha256' => $hash,
                    'mime_type' => $file->getMimeType(), 'status' => 'pending',
                ]);
            });
        } catch (Throwable $error) {
            if ($path !== null) {
                Storage::disk('local')->delete($path);
            }
            throw $error;
        }
    }

    public function rejectProof(SalesOrder $order, InvoicePaymentProof $proof, User $actor, string $reason): InvoicePaymentProof
    {
        abort_unless(self::manualDemoEnabled() && strtoupper((string) $actor->role) === 'FINANCE', 403);

        return DB::transaction(function () use ($order, $proof, $actor, $reason) {
            $locked = SalesOrder::whereKey($order->id)->lockForUpdate()->firstOrFail();
            $current = $this->proofQuery($locked)->whereKey($proof->id)->lockForUpdate()->firstOrFail();
            if ($current->status === 'rejected' && $current->reason === $reason) {
                return $current;
            }
            abort_unless(! $locked->isPaid() && $current->status === 'pending', 409, 'Bukti ini sudah diperiksa.');
            $current->update(['status' => 'rejected', 'reviewed_by' => $actor->id, 'reviewed_at' => now(), 'reason' => $reason]);

            return $current;
        }, 5);
    }

    public function settleManually(SalesOrder $order, User $actor, string $confirmedInvoice, int $confirmedAmount, int $proofId): InvoicePayment
    {
        abort_unless(self::manualDemoEnabled() && strtoupper((string) $actor->role) === 'FINANCE', 403);

        [$settledPayment, $justSettled] = DB::transaction(function () use ($order, $actor, $confirmedInvoice, $confirmedAmount, $proofId) {
            $locked = SalesOrder::whereKey($order->id)->lockForUpdate()->firstOrFail();
            $number = InvoiceDelivery::invoiceNumberFor($locked);
            $total = (int) ($locked->invoice['totalAmount'] ?? $locked->grand_total);
            abort_unless($number && $number === $confirmedInvoice && $total > 0 && $total === $confirmedAmount,
                409, 'Nomor atau nominal invoice berubah. Muat ulang sebelum konfirmasi.');
            $proof = $this->proofQuery($locked)->whereKey($proofId)->lockForUpdate()->firstOrFail();
            $payment = $proof->payment()->lockForUpdate()->firstOrFail();
            if ($locked->isPaid()) {
                abort_unless($proof->status === 'approved' && $payment->status === 'paid', 409, 'Invoice ini sudah lunas.');

                return [$payment, false];
            }
            abort_unless($proof->status === 'pending' && $payment->requires_manual_review && $payment->amount === $total,
                409, 'Konfirmasi memerlukan bukti yang masih menunggu pemeriksaan.');
            abort_unless($locked->status === 'Menunggu Pembayaran' && (int) ($locked->invoice['paidAmount'] ?? 0) === 0
                && (int) ($locked->invoice['remainingAmount'] ?? $total) === $total, 409, 'Invoice belum siap dilunasi penuh.');
            $proof->update(['status' => 'approved', 'reviewed_by' => $actor->id, 'reviewed_at' => now()]);
            $payment->update(['status' => 'paid', 'provider' => 'manual_demo', 'paid_at' => now()]);
            $this->settleInvoice($locked, $payment, $actor);

            return [$payment, true];
        }, 5);

        if ($justSettled) {
            $this->sendConfirmationSafely($settledPayment);
        }

        return $settledPayment->fresh();
    }

    public function __construct(
        private MidtransClient $midtrans,
        private InvoiceEmailSender $emailSender,
    ) {}

    /**
     * Create (or reuse an active pending) Midtrans VA/QRIS payment instruction for an invoice.
     */
    public function createInstruction(
        SalesOrder $order,
        string $method,
        ?string $bank = null,
        ?int $actorId = null,
        bool $forceNew = false,
    ): InvoicePayment {
        $normalizedMethod = match (strtolower(trim($method))) {
            'va', 'virtual account', 'virtual_account', 'bank_transfer' => 'Virtual Account',
            'qris' => 'QRIS',
            default => '',
        };
        abort_unless($normalizedMethod !== '', 422, 'Metode pembayaran harus Virtual Account atau QRIS.');
        $channel = $normalizedMethod === 'QRIS' ? 'qris' : strtolower(trim((string) ($bank ?: 'bca')));
        if ($normalizedMethod === 'Virtual Account') {
            abort_unless(in_array($channel, MidtransClient::SUPPORTED_VA_BANKS, true), 422, 'Bank Virtual Account tidak didukung.');
        }

        // Commit the provider order ID before the network call so notifications and retries can find it.
        [$attempt, $needsCharge, $customer] = DB::transaction(function () use ($order, $normalizedMethod, $channel, $actorId, $forceNew) {
            $locked = SalesOrder::whereKey($order->id)->lockForUpdate()->firstOrFail();
            $invoiceNumber = InvoiceDelivery::invoiceNumberFor($locked);
            abort_unless($invoiceNumber, 409, 'Invoice belum diterbitkan untuk pesanan ini.');
            abort_if($locked->isPaid(), 409, 'Tagihan invoice ini sudah lunas.');
            abort_if($this->proofQuery($locked)->where('status', 'pending')->exists(), 409, 'Bukti sedang diperiksa Finance.');
            $amount = (int) round((float) ($locked->invoice['totalAmount'] ?? $locked->grand_total));
            abort_unless($amount > 0, 422, 'Nominal tagihan Rp0 tidak dapat diproses melalui gateway pembayaran.');
            abort_unless(in_array($normalizedMethod, $locked->invoice['paymentMethods'] ?? ['Virtual Account', 'QRIS'], true),
                422, 'Metode pembayaran yang dipilih tidak ditawarkan pada invoice ini.');

            $attempt = InvoicePayment::where('sales_order_id', $locked->id)
                ->where('invoice_number', $invoiceNumber)->where('payment_channel', $channel)
                ->where('requires_manual_review', self::manualDemoEnabled())
                ->where('status', 'pending')->latest('id')->lockForUpdate()->first();
            if ($attempt && ! $attempt->isActivePending()) {
                $attempt->update(['status' => 'expired']);
                $attempt = null;
            }
            if ($attempt && ($attempt->va_number || $attempt->qris_url || $attempt->qris_string)) {
                abort_if($forceNew, 409, 'Instruksi pembayaran ini masih aktif. Gunakan instruksi yang tersedia.');

                return [$attempt, false, []];
            }
            abort_unless($this->midtrans->isConfigured(), 503, 'Integrasi Midtrans belum dikonfigurasi. Lengkapi MIDTRANS_SERVER_KEY di server.');
            if ($attempt) {
                abort_if($attempt->provider_status === 'creating' && $attempt->updated_at->gt(now()->subSeconds(45)),
                    409, 'Instruksi pembayaran sedang dibuat. Periksa kembali sebentar lagi.');
                $attempt->forceFill(['provider_status' => 'creating', 'updated_at' => now()])->save();
            } else {
                $attempt = InvoicePayment::create([
                    'sales_order_id' => $locked->id, 'customer_id' => $locked->customer_id, 'created_by' => $actorId,
                    'invoice_number' => $invoiceNumber, 'provider' => 'midtrans', 'requires_manual_review' => self::manualDemoEnabled(),
                    'provider_order_id' => $this->generateProviderOrderId($invoiceNumber),
                    'payment_method' => $normalizedMethod, 'payment_channel' => $channel,
                    'amount' => $amount, 'currency' => 'IDR', 'status' => 'pending', 'provider_status' => 'creating',
                ]);
            }
            $contact = Customer::find($locked->customer_id);

            return [$attempt, true, [
                'name' => $locked->invoice['clientName'] ?? $contact?->name ?? 'Customer',
                'email' => $contact?->email, 'phone' => $locked->invoice['customerProfile']['phone'] ?? $contact?->phone,
            ]];
        }, 5);

        if (! $needsCharge) {
            return $attempt;
        }
        try {
            $charge = $normalizedMethod === 'QRIS'
                ? $this->midtrans->chargeQris($attempt->provider_order_id, $attempt->amount, $customer)
                : $this->midtrans->chargeVirtualAccount($attempt->provider_order_id, $attempt->amount, $channel, $customer);
        } catch (RuntimeException|ConnectionException $error) {
            if (in_array($error->getCode(), [401, 403], true)) {
                InvoicePayment::whereKey($attempt->id)->where('provider_status', 'creating')->update(['provider_status' => 'access_denied', 'status' => 'failed']);
                abort(503, $error->getMessage());
            }
            // The POST may have reached Midtrans even when no charge response was received.
            try {
                $charge = $this->midtrans->status($attempt->provider_order_id);
                if (($charge['order_id'] ?? null) !== $attempt->provider_order_id || empty($charge['transaction_status'])) {
                    throw new RuntimeException('Status belum tersedia.');
                }
            } catch (RuntimeException|ConnectionException) {
                InvoicePayment::whereKey($attempt->id)->where('provider_status', 'creating')->update(['provider_status' => 'unconfirmed']);
                abort(503, 'Instruksi belum dapat dikonfirmasi oleh Midtrans. Coba lagi dengan metode yang sama.');
            }
        }
        abort_if(isset($charge['order_id']) && $charge['order_id'] !== $attempt->provider_order_id, 502, 'Referensi transaksi Midtrans tidak sesuai.');
        abort_if(isset($charge['gross_amount']) && ! preg_match('/^'.preg_quote((string) $attempt->amount, '/').'(?:\.0+)?$/D', (string) $charge['gross_amount']),
            502, 'Nominal transaksi Midtrans tidak sesuai.');
        abort_if(strtoupper((string) ($charge['currency'] ?? 'IDR')) !== 'IDR', 502, 'Mata uang transaksi Midtrans tidak sesuai.');
        $remoteStatus = $charge['transaction_status'] ?? 'pending';
        if ($remoteStatus !== 'pending' && ! $attempt->requires_manual_review) {
            return $this->syncStatus($attempt);
        }
        if ($attempt->requires_manual_review && ! in_array($remoteStatus, ['pending', 'settlement', 'capture'], true)) {
            InvoicePayment::whereKey($attempt->id)->where('status', 'pending')->update([
                'status' => $remoteStatus === 'expire' ? 'expired' : 'failed', 'provider_status' => $remoteStatus,
            ]);
            abort(409, 'Instruksi Sandbox sudah tidak aktif. Buat instruksi baru.');
        }
        $parsed = $this->extractChargeDetails($charge, $normalizedMethod, $channel);
        if ($normalizedMethod === 'QRIS' && ! $parsed['qris_url'] && ! empty($charge['transaction_id'])) {
            $parsed['qris_url'] = $this->midtrans->baseUrl().'/v2/qris/'.rawurlencode($charge['transaction_id']).'/qr-code';
        }
        abort_unless($parsed['va_number'] || $parsed['qris_url'] || $parsed['qris_string'], 503, 'Instruksi pembayaran belum tersedia dari Midtrans.');

        return DB::transaction(function () use ($attempt, $charge, $parsed, $remoteStatus) {
            $current = InvoicePayment::whereKey($attempt->id)->lockForUpdate()->firstOrFail();
            if ($current->status !== 'pending') {
                return $current;
            }
            $current->update([
                ...$parsed, 'provider_transaction_id' => $charge['transaction_id'] ?? $current->provider_transaction_id,
                'provider_status' => $remoteStatus, 'raw_charge_response' => $charge,
            ]);

            return $current;
        }, 5);
    }

    /**
     * Process an incoming Midtrans webhook notification (CAPS-31).
     *
     * @param  array<string, mixed>  $payload
     * @return array{http_status: int, decision: string, message: string, payment: ?InvoicePayment}
     */
    public function handleWebhook(array $payload): array
    {
        $signatureValid = $this->midtrans->verifySignature($payload);
        $providerOrderId = (string) ($payload['order_id'] ?? '');
        $eventKey = $this->eventKey($payload, $signatureValid);

        if (! $signatureValid) {
            PaymentWebhookEvent::firstOrCreate(
                ['event_key' => $eventKey],
                [
                    'provider' => 'midtrans',
                    'provider_order_id' => $providerOrderId !== '' ? $providerOrderId : null,
                    'signature_valid' => false,
                    'decision' => 'rejected_signature',
                    'payload' => $payload,
                    'processed_at' => now(),
                ]
            );

            return [
                'http_status' => 403,
                'decision' => 'rejected_signature',
                'message' => 'Signature notifikasi Midtrans tidak valid.',
                'payment' => null,
            ];
        }

        $payment = InvoicePayment::where('provider_order_id', $providerOrderId)->first();
        if (! $payment) {
            $purchasePayment = PurchasePayment::where('provider_order_id', $providerOrderId)->first();
            if ($purchasePayment) {
                return app(PurchasePaymentService::class)->handleVerifiedWebhook($purchasePayment, $payload);
            }

            PaymentWebhookEvent::firstOrCreate(
                ['event_key' => $eventKey],
                [
                    'provider' => 'midtrans',
                    'provider_order_id' => $providerOrderId !== '' ? $providerOrderId : null,
                    'signature_valid' => true,
                    'decision' => 'not_found',
                    'payload' => $payload,
                    'processed_at' => now(),
                ]
            );

            return ['http_status' => 404, 'decision' => 'not_found', 'message' => 'Transaksi pembayaran belum ditemukan.', 'payment' => null];
        }
        if (self::manualDemoEnabled() || $payment->requires_manual_review || $payment->provider === 'manual_demo') {
            return ['http_status' => 200, 'decision' => 'ignored_manual_demo', 'message' => 'Pembayaran demo dikelola oleh Finance.', 'payment' => $payment];
        }
        if (! $this->matchesAmount($payment, $payload)) {
            PaymentWebhookEvent::firstOrCreate(
                ['event_key' => $eventKey],
                [
                    'provider' => 'midtrans',
                    'provider_order_id' => $providerOrderId,
                    'invoice_payment_id' => $payment->id,
                    'signature_valid' => true,
                    'decision' => 'rejected_mismatch',
                    'payload' => $payload,
                    'processed_at' => now(),
                ]
            );

            return ['http_status' => 409, 'decision' => 'rejected_mismatch', 'message' => 'Nominal atau mata uang berbeda.', 'payment' => $payment];
        }
        // The signature covers the amount and order, while settlement comes from Get Status.
        $remote = $this->providerStatus($payment);
        $result = $this->applyProviderState($remote, $this->eventKey($remote, true), true);

        if ($result['just_paid'] && $result['payment']) {
            $this->sendConfirmationSafely($result['payment']);
        }

        return $result;
    }

    /**
     * Actively query Midtrans Status API for a payment attempt and reconcile state (works on localhost without webhooks).
     */
    public function syncStatus(InvoicePayment $payment): InvoicePayment
    {
        abort_if(self::manualDemoEnabled() || $payment->requires_manual_review || $payment->provider === 'manual_demo', 409, 'Pembayaran demo dikelola oleh Finance.');
        abort_unless($this->midtrans->isConfigured(), 503, 'Integrasi Midtrans belum dikonfigurasi.');

        $remote = $this->providerStatus($payment);

        $eventKey = $this->eventKey($remote, true, 'sync');
        $result = $this->applyProviderState($remote, $eventKey, true);

        abort_if($result['http_status'] >= 400, $result['http_status'], $result['message']);
        if ($result['just_paid'] && $result['payment']) {
            $this->sendConfirmationSafely($result['payment']);
        }

        return $payment->fresh();
    }

    /**
     * Reconcile all active pending payment attempts for an order (handles switching VA bank / QRIS then paying an earlier attempt).
     */
    public function syncOrderPending(SalesOrder $order): ?InvoicePayment
    {
        abort_if(self::manualDemoEnabled(), 409, 'Pembayaran demo dikelola oleh Finance.');
        abort_unless($this->midtrans->isConfigured(), 503, 'Integrasi Midtrans belum dikonfigurasi.');

        if ($order->isPaid()) {
            return $this->latestForOrder($order);
        }

        $candidates = InvoicePayment::where('sales_order_id', $order->id)
            ->where('status', 'pending')
            ->latest('id')
            ->get();

        if ($candidates->isEmpty()) {
            $latest = $this->latestForOrder($order);

            return $latest ? $this->syncStatus($latest) : null;
        }

        $lastSynced = null;
        $lastError = null;
        foreach ($candidates as $candidate) {
            try {
                $updated = $this->syncStatus($candidate);
                $lastSynced = $updated;
                if ($updated->status === 'paid') {
                    return $updated;
                }
            } catch (Throwable $error) {
                $lastError = $error;
            }
        }

        if ($lastSynced) {
            return $lastSynced;
        }

        if ($lastError) {
            throw $lastError;
        }

        return $this->latestForOrder($order);
    }

    /**
     * Retry post-commit payment confirmation email when initial delivery definitively failed (TC31 / CAPS-29).
     * Uses the same short atomic claim transaction as automatic post-settlement delivery so concurrent Finance sessions
     * or double clicks never invoke the mailer twice.
     *
     * @return array{payment: InvoicePayment, sent: bool, alreadySent: bool, message: string}
     */
    public function resendConfirmation(InvoicePayment $payment): array
    {
        return $this->dispatchConfirmationEmail($payment, true);
    }

    private function providerStatus(InvoicePayment $payment): array
    {
        try {
            $remote = $this->midtrans->status($payment->provider_order_id);
        } catch (RuntimeException|ConnectionException $error) {
            abort(503, 'Status Midtrans belum tersedia. Coba sinkronkan kembali.');
        }
        abort_unless($this->matchesAmount($payment, $remote)
            && filled($remote['transaction_id'] ?? null)
            && (! $payment->provider_transaction_id || $payment->provider_transaction_id === $remote['transaction_id']),
            409, 'Identitas atau nilai transaksi Midtrans tidak cocok.');
        unset($remote['signature_key']);

        return $remote;
    }

    private function matchesAmount(InvoicePayment $payment, array $data): bool
    {
        return preg_match('/^'.(int) $payment->amount.'(?:\.0+)?$/D', (string) ($data['gross_amount'] ?? '')) === 1
            && strtoupper((string) ($data['currency'] ?? 'IDR')) === $payment->currency;
    }

    /**
     * Return latest payment attempt for an order (auto-expiring stale local pending status).
     */
    public function latestForOrder(SalesOrder $order): ?InvoicePayment
    {
        InvoicePayment::where('sales_order_id', $order->id)
            ->where('status', 'pending')
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', now())
            ->update(['status' => 'expired']);

        $paid = InvoicePayment::where('sales_order_id', $order->id)
            ->where('status', 'paid')
            ->latest('id')
            ->first();
        if ($paid) {
            return $paid;
        }

        $activeInstruction = InvoicePayment::where('sales_order_id', $order->id)
            ->where('status', 'pending')
            ->where(function ($q) {
                $q->whereNotNull('va_number')
                    ->orWhereNotNull('qris_url')
                    ->orWhereNotNull('qris_string');
            })
            ->latest('id')
            ->first();

        return $activeInstruction ?? InvoicePayment::where('sales_order_id', $order->id)->latest('id')->first();
    }

    /**
     * Format an InvoicePayment for API/UI responses.
     *
     * @return array<string, mixed>
     */
    public function present(InvoicePayment $payment): array
    {
        $order = $payment->relationLoaded('order') ? $payment->order : $payment->order()->first();
        $status = $payment->effectiveStatus();

        return [
            'id' => $payment->id,
            'orderNumber' => $order?->order_number,
            'invoiceNumber' => $payment->invoice_number,
            'clientName' => $order?->invoice['clientName'] ?? $order?->details['clientName'] ?? '-',
            'provider' => $payment->provider,
            'recordedBy' => $payment->provider === 'manual_demo' ? ($order?->invoice['paidByName'] ?? null) : null,
            'providerOrderId' => $payment->provider_order_id,
            'providerTransactionId' => $payment->provider_transaction_id,
            'paymentMethod' => $payment->payment_method,
            'paymentChannel' => strtoupper($payment->payment_channel),
            'amount' => $payment->amount,
            'currency' => $payment->currency,
            'status' => $status,
            'statusLabel' => match ($status) {
                'paid' => 'Lunas',
                'pending' => 'Menunggu Pembayaran',
                'expired' => 'Kedaluwarsa',
                'cancelled' => 'Dibatalkan',
                default => 'Gagal',
            },
            'providerStatus' => $payment->provider_status,
            'simulatorUrl' => self::manualDemoEnabled() && $status === 'pending' ? match (strtolower($payment->payment_channel)) {
                'qris' => 'https://simulator.sandbox.midtrans.com/v2/qris/index',
                'bca', 'bni' => 'https://simulator.sandbox.midtrans.com/'.$payment->payment_channel.'/va/index',
                'bri', 'permata' => 'https://simulator.sandbox.midtrans.com/openapi/va/index?bank='.$payment->payment_channel,
                default => null,
            } : null,
            'vaNumber' => $payment->va_number,
            'vaBank' => $payment->va_bank ? strtoupper($payment->va_bank) : null,
            'qrisUrl' => $payment->qris_url,
            'qrisString' => $payment->qris_string,
            'expiresAt' => $payment->expires_at?->toIso8601String(),
            'paidAt' => $payment->paid_at?->toIso8601String(),
            'verifiedAt' => $payment->verified_at?->toIso8601String(),
            'confirmationStatus' => $this->effectiveConfirmationStatus($payment),
            'confirmationClaimedAt' => $payment->confirmation_claimed_at?->toIso8601String(),
            'confirmationSentAt' => $payment->confirmation_sent_at?->toIso8601String(),
            'confirmationFailedAt' => $payment->confirmation_failed_at?->toIso8601String(),
            'confirmationRecipient' => $payment->confirmation_recipient,
            'confirmationError' => $payment->confirmation_error,
            'canRetryConfirmation' => $status === 'paid'
                && $payment->confirmation_sent_at === null
                && in_array($this->effectiveConfirmationStatus($payment), ['not_sent', 'failed'], true),
            'createdAt' => $payment->created_at?->toIso8601String(),
        ];
    }

    private function effectiveConfirmationStatus(InvoicePayment $payment): string
    {
        if ($payment->confirmation_sent_at !== null || $payment->confirmation_status === 'sent') {
            return 'sent';
        }
        if ($payment->confirmation_status === 'needs_check') {
            return 'needs_check';
        }
        if ($payment->confirmation_status === 'processing') {
            return $payment->confirmation_claimed_at !== null
                && $payment->confirmation_claimed_at->gt(now()->subMinutes(2))
                ? 'processing'
                : 'needs_check';
        }
        if ($payment->confirmation_status === 'failed' || $payment->confirmation_failed_at !== null) {
            return 'failed';
        }

        return 'not_sent';
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{http_status: int, decision: string, message: string, payment: ?InvoicePayment, just_paid: bool}
     */
    private function applyProviderState(array $payload, string $eventKey, bool $signatureValid): array
    {
        return DB::transaction(function () use ($payload, $eventKey, $signatureValid) {
            $existingEvent = PaymentWebhookEvent::where('event_key', $eventKey)->lockForUpdate()->first();
            if ($existingEvent) {
                return [
                    'http_status' => 200,
                    'decision' => 'ignored_duplicate',
                    'message' => 'Notifikasi duplikat diabaikan.',
                    'payment' => $existingEvent->payment,
                    'just_paid' => false,
                ];
            }

            $providerOrderId = (string) ($payload['order_id'] ?? '');
            $payment = InvoicePayment::where('provider_order_id', $providerOrderId)->lockForUpdate()->first();
            if (! $payment) {
                PaymentWebhookEvent::create([
                    'provider' => 'midtrans',
                    'event_key' => $eventKey,
                    'provider_order_id' => $providerOrderId !== '' ? $providerOrderId : null,
                    'signature_valid' => $signatureValid,
                    'decision' => 'not_found',
                    'payload' => $payload,
                    'processed_at' => now(),
                ]);

                return [
                    'http_status' => 404,
                    'decision' => 'not_found',
                    'message' => 'Transaksi pembayaran tidak ditemukan.',
                    'payment' => null,
                    'just_paid' => false,
                ];
            }

            $order = SalesOrder::whereKey($payment->sales_order_id)->lockForUpdate()->firstOrFail();

            if ($payment->requires_manual_review || $payment->provider === 'manual_demo' || self::manualDemoEnabled()) {
                return ['http_status' => 200, 'decision' => 'ignored_manual_demo', 'payment' => $payment,
                    'message' => 'Bukti pembayaran diperiksa oleh Finance.', 'just_paid' => false];
            }

            // Verify amount & currency match authoritative invoice payment record (CAPS-126).
            if (! $this->matchesAmount($payment, $payload)) {
                PaymentWebhookEvent::create([
                    'provider' => 'midtrans',
                    'event_key' => $eventKey,
                    'provider_order_id' => $providerOrderId,
                    'invoice_payment_id' => $payment->id,
                    'signature_valid' => $signatureValid,
                    'decision' => 'rejected_mismatch',
                    'payload' => $payload,
                    'processed_at' => now(),
                ]);

                return [
                    'http_status' => 409,
                    'decision' => 'rejected_mismatch',
                    'message' => 'Nominal atau mata uang tidak sesuai dengan invoice.',
                    'payment' => $payment,
                    'just_paid' => false,
                ];
            }

            $txStatus = strtolower((string) ($payload['transaction_status'] ?? ''));
            $fraudStatus = strtolower((string) ($payload['fraud_status'] ?? ''));
            $mapped = match (true) {
                $txStatus === 'settlement' => 'paid',
                $txStatus === 'capture' && ($fraudStatus === '' || $fraudStatus === 'accept') => 'paid',
                $txStatus === 'pending' => 'pending',
                $txStatus === 'expire' => 'expired',
                $txStatus === 'cancel' => 'cancelled',
                in_array($txStatus, ['deny', 'failure'], true) => 'failed',
                default => null,
            };

            if ($mapped === null) {
                PaymentWebhookEvent::create([
                    'provider' => 'midtrans',
                    'event_key' => $eventKey,
                    'provider_order_id' => $providerOrderId,
                    'invoice_payment_id' => $payment->id,
                    'signature_valid' => $signatureValid,
                    'decision' => 'ignored_unknown_status',
                    'payload' => $payload,
                    'processed_at' => now(),
                ]);

                return [
                    'http_status' => 200,
                    'decision' => 'ignored_unknown_status',
                    'message' => 'Status penyedia tidak memerlukan perubahan.',
                    'payment' => $payment,
                    'just_paid' => false,
                ];
            }

            // Never downgrade an already paid invoice/payment (CAPS-127 / TC19).
            if ($payment->status === 'paid' || $order->isPaid()) {
                PaymentWebhookEvent::create([
                    'provider' => 'midtrans',
                    'event_key' => $eventKey,
                    'provider_order_id' => $providerOrderId,
                    'invoice_payment_id' => $payment->id,
                    'signature_valid' => $signatureValid,
                    'decision' => 'ignored_already_paid',
                    'payload' => $payload,
                    'processed_at' => now(),
                ]);

                return [
                    'http_status' => 200,
                    'decision' => 'ignored_already_paid',
                    'message' => 'Invoice sudah berstatus Lunas.',
                    'payment' => $payment,
                    'just_paid' => false,
                ];
            }

            $payment->provider_status = $txStatus;
            $payment->provider_transaction_id = $payload['transaction_id'] ?? $payment->provider_transaction_id;
            $payment->raw_status_response = $payload;
            $payment->status = $mapped;

            $justPaid = false;
            if ($mapped === 'paid') {
                $paidAt = $this->parseMidtransTime($payload['settlement_time'] ?? $payload['transaction_time'] ?? null) ?? now();
                $payment->paid_at = $paidAt;
                $payment->verified_at = now();
                $payment->save();

                $this->settleInvoice($order, $payment);
                $justPaid = true;
            } else {
                $payment->save();
            }

            PaymentWebhookEvent::create([
                'provider' => 'midtrans',
                'event_key' => $eventKey,
                'provider_order_id' => $providerOrderId,
                'invoice_payment_id' => $payment->id,
                'signature_valid' => $signatureValid,
                'decision' => 'applied_'.$mapped,
                'payload' => $payload,
                'processed_at' => now(),
            ]);

            return [
                'http_status' => 200,
                'decision' => 'applied_'.$mapped,
                'message' => $justPaid ? 'Pembayaran berhasil diverifikasi lunas.' : 'Status pembayaran diperbarui.',
                'payment' => $payment,
                'just_paid' => $justPaid,
            ];
        }, 5);
    }

    // Both settlement paths call this while holding the order lock.
    private function settleInvoice(SalesOrder $order, InvoicePayment $payment, ?User $actor = null): void
    {
        // Close any other older pending attempts for the same order.
        InvoicePayment::where('sales_order_id', $order->id)
            ->where('id', '!=', $payment->id)
            ->where('status', 'pending')
            ->update(['status' => 'cancelled']);

        // Update SalesOrder invoice & status atomically.
        $invoice = $order->invoice ?? [];
        $invoice['status'] = 'Lunas';
        $invoice['paidAmount'] = $payment->amount;
        $invoice['remainingAmount'] = 0;
        $invoice['paidAt'] = $payment->paid_at->toIso8601String();
        $invoice['paidMethod'] = $payment->payment_method;
        $invoice['paidChannel'] = strtoupper($payment->payment_channel);
        $invoice['paidReference'] = $payment->provider_order_id;
        $invoice['paymentSource'] = $payment->provider;
        if ($actor) {
            unset($invoice['verifiedByProvider']);
            $invoice['paidByName'] = $actor->name;
        } else {
            $invoice['verifiedByProvider'] = 'midtrans';
        }

        $order->invoice = $invoice;
        $order->status = 'Lunas';
        $order->version++;
        $providerActor = config('services.midtrans.is_production') ? 'Midtrans' : 'Midtrans Sandbox';
        $order->history = [...($order->history ?? []), [
            'id' => $order->version,
            'stage' => $actor ? 'Pelunasan Manual · Demo' : 'Pembayaran Terverifikasi (Midtrans)',
            'userId' => $actor?->id,
            'user' => $actor?->name ?? $providerActor,
            'role' => $actor ? 'FINANCE' : 'SYSTEM',
            'timestamp' => now()->toIso8601String(),
            'status' => 'completed',
            'notes' => $actor ? 'Finance menandai invoice '.$payment->invoice_number.' lunas secara manual untuk demo.'
                : "Pembayaran {$payment->payment_method} (".strtoupper($payment->payment_channel).') sebesar Rp '.number_format($payment->amount, 0, ',', '.')." terverifikasi lunas. Ref: {$payment->provider_order_id}.",
        ]];
        $order->save();

        app(SpjProjectFromOrder::class)->sync($order);
    }

    /**
     * Send post-commit payment confirmation email once (CAPS-29 / CAPS-120).
     * Email failures NEVER roll back a verified payment.
     */
    private function sendConfirmationSafely(InvoicePayment $payment): void
    {
        try {
            $this->dispatchConfirmationEmail($payment, false);
        } catch (Throwable) {
            // Post-commit email failure must never fail payment verification.
        }
    }

    /**
     * Shared atomic claim + delivery workflow for both automatic post-settlement send and manual Finance retry.
     *
     * @return array{payment: InvoicePayment, sent: bool, alreadySent: bool, message: string}
     */
    private function dispatchConfirmationEmail(InvoicePayment $payment, bool $strictErrors): array
    {
        $claimDecision = DB::transaction(function () use ($payment) {
            $locked = InvoicePayment::whereKey($payment->id)->lockForUpdate()->first();
            if (! $locked) {
                return ['state' => 'missing'];
            }
            if ($locked->status !== 'paid') {
                return ['state' => 'not_paid', 'payment' => $locked];
            }
            if ($locked->confirmation_sent_at !== null || $locked->confirmation_status === 'sent') {
                if ($locked->confirmation_status !== 'sent') {
                    $locked->update(['confirmation_status' => 'sent']);
                }

                return ['state' => 'already_sent', 'payment' => $locked];
            }
            if ($locked->confirmation_status === 'needs_check') {
                return ['state' => 'needs_check', 'payment' => $locked];
            }
            if ($locked->confirmation_status === 'processing') {
                if ($locked->confirmation_claimed_at !== null
                    && $locked->confirmation_claimed_at->gt(now()->subMinutes(2))) {
                    return ['state' => 'processing', 'payment' => $locked];
                }

                // Expired claim without recorded final outcome: mailer may have already accepted the message
                // before the previous worker stopped, so mark as needs_check instead of re-claiming.
                $locked->update([
                    'confirmation_status' => 'needs_check',
                    'confirmation_failed_at' => $locked->confirmation_failed_at ?? now(),
                    'confirmation_claimed_at' => null,
                    'confirmation_error' => 'Pengiriman sebelumnya terhenti sebelum status akhir tercatat; periksa kotak masuk penerima terlebih dahulu.',
                ]);

                return ['state' => 'needs_check', 'payment' => $locked->fresh()];
            }

            $customerEmail = Customer::whereKey($locked->customer_id)->value('email');
            $recipient = InvoiceEmailSender::recipientFor($customerEmail);
            if (! filter_var($recipient, FILTER_VALIDATE_EMAIL)) {
                $locked->update([
                    'confirmation_status' => 'failed',
                    'confirmation_failed_at' => now(),
                    'confirmation_claimed_at' => null,
                    'confirmation_error' => 'Alamat email penerima konfirmasi pelunasan belum valid.',
                ]);

                return ['state' => 'invalid_recipient', 'payment' => $locked->fresh()];
            }

            $locked->update([
                'confirmation_status' => 'processing',
                'confirmation_claimed_at' => now(),
                'confirmation_recipient' => $recipient,
                'confirmation_error' => null,
            ]);

            return [
                'state' => 'claimed',
                'payment' => $locked->fresh(),
                'recipient' => $recipient,
            ];
        }, 5);

        $state = $claimDecision['state'];
        if ($state === 'missing') {
            abort(404, 'Transaksi pembayaran tidak ditemukan.');
        }
        if ($state === 'not_paid') {
            abort_if($strictErrors, 409, 'Email konfirmasi pelunasan hanya dapat dikirim untuk transaksi berstatus Lunas.');

            return [
                'payment' => $claimDecision['payment'],
                'sent' => false,
                'alreadySent' => false,
                'message' => 'Transaksi belum berstatus Lunas.',
            ];
        }
        if ($state === 'already_sent') {
            return [
                'payment' => $claimDecision['payment'],
                'sent' => true,
                'alreadySent' => true,
                'message' => 'Email konfirmasi pelunasan sudah pernah terkirim sebelumnya.',
            ];
        }
        if ($state === 'needs_check') {
            abort_if(
                $strictErrors,
                409,
                'Hasil pengiriman sebelumnya perlu diperiksa di kotak masuk sebelum mencoba ulang agar tidak mengirim email ganda.'
            );

            return [
                'payment' => $claimDecision['payment'],
                'sent' => false,
                'alreadySent' => false,
                'message' => 'Pengiriman perlu diperiksa terlebih dahulu.',
            ];
        }
        if ($state === 'processing') {
            abort_if(
                $strictErrors,
                409,
                'Pengiriman email konfirmasi pelunasan sedang diproses. Muat ulang status sebelum mencoba kembali.'
            );

            return [
                'payment' => $claimDecision['payment'],
                'sent' => false,
                'alreadySent' => false,
                'message' => 'Pengiriman sedang berlangsung.',
            ];
        }
        if ($state === 'invalid_recipient') {
            abort_if($strictErrors, 422, 'Alamat email penerima konfirmasi pelunasan belum valid.');

            return [
                'payment' => $claimDecision['payment'],
                'sent' => false,
                'alreadySent' => false,
                'message' => 'Alamat email penerima belum valid.',
            ];
        }

        /** @var InvoicePayment $claimedPayment */
        $claimedPayment = $claimDecision['payment'];
        $recipient = (string) $claimDecision['recipient'];

        $delivery = $this->emailSender->deliverPaymentConfirmation($claimedPayment, $recipient);

        if ($delivery['outcome'] === 'sent') {
            InvoicePayment::whereKey($claimedPayment->id)->update([
                'confirmation_status' => 'sent',
                'confirmation_sent_at' => now(),
                'confirmation_recipient' => $recipient,
                'confirmation_claimed_at' => null,
                'confirmation_error' => null,
            ]);

            return [
                'payment' => $claimedPayment->fresh(),
                'sent' => true,
                'alreadySent' => false,
                'message' => "Email konfirmasi pelunasan berhasil dikirim ke {$recipient}.",
            ];
        }

        if ($delivery['outcome'] === 'needs_check') {
            InvoicePayment::whereKey($claimedPayment->id)->update([
                'confirmation_status' => 'needs_check',
                'confirmation_failed_at' => now(),
                'confirmation_claimed_at' => null,
                'confirmation_error' => $delivery['error'],
            ]);

            abort_if(
                $strictErrors,
                503,
                'Koneksi ke server email terputus setelah pengiriman dimulai. Status ditandai Perlu Diperiksa agar tidak terjadi email ganda.'
            );

            return [
                'payment' => $claimedPayment->fresh(),
                'sent' => false,
                'alreadySent' => false,
                'message' => 'Pengiriman ditandai perlu diperiksa.',
            ];
        }

        InvoicePayment::whereKey($claimedPayment->id)->update([
            'confirmation_status' => 'failed',
            'confirmation_failed_at' => now(),
            'confirmation_claimed_at' => null,
            'confirmation_error' => $delivery['error'],
        ]);

        abort_if(
            $strictErrors,
            503,
            'Email konfirmasi pelunasan gagal dikirim sebelum diterima server email. Status invoice tetap Lunas; silakan coba kirim lagi.'
        );

        return [
            'payment' => $claimedPayment->fresh(),
            'sent' => false,
            'alreadySent' => false,
            'message' => 'Pengiriman email konfirmasi gagal.',
        ];
    }

    /**
     * @param  array<string, mixed>  $charge
     * @return array{va_number: ?string, va_bank: ?string, qris_url: ?string, qris_string: ?string, expires_at: Carbon}
     */
    private function extractChargeDetails(array $charge, string $method, string $channel): array
    {
        $vaNumber = null;
        $vaBank = null;
        $qrisUrl = null;
        $qrisString = null;

        if ($method === 'Virtual Account') {
            if (! empty($charge['permata_va_number'])) {
                $vaNumber = (string) $charge['permata_va_number'];
                $vaBank = 'permata';
            } elseif (! empty($charge['va_numbers'][0]['va_number'])) {
                $vaNumber = (string) $charge['va_numbers'][0]['va_number'];
                $vaBank = strtolower((string) ($charge['va_numbers'][0]['bank'] ?? $channel));
            } else {
                $vaBank = $channel;
            }
        } else {
            $qrisString = isset($charge['qr_string']) ? (string) $charge['qr_string'] : null;
            foreach (($charge['actions'] ?? []) as $action) {
                if (($action['name'] ?? '') === 'generate-qr-code' && ! empty($action['url'])) {
                    $qrisUrl = (string) $action['url'];
                    break;
                }
            }
        }

        $fallbackMinutes = $method === 'QRIS'
            ? (int) config('services.midtrans.qris_expiry_minutes', 30)
            : (int) config('services.midtrans.va_expiry_minutes', 1440);
        $expiresAt = $this->parseMidtransTime($charge['expiry_time'] ?? null) ?? now()->addMinutes($fallbackMinutes);

        return [
            'va_number' => $vaNumber,
            'va_bank' => $vaBank,
            'qris_url' => $qrisUrl,
            'qris_string' => $qrisString,
            'expires_at' => $expiresAt,
        ];
    }

    private function parseMidtransTime(?string $value): ?Carbon
    {
        if (! filled($value)) {
            return null;
        }
        try {
            return Carbon::parse($value, config('app.business_timezone', 'Asia/Jakarta'))->utc();
        } catch (Throwable) {
            return null;
        }
    }

    private function generateProviderOrderId(string $invoiceNumber): string
    {
        return DocumentNumberGenerator::paymentReference($invoiceNumber);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function eventKey(array $payload, bool $signatureValid, string $source = 'webhook'): string
    {
        $parts = [
            $source,
            $signatureValid ? '1' : '0',
            (string) ($payload['order_id'] ?? ''),
            (string) ($payload['transaction_id'] ?? ''),
            strtolower((string) ($payload['transaction_status'] ?? '')),
            strtolower((string) ($payload['fraud_status'] ?? '')),
            (string) ($payload['status_code'] ?? ''),
            (string) ($payload['gross_amount'] ?? ''),
        ];

        return hash('sha256', implode('|', $parts));
    }
}
