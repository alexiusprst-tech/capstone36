<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import { RefreshCw, Search, X } from 'lucide-vue-next';
import Modal from './Modal.vue';
import PurchaseInvoiceModal from './PurchaseInvoiceModal.vue';
import PurchaseStatusBadge from './PurchaseStatusBadge.vue';
import PurchaseTrackingModal from './PurchaseTrackingModal.vue';
import PurchaseReceiptHistory from './PurchaseReceiptHistory.vue';
import ShippingStatusLabel from './ShippingStatusLabel.vue';
import { useRoute, useRouter } from '../../navigation';
import { purchaseWorkflow } from '../../services/purchaseWorkflow';
import { isReadyForWarehouseReceiving } from '../../services/shippingStatus';
import { orderError } from '../../services/orderWorkflow';
import { store, storeActions } from '../../stores/mockData';
import { useToast } from '../../services/toast';

const props = defineProps({ mode: { type: String, default: 'warehouse' } });
const route = useRoute();
const router = useRouter();
const purchases = ref([]), loading = ref(true), busy = ref(false), error = ref(''), filter = ref(''), statusFilter = ref('');
const selected = ref(null), followupOpen = ref(false), trackingOpen = ref(false), invoiceOpen = ref(false);
const reference = ref(''), followupNotes = ref('');
const collapsed = ref(new Set()), returnOpen = ref(new Set());
const toast = useToast();
const needsFollowup = purchase => !['DIBATALKAN', 'CANCELLED'].includes(purchase.status) && (purchase.pending_followup || ['Ketidaksesuaian Fisik (Menunggu Retur)', 'Ketidaksesuaian', 'Ditolak Supplier'].includes(purchase.supplier_status));
const complete = purchase => purchase.status === 'DITERIMA_GUDANG';
const isCancelled = purchase => ['DIBATALKAN', 'CANCELLED'].includes(purchase.status);
const visible = computed(() => purchases.value.filter(purchase => `${purchase.purchase_code} ${purchase.warehouse_request_code || ''} ${purchase.request_purpose || ''} ${purchase.notes || ''} ${purchase.order_number || ''} ${purchase.project_name || ''} ${purchase.default_supplier || ''} ${purchase.delivery_info?.tracking_number || ''}`.toLowerCase().includes(filter.value.toLowerCase()) && (!statusFilter.value || (statusFilter.value === 'followup' ? needsFollowup(purchase) : statusFilter.value === 'open' ? (!complete(purchase) && !isCancelled(purchase)) : purchase.status === statusFilter.value))));
const latestSelected = computed(() => purchases.value.find(purchase => purchase.purchase_code === selected.value?.purchase_code));
const stale = computed(() => !!selected.value && (!latestSelected.value || Number(latestSelected.value.progress_version || 0) !== Number(selected.value.progress_version || 0)));
const stats = computed(() => [
  { label: 'Total PO', count: purchases.value.length, filter: '' },
  { label: 'Belum Selesai', count: purchases.value.filter(purchase => !complete(purchase) && !isCancelled(purchase)).length, filter: 'open' },
  { label: 'Perlu Tindak Lanjut', count: purchases.value.filter(needsFollowup).length, filter: 'followup' },
  { label: 'Diterima Lengkap', count: purchases.value.filter(complete).length, filter: 'DITERIMA_GUDANG' },
]);
const money = value => new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', maximumFractionDigits: 2 }).format(Number(value || 0));
const number = value => Number(value || 0).toLocaleString('id-ID');
const statusLabel = status => ({ DIPESAN: 'Dipesan', DITERIMA_SEBAGIAN: 'Diterima sebagian', PERLU_TINDAK_LANJUT: 'Perlu tindak lanjut', DITERIMA_GUDANG: 'Diterima lengkap', DIBATALKAN: 'Dibatalkan' })[status] || status || 'Belum tersedia';
const statusTone = purchase => isCancelled(purchase) ? 'neutral' : needsFollowup(purchase) ? 'amber' : complete(purchase) ? 'green' : 'blue';
const lineStatus = (line, purchase) => line.qc_label || (Number(line.remaining_qty) === 0 ? (Number(line.rejected_qty) > 0 ? 'Pengganti diterima' : 'Sesuai') : Number(line.rejected_qty) > 0 ? (needsFollowup(purchase) ? 'Ditolak / retur saat penerimaan' : 'Menunggu pengganti') : Number(line.accepted_qty) > 0 ? 'Diterima sebagian' : 'Belum diperiksa');
const totals = purchase => ({ ordered: (purchase.receipt_summary || []).reduce((sum, line) => sum + Number(line.expected_qty || 0), 0), accepted: (purchase.receipt_summary || []).reduce((sum, line) => sum + Number(line.accepted_qty || 0), 0), rejected: (purchase.receipt_summary || []).reduce((sum, line) => sum + Number(line.rejected_qty || 0), 0), remaining: (purchase.receipt_summary || []).reduce((sum, line) => sum + Number(line.remaining_qty || 0), 0) });
const returnItems = purchase => purchase.return_items || (purchase.receipts || []).flatMap(receipt => (receipt.lines || []).filter(line => Number(line.rejected_qty) > 0).map(line => ({ ...line, receipt_id: receipt.id, received_date: receipt.received_date, received_by_name: receipt.receiver?.name || receipt.receiver_name })));
const returnLabel = purchase => ({ PERLU_TINDAK_LANJUT: 'Ditolak Gudang · Menunggu kirim ulang Supplier', MENUNGGU_PENGGANTI: 'Menunggu penerimaan barang pengganti', PENGGANTI_DITERIMA: 'Barang pengganti telah diterima' })[purchase.inspection?.return_status] || (needsFollowup(purchase) ? 'Ditolak Gudang · Menunggu kirim ulang Supplier' : complete(purchase) ? 'Kebutuhan telah diterima lengkap' : 'Tindak lanjut / penggantian pada PO asal');
const readyToReceive = purchase => isReadyForWarehouseReceiving(purchase) && totals(purchase).remaining > 0;
function waitingHint(purchase) {
  if (readyToReceive(purchase)) {
    return '';
  }
  if (needsFollowup(purchase) || purchase.supplier_status === 'Barang Pengganti Dipesan') {
    return 'Menunggu pengiriman ulang barang pengganti dari Supplier.';
  }
  if (purchase.supplier_status === 'Barang Pengganti Dikirim') {
    return 'Barang pengganti sedang dikirim. Aksi aktif di Cek Resi saat status Menuju Alamat Gudang.';
  }
  if (purchase.supplier_status === 'Dikirim ke Gudang CV') {
    return 'Barang sedang dikirim Supplier. Aksi aktif di Cek Resi saat status Menuju Alamat Gudang.';
  }
  return 'Menunggu Supplier mengirim barang hingga status Menuju Alamat Gudang.';
}
function toggle(set, code) { const next = new Set(set.value); next.has(code) ? next.delete(code) : next.add(code); set.value = next; }
function toggleDetails(code) { toggle(collapsed, code); }
function toggleReturns(code) {
  toggle(returnOpen, code);
  if (returnOpen.value.has(code) && collapsed.value.has(code)) toggle(collapsed, code);
}
let loadTask = null, mutationGeneration = 0;
function newer(record, candidate) {
  return candidate && Number(candidate.progress_version || 0) > Number(record.progress_version || 0) ? candidate : record;
}
function mergePurchase(record) {
  if (!record?.purchase_code) return;
  const index = purchases.value.findIndex(purchase => purchase.purchase_code === record.purchase_code);
  if (index < 0) purchases.value = [record, ...purchases.value];
  else purchases.value = purchases.value.map((purchase, i) => i === index ? newer(record, purchase) : purchase);
  storeActions.mergePurchases([record]);
}
const refreshing = ref(false);
function load({ silent = false } = {}) {
  if (loadTask) return loadTask;
  if (!silent) { loading.value = true; if (!followupOpen.value) error.value = ''; }
  refreshing.value = true;
  const generation = mutationGeneration;
  loadTask = (async () => {
    try {
      const rows = await purchaseWorkflow.list();
      if (generation !== mutationGeneration) return;
      const current = new Map(purchases.value.map(purchase => [purchase.purchase_code, purchase]));
      const persisted = new Map((store.purchases || []).filter(purchase => purchase.progress_persisted).map(purchase => [purchase.purchase_code, purchase]));
      purchases.value = rows.map(row => newer(newer(row, current.get(row.purchase_code)), persisted.get(row.purchase_code)));
      storeActions.mergePurchases(purchases.value);
    } catch (cause) {
      if (!silent) error.value = orderError(cause);
      throw cause;
    } finally { loading.value = false; refreshing.value = false; loadTask = null; }
  })();
  return loadTask;
}
async function manualLoad() { try { await load(); } catch { /* load exposes the error next to the current data. */ } }
onMounted(() => {
  load().catch(() => {});
});
function openTracking(purchase) { selected.value = { ...purchase }; trackingOpen.value = true; }
async function onTrackingUpdated(updatedPurchase) {
  mutationGeneration++;
  if (updatedPurchase?.purchase_code) {
    mergePurchase(updatedPurchase);
    if (selected.value?.purchase_code === updatedPurchase.purchase_code) {
      selected.value = { ...updatedPurchase };
    }
  }
  try {
    await load({ silent: true });
    await storeActions.loadOrders();
  } catch { /* Mutation already succeeded. */ }
}
function openFollowup(purchase) { selected.value = { ...purchase }; reference.value = ''; followupNotes.value = ''; error.value = ''; followupOpen.value = true; }
async function followup() {
  if (busy.value || stale.value || !reference.value.trim() || !followupNotes.value.trim()) return;
  busy.value = true; error.value = ''; mutationGeneration++;
  try {
    const wasRejectedBySupplier = selected.value?.supplier_status === 'Ditolak Supplier';
    const result = await purchaseWorkflow.followup(selected.value, { reference: reference.value.trim(), notes: followupNotes.value.trim() }); mergePurchase(result); followupOpen.value = false;
    toast.success(wasRejectedBySupplier && result?.status === 'DIBATALKAN' ? 'PO yang ditolak telah dibatalkan dan pengajuan Gudang dibuka kembali.' : 'Tindak lanjut supplier tersimpan pada PO asal.'); try { await load({ silent: true }); } catch { /* Mutation already succeeded. */ }
  } catch (cause) { error.value = orderError(cause); if (cause.response?.status === 409) { try { await load({ silent: true }); } catch { /* Preserve Finance input. */ } } }
  finally { busy.value = false; }
}
function financePaymentBadge(purchase) {
  if (isCancelled(purchase)) return { label: 'PO Dibatalkan', tone: 'neutral' };
  if (purchase.payment_status === 'PAID') return { label: 'Bayar Supplier: Lunas', tone: 'green' };
  if (purchase.proof_status === 'pending') return { label: 'Bukti Dikirim · Menunggu Supplier', tone: 'amber' };
  if (purchase.proof_status === 'rejected') return { label: 'Bukti Perlu Diperbaiki', tone: 'amber' };
  if (purchase.payment_status === 'UNPAID') return { label: 'Invoice Supplier Masuk', tone: 'amber' };
  return { label: 'Belum Ada Invoice Supplier', tone: 'neutral' };
}
function openInvoice(purchase) {
  selected.value = { ...purchase };
  invoiceOpen.value = true;
}
function onInvoiceUpdated(record) {
  if (record?.purchase_code) {
    mergePurchase(record);
    if (selected.value?.purchase_code === record.purchase_code) {
      selected.value = { ...record };
    }
  }
  load({ silent: true }).catch(() => {});
}
function tryOpenRequestedPo() {
  if (props.mode !== 'finance' || !route.query.po || !purchases.value.length) return;
  const target = purchases.value.find(item => item.purchase_code === route.query.po);
  if (!target) return;
  const nextQuery = { ...route.query };
  delete nextQuery.po;
  router.replace({ query: nextQuery });
  openInvoice(target);
}
watch(() => [purchases.value.length, route.query.po], tryOpenRequestedPo);
</script>

<template>
  <section class="min-w-0 space-y-4">
    <div class="flex flex-wrap items-start justify-between gap-3">
      <div><h2 class="text-base font-semibold text-slate-900">{{ mode === 'warehouse' ? 'Penerimaan Fisik Barang Supplier' : 'Daftar Purchase Order' }}</h2><p class="mt-1 text-xs text-slate-500">{{ mode === 'warehouse' ? 'Lacak kiriman, periksa barang, dan catat penerimaan pada PO asal.' : 'Pantau PO, pengiriman, hasil pemeriksaan, dan tindak lanjut Supplier.' }}</p></div>
      <button type="button" :disabled="loading || busy || refreshing" class="ui-btn ui-btn-secondary disabled:opacity-50" @click="manualLoad"><RefreshCw :class="['h-4 w-4', refreshing ? 'animate-spin' : '']" /><span>Muat Ulang</span></button>
    </div>
    <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-3">
      <div role="group" aria-label="Status purchase order" class="flex flex-wrap items-center gap-x-2 gap-y-2">
        <button
          v-for="stat in stats"
          :key="stat.label"
          type="button"
          :aria-pressed="statusFilter === stat.filter"
          :class="['ui-tab', statusFilter === stat.filter ? 'ui-tab-active' : '']"
          @click="statusFilter = stat.filter"
        >
          <span>{{ stat.label }}</span>
          <span class="ui-count">{{ number(stat.count) }}</span>
        </button>
        <button
          v-if="statusFilter || filter.trim()"
          type="button"
          class="ml-1 text-xs font-medium text-alpharo-600 hover:text-alpharo-700 hover:underline cursor-pointer"
          @click="statusFilter = ''; filter = ''"
        >
          Reset filter
        </button>
      </div>

      <div class="relative w-full sm:w-72 lg:w-80 shrink-0">
        <Search aria-hidden="true" class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
        <input
          v-model="filter"
          type="text"
          aria-label="Cari PO, Pengajuan, Supplier atau Resi"
          placeholder="Cari kode PO, supplier, keperluan, resi..."
          class="w-full rounded-lg border border-slate-300 bg-white py-1.5 min-h-[36px] pl-9 pr-8 text-[13px] focus:outline-hidden focus:ring-2 focus:ring-alpharo-600/20 focus:border-alpharo-600"
        />
        <button
          v-if="filter"
          type="button"
          aria-label="Hapus pencarian PO"
          class="ui-icon-btn ui-btn-ghost absolute right-0.5 top-1/2 -translate-y-1/2"
          @click="filter = ''"
        >
          <X class="h-3.5 w-3.5" />
        </button>
      </div>
    </div>
    <p v-if="error && !followupOpen" role="alert" class="rounded-lg border border-rose-200 bg-rose-50 p-3 text-sm text-rose-800">{{ error }}</p>
    <p v-if="loading" role="status" class="p-5 text-sm text-slate-600">Memuat purchase order…</p>
    <p v-else-if="!visible.length" class="rounded-xl border border-dashed border-slate-300 bg-white p-8 text-center text-sm text-slate-500">Tidak ada purchase order yang sesuai.</p>
    <article v-for="purchase in visible" v-else :key="purchase.purchase_code" class="min-w-0 overflow-hidden rounded-xl border border-slate-200 bg-white">
      <header class="flex flex-wrap justify-between gap-3 border-b border-slate-100 px-4 py-3.5">
        <div class="min-w-0"><h3 class="font-semibold font-mono text-slate-900">{{ purchase.purchase_code }}</h3><p class="mt-1 break-words text-[13px] text-slate-700">{{ purchase.default_supplier || 'Supplier belum terhubung' }} · {{ purchase.request_purpose || purchase.project_name || purchase.notes || 'Pengadaan stok gudang' }}</p><p class="mt-1 text-xs text-slate-500"><template v-if="purchase.order_number">Pesanan {{ purchase.order_number }} · </template>Pengajuan {{ purchase.warehouse_request_code || '—' }} · {{ purchase.transaction_date || 'Tanggal belum tersedia' }}</p></div>
        <div class="text-right">
          <div class="flex flex-wrap items-center justify-end gap-1.5">
            <PurchaseStatusBadge :label="statusLabel(purchase.status)" :tone="statusTone(purchase)" />
            <PurchaseStatusBadge
              v-if="mode === 'finance'"
              :label="financePaymentBadge(purchase).label"
              :tone="financePaymentBadge(purchase).tone"
            />
          </div>
          <p class="mt-2 text-sm font-semibold tabular-nums text-slate-900">{{ money(purchase.total_price) }}</p>
        </div>
      </header>
      <div class="grid gap-3 border-b border-slate-100 bg-slate-50/60 px-4 py-3 text-[13px] sm:grid-cols-2 lg:grid-cols-4">
        <div><span class="block text-xs text-slate-500">Status Supplier / Pengiriman</span><ShippingStatusLabel class="mt-1 font-medium text-slate-700" :status="purchase.delivery_info?.shipping_status || purchase.supplier_status" fallback="Belum dikonfirmasi" /></div>
        <div><span class="block text-xs text-slate-500">Kurir · Resi / Plat</span><span class="mt-1 block break-all text-slate-700">{{ purchase.delivery_info?.courier || 'Belum diisi' }} · {{ purchase.delivery_info?.tracking_number || 'Belum tersedia' }}</span></div>
        <div><span class="block text-xs text-slate-500">Surat Jalan · Estimasi Tiba</span><span class="mt-1 block text-slate-700">{{ purchase.delivery_info?.surat_jalan || 'Belum tersedia' }} · {{ purchase.delivery_info?.est_arrival || 'Belum tersedia' }}</span></div>
        <div><span class="block text-xs text-slate-500">Ringkasan Jumlah Barang</span><span class="mt-1 block text-slate-700">{{ number(totals(purchase).accepted) }} diterima / {{ number(totals(purchase).ordered) }} dipesan · {{ number(totals(purchase).remaining) }} sisa</span></div>
      </div>
      <div class="flex flex-wrap items-center gap-2 px-4 py-3">
        <button
          type="button"
          :aria-label="`Cek Resi ${purchase.purchase_code}`"
          :class="['ui-btn ui-btn-sm', mode === 'warehouse' ? 'ui-btn-primary' : 'ui-btn-secondary']"
          @click="openTracking(purchase)"
        >Cek Resi<span class="sr-only"> {{ purchase.purchase_code }}</span></button>
        <button type="button" :aria-expanded="!collapsed.has(purchase.purchase_code)" :aria-label="`Detail PO ${purchase.purchase_code}`" class="ui-btn ui-btn-secondary ui-btn-sm" @click="toggleDetails(purchase.purchase_code)">Detail PO<span class="sr-only"> {{ purchase.purchase_code }}</span></button>
        <button
          v-if="mode === 'finance'"
          type="button"
          :disabled="busy"
          :aria-label="`Cek Invoice ${purchase.purchase_code}`"
          :class="[
            'ui-btn ui-btn-sm',
            purchase.payment_status === 'UNPAID' && purchase.proof_status !== 'pending'
              ? 'ui-btn-primary'
              : 'ui-btn-secondary',
          ]"
          @click="openInvoice(purchase)"
        >Cek Invoice<span class="sr-only"> {{ purchase.purchase_code }}</span></button>
        <button v-if="totals(purchase).rejected > 0" type="button" :aria-expanded="returnOpen.has(purchase.purchase_code)" :aria-label="`Ditolak / Retur ${purchase.purchase_code} (${number(totals(purchase).rejected)})`" class="ui-btn ui-btn-secondary ui-btn-sm text-amber-800 border-amber-200 hover:bg-amber-50" @click="toggleReturns(purchase.purchase_code)">Ditolak / Retur ({{ number(totals(purchase).rejected) }})<span class="sr-only"> {{ purchase.purchase_code }}</span></button>
        <span
          v-if="mode === 'warehouse' && !complete(purchase) && purchase.status !== 'DIBATALKAN' && totals(purchase).remaining > 0 && waitingHint(purchase)"
          class="text-xs text-slate-500"
        >{{ waitingHint(purchase) }}</span>
        <button
          v-if="mode === 'finance' && needsFollowup(purchase)"
          type="button"
          :disabled="busy"
          :aria-label="`Tindak Lanjut ${purchase.purchase_code}`"
          :class="[
            'ui-btn ui-btn-sm',
            purchase.payment_status === 'UNPAID' && purchase.proof_status !== 'pending'
              ? 'ui-btn-tonal'
              : 'ui-btn-primary',
          ]"
          @click="openFollowup(purchase)"
        >Tindak Lanjut<span class="sr-only"> {{ purchase.purchase_code }}</span></button>
      </div>
      <div v-if="!collapsed.has(purchase.purchase_code)" class="border-t border-slate-100">
        <div class="min-w-0 sm:overflow-x-auto">
          <table class="block w-full min-w-0 text-left text-[13px] sm:table sm:min-w-[760px]">
            <caption class="sr-only">Ringkasan penerimaan {{ purchase.purchase_code }}</caption>
            <thead class="hidden border-b bg-slate-50 text-xs text-slate-600 sm:table-header-group"><tr><th class="px-4 py-2.5">Barang / Satuan</th><th class="p-2.5 text-right">Dipesan</th><th class="p-2.5 text-right">Diterima</th><th class="p-2.5 text-right">Ditolak / Retur (Riwayat)</th><th class="p-2.5 text-right">Sisa Belum Diterima</th><th class="p-2.5">Status Barang</th></tr></thead>
            <tbody class="block divide-y divide-slate-100 sm:table-row-group">
              <tr v-for="line in purchase.receipt_summary || []" :key="line.line_index" class="grid min-w-0 grid-cols-2 px-1 py-2 sm:table-row sm:p-0">
                <td class="col-span-2 block min-w-0 break-words px-3 py-2 font-medium text-slate-800 sm:table-cell sm:px-4 sm:py-3">{{ line.name }}<span class="mt-1 block break-all text-xs font-normal text-slate-500">{{ line.sku }} · {{ line.unit }}</span></td>
                <td class="block min-w-0 px-3 py-2 tabular-nums sm:table-cell sm:p-2.5 sm:text-right"><span class="mb-1 block text-xs text-slate-500 sm:hidden">Dipesan</span>{{ number(line.expected_qty) }}</td>
                <td class="block min-w-0 px-3 py-2 tabular-nums sm:table-cell sm:p-2.5 sm:text-right"><span class="mb-1 block text-xs text-slate-500 sm:hidden">Diterima</span>{{ number(line.accepted_qty) }}</td>
                <td class="block min-w-0 px-3 py-2 tabular-nums sm:table-cell sm:p-2.5 sm:text-right"><span class="mb-1 block text-xs text-slate-500 sm:hidden">Ditolak / Retur (Riwayat)</span>{{ number(line.rejected_qty) }}</td>
                <td class="block min-w-0 px-3 py-2 font-semibold tabular-nums sm:table-cell sm:p-2.5 sm:text-right"><span class="mb-1 block text-xs font-normal text-slate-500 sm:hidden">Sisa Belum Diterima</span>{{ number(line.remaining_qty) }}</td>
                <td class="col-span-2 block min-w-0 px-3 py-2 sm:table-cell sm:p-2.5"><span class="mb-1 block text-xs text-slate-500 sm:hidden">Status Barang</span><PurchaseStatusBadge :label="lineStatus(line, purchase)" :tone="Number(line.remaining_qty) === 0 ? 'green' : Number(line.rejected_qty) > 0 ? 'amber' : 'neutral'" /></td>
              </tr>
            </tbody>
          </table>
        </div>
        <div class="space-y-3 p-4">
          <p v-if="needsFollowup(purchase)" class="rounded-lg border border-amber-200 bg-amber-50 p-3 text-xs text-amber-900">{{ mode === 'warehouse' ? 'Ada barang ditolak saat pemeriksaan. Menunggu Supplier mengirim ulang barang pengganti hingga status Menuju Alamat Gudang.' : 'Ada barang ditolak saat pemeriksaan Gudang. Supplier dapat langsung mengirim ulang barang pengganti; Anda tetap dapat mencatat referensi tindak lanjut jika diperlukan.' }}</p>
          <div v-if="purchase.followup_reference" class="border-t border-slate-200 pt-3 text-xs text-slate-700"><p class="font-semibold text-alpharo-700">Finance Tindak Lanjut: {{ purchase.followup_reference }}</p><p class="mt-1">{{ purchase.followup_notes }}</p><p class="mt-1 text-slate-500">{{ returnLabel(purchase) }}</p></div>
          <section v-if="returnOpen.has(purchase.purchase_code)" class="border-t border-slate-200 pt-3 text-xs"><h4 class="font-semibold text-amber-800">Ditolak / Retur Saat Penerimaan</h4><p class="mt-1 text-slate-600">{{ returnLabel(purchase) }}. Barang ini ditolak saat pemeriksaan dan tidak pernah menambah stok. Sisa kebutuhan menunggu barang yang diterima sesuai PO.</p><ul class="mt-2 divide-y divide-slate-100"><li v-for="(line, index) in returnItems(purchase)" :key="`${line.receipt_id}-${index}`" class="py-2"><p class="font-medium">{{ line.sku }} · {{ line.name }} — {{ number(line.rejected_qty) }} {{ line.unit }}</p><p class="mt-1 text-slate-600">{{ line.reason || 'Alasan tidak dicatat' }}</p><p class="mt-1 text-xs text-slate-500">Penerimaan #{{ line.receipt_id }} · {{ String(line.received_date || '').slice(0, 10) }} · {{ line.received_by_name || 'Petugas tidak dicatat' }}</p></li></ul></section>
          <PurchaseReceiptHistory :purchase-id="purchase.id" :receipts="purchase.receipts || []" />
        </div>
      </div>
    </article>
    <PurchaseTrackingModal
      v-model="trackingOpen"
      :purchase="latestSelected || selected"
      :mode="mode"
      @updated="onTrackingUpdated"
    />
    <Modal v-model="followupOpen" :title="`Tindak Lanjut ${selected?.purchase_code || ''}`" subtitle="Finance mencatat komunikasi atau penggantian barang ditolak pada PO asal.">
      <form class="space-y-4" @submit.prevent="followup"><p v-if="error" role="alert" class="rounded-lg border border-rose-200 bg-rose-50 p-3 text-xs text-rose-800">{{ error }}</p><p v-if="stale" role="alert" class="rounded-lg bg-amber-50 p-3 text-xs text-amber-900">PO berubah sejak dialog dibuka. Isian tetap ditampilkan. Tutup lalu buka kembali untuk memeriksa data terbaru.</p><fieldset :disabled="busy || stale" class="space-y-4"><label class="block text-xs font-medium text-slate-700">Referensi Tindak Lanjut<input v-model="reference" required maxlength="255" class="mt-1 block w-full rounded-lg border border-slate-300 p-2.5 text-base sm:text-sm" /></label><label class="block text-xs font-medium text-slate-700">Catatan Tindak Lanjut<textarea v-model="followupNotes" required maxlength="2000" rows="4" class="mt-1 block w-full rounded-lg border border-slate-300 p-2.5 text-base sm:text-sm"></textarea></label></fieldset><button type="submit" :disabled="busy || stale" class="ui-btn ui-btn-primary">{{ busy ? 'Menyimpan…' : 'Simpan Tindak Lanjut' }}</button></form>
    </Modal>
    <PurchaseInvoiceModal
      v-model="invoiceOpen"
      :purchase="latestSelected || selected"
      role="finance"
      @updated="onInvoiceUpdated"
    />
  </section>
</template>
