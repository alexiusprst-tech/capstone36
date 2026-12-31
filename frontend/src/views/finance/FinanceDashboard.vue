<template>
  <AppLayout>
    <template #header>
      <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
          <h1 class="text-2xl font-semibold text-slate-900 tracking-tight">Dashboard keuangan</h1>
          <p class="text-sm text-slate-500 mt-1">
            Pantau invoice, penerimaan pembayaran, dan piutang instansi.
          </p>
        </div>
        <div class="flex items-center gap-2">
          <Link
            href="/finance/payments"
            class="ui-btn ui-btn-primary"
          >
            <CreditCard class="w-4 h-4" />
            <span>Kelola pembayaran</span>
          </Link>
        </div>
      </div>
    </template>

    <div class="ui-page-stack min-w-0">
      <!-- KPIS FOR FINANCE -->
      <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <KpiCard
          title="Realisasi Kas Masuk"
          :value="totalPaymentValue"
          :is-currency="true"
          subtitle="Akumulasi dana diterima"
          :icon-component="Wallet"
          icon-variant="green"
        />
        <KpiCard
          title="Total Piutang Berjalan"
          :value="totalReceivableValue"
          :is-currency="true"
          :subtitle="`${unpaidCount} invoice belum lunas`"
          :icon-component="DollarSign"
          icon-variant="blue"
        />
        <KpiCard
          title="Tagihan Jatuh Tempo"
          :value="overdueCount"
          unit="Invoice"
          :subtitle="overdueCount > 0 ? 'Perlu tindak lanjut penagihan' : 'Tidak ada tunggakan'"
          :icon-component="AlertCircle"
          icon-variant="rose"
          :trend="overdueCount > 0 ? 'Perlu Tindakan' : 'Aman'"
          :trend-positive="overdueCount === 0"
        />
        <KpiCard
          title="Pengajuan Gudang Menunggu"
          :value="pendingWarehouseRequests.length"
          unit="Pengajuan"
          :subtitle="pendingWarehouseRequests.length > 0 ? 'Menunggu pemilihan supplier & PO' : 'Semua pengadaan tertangani'"
          :icon-component="Building"
          icon-variant="amber"
        />
      </div>

      <!-- ACTION STRIP: PESANAN SIAP INVOICE -->
      <div
        v-if="readyOrders.length > 0"
        class="p-4 bg-white border border-slate-200 rounded-xl flex flex-col sm:flex-row sm:items-center justify-between gap-3"
      >
        <div class="flex items-start gap-3">
          <Receipt class="w-5 h-5 text-alpharo-600 shrink-0 mt-0.5" />
          <div>
            <h2 class="font-semibold text-slate-900 text-base">
              {{ readyOrders.length }} pesanan siap diterbitkan invoice
            </h2>
            <p class="text-slate-600 text-[13px] mt-0.5">
              Stok dan persetujuan pesanan untuk instansi / rekanan sudah lengkap.
            </p>
          </div>
        </div>

        <Link
          href="/finance/invoices"
          class="ui-btn ui-btn-tonal ui-btn-sm shrink-0"
        >
          <span>Buka antrean invoice</span>
          <ChevronRight class="w-4 h-4" />
        </Link>
      </div>

      <!-- ACTION STRIP: PENGAJUAN BARANG GUDANG -->
      <div
        v-if="pendingWarehouseRequests.length > 0"
        class="p-4 bg-white border border-slate-200 rounded-xl flex flex-col sm:flex-row sm:items-center justify-between gap-3"
      >
        <div class="flex items-start gap-3">
          <Building class="w-5 h-5 text-amber-600 shrink-0 mt-0.5" />
          <div>
            <h2 class="font-semibold text-slate-900 text-base">
              Pilih supplier untuk pengajuan gudang
            </h2>
            <p class="text-slate-600 text-[13px] mt-0.5">
              Terbitkan PO berdasarkan daftar barang yang diajukan gudang.
            </p>
          </div>
        </div>

        <Link
          href="/finance/purchases"
          class="ui-btn ui-btn-secondary ui-btn-sm shrink-0"
        >
          <span>Buka pengadaan</span>
          <ChevronRight class="w-4 h-4" />
        </Link>
      </div>

      <!-- MAIN DASHBOARD SECTIONS -->
      <div class="dashboard-workspace min-w-0 flex flex-col gap-5">
        <div class="ui-panel bg-white rounded-xl border border-slate-200 p-4 sm:p-5">
            <div class="flex flex-wrap items-center justify-between gap-2 mb-4 pb-3 border-b border-slate-100">
              <div>
                <h2 class="font-semibold text-slate-900 text-base">Invoice terbaru</h2>
                <p class="text-[13px] text-slate-500 mt-0.5">Tagihan yang diterbitkan untuk instansi / rekanan.</p>
              </div>
              <Link href="/finance/invoices" class="ui-btn ui-btn-ghost ui-btn-sm shrink-0">
                Semua invoice <ChevronRight class="w-3.5 h-3.5" />
              </Link>
            </div>

            <div class="overflow-x-auto xl:max-h-[26rem] xl:overflow-y-auto overscroll-auto">
              <table class="ui-table-wide ui-table w-full text-left text-[13px] border-collapse">
                <thead>
                  <tr class="bg-slate-50 border-b border-slate-200 text-slate-600 font-semibold uppercase text-xs">
                    <th class="py-2.5 px-4">No. Invoice</th>
                    <th class="py-2.5 px-4">Instansi / Pelanggan</th>
                    <th class="py-2.5 px-4 text-right">Nilai Total</th>
                    <th class="py-2.5 px-4 text-right">Sisa Tagihan</th>
                    <th class="py-2.5 px-4 text-center">Status</th>
                    <th class="py-2.5 px-4 text-right">Aksi</th>
                  </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                  <tr v-for="inv in issuedInvoices.slice(0, 4)" :key="inv.id" class="hover:bg-slate-50/60 transition-colors">
                    <td class="py-3 px-4 font-mono font-semibold text-slate-900">{{ inv.invoiceNumber }}</td>
                    <td class="py-3 px-4 font-medium text-slate-800">{{ inv.clientName }}</td>
                    <td class="py-3 px-4 text-right tabular-nums font-semibold text-slate-900 whitespace-nowrap">
                      Rp {{ Number(inv.totalAmount || 0).toLocaleString('id-ID') }}
                    </td>
                    <td class="py-3 px-4 text-right tabular-nums text-rose-700 font-semibold whitespace-nowrap">
                      Rp {{ Number(inv.remainingAmount || 0).toLocaleString('id-ID') }}
                    </td>
                    <td class="py-3 px-4 text-center"><StatusBadge :status="inv.status" /></td>
                    <td class="py-3 px-4 text-right whitespace-nowrap">
                      <Link
                        :href="`/finance/payments?search=${encodeURIComponent(inv.invoiceNumber || '')}`"
                        class="ui-btn ui-btn-tonal ui-btn-sm"
                      >
                        Kelola pembayaran
                      </Link>
                    </td>
                  </tr>
                  <tr v-if="issuedInvoices.length === 0">
                    <td colspan="6" class="py-6 text-center text-slate-500 text-[13px]">Belum ada invoice yang diterbitkan.</td>
                  </tr>
                </tbody>
              </table>
            </div>
          </div>

        <div class="ui-panel bg-white rounded-xl border border-slate-200 p-4 sm:p-5">
            <div class="flex flex-wrap items-center justify-between gap-2 mb-4 pb-3 border-b border-slate-100">
              <div>
                <h2 class="font-semibold text-slate-900 text-base">Penerimaan pembayaran terbaru</h2>
                <p class="text-[13px] text-slate-500 mt-0.5">Pembayaran invoice yang sudah tercatat lunas.</p>
              </div>
              <Link href="/finance/payments" class="ui-btn ui-btn-ghost ui-btn-sm shrink-0">
                Semua pembayaran <ChevronRight class="w-3.5 h-3.5" />
              </Link>
            </div>

            <div class="overflow-x-auto xl:max-h-[26rem] xl:overflow-y-auto overscroll-auto">
              <table class="ui-table-wide ui-table w-full text-left text-[13px] border-collapse">
                <thead>
                  <tr class="bg-slate-50 border-b border-slate-200 text-slate-600 font-semibold uppercase text-xs">
                    <th class="py-2.5 px-4">Referensi pembayaran</th>
                    <th class="py-2.5 px-4">No. Invoice</th>
                    <th class="py-2.5 px-4">Instansi / Pelanggan</th>
                    <th class="py-2.5 px-4 text-right">Jumlah Diterima</th>
                    <th class="py-2.5 px-4">Metode</th>
                    <th class="py-2.5 px-4 text-center">Status</th>
                  </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                  <tr v-for="pay in recentPaidEntries.slice(0, 5)" :key="pay.id" class="hover:bg-slate-50/60 transition-colors">
                    <td class="py-3 px-4 font-mono font-semibold text-slate-900">{{ pay.providerOrderId }}</td>
                    <td class="py-3 px-4 font-mono text-slate-700">{{ pay.invoiceNumber }}</td>
                    <td class="py-3 px-4 font-medium text-slate-800">{{ pay.clientName }}</td>
                    <td class="py-3 px-4 text-right tabular-nums font-semibold text-slate-900 whitespace-nowrap">
                      Rp {{ Number(pay.amount || 0).toLocaleString('id-ID') }}
                    </td>
                    <td class="py-3 px-4 text-slate-600">{{ pay.paymentMethod }}<template v-if="pay.vaBank"> · {{ pay.vaBank }}</template></td>
                    <td class="py-3 px-4 text-center"><StatusBadge status="Lunas" /></td>
                  </tr>
                  <tr v-if="recentPaidEntries.length === 0">
                    <td colspan="6" class="py-6 text-center text-slate-500 text-[13px]">
                      Belum ada pelunasan invoice yang tercatat.
                    </td>
                  </tr>
                </tbody>
              </table>
            </div>
          </div>

        <div class="ui-panel bg-white rounded-xl border border-slate-200 p-4 sm:p-5">
            <h2 class="font-semibold text-slate-900 text-base mb-3 pb-2.5 border-b border-slate-100">
              Piutang instansi
            </h2>
            <p v-if="outstandingInvoices.length === 0" class="py-4 text-center text-[13px] text-slate-500">Tidak ada sisa piutang.</p>

            <div class="divide-y divide-slate-100 text-[13px] xl:max-h-80 xl:overflow-y-auto overscroll-auto">
              <div
                v-for="inv in outstandingInvoices"
                :key="inv.id"
                class="py-3 flex flex-col gap-2 sm:flex-row sm:items-start sm:justify-between sm:gap-4"
              >
                <div class="min-w-0 flex-1">
                  <span class="font-semibold text-slate-900 block">{{ inv.clientName }}</span>
                  <span class="font-mono text-xs text-slate-500">{{ inv.invoiceNumber }} &bull; {{ inv.orderNumber }}</span>
                </div>
                <div class="shrink-0 sm:text-right">
                  <span class="tabular-nums font-semibold text-rose-700 block">
                    Rp {{ Number(inv.remainingAmount || 0).toLocaleString('id-ID') }}
                  </span>
                  <span class="text-xs text-slate-500">Dari Rp {{ Number(inv.totalAmount || 0).toLocaleString('id-ID') }}</span>
                </div>
              </div>
            </div>
          </div>

        <div class="ui-panel bg-white rounded-xl border border-slate-200 p-4 sm:p-5">
            <div class="flex flex-wrap items-center justify-between gap-2 mb-3 pb-2.5 border-b border-slate-100">
              <div class="flex items-center gap-2">
                <AlertCircle class="w-4 h-4 text-rose-700" />
                <h2 class="font-semibold text-slate-900 text-base">Invoice jatuh tempo</h2>
              </div>
              <Link href="/finance/invoices" class="ui-btn ui-btn-ghost ui-btn-sm shrink-0">
                Lihat piutang <ChevronRight aria-hidden="true" class="w-4 h-4" />
              </Link>
            </div>

            <div class="divide-y divide-slate-100 text-[13px] xl:max-h-80 xl:overflow-y-auto overscroll-auto">
              <div
                v-for="inv in dueInvoices"
                :key="inv.id"
                class="py-3 flex items-start justify-between gap-4"
              >
                <div class="min-w-0 flex-1">
                  <span class="font-mono font-semibold text-slate-900 block">{{ inv.invoiceNumber }}</span>
                  <span class="font-medium text-slate-800">{{ inv.clientName }}</span>
                  <span class="block text-xs text-rose-700 mt-0.5">Jatuh Tempo: {{ inv.dueDate }}</span>
                </div>
                <div class="shrink-0 text-right">
                  <span class="tabular-nums font-semibold text-slate-900 block">
                    Rp {{ Number(inv.remainingAmount || 0).toLocaleString('id-ID') }}
                  </span>
                  <StatusBadge :status="inv.status" />
                </div>
              </div>

              <div v-if="dueInvoices.length === 0" class="p-4 text-center text-slate-500 text-xs">
                Tidak ada invoice yang melewati masa jatuh tempo.
              </div>
            </div>
          </div>

        <ActivityLogCard class="dashboard-activity" />
      </div>
    </div>
  </AppLayout>
</template>

<script setup>
import { ref, computed, onMounted } from 'vue';
import AppLayout from '../../components/layout/AppLayout.vue';
import KpiCard from '../../components/common/KpiCard.vue';
import ActivityLogCard from '../../components/common/ActivityLogCard.vue';
import StatusBadge from '../../components/common/StatusBadge.vue';
import { store, storeActions, readyInvoiceOrders as readyOrders, issuedInvoices } from '../../stores/mockData';
import { paymentWorkflow } from '../../services/paymentWorkflow';
import {
  ChevronRight,
  AlertCircle,
  CreditCard,
  Receipt,
  Wallet,
  DollarSign,
  Building,
} from 'lucide-vue-next';

const verifiedPayments = ref([]);
const totalRecordedPayments = ref(0);

async function loadFinanceSummary() {
  await Promise.all([
    storeActions.loadOrders(),
    storeActions.loadWarehouseRequests().catch(() => {}),
    paymentWorkflow.list({ status: 'paid' })
      .then((res) => {
        verifiedPayments.value = Array.isArray(res?.data) ? res.data : [];
        totalRecordedPayments.value = Number(res?.meta?.totalPaidAmount || 0);
      })
      .catch(() => {}),
  ]);
}

onMounted(loadFinanceSummary);

const recentPaidEntries = computed(() => {
  const fromApi = verifiedPayments.value || [];
  const seenInvoices = new Set(fromApi.map((p) => p.invoiceNumber).filter(Boolean));
  const fallbackFromInvoices = (issuedInvoices.value || [])
    .filter((inv) => (inv.status === 'Lunas' || (Number(inv.paidAmount || 0) > 0 && Number(inv.remainingAmount || 0) === 0)) && !seenInvoices.has(inv.invoiceNumber))
    .map((inv) => ({
      id: `inv-${inv.invoiceNumber || inv.id}`,
      providerOrderId: inv.paymentRef || inv.orderNumber || inv.invoiceNumber,
      invoiceNumber: inv.invoiceNumber,
      clientName: inv.clientName,
      amount: Number(inv.paidAmount || inv.totalAmount || 0),
      paymentMethod: inv.paidMethod || 'Transfer Terverifikasi',
      vaBank: null,
    }));
  return [...fromApi, ...fallbackFromInvoices];
});

const todayIso = new Intl.DateTimeFormat('sv-SE', { timeZone: 'Asia/Jakarta' }).format(new Date());
const isOverdue = (inv) => inv.status !== 'Lunas' && Number(inv.remainingAmount || 0) > 0 && (inv.status === 'Jatuh Tempo' || (inv.dueDate && inv.dueDate < todayIso));

const unpaidCount = computed(() => issuedInvoices.value.filter((i) => i.status !== 'Lunas' && Number(i.remainingAmount || 0) > 0).length);
const overdueCount = computed(() => issuedInvoices.value.filter(isOverdue).length);

const totalPaymentValue = computed(() => totalRecordedPayments.value || issuedInvoices.value.reduce((sum, i) => sum + Number(i.paidAmount || 0), 0));
const totalReceivableValue = computed(() => issuedInvoices.value.reduce((sum, i) => sum + Number(i.remainingAmount || 0), 0));

const pendingWarehouseRequests = computed(() => {
  return (store.warehouseRequests || []).filter(
    (r) => r.status === 'MENUNGGU_FINANCE' || r.status === 'Draft' || r.status === 'Menunggu Verifikasi'
  );
});

const outstandingInvoices = computed(() => issuedInvoices.value.filter(inv => (inv.remainingAmount || 0) > 0));
const dueInvoices = computed(() => issuedInvoices.value.filter(isOverdue));
</script>
