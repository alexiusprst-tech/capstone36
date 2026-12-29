<?php

namespace App\Services;

use App\Exceptions\ConfirmationDeliveryUncertainException;
use App\Models\InvoiceDelivery;
use App\Models\InvoicePayment;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Mail\Mailer;
use Illuminate\Mail\Message;
use Illuminate\Support\ConfigurationUrlParser;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\Exception\UnexpectedResponseException;
use Symfony\Component\Mailer\Transport\Smtp\SmtpTransport;
use Symfony\Component\Mailer\Transport\Smtp\Stream\SocketStream;
use Throwable;

class InvoiceEmailSender
{
    public static function usesDefaultRecipient(): bool
    {
        return in_array(config('mail.invoice_mailer'), ['mailtrap_demo', 'mailtrap_sandbox', 'smtp'], true)
            && (bool) config('services.mailtrap_demo.use_default');
    }

    public static function recipientFor(?string $customerEmail): ?string
    {
        $email = trim((string) (self::usesDefaultRecipient() ? config('services.mailtrap_demo.recipient') : $customerEmail));

        return $email === '' ? null : $email;
    }

    public static function recipientMatches(InvoiceDelivery $delivery, ?string $customerEmail): bool
    {
        return $delivery->default_recipient
            ? self::usesDefaultRecipient() && $delivery->recipient === self::recipientFor(null)
            : $delivery->recipient === trim((string) $customerEmail);
    }

    public static function channelFor(?string $recipient): string
    {
        $mailer = config('mail.invoice_mailer');
        if ($mailer === 'mailtrap_demo') {
            $allowed = trim((string) config('services.mailtrap_demo.recipient'));

            return filled($recipient) && $allowed !== '' && strcasecmp($recipient, $allowed) === 0
                ? 'mailtrap_demo' : 'mailtrap_sandbox';
        }

        return $mailer === 'mailtrap_sandbox' ? 'mailtrap_sandbox' : 'smtp';
    }

    public function send(InvoiceDelivery $delivery, string $token): bool
    {
        $appUrl = rtrim((string) config('app.url'), '/');
        if (! filter_var($appUrl, FILTER_VALIDATE_URL)
            || ! in_array(parse_url($appUrl, PHP_URL_SCHEME), ['https', 'http'], true)) {
            return false;
        }

        $url = $appUrl.route('invoice.customer.access', ['token' => $token], false);
        $order = $delivery->relationLoaded('order') ? $delivery->order : $delivery->order()->first();
        $orderNumber = $order?->order_number;
        $portalUrl = $appUrl.'/portal?tab=tracking'.($orderNumber ? '&order='.rawurlencode($orderNumber).'&token='.$token : '');
        $totalAmount = is_numeric($order?->invoice['totalAmount'] ?? null)
            ? 'Rp '.number_format((float) $order->invoice['totalAmount'], 0, ',', '.')
            : null;
        $dueDate = $order?->invoice['dueDate'] ?? null;
        $expires = $delivery->expires_at->copy()->timezone(config('app.business_timezone'))->format('d/m/Y H:i T');
        $summaryLines = array_filter([
            "Pemberitahuan Tagihan Invoice {$delivery->invoice_number} dari CV Alpharo Artha Jaya.",
            $orderNumber ? "Nomor Order: {$orderNumber}" : null,
            $totalAmount ? "Total Tagihan: {$totalAmount}" : null,
            $dueDate ? "Jatuh Tempo: {$dueDate}" : null,
        ]);
        if (InvoicePaymentService::manualDemoEnabled()) {
            $portalHint = "Gunakan tautan pribadi di bawah untuk memilih QRIS atau Virtual Account, menyelesaikan simulasi di simulator Midtrans Sandbox, lalu mengunggah bukti pembayaran. Gunakan simulator tanpa dana sungguhan. Finance akan memeriksa bukti dan mengonfirmasi status invoice. Lihat status di {$portalUrl}.";
        } else {
            $portalHint = $orderNumber
                ? "Segera lakukan pembayaran melalui Portal Sistem CV Alpharo Artha Jaya ({$portalUrl}), masukkan Nomor Order {$orderNumber}, lalu pilih metode Virtual Account atau QRIS untuk menyelesaikan pembayaran."
                : "Segera lakukan pembayaran melalui Portal Sistem CV Alpharo Artha Jaya ({$portalUrl}) menggunakan Virtual Account atau QRIS.";
        }
        $body = implode("\n", $summaryLines)."\n\n{$portalHint}\n\nAtau buka langsung halaman tagihan Anda melalui tautan pribadi berikut:\n{$url}\n\nTautan berlaku sampai {$expires}. Simpan tautan ini untuk Anda sendiri.";
        $subject = 'Invoice '.$delivery->invoice_number;
        try {
            if ($delivery->channel === 'mailtrap_demo') {
                if (self::channelFor($delivery->recipient) !== 'mailtrap_demo') {
                    return false;
                }

                return $this->sendViaMailtrap('https://send.api.mailtrap.io/api/send',
                    config('services.mailtrap_demo.token'), 'hello@demomailtrap.co',
                    $delivery->recipient, '[Uji CAPS-26] '.$subject, "Email uji pengiriman invoice.\n\n".$body);
            }
            if ($delivery->channel === 'mailtrap_sandbox') {
                $inbox = (string) config('services.mailtrap_sandbox.inbox_id');
                if (! preg_match('/^[1-9][0-9]*$/D', $inbox)) {
                    return false;
                }

                return $this->sendViaMailtrap('https://sandbox.api.mailtrap.io/api/send/'.$inbox,
                    config('services.mailtrap_sandbox.token'), config('mail.from.address'),
                    $delivery->recipient, $subject, $body);
            }

            return $this->sendViaSmtp(config('mail.invoice_mailer'), $delivery->recipient, $subject, $body);
        } catch (Throwable $error) {
            // Transport diagnostics can contain credentials or the private invoice URL; log only sanitized metadata.
            Log::warning('invoice_delivery_email_failed', [
                'delivery_id' => $delivery->id,
                'channel' => $delivery->channel,
                'exception' => $error::class,
            ]);

            return false;
        }
    }

    /**
     * Deliver payment confirmation email and classify outcome into:
     * - 'sent': mailer explicitly accepted the message
     * - 'failed': failed definitively before mailer accepted the message (safe to retry)
     * - 'needs_check': connection dropped / read timed out after request started, so delivery outcome is uncertain
     *
     * @return array{outcome: 'sent'|'failed'|'needs_check', error: ?string}
     */
    public function deliverPaymentConfirmation(InvoicePayment $payment, string $recipient): array
    {
        try {
            $sent = $this->sendPaymentConfirmation($payment, $recipient);
            if (! $sent) {
                Log::warning('payment_confirmation_email_rejected', [
                    'payment_id' => $payment->id,
                    'channel' => self::channelFor($recipient),
                ]);
            }

            return $sent
                ? ['outcome' => 'sent', 'error' => null]
                : ['outcome' => 'failed', 'error' => 'Pengiriman email ditolak atau gagal sebelum diterima server email.'];
        } catch (ConfirmationDeliveryUncertainException $uncertain) {
            Log::warning('payment_confirmation_email_uncertain', [
                'payment_id' => $payment->id,
                'channel' => self::channelFor($recipient),
                'exception' => $uncertain::class,
            ]);

            return [
                'outcome' => 'needs_check',
                'error' => $uncertain->getMessage() ?: 'Koneksi ke server email terputus setelah pengiriman dimulai; periksa kotak masuk penerima.',
            ];
        } catch (Throwable $error) {
            $uncertain = $this->isUncertainPostSendError($error);
            Log::warning($uncertain ? 'payment_confirmation_email_uncertain' : 'payment_confirmation_email_failed', [
                'payment_id' => $payment->id,
                'channel' => self::channelFor($recipient),
                'exception' => $error::class,
            ]);

            if ($uncertain) {
                return [
                    'outcome' => 'needs_check',
                    'error' => 'Respons server email terputus sebelum konfirmasi diterima; periksa kotak masuk penerima.',
                ];
            }

            return [
                'outcome' => 'failed',
                'error' => 'Gagal menghubungi server email sebelum pesan diterima.',
            ];
        }
    }

    public function sendPaymentConfirmation(InvoicePayment $payment, string $recipient): bool
    {
        $channel = self::channelFor($recipient);
        $paidAt = ($payment->paid_at ?? now())->copy()->timezone(config('app.business_timezone', 'Asia/Jakarta'))->format('d/m/Y H:i T');
        $amount = 'Rp '.number_format($payment->amount, 0, ',', '.');
        $subject = 'Konfirmasi Pelunasan Invoice '.$payment->invoice_number;
        $body = "Pembayaran untuk Invoice {$payment->invoice_number} telah kami terima dan diverifikasi LUNAS.\n\n"
            ."Nominal: {$amount}\n"
            ."Metode: {$payment->payment_method} (".strtoupper($payment->payment_channel).")\n"
            ."Referensi: {$payment->provider_order_id}\n"
            ."Waktu Verifikasi: {$paidAt}\n\n"
            ."Terima kasih atas pembayaran Anda.\nCV Alpharo Artha Jaya";

        try {
            if ($channel === 'mailtrap_demo') {
                return $this->sendViaMailtrap('https://send.api.mailtrap.io/api/send',
                    config('services.mailtrap_demo.token'), 'hello@demomailtrap.co',
                    $recipient, '[Uji CAPS-29] '.$subject, $body);
            }
            if ($channel === 'mailtrap_sandbox') {
                $inbox = (string) config('services.mailtrap_sandbox.inbox_id');
                if (! preg_match('/^[1-9][0-9]*$/D', $inbox)) {
                    return false;
                }

                return $this->sendViaMailtrap('https://sandbox.api.mailtrap.io/api/send/'.$inbox,
                    config('services.mailtrap_sandbox.token'), config('mail.from.address'),
                    $recipient, $subject, $body);
            }

            return $this->sendViaSmtp(config('mail.invoice_mailer'), $recipient, $subject, $body);
        } catch (ConfirmationDeliveryUncertainException $uncertain) {
            throw $uncertain;
        } catch (Throwable $error) {
            if ($this->isUncertainPostSendError($error)) {
                throw new ConfirmationDeliveryUncertainException(
                    'Respons server email terputus setelah pengiriman dimulai.',
                    0,
                    $error,
                );
            }

            return false;
        }
    }

    private function isUncertainPostSendError(Throwable $error): bool
    {
        if ($error instanceof ConfirmationDeliveryUncertainException) {
            return true;
        }

        // Explicit SMTP 4xx/5xx server rejection (e.g. RCPT TO or DATA explicitly refused by server) is safe to retry.
        if ($error instanceof UnexpectedResponseException) {
            return false;
        }

        $msg = strtolower($error->getMessage());
        if (str_contains($msg, 'connection could not be established')
            || str_contains($msg, 'unable to connect with starttls')
            || str_contains($msg, 'could not connect')
            || str_contains($msg, 'connection refused')
            || str_contains($msg, 'connection timed out')
            || str_contains($msg, 'could not resolve host')) {
            return false;
        }

        if ($error instanceof TransportExceptionInterface) {
            $debug = $error->getDebug();
            if ($debug !== '') {
                // Only uncertain once SMTP entered DATA phase (> DATA and < 354) before losing response/connection.
                return preg_match('/\] > DATA\b/i', $debug) === 1
                    && preg_match('/\] < 354\b/', $debug) === 1;
            }

            return str_contains($msg, 'timed out')
                || str_contains($msg, 'closed unexpectedly')
                || str_contains($msg, 'unable to read from connection')
                || str_contains($msg, 'unable to write bytes');
        }

        if ($error instanceof ConnectionException
            || str_contains($msg, 'operation timed out')
            || (str_contains($msg, 'connection to ') && str_contains($msg, ' timed out'))
            || str_contains($msg, 'connection reset by peer')
            || str_contains($msg, 'broken pipe')
            || str_contains($msg, 'eof')) {
            return true;
        }

        return false;
    }

    private function sendViaMailtrap(string $endpoint, ?string $token, ?string $from, string $recipient, string $subject, string $body): bool
    {
        if (! filled($token) || ! filled($from)) {
            return false;
        }

        $response = Http::withToken($token)->acceptJson()->withoutRedirecting()
            ->connectTimeout(5)->timeout(10)
            ->post($endpoint, [
                'from' => array_filter(['email' => $from, 'name' => config('mail.from.name')]),
                'to' => [['email' => $recipient]],
                'subject' => $subject,
                'text' => $body,
            ]);

        $payload = $response->json();

        if ($response->successful()) {
            if (is_array($payload) && array_key_exists('success', $payload) && is_bool($payload['success'])) {
                return $payload['success'];
            }

            throw new ConfirmationDeliveryUncertainException(
                'Respons server email tidak memuat konfirmasi pengiriman yang dapat dibaca; periksa kotak masuk penerima.'
            );
        }

        if ($this->isExplicitMailtrapRejection($response->status(), $payload)) {
            Log::warning('mailtrap_api_rejected', [
                'host' => parse_url($endpoint, PHP_URL_HOST),
                'http_status' => $response->status(),
                'reason' => $this->mailtrapErrorReason($payload),
            ]);

            return false;
        }

        throw new ConfirmationDeliveryUncertainException(
            sprintf('Gateway atau server email mengembalikan HTTP %d setelah permintaan dikirim; periksa kotak masuk penerima.', $response->status())
        );
    }

    private function isExplicitMailtrapRejection(int $status, mixed $payload): bool
    {
        if ($status < 400 || $status >= 500 || $status === 408) {
            return false;
        }

        if (! is_array($payload)) {
            return in_array($status, [401, 403, 422, 429], true);
        }

        return ($payload['success'] ?? null) === false
            || ! empty($payload['errors'])
            || ! empty($payload['error']);
    }

    private function mailtrapErrorReason(mixed $payload): ?string
    {
        if (! is_array($payload)) {
            return null;
        }

        $raw = is_array($payload['errors'] ?? null)
            ? ($payload['errors'][0] ?? null)
            : ($payload['error'] ?? null);

        if (! is_string($raw) || trim($raw) === '') {
            return null;
        }

        $sanitized = preg_replace('/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i', '[redacted-email]', trim($raw));

        return mb_substr((string) $sanitized, 0, 160);
    }

    private function sendViaSmtp(string $mailer, string $recipient, string $subject, string $body): bool
    {
        $config = config('mail.mailers.'.$mailer, []);
        $effective = (new ConfigurationUrlParser)->parseConfiguration($config);
        $transport = empty($config['url']) ? ($effective['transport'] ?? null) : ($effective['driver'] ?? null);
        if ($transport !== 'smtp' || isset($effective['to']['address']) || config('mail.to.address')) {
            return false;
        }
        $client = Mail::mailer($mailer);
        if ($client instanceof Mailer) {
            $smtp = $client->getSymfonyTransport();
            if ($smtp instanceof SmtpTransport) {
                $stream = $smtp->getStream();
                if ($stream instanceof SocketStream) {
                    $timeoutSeconds = isset($config['timeout']) && is_numeric($config['timeout'])
                        ? max(0.2, (float) $config['timeout'])
                        : 10.0;
                    $stream->setTimeout($timeoutSeconds);
                }
            }
        }

        return $client->raw($body, function (Message $message) use ($recipient, $subject) {
            $message->to($recipient)->subject($subject);
        }) !== null;
    }
}
