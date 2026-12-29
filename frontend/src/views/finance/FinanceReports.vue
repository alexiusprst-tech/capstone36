<template>
  <AppLayout>
    <template #header>
      <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
          <h1 class="text-2xl font-semibold text-slate-900 tracking-tight">Laporan Keuangan &amp; Piutang</h1>
          <p class="text-sm text-slate-500 mt-1">
            Rekapitulasi periodik untuk tutup buku, audit piutang, cetak PDF, dan ekspor Excel.
          </p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
          <button
            type="button"
            class="ui-btn ui-btn-secondary"
            :disabled="exporting || listData.length === 0"
            @click="exportExcel"
          >
            <Download class="w-4 h-4" />
            <span>{{ exporting ? 'Menyiapkan...' : 'Ekspor Excel (.xlsx)' }}</span>
          </button>
          <button
            type="button"
            class="ui-btn ui-btn-secondary"
            :disabled="listData.length === 0"
            @click="printPdf"
          >
            <Printer class="w-4 h-4" />
            <span>Cetak PDF</span>
          </button>
        </div>
      </div>
    </template>

    <div class="ui-page-stack min-w-0">
      <!-- COMPACT INLINE PERIOD FILTER -->
      <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2.5">
        <div class="flex flex-wrap items-center gap-2">
          <label for="report-start-date" class="text-xs font-semibold text-slate-600">Periode:</label>
          <input
            id="report-start-date"
            v-model="startDate"
            type="date"
            aria-label="Dari Tanggal"
            class="px-3 py-1.5 min-h-[36px] text-[13px] rounded-lg border border-slate-300 bg-white text-slate-900"
          />
          <span class="text-xs text-slate-500">s.d.</span>
          <input
            id="report-end-date"
            v-model="endDate"
            type="date"
            aria-label="Sampai Tanggal"
            class="px-3 py-1.5 min-h-[36px] text-[13px] rounded-lg border border-slate-300 bg-white text-slate-900"
          />
          <button
            v-if="startDate || endDate"
            type="button"
            class="ml-1 text-xs font-medium text-alpharo-600 hover:text-alpharo-700 hover:underline cursor-pointer"
            @click="resetPeriod"
          >
            Reset periode
          </button>
        </div>
        <p class="text-xs text-slate-500">
          {{ startDate || endDate ? `Periode aktif: ${startDate || 'Awal'} s.d. ${endDate || 'Sekarang'}` : 'Menampilkan seluruh periode tercatat' }}
        </p>
      </div>

      <!-- FINANCIAL PERIOD KPI SUMMARY -->
      <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4">
        <div class="ui-panel bg-white p-4 rounded-xl border border-slate-200">
          <div class="text-xs font-medium text-slate-500">Total Ditagih (Invoice)</div>
          <div class="mt-1 text-lg font-semibold tabular-nums text-slate-900">
            Rp {{ kpi.totalInvoiced.toLocaleString('id-ID') }}
          </div>
          <div class="mt-0.5 text-xs text-slate-500">{{ periodInvoices.length }} berkas invoice</div>
        </div>
        <div class="ui-panel bg-white p-4 rounded-xl border border-slate-200">
          <div class="text-xs font-medium text-slate-500">Total Kas Diterima</div>
          <div class="mt-1 text-lg font-semibold tabular-nums text-green-700">
            Rp {{ kpi.totalReceived.toLocaleString('id-ID') }}
          </div>
          <div class="mt-0.5 text-xs text-slate-500">{{ periodPayments.length }} transaksi lunas</div>
        </div>
        <div class="ui-panel bg-white p-4 rounded-xl border border-slate-200">
          <div class="text-xs font-medium text-slate-500">Total Piutang Berjalan</div>
          <div class="mt-1 text-lg font-semibold tabular-nums text-rose-700">
            Rp {{ kpi.totalReceivable.toLocaleString('id-ID') }}
          </div>
          <div class="mt-0.5 text-xs text-slate-500">{{ periodReceivables.length }} tagihan belum lunas</div>
        </div>
        <div class="ui-panel bg-white p-4 rounded-xl border border-slate-200">
          <div class="text-xs font-medium text-slate-500">Total Belanja PO Supplier</div>
          <div class="mt-1 text-lg font-semibold tabular-nums text-slate-900">
            Rp {{ kpi.totalPurchases.toLocaleString('id-ID') }}
          </div>
          <div class="mt-0.5 text-xs text-slate-500">{{ periodPurchases.length }} transaksi PO</div>
        </div>
      </div>

      <!-- TABS -->
      <div class="flex flex-wrap items-center gap-x-2 gap-y-2.5" role="group" aria-label="Jenis laporan">
        <button
          v-for="cat in ['Invoice', 'Pembayaran', 'Piutang', 'Transaksi']"
          :key="cat"
          type="button"
          :class="['ui-tab', selectedCat === cat ? 'ui-tab-active' : '']"
          :aria-pressed="selectedCat === cat"
          @click="selectedCat = cat"
        >
          <span>{{ cat }}</span>
          <span class="ui-count">{{ reportTabCounts[cat] }}</span>
        </button>
      </div>

      <!-- TABLE -->
      <div class="ui-panel bg-white rounded-xl border border-slate-200 overflow-hidden">
        <div class="px-4 py-3 bg-slate-50/70 border-b border-slate-200 flex items-center justify-between gap-2">
          <div class="flex items-center gap-2">
            <h2 class="font-semibold text-slate-900 text-sm">Rekapitulasi {{ selectedCat }}</h2>
            <span class="ui-count">{{ listData.length }}</span>
          </div>
        </div>

        <div class="overflow-x-auto">
          <table class="ui-table ui-table-wide w-full text-left text-[13px] border-collapse">
            <thead>
              <tr class="bg-slate-50 border-b border-slate-200 text-slate-600 font-semibold uppercase text-xs">
                <th v-for="c in cols" :key="c.key" :class="[c.align === 'right' ? 'text-right' : c.align === 'center' ? 'text-center' : '', 'py-2.5 px-4']">
                  {{ c.label }}
                </th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
              <tr v-for="(row, idx) in listData" :key="idx" class="hover:bg-slate-50/70 transition-colors">
                <td v-for="c in cols" :key="c.key" :class="[c.align === 'right' ? 'text-right' : c.align === 'center' ? 'text-center' : '', 'py-3 px-4']">
                  <StatusBadge v-if="c.isBadge" :status="row[c.key]" />
                  <span v-else-if="c.isCurrency" class="tabular-nums font-semibold text-slate-900">
                    Rp {{ Number(row[c.key] || 0).toLocaleString('id-ID') }}
                  </span>
                  <span v-else>{{ row[c.key] ?? '-' }}</span>
                </td>
              </tr>
              <tr v-if="listData.length === 0">
                <td :colspan="cols.length" class="py-8 text-center text-slate-500">Belum ada data pada periode ini.</td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </div>
  </AppLayout>
</template>

<script setup>
import { ref, computed, onMounted } from 'vue';
import AppLayout from '../../components/layout/AppLayout.vue';
import StatusBadge from '../../components/common/StatusBadge.vue';
import { store, storeActions, issuedInvoices } from '../../stores/mockData';
import { paymentWorkflow } from '../../services/paymentWorkflow';
import { isWithinDateRange, todayWibDate } from '../../utils/financeSummary';
import { useToast } from '../../services/toast';
import { Download, Printer } from 'lucide-vue-next';

const toast = useToast();
const selectedCat = ref('Invoice');
const startDate = ref('');
const endDate = ref('');
const exporting = ref(false);
const paidCustomerPayments = ref([]);

const periodInvoices = computed(() =>
  issuedInvoices.value.filter((i) => isWithinDateRange(i.invoiceDate, startDate.value, endDate.value)),
);

const periodReceivables = computed(() =>
  periodInvoices.value.filter((i) => Number(i.remainingAmount || 0) > 0),
);

const periodPayments = computed(() =>
  paidCustomerPayments.value.filter((p) => isWithinDateRange(p.paidAt || p.createdAt, startDate.value, endDate.value)),
);

const periodOrders = computed(() =>
  (store.orders || []).filter((o) => isWithinDateRange(o.date, startDate.value, endDate.value)),
);

const isCancelledPurchase = (p) => ['DIBATALKAN', 'CANCELLED'].includes(String(p?.status || '').trim().toUpperCase());

const periodPurchases = computed(() =>
  (store.purchases || []).filter(
    (p) => !isCancelledPurchase(p) && isWithinDateRange(p.transaction_date || p.date, startDate.value, endDate.value),
  ),
);

const kpi = computed(() => ({
  totalInvoiced: periodInvoices.value.reduce((sum, i) => sum + Number(i.totalAmount || 0), 0),
  totalReceived: periodPayments.value.reduce((sum, p) => sum + Number(p.amount || 0), 0),
  totalReceivable: periodReceivables.value.reduce((sum, i) => sum + Number(i.remainingAmount || 0), 0),
  totalPurchases: periodPurchases.value.reduce((sum, p) => sum + Number(p.total_price || p.totalPrice || 0), 0),
}));

const cols = computed(() => {
  if (selectedCat.value === 'Pembayaran') {
    return [
      { key: 'providerOrderId', label: 'Referensi' },
      { key: 'invoiceNumber', label: 'No. Invoice' },
      { key: 'clientName', label: 'Instansi / Client' },
      { key: 'paidDate', label: 'Tanggal Lunas' },
      { key: 'amount', label: 'Jumlah Diterima', isCurrency: true, align: 'right' },
      { key: 'paymentMethod', label: 'Metode' },
      { key: 'statusLabel', label: 'Status', isBadge: true, align: 'center' },
    ];
  }
  if (selectedCat.value === 'Piutang') {
    return [
      { key: 'clientName', label: 'Instansi / Client' },
      { key: 'invoiceNumber', label: 'No. Invoice' },
      { key: 'totalAmount', label: 'Total Tagihan', isCurrency: true, align: 'right' },
      { key: 'remainingAmount', label: 'Sisa Piutang', isCurrency: true, align: 'right' },
      { key: 'dueDate', label: 'Jatuh Tempo' },
      { key: 'status', label: 'Status', isBadge: true, align: 'center' },
    ];
  }
  if (selectedCat.value === 'Transaksi') {
    return [
      { key: 'orderNumber', label: 'No. Order' },
      { key: 'clientName', label: 'Instansi / Client' },
      { key: 'date', label: 'Tanggal' },
      { key: 'grandTotal', label: 'Nilai Transaksi', isCurrency: true, align: 'right' },
      { key: 'status', label: 'Status', isBadge: true, align: 'center' },
    ];
  }
  return [
    { key: 'invoiceNumber', label: 'No. Invoice' },
    { key: 'clientName', label: 'Instansi / Client' },
    { key: 'invoiceDate', label: 'Tanggal Terbit' },
    { key: 'dueDate', label: 'Jatuh Tempo' },
    { key: 'totalAmount', label: 'Nilai Total', isCurrency: true, align: 'right' },
    { key: 'paidAmount', label: 'Terbayar', isCurrency: true, align: 'right' },
    { key: 'status', label: 'Status', isBadge: true, align: 'center' },
  ];
});

const reportTabCounts = computed(() => ({
  Invoice: periodInvoices.value.length,
  Pembayaran: periodPayments.value.length,
  Piutang: periodReceivables.value.length,
  Transaksi: periodOrders.value.length,
}));

const listData = computed(() => {
  if (selectedCat.value === 'Pembayaran') {
    return periodPayments.value.map((p) => ({
      ...p,
      paidDate: String(p.paidAt || p.createdAt || '-').slice(0, 10),
    }));
  }
  if (selectedCat.value === 'Piutang') return periodReceivables.value;
  if (selectedCat.value === 'Transaksi') return periodOrders.value;
  return periodInvoices.value;
});

function resetPeriod() {
  startDate.value = '';
  endDate.value = '';
}

async function exportExcel() {
  if (exporting.value || !listData.value.length) return;
  exporting.value = true;
  try {
    const { default: writeXlsxFile } = await import('write-excel-file/browser');
    const headers = cols.value.map((c) => ({ value: c.label, fontWeight: 'bold', type: String }));
    const rows = listData.value.map((row) =>
      cols.value.map((c) => (
        c.isCurrency
          ? { value: Number(row[c.key] || 0), type: Number }
          : { value: String(row[c.key] ?? '-'), type: String }
      )),
    );
    const columns = cols.value.map((c) => ({ width: c.isCurrency ? 20 : 22 }));
    const stamp = todayWibDate().replace(/-/g, '');
    const fileName = `Laporan_Finance_${selectedCat.value}_${stamp}.xlsx`;
    await writeXlsxFile([headers, ...rows], { columns, sheet: `Laporan ${selectedCat.value}`, fileName });
    toast.success(`Berkas ${fileName} berhasil diunduh.`);
  } catch {
    toast.error('Gagal mengekspor berkas Excel.');
  } finally {
    exporting.value = false;
  }
}

function printPdf() {
  window.print();
}

onMounted(async () => {
  const [, , payRes] = await Promise.allSettled([
    storeActions.loadOrders(),
    storeActions.loadPurchases(),
    paymentWorkflow.list({ status: 'paid' }),
  ]);
  if (payRes.status === 'fulfilled') {
    paidCustomerPayments.value = payRes.value?.data || [];
  }
});
</script>
