<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class DocumentNumberGenerator
{
    public static function businessYear(): int
    {
        return (int) now(config('app.business_timezone', 'Asia/Jakarta'))->year;
    }

    public static function customerCode(): string
    {
        return self::nextSequential('customers', 'code', 'CUS-', 4);
    }

    public static function supplierCode(): string
    {
        return self::nextSequential('suppliers', 'code', 'SUP', 5);
    }

    /**
     * @return array{order_number: string, project_id: string}
     */
    public static function orderAndProjectPair(?int $year = null): array
    {
        $year ??= self::businessYear();
        $ordPrefix = "ORD-{$year}-";
        $prjPrefix = "PRJ-{$year}-";
        $maxSeq = max(
            self::maxSequence('sales_orders', 'order_number', $ordPrefix),
            self::maxSequence('spj_projects', 'project_id', $prjPrefix),
        );
        $seq = $maxSeq + 1;
        do {
            $suffix = str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
            $orderNumber = $ordPrefix.$suffix;
            $projectId = $prjPrefix.$suffix;
            $seq++;
        } while (
            DB::table('sales_orders')->where('order_number', $orderNumber)->exists()
            || DB::table('spj_projects')->where('project_id', $projectId)->exists()
        );

        return ['order_number' => $orderNumber, 'project_id' => $projectId];
    }

    public static function invoiceNumber(int $orderId, ?int $year = null): string
    {
        $year ??= self::businessYear();

        return sprintf('INV-%d-%04d', $year, max(1, $orderId));
    }

    public static function materialRequestCode(?int $year = null): string
    {
        $year ??= self::businessYear();

        return self::nextSequential('warehouse_requests', 'request_code', "MR-{$year}-", 4);
    }

    public static function purchaseCode(?int $year = null): string
    {
        $year ??= self::businessYear();

        return self::nextSequential('purchase_transactions', 'purchase_code', "PO-{$year}-", 4);
    }

    public static function shipmentNumber(?int $year = null): string
    {
        $year ??= self::businessYear();

        return self::nextSequential('sales_order_shipments', 'shipment_number', "SHP-{$year}-", 4);
    }

    public static function paymentReference(string $invoiceNumber): string
    {
        $core = self::shortCore($invoiceNumber, 'INV');

        return "PAY-{$core}-".strtoupper(Str::random(4));
    }

    public static function purchasePaymentReference(string $purchaseCode): string
    {
        $core = self::shortCore($purchaseCode, 'PO');

        return "PAYPO-{$core}-".strtoupper(Str::random(4));
    }

    private static function shortCore(string $source, string $stripPrefix): string
    {
        $clean = strtoupper(preg_replace('/[^A-Za-z0-9-]/', '', $source) ?? '');
        $clean = preg_replace('/^'.preg_quote($stripPrefix, '/').'-?/', '', $clean) ?? $clean;
        if ($clean === '') {
            return (string) self::businessYear();
        }

        return strlen($clean) > 10 ? substr($clean, -10) : $clean;
    }

    private static function nextSequential(string $table, string $column, string $prefix, int $digits): string
    {
        $seq = self::maxSequence($table, $column, $prefix) + 1;
        do {
            $candidate = $prefix.str_pad((string) $seq, $digits, '0', STR_PAD_LEFT);
            $seq++;
        } while (DB::table($table)->where($column, $candidate)->exists());

        return $candidate;
    }

    private static function maxSequence(string $table, string $column, string $prefix): int
    {
        $max = 0;
        $pattern = '/^'.preg_quote($prefix, '/').'(\d+)$/';
        foreach (DB::table($table)->where($column, 'like', $prefix.'%')->pluck($column) as $existing) {
            if (preg_match($pattern, (string) $existing, $m)) {
                $max = max($max, (int) $m[1]);
            }
        }

        return $max;
    }
}
