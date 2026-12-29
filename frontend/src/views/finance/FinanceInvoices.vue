<template>
  <AppLayout>
    <template #header>
      <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
          <h1 class="text-2xl font-semibold text-slate-900 tracking-tight">Invoice Tagihan Customer</h1>
          <p class="text-sm text-slate-500 mt-1">
            Terbitkan tagihan proyek, pantau jatuh tempo piutang, dan verifikasi pelunasan Customer.
          </p>
        </div>
        <button
          type="button"
          class="ui-btn ui-btn-primary"
          :disabled="!readyOrders.length || Boolean(orderSync.error)"
          @click="openCreateModal()"
        >
          <Plus class="w-4 h-4" />
          <span>Terbitkan Invoice Baru</span>
        </button>
      </div>
    </template>

    <!-- ANTREAN PESANAN SIAP INVOICE -->
    <div class="mb-5 ui-panel bg-white rounded-xl border border-slate-200 overflow-hidden">
      <div class="px-5 py-3.5 bg-slate-50/70 border-b border-slate-200 flex flex-col sm:flex-row sm:items-center justify-between gap-2">
        <div class="flex items-center flex-wrap gap-2">
          <span class="w-2.5 h-2.5 rounded-full" :class="readyOrders.length > 0 ? 'bg-amber-500' : 'bg-green-600'"></span>
          <h2 id="invoice-queue-heading" class="text-sm font-semibold text-slate-900">Antrean Pesanan Masuk (Siap Diterbitkan Invoice)</h2>
          <span class="ui-count">{{ readyOrders.length }}</span>
        </div>
        <span class="text-slate-500 text-xs">
          Pesanan terverifikasi yang menunggu penerbitan berkas invoice resmi oleh Finance
        </span>
      </div>

      <div v-if="orderSync.error" class="p-6 text-center text-slate-600 text-xs" role="alert">
        {{ orderSync.error }}
        <button type="button" class="ml-2 underline" @click="storeActions.loadOrders()">Muat ulang</button>
      </div>
      <div v-else-if="readyOrders.length > 0" role="region" aria-labelledby="invoice-queue-heading" tabindex="0" class="overflow-x-auto">
        <table class="ui-table-wide ui-table w-full text-left text-[13px] border-collapse">
          <thead>
            <tr class="bg-slate-50 border-b border-slate-200 text-slate-600 font-semibold uppercase text-xs">
              <th class="py-3 px-4">No. Pesanan</th>
              <th class="py-3 px-4">Instansi & Proyek</th>
              <th class="py-3 px-4">Tanggal Pesanan</th>
              <th class="py-3 px-4 text-right">Nilai Transaksi</th>
              <th class="py-3 px-4 text-center">Jalur Verifikasi</th>
              <th class="py-3 px-4 text-center">Status</th>
              <th class="py-3 px-4 text-right">Aksi</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-100">
            <tr v-for="ord in readyOrders" :key="ord.id || ord.orderNumber" class="hover:bg-slate-50/70 transition-colors">
              <td class="py-3.5 px-4 font-mono font-semibold text-slate-900">
                <span class="text-alpharo-700">{{ ord.orderNumber }}</span>
                <span v-if="ord.projectId" class="block text-xs text-slate-500 font-mono">{{ ord.projectId }}</span>
              </td>
              <td class="py-3.5 px-4">
                <div class="font-semibold text-slate-800">{{ ord.clientName }}</div>
                <div class="text-xs text-slate-500">{{ ord.projectName || '-' }}</div>
              </td>
              <td class="py-3.5 px-4 text-slate-600 whitespace-nowrap">{{ ord.date || '-' }}</td>
              <td class="py-3.5 px-4 text-right tabular-nums font-semibold text-slate-900 whitespace-nowrap">
                Rp {{ Number(ord.grandTotal || 0).toLocaleString('id-ID') }}
              </td>
              <td class="py-3.5 px-4 text-center whitespace-nowrap">
                <span
                  v-if="orderRequiresDirectorApproval(ord) || ord.approvalDate"
                  class="text-xs font-medium text-alpharo-700"
                  title="Nilai >= Rp 5.000.000 — telah diverifikasi dan disetujui Direktur"
                >
                  Disetujui Direktur
                </span>
                <span
                  v-else
                  class="text-xs font-medium text-slate-600"
                  title="Nilai < Rp 5.000.000 — langsung diteruskan ke Finance tanpa approval Direktur sesuai PROBIS TO-BE"
                >
                  Langsung Finance (&lt; 5 Juta)
                </span>
              </td>
              <td class="py-3.5 px-4 text-center whitespace-nowrap">
                <StatusBadge status="Siap Invoice" />
              </td>
              <td class="py-3.5 px-4 text-right whitespace-nowrap">
                <div class="flex flex-wrap items-center justify-end gap-1.5">
                  <button
                    type="button"
                    class="ui-btn ui-btn-ghost ui-btn-sm"
                    title="Lihat Rincian Pesanan"
                    @click="openOrderDrawer(ord)"
                  >
                    <Eye class="w-3.5 h-3.5" />
                    <span>Rincian</span>
                  </button>
                  <button
                    type="button"
                    class="ui-btn ui-btn-tonal ui-btn-sm"
                    title="Terbitkan Invoice untuk pesanan ini"
                    @click="openCreateModal(ord)"
                  >
                    <FileText class="w-3.5 h-3.5" />
                    <span>Terbitkan Invoice</span>
                  </button>
                </div>
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <!-- Jika antrean pesanan kosong -->
      <div v-else-if="orderSync.loading" class="p-6 text-center text-slate-600 text-xs" role="status">
        Memuat pesanan…
      </div>
      <div v-else class="p-6 text-center text-slate-500 text-xs">
        <CheckCircle2 class="w-6 h-6 text-green-600 mx-auto mb-1.5" />
        <p class="font-medium text-slate-700 text-[13px]">Tidak ada pesanan baru yang menunggu penerbitan invoice.</p>
        <p class="text-slate-500 text-[13px] mt-0.5">Pesanan baru yang diajukan oleh Marketing akan otomatis muncul di antrean ini.</p>
      </div>
    </div>

    <!-- FILTER STATUS PEMBAYARAN INVOICE (MARKETING TAB STANDARD) -->
    <div role="group" aria-label="Status invoice" class="flex flex-wrap items-center gap-x-2 gap-y-2.5 mb-4">
      <button
        v-for="st in ['Semua', 'Belum Dibayar', 'Lunas', 'Jatuh Tempo']"
        :key="st"
        type="button"
        :aria-pressed="activeFilter === st"
        :class="['ui-tab', activeFilter === st ? 'ui-tab-active' : '']"
        @click="activeFilter = st"
      >
        <span>{{ st }}</span>
        <span class="ui-count">{{ invoiceTabCount(st) }}</span>
      </button>
    </div>

    <!-- INVOICES TABLE -->
    <div class="ui-panel bg-white rounded-xl border border-slate-200 overflow-hidden">
      <div class="px-4 py-3 bg-slate-50/70 border-b border-slate-200 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <div class="flex flex-wrap items-center gap-2">
          <h2 id="issued-invoices-heading" class="font-semibold text-slate-900 text-sm">Daftar Tagihan Invoice Terbit</h2>
          <span class="ui-count">{{ filteredInvoices.length }}</span>
          <button
            v-if="activeFilter !== 'Semua' || invoiceSearch.trim()"
            type="button"
            class="ml-1 text-xs font-medium text-alpharo-600 hover:text-alpharo-700 hover:underline cursor-pointer"
            @click="activeFilter = 'Semua'; invoiceSearch = ''"
          >
            Reset filter
          </button>
        </div>

        <div class="relative w-full sm:w-72 lg:w-80 shrink-0">
          <Search class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" />
          <input
            v-model="invoiceSearch"
            type="text"
            aria-label="Cari nomor invoice, nomor pesanan, atau instansi"
            placeholder="Cari no. invoice, pesanan, instansi..."
            class="w-full min-h-[36px] pl-9 pr-8 py-1.5 text-[13px] rounded-lg border border-slate-300 bg-white focus:outline-hidden focus:ring-2 focus:ring-alpharo-600/20 focus:border-alpharo-600"
          />
          <button
            v-if="invoiceSearch"
            type="button"
            aria-label="Hapus pencarian invoice"
            class="ui-icon-btn ui-btn-ghost absolute right-0.5 top-1/2 -translate-y-1/2"
            @click="invoiceSearch = ''"
          >
            <X class="w-3.5 h-3.5" />
          </button>
        </div>
      </div>

      <div role="region" aria-labelledby="issued-invoices-heading" tabindex="0" class="overflow-x-auto">
        <table class="ui-table-wide ui-table w-full text-left text-[13px] border-collapse">
          <thead>
            <tr class="bg-slate-50 border-b border-slate-200 text-slate-600 font-semibold uppercase text-xs">
              <th class="py-3 px-4">No. Invoice</th>
              <th class="py-3 px-4">No. Pesanan</th>
              <th class="py-3 px-4">Instansi / Pelanggan</th>
              <th class="py-3 px-4">Tgl. Terbit</th>
              <th class="py-3 px-4">Jatuh Tempo</th>
              <th class="py-3 px-4 text-right">Total Tagihan</th>
              <th class="py-3 px-4 text-right">Terbayar</th>
              <th class="py-3 px-4 text-right">Sisa Tagihan</th>
              <th class="py-3 px-4 text-center">Status</th>
              <th class="py-3 px-4 text-right">Aksi</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-100">
            <tr v-for="inv in filteredInvoices" :key="inv.id" class="hover:bg-slate-50/70 transition-colors">
              <td class="py-3.5 px-4 font-mono font-semibold text-slate-900">{{ inv.invoiceNumber }}</td>
              <td class="py-3.5 px-4 font-mono text-slate-600">{{ inv.orderNumber }}</td>
              <td class="py-3.5 px-4 font-semibold text-slate-800">{{ inv.clientName }}</td>
              <td class="py-3.5 px-4 text-slate-600 whitespace-nowrap">{{ inv.invoiceDate }}</td>
              <td class="py-3.5 px-4 whitespace-nowrap">
                <span :class="isInvoiceOverdue(inv.dueDate, inv.status) ? 'text-rose-700 font-semibold' : 'text-slate-600'">
                  {{ inv.dueDate }}
                </span>
                <span v-if="isInvoiceOverdue(inv.dueDate, inv.status)" class="block text-xs font-medium text-rose-700">
                  Lewat jatuh tempo
                </span>
              </td>
              <td class="py-3.5 px-4 text-right tabular-nums font-semibold text-slate-900 whitespace-nowrap">
                Rp {{ Number(inv.totalAmount || 0).toLocaleString('id-ID') }}
              </td>
              <td class="py-3.5 px-4 text-right tabular-nums text-slate-900 font-semibold whitespace-nowrap">
                Rp {{ Number(inv.paidAmount || 0).toLocaleString('id-ID') }}
              </td>
              <td class="py-3.5 px-4 text-right tabular-nums text-rose-700 font-semibold whitespace-nowrap">
                Rp {{ Number(inv.remainingAmount || 0).toLocaleString('id-ID') }}
              </td>
              <td class="py-3.5 px-4 text-center">
                <StatusBadge :status="inv.status" />
              </td>
              <td class="py-3.5 px-4 text-right whitespace-nowrap">
                <div class="flex items-center justify-end">
                  <button
                    type="button"
                    class="ui-btn ui-btn-tonal ui-btn-sm"
                    title="Buka rincian invoice, unduh PDF, dan cetak"
                    @click="openDetail(inv)"
                  >
                    <Eye class="w-3.5 h-3.5" />
                    <span>Detail</span>
                  </button>
                </div>
              </td>
            </tr>

            <!-- EMPTY STATE INVOICE TABLE -->
            <tr v-if="filteredInvoices.length === 0">
              <td colspan="10" class="py-10 text-center text-slate-500">
                <div class="flex flex-col items-center justify-center gap-2">
                  <Receipt class="w-8 h-8 text-slate-300 stroke-[1.5]" />
                  <span class="font-semibold text-slate-700 text-[13px]">Belum ada berkas tagihan invoice pada filter "{{ activeFilter }}".</span>
                  <span v-if="readyOrders.length > 0" class="text-xs text-alpharo-700 font-medium">
                    Terdapat <strong>{{ readyOrders.length }} pesanan</strong> pada antrean di atas yang siap diterbitkan invoice.
                  </span>
                  <span v-else class="text-xs text-slate-500">
                    Tagihan resmi yang telah diterbitkan akan tercatat di tabel ini beserta status pembayarannya.
                  </span>
                </div>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>

    <!-- CREATE INVOICE MODAL -->
    <Modal v-model="createModalOpen" title="Terbitkan Invoice Tagihan Baru" subtitle="Tetapkan tanggal penerbitan dan jatuh tempo tagihan" size="lg">
      <form class="space-y-4 text-[13px]" @submit.prevent="saveInvoice">
        <div>
          <label for="invoice-order" class="block text-[13px] font-medium text-slate-700 mb-1">Pilih Pesanan Siap Invoice</label>
          <select id="invoice-order" v-model="form.orderNumber" required class="w-full px-3 py-2 border border-slate-300 rounded-lg bg-white">
            <option disabled value="">Pilih pesanan Siap Invoice</option>
            <option v-for="o in readyOrders" :key="o.orderNumber" :value="o.orderNumber">
              {{ o.orderNumber }} - {{ o.clientName }} (Rp {{ Number(o.grandTotal || 0).toLocaleString('id-ID') }})
            </option>
          </select>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
          <div>
            <label for="invoice-date" class="block text-[13px] font-medium text-slate-700 mb-1">Tanggal Terbit Invoice</label>
            <input id="invoice-date" v-model="form.invoiceDate" type="date" required class="w-full px-3 py-2 border border-slate-300 rounded-lg bg-white" />
          </div>
          <div>
            <label for="invoice-due" class="block text-[13px] font-medium text-slate-700 mb-1">Tanggal Jatuh Tempo</label>
            <input id="invoice-due" v-model="form.dueDate" :min="form.invoiceDate" type="date" required class="w-full px-3 py-2 border border-slate-300 rounded-lg bg-white" />
          </div>
        </div>

        <div class="py-2.5 border-y border-slate-200 flex items-center justify-between">
          <span class="font-medium text-slate-700">Skema Tagihan:</span>
          <span class="font-semibold text-slate-900">Pembayaran Penuh (100%)</span>
        </div>

        <div v-if="reviewOrder" class="space-y-2">
          <p class="font-semibold text-slate-900">{{ reviewOrder.projectName }} · {{ reviewOrder.clientName }}</p>
          <p class="text-[13px] text-slate-600">
            {{ (orderRequiresDirectorApproval(reviewOrder) || reviewOrder.approvalDate) ? 'Disetujui Direktur' : 'Langsung Finance (< Rp 5.000.000)' }} · Stok terpenuhi
          </p>
          <ul class="divide-y divide-slate-200 border-y border-slate-200">
            <li v-for="item in reviewOrder.items" :key="item.sku" class="flex flex-wrap justify-between gap-2 py-1.5">
              <span>{{ item.name }} · {{ item.qty }} {{ item.unit }}</span>
              <span class="tabular-nums">Rp {{ Number(item.price).toLocaleString('id-ID') }} / {{ item.unit }}</span>
            </li>
          </ul>
          <div class="flex justify-between text-slate-600"><span>Subtotal</span><span class="tabular-nums">Rp {{ reviewOrder.subtotal.toLocaleString('id-ID') }}</span></div>
          <div class="flex justify-between text-slate-600"><span>Pajak</span><span class="tabular-nums">Rp {{ reviewOrder.tax.toLocaleString('id-ID') }}</span></div>
          <div class="flex justify-between font-semibold text-slate-900 pt-1.5 border-t border-slate-200">
            <span>Total Nilai Tagihan:</span>
            <span class="tabular-nums text-slate-900">Rp {{ reviewOrder.grandTotal.toLocaleString('id-ID') }}</span>
          </div>
        </div>

        <div class="flex justify-end gap-2 pt-2 border-t border-slate-200">
          <button type="button" class="ui-btn ui-btn-secondary" @click="createModalOpen = false">Batal</button>
          <button type="submit" :disabled="orderSync.busy || !reviewOrder || Boolean(orderSync.error)" class="ui-btn ui-btn-primary">Terbitkan Tagihan</button>
        </div>
      </form>
    </Modal>

    <!-- INVOICE DETAIL DRAWER -->
    <Drawer v-model="detailDrawerOpen" :title="`Invoice: ${selectedInv?.invoiceNumber || ''}`" :subtitle="selectedInv?.clientName || ''" size="md">
      <div v-if="selectedInv" class="space-y-5 text-[13px]">
        <div class="space-y-2">
          <div class="flex justify-between items-center">
            <span class="text-slate-500">Status</span>
            <StatusBadge :status="selectedInv.status" />
          </div>
          <div v-if="selectedInv.paymentMethods?.length && !manualDemoEnabled && selectedInv.paymentSource !== 'manual_demo' && !paymentSummaryLoading && !summaryError" class="flex justify-between gap-3">
            <span class="text-slate-600">Metode pembayaran</span>
            <span>{{ selectedInv.paymentMethods.join(' / ') }}</span>
          </div>
          <div class="flex justify-between">
            <span class="text-slate-600">Total Tagihan:</span>
            <span class="font-semibold tabular-nums text-slate-900">Rp {{ Number(selectedInv?.totalAmount || 0).toLocaleString('id-ID') }}</span>
          </div>
          <div class="flex justify-between">
            <span class="text-slate-600">Telah Dibayar:</span>
            <span class="font-semibold tabular-nums text-slate-900">Rp {{ Number(selectedInv?.paidAmount || 0).toLocaleString('id-ID') }}</span>
          </div>
          <div class="flex justify-between font-semibold text-sm pt-2 border-t border-slate-200">
            <span>Sisa Piutang:</span>
            <span class="tabular-nums text-rose-700">Rp {{ Number(selectedInv?.remainingAmount || 0).toLocaleString('id-ID') }}</span>
          </div>
        </div>

        <InvoiceDeliveryPanel
          v-if="detailDrawerOpen && selectedInv.orderNumber"
          :key="selectedInv.orderNumber"
          :order-number="selectedInv.orderNumber"
        />

        <div class="pt-4 border-t border-slate-200 space-y-2.5">
          <div class="flex items-center justify-between gap-2">
            <span class="font-semibold text-slate-900">Pembayaran invoice</span>
            <Link
              :href="`/finance/payments?search=${encodeURIComponent(selectedInv.invoiceNumber || '')}`"
              class="text-alpharo-600 hover:underline font-semibold text-xs"
            >
              Riwayat pembayaran &rarr;
            </Link>
          </div>
          <p v-if="paymentSummaryLoading" class="text-slate-500 text-[13px]">Memuat status pembayaran…</p>
          <p v-else-if="summaryError" role="alert" class="text-rose-700 text-[13px]">
            {{ summaryError }}
            <button type="button" class="ml-1 underline" @click="openDetail(selectedInv)">Coba lagi</button>
          </p>
          <InvoiceProofReview
            v-else-if="invoiceProof || (manualDemoEnabled && selectedInv.status !== 'Lunas')"
            :key="selectedInv.orderNumber + '-' + (invoiceProof?.id || 0) + '-' + (invoiceProof?.status || '')"
            :invoice="selectedInv" :proof="invoiceProof" :attempt="proofAttempt"
            :allow-review="manualDemoEnabled && !orderSync.error" :payment-time="paymentTime"
            @refresh="openDetail(selectedInv)" @reviewed="reloadReviewedInvoice(selectedInv.orderNumber)"
          />
          <div v-else-if="selectedInv.paymentSource === 'manual_demo'" class="space-y-2">
            <p class="text-slate-600 text-[13px]">Dicatat oleh {{ selectedInv.paidByName }} pada {{ paymentTime(selectedInv.paidAt) }}.</p>
          </div>
          <template v-else-if="invoicePaymentLatest">
            <div class="flex justify-between gap-2">
              <span class="text-slate-500">Status Transaksi</span>
              <StatusBadge :status="invoicePaymentLatest.statusLabel" />
            </div>
            <div class="flex justify-between gap-2">
              <span class="text-slate-500">Metode / Kanal</span>
              <span class="font-semibold text-slate-800">{{ invoicePaymentLatest.paymentMethod }} ({{ invoicePaymentLatest.paymentChannel }})</span>
            </div>
            <div class="flex justify-between gap-2">
              <span class="text-slate-500">Referensi Midtrans</span>
              <span class="font-mono text-slate-700">{{ invoicePaymentLatest.providerOrderId }}</span>
            </div>
            <div v-if="invoicePaymentLatest.vaNumber" class="flex justify-between gap-2">
              <span class="text-slate-500">Nomor VA</span>
              <span class="font-mono font-semibold text-slate-900">{{ invoicePaymentLatest.vaNumber }}</span>
            </div>
          </template>
          <p v-else-if="selectedInv.status === 'Lunas'" class="text-slate-500 text-[13px]">Invoice sudah lunas.</p>
          <p v-else class="text-slate-500 text-[13px]">
            Belum ada instruksi VA/QRIS yang dibuat. Customer dapat memilih metode pembayaran melalui tautan invoice atau Finance dapat membuatnya di menu Pembayaran.
          </p>

          <!-- EMAIL KONFIRMASI PELUNASAN (CAPS-29) -->
          <div
            v-if="selectedInv.status === 'Lunas' && invoicePaymentLatest && !paymentSummaryLoading"
            class="pt-3 border-t border-slate-200 space-y-2 text-xs"
          >
            <div class="flex items-center justify-between gap-2">
              <span class="font-semibold text-slate-800">Email konfirmasi pelunasan</span>
              <span
                v-if="invoicePaymentLatest.confirmationStatus === 'sent'"
                class="font-semibold text-green-700"
              >
                Terkirim
              </span>
              <span
                v-else-if="invoicePaymentLatest.confirmationStatus === 'processing'"
                class="font-semibold text-amber-700"
              >
                Sedang diproses
              </span>
              <span
                v-else-if="invoicePaymentLatest.confirmationStatus === 'needs_check'"
                class="font-semibold text-amber-700"
              >
                Perlu diperiksa
              </span>
              <span v-else class="font-semibold text-rose-700">
                Gagal / Belum terkirim
              </span>
            </div>

            <p v-if="invoicePaymentLatest.confirmationStatus === 'sent'" class="text-slate-600 leading-relaxed">
              Terkirim ke <strong class="text-slate-800">{{ invoicePaymentLatest.confirmationRecipient }}</strong>
              pada {{ paymentTime(invoicePaymentLatest.confirmationSentAt) }}.
            </p>
            <p v-else-if="invoicePaymentLatest.confirmationStatus === 'processing'" class="text-slate-600 leading-relaxed">
              Pengiriman email konfirmasi pelunasan sedang berlangsung. Status pembayaran invoice tetap Lunas.
            </p>
            <p v-else-if="invoicePaymentLatest.confirmationStatus === 'needs_check'" role="alert" class="text-amber-800 leading-relaxed">
              Koneksi ke server email terputus setelah pengiriman dimulai sehingga hasilnya perlu diperiksa di kotak masuk sebelum mencoba ulang agar tidak mengirim email ganda. Status invoice tetap Lunas.
            </p>
            <div v-else class="space-y-2">
              <p class="text-slate-600 leading-relaxed">
                {{ invoicePaymentLatest.confirmationError || 'Email konfirmasi pelunasan belum diterima server email. Status pembayaran invoice tetap Lunas.' }}
              </p>
              <button
                v-if="invoicePaymentLatest.canRetryConfirmation"
                type="button"
                class="ui-btn ui-btn-secondary ui-btn-sm"
                :disabled="retryingConfirmation"
                @click="retryInvoiceConfirmationEmail"
              >
                {{ retryingConfirmation ? 'Mengirim…' : 'Coba kirim lagi' }}
              </button>
            </div>
          </div>
        </div>

        <div class="grid gap-2 sm:grid-cols-3 pt-2 border-t border-slate-200">
          <button
            type="button"
            :disabled="isDownloading || isPreviewLoading"
            class="ui-btn ui-btn-secondary ui-btn-sm"
            @click="printInvoice(selectedInv)"
          >
            <Printer class="w-4 h-4 text-slate-500" />
            <span>{{ isPreviewLoading ? 'Memuat...' : 'Cetak / Pratinjau' }}</span>
          </button>
          <button type="button" :disabled="isDownloading" class="ui-btn ui-btn-secondary ui-btn-sm" @click="downloadInvoice(selectedInv, 'docx')">
            <Download class="w-4 h-4" />
            <span>Unduh Word</span>
          </button>
          <button
            type="button"
            class="ui-btn ui-btn-primary ui-btn-sm"
            :disabled="isDownloading" @click="downloadInvoice(selectedInv)"
          >
            <Download class="w-4 h-4" />
            <span>Unduh PDF</span>
          </button>
        </div>

        <div v-if="selectedInv.remainingAmount > 0" class="pt-1">
          <button
            type="button"
            class="ui-btn ui-btn-secondary w-full"
            @click="remindMarketing(selectedInv)"
          >
            <Bell class="w-4 h-4 text-amber-600" />
            <span>Kirim Pengingat Penagihan ke Marketing</span>
          </button>
        </div>
      </div>
    </Drawer>

    <!-- READY ORDER DETAIL DRAWER -->
    <Drawer v-model="orderDrawerOpen" :title="`Detail Pesanan: ${selectedOrderDrawer?.orderNumber || ''}`" :subtitle="selectedOrderDrawer?.clientName || ''" size="md">
      <div v-if="selectedOrderDrawer" class="space-y-5 text-[13px]">
        <div class="pb-4 border-b border-slate-200 space-y-2.5">
          <div class="flex justify-between items-center">
            <span class="text-slate-500">Status Pesanan</span>
            <StatusBadge :status="selectedOrderDrawer.status" />
          </div>
          <div class="flex justify-between">
            <span class="text-slate-600">ID Project:</span>
            <span class="font-mono font-semibold text-slate-900">{{ selectedOrderDrawer.projectId || '-' }}</span>
          </div>
          <div class="flex justify-between">
            <span class="text-slate-600">Nama Proyek:</span>
            <span class="font-semibold text-slate-900">{{ selectedOrderDrawer.projectName || '-' }}</span>
          </div>
          <div class="flex justify-between">
            <span class="text-slate-600">Tanggal Pesanan:</span>
            <span class="text-slate-900">{{ selectedOrderDrawer.date || '-' }}</span>
          </div>
          <div class="flex justify-between font-semibold text-sm pt-2 border-t border-slate-200">
            <span>Total Nilai Pesanan:</span>
            <span class="tabular-nums text-slate-900 font-semibold">
              Rp {{ Number(selectedOrderDrawer.grandTotal || 0).toLocaleString('id-ID') }}
            </span>
          </div>
        </div>

        <div>
          <h3 class="text-sm font-semibold text-slate-800 mb-2">Daftar Barang Pesanan</h3>
          <div class="border-y border-slate-200 overflow-x-auto">
            <table class="ui-table w-full text-left text-[13px]">
              <thead class="bg-slate-50 text-slate-600 font-semibold uppercase text-xs border-b border-slate-200">
                <tr>
                  <th class="py-2.5 px-3">Barang</th>
                  <th class="py-2.5 px-3 text-center">Jumlah</th>
                  <th class="py-2.5 px-3 text-right">Harga</th>
                  <th class="py-2.5 px-3 text-right">Subtotal</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-slate-100">
                <tr v-for="(it, idx) in selectedOrderDrawer.items || []" :key="idx" class="hover:bg-slate-50/50">
                  <td class="py-2.5 px-3">
                    <div class="font-semibold text-slate-800">{{ it.name }}</div>
                    <div class="text-xs text-slate-500 font-mono">{{ it.sku }}</div>
                  </td>
                  <td class="py-2.5 px-3 text-center whitespace-nowrap">{{ it.qty }} {{ it.unit || 'Unit' }}</td>
                  <td class="py-2.5 px-3 text-right tabular-nums whitespace-nowrap">
                    Rp {{ Number(it.price || 0).toLocaleString('id-ID') }}
                  </td>
                  <td class="py-2.5 px-3 text-right tabular-nums font-semibold text-slate-900 whitespace-nowrap">
                    Rp {{ Number((it.qty || 0) * (it.price || 0)).toLocaleString('id-ID') }}
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>

        <div class="pt-3 border-t border-slate-200">
          <button
            type="button"
            class="ui-btn ui-btn-primary w-full"
            @click="orderDrawerOpen = false; openCreateModal(selectedOrderDrawer);"
          >
            <FileText class="w-4 h-4" />
            <span>Terbitkan Invoice untuk Pesanan Ini</span>
          </button>
        </div>
      </div>
    </Drawer>

    <!-- INVOICE PDF PREVIEW MODAL -->
    <Modal
      v-model="previewModalOpen"
      :title="`Pratinjau Invoice: ${previewInv?.invoiceNumber || ''}`"
      :subtitle="previewInv ? `${previewInv.clientName} • ${previewInv.orderNumber}` : ''"
      size="xl"
    >
      <div class="space-y-3">
        <div v-if="isPreviewLoading" class="h-[68vh] flex flex-col items-center justify-center gap-2 text-xs text-slate-500 bg-slate-50 rounded-lg border border-slate-200">
          <div class="w-6 h-6 border-2 border-alpharo-600 border-t-transparent rounded-full animate-spin"></div>
          <span>Menyiapkan pratinjau PDF invoice...</span>
        </div>
        <iframe
          v-else-if="previewPdfUrl"
          ref="previewIframeRef"
          :src="previewPdfUrl"
          title="Pratinjau PDF Invoice"
          class="w-full h-[68vh] rounded-lg border border-slate-200 bg-slate-100"
        />
        <div class="flex flex-wrap items-center justify-end gap-2 pt-2 border-t border-slate-200">
          <a
            v-if="previewPdfUrl"
            :href="previewPdfUrl"
            target="_blank"
            rel="noopener noreferrer"
            class="ui-btn ui-btn-secondary ui-btn-sm"
          >
            <Eye class="w-4 h-4 text-slate-500" />
            <span>Buka di Tab Baru</span>
          </a>
          <button
            v-if="previewPdfUrl"
            type="button"
            class="ui-btn ui-btn-secondary ui-btn-sm"
            @click="triggerIframePrint"
          >
            <Printer class="w-4 h-4 text-slate-500" />
            <span>Cetak</span>
          </button>
          <button
            v-if="previewInv"
            type="button"
            :disabled="isDownloading"
            class="ui-btn ui-btn-primary ui-btn-sm"
            @click="downloadInvoice(previewInv, 'pdf')"
          >
            <Download class="w-4 h-4" />
            <span>Unduh PDF</span>
          </button>
          <button
            type="button"
            class="ui-btn ui-btn-ghost ui-btn-sm"
            @click="closePreviewModal"
          >
            Tutup
          </button>
        </div>
      </div>
    </Modal>
  </AppLayout>
</template>

<script setup>
import { ref, computed, onMounted, onBeforeUnmount, watch } from 'vue';
import AppLayout from '../../components/layout/AppLayout.vue';
import StatusBadge from '../../components/common/StatusBadge.vue';
import Modal from '../../components/common/Modal.vue';
import Drawer from '../../components/common/Drawer.vue';
import InvoiceDeliveryPanel from './InvoiceDeliveryPanel.vue';
import InvoiceProofReview from './InvoiceProofReview.vue';
import { issuedInvoices, readyInvoiceOrders as readyOrders, storeActions, orderSync, orderRequiresDirectorApproval } from '../../stores/mockData';
import { orderError, orderWorkflow } from '../../services/orderWorkflow';
import { paymentWorkflow } from '../../services/paymentWorkflow';
import { isInvoiceOverdue } from '../../utils/financeSummary';
import { useToast } from '../../services/toast';
import {
  Plus,
  Download,
  Printer,
  Eye,
  FileText,
  CheckCircle2,
  Receipt,
  Bell,
  Search,
  X,
} from 'lucide-vue-next';

const toast = useToast();

onMounted(async () => {
  await storeActions.loadOrders();
  const orderNumber = new URLSearchParams(window.location.search).get('order');
  const invoice = orderNumber && issuedInvoices.value.find(item => item.orderNumber === orderNumber);
  if (invoice) await openDetail(invoice);
});

const activeFilter = ref('Semua');
const invoiceSearch = ref('');
const filteredInvoices = computed(() => {
  const q = invoiceSearch.value.trim().toLowerCase();
  return issuedInvoices.value.filter((i) => {
    const matchStatus = activeFilter.value === 'Semua'
      || (activeFilter.value === 'Jatuh Tempo'
        ? isInvoiceOverdue(i.dueDate, i.status)
        : i.status === activeFilter.value);
    const matchQuery = !q
      || String(i.invoiceNumber || '').toLowerCase().includes(q)
      || String(i.orderNumber || '').toLowerCase().includes(q)
      || String(i.clientName || '').toLowerCase().includes(q);
    return matchStatus && matchQuery;
  });
});

const invoiceTabCount = (status) => {
  if (status === 'Semua') return issuedInvoices.value.length;
  if (status === 'Jatuh Tempo') {
    return issuedInvoices.value.filter((i) => isInvoiceOverdue(i.dueDate, i.status)).length;
  }
  return issuedInvoices.value.filter((i) => i.status === status).length;
};

const createModalOpen = ref(false);
const detailDrawerOpen = ref(false);
const selectedOrderNumber = ref(null);
const selectedInv = computed(() => issuedInvoices.value.find(inv => inv.orderNumber === selectedOrderNumber.value));
const invoiceProof = ref(null);
const proofAttempt = ref(null);
const manualDemoEnabled = ref(false);
const summaryError = ref('');
const dateTime = new Intl.DateTimeFormat('id-ID', { dateStyle: 'medium', timeStyle: 'short', timeZone: 'Asia/Jakarta' });
const paymentTime = value => value ? dateTime.format(new Date(value)) + ' WIB' : '—';

const orderDrawerOpen = ref(false);
const selectedOrderDrawer = ref(null);

const businessDate = new Intl.DateTimeFormat('sv-SE', { timeZone: 'Asia/Jakarta', year: 'numeric', month: '2-digit', day: '2-digit' });
const form = ref({ orderNumber: '', invoiceDate: '', dueDate: '' });
const reviewOrder = computed(() => readyOrders.value.find(order => order.orderNumber === form.value.orderNumber));

const openOrderDrawer = (order) => {
  selectedOrderDrawer.value = order;
  orderDrawerOpen.value = true;
};

const openCreateModal = (targetOrder = null) => {
  const o = (targetOrder && targetOrder.orderNumber) ? targetOrder : readyOrders.value[0];
  form.value = {
    orderNumber: o ? o.orderNumber : '',
    invoiceDate: businessDate.format(new Date()),
    dueDate: businessDate.format(Date.now() + 14 * 86400000),
  };
  createModalOpen.value = true;
};

const saveInvoice = async () => {
  if (orderSync.busy) return;
  try {
    const { delivery } = await storeActions.createInvoice(form.value);
    if (delivery && !delivery.sent) {
      toast.warning('Invoice sudah terbit. Email belum terkirim. Periksa pengiriman pada detail invoice.');
    } else {
      toast.success(delivery ? `Invoice terbit dan email dikirim ke ${delivery.recipient}.` : 'Invoice berhasil diterbitkan.');
    }
    createModalOpen.value = false;
  } catch (error) {
    toast.error(orderError(error));
    if (error.response?.status === 409 || error.response?.status === 422) await storeActions.loadOrders();
  }
};

const invoicePaymentLatest = ref(null);
const paymentSummaryLoading = ref(false);
const retryingConfirmation = ref(false);

let summaryRequest = 0;

const openDetail = async (inv) => {
  if (!inv?.orderNumber) return;
  const request = ++summaryRequest;
  selectedOrderNumber.value = inv.orderNumber;
  manualDemoEnabled.value = false;
  summaryError.value = '';
  invoicePaymentLatest.value = null;
  invoiceProof.value = null;
  proofAttempt.value = null;
  detailDrawerOpen.value = true;
  paymentSummaryLoading.value = true;
  try {
    const res = await paymentWorkflow.forOrder(inv.orderNumber);
    if (request !== summaryRequest) return;
    manualDemoEnabled.value = res.manualDemoEnabled === true;
    invoicePaymentLatest.value = res.latest;
    invoiceProof.value = res.proof;
    proofAttempt.value = res.attempts?.find(payment => payment.id === res.proof?.paymentId);
  } catch (error) {
    if (request === summaryRequest) summaryError.value = orderError(error);
  } finally {
    if (request === summaryRequest) paymentSummaryLoading.value = false;
  }
};

async function reloadReviewedInvoice(orderNumber) {
  await storeActions.loadOrders();
  if (detailDrawerOpen.value && selectedInv.value?.orderNumber === orderNumber) await openDetail(selectedInv.value);
}

async function retryInvoiceConfirmationEmail() {
  const paymentId = invoicePaymentLatest.value?.id;
  const inv = selectedInv.value;
  if (!paymentId || !inv || retryingConfirmation.value) return;
  retryingConfirmation.value = true;
  try {
    const res = await paymentWorkflow.resendConfirmation(paymentId);
    if (res.data) {
      invoicePaymentLatest.value = res.data;
    }
    toast.success(res.message || 'Email konfirmasi pelunasan berhasil dikirim.');
  } catch (error) {
    toast.error(orderError(error));
    if (detailDrawerOpen.value && selectedInv.value?.orderNumber === inv.orderNumber) {
      await openDetail(selectedInv.value);
    }
  } finally {
    retryingConfirmation.value = false;
  }
}

const isDownloading = ref(false);
const isPreviewLoading = ref(false);
const previewModalOpen = ref(false);
const previewPdfUrl = ref('');
const previewInv = ref(null);
const previewIframeRef = ref(null);

const revokePreviewUrl = () => {
  if (previewPdfUrl.value) {
    URL.revokeObjectURL(previewPdfUrl.value);
    previewPdfUrl.value = '';
  }
};

const closePreviewModal = () => {
  previewModalOpen.value = false;
  revokePreviewUrl();
  previewInv.value = null;
};

watch(previewModalOpen, (open) => {
  if (!open) {
    revokePreviewUrl();
    previewInv.value = null;
  }
});

onBeforeUnmount(() => {
  revokePreviewUrl();
});

const downloadInvoice = async (inv, format = 'pdf') => {
  if (!inv) return;
  if (isDownloading.value) return;
  isDownloading.value = true;
  try {
    toast.info(`Menyiapkan ${format === 'docx' ? 'Word' : 'PDF'} invoice ${inv.invoiceNumber}...`);
    await orderWorkflow.downloadInvoice(inv.orderNumber, false, format);
    toast.success(`Invoice ${inv.invoiceNumber} berhasil diunduh.`);
  } catch (error) {
    toast.error('Gagal mengunduh invoice: ' + orderError(error));
  } finally {
    isDownloading.value = false;
  }
};

const printInvoice = async (inv) => {
  if (!inv || isPreviewLoading.value) return;
  isPreviewLoading.value = true;
  previewInv.value = inv;
  revokePreviewUrl();
  previewModalOpen.value = true;
  try {
    const file = await orderWorkflow.fetchInvoiceBlob(inv.orderNumber, 'pdf', true);
    previewPdfUrl.value = file.url;
  } catch (error) {
    previewModalOpen.value = false;
    previewInv.value = null;
    toast.error('Gagal membuka pratinjau invoice: ' + orderError(error));
  } finally {
    isPreviewLoading.value = false;
  }
};

const triggerIframePrint = () => {
  const frameWindow = previewIframeRef.value?.contentWindow;
  if (frameWindow) {
    frameWindow.focus();
    frameWindow.print();
  } else if (previewPdfUrl.value) {
    window.open(previewPdfUrl.value, '_blank', 'noopener,noreferrer');
  }
};

const remindingOrder = ref('');
const remindMarketing = async (inv) => {
  if (!inv || remindingOrder.value === inv.invoiceNumber) return;
  remindingOrder.value = inv.invoiceNumber;
  try {
    await storeActions.sendPaymentReminderToMarketing(
      inv.invoiceNumber,
      `Tagihan invoice ${inv.invoiceNumber} (${inv.clientName}) belum lunas (Sisa: Rp ${Number(inv.remainingAmount || 0).toLocaleString('id-ID')}). Mohon bantu koordinasi dengan PIC client.`
    );
    toast.success(`Pengingat penagihan ${inv.invoiceNumber} berhasil dikirim ke Marketing.`);
  } catch (error) {
    toast.error(orderError(error));
  } finally {
    remindingOrder.value = '';
  }
};
</script>
