import { reactive } from 'vue';
import api from './api';
import { store, storeActions } from '../stores/mockData';
import { warehouseShipmentService } from './warehouseShipmentService';

const wibDateFormatter = new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Jakarta' });
const wibDateTimeFormatter = new Intl.DateTimeFormat('id-ID', {
  day: '2-digit',
  month: 'short',
  year: 'numeric',
  hour: '2-digit',
  minute: '2-digit',
  timeZone: 'Asia/Jakarta',
});

function todayWibIso() {
  return wibDateFormatter.format(new Date());
}

function toWibDateKey(value) {
  if (!value) return '';
  if (/^\d{4}-\d{2}-\d{2}$/.test(String(value))) return String(value);
  const parsed = new Date(value);
  if (Number.isNaN(parsed.getTime())) return '';
  return wibDateFormatter.format(parsed);
}

export function formatExecutiveDateTime(value) {
  if (!value) return '-';
  if (/^\d{4}-\d{2}-\d{2}$/.test(String(value))) {
    const parsed = new Date(`${value}T00:00:00+07:00`);
    return Number.isNaN(parsed.getTime())
      ? String(value)
      : new Intl.DateTimeFormat('id-ID', { day: '2-digit', month: 'short', year: 'numeric', timeZone: 'Asia/Jakarta' }).format(parsed);
  }
  const parsed = new Date(value);
  if (Number.isNaN(parsed.getTime())) return String(value);
  return `${wibDateTimeFormatter.format(parsed)} WIB`;
}

export function formatRupiah(value) {
  return `Rp ${Math.round(Number(value || 0)).toLocaleString('id-ID')}`;
}

export const directorExecutiveState = reactive({
  payments: [],
  paymentsMeta: { totalPaidAmount: 0, counts: {} },
  purchases: [],
  warehouseRequests: [],
  products: [],
  spjProjects: [],
  customers: [],
  loading: false,
  loaded: false,
  error: '',
  lastUpdated: null,
});

let inflightRefresh = null;
// Katalog ~2.000+ SKU dan daftar instansi tidak perlu diunduh ulang setiap polling 15 detik.
const PRODUCT_CACHE_TTL_MS = 5 * 60 * 1000;
let productsFetchedAt = 0;
let customersFetchedAt = 0;

export async function refreshDirectorExecutiveData({ silent = false, forceProducts = false } = {}) {
  if (inflightRefresh) return inflightRefresh;
  if (!silent && !directorExecutiveState.loaded) {
    directorExecutiveState.loading = true;
  }

  const shouldFetchProducts = forceProducts
    || !directorExecutiveState.products.length
    || Date.now() - productsFetchedAt > PRODUCT_CACHE_TTL_MS;
  const shouldFetchCustomers = forceProducts
    || !directorExecutiveState.customers.length
    || Date.now() - customersFetchedAt > PRODUCT_CACHE_TTL_MS;

  inflightRefresh = (async () => {
    const results = await Promise.allSettled([
      storeActions.loadOrders(),
      api.get('/payments'),
      api.get('/purchases'),
      api.get('/warehouse/requests'),
      shouldFetchProducts ? api.get('/products?per_page=-1') : Promise.resolve(null),
      api.get('/spj/projects'),
      shouldFetchCustomers ? api.get('/customers?per_page=-1') : Promise.resolve(null),
      warehouseShipmentService.fetchShipments(),
    ]);

    const [, paymentsRes, purchasesRes, requestsRes, productsRes, spjRes, customersRes] = results;

    if (paymentsRes.status === 'fulfilled') {
      directorExecutiveState.payments = Array.isArray(paymentsRes.value.data?.data) ? paymentsRes.value.data.data : [];
      directorExecutiveState.paymentsMeta = paymentsRes.value.data?.meta || { totalPaidAmount: 0, counts: {} };
    }
    if (purchasesRes.status === 'fulfilled') {
      directorExecutiveState.purchases = Array.isArray(purchasesRes.value.data?.data) ? purchasesRes.value.data.data : [];
    }
    if (requestsRes.status === 'fulfilled') {
      directorExecutiveState.warehouseRequests = Array.isArray(requestsRes.value.data?.data) ? requestsRes.value.data.data : [];
    }
    if (productsRes.status === 'fulfilled' && productsRes.value) {
      const list = Array.isArray(productsRes.value.data?.data) ? productsRes.value.data.data : [];
      directorExecutiveState.products = list;
      productsFetchedAt = Date.now();
      if (list.length) store.products = list;
    }
    if (spjRes.status === 'fulfilled') {
      directorExecutiveState.spjProjects = Array.isArray(spjRes.value.data?.data) ? spjRes.value.data.data : [];
    }
    if (customersRes.status === 'fulfilled' && customersRes.value) {
      directorExecutiveState.customers = Array.isArray(customersRes.value.data?.data) ? customersRes.value.data.data : [];
      customersFetchedAt = Date.now();
    }

    const anySucceeded = results.some(item => item.status === 'fulfilled');
    if (anySucceeded) {
      directorExecutiveState.loaded = true;
      directorExecutiveState.lastUpdated = new Date();
      directorExecutiveState.error = '';
    } else {
      directorExecutiveState.error = 'Sebagian data operasional server sedang tidak dapat dimuat.';
    }

    directorExecutiveState.loading = false;
    inflightRefresh = null;
    return directorExecutiveState;
  })();

  return inflightRefresh;
}

export function getAuthoritativeOrders() {
  const all = Array.isArray(store.orders) ? store.orders : [];
  const serverOrders = all.filter(order => order?.serverManaged);
  return serverOrders.length > 0 ? serverOrders : all;
}

export function computeOrderFinancials(order, catalogProducts = []) {
  const items = Array.isArray(order?.items) ? order.items : [];
  const subtotal = Number(
    order?.subtotal ?? items.reduce((sum, item) => sum + Number(item.qty || 0) * Number(item.price || 0), 0),
  );
  const productsSource = catalogProducts.length ? catalogProducts : (directorExecutiveState.products.length ? directorExecutiveState.products : (store.products || []));
  const productBySku = new Map(
    productsSource.filter(p => p?.sku).map(p => [String(p.sku).toLowerCase(), p]),
  );

  const unitCosts = items.map(item => {
    if (order?.serverManaged) {
      const readinessLine = (order.stockReadiness?.items || []).find(line => line.sku === item.sku);
      if (readinessLine?.estimatedUnitCost !== undefined && readinessLine?.estimatedUnitCost !== null) {
        return Number(readinessLine.estimatedUnitCost);
      }
    }
    const product = item?.sku ? productBySku.get(String(item.sku).toLowerCase()) : null;
    const candidate = Number(product?.hpp || product?.last_buy_price || product?.costPrice || 0);
    return candidate > 0 ? candidate : null;
  });

  const hasCompleteCost = items.length > 0 && unitCosts.every(cost => cost !== null && Number.isFinite(cost) && cost > 0);
  const hpp = hasCompleteCost
    ? items.reduce((sum, item, idx) => sum + unitCosts[idx] * Number(item.qty || 0), 0)
    : null;
  const grossMarginRp = hpp === null ? null : subtotal - hpp;
  const grossMarginPct = grossMarginRp !== null && subtotal > 0
    ? Math.round((grossMarginRp / subtotal) * 100)
    : null;

  let marginTone = 'neutral';

  if (grossMarginPct !== null) {
    if (grossMarginPct >= 20) {
      marginTone = 'green';
    } else if (grossMarginPct >= 10) {
      marginTone = 'amber';
    } else {
      marginTone = 'rose';
    }
  }

  const tax = Number(order?.tax ?? Math.round(subtotal * 0.11));
  const grandTotal = Number(order?.grandTotal ?? subtotal + tax);

  return {
    subtotal,
    hpp,
    grossMarginRp,
    grossMarginPct,
    marginTone,
    tax,
    grandTotal,
  };
}

export function extractDirectorDecisions(orders = []) {
  const decisions = [];

  for (const order of orders) {
    const timeline = Array.isArray(order?.timeline) ? order.timeline : [];
    const matchedEvents = timeline.filter(
      ev => ev && ['Disetujui Direktur', 'Dikembalikan Direktur untuk Revisi'].includes(ev.stage),
    );

    if (matchedEvents.length > 0) {
      for (const ev of matchedEvents) {
        const isApproved = ev.stage === 'Disetujui Direktur';
        decisions.push({
          key: `${order.id}-${ev.id || ev.timestamp || ev.stage}`,
          orderId: order.id,
          orderNumber: order.orderNumber,
          clientName: order.clientName || '-',
          projectName: order.projectName || '-',
          grandTotal: Number(order.grandTotal || 0),
          decisionType: isApproved ? 'approved' : 'revised',
          decisionLabel: isApproved ? 'Disetujui' : 'Dikembalikan untuk Revisi',
          timestamp: ev.timestamp || order.approvalDate || order.date || '',
          displayDate: formatExecutiveDateTime(ev.timestamp || order.approvalDate || order.date),
          dateKey: toWibDateKey(ev.timestamp || order.approvalDate || order.date),
          actor: ev.user || order.approvedBy || 'Direktur',
          notes: ev.notes || order.approvalNotes || '-',
          currentStatus: order.status,
        });
      }
    } else if (order?.approvalDate) {
      decisions.push({
        key: `${order.id}-legacy-approval`,
        orderId: order.id,
        orderNumber: order.orderNumber,
        clientName: order.clientName || '-',
        projectName: order.projectName || '-',
        grandTotal: Number(order.grandTotal || 0),
        decisionType: 'approved',
        decisionLabel: order.status === 'Ditolak' ? 'Ditolak' : 'Disetujui',
        timestamp: order.approvalDate,
        displayDate: formatExecutiveDateTime(order.approvalDate),
        dateKey: toWibDateKey(order.approvalDate),
        actor: order.approvedBy || 'Direktur',
        notes: order.approvalNotes || '-',
        currentStatus: order.status,
      });
    }
  }

  return decisions.sort((a, b) => String(b.timestamp || '').localeCompare(String(a.timestamp || '')));
}

export function extractExecutiveInvoices(orders = [], payments = []) {
  const today = todayWibIso();
  const paidByOrderNumber = new Map();

  for (const pay of payments) {
    if (String(pay?.status || '').toLowerCase() === 'paid' && pay.orderNumber) {
      paidByOrderNumber.set(pay.orderNumber, (paidByOrderNumber.get(pay.orderNumber) || 0) + Number(pay.amount || 0));
    }
  }

  const serverOrdersWithInvoice = orders.filter(order => order?.serverManaged && order?.invoice);
  if (serverOrdersWithInvoice.length > 0 || orders.some(order => order?.serverManaged)) {
    return serverOrdersWithInvoice.map(order => {
      const inv = order.invoice || {};
      const totalAmount = Number(inv.totalAmount ?? order.grandTotal ?? 0);
      const orderMarkedPaid = ['Lunas', 'Selesai'].includes(order.status) || inv.status === 'Lunas';
      const paidFromMidtrans = paidByOrderNumber.get(order.orderNumber) || 0;
      const paidAmount = orderMarkedPaid
        ? totalAmount
        : Math.min(totalAmount, Math.max(Number(inv.paidAmount || 0), paidFromMidtrans));
      const remainingAmount = Math.max(0, totalAmount - paidAmount);
      const dueDate = inv.dueDate || '';
      const isOverdue = remainingAmount > 0 && Boolean(dueDate) && dueDate < today;
      const status = remainingAmount === 0
        ? 'Lunas'
        : isOverdue
          ? 'Jatuh Tempo'
          : paidAmount > 0
            ? 'Sebagian'
            : 'Belum Dibayar';

      return {
        id: inv.id || `inv-${order.id}`,
        invoiceNumber: inv.invoiceNumber || order.orderNumber,
        orderNumber: order.orderNumber,
        clientName: inv.clientName || order.clientName || '-',
        projectName: inv.projectName || order.projectName || '-',
        invoiceDate: inv.invoiceDate || order.date || '',
        dueDate: dueDate || '-',
        totalAmount,
        paidAmount,
        remainingAmount,
        isOverdue,
        status,
        serverManaged: true,
      };
    });
  }

  return (store.invoices || []).map(inv => ({
    id: inv.id,
    invoiceNumber: inv.invoiceNumber,
    orderNumber: inv.orderNumber,
    clientName: inv.clientName || '-',
    projectName: inv.projectName || '-',
    invoiceDate: inv.invoiceDate || '',
    dueDate: inv.dueDate || '-',
    totalAmount: Number(inv.totalAmount || 0),
    paidAmount: Number(inv.paidAmount || 0),
    remainingAmount: Number(inv.remainingAmount || 0),
    isOverdue: inv.status === 'Jatuh Tempo',
    status: inv.status || 'Belum Dibayar',
    serverManaged: false,
  }));
}

export function summarizeSpjProject(project) {
  const docs = Array.isArray(project?.documents) ? project.documents : [];
  const finalCount = docs.filter(doc => doc?.status === 'FINAL').length;
  const totalDocs = 15;
  const suratJalanFinal = docs.some(doc => doc?.doc_key === 'surat_jalan' && doc?.status === 'FINAL');
  const isComplete = finalCount >= totalDocs;

  let statusLabel = `Penyusunan (${finalCount}/${totalDocs})`;
  if (isComplete) statusLabel = 'Lengkap';
  else if (suratJalanFinal) statusLabel = `Siap Kirim (${finalCount}/${totalDocs})`;

  return {
    id: project.id,
    projectId: project.project_id,
    orderNumber: project.order_number || project.project_id,
    clientName: project.customer_name || '-',
    projectName: project.project_name || project.activity_name || '-',
    projectValue: Number(project.project_value || project.invoice_value || 0),
    finalCount,
    totalDocs,
    suratJalanFinal,
    isComplete,
    statusLabel,
    updatedAt: project.updated_at || project.created_at || '',
    dateKey: toWibDateKey(project.updated_at || project.created_at),
  };
}
