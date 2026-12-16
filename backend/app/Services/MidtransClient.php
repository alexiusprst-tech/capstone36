<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use RuntimeException;

class MidtransClient
{
    public const SUPPORTED_VA_BANKS = ['bca', 'bni', 'bri', 'permata'];

    public function isConfigured(): bool
    {
        return filled(config('services.midtrans.server_key'));
    }

    public function baseUrl(): string
    {
        return config('services.midtrans.is_production')
            ? 'https://api.midtrans.com'
            : 'https://api.sandbox.midtrans.com';
    }

    /**
     * Create a Virtual Account charge via Midtrans Core API.
     *
     * @param  array<string, mixed>  $customer
     * @return array<string, mixed>
     */
    public function chargeVirtualAccount(
        string $providerOrderId,
        int $amount,
        string $bank,
        array $customer = [],
        ?int $expiryMinutes = null,
    ): array {
        $bank = strtolower($bank);
        if (! in_array($bank, self::SUPPORTED_VA_BANKS, true)) {
            throw new RuntimeException('Bank Virtual Account tidak didukung.');
        }

        $expiry = max(15, $expiryMinutes ?? (int) config('services.midtrans.va_expiry_minutes', 1440));
        $payload = [
            'transaction_details' => [
                'order_id' => $providerOrderId,
                'gross_amount' => $amount,
            ],
            'customer_details' => array_filter([
                'first_name' => mb_substr(trim((string) ($customer['name'] ?? 'Customer')), 0, 50),
                'email' => $customer['email'] ?? null,
                'phone' => $customer['phone'] ?? null,
            ]),
            'custom_expiry' => [
                'expiry_duration' => $expiry,
                'unit' => 'minute',
            ],
        ];

        $payload['payment_type'] = 'bank_transfer';
        $payload['bank_transfer'] = ['bank' => $bank];

        return $this->post('/v2/charge', $payload);
    }

    /**
     * Create a QRIS charge via Midtrans Core API.
     *
     * @param  array<string, mixed>  $customer
     * @return array<string, mixed>
     */
    public function chargeQris(
        string $providerOrderId,
        int $amount,
        array $customer = [],
        ?int $expiryMinutes = null,
    ): array {
        $expiry = max(5, $expiryMinutes ?? (int) config('services.midtrans.qris_expiry_minutes', 30));
        $payload = [
            'payment_type' => 'qris',
            'transaction_details' => [
                'order_id' => $providerOrderId,
                'gross_amount' => $amount,
            ],
            'qris' => [
                'acquirer' => 'gopay',
            ],
            'customer_details' => array_filter([
                'first_name' => mb_substr(trim((string) ($customer['name'] ?? 'Customer')), 0, 50),
                'email' => $customer['email'] ?? null,
                'phone' => $customer['phone'] ?? null,
            ]),
            'custom_expiry' => [
                'expiry_duration' => $expiry,
                'unit' => 'minute',
            ],
        ];

        return $this->post('/v2/charge', $payload);
    }

    /**
     * Fetch authoritative transaction status from Midtrans Core API.
     *
     * @return array<string, mixed>
     */
    public function status(string $providerOrderId): array
    {
        $serverKey = (string) config('services.midtrans.server_key');
        if ($serverKey === '') {
            throw new RuntimeException('Kredensial Midtrans Server Key belum dikonfigurasi.');
        }

        $response = Http::withBasicAuth($serverKey, '')
            ->acceptJson()
            ->connectTimeout(5)
            ->timeout(15)
            ->get($this->baseUrl().'/v2/'.rawurlencode($providerOrderId).'/status');

        $data = $response->json();
        if (! $response->successful() || ! is_array($data) || ($data['order_id'] ?? null) !== $providerOrderId
            || empty($data['transaction_status']) || ! isset($data['gross_amount'])) {
            throw new RuntimeException('Gagal memeriksa status transaksi di Midtrans.');
        }

        return $data;
    }

    /**
     * Verify the notification with the merchant's dedicated Signature Secret Key.
     *
     * @param  array<string, mixed>  $payload
     */
    public function verifySignature(array $payload): bool
    {
        $secret = (string) config('services.midtrans.signature_secret_key');
        $signature = (string) ($payload['signature_key'] ?? '');
        $orderId = (string) ($payload['order_id'] ?? '');
        $statusCode = (string) ($payload['status_code'] ?? '');
        $grossAmount = (string) ($payload['gross_amount'] ?? '');

        if ($secret === '' || $signature === '' || $orderId === '' || $statusCode === '' || $grossAmount === '') {
            return false;
        }

        $expected = hash('sha512', $orderId.$statusCode.$grossAmount.$secret);

        return hash_equals($expected, strtolower($signature));
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function post(string $path, array $payload): array
    {
        $serverKey = (string) config('services.midtrans.server_key');
        if ($serverKey === '') {
            throw new RuntimeException('Kredensial Midtrans Server Key belum dikonfigurasi.');
        }

        $response = Http::withBasicAuth($serverKey, '')
            ->acceptJson()
            ->asJson()
            ->connectTimeout(5)
            ->timeout(15)
            ->post($this->baseUrl().$path, $payload);

        $data = $response->json();
        $providerCode = (int) ($data['status_code'] ?? $response->status());
        if (in_array($providerCode, [401, 403], true)) {
            $reason = $providerCode === 403
                ? 'Periksa izin Core API pada Server Key. Pembuatan VA dan QRIS membutuhkan Write.'
                : 'Periksa Server Key dan environment merchant.';
            throw new RuntimeException('Midtrans menolak akses pembuatan transaksi. '.$reason, $providerCode);
        }
        if (! is_array($data)) {
            throw new RuntimeException('Respons Midtrans tidak valid.');
        }

        $code = (string) ($data['status_code'] ?? '');
        if (! $response->successful() || ! in_array($code, ['200', '201'], true)) {
            $message = (string) ($data['status_message'] ?? 'Midtrans menolak pembuatan transaksi.');
            throw new RuntimeException('Midtrans: '.$message);
        }

        return $data;
    }
}
