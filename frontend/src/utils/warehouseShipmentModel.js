export const DEFAULT_COURIER_NAME = 'Armada Internal CV Alpharo';

export function formatShipmentDateTime(isoString) {
  if (!isoString) return '-';
  const parsed = new Date(isoString);
  if (Number.isNaN(parsed.getTime())) return String(isoString);
  const formatted = parsed.toLocaleString('id-ID', {
    day: '2-digit',
    month: 'short',
    year: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
    timeZone: 'Asia/Jakarta',
  });
  return `${formatted} WIB`;
}

export function presentInventoryMovement(row) {
  const delta = Number(row?.delta || 0);
  const rawType = String(row?.type || '').toUpperCase();
  let label = 'Penyesuaian';
  if (rawType === 'RECEIPT' || (rawType !== 'OPENING' && delta > 0)) {
    label = 'Masuk';
  } else if (rawType === 'SHIPMENT' || delta < 0) {
    label = 'Keluar';
  } else if (rawType === 'OPENING') {
    label = 'Saldo Awal';
  }

  return {
    id: row?.id,
    sku: row?.sku_snapshot || '',
    name: row?.name_snapshot || row?.sku_snapshot || 'Barang Gudang',
    unit: row?.unit_snapshot || 'UNIT',
    delta,
    absQty: Math.abs(delta),
    typeLabel: label,
    reference: row?.reason || row?.reference_id || '-',
    actorName: row?.actor?.name || 'Sistem',
  };
}

export function extractShipmentErrorMessage(error, fallback = 'Gagal memproses pengiriman barang.') {
  const responseData = error?.response?.data;
  if (responseData?.errors && typeof responseData.errors === 'object') {
    const messages = Object.values(responseData.errors).flat().filter(Boolean);
    if (messages.length > 0) {
      return messages.join(' ');
    }
  }
  if (typeof responseData?.message === 'string' && responseData.message.trim() !== '') {
    return responseData.message.trim();
  }
  if (typeof error?.message === 'string' && error.message.trim() !== '') {
    return error.message.trim();
  }
  return fallback;
}
