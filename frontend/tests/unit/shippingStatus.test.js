import test from 'node:test';
import assert from 'node:assert/strict';
import {
  SHIPPING_STATUS,
  SHIPPING_STATUS_OPTIONS,
  SUPPLIER_SHIPPING_STATUS_OPTIONS,
  presentShippingStatus,
} from '../../src/services/shippingStatus.js';

const EMOJI = /[\u2600-\u27BF]|[\uD83C-\uDBFF][\uDC00-\uDFFF]/;

test('shipping status labels contain zero raw emoji and expose lucide icon keys', () => {
  for (const option of [...SHIPPING_STATUS_OPTIONS, ...SUPPLIER_SHIPPING_STATUS_OPTIONS]) {
    assert.equal(EMOJI.test(option.label), false, `emoji found in "${option.label}"`);
    assert.match(option.icon, /^(package|truck|map-pin|flag|alert|info)$/);
  }
});

test('supplier options exclude warehouse-only arrival and return statuses', () => {
  const values = SUPPLIER_SHIPPING_STATUS_OPTIONS.map(option => option.value);
  assert.equal(values.includes(SHIPPING_STATUS.ARRIVED), false);
  assert.equal(values.includes(SHIPPING_STATUS.RETURN_PENDING), false);
  assert.equal(values.includes(SHIPPING_STATUS.OUT_FOR_DELIVERY), true);
});

test('presentShippingStatus maps stored values, legacy values and blanks', () => {
  assert.deepEqual(presentShippingStatus(SHIPPING_STATUS.OUT_FOR_DELIVERY), {
    icon: 'map-pin',
    label: 'Menuju Alamat Gudang (Out for Delivery)',
  });
  assert.equal(presentShippingStatus('Kurir Menjemput Paket (Dispatched)').icon, 'truck');
  assert.deepEqual(presentShippingStatus('', 'Pembaruan pengiriman'), { icon: 'info', label: 'Pembaruan pengiriman' });
  assert.deepEqual(presentShippingStatus('Menunggu jadwal bongkar'), { icon: 'info', label: 'Menunggu jadwal bongkar' });
});
