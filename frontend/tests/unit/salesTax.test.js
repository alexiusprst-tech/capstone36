import test from 'node:test';
import assert from 'node:assert/strict';
import {
  VAT_PERCENT,
  calculateItemsTaxTotals,
  formatTerbilang,
  salesTaxTotalsFromCents,
} from '../../src/utils/salesTax.js';

test('salesTaxTotalsFromCents matches backend SalesTax::totals rounding to the exact rupiah', () => {
  assert.equal(VAT_PERCENT, 11);

  const gallon = calculateItemsTaxTotals([{ quantity: 1, price: 21999 }]);
  assert.equal(gallon.subtotal, 21999);
  assert.equal(gallon.tax, 2420);
  assert.equal(gallon.grandTotal, 24419);
  assert.equal(gallon.terbilang, 'Dua Puluh Empat Ribu Empat Ratus Sembilan Belas Rupiah');

  // Half-rupiah edge case verified in SpjGenerationTest (2 x 100.25 = 200.50 -> subtotal 201, tax 22, gross 223)
  const fractional = calculateItemsTaxTotals([
    { quantity: 1, price: 100.25 },
    { quantity: 1, price: 100.25 },
  ]);
  assert.equal(fractional.subtotal, 201);
  assert.equal(fractional.tax, 22);
  assert.equal(fractional.grandTotal, 223);
  assert.equal(fractional.terbilang, 'Dua Ratus Dua Puluh Tiga Rupiah');

  const zero = salesTaxTotalsFromCents(0);
  assert.equal(zero.subtotal, 0);
  assert.equal(zero.tax, 0);
  assert.equal(zero.grandTotal, 0);
  assert.equal(zero.terbilang, 'Nol Rupiah');
});

test('formatTerbilang spells Indonesian currency amounts cleanly', () => {
  assert.equal(formatTerbilang(1000), 'Seribu Rupiah');
  assert.equal(formatTerbilang(1000000), 'Satu Juta Rupiah');
  assert.equal(formatTerbilang(49950), 'Empat Puluh Sembilan Ribu Sembilan Ratus Lima Puluh Rupiah');
});
