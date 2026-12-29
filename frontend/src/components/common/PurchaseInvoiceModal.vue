<template>
  <Modal
    :model-value="modelValue"
    :title="modalTitle"
    :subtitle="modalSubtitle"
    size="xl"
    @update:model-value="emit('update:modelValue', $event)"
  >
    <div v-if="loading && !paymentState" class="py-10 text-center text-xs text-slate-500" role="status">
      Memuat rincian invoice &amp; pembayaran PO…
    </div>

    <div v-else-if="loadError" role="alert" class="space-y-3 rounded-lg border border-rose-200 bg-rose-50 p-4 text-xs text-rose-800">
      <p>{{ loadError }}</p>
      <button type="button" class="ui-btn ui-btn-secondary ui-btn-sm" @click="loadInvoiceState">Coba lagi</button>
    </div>

    <div v-else-if="purchase" class="space-y-5 text-[13px]">
      <!-- KONDISI 1: SUPPLIER BELUM MENGIRIM INVOICE -->
      <div v-if="!supplierInvoice" class="space-y-4">
        <dl class="grid grid-cols-1 gap-3 border-b border-slate-200 pb-4 sm:grid-cols-3">
          <div>
            <dt class="text-xs text-slate-500">Kode PO</dt>
            <dd class="mt-0.5 font-mono font-semibold text-slate-900">{{ purchase.purchase_code }}</dd>
          </div>
          <div>
            <dt class="text-xs text-slate-500">Rekanan Supplier</dt>
            <dd class="mt-0.5 font-semibold text-slate-900">{{ purchase.default_supplier || '-' }}</dd>
          </div>
          <div>
            <dt class="text-xs text-slate-500">Estimasi Nilai PO</dt>
            <dd class="mt-0.5 font-mono font-semibold tabular-nums text-slate-900">
              Rp {{ Number(purchase.total_price || 0).toLocaleString('id-ID') }}
            </dd>
          </div>
        </dl>
        <div class="py-6 text-center space-y-1.5 text-xs text-slate-600">
          <p class="text-sm font-semibold text-slate-900">Supplier Belum Mengirimkan Invoice Tagihan</p>
          <p class="mx-auto max-w-lg leading-relaxed text-slate-500">
            {{ role === 'finance'
              ? 'Tombol aksi Bayar akan aktif di halaman ini setelah rekanan Supplier mengonfirmasi PO dan mengirimkan invoice resmi.'
              : 'Silakan konfirmasi PO terlebih dahulu lalu gunakan tombol Kirim Invoice untuk menagihkan PO ini ke Finance.' }}
          </p>
        </div>
      </div>

      <!-- KONDISI 2: INVOICE SUPPLIER SUDAH TERBIT -->
      <template v-else>
        <!-- HEADER RINGKASAN INVOICE SUPPLIER -->
        <div class="space-y-4 border-b border-slate-200 pb-4">
          <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
              <span class="text-xs font-medium text-slate-500 block">Nomor Invoice Supplier</span>
              <p class="mt-0.5 font-mono text-base font-semibold text-slate-900">{{ supplierInvoice.invoiceNumber }}</p>
              <p class="mt-0.5 text-xs text-slate-500">
                Terbit: {{ supplierInvoice.invoiceDate || '-' }} &bull; Jatuh Tempo: <strong class="text-slate-700">{{ supplierInvoice.dueDate || '-' }}</strong>
              </p>
            </div>
            <div class="text-right">
              <StatusBadge :status="invoiceBadgeLabel" />
              <p class="mt-1.5 font-mono text-base font-semibold tabular-nums text-slate-900">
                Rp {{ Number(supplierInvoice.amount || purchase.total_price || 0).toLocaleString('id-ID') }}
              </p>
            </div>
          </div>

          <dl class="grid grid-cols-1 gap-3 border-t border-slate-100 pt-3 text-xs sm:grid-cols-3">
            <div>
              <dt class="text-slate-500">Penerbit Tagihan (Supplier)</dt>
              <dd class="mt-0.5 font-semibold text-slate-900">{{ purchase.default_supplier || '-' }}</dd>
              <p v-if="supplierBankInfo" class="mt-0.5 text-slate-500">{{ supplierBankInfo }}</p>
            </div>
            <div>
              <dt class="text-slate-500">Referensi Purchase Order</dt>
              <dd class="mt-0.5 font-mono font-semibold text-slate-900">{{ purchase.purchase_code }}</dd>
              <p class="mt-0.5 text-slate-500">{{ purchase.request_purpose || purchase.project_name || 'Pengadaan stok gudang' }}</p>
            </div>
            <div>
              <dt class="text-slate-500">Skema Pembayaran</dt>
              <dd class="mt-0.5 font-semibold text-slate-900">Pembayaran Penuh (100%)</dd>
              <p class="mt-0.5 text-slate-500">Virtual Account / QRIS</p>
            </div>
          </dl>

          <p v-if="supplierInvoice.notes" class="border-t border-slate-100 pt-2.5 text-xs text-slate-600">
            <strong class="text-slate-800">Catatan Supplier:</strong> {{ supplierInvoice.notes }}
          </p>
        </div>

        <!-- TABEL RINCIAN BARANG INVOICE -->
        <div class="space-y-2">
          <h3 class="text-xs font-semibold uppercase tracking-wide text-slate-600">Rincian Barang Tagihan PO</h3>
          <div class="overflow-x-auto border-y border-slate-200">
            <table class="ui-table w-full text-left text-xs">
              <thead class="border-b border-slate-200 bg-slate-50 font-semibold text-slate-600">
                <tr>
                  <th class="px-3 py-2.5">Barang / SKU</th>
                  <th class="px-3 py-2.5 text-center">Jumlah</th>
                  <th class="px-3 py-2.5 text-right">Harga Beli</th>
                  <th class="px-3 py-2.5 text-right">Subtotal</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-slate-100">
                <tr v-for="(item, idx) in purchase.items || []" :key="idx">
                  <td class="px-3 py-2.5">
                    <span class="font-medium text-slate-900 block">{{ item.barang || item.name }}</span>
                    <span class="font-mono text-slate-500">{{ item.sku }}</span>
                  </td>
                  <td class="px-3 py-2.5 text-center tabular-nums whitespace-nowrap">{{ item.qty }} {{ item.unit || 'UNIT' }}</td>
                  <td class="px-3 py-2.5 text-right tabular-nums whitespace-nowrap">
                    Rp {{ Number(item.harga_beli || 0).toLocaleString('id-ID') }}
                  </td>
                  <td class="px-3 py-2.5 text-right font-semibold tabular-nums text-slate-900 whitespace-nowrap">
                    Rp {{ Number(item.subtotal ?? (Number(item.qty || 0) * Number(item.harga_beli || 0))).toLocaleString('id-ID') }}
                  </td>
                </tr>
              </tbody>
              <tfoot class="border-t border-slate-200 bg-slate-50 font-semibold">
                <tr>
                  <td colspan="3" class="px-3 py-2.5 text-right text-slate-700">Total Tagihan Invoice</td>
                  <td class="px-3 py-2.5 text-right font-mono text-sm tabular-nums text-slate-900">
                    Rp {{ Number(supplierInvoice.amount || purchase.total_price || 0).toLocaleString('id-ID') }}
                  </td>
                </tr>
              </tfoot>
            </table>
          </div>
        </div>

        <!-- KONDISI SUDAH LUNAS -->
        <div v-if="isPaid" class="space-y-4 border-t border-slate-200 pt-4">
          <dl class="grid grid-cols-2 gap-3 text-xs sm:grid-cols-4">
            <div>
              <dt class="text-slate-500">Status Pelunasan</dt>
              <dd class="mt-0.5 font-semibold text-green-700">Lunas</dd>
            </div>
            <div v-if="latest?.paymentMethod">
              <dt class="text-slate-500">Metode / Kanal</dt>
              <dd class="mt-0.5 font-semibold text-slate-900">
                {{ latest.paymentMethod }}<template v-if="latest.paymentChannel"> ({{ latest.paymentChannel }})</template>
              </dd>
            </div>
            <div v-if="latest?.providerOrderId">
              <dt class="text-slate-500">Referensi Transaksi</dt>
              <dd class="mt-0.5 break-all font-mono font-semibold text-slate-900">{{ latest.providerOrderId }}</dd>
            </div>
            <div v-if="supplierInvoice.paidAt || latest?.paidAt">
              <dt class="text-slate-500">Waktu Lunas</dt>
              <dd class="mt-0.5 font-semibold text-slate-900">{{ formatWib(supplierInvoice.paidAt || latest?.paidAt) }}</dd>
            </div>
          </dl>

          <PurchaseProofReview
            v-if="proof"
            :purchase-id="purchase.id"
            :purchase-code="purchase.purchase_code"
            :invoice="supplierInvoice"
            :proof="proof"
            :attempt="proofAttempt"
            :is-paid="true"
            :allow-review="false"
            :payment-time="formatWib"
            @refresh="loadInvoiceState"
          />
        </div>

        <!-- KONDISI BELUM LUNAS: TOMBOL BAYAR & PANEL PEMBAYARAN + BUKTI -->
        <template v-else>
          <!-- TAMPILAN BUKTI BAYAR (SAAT SUDAH ADA BUKTI ATAU DILIHAT OLEH SUPPLIER) -->
          <div
            v-if="proof || role === 'supplier'"
            class="border-t border-slate-200 pt-4"
          >
            <PurchaseProofReview
              :key="`${purchase.id}-${proof?.id || 0}-${proof?.status || 'none'}`"
              :purchase-id="purchase.id"
              :purchase-code="purchase.purchase_code"
              :invoice="supplierInvoice"
              :proof="proof"
              :attempt="proofAttempt"
              :is-paid="isPaid"
              :allow-review="role === 'supplier' && manualDemo"
              :payment-time="formatWib"
              @refresh="loadInvoiceState"
              @reviewed="onProofReviewed"
            />
          </div>

          <!-- TOMBOL AKSI UTAMA "BAYAR" DI DALAM HALAMAN INVOICE (KHUSUS FINANCE) -->
          <div
            v-if="role === 'finance' && purchase.status !== 'DIBATALKAN' && proof?.status !== 'pending'"
            class="border-t border-slate-200 pt-4 space-y-4"
          >
            <div v-if="!payPanelOpen" class="flex flex-wrap items-center justify-between gap-3">
              <div>
                <p class="font-semibold text-slate-900">Tagihan siap dibayar</p>
                <p v-if="manualDemo" class="text-xs text-slate-500">
                  Klik <strong>Bayar</strong> untuk memilih Virtual Account atau QRIS dan mengunggah bukti pembayaran ke Supplier.
                </p>
                <p v-else class="text-xs text-slate-500">
                  Klik <strong>Bayar</strong> untuk membuat instruksi Virtual Account atau QRIS Midtrans dan memverifikasi pelunasan otomatis.
                </p>
              </div>
              <button
                type="button"
                class="ui-btn ui-btn-primary"
                @click="payPanelOpen = true"
              >
                Bayar
              </button>
            </div>

            <div v-else class="space-y-4">
              <div class="flex flex-wrap items-center justify-between gap-2">
                <div>
                  <h4 class="text-sm font-semibold text-slate-900">Pembayaran Invoice ke Supplier</h4>
                  <p class="text-xs text-slate-500">
                    {{ manualDemo
                      ? 'Buat instruksi VA atau QRIS, lakukan pembayaran, lalu unggah bukti bayar agar diverifikasi Supplier.'
                      : 'Pembayaran tagihan PO melalui Midtrans Virtual Account atau QRIS.' }}
                  </p>
                </div>
              </div>

              <!-- INSTRUKSI AKTIF VA / QRIS -->
              <div v-if="latest" class="space-y-4 border-b border-slate-200 pb-4">
                <div class="flex flex-wrap items-center justify-between gap-2">
                  <div>
                    <p class="font-semibold text-slate-900">Instruksi Pembayaran Midtrans</p>
                    <p class="font-mono text-xs text-slate-500">Ref: {{ latest.providerOrderId }}</p>
                  </div>
                  <StatusBadge :status="latest.statusLabel" />
                </div>

                <div
                  v-if="latest.status === 'pending' && latest.vaNumber"
                  class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-dashed border-slate-300 p-3.5"
                >
                  <div>
                    <span class="block text-xs font-semibold text-slate-600">Virtual Account ({{ latest.vaBank }})</span>
                    <span class="font-mono text-lg font-bold tracking-wide text-slate-900 select-all">{{ latest.vaNumber }}</span>
                    <span class="mt-0.5 block text-xs text-slate-500">Berlaku sampai: {{ formatWib(latest.expiresAt) }}</span>
                  </div>
                  <button type="button" class="ui-btn ui-btn-secondary ui-btn-sm" @click="copyValue(latest.vaNumber, 'Nomor Virtual Account disalin.')">
                    Salin Nomor VA
                  </button>
                </div>

                <div v-else-if="latest.status === 'pending' && latest.qrisUrl" class="space-y-2 py-2 text-center">
                  <img :src="latest.qrisUrl" alt="Kode QRIS Midtrans PO" class="mx-auto h-48 w-48 object-contain rounded-lg" />
                  <p class="text-xs text-slate-500">Berlaku sampai: {{ formatWib(latest.expiresAt) }}</p>
                </div>

                <p v-else-if="latest.status !== 'pending'" class="text-xs font-medium text-rose-700">
                  Instruksi sebelumnya berstatus <strong>{{ latest.statusLabel }}</strong>. Silakan buat instruksi pembayaran baru di bawah ini.
                </p>

                <!-- FORM UNGGAH BUKTI BAYAR OLEH FINANCE -->
                <div v-if="manualDemo && hasActiveInstruction" class="space-y-4 pt-1">
                  <div v-if="latest.simulatorUrl">
                    <a :href="latest.simulatorUrl" target="_blank" rel="noreferrer" class="ui-btn ui-btn-secondary ui-btn-sm">
                      Buka Simulator Midtrans
                    </a>
                  </div>

                  <form
                    class="space-y-3 border-t border-slate-200 pt-4"
                    enctype="multipart/form-data"
                    @submit.prevent="submitFinanceProof"
                  >
                    <div>
                      <label for="finance-po-payment-proof" class="block text-xs font-semibold text-slate-900">
                        {{ proof?.status === 'rejected' ? 'Unggah Bukti Pembayaran Pengganti' : 'Unggah Bukti Pembayaran' }}
                      </label>
                      <p id="finance-po-proof-help" class="mt-0.5 text-xs text-slate-500">
                        Pilih tangkapan layar bukti bayar dengan referensi transaksi dan nominal terlihat jelas. JPG atau PNG, maksimal 2 MB.
                      </p>
                    </div>

                    <div class="space-y-2">
                      <input
                        id="finance-po-payment-proof"
                        ref="proofInputRef"
                        type="file"
                        name="proof"
                        accept="image/jpeg,image/png"
                        aria-describedby="finance-po-proof-help"
                        class="sr-only"
                        @change="onProofFileSelect"
                      />
                      <button
                        type="button"
                        :aria-label="proofPreviewUrl ? 'Ganti gambar bukti pembayaran' : 'Pilih gambar bukti pembayaran'"
                        @click="openProofPicker"
                        class="group relative flex min-h-44 w-full cursor-pointer flex-col items-center justify-center overflow-hidden rounded-lg border border-dashed border-slate-300 bg-slate-50 p-4 text-center transition-colors hover:border-alpharo-400 hover:bg-alpharo-50/40 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-alpharo-500 focus-visible:ring-offset-2"
                      >
                        <template v-if="proofPreviewUrl">
                          <img
                            :src="proofPreviewUrl"
                            alt="Pratinjau bukti pembayaran yang dipilih"
                            class="max-h-64 w-auto max-w-full rounded-lg border border-slate-200 bg-white object-contain p-1"
                          />
                          <span class="pointer-events-none absolute inset-x-4 bottom-2 rounded-md bg-slate-900/75 px-2.5 py-1 text-xs font-medium text-white opacity-0 transition-opacity group-hover:opacity-100">
                            Klik untuk ganti foto
                          </span>
                        </template>
                        <template v-else>
                          <Camera aria-hidden="true" class="mb-2 h-8 w-8 text-slate-400 transition-colors group-hover:text-alpharo-600" />
                          <p class="text-[13px] font-semibold text-slate-700 transition-colors group-hover:text-alpharo-700">
                            Pilih Gambar Bukti Pembayaran
                          </p>
                          <p class="mt-1 text-xs text-slate-500">Klik area ini untuk memilih foto (JPG/PNG maks. 2 MB)</p>
                        </template>
                      </button>
                      <div v-if="proofFile" class="flex items-center justify-between gap-2 text-xs text-slate-600">
                        <span class="truncate">{{ proofFile.name }}</span>
                        <button
                          type="button"
                          class="ui-btn ui-btn-danger-ghost ui-btn-sm shrink-0"
                          :disabled="proofSubmitting"
                          @click="clearSelectedProof"
                        >
                          Hapus foto
                        </button>
                      </div>
                    </div>

                    <p v-if="proofError" role="alert" class="text-xs font-medium text-rose-700">{{ proofError }}</p>

                    <div class="flex flex-wrap items-center gap-2">
                      <button
                        type="submit"
                        :disabled="!proofFile || proofSubmitting"
                        class="ui-btn ui-btn-primary"
                      >
                        {{ proofSubmitting ? 'Mengirim bukti…' : 'Kirim Bukti Pembayaran' }}
                      </button>
                    </div>
                  </form>
                </div>

                <!-- MODE OTOMATIS MIDTRANS NON-DEMO -->
                <div v-else-if="!manualDemo && hasActiveInstruction" class="flex flex-wrap items-center justify-between gap-2 pt-2">
                  <button
                    type="button"
                    :disabled="busy"
                    class="ui-btn ui-btn-primary ui-btn-sm"
                    @click="verifyMidtransStatus"
                  >
                    {{ busy ? 'Memverifikasi Midtrans…' : 'Saya Sudah Bayar — Verifikasi Status Midtrans' }}
                  </button>
                  <span class="text-xs text-slate-500">Status lunas diverifikasi otomatis dari Midtrans.</span>
                </div>
              </div>

              <!-- PILIHAN KANAL VIRTUAL ACCOUNT / QRIS -->
              <div v-if="paymentState?.midtransConfigured">
                <details v-if="hasActiveInstruction" class="text-xs">
                  <summary class="cursor-pointer font-semibold text-slate-700 hover:text-slate-900">
                    Ingin ganti bank Virtual Account atau pindah ke QRIS?
                  </summary>
                  <div class="mt-3 grid gap-4 border-t border-slate-100 pt-3 sm:grid-cols-2 sm:divide-x sm:divide-slate-200">
                    <div class="space-y-2">
                      <p class="font-semibold text-slate-800">Virtual Account</p>
                      <div class="flex flex-wrap gap-2">
                        <select v-model="selectedBank" aria-label="Pilih Bank Virtual Account" class="rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs">
                          <option value="bca">BCA Virtual Account</option>
                          <option value="bni">BNI Virtual Account</option>
                          <option value="bri">BRI Virtual Account</option>
                          <option value="permata">Permata Virtual Account</option>
                        </select>
                        <button type="button" :disabled="busy" class="ui-btn ui-btn-secondary ui-btn-sm" @click="createInstruction('Virtual Account')">
                          Tampilkan / Ganti VA
                        </button>
                      </div>
                    </div>
                    <div class="space-y-2 sm:pl-4">
                      <p class="font-semibold text-slate-800">QRIS Midtrans</p>
                      <button type="button" :disabled="busy" class="ui-btn ui-btn-secondary ui-btn-sm" @click="createInstruction('QRIS')">
                        Buat Kode QRIS
                      </button>
                    </div>
                  </div>
                </details>

                <div v-else class="grid gap-4 sm:grid-cols-2 sm:divide-x sm:divide-slate-200">
                  <div class="space-y-2.5">
                    <p class="font-semibold text-slate-900">Bayar via Virtual Account</p>
                    <div class="flex flex-wrap gap-2">
                      <select v-model="selectedBank" aria-label="Pilih Bank Virtual Account" class="rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs">
                        <option value="bca">BCA Virtual Account</option>
                        <option value="bni">BNI Virtual Account</option>
                        <option value="bri">BRI Virtual Account</option>
                        <option value="permata">Permata Virtual Account</option>
                      </select>
                      <button type="button" :disabled="busy" class="ui-btn ui-btn-primary ui-btn-sm" @click="createInstruction('Virtual Account')">
                        {{ busy ? 'Memproses…' : 'Buat Nomor VA' }}
                      </button>
                    </div>
                  </div>
                  <div class="space-y-2.5 sm:pl-4">
                    <p class="font-semibold text-slate-900">Bayar via QRIS</p>
                    <button type="button" :disabled="busy" class="ui-btn ui-btn-tonal ui-btn-sm" @click="createInstruction('QRIS')">
                      {{ busy ? 'Memproses…' : 'Buat Kode QRIS' }}
                    </button>
                  </div>
                </div>
              </div>
              <p v-else class="text-xs text-amber-800">Midtrans Server Key belum dikonfigurasi pada server.</p>
            </div>
          </div>
        </template>
      </template>

      <div class="flex flex-wrap justify-end gap-2 border-t border-slate-200 pt-3">
        <button type="button" class="ui-btn ui-btn-secondary" @click="emit('update:modelValue', false)">
          Tutup
        </button>
      </div>
    </div>
  </Modal>
</template>

<script setup>
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { Camera } from 'lucide-vue-next';
import Modal from './Modal.vue';
import StatusBadge from './StatusBadge.vue';
import PurchaseProofReview from './PurchaseProofReview.vue';
import { orderError } from '../../services/orderWorkflow';
import { purchaseProofLabels, purchaseWorkflow } from '../../services/purchaseWorkflow';
import { store } from '../../stores/mockData';
import { useToast } from '../../services/toast';

const props = defineProps({
  modelValue: { type: Boolean, default: false },
  purchase: { type: Object, default: null },
  role: { type: String, default: 'finance' },
});
const emit = defineEmits(['update:modelValue', 'updated']);
const toast = useToast();

const loading = ref(false);
const busy = ref(false);
const loadError = ref('');
const paymentState = ref(null);
const selectedBank = ref('bca');
const payPanelOpen = ref(false);

const proofInputRef = ref(null);
const proofFile = ref(null);
const proofPreviewUrl = ref('');
const proofError = ref('');
const proofSubmitting = ref(false);

const wibFmt = new Intl.DateTimeFormat('id-ID', {
  timeZone: 'Asia/Jakarta',
  dateStyle: 'medium',
  timeStyle: 'short',
});
function formatWib(value) {
  if (!value) return '-';
  const d = new Date(value);
  return Number.isFinite(d.getTime()) ? `${wibFmt.format(d)} WIB` : value;
}

const supplierInvoice = computed(() => paymentState.value?.supplierInvoice || props.purchase?.supplier_invoice || null);
const isPaid = computed(() => Boolean(paymentState.value?.isPaid || props.purchase?.payment_status === 'PAID'));
const proof = computed(() => paymentState.value?.proof || null);
const latest = computed(() => paymentState.value?.latest || null);
const manualDemo = computed(() => Boolean(paymentState.value?.manualDemoEnabled));
const proofAttempt = computed(() => {
  const attempts = paymentState.value?.attempts || [];
  return (proof.value?.paymentId && attempts.find(item => item.id === proof.value.paymentId)) || latest.value;
});
const hasActiveInstruction = computed(() => Boolean(
  latest.value
  && latest.value.status === 'pending'
  && (latest.value.vaNumber || latest.value.qrisUrl || latest.value.qrisString),
));

const modalTitle = computed(() => {
  if (supplierInvoice.value?.invoiceNumber) {
    return `Invoice Supplier: ${supplierInvoice.value.invoiceNumber}`;
  }
  return `Cek Invoice PO: ${props.purchase?.purchase_code || ''}`;
});

const modalSubtitle = computed(() => {
  if (!props.purchase) return '';
  return `${props.purchase.default_supplier || 'Supplier'} · ${props.purchase.purchase_code}`;
});

const invoiceBadgeLabel = computed(() => {
  if (isPaid.value) return 'Lunas';
  if (proof.value?.status && purchaseProofLabels[proof.value.status]) {
    return purchaseProofLabels[proof.value.status];
  }
  return 'Belum Dibayar';
});

const supplierBankInfo = computed(() => {
  if (!props.purchase) return '';
  const match = (store.suppliers || []).find(
    s => (props.purchase.supplier_id && s.id === props.purchase.supplier_id)
      || (s.name && s.name.toLowerCase() === String(props.purchase.default_supplier || '').toLowerCase()),
  );
  if (!match?.bankName || !match?.bankAccountNumber) return '';
  return `${match.bankName} · ${match.bankAccountNumber}${match.bankAccountName ? ` a.n. ${match.bankAccountName}` : ''}`;
});

function clearSelectedProof() {
  if (proofPreviewUrl.value) URL.revokeObjectURL(proofPreviewUrl.value);
  proofPreviewUrl.value = '';
  proofFile.value = null;
  proofError.value = '';
  if (proofInputRef.value) proofInputRef.value.value = '';
}
onBeforeUnmount(clearSelectedProof);

let reqSeq = 0;
async function loadInvoiceState() {
  if (!props.modelValue || !props.purchase?.id) return;
  const seq = ++reqSeq;
  loading.value = true;
  loadError.value = '';
  try {
    const data = await purchaseWorkflow.paymentsForPurchase(props.purchase.id);
    if (seq !== reqSeq) return;
    paymentState.value = data;
    if (data?.latest?.vaBank) {
      selectedBank.value = data.latest.vaBank.toLowerCase();
    }
    if (
      (data?.latest && data.latest.status === 'pending' && (data.latest.vaNumber || data.latest.qrisUrl || data.latest.qrisString))
      || data?.proof?.status === 'rejected'
    ) {
      payPanelOpen.value = true;
    }
  } catch (error) {
    if (seq === reqSeq) loadError.value = orderError(error);
  } finally {
    if (seq === reqSeq) loading.value = false;
  }
}

watch(
  [() => props.modelValue, () => props.purchase?.id],
  ([open, purchaseId], [prevOpen, prevPurchaseId] = []) => {
    if (open === prevOpen && purchaseId === prevPurchaseId) return;
    clearSelectedProof();
    if (!open) {
      paymentState.value = null;
      loadError.value = '';
      payPanelOpen.value = false;
      return;
    }
    payPanelOpen.value = false;
    loadInvoiceState();
  },
  { immediate: true },
);

function openProofPicker() {
  proofInputRef.value?.click();
}

function onProofFileSelect(event) {
  const file = event.target?.files?.[0] || null;
  if (proofPreviewUrl.value) {
    URL.revokeObjectURL(proofPreviewUrl.value);
    proofPreviewUrl.value = '';
  }
  proofError.value = '';
  if (!file) {
    proofFile.value = null;
    return;
  }
  if (!['image/jpeg', 'image/png'].includes(file.type)) {
    proofFile.value = null;
    if (proofInputRef.value) proofInputRef.value.value = '';
    proofError.value = 'Format file harus JPG atau PNG.';
    return;
  }
  if (file.size > 2 * 1024 * 1024) {
    proofFile.value = null;
    if (proofInputRef.value) proofInputRef.value.value = '';
    proofError.value = 'Ukuran gambar bukti pembayaran maksimal 2 MB.';
    return;
  }
  proofFile.value = file;
  proofPreviewUrl.value = URL.createObjectURL(file);
}

async function createInstruction(method) {
  if (!props.purchase?.id || busy.value) return;
  busy.value = true;
  try {
    const latestStatus = latest.value?.status;
    const forceNew = Boolean(latestStatus && latestStatus !== 'pending');
    const res = await purchaseWorkflow.createPaymentInstruction(props.purchase.id, {
      method,
      bank: selectedBank.value,
      forceNew,
    });
    if (res.purchase) emit('updated', res.purchase);
    await loadInvoiceState();
    payPanelOpen.value = true;
    toast.success(res.message || 'Instruksi pembayaran berhasil disiapkan.');
  } catch (error) {
    toast.error(orderError(error));
  } finally {
    busy.value = false;
  }
}

async function submitFinanceProof() {
  if (!props.purchase?.id || !latest.value?.id || !proofFile.value || proofSubmitting.value) return;
  proofSubmitting.value = true;
  proofError.value = '';
  try {
    const res = await purchaseWorkflow.submitPaymentProof(props.purchase.id, latest.value.id, proofFile.value);
    clearSelectedProof();
    if (res.data?.purchase) emit('updated', res.data.purchase);
    await loadInvoiceState();
    toast.success(res.message || 'Bukti pembayaran berhasil dikirim ke Supplier.');
  } catch (error) {
    proofError.value = orderError(error);
    toast.error(proofError.value);
  } finally {
    proofSubmitting.value = false;
  }
}

async function verifyMidtransStatus() {
  if (!props.purchase?.id || busy.value) return;
  busy.value = true;
  try {
    const res = await purchaseWorkflow.checkPurchasePaymentStatus(props.purchase.id);
    if (res.purchase) emit('updated', res.purchase);
    await loadInvoiceState();
    if (isPaid.value) {
      toast.success(res.message || 'Pembayaran PO ke Supplier terverifikasi LUNAS.');
    } else {
      toast.info(res.message || 'Status pembayaran PO diperbarui.');
    }
  } catch (error) {
    toast.error(orderError(error));
  } finally {
    busy.value = false;
  }
}

async function onProofReviewed(updatedPurchase) {
  if (updatedPurchase) {
    if (paymentState.value?.proof && updatedPurchase.proof_status) {
      paymentState.value = {
        ...paymentState.value,
        isPaid: updatedPurchase.payment_status === 'PAID' || paymentState.value.isPaid,
        paymentStatus: updatedPurchase.payment_status || paymentState.value.paymentStatus,
        proof: { ...paymentState.value.proof, status: updatedPurchase.proof_status },
      };
    }
    emit('updated', updatedPurchase);
  }
  await loadInvoiceState();
}

async function copyValue(value, successMsg) {
  try {
    await navigator.clipboard.writeText(String(value));
    toast.success(successMsg);
  } catch {
    toast.info(String(value));
  }
}
</script>
