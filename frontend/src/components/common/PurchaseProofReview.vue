<template>
  <section aria-label="Pemeriksaan bukti pembayaran PO" class="space-y-3 text-[13px]">
    <div class="flex items-center justify-between gap-3">
      <h4 class="font-semibold text-sm text-slate-900">Bukti pembayaran Finance</h4>
      <button
        v-if="!isPaid"
        type="button"
        class="ui-btn ui-btn-secondary ui-btn-sm"
        :disabled="saving || loadingFile"
        @click="handleRefresh"
      >
        Muat ulang bukti
      </button>
    </div>

    <p v-if="!proof" class="text-slate-600 text-[13px]">
      Menunggu Finance mengunggah bukti pembayaran Virtual Account atau QRIS.
    </p>

    <template v-else>
      <dl class="space-y-1.5">
        <div class="flex justify-between gap-3">
          <dt class="text-slate-600">Status bukti</dt>
          <dd><StatusBadge :status="purchaseProofLabels[proof.status] || proof.status" /></dd>
        </div>
        <div class="flex justify-between gap-3">
          <dt class="text-slate-600">Nominal invoice</dt>
          <dd class="font-semibold tabular-nums text-slate-900">
            Rp {{ Number(invoice.amount || 0).toLocaleString('id-ID') }}
          </dd>
        </div>
        <div v-if="attempt" class="flex justify-between gap-3">
          <dt class="text-slate-600">Kanal pembayaran</dt>
          <dd class="font-medium text-slate-800">
            {{ attempt.paymentMethod }}<template v-if="attempt.vaBank"> · {{ attempt.vaBank }}</template>
          </dd>
        </div>
        <div v-if="attempt?.providerOrderId" class="flex justify-between gap-3">
          <dt class="text-slate-600">Referensi transaksi</dt>
          <dd class="break-all font-mono text-slate-800">{{ attempt.providerOrderId }}</dd>
        </div>
        <div class="flex justify-between gap-3">
          <dt class="text-slate-600">Diunggah Finance</dt>
          <dd class="text-right text-slate-800">
            {{ paymentTime(proof.submittedAt) }}<template v-if="proof.uploadedByName"> · {{ proof.uploadedByName }}</template>
          </dd>
        </div>
        <div v-if="proof.reviewedAt" class="flex justify-between gap-3">
          <dt class="text-slate-600">Diperiksa Supplier</dt>
          <dd class="text-right text-slate-800">
            {{ paymentTime(proof.reviewedAt) }}<template v-if="proof.reviewedByName"> · {{ proof.reviewedByName }}</template>
          </dd>
        </div>
      </dl>

      <p
        v-if="proof.status === 'rejected' && proof.reason"
        role="alert"
        class="border-t border-slate-200 pt-2.5 text-rose-700 font-medium break-words text-[13px]"
      >
        Alasan penolakan Supplier: {{ proof.reason }}
      </p>

      <div class="pt-2 border-t border-slate-200 space-y-2">
        <p v-if="loadingFile && !previewUrl" class="text-slate-500 text-[13px]">Memuat gambar bukti pembayaran…</p>
        <a
          v-else-if="previewUrl"
          :href="previewUrl"
          target="_blank"
          rel="noopener noreferrer"
          aria-label="Buka bukti pembayaran ukuran asli"
          class="inline-block max-w-full"
        >
          <img
            :src="previewUrl"
            alt="Bukti pembayaran Finance"
            class="max-h-72 w-auto max-w-full object-contain rounded-lg border border-slate-200 bg-white p-1"
            @load="previewReady = true"
            @error="handleFileError"
          />
        </a>
        <p v-if="fileError" role="alert" class="text-rose-700 text-[13px]">{{ fileError }}</p>
      </div>

      <div v-if="reviewable" class="flex flex-wrap gap-2 pt-1">
        <button
          type="button"
          :disabled="!previewReady || saving"
          class="ui-btn ui-btn-primary ui-btn-sm"
          @click="review = 'approve'"
        >
          Tandai lunas
        </button>
        <button
          type="button"
          :disabled="!previewReady || saving"
          class="ui-btn ui-btn-danger-ghost ui-btn-sm border border-rose-200"
          @click="review = 'reject'"
        >
          Tolak bukti
        </button>
      </div>
    </template>

    <Modal
      :model-value="Boolean(review)"
      :title="review === 'reject' ? 'Tolak bukti pembayaran Finance' : 'Konfirmasi pelunasan invoice PO'"
      size="sm"
      @update:model-value="open => { if (!open && !saving) closeReview(); }"
    >
      <form v-if="review" class="space-y-4 text-[13px] text-slate-700" @submit.prevent="saveReview">
        <p>
          {{ review === 'reject'
            ? 'Finance akan melihat alasan penolakan dan dapat mengunggah bukti pembayaran pengganti.'
            : 'Pastikan nominal pada bukti sesuai dengan total invoice PO sebelum mencatat pelunasan.' }}
        </p>
        <dl class="space-y-2 border-y border-slate-200 py-3">
          <div class="flex justify-between gap-3">
            <dt class="text-slate-600">No. Invoice Supplier</dt>
            <dd class="text-right font-mono font-semibold text-slate-900">{{ invoice.invoiceNumber }}</dd>
          </div>
          <div class="flex justify-between gap-3">
            <dt class="text-slate-600">Pembayar</dt>
            <dd class="text-right text-slate-900">CV Alpharo Artha Jaya</dd>
          </div>
          <div class="flex justify-between gap-3">
            <dt class="text-slate-600">Kode PO</dt>
            <dd class="font-mono text-slate-800">{{ purchaseCode }}</dd>
          </div>
          <div class="flex justify-between gap-3 border-t border-slate-200 pt-2 font-semibold text-slate-900">
            <dt>Total tagihan</dt>
            <dd class="tabular-nums">Rp {{ Number(invoice.amount || 0).toLocaleString('id-ID') }}</dd>
          </div>
        </dl>
        <div v-if="review === 'reject'" class="space-y-1">
          <label for="po-proof-rejection-reason" class="text-[13px] font-medium text-slate-700">Alasan penolakan</label>
          <textarea
            id="po-proof-rejection-reason"
            v-model="reason"
            required
            maxlength="500"
            rows="3"
            placeholder="Contoh: Nominal pada tangkapan layar terpotong atau belum sesuai nilai PO."
            class="w-full rounded-lg border border-slate-300 p-2.5 text-[13px]"
          ></textarea>
        </div>
        <div class="flex flex-wrap justify-end gap-2">
          <button type="button" :disabled="saving" class="ui-btn ui-btn-secondary" @click="closeReview">Batal</button>
          <button
            type="submit"
            :disabled="saving || (review === 'reject' && !reason.trim())"
            class="ui-btn"
            :class="review === 'reject' ? 'ui-btn-danger' : 'ui-btn-primary'"
          >
            {{ saving ? 'Menyimpan…' : review === 'reject' ? 'Kirim penolakan' : 'Konfirmasi lunas' }}
          </button>
        </div>
      </form>
    </Modal>
  </section>
</template>

<script setup>
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import Modal from './Modal.vue';
import StatusBadge from './StatusBadge.vue';
import { orderError } from '../../services/orderWorkflow';
import { purchaseProofLabels, purchaseWorkflow } from '../../services/purchaseWorkflow';
import { useToast } from '../../services/toast';

const props = defineProps({
  purchaseId: { type: [Number, String], required: true },
  purchaseCode: { type: String, default: '' },
  invoice: { type: Object, required: true },
  proof: { type: Object, default: null },
  attempt: { type: Object, default: null },
  isPaid: Boolean,
  allowReview: Boolean,
  paymentTime: { type: Function, required: true },
});
const emit = defineEmits(['refresh', 'reviewed']);
const toast = useToast();

const reviewable = computed(() => (
  props.allowReview
  && props.proof?.status === 'pending'
  && !props.isPaid
  && Number(props.invoice?.amount || 0) > 0
));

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
onBeforeUnmount(() => {
  disposed = true;
  clearFile();
});

function handleFileError() {
  clearFile();
  fileError.value = 'Bukti pembayaran gagal ditampilkan. Klik Muat ulang bukti untuk mencoba lagi.';
}

async function loadProofFile() {
  const purchaseId = props.purchaseId;
  const proofId = props.proof?.id;
  clearFile();
  fileError.value = '';
  if (!purchaseId || !proofId) {
    loadingFile.value = false;
    return;
  }
  const seq = ++requestSeq;
  loadingFile.value = true;
  try {
    const file = await purchaseWorkflow.getPaymentProofFile(purchaseId, proofId);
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
  () => [props.purchaseId, props.proof?.id],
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
  const isReject = review.value === 'reject';
  if (isReject && !reason.value.trim()) return;
  saving.value = true;
  try {
    const res = isReject
      ? await purchaseWorkflow.rejectPaymentProof(props.purchaseId, props.proof.id, reason.value.trim())
      : await purchaseWorkflow.approvePaymentProof(props.purchaseId, props.proof.id, {
        invoiceNumber: props.invoice.invoiceNumber,
        amount: props.invoice.amount,
      });
    toast.success(
      isReject
        ? 'Bukti dikembalikan ke Finance untuk diperbaiki.'
        : `Pelunasan tercatat untuk invoice ${props.invoice.invoiceNumber}.`,
    );
    closeReview();
    emit('reviewed', res.purchase || null);
  } catch (error) {
    toast.error(orderError(error));
    if (error.response?.status === 409 || !error.response) {
      closeReview();
      emit('reviewed', null);
    }
  } finally {
    saving.value = false;
  }
}
</script>
