import { computed, reactive, watch } from 'vue';
import api from '../services/api.js';
import { WILAYAH_DKI } from '../data/wilayahDki.js';
import { orderWorkflow } from '../services/orderWorkflow.js';
import { purchaseWorkflow, mergePurchaseRecords } from '../services/purchaseWorkflow.js';
import { SHIPPING_STATUS } from '../services/shippingStatus.js';
import { customerProfile } from '../services/customerProfile.js';

function withOrderCustomerProfile(order) {
  const client = store.clients.find(client => client.serverManaged && client.id === Number(order.clientId));
  if (!client) return order;
  const existingProfile = order.customerProfile && (!order.customerProfile.code || order.customerProfile.code === client.code)
    ? order.customerProfile
    : {};
  return { ...order, customerProfile: { ...customerProfile(client), ...existingProfile, code: client.code, name: client.name } };
}

function buildAvatarSvg(name) {
  const cleaned = String(name || '')
    .replace(/\([^)]*\)/g, ' ')
    .replace(/\b(Ir|Drs|Dr|H|Hj|S\.[A-Za-z]+|M\.[A-Za-z]+)\.?/gi, ' ')
    .replace(/[^A-Za-z0-9\s]/g, ' ')
    .trim();
  const parts = cleaned.split(/\s+/).filter(Boolean);
  const initials = parts.length >= 2
    ? `${parts[0][0]}${parts[1][0]}`.toUpperCase()
    : (parts[0]?.slice(0, 2).toUpperCase() || 'AA');
  return `data:image/svg+xml;utf8,<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64"><rect width="64" height="64" rx="32" fill="%231e3a8a"/><text x="32" y="39" font-family="Arial,sans-serif" font-size="22" font-weight="700" fill="%23ffffff" text-anchor="middle">${initials}</text></svg>`;
}

export { STORAGE_KEY, LEGACY_CUSTOMERS_KEY, prepareStorageSnapshot, saveStateToStorage } from '../services/storageManager.js';
import { STORAGE_KEY, LEGACY_CUSTOMERS_KEY, prepareStorageSnapshot, saveStateToStorage } from '../services/storageManager.js';
function legacyCustomersBackup(serverClients = []) {
  try {
    const serverCodes = new Set(
      (Array.isArray(serverClients) ? serverClients : [])
        .filter(client => client?.serverManaged && client?.code)
        .map(client => String(client.code).trim().toUpperCase())
    );
    const filterUnregistered = (list) => (Array.isArray(list) ? list : []).filter(client => {
      if (!client || client.serverManaged) return false;
      const code = String(client.code || '').trim().toUpperCase();
      return !code || !serverCodes.has(code);
    });
    const saved = localStorage.getItem(LEGACY_CUSTOMERS_KEY);
    if (saved) {
      const parsedSaved = JSON.parse(saved);
      const clients = filterUnregistered(parsedSaved?.clients);
      return clients.length ? JSON.stringify({ ...parsedSaved, clients }) : null;
    }
    const parsed = JSON.parse(localStorage.getItem(STORAGE_KEY) || '{}');
    const clients = filterUnregistered(parsed.clients);
    return clients.length ? JSON.stringify({ clients }) : null;
  } catch { return null; }
}

// Initial realistic enterprise seed data for CV Alpharo Artha Jaya (Supplier & Contractor)
const defaultData = {
  wilayahDki: WILAYAH_DKI,
  companyBankAccount: {
    bankName: 'Bank DKI Jakarta',
    accountNumber: '52323628813',
    accountHolder: 'CV ALPHARO ARTHA JAYA',
  },
  currentUser: {
    id: 1,
    name: 'Budi Hartono, S.T.',
    email: 'marketing@alpharo.co.id',
    role: 'MARKETING',
    avatar: 'data:image/svg+xml;utf8,<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64"><rect width="64" height="64" rx="32" fill="%231e3a8a"/><text x="32" y="39" font-family="Arial,sans-serif" font-size="22" font-weight="700" fill="%23ffffff" text-anchor="middle">AA</text></svg>',
    phone: '0812-3456-7890',
    division: 'Divisi Pemasaran & Kontrak',
  },
  roles: [
    { key: 'MARKETING', label: 'Marketing', email: 'marketing@alpharo.co.id', name: 'Budi Hartono, S.T.', division: 'Pemasaran & Kontrak' },
    { key: 'DIREKTUR', label: 'Direktur', email: 'direktur@alpharo.co.id', name: 'Ir. Alpharo Wijaya, M.M.', division: 'Direksi & Manajemen Eksekutif' },
    { key: 'ADMINISTRASI', label: 'Administrasi', email: 'admin@alpharo.co.id', name: 'Siti Rahmawati, S.Ak.', division: 'Administrasi & Legal Dokumen' },
    { key: 'WAREHOUSE', label: 'Warehouse', email: 'warehouse@alpharo.co.id', name: 'Agus Santoso', division: 'Logistik, Gudang & Pengiriman' },
    { key: 'FINANCE', label: 'Finance', email: 'finance@alpharo.co.id', name: 'Dewi Lestari, S.E.', division: 'Keuangan & Akuntansi' },
    { key: 'CLIENT', label: 'Client / Sekolah', email: 'client@alpharo.co.id', name: 'Kepala SMA Negeri 9 Jakarta', division: 'Rekanan Client / Instansi Pendidikan' },
    { key: 'SUPPLIER', label: 'Supplier / Vendor', email: 'sales@synnexmetrodata.com', name: 'Hendra Gunawan (PT Synnex)', division: 'Mitra Pengadaan & Vendor' },
  ],
  marketingStaff: [
    { id: 1, name: 'Budi Hartono, S.T.', email: 'marketing@alpharo.co.id', phone: '0812-3456-7890', title: 'Senior Account Executive' },
    { id: 2, name: 'Ahmad Fauzi', email: 'ahmad.fauzi@alpharo.co.id', phone: '0813-8821-4455', title: 'Marketing Officer' },
    { id: 3, name: 'Rina Wijaya, S.E.', email: 'rina.wijaya@alpharo.co.id', phone: '0815-9922-3344', title: 'Marketing Representative' },
    { id: 4, name: 'Siti Rahma', email: 'siti.rahma@alpharo.co.id', phone: '0817-6655-4433', title: 'Education Sector Specialist' },
  ],
  clients: [],
  suppliers: [],
  purchases: [],
  products: [],
  orders: [],
  warehouseFulfillments: [],
  deliveryNotes: [],
  shipments: [],
  stockMovements: [],
  warehouseRequests: [],
  invoices: [],
  payments: [],
  notifications: [],
  activityLogs: [],
};

function applyAuthenticatedUser(data) {
  const savedUser = localStorage.getItem('user');
  if (!savedUser) return;

  let user;
  try {
    user = JSON.parse(savedUser);
  } catch (error) {
    console.warn('Failed to parse authenticated user from storage', error);
    return;
  }

  const role = data.roles.find((item) => item.key === user.role);
  if (role) {
    const resolvedCustomerId = user.customer_id ?? user.clientId ?? (role.key === 'CLIENT' ? 1 : null);
    data.currentUser = {
      ...data.currentUser,
      id: user.id,
      name: user.name,
      email: user.email,
      role: role.key,
      division: role.division,
      avatar: buildAvatarSvg(user.name),
      clientId: role.key === 'CLIENT' ? resolvedCustomerId : null,
      customer_id: role.key === 'CLIENT' ? resolvedCustomerId : null,
    };
  }
}

let preserveLegacyStorage = false;
let storageSaveTimer = null;

function loadInitialState() {
  try {
    localStorage.removeItem('alpharo_integrated_system_v1');
    localStorage.removeItem('alpharo_integrated_system_v2');
  } catch {}
  const saved = localStorage.getItem(STORAGE_KEY);
  if (saved) {
    try {
      const parsed = JSON.parse(saved);
      // Clean up legacy bloated storage (e.g. products or huge payloads) immediately to free quota
      if (
        (Array.isArray(parsed.products) && parsed.products.length > 50) ||
        parsed.wilayahDki ||
        (saved.length > 500 * 1024)
      ) {
        try {
          const sanitized = prepareStorageSnapshot(parsed);
          localStorage.setItem(STORAGE_KEY, JSON.stringify(sanitized));
        } catch {}
      }
      const merged = { ...defaultData, ...parsed };
      applyAuthenticatedUser(merged);
      const legacyClients = (Array.isArray(parsed.clients) ? parsed.clients : []).filter(client => !client.serverManaged);
      if (legacyClients.length && !localStorage.getItem(LEGACY_CUSTOMERS_KEY)) {
        try { localStorage.setItem(LEGACY_CUSTOMERS_KEY, JSON.stringify({ savedAt: new Date().toISOString(), clients: legacyClients })); }
        catch { preserveLegacyStorage = true; }
      }
      // Customer identity is loaded from the authenticated server; never mix unverified browser-only customers into store.clients
      const serverClients = (Array.isArray(parsed.clients) ? parsed.clients : []).filter(client => client?.serverManaged);
      merged.clients = serverClients.length > 0
        ? serverClients
        : (legacyClients.length > 0 ? [] : JSON.parse(JSON.stringify(defaultData.clients || [])));
      if (!Array.isArray(merged.notifications) || !merged.notifications.some((n) => n.role === 'CLIENT')) {
        const nonClientNotifs = (merged.notifications || []).filter((n) => n.role !== 'CLIENT');
        const clientNotifs = defaultData.notifications.filter((n) => n.role === 'CLIENT');
        merged.notifications = [...nonClientNotifs, ...clientNotifs];
      }
      if (!Array.isArray(merged.roles) || !merged.roles.some((r) => r.key === 'SUPPLIER')) {
        merged.roles = JSON.parse(JSON.stringify(defaultData.roles));
      }

      if (!Array.isArray(merged.suppliers)) {
        merged.suppliers = [];
      }
      const legacyMockPoCodes = new Set(['PB20261014114148', 'PB20261028091522', 'PB20261030132015', 'PB20261030141018']);
      if (Array.isArray(merged.purchases)) {
        merged.purchases = merged.purchases.filter((p) => p && !legacyMockPoCodes.has(p.purchase_code));
      } else {
        merged.purchases = [];
      }
      if (!Array.isArray(merged.warehouseRequests)) {
        merged.warehouseRequests = [];
      }
      const legacyMockSkus = new Set(['MAT-001', 'MAT-002', 'MAT-003', 'MAT-004', 'MAT-005', 'MAT-006', 'MAT-007', 'JSA-001']);
      if (Array.isArray(merged.products)) {
        merged.products = merged.products.filter((p) => p && !legacyMockSkus.has(p.sku));
      } else {
        merged.products = [];
      }

      if (merged.currentUser && merged.currentUser.role === 'CLIENT' && !merged.currentUser.clientId) {
        merged.currentUser.clientId = 1;
      }
      if (Array.isArray(merged.orders)) {
        const seenOrderNumbers = new Set();
        merged.orders = merged.orders
          .filter((o) => {
            if (!o || !o.orderNumber) return false;
            const key = o.orderNumber.toUpperCase().trim();
            if (seenOrderNumbers.has(key)) return false;
            seenOrderNumbers.add(key);
            return true;
          })
          .map((o) => ({
            ...o,
            isHold: o.isHold ?? false,
            holdReason: o.holdReason ?? null,
            holdBy: o.holdBy ?? null,
            holdDate: o.holdDate ?? null,
          }))
          .sort((a, b) => {
            const dateA = a.date || '';
            const dateB = b.date || '';
            if (dateA !== dateB) return dateB.localeCompare(dateA);
            const numA = parseInt(String(a.orderNumber || '').replace(/\D/g, ''), 10) || Number(a.id) || 0;
            const numB = parseInt(String(b.orderNumber || '').replace(/\D/g, ''), 10) || Number(b.id) || 0;
            return numB - numA;
          });
      } else {
        merged.orders = [];
      }
      if (!Array.isArray(merged.deliveryNotes)) {
        merged.deliveryNotes = JSON.parse(JSON.stringify(defaultData.deliveryNotes || []));
      }
      if (!Array.isArray(merged.shipments)) {
        merged.shipments = JSON.parse(JSON.stringify(defaultData.shipments || []));
      }

      if (Array.isArray(merged.notifications)) {
        const seenNotifs = new Set();
        merged.notifications = merged.notifications.filter((n) => {
          if (!n || n.id === 99) return false;
          const key = `${n.role}_${n.title}_${n.message}`;
          if (seenNotifs.has(key)) return false;
          seenNotifs.add(key);
          return true;
        });
      } else {
        merged.notifications = [];
      }
      merged.wilayahDki = WILAYAH_DKI;
      merged.companyBankAccount = defaultData.companyBankAccount;
      merged.marketingStaff = JSON.parse(JSON.stringify(defaultData.marketingStaff));
      return merged;
    } catch (e) {
      console.warn('Failed to parse saved state, resetting to defaults', e);
    }
  }
  const defaults = JSON.parse(JSON.stringify(defaultData));
  applyAuthenticatedUser(defaults);
  return defaults;
}

export const store = reactive(loadInitialState());
export const clientSync = reactive({ loading: false, error: '' });
let clientLoadPromise = null;
const clientBusy = new Set();
export const orderSync = reactive({ loading: false, error: '', busy: false });
let orderLoadPromise = null;
const syncedOrders = reactive(new Map());

export const DIRECTOR_APPROVAL_THRESHOLD = 5000000;

export function orderRequiresDirectorApproval(order) {
  return Number(order?.grandTotal ?? order?.grand_total ?? 0) >= DIRECTOR_APPROVAL_THRESHOLD;
}

function canIssueInvoice(order) {
  return order?.serverManaged && order.status === 'Siap Invoice' && !order.invoice &&
    order.stockReadiness?.ready && order.submittedAt &&
    (!orderRequiresDirectorApproval(order) || Boolean(order.approvalDate));
}

export const readyInvoiceOrders = computed(() => Array.from(syncedOrders.values()).filter(canIssueInvoice));
export const issuedInvoices = computed(() => Array.from(syncedOrders.values(), order => order.invoice)
  .filter(Boolean).sort((a, b) => String(b.invoiceDate ?? '').localeCompare(String(a.invoiceDate ?? '')) || String(b.invoiceNumber).localeCompare(String(a.invoiceNumber))));

function requireOrderRole(role) {
  if (store.currentUser?.role !== role) throw new Error('Peran Anda tidak berhak melakukan tindakan ini.');
}

function mergeServerOrder(data, target) {
  const existing = target || store.orders.find(order => order.orderNumber === data.orderNumber);
  // A delayed list response may predate a write in this session. A browser cache
  // from a previous session is never evidence of a newer server version.
  if (existing && syncedOrders.get(data.orderNumber)?.version > data.version) return existing;
  syncedOrders.set(data.orderNumber, data);
  // Keep the existing UI identity and document references when upgrading a local draft.
  const documents = Object.fromEntries(['po', 'suratJalan', 'bast', 'faktur'].map(key => [key, {
    exists: false, number: '-', status: 'Belum Dibuat', date: '-', file: null,
  }]));
  const value = { documents, date: new Date().toISOString().slice(0, 10), ...data, id: existing?.id ?? data.id,
    isHold: false, holdReason: null, holdBy: null, holdDate: null };
  if (existing) {
    value.documents = { ...documents, ...existing.documents };
    // Old browser-only Hold flags cannot override a successfully read server order.
    // Keep their original metadata and local history instead of silently losing notes.
    if (existing.isHold || existing.holdReason || existing.holdBy || existing.holdDate) {
      value.legacyHold = existing.legacyHold || { isHold: Boolean(existing.isHold), holdReason: existing.holdReason ?? null,
        holdBy: existing.holdBy ?? null, holdDate: existing.holdDate ?? null };
    }
    // Existing downstream modules still keep follow-ups and shipping/payment events locally.
    // Refresh only the server-owned history; do not discard those existing records.
    if (existing.serverManaged || value.legacyHold) {
      const localEvents = (existing.timeline || []).filter(event => event.id == null);
      value.timeline = [...(data.timeline || []), ...localEvents];
    }
    Object.assign(existing, value);
  } else store.orders.unshift(value);
  if (data.invoice) {
    const invoice = store.invoices.find(item => item.invoiceNumber === data.invoice.invoiceNumber);
    if (invoice) Object.assign(invoice, data.invoice);
    else store.invoices.unshift(data.invoice);
  }
  for (const event of data.timeline || []) {
    const id = `order-${data.orderNumber}-${event.id}`;
    if (!store.activityLogs.some(log => log.id === id)) store.activityLogs.unshift({
      id, action: event.stage, target: data.orderNumber, details: event.notes,
      user: event.user, role: event.role, timestamp: event.timestamp,
    });
  }
  store.orders.sort((a, b) => {
    const dateA = a.date || '';
    const dateB = b.date || '';
    if (dateA !== dateB) return dateB.localeCompare(dateA);
    const numA = parseInt(String(a.orderNumber || '').replace(/\D/g, ''), 10) || Number(a.id) || 0;
    const numB = parseInt(String(b.orderNumber || '').replace(/\D/g, ''), 10) || Number(b.id) || 0;
    return numB - numA;
  });
  return existing || value;
}

async function runOrderAction(action) {
  if (orderSync.busy) throw new Error('Tunggu hingga proses pesanan selesai.');
  orderSync.busy = true;
  try { return await action(); } finally { orderSync.busy = false; }
}

const purchaseBusy = new Set();
let purchaseLoadPromise = null;

async function persistPurchaseProgress(purchase, action) {
  const existing = store.purchases.find(item => item.purchase_code === purchase.purchase_code);
  try {
    if (store.currentUser?.role === 'SUPPLIER' && !existing?.progress_persisted
      && existing?.supplier_status && existing.supplier_status !== 'Menunggu Konfirmasi') {
      try {
        const recovered = await purchaseWorkflow.progress(existing, 'recover');
        mergePurchaseRecords(store.purchases, [recovered]);
        purchase.progress_version = recovered.progress_version;
      } catch (e) {
        if (e?.response?.status !== 404) console.warn('[PO Recovery]', e);
      }
    }
    const saved = await purchaseWorkflow.progress(purchase, action);
    mergePurchaseRecords(store.purchases, [saved]);
    window.__alpharoRealtimePurchaseSync?.(saved);
  } catch (err) {
    if (err?.response?.status === 404) {
      throw new Error('PO belum tersimpan di server. Muat ulang dan pastikan PO valid sebelum melanjutkan.');
    }
    throw err;
  }
}

// Auto-save on change (debounced 200ms with storage sanitization)
watch(
  () => store,
  (newVal) => {
    if (preserveLegacyStorage) return;
    if (storageSaveTimer) clearTimeout(storageSaveTimer);
    storageSaveTimer = setTimeout(() => {
      saveStateToStorage(newVal);
    }, 200);
  },
  { deep: true }
);

if (typeof window !== 'undefined') {
  window.addEventListener('beforeunload', () => {
    if (storageSaveTimer) {
      clearTimeout(storageSaveTimer);
      saveStateToStorage(store);
    }
  });
}

// Store Actions & Business Logic
export const storeActions = {
  async createWarehouseRequest(payload) {
    const response = await api.post('/warehouse/requests', payload);
    const saved = response.data?.data;
    if (!saved?.id || !saved.request_code) throw new Error('Server tidak mengembalikan nomor pengajuan yang tersimpan.');
    const record = {
      ...saved, requestCode: saved.request_code, date: saved.request_date,
      requestedBy: saved.requested_by, projectName: saved.project_name,
      totalEstCost: Number(saved.total_est_cost),
      items: (saved.items || []).map(item => ({ ...item, estPrice: Number(item.est_price || 0) })),
    };
    if (!store.warehouseRequests) store.warehouseRequests = [];
    store.warehouseRequests = [record, ...store.warehouseRequests.filter(item => item.id !== saved.id)];
    this.addNotification('FINANCE', 'Pengajuan Kebutuhan Barang (Pengadaan)',
      'Pengajuan ' + saved.request_code + ' untuk proyek "' + saved.project_name + '" telah tersimpan.',
      'procurement', '/finance/purchases/create?requestCode=' + encodeURIComponent(saved.request_code || saved.id));
    this.addNotification('MARKETING', 'Pengadaan Barang Dalam Proses',
      'Pengajuan ' + saved.request_code + ' telah dikirim Gudang ke Finance.', 'warehouse', '/marketing/orders');
    this.addActivityLog('Pengajuan Kebutuhan Barang', saved.request_code, 'Diajukan ke Finance untuk proyek ' + saved.project_name);
    return record;
  },
  mergePurchases(purchases) { mergePurchaseRecords(store.purchases, purchases); },

  loadPurchases() {
    if (purchaseLoadPromise) return purchaseLoadPromise;
    purchaseLoadPromise = purchaseWorkflow.list().then(purchases => {
      mergePurchaseRecords(store.purchases, purchases, { replaceAll: true });
    }).finally(() => { purchaseLoadPromise = null; });
    return purchaseLoadPromise;
  },

  async loadWarehouseRequests() {
    if (!['FINANCE', 'WAREHOUSE', 'DIREKTUR'].includes(store.currentUser?.role)) return store.warehouseRequests || [];
    const list = await purchaseWorkflow.requests();
    if (Array.isArray(list)) {
      store.warehouseRequests = list.map((saved) => ({
        ...saved,
        requestCode: saved.request_code || saved.requestCode,
        date: saved.request_date || saved.date,
        requestedBy: saved.requested_by || saved.requestedBy,
        projectName: saved.project_name || saved.projectName,
        totalEstCost: Number(saved.total_est_cost ?? saved.totalEstCost ?? 0),
        items: (saved.items || []).map((item) => ({ ...item, estPrice: Number(item.est_price ?? item.estPrice ?? 0) })),
      }));
    }
    return store.warehouseRequests;
  },

  async createPurchase(payload) {
    requireOrderRole('FINANCE');
    if (purchaseBusy.has('create')) throw new Error('Penerbitan PO sedang diproses.');
    purchaseBusy.add('create');
    try {
      const purchase = await purchaseWorkflow.create({ ...payload, created_by: store.currentUser.name });
      mergePurchaseRecords(store.purchases, [purchase]);
      const request = store.warehouseRequests.find(item =>
        (item.requestCode || item.request_code) === purchase.warehouse_request_code);
      if (request) Object.assign(request, { status: 'DIPROSES_PEMBELIAN', purchaseCode: purchase.purchase_code, purchase_code: purchase.purchase_code });
      window.__alpharoRealtimePurchaseSync?.(purchase);
      return purchase;
    } finally { purchaseBusy.delete('create'); }
  },

  loadOrders() {
    if (orderLoadPromise) return orderLoadPromise;
    if (!['MARKETING', 'DIREKTUR', 'FINANCE', 'WAREHOUSE', 'ADMINISTRASI'].includes(store.currentUser?.role)) return Promise.resolve();
    orderSync.loading = true;
    const knownAtRequest = new Map(syncedOrders);
    orderLoadPromise = (async () => {
      try {
        const orders = await orderWorkflow.list();
        const numbers = new Set(orders.map(order => order.orderNumber));
        for (const [number, previous] of knownAtRequest) {
          if (!numbers.has(number) && syncedOrders.get(number) === previous) syncedOrders.delete(number);
        }
        store.orders = store.orders.filter(order => {
          return !order.serverManaged || numbers.has(order.orderNumber) || syncedOrders.has(order.orderNumber);
        });
        for (const order of orders) {
          mergeServerOrder(order);
        }
        store.orders.sort((a, b) => {
          const dateA = a.date || '';
          const dateB = b.date || '';
          if (dateA !== dateB) return dateB.localeCompare(dateA);
          const numA = parseInt(String(a.orderNumber || '').replace(/\D/g, ''), 10) || Number(a.id) || 0;
          const numB = parseInt(String(b.orderNumber || '').replace(/\D/g, ''), 10) || Number(b.id) || 0;
          return numB - numA;
        });
        orderSync.error = '';
      } catch {
        orderSync.error = 'Data pesanan belum tersinkron. Periksa koneksi lalu muat ulang sebelum melanjutkan.';
      } finally { orderSync.loading = false; orderLoadPromise = null; }
    })();
    return orderLoadPromise;
  },

  async saveOrderDraft(order) {
    requireOrderRole('MARKETING');
    if (!['Draft', 'Diajukan Client'].includes(order.status)) throw new Error('Rincian pesanan terkunci setelah diajukan.');
    return runOrderAction(async () => mergeServerOrder(await orderWorkflow.save(withOrderCustomerProfile(order)), store.orders.find(item => item.orderNumber === order.orderNumber)));
  },
  async checkOrderStock(order) {
    requireOrderRole('MARKETING');
    return runOrderAction(async () => mergeServerOrder(await orderWorkflow.stockCheck(order), order));
  },
  async requestWarehouseStock(order) {
    requireOrderRole('MARKETING');
    return runOrderAction(async () => mergeServerOrder(await orderWorkflow.requestWarehouse(order), order));
  },
  async approveWarehouseStock(order) {
    requireOrderRole('WAREHOUSE');
    return runOrderAction(async () => mergeServerOrder(await orderWorkflow.approveWarehouseStock(order), order));
  },
  resetToDefaults() {
    syncedOrders.clear();
    localStorage.removeItem(STORAGE_KEY);
    const defaults = JSON.parse(JSON.stringify(defaultData));
    Object.assign(store, defaults);
  },

  setAuthenticatedUser(user) {
    const roleObj = store.roles.find((r) => r.key === user.role);
    if (roleObj) {
      const activeSupplier = (user.role === 'SUPPLIER' && store.suppliers)
        ? (store.suppliers.find((s) =>
            s.email?.toLowerCase() === user.email?.toLowerCase()
            || (user.email?.toLowerCase() === 'supplier@alpharo.co.id' && s.code === 'SUP00001')
          ) || null)
        : null;

      const displayName = activeSupplier ? `${activeSupplier.contactPerson} (${activeSupplier.name})` : user.name;
      const resolvedCustomerId = user.customer_id ?? user.clientId ?? (roleObj.key === 'CLIENT' ? 1 : null);
      store.currentUser = {
        id: user.id,
        name: displayName,
        email: user.email,
        role: roleObj.key,
        division: roleObj.division,
        avatar: buildAvatarSvg(displayName),
        phone: user.phone || '',
        clientId: roleObj.key === 'CLIENT' ? resolvedCustomerId : null,
        customer_id: roleObj.key === 'CLIENT' ? resolvedCustomerId : null,
        supplierId: activeSupplier ? activeSupplier.id : (user.supplier_id ?? null),
        supplierCode: activeSupplier ? activeSupplier.code : null,
        supplierName: activeSupplier ? activeSupplier.name : null,
      };
      localStorage.setItem('user', JSON.stringify(store.currentUser));
    }
  },

  addActivityLog(action, target, details) {
    const now = new Date();
    const formatted = `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}-${String(now.getDate()).padStart(2, '0')} ${String(now.getHours()).padStart(2, '0')}:${String(now.getMinutes()).padStart(2, '0')}`;
    store.activityLogs.unshift({
      id: Date.now(),
      timestamp: formatted,
      user: store.currentUser.name,
      role: store.currentUser.role,
      action,
      target,
      details,
    });
  },

  addNotification(role, title, message, category, link) {
    if (Array.isArray(role)) {
      role.filter(Boolean).forEach((targetRole) => {
        this.addNotification(targetRole, title, message, category, link);
      });
      return;
    }

    const isDuplicate = store.notifications.some(
      (n) => n.role === role && n.title === title && n.message === message && !n.isRead
    );
    if (isDuplicate) return;

    const notifItem = {
      id: Date.now() + Math.floor(Math.random() * 1000),
      role,
      title,
      message,
      time: 'Baru saja',
      isRead: false,
      category,
      link,
      timestamp: new Date().toISOString(),
    };

    store.notifications.unshift(notifItem);

    if (typeof window !== 'undefined' && window.__alpharoRealtimeDispatch) {
      window.__alpharoRealtimeDispatch(notifItem);
    }
  },

  // CAPS-11: customer mutations must succeed on the server before updating the UI.
  loadClients() {
    if (clientLoadPromise) return clientLoadPromise;
    if (!['MARKETING', 'WAREHOUSE', 'FINANCE', 'ADMINISTRASI', 'DIREKTUR'].includes(store.currentUser?.role)) {
      if (!store.clients.length) {
        store.clients = JSON.parse(JSON.stringify(defaultData.clients || []));
      }
      return Promise.resolve(store.clients);
    }
    clientSync.loading = true;
    clientLoadPromise = (async () => {
      try {
        const response = await api.get('/customers');
        if (!Array.isArray(response.data?.data) || response.data.data.some(client => !client.id || !client.name || !client.code || !client.serverManaged)) throw new Error('Respons customer tidak valid.');
        store.clients = response.data.data;
        if (localStorage.getItem(LEGACY_CUSTOMERS_KEY) && !legacyCustomersBackup(store.clients)) {
          try { localStorage.removeItem(LEGACY_CUSTOMERS_KEY); } catch {}
        }
        clientSync.error = '';
        return store.clients;
      } catch (error) {
        if (!store.clients.length) {
          store.clients = JSON.parse(JSON.stringify(defaultData.clients || []));
        }
        clientSync.error = 'Data customer belum dapat dimuat dari server. Menampilkan data cadangan.';
        return store.clients;
      } finally { clientSync.loading = false; clientLoadPromise = null; }
    })();
    return clientLoadPromise;
  },

  async addClient(data) {
    requireOrderRole('MARKETING');
    if (clientLoadPromise) await clientLoadPromise;
    if (clientBusy.has('create')) throw new Error('Penyimpanan customer sedang diproses.');
    clientBusy.add('create');
    try {
      const saved = (await api.post('/customers', data)).data.data;
      if (!saved?.id || !saved.serverManaged) throw new Error('Customer belum dikonfirmasi tersimpan di server.');
      store.clients.unshift(saved);
      this.addActivityLog('Menambah Client Baru', saved.code, 'Customer tersimpan di server.');
      return saved;
    } finally { clientBusy.delete('create'); }
  },

  async updateClient(identifier, data) {
    requireOrderRole('MARKETING');
    if (clientLoadPromise) await clientLoadPromise;
    const key = String(identifier);
    if (clientBusy.has(key)) throw new Error('Perubahan customer sedang diproses.');
    clientBusy.add(key);
    try {
      const saved = (await api.put('/customers/' + encodeURIComponent(identifier), data)).data.data;
      if (!saved?.id || !saved.serverManaged) throw new Error('Perubahan customer belum dikonfirmasi server.');
      const index = store.clients.findIndex(client => client.id === saved.id);
      if (index >= 0) store.clients[index] = saved;
      else store.clients.unshift(saved);
      this.addActivityLog('Memperbarui Data Client', saved.code, 'Data customer diperbarui di server.');
      return saved;
    } finally { clientBusy.delete(key); }
  },

  async deleteClient(identifier) {
    requireOrderRole('MARKETING');
    await api.delete('/customers/' + encodeURIComponent(identifier));
    store.clients = store.clients.filter(client => client.id !== Number(identifier) && client.code !== String(identifier));
    this.addActivityLog('Menghapus Data Client', String(identifier), 'Customer yang tidak dipakai pesanan dihapus dari server.');
  },

  async createOrder(orderData) {
    requireOrderRole('MARKETING');
    const client = store.clients.find(item => item.id === Number(orderData.clientId));
    const draft = {
      ...orderData,
      orderNumber: `ORD-${new Date().getFullYear()}-${crypto.randomUUID().slice(0, 8).toUpperCase()}`,
      clientName: client?.name || orderData.clientName || 'Client Umum',
      customerProfile: client ? customerProfile(client) : orderData.customerProfile,
      date: new Date().toISOString().slice(0, 10), status: 'Draft',
    };
    const saved = await runOrderAction(async () => mergeServerOrder(await orderWorkflow.save(draft)));
    if (orderData.submitDirectly) return this.submitOrderForVerification(saved.id);
    return saved;
  },

  async deleteOrder(orderId) {
    requireOrderRole('MARKETING');
    const order = store.orders.find(item => item.id === orderId);
    if (!order || order.status !== 'Draft') throw new Error('Hanya draft yang dapat dihapus.');
    await runOrderAction(async () => {
      if (order.serverManaged) {
        await orderWorkflow.remove(order);
        syncedOrders.delete(order.orderNumber);
      }
      store.orders.splice(store.orders.indexOf(order), 1);
    });
  },

  async submitOrderForVerification(orderId) {
    requireOrderRole('MARKETING');
    const order = store.orders.find(item => item.id === orderId);
    if (!order || order.status !== 'Draft') throw new Error('Hanya draft yang dapat diajukan.');
    return runOrderAction(async () => {
      if (!order.serverManaged) mergeServerOrder(await orderWorkflow.save(withOrderCustomerProfile(order)), order);
      const result = mergeServerOrder(await orderWorkflow.submit(order), order);
      const director = result.status === 'Menunggu Verifikasi';
      this.addNotification(director ? 'DIREKTUR' : 'FINANCE', 'Pengajuan Pesanan',
        `Pesanan ${result.orderNumber}: ${result.status}.`, 'approval', director ? '/director/verification' : '/finance/invoices');
      return result;
    });
  },

  async approveOrder(orderId, notes = '') {
    requireOrderRole('DIREKTUR');
    const order = store.orders.find(item => item.id === orderId);
    if (!order?.serverManaged) throw new Error('Pesanan lama belum memiliki pengajuan server. Marketing perlu mengajukan pesanan yang valid.');
    return runOrderAction(async () => {
      const result = mergeServerOrder(await orderWorkflow.approve(order, notes), order);
      this.addNotification(['MARKETING', 'FINANCE'], 'Pesanan Siap Invoice',
        `Pesanan ${order.orderNumber} disetujui Direktur dan siap diperiksa Finance.`, 'order', '/finance/invoices');
      this.addActivityLog('Persetujuan Order', order.orderNumber, notes || 'Pesanan disetujui Direktur dan diteruskan ke Finance.');
      return result;
    });
  },

  async reviseOrder(orderId, notes = '') {
    requireOrderRole('DIREKTUR');
    const order = store.orders.find(item => item.id === orderId);
    if (!order?.serverManaged) throw new Error('Pesanan lama belum memiliki pengajuan server.');
    const trimmed = String(notes || '').trim();
    if (!trimmed) throw new Error('Catatan instruksi revisi wajib diisi oleh Direktur.');
    return runOrderAction(async () => {
      const result = mergeServerOrder(await orderWorkflow.revise(order, trimmed), order);
      this.addNotification('MARKETING', 'Instruksi Revisi Direktur',
        `Pesanan ${order.orderNumber} dikembalikan ke Draft untuk revisi: ${trimmed}`, 'order', '/marketing/orders');
      this.addActivityLog('Instruksi Revisi Order', order.orderNumber, trimmed);
      return result;
    });
  },

  // Finance Reminder Action to Marketing
  async sendPaymentReminderToMarketing(invoiceNumber, note = '') {
    const inv = issuedInvoices.value.find((i) => i.invoiceNumber === invoiceNumber)
      || store.invoices.find((i) => i.invoiceNumber === invoiceNumber);
    if (inv?.orderNumber) {
      const updated = await orderWorkflow.remindMarketing(inv.orderNumber, note);
      if (updated) mergeServerOrder(updated);
    }
    if (inv) {
      this.addNotification(
        'MARKETING',
        'Pengingat Penagihan Client',
        `Invoice ${inv.invoiceNumber} (${inv.clientName}) belum lunas (Sisa: Rp ${Number(inv.remainingAmount || 0).toLocaleString('id-ID')}). Catatan Finance: ${note || 'Mohon dibantu konfirmasi tanggal pembayaran dengan PIC client.'}`,
        'finance',
        '/marketing/orders'
      );
      this.addActivityLog('Kirim Pengingat Tagihan ke Marketing', inv.invoiceNumber, `Client: ${inv.clientName}, Sisa: Rp ${Number(inv.remainingAmount || 0).toLocaleString('id-ID')}`);
    }
  },

  // Administrasi Document Actions
  async generateDocument(orderNumber, docType, docNumber) {
    if (docType === 'faktur') await this.loadOrders();
    if (docType === 'faktur' && orderSync.error) throw new Error(orderSync.error);
    const order = store.orders.find((o) => o.orderNumber === orderNumber);
    if (docType === 'faktur' && (!order?.serverManaged || !order.submittedAt || (orderRequiresDirectorApproval(order) && !order.approvalDate) || !['Siap Invoice', 'Menunggu Pembayaran', 'Selesai'].includes(order.status))) {
      throw new Error('Pesanan belum mendapat persetujuan valid untuk invoice.');
    }
    if (order && order.documents) {
      const today = new Date().toISOString().split('T')[0];
      if (docType === 'po') {
        order.documents.po = { exists: true, number: docNumber || `PO-2026-${order.id}`, status: 'Lengkap', date: today, file: `PO_${order.orderNumber}.pdf` };
      } else if (docType === 'suratJalan') {
        order.documents.suratJalan = { exists: true, number: docNumber || `SJ-2026-${order.id}`, status: 'Lengkap', date: today, file: `SJ_${order.orderNumber}.pdf` };
      } else if (docType === 'bast') {
        order.documents.bast = { exists: true, number: docNumber || `BAST-2026-${order.id}`, status: 'Lengkap', date: today, file: `BAST_${order.orderNumber}.pdf` };
      } else if (docType === 'faktur') {
        order.documents.faktur = { exists: true, number: docNumber || `FK-2026-${order.id}`, status: 'Lengkap', date: today, file: `FK_${order.orderNumber}.pdf` };
      }

      this.addActivityLog(`Menerbitkan Dokumen ${docType.toUpperCase()}`, orderNumber, `Dokumen ${docNumber} telah dibuat & disimpan.`);
    }
  },

  // Warehouse Actions
  confirmFulfillment(fulfillmentId) {
    const item = store.warehouseFulfillments.find((f) => f.id === fulfillmentId);
    if (item) {
      item.status = 'Siap Dikirim';
      item.checkedBy = store.currentUser.name;

      const order = store.orders.find((o) => o.orderNumber === item.orderNumber);
      if (order) {
        order.fulfillmentStatus = 'Siap Dikirim';
      }

      this.addActivityLog('Konfirmasi Pemenuhan Barang', item.orderNumber, 'Semua item siap dikirim di Loading Dock.');
      this.addNotification('ADMINISTRASI', 'Barang Siap Dikirim', `Order ${item.orderNumber} telah siap dikirim oleh Gudang.`, 'warehouse', '/administration/delivery-notes');
    }
  },

  createShipment() {
    throw new Error('Pengiriman belum aktif. Pembayaran lunas dan SPJ siap harus diverifikasi di server terlebih dahulu.');
  },

  updateShipmentStatus() {
    throw new Error('Status pengiriman belum terhubung ke server dan tidak dapat dikonfirmasi dari browser.');
  },

  // Finance Actions (Unified Single Module: Invoice & Payments)
  async createInvoice(invoiceData) {
    requireOrderRole('FINANCE');
    const order = syncedOrders.get(invoiceData.orderNumber);
    if (orderSync.error) throw new Error(orderSync.error);
    if (!canIssueInvoice(order)) throw new Error('Periksa kembali pengajuan, stok, dan persetujuan pesanan sebelum menerbitkan invoice.');
    return runOrderAction(async () => {
      const { data, delivery } = await orderWorkflow.invoice(order, invoiceData);
      const result = mergeServerOrder(data);
      this.addNotification('MARKETING', 'Invoice Diterbitkan',
        `Invoice ${result.invoice.invoiceNumber} diterbitkan untuk ${order.orderNumber}.`, 'finance', '/marketing/orders');
      return { ...result.invoice, delivery };
    });
  },

  recordPayment() {
    throw new Error('Pembayaran belum terhubung ke penyedia pembayaran. Bukti transfer tidak dapat menandai invoice lunas.');
  },

  // Client Order Request (Public Portal & Client Role)
  submitClientOrderRequest(data) {
    const nextId = store.orders.length ? Math.max(0, ...store.orders.map((o) => Number(o.id)).filter(Number.isFinite)) + 1 : 1;
    const orderNumber = `ORD-${new Date().getFullYear()}-${String(nextId).padStart(4, '0')}`;
    const subtotal = (data.items || []).reduce((sum, item) => sum + (Number(item.qty || 0) * Number(item.price || 0)), 0);
    const tax = Math.round(subtotal * 0.11);
    const grandTotal = subtotal + tax;
    const assignedMarketing = data.marketingName || 'Budi Hartono, S.T.';

    const newOrder = {
      id: nextId,
      orderNumber,
      clientId: Number(data.clientId) || 1,
      clientName: data.clientName || 'Instansi / Sekolah Rekanan',
      contactPerson: data.contactPerson || '-',
      phone: data.phone || '-',
      email: data.email || '-',
      address: data.address || '',
      projectName: data.projectName || 'Pengadaan Kebutuhan Sarana Prasarana',
      date: new Date().toISOString().split('T')[0],
      submittedBy: data.contactPerson ? `${data.contactPerson} (Client Portal)` : 'Client Portal',
      marketingName: assignedMarketing,
      status: 'Diajukan Client',
      isHold: false,
      holdReason: null,
      holdBy: null,
      holdDate: null,
      urgency: data.urgency || 'Normal',
      targetDeliveryDate: data.targetDeliveryDate || '',
      approvedBy: null,
      approvalDate: null,
      approvalNotes: null,
      items: (data.items || []).map((it) => ({
        productId: it.productId || null,
        sku: it.sku || 'SKU-CUSTOM',
        name: it.name,
        qty: Number(it.qty),
        unit: it.unit || 'Unit',
        price: Number(it.price || 0),
        specs: it.specs || '',
        total: Number(it.qty) * Number(it.price || 0),
      })),
      subtotal,
      tax,
      grandTotal,
      notes: data.notes || '',
      supportingDocument: data.supportingDocument || null,
      timeline: [
        {
          stage: 'Pengajuan Client',
          user: data.contactPerson || 'Client / Sekolah',
          timestamp: new Date().toLocaleString('id-ID'),
          status: 'completed',
          notes: `Pengajuan kebutuhan barang mandiri via Portal Publik (${(data.items || []).length} item). Ditangani oleh Marketing: ${assignedMarketing}. Total Est: Rp ${grandTotal.toLocaleString('id-ID')}`,
        },
        {
          stage: 'Verifikasi & Review Marketing',
          user: assignedMarketing,
          timestamp: '-',
          status: 'in_progress',
          notes: `Menunggu review ketersediaan stok & penerbitan penawaran resmi oleh ${assignedMarketing}.`,
        },
      ],
      documents: {
        po: { exists: false, number: '-', status: 'Belum Dibuat', date: '-', file: null },
        suratJalan: { exists: false, number: '-', status: 'Belum Dibuat', date: '-', file: null },
        bast: { exists: false, number: '-', status: 'Belum Dibuat', date: '-', file: null },
        faktur: { exists: false, number: '-', status: 'Belum Dibuat', date: '-', file: null },
      },
      fulfillmentStatus: 'Menunggu Persiapan',
    };

    store.orders.unshift(newOrder);
    store.orders.sort((a, b) => {
      const dateA = a.date || '';
      const dateB = b.date || '';
      if (dateA !== dateB) return dateB.localeCompare(dateA);
      const numA = parseInt(String(a.orderNumber || '').replace(/\D/g, ''), 10) || Number(a.id) || 0;
      const numB = parseInt(String(b.orderNumber || '').replace(/\D/g, ''), 10) || Number(b.id) || 0;
      return numB - numA;
    });

    this.addNotification(
      'MARKETING',
      'Pengajuan Pesanan Baru dari Client',
      `Client ${newOrder.clientName} mengajukan pesanan baru (${newOrder.orderNumber}) untuk ditangani oleh ${assignedMarketing}: "${newOrder.projectName}". Total est. Rp ${grandTotal.toLocaleString('id-ID')}.`,
      'order',
      '/marketing/orders'
    );

    this.addActivityLog('Pengajuan Pesanan Baru Client', orderNumber, `Client: ${newOrder.clientName}, PIC Marketing: ${assignedMarketing}, Nilai: Rp ${grandTotal.toLocaleString('id-ID')}`);
    return newOrder;
  },

  // Marketing Accepts & Reviews Client Order Submission
  async acceptClientOrder(orderId, reviewData = {}) {
    requireOrderRole('MARKETING');
    const order = store.orders.find(item => item.id === orderId || item.orderNumber === orderId);
    if (!order || !['Diajukan Client', 'Draft'].includes(order.status)) throw new Error('Pesanan sudah diajukan dan rincian terkunci.');
    const saved = await this.saveOrderDraft({
      ...order, notes: reviewData.notes || order.notes,
      items: reviewData.items || order.items,
    });
    if (reviewData.actionType !== 'draft') {
      const checked = saved.serverManaged ? await this.checkOrderStock(saved) : saved;
      if (checked.stockReadiness && checked.stockReadiness.status !== 'Siap Diajukan') {
        return checked;
      }
      return this.submitOrderForVerification(checked.id);
    }
    return saved;
  },

  // Marketing Clarifies or Rejects Client Order
  async rejectClientOrder(orderId, reason = '') {
    requireOrderRole('MARKETING');
    const order = store.orders.find((o) => o.id === orderId || o.id === Number(orderId) || o.orderNumber === orderId);
    if (!order) return false;

    if (!['Diajukan Client', 'Draft'].includes(order.status)) throw new Error('Rincian pesanan terkunci setelah diajukan.');
    const trimmedReason = String(reason || '').trim() || 'Spesifikasi teknis di luar lingkup layanan atau stok tidak dapat dipenuhi.';

    if (order.serverManaged) {
      const updated = await runOrderAction(async () => mergeServerOrder(await orderWorkflow.reject(order, trimmedReason), order));
      this.addActivityLog('Penolakan Pengajuan Client', updated.orderNumber, `Alasan: ${trimmedReason}`);
      return true;
    }

    const marketingUser = store.currentUser?.name || 'Marketing';
    order.status = 'Ditolak';
    order.timeline.push({
      stage: 'Pengajuan Ditolak Marketing',
      user: marketingUser,
      timestamp: new Date().toLocaleString('id-ID'),
      status: 'completed',
      notes: `Alasan penolakan / klarifikasi: ${trimmedReason}`,
    });

    this.addNotification(
      'CLIENT',
      'Pengajuan Pesanan Belum Dapat Diproses',
      `Mohon maaf, pengajuan #${order.orderNumber} belum dapat disetujui oleh Marketing Alpharo. Alasan: ${trimmedReason}`,
      'order',
      '/portal?tab=tracking'
    );

    this.addActivityLog('Penolakan Pengajuan Client', order.orderNumber, `Alasan: ${trimmedReason}`);
    return true;
  },

  // Client Confirm Receipt of Goods (FR-CL-05)
  confirmClientReceipt(orderNumber, receiptData = {}) {
    const order = store.orders.find((o) => o.orderNumber === orderNumber);
    if (!order) return false;

    order.fulfillmentStatus = 'Selesai';
    const recipientName = receiptData.recipientName || 'Petugas Penerima Sekolah / PIC';
    const note = receiptData.notes || 'Barang telah diperiksa fisik lengkap dan sesuai spesifikasi.';

    order.timeline.push({
      stage: 'Barang Diterima & BAST',
      user: recipientName,
      timestamp: new Date().toLocaleString('id-ID'),
      status: 'completed',
      notes: `Penerimaan barang telah dikonfirmasi oleh client (${recipientName}). Catatan: ${note}`,
    });

    const inv = store.invoices.find((i) => i.orderNumber === orderNumber);
    if (inv && inv.status === 'Lunas') {
      order.status = 'Selesai';
    }

    const shipment = store.shipments.find((s) => s.orderNumber === orderNumber);
    if (shipment) {
      shipment.status = 'Selesai';
    }

    this.addNotification(
      'WAREHOUSE',
      'Client Konfirmasi Penerimaan Barang',
      `Order ${order.orderNumber} (${order.clientName}) telah dikonfirmasi diterima di lokasi oleh ${recipientName}.`,
      'warehouse',
      '/warehouse/shipments'
    );

    this.addNotification(
      'ADMINISTRASI',
      'BAST Siap Diarsipkan',
      `Penerimaan barang order ${order.orderNumber} telah tuntas. Segera verifikasi arsip BAST bertanda tangan.`,
      'document',
      '/administration/spj'
    );

    this.addActivityLog('Konfirmasi Penerimaan Barang', orderNumber, `Diterima oleh ${recipientName}. BAST tuntas.`);
  },

  // ==========================================
  // SUPPLIER ACTIONS (PROBIS TO-BE TAHAP 4 & 5)
  // ==========================================
  addSupplier(newSup) {
    if (!store.suppliers) store.suppliers = [];
    store.suppliers.push(newSup);
  },

  async confirmPurchaseOrderBySupplier(purchaseCode, supplierNotes = '') {
    const original = (store.purchases || []).find((x) => x.purchase_code === purchaseCode || x.id === purchaseCode);
    if (!original) throw new Error('PO tidak ditemukan.');
    const p = JSON.parse(JSON.stringify(original));
    p.supplier_status = 'Dikonfirmasi Supplier';
    p.supplier_confirmation_date = new Date().toISOString().split('T')[0];
    p.supplier_notes = supplierNotes || 'Pesanan telah diterima dan diverifikasi oleh Supplier. Barang sedang dipersiapkan untuk pengiriman.';

    // PROBIS TO-BE Tahap 4: Notifikasi ke Finance & Warehouse bahwa pesanan dikonfirmasi
    await persistPurchaseProgress(p, 'confirm');
    this.addNotification(
      ['FINANCE', 'WAREHOUSE'],
      'Pesanan Dikonfirmasi Supplier',
      `Supplier ${p.default_supplier} telah mengonfirmasi kesiapan barang untuk PO ${p.purchase_code}. Barang sedang disiapkan.`,
      'purchase',
      '/finance/purchases'
    );
    this.addActivityLog('Konfirmasi Pesanan PO', p.purchase_code, `Dikonfirmasi oleh Supplier ${p.default_supplier}.`);
    return true;
  },

  async dispatchSupplierDelivery(purchaseCode, deliveryData = {}) {
    const original = (store.purchases || []).find((x) => x.purchase_code === purchaseCode || x.id === purchaseCode);
    if (!original) throw new Error('PO tidak ditemukan.');
    const p = JSON.parse(JSON.stringify(original));
    p.supplier_status = 'Dikirim ke Gudang CV';
    const currentTime = new Date().toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' }) + ' WIB';
    const currentDate = new Date().toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric' });
    const courier = deliveryData.courier || 'Armada Internal Supplier';
    const trackingNum = deliveryData.tracking_number || `RESI-${Math.floor(100000 + Math.random() * 900000)}`;
    const sj = deliveryData.surat_jalan || `SJ/SUP/${Date.now().toString().slice(-6)}`;

    p.delivery_info = {
      surat_jalan: sj,
      courier: courier,
      tracking_number: trackingNum,
      dispatch_date: deliveryData.dispatch_date || new Date().toISOString().split('T')[0],
      est_arrival: deliveryData.est_arrival || new Date(Date.now() + 86400000).toISOString().split('T')[0],
      shipping_status: SHIPPING_STATUS.DISPATCHED,
      current_location: `Gudang Supplier (${p.default_supplier})`,
      last_updated: currentTime,
      notes: deliveryData.notes || 'Paket telah diserahterimakan ke kurir pengantar.',
      milestones: [
        {
          id: Date.now(),
          timestamp: `${currentDate} ${currentTime}`,
          status: SHIPPING_STATUS.DISPATCHED,
          location: `Gudang Supplier (${p.default_supplier})`,
          notes: deliveryData.notes || 'Surat Jalan resmi diterbitkan dan paket diberangkatkan.',
          updated_by: p.default_supplier || 'Supplier'
        }
      ]
    };

    // PROBIS TO-BE Tahap 4 & 5: Supplier mengirim barang -> Notifikasi ke Warehouse & Finance
    await persistPurchaseProgress(p, 'dispatch');
    this.addNotification(
      'WAREHOUSE',
      'Barang Supplier Sedang Dikirim ke Gudang',
      `Supplier ${p.default_supplier} telah mengirimkan barang untuk PO ${p.purchase_code} dengan No. Surat Jalan ${p.delivery_info.surat_jalan} (${p.delivery_info.courier} - ${p.delivery_info.tracking_number}). Mohon siapkan penerimaan fisik di gudang.`,
      'delivery',
      '/warehouse/fulfillment'
    );
    this.addNotification(
      'FINANCE',
      'Pengiriman Barang Supplier Berangkat',
      `Pesanan ${p.purchase_code} telah dikirim oleh Supplier ${p.default_supplier} (Surat Jalan: ${p.delivery_info.surat_jalan}).`,
      'purchase',
      '/finance/purchases'
    );
    this.addActivityLog('Kirim Barang Supplier', p.purchase_code, `No. SJ: ${p.delivery_info.surat_jalan}, Kurir: ${p.delivery_info.courier}`);
    return true;
  },

  async updateSupplierShipmentStatus(purchaseCode, updateData = {}) {
    const original = (store.purchases || []).find((x) => x.purchase_code === purchaseCode || x.id === purchaseCode);
    if (!original) throw new Error('PO tidak ditemukan.');
    const p = JSON.parse(JSON.stringify(original));

    if (!p.delivery_info) {
      p.delivery_info = {};
    }

    const currentTime = new Date().toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' }) + ' WIB';
    const currentDate = new Date().toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric' });

    if (updateData.shipping_status) p.delivery_info.shipping_status = updateData.shipping_status;
    if (updateData.courier) p.delivery_info.courier = updateData.courier;
    if (updateData.tracking_number) p.delivery_info.tracking_number = updateData.tracking_number;
    if (updateData.est_arrival) p.delivery_info.est_arrival = updateData.est_arrival;
    if (updateData.location) p.delivery_info.current_location = updateData.location;
    if (updateData.notes) p.delivery_info.notes = updateData.notes;
    p.delivery_info.last_updated = currentTime;

    if (!Array.isArray(p.delivery_info.milestones)) {
      p.delivery_info.milestones = [];
    }

    const newMilestone = {
      id: Date.now(),
      timestamp: `${currentDate} ${currentTime}`,
      status: updateData.shipping_status || 'Pembaruan Posisi Kurir',
      location: updateData.location || 'Dalam Perjalanan Menuju Gudang',
      notes: updateData.notes || '',
      updated_by: p.default_supplier || 'Supplier'
    };
    p.delivery_info.milestones.unshift(newMilestone);

    // PROBIS TO-BE: Notifikasi Real-time ke Warehouse
    await persistPurchaseProgress(p, 'tracking');
    this.addNotification(
      'WAREHOUSE',
      'Update Status Pengiriman Kurir Vendor',
      `Supplier ${p.default_supplier} memperbarui pengiriman PO ${p.purchase_code} (Resi: ${p.delivery_info.tracking_number}): "${updateData.shipping_status}" - Posisi: ${updateData.location || '-'}.`,
      'delivery',
      '/warehouse/fulfillment'
    );

    this.addActivityLog('Update Status Kurir', p.purchase_code, `Status: ${updateData.shipping_status}, Lokasi: ${updateData.location || '-'}`);

    return true;
  },

  async resolveSupplierDiscrepancy(purchaseCode, resolutionData = {}) {
    const original = (store.purchases || []).find((x) => x.purchase_code === purchaseCode || x.id === purchaseCode);
    if (!original) throw new Error('PO tidak ditemukan.');
    const p = JSON.parse(JSON.stringify(original));
    p.supplier_status = 'Barang Pengganti Dikirim';
    const repSJ = resolutionData.replacement_surat_jalan || `SJ-REP-${Date.now().toString().slice(-6)}`;
    const currentTime = new Date().toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' }) + ' WIB';
    const currentDate = new Date().toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric' });

    p.discrepancy_resolution = {
      action: resolutionData.action || 'Penggantian Barang Baru 100% Sesuai Spesifikasi',
      replacement_surat_jalan: repSJ,
      courier: resolutionData.courier || p.delivery_info?.courier || 'Armada Supplier',
      tracking_number: resolutionData.tracking_number || p.delivery_info?.tracking_number || '-',
      dispatch_date: resolutionData.dispatch_date || new Date().toISOString().split('T')[0],
      est_arrival: resolutionData.est_arrival || new Date(Date.now() + 86400000).toISOString().split('T')[0],
      notes: resolutionData.notes || 'Barang pengganti telah disiapkan dan dikirimkan kembali ke gudang CV Alpharo.',
      resolved_date: new Date().toISOString().split('T')[0],
    };

    // Sinkronkan info pengiriman dengan Surat Jalan Pengganti
    p.delivery_info = {
      ...(p.delivery_info || {}),
      surat_jalan: repSJ,
      courier: p.discrepancy_resolution.courier,
      tracking_number: p.discrepancy_resolution.tracking_number,
      dispatch_date: p.discrepancy_resolution.dispatch_date,
      est_arrival: p.discrepancy_resolution.est_arrival,
      shipping_status: SHIPPING_STATUS.REPLACEMENT,
      current_location: `Gudang Supplier (${p.default_supplier})`,
      last_updated: currentTime,
      notes: p.discrepancy_resolution.notes,
      is_replacement: true,
      status: 'Dalam Pengiriman',
      milestones: [
        {
          id: Date.now(),
          timestamp: `${currentDate} ${currentTime}`,
          status: 'Barang Pengganti Diberangkatkan (Retur)',
          location: `Gudang Supplier (${p.default_supplier})`,
          notes: `SJ Pengganti: ${repSJ} - ${p.discrepancy_resolution.notes}`,
          updated_by: p.default_supplier || 'Supplier'
        },
        ...(p.delivery_info?.milestones || [])
      ]
    };

    // PROBIS TO-BE Tahap 5b: Notifikasi ke Warehouse dan Finance
    await persistPurchaseProgress(p, 'replacement');
    this.addNotification(
      'WAREHOUSE',
      'Barang Pengganti Supplier Dikirim Ulang',
      `Supplier ${p.default_supplier} telah mengirim ulang barang pengganti untuk PO ${p.purchase_code} (SJ Pengganti: ${repSJ}). Aksi terima/tolak barang aktif saat status pengiriman Menuju Alamat Gudang.`,
      'delivery',
      '/warehouse/fulfillment'
    );
    this.addNotification(
      'FINANCE',
      'Supplier Mengirimkan Barang Pengganti',
      `Supplier ${p.default_supplier} telah memproses retur PO ${p.purchase_code} dengan mengirimkan barang pengganti (SJ: ${repSJ}).`,
      'delivery',
      '/finance/purchases'
    );
    this.addActivityLog('Kirim Barang Pengganti Supplier', p.purchase_code, `Barang pengganti dikirim (SJ: ${repSJ})`);
    return true;
  },

  async rejectPurchaseOrderBySupplier(purchaseCode, reason = '') {
    const original = (store.purchases || []).find((x) => x.purchase_code === purchaseCode || x.id === purchaseCode);
    if (!original) throw new Error('PO tidak ditemukan.');
    const p = JSON.parse(JSON.stringify(original));
    p.supplier_status = 'Ditolak Supplier';
    p.rejection_reason = reason || 'Stok tidak mencukupi atau kendala logistik supplier.';

    await persistPurchaseProgress(p, 'reject');
    this.addNotification(
      'FINANCE',
      'Pesanan Ditolak oleh Supplier',
      `Supplier ${p.default_supplier} menolak pesanan PO ${p.purchase_code}. Alasan: ${p.rejection_reason}`,
      'alert',
      '/finance/purchases'
    );
    this.addActivityLog('Penolakan PO oleh Supplier', p.purchase_code, `Alasan: ${p.rejection_reason}`);
    return true;
  },
};

// A pending click cannot repeat a transition, notification or activity entry in the same tab.
for (const method of ['confirmPurchaseOrderBySupplier', 'dispatchSupplierDelivery', 'updateSupplierShipmentStatus',
  'resolveSupplierDiscrepancy', 'rejectPurchaseOrderBySupplier']) {
  const action = storeActions[method];
  storeActions[method] = async function (code, ...args) {
    if (purchaseBusy.has(code)) throw new Error('Proses PO sedang berjalan.');
    purchaseBusy.add(code);
    try { return await action.call(this, code, ...args); }
    finally { purchaseBusy.delete(code); }
  };
}

