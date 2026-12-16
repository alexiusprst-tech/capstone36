export const VAT_PERCENT = 11;

export function formatTerbilang(num) {
  const n = Math.abs(Math.round(Number(num) || 0));
  if (n === 0) return 'Nol Rupiah';

  const satuan = [
    '',
    'Satu',
    'Dua',
    'Tiga',
    'Empat',
    'Lima',
    'Enam',
    'Tujuh',
    'Delapan',
    'Sembilan',
    'Sepuluh',
    'Sebelas',
  ];

  function convert(val) {
    if (val < 12) return satuan[val];
    if (val < 20) return `${convert(val - 10)} Belas`;
    if (val < 100) return `${convert(Math.floor(val / 10))} Puluh ${convert(val % 10)}`;
    if (val < 200) return `Seratus ${convert(val - 100)}`;
    if (val < 1000) return `${convert(Math.floor(val / 100))} Ratus ${convert(val % 100)}`;
    if (val < 2000) return `Seribu ${convert(val - 1000)}`;
    if (val < 1000000) return `${convert(Math.floor(val / 1000))} Ribu ${convert(val % 1000)}`;
    if (val < 1000000000) return `${convert(Math.floor(val / 1000000))} Juta ${convert(val % 1000000)}`;
    if (val < 1000000000000) return `${convert(Math.floor(val / 1000000000))} Miliar ${convert(val % 1000000000)}`;
    return `${convert(Math.floor(val / 1000000000000))} Triliun ${convert(val % 1000000000000)}`;
  }

  return `${convert(n).replace(/\s+/g, ' ').trim()} Rupiah`;
}

/**
 * Matches backend App\Services\SalesTax::totals(int $subtotalCents) to the exact rupiah.
 */
export function salesTaxTotalsFromCents(subtotalCents) {
  const cents = Math.max(0, Math.round(Number(subtotalCents) || 0));
  const subtotal = Math.floor((cents + 50) / 100);
  const grandTotal = Math.floor(cents / 10000) * (100 + VAT_PERCENT)
    + Math.floor(((cents % 10000) * (100 + VAT_PERCENT) + 5000) / 10000);
  const tax = grandTotal - subtotal;

  return {
    subtotal,
    tax,
    grandTotal,
    vatRate: VAT_PERCENT,
    terbilang: formatTerbilang(grandTotal),
  };
}

export function calculateItemsTaxTotals(
  items = [],
  priceGetter = (it) => Number(it?.price ?? 0),
  qtyGetter = (it) => Number(it?.quantity ?? it?.qty ?? 0),
) {
  const subtotalCents = Math.round(
    (items || []).reduce((sum, it) => {
      const qty = Number(qtyGetter(it)) || 0;
      const price = Number(priceGetter(it)) || 0;
      return sum + (qty > 0 && price >= 0 ? qty * price : 0);
    }, 0) * 100,
  );

  return salesTaxTotalsFromCents(subtotalCents);
}
