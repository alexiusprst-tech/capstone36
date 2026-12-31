<template>
  <section aria-label="Pemeriksaan bukti pembayaran" class="space-y-3 text-[13px]">
    <div class="flex items-center justify-between gap-3">
      <h3 class="font-semibold text-sm text-slate-900">Bukti pembayaran Customer</h3>
      <button v-if="!invoicePaid" type="button" class="ui-btn ui-btn-secondary ui-btn-sm"
        :disabled="saving || loadingFile" @click="handleRefresh">Muat ulang bukti</button>
    </div>
    <p v-if="!proof" class="text-slate-600 text-[13px]">Menunggu Customer mengunggah bukti pembayaran Virtual Account atau QRIS.</p>
    <template v-else>
      <dl class="space-y-1.5">
        <div class="flex justify-between gap-3"><dt class="text-slate-600">Status bukti</dt>
          <dd><StatusBadge :status="proofLabels[proof.status]" /></dd>
        </div>
        <div class="flex justify-between gap-3"><dt class="text-slate-600">Nominal invoice</dt><dd class="font-semibold tabular-nums">Rp {{ Number(invoice.totalAmount).toLocaleString('id-ID') }}</dd></div>
        <div v-if="attempt" class="flex justify-between gap-3"><dt class="text-slate-600">Kanal pembayaran</dt><dd>{{ attempt.paymentMethod }}<template v-if="attempt.vaBank"> · {{ attempt.vaBank }}</template></dd></div>
        <div v-if="attempt?.providerOrderId" class="flex justify-between gap-3"><dt class="text-slate-600">Referensi transaksi</dt><dd class="break-all font-mono">{{ attempt.providerOrderId }}</dd></div>
        <div class="flex justify-between gap-3"><dt class="text-slate-600">Dikirim</dt><dd>{{ paymentTime(proof.submittedAt) }}</dd></div>
        <div v-if="proof.reviewedAt" class="flex justify-between gap-3"><dt class="text-slate-600">Diperiksa</dt><dd>{{ paymentTime(proof.reviewedAt) }}</dd></div>
        <div v-if="invoice.paidByName" class="flex justify-between gap-3"><dt class="text-slate-600">Dicatat oleh</dt><dd>{{ invoice.paidByName }}</dd></div>
      </dl>
      <p v-if="proof.status === 'rejected' && proof.reason" class="border-t border-slate-200 pt-2.5 text-rose-700 font-medium break-words text-[13px]">Alasan penolakan: {{ proof.reason }}</p>
      <div class="pt-2 border-t border-slate-200 space-y-2">
        <p v-if="loadingFile && !previewUrl" class="text-slate-500 text-[13px]">Memuat gambar bukti pembayaran…</p>
        <a v-else-if="previewUrl" :href="previewUrl" target="_blank" rel="noopener noreferrer" aria-label="Buka bukti pembayaran ukuran asli" class="inline-block max-w-full">
          <img :src="previewUrl" alt="Bukti pembayaran Customer" class="max-h-72 w-auto max-w-full object-contain rounded-lg border border-slate-200 bg-white p-1" @load="previewReady = true" @error="handleFileError">
        </a>
        <p v-if="fileError" role="alert" class="text-rose-700 text-[13px]">{{ fileError }}</p>
      </div>
      <div v-if="reviewable" class="flex flex-wrap gap-2">
        <button type="button" :disabled="!previewReady || saving" class="ui-btn ui-btn-primary ui-btn-sm"
          @click="review = 'approve'">Tandai lunas</button>
        <button type="button" :disabled="!previewReady || saving" class="ui-btn ui-btn-danger-ghost ui-btn-sm border border-rose-200"
          @click="review = 'reject'">Tolak bukti</button>
      </div>
    </template>

    <Modal :model-value="Boolean(review)" :title="review === 'reject' ? 'Tolak bukti pembayaran' : 'Konfirmasi pelunasan invoice'" size="sm"
      @update:model-value="open => { if (!open && !saving) closeReview(); }">
      <form v-if="review" class="space-y-4 text-[13px] text-slate-700" @submit.prevent="saveReview">
        <p>{{ review === 'reject' ? 'Customer akan melihat alasan penolakan dan dapat mengirim bukti pengganti.' : 'Pastikan nominal pada bukti sesuai dengan total invoice sebelum mencatat pelunasan.' }}</p>
        <dl class="space-y-2 border-y border-slate-200 py-3">
          <div class="flex justify-between gap-3"><dt class="text-slate-600">Invoice</dt><dd class="text-right font-semibold">{{ invoice.invoiceNumber }}</dd></div>
          <div class="flex justify-between gap-3"><dt class="text-slate-600">Customer</dt><dd class="text-right">{{ invoice.clientName }}</dd></div>
          <div class="flex justify-between gap-3"><dt class="text-slate-600">Pesanan</dt><dd>{{ invoice.orderNumber }}</dd></div>
          <div class="flex justify-between gap-3 border-t border-slate-200 pt-2 font-semibold text-slate-900"><dt>Total tagihan</dt><dd class="tabular-nums">Rp {{ Number(invoice.totalAmount).toLocaleString('id-ID') }}</dd></div>
        </dl>
        <div v-if="review === 'reject'" class="space-y-1">
          <label for="proof-rejection-reason" class="text-[13px] font-medium text-slate-700">Alasan penolakan</label>
          <textarea id="proof-rejection-reason" v-model="reason" required maxlength="500" rows="3" class="w-full rounded-lg border border-slate-300 p-2.5 text-[13px]"></textarea>
        </div>
        <div class="flex flex-wrap justify-end gap-2">
          <button type="button" :disabled="saving" class="ui-btn ui-btn-secondary" @click="closeReview">Batal</button>
          <button type="submit" :disabled="saving || (review === 'reject' && !reason.trim())" class="ui-btn"
            :class="review === 'reject' ? 'ui-btn-danger' : 'ui-btn-primary'">{{ saving ? 'Menyimpan…' : review === 'reject' ? 'Kirim penolakan' : 'Konfirmasi lunas' }}</button>
        </div>
      </form>
    </Modal>
  </section>
</template>

<script setup>
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import Modal from '../../components/common/Modal.vue';
import StatusBadge from '../../components/common/StatusBadge.vue';
import { orderError } from '../../services/orderWorkflow';
import { paymentWorkflow, proofLabels } from '../../services/paymentWorkflow';
import { useToast } from '../../services/toast';

const props = defineProps({
  invoice: { type: Object, required: true },
  proof: { type: Object, default: null },
  attempt: { type: Object, default: null },
  allowReview: Boolean,
  paymentTime: { type: Function, required: true },
});
const emit = defineEmits(['refresh', 'reviewed']);
const toast = useToast();

const invoicePaid = computed(() => props.invoice.status === 'Lunas');
const reviewable = computed(() => props.allowReview && props.proof?.status === 'pending' && !invoicePaid.value
  && Number(props.invoice.totalAmount) > 0 && Number(props.invoice.paidAmount || 0) === 0
  && Number(props.invoice.remainingAmount ?? props.invoice.totalAmount) === Number(props.invoice.totalAmount));
const review = ref('');
const reason = ref('');
const saving = ref(false);
const loadingFile = ref(false);
const previewUrl = ref('');
const previewReady = ref(false);
const fileError = ref('');
let disposed = false;
let requestSeq = 0;

function clearFile() {
  if (previewUrl.value) URL.revokeObjectURL(previewUrl.value);
  previewUrl.value = '';
  previewReady.value = false;
}
onBeforeUnmount(() => { disposed = true; clearFile(); });

function handleFileError() {
  clearFile();
  fileError.value = 'Bukti pembayaran gagal ditampilkan. Klik Muat ulang bukti untuk mencoba lagi.';
}

async function loadProofFile() {
  const orderNumber = props.invoice?.orderNumber;
  const proofId = props.proof?.id;
  clearFile();
  fileError.value = '';
  if (!orderNumber || !proofId) {
    loadingFile.value = false;
    return;
  }
  const seq = ++requestSeq;
  loadingFile.value = true;
  try {
    const file = await paymentWorkflow.getProofFile(orderNumber, proofId);
    if (disposed || seq !== requestSeq) return;
    if (!['image/png', 'image/jpeg'].includes(file.type)) {
      handleFileError();
      return;
    }
    previewUrl.value = URL.createObjectURL(file);
  } catch (error) {
    if (!disposed && seq === requestSeq) fileError.value = orderError(error);
  } finally {
    if (!disposed && seq === requestSeq) loadingFile.value = false;
  }
}

function handleRefresh() {
  emit('refresh');
  if (props.proof?.id && !previewUrl.value && !loadingFile.value) {
    loadProofFile();
  }
}

watch(
  () => [props.invoice?.orderNumber, props.proof?.id],
  () => {
    loadProofFile();
  },
  { immediate: true },
);

function closeReview() {
  review.value = '';
  reason.value = '';
}

async function saveReview() {
  if (saving.value || !reviewable.value || !previewReady.value || !review.value) return;
  const reject = review.value === 'reject';
  if (reject && !reason.value.trim()) return;
  saving.value = true;
  try {
    if (reject) await paymentWorkflow.rejectProof(props.invoice.orderNumber, props.proof.id, reason.value.trim());
    else await paymentWorkflow.settleDemoInvoice(props.invoice, props.proof.id);
    toast.success(reject ? 'Bukti ditolak. Customer dapat mengirim bukti pengganti.' : 'Pelunasan tercatat untuk ' + props.invoice.invoiceNumber + '.');
    closeReview();
    emit('reviewed');
  } catch (error) {
    toast.error(orderError(error));
    if (error.response?.status === 409 || !error.response) {
      closeReview();
      emit('reviewed');
    }
  } finally {
    saving.value = false;
  }
}
</script>
