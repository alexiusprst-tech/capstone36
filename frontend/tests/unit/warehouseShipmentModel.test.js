import test from 'node:test';
import assert from 'node:assert/strict';
import {
  DEFAULT_COURIER_NAME,
  presentInventoryMovement,
  extractShipmentErrorMessage,
} from '../../src/utils/warehouseShipmentModel.js';

test('DEFAULT_COURIER_NAME matches internal CV Alpharo contract', () => {
  assert.equal(DEFAULT_COURIER_NAME, 'Armada Internal CV Alpharo');
});

test('presentInventoryMovement maps SHIPMENT and RECEIPT ledger rows accurately', () => {
  const out = presentInventoryMovement({
    id: 11,
    sku_snapshot: 'ATK-01',
    name_snapshot: 'Printer Sekolah',
    unit_snapshot: 'UNIT',
    type: 'SHIPMENT',
    delta: -3,
    reason: 'Pengiriman ORD-2026-001',
    actor: { name: 'Staf Gudang' },
  });
  assert.equal(out.typeLabel, 'Keluar');
  assert.equal(out.absQty, 3);
  assert.equal(out.delta, -3);
  assert.equal(out.reference, 'Pengiriman ORD-2026-001');

  const incoming = presentInventoryMovement({
    id: 12,
    sku_snapshot: 'ATK-01',
    name_snapshot: 'Printer Sekolah',
    unit_snapshot: 'UNIT',
    type: 'RECEIPT',
    delta: 10,
    reference_id: 'PO-2026-009',
  });
  assert.equal(incoming.typeLabel, 'Masuk');
  assert.equal(incoming.absQty, 10);
});

test('extractShipmentErrorMessage flattens validation errors cleanly', () => {
  const err = {
    response: {
      data: {
        errors: {
          order: ['Pesanan ini sudah dicatat pengirimannya.'],
        },
      },
    },
  };
  assert.equal(extractShipmentErrorMessage(err), 'Pesanan ini sudah dicatat pengirimannya.');
});
