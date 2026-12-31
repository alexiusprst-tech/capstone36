<?php

namespace App\Services\Concerns;

use App\Services\OperationalStorage;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

trait InteractsWithMidtransPayments
{
    /**
     * @param  array<string, string>  $extraHeaders
     */
    protected function streamStoredProofFile(
        string $filePath,
        string $mimeType,
        string $downloadPrefix,
        int $proofId,
        string $notFoundMessage,
        array $extraHeaders = [],
    ): StreamedResponse {
        $disk = OperationalStorage::privateDisk();
        abort_unless($disk->exists($filePath), 404, $notFoundMessage);
        $extension = $mimeType === 'image/png' ? 'png' : 'jpg';

        return $disk->response($filePath, $downloadPrefix.$proofId.'.'.$extension, [
            'Content-Type' => $mimeType,
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            ...$extraHeaders,
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function matchesAmount(Model $payment, array $data): bool
    {
        return preg_match('/^'.(int) $payment->getAttribute('amount').'(?:\.0+)?$/D', (string) ($data['gross_amount'] ?? '')) === 1
            && strtoupper((string) ($data['currency'] ?? 'IDR')) === (string) $payment->getAttribute('currency');
    }

    /**
     * @param  array<string, mixed>  $charge
     * @return array{va_number: ?string, va_bank: ?string, qris_url: ?string, qris_string: ?string, expires_at: Carbon}
     */
    protected function extractChargeDetails(array $charge, string $method, string $channel): array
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

    protected function parseMidtransTime(?string $value): ?Carbon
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

    /**
     * @param  array<string, mixed>  $payload
     */
    protected function mapMidtransStatus(array $payload): ?string
    {
        $txStatus = strtolower((string) ($payload['transaction_status'] ?? ''));
        $fraudStatus = strtolower((string) ($payload['fraud_status'] ?? ''));

        return match (true) {
            $txStatus === 'settlement' => 'paid',
            $txStatus === 'capture' && ($fraudStatus === '' || $fraudStatus === 'accept') => 'paid',
            $txStatus === 'pending' => 'pending',
            $txStatus === 'expire' => 'expired',
            $txStatus === 'cancel' => 'cancelled',
            in_array($txStatus, ['deny', 'failure'], true) => 'failed',
            default => null,
        };
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    protected function eventKey(array $payload, bool $signatureValid, string $source = 'webhook'): string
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
