import api from './api';

// Announce invalidation only; every tab still reads its own authorized server data.
const liveChannel = typeof window !== 'undefined' && typeof BroadcastChannel !== 'undefined'
  ? new BroadcastChannel('alpharo-procurement-updates') : null;
const invalidate = () => { if (typeof window !== 'undefined') window.dispatchEvent(new Event('procurement:updated')); };
liveChannel?.addEventListener('message', invalidate);
async function saveMutation(request) {
  const result = (await request).data.data;
  invalidate();
  liveChannel?.postMessage({ type: 'changed' });
  return result;
}

export const purchaseProofLabels = Object.freeze({
  pending: 'Menunggu pemeriksaan Supplier',
  rejected: 'Bukti perlu diperbaiki',
  approved: 'Bukti disetujui',
});

export const purchaseWorkflow = {
  async list() { return (await api.get('/purchases')).data.data; },
  async create(payload) { return saveMutation(api.post('/purchases', payload)); },
  async progress(purchase, action) {
    const progress = Object.fromEntries([
      'supplier_status', 'supplier_confirmation_date', 'supplier_notes', 'delivery_info',
      'warehouse_arrived', 'discrepancy_reason', 'discrepancy_reported_at', 'discrepancy_media',
      'discrepancy_info', 'discrepancy_resolution', 'rejection_reason',
    ].filter(key => purchase[key] !== undefined).map(key => [key, purchase[key]]));
    return saveMutation(api.post(`/purchases/${encodeURIComponent(purchase.purchase_code)}/supplier-progress`, {
      action, version: purchase.progress_version || 0, progress,
    }));
  },
  async requests() { return (await api.get('/warehouse/requests')).data.data; },
  async request(payload) { return saveMutation(api.post('/warehouse/requests', payload)); },
  async cancelRequest(code) { return saveMutation(api.post(`/warehouse/requests/${encodeURIComponent(code)}/cancel`)); },
  async followup(purchase, { reference, notes }) {
    return saveMutation(api.post(`/purchases/${encodeURIComponent(purchase.purchase_code)}/supplier-progress`, {
      action: 'followup', version: purchase.progress_version || 0,
      progress: { followup_reference: reference, followup_notes: notes },
    }));
  },
  async receive(purchase, payload, proofPhotos = []) {
    const url = `/purchases/${encodeURIComponent(purchase.purchase_code)}/receive`;
    const files = Array.isArray(proofPhotos) ? proofPhotos.filter(Boolean) : (proofPhotos ? [proofPhotos] : []);
    if (files.length > 0) {
      const formData = new FormData();
      formData.append('version', String(payload.version ?? 0));
      formData.append('idempotency_key', String(payload.idempotency_key || ''));
      if (payload.received_date) formData.append('received_date', String(payload.received_date));
      if (payload.notes) formData.append('notes', String(payload.notes));
      formData.append('items', JSON.stringify(payload.items || []));
      files.slice(0, 3).forEach((file) => {
        formData.append('proof_photos[]', file);
      });
      return saveMutation(api.post(url, formData, {
        headers: { 'Content-Type': 'multipart/form-data' },
      }));
    }
    return saveMutation(api.post(url, payload));
  },
  async getReceiptPhoto(purchaseId, receiptId, index = 0) {
    const { data } = await api.get(
      `/purchases/${encodeURIComponent(purchaseId)}/receipts/${encodeURIComponent(receiptId)}/photo`,
      { responseType: 'blob', params: { index } },
    );
    return data;
  },
  async sendSupplierInvoice(purchaseId, payload) {
    return saveMutation(api.post(`/purchases/${encodeURIComponent(purchaseId)}/supplier-invoice`, payload));
  },
  async listPayments(params = {}) {
    const { data } = await api.get('/purchase-payments', { params });
    return data;
  },
  async paymentsForPurchase(purchaseId) {
    const { data } = await api.get(`/purchases/${encodeURIComponent(purchaseId)}/payments`);
    return data.data;
  },
  async createPaymentInstruction(purchaseId, { method, bank = 'bca', forceNew = false }) {
    const { data } = await api.post(`/purchases/${encodeURIComponent(purchaseId)}/payments/instruction`, {
      method,
      bank: method === 'Virtual Account' ? bank : undefined,
      force_new: forceNew,
    });
    invalidate();
    liveChannel?.postMessage({ type: 'changed' });
    return data;
  },
  async submitPaymentProof(purchaseId, paymentId, file) {
    const formData = new FormData();
    formData.append('payment_id', String(paymentId));
    formData.append('proof', file);
    const { data } = await api.post(`/purchases/${encodeURIComponent(purchaseId)}/payments/proof`, formData, {
      headers: { 'Content-Type': 'multipart/form-data' },
    });
    invalidate();
    liveChannel?.postMessage({ type: 'changed' });
    return data;
  },
  async getPaymentProofFile(purchaseId, proofId) {
    const { data } = await api.get(
      `/purchases/${encodeURIComponent(purchaseId)}/payments/proofs/${encodeURIComponent(proofId)}/file`,
      { responseType: 'blob' },
    );
    return data;
  },
  async approvePaymentProof(purchaseId, proofId, { invoiceNumber, amount }) {
    const { data } = await api.post(
      `/purchases/${encodeURIComponent(purchaseId)}/payments/proofs/${encodeURIComponent(proofId)}/approve`,
      { invoiceNumber, amount: Math.round(Number(amount || 0)) },
    );
    invalidate();
    liveChannel?.postMessage({ type: 'changed' });
    return data;
  },
  async rejectPaymentProof(purchaseId, proofId, reason) {
    const { data } = await api.post(
      `/purchases/${encodeURIComponent(purchaseId)}/payments/proofs/${encodeURIComponent(proofId)}/reject`,
      { reason },
    );
    invalidate();
    liveChannel?.postMessage({ type: 'changed' });
    return data;
  },
  async syncPayment(paymentId) {
    const { data } = await api.post(`/purchase-payments/${encodeURIComponent(paymentId)}/sync`);
    invalidate();
    liveChannel?.postMessage({ type: 'changed' });
    return data;
  },
  async checkPurchasePaymentStatus(purchaseId) {
    const { data } = await api.post(`/purchases/${encodeURIComponent(purchaseId)}/payments/check-status`);
    invalidate();
    liveChannel?.postMessage({ type: 'changed' });
    return data;
  },
};

export function mergePurchaseRecords(purchases, incoming, { replaceAll = false } = {}) {
  const list = Array.isArray(incoming) ? incoming : [];
  if (replaceAll) {
    const validCodes = new Set(list.map((item) => item?.purchase_code).filter(Boolean));
    for (let i = purchases.length - 1; i >= 0; i--) {
      if (!validCodes.has(purchases[i]?.purchase_code)) {
        purchases.splice(i, 1);
      }
    }
  }
  for (const data of list) {
    const existing = purchases.find(purchase => purchase.purchase_code === data.purchase_code);
    if (!existing) { purchases.unshift(data); continue; }
    if ((existing.progress_version || 0) > (data.progress_version || 0)) continue;
    const legacy = !data.progress_persisted && !existing.progress_persisted;
    const preserved = legacy ? Object.fromEntries(Object.entries(existing).filter(([key]) =>
      key.startsWith('supplier_') || key.startsWith('discrepancy_') || ['delivery_info', 'warehouse_arrived', 'received_at', 'received_notes', 'rejection_reason'].includes(key))) : {};
    const merged = { ...existing, ...data, ...preserved };
    if (JSON.stringify(existing) !== JSON.stringify(merged)) Object.assign(existing, merged);
  }
}
