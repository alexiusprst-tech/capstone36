<template>
  <AppLayout>
    <template #header>
      <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
          <h1 class="text-2xl font-semibold text-slate-900 tracking-tight">Pengiriman Armada (Shipments)</h1>
          <p class="text-sm text-slate-500 mt-1">
            Pemeriksaan pesanan lunas &amp; kesiapan berkas SPJ pra-kirim, pencatatan pengiriman armada internal CV, dan pelacakan barang keluar gudang.
          </p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
          <Link href="/warehouse/delivery-notes" class="ui-btn ui-btn-secondary">
            <span>Arsip Surat Jalan</span>
          </Link>
          <button
            type="button"
            class="ui-btn ui-btn-secondary"
            @click="openDriverModal"
          >
            <Users class="w-4 h-4" />
            <span>Kelola Driver</span>
          </button>
          <button
            type="button"
            class="ui-btn ui-btn-secondary"
            :disabled="refreshing"
            @click="refresh"
          >
            <RefreshCw class="w-4 h-4" :class="{ 'animate-spin': refreshing }" />
            <span>Muat Ulang</span>
          </button>
          <button
            type="button"
            class="ui-btn ui-btn-primary"
            :disabled="readyQueueOrders.length === 0"
            @click="openDispatchModal()"
          >
            <Truck class="w-4 h-4" />
            <span>Berangkatkan Pengiriman Baru</span>
          </button>
        </div>
      </div>
    </template>

    <!-- KPI SUMMARY STRIP -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 mb-5">
      <KpiCard
        title="Siap Dikirim"
        :value="warehouseShipmentState.counts.ready_to_ship"
        unit="Pesanan"
        subtitle="Lunas, stok siap & SPJ pra-kirim lengkap"
        :icon-component="PackageCheck"
        icon-variant="blue"
      />
      <KpiCard
        title="Menunggu Berkas SPJ"
        :value="warehouseShipmentState.counts.awaiting_spj"
        unit="Pesanan"
        subtitle="Pesanan lunas menunggu SPJ Administrasi"
        :icon-component="FileClock"
        icon-variant="amber"
      />
      <KpiCard
        title="Sedang Dikirim"
        :value="warehouseShipmentState.counts.shipped"
        unit="Armada"
        subtitle="Dalam perjalanan ke lokasi instansi"
        :icon-component="Truck"
        icon-variant="blue"
      />
      <KpiCard
        title="Diterima Tujuan"
        :value="warehouseShipmentState.counts.delivered"
        unit="Pesanan"
        subtitle="Pengiriman selesai diterima pemesan"
        :icon-component="CheckCircle2"
        icon-variant="green"
      />
    </div>

    <p
      v-if="warehouseShipmentState.error"
      role="alert"
      class="mb-5 rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800"
    >
      {{ warehouseShipmentState.error }}
    </p>

    <!-- FILTER TABS (MARKETING TAB STANDARD: FULL-WIDTH WRAP, NO OUTER CARD) -->
    <div class="flex flex-wrap items-center gap-x-2 gap-y-2.5 mb-4" role="group" aria-label="Status pengiriman">
      <button
        v-for="st in filterTabs"
        :key="st"
        type="button"
        class="ui-tab"
        :class="{ 'ui-tab-active': activeFilter === st }"
        :aria-pressed="activeFilter === st"
        @click="activeFilter = st"
      >
        <span>{{ st }}</span>
        <span class="ui-count">{{ filterTabCount(st) }}</span>
      </button>
    </div>

    <!-- UNIFIED QUEUE & SHIPMENTS TABLE -->
    <div class="ui-panel bg-white rounded-xl border border-slate-200/90 shadow-xs overflow-hidden">
      <div class="px-4 py-3 bg-slate-50/70 border-b border-slate-200 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <div class="flex flex-wrap items-center gap-2">
          <h2 class="text-sm font-semibold text-slate-900">Antrean &amp; Riwayat Pengiriman</h2>
          <span class="ui-count">{{ filteredRows.length }}</span>
          <button
            v-if="activeFilter !== 'Semua' || searchQuery.trim()"
            type="button"
            class="ml-1 text-xs font-medium text-alpharo-600 hover:text-alpharo-700 hover:underline cursor-pointer"
            @click="activeFilter = 'Semua'; searchQuery = ''"
          >
            Reset filter
          </button>
        </div>

        <div class="relative w-full sm:w-72 lg:w-80 shrink-0">
          <Search class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" />
          <input
            v-model="searchQuery"
            type="text"
            aria-label="Cari pesanan atau pengiriman"
            placeholder="Cari No. Pengiriman, Order, Resi, Instansi..."
            class="w-full min-h-[36px] pl-9 pr-8 py-1.5 text-[13px] border border-slate-300 rounded-lg bg-white text-slate-800 focus:outline-hidden focus:ring-2 focus:ring-alpharo-600/20 focus:border-alpharo-600"
          />
          <button
            v-if="searchQuery"
            type="button"
            aria-label="Hapus pencarian pengiriman"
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
            <tr class="bg-slate-50 border-b border-slate-200 text-slate-600 font-semibold uppercase text-xs">
              <th class="py-3 px-4 whitespace-nowrap">No. Pengiriman / Pesanan</th>
              <th class="py-3 px-4">Instansi &amp; Alamat Tujuan</th>
              <th class="py-3 px-4">Barang &amp; Jumlah</th>
              <th class="py-3 px-4">Armada Internal &amp; Resi Pengantar</th>
              <th class="py-3 px-4 text-center whitespace-nowrap">Status</th>
              <th class="py-3 px-4 text-right whitespace-nowrap">Aksi</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-100">
            <tr v-if="warehouseShipmentState.loading && !unifiedRows.length">
              <td colspan="6" class="py-10 px-4 text-center text-slate-500">
                Memuat antrean dan riwayat pengiriman gudang...
              </td>
            </tr>
            <tr v-else-if="!filteredRows.length">
              <td colspan="6" class="py-10 px-4 text-center text-slate-500">
                Belum ada data pengiriman {{ activeFilter === 'Semua' ? 'tercatat' : `pada filter "${activeFilter}"` }}.
              </td>
            </tr>
            <tr
              v-for="row in filteredRows"
              :key="row.rowKey"
              class="hover:bg-slate-50/70 transition-colors align-top"
            >
              <!-- Column 1: Shipment / Order Number -->
              <td class="py-3.5 px-4 whitespace-nowrap">
                <template v-if="row.kind === 'shipment'">
                  <span class="font-mono font-semibold text-slate-900 block">{{ row.shipment_number }}</span>
                  <span class="font-mono text-slate-500 block mt-0.5">
                    {{ row.order_number }}
                    <span v-if="row.batch_number > 1" class="font-sans font-semibold text-alpharo-700">· Tahap {{ row.batch_number }}</span>
                  </span>
                </template>
                <template v-else>
                  <span class="font-mono font-semibold text-slate-900 block">{{ row.order_number }}</span>
                  <span class="text-slate-500 block mt-0.5">Inv: {{ row.invoice_number }}</span>
                  <span v-if="row.is_partial" class="text-amber-700 font-semibold block mt-0.5">
                    Tahap {{ row.next_batch_number }} (Terkirim {{ row.shipped_total_qty }}/{{ row.ordered_total_qty }})
                  </span>
                </template>
              </td>

              <!-- Column 2: Customer & Address -->
              <td class="py-3.5 px-4 max-w-xs">
                <div class="font-semibold text-slate-900">{{ row.customer_name }}</div>
                <div class="text-slate-600 mt-0.5">{{ row.project_name }}</div>
                <div class="text-slate-500 mt-0.5 line-clamp-2">{{ row.destination_address }}</div>
              </td>

              <!-- Column 3: Items & Quantities -->
              <td class="py-3.5 px-4">
                <div
                  v-for="(item, idx) in (row.items || []).slice(0, 2)"
                  :key="`${row.rowKey}-${item.sku}-${idx}`"
                  class="text-slate-700 leading-relaxed"
                >
                  {{ item.name }} <span class="font-mono text-slate-500">({{ item.qty }} {{ item.unit }})</span>
                </div>
                <div v-if="(row.items || []).length > 2" class="text-slate-500 mt-0.5">
                  +{{ row.items.length - 2 }} jenis barang lainnya
                </div>
                <div class="font-semibold text-slate-800 mt-1">
                  Total: {{ row.total_qty }} unit/item
                </div>
              </td>

              <!-- Column 4: Internal Courier, Resi Pengantar, Driver -->
              <td class="py-3.5 px-4">
                <template v-if="row.kind === 'shipment'">
                  <div class="font-semibold text-slate-900 whitespace-nowrap">{{ row.courier_name }}</div>
                  <div class="font-mono font-semibold text-alpharo-700 mt-0.5 whitespace-nowrap select-all">
                    {{ row.tracking_number || row.order_number || '-' }}
                  </div>
                  <div v-if="row.driver_name" class="text-slate-600 mt-0.5">
                    Pengemudi: {{ row.driver_name }}
                  </div>
                  <div class="text-slate-400 mt-0.5 whitespace-nowrap">{{ formatShipmentDateTime(row.dispatched_at) }}</div>
                </template>
                <template v-else>
                  <span class="text-slate-600 font-medium block whitespace-nowrap">{{ row.default_courier_name || DEFAULT_COURIER_NAME }}</span>
                  <span v-if="row.default_driver_name" class="text-slate-500 block mt-0.5">
                    Pengemudi SJ: {{ row.default_driver_name }}
                  </span>
                  <span v-else class="text-slate-400 block mt-0.5">Belum diberangkatkan</span>
                </template>
              </td>

              <!-- Column 6: Status -->
              <td class="py-3.5 px-4 text-center whitespace-nowrap">
                <StatusBadge :status="row.badgeStatus" />
              </td>

              <!-- Column 6: Actions -->
              <td class="py-3.5 px-4 text-right whitespace-nowrap">
                <div class="inline-flex items-center justify-end gap-1.5">
                  <button
                    v-if="row.kind === 'queue' && row.spj_ready && row.stock_ready"
                    type="button"
                    class="ui-btn ui-btn-primary ui-btn-sm"
                    @click="openDispatchModal(row)"
                  >
                    Proses Pengiriman
                  </button>

                  <button
                    type="button"
                    class="ui-btn ui-btn-secondary ui-btn-sm"
                    @click="openDetail(row)"
                  >
                    Detail
                  </button>
                </div>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>

    <!-- DISPATCH MODAL -->
    <Modal
      v-model="dispatchModalOpen"
      title="Catat Keberangkatan Pengiriman Barang"
      subtitle="Pengiriman menggunakan armada internal CV Alpharo dengan nomor resi mengikuti nomor order"
      size="lg"
    >
      <form class="space-y-4 text-xs" @submit.prevent="submitDispatch">
        <p
          v-if="submitError"
          role="alert"
          class="rounded-lg border border-rose-200 bg-rose-50 px-3.5 py-2.5 text-xs font-medium text-rose-800"
        >
          {{ submitError }}
        </p>

        <div>
          <label for="shipment-orderNumber" class="block font-semibold text-slate-700 mb-1">
            Pesanan Siap Kirim
          </label>
          <select
            id="shipment-orderNumber"
            v-model="form.orderNumber"
            required
            class="w-full px-3 py-2 border border-slate-200 rounded-lg bg-white text-slate-900"
            @change="syncSelectedOrderToForm"
          >
            <option
              v-for="candidate in readyQueueOrders"
              :key="candidate.order_number"
              :value="candidate.order_number"
            >
              {{ candidate.order_number }} — {{ candidate.customer_name }} ({{ candidate.total_qty }} item)
            </option>
          </select>
        </div>

        <!-- ITEM VERIFICATION & SURAT JALAN DOWNLOAD (CAPS-122) -->
        <div v-if="selectedQueueOrder" class="border-y border-slate-200 py-3 space-y-2.5">
          <div class="flex flex-wrap items-center justify-between gap-2">
            <span class="font-semibold text-slate-800">
              Rincian Muatan Barang
              <span v-if="selectedQueueOrder.surat_jalan_number" class="ml-1.5 font-mono font-normal text-slate-500">
                ({{ selectedQueueOrder.surat_jalan_number }})
              </span>
            </span>
            <button
              v-if="selectedQueueOrder.spj_project_id"
              type="button"
              class="ui-btn ui-btn-pdf ui-btn-sm"
              @click="handleDownloadSuratJalan(selectedQueueOrder)"
            >
              <FileDown class="w-3.5 h-3.5" />
              <span>Unduh Surat Jalan PDF</span>
            </button>
          </div>

          <div class="overflow-x-auto">
            <table class="w-full text-left text-xs border-collapse">
              <thead>
                <tr class="border-b border-slate-200 text-slate-500">
                  <th class="py-1.5 pr-3 font-medium">SKU</th>
                  <th class="py-1.5 pr-3 font-medium">Nama Barang</th>
                  <th class="py-1.5 pr-3 text-right font-medium">Sisa Pesanan</th>
                  <th class="py-1.5 pr-3 text-right font-medium">Stok Siap</th>
                  <th class="py-1.5 text-right font-medium">Jumlah Kirim Tahap Ini</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-slate-100">
                <tr v-for="(item, idx) in form.items" :key="item.sku">
                  <td class="py-1.5 pr-3 font-mono text-slate-600">{{ item.sku }}</td>
                  <td class="py-1.5 pr-3 font-medium text-slate-900">{{ item.name }}</td>
                  <td class="py-1.5 pr-3 text-right font-mono text-slate-600">
                    {{ item.remaining_qty }} {{ item.unit }}
                  </td>
                  <td class="py-1.5 pr-3 text-right font-mono text-slate-600">
                    {{ item.available_to_ship_qty }} {{ item.unit }}
                  </td>
                  <td class="py-1.5 text-right">
                    <div class="inline-flex items-center justify-end gap-1.5">
                      <input
                        v-model.number="item.ship_qty"
                        type="number"
                        min="0"
                        :max="item.max_qty"
                        :aria-label="`Jumlah kirim ${item.name} tahap ini`"
                        class="w-20 px-2 py-1 text-right font-mono font-semibold text-slate-900 border border-slate-300 rounded-lg bg-white"
                      />
                      <span class="text-slate-500 font-mono">{{ item.unit }}</span>
                    </div>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
          <p v-if="isStagedDispatchSelection" class="text-xs text-amber-800 font-medium">
            Pengiriman bertahap (Tahap {{ selectedQueueOrder.next_batch_number || 1 }}): {{ totalShipQtyNow }} dari {{ selectedQueueOrder.total_qty }} sisa unit diberangkatkan pada tahap ini; sisa barang tetap tersimpan di antrean kirim.
          </p>
        </div>

        <div class="grid gap-3 sm:grid-cols-2">
          <div>
            <label for="shipment-courier" class="block font-semibold text-slate-700 mb-1">
              Jasa Kirim / Armada
            </label>
            <input
              id="shipment-courier"
              :value="DEFAULT_COURIER_NAME"
              readonly
              class="w-full px-3 py-2 border border-slate-200 rounded-lg bg-slate-50 font-semibold text-slate-800"
            />
          </div>

          <div>
            <label for="shipment-tracking" class="block font-semibold text-slate-700 mb-1">
              Nomor Resi Pengiriman
            </label>
            <input
              id="shipment-tracking"
              v-model="form.tracking_number"
              readonly
              class="w-full px-3 py-2 border border-slate-200 rounded-lg bg-slate-50 font-mono font-semibold text-alpharo-700 select-all"
            />
          </div>
        </div>

        <div>
          <label for="shipment-driver" class="block font-semibold text-slate-700 mb-1">
            Nama Pengemudi
          </label>
          <input
            id="shipment-driver"
            :value="form.driver_name || 'Belum ditetapkan pada Surat Jalan SPJ'"
            readonly
            class="w-full px-3 py-2 border border-slate-200 rounded-lg bg-slate-50 font-semibold text-slate-800"
          />
          <p class="mt-1 text-xs text-slate-500">
            Sudah ditetapkan oleh Administrasi pada dokumen Surat Jalan SPJ dan tidak dapat diubah saat proses pengiriman.
          </p>
        </div>

        <div>
          <label for="shipment-destination" class="block font-semibold text-slate-700 mb-1">
            Alamat Tujuan Pengiriman
          </label>
          <textarea
            id="shipment-destination"
            v-model="form.destination_address"
            rows="2"
            required
            placeholder="Alamat lengkap sekolah / instansi tujuan..."
            class="w-full px-3 py-2 border border-slate-200 rounded-lg text-slate-900"
          ></textarea>
        </div>

        <div>
          <label for="shipment-notes" class="block font-semibold text-slate-700 mb-1">
            Catatan Pengiriman (Opsional)
          </label>
          <input
            id="shipment-notes"
            v-model="form.notes"
            placeholder="Instruksi bongkar muat atau jam serah terima..."
            class="w-full px-3 py-2 border border-slate-200 rounded-lg text-slate-900"
          />
        </div>

        <div class="flex justify-end gap-2 pt-3 border-t border-slate-200">
          <button
            type="button"
            class="ui-btn ui-btn-secondary"
            :disabled="isSubmitting"
            @click="dispatchModalOpen = false"
          >
            Batal
          </button>
          <button
            type="submit"
            :disabled="isSubmitting || !selectedQueueOrder || totalShipQtyNow <= 0"
            class="ui-btn ui-btn-primary"
          >
            {{ isSubmitting ? 'Menyimpan Pengiriman...' : 'Konfirmasi Keberangkatan' }}
          </button>
        </div>
      </form>
    </Modal>

    <!-- DETAIL DRAWER -->
    <Drawer
      v-model="detailOpen"
      :title="selectedRow?.kind === 'shipment' ? 'Detail Pengiriman Barang' : 'Detail Pesanan Pengiriman'"
      :subtitle="selectedRow?.kind === 'shipment' ? selectedRow.shipment_number : (selectedRow?.order_number || '')"
    >
      <div v-if="selectedRow" class="space-y-5 text-sm">
        <div
          v-if="selectedRow.kind === 'queue' && selectedRow.missing_requirements?.length"
          role="note"
          class="rounded-lg border border-amber-200 bg-amber-50 p-3.5 text-xs text-amber-900 space-y-1"
        >
          <div class="font-semibold">Syarat SPJ Pra-Kirim yang belum terpenuhi:</div>
          <ul class="list-disc pl-4 space-y-0.5">
            <li v-for="req in selectedRow.missing_requirements" :key="req">{{ req }}</li>
          </ul>
        </div>

        <dl class="grid grid-cols-1 sm:grid-cols-2 gap-3.5 text-xs border-b border-slate-200 pb-4">
          <div>
            <dt class="text-slate-500">Nomor Pesanan</dt>
            <dd class="mt-0.5 font-mono font-semibold text-slate-900">{{ selectedRow.order_number }}</dd>
          </div>
          <div>
            <dt class="text-slate-500">Nomor Invoice</dt>
            <dd class="mt-0.5 font-mono text-slate-800">{{ selectedRow.invoice_number }}</dd>
          </div>
          <div class="sm:col-span-2">
            <dt class="text-slate-500">Instansi Penerima</dt>
            <dd class="mt-0.5 font-semibold text-slate-900">{{ selectedRow.customer_name }}</dd>
          </div>
          <div class="sm:col-span-2">
            <dt class="text-slate-500">Alamat Pengiriman</dt>
            <dd class="mt-0.5 text-slate-800">{{ selectedRow.destination_address }}</dd>
          </div>
          <div v-if="selectedRow.surat_jalan_number" class="sm:col-span-2">
            <dt class="text-slate-500">Nomor Surat Jalan SPJ</dt>
            <dd class="mt-0.5 font-mono text-slate-800">{{ selectedRow.surat_jalan_number }}</dd>
          </div>

          <template v-if="selectedRow.kind === 'shipment'">
            <div>
              <dt class="text-slate-500">Jasa Kirim / Armada</dt>
              <dd class="mt-0.5 font-semibold text-slate-900">{{ selectedRow.courier_name }}</dd>
            </div>
            <div>
              <dt class="text-slate-500">Nomor Resi Pengiriman</dt>
              <dd class="mt-0.5 font-mono font-semibold text-alpharo-700 select-all">
                {{ selectedRow.tracking_number }}
              </dd>
            </div>
            <div>
              <dt class="text-slate-500">Nama Pengemudi</dt>
              <dd class="mt-0.5 text-slate-800">
                {{ selectedRow.driver_name || 'Tim Pengantar CV Alpharo' }}
              </dd>
            </div>
            <div>
              <dt class="text-slate-500">Waktu Keberangkatan</dt>
              <dd class="mt-0.5 text-slate-800">{{ formatShipmentDateTime(selectedRow.dispatched_at) }}</dd>
            </div>
            <div v-if="selectedRow.arrived_at">
              <dt class="text-slate-500">Waktu Tiba di Lokasi</dt>
              <dd class="mt-0.5 font-semibold text-green-700">{{ formatShipmentDateTime(selectedRow.arrived_at) }}</dd>
            </div>
            <div>
              <dt class="text-slate-500">Dicatat Oleh</dt>
              <dd class="mt-0.5 text-slate-800">{{ selectedRow.dispatched_by_name }}</dd>
            </div>
            <div>
              <dt class="text-slate-500">Status Pengiriman</dt>
              <dd class="mt-0.5"><StatusBadge plain :status="selectedRow.badgeStatus" /></dd>
            </div>
            <div v-if="selectedRow.notes" class="sm:col-span-2">
              <dt class="text-slate-500">Catatan Pengiriman</dt>
              <dd class="mt-0.5 text-slate-800">{{ selectedRow.notes }}</dd>
            </div>
            <div v-if="selectedRow.received_at" class="sm:col-span-2">
              <dt class="text-slate-500">Diterima Pemesan</dt>
              <dd class="mt-0.5 text-green-700 font-semibold">
                {{ formatShipmentDateTime(selectedRow.received_at) }}
                <span v-if="selectedRow.received_by_name">oleh {{ selectedRow.received_by_name }}</span>
                <span v-if="selectedRow.received_by_phone" class="font-normal text-slate-600">({{ selectedRow.received_by_phone }})</span>
              </dd>
              <p v-if="selectedRow.receipt_notes" class="mt-1 text-slate-700">
                Catatan penerima: {{ selectedRow.receipt_notes }}
              </p>
              <div v-if="selectedRow.has_receipt_photo" class="mt-2.5 space-y-1.5">
                <p class="text-xs font-semibold text-slate-700">Bukti foto penerimaan barang</p>
                <p v-if="loadingReceiptPhoto" class="text-xs text-slate-500">Memuat foto bukti penerimaan…</p>
                <img
                  v-else-if="receiptPhotoPreviewUrl"
                  :src="receiptPhotoPreviewUrl"
                  alt="Bukti foto penerimaan barang"
                  class="max-h-64 w-auto max-w-full rounded-lg border border-slate-200 bg-white object-contain p-1"
                />
                <p v-else-if="receiptPhotoError" class="text-xs text-rose-700">{{ receiptPhotoError }}</p>
              </div>
            </div>
          </template>
        </dl>

        <div>
          <h3 class="text-xs font-semibold uppercase tracking-wide text-slate-500 mb-2">
            Rincian Barang ({{ selectedRow.total_qty }} unit/item)
          </h3>
          <div class="divide-y divide-slate-100 border-y border-slate-200 text-xs">
            <div
              v-for="(item, idx) in selectedRow.items"
              :key="`${item.sku}-${idx}`"
              class="py-2 flex items-center justify-between gap-3"
            >
              <div>
                <span class="font-medium text-slate-900 block">{{ item.name }}</span>
                <span class="font-mono text-slate-500">{{ item.sku }}</span>
              </div>
              <span class="font-mono font-semibold text-slate-900">{{ item.qty }} {{ item.unit }}</span>
            </div>
          </div>
        </div>

        <div
          v-if="(selectedRow.spj_project_id && selectedRow.surat_jalan_pdf_url) || (selectedRow.kind === 'shipment' && selectedRow.status === 'Dikirim')"
          class="flex flex-wrap justify-end gap-2 pt-2"
        >
          <button
            v-if="selectedRow.spj_project_id && selectedRow.surat_jalan_pdf_url"
            type="button"
            class="ui-btn ui-btn-pdf"
            :disabled="Boolean(downloadingKey)"
            @click="handleDownloadSuratJalan(selectedRow)"
          >
            <FileDown class="w-4 h-4" />
            <span>Unduh Surat Jalan PDF</span>
          </button>
          <button
            v-if="selectedRow.kind === 'shipment' && selectedRow.status === 'Dikirim'"
            type="button"
            class="ui-btn ui-btn-primary"
            :disabled="isUpdatingStatus"
            @click="handleMarkArrived"
          >
            <CheckCircle2 class="w-4 h-4" />
            <span>{{ isUpdatingStatus ? 'Memperbarui...' : 'Tiba di Lokasi' }}</span>
          </button>
        </div>
      </div>
    </Drawer>

    <!-- MODAL: KELOLA MASTER DRIVER ARMADA -->
    <Modal
      v-model="driverModalOpen"
      title="Kelola Driver Armada Internal"
      subtitle="Daftar driver aktif otomatis tersedia pada Surat Jalan SPJ dan pencatatan pengiriman Gudang."
      size="lg"
    >
      <div class="space-y-5 text-xs">
        <form class="rounded-xl bg-slate-50/70 p-4 space-y-3" @submit.prevent="submitDriverForm">
          <div class="flex items-center justify-between gap-2">
            <h3 class="font-semibold text-slate-900">
              {{ editingDriverId ? 'Ubah Data Driver' : 'Tambah Driver Baru' }}
            </h3>
            <button
              v-if="editingDriverId"
              type="button"
              class="ui-btn ui-btn-ghost ui-btn-sm"
              @click="resetDriverForm"
            >
              Batal Ubah
            </button>
          </div>

          <p
            v-if="driverFormError"
            role="alert"
            class="rounded-lg border border-rose-200 bg-rose-50 px-3 py-2 text-xs font-medium text-rose-800"
          >
            {{ driverFormError }}
          </p>

          <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <div>
              <label for="driver-name" class="block font-semibold text-slate-700 mb-1">
                Nama Driver <span class="text-rose-500">*</span>
              </label>
              <input
                id="driver-name"
                v-model="driverForm.name"
                type="text"
                required
                placeholder="Contoh: Agus Setiawan"
                class="w-full px-3 py-2 bg-white border border-slate-300 rounded-lg text-slate-900"
              />
            </div>
            <div>
              <label for="driver-phone" class="block font-semibold text-slate-700 mb-1">
                No. HP / WhatsApp
              </label>
              <input
                id="driver-phone"
                v-model="driverForm.phone"
                type="text"
                placeholder="0812-xxxx-xxxx"
                class="w-full px-3 py-2 bg-white border border-slate-300 rounded-lg text-slate-900"
              />
            </div>
          </div>

          <div class="flex flex-wrap items-center justify-between gap-3 pt-1">
            <label class="inline-flex items-center gap-2 text-slate-700 font-medium cursor-pointer">
              <input v-model="driverForm.is_active" type="checkbox" class="rounded border-slate-300 text-alpharo-600" />
              <span>Driver aktif (tampil di pilihan SPJ &amp; Pengiriman)</span>
            </label>
            <button type="submit" class="ui-btn ui-btn-primary ui-btn-sm" :disabled="savingDriver">
              <Plus v-if="!editingDriverId" class="w-3.5 h-3.5" />
              <CheckCircle2 v-else class="w-3.5 h-3.5" />
              <span>{{ savingDriver ? 'Menyimpan...' : (editingDriverId ? 'Simpan Perubahan' : 'Tambah Driver') }}</span>
            </button>
          </div>
        </form>

        <div>
          <div class="flex items-center justify-between mb-2">
            <h3 class="font-semibold text-slate-900">Daftar Driver Terdaftar ({{ driverState.items.length }})</h3>
            <span v-if="driverState.loading" class="text-slate-500">Memuat…</span>
          </div>

          <div v-if="driverState.items.length === 0" class="rounded-lg border border-slate-200 p-4 text-center text-slate-500">
            Belum ada driver terdaftar. Tambahkan driver baru pada formulir di atas.
          </div>

          <div v-else class="divide-y divide-slate-100 rounded-xl border border-slate-200 overflow-hidden">
            <div
              v-for="drv in driverState.items"
              :key="drv.id"
              class="flex flex-wrap items-center justify-between gap-3 bg-white px-4 py-3"
            >
              <div class="min-w-0">
                <div class="flex flex-wrap items-center gap-2">
                  <span class="font-semibold text-slate-900">{{ drv.name }}</span>
                  <span
                    class="rounded-full px-2 py-0.5 text-xs font-semibold"
                    :class="drv.is_active ? 'bg-green-50 text-green-700 border border-green-200' : 'bg-slate-100 text-slate-600 border border-slate-200'"
                  >
                    {{ drv.is_active ? 'Aktif' : 'Nonaktif' }}
                  </span>
                </div>
                <p v-if="drv.phone" class="mt-0.5 text-slate-500">
                  {{ drv.phone }}
                </p>
              </div>
              <div class="flex items-center gap-1.5">
                <button
                  type="button"
                  class="ui-btn ui-btn-secondary ui-btn-sm"
                  :disabled="deletingDriverId === drv.id"
                  @click="startEditDriver(drv)"
                >
                  <Pencil class="w-3.5 h-3.5" />
                  <span>Ubah</span>
                </button>
                <button
                  type="button"
                  class="ui-btn ui-btn-danger-ghost ui-btn-sm"
                  :disabled="deletingDriverId === drv.id"
                  @click="handleDeleteDriver(drv)"
                >
                  <Trash2 class="w-3.5 h-3.5" />
                  <span>{{ deletingDriverId === drv.id ? 'Menghapus…' : 'Hapus' }}</span>
                </button>
              </div>
            </div>
          </div>
        </div>
      </div>
    </Modal>
  </AppLayout>
</template>

<script setup>
import { ref, computed, watch, onBeforeUnmount } from 'vue';
import AppLayout from '../../components/layout/AppLayout.vue';
import KpiCard from '../../components/common/KpiCard.vue';
import StatusBadge from '../../components/common/StatusBadge.vue';
import Modal from '../../components/common/Modal.vue';
import Drawer from '../../components/common/Drawer.vue';
import { useLiveRefresh } from '../../composables/useLiveRefresh';
import { useToast } from '../../services/toast';
import {
  DEFAULT_COURIER_NAME,
  warehouseShipmentService,
  warehouseShipmentState,
  formatShipmentDateTime,
  extractShipmentErrorMessage,
} from '../../services/warehouseShipmentService';
import { driverService, driverState, extractDriverError } from '../../services/driverService';
import {
  CheckCircle2,
  FileClock,
  FileDown,
  PackageCheck,
  Pencil,
  Plus,
  RefreshCw,
  Search,
  Trash2,
  Truck,
  Users,
  X,
} from 'lucide-vue-next';

const toast = useToast();

const filterTabs = ['Semua', 'Siap Dikirim', 'Menunggu SPJ', 'Sedang Dikirim', 'Selesai'];
const activeFilter = ref('Semua');
const searchQuery = ref('');
const detailOpen = ref(false);
const selectedRow = ref(null);
const dispatchModalOpen = ref(false);
const isSubmitting = ref(false);
const isUpdatingStatus = ref(false);
const submitError = ref('');
const downloadingKey = ref('');
const driverModalOpen = ref(false);
const editingDriverId = ref(null);
const savingDriver = ref(false);
const deletingDriverId = ref(null);
const driverFormError = ref('');
const driverForm = ref({
  name: '',
  phone: '',
  is_active: true,
});

function resetDriverForm() {
  editingDriverId.value = null;
  driverFormError.value = '';
  driverForm.value = { name: '', phone: '', is_active: true };
}

async function openDriverModal() {
  resetDriverForm();
  driverModalOpen.value = true;
  try {
    await driverService.fetchDrivers({ includeInactive: true });
  } catch (error) {
    driverFormError.value = extractDriverError(error, 'Gagal memuat daftar driver.');
  }
}

function startEditDriver(drv) {
  editingDriverId.value = drv.id;
  driverFormError.value = '';
  driverForm.value = {
    name: drv.name || '',
    phone: drv.phone || '',
    is_active: drv.is_active !== false,
  };
}

async function submitDriverForm() {
  if (savingDriver.value) return;
  const cleanName = String(driverForm.value.name || '').trim();
  if (cleanName.length < 2) {
    driverFormError.value = 'Nama driver minimal 2 karakter.';
    return;
  }
  savingDriver.value = true;
  driverFormError.value = '';
  try {
    const payload = {
      name: cleanName,
      phone: String(driverForm.value.phone || '').trim() || null,
      is_active: Boolean(driverForm.value.is_active),
    };
    const res = editingDriverId.value
      ? await driverService.updateDriver(editingDriverId.value, payload)
      : await driverService.createDriver(payload);
    toast.success(res.message || 'Data driver berhasil disimpan.');
    resetDriverForm();
  } catch (error) {
    driverFormError.value = extractDriverError(error);
  } finally {
    savingDriver.value = false;
  }
}

async function handleDeleteDriver(drv) {
  if (!drv?.id || deletingDriverId.value) return;
  deletingDriverId.value = drv.id;
  driverFormError.value = '';
  try {
    const res = await driverService.deleteDriver(drv.id);
    if (editingDriverId.value === drv.id) {
      resetDriverForm();
    }
    toast.success(res.message || `Driver ${drv.name} dihapus.`);
  } catch (error) {
    driverFormError.value = extractDriverError(error, 'Gagal menghapus driver.');
  } finally {
    deletingDriverId.value = null;
  }
}
const receiptPhotoPreviewUrl = ref('');
const loadingReceiptPhoto = ref(false);
const receiptPhotoError = ref('');
let receiptPhotoSeq = 0;

function clearReceiptPhotoPreview() {
  if (receiptPhotoPreviewUrl.value) {
    URL.revokeObjectURL(receiptPhotoPreviewUrl.value);
    receiptPhotoPreviewUrl.value = '';
  }
  receiptPhotoError.value = '';
  loadingReceiptPhoto.value = false;
}

async function loadReceiptPhotoPreview(row) {
  const seq = ++receiptPhotoSeq;
  clearReceiptPhotoPreview();
  if (!row?.id || !row?.has_receipt_photo) return;
  loadingReceiptPhoto.value = true;
  try {
    const blob = await warehouseShipmentService.fetchReceiptPhotoBlob(row.id);
    if (seq !== receiptPhotoSeq || !detailOpen.value) return;
    receiptPhotoPreviewUrl.value = URL.createObjectURL(blob);
  } catch (error) {
    if (seq !== receiptPhotoSeq) return;
    receiptPhotoError.value = extractShipmentErrorMessage(error, 'Foto bukti penerimaan tidak dapat dimuat.');
  } finally {
    if (seq === receiptPhotoSeq) {
      loadingReceiptPhoto.value = false;
    }
  }
}

watch(detailOpen, (open) => {
  if (!open) {
    receiptPhotoSeq++;
    clearReceiptPhotoPreview();
  }
});

onBeforeUnmount(() => {
  receiptPhotoSeq++;
  clearReceiptPhotoPreview();
});

const form = ref({
  orderNumber: '',
  destination_address: '',
  tracking_number: '',
  driver_name: '',
  notes: '',
  items: [],
});

const { refresh, refreshing } = useLiveRefresh(() => warehouseShipmentService.fetchShipments());

const readyQueueOrders = computed(() =>
  warehouseShipmentState.queue.filter((item) => item.spj_ready && item.stock_ready)
);

const selectedQueueOrder = computed(() =>
  readyQueueOrders.value.find((item) => item.order_number === form.value.orderNumber) || null
);

const totalShipQtyNow = computed(() =>
  (form.value.items || []).reduce((sum, it) => sum + Math.max(0, Number(it.ship_qty || 0)), 0)
);

const isStagedDispatchSelection = computed(() => {
  if (!selectedQueueOrder.value) return false;
  return Boolean(selectedQueueOrder.value.is_partial)
    || (totalShipQtyNow.value > 0 && totalShipQtyNow.value < Number(selectedQueueOrder.value.total_qty || 0));
});

const unifiedRows = computed(() => {
  const queueRows = warehouseShipmentState.queue.map((q) => {
    const canShip = q.spj_ready && q.stock_ready;
    return {
      ...q,
      kind: 'queue',
      rowKey: `queue-${q.order_number}`,
      filterGroup: canShip ? 'Siap Dikirim' : 'Menunggu SPJ',
      badgeStatus: canShip ? 'Siap Dikirim' : 'Menunggu SPJ',
    };
  });

  const shipmentRows = warehouseShipmentState.shipments.map((s) => ({
    ...s,
    kind: 'shipment',
    rowKey: `ship-${s.shipment_number}`,
    filterGroup: s.status === 'Dikirim' ? 'Sedang Dikirim' : 'Selesai',
    badgeStatus: s.status === 'Dikirim'
      ? 'Sedang Dikirim'
      : s.status === 'Tiba di Lokasi'
        ? 'Tiba di Lokasi'
        : 'Selesai',
  }));

  return [...queueRows, ...shipmentRows];
});

function filterTabCount(status) {
  if (status === 'Semua') return unifiedRows.value.length;
  return unifiedRows.value.filter((row) => row.filterGroup === status).length;
}

const filteredRows = computed(() => {
  const keyword = searchQuery.value.trim().toLowerCase();
  return unifiedRows.value.filter((row) => {
    if (activeFilter.value !== 'Semua' && row.filterGroup !== activeFilter.value) {
      return false;
    }
    if (!keyword) return true;
    const haystack = [
      row.shipment_number,
      row.order_number,
      row.invoice_number,
      row.customer_name,
      row.project_name,
      row.tracking_number,
      row.driver_name,
      row.courier_name,
    ]
      .filter(Boolean)
      .join(' ')
      .toLowerCase();
    return haystack.includes(keyword);
  });
});

function buildDispatchFormItems(target) {
  return (target?.items || []).map((item) => {
    const remaining = Number(item.remaining_qty ?? item.qty ?? 0);
    const available = Number(item.available_to_ship_qty ?? remaining);
    const maxQty = Math.max(0, Math.min(remaining, available));
    return {
      sku: item.sku,
      name: item.name,
      unit: item.unit || 'UNIT',
      remaining_qty: remaining,
      available_to_ship_qty: available,
      max_qty: maxQty,
      ship_qty: maxQty,
    };
  });
}

function syncSelectedOrderToForm() {
  const target = selectedQueueOrder.value;
  if (!target) return;
  form.value.destination_address = target.destination_address || '';
  form.value.tracking_number = target.suggested_tracking_number || target.order_number || '';
  form.value.driver_name = target.default_driver_name || '';
  form.value.items = buildDispatchFormItems(target);
}

function openDispatchModal(preselected = null) {
  const target = preselected && preselected.spj_ready && preselected.stock_ready
    ? preselected
    : readyQueueOrders.value[0];
  if (!target) return;

  submitError.value = '';
  form.value = {
    orderNumber: target.order_number,
    destination_address: target.destination_address || '',
    tracking_number: target.suggested_tracking_number || target.order_number || '',
    driver_name: target.default_driver_name || '',
    notes: '',
    items: buildDispatchFormItems(target),
  };
  dispatchModalOpen.value = true;
}

async function submitDispatch() {
  if (!selectedQueueOrder.value || isSubmitting.value || totalShipQtyNow.value <= 0) return;
  submitError.value = '';
  isSubmitting.value = true;
  try {
    const created = await warehouseShipmentService.shipOrder(form.value.orderNumber, {
      destination_address: form.value.destination_address,
      notes: form.value.notes,
      items: form.value.items.map((item) => ({
        sku: item.sku,
        qty: Math.max(0, Number(item.ship_qty || 0)),
      })),
    });
    dispatchModalOpen.value = false;
    toast.success(
      `Pengiriman ${created?.shipment_number || form.value.orderNumber} berhasil dicatat (No. Resi: ${created?.tracking_number || '-'}).`
    );
  } catch (error) {
    const message = extractShipmentErrorMessage(error);
    submitError.value = message;
    toast.error(message);
  } finally {
    isSubmitting.value = false;
  }
}

async function handleDownloadSuratJalan(row) {
  if (!row?.spj_project_id) return;
  downloadingKey.value = row.rowKey || row.order_number;
  try {
    await warehouseShipmentService.downloadSuratJalanPdf(row.spj_project_id, row.order_number);
  } catch (error) {
    toast.error(extractShipmentErrorMessage(error, 'Gagal mengunduh berkas Surat Jalan PDF.'));
  } finally {
    downloadingKey.value = '';
  }
}

function openDetail(row) {
  selectedRow.value = row;
  detailOpen.value = true;
  void loadReceiptPhotoPreview(row);
}

async function handleMarkArrived() {
  if (!selectedRow.value?.shipment_number || isUpdatingStatus.value) return;
  isUpdatingStatus.value = true;
  try {
    const updated = await warehouseShipmentService.markArrived(selectedRow.value.shipment_number);
    const refreshedRow = unifiedRows.value.find((r) => r.shipment_number === updated?.shipment_number);
    if (refreshedRow) {
      selectedRow.value = refreshedRow;
    }
    toast.success(`Status pengiriman ${updated?.shipment_number || ''} diperbarui menjadi Tiba di Lokasi.`);
  } catch (error) {
    toast.error(extractShipmentErrorMessage(error, 'Gagal memperbarui status pengiriman.'));
  } finally {
    isUpdatingStatus.value = false;
  }
}
</script>
