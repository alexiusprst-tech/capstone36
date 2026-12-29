<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import { Eye, Plus, RefreshCw, Search, X } from 'lucide-vue-next';
import StatusBadge from './StatusBadge.vue';
import MaterialRequestForm from './MaterialRequestForm.vue';
import Modal from './Modal.vue';
import { purchaseWorkflow } from '../../services/purchaseWorkflow';
import { orderError } from '../../services/orderWorkflow';
import { store } from '../../stores/mockData';
import { useToast } from '../../services/toast';
import api from '../../services/api';

const props = defineProps({
  prefillOrder: { type: Object, default: null },
});
const emit = defineEmits(['clear-prefill']);

const products = ref([]), requests = ref([]), loading = ref(true), busy = ref(false), hasLoaded = ref(false);
const error = ref(''), syncError = ref(''), showForm = ref(false), search = ref(''), status = ref('');
const detailOpen = ref(false), detailCode = ref('');
const suppliers = ref([]);
const toast = useToast();
let inFlight = null, mutationGeneration = 0;
const code = request => request.request_code || request.requestCode;
const selectedRequest = computed(() => requests.value.find(request => code(request) === detailCode.value));
const statuses = {
  MENUNGGU_FINANCE: 'Menunggu Finance', DIPROSES_PEMBELIAN: 'Dalam pengadaan',
  DITERIMA_SEBAGIAN: 'Diterima sebagian', PERLU_TINDAK_LANJUT: 'Perlu tindak lanjut', SELESAI: 'Selesai', DIBATALKAN: 'Dibatalkan',
};
const statusLabel = value => statuses[value] || value;
const filteredRequests = computed(() => {
  const query = search.value.trim().toLocaleLowerCase('id-ID');
  return requests.value.filter(request => (!status.value || request.status === status.value)
    && (!query || `${code(request)} ${request.procurement_draft?.default_supplier || ''} ${request.purpose || ''} ${request.purchase_code || ''} ${request.order_number || ''} ${request.project_name || ''}`.toLocaleLowerCase('id-ID').includes(query)));
});
const money = value => new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', minimumFractionDigits: 2, maximumFractionDigits: 2 }).format(Number(value || 0));
const itemSubtotal = item => (Math.round(Number(item.est_price || 0) * 100) - Math.round(Number(item.est_discount || 0) * 100)) * Number(item.qty || 0) / 100;
const isOpenRequest = request => !request.purchase_code && !['DIBATALKAN', 'CANCELLED', 'Dibatalkan'].includes(request.status);
function displayDate(value) {
  if (!value) return '-';
  const parsed = new Date(/^\d{4}-\d{2}-\d{2}$/.test(value) ? `${value}T00:00:00+07:00` : value);
  return Number.isNaN(parsed.valueOf()) ? value : new Intl.DateTimeFormat('id-ID', { day: '2-digit', month: 'short', year: 'numeric', timeZone: 'Asia/Jakarta' }).format(parsed);
}
const refreshing = ref(false);
function load({ force = false } = {}) {
  if (inFlight) return inFlight;
  if (busy.value && !force) return Promise.resolve();
  refreshing.value = true;
  const generation = mutationGeneration;
  inFlight = (async () => {
    try {
      const [freshRequests, catalog, master] = await Promise.all([
        purchaseWorkflow.requests(),
        api.get('/products?per_page=-1'),
        api.get('/suppliers?per_page=-1'),
      ]);
      if (!Array.isArray(freshRequests)) throw new Error('Data pengadaan tidak dapat dibaca. Coba muat ulang.');
      if (generation !== mutationGeneration) return;
      requests.value = freshRequests;
      products.value = Array.isArray(catalog.data?.data) ? catalog.data.data : [];
      suppliers.value = (master.data?.data || []).filter(record => record.is_active !== false);
      syncError.value = '';
      hasLoaded.value = true;
    } catch (cause) { if (generation !== mutationGeneration) return; syncError.value = orderError(cause); throw cause; }
    finally { loading.value = false; refreshing.value = false; inFlight = null; }
  })();
  return inFlight;
}
async function refresh() {
  try { await load(); } catch { /* syncError already captures load errors for display. */ }
}
onMounted(() => {
  if (props.prefillOrder) showForm.value = true;
  void refresh();
});
watch(() => props.prefillOrder, value => {
  if (value) {
    error.value = '';
    showForm.value = true;
  }
});
async function afterMutation() {
  if (inFlight) await inFlight.catch(() => {});
  await load({ force: true }).catch(() => {});
}
function announce(request, action) { window.dispatchEvent(new CustomEvent('procurement:updated', { detail: { action, requestCode: code(request) } })); }
function acceptMutation(saved) {
  mutationGeneration++;
  const index = requests.value.findIndex(request => code(request) === code(saved));
  if (index === -1) requests.value.unshift(saved);
  else requests.value.splice(index, 1, saved);
}
async function submit(payload) {
  if (busy.value) return;
  busy.value = true; error.value = '';
  try {
    const saved = await purchaseWorkflow.request(payload);
    acceptMutation(saved);
    showForm.value = false; emit('clear-prefill'); toast.success('Pengajuan kebutuhan tersimpan dan diteruskan ke Finance.');
    announce(saved, 'material-request-created'); await afterMutation();
  } catch (cause) {
    error.value = orderError(cause);
    if ([409, 422].includes(cause.response?.status)) await afterMutation();
  } finally { busy.value = false; }
}
function openDetail(request) { detailCode.value = code(request); detailOpen.value = true; }
</script>

<template>
  <section class="min-w-0 space-y-5">
    <div class="flex flex-wrap items-start justify-between gap-3">
      <div><h2 class="text-lg font-semibold text-slate-900">Pengajuan Kebutuhan Barang</h2><p class="mt-1 max-w-2xl text-xs leading-relaxed text-slate-500">Ajukan kebutuhan stok barang gudang dari katalog master barang. Finance melanjutkan pengajuan yang tersimpan menjadi Purchase Order (PO).</p></div>
      <div class="flex flex-wrap gap-2"><button type="button" :disabled="refreshing || busy" class="ui-btn ui-btn-secondary disabled:opacity-50" @click="refresh"><RefreshCw :class="['h-4 w-4', refreshing ? 'animate-spin' : '']" />Muat Ulang</button><button v-if="!showForm" type="button" :disabled="loading || !hasLoaded || busy" class="ui-btn ui-btn-primary disabled:opacity-50" @click="error = ''; showForm = true"><Plus class="h-4 w-4" />Buat Pengajuan Kebutuhan</button></div>
    </div>
    <div v-if="syncError" role="alert" class="rounded-lg border border-amber-200 bg-amber-50 p-3 text-xs text-amber-900">Pembaruan data belum berhasil: {{ syncError }} Isian pengajuan Anda tetap tersimpan. Gunakan Muat Ulang untuk mencoba kembali.</div>
    <p v-if="error && !showForm" role="alert" class="rounded-lg border border-rose-200 bg-rose-50 p-3 text-sm text-rose-800">{{ error }}</p>
    <MaterialRequestForm v-if="showForm" :products="products" :suppliers="suppliers" :prefill-order="prefillOrder" :busy="busy" :error="error" :actor="store.currentUser?.name || ''" @submit="submit" @clear-error="error = ''" @cancel="showForm = false; error = ''; emit('clear-prefill')" />
    <section aria-labelledby="mr-list-title" class="@container min-w-0 rounded-xl border border-slate-200 bg-white shadow-xs">
      <header class="flex flex-col gap-3 border-b border-slate-200 bg-slate-50/70 px-4 py-3 @3xl:flex-row @3xl:items-center @3xl:justify-between">
        <div class="flex flex-wrap items-center gap-2">
          <h3 id="mr-list-title" class="text-sm font-semibold text-slate-900">
            Daftar Pengajuan Kebutuhan
          </h3>
          <span class="ui-count">{{ filteredRequests.length }}</span>
          <button
            v-if="search.trim() || status"
            type="button"
            class="ml-1 text-xs font-medium text-alpharo-600 hover:text-alpharo-700 hover:underline cursor-pointer"
            @click="search = ''; status = ''"
          >
            Reset filter
          </button>
        </div>
        <div class="grid min-w-0 gap-2 @md:grid-cols-[minmax(0,1fr)_auto]">
          <div class="relative">
            <label for="mr-list-search" class="sr-only">Cari Pengajuan</label>
            <Search aria-hidden="true" class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-slate-400" />
            <input
              id="mr-list-search"
              v-model="search"
              type="text"
              placeholder="Cari kode, supplier, keperluan…"
              class="min-h-[36px] w-full rounded-lg border border-slate-300 bg-white py-1.5 pl-9 pr-8 text-[13px] focus:outline-hidden focus:ring-2 focus:ring-alpharo-600/20 focus:border-alpharo-600 @3xl:w-72"
            />
            <button
              v-if="search"
              type="button"
              aria-label="Hapus pencarian pengajuan"
              class="ui-icon-btn ui-btn-ghost absolute right-0.5 top-1/2 -translate-y-1/2"
              @click="search = ''"
            >
              <X class="size-3.5" />
            </button>
          </div>
          <label for="mr-list-status" class="sr-only">Filter Status Pengajuan</label>
          <select
            id="mr-list-status"
            v-model="status"
            class="min-h-[36px] rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-[13px] text-slate-700 focus:outline-hidden focus:ring-2 focus:ring-alpharo-600/20 focus:border-alpharo-600"
          >
            <option value="">Semua Status</option>
            <option v-for="(text, value) in statuses" :key="value" :value="value">{{ text }}</option>
          </select>
        </div>
      </header>
      <p v-if="loading" role="status" class="p-8 text-center text-sm text-slate-500">Memuat pengajuan dan katalog barang...</p>
      <table v-else class="block w-full text-left text-sm @min-[60rem]:table @min-[60rem]:table-fixed">
        <caption class="sr-only">Daftar pengajuan kebutuhan barang</caption>
        <thead class="sr-only bg-slate-50 text-xs font-semibold text-slate-600 @min-[60rem]:not-sr-only @min-[60rem]:table-header-group">
          <tr class="border-b border-slate-200">
            <th scope="col" class="w-1/5 px-5 py-3">Pengajuan / Tanggal</th>
            <th scope="col" class="px-4 py-3">Supplier &amp; Keperluan</th>
            <th scope="col" class="w-40 px-4 py-3 text-right">Total Estimasi</th>
            <th scope="col" class="w-36 px-4 py-3">Status</th>
            <th scope="col" class="w-32 px-4 py-3">Aksi</th>
          </tr>
        </thead>
        <tbody class="block divide-y divide-slate-200 @min-[60rem]:table-row-group">
          <tr v-for="request in filteredRequests" :key="request.id || code(request)"
            class="grid min-w-0 grid-cols-[minmax(0,1fr)_auto] gap-x-2 gap-y-3 p-4 align-top @min-[60rem]:table-row">
            <td class="col-span-2 min-w-0 @min-[60rem]:px-5 @min-[60rem]:py-4">
              <h4 class="font-mono text-xs font-semibold leading-relaxed text-slate-900 [overflow-wrap:anywhere]">{{ code(request) }}</h4>
              <p class="mt-1 text-xs text-slate-500">{{ displayDate(request.request_date) }}</p>
            </td>
            <td class="col-span-2 min-w-0 [overflow-wrap:anywhere] @min-[60rem]:px-4 @min-[60rem]:py-4">
              <p class="font-medium text-slate-800">{{ request.procurement_draft?.default_supplier || 'Supplier belum tercatat' }}</p>
              <p class="mt-1 text-xs leading-relaxed text-slate-600">{{ request.purpose || request.project_name || '—' }}</p>
              <p v-if="request.purchase_code" class="mt-1 text-xs text-slate-500">PO <span class="font-mono">{{ request.purchase_code }}</span></p>
              <p v-if="request.order_number" class="mt-1 text-xs text-slate-500">Pesanan {{ request.order_number }}</p>
              <p v-if="request.requirements_changed && isOpenRequest(request)" class="mt-1 text-xs text-amber-700">Kebutuhan berubah. Periksa pengajuan.</p>
            </td>
            <td class="min-w-0 @min-[60rem]:px-4 @min-[60rem]:py-4 @min-[60rem]:text-right">
              <span class="mb-1 block text-xs text-slate-500 @min-[60rem]:hidden">Total Estimasi</span>
              <span class="block font-semibold tabular-nums text-slate-900 [overflow-wrap:anywhere]">{{ money(request.total_est_cost) }}</span>
              <span class="mt-1 block text-xs text-slate-500">{{ request.items?.length || 0 }} jenis barang</span>
            </td>
            <td class="self-center @min-[60rem]:px-4 @min-[60rem]:py-4">
              <StatusBadge plain :status="statusLabel(request.status)" />
            </td>
            <td class="col-span-2 border-t border-slate-100 pt-3 @min-[60rem]:border-0 @min-[60rem]:px-4 @min-[60rem]:py-3">
              <div class="flex flex-wrap items-center gap-2">
                <button type="button" :aria-label="`Detail Pengajuan ${code(request)}`" class="ui-btn ui-btn-secondary ui-btn-sm min-h-11 @min-[60rem]:min-h-9" @click="openDetail(request)">
                  <Eye aria-hidden="true" class="size-3.5" /> Detail
                </button>
              </div>
            </td>
          </tr>
          <tr v-if="!filteredRequests.length" class="block @min-[60rem]:table-row">
            <td colspan="5" class="block p-8 text-center text-sm text-slate-500 @min-[60rem]:table-cell">
              {{ !hasLoaded && syncError ? 'Data pengajuan belum dapat dimuat. Gunakan Muat Ulang untuk mencoba kembali.' : requests.length ? 'Tidak ada pengajuan yang sesuai pencarian atau status.' : 'Belum ada pengajuan kebutuhan barang.' }}
            </td>
          </tr>
        </tbody>
      </table>
    </section>
    <Modal v-model="detailOpen" :title="`Detail Pengajuan ${detailCode}`" subtitle="Rincian kebutuhan barang dan rencana pembelian ke Supplier." size="xl"><div v-if="selectedRequest" class="min-w-0 space-y-4 break-words text-xs"><dl class="grid gap-4 border-b border-slate-200 pb-4 sm:grid-cols-2"><div><dt class="text-slate-500">Tanggal / Pengaju</dt><dd class="mt-1 text-slate-800">{{ displayDate(selectedRequest.request_date) }} / {{ selectedRequest.requested_by || '-' }}</dd></div><div><dt class="text-slate-500">Status Pengajuan</dt><dd class="mt-1 font-semibold" :class="selectedRequest.status === 'SELESAI' ? 'text-green-700' : 'text-alpharo-700'">{{ statusLabel(selectedRequest.status) }}</dd></div><div v-if="selectedRequest.order_number"><dt class="text-slate-500">Pesanan Sumber</dt><dd class="mt-1 break-words font-semibold text-slate-800">{{ selectedRequest.order_number }}</dd></div><div v-if="selectedRequest.project_name"><dt class="text-slate-500">Nama Proyek</dt><dd class="mt-1 break-words font-medium text-slate-800">{{ selectedRequest.project_name }}</dd></div><div v-if="selectedRequest.purchase_code" class="sm:col-span-2"><dt class="text-slate-500">Purchase Order</dt><dd class="mt-1 break-all font-mono font-semibold text-slate-800">{{ selectedRequest.purchase_code }}</dd></div></dl><section v-if="selectedRequest.procurement_draft" aria-label="Rencana Pembelian" class="border-b border-slate-200 pb-4"><h4 class="mb-3 font-semibold text-slate-800">Header Pembelian</h4><dl class="grid min-w-0 gap-3 sm:grid-cols-2"><div><dt class="text-slate-500">Kode Pembelian</dt><dd class="mt-1 break-all font-mono">{{ selectedRequest.procurement_draft.purchase_code }}</dd></div><div><dt class="text-slate-500">Tanggal</dt><dd class="mt-1">{{ displayDate(selectedRequest.procurement_draft.transaction_date) }}</dd></div><div><dt class="text-slate-500">Supplier</dt><dd class="mt-1 break-words">{{ selectedRequest.procurement_draft.default_supplier }}</dd></div><div><dt class="text-slate-500">Jenis Pembayaran</dt><dd class="mt-1">{{ selectedRequest.procurement_draft.payment_method }}</dd></div><div v-if="Number(selectedRequest.procurement_draft.discount) > 0"><dt class="text-slate-500">Diskon Pembelian</dt><dd class="mt-1">{{ money(selectedRequest.procurement_draft.discount) }}</dd></div></dl></section><div><h4 class="font-semibold text-slate-700">Keperluan Pengadaan</h4><p class="mt-1 whitespace-pre-wrap break-words text-slate-600">{{ selectedRequest.purpose }}</p></div><div v-if="selectedRequest.notes"><h4 class="font-semibold text-slate-700">Catatan Pengajuan</h4><p class="mt-1 whitespace-pre-wrap break-words text-slate-600">{{ selectedRequest.notes }}</p></div><p v-if="selectedRequest.requirements_changed && isOpenRequest(selectedRequest)" class="text-amber-800 font-medium">Kebutuhan pesanan telah berubah. Koordinasikan dengan Finance sebelum penerbitan PO.</p><div class="min-w-0 border-y border-slate-200 md:overflow-x-auto"><table class="mr-mobile-table ui-table block w-full min-w-0 text-left md:table md:min-w-[600px]"><thead class="hidden border-b bg-slate-50 text-slate-500 md:table-header-group"><tr><th class="p-3">Barang</th><th class="p-3 text-right">Jumlah</th><th class="p-3">Satuan</th><th class="p-3 text-right">Estimasi Harga / Unit</th><th class="p-3 text-right">Subtotal</th></tr></thead><tbody class="block divide-y md:table-row-group"><tr v-for="(item, index) in selectedRequest.items || []" :key="`${item.sku}-${index}`" class="grid min-w-0 grid-cols-2 md:table-row"><td class="col-span-2 block min-w-0 break-words p-3 md:table-cell"><p class="font-medium text-slate-800">{{ item.name }}</p><p class="mt-1 font-mono text-xs text-slate-500">{{ item.sku }}</p></td><td data-label="Jumlah" class="block min-w-0 p-3 md:table-cell md:text-right">{{ item.qty }}</td><td data-label="Satuan" class="block min-w-0 p-3 md:table-cell">{{ item.unit }}</td><td data-label="Estimasi Harga / Unit" class="block min-w-0 break-words p-3 md:table-cell md:whitespace-nowrap md:text-right">{{ money(item.est_price) }}<span v-if="Number(item.est_discount) > 0" class="mt-1 block text-xs text-slate-500">Diskon/satuan {{ money(item.est_discount) }}</span></td><td data-label="Subtotal" class="block min-w-0 break-words p-3 font-semibold md:table-cell md:whitespace-nowrap md:text-right">{{ money(item.subtotal ?? itemSubtotal(item)) }}</td></tr></tbody></table></div><div class="flex flex-wrap justify-between gap-3 pt-1 text-slate-900"><span class="font-semibold">Total Estimasi Pengadaan</span><span class="text-base font-semibold tabular-nums">{{ money(selectedRequest.total_est_cost) }}</span></div></div><template #footer><button type="button" class="ui-btn ui-btn-secondary" @click="detailOpen = false">Tutup</button></template></Modal>
  </section>
</template>




<style scoped>
@media (max-width: 767px) {
  .mr-mobile-table td[data-label]::before { content: attr(data-label); display: block; margin-bottom: 4px; font-size: 11px; font-weight: 400; color: var(--color-slate-500); }
}
</style>
