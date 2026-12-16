import { reactive } from 'vue';
import api from './api';
import { store, storeActions } from '../stores/mockData';
import { warehouseShipmentService, warehouseShipmentState } from './warehouseShipmentService';

const wibDateFormatter = new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Jakarta' });
const wibDateTimeFormatter = new Intl.DateTimeFormat('id-ID', {
  day: '2-digit',
  month: 'short',
  year: 'numeric',
  hour: '2-digit',
  minute: '2-digit',
  timeZone: 'Asia/Jakarta',
});

export function todayWibIso() {
  return wibDateFormatter.format(new Date());
}

export function toWibDateKey(value) {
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

export async function refreshDirectorExecutiveData({ silent = false } = {}) {
  if (inflightRefresh) return inflightRefresh;
  if (!silent && !directorExecutiveState.loaded) {
    directorExecutiveState.loading = true;
  }

  inflightRefresh = (async () => {
    const results = await Promise.allSettled([
      storeActions.loadOrders(),
      api.get('/payments'),
      api.get('/purchases'),
      api.get('/warehouse/requests'),
      api.get('/products?per_page=-1'),
      api.get('/spj/projects'),
      api.get('/customers?per_page=-1'),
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
    if (productsRes.status === 'fulfilled') {
      const list = Array.isArray(productsRes.value.data?.data) ? productsRes.value.data.data : [];
      directorExecutiveState.products = list;
      if (list.length) store.products = list;
    }
    if (spjRes.status === 'fulfilled') {
      directorExecutiveState.spjProjects = Array.isArray(spjRes.value.data?.data) ? spjRes.value.data.data : [];
    }
    if (customersRes.status === 'fulfilled') {
      directorExecutiveState.customers = Array.isArray(customersRes.value.data?.data) ? customersRes.value.data.data : [];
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

  let marginFeasibility = hpp === null
    ? 'Data HPP belum lengkap'
    : 'Subtotal bernilai nol';
  let marginTone = 'neutral';

  if (grossMarginPct !== null) {
    if (grossMarginPct >= 20) {
      marginFeasibility = `Margin Sehat (${grossMarginPct}%)`;
      marginTone = 'green';
    } else if (grossMarginPct >= 10) {
      marginFeasibility = `Margin Wajar (${grossMarginPct}%)`;
      marginTone = 'amber';
    } else {
      marginFeasibility = `Margin Rendah (${grossMarginPct}%)`;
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
    marginFeasibility,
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

export function getUnifiedShipmentRows() {
  const queueRows = (warehouseShipmentState.queue || []).map(q => ({
    key: `queue-${q.order_number}`,
    kind: 'queue',
    orderNumber: q.order_number,
    trackingNumber: q.order_number,
    shipmentNumber: '-',
    clientName: q.customer_name || '-',
    projectName: q.project_name || '-',
    driverName: q.spj_driver_name || 'Menunggu Penugasan',
    totalQty: Number(q.total_qty || 0),
    spjSummary: `${Number(q.spj_final_docs_count || 0)}/15 Dokumen`,
    dispatchedAt: '',
    arrivedAt: '',
    dateKey: toWibDateKey(q.paid_at),
    status: q.ready_to_ship ? 'Siap Dikirim' : 'Menunggu SPJ',
  }));

  const sentRows = (warehouseShipmentState.shipments || []).map(s => ({
    key: `ship-${s.shipment_number || s.id}`,
    kind: 'shipment',
    orderNumber: s.order_number,
    trackingNumber: s.tracking_number || s.order_number,
    shipmentNumber: s.shipment_number || s.order_number,
    clientName: s.customer_name || '-',
    projectName: s.project_name || '-',
    driverName: s.driver_name || s.courier_name || 'Armada Internal CV Alpharo',
    totalQty: Number(s.total_qty || 0),
    spjSummary: 'Surat Jalan Final',
    dispatchedAt: formatExecutiveDateTime(s.dispatched_at),
    arrivedAt: s.arrived_at ? formatExecutiveDateTime(s.arrived_at) : '-',
    dateKey: toWibDateKey(s.arrived_at || s.dispatched_at),
    status: s.status === 'Dikirim' ? 'Sedang Dikirim' : (s.status || 'Tiba di Lokasi'),
  }));

  return [...sentRows, ...queueRows];
}

const poActionLabels = {
  confirm: 'Konfirmasi PO oleh Supplier',
  dispatch: 'Pengiriman Barang oleh Supplier',
  tracking: 'Pembaruan Pengiriman Supplier',
  arrival: 'Kedatangan Barang di Gudang',
  receipt: 'Pemeriksaan & Penerimaan Fisik Gudang',
  discrepancy: 'Laporan Ketidaksesuaian Fisik',
  followup: 'Tindak Lanjut Retur oleh Finance',
  replacement: 'Pengiriman Pengganti oleh Supplier',
  reject: 'Penolakan PO oleh Supplier',
};

export function buildExecutiveAuditTrail({
  orders = [],
  purchases = [],
  payments = [],
  fallbackLogs = [],
} = {}) {
  const entries = [];

  for (const order of orders) {
    for (const ev of order?.timeline || []) {
      if (!ev) continue;
      entries.push({
        id: `ord-${order.orderNumber}-${ev.id || ev.timestamp || ev.stage}`,
        rawTimestamp: ev.timestamp || order.date || '',
        timestamp: formatExecutiveDateTime(ev.timestamp || order.date),
        dateKey: toWibDateKey(ev.timestamp || order.date),
        user: ev.user || 'Sistem',
        role: ev.role || 'INTERNAL',
        module: 'Order Proyek',
        action: ev.stage || 'Pembaruan Order',
        target: order.orderNumber,
        clientName: order.clientName || '',
        details: ev.notes || `${order.clientName || ''} — ${order.projectName || ''}`,
      });
    }
  }

  for (const po of purchases) {
    for (const ev of po?.progress_history || []) {
      if (!ev) continue;
      entries.push({
        id: `po-${po.purchase_code}-${ev.version || ev.timestamp}`,
        rawTimestamp: ev.timestamp || po.transaction_date || '',
        timestamp: formatExecutiveDateTime(ev.timestamp || po.transaction_date),
        dateKey: toWibDateKey(ev.timestamp || po.transaction_date),
        user: ev.user || po.created_by || 'Petugas',
        role: ev.role || 'WAREHOUSE',
        module: 'Pengadaan & PO',
        action: poActionLabels[ev.action] || `Progres PO (${ev.action})`,
        target: po.purchase_code,
        clientName: po.default_supplier || '',
        details: `${po.default_supplier || 'Supplier'} — ${po.request_purpose || po.project_name || 'Pengadaan stok gudang'}`,
      });
    }
  }

  for (const pay of payments) {
    if (!pay) continue;
    const stamp = pay.paidAt || pay.createdAt || '';
    const isPaid = String(pay.status || '').toLowerCase() === 'paid';
    entries.push({
      id: `pay-${pay.id || pay.providerOrderId}`,
      rawTimestamp: stamp,
      timestamp: formatExecutiveDateTime(stamp),
      dateKey: toWibDateKey(stamp),
      user: pay.verifiedBy || (isPaid ? 'Midtrans / Finance' : 'Portal Pelanggan'),
      role: 'FINANCE',
      module: 'Pembayaran',
      action: isPaid ? 'Pelunasan Invoice Terverifikasi' : `Instruksi Pembayaran (${pay.statusLabel || pay.status})`,
      target: pay.invoiceNumber || pay.orderNumber || '-',
      clientName: pay.customerName || '',
      details: `${pay.paymentMethod || 'Midtrans'} ${pay.paymentChannel ? `(${pay.paymentChannel})` : ''} — ${formatRupiah(pay.amount)}`,
    });
  }

  if (entries.length === 0 && Array.isArray(fallbackLogs) && fallbackLogs.length > 0) {
    return fallbackLogs.map((log, idx) => ({
      id: `local-${log.id || idx}`,
      rawTimestamp: log.timestamp || '',
      timestamp: log.timestamp || '-',
      dateKey: toWibDateKey(log.timestamp),
      user: log.user || 'Pengguna',
      role: log.role || 'INTERNAL',
      module: 'Aktivitas',
      action: log.action || '-',
      target: log.target || '-',
      clientName: '',
      details: log.details || '-',
    }));
  }

  return entries.sort((a, b) => String(b.rawTimestamp || '').localeCompare(String(a.rawTimestamp || '')));
}
