<script setup>
import { computed, ref, watch } from 'vue';
import { Calculator, ClipboardList, List, Plus, Save, Search, Trash2 } from 'lucide-vue-next';
import Modal from './Modal.vue';
import './procurement-form.css';

const props = defineProps({
  products: { type: Array, default: () => [] },
  suppliers: { type: Array, default: () => [] },
  prefillOrder: { type: Object, default: null },
  busy: Boolean,
  error: { type: String, default: '' },
  actor: { type: String, default: '' },
});
const emit = defineEmits(['submit', 'cancel', 'clear-error']);

const purpose = ref(''), notes = ref(''), lines = ref([]), supplierId = ref('');
const date = ref(new Date().toLocaleDateString('en-CA', { timeZone: 'Asia/Jakarta' }));
const payment = 'Transfer';
const pickerOpen = ref(false), pickerSearch = ref(''), replaceSku = ref('');
const localError = ref('');

const activeProducts = computed(() =>
  props.products.filter(item => item && item.sku && !item.deleted_at && !item.archived_at),
);
const activeSuppliers = computed(() =>
  props.suppliers.filter(record => record.is_active !== false),
);
const productMap = computed(() => new Map(activeProducts.value.map(item => [item.sku, item])));
const selectedSupplier = computed(() =>
  activeSuppliers.value.find(record => Number(record.id) === Number(supplierId.value)),
);

const isOrderPrefilled = computed(() => Boolean(props.prefillOrder?.sales_order_id || props.prefillOrder?.order_number));

const canAddMoreItems = computed(() =>
  !isOrderPrefilled.value && activeProducts.value.some(item => !lines.value.some(line => line.sku === item.sku)),
);

const availableForPicker = computed(() => {
  const query = pickerSearch.value.trim().toLocaleLowerCase('id-ID');
  return activeProducts.value
    .filter(item =>
      !lines.value.some(line => line.sku === item.sku && line.sku !== replaceSku.value)
      && (!query || `${item.sku} ${item.name} ${item.category || ''} ${item.unit || ''}`.toLocaleLowerCase('id-ID').includes(query)),
    )
    .slice(0, 100);
});

const cents = value => Math.round(Number(value) * 100);
const validAmount = (value, max = 1000000000) => value !== '' && value !== null && Number.isFinite(Number(value)) && Number(value) >= 0 && Number(value) <= max && Math.abs(Number(value) * 100 - cents(value)) < 0.0001;
const validQuantity = value => value !== '' && value !== null && Number.isInteger(Number(value)) && Number(value) > 0 && Number(value) <= 1000000;
const validLine = line => validQuantity(line.qty) && validAmount(line.est_price) && (!line.max_shortage || Number(line.qty) <= Number(line.max_shortage));
const lineCents = line => validLine(line) ? Number(line.qty) * cents(line.est_price) : 0;
const subtotalCents = computed(() => lines.value.reduce((total, line) => total + lineCents(line), 0));
const estimateReady = computed(() => lines.value.every(validLine) && Number.isSafeInteger(subtotalCents.value) && subtotalCents.value <= 100000000000000 && subtotalCents.value >= 0);
const money = value => new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', minimumFractionDigits: 2, maximumFractionDigits: 2 }).format(value / 100);

const currentCatalogItem = line => productMap.value.get(line.sku);
const makeLine = (item, qty = 1, maxShortage = null) => ({
  sku: item.sku,
  name: item.name || item.sku,
  unit: item.unit || 'UNIT',
  qty: Number(qty || 1),
  max_shortage: maxShortage,
  est_price: Number(item.last_buy_price || item.hpp || 0),
});

function applyPrefill() {
  if (!props.prefillOrder) return;
  purpose.value = props.prefillOrder.purpose || `Pemenuhan kekurangan stok pesanan ${props.prefillOrder.order_number}`;
  lines.value = (props.prefillOrder.items || []).map(item => {
    const catalogItem = productMap.value.get(item.sku);
    const shortage = Math.max(1, Number(item.shortage || 1));
    return makeLine(
      catalogItem || { sku: item.sku, name: item.name, unit: item.unit, last_buy_price: 0, hpp: 0 },
      shortage,
      shortage,
    );
  });
}

watch(
  () => [props.prefillOrder, props.products.length],
  () => {
    if (props.prefillOrder) applyPrefill();
  },
  { immediate: true },
);

function lineIssue(line) {
  const current = currentCatalogItem(line);
  if (!current && props.products.length > 0) return 'Barang ini sudah tidak aktif di katalog gudang.';
  if (line.max_shortage && Number(line.qty) > Number(line.max_shortage)) {
    return `Maksimal sesuai kekurangan aktual pesanan (${line.max_shortage} ${line.unit}).`;
  }
  return '';
}

function openItems(sku = '') {
  if (props.busy || isOrderPrefilled.value) return;
  replaceSku.value = sku;
  pickerSearch.value = '';
  pickerOpen.value = true;
}

function addItem(item) {
  const current = productMap.value.get(item.sku);
  if (props.busy || !current || lines.value.some(line => line.sku === item.sku && line.sku !== replaceSku.value)) return;
  const index = lines.value.findIndex(line => line.sku === replaceSku.value);
  if (index >= 0) {
    if (replaceSku.value !== current.sku) lines.value.splice(index, 1, makeLine(current));
  } else {
    lines.value.push(makeLine(current));
  }
  pickerOpen.value = false;
  pickerSearch.value = '';
  localError.value = '';
  emit('clear-error');
}

function removeItem(sku) { if (!props.busy) lines.value = lines.value.filter(line => line.sku !== sku); }

function submit() {
  if (props.busy) return;
  localError.value = '';
  if (!selectedSupplier.value) localError.value = 'Pilih supplier aktif yang terdaftar pada dropdown Supplier.';
  else if (!purpose.value.trim()) localError.value = 'Isi keperluan pengadaan terlebih dahulu.';
  else if (!lines.value.length) localError.value = 'Klik Tambah Barang dan pilih minimal satu barang dari katalog gudang.';
  else if (lines.value.some(line => lineIssue(line))) localError.value = 'Periksa kembali daftar barang dan jumlah pengadaan.';
  else if (lines.value.some(line => !validLine(line))) localError.value = 'Periksa jumlah dan estimasi harga beli per satuan.';
  else if (!estimateReady.value) localError.value = 'Periksa total estimasi pengadaan; total maksimal Rp1.000.000.000.000.';
  if (localError.value) return;

  const payload = {
    purpose: purpose.value.trim(),
    notes: notes.value.trim(),
    procurement_draft: {
      transaction_date: date.value,
      supplier_id: selectedSupplier.value.id,
      payment_method: payment,
      discount: 0,
    },
    items: lines.value.map(line => ({
      sku: line.sku,
      qty: Number(line.qty),
      est_price: cents(line.est_price) / 100,
      est_discount: 0,
    })),
  };

  if (props.prefillOrder?.sales_order_id) {
    payload.sales_order_id = Number(props.prefillOrder.sales_order_id);
  }
  if (props.prefillOrder?.order_number) {
    payload.order_number = props.prefillOrder.order_number;
  }

  emit('submit', payload);
}
</script>

<template>
  <form aria-label="Form Pengajuan Kebutuhan" class="procurement-form" @submit.prevent="submit">
    <p v-if="localError || error" role="alert" class="mb-3 rounded-lg border border-rose-200 bg-rose-50 p-3 text-xs text-rose-800">{{ localError || error }}</p>

    <div
      v-if="isOrderPrefilled"
      class="mb-4 rounded-lg border-l-4 border-alpharo-600 bg-alpharo-50/70 px-3.5 py-2.5 text-xs text-alpharo-900"
    >
      <p class="font-semibold">
        Pengadaan Otomatis untuk Pesanan {{ prefillOrder.order_number }}
        <template v-if="prefillOrder.project_name"> · {{ prefillOrder.project_name }}</template>
      </p>
      <p class="mt-0.5 text-slate-600">
        Daftar barang dan jumlah kekurangan stok dihitung otomatis dari pesanan. Pilih Supplier tujuan pada dropdown di bawah lalu simpan pengajuan.
      </p>
    </div>

    <section aria-labelledby="mr-header-title" class="procurement-section">
      <h3 id="mr-header-title" class="procurement-heading"><ClipboardList aria-hidden="true" />Header Pembelian</h3>
      <div class="grid min-w-0 gap-3.5 sm:grid-cols-2 lg:grid-cols-[1fr_1fr_1.6fr]">
        <div class="min-w-0">
          <label for="mr-purchase-code">Kode Pembelian</label>
          <input id="mr-purchase-code" readonly placeholder="Otomatis setelah disimpan" title="Kode rencana pembelian dibuat server saat pengajuan disimpan. PO diterbitkan oleh Finance." />
        </div>
        <div class="min-w-0">
          <label for="mr-purchase-date">Tanggal <span class="text-rose-500">*</span></label>
          <input id="mr-purchase-date" v-model="date" type="date" required :disabled="busy" />
        </div>
        <div class="min-w-0 sm:col-span-2 lg:col-span-1">
          <label for="mr-default-supplier">Supplier Tujuan <span class="text-rose-500">*</span></label>
          <select id="mr-default-supplier" v-model="supplierId" required :disabled="busy" class="w-full">
            <option value="">-- Pilih Supplier Aktif --</option>
            <option v-for="record in activeSuppliers" :key="record.id" :value="record.id">
              {{ record.code ? `${record.code} · ` : '' }}{{ record.name }}
            </option>
          </select>
        </div>
      </div>
      <p class="mt-2 text-xs text-slate-500">Supplier yang dipilih pada dropdown berlaku untuk seluruh barang dalam pengajuan ini. Pengaju: {{ actor || 'Pengguna aktif' }}.</p>
    </section>

    <section aria-labelledby="mr-items-title" class="procurement-section">
      <div class="procurement-heading justify-between">
        <h3 id="mr-items-title" class="flex items-center gap-1.5"><List aria-hidden="true" />Detail Pembelian</h3>
        <button v-if="!isOrderPrefilled" type="button" :disabled="busy || !canAddMoreItems" class="ui-btn ui-btn-tonal ui-btn-sm disabled:opacity-40" @click="openItems()">
          <Plus class="h-3.5 w-3.5" />Tambah Barang
        </button>
      </div>
      <table class="procurement-table">
        <caption class="sr-only">Detail barang pengajuan kebutuhan</caption>
        <colgroup>
          <col :class="isOrderPrefilled ? 'w-[46%]' : 'w-[42%]'" />
          <col class="w-[14%]" />
          <col class="w-[20%]" />
          <col class="w-[20%]" />
          <col v-if="!isOrderPrefilled" class="w-[4%]" />
        </colgroup>
        <thead>
          <tr>
            <th>Barang</th>
            <th class="text-right">Jumlah</th>
            <th class="text-right">Estimasi Harga</th>
            <th class="text-right">Subtotal</th>
            <th v-if="!isOrderPrefilled"><span class="sr-only">Hapus</span></th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="line in lines" :key="line.sku">
            <td data-label="Barang" data-wide>
              <div v-if="isOrderPrefilled" class="min-w-0">
                <p class="font-medium text-slate-900 break-words" :title="`${line.sku} — ${line.name}`">
                  {{ currentCatalogItem(line)?.name || line.name }}
                </p>
              </div>
              <div v-else class="procurement-control">
                <input :value="currentCatalogItem(line)?.name || line.name" :aria-label="`Barang ${line.sku}`" readonly :title="`${line.sku} — ${line.name}`" />
                <button type="button" :aria-label="`Pilih Barang ${line.sku}`" class="procurement-icon-button" :disabled="busy" @click="openItems(line.sku)">
                  <Search />
                </button>
              </div>
              <p class="mt-1 break-all text-xs text-slate-500">
                {{ line.sku }} · {{ currentCatalogItem(line)?.unit || line.unit }} · Stok gudang: {{ Number(currentCatalogItem(line)?.stock ?? 0) }}
                <template v-if="line.max_shortage"> · <strong class="text-amber-800">Kurang: {{ line.max_shortage }}</strong></template>
              </p>
              <p v-if="lineIssue(line)" class="mt-1 text-xs text-amber-800">{{ lineIssue(line) }}</p>
            </td>
            <td data-label="Jumlah">
              <input
                v-model.number="line.qty"
                :aria-label="`Jumlah Pengadaan ${line.sku}`"
                type="number"
                min="1"
                :max="line.max_shortage || 1000000"
                step="1"
                required
                :readonly="Boolean(line.max_shortage)"
                :disabled="busy"
              />
            </td>
            <td data-label="Estimasi Harga">
              <input v-model.number="line.est_price" :aria-label="`Estimasi Harga ${line.sku}`" type="number" min="0" max="1000000000" step="0.01" required :disabled="busy" />
            </td>
            <td data-label="Subtotal" class="text-right">
              <output class="inline-block pt-2 font-medium tabular-nums text-slate-900">{{ validLine(line) ? money(lineCents(line)) : 'Periksa nilai' }}</output>
            </td>
            <td v-if="!isOrderPrefilled" class="!px-1 text-center">
              <button type="button" :aria-label="`Hapus Barang ${line.sku}`" :disabled="busy" class="ui-icon-btn ui-btn-danger-ghost disabled:opacity-40" @click="removeItem(line.sku)">
                <Trash2 class="h-4 w-4" />
              </button>
            </td>
          </tr>
          <tr v-if="!lines.length">
            <td :colspan="isOrderPrefilled ? 4 : 5" data-wide class="!py-5 text-center text-slate-500">
              {{ activeProducts.length ? 'Klik Tambah Barang untuk memilih barang dari katalog gudang yang ingin diajukan.' : 'Belum ada barang terdaftar di katalog gudang. Tambahkan master barang terlebih dahulu.' }}
            </td>
          </tr>
        </tbody>
      </table>
    </section>

    <section aria-labelledby="mr-summary-title" class="procurement-section">
      <h3 id="mr-summary-title" class="procurement-heading"><Calculator aria-hidden="true" />Total dan Pembayaran</h3>
      <div class="grid min-w-0 gap-5 lg:grid-cols-[minmax(0,1fr)_minmax(300px,360px)]">
        <div class="min-w-0 space-y-3">
          <div>
            <label for="mr-purpose">Keperluan Pengadaan <span class="text-rose-500">*</span></label>
            <input id="mr-purpose" v-model="purpose" required maxlength="500" :disabled="busy" placeholder="Contoh: Pengisian stok gudang & pemenuhan kebutuhan barang" />
          </div>
          <div>
            <label for="mr-notes">Catatan Pengajuan (Opsional)</label>
            <textarea id="mr-notes" v-model="notes" maxlength="5000" rows="2" :disabled="busy" placeholder="Keterangan tambahan pengajuan"></textarea>
          </div>
          <p class="text-xs text-slate-500">Nilai pengajuan menjadi acuan Finance saat menerbitkan PO (diskon pembelian ditetapkan oleh Finance). Stok fisik bertambah setelah barang diterima dan diperiksa oleh Gudang.</p>
        </div>
        <dl class="procurement-summary">
          <div class="border-b border-slate-200 pb-2.5">
            <dt class="!font-semibold !text-slate-800">Total Estimasi Pengadaan</dt>
            <dd><output data-testid="mr-total-estimate" class="font-bold text-alpharo-700">{{ estimateReady ? money(subtotalCents) : 'Periksa isian barang' }}</output></dd>
          </div>
          <div>
            <dt><label for="mr-payment" class="!mb-0">Metode Pembayaran</label></dt>
            <dd>
              <input
                id="mr-payment"
                :value="payment"
                readonly
                disabled
                tabindex="-1"
                class="!min-h-0 !border-0 !bg-transparent !p-0 !font-semibold !text-slate-900 !opacity-100 !cursor-default pointer-events-none select-none"
              />
            </dd>
          </div>
        </dl>
      </div>
    </section>

    <div class="flex flex-wrap justify-end gap-2 border-t border-slate-200 pt-3">
      <button type="button" :disabled="busy" class="ui-btn ui-btn-secondary" @click="emit('cancel')">Batal</button>
      <button type="submit" :disabled="busy || !lines.length" class="ui-btn ui-btn-primary disabled:opacity-50">
        <Save class="h-4 w-4" />{{ busy ? 'Menyimpan...' : 'Simpan Pengajuan' }}
      </button>
    </div>
  </form>

  <Modal v-model="pickerOpen" title="Pilih Barang Katalog Gudang" subtitle="Cari dan pilih barang dari katalog aktif yang ingin diajukan pengadaannya." size="lg">
    <div class="space-y-3">
      <label class="block text-xs font-medium">
        Cari Barang Katalog
        <input v-model="pickerSearch" type="search" class="mt-1 w-full rounded-lg border border-slate-300 p-2 text-sm" placeholder="Kode SKU, nama barang, kategori, atau satuan" />
      </label>
      <div v-if="availableForPicker.length" class="max-h-80 overflow-y-auto divide-y divide-slate-200 border-y border-slate-200">
        <button v-for="item in availableForPicker" :key="item.sku" type="button" :aria-label="`Tambahkan ${item.sku}`" class="flex w-full items-center justify-between gap-3 py-3 px-2 text-left text-xs hover:bg-slate-50 transition-colors" @click="addItem(item)">
          <span class="min-w-0 break-words">
            <strong>{{ item.name }}</strong>
            <span class="mt-1 block break-all text-slate-500">
              {{ item.sku }} · {{ item.unit || 'UNIT' }} · Stok gudang: {{ Number(item.stock ?? 0) }}
              <span v-if="Number(item.stock ?? 0) === 0" class="ml-1.5 text-rose-700 font-semibold">(Stok Habis)</span>
              <span v-else-if="Number(item.min_stock ?? 0) > 0 && Number(item.stock ?? 0) <= Number(item.min_stock ?? 0)" class="ml-1.5 text-amber-700 font-semibold">(Stok Menipis)</span>
            </span>
          </span>
          <Plus class="h-4 w-4 shrink-0 text-alpharo-600" />
        </button>
      </div>
      <p v-if="!availableForPicker.length" class="p-4 text-center text-xs text-slate-500">Tidak ada barang katalog yang sesuai pencarian atau seluruh barang sudah dipilih.</p>
    </div>
  </Modal>
</template>
