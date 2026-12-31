<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import AppLayout from '../../components/layout/AppLayout.vue';
import { useRoute, useRouter } from '../../navigation';
import { purchaseWorkflow } from '../../services/purchaseWorkflow';
import api from '../../services/api';
import { orderError } from '../../services/orderWorkflow';
import { useToast } from '../../services/toast';
const route = useRoute(), router = useRouter(), toast = useToast();
const requests = ref([]), suppliers = ref([]), selectedCode = ref(''), supplierId = ref(''), lines = ref([]);
const loading = ref(true), busy = ref(false), error = ref(''), discount = ref(0), notes = ref('');
const payment = 'Transfer';
const date = ref(new Date().toLocaleDateString('en-CA', { timeZone: 'Asia/Jakarta' }));
const pending = computed(() => requests.value.filter(record => record.status === 'MENUNGGU_FINANCE' && !record.requirements_changed));
const selected = computed(() => pending.value.find(record => record.request_code === selectedCode.value));
const supplier = computed(() => suppliers.value.find(record => record.id === Number(supplierId.value)));
const cents = value => Math.round(Number(value || 0) * 100);
const lineCents = line => Number(line.qty) * Math.max(0, cents(line.price));
const subtotal = computed(() => lines.value.reduce((total, line) => total + lineCents(line), 0));
const discountError = computed(() => {
  const num = Number(discount.value);
  if (!Number.isFinite(num) || num < 0) return 'Diskon tidak boleh bernilai negatif.';
  if (cents(num) > subtotal.value) return 'Diskon tidak boleh melebihi subtotal barang.';
  return '';
});
const previewDiscountCents = computed(() => Math.min(subtotal.value, Math.max(0, cents(discount.value))));
const total = computed(() => subtotal.value - cents(discount.value));
const previewTotal = computed(() => subtotal.value - previewDiscountCents.value);
const money = value => new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', maximumFractionDigits: 2 }).format(value / 100);
const resolveQuerySupplierId = () => {
  const qId = route.query.supplier_id;
  const qCode = String(route.query.supplier_code || '').trim().toLowerCase();
  const qName = String(route.query.supplier || '').trim().toLowerCase();
  const matched = suppliers.value.find((record) =>
    (qId && Number(record.id) === Number(qId))
    || (qCode && String(record.code || '').toLowerCase() === qCode)
    || (qName && String(record.name || '').toLowerCase() === qName)
  );
  return matched?.id || '';
};
watch(selectedCode, () => {
  const record = selected.value, draft = record?.procurement_draft;
  lines.value = (record?.items || []).map(line => ({
    ...line,
    price: Math.max(0, Number(line.est_price || 0) - Number(line.est_discount || 0)),
  }));
  supplierId.value = draft?.supplier_id || resolveQuerySupplierId();
  date.value = draft?.transaction_date || new Date().toLocaleDateString('en-CA', { timeZone: 'Asia/Jakarta' });
  discount.value = Number(draft?.discount || 0);
  notes.value = record?.notes || '';
});
async function load() {
  loading.value = true; error.value = '';
  try {
    const [records, master] = await Promise.all([purchaseWorkflow.requests(), api.get('/suppliers?per_page=-1')]);
    requests.value = records; suppliers.value = (master.data.data || []).filter(record => record.is_active !== false);
    const requested = route.query.requestCode || route.query.request_id;
    selectedCode.value = records.find(record => record.request_code === requested || String(record.id) === String(requested))?.request_code || '';
    if (!supplierId.value) {
      supplierId.value = resolveQuerySupplierId();
    }
  } catch (cause) { error.value = orderError(cause); } finally { loading.value = false; }
}
async function save() {
  if (busy.value) return;
  if (!selected.value || !supplier.value || !lines.value.length || !Number.isFinite(Number(discount.value)) || Number(discount.value) < 0 || total.value < 0 || lines.value.some(line => !Number.isFinite(Number(line.price)) || Number(line.price) < 0)) { error.value = 'Pilih pengajuan dan supplier, lalu periksa harga beli serta diskon pembelian.'; return; }
  busy.value = true; error.value = '';
  try {
    await purchaseWorkflow.create({ purchase_code: selected.value.procurement_draft?.purchase_code, transaction_date: date.value, warehouse_request_id: selected.value.id,
      warehouse_request_code: selected.value.request_code, supplier_id: supplier.value.id, default_supplier: supplier.value.name,
      payment_method: payment, discount: Number(discount.value || 0), notes: notes.value,
      items: lines.value.map(line => ({ sku: line.sku, barang: line.name, unit: line.unit, qty: Number(line.qty), supplier: supplier.value.name,
        harga_beli: Number(line.price), diskon_nominal: 0 })) });
    toast.success('PO tersimpan. Stok bertambah setelah pemeriksaan penerimaan oleh Gudang.'); router.push('/finance/purchases');
  } catch (cause) { error.value = orderError(cause); } finally { busy.value = false; }
}
onMounted(load);
</script>
<template>
  <AppLayout><template #header><div class="flex flex-wrap items-center justify-between gap-3"><div><h1 class="text-2xl font-semibold text-slate-900">Tambah Transaksi Pembelian</h1><p class="mt-1 text-sm text-slate-500">Terbitkan satu PO untuk seluruh barang dalam satu pengajuan Gudang.</p></div><button type="button" class="ui-btn ui-btn-secondary" @click="router.push('/finance/purchases')">Kembali</button></div></template>
  <div class="space-y-5"><p v-if="error" role="alert" class="rounded-lg border border-rose-200 bg-rose-50 p-4 text-sm text-rose-800">{{ error }}</p><p v-if="loading" role="status" class="text-sm text-slate-500">Memuat pengajuan dan supplier…</p><p v-else-if="!pending.length" class="ui-empty-state rounded-xl border border-slate-200 bg-white p-6 text-sm text-slate-600">Belum ada pengajuan Gudang yang menunggu penerbitan PO.</p>
  <form v-else class="min-w-0 space-y-5 rounded-xl border border-slate-200 bg-white p-5" @submit.prevent="save"><fieldset :disabled="busy" class="min-w-0 space-y-5">
    <label for="purchase-code" class="block text-[13px] font-medium text-slate-700">Kode Pembelian<input id="purchase-code" :value="selected?.procurement_draft?.purchase_code || ''" readonly placeholder="Otomatis saat disimpan" class="mt-1 block w-full rounded-lg border border-slate-200 bg-slate-100 p-2.5 text-[13px]" /></label>
    <label for="purchase-request" class="block min-w-0 text-[13px] font-medium text-slate-700">Pengajuan Gudang<select id="purchase-request" v-model="selectedCode" required class="mt-1 block w-full max-w-full truncate rounded-lg border border-slate-300 bg-white p-2.5 pr-8 text-[13px]"><option value="">Pilih pengajuan</option><option v-for="record in pending" :key="record.id" :value="record.request_code">{{ record.request_code }} · {{ record.procurement_draft?.default_supplier || 'Pilih Supplier' }} · {{ record.purpose || record.project_name || 'Pengadaan Gudang' }}</option></select></label>
    <p v-if="selected" class="text-[13px] text-slate-600">{{ selected.purpose }} · {{ selected.requested_by }} · {{ selected.request_date }}</p>
    <div class="grid min-w-0 gap-4 sm:grid-cols-2">
      <label for="purchase-supplier" class="block min-w-0 text-[13px] font-medium text-slate-700">Supplier<select id="purchase-supplier" v-model="supplierId" required class="mt-1 block w-full max-w-full truncate rounded-lg border border-slate-300 bg-white p-2.5 pr-8 text-[13px]"><option value="">Pilih supplier terdaftar</option><option v-for="record in suppliers" :key="record.id" :value="record.id">{{ record.code }} · {{ record.name }}</option></select><span v-if="!suppliers.length" class="mt-1 block text-xs text-slate-500">Tambahkan supplier di Data Supplier terlebih dahulu.</span></label>
      <label for="purchase-date" class="block min-w-0 text-[13px] font-medium text-slate-700">Tanggal Transaksi<input id="purchase-date" v-model="date" type="date" required class="mt-1 block w-full rounded-lg border border-slate-300 bg-white p-2.5 text-[13px]" /></label>
    </div>
    <div v-if="lines.length" class="overflow-x-auto"><table class="ui-table w-full text-left text-[13px]"><caption class="mb-3 text-left text-xs text-slate-600">SKU, jumlah, dan satuan mengikuti pengajuan. Isi harga beli net per unit; diskon pembelian (opsional) dikurangi sekali dari subtotal.</caption><thead><tr class="border-b border-slate-200 bg-slate-50"><th class="p-2.5">Barang</th><th class="p-2.5">Jumlah</th><th class="p-2.5">Harga Beli / Unit (Rp)</th><th class="p-2.5">Subtotal</th></tr></thead><tbody><tr v-for="line in lines" :key="line.sku" class="border-b border-slate-100"><td class="p-2.5">{{ line.name }}<span class="block text-xs text-slate-500">{{ line.sku }} · {{ line.unit }}</span></td><td class="p-2.5">{{ line.qty }}</td><td class="p-2.5"><input v-model.number="line.price" :aria-label="`Harga Beli ${line.sku}`" type="number" min="0" max="1000000000" step="0.01" required class="w-40 rounded-lg border border-slate-300 p-2 text-[13px]" /></td><td class="p-2.5 whitespace-nowrap tabular-nums">{{ money(lineCents(line)) }}</td></tr></tbody></table></div>
    <div class="grid gap-4 sm:grid-cols-2"><label for="purchase-discount" class="block text-[13px] font-medium text-slate-700">Diskon Pembelian (Rp) <span class="font-normal text-slate-500">(Opsional)</span><input id="purchase-discount" v-model.number="discount" type="number" min="0" :max="subtotal / 100" step="0.01" required class="mt-1 block w-full rounded-lg border border-slate-300 bg-white p-2.5 text-[13px]" /><span v-if="discountError" role="alert" class="mt-1 block text-xs font-medium text-rose-600">{{ discountError }}</span></label><label for="purchase-method" class="block text-[13px] font-medium text-slate-700">Metode Pembayaran Supplier<input id="purchase-method" value="Transfer (Midtrans VA / QRIS)" readonly disabled tabindex="-1" class="mt-1 block w-full rounded-lg border border-slate-200 bg-slate-100 p-2.5 text-[13px] font-semibold text-slate-700 cursor-not-allowed pointer-events-none select-none" /></label></div>
    <label for="purchase-notes" class="block text-[13px] font-medium text-slate-700">Catatan<textarea id="purchase-notes" v-model="notes" maxlength="5000" rows="2" class="mt-1 block w-full rounded-lg border border-slate-300 bg-white p-2.5 text-[13px]"></textarea></label>
    <dl class="space-y-2 rounded-lg bg-slate-50 p-4 text-[13px]"><div class="flex justify-between gap-3"><dt class="text-slate-600">Subtotal Barang</dt><dd class="tabular-nums">{{ money(subtotal) }}</dd></div><div class="flex justify-between gap-3"><dt class="text-slate-600">Diskon Pembelian</dt><dd class="tabular-nums">{{ money(previewDiscountCents) }}</dd></div><div class="flex justify-between gap-3 font-semibold text-slate-900"><dt>Total Pembelian</dt><dd class="tabular-nums text-alpharo-600">{{ money(previewTotal) }}</dd></div></dl>
    <button type="submit" :disabled="!selected || !supplier || busy" class="ui-btn ui-btn-primary">{{ busy ? 'Menyimpan…' : 'Simpan Pembelian' }}</button>
  </fieldset></form></div></AppLayout>
</template>
