<template>
  <AppLayout>
    <template #header>
      <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
          <h1 class="text-2xl font-semibold text-slate-900 tracking-tight">Arus Kas &amp; Mutasi Pembayaran</h1>
          <p class="text-sm text-slate-500 mt-1">
            Pantau mutasi uang masuk dari Customer, pembayaran keluar ke Supplier, dan saldo arus kas bersih.
          </p>
        </div>
        <div role="group" aria-label="Tindakan pembayaran" class="flex flex-wrap items-center gap-2">
          <button
            type="button"
            class="ui-btn ui-btn-secondary"
            :disabled="loading"
            @click="loadAll"
          >
            <RefreshCw class="w-4 h-4" :class="loading ? 'animate-spin' : ''" />
            <span>Muat Ulang</span>
          </button>
          <button
            v-if="paymentDirection === 'customer' && meta && !manualDemoEnabled"
            type="button"
            class="ui-btn ui-btn-primary"
            @click="openInstructionModal"
          >
            <Plus class="w-4 h-4" />
            <span>Buat Instruksi VA / QRIS</span>
          </button>
          <Link
            v-else-if="paymentDirection === 'customer' && manualDemoEnabled"
            href="/finance/invoices"
            class="ui-btn ui-btn-primary"
          >
            Kelola Invoice Customer
          </Link>
          <Link
            v-else-if="paymentDirection === 'supplier'"
            href="/finance/purchases"
            class="ui-btn ui-btn-primary"
          >
            <span>Cek Invoice &amp; Bayar PO</span>
          </Link>
        </div>
      </div>
    </template>

    <!-- ALERT IF GATEWAY NOT CONFIGURED -->
    <div
      v-if="!manualDemoEnabled && meta && !meta.midtransConfigured"
      role="alert"
      class="mb-4 text-xs text-amber-900 bg-amber-50 border border-amber-200 rounded-xl px-4 py-3"
    >
      <strong>Midtrans Server Key belum diisi di <code>backend/.env</code>.</strong>
      Isi <code>MIDTRANS_SERVER_KEY</code> di backend, tetapkan <code>MIDTRANS_IS_PRODUCTION=false</code> untuk Sandbox, lalu jalankan <code>php artisan config:clear</code>.
    </div>

    <!-- CASHFLOW SUMMARY KPI CARDS -->
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 sm:gap-4 mb-5">
      <div class="ui-panel bg-white p-4 rounded-xl border border-slate-200">
        <div class="text-xs font-medium text-slate-500">Total Kas Masuk (Customer)</div>
        <div class="mt-1 text-xl font-semibold tabular-nums text-green-700">
          + Rp {{ cashflowSummary.cashIn.toLocaleString('id-ID') }}
        </div>
        <div class="mt-0.5 text-xs text-slate-500">Pelunasan invoice Customer berstatus Lunas</div>
      </div>
      <div class="ui-panel bg-white p-4 rounded-xl border border-slate-200">
        <div class="text-xs font-medium text-slate-500">Total Kas Keluar (PO Supplier)</div>
        <div class="mt-1 text-xl font-semibold tabular-nums text-rose-700">
          - Rp {{ cashflowSummary.cashOut.toLocaleString('id-ID') }}
        </div>
        <div class="mt-0.5 text-xs text-slate-500">Pembayaran PO Supplier berstatus Lunas</div>
      </div>
      <div class="ui-panel bg-white p-4 rounded-xl border border-slate-200">
        <div class="text-xs font-medium text-slate-500">Arus Kas Bersih (Selisih)</div>
        <div
          class="mt-1 text-xl font-semibold tabular-nums"
          :class="cashflowSummary.netCashflow < 0 ? 'text-rose-700' : 'text-slate-900'"
        >
          {{ cashflowSummary.netCashflow < 0 ? '- ' : '' }}Rp {{ Math.abs(cashflowSummary.netCashflow).toLocaleString('id-ID') }}
        </div>
        <div class="mt-0.5 text-xs text-slate-500">Kas masuk dikurangi kas keluar</div>
      </div>
    </div>

    <!-- DIRECTION SWITCHER & GATEWAY SUMMARY (FLAT, ANTI BOX-IN-BOX) -->
    <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-3 mb-3">
      <div role="group" aria-label="Arah pembayaran" class="inline-flex flex-wrap items-center gap-1 p-1 rounded-lg bg-slate-100 border border-slate-200/90 self-start">
        <button
          type="button"
          :aria-pressed="paymentDirection === 'customer'"
          :class="[
            'inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md text-xs transition-colors cursor-pointer',
            paymentDirection === 'customer'
              ? 'bg-white text-slate-900 font-semibold shadow-2xs'
              : 'text-slate-600 font-medium hover:text-slate-900',
          ]"
          @click="switchDirection('customer')"
        >
          <span>Tagihan Customer (Masuk)</span>
          <span class="ui-count">{{ directionCounts.customer }}</span>
        </button>
        <button
          type="button"
          :aria-pressed="paymentDirection === 'supplier'"
          :class="[
            'inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md text-xs transition-colors cursor-pointer',
            paymentDirection === 'supplier'
              ? 'bg-white text-slate-900 font-semibold shadow-2xs'
              : 'text-slate-600 font-medium hover:text-slate-900',
          ]"
          @click="switchDirection('supplier')"
        >
          <span>Pembayaran PO Supplier (Keluar)</span>
          <span class="ui-count">{{ directionCounts.supplier }}</span>
        </button>
      </div>

      <div v-if="meta" class="flex flex-wrap items-center gap-2 text-xs text-slate-600">
        <span v-if="manualDemoEnabled">Mode simulasi bukti pembayaran ·</span>
        <span v-else-if="meta.midtransConfigured">
          Midtrans <strong class="text-slate-800">{{ meta.midtransEnvironment === 'production' ? 'Production' : 'Sandbox' }}</strong> (VA &amp; QRIS) ·
        </span>
        <span class="tabular-nums font-semibold text-slate-900">
          Total lunas: Rp {{ Number(meta.totalPaidAmount || 0).toLocaleString('id-ID') }}
        </span>
      </div>
    </div>

    <!-- STATUS TABS (MARKETING TAB STANDARD: FULL-WIDTH WRAP, NO OUTER CARD) -->
    <div role="group" aria-label="Status pembayaran" class="flex flex-wrap items-center gap-x-2 gap-y-2.5 mb-4">
      <button
        v-for="tab in statusTabs"
        :key="tab.value"
        type="button"
        :aria-pressed="activeStatus === tab.value"
        :class="['ui-tab', activeStatus === tab.value ? 'ui-tab-active' : '']"
        @click="setStatusFilter(tab.value)"
      >
        <span>{{ tab.label }}</span>
        <span class="ui-count">{{ tab.count }}</span>
      </button>
    </div>

    <!-- PAYMENTS TABLE -->
    <div class="ui-panel bg-white rounded-xl border border-slate-200 overflow-hidden">
      <div class="px-4 py-3 bg-slate-50/70 border-b border-slate-200 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <div class="flex flex-wrap items-center gap-2">
          <h2 class="font-semibold text-slate-900 text-sm">Riwayat Transaksi &amp; Instruksi Pembayaran</h2>
          <span class="ui-count">{{ payments.length }}</span>
          <button
            v-if="activeStatus || searchQuery.trim()"
            type="button"
            class="ml-1 text-xs font-medium text-alpharo-600 hover:text-alpharo-700 hover:underline cursor-pointer"
            @click="activeStatus = ''; searchQuery = ''; loadPayments()"
          >
            Reset filter
          </button>
        </div>

        <div class="relative w-full sm:w-72 lg:w-80 shrink-0">
          <Search class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" />
          <input
            v-model="searchQuery"
            type="text"
            aria-label="Cari nomor invoice, order, atau nomor Virtual Account"
            placeholder="Cari invoice, order, VA..."
            class="w-full pl-9 pr-8 py-1.5 min-h-[36px] text-[13px] rounded-lg border border-slate-300 bg-white focus:outline-hidden focus:ring-2 focus:ring-alpharo-600/20 focus:border-alpharo-600"
            @input="debouncedLoad"
          />
          <button
            v-if="searchQuery"
            type="button"
            aria-label="Hapus pencarian pembayaran"
            class="ui-icon-btn ui-btn-ghost absolute right-0.5 top-1/2 -translate-y-1/2"
            @click="searchQuery = ''; loadPayments()"
          >
            <X class="w-3.5 h-3.5" />
          </button>
        </div>
      </div>

      <div class="overflow-x-auto">
        <table class="ui-table-wide ui-table w-full text-left text-[13px] border-collapse">
          <thead>
            <tr class="bg-slate-50 border-b border-slate-200 text-slate-600 font-semibold uppercase text-xs">
              <th class="py-3 px-4">Referensi Pembayaran</th>
              <th class="py-3 px-4">{{ paymentDirection === 'supplier' ? 'No. Invoice Supplier / PO' : 'No. Invoice' }}</th>
              <th class="py-3 px-4">{{ paymentDirection === 'supplier' ? 'Supplier' : 'Instansi / Client' }}</th>
              <th class="py-3 px-4">Metode / Kanal</th>
              <th class="py-3 px-4 text-right">Nominal</th>
              <th class="py-3 px-4">Waktu / Kedaluwarsa</th>
              <th class="py-3 px-4 text-center">Status</th>
              <th class="py-3 px-4 text-right">Aksi</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-100">
            <tr v-if="loading && !payments.length">
              <td colspan="8" class="py-10 px-4 text-center text-slate-500">Memuat data pembayaran dari server...</td>
            </tr>
            <tr v-else-if="!payments.length">
              <td colspan="8" class="py-10 px-4 text-center text-slate-500">
                {{ paymentDirection === 'supplier'
                  ? 'Belum ada transaksi pembayaran PO ke Supplier untuk filter ini. Bayar tagihan Supplier dari menu Transaksi Pembelian.'
                  : 'Belum ada transaksi pembayaran untuk filter ini.' }}
              </td>
            </tr>
            <tr v-for="pay in payments" :key="pay.id" class="hover:bg-slate-50/70 transition-colors">
              <td class="py-3.5 px-4 font-mono font-semibold text-slate-900 whitespace-nowrap max-w-[210px] truncate" :title="pay.providerOrderId">{{ pay.providerOrderId }}</td>
              <td class="py-3.5 px-4 font-mono text-slate-700 whitespace-nowrap">
                <span class="block max-w-[190px] truncate" :title="paymentDirection === 'supplier' ? pay.supplierInvoiceNumber : pay.invoiceNumber">
                  {{ paymentDirection === 'supplier' ? pay.supplierInvoiceNumber : pay.invoiceNumber }}
                </span>
                <span v-if="paymentDirection === 'supplier' && pay.purchaseCode" class="block text-xs text-slate-500 max-w-[190px] truncate" :title="pay.purchaseCode">{{ pay.purchaseCode }}</span>
              </td>
              <td class="py-3.5 px-4 font-semibold text-slate-800">{{ paymentDirection === 'supplier' ? pay.supplierName : pay.clientName }}</td>
              <td class="py-3.5 px-4">
                <span class="font-semibold text-slate-800">{{ pay.paymentMethod }}</span>
                <span v-if="pay.provider === 'manual_demo'" class="block text-xs text-slate-500">{{ pay.recordedBy }}</span>
                <span v-else class="block text-xs text-slate-500 font-mono">
                  {{ pay.paymentChannel }}<template v-if="pay.vaNumber"> · {{ pay.vaNumber }}</template>
                </span>
              </td>
              <td
                class="py-3.5 px-4 text-right tabular-nums font-semibold whitespace-nowrap"
                :class="pay.status === 'paid' ? (paymentDirection === 'supplier' ? 'text-rose-700' : 'text-green-700') : 'text-slate-900'"
              >
                <span v-if="pay.status === 'paid'">{{ paymentDirection === 'supplier' ? '- ' : '+ ' }}</span>Rp {{ Number(pay.amount || 0).toLocaleString('id-ID') }}
              </td>
              <td class="py-3.5 px-4 text-slate-600 whitespace-nowrap">
                <span v-if="pay.paidAt" class="text-green-700 font-medium">Lunas: {{ formatDateTime(pay.paidAt) }}</span>
                <span v-else-if="pay.expiresAt">Berlaku hingga {{ formatDateTime(pay.expiresAt) }}</span>
                <span v-else>-</span>
              </td>
              <td class="py-3.5 px-4 text-center">
                <StatusBadge :status="pay.statusLabel" />
              </td>
              <td class="py-3.5 px-4 text-right whitespace-nowrap">
                <div class="inline-flex items-center gap-1.5">
                  <Link v-if="paymentDirection === 'customer' && manualDemoEnabled && pay.proofStatus === 'pending' && pay.orderNumber"
                    :href="`/finance/invoices?order=${encodeURIComponent(pay.orderNumber)}`"
                    class="ui-btn ui-btn-secondary ui-btn-sm">
                    Periksa bukti
                  </Link>
                  <Link
                    v-if="paymentDirection === 'supplier' && pay.purchaseCode"
                    :href="`/finance/purchases?po=${encodeURIComponent(pay.purchaseCode)}`"
                    class="ui-btn ui-btn-secondary ui-btn-sm"
                  >
                    Cek Invoice
                  </Link>
                  <button
                    v-if="!manualDemoEnabled && pay.status !== 'paid' && pay.provider !== 'manual_demo'"
                    type="button"
                    :disabled="syncingId === pay.id"
                    class="ui-btn ui-btn-secondary ui-btn-sm"
                    @click="syncPayment(pay)"
                  >
                    {{ syncingId === pay.id ? 'Cek...' : 'Cek Status' }}
                  </button>
                  <button
                    type="button"
                    class="ui-btn ui-btn-tonal ui-btn-sm"
                    @click="openPaymentDetail(pay)"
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

    <!-- CREATE / REISSUE VA/QRIS INSTRUCTION MODAL -->
    <Modal v-model="instructionModalOpen" title="Buat / Tampilkan Ulang Instruksi Pembayaran" subtitle="Generate nomor Virtual Account atau kode QRIS melalui Midtrans Core API" size="md">
      <form class="space-y-4 text-[13px]" @submit.prevent="submitInstruction">
        <div>
          <label for="midtrans-invoice-select" class="block text-[13px] font-medium text-slate-700 mb-1">Pilih Invoice Belum Lunas</label>
          <select id="midtrans-invoice-select" v-model="form.orderNumber" required class="w-full px-3 py-2 border border-slate-300 rounded-lg bg-white">
            <option value="" disabled>Pilih invoice...</option>
            <option v-for="inv in unpaidInvoices" :key="inv.orderNumber" :value="inv.orderNumber">
              {{ inv.invoiceNumber }} — {{ inv.clientName }} (Rp {{ Number(inv.totalAmount || 0).toLocaleString('id-ID') }})
            </option>
          </select>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
          <div>
            <label for="midtrans-method" class="block text-[13px] font-medium text-slate-700 mb-1">Metode Pembayaran</label>
            <select id="midtrans-method" v-model="form.method" required class="w-full px-3 py-2 border border-slate-300 rounded-lg bg-white">
              <option value="Virtual Account">Virtual Account</option>
              <option value="QRIS">QRIS</option>
            </select>
          </div>
          <div v-if="form.method === 'Virtual Account'">
            <label for="midtrans-bank" class="block text-[13px] font-medium text-slate-700 mb-1">Bank VA</label>
            <select id="midtrans-bank" v-model="form.bank" required class="w-full px-3 py-2 border border-slate-300 rounded-lg bg-white">
              <option value="bca">BCA Virtual Account</option>
              <option value="bni">BNI Virtual Account</option>
              <option value="bri">BRI Virtual Account</option>
              <option value="permata">Permata Virtual Account</option>
            </select>
          </div>
        </div>

        <label for="payment-force-new" class="inline-flex items-center gap-2 text-slate-700 cursor-pointer">
          <input id="payment-force-new" v-model="form.forceNew" type="checkbox" class="rounded-md border-slate-300" />
          <span>Buat percobaan baru (abaikan instruksi pending sebelumnya)</span>
        </label>

        <div class="flex justify-end gap-2 pt-2 border-t border-slate-200">
          <button type="button" class="ui-btn ui-btn-secondary" @click="instructionModalOpen = false">Batal</button>
          <button type="submit" :disabled="creating || !form.orderNumber" class="ui-btn ui-btn-primary">
            {{ creating ? 'Menghubungi Midtrans...' : 'Buat Instruksi' }}
          </button>
        </div>
      </form>
    </Modal>

    <!-- PAYMENT DETAIL DRAWER -->
    <Drawer v-model="detailDrawerOpen" :title="`Transaksi: ${selectedPayment?.providerOrderId || ''}`" :subtitle="selectedPayment?.supplierName || selectedPayment?.clientName || ''" size="md">
      <div v-if="selectedPayment" class="space-y-5 text-[13px]">
        <div class="pb-4 border-b border-slate-200 space-y-2.5">
          <div class="flex justify-between items-center">
            <span class="text-slate-500">Status Pembayaran</span>
            <StatusBadge :status="selectedPayment.statusLabel" />
          </div>
          <div class="flex justify-between">
            <span class="text-slate-500">{{ paymentDirection === 'supplier' ? 'No. Invoice Supplier' : 'No. Invoice' }}</span>
            <span class="font-mono font-semibold text-slate-900">{{ selectedPayment.supplierInvoiceNumber || selectedPayment.invoiceNumber }}</span>
          </div>
          <div class="flex justify-between">
            <span class="text-slate-500">{{ paymentDirection === 'supplier' ? 'Kode PO' : 'No. Pesanan' }}</span>
            <span class="font-mono text-slate-800">{{ selectedPayment.purchaseCode || selectedPayment.orderNumber }}</span>
          </div>
          <div class="flex justify-between">
            <span class="text-slate-500">Metode / Kanal</span>
            <span class="font-semibold text-slate-900">{{ selectedPayment.paymentMethod }}<template v-if="selectedPayment.provider !== 'manual_demo'"> ({{ selectedPayment.paymentChannel }})</template></span>
          </div>
          <div v-if="selectedPayment.provider === 'manual_demo'" class="flex justify-between">
            <span class="text-slate-500">Dicatat oleh</span>
            <span class="font-semibold text-slate-900">{{ selectedPayment.recordedBy }}</span>
          </div>
          <div class="flex justify-between">
            <span class="text-slate-500">Nominal Tagihan</span>
            <span class="tabular-nums font-semibold text-slate-900">Rp {{ Number(selectedPayment.amount || 0).toLocaleString('id-ID') }}</span>
          </div>
          <div v-if="selectedPayment.provider !== 'manual_demo' && selectedPayment.providerTransactionId" class="flex justify-between">
            <span class="text-slate-500">ID Transaksi Midtrans</span>
            <span class="font-mono text-slate-700">{{ selectedPayment.providerTransactionId }}</span>
          </div>
          <div v-if="selectedPayment.expiresAt" class="flex justify-between">
            <span class="text-slate-500">Masa Berlaku</span>
            <span class="text-slate-800">{{ formatDateTime(selectedPayment.expiresAt) }}</span>
          </div>
          <div v-if="selectedPayment.paidAt" class="flex justify-between">
            <span class="text-slate-500">Waktu Lunas</span>
            <span class="text-green-700 font-semibold">{{ formatDateTime(selectedPayment.paidAt) }}</span>
          </div>
          <div v-if="paymentDirection === 'customer' && selectedPayment.status === 'paid'" class="space-y-1">
            <div class="flex justify-between gap-2">
              <span class="text-slate-500">Email Konfirmasi Lunas</span>
              <span v-if="selectedPayment.confirmationStatus === 'sent'" class="text-green-700 font-semibold text-right">
                Terkirim ke {{ selectedPayment.confirmationRecipient }}
              </span>
              <span v-else-if="selectedPayment.confirmationStatus === 'processing'" class="text-amber-700 font-medium">
                Sedang diproses
              </span>
              <span v-else-if="selectedPayment.confirmationStatus === 'needs_check'" class="text-amber-700 font-semibold">
                Perlu diperiksa
              </span>
              <span v-else class="text-rose-700 font-medium">
                Gagal / Belum terkirim
              </span>
            </div>
            <p v-if="selectedPayment.confirmationSentAt" class="text-xs text-slate-500 text-right">
              Waktu kirim: {{ formatDateTime(selectedPayment.confirmationSentAt) }}
            </p>
            <p v-else-if="selectedPayment.confirmationStatus === 'needs_check'" role="alert" class="text-xs text-amber-800 pt-1">
              Koneksi ke server email terputus setelah pengiriman dimulai. Periksa kotak masuk penerima sebelum mencoba ulang agar tidak terjadi email ganda.
            </p>
          </div>
        </div>

        <div v-if="paymentDirection === 'supplier' && selectedSupplierProof" class="border-t border-slate-200 pt-4">
          <PurchaseProofReview
            :key="`${selectedPayment.purchaseId}-${selectedSupplierProof.id}-${selectedSupplierProof.status}`"
            :purchase-id="selectedPayment.purchaseId"
            :purchase-code="selectedPayment.purchaseCode || ''"
            :invoice="{ invoiceNumber: selectedPayment.supplierInvoiceNumber, amount: selectedPayment.amount }"
            :proof="selectedSupplierProof"
            :attempt="selectedPayment"
            :is-paid="selectedPayment.status === 'paid'"
            :allow-review="false"
            :payment-time="formatDateTime"
            @refresh="openPaymentDetail(selectedPayment)"
          />
        </div>

        <!-- VA / QRIS INSTRUCTION -->
        <div v-if="!manualDemoEnabled && selectedPayment.vaNumber" class="p-3.5 rounded-lg border border-dashed border-slate-300 bg-slate-50/60 space-y-1.5">
          <div class="text-xs font-semibold text-slate-700">Nomor Virtual Account ({{ selectedPayment.vaBank }})</div>
          <div class="flex items-center justify-between gap-2">
            <span class="font-mono text-lg font-bold text-slate-900 tracking-wide">{{ selectedPayment.vaNumber }}</span>
            <button type="button" class="ui-btn ui-btn-secondary ui-btn-sm" @click="copyText(selectedPayment.vaNumber)">
              Salin VA
            </button>
          </div>
        </div>

        <div v-if="!manualDemoEnabled && selectedPayment.qrisUrl && selectedPayment.status === 'pending'" class="pb-4 border-b border-slate-200 text-center space-y-2">
          <div class="text-xs font-semibold text-slate-600">Kode QRIS Midtrans</div>
          <img :src="selectedPayment.qrisUrl" alt="Kode QRIS Midtrans" class="w-52 h-52 mx-auto object-contain" />
        </div>

        <div class="flex flex-wrap gap-2">
          <button
            v-if="selectedPayment.provider !== 'manual_demo' && !manualDemoEnabled && selectedPayment.status !== 'paid'"
            type="button"
            :disabled="syncingId === selectedPayment.id"
            class="ui-btn ui-btn-primary flex-1"
            @click="syncPayment(selectedPayment)"
          >
            {{ syncingId === selectedPayment.id ? 'Memeriksa Midtrans...' : 'Periksa Status ke Midtrans' }}
          </button>
          <button
            v-if="paymentDirection === 'customer' && selectedPayment.status === 'paid' && selectedPayment.canRetryConfirmation"
            type="button"
            :disabled="resendingId === selectedPayment.id"
            class="ui-btn ui-btn-primary flex-1"
            @click="resendConfirmationEmail(selectedPayment)"
          >
            {{ resendingId === selectedPayment.id ? 'Mengirim konfirmasi...' : 'Coba kirim lagi' }}
          </button>
          <button
            v-if="paymentDirection === 'customer' && selectedPayment.provider !== 'manual_demo' && !manualDemoEnabled && (selectedPayment.status === 'expired' || selectedPayment.status === 'failed' || selectedPayment.status === 'cancelled')"
            type="button"
            class="ui-btn ui-btn-secondary flex-1"
            @click="reissueFromDetail(selectedPayment)"
          >
            Buat Percobaan Baru
          </button>
        </div>
      </div>
    </Drawer>
  </AppLayout>
</template>

<script setup>
import { ref, computed, onMounted, onBeforeUnmount } from 'vue';
import AppLayout from '../../components/layout/AppLayout.vue';
import StatusBadge from '../../components/common/StatusBadge.vue';
import Modal from '../../components/common/Modal.vue';
import Drawer from '../../components/common/Drawer.vue';
import PurchaseProofReview from '../../components/common/PurchaseProofReview.vue';
import { issuedInvoices, storeActions } from '../../stores/mockData';
import { paymentWorkflow } from '../../services/paymentWorkflow';
import { purchaseWorkflow } from '../../services/purchaseWorkflow';
import { orderError } from '../../services/orderWorkflow';
import { useToast } from '../../services/toast';
import { Plus, RefreshCw, Search, X } from 'lucide-vue-next';
import { computeNetCashflow } from '../../utils/financeSummary';

const toast = useToast();

const loading = ref(false);
const creating = ref(false);
const syncingId = ref(null);
const resendingId = ref(null);
const payments = ref([]);
const meta = ref(null);
const cashInTotal = ref(0);
const cashOutTotal = ref(0);
const directionCounts = ref({ customer: 0, supplier: 0 });
const cashflowSummary = computed(() => computeNetCashflow(cashInTotal.value, cashOutTotal.value));
const paymentDirection = ref('customer');
const manualDemoEnabled = computed(() => meta.value?.manualDemoEnabled === true);
const selectedSupplierProof = ref(null);

const activeStatus = ref('');
const searchQuery = ref('');

const instructionModalOpen = ref(false);
const detailDrawerOpen = ref(false);
const selectedPayment = ref(null);

const form = ref({
  orderNumber: '',
  method: 'Virtual Account',
  bank: 'bca',
  forceNew: false,
});

const unpaidInvoices = computed(() =>
  issuedInvoices.value.filter((i) => i.status !== 'Lunas' && Number(i.totalAmount || 0) > 0)
);

const statusTabs = computed(() => {
  const counts = meta.value?.counts || { all: 0, paid: 0, pending: 0, expired: 0, failed: 0 };
  return [
    { value: '', label: 'Semua', count: counts.all },
    { value: 'paid', label: 'Lunas', count: counts.paid },
    { value: 'pending', label: 'Menunggu', count: counts.pending },
    { value: 'expired', label: 'Kedaluwarsa', count: counts.expired },
    { value: 'failed', label: 'Gagal / Batal', count: counts.failed },
  ];
});

const dateFmt = new Intl.DateTimeFormat('id-ID', {
  timeZone: 'Asia/Jakarta',
  dateStyle: 'medium',
  timeStyle: 'short',
});

function formatDateTime(value) {
  if (!value) return '-';
  const d = new Date(value);
  return Number.isFinite(d.getTime()) ? `${dateFmt.format(d)} WIB` : value;
}

let listRequest = 0;
async function loadPayments() {
  const request = ++listRequest;
  loading.value = true;
  try {
    const params = {
      status: activeStatus.value || undefined,
      search: searchQuery.value.trim() || undefined,
    };
    const res = paymentDirection.value === 'supplier'
      ? await purchaseWorkflow.listPayments(params)
      : await paymentWorkflow.list(params);
    if (request !== listRequest) return;
    payments.value = res.data || [];
    meta.value = res.meta || null;
    if (paymentDirection.value === 'supplier') {
      cashOutTotal.value = Number(res.meta?.totalPaidAmount || 0);
      if (res.meta?.counts?.all !== undefined) directionCounts.value.supplier = Number(res.meta.counts.all);
    } else {
      cashInTotal.value = Number(res.meta?.totalPaidAmount || 0);
      if (res.meta?.counts?.all !== undefined) directionCounts.value.customer = Number(res.meta.counts.all);
    }
  } catch (error) {
    if (request === listRequest) toast.error('Gagal memuat daftar pembayaran: ' + orderError(error));
  } finally {
    if (request === listRequest) loading.value = false;
  }
}

function switchDirection(dir) {
  if (paymentDirection.value === dir) return;
  paymentDirection.value = dir;
  meta.value = null;
  payments.value = [];
  activeStatus.value = '';
  detailDrawerOpen.value = false;
  selectedPayment.value = null;
  loadPayments();
}

async function loadCounterpartSummary() {
  try {
    const other = paymentDirection.value === 'supplier'
      ? await paymentWorkflow.list({})
      : await purchaseWorkflow.listPayments({});
    if (paymentDirection.value === 'supplier') {
      cashInTotal.value = Number(other?.meta?.totalPaidAmount || 0);
      if (other?.meta?.counts?.all !== undefined) directionCounts.value.customer = Number(other.meta.counts.all);
    } else {
      cashOutTotal.value = Number(other?.meta?.totalPaidAmount || 0);
      if (other?.meta?.counts?.all !== undefined) directionCounts.value.supplier = Number(other.meta.counts.all);
    }
  } catch { /* Keep last known counterpart total. */ }
}

async function loadAll() {
  await Promise.all([storeActions.loadOrders(), loadPayments(), loadCounterpartSummary()]);
}

let searchTimer = null;
function debouncedLoad() {
  clearTimeout(searchTimer);
  searchTimer = setTimeout(loadPayments, 250);
}

function setStatusFilter(val) {
  activeStatus.value = val;
  loadPayments();
}

function openInstructionModal() {
  const first = unpaidInvoices.value[0];
  form.value = {
    orderNumber: first ? first.orderNumber : '',
    method: 'Virtual Account',
    bank: 'bca',
    forceNew: false,
  };
  instructionModalOpen.value = true;
}

function reissueFromDetail(pay) {
  detailDrawerOpen.value = false;
  form.value = {
    orderNumber: pay.orderNumber,
    method: pay.paymentMethod || 'Virtual Account',
    bank: (pay.vaBank || 'bca').toLowerCase(),
    forceNew: true,
  };
  instructionModalOpen.value = true;
}

async function submitInstruction() {
  if (creating.value || !form.value.orderNumber) return;
  creating.value = true;
  try {
    const res = await paymentWorkflow.createInstruction(form.value.orderNumber, form.value);
    toast.success(res.message || 'Instruksi pembayaran Midtrans berhasil dibuat.');
    instructionModalOpen.value = false;
    await loadPayments();
    if (res.data) {
      selectedPayment.value = res.data;
      detailDrawerOpen.value = true;
    }
  } catch (error) {
    toast.error(orderError(error));
  } finally {
    creating.value = false;
  }
}

async function syncPayment(pay) {
  if (!pay || syncingId.value) return;
  syncingId.value = pay.id;
  try {
    const res = paymentDirection.value === 'supplier'
      ? await purchaseWorkflow.syncPayment(pay.id)
      : await paymentWorkflow.syncStatus(pay.id);
    toast.success(res.message || 'Status pembayaran disinkronkan.');
    if (selectedPayment.value?.id === pay.id && res.data) {
      selectedPayment.value = res.data;
    }
    await loadAll();
  } catch (error) {
    toast.error('Gagal memeriksa status Midtrans: ' + orderError(error));
  } finally {
    syncingId.value = null;
  }
}

async function resendConfirmationEmail(pay) {
  if (!pay || resendingId.value) return;
  resendingId.value = pay.id;
  try {
    const res = await paymentWorkflow.resendConfirmation(pay.id);
    toast.success(res.message || 'Email konfirmasi pelunasan berhasil dikirim.');
    if (selectedPayment.value?.id === pay.id && res.data) {
      selectedPayment.value = res.data;
    }
    await loadPayments();
  } catch (error) {
    toast.error('Gagal mengirim email konfirmasi: ' + orderError(error));
    await loadPayments();
    const refreshed = payments.value.find((item) => item.id === pay.id);
    if (refreshed && selectedPayment.value?.id === pay.id) {
      selectedPayment.value = refreshed;
    }
  } finally {
    resendingId.value = null;
  }
}

async function openPaymentDetail(pay) {
  selectedPayment.value = pay;
  selectedSupplierProof.value = null;
  detailDrawerOpen.value = true;
  if (paymentDirection.value === 'supplier' && pay?.purchaseId) {
    try {
      const res = await purchaseWorkflow.paymentsForPurchase(pay.purchaseId);
      if (selectedPayment.value?.id === pay.id) {
        selectedSupplierProof.value = res?.proof || null;
      }
    } catch {
      /* Proof summary remains optional inside payment history drawer. */
    }
  }
}

async function copyText(text) {
  try {
    await navigator.clipboard.writeText(String(text));
    toast.success('Nomor Virtual Account disalin.');
  } catch {
    toast.info(String(text));
  }
}

onMounted(() => {
  const params = new URLSearchParams(window.location.search);
  const initialSearch = params.get('search') || '';
  if (initialSearch) {
    searchQuery.value = initialSearch;
  }
  loadAll();
});

onBeforeUnmount(() => {
  clearTimeout(searchTimer);
  listRequest++;
});
</script>
