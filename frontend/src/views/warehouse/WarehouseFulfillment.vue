<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import { CheckCircle2, RefreshCw, ShoppingBag } from 'lucide-vue-next';
import AppLayout from '../../components/layout/AppLayout.vue';
import MaterialRequestsPanel from '../../components/common/MaterialRequestsPanel.vue';
import ProcurementPurchasesPanel from '../../components/common/ProcurementPurchasesPanel.vue';
import { useRoute, useRouter } from '../../navigation';
import { orderWorkflow, orderError } from '../../services/orderWorkflow';
import { store, storeActions } from '../../stores/mockData';
import { useToast } from '../../services/toast';

const route = useRoute(), router = useRouter(), toast = useToast();
const activeTab = computed(() => ['requests', 'inbound', 'fulfillment'].includes(route.query.tab) ? route.query.tab : 'requests');
const tabCounts = computed(() => {
  const requests = (store.warehouseRequests || []).filter(
    (r) => ['MENUNGGU_FINANCE', 'Draft', 'Menunggu Verifikasi'].includes(r.status),
  ).length;
  const inbound = (store.purchases || []).filter(
    (p) => ['Dikirim ke Gudang CV', 'Barang Pengganti Dikirim'].includes(p.supplier_status)
      && p.status !== 'DITERIMA_GUDANG' && p.status !== 'DIBATALKAN',
  ).length;
  const orderSource = orders.value.length ? orders.value : (store.orders || []);
  const fulfillment = orderSource.filter(
    (o) => o.serverManaged && o.status === 'Draft' && o.warehouseRequestedAt && !o.warehouseApprovedAt,
  ).length;
  return { requests, inbound, fulfillment };
});
const tabs = computed(() => [
  { key: 'requests', label: 'Pengajuan Kebutuhan', count: tabCounts.value.requests },
  { key: 'inbound', label: 'Penerimaan Barang Supplier', count: tabCounts.value.inbound },
  { key: 'fulfillment', label: 'Kesiapan Stok Pesanan', count: tabCounts.value.fulfillment },
]);
const orders = ref([]), loading = ref(false), refreshing = ref(false), hasLoadedOrders = ref(false), error = ref('');
const approvingOrder = ref('');
const prefillOrder = ref(null);
let inFlight = null;

const sortedOrders = computed(() =>
  orders.value.slice().sort((a, b) => {
    const priority = order => (order.status === 'Draft' && order.warehouseRequestedAt && !order.warehouseApprovedAt ? 0 : order.status === 'Draft' ? 1 : 2);
    return priority(a) - priority(b);
  }),
);

const unrequestedShortages = order =>
  (order.stockReadiness?.items || []).filter(item => Number(item.unrequestedShortage ?? item.shortage ?? 0) > 0);

async function loadOrders() {
  if (inFlight) return inFlight;
  loading.value = !orders.value.length;
  refreshing.value = true;
  inFlight = (async () => {
    try {
      orders.value = await orderWorkflow.list();
      hasLoadedOrders.value = true;
      error.value = '';
    } catch (cause) {
      error.value = orderError(cause);
    } finally {
      loading.value = false;
      refreshing.value = false;
      inFlight = null;
    }
  })();
  return inFlight;
}

function refresh() {
  void loadOrders();
}

function switchTab(tab) {
  router.replace({ query: { ...route.query, tab } });
}

function startAutoProcurement(order) {
  const shortages = unrequestedShortages(order);
  if (!shortages.length) {
    toast.info('Seluruh kekurangan stok untuk pesanan ini sudah diajukan pengadaannya.');
    return;
  }
  prefillOrder.value = {
    sales_order_id: order.serverId,
    order_number: order.orderNumber,
    project_name: order.projectName || '',
    purpose: `Pemenuhan kekurangan stok pesanan ${order.orderNumber}${order.projectName ? ` — ${order.projectName}` : ''}`,
    items: shortages.map(item => ({
      sku: item.sku,
      name: item.name || item.sku,
      unit: item.unit || 'UNIT',
      shortage: Number(item.unrequestedShortage ?? item.shortage ?? 0),
    })),
  };
  switchTab('requests');
}

async function approveStockReady(order) {
  if (approvingOrder.value) return;
  approvingOrder.value = order.orderNumber;
  try {
    const updated = await storeActions.approveWarehouseStock(order);
    const idx = orders.value.findIndex(item => item.orderNumber === updated.orderNumber);
    if (idx !== -1) orders.value.splice(idx, 1, updated);
    toast.success(`Stok pesanan ${updated.orderNumber} telah di-ACC. Marketing kini dapat mengajukan pesanan ke Direktur.`);
  } catch (cause) {
    toast.error(orderError(cause));
  } finally {
    approvingOrder.value = '';
  }
}

onMounted(() => {
  if (activeTab.value === 'fulfillment') void loadOrders();
});

watch(activeTab, tab => {
  if (tab === 'fulfillment') void loadOrders();
});
</script>
<template>
  <AppLayout>
    <template #header>
      <div>
        <h1 class="text-2xl font-semibold text-slate-900">Pengadaan &amp; Penerimaan Logistik</h1>
        <p class="mt-1 text-sm text-slate-600">Kebutuhan pesanan, pengadaan supplier otomatis, pemeriksaan fisik, dan ACC kesiapan stok.</p>
      </div>
    </template>
    <div class="space-y-5">
      <div class="flex flex-wrap items-center gap-x-2 gap-y-2.5" role="group" aria-label="Alur pengadaan">
        <button
          v-for="tab in tabs"
          :key="tab.key"
          type="button"
          :aria-pressed="activeTab === tab.key"
          class="ui-tab"
          :class="{ 'ui-tab-active': activeTab === tab.key }"
          @click="switchTab(tab.key)"
        >
          <span>{{ tab.label }}</span>
          <span class="ui-count">{{ tab.count }}</span>
        </button>
      </div>
      <MaterialRequestsPanel
        v-if="activeTab === 'requests'"
        :prefill-order="prefillOrder"
        @clear-prefill="prefillOrder = null"
      />
      <ProcurementPurchasesPanel v-else-if="activeTab === 'inbound'" mode="warehouse" />
      <section v-else class="space-y-4">
        <div class="flex flex-wrap items-start justify-between gap-3">
          <div>
            <h2 class="text-base font-semibold text-slate-900">Kesiapan Stok Pesanan</h2>
            <p class="mt-1 text-xs text-slate-500">Pesanan dari Marketing yang stoknya kurang dapat langsung dibuatkan pengadaan otomatis sesuai jumlah kekurangan. Setelah stok lengkap, klik ACC Stok Siap agar Marketing dapat mengajukan ke Direktur.</p>
          </div>
          <button type="button" :disabled="loading || refreshing" class="ui-btn ui-btn-secondary disabled:opacity-50" @click="refresh">
            <RefreshCw :class="['h-4 w-4', refreshing ? 'animate-spin' : '']" />
            <span>Muat Ulang</span>
          </button>
        </div>
        <p v-if="error" role="alert" class="rounded-lg border border-rose-200 bg-rose-50 p-3 text-sm text-rose-800">{{ error }}</p>
        <p v-if="loading" role="status" class="text-sm text-slate-600">Memuat pesanan…</p>
        <p v-else-if="!sortedOrders.length" class="ui-empty-state rounded-xl border border-dashed border-slate-300 bg-white p-8 text-center text-sm text-slate-600">Belum ada pesanan tersimpan.</p>
        <article
          v-for="order in sortedOrders"
          v-else
          :key="order.orderNumber"
          class="space-y-3 rounded-xl border bg-white p-5"
          :class="order.status === 'Draft' && order.warehouseRequestedAt && !order.warehouseApprovedAt ? 'border-amber-300' : 'border-slate-200'"
        >
          <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
              <div class="flex flex-wrap items-center gap-2">
                <h3 class="text-sm font-semibold text-slate-900">{{ order.orderNumber }} · {{ order.projectName }}</h3>
                <span
                  v-if="order.status === 'Draft' && order.warehouseRequestedAt && !order.warehouseApprovedAt"
                  class="inline-flex items-center px-2 py-0.5 rounded-md text-xs font-semibold bg-amber-50 text-amber-800 border border-amber-200"
                >
                  Diajukan Marketing · Menunggu ACC WH
                </span>
                <span
                  v-else-if="order.warehouseApprovedAt"
                  class="inline-flex items-center px-2 py-0.5 rounded-md text-xs font-semibold bg-green-50 text-green-700 border border-green-200"
                >
                  Stok Di-ACC Warehouse
                </span>
              </div>
              <p class="mt-1 text-xs text-slate-600">
                {{ order.clientName }} · {{ order.status }} ·
                {{ order.stockReadiness?.status === 'Siap Diajukan' ? 'Stok terpenuhi penuh' : 'Kebutuhan stok belum terpenuhi' }}
              </p>
            </div>

            <div v-if="order.status === 'Draft'" class="flex flex-wrap items-center gap-2">
              <button
                v-if="unrequestedShortages(order).length > 0"
                type="button"
                class="ui-btn ui-btn-secondary ui-btn-sm"
                @click="startAutoProcurement(order)"
              >
                <ShoppingBag class="h-3.5 w-3.5" />
                <span>Ajukan Pengadaan (Otomatis)</span>
              </button>
              <button
                v-if="order.warehouseRequestedAt && !order.warehouseApprovedAt"
                type="button"
                class="ui-btn ui-btn-primary ui-btn-sm disabled:opacity-50"
                :disabled="order.stockReadiness?.status !== 'Siap Diajukan' || approvingOrder === order.orderNumber"
                :title="order.stockReadiness?.status === 'Siap Diajukan' ? 'Setujui kesiapan stok agar Marketing dapat melanjutkan ke Approval Direktur' : 'Lengkapi seluruh kekurangan stok terlebih dahulu sebelum ACC'"
                @click="approveStockReady(order)"
              >
                <CheckCircle2 class="h-3.5 w-3.5" />
                <span>{{ approvingOrder === order.orderNumber ? 'Memproses...' : 'ACC Stok Siap' }}</span>
              </button>
            </div>
          </div>

          <div class="overflow-x-auto">
            <table class="ui-table w-full text-left text-sm">
              <thead>
                <tr class="border-b text-slate-600 text-xs">
                  <th class="p-2">Barang</th>
                  <th class="p-2 text-right">Kebutuhan</th>
                  <th class="p-2 text-right">Dialokasikan</th>
                  <th class="p-2 text-right">Kekurangan</th>
                  <th class="p-2 text-right">Dalam Pengadaan</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="(item, index) in order.stockReadiness?.items || []" :key="`${item.sku}-${index}`" class="border-b border-slate-100">
                  <td class="p-2">
                    <span class="font-medium text-slate-800">{{ item.name || item.sku }}</span>
                    <span class="block text-xs font-mono text-slate-500">{{ item.sku }} · {{ item.unit }}</span>
                  </td>
                  <td class="p-2 text-right tabular-nums">{{ item.required ?? item.qty }}</td>
                  <td class="p-2 text-right tabular-nums">{{ item.allocated ?? item.allocatedQty }}</td>
                  <td class="p-2 text-right tabular-nums font-semibold" :class="Number(item.shortage) > 0 ? 'text-rose-700' : 'text-green-700'">
                    {{ item.shortage }}
                  </td>
                  <td class="p-2 text-right tabular-nums text-slate-600">{{ item.pendingProcurementQty ?? 0 }}</td>
                </tr>
              </tbody>
            </table>
          </div>
        </article>
      </section>
    </div>
  </AppLayout>
</template>
