<?php

namespace App\Http\Controllers\Api\Concerns;

use App\Services\MidtransClient;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;

trait FiltersMidtransPayments
{
    protected function applyEffectivePaymentStatusFilter(Builder $query, string $status, CarbonInterface $now): void
    {
        if ($status === 'failed') {
            $query->whereIn('status', ['failed', 'cancelled']);
        } elseif ($status === 'expired') {
            $query->where(function (Builder $q) use ($now) {
                $q->where('status', 'expired')
                    ->orWhere(function (Builder $sq) use ($now) {
                        $sq->where('status', 'pending')
                            ->whereNotNull('expires_at')
                            ->where('expires_at', '<=', $now);
                    });
            });
        } elseif ($status === 'pending') {
            $query->where('status', 'pending')
                ->where(function (Builder $q) use ($now) {
                    $q->whereNull('expires_at')
                        ->orWhere('expires_at', '>', $now);
                });
        } elseif (in_array($status, ['paid', 'cancelled'], true)) {
            $query->where('status', $status);
        }
    }

    /**
     * @return array<string, mixed>
     */
    protected function buildPaymentListMeta(
        Builder $baseQuery,
        CarbonInterface $now,
        bool $manualDemoEnabled,
        MidtransClient $midtrans,
    ): array {
        $agg = (clone $baseQuery)
            ->selectRaw(
                "CASE WHEN status = 'pending' AND expires_at IS NOT NULL AND expires_at <= ? THEN 'expired' ELSE status END as effective_status, COUNT(*) as cnt, COALESCE(SUM(amount), 0) as sum_amount",
                [$now]
            )
            ->groupBy('effective_status')
            ->get()
            ->keyBy('effective_status');

        $paidCount = (int) ($agg->get('paid')->cnt ?? 0);
        $pendingCount = (int) ($agg->get('pending')->cnt ?? 0);
        $expiredCount = (int) ($agg->get('expired')->cnt ?? 0);
        $failedCount = (int) ($agg->get('failed')->cnt ?? 0) + (int) ($agg->get('cancelled')->cnt ?? 0);

        return [
            'manualDemoEnabled' => $manualDemoEnabled,
            'midtransConfigured' => $midtrans->isConfigured(),
            'midtransEnvironment' => config('services.midtrans.is_production') ? 'production' : 'sandbox',
            'totalPaidAmount' => (int) ($agg->get('paid')->sum_amount ?? 0),
            'counts' => [
                'all' => (int) $agg->sum('cnt'),
                'paid' => $paidCount,
                'pending' => $pendingCount,
                'expired' => $expiredCount,
                'failed' => $failedCount,
            ],
        ];
    }
}
