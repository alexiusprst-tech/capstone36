export const SHIPPING_STATUS = Object.freeze({
  PACKING: 'Sedang Dipersiapkan & Dikemas (Packing)',
  DISPATCHED: 'Kurir Mengambil Barang (Dispatched)',
  OUT_FOR_DELIVERY: 'Menuju Alamat Gudang CV Alpharo (Out for Delivery)',
  ARRIVED: 'Armada Tiba di Area Bongkar Muat Gudang',
  DELAYED: 'Penundaan Pengiriman / Kendala Rute (Delayed)',
  REPLACEMENT: 'Barang Pengganti Sedang Dikirim (Retur)',
  RETURN_PENDING: 'Ketidaksesuaian Fisik (Menunggu Retur)',
});

export const SHIPPING_STATUS_OPTIONS = Object.freeze([
  { value: SHIPPING_STATUS.PACKING, label: '📦 Sedang Dipersiapkan & Dikemas' },
  { value: SHIPPING_STATUS.DISPATCHED, label: '🚚 Kurir Mengambil Barang (Dispatched)' },
  { value: SHIPPING_STATUS.OUT_FOR_DELIVERY, label: '📍 Menuju Alamat Gudang (Out for Delivery)' },
  { value: SHIPPING_STATUS.ARRIVED, label: '🏁 Armada Tiba di Area Bongkar Muat' },
  { value: SHIPPING_STATUS.DELAYED, label: '⚠️ Penundaan Pengiriman / Kendala Rute' },
  { value: SHIPPING_STATUS.REPLACEMENT, label: '🚚 Barang Pengganti Sedang Dikirim (Retur)' },
  { value: SHIPPING_STATUS.RETURN_PENDING, label: '⚠️ Ditolak Gudang · Menunggu Kirim Ulang Supplier' },
]);

export const ACTIVE_SHIPPING_SUPPLIER_STATUSES = Object.freeze([
  'Dikirim ke Gudang CV',
  'Barang Pengganti Dikirim',
  'Diterima Sebagian',
]);

export function isOutForDeliveryStatus(status) {
  const normalized = String(status ?? '').trim().toLowerCase();
  if (!normalized) return false;
  return (
    normalized.includes('menuju alamat gudang') ||
    normalized.includes('out for delivery') ||
    normalized.includes('tiba di gudang') ||
    normalized.includes('tiba di area bongkar muat')
  );
}

export function isReadyForWarehouseReceiving(purchase) {
  if (!purchase) return false;
  if (purchase.status === 'DITERIMA_GUDANG' || ['DIBATALKAN', 'DITOLAK', 'CANCELLED'].includes(purchase.status)) {
    return false;
  }
  const supplierStatus = String(purchase.supplier_status || '').trim();
  if (
    purchase.pending_followup ||
    ['Ketidaksesuaian Fisik (Menunggu Retur)', 'Ketidaksesuaian', 'Ditolak Supplier', 'Barang Pengganti Dipesan'].includes(supplierStatus)
  ) {
    return false;
  }
  if (!ACTIVE_SHIPPING_SUPPLIER_STATUSES.includes(supplierStatus)) {
    return false;
  }
  return Boolean(purchase.warehouse_arrived) || isOutForDeliveryStatus(purchase.delivery_info?.shipping_status);
}

/**
 * Opsi status pengiriman khusus untuk Supplier di Portal Supplier.
 * Status kedatangan / tiba di gudang ("SHIPPING_STATUS.ARRIVED") dihilangkan dari supplier
 * karena konfirmasi fisik kedatangan barang sepenuhnya merupakan wewenang Tim Gudang.
 * Status transit antar kota juga ditiadakan agar alur pengiriman lebih ringkas & to-the-point.
 */
export const SUPPLIER_SHIPPING_STATUS_OPTIONS = Object.freeze([
  { value: SHIPPING_STATUS.PACKING, label: '📦 Sedang Dipersiapkan & Dikemas' },
  { value: SHIPPING_STATUS.DISPATCHED, label: '🚚 Kurir Mengambil Barang (Dispatched)' },
  { value: SHIPPING_STATUS.OUT_FOR_DELIVERY, label: '📍 Menuju Alamat Gudang (Out for Delivery)' },
  { value: SHIPPING_STATUS.DELAYED, label: '⚠️ Penundaan Pengiriman / Kendala Rute' },
  { value: SHIPPING_STATUS.REPLACEMENT, label: '🚚 Barang Pengganti Sedang Dikirim (Retur)' },
]);

export function normalizeShippingStatus(status) {
  if (!status) return SHIPPING_STATUS.DISPATCHED;
  if (status === 'Kurir Menjemput Paket (Dispatched)') return SHIPPING_STATUS.DISPATCHED;
  if (status === 'Dalam Perjalanan Transit Antar Kota' || status === 'Dalam Perjalanan Transit Antar Kota (In Transit)' || String(status).includes('Transit Antar Kota')) {
    return SHIPPING_STATUS.DISPATCHED;
  }
  return status;
}

/** Use the same icon and wording as the Supplier dropdown without changing stored values. */
export function presentShippingStatus(status, fallback = 'Belum tersedia') {
  const text = String(status ?? '').trim();
  if (!text) return { icon: 'ℹ️', label: fallback };
  const normalized = normalizeShippingStatus(text);
  const option = SHIPPING_STATUS_OPTIONS.find(item => item.value === normalized || item.label === text);
  if (!option) return { icon: 'ℹ️', label: text };
  const separator = option.label.indexOf(' ');
  return { icon: option.label.slice(0, separator), label: option.label.slice(separator + 1) };
}
