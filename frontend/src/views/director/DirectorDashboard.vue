<template>
  <AppLayout>
    <template #header>
      <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
          <h1 class="text-2xl font-semibold text-slate-900 tracking-tight">Dashboard Eksekutif Direktur</h1>
          <p class="text-sm text-slate-500 mt-1">
            Ringkasan performa kontrak proyek, otorisasi persetujuan pesanan, realisasi kas, dan ikhtisar operasional 4 divisi.
          </p>
        </div>
        <div class="flex flex-wrap items-center gap-2.5">
          <Link
            href="/director/accounts"
            class="ui-btn ui-btn-secondary"
          >
            <Users class="w-4 h-4" />
            <span>Pengelola Akun</span>
          </Link>
          <Link
            href="/director/verification"
            class="ui-btn ui-btn-primary"
          >
            <ShieldCheck class="w-4 h-4" />
            <span>Approval Pesanan</span>
            <span class="ml-0.5 px-1.5 py-0.5 rounded-md text-xs font-mono font-semibold bg-white/20 text-white">
              {{ waitingOrders.length }}
            </span>
          </Link>
        </div>
      </div>
    </template>

    <!-- 4 NON-OVERLAPPING EXECUTIVE KPIS -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 mb-5">
      <KpiCard
        title="Menunggu Approval Direktur"
        :value="waitingOrders.length"
        unit="Order"
        :icon-component="Clock"
        icon-variant="amber"
        :subtitle="waitingOrders.length > 0 ? 'Memerlukan telaah margin & stok Direktur' : 'Seluruh pengajuan pesanan tuntas'"
        :trend="waitingOrders.length > 0 ? 'Perlu Keputusan' : 'Tuntas'"
        :trend-positive="waitingOrders.length === 0"
      />

      <KpiCard
        title="Nilai Kontrak Aktif (Omzet)"
        :value="totalOrderValue"
        :is-currency="true"
        :icon-component="DollarSign"
        icon-variant="blue"
        :subtitle="`Akumulasi dari ${activeOrdersCount} pesanan proyek`"
      />

      <KpiCard
        title="Realisasi Kas Masuk"
        :value="totalPaidValue"
        :is-currency="true"
        :icon-component="Wallet"
        icon-variant="green"
        :subtitle="`${paidPercentage}% tertagih dari total invoice resmi`"
        :trend="`${paidPercentage}% Lunas`"
        :trend-positive="true"
      />

      <KpiCard
        title="Piutang Pelanggan Berjalan"
        :value="totalReceivableValue"
        :is-currency="true"
        :icon-component="CreditCard"
        icon-variant="rose"
        :subtitle="`${unpaidInvoicesCount} invoice aktif (${overdueInvoicesCount} jatuh tempo)`"
        :trend="overdueInvoicesCount > 0 ? `${overdueInvoicesCount} Jatuh Tempo` : 'Terkendali'"
        :trend-positive="overdueInvoicesCount === 0"
      />
    </div>

    <!-- MAIN WORKSPACE (4 FLAT PANELS — ZERO NESTED BOXES) -->
    <div class="dashboard-workspace min-w-0 flex flex-col gap-5">
      <!-- PANEL 1: EXECUTIVE AUTHORIZATION QUEUE -->
      <section aria-label="Antrean Otorisasi Eksekutif" class="ui-panel min-w-0 bg-white rounded-xl border border-slate-200 p-5">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 pb-3 mb-4 border-b border-slate-100">
          <div>
            <div class="flex items-center gap-2">
              <span
                class="w-2 h-2 rounded-full shrink-0"
                :class="waitingOrders.length > 0 ? 'bg-amber-500' : 'bg-green-600'"
              ></span>
              <h2 class="font-semibold text-slate-900 text-base">Antrean Approval Pesanan</h2>
            </div>
            <p class="text-xs text-slate-500 mt-0.5">
              Seluruh pesanan dengan stok gudang teralokasi penuh yang menunggu persetujuan atau instruksi revisi Direktur sebelum masuk ke Finance.
            </p>
          </div>
          <Link
            href="/director/verification"
            class="text-xs font-semibold text-alpharo-600 hover:underline inline-flex items-center gap-1 shrink-0"
          >
            <span>Buka Approval Pesanan</span>
            <ChevronRight class="w-3.5 h-3.5" />
          </Link>
        </div>

        <div v-if="waitingOrders.length > 0" class="overflow-x-auto xl:max-h-[22rem] xl:overflow-y-auto overscroll-auto">
          <table class="ui-table-wide ui-table w-full text-left text-[13px] border-collapse">
            <thead>
              <tr class="bg-slate-50/70 border-b border-slate-200 text-slate-600 font-semibold uppercase text-xs tracking-wider">
                <th class="py-2.5 px-4 whitespace-nowrap">No. Order</th>
                <th class="py-2.5 px-4">Instansi &amp; Proyek</th>
                <th class="py-2.5 px-4 text-center whitespace-nowrap">Estimasi Margin</th>
                <th class="py-2.5 px-4 text-right whitespace-nowrap">Nilai Kontrak</th>
                <th class="py-2.5 px-4 text-center whitespace-nowrap">Kesiapan Stok</th>
                <th class="py-2.5 px-4 text-right whitespace-nowrap">Aksi</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
              <tr
                v-for="order in waitingOrders"
                :key="order.id"
                class="hover:bg-slate-50/60 transition-colors"
              >
                <td class="py-3 px-4 font-mono font-semibold text-slate-900 whitespace-nowrap">
                  {{ order.orderNumber }}
                </td>
                <td class="py-3 px-4 min-w-[200px]">
                  <span class="font-semibold text-slate-900 block">{{ order.clientName }}</span>
                  <span class="text-xs text-slate-500 block truncate max-w-xs">{{ order.projectName || 'Pengadaan Barang & Jasa' }}</span>
                </td>
                <td class="py-3 px-4 text-center whitespace-nowrap text-xs font-semibold" :class="marginTextClass(order)">
                  {{ marginSummaryLabel(order) }}
                </td>
                <td class="py-3 px-4 text-right font-mono tabular-nums font-semibold text-slate-900 whitespace-nowrap">
                  Rp {{ Number(order.grandTotal || 0).toLocaleString('id-ID') }}
                </td>
                <td class="py-3 px-4 text-center whitespace-nowrap">
                  <StatusBadge plain status="Tersedia" >Teralokasi Penuh</StatusBadge>
                </td>
                <td class="py-3 px-4 text-right whitespace-nowrap">
                  <Link
                    :href="`/director/verification?order=${encodeURIComponent(order.orderNumber)}`"
                    class="text-xs font-semibold text-alpharo-600 hover:underline inline-flex items-center gap-1"
                  >
                    <span>Telaah &amp; Putuskan</span>
                    <ChevronRight class="w-3.5 h-3.5" />
                  </Link>
                </td>
              </tr>
            </tbody>
          </table>
        </div>

        <div v-else class="py-5 flex flex-col sm:flex-row items-center justify-center gap-2.5 text-slate-600">
          <CheckCircle2 class="w-5 h-5 text-green-600 shrink-0" />
          <div class="text-center sm:text-left">
            <p class="text-[13px] font-semibold text-slate-800">Seluruh Pengajuan Pesanan Telah Ditelaah</p>
            <p class="text-xs text-slate-500">Tidak ada pesanan yang tertunda pada antrean approval Direktur.</p>
          </div>
        </div>
      </section>

      <!-- PANEL 2: LIVE 4-DIVISION OPERATIONAL HEALTH MATRIX -->
      <section aria-label="Pengawasan 4 Divisi Operasional" class="ui-panel min-w-0 bg-white rounded-xl border border-slate-200 p-5">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 pb-3 mb-4 border-b border-slate-100">
          <div>
            <h2 class="font-semibold text-slate-900 text-base">Ikhtisar 4 Divisi Operasional</h2>
            <p class="text-xs text-slate-500 mt-0.5">
              Ringkasan langsung lintas divisi pada alur Pemasaran, Keuangan, Administrasi 15 Dokumen SPJ, serta Gudang &amp; Armada.
            </p>
          </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 divide-y sm:divide-y-0 sm:divide-x divide-slate-100">
          <!-- DIVISI 1: MARKETING -->
          <div class="py-3 sm:py-0 sm:px-4 first:pt-0 sm:first:pl-0 last:pb-0 sm:last:pr-0">
            <div class="flex items-center justify-between pb-2 mb-2.5 border-b border-slate-100">
              <h3 class="font-semibold text-[13px] text-slate-800 flex items-center gap-1.5">
                <ShoppingCart class="w-4 h-4 text-alpharo-600" />
                <span>Marketing</span>
              </h3>
            </div>
            <dl class="space-y-2 text-[13px]">
              <div class="flex justify-between gap-2">
                <dt class="text-slate-500">Draft / Penyiapan:</dt>
                <dd class="font-mono font-semibold text-slate-800">{{ draftOrdersCount }} Order</dd>
              </div>
              <div class="flex justify-between gap-2">
                <dt class="text-slate-500">Siap / Menunggu Bayar:</dt>
                <dd class="font-mono font-semibold text-alpharo-700">{{ billingStageOrdersCount }} Order</dd>
              </div>
              <div class="flex justify-between gap-2">
                <dt class="text-slate-500">Lunas / Tuntas:</dt>
                <dd class="font-mono font-semibold text-green-700">{{ settledOrdersCount }} Order</dd>
              </div>
            </dl>
          </div>

          <!-- DIVISI 2: FINANCE -->
          <div class="py-3 sm:py-0 sm:px-4 first:pt-0 sm:first:pl-0 last:pb-0 sm:last:pr-0">
            <div class="flex items-center justify-between pb-2 mb-2.5 border-b border-slate-100">
              <h3 class="font-semibold text-[13px] text-slate-800 flex items-center gap-1.5">
                <CreditCard class="w-4 h-4 text-alpharo-600" />
                <span>Finance</span>
              </h3>
            </div>
            <dl class="space-y-2 text-[13px]">
              <div class="flex justify-between gap-2">
                <dt class="text-slate-500">Invoice Lunas:</dt>
                <dd class="font-mono font-semibold text-green-700">{{ paidInvoicesCount }} Berkas</dd>
              </div>
              <div class="flex justify-between gap-2">
                <dt class="text-slate-500">Belum Lunas / Tempo:</dt>
                <dd :class="overdueInvoicesCount > 0 ? 'font-mono font-semibold text-rose-700' : 'font-mono font-semibold text-amber-700'">
                  {{ unpaidInvoicesCount }} Berkas
                </dd>
              </div>
              <div class="flex justify-between gap-2">
                <dt class="text-slate-500">PO Belanja Supplier:</dt>
                <dd class="font-mono font-semibold text-slate-800">{{ activePurchasesCount }} PO</dd>
              </div>
            </dl>
          </div>

          <!-- DIVISI 3: ADMINISTRASI SPJ -->
          <div class="py-3 sm:py-0 sm:px-4 xl:pt-0 sm:pt-3 first:pt-0 sm:first:pl-0 last:pb-0 sm:last:pr-0">
            <div class="flex items-center justify-between pb-2 mb-2.5 border-b border-slate-100">
              <h3 class="font-semibold text-[13px] text-slate-800 flex items-center gap-1.5">
                <FileCheck2 class="w-4 h-4 text-alpharo-600" />
                <span>Administrasi SPJ</span>
              </h3>
            </div>
            <dl class="space-y-2 text-[13px]">
              <div class="flex justify-between gap-2">
                <dt class="text-slate-500">SPJ Lengkap (15/15):</dt>
                <dd class="font-mono font-semibold text-green-700">{{ spjCompleteCount }} Proyek</dd>
              </div>
              <div class="flex justify-between gap-2">
                <dt class="text-slate-500">Surat Jalan Final:</dt>
                <dd class="font-mono font-semibold text-alpharo-700">{{ spjSuratJalanReadyCount }} Proyek</dd>
              </div>
              <div class="flex justify-between gap-2">
                <dt class="text-slate-500">Dalam Penyusunan:</dt>
                <dd class="font-mono font-semibold text-amber-700">{{ spjInProgressCount }} Proyek</dd>
              </div>
            </dl>
          </div>

          <!-- DIVISI 4: WAREHOUSE & ARMADA -->
          <div class="py-3 sm:py-0 sm:px-4 xl:pt-0 sm:pt-3 first:pt-0 sm:first:pl-0 last:pb-0 sm:last:pr-0">
            <div class="flex items-center justify-between pb-2 mb-2.5 border-b border-slate-100">
              <h3 class="font-semibold text-[13px] text-slate-800 flex items-center gap-1.5">
                <Truck class="w-4 h-4 text-alpharo-600" />
                <span>Gudang &amp; Armada</span>
              </h3>
            </div>
            <dl class="space-y-2 text-[13px]">
              <div class="flex justify-between gap-2">
                <dt class="text-slate-500">Siap / Sedang Kirim:</dt>
                <dd class="font-mono font-semibold text-amber-700">{{ readyOrActiveShipmentsCount }} Armada</dd>
              </div>
              <div class="flex justify-between gap-2">
                <dt class="text-slate-500">Tiba di Lokasi:</dt>
                <dd class="font-mono font-semibold text-green-700">{{ arrivedShipmentsCount }} Pesanan</dd>
              </div>
              <div class="flex justify-between gap-2">
                <dt class="text-slate-500">Stok Kritis / Habis:</dt>
                <dd :class="lowStockCount > 0 ? 'font-mono font-semibold text-rose-700' : 'font-mono font-medium text-slate-600'">
                  {{ lowStockCount }} SKU
                </dd>
              </div>
            </dl>
          </div>
        </div>
      </section>

      <!-- PANEL 3: RECENT EXECUTIVE DECISIONS -->
      <section aria-label="Riwayat Keputusan Eksekutif Terbaru" class="ui-panel min-w-0 bg-white rounded-xl border border-slate-200 p-5">
        <div class="flex items-center justify-between gap-2 pb-3 mb-3 border-b border-slate-100">
          <div>
            <h2 class="font-semibold text-slate-900 text-base">Keputusan Otorisasi Direktur Terbaru</h2>
            <p class="text-xs text-slate-500 mt-0.5">Rekam jejak persetujuan maupun pengembalian revisi pesanan kepada tim Marketing.</p>
          </div>
          <Link
            href="/director/verification?tab=history"
            class="text-xs font-semibold text-alpharo-600 hover:underline inline-flex items-center gap-1 shrink-0"
          >
            <span>Lihat Semua</span>
            <ChevronRight class="w-3.5 h-3.5" />
          </Link>
        </div>

        <div v-if="recentDecisions.length > 0" class="divide-y divide-slate-100">
          <div
            v-for="item in recentDecisions"
            :key="item.key"
            class="py-3 first:pt-0 last:pb-0 text-[13px] flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2"
          >
            <div class="min-w-0">
              <div class="flex flex-wrap items-center gap-2">
                <span class="font-mono font-semibold text-slate-900">{{ item.orderNumber }}</span>
                <StatusBadge plain :status="item.decisionLabel" />
                <span class="text-xs text-slate-500">· {{ item.displayDate }}</span>
              </div>
              <p class="font-medium text-slate-800 mt-0.5 truncate">{{ item.clientName }} — {{ item.projectName }}</p>
              <p class="text-xs text-slate-600 italic mt-0.5 line-clamp-1">"{{ item.notes }}"</p>
            </div>
            <div class="sm:text-right shrink-0 font-mono tabular-nums font-semibold text-slate-900">
              Rp {{ item.grandTotal.toLocaleString('id-ID') }}
            </div>
          </div>
        </div>

        <p v-else class="py-4 text-center text-xs text-slate-500">
          Belum ada riwayat keputusan otorisasi Direktur yang tercatat.
        </p>
      </section>

      <!-- PANEL 4: UNIFIED ACTIVITY LOG -->
      <ActivityLogCard class="dashboard-activity" />
    </div>
  </AppLayout>
</template>

<script setup>
import { computed } from 'vue';
import AppLayout from '../../components/layout/AppLayout.vue';
import KpiCard from '../../components/common/KpiCard.vue';
import ActivityLogCard from '../../components/common/ActivityLogCard.vue';
import StatusBadge from '../../components/common/StatusBadge.vue';
import { store } from '../../stores/mockData';
import { warehouseShipmentState } from '../../services/warehouseShipmentService';
import { useLiveRefresh } from '../../composables/useLiveRefresh';
import {
  directorExecutiveState,
  refreshDirectorExecutiveData,
  getAuthoritativeOrders,
  computeOrderFinancials,
  extractDirectorDecisions,
  extractExecutiveInvoices,
  summarizeSpjProject,
} from '../../services/directorExecutiveService';

import {
  Clock,
  CheckCircle2,
  DollarSign,
  Wallet,
  CreditCard,
  ChevronRight,
  FileCheck2,
  ShieldCheck,
  Users,
  ShoppingCart,
  Truck,
} from 'lucide-vue-next';

useLiveRefresh(() => refreshDirectorExecutiveData({ silent: true }), { intervalMs: 15000 });

const orders = computed(() => getAuthoritativeOrders());
const activeOrders = computed(() => orders.value.filter(o => !['Ditolak', 'Dibatalkan'].includes(o.status)));
const activeOrdersCount = computed(() => activeOrders.value.length);

const waitingOrders = computed(() =>
  (store.orders || []).filter(o => o.serverManaged && o.status === 'Menunggu Verifikasi'),
);

const totalOrderValue = computed(() =>
  activeOrders.value.reduce((sum, o) => sum + Number(o.grandTotal || 0), 0),
);

const invoices = computed(() =>
  extractExecutiveInvoices(orders.value, directorExecutiveState.payments),
);

const totalInvoiceValue = computed(() =>
  invoices.value.reduce((sum, i) => sum + Number(i.totalAmount || 0), 0),
);
const totalPaidValue = computed(() =>
  invoices.value.reduce((sum, i) => sum + Number(i.paidAmount || 0), 0),
);
const totalReceivableValue = computed(() =>
  invoices.value.reduce((sum, i) => sum + Number(i.remainingAmount || 0), 0),
);

const paidPercentage = computed(() => {
  const denom = totalInvoiceValue.value || totalOrderValue.value || 0;
  if (!denom) return 0;
  return Math.min(100, Math.round((totalPaidValue.value / denom) * 100));
});

const paidInvoicesCount = computed(() => invoices.value.filter(i => i.status === 'Lunas').length);
const unpaidInvoicesCount = computed(() => invoices.value.filter(i => i.status !== 'Lunas').length);
const overdueInvoicesCount = computed(() => invoices.value.filter(i => i.isOverdue).length);

const draftOrdersCount = computed(() =>
  orders.value.filter(o => ['Draft', 'Diajukan Client'].includes(o.status)).length,
);
const billingStageOrdersCount = computed(() =>
  orders.value.filter(o => ['Siap Invoice', 'Menunggu Pembayaran'].includes(o.status)).length,
);
const settledOrdersCount = computed(() =>
  orders.value.filter(o => ['Lunas', 'Diproses', 'Dikirim', 'Selesai'].includes(o.status)).length,
);

const activePurchasesCount = computed(() =>
  (directorExecutiveState.purchases || []).filter(p => p.status !== 'DIBATALKAN').length,
);

const spjSummaries = computed(() =>
  (directorExecutiveState.spjProjects || []).map(summarizeSpjProject),
);
const spjCompleteCount = computed(() => spjSummaries.value.filter(p => p.isComplete).length);
const spjSuratJalanReadyCount = computed(() => spjSummaries.value.filter(p => p.suratJalanFinal).length);
const spjInProgressCount = computed(() => spjSummaries.value.filter(p => !p.isComplete).length);

const readyOrActiveShipmentsCount = computed(() =>
  Number(warehouseShipmentState.counts?.ready_to_ship || 0) + Number(warehouseShipmentState.counts?.shipped || 0),
);
const arrivedShipmentsCount = computed(() =>
  Number(warehouseShipmentState.counts?.delivered || 0),
);

const catalogSource = computed(() =>
  directorExecutiveState.products.length ? directorExecutiveState.products : (store.products || []),
);
const lowStockCount = computed(() =>
  catalogSource.value.filter(p => Number(p.stock ?? 0) <= Number(p.min_stock ?? p.minStock ?? 0)).length,
);

const recentDecisions = computed(() =>
  extractDirectorDecisions(orders.value).slice(0, 4),
);

function marginSummaryLabel(order) {
  const fin = computeOrderFinancials(order, catalogSource.value);
  return fin.grossMarginPct === null ? 'HPP Belum Diisi' : `${fin.grossMarginPct}% (${fin.marginTone === 'green' ? 'Sehat' : fin.marginTone === 'amber' ? 'Wajar' : 'Rendah'})`;
}

function marginTextClass(order) {
  const tone = computeOrderFinancials(order, catalogSource.value).marginTone;
  if (tone === 'green') return 'text-green-700';
  if (tone === 'amber') return 'text-amber-700';
  if (tone === 'rose') return 'text-rose-700';
  return 'text-slate-500';
}
</script>
