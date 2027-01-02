import api from './api';

export const proofLabels = Object.freeze({
  pending: 'Menunggu pemeriksaan Finance',
  rejected: 'Bukti perlu diperbaiki',
  approved: 'Bukti disetujui',
});

const PORTAL_TOKEN_STORAGE_KEY = 'alpharo_customer_portal_tokens_v1';

function normalizeOrderKey(orderNumber) {
  return String(orderNumber || '')
    .replace(/[\s\u200B-\u200D\uFEFF\u00A0]+/g, '')
    .toUpperCase();
}

function readTokenMap() {
  if (typeof window === 'undefined') return {};
  try {
    const parsed = JSON.parse(sessionStorage.getItem(PORTAL_TOKEN_STORAGE_KEY) || '{}');
    return parsed && typeof parsed === 'object' ? parsed : {};
  } catch {
    return {};
  }
}

function writeTokenMap(map) {
  if (typeof window === 'undefined') return;
  try {
    sessionStorage.setItem(PORTAL_TOKEN_STORAGE_KEY, JSON.stringify(map));
  } catch {
    // ignore storage quota errors
  }
}

function customerHeaders(orderNumber, explicitToken = null) {
  const token = explicitToken || paymentWorkflow.getPortalAccessToken(orderNumber);
  return token ? { 'X-Customer-Access-Token': token } : {};
}

export const paymentWorkflow = {
  savePortalAccessToken(orderNumber, token) {
    const key = normalizeOrderKey(orderNumber);
    const trimmed = String(token || '').trim();
    if (!key || !trimmed) return;
    const map = readTokenMap();
    map[key] = trimmed;
    writeTokenMap(map);
  },

  getPortalAccessToken(orderNumber) {
    const key = normalizeOrderKey(orderNumber);
    if (!key) return null;
    const map = readTokenMap();
    return map[key] || null;
  },

  clearPortalAccessToken(orderNumber) {
    const key = normalizeOrderKey(orderNumber);
    if (!key) return;
    const map = readTokenMap();
    if (key in map) {
      delete map[key];
      writeTokenMap(map);
    }
  },

  clearAllPortalAccessTokens() {
    if (typeof window === 'undefined') return;
    try {
      sessionStorage.removeItem(PORTAL_TOKEN_STORAGE_KEY);
      sessionStorage.removeItem('alpharo_portal_recent_orders');
    } catch {
      // ignore storage errors
    }
  },

  async list(params = {}) {
    const { data } = await api.get('/payments', { params });
    return data;
  },
  async forOrder(orderNumber) {
    const { data } = await api.get(`/orders/${encodeURIComponent(orderNumber)}/payments`);
    return data.data;
  },
  async getProofFile(orderNumber, proofId) {
    const { data } = await api.get(`/orders/${encodeURIComponent(orderNumber)}/payments/proofs/${encodeURIComponent(proofId)}/file`, { responseType: 'blob' });
    return data;
  },
  async rejectProof(orderNumber, proofId, reason) {
    const { data } = await api.post(`/orders/${encodeURIComponent(orderNumber)}/payments/proofs/${encodeURIComponent(proofId)}/reject`, { reason });
    return data;
  },
  async settleDemoInvoice({ orderNumber, invoiceNumber, totalAmount }, proofId) {
    const { data } = await api.post(`/orders/${encodeURIComponent(orderNumber)}/payments/manual-settlement`, {
      invoiceNumber, amount: totalAmount, proofId,
    });
    return data.data;
  },
  async createInstruction(orderNumber, { method, bank = 'bca', forceNew = false }) {
    const { data } = await api.post(`/orders/${encodeURIComponent(orderNumber)}/payments/instruction`, {
      method,
      bank: method === 'Virtual Account' ? bank : undefined,
      force_new: forceNew,
    });
    return data;
  },
  async syncStatus(paymentId) {
    const { data } = await api.post(`/payments/${encodeURIComponent(paymentId)}/sync`);
    return data;
  },
  async resendConfirmation(paymentId) {
    const { data } = await api.post(`/payments/${encodeURIComponent(paymentId)}/resend-confirmation`);
    return data;
  },
  async publicLookupOrder(orderNumber, explicitToken = null) {
    const activeToken = explicitToken || this.getPortalAccessToken(orderNumber);
    const { data } = await api.get(`/public/orders/${encodeURIComponent(orderNumber)}`, {
      headers: customerHeaders(orderNumber, activeToken),
    });
    const payload = data.data;
    if (payload?.tokenInvalid) {
      this.clearPortalAccessToken(orderNumber);
      if (payload?.order?.orderNumber) {
        this.clearPortalAccessToken(payload.order.orderNumber);
      }
    } else if (activeToken && payload?.authorized && payload?.order?.orderNumber) {
      this.savePortalAccessToken(payload.order.orderNumber, activeToken);
    }
    return payload;
  },
  async publicVerifyAccess(orderNumber, credential) {
    const { data } = await api.post(`/public/orders/${encodeURIComponent(orderNumber)}/verify-access`, {
      credential: String(credential || '').trim(),
    });
    const token = data?.data?.accessToken;
    if (token) {
      this.savePortalAccessToken(orderNumber, token);
      if (data?.data?.order?.orderNumber) {
        this.savePortalAccessToken(data.data.order.orderNumber, token);
      }
    }
    return data;
  },
  async publicCreatePayment(orderNumber, { method, bank = 'bca', forceNew = false }) {
    const { data } = await api.post(
      `/public/orders/${encodeURIComponent(orderNumber)}/pay`,
      {
        method,
        bank: method === 'Virtual Account' ? bank : undefined,
        force_new: forceNew,
      },
      { headers: customerHeaders(orderNumber) },
    );
    return data;
  },
  async publicSubmitProof(orderNumber, paymentId, file) {
    const formData = new FormData();
    formData.append('payment_id', String(paymentId));
    formData.append('proof', file);
    const { data } = await api.post(`/public/orders/${encodeURIComponent(orderNumber)}/proof`, formData, {
      headers: {
        'Content-Type': 'multipart/form-data',
        ...customerHeaders(orderNumber),
      },
    });
    return data;
  },
  async publicCheckStatus(orderNumber) {
    const { data } = await api.post(
      `/public/orders/${encodeURIComponent(orderNumber)}/check-status`,
      {},
      { headers: customerHeaders(orderNumber) },
    );
    return data;
  },
  async publicConfirmReceipt(orderNumber, { recipientName, receiptPhoto = null, shipmentId = null }) {
    const formData = new FormData();
    formData.append('recipient_name', String(recipientName || '').trim());
    if (shipmentId) {
      formData.append('shipment_id', String(shipmentId));
    }
    if (receiptPhoto) {
      formData.append('receipt_photo', receiptPhoto);
    }
    const { data } = await api.post(
      `/public/orders/${encodeURIComponent(orderNumber)}/confirm-receipt`,
      formData,
      {
        headers: {
          'Content-Type': 'multipart/form-data',
          ...customerHeaders(orderNumber),
        },
      },
    );
    return data;
  },
};
