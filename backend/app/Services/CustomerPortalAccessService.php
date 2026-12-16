<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\InvoiceDelivery;
use App\Models\InvoicePaymentProof;
use App\Models\SalesOrder;
use App\Models\SpjProject;
use App\Models\User;
use Illuminate\Http\Request;

class CustomerPortalAccessService
{
    private const TOKEN_PREFIX = 'capst1.';

    public const PORTAL_COOKIE_NAME = 'caps_portal_auth';

    public function extractToken(Request $request): ?string
    {
        $candidates = [
            $request->header('X-Customer-Access-Token'),
            $request->query('proof_token'),
            $request->query('access_token'),
            $request->query('token'),
            $request->input('proof_token'),
            $request->input('access_token'),
            $request->input('token'),
        ];

        foreach ($candidates as $candidate) {
            if (is_string($candidate)) {
                $trimmed = trim($candidate);
                if ($trimmed !== '' && strlen($trimmed) <= 512) {
                    return $trimmed;
                }
            }
        }

        return null;
    }

    public function isAuthenticatedCustomerOwner(?User $user, ?int $customerId, ?Customer $customer = null): bool
    {
        if (! $user || strtoupper((string) $user->role) !== 'CLIENT' || ! $customerId) {
            return false;
        }

        $boundId = (int) ($user->customer_id ?? $user->client_id ?? 0);
        if ($boundId > 0) {
            return $boundId === (int) $customerId;
        }

        $customer ??= Customer::query()->select(['id', 'email'])->find($customerId);
        $userEmail = strtolower(trim((string) $user->email));
        $customerEmail = strtolower(trim((string) ($customer?->email ?? '')));
        if ($userEmail === '' || $customerEmail === '' || ! hash_equals($customerEmail, $userEmail)) {
            return false;
        }

        // Fallback email match is allowed only when the email maps unambiguously to a single customer.
        return Customer::query()->whereRaw('LOWER(email) = ?', [$userEmail])->limit(2)->count() === 1;
    }

    public function isAuthorizedForOrder(Request $request, SalesOrder $order): bool
    {
        return $this->resolveAuthorizedOrderContext($request, $order)['authorized'];
    }

    /**
     * Resolves whether the request is authorized as the owner of the order and returns any active InvoiceDelivery bound to the session.
     *
     * @return array{authorized: bool, delivery: ?InvoiceDelivery, source: ?string}
     */
    public function resolveAuthorizedOrderContext(Request $request, SalesOrder $order): array
    {
        $order->loadMissing('customer:id,code,name,email,phone');
        $user = $request->user('sanctum') ?? $request->user();
        if ($this->isAuthenticatedCustomerOwner($user, $order->customer_id, $order->customer)) {
            return [
                'authorized' => true,
                'delivery' => $this->latestActiveDelivery($order),
                'source' => 'account',
            ];
        }

        $token = $this->extractToken($request);
        if ($token === null) {
            $token = $this->extractOrderCookieToken($request, $order);
        }
        if ($token === null && $request->hasSession()) {
            $sessionToken = $request->session()->get('customer_invoice_tokens.'.$order->id);
            if (is_string($sessionToken) && strlen($sessionToken) === 64 && ctype_xdigit($sessionToken)) {
                $token = $sessionToken;
            }
        }
        if ($token === null) {
            return ['authorized' => false, 'delivery' => null, 'source' => null];
        }

        if (strlen($token) === 64 && ctype_xdigit($token)) {
            $delivery = $this->resolveActiveDelivery($order, strtolower($token));

            return [
                'authorized' => $delivery !== null,
                'delivery' => $delivery,
                'source' => $delivery !== null ? 'delivery' : null,
            ];
        }

        if (str_starts_with($token, self::TOKEN_PREFIX)) {
            $payload = $this->verifySignedPayload($token);
            if (! $payload || ($payload['typ'] ?? null) !== 'order') {
                return ['authorized' => false, 'delivery' => null, 'source' => null];
            }

            if ((int) ($payload['oid'] ?? 0) !== (int) $order->id
                || (int) ($payload['cid'] ?? -1) !== (int) ($order->customer_id ?? 0)) {
                return ['authorized' => false, 'delivery' => null, 'source' => null];
            }

            $src = (string) ($payload['src'] ?? 'delivery');
            if ($src === 'creator') {
                $preInvoice = $order->invoice === null
                    && ! $order->relationLoaded('shipment') && $order->shipment === null
                    && in_array($order->status, ['Draft', 'Diajukan Client'], true);

                return [
                    'authorized' => $preInvoice,
                    'delivery' => null,
                    'source' => $preInvoice ? 'creator' : null,
                ];
            }

            if ($src === 'account') {
                // Account-derived credentials strictly require an active authenticated owner session (checked above).
                return ['authorized' => false, 'delivery' => null, 'source' => null];
            }

            $did = (int) ($payload['did'] ?? 0);
            $dth = (string) ($payload['dth'] ?? '');
            $delivery = $did > 0 ? $this->findActiveDeliveryByIdAndHash($order, $did, $dth) : null;

            return [
                'authorized' => $delivery !== null,
                'delivery' => $delivery,
                'source' => $delivery !== null ? 'delivery' : null,
            ];
        }

        return ['authorized' => false, 'delivery' => null, 'source' => null];
    }

    public function isAuthorizedForLegacyProject(Request $request, SpjProject $project): bool
    {
        $customer = $this->resolveLegacyCustomer($project);
        $user = $request->user('sanctum') ?? $request->user();

        return $this->isAuthenticatedCustomerOwner($user, $customer?->id, $customer);
    }

    public function issueOrderToken(
        SalesOrder $order,
        int $ttlSeconds = 43200,
        ?InvoiceDelivery $delivery = null,
        string $source = 'delivery',
        ?int $userId = null,
    ): string {
        $now = now()->timestamp;

        return $this->signPayload([
            'typ' => 'order',
            'src' => $source,
            'uid' => $userId,
            'oid' => (int) $order->id,
            'cid' => (int) ($order->customer_id ?? 0),
            'did' => $delivery ? (int) $delivery->id : null,
            'dth' => $delivery ? substr((string) $delivery->token_hash, 0, 32) : null,
            'iat' => $now,
            'exp' => $now + max(60, $ttlSeconds),
        ]);
    }

    /**
     * Issues a narrow, file-scoped token strictly limited to reading a single InvoicePaymentProof image
     * when bound to a currently active InvoiceDelivery. Never mints an anonymous token without an active InvoiceDelivery.
     */
    public function issueProofFileToken(
        SalesOrder $order,
        InvoicePaymentProof $proof,
        ?InvoiceDelivery $delivery = null,
        int $ttlSeconds = 900,
    ): ?string {
        if ($delivery === null) {
            return null;
        }

        $hashPrefix = substr((string) $delivery->token_hash, 0, 32);
        $activeDelivery = $this->findActiveDeliveryByIdAndHash($order, (int) $delivery->id, $hashPrefix);
        if ($activeDelivery === null) {
            return null;
        }

        $now = now()->timestamp;

        return $this->signPayload([
            'typ' => 'proof_file',
            'oid' => (int) $order->id,
            'cid' => (int) ($order->customer_id ?? 0),
            'pid' => (int) $proof->id,
            'fph' => substr(hash('sha256', (string) $proof->file_path), 0, 24),
            'did' => (int) $activeDelivery->id,
            'dth' => substr((string) $activeDelivery->token_hash, 0, 32),
            'iat' => $now,
            'exp' => $now + max(60, $ttlSeconds),
        ]);
    }

    public function isAuthorizedForProofFile(Request $request, SalesOrder $order, InvoicePaymentProof $proof): bool
    {
        if (! $this->canExposeDeliveredInvoice($order)) {
            return false;
        }

        $requestedVersion = $request->query('v');
        if ($requestedVersion !== null && (string) $requestedVersion !== '' && (int) $requestedVersion !== (int) $proof->id) {
            return false;
        }

        $order->loadMissing('customer:id,code,name,email,phone');
        $user = $request->user('sanctum') ?? $request->user();
        if ($this->isAuthenticatedCustomerOwner($user, $order->customer_id, $order->customer)) {
            return true;
        }

        $queryToken = $request->query('proof_token') ?? $request->query('access_token');
        $token = is_string($queryToken) && trim($queryToken) !== ''
            ? trim($queryToken)
            : $this->extractToken($request);

        if ($token === null || ! str_starts_with($token, self::TOKEN_PREFIX)) {
            return false;
        }

        $payload = $this->verifySignedPayload($token);
        if (! $payload || ($payload['typ'] ?? null) !== 'proof_file') {
            return false;
        }

        if ((int) ($payload['oid'] ?? 0) !== (int) $order->id
            || (int) ($payload['cid'] ?? -1) !== (int) ($order->customer_id ?? 0)
            || (int) ($payload['pid'] ?? 0) !== (int) $proof->id) {
            return false;
        }

        $expectedFileHash = substr(hash('sha256', (string) $proof->file_path), 0, 24);
        if (! hash_equals($expectedFileHash, (string) ($payload['fph'] ?? ''))) {
            return false;
        }

        $did = (int) ($payload['did'] ?? 0);
        $dth = (string) ($payload['dth'] ?? '');
        if ($did <= 0 || $dth === '') {
            return false;
        }

        return $this->findActiveDeliveryByIdAndHash($order, $did, $dth) !== null;
    }

    public function buildOrderDeliveryCookieValue(Request $request, SalesOrder $order, string $plainHexToken): string
    {
        $existing = $this->readSignedCookieTokens($request);
        $existing[(string) $order->id] = strtolower($plainHexToken);
        if (count($existing) > 5) {
            $existing = array_slice($existing, -5, 5, true);
        }
        $now = now()->timestamp;

        return $this->signPayload([
            'typ' => 'cookie_map',
            'map' => $existing,
            'iat' => $now,
            'exp' => $now + 86400,
        ]);
    }

    private function extractOrderCookieToken(Request $request, SalesOrder $order): ?string
    {
        $map = $this->readSignedCookieTokens($request);
        $candidate = $map[(string) $order->id] ?? null;

        return is_string($candidate) && strlen($candidate) === 64 && ctype_xdigit($candidate)
            ? strtolower($candidate)
            : null;
    }

    /**
     * @return array<string, string>
     */
    private function readSignedCookieTokens(Request $request): array
    {
        $raw = $request->cookies->get(self::PORTAL_COOKIE_NAME);
        if (! is_string($raw) || ! str_starts_with($raw, self::TOKEN_PREFIX)) {
            return [];
        }

        $payload = $this->verifySignedPayload($raw);
        if (! $payload || ($payload['typ'] ?? null) !== 'cookie_map' || ! is_array($payload['map'] ?? null)) {
            return [];
        }

        $clean = [];
        foreach ($payload['map'] as $orderId => $hexToken) {
            if (is_string($hexToken) && strlen($hexToken) === 64 && ctype_xdigit($hexToken)) {
                $clean[(string) $orderId] = strtolower($hexToken);
            }
        }

        return $clean;
    }

    public function issueLegacyToken(SpjProject $project, int $ttlSeconds = 43200): string
    {
        $customer = $this->resolveLegacyCustomer($project);
        $now = now()->timestamp;

        return $this->signPayload([
            'typ' => 'legacy',
            'src' => 'account',
            'prj' => (string) $project->project_id,
            'cid' => (int) ($customer?->id ?? 0),
            'iat' => $now,
            'exp' => $now + max(60, $ttlSeconds),
        ]);
    }

    /**
     * Resolves an active InvoiceDelivery from a pasted 64-hex token or /invoice-access/{token} link.
     * Knowing only an email address or phone number NEVER satisfies ownership verification.
     */
    public function resolveActiveDeliveryForCredential(SalesOrder $order, string $rawCredential): ?InvoiceDelivery
    {
        $hexToken = $this->extractDeliveryTokenFromInput($rawCredential);
        if ($hexToken === null) {
            return null;
        }

        return $this->resolveActiveDelivery($order, $hexToken);
    }

    private function extractDeliveryTokenFromInput(string $rawCredential): ?string
    {
        $trimmed = trim($rawCredential);
        if ($trimmed === '') {
            return null;
        }

        if (preg_match('/^[a-f0-9]{64}$/i', $trimmed) === 1) {
            return strtolower($trimmed);
        }

        if (preg_match('~/invoice-access/([a-f0-9]{64})(?:$|[/?#&])~i', $trimmed, $matches) === 1) {
            return strtolower($matches[1]);
        }

        if (preg_match('/(?:^|[?&])token=([a-f0-9]{64})(?:$|[&#])/i', $trimmed, $matches) === 1) {
            return strtolower($matches[1]);
        }

        return null;
    }

    /**
     * Determines whether the order's invoice has an unrevoked delivery eligible to be shown to its authorized owner.
     * If Finance explicitly revoked the latest sent delivery, returns false even if the order was already paid.
     */
    public function canExposeDeliveredInvoice(SalesOrder $order): bool
    {
        $invoiceNumber = InvoiceDelivery::invoiceNumberFor($order);
        if ($invoiceNumber === null) {
            return false;
        }

        $latestSent = InvoiceDelivery::query()
            ->where('sales_order_id', $order->id)
            ->where('invoice_number', $invoiceNumber)
            ->where('status', 'sent')
            ->latest('id')
            ->first();

        if (! $latestSent || $latestSent->revoked_at !== null) {
            return false;
        }

        $hasActiveDelivery = InvoiceDelivery::active()
            ->where('sales_order_id', $order->id)
            ->where('invoice_number', $invoiceNumber)
            ->exists();

        return $hasActiveDelivery || $order->isPaid();
    }

    public function maskOrderVerificationHint(SalesOrder $order): ?string
    {
        if (InvoiceEmailSender::usesDefaultRecipient()) {
            $defaultRecipient = InvoiceEmailSender::recipientFor(null);
            if ($defaultRecipient) {
                return $this->formatMaskedHint($defaultRecipient, null);
            }
        }

        $order->loadMissing('customer:id,email,phone');
        $email = $this->collectOrderEmails($order)[0] ?? null;
        $phone = $this->collectOrderPhones($order)[0] ?? null;

        return $this->formatMaskedHint($email, $phone);
    }

    public function maskLegacyVerificationHint(SpjProject $project): ?string
    {
        if (InvoiceEmailSender::usesDefaultRecipient()) {
            $defaultRecipient = InvoiceEmailSender::recipientFor(null);
            if ($defaultRecipient) {
                return $this->formatMaskedHint($defaultRecipient, null);
            }
        }

        $customer = $this->resolveLegacyCustomer($project);
        $meta = is_array($project->metadata) ? $project->metadata : [];
        $email = strtolower(trim((string) ($meta['customer_email'] ?? $customer?->email ?? ''))) ?: null;
        $phone = $this->normalizePhone((string) ($meta['customer_phone'] ?? $customer?->phone ?? ''));

        return $this->formatMaskedHint($email, $phone);
    }

    public function resolveActiveDelivery(SalesOrder $order, string $plainHexToken): ?InvoiceDelivery
    {
        $invoiceNumber = InvoiceDelivery::invoiceNumberFor($order);
        if ($invoiceNumber === null) {
            return null;
        }

        $delivery = InvoiceDelivery::active()
            ->with('customer:id,email')
            ->where('sales_order_id', $order->id)
            ->where('invoice_number', $invoiceNumber)
            ->where('token_hash', hash('sha256', strtolower($plainHexToken)))
            ->first();

        if (! $delivery || ! $delivery->customer) {
            return null;
        }

        if ((int) $delivery->customer_id !== (int) $order->customer_id
            || ! InvoiceEmailSender::recipientMatches($delivery, $delivery->customer->email)) {
            return null;
        }

        return $delivery;
    }

    public function latestActiveDelivery(SalesOrder $order): ?InvoiceDelivery
    {
        $invoiceNumber = InvoiceDelivery::invoiceNumberFor($order);
        if ($invoiceNumber === null) {
            return null;
        }

        $delivery = InvoiceDelivery::active()
            ->with('customer:id,email')
            ->where('sales_order_id', $order->id)
            ->where('invoice_number', $invoiceNumber)
            ->latest('id')
            ->first();

        if (! $delivery || ! $delivery->customer) {
            return null;
        }

        if ((int) $delivery->customer_id !== (int) $order->customer_id
            || ! InvoiceEmailSender::recipientMatches($delivery, $delivery->customer->email)) {
            return null;
        }

        return $delivery;
    }

    private function findActiveDeliveryByIdAndHash(SalesOrder $order, int $deliveryId, string $hashPrefix): ?InvoiceDelivery
    {
        if ($deliveryId <= 0 || strlen($hashPrefix) < 16) {
            return null;
        }

        $invoiceNumber = InvoiceDelivery::invoiceNumberFor($order);
        if ($invoiceNumber === null) {
            return null;
        }

        $delivery = InvoiceDelivery::active()
            ->with('customer:id,email')
            ->where('id', $deliveryId)
            ->where('sales_order_id', $order->id)
            ->where('invoice_number', $invoiceNumber)
            ->first();

        if (! $delivery || ! $delivery->customer) {
            return null;
        }

        if (! hash_equals(substr((string) $delivery->token_hash, 0, 32), $hashPrefix)) {
            return null;
        }

        if ((int) $delivery->customer_id !== (int) $order->customer_id
            || ! InvoiceEmailSender::recipientMatches($delivery, $delivery->customer->email)) {
            return null;
        }

        return $delivery;
    }

    /**
     * @return list<string>
     */
    private function collectOrderEmails(SalesOrder $order): array
    {
        return collect([
            $order->details['email'] ?? null,
            $order->details['customerProfile']['email'] ?? null,
            $order->customer?->email,
        ])->map(fn ($value) => strtolower(trim((string) $value)))
            ->filter(fn (string $value) => $value !== '' && str_contains($value, '@'))
            ->unique()
            ->values()
            ->all();
    }

    /**
     * @return list<string>
     */
    private function collectOrderPhones(SalesOrder $order): array
    {
        return collect([
            $order->details['phone'] ?? null,
            $order->details['customerProfile']['phone'] ?? null,
            $order->customer?->phone,
        ])->map(fn ($value) => $this->normalizePhone((string) $value))
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    private function normalizePhone(string $raw): ?string
    {
        $digits = preg_replace('/\D+/', '', $raw) ?? '';
        if ($digits === '') {
            return null;
        }

        if (str_starts_with($digits, '62')) {
            $digits = '0'.substr($digits, 2);
        } elseif (str_starts_with($digits, '8')) {
            $digits = '0'.$digits;
        }

        if (strlen($digits) < 8 || strlen($digits) > 16) {
            return null;
        }

        return $digits;
    }

    public function resolveLegacyCustomer(SpjProject $project): ?Customer
    {
        if (! empty($project->customer_code)) {
            $byCode = Customer::query()->where('code', $project->customer_code)->first();
            if ($byCode) {
                return $byCode;
            }
        }

        $name = trim((string) $project->customer_name);
        if ($name !== '') {
            return Customer::query()->whereRaw('LOWER(name) = ?', [strtolower($name)])->first();
        }

        return null;
    }

    private function formatMaskedHint(?string $email, ?string $phone): ?string
    {
        $parts = [];
        if ($email && str_contains($email, '@')) {
            [$local, $domain] = explode('@', $email, 2);
            $prefix = substr($local, 0, min(2, strlen($local)));
            $parts[] = $prefix.'***@'.$domain;
        }
        if ($phone && strlen($phone) >= 8) {
            $parts[] = substr($phone, 0, 4).'****'.substr($phone, -2);
        }

        return $parts ? implode(' atau ', $parts) : null;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function signPayload(array $payload): string
    {
        $encoded = $this->base64UrlEncode((string) json_encode($payload, JSON_UNESCAPED_SLASHES));
        $sig = $this->base64UrlEncode(hash_hmac('sha256', $encoded, $this->signingKey(), true));

        return self::TOKEN_PREFIX.$encoded.'.'.$sig;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function verifySignedPayload(string $token): ?array
    {
        $body = substr($token, strlen(self::TOKEN_PREFIX));
        $parts = explode('.', $body, 2);
        if (count($parts) !== 2 || $parts[0] === '' || $parts[1] === '') {
            return null;
        }

        [$encoded, $providedSig] = $parts;
        $expectedSig = $this->base64UrlEncode(hash_hmac('sha256', $encoded, $this->signingKey(), true));
        if (! hash_equals($expectedSig, $providedSig)) {
            return null;
        }

        $decoded = json_decode($this->base64UrlDecode($encoded), true);
        if (! is_array($decoded)) {
            return null;
        }

        $exp = (int) ($decoded['exp'] ?? 0);
        if ($exp <= now()->timestamp) {
            return null;
        }

        return $decoded;
    }

    private function signingKey(): string
    {
        $rawKey = (string) config('app.key', '');
        if (str_starts_with($rawKey, 'base64:')) {
            $decoded = base64_decode(substr($rawKey, 7), true);
            if ($decoded !== false) {
                $rawKey = $decoded;
            }
        }

        return hash_hmac('sha256', 'caps-customer-portal-v1', $rawKey, true);
    }

    private function base64UrlEncode(string $binary): string
    {
        return rtrim(strtr(base64_encode($binary), '+/', '-_'), '=');
    }

    private function base64UrlDecode(string $encoded): string
    {
        $padded = strtr($encoded, '-_', '+/');
        $mod = strlen($padded) % 4;
        if ($mod > 0) {
            $padded .= str_repeat('=', 4 - $mod);
        }

        $decoded = base64_decode($padded, true);

        return $decoded === false ? '' : $decoded;
    }
}
