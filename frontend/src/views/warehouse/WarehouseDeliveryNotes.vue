<template>
  <AppLayout>
    <template #header>
      <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
          <h1 class="text-2xl font-semibold text-slate-900 tracking-tight">Surat Jalan Gudang</h1>
          <p class="text-sm text-slate-500 mt-1">
            Daftar berkas Surat Jalan resmi dari SPJ proyek yang siap dimuat atau telah diberangkatkan armada.
          </p>
        </div>
        <Link href="/warehouse/shipments" class="ui-btn ui-btn-primary">
          <Truck class="w-4 h-4" />
          <span>Buka Pengiriman Armada</span>
        </Link>
      </div>
    </template>

    <div class="ui-panel bg-white rounded-xl border border-slate-200/90 shadow-xs overflow-hidden">
      <div class="px-4 py-3 bg-slate-50/70 border-b border-slate-200 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <div class="flex flex-wrap items-center gap-2">
          <h2 class="text-sm font-semibold text-slate-900">Daftar Surat Jalan Aktif</h2>
          <span class="ui-count">{{ filteredDeliveryNoteRows.length }}</span>
          <button
            v-if="searchQuery.trim()"
            type="button"
            class="ml-1 text-xs font-medium text-alpharo-600 hover:text-alpharo-700 hover:underline cursor-pointer"
            @click="searchQuery = ''"
          >
            Reset filter
          </button>
        </div>

        <div class="relative w-full sm:w-72 lg:w-80 shrink-0">
          <Search class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" />
          <input
            v-model="searchQuery"
            type="text"
            aria-label="Cari surat jalan berdasarkan pesanan, instansi, atau resi"
            placeholder="Cari no. pesanan, instansi, resi..."
            class="w-full min-h-[36px] pl-9 pr-8 py-1.5 text-[13px] rounded-lg border border-slate-300 bg-white focus:outline-hidden focus:ring-2 focus:ring-alpharo-600/20 focus:border-alpharo-600"
          />
          <button
            v-if="searchQuery"
            type="button"
            aria-label="Hapus pencarian surat jalan"
            class="ui-icon-btn ui-btn-ghost absolute right-0.5 top-1/2 -translate-y-1/2"
            @click="searchQuery = ''"
          >
            <X class="w-3.5 h-3.5" />
          </button>
        </div>
      </div>

      <div class="overflow-x-auto">
        <table class="ui-table-wide ui-table w-full text-left text-xs border-collapse">
          <thead>
            <tr class="bg-slate-50/50 border-b border-slate-200 text-slate-600 font-semibold uppercase text-xs">
              <th class="py-3 px-4">No. Pesanan</th>
              <th class="py-3 px-4">Instansi Penerima</th>
              <th class="py-3 px-4">Alamat Tujuan</th>
              <th class="py-3 px-4">Pengemudi / Resi</th>
              <th class="py-3 px-4 text-center">Status Gudang</th>
              <th class="py-3 px-4 text-right">Aksi</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-100">
            <tr v-if="!filteredDeliveryNoteRows.length">
              <td colspan="6" class="py-10 px-4 text-center text-slate-500">
                {{ deliveryNoteRows.length ? 'Tidak ada Surat Jalan yang cocok dengan pencarian.' : 'Belum ada Surat Jalan siap cetak. Surat Jalan muncul setelah Administrasi menyelesaikan berkas pra-kirim.' }}
              </td>
            </tr>
            <tr v-for="row in filteredDeliveryNoteRows" :key="row.rowKey" class="hover:bg-slate-50/70 transition-colors">
              <td class="py-3.5 px-4 font-mono font-semibold text-slate-900">{{ row.order_number }}</td>
              <td class="py-3.5 px-4 font-semibold text-slate-800">{{ row.customer_name }}</td>
              <td class="py-3.5 px-4 text-slate-600 max-w-xs truncate">{{ row.destination_address }}</td>
              <td class="py-3.5 px-4 text-slate-600">
                <template v-if="row.tracking_number">
                  <span class="font-mono text-slate-800 block">{{ row.tracking_number }}</span>
                  <span class="text-slate-500">{{ row.driver_name || row.courier_name }}</span>
                </template>
                <span v-else class="text-slate-400">Menunggu jadwal keberangkatan</span>
              </td>
              <td class="py-3.5 px-4 text-center">
                <StatusBadge :status="row.warehouseStatusLabel" />
              </td>
              <td class="py-3.5 px-4 text-right whitespace-nowrap">
                <div class="inline-flex items-center justify-end gap-1.5">
                  <button
                    v-if="row.spj_project_id"
                    type="button"
                    :disabled="downloadingOrder === row.order_number"
                    class="ui-btn ui-btn-secondary ui-btn-sm"
                    @click="downloadPdf(row)"
                  >
                    <FileDown class="w-3.5 h-3.5" />
                    <span>{{ downloadingOrder === row.order_number ? 'Mengunduh...' : 'Unduh PDF' }}</span>
                  </button>
                  <button
                    type="button"
                    class="ui-btn ui-btn-secondary ui-btn-sm"
                    @click="openInspect(row)"
                  >
                    Detail Muatan
                  </button>
                </div>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>

    <Modal
      v-model="modalOpen"
      :title="`Rincian Muatan Surat Jalan: ${selectedRow?.order_number || ''}`"
      :subtitle="selectedRow?.customer_name || ''"
      size="md"
    >
      <div v-if="selectedRow" class="space-y-4 text-xs">
        <div class="pb-3 border-b border-slate-200 space-y-1.5">
          <div class="flex justify-between gap-4">
            <span class="text-slate-500">Pekerjaan:</span>
            <span class="font-semibold text-slate-900 text-right">{{ selectedRow.project_name }}</span>
          </div>
          <div class="flex justify-between gap-4">
            <span class="text-slate-500">Alamat Tujuan:</span>
            <span class="font-medium text-slate-800 text-right">{{ selectedRow.destination_address }}</span>
          </div>
        </div>

        <div>
          <h3 class="mb-2 font-semibold text-slate-700">Item Muatan Fisik</h3>
          <div class="border-y border-slate-200 divide-y divide-slate-100">
            <div v-for="it in selectedRow.items" :key="it.sku" class="py-2.5 flex justify-between">
              <span>{{ it.name }}</span>
              <span class="font-mono font-semibold">{{ it.qty }} {{ it.unit }}</span>
            </div>
          </div>
        </div>
      </div>
    </Modal>
  </AppLayout>
</template>

<script setup>
import { ref, computed } from 'vue';
import AppLayout from '../../components/layout/AppLayout.vue';
import StatusBadge from '../../components/common/StatusBadge.vue';
import Modal from '../../components/common/Modal.vue';
import { useLiveRefresh } from '../../composables/useLiveRefresh';
import { useToast } from '../../services/toast';
import {
  warehouseShipmentService,
  warehouseShipmentState,
  extractShipmentErrorMessage,
} from '../../services/warehouseShipmentService';
import { FileDown, Search, Truck, X } from 'lucide-vue-next';

const toast = useToast();
const modalOpen = ref(false);
const selectedRow = ref(null);
const downloadingOrder = ref('');
const searchQuery = ref('');

useLiveRefresh(() => warehouseShipmentService.fetchShipments());

const deliveryNoteRows = computed(() => {
  const readyQueue = warehouseShipmentState.queue
    .filter((q) => q.spj_ready && q.surat_jalan_pdf_url)
    .map((q) => ({
      ...q,
      rowKey: `sj-queue-${q.order_number}`,
      warehouseStatusLabel: 'Siap Dikirim',
    }));

  const dispatched = warehouseShipmentState.shipments
    .filter((s) => s.surat_jalan_pdf_url)
    .map((s) => ({
      ...s,
      rowKey: `sj-ship-${s.shipment_number}`,
      warehouseStatusLabel: s.status === 'Dikirim'
        ? 'Sedang Dikirim'
        : s.status === 'Tiba di Lokasi'
          ? 'Tiba di Lokasi'
          : 'Selesai',
    }));

  return [...readyQueue, ...dispatched];
});

const filteredDeliveryNoteRows = computed(() => {
  const q = searchQuery.value.trim().toLowerCase();
  if (!q) return deliveryNoteRows.value;
  return deliveryNoteRows.value.filter((row) =>
    `${row.order_number || ''} ${row.customer_name || ''} ${row.destination_address || ''} ${row.tracking_number || ''} ${row.driver_name || ''}`
      .toLowerCase()
      .includes(q),
  );
});

async function downloadPdf(row) {
  if (downloadingOrder.value) return;
  downloadingOrder.value = row.order_number;
  try {
    await warehouseShipmentService.downloadSuratJalanPdf(row.spj_project_id, row.order_number);
  } catch (error) {
    toast.error(extractShipmentErrorMessage(error, 'Gagal mengunduh Surat Jalan PDF.'));
  } finally {
    downloadingOrder.value = '';
  }
}

function openInspect(row) {
  selectedRow.value = row;
  modalOpen.value = true;
}
</script>
