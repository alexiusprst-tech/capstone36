<template>
  <AppLayout>
    <template #header>
      <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
          <h1 class="text-2xl font-semibold text-slate-900 tracking-tight">Kelola Order & Proyek</h1>
          <p class="text-sm text-slate-500 mt-1">
            Jika stok kurang, ajukan pemenuhan stok ke Warehouse terlebih dahulu. Setelah stok siap, pesanan senilai &ge; Rp 5.000.000 diajukan ke Direktur untuk approval, sedangkan pesanan &lt; Rp 5.000.000 langsung diteruskan ke Finance (Siap Invoice).
          </p>
        </div>
        <div class="flex items-center gap-2">
          <Link
            href="/marketing/orders/create"
            class="ui-btn ui-btn-primary"
          >
            <Plus class="w-4 h-4" />
            <span>Buat Order Baru</span>
          </Link>
        </div>
      </div>
    </template>

    <!-- BANNER: PENGAJUAN PESANAN MASUK DARI CLIENT -->
    <div
      v-if="pendingClientOrders.length > 0"
      class="bg-white border border-slate-200 rounded-xl p-4 mb-5 flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4"
    >
      <div class="flex items-start gap-3">
        <Inbox class="w-5 h-5 text-alpharo-600 shrink-0 mt-0.5" />
        <div>
          <div class="flex items-center flex-wrap gap-2">
            <h2 class="text-sm font-semibold text-slate-900">Pengajuan Pesanan Baru dari Rekanan Client</h2>
            <span class="px-2 py-0.5 rounded-md text-xs font-semibold bg-white text-amber-700 border border-slate-200">
              {{ pendingClientOrders.length }} Pengajuan Menunggu
            </span>
          </div>
          <p class="text-xs text-slate-600 mt-0.5">
            Instansi sekolah/rekanan telah mengajukan daftar kebutuhan barang mandiri. Tinjau spesifikasi, ketersediaan stok, dan lakukan konfirmasi penerimaan untuk diteruskan ke Direktur.
          </p>
        </div>
      </div>
      <div class="flex items-center gap-2 shrink-0">
        <button
          type="button"
          class="ui-btn ui-btn-secondary ui-btn-sm"
          @click="statusFilter = statusFilter === 'Diajukan Client' ? '' : 'Diajukan Client'"
        >
          <Filter class="w-3.5 h-3.5" />
          <span>{{ statusFilter === 'Diajukan Client' ? 'Tampilkan Semua Order' : 'Filter Pengajuan Client' }}</span>
        </button>
      </div>
    </div>

    <!-- QUICK STATUS TABS (FULL-WIDTH WRAP, NO HORIZONTAL SCROLL, ANTI BOX-IN-BOX) -->
    <div
      role="group"
      aria-label="Filter status pesanan"
      class="flex flex-wrap items-center gap-x-2 gap-y-2.5 mb-4"
    >
      <button
        v-for="tab in statusTabs"
        :key="tab.value || 'all'"
        type="button"
        :aria-pressed="statusFilter === tab.value"
        :class="['ui-tab px-3 py-1.5 gap-1.5 min-h-[34px]', statusFilter === tab.value ? 'ui-tab-active' : '']"
        @click="statusFilter = tab.value"
      >
        <span>{{ tab.label }}</span>
        <span class="ui-count">{{ tab.count }}</span>
      </button>
    </div>

    <!-- ORDERS TABLE -->
    <div class="ui-panel bg-white rounded-xl border border-slate-200 overflow-hidden">
      <div class="px-4 py-3 bg-slate-50/70 border-b border-slate-200 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <div class="flex flex-wrap items-center gap-2">
          <h2 class="text-sm font-semibold text-slate-900">Daftar Pesanan Proyek</h2>
          <span class="ui-count">{{ filteredOrders.length }}</span>
          <button
            v-if="statusFilter || searchQuery.trim()"
            type="button"
            class="ml-1 text-xs font-medium text-alpharo-600 hover:text-alpharo-700 hover:underline cursor-pointer"
            @click="statusFilter = ''; searchQuery = ''"
          >
            Reset filter
          </button>
        </div>

        <div class="relative w-full sm:w-72 lg:w-80 shrink-0">
          <Search class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" />
          <input
            v-model="searchQuery"
            type="text"
            aria-label="Cari nomor order, instansi client, atau proyek"
            placeholder="Cari no. order, instansi, proyek..."
            class="w-full pl-9 pr-8 py-1.5 min-h-[36px] text-[13px] rounded-lg border border-slate-300 bg-white focus:outline-hidden focus:ring-2 focus:ring-alpharo-600/20 focus:border-alpharo-600"
          />
          <button
            v-if="searchQuery"
            type="button"
            aria-label="Hapus pencarian"
            class="ui-icon-btn ui-btn-ghost absolute right-0.5 top-1/2 -translate-y-1/2"
            @click="searchQuery = ''"
          >
            <X class="w-3.5 h-3.5" />
          </button>
        </div>
      </div>
      <div class="overflow-x-auto">
        <table class="ui-table-wide ui-table w-full text-left text-[13px] border-collapse">
          <thead>
            <tr class="bg-slate-50 border-b border-slate-200 text-slate-600 font-semibold uppercase text-xs tracking-wider">
              <th class="py-3 px-4 min-w-[140px] whitespace-nowrap">No. Order</th>
              <th class="py-3 px-4 min-w-[200px]">Instansi & Proyek</th>
              <th class="py-3 px-4 whitespace-nowrap">Tanggal</th>
              <th class="py-3 px-4 text-right whitespace-nowrap">Nilai Transaksi</th>
              <th class="py-3 px-4 text-center whitespace-nowrap min-w-[120px]">Status</th>
              <th class="py-3 px-4 text-right whitespace-nowrap">Aksi</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-100">
            <tr
              v-for="order in filteredOrders"
              :key="order.id"
              :class="[
                isClientPortalPending(order) ? 'bg-alpharo-50/30 hover:bg-alpharo-50/60' : 'hover:bg-slate-50/70',
                'transition-colors'
              ]"
            >
              <td class="py-3.5 px-4 font-mono font-semibold text-slate-900 whitespace-nowrap">
                <div class="flex flex-col items-start gap-1">
                  <span>{{ order.orderNumber }}</span>
                  <div v-if="order.isHold">
                    <span class="inline-flex items-center px-2 py-0.5 rounded-md text-xs font-semibold bg-rose-50 text-rose-700 border border-rose-200 whitespace-nowrap">
                      Ditahan Direktur
                    </span>
                  </div>
                </div>
              </td>
              <td class="py-3.5 px-4">
                <span class="font-semibold text-slate-900 block">{{ order.clientName }}</span>
                <span class="text-xs text-slate-500 block truncate max-w-xs">{{ order.projectName }}</span>
                <span v-if="isClientPortalPending(order) && order.contactPerson" class="text-xs text-alpharo-700 font-medium block mt-0.5">
                  Pemohon: {{ order.contactPerson }}
                </span>
                <span v-if="order.marketingName" class="text-xs text-slate-500 inline-block mt-0.5">
                  PIC Marketing: {{ order.marketingName }}
                </span>
              </td>
              <td class="py-3.5 px-4 text-slate-600 whitespace-nowrap">
                {{ order.date }}
              </td>
              <td class="py-3.5 px-4 text-right font-semibold font-mono tabular-nums text-slate-900 whitespace-nowrap">
                Rp {{ (order.grandTotal || 0).toLocaleString('id-ID') }}
              </td>
              <td class="py-3.5 px-4 text-center">
                <StatusBadge :status="order.status" />
                <p
                  v-if="order.serverManaged && order.status === 'Draft'"
                  class="mt-1 text-xs font-medium"
                  :class="orderDraftSubstatus(order).tone"
                >
                  {{ orderDraftSubstatus(order).label }}
                </p>
                <div v-if="order.status === 'Draft' && order.revisionNotes" class="mt-1.5 max-w-[260px] mx-auto text-left rounded-md border border-amber-200 bg-amber-50/70 px-2 py-1">
                  <span class="block text-xs font-semibold text-amber-800">Perlu Revisi Direktur</span>
                  <p class="text-xs text-amber-900 line-clamp-2" :title="`Instruksi Direktur: ${order.revisionNotes}`">{{ order.revisionNotes }}</p>
                </div>
              </td>
              <td class="py-3.5 px-4 text-right whitespace-nowrap">
                <div class="flex items-center justify-end gap-1.5">
                  <template v-if="['Draft', 'Diajukan Client'].includes(order.status) || (!order.serverManaged && order.status === 'Menunggu Verifikasi')">
                    <button
                      v-if="isClientPortalPending(order)"
                      type="button"
                      class="ui-btn ui-btn-primary ui-btn-sm"
                      title="Tinjau rincian pengajuan portal client, lengkapi data SPJ, terima atau tolak pengajuan"
                      :disabled="orderSync.busy || orderSync.loading"
                      @click="openReviewModal(order)"
                    >
                      <ClipboardCheck class="w-3.5 h-3.5" />
                      <span>Tinjau Pengajuan</span>
                    </button>
                    <span
                      v-else-if="isWaitingWarehouseAcc(order)"
                      class="inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg text-xs font-semibold bg-amber-50 text-amber-800 border border-amber-200"
                      title="Pesanan sudah diajukan ke Warehouse. Menunggu Warehouse melengkapi stok dan klik ACC Stok Siap."
                    >
                      <Clock class="w-3.5 h-3.5" />
                      <span>Menunggu ACC WH</span>
                    </span>
                    <button
                      v-else-if="needsWarehouseRequest(order)"
                      type="button"
                      class="ui-btn ui-btn-secondary ui-btn-sm"
                      title="Stok barang kurang — ajukan pemenuhan stok ke Warehouse terlebih dahulu"
                      :disabled="orderSync.busy || orderSync.loading"
                      @click="requestWarehouse(order)"
                    >
                      <Send class="w-3.5 h-3.5" />
                      <span>Ajukan ke Warehouse</span>
                    </button>
                    <button
                      v-else
                      type="button"
                      class="ui-btn ui-btn-tonal ui-btn-sm"
                      :title="requiresDirector(order)
                        ? `Stok siap — nilai >= Rp 5.000.000 (Rp ${Number(order.grandTotal || 0).toLocaleString('id-ID')}) wajib diajukan ke Direktur untuk approval`
                        : `Stok siap — nilai < Rp 5.000.000 (Rp ${Number(order.grandTotal || 0).toLocaleString('id-ID')}) langsung diteruskan ke Finance (Siap Invoice)`"
                      :disabled="orderSync.busy || orderSync.loading"
                      @click="submitVerification(order)"
                    >
                      <Send class="w-3.5 h-3.5" />
                      <span>{{ requiresDirector(order) ? 'Ajukan ke Direktur' : 'Teruskan ke Finance' }}</span>
                    </button>
                  </template>

                  <button
                    type="button"
                    class="ui-icon-btn ui-btn-ghost"
                    title="Lihat Rincian Barang & Monitoring Order"
                    :aria-label="`Lihat rincian order ${order.orderNumber}`"
                    @click="viewDetail(order)"
                  >
                    <Eye class="w-4 h-4" />
                  </button>
                </div>
              </td>
            </tr>

            <tr v-if="filteredOrders.length === 0">
              <td colspan="6" class="py-12 text-center text-slate-500"><div class="ui-empty-state">
                Tidak ada data order yang sesuai.
              </div></td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>

    <!-- MODAL REVIEW & ACCEPTANCE PENGAJUAN CLIENT -->
    <Modal
      v-model="reviewModalOpen"
      :title="`Tinjau & Terima Pengajuan Pesanan: ${reviewOrder?.orderNumber || ''}`"
      :subtitle="`Pengajuan kebutuhan mandiri oleh ${reviewOrder?.clientName || ''} (${reviewOrder?.contactPerson || ''})`"
      size="2xl"
    >
      <div v-if="reviewOrder" class="space-y-5">
        <!-- HEADER SUMMARY -->
        <div class="pb-4 border-b border-slate-200 flex flex-col sm:flex-row items-start sm:items-center justify-between gap-3">
          <div class="flex items-start gap-2.5">
            <ClipboardCheck class="w-5 h-5 text-alpharo-600 shrink-0 mt-0.5" />
            <div>
              <div class="flex items-center flex-wrap gap-2">
                <span class="text-[13px] font-semibold text-slate-900">{{ reviewOrder.projectName }}</span>
                <span class="px-2 py-0.5 rounded-md text-xs font-semibold bg-white text-alpharo-700 border border-slate-200">
                  Pengajuan Rekanan Client
                </span>
              </div>
              <p class="text-xs text-slate-600 mt-0.5">
                Tanggal Pengajuan: <strong class="text-slate-800">{{ reviewOrder.date }}</strong> &bull; Pemohon: <strong class="text-slate-800">{{ reviewOrder.contactPerson || reviewOrder.submittedBy || '-' }}</strong>
              </p>
            </div>
          </div>
          <div class="text-right shrink-0">
            <span class="text-xs font-medium text-slate-500 block">Estimasi Nilai</span>
            <span class="text-base font-semibold font-mono tabular-nums text-slate-900">
              Rp {{ reviewGrandTotal.toLocaleString('id-ID') }}
            </span>
          </div>
        </div>

        <!-- SECTION 1: PROFIL CLIENT & DETAIL PENGIRIMAN -->
        <div class="pb-4 border-b border-slate-200 space-y-3">
          <h2 class="text-sm font-semibold text-slate-800 flex items-center gap-2">
            <span class="w-5 h-5 rounded-full bg-slate-900 text-white flex items-center justify-center text-xs">1</span>
            Data Instansi, PIC & Lokasi Pengiriman
          </h2>

          <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 sm:divide-x sm:divide-slate-200 text-[13px]">
            <div class="space-y-1">
              <span class="text-xs font-medium text-slate-500 block">Instansi & PIC</span>
              <p class="font-semibold text-slate-800 mt-0.5">{{ reviewOrder.clientName }}</p>
              <p class="text-slate-600 flex items-center gap-1.5 mt-1">
                <User class="w-3.5 h-3.5 text-slate-400" />
                <span>{{ reviewOrder.contactPerson || '-' }}</span>
              </p>
              <p class="text-slate-600 flex items-center gap-1.5 mt-0.5">
                <Phone class="w-3.5 h-3.5 text-slate-400" />
                <a
                  v-if="formatWaPhone(reviewOrder.phone)"
                  :href="`https://wa.me/${formatWaPhone(reviewOrder.phone)}`"
                  target="_blank"
                  rel="noopener noreferrer"
                  class="text-alpharo-600 font-semibold hover:underline flex items-center gap-1"
                >
                  {{ reviewOrder.phone }}
                  <ExternalLink class="w-3 h-3" />
                </a>
                <span v-else>{{ reviewOrder.phone || '-' }}</span>
              </p>
              <p class="text-slate-600 flex items-center gap-1.5 mt-0.5">
                <Mail class="w-3.5 h-3.5 text-slate-400" />
                <span>{{ reviewOrder.email || '-' }}</span>
              </p>
            </div>

            <div class="sm:pl-4 space-y-1">
              <span class="text-xs font-medium text-slate-500 block">Lokasi & Target Pengiriman</span>
              <p class="text-slate-700 flex items-start gap-1.5 mt-1 leading-relaxed">
                <MapPin class="w-3.5 h-3.5 text-slate-400 shrink-0 mt-0.5" />
                <span>{{ reviewOrder.address || '-' }}</span>
              </p>
              <div class="flex items-center justify-between pt-2 mt-2 border-t border-slate-100">
                <span class="text-slate-500">Target Tanggal Kirim:</span>
                <span class="font-semibold text-slate-800">{{ reviewOrder.targetDeliveryDate || 'Fleksibel' }}</span>
              </div>
              <div class="flex items-center justify-between mt-1">
                <span class="text-slate-500">Tingkat Urgensi:</span>
                <span
                  class="px-2 py-0.5 rounded-md text-xs font-semibold border border-slate-200 bg-white"
                  :class="reviewOrder.urgency === 'Mendesak' ? 'text-rose-700' : 'text-slate-700'"
                >
                  {{ reviewOrder.urgency || 'Normal' }}
                </span>
              </div>
            </div>
          </div>

          <!-- CATATAN KHUSUS & BERKAS DARI CLIENT -->
          <div v-if="reviewOrder.notes || reviewOrder.supportingDocument" class="pt-3 border-t border-slate-100 text-[13px] space-y-2">
            <div v-if="reviewOrder.notes">
              <span class="text-xs font-medium text-slate-500 block">Catatan Kebutuhan Client</span>
              <p class="text-slate-700 italic mt-0.5">"{{ reviewOrder.notes }}"</p>
            </div>
            <div v-if="reviewOrder.supportingDocument" class="flex items-center justify-between pt-2 border-t border-slate-100">
              <span class="text-slate-600 flex items-center gap-1.5">
                <FileText class="w-4 h-4 text-slate-500" />
                <span>Lampiran Dokumen Rekanan: <strong>{{ reviewOrder.supportingDocument }}</strong></span>
              </span>
              <span class="text-xs font-semibold text-green-700 bg-white px-2 py-0.5 rounded-md border border-slate-200">
                Tersedia
              </span>
            </div>
          </div>
        </div>

        <!-- SECTION 2: REVIEW DAFTAR ITEM & VERIFIKASI STOK GUDANG -->
        <div class="pb-4 border-b border-slate-200 space-y-3">
          <div class="flex items-center justify-between">
            <h2 class="text-sm font-semibold text-slate-800 flex items-center gap-2">
              <span class="w-5 h-5 rounded-full bg-slate-900 text-white flex items-center justify-center text-xs">2</span>
              Review Barang & Pengecekan Ketersediaan Stok Gudang
            </h2>
            <span class="text-xs text-slate-500 font-medium">
              {{ reviewForm.items.length }} Item Dipesan
            </span>
          </div>

          <div class="border-y border-slate-200 overflow-x-auto">
            <table class="ui-table w-full text-left text-[13px]">
              <thead class="bg-slate-50 text-slate-600 font-semibold text-xs border-b border-slate-200">
                <tr>
                  <th class="p-2.5">Barang & Spesifikasi</th>
                  <th class="p-2.5 text-center">Status Stok Gudang</th>
                  <th class="p-2.5 text-center">Qty Diminta</th>
                  <th class="p-2.5 text-right">Harga Satuan (Rp)</th>
                  <th class="p-2.5 text-right">Total (Rp)</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-slate-100">
                <tr v-for="(it, idx) in reviewForm.items" :key="idx" class="hover:bg-slate-50">
                  <td class="p-2.5">
                    <div class="font-semibold text-slate-800">{{ it.name }}</div>
                    <div class="text-xs font-mono text-slate-500 mt-0.5">{{ it.sku }}</div>
                    <div v-if="it.specs" class="text-xs text-slate-500 italic mt-0.5">
                      Spec: {{ it.specs }}
                    </div>
                  </td>
                  <td class="p-2.5 text-center whitespace-nowrap">
                    <span
                      class="px-2 py-0.5 rounded-md text-xs font-semibold"
                      :class="getStockInfo(it.sku, it.qty).class"
                    >
                      {{ getStockInfo(it.sku, it.qty).label }}
                    </span>
                  </td>
                  <td class="p-2.5 text-center whitespace-nowrap">
                    <span class="font-semibold text-slate-900">{{ it.qty }}</span>
                    <span class="text-slate-500 ml-1 text-xs">{{ it.unit }}</span>
                  </td>
                  <td class="p-2.5 text-right">
                    <input
                      v-model.number="it.price" step="0.01" min="0.01"
                      type="number"
                      :aria-label="`Harga satuan ${it.name}`"
                      class="w-28 px-2.5 py-1.5 text-right text-xs rounded-lg border border-slate-300 font-mono font-semibold"
                      title="Ubah harga satuan bila ada negosiasi / kesepakatan"
                    />
                  </td>
                  <td class="p-2.5 text-right font-mono font-semibold tabular-nums text-slate-800 whitespace-nowrap">
                    Rp {{ ((it.qty || 0) * (it.price || 0)).toLocaleString('id-ID') }}
                  </td>
                </tr>
              </tbody>
            </table>
          </div>

          <!-- RINGKASAN KALKULASI NILAI -->
          <div class="text-[13px] space-y-1.5 max-w-sm ml-auto">
            <div class="flex justify-between text-slate-600">
              <span>Subtotal Item:</span>
              <span class="font-mono tabular-nums">Rp {{ reviewSubtotal.toLocaleString('id-ID') }}</span>
            </div>
            <div class="flex justify-between text-slate-600">
              <span>PPN 11%:</span>
              <span class="font-mono tabular-nums">Rp {{ reviewTax.toLocaleString('id-ID') }}</span>
            </div>
            <div class="pt-1.5 border-t border-slate-200 flex justify-between font-semibold text-sm text-slate-900">
              <span>Total Penawaran:</span>
              <span class="font-mono tabular-nums text-slate-900">Rp {{ reviewGrandTotal.toLocaleString('id-ID') }}</span>
            </div>
          </div>
        </div>

        <!-- SECTION 3: KEPUTUSAN PENERIMAAN MARKETING -->
        <div class="space-y-3">
          <h2 class="text-sm font-semibold text-slate-800 flex items-center gap-2">
            <span class="w-5 h-5 rounded-full bg-slate-900 text-white flex items-center justify-center text-xs">3</span>
            Konfirmasi Keputusan & Tindakan Penerimaan
          </h2>

          <div>
            <label for="marketing-review-notes" class="block text-xs font-medium text-slate-700 mb-1">
              Catatan Telaah Marketing (Akan masuk ke Timeline & Surat Penawaran)
            </label>
            <textarea
              id="marketing-review-notes"
              v-model="reviewForm.notes"
              rows="2"
              required
              class="w-full px-3 py-2 text-[13px] rounded-lg border border-slate-300 focus:outline-hidden focus:ring-2 focus:ring-alpharo-600/20 focus:border-alpharo-600"
              placeholder="Catatan validasi spesifikasi barang, ketersediaan gudang, kesiapan armada..."
            ></textarea>
          </div>

          <div class="space-y-2 pt-1">
            <span class="block text-xs font-medium text-slate-700">Pilih Tindakan Lanjutan:</span>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
              <label
                class="flex items-start gap-2.5 p-3 rounded-xl border cursor-pointer transition-colors"
                :class="reviewForm.actionType === 'verify' ? 'bg-alpharo-50 border-alpharo-600 ring-1 ring-alpharo-600' : 'bg-white border-slate-200'"
              >
                <input
                  v-model="reviewForm.actionType"
                  type="radio"
                  value="verify"
                  class="mt-0.5 text-alpharo-600 focus:ring-alpharo-600"
                />
                <div>
                  <span class="text-[13px] font-semibold text-slate-900 block">
                    {{ reviewGrandTotal >= DIRECTOR_APPROVAL_THRESHOLD ? 'Terima & Ajukan ke Direktur' : 'Terima & Teruskan ke Finance' }}
                  </span>
                  <span class="text-xs text-slate-600 leading-relaxed block mt-0.5">
                    Stok wajib terpenuhi. {{ reviewGrandTotal >= DIRECTOR_APPROVAL_THRESHOLD
                      ? `Pesanan Rp ${reviewGrandTotal.toLocaleString('id-ID')} (>= Rp 5.000.000) memerlukan approval Direktur sebelum diterbitkan invoice.`
                      : `Pesanan Rp ${reviewGrandTotal.toLocaleString('id-ID')} (< Rp 5.000.000) langsung masuk antrean Siap Invoice di Finance tanpa approval Direktur.` }}
                  </span>
                </div>
              </label>

              <label
                class="flex items-start gap-2.5 p-3 rounded-xl border cursor-pointer transition-colors"
                :class="reviewForm.actionType === 'draft' ? 'bg-alpharo-50 border-alpharo-600 ring-1 ring-alpharo-600' : 'bg-white border-slate-200'"
              >
                <input
                  v-model="reviewForm.actionType"
                  type="radio"
                  value="draft"
                  class="mt-0.5 text-alpharo-600 focus:ring-alpharo-600"
                />
                <div>
                  <span class="text-[13px] font-semibold text-slate-900 block">Terima & Simpan ke Draft SPH</span>
                  <span class="text-xs text-slate-600 leading-relaxed block mt-0.5">
                    Status menjadi <strong>Draft</strong> untuk penyusunan surat penawaran harga formal sebelum diajukan untuk persetujuan.
                  </span>
                </div>
              </label>
            </div>
          </div>
        </div>

        <!-- FOOTER BUTTONS -->
        <div class="flex flex-col sm:flex-row items-center justify-between gap-3 pt-2">
          <button
            type="button"
            class="ui-btn ui-btn-danger-ghost"
            @click="openRejectPrompt"
          >
            <XCircle class="w-4 h-4" />
            <span>Tolak / Minta Klarifikasi</span>
          </button>

          <div class="flex flex-wrap items-center gap-2">
            <button
              type="button"
              class="ui-btn ui-btn-ghost"
              @click="reviewModalOpen = false"
            >
              Tutup
            </button>
            <Link
              v-if="reviewOrder"
              :href="reviewOrder.serverManaged ? `/marketing/orders/${reviewOrder.id}/edit` : `/marketing/orders/create?fromOrderId=${reviewOrder.id}`"
              class="ui-btn ui-btn-secondary"
              @click="reviewModalOpen = false"
            >
              <ClipboardCheck class="w-4 h-4" />
              <span>Buka di Form Order</span>
            </Link>
            <button
              type="button"
              :disabled="reviewSubmitting"
              class="ui-btn ui-btn-primary"
              @click="executeAcceptOrder"
            >
              <CheckCircle2 class="w-4 h-4" />
              <span>{{ reviewSubmitting ? 'Memproses...' : 'Konfirmasi Terima & Proses' }}</span>
            </button>
          </div>
        </div>
      </div>
    </Modal>

    <!-- REJECT PROMPT MODAL -->
    <Modal
      v-model="rejectPromptOpen"
      title="Tolak / Minta Klarifikasi Pengajuan Client"
      subtitle="Berikan alasan spesifik kepada pihak sekolah/rekanan pemohon"
      size="md"
    >
      <div class="space-y-4 text-[13px]">
        <p class="pb-3 border-b border-slate-200 text-rose-700 font-medium">
          Pengajuan {{ reviewOrder?.orderNumber }} ({{ reviewOrder?.clientName }}) akan ditolak dan notifikasi resmi dikirimkan ke kontak PIC.
        </p>

        <div>
          <label for="marketing-reject-reason" class="block text-xs font-medium text-slate-700 mb-1">
            Alasan Penolakan / Catatan Klarifikasi <span class="text-rose-600">*</span>
          </label>
          <textarea
            id="marketing-reject-reason"
            v-model="rejectReason"
            rows="3"
            placeholder="Contoh: Spesifikasi barang custom tidak dapat dipenuhi sebelum target tanggal kirim..."
            class="w-full px-3 py-2 text-[13px] rounded-lg border border-slate-300 focus:ring-2 focus:ring-rose-500/20 focus:border-rose-500"
          ></textarea>
        </div>

        <div class="flex justify-end gap-2 pt-2">
          <button
            type="button"
            class="ui-btn ui-btn-secondary"
            @click="rejectPromptOpen = false"
          >
            Batal
          </button>
          <button
            type="button"
            :disabled="rejectSubmitting"
            class="ui-btn ui-btn-danger"
            @click="executeRejectOrder"
          >
            {{ rejectSubmitting ? 'Memproses...' : 'Kirim Penolakan' }}
          </button>
        </div>
      </div>
    </Modal>

    <ConfirmationDialog
      v-model="submitConfirmOpen"
      :title="requiresDirector(orderToSubmit) ? 'Ajukan Pesanan ke Direktur?' : 'Teruskan Pesanan ke Finance (Siap Invoice)?'"
      :message="requiresDirector(orderToSubmit)
        ? `Total nilai pesanan adalah Rp ${Number(orderToSubmit?.grandTotal || 0).toLocaleString('id-ID')} (>= Rp 5.000.000). Sesuai alur PROBIS TO-BE, pesanan ini wajib memperoleh persetujuan Direktur terlebih dahulu sebelum Finance menerbitkan invoice.`
        : `Total nilai pesanan adalah Rp ${Number(orderToSubmit?.grandTotal || 0).toLocaleString('id-ID')} (< Rp 5.000.000). Sesuai alur PROBIS TO-BE, pesanan di bawah Rp 5.000.000 langsung diteruskan ke Finance (Siap Invoice) tanpa memerlukan approval Direktur.`"
      :confirm-text="requiresDirector(orderToSubmit) ? 'Ajukan ke Direktur' : 'Teruskan ke Finance'"
      variant="warning"
      @confirm="executeSubmission"
      @cancel="submitConfirmOpen = false"
    />

    <!-- ORDER DETAIL & MONITORING DRAWER -->
    <Drawer
      v-model="detailDrawerOpen"
      :title="`Rincian & Monitoring Order: ${selectedOrder?.orderNumber || ''}`"
      :subtitle="`${selectedOrder?.clientName || ''} • ${selectedOrder?.projectName || ''}`"
      size="lg"
    >
      <div v-if="selectedOrder" class="space-y-5 text-[13px]">
        <!-- BANNER KHUSUS PENGAJUAN CLIENT -->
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
          <div class="flex items-center gap-2 shrink-0">
            <Link
              :href="selectedOrder.serverManaged ? `/marketing/orders/${selectedOrder.id}/edit` : `/marketing/orders/create?fromOrderId=${selectedOrder.id}`"
              class="ui-btn ui-btn-primary ui-btn-sm"
              @click="detailDrawerOpen = false"
            >
              <ClipboardCheck class="w-3.5 h-3.5" />
              <span>Proses Order</span>
            </Link>
            <button
              type="button"
              class="ui-btn ui-btn-secondary ui-btn-sm"
              @click="openReviewModal(selectedOrder); detailDrawerOpen = false;"
            >
              Tinjau Detail
            </button>
          </div>
        </div>

        <!-- BANNER DITAHAN DIREKTUR -->
        <div v-if="selectedOrder.isHold" class="pb-4 border-b border-slate-200 border-l-2 border-l-rose-600 pl-3 text-slate-800">
          <div class="font-semibold text-[13px] flex items-center gap-1.5 text-rose-700">
            <Ban class="w-4 h-4 text-rose-600 shrink-0" />
            <span>Pengiriman Ditahan oleh Direktur</span>
          </div>
          <p class="mt-1 text-xs text-slate-700">Alasan: <strong>{{ selectedOrder.holdReason }}</strong></p>
          <span class="text-xs text-slate-500 block mt-0.5">Ditetapkan oleh {{ selectedOrder.holdBy }} pada {{ selectedOrder.holdDate }}</span>
        </div>

        <!-- RINGKASAN STATUS & NILAI TRANSAKSI -->
        <div class="flex items-center justify-between pb-4 border-b border-slate-200">
          <div>
            <span class="text-slate-500 block text-xs">Status Verifikasi Order</span>
            <div class="mt-1"><StatusBadge :status="selectedOrder.status" /></div>
          </div>
          <div class="text-right">
            <span class="text-slate-500 block text-xs">Total Transaksi</span>
            <span class="text-base font-semibold font-mono tabular-nums text-slate-900 mt-1 block">
              Rp {{ Number(selectedOrder.grandTotal || selectedOrder.nilaiProject || 0).toLocaleString('id-ID') }}
            </span>
          </div>
        </div>

        <!-- SECTION 1: INFORMASI CLIENT & PROYEK -->
        <div class="pb-4 border-b border-slate-200">
          <h2 class="text-sm font-semibold text-slate-800 mb-2.5 flex items-center gap-1.5">
            <User class="w-4 h-4 text-slate-500" />
            Informasi Client & Proyek
          </h2>
          <div class="space-y-1.5">
            <div class="flex justify-between gap-3">
              <span class="text-slate-500">Nama Client:</span>
              <span class="font-semibold text-slate-800 text-right">{{ selectedOrder.clientName }}</span>
            </div>
            <div class="flex justify-between gap-3">
              <span class="text-slate-500">Nama Proyek:</span>
              <span class="font-semibold text-slate-800 text-right">{{ selectedOrder.projectName }}</span>
            </div>
            <div class="flex justify-between gap-3">
              <span class="text-slate-500">Tanggal Pengajuan:</span>
              <span class="font-mono text-slate-800">{{ selectedOrder.date }}</span>
            </div>
            <div class="flex justify-between gap-3">
              <span class="text-slate-500">Dibuat Oleh:</span>
              <span class="text-slate-800">{{ selectedOrder.submittedBy }}</span>
            </div>
            <div v-if="selectedOrder.marketingName" class="flex justify-between gap-3">
              <span class="text-slate-500">PIC Marketing:</span>
              <span class="font-semibold text-slate-800">{{ selectedOrder.marketingName }}</span>
            </div>
            <div v-if="selectedOrder.contactPerson || getClientPIC(selectedOrder.clientId)" class="flex justify-between gap-3">
              <span class="text-slate-500">PIC Pemesan:</span>
              <span class="text-slate-800 font-medium text-right">
                {{ selectedOrder.contactPerson || getClientPIC(selectedOrder.clientId) }} ({{ selectedOrder.phone || getClientPhone(selectedOrder.clientId) || '-' }})
              </span>
            </div>
            <div v-if="selectedOrder.address || getClientAddress(selectedOrder.clientId)" class="flex justify-between gap-3">
              <span class="text-slate-500">Alamat Pengiriman:</span>
              <span class="text-slate-800 text-right max-w-xs">{{ selectedOrder.address || getClientAddress(selectedOrder.clientId) }}</span>
            </div>
          </div>
        </div>

        <!-- SECTION 2: RINCIAN ITEM BARANG / JASA -->
        <div class="pb-4 border-b border-slate-200">
          <div class="flex items-center justify-between mb-2">
            <h2 class="text-sm font-semibold text-slate-800 flex items-center gap-1.5">
              <FileText class="w-4 h-4 text-slate-500" />
              Item Barang / Jasa Dipesan
            </h2>
            <span class="text-xs font-medium text-slate-500">{{ (selectedOrder.items || []).length }} Jenis Barang</span>
          </div>
          <div class="border-y border-slate-200 overflow-x-auto">
            <table class="ui-table w-full text-left">
              <thead class="bg-slate-50 border-b border-slate-200 font-semibold text-slate-600">
                <tr>
                  <th class="p-2.5">Barang</th>
                  <th class="p-2.5 text-center">Qty</th>
                  <th class="p-2.5 text-right">Harga Satuan</th>
                  <th class="p-2.5 text-right">Total</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-slate-100">
                <tr v-for="it in (selectedOrder.items || [])" :key="it.sku || it.name">
                  <td class="p-2.5">
                    <span class="font-medium text-slate-800">{{ it.name }}</span>
                    <span class="block text-xs text-slate-500 font-mono">{{ it.sku || '-' }}</span>
                  </td>
                  <td class="p-2.5 text-center font-semibold text-slate-700">{{ it.qty }} {{ it.unit || 'Unit' }}</td>
                  <td class="p-2.5 text-right font-mono tabular-nums">Rp {{ (Number(it.price) || 0).toLocaleString('id-ID') }}</td>
                  <td class="p-2.5 text-right font-semibold font-mono tabular-nums text-slate-900">
                    Rp {{ (Number(it.total) || (Number(it.qty || 0) * Number(it.price || 0))).toLocaleString('id-ID') }}
                  </td>
                </tr>
              </tbody>
              <tfoot class="bg-slate-50 border-t border-slate-200">
                <tr>
                  <td colspan="3" class="p-2.5 text-right font-semibold text-slate-700">Grand Total:</td>
                  <td class="p-2.5 text-right font-semibold font-mono tabular-nums text-slate-900 text-sm">
                    Rp {{ Number(selectedOrder.grandTotal || selectedOrder.nilaiProject || 0).toLocaleString('id-ID') }}
                  </td>
                </tr>
              </tfoot>
            </table>
          </div>
          <div v-if="selectedOrder.stockReadiness" class="mt-3 space-y-1 text-xs text-slate-600">
            <p class="font-semibold text-slate-800">Alokasi stok: {{ selectedOrder.stockReadiness.status }}</p>
            <p v-for="item in selectedOrder.stockReadiness.items" :key="item.sku" class="break-words">
              <template v-if="item.catalogFound === false">{{ stockItemName(item, selectedOrder) }} — belum terdaftar di katalog gudang. Pilih ulang di Edit Order.</template>
              <template v-else>{{ stockItemName(item, selectedOrder) }} — teralokasi {{ item.allocated }}/{{ item.required }}, kurang {{ item.shortage }} {{ item.unit || '' }}.<template v-if="item.pendingProcurementQty"> Dalam pengadaan {{ item.pendingProcurementQty }} {{ item.unit || '' }}.</template></template>
            </p>
          </div>
          <div v-if="selectedOrder.notes || selectedOrder.supportingDocument" class="pt-3 mt-3 border-t border-slate-100 space-y-2">
            <div v-if="selectedOrder.notes">
              <span class="font-medium text-slate-700 text-xs block">Catatan Pesanan:</span>
              <p class="text-slate-700 italic mt-0.5">"{{ selectedOrder.notes }}"</p>
            </div>
            <div v-if="selectedOrder.supportingDocument" class="pt-2 border-t border-slate-100 text-xs text-slate-600 flex items-center justify-between">
              <span>Lampiran Dokumen: <strong>{{ selectedOrder.supportingDocument }}</strong></span>
            </div>
          </div>
        </div>

        <section v-if="selectedOrder.procurement?.length" aria-label="Pengadaan Terkait Pesanan" class="pb-4 border-b border-slate-200 space-y-2.5">
          <h2 class="text-sm font-semibold text-slate-800">Pengadaan Terkait Pesanan</h2>
          <div class="divide-y divide-slate-200">
            <article v-for="request in selectedOrder.procurement || []" :key="request.id || request.request_code" class="min-w-0 space-y-1.5 break-words py-2.5 first:pt-0 last:pb-0">
              <div class="flex flex-wrap justify-between gap-2"><h3 class="font-semibold text-slate-900">{{ request.request_code }}</h3><span class="rounded-md border border-slate-200 bg-white px-2 py-0.5 text-xs font-semibold text-slate-700">{{ procurementStatus(request.status) }}</span></div>
              <p class="text-xs text-slate-600">Diajukan {{ request.request_date }} oleh {{ request.requested_by }}</p>
              <p v-if="request.purchase_code" class="text-xs font-medium text-slate-700">Purchase Order: {{ request.purchase_code }}</p>
              <p v-if="request.requirements_changed && request.status !== 'DIBATALKAN'" class="border-l-2 border-amber-500 pl-2.5 text-xs text-amber-800">Kebutuhan pesanan berubah. Warehouse perlu memeriksa dan menyesuaikan pengajuan.</p>
              <ul class="space-y-1 text-xs text-slate-600"><li v-for="(item, index) in request.items || []" :key="`${item.sku}-${index}`">{{ item.sku }} — {{ item.name }}: {{ item.qty }} {{ item.unit }}</li></ul>
            </article>
          </div>
        </section>

        <!-- SECTION 3: MONITORING KELENGKAPAN DOKUMEN -->
        <div>
          <h2 class="text-sm font-semibold text-slate-800 mb-2 flex items-center gap-1.5">
            <FileText class="w-4 h-4 text-alpharo-600" />
            Kelengkapan Dokumen (PO, Surat Jalan, BAST, Faktur)
          </h2>
          <DocumentChecklist :documents="selectedOrderDocuments" />
        </div>

        <!-- Riwayat proses dan perubahan nilai dalam satu urutan -->
        <section aria-labelledby="order-history-heading">
          <h3 id="order-history-heading" class="text-sm font-semibold text-slate-800 mb-3 flex items-center gap-1.5">
            <Clock class="w-4 h-4 text-alpharo-600" />
            Riwayat Perubahan Pesanan
          </h3>
          <Timeline :timeline="realtimeTimeline">
            <template #event="{ item }">
              <OrderAuditTrail v-if="item.before && item.after" :event="item" />
            </template>
          </Timeline>
        </section>
      </div>

      <template #footer>
        <button
          type="button"
          class="ui-btn ui-btn-secondary"
          @click="detailDrawerOpen = false"
        >
          Tutup
        </button>
        <Link
          v-if="selectedOrder?.status === 'Draft'"
          :href="`/marketing/orders/${selectedOrder.id}/edit`"
          class="ui-btn ui-btn-primary"
          :title="catalogIssues(selectedOrder).length ? 'Perbarui Barang' : 'Edit Order'"
          @click="detailDrawerOpen = false"
        >
          <Pencil class="w-4 h-4" />
          <span>{{ catalogIssues(selectedOrder).length ? 'Perbarui Barang' : 'Edit Order' }}</span>
        </Link>
      </template>
    </Drawer>
  </AppLayout>
</template>

<script setup>
import { ref, reactive, computed, onMounted, watch } from 'vue';
import { useRoute } from '../../navigation';
import AppLayout from '../../components/layout/AppLayout.vue';
import StatusBadge from '../../components/common/StatusBadge.vue';
import Modal from '../../components/common/Modal.vue';
import Drawer from '../../components/common/Drawer.vue';
import ConfirmationDialog from '../../components/common/ConfirmationDialog.vue';
import DocumentChecklist from '../../components/common/DocumentChecklist.vue';
import Timeline from '../../components/common/Timeline.vue';
import OrderAuditTrail from '../../components/common/OrderAuditTrail.vue';
import { store, storeActions, orderSync, DIRECTOR_APPROVAL_THRESHOLD, orderRequiresDirectorApproval } from '../../stores/mockData';
import { orderError } from '../../services/orderWorkflow';
import api from '../../services/api';
import { useToast } from '../../services/toast';
import { calculateItemsTaxTotals } from '../../utils/salesTax';

import {
  Search,
  X,
  Plus,
  Eye,
  Send,
  Pencil,
  ClipboardCheck,
  Inbox,
  Filter,
  CheckCircle2,
  XCircle,
  FileText,
  User,
  Phone,
  Mail,
  MapPin,
  ExternalLink,
  Clock,
  Ban,
} from 'lucide-vue-next';

const route = useRoute();
const toast = useToast();

const searchQuery = ref('');
const statusFilter = ref('');

const detailDrawerOpen = ref(false);

const selectedOrder = ref(null);
const procurementStatus = status => ({ MENUNGGU_FINANCE: 'Menunggu Finance', DIPROSES_PEMBELIAN: 'Dalam pengadaan', DITERIMA_SEBAGIAN: 'Diterima sebagian', PERLU_TINDAK_LANJUT: 'Perlu tindak lanjut', SELESAI: 'Selesai', DIBATALKAN: 'Dibatalkan' })[status] || status;
watch(() => store.orders, orders => {
  if (!detailDrawerOpen.value || !selectedOrder.value?.serverManaged) return;
  const current = orders.find(order => order.orderNumber === selectedOrder.value.orderNumber);
  if (current) selectedOrder.value = current;
  else { detailDrawerOpen.value = false; selectedOrder.value = null; }
});
const submitConfirmOpen = ref(false);
const orderToSubmit = ref(null);

// Review & Acceptance Modal
const reviewModalOpen = ref(false);
const reviewSubmitting = ref(false);
const reviewOrder = ref(null);
const reviewForm = reactive({
  notes: '',
  actionType: 'verify', // 'verify' or 'draft'
  items: [],
});

const rejectPromptOpen = ref(false);
const rejectReason = ref('');
const rejectSubmitting = ref(false);

const formatWaPhone = (rawPhone) => {
  const digits = String(rawPhone || '').replace(/\D/g, '');
  if (!digits) return '';
  if (digits.startsWith('0')) return `62${digits.slice(1)}`;
  if (digits.startsWith('8')) return `62${digits}`;
  return digits;
};

onMounted(async () => {
  if (route.query.filter === 'diajukan') {
    statusFilter.value = 'Diajukan Client';
  }
  try {
    const response = await api.get('/products?per_page=5000');
    if (Array.isArray(response.data.data)) store.products = response.data.data.map(product => ({
      ...product, price: product.sell_price ?? product.price, costPrice: product.hpp ?? product.costPrice,
    }));
  } catch { /* Submission always validates the authoritative inventory on the server. */ }
});

const totalOrdersCount = computed(() => {
  return store.orders.filter((o) => {
    return true;
  }).length;
});

const isClientPortalPending = (order) => Boolean(
  order && (
    order.status === 'Diajukan Client'
    || (order.status === 'Draft' && order.source === 'public_portal' && !order.stockReservedByMarketing)
  )
);

const pendingClientOrders = computed(() => {
  return store.orders
    .filter((o) => isClientPortalPending(o))
    .slice()
    .sort((a, b) => {
      const dateA = a.date || '';
      const dateB = b.date || '';
      if (dateA !== dateB) return dateB.localeCompare(dateA);
      const numA = parseInt(String(a.orderNumber || '').replace(/\D/g, ''), 10) || Number(a.id) || 0;
      const numB = parseInt(String(b.orderNumber || '').replace(/\D/g, ''), 10) || Number(b.id) || 0;
      return numB - numA;
    });
});

const getStatusCount = (status) => {
  return store.orders.filter((o) => {
    return o.status === status;
  }).length;
};

const statusTabs = computed(() => [
  { value: '', label: 'Semua', count: totalOrdersCount.value },
  { value: 'Diajukan Client', label: 'Pengajuan Client', count: pendingClientOrders.value.length },
  { value: 'Draft', label: 'Draft', count: getStatusCount('Draft') },
  { value: 'Menunggu Verifikasi', label: 'Menunggu Verifikasi', count: getStatusCount('Menunggu Verifikasi') },
  { value: 'Siap Invoice', label: 'Siap Invoice', count: getStatusCount('Siap Invoice') },
  { value: 'Menunggu Pembayaran', label: 'Menunggu Pembayaran', count: getStatusCount('Menunggu Pembayaran') },
  { value: 'Lunas', label: 'Lunas', count: getStatusCount('Lunas') },
  { value: 'Selesai', label: 'Selesai', count: getStatusCount('Selesai') },
  { value: 'Ditolak', label: 'Ditolak', count: getStatusCount('Ditolak') },
]);

const filteredOrders = computed(() => {
  return store.orders
    .filter((o) => {
      const q = searchQuery.value.trim().toLowerCase();
      const matchSearch =
        !q ||
        String(o.orderNumber || '').toLowerCase().includes(q) ||
        String(o.clientName || '').toLowerCase().includes(q) ||
        String(o.projectName || '').toLowerCase().includes(q);
      const matchStatus = !statusFilter.value
        || (statusFilter.value === 'Diajukan Client'
          ? isClientPortalPending(o)
          : o.status === statusFilter.value);
      return matchSearch && matchStatus;
    })
    .slice()
    .sort((a, b) => {
      // Urutan orderan terbaru paling atas
      const dateA = a.date || a.createdAt || '';
      const dateB = b.date || b.createdAt || '';
      if (dateA !== dateB) return dateB.localeCompare(dateA);
      const numA = parseInt(String(a.orderNumber || '').replace(/\D/g, ''), 10) || Number(a.id) || 0;
      const numB = parseInt(String(b.orderNumber || '').replace(/\D/g, ''), 10) || Number(b.id) || 0;
      return numB - numA;
    });
});

// Review Modal Calculations
const reviewTotals = computed(() => calculateItemsTaxTotals(
  reviewForm.items || [],
  (it) => Number(it.price || 0),
  (it) => Number(it.qty || 0),
));
const reviewSubtotal = computed(() => reviewTotals.value.subtotal);
const reviewTax = computed(() => reviewTotals.value.tax);
const reviewGrandTotal = computed(() => reviewTotals.value.grandTotal);

// Check stock status for each product
const stockItemName = (item, order) => item.name || order?.items?.find(line => line.sku === item.sku)?.name || 'Barang dalam pesanan';
const catalogIssues = order => (order.stockReadiness?.items || []).filter(item => item.catalogFound === false);
const isWaitingWarehouseAcc = order => Boolean(order?.serverManaged && order.status === 'Draft' && order.warehouseRequestedAt && !order.warehouseApprovedAt);
const needsWarehouseRequest = order => Boolean(
  order?.serverManaged && order.status === 'Draft'
  && !isWaitingWarehouseAcc(order)
  && order.stockReadiness && order.stockReadiness.status !== 'Siap Diajukan'
);
const requiresDirector = (order) => orderRequiresDirectorApproval(order);

const orderDraftSubstatus = (order) => {
  if (isClientPortalPending(order)) return { label: 'Pengajuan Portal · Tinjau Marketing', tone: 'text-alpharo-700' };
  if (catalogIssues(order).length) return { label: 'Perbarui barang katalog', tone: 'text-amber-800' };
  if (isWaitingWarehouseAcc(order)) return { label: 'Menunggu ACC Warehouse', tone: 'text-amber-800' };
  if (order.warehouseApprovedAt && order.stockReadiness?.status === 'Siap Diajukan') {
    return {
      label: requiresDirector(order) ? 'Stok Di-ACC WH · Siap ke Direktur' : 'Stok Di-ACC WH · Siap ke Finance',
      tone: 'text-green-700',
    };
  }
  if (order.stockReadiness?.status === 'Siap Diajukan') {
    return { label: 'Stok Siap Diajukan', tone: 'text-slate-500' };
  }
  return { label: order.stockReadiness?.status || 'Stok Kurang', tone: 'text-amber-800' };
};

const requestWarehouse = async (order) => {
  if (orderSync.busy) return;
  try {
    const result = await storeActions.requestWarehouseStock(order);
    toast.success(`Pesanan ${result.orderNumber} berhasil diajukan ke Warehouse untuk pemenuhan stok.`);
  } catch (error) {
    toast.error(orderError(error));
  }
};

const getStockInfo = (sku, requestedQty) => {
  if (!sku) {
    return {
      status: 'custom',
      label: 'Item Non-Katalog (Khusus)',
      class: 'bg-white text-alpharo-700 border border-slate-200',
    };
  }
  const prod = store.products.find((p) => p.sku === sku);
  if (!prod) {
    return {
      status: 'unknown',
      label: 'Stok Tidak Terdata',
      class: 'bg-slate-50 text-slate-600 border border-slate-200',
    };
  }
  const available = Number(prod.available_stock ?? prod.availableStock ?? prod.stock ?? 0);
  if (available >= requestedQty) {
    return {
      status: 'available',
      label: `Stok Tersedia (${available} ${prod.unit})`,
      class: 'bg-white text-green-700 border border-slate-200',
    };
  }
  return {
    status: 'shortage',
    label: `Stok Menipis (${available}/${requestedQty} ${prod.unit})`,
    class: 'bg-white text-amber-700 border border-slate-200',
  };
};

const openReviewModal = (order) => {
  reviewOrder.value = order;
  reviewForm.notes = 'Spesifikasi telah divalidasi dan sesuai dengan kebutuhan pengadaan rekanan.';
  reviewForm.actionType = 'verify';
  reviewForm.items = JSON.parse(JSON.stringify(order.items || []));
  reviewModalOpen.value = true;
};

const executeAcceptOrder = async () => {
  if (!reviewOrder.value || reviewSubmitting.value) return;
  reviewSubmitting.value = true;
  try {
    const result = await storeActions.acceptClientOrder(reviewOrder.value.id, {
      notes: reviewForm.notes,
      actionType: reviewForm.actionType,
      items: reviewForm.items,
    });

    reviewModalOpen.value = false;
    if (reviewForm.actionType === 'draft') {
      toast.success(`Pesanan ${reviewOrder.value.orderNumber} berhasil disimpan ke Draft Penawaran SPH.`);
    } else if (result.status === 'Menunggu Verifikasi') {
      toast.success(`Pesanan ${result.orderNumber} (>= Rp 5.000.000) berhasil diajukan ke Direktur untuk proses approval.`);
    } else if (result.status === 'Siap Invoice') {
      toast.success(`Pesanan ${result.orderNumber} (< Rp 5.000.000) langsung diteruskan ke Finance (Siap Invoice).`);
    } else {
      toast.info(`Pesanan ${result.orderNumber} diterima sebagai Draft. Stok gudang belum mencukupi, silakan klik Ajukan ke Warehouse.`);
    }
  } catch (error) {
    toast.error(orderError(error));
  } finally {
    reviewSubmitting.value = false;
  }
};

const openRejectPrompt = () => {
  rejectReason.value = '';
  rejectPromptOpen.value = true;
};

const executeRejectOrder = async () => {
  if (!reviewOrder.value || rejectSubmitting.value) return;
  if (!rejectReason.value.trim()) {
    toast.error('Mohon isi alasan penolakan / klarifikasi pesanan.');
    return;
  }

  rejectSubmitting.value = true;
  try {
    await storeActions.rejectClientOrder(reviewOrder.value.id, rejectReason.value);
    const rejectedNumber = reviewOrder.value.orderNumber;
    rejectPromptOpen.value = false;
    reviewModalOpen.value = false;
    toast.info(`Pengajuan ${rejectedNumber} ditolak dengan catatan.`);
  } catch (error) {
    toast.error(orderError(error));
  } finally {
    rejectSubmitting.value = false;
  }
};

const selectedOrderDocuments = computed(() => {
  const o = selectedOrder.value;
  if (!o) return {};
  const base = o.documents || {};
  const hasApproval = Boolean(o.approvalDate || ['Siap Invoice', 'Menunggu Pembayaran', 'Lunas', 'Selesai'].includes(o.status));
  const hasInvoice = Boolean(o.invoice?.invoiceNumber);
  const shippedEvent = (o.timeline || []).find((ev) => /dikirim|pengiriman/i.test(String(ev.stage || '')));
  const receivedEvent = (o.timeline || []).find((ev) => /diterima pemesan|bast/i.test(String(ev.stage || '')));

  return {
    po: base.po?.exists ? base.po : {
      exists: hasApproval,
      number: o.docNumbers?.penawaran || (hasApproval ? `SPK-${o.projectId || o.orderNumber}` : '-'),
      status: hasApproval ? 'Disetujui' : 'Belum Dibuat',
      date: o.approvalDate ? String(o.approvalDate).slice(0, 10) : '-',
      file: null,
    },
    faktur: base.faktur?.exists ? base.faktur : {
      exists: hasInvoice,
      number: o.invoice?.invoiceNumber || o.docNumbers?.faktur || '-',
      status: hasInvoice ? (o.invoice?.status || 'Terbit') : 'Belum Dibuat',
      date: o.invoice?.invoiceDate || '-',
      file: null,
    },
    suratJalan: base.suratJalan?.exists ? base.suratJalan : {
      exists: Boolean(shippedEvent || o.status === 'Selesai'),
      number: o.docNumbers?.suratJalan || (shippedEvent ? `SJ-${o.orderNumber}` : '-'),
      status: shippedEvent || o.status === 'Selesai' ? 'Terbit' : 'Belum Dibuat',
      date: shippedEvent?.timestamp ? String(shippedEvent.timestamp).slice(0, 10) : '-',
      file: null,
    },
    bast: base.bast?.exists ? base.bast : {
      exists: Boolean(receivedEvent || o.status === 'Selesai'),
      number: receivedEvent || o.status === 'Selesai' ? `BAST-${o.projectId || o.orderNumber}` : '-',
      status: receivedEvent || o.status === 'Selesai' ? 'Lengkap' : 'Belum Dibuat',
      date: receivedEvent?.timestamp ? String(receivedEvent.timestamp).slice(0, 10) : '-',
      file: null,
    },
  };
});

const submitVerification = async (order) => {
  if (orderSync.busy) return;
  try {
    const currentOrder = store.orders.find(o => o.orderNumber === order.orderNumber) || order;
    if (['Menunggu Verifikasi', 'Siap Invoice', 'Disetujui', 'Diproses', 'Selesai'].includes(currentOrder.status)) {
      toast.info(`Pesanan ${currentOrder.orderNumber} saat ini berstatus ${currentOrder.status}.`);
      return;
    }
    const saved = currentOrder.serverManaged ? currentOrder : await storeActions.saveOrderDraft({ ...currentOrder, status: 'Draft' });
    orderToSubmit.value = await storeActions.checkOrderStock(saved);
    const missing = catalogIssues(orderToSubmit.value);
    if (missing.length) {
      const name = stockItemName(missing[0], orderToSubmit.value);
      throw new Error(`Barang belum terdaftar: ${name}${missing.length > 1 ? ` dan ${missing.length - 1} lainnya` : ''}. Pilih ulang di Edit Order.`);
    }
    if (orderToSubmit.value.stockReadiness?.status !== 'Siap Diajukan') {
      const shortages = orderToSubmit.value.stockReadiness?.items.filter(item => item.shortage > 0)
        .map(item => `${stockItemName(item, orderToSubmit.value)} (${item.shortage}${item.unit ? ` ${item.unit}` : ''})`).join(', ');
      throw new Error(`Stok kurang: ${shortages}.`);
    }
    submitConfirmOpen.value = true;
  } catch (error) { toast.error(orderError(error)); }
};

const executeSubmission = async () => {
  if (orderSync.busy || !orderToSubmit.value) return;
  try {
    const result = await storeActions.submitOrderForVerification(orderToSubmit.value.id);
    submitConfirmOpen.value = false;
    toast.success(
      result.status === 'Menunggu Verifikasi'
        ? `Pesanan ${result.orderNumber} (>= Rp 5.000.000) berhasil diajukan ke Direktur (Menunggu Verifikasi).`
        : `Pesanan ${result.orderNumber} (< Rp 5.000.000) langsung diteruskan ke Finance (Siap Invoice).`
    );
  } catch (error) { toast.error(orderError(error)); }
};

// Timeline Real-Time Generator: STRICT SINGLE ACTIVE STEP (Hanya Tepat 1 Tahap Berjalan)
const realtimeTimeline = computed(() => {
  const o = selectedOrder.value;
  if (!o) return [];

  if (o.serverManaged) {
    const stages = { Draft: 'Pemeriksaan stok dan pengajuan Marketing', 'Menunggu Verifikasi': 'Menunggu persetujuan Direktur', 'Siap Invoice': 'Pemeriksaan final dan penerbitan invoice oleh Finance', 'Menunggu Pembayaran': 'Menunggu pembayaran Customer' };
    return [...(o.timeline || []), ...(stages[o.status] ? [{ stage: stages[o.status], user: '-', timestamp: '-', status: 'in_progress', notes: o.status === 'Menunggu Verifikasi' ? 'Invoice belum dapat diterbitkan sebelum Direktur menyetujui.' : 'Melanjutkan proses sesuai hak akses.' }] : [])];
  }
  const status = o.status;
  const isHold = o.isHold;
  const isDiajukan = status === 'Diajukan Client';

  // Helper mencari catatan asli jika ada di history o.timeline
  const findLogged = (terms) => {
    if (!o.timeline || !Array.isArray(o.timeline)) return null;
    return o.timeline.find((t) => terms.some((term) => (t.stage || '').toLowerCase().includes(term.toLowerCase())));
  };

  const logCreated = findLogged(['dibuat', 'pengajuan']);
  const logVerif = findLogged(['verifikasi', 'review']);
  const logApproved = findLogged(['disetujui']);
  const logRejected = findLogged(['ditolak']);
  const logDoc = findLogged(['dokumen', 'po', 'surat jalan']);
  const logWarehouse = findLogged(['gudang', 'dipenuhi', 'alokasi']);
  const logShipment = findLogged(['kirim', 'ekspedisi']);
  const logBast = findLogged(['bast', 'diterima', 'serah terima']);
  const logInvoice = findLogged(['invoice']);
  const logPayment = findLogged(['pembayaran', 'lunas']);
  const logCompleted = findLogged(['selesai']);

  // Logika Penentuan EXACTLY ONE ACTIVE STEP:
  // Step 0: Pembuatan / Pengajuan Order
  // Step 1: Verifikasi & Approval Direktur (atau Validasi Marketing untuk Diajukan Client)
  // Step 2: Penerbitan Dokumen PO & Administrasi
  // Step 3: Alokasi Stok & Pemenuhan Gudang
  // Step 4: Pengiriman & Serah Terima (BAST)
  // Step 5: Penagihan Invoice & Pelunasan
  // Step 6: Pesanan Selesai Tuntas
  // Step 7: All Completed (status 'Selesai')
  let activeStep = 0;

  const isPoReady = o.documents?.po && o.documents.po.status === 'Lengkap';
  const isWarehouseDone = o.fulfillmentStatus === 'Selesai';
  const isBastDone = (o.documents?.bast && o.documents.bast.status === 'Lengkap') || ['Menunggu Pembayaran', 'Selesai'].includes(status);

  if (status === 'Draft') {
    activeStep = 0;
  } else if (status === 'Diajukan Client') {
    activeStep = 1; // Validasi Marketing & Pengajuan ke Direktur
  } else if (status === 'Menunggu Verifikasi') {
    activeStep = 1; // Sedang di meja Direktur
  } else if (status === 'Ditolak') {
    activeStep = 1; // Berhenti di penolakan Direktur
  } else if (status === 'Disetujui') {
    if (!isPoReady) {
      activeStep = 2; // Sedang penerbitan Dokumen PO & Administrasi
    } else {
      activeStep = 3; // PO sudah ada, sedang Alokasi Gudang
    }
  } else if (status === 'Diproses') {
    if (!isWarehouseDone && !isBastDone) {
      activeStep = 3; // Masih alokasi gudang
    } else if (!isBastDone) {
      activeStep = 4; // Gudang beres, sedang Pengiriman & Menunggu BAST
    } else {
      activeStep = 5; // BAST selesai, sedang Invoice
    }
  } else if (status === 'Menunggu Pembayaran') {
    activeStep = 5; // Sedang penagihan Invoice & menunggu pelunasan
  } else if (status === 'Selesai') {
    activeStep = 7; // Seluruh tahap 0 s/d 6 tuntas (completed)
  }

  // Fungsi penentu status tahap: Menjamin HANYA TEPAT SATU yang 'in_progress'
  const getStepStatus = (stepIdx) => {
    if (status === 'Ditolak' && stepIdx === 1) return 'rejected';
    if (stepIdx < activeStep) return 'completed';
    if (stepIdx === activeStep) {
      if (isHold && stepIdx >= 2) return 'pending'; // Jika di-hold, tahap berikutnya pending
      return 'in_progress';
    }
    return 'pending';
  };

  const list = [];

  // ----------------------------------------------------
  // TAHAP 0: PENGAJUAN / PEMBUATAN ORDER
  // ----------------------------------------------------
  if (isDiajukan) {
    list.push({
      stage: 'Pengajuan Mandiri oleh Rekanan Client',
      user: o.contactPerson ? `${o.contactPerson} (${o.clientName})` : o.clientName,
      timestamp: logCreated?.timestamp || (o.date ? `${o.date} 09:30` : 'Hari ini'),
      status: 'completed',
      notes: o.notes || 'Daftar kebutuhan sarana diajukan langsung melalui Portal Rekanan Sekolah.',
    });
    // Tahap 1 untuk Diajukan Client adalah Review Marketing
    list.push({
      stage: 'Review & Validasi Tim Marketing',
      user: 'Tim Marketing Alpharo',
      timestamp: activeStep === 1 ? 'Sedang Berjalan' : (logVerif?.timestamp || `${o.date} 10:00`),
      status: getStepStatus(1),
      notes: activeStep === 1
        ? 'Marketing sedang memverifikasi spesifikasi barang dan ketersediaan stok fisik gudang sebelum diajukan untuk persetujuan.'
        : 'Spesifikasi barang dan estimasi kebutuhan telah divalidasi oleh Marketing.',
    });
  } else {
    list.push({
      stage: 'Order Dibuat oleh Marketing',
      user: o.submittedBy || 'Budi Hartono (Marketing)',
      timestamp: logCreated?.timestamp || (o.date ? `${o.date} 09:00` : 'Hari ini'),
      status: getStepStatus(0),
      notes: activeStep === 0
        ? 'Rincian spesifikasi barang sedang disusun oleh marketing dalam status Draft.'
        : (logCreated?.notes || 'Pesanan pengadaan barang/jasa berhasil diregistrasi di sistem.'),
    });

    // ----------------------------------------------------
    // TAHAP 1: VERIFIKASI & APPROVAL DIREKTUR (Untuk Order Non-Client)
    // ----------------------------------------------------
    if (status === 'Ditolak') {
      list.push({
        stage: 'Verifikasi Direktur (Ditolak)',
        user: o.approvedBy || logRejected?.user || 'Ir. Alpharo Wijaya (Direktur)',
        timestamp: o.approvalDate || logRejected?.timestamp || o.date,
        status: 'rejected',
        notes: o.approvalNotes || logRejected?.notes || 'Pengajuan pesanan ditolak oleh Direktur. Proses pengadaan dihentikan.',
      });
      return list; // Berhenti di tahap penolakan
    } else {
      list.push({
        stage: activeStep < 1 ? 'Verifikasi & Approval Direktur' : 'Verifikasi Direktur (Disetujui)',
        user: 'Ir. Alpharo Wijaya (Direktur)',
        timestamp: activeStep === 1 ? 'Sedang Berjalan' : (o.approvalDate || logApproved?.timestamp || `${o.date} 10:15`),
        status: getStepStatus(1),
        notes: activeStep < 1
          ? 'Menunggu pengajuan resmi masuk ke meja Direktur.'
          : activeStep === 1
            ? (logVerif?.notes || 'Berkas pengadaan berada di meja Direktur untuk penelaahan margin dan persetujuan pengadaan.')
            : (o.approvalNotes || logApproved?.notes || 'Pengajuan disetujui penuh oleh Direktur untuk diproses ke administrasi dan gudang.'),
      });
    }
  }

  // ----------------------------------------------------
  // BANNER / NODE HOLD OLEH DIREKTUR (JIKA ADA)
  // ----------------------------------------------------
  if (isHold) {
    list.push({
      stage: 'Pengiriman Ditahan Direktur (Hold)',
      user: o.holdBy || 'Ir. Alpharo Wijaya (Direktur)',
      timestamp: o.holdDate || 'Hari ini',
      status: 'rejected',
      notes: `Pengiriman dan proses dihentikan sementara. Alasan: ${o.holdReason || 'Penyelesaian kewajiban administrasi/pembayaran.'}`,
    });
  }

  // ----------------------------------------------------
  // TAHAP 2: PENERBITAN DOKUMEN PO & ADMINISTRASI
  // ----------------------------------------------------
  const poDoc = o.documents?.po;
  list.push({
    stage: 'Penerbitan Dokumen PO & Surat Jalan',
    user: logDoc?.user || 'Siti Rahmawati (Administrasi)',
    timestamp: isPoReady ? (poDoc?.date || logDoc?.timestamp || `${o.date} 11:30`) : (activeStep === 2 ? 'Sedang Berjalan' : '-'),
    status: getStepStatus(2),
    notes: getStepStatus(2) === 'completed'
      ? (isPoReady ? `PO resmi (${poDoc?.number || 'PO'}) dan Surat Jalan telah diterbitkan.` : 'Dokumen administrasi PO telah disiapkan.')
      : getStepStatus(2) === 'in_progress'
        ? 'Tim Administrasi sedang memproses berkas PO resmi dan kelengkapan surat jalan.'
        : 'Akan diproses setelah order mendapatkan approval dari Direktur.',
  });

  // ----------------------------------------------------
  // TAHAP 3: ALOKASI GUDANG (WAREHOUSE)
  // ----------------------------------------------------
  list.push({
    stage: 'Alokasi Stok & Pemenuhan Gudang',
    user: logWarehouse?.user || 'Agus Santoso (Warehouse)',
    timestamp: getStepStatus(3) === 'completed' ? (logWarehouse?.timestamp || `${o.date} 13:45`) : (activeStep === 3 ? 'Sedang Berjalan' : '-'),
    status: getStepStatus(3),
    notes: getStepStatus(3) === 'completed'
      ? 'Seluruh item barang telah dialokasikan, diuji kualitasnya (QC), dan siap didistribusikan.'
      : getStepStatus(3) === 'in_progress'
        ? 'Tim warehouse sedang mempersiapkan fisik barang, pengujian mutu (QC), dan pengepakan di loading dock.'
        : 'Menunggu penerbitan nomor PO dan instruksi alokasi stok dari Administrasi.',
  });

  // ----------------------------------------------------
  // TAHAP 4: PENGIRIMAN & BAST
  // ----------------------------------------------------
  const bastDoc = o.documents?.bast;
  list.push({
    stage: 'Pengiriman & Berita Acara Serah Terima (BAST)',
    user: getStepStatus(4) === 'completed' ? (logBast?.user || 'Client & Tim Logistik') : (activeStep === 4 ? 'Tim Ekspedisi / Driver' : 'Tim Logistik & Client'),
    timestamp: getStepStatus(4) === 'completed' ? (bastDoc?.date || logBast?.timestamp || `${o.date} 16:00`) : (activeStep === 4 ? (logShipment?.timestamp || 'Dalam Perjalanan') : '-'),
    status: getStepStatus(4),
    notes: getStepStatus(4) === 'completed'
      ? `Barang telah diterima di lokasi dan dokumen Berita Acara Serah Terima (${bastDoc?.number || 'BAST'}) telah ditandatangani sah.`
      : getStepStatus(4) === 'in_progress'
        ? (isHold ? 'Pengiriman ditahan sementara oleh Direktur.' : 'Armada pengiriman sedang dalam perjalanan menuju lokasi instansi client.')
        : 'Menunggu penyelesaian pengepakan barang dari bagian gudang.',
  });

  // ----------------------------------------------------
  // TAHAP 5: PENAGIHAN INVOICE & PEMBAYARAN
  // ----------------------------------------------------
  const inv = (store.invoices || []).find((i) => i.orderNumber === o.orderNumber);
  list.push({
    stage: status === 'Selesai' ? 'Penagihan Invoice & Pelunasan' : 'Penagihan Invoice & Pembayaran',
    user: logPayment?.user || 'Dewi Lestari (Finance)',
    timestamp: getStepStatus(5) === 'completed' ? (logPayment?.timestamp || `${o.date} 17:00`) : (activeStep === 5 ? (logInvoice?.timestamp || 'Menunggu Pembayaran') : '-'),
    status: getStepStatus(5),
    notes: getStepStatus(5) === 'completed'
      ? 'Seluruh tagihan invoice telah lunas 100% dan bukti transfer kas telah diverifikasi.'
      : getStepStatus(5) === 'in_progress'
        ? (inv ? `Invoice ${inv.invoiceNumber} telah diterbitkan. Jatuh tempo: ${inv.dueDate}. Sisa tagihan: Rp ${Number(inv.remainingAmount || 0).toLocaleString('id-ID')}.` : 'Invoice tagihan resmi telah diterbitkan dan menunggu proses pembayaran client.')
        : 'Invoice akan diterbitkan setelah konfirmasi serah terima fisik barang (BAST) terlaksana.',
  });

  // ----------------------------------------------------
  // TAHAP 6: PESANAN SELESAI TUNTAS
  // ----------------------------------------------------
  list.push({
    stage: 'Pesanan Selesai Tuntas',
    user: 'Sistem & Direktur',
    timestamp: status === 'Selesai' ? (logCompleted?.timestamp || `${o.date} 17:30`) : '-',
    status: getStepStatus(6),
    notes: status === 'Selesai'
      ? 'Order resmi selesai secara paripurna: barang telah diterima dengan baik dan pembayaran lunas.'
      : 'Order akan ditutup setelah seluruh serah terima barang dan pembayaran tuntas 100%.',
  });

  return list;
});

const viewDetail = (order) => {
  selectedOrder.value = order;
  detailDrawerOpen.value = true;
};

// Client contact helpers for drawer display
const getClientPIC = (clientId) => {
  const c = (store.clients || []).find((x) => x.id === clientId);
  return c ? c.contactPerson : '-';
};

const getClientPhone = (clientId) => {
  const c = (store.clients || []).find((x) => x.id === clientId);
  return c ? c.phone : '';
};

const getClientAddress = (clientId) => {
  const c = (store.clients || []).find((x) => x.id === clientId);
  return c ? c.address : '-';
};
</script>
