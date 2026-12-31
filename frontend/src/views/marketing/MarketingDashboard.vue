<template>
  <AppLayout>
    <template #header>
      <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
          <h1 class="text-2xl font-semibold text-slate-900 tracking-tight">Dashboard Marketing</h1>
          <p class="text-sm text-slate-500 mt-1">
            Pantau akuisisi client, status pipeline order, dan persetujuan verifikasi Direktur.
          </p>
        </div>
      </div>
    </template>

    <!-- BANNER: PENGAJUAN MASUK DARI CLIENT -->
    <div
      v-if="pendingClientOrders > 0"
      class="bg-white border border-slate-200 rounded-xl p-4 mb-5 flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4"
    >
      <div class="flex items-start gap-3">
        <Inbox class="w-5 h-5 text-alpharo-600 shrink-0 mt-0.5" />
        <div>
          <div class="flex items-center flex-wrap gap-2">
            <h2 class="text-sm font-semibold text-slate-900">
              Terdapat {{ pendingClientOrders }} Pengajuan Kebutuhan Baru dari Rekanan Client
            </h2>
            <span class="px-2 py-0.5 rounded-md text-xs font-semibold bg-white text-amber-700 border border-slate-200">
              Perlu Verifikasi
            </span>
          </div>
          <p class="text-xs text-slate-600 mt-0.5">
            Instansi sekolah/rekanan telah mengajukan daftar kebutuhan sarana. Tinjau spesifikasi barang, ketersediaan stok, dan konfirmasi penerimaan untuk diteruskan ke Direktur.
          </p>
        </div>
      </div>
      <Link
        href="/marketing/orders?filter=diajukan"
        class="ui-btn ui-btn-primary shrink-0"
      >
        <span>Tinjau & Terima Pengajuan</span>
        <ChevronRight class="w-4 h-4" />
      </Link>
    </div>

    <!-- KPI CARDS GRID -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 mb-5">
      <KpiCard
        title="Pengajuan Client"
        :unavailable="Boolean(orderSync.error)"
        :value="pendingClientOrders"
        unit="Pesanan"
        :icon-component="Inbox"
        icon-variant="blue"
        subtitle="Menunggu tinjauan Marketing"
      />
      <KpiCard
        title="Menunggu Verifikasi"
        :unavailable="Boolean(orderSync.error)"
        :value="waitingVerification"
        unit="Pesanan"
        :icon-component="Clock"
        icon-variant="amber"
        subtitle="Menunggu persetujuan Direktur"
      />
      <KpiCard
        title="Siap Invoice"
        :unavailable="Boolean(orderSync.error)"
        :value="approvedOrders"
        unit="Pesanan"
        :icon-component="CheckCircle2"
        icon-variant="green"
        :subtitle="`${inProcessOrders} diproses & ${completedOrders} selesai`"
      />
      <KpiCard
        title="Client Aktif"
        :value="activeClients"
        unit="Instansi"
        :icon-component="Users"
        icon-variant="slate"
        :subtitle="`Dari ${totalClients} entitas terdaftar`"
      />
    </div>

    <!-- MAIN DASHBOARD CONTENT -->
    <div class="dashboard-workspace min-w-0 flex flex-col gap-5">
      <div class="ui-panel bg-white rounded-xl border border-slate-200 p-5">
          <div class="flex items-center justify-between mb-4 pb-3 border-b border-slate-100">
            <div>
              <h2 class="font-semibold text-slate-900 text-base">Order Terbaru</h2>
              <p class="text-xs text-slate-500 mt-0.5">Daftar transaksi order terkini yang diajukan</p>
            </div>
            <Link
              href="/marketing/orders"
              class="text-xs font-semibold text-alpharo-600 hover:underline flex items-center gap-1"
            >
              Lihat Semua Order <ChevronRight class="w-3.5 h-3.5" />
            </Link>
          </div>

          <div class="overflow-x-auto xl:max-h-[26rem] xl:overflow-y-auto overscroll-auto">
            <table class="ui-table-wide ui-table w-full text-left text-[13px] border-collapse">
              <thead>
                <tr class="bg-slate-50/70 border-b border-slate-200 text-slate-600 font-semibold uppercase text-xs tracking-wider">
                  <th class="py-2.5 px-4 whitespace-nowrap">Nomor Order</th>
                  <th class="py-2.5 px-4">Instansi & Proyek</th>
                  <th class="py-2.5 px-4 whitespace-nowrap">Tanggal</th>
                  <th class="py-2.5 px-4 text-right whitespace-nowrap">Nilai Order</th>
                  <th class="py-2.5 px-4 text-center whitespace-nowrap">Status</th>
                  <th class="py-2.5 px-4 text-center whitespace-nowrap">Aksi</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-slate-100">
                <tr
                  v-for="order in recentOrders"
                  :key="order.id"
                  :class="[
                    isClientPortalPending(order) ? 'bg-alpharo-50/30 hover:bg-alpharo-50/60' : 'hover:bg-slate-50/60',
                    'transition-colors'
                  ]"
                >
                  <td class="py-3 px-4 font-semibold text-slate-900 font-mono whitespace-nowrap">
                    {{ order.orderNumber }}
                  </td>
                  <td class="py-3 px-4">
                    <div class="font-semibold text-slate-900 leading-snug">{{ order.clientName }}</div>
                    <div class="text-xs text-slate-500 truncate max-w-xs sm:max-w-sm mt-0.5" :title="order.projectName">
                      {{ order.projectName }}
                    </div>
                  </td>
                  <td class="py-3 px-4 text-slate-600 whitespace-nowrap">
                    {{ order.date }}
                  </td>
                  <td class="py-3 px-4 text-right font-semibold font-mono tabular-nums text-slate-900 whitespace-nowrap">
                    Rp {{ (order.grandTotal || 0).toLocaleString('id-ID') }}
                  </td>
                  <td class="py-3 px-4 text-center whitespace-nowrap">
                    <StatusBadge :status="order.status" />
                  </td>
                  <td class="py-3 px-4 text-center whitespace-nowrap">
                    <Link
                      v-if="isClientPortalPending(order)"
                      href="/marketing/orders?filter=diajukan"
                      class="ui-btn ui-btn-primary ui-btn-sm"
                    >
                      Tinjau & Terima
                    </Link>
                    <button
                      v-else
                      type="button"
                      class="ui-btn ui-btn-tonal ui-btn-sm"
                      @click="viewOrderDetail(order)"
                    >
                      Detail
                    </button>
                  </td>
                </tr>
                <tr v-if="recentOrders.length === 0">
                  <td colspan="6" class="py-8 text-center text-slate-500 text-xs"><div class="ui-empty-state">
                    Belum ada transaksi order terbaru.
                  </div></td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>

      <div class="ui-panel bg-white rounded-xl border border-slate-200 p-5">
          <div class="flex items-center justify-between mb-4 pb-3 border-b border-slate-100">
            <h2 class="font-semibold text-slate-900 text-base flex items-center gap-2">
              <Bell class="w-4 h-4 text-alpharo-600" />
              Notifikasi Pemasaran
            </h2>
            <span class="text-xs text-slate-500">
              {{ marketingNotifications.length }} Pesan
            </span>
          </div>

          <div class="divide-y divide-slate-100 max-h-[460px] overflow-y-auto">
            <div
              v-for="notif in marketingNotifications"
              :key="notif.id"
              class="py-3 flex items-start gap-3"
              :class="notif.isRead ? 'text-slate-500' : 'text-slate-800'"
            >
              <div
                class="w-2 h-2 rounded-full mt-1.5 shrink-0"
                :class="notif.isRead ? 'bg-slate-300' : 'bg-alpharo-600'"
              ></div>
              <div class="flex-1 min-w-0">
                <div class="flex items-center justify-between gap-2">
                  <h3 class="font-semibold text-[13px] text-slate-800 whitespace-normal [overflow-wrap:anywhere]">{{ notif.title }}</h3>
                  <span class="text-xs text-slate-600 shrink-0">{{ notif.time }}</span>
                </div>
                <p class="text-[13px] text-slate-600 mt-1 leading-relaxed whitespace-normal [overflow-wrap:anywhere]">{{ notif.message }}</p>
                <Link
                  v-if="notif.link"
                  :href="notif.link"
                  class="text-xs font-semibold text-alpharo-600 hover:underline mt-1 inline-block"
                >
                  Buka &rarr;
                </Link>
              </div>
            </div>

            <div v-if="marketingNotifications.length === 0" class="py-8 text-center text-slate-500 text-xs">
              Tidak ada notifikasi baru.
            </div>
          </div>
        </div>

      <ActivityLogCard class="dashboard-activity" />
    </div>

    <!-- ORDER DETAIL DRAWER -->
    <Drawer
      v-model="drawerOpen"
      :title="`Rincian Order: ${selectedOrder?.orderNumber || ''}`"
      :subtitle="selectedOrder?.clientName || ''"
      size="lg"
    >
      <div v-if="selectedOrder" class="space-y-5 text-[13px]">
        <div
          v-if="isClientPortalPending(selectedOrder)"
          class="pb-4 border-b border-slate-200 flex flex-col sm:flex-row items-start sm:items-center justify-between gap-3"
        >
          <div>
            <span class="font-semibold text-slate-900 text-[13px] block">Pengajuan Baru Rekanan Client</span>
            <span class="text-xs text-slate-600 block mt-0.5">
              Pesanan ini diajukan mandiri dan menunggu verifikasi & konfirmasi penerimaan oleh Marketing.
            </span>
          </div>
          <Link
            href="/marketing/orders?filter=diajukan"
            class="ui-btn ui-btn-primary ui-btn-sm shrink-0"
          >
            <span>Tinjau & Terima di Kelola Order</span>
            <ChevronRight class="w-3.5 h-3.5" />
          </Link>
        </div>

        <div class="flex items-center justify-between pb-4 border-b border-slate-200">
          <div>
            <span class="text-xs text-slate-500 block">Status Order</span>
            <div class="mt-1"><StatusBadge :status="selectedOrder.status" /></div>
          </div>
          <div class="text-right">
            <span class="text-xs text-slate-500 block">Total Nilai</span>
            <div class="text-base font-semibold font-mono tabular-nums text-slate-900 mt-1">
              Rp {{ (selectedOrder.grandTotal || 0).toLocaleString('id-ID') }}
            </div>
          </div>
        </div>

        <div>
          <h3 class="text-sm font-semibold text-slate-800 mb-2">Item Barang / Jasa</h3>
          <div class="border-y border-slate-200 overflow-x-auto">
            <table class="ui-table w-full text-[13px] text-left">
              <thead class="bg-slate-50 border-b border-slate-200 font-semibold text-slate-600">
                <tr>
                  <th class="p-2.5">Barang / Jasa</th>
                  <th class="p-2.5 text-center">Qty</th>
                  <th class="p-2.5 text-right">Harga</th>
                  <th class="p-2.5 text-right">Total</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-slate-100">
                <tr v-for="it in selectedOrder.items" :key="it.sku">
                  <td class="p-2.5">
                    <span class="font-medium text-slate-800">{{ it.name }}</span>
                    <span class="block text-xs font-mono text-slate-500">{{ it.sku }}</span>
                  </td>
                  <td class="p-2.5 text-center">{{ it.qty }} {{ it.unit }}</td>
                  <td class="p-2.5 text-right tabular-nums">Rp {{ (it.price || 0).toLocaleString('id-ID') }}</td>
                  <td class="p-2.5 text-right font-semibold tabular-nums">Rp {{ (it.total || ((it.qty || 0) * (it.price || 0))).toLocaleString('id-ID') }}</td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>

        <DocumentChecklist :documents="selectedOrder.documents" />

        <div>
          <h3 class="text-sm font-semibold text-slate-800 mb-3">Timeline Proses</h3>
          <Timeline :timeline="selectedOrder.timeline" />
        </div>
      </div>
    </Drawer>
  </AppLayout>
</template>

<script setup>
import { ref, computed, onMounted } from 'vue';
import AppLayout from '../../components/layout/AppLayout.vue';
import KpiCard from '../../components/common/KpiCard.vue';
import ActivityLogCard from '../../components/common/ActivityLogCard.vue';
import StatusBadge from '../../components/common/StatusBadge.vue';
import Drawer from '../../components/common/Drawer.vue';
import Timeline from '../../components/common/Timeline.vue';
import DocumentChecklist from '../../components/common/DocumentChecklist.vue';
import { store, storeActions, orderSync } from '../../stores/mockData';

import {
  Users,
  Clock,
  CheckCircle2,
  ChevronRight,
  Bell,
  Inbox,
} from 'lucide-vue-next';

const drawerOpen = ref(false);
const selectedOrder = ref(null);

const isClientPortalPending = (order) => Boolean(
  order && (
    order.status === 'Diajukan Client'
    || (order.status === 'Draft' && order.source === 'public_portal' && !order.stockReservedByMarketing)
  )
);

onMounted(() => {
  storeActions.loadClients();
  storeActions.loadOrders();
});

const totalClients = computed(() => store.clients.length);
const activeClients = computed(() => store.clients.filter((c) => !c.status || c.status === 'Aktif' || c.is_active !== false).length);
const pendingClientOrders = computed(() => store.orders.filter((o) => isClientPortalPending(o)).length);
const waitingVerification = computed(() => store.orders.filter((o) => o.status === 'Menunggu Verifikasi').length);
const approvedOrders = computed(() => store.orders.filter((o) => o.status === 'Siap Invoice').length);
const inProcessOrders = computed(() => store.orders.filter((o) => ['Menunggu Pembayaran', 'Lunas', 'Dikirim', 'Diproses'].includes(o.status)).length);
const completedOrders = computed(() => store.orders.filter((o) => o.status === 'Selesai').length);

const recentOrders = computed(() => store.orders.slice(0, 5));

const marketingNotifications = computed(() => {
  return store.notifications.filter((n) => n.role === 'MARKETING' || n.role === 'ALL');
});

const viewOrderDetail = (order) => {
  selectedOrder.value = order;
  drawerOpen.value = true;
};
</script>
