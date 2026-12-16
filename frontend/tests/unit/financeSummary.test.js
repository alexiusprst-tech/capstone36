import test from 'node:test';
import assert from 'node:assert/strict';
import { computeNetCashflow, isInvoiceOverdue, isWithinDateRange } from '../../src/utils/financeSummary.js';

test('isInvoiceOverdue flags unpaid invoices strictly past WIB due date and ignores paid ones', () => {
  assert.equal(isInvoiceOverdue('2026-11-27', 'Belum Dibayar', '2026-11-28'), true);
  assert.equal(isInvoiceOverdue('2026-11-28', 'Belum Dibayar', '2026-11-28'), false);
  assert.equal(isInvoiceOverdue('2026-11-20', 'Lunas', '2026-11-28'), false);
  assert.equal(isInvoiceOverdue('', 'Belum Dibayar', '2026-11-28'), false);
});

test('isWithinDateRange filters ISO date strings inclusively', () => {
  assert.equal(isWithinDateRange('2026-11-15', '2026-11-01', '2026-11-30'), true);
  assert.equal(isWithinDateRange('2026-10-31', '2026-11-01', '2026-11-30'), false);
  assert.equal(isWithinDateRange('2026-12-01', '2026-11-01', '2026-11-30'), false);
  assert.equal(isWithinDateRange('2026-11-15T10:30:00Z', '2026-11-15', '2026-11-15'), true);
  assert.equal(isWithinDateRange('', '', ''), true);
});

test('computeNetCashflow calculates inflow, outflow, and signed net balance', () => {
  assert.deepEqual(computeNetCashflow(15000000, 6200000), {
    cashIn: 15000000,
    cashOut: 6200000,
    netCashflow: 8800000,
  });
  assert.deepEqual(computeNetCashflow(2000000, 5000000), {
    cashIn: 2000000,
    cashOut: 5000000,
    netCashflow: -3000000,
  });
});
