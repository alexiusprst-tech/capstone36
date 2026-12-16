<template>
  <AppLayout>
    <template #header>
      <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
          <h1 class="text-2xl font-semibold text-slate-900 tracking-tight">Dashboard Warehouse &amp; Logistik</h1>
          <p class="text-sm text-slate-500 mt-1">
            Ringkasan ketersediaan stok gudang, antrean keberangkatan armada internal, dan mutasi persediaan terbaru.
          </p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
          <Link
            href="/warehouse/fulfillment?tab=requests"
            class="ui-btn ui-btn-primary"
          >
            <ClipboardList class="w-4 h-4 stroke-[2.2]" />
            <span>Pengajuan Kebutuhan Barang</span>
          </Link>
          <Link
            href="/warehouse/fulfillment?tab=fulfillment"
            class="ui-btn ui-btn-secondary"
          >
            <CheckCircle2 class="w-4 h-4" />
            <span>Antrean Pemenuhan ({{ warehouseShipmentState.queue.length }})</span>
          </Link>
        </div>
      </div>
    </template>

    <!-- 4 NON-OVERLAPPING ACTION KPIS -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 mb-5">
      <KpiCard
        title="Stok Kritis / Habis"
        :value="lowStockProducts.length"
        unit="SKU"
        subtitle="Perlu restock pengadaan segera"
        :icon-component="AlertTriangle"
        icon-variant="rose"
        :trend="lowStockProducts.length > 0 ? 'Perlu Pengadaan' : 'Aman'"
        :trend-positive="lowStockProducts.length === 0"
      />
      <KpiCard
        title="Barang Tersedia"
        :value="availableCount"
        unit="SKU"
        subtitle="Stok aman di gudang utama"
        :icon-component="CheckCircle2"
        icon-variant="green"
      />
      <KpiCard
        title="Siap Dikirim"
        :value="readyShipCount"
        unit="Pesanan"
        :subtitle="awaitingSpjCount > 0 ? `${awaitingSpjCount} pesanan tunggu SPJ` : 'Siap muat armada internal'"
        :icon-component="Clock"
        icon-variant="amber"
      />
      <KpiCard
        title="Dalam Pengiriman"
        :value="shippingCount"
        unit="Armada"
        :subtitle="`${deliveredCount} pengiriman telah diterima`"
        :icon-component="Truck"
        icon-variant="blue"
      />
    </div>

    <div class="dashboard-workspace min-w-0 flex flex-col gap-5">
      <!-- PANEL 1: UNIFIED DISPATCH QUEUE & ACTIVE SHIPMENTS -->
      <section aria-label="Antrean dan Pengiriman Armada" class="ui-panel min-w-0 bg-white rounded-xl border border-slate-200 p-5">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 mb-4 pb-3 border-b border-slate-100">
          <div>
            <h2 class="font-semibold text-slate-900 text-base">Antrean &amp; Pengiriman Armada</h2>
            <p class="text-xs text-slate-500 mt-0.5">Pesanan siap muat serta pergerakan resi surat pengantar armada internal terkini</p>
          </div>
          <div class="flex flex-wrap items-center gap-2">
            <div role="group" aria-label="Filter pengiriman dashboard" class="inline-flex flex-wrap gap-1.5">
              <button
                v-for="tab in shipmentTabs"
                :key="tab.key"
                type="button"
                class="ui-tab"
                :class="{ 'ui-tab-active': activeShipmentTab === tab.key }"
                :aria-pressed="activeShipmentTab === tab.key"
                @click="activeShipmentTab = tab.key"
              >
                {{ tab.label }} ({{ tab.count }})
              </button>
            </div>
            <Link
              href="/warehouse/shipments"
              class="text-xs font-semibold text-alpharo-600 hover:underline inline-flex items-center gap-1 ml-1"
            >
              Kelola Pengiriman <ChevronRight class="w-3.5 h-3.5" />
            </Link>
          </div>
        </div>

        <div class="overflow-x-auto xl:max-h-[24rem] xl:overflow-y-auto overscroll-auto">
          <table class="ui-table-wide ui-table w-full text-left text-[13px] border-collapse">
            <thead>
              <tr class="bg-slate-50/70 border-b border-slate-200 text-slate-600 font-semibold uppercase text-xs tracking-wider">
                <th class="py-2.5 px-4 whitespace-nowrap">Kode / Pesanan</th>
                <th class="py-2.5 px-4">Instansi Tujuan</th>
                <th class="py-2.5 px-4">Barang</th>
                <th class="py-2.5 px-4 whitespace-nowrap">Resi</th>
                <th class="py-2.5 px-4 text-center whitespace-nowrap">Status</th>
                <th class="py-2.5 px-4 text-right whitespace-nowrap">Aksi</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
              <tr v-if="!filteredDashboardShipments.length">
                <td colspan="6" class="py-8 px-4 text-center text-xs text-slate-500">
                  Belum ada antrean atau pengiriman aktif pada kategori ini.
                </td>
              </tr>
              <tr
                v-for="item in filteredDashboardShipments"
                :key="item.rowKey"
                class="hover:bg-slate-50/60 transition-colors"
              >
                <td class="py-3 px-4 whitespace-nowrap">
                  <span class="font-mono font-semibold text-slate-900 block">{{ item.primaryCode }}</span>
                  <span v-if="item.secondaryCode" class="font-mono text-xs text-slate-500 block">{{ item.secondaryCode }}</span>
                </td>
                <td class="py-3 px-4">
                  <span class="font-semibold text-slate-900 block leading-snug">{{ item.customerName }}</span>
                  <span class="text-xs text-slate-500 block truncate max-w-xs">{{ item.projectName }}</span>
                </td>
                <td class="py-3 px-4 text-xs text-slate-700">
                  <span
                    v-for="line in (item.items || []).slice(0, 2)"
                    :key="line.sku"
                    class="block leading-relaxed"
                  >
                    {{ line.name }} ({{ line.qty }} {{ line.unit }})
                  </span>
                  <span v-if="(item.items || []).length > 2" class="text-slate-500">
                    +{{ item.items.length - 2 }} item lainnya
                  </span>
                </td>
                <td class="py-3 px-4 whitespace-nowrap text-xs">
                  <template v-if="item.trackingNumber">
                    <span class="font-mono font-semibold text-alpharo-700 block">{{ item.trackingNumber }}</span>
                    <span class="text-slate-500">{{ item.driverName || item.courierName }}</span>
                  </template>
                  <template v-else>
                    <span class="text-slate-600 font-medium block">{{ item.courierName }}</span>
                    <span class="text-slate-400">{{ item.driverName ? `SJ: ${item.driverName}` : 'Siap dijadwalkan' }}</span>
                  </template>
                </td>
                <td class="py-3 px-4 text-center whitespace-nowrap">
                  <StatusBadge plain :status="item.statusLabel" />
                </td>
                <td class="py-3 px-4 text-right whitespace-nowrap">
                  <Link
                    href="/warehouse/shipments"
                    class="text-xs font-semibold text-alpharo-600 hover:underline"
                  >
                    {{ item.actionLabel }}
                  </Link>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </section>

      <!-- PANEL 2: UNIFIED STOCK MOVEMENTS & LOW STOCK ALERTS -->
      <section aria-label="Mutasi dan Peringatan Stok Gudang" class="ui-panel min-w-0 bg-white rounded-xl border border-slate-200 p-5">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 mb-4 pb-3 border-b border-slate-100">
          <div>
            <h2 class="font-semibold text-slate-900 text-base">Mutasi &amp; Peringatan Stok Gudang</h2>
            <p class="text-xs text-slate-500 mt-0.5">Riwayat keluar-masuk stok fisik serta daftar barang yang mendekati batas minimum</p>
          </div>
          <div class="flex flex-wrap items-center gap-2">
            <div role="group" aria-label="Filter stok dan mutasi" class="inline-flex flex-wrap gap-1.5">
              <button
                type="button"
                :aria-pressed="activeStockTab === 'movements'"
                :class="[
                  'px-3 py-1.5 rounded-lg text-xs font-semibold transition-colors border',
                  activeStockTab === 'movements'
                    ? 'bg-alpharo-50 text-alpharo-700 border-alpharo-200'
                    : 'bg-white text-slate-600 border-slate-200 hover:bg-slate-50',
                ]"
                @click="activeStockTab = 'movements'"
              >
                Mutasi Terbaru ({{ recentMovements.length }})
              </button>
              <button
                type="button"
                :aria-pressed="activeStockTab === 'low_stock'"
                :class="[
                  'px-3 py-1.5 rounded-lg text-xs font-semibold transition-colors border',
                  activeStockTab === 'low_stock'
                    ? 'bg-alpharo-50 text-alpharo-700 border-alpharo-200'
                    : 'bg-white text-slate-600 border-slate-200 hover:bg-slate-50',
                ]"
                @click="activeStockTab = 'low_stock'"
              >
                Stok Kritis ({{ lowStockProducts.length }})
              </button>
            </div>
            <Link
              :href="activeStockTab === 'movements' ? '/warehouse/inventory' : '/warehouse/fulfillment?tab=requests'"
              class="text-xs font-semibold text-alpharo-600 hover:underline inline-flex items-center gap-1 ml-1"
            >
              {{ activeStockTab === 'movements' ? 'Detail Mutasi' : '+ Ajukan Stok' }}
              <ChevronRight class="w-3.5 h-3.5" />
            </Link>
          </div>
        </div>

        <div
          v-if="activeStockTab === 'movements'"
          class="divide-y divide-slate-100 text-xs xl:max-h-80 xl:overflow-y-auto overscroll-auto"
        >
          <div v-if="!recentMovements.length" class="py-6 text-center text-slate-500">
            Belum ada riwayat mutasi stok tercatat.
          </div>
          <div
            v-for="m in recentMovements"
            :key="m.id"
            class="py-3 flex items-start justify-between gap-4"
          >
            <div class="min-w-0 flex-1">
              <span class="font-semibold text-slate-900 block whitespace-normal [overflow-wrap:anywhere] leading-relaxed">{{ m.name }}</span>
              <span class="text-xs text-slate-500 block whitespace-normal [overflow-wrap:anywhere]">{{ m.reference }}</span>
            </div>
            <div class="text-right shrink-0 whitespace-nowrap">
              <span
                :class="[
                  m.delta > 0 ? 'text-green-700 font-semibold' : m.delta < 0 ? 'text-rose-700 font-semibold' : 'text-slate-600 font-semibold',
                  'font-mono text-xs',
                ]"
              >
                {{ m.delta > 0 ? '+' : m.delta < 0 ? '-' : '' }}{{ m.absQty }} {{ m.unit }}
              </span>
              <span class="block text-xs text-slate-500">{{ m.typeLabel }}</span>
            </div>
          </div>
        </div>

        <div
          v-else
          class="divide-y divide-slate-100 text-xs xl:max-h-80 xl:overflow-y-auto overscroll-auto"
        >
          <div v-if="lowStockProducts.length === 0" class="py-6 text-center text-slate-500">
            Semua stok berada pada level aman.
          </div>
          <div
            v-for="p in lowStockProducts"
            :key="p.sku"
            class="py-3 flex items-start justify-between gap-4"
          >
            <div class="min-w-0 flex-1">
              <span class="font-semibold text-slate-900 block">{{ p.name }}</span>
              <span class="font-mono text-xs text-slate-500">{{ p.sku }} &bull; Min: {{ p.minStock }} {{ p.unit }}</span>
            </div>
            <div class="shrink-0 text-right whitespace-nowrap">
              <span :class="[p.stock === 0 ? 'text-rose-600' : 'text-amber-700', 'font-semibold font-mono text-xs block']">
                {{ p.stock }} {{ p.unit }}
              </span>
              <StatusBadge plain :status="p.status" />
            </div>
          </div>
        </div>
      </section>

      <!-- PANEL 3: DIVISION ACTIVITY LOG -->
      <ActivityLogCard class="dashboard-activity" />
    </div>
  </AppLayout>
</template>

<script setup>
import { ref, computed } from 'vue';
import AppLayout from '../../components/layout/AppLayout.vue';
import KpiCard from '../../components/common/KpiCard.vue';
import ActivityLogCard from '../../components/common/ActivityLogCard.vue';
import StatusBadge from '../../components/common/StatusBadge.vue';
import { store } from '../../stores/mockData';
import { useLiveRefresh } from '../../composables/useLiveRefresh';
import {
  DEFAULT_COURIER_NAME,
  warehouseShipmentService,
  warehouseShipmentState,
} from '../../services/warehouseShipmentService';
import {
  CheckCircle2,
  ChevronRight,
  AlertTriangle,
  Clock,
  Truck,
  ClipboardList,
} from 'lucide-vue-next';

const recentMovements = ref([]);
const activeShipmentTab = ref('all');
const activeStockTab = ref('movements');

async function loadDashboardData() {
  const [, movements] = await Promise.all([
    warehouseShipmentService.fetchShipments(),
    warehouseShipmentService.fetchRecentMovements(6),
    warehouseShipmentService.syncCatalogProducts(),
  ]);
  recentMovements.value = movements;
}

useLiveRefresh(loadDashboardData);

const availableCount = computed(() => store.products.filter((p) => p.status === 'Tersedia').length);
const readyShipCount = computed(() => warehouseShipmentState.counts.ready_to_ship);
const awaitingSpjCount = computed(() => warehouseShipmentState.counts.awaiting_spj);
const shippingCount = computed(() => warehouseShipmentState.counts.shipped);
const deliveredCount = computed(() => warehouseShipmentState.counts.delivered);

const lowStockProducts = computed(() =>
  store.products.filter((p) => Number(p.stock) <= Number(p.minStock))
);

const allDashboardShipmentRows = computed(() => {
  const queueRows = warehouseShipmentState.queue.map((q) => {
    const canShip = q.spj_ready && q.stock_ready;
    return {
      rowKey: `q-${q.order_number}`,
      group: 'queue',
      primaryCode: q.order_number,
      secondaryCode: q.invoice_number,
      customerName: q.customer_name,
      projectName: q.project_name,
      items: q.items || [],
      courierName: q.default_courier_name || DEFAULT_COURIER_NAME,
      driverName: q.default_driver_name || '',
      trackingNumber: '',
      statusLabel: canShip ? 'Siap Dikirim' : 'Menunggu SPJ',
      actionLabel: canShip ? 'Proses Kirim' : 'Detail',
    };
  });

  const activeShipRows = warehouseShipmentState.shipments.slice(0, 8).map((s) => ({
    rowKey: `s-${s.shipment_number}`,
    group: 'shipped',
    primaryCode: s.shipment_number,
    secondaryCode: s.order_number,
    customerName: s.customer_name,
    projectName: s.project_name,
    items: s.items || [],
    courierName: s.courier_name || DEFAULT_COURIER_NAME,
    driverName: s.driver_name || '',
    trackingNumber: s.tracking_number || '',
    statusLabel: s.status === 'Dikirim'
      ? 'Sedang Dikirim'
      : s.status === 'Tiba di Lokasi'
        ? 'Tiba di Lokasi'
        : 'Selesai',
    actionLabel: 'Detail',
  }));

  return [...queueRows, ...activeShipRows];
});

const shipmentTabs = computed(() => [
  { key: 'all', label: 'Semua', count: allDashboardShipmentRows.value.length },
  { key: 'queue', label: 'Antrean Kirim', count: warehouseShipmentState.queue.length },
  { key: 'shipped', label: 'Terkirim', count: Math.min(warehouseShipmentState.shipments.length, 8) },
]);

const filteredDashboardShipments = computed(() => {
  if (activeShipmentTab.value === 'all') return allDashboardShipmentRows.value;
  return allDashboardShipmentRows.value.filter((row) => row.group === activeShipmentTab.value);
});
</script>
