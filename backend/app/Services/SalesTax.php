<?php

namespace App\Services;

final class SalesTax
{
    public const VAT_PERCENT = 11;

    /** Round the invoice total once to rupiah so the three printed amounts reconcile. */
    public static function totals(int $subtotalCents): array
    {
        $subtotal = intdiv($subtotalCents + 50, 100);
        $factor = 100 + self::VAT_PERCENT;
        $gross = intdiv($subtotalCents, 10000) * $factor
            + intdiv(($subtotalCents % 10000) * $factor + 5000, 10000);

        return ['subtotal' => $subtotal, 'tax' => $gross - $subtotal, 'grand_total' => $gross];
    }
}
