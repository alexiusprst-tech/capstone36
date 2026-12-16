<script setup>
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { Camera, CheckCircle2, Image as ImageIcon, X, XCircle } from 'lucide-vue-next';
import Modal from './Modal.vue';
import ShippingStatusLabel from './ShippingStatusLabel.vue';
import { purchaseWorkflow } from '../../services/purchaseWorkflow';
import { isReadyForWarehouseReceiving } from '../../services/shippingStatus';
import { orderError } from '../../services/orderWorkflow';
import { useToast } from '../../services/toast';

const props = defineProps({
  modelValue: Boolean,
  purchase: { type: Object, default: null },
  mode: { type: String, default: 'finance' },
});
const emit = defineEmits(['update:modelValue', 'updated']);

const toast = useToast();
const SHIPPING_ACTIONS = ['dispatch', 'tracking', 'arrival', 'replacement'];
const TRACKED_ACTIONS = [...SHIPPING_ACTIONS, 'discrepancy', 'followup', 'receipt'];
const ALLOWED_MIME = new Set(['image/jpeg', 'image/png', 'image/webp']);
const MAX_PHOTO_BYTES = 5 * 1024 * 1024;
const MAX_PHOTOS = 3;

const decision = ref('accept');
const notesOrReason = ref('');
const photoSlots = ref([null, null, null]);
const activeSlotIndex = ref(0);
const photoInputRef = ref(null);
const submitting = ref(false);
const formError = ref('');

const receiptPhotoPreviews = ref({});
const loadingPhotoKey = ref('');
const enlargedPhoto = ref(null);

const delivery = computed(() => props.purchase?.delivery_info || {});
const remainingLines = computed(() => (props.purchase?.receipt_summary || []).filter(line => Number(line.remaining_qty || 0) > 0));
const remainingTotal = computed(() => remainingLines.value.reduce((sum, line) => sum + Number(line.remaining_qty || 0), 0));
const uploadedPhotos = computed(() => photoSlots.value.filter(Boolean));
const isComplete = computed(() => props.purchase?.status === 'DITERIMA_GUDANG');
const isCancelled = computed(() => ['DIBATALKAN', 'DITOLAK', 'CANCELLED'].includes(props.purchase?.status));
const canActOnShipment = computed(() => (
  props.mode === 'warehouse'
  && isReadyForWarehouseReceiving(props.purchase)
  && remainingTotal.value > 0
));
const waitingInfo = computed(() => {
  if (props.mode !== 'warehouse' || isComplete.value || isCancelled.value || remainingTotal.value === 0 || canActOnShipment.value) {
    return '';
  }
  const st = String(props.purchase?.supplier_status || '');
  if (props.purchase?.pending_followup || ['Ketidaksesuaian Fisik (Menunggu Retur)', 'Ketidaksesuaian', 'Barang Pengganti Dipesan'].includes(st)) {
    return 'Barang ditolak sebelumnya sedang menunggu pengiriman ulang dari Supplier.';
  }
  if (st === 'Barang Pengganti Dikirim') {
    return 'Barang pengganti sedang dikirim. Aksi Terima / Tolak Barang aktif saat status pengiriman Menuju Alamat Gudang.';
  }
  return 'Aksi Terima / Tolak Barang akan muncul otomatis saat status pengiriman dari Supplier mencapai Menuju Alamat Gudang.';
});

const receiptsById = computed(() => new Map((props.purchase?.receipts || []).map(r => [Number(r.id), r])));
const events = computed(() => (
  (props.purchase?.progress_history || [])
    .filter(event => TRACKED_ACTIONS.includes(event.action))
    .slice()
    .reverse()
));
const fallbackMilestones = computed(() => (events.value.length ? [] : (delivery.value.milestones || [])));
const shippingUpdated = computed(() => (
  events.value.find(event => SHIPPING_ACTIONS.includes(event.action))?.timestamp || delivery.value.last_updated
));

function localDate() {
  return new Date().toLocaleDateString('en-CA', { timeZone: 'Asia/Jakarta' });
}

function revokeAllSlotPreviews() {
  for (const slot of photoSlots.value) {
    if (slot?.previewUrl) URL.revokeObjectURL(slot.previewUrl);
  }
  photoSlots.value = [null, null, null];
}

function revokeHistoryPreviews() {
  for (const url of Object.values(receiptPhotoPreviews.value)) {
    if (url) URL.revokeObjectURL(url);
  }
  receiptPhotoPreviews.value = {};
  enlargedPhoto.value = null;
}

function resetForm() {
  revokeAllSlotPreviews();
  decision.value = 'accept';
  notesOrReason.value = '';
  formError.value = '';
}

watch(
  [() => props.modelValue, () => props.purchase?.id],
  ([open, id], [prevOpen, prevId]) => {
    if (!open) {
      resetForm();
      revokeHistoryPreviews();
      return;
    }
    if (!prevOpen || id !== prevId) {
      resetForm();
      revokeHistoryPreviews();
    }
  },
);

onBeforeUnmount(() => {
  revokeAllSlotPreviews();
  revokeHistoryPreviews();
});

function openPhotoPicker(slotIndex = 0) {
  if (submitting.value) return;
  activeSlotIndex.value = slotIndex;
  photoInputRef.value?.click();
}

function onPhotoSelected(event) {
  const input = event.target;
  const selectedFiles = Array.from(input?.files || []);
  if (input) input.value = '';
  if (!selectedFiles.length) return;

  formError.value = '';
  const validFiles = [];
  for (const file of selectedFiles) {
    if (!ALLOWED_MIME.has(file.type)) {
      formError.value = 'Format bukti foto harus JPG, PNG, atau WebP.';
      continue;
    }
    if (file.size > MAX_PHOTO_BYTES) {
      formError.value = 'Ukuran setiap bukti foto maksimal 5 MB.';
      continue;
    }
    validFiles.push(file);
  }
  if (!validFiles.length) return;

  const nextSlots = [...photoSlots.value];
  const targetOrder = [
    activeSlotIndex.value,
    ...[0, 1, 2].filter(idx => idx !== activeSlotIndex.value && !nextSlots[idx]),
  ];

  let placed = 0;
  for (const file of validFiles) {
    const slotIdx = targetOrder[placed];
    if (slotIdx === undefined) break;
    if (nextSlots[slotIdx]?.previewUrl) {
      URL.revokeObjectURL(nextSlots[slotIdx].previewUrl);
    }
    nextSlots[slotIdx] = {
      file,
      name: file.name,
      previewUrl: URL.createObjectURL(file),
    };
    placed++;
  }
  photoSlots.value = nextSlots;
}

function removePhoto(slotIndex) {
  if (submitting.value) return;
  const nextSlots = [...photoSlots.value];
  if (nextSlots[slotIndex]?.previewUrl) {
    URL.revokeObjectURL(nextSlots[slotIndex].previewUrl);
  }
  nextSlots[slotIndex] = null;
  photoSlots.value = nextSlots;
}

async function submitDecision() {
  if (submitting.value || !props.purchase || !canActOnShipment.value) return;
  formError.value = '';

  const files = uploadedPhotos.value.map(slot => slot.file);
  if (!files.length) {
    formError.value = 'Unggah minimal 1 bukti foto barang terlebih dahulu.';
    return;
  }

  const trimmedNote = notesOrReason.value.trim();
  if (decision.value === 'reject' && !trimmedNote) {
    formError.value = 'Alasan penolakan wajib diisi agar Supplier mengetahui barang yang harus dikirim ulang.';
    return;
  }

  const items = remainingLines.value.map(line => (
    decision.value === 'reject'
      ? { line_index: line.line_index, accepted_qty: 0, rejected_qty: Number(line.remaining_qty), reason: trimmedNote }
      : { line_index: line.line_index, accepted_qty: Number(line.remaining_qty), rejected_qty: 0, reason: '' }
  ));

  const payload = {
    idempotency_key: crypto.randomUUID(),
    version: Number(props.purchase.progress_version || 0),
    received_date: localDate(),
    notes: trimmedNote,
    items,
  };

  submitting.value = true;
  try {
    const result = await purchaseWorkflow.receive(props.purchase, payload, files);
    const updatedPurchase = result?.purchase || result;
    emit('updated', updatedPurchase);
    if (decision.value === 'reject') {
      toast.success('Penolakan barang & bukti foto tersimpan. Supplier dapat langsung mengirim ulang barang pengganti.');
    } else {
      toast.success('Penerimaan barang & bukti foto tersimpan. Stok gudang telah diperbarui.');
    }
    emit('update:modelValue', false);
  } catch (cause) {
    formError.value = orderError(cause);
  } finally {
    submitting.value = false;
  }
}

function receiptForEvent(event) {
  if (event?.action !== 'receipt' || !event.receipt_id) return null;
  return receiptsById.value.get(Number(event.receipt_id)) || null;
}

function photoItemsForReceipt(receipt) {
  if (!receipt) return [];
  if (Array.isArray(receipt.proof_photo_items) && receipt.proof_photo_items.length > 0) {
    return receipt.proof_photo_items;
  }
  if (receipt.has_proof_photo) {
    return [{ index: 0, name: receipt.proof_photo_name || `Bukti Foto #${receipt.id}` }];
  }
  return [];
}

async function viewReceiptPhoto(receipt, photoItem) {
  if (!receipt?.id || !props.purchase?.id) return;
  const index = Number(photoItem?.index ?? 0);
  const key = `${receipt.id}-${index}`;
  const existing = receiptPhotoPreviews.value[key];
  if (existing) {
    enlargedPhoto.value = { url: existing, name: photoItem?.name || `Bukti Foto ${index + 1}` };
    return;
  }
  loadingPhotoKey.value = key;
  try {
    const blob = await purchaseWorkflow.getReceiptPhoto(props.purchase.id, receipt.id, index);
    const url = URL.createObjectURL(blob);
    receiptPhotoPreviews.value = { ...receiptPhotoPreviews.value, [key]: url };
    enlargedPhoto.value = { url, name: photoItem?.name || `Bukti Foto ${index + 1}` };
  } catch (cause) {
    toast.error(orderError(cause));
  } finally {
    loadingPhotoKey.value = '';
  }
}

function formatDate(value) {
  if (!value) return 'Waktu tidak dicatat';
  const parsed = new Date(value);
  return Number.isNaN(parsed.getTime()) ? String(value) : parsed.toLocaleString('id-ID');
}

function actionTitle(value) {
  return ({
    dispatch: 'Supplier mengirim barang',
    tracking: 'Pembaruan posisi pengiriman',
    arrival: 'Barang tiba di Gudang',
    replacement: 'Pengiriman barang pengganti',
    discrepancy: 'Ketidaksesuaian penerimaan',
    followup: 'Finance menindaklanjuti Supplier',
    receipt: 'Pemeriksaan penerimaan Gudang',
  })[value] || value;
}

function isShippingEvent(event) {
  return SHIPPING_ACTIONS.includes(event.action);
}

function eventStatus(event) {
  if (event.action === 'receipt') {
    return event.after?.supplier_status || '';
  }
  if (!isShippingEvent(event)) return '';
  return event.after?.delivery_info?.shipping_status || event.after?.supplier_status || '';
}

function eventLocation(event) {
  if (!isShippingEvent(event)) return '';
  const nextLoc = String(event.after?.delivery_info?.current_location || '').trim();
  const prevLoc = String(event.before?.delivery_info?.current_location || '').trim();
  if (!nextLoc) return '';
  if (event.action === 'tracking' && nextLoc === prevLoc && event.after?.delivery_info?.shipping_status === event.before?.delivery_info?.shipping_status) {
    return '';
  }
  return nextLoc;
}

function eventNote(event) {
  if (event.action === 'receipt') {
    const receipt = receiptForEvent(event);
    const rejectedLine = (receipt?.lines || []).find(line => Number(line.rejected_qty) > 0 && line.reason);
    return rejectedLine?.reason || receipt?.notes || String(event.after?.discrepancy_reason || '').trim();
  }
  if (event.action === 'followup') {
    const ref = event.after?.followup_reference ? `[${event.after.followup_reference}] ` : '';
    return `${ref}${event.after?.followup_notes || ''}`.trim();
  }
  if (event.action === 'discrepancy') {
    return String(event.after?.discrepancy_reason || '').trim();
  }
  if (!isShippingEvent(event)) return '';
  const nextNote = String(event.after?.delivery_info?.notes || '').trim();
  const prevNote = String(event.before?.delivery_info?.notes || '').trim();
  if (!nextNote) return '';
  if (event.action === 'tracking' && nextNote === prevNote) return '';
  return nextNote;
}
</script>

<template>
  <Modal
    :model-value="modelValue"
    :title="`Cek Resi & Penerimaan ${purchase?.purchase_code || ''}`"
    subtitle="Pantau pengiriman dari Supplier dan konfirmasi penerimaan atau penolakan barang."
    size="xl"
    @update:model-value="$emit('update:modelValue', $event)"
  >
    <div class="space-y-5 text-sm">
      <dl class="grid gap-x-5 gap-y-3 border-b border-slate-200 pb-4 sm:grid-cols-2">
        <div>
          <dt class="text-xs text-slate-500">Ekspedisi / Kurir</dt>
          <dd class="mt-1 font-medium text-slate-900">{{ delivery.courier || 'Belum diisi Supplier' }}</dd>
        </div>
        <div>
          <dt class="text-xs text-slate-500">No. Resi / Plat Kendaraan</dt>
          <dd class="mt-1 break-all font-mono font-semibold text-slate-900">{{ delivery.tracking_number || 'Belum tersedia' }}</dd>
        </div>
        <div>
          <dt class="text-xs text-slate-500">No. Surat Jalan Supplier</dt>
          <dd class="mt-1 text-slate-900">{{ delivery.surat_jalan || 'Belum tersedia' }}</dd>
        </div>
        <div>
          <dt class="text-xs text-slate-500">Status Pengiriman Saat Ini</dt>
          <dd class="mt-1 font-medium text-slate-900">
            <ShippingStatusLabel :status="delivery.shipping_status || purchase?.supplier_status" />
          </dd>
        </div>
        <div>
          <dt class="text-xs text-slate-500">Tanggal Kirim</dt>
          <dd class="mt-1 text-slate-900">{{ delivery.dispatch_date || 'Belum tersedia' }}</dd>
        </div>
        <div>
          <dt class="text-xs text-slate-500">Estimasi Tiba</dt>
          <dd class="mt-1 text-slate-900">{{ delivery.est_arrival || 'Belum tersedia' }}</dd>
        </div>
        <div>
          <dt class="text-xs text-slate-500">Lokasi Terakhir Dicatat</dt>
          <dd class="mt-1 text-slate-900">{{ delivery.current_location || 'Belum dicatat' }}</dd>
        </div>
        <div>
          <dt class="text-xs text-slate-500">Pembaruan Terakhir</dt>
          <dd class="mt-1 text-slate-900">{{ shippingUpdated ? formatDate(shippingUpdated) : 'Belum dicatat' }}</dd>
        </div>
      </dl>

      <!-- Unified Warehouse Receive / Reject Upload Form -->
      <section v-if="canActOnShipment" class="rounded-xl border border-slate-200 bg-slate-50/70 p-4 space-y-4">
        <div>
          <h4 class="text-sm font-semibold text-slate-900">Konfirmasi Barang di Gudang</h4>
          <p class="mt-0.5 text-xs text-slate-600">
            Pilih aksi <strong>Terima Barang</strong> atau <strong>Tolak Barang</strong> lalu unggah bukti foto fisik ({{ remainingLines.length }} jenis barang · {{ remainingTotal.toLocaleString('id-ID') }} unit tersisa).
          </p>
        </div>

        <form class="space-y-4" @submit.prevent="submitDecision">
          <p v-if="formError" role="alert" class="rounded-lg border border-rose-200 bg-rose-50 px-3 py-2 text-xs font-medium text-rose-800">
            {{ formError }}
          </p>

          <!-- Pilihan Aksi: Terima atau Tolak -->
          <div role="radiogroup" aria-label="Pilih tindakan penerimaan barang" class="grid gap-2.5 sm:grid-cols-2">
            <button
              type="button"
              role="radio"
              :aria-checked="decision === 'accept'"
              :disabled="submitting"
              class="flex items-start gap-2.5 rounded-xl border p-3 text-left transition-colors"
              :class="decision === 'accept'
                ? 'border-alpharo-600 bg-white ring-1 ring-alpharo-600/20'
                : 'border-slate-200 bg-white/70 hover:bg-white'"
              @click="decision = 'accept'; formError = ''"
            >
              <CheckCircle2 class="mt-0.5 h-4 w-4 shrink-0" :class="decision === 'accept' ? 'text-alpharo-600' : 'text-slate-400'" />
              <div>
                <span class="block text-xs font-semibold" :class="decision === 'accept' ? 'text-alpharo-700' : 'text-slate-800'">Terima Barang</span>
                <span class="mt-0.5 block text-[11px] leading-relaxed text-slate-500">Barang diterima lengkap sesuai PO dan otomatis menambah stok gudang.</span>
              </div>
            </button>

            <button
              type="button"
              role="radio"
              :aria-checked="decision === 'reject'"
              :disabled="submitting"
              class="flex items-start gap-2.5 rounded-xl border p-3 text-left transition-colors"
              :class="decision === 'reject'
                ? 'border-rose-600 bg-white ring-1 ring-rose-600/20'
                : 'border-slate-200 bg-white/70 hover:bg-white'"
              @click="decision = 'reject'; formError = ''"
            >
              <XCircle class="mt-0.5 h-4 w-4 shrink-0" :class="decision === 'reject' ? 'text-rose-600' : 'text-slate-400'" />
              <div>
                <span class="block text-xs font-semibold" :class="decision === 'reject' ? 'text-rose-700' : 'text-slate-800'">Tolak Barang</span>
                <span class="mt-0.5 block text-[11px] leading-relaxed text-slate-500">Stok tidak bertambah dan Supplier dapat langsung mengirim ulang pengganti.</span>
              </div>
            </button>
          </div>

          <!-- 3 Kartu Pratinjau Foto -->
          <div>
            <div class="mb-2 flex items-center justify-between gap-2">
              <span class="text-xs font-medium text-slate-700">
                Bukti Foto {{ decision === 'reject' ? 'Kondisi / Kerusakan Barang' : 'Penerimaan Barang' }} <span class="text-rose-500">*</span>
              </span>
              <span class="text-[11px] tabular-nums text-slate-500">{{ uploadedPhotos.length }} / {{ MAX_PHOTOS }} foto</span>
            </div>
            <input
              ref="photoInputRef"
              type="file"
              multiple
              accept="image/jpeg,image/png,image/webp"
              class="sr-only"
              @change="onPhotoSelected"
            />
            <div class="grid max-w-md grid-cols-3 gap-3">
              <div
                v-for="(slot, idx) in photoSlots"
                :key="idx"
                class="relative aspect-square"
              >
                <div
                  v-if="slot"
                  class="group relative h-full w-full overflow-hidden rounded-xl border border-slate-200 bg-slate-900"
                >
                  <img
                    :src="slot.previewUrl"
                    :alt="`Pratinjau bukti foto ${idx + 1}`"
                    class="h-full w-full cursor-pointer object-cover transition-transform duration-150 group-hover:scale-105"
                    @click="openPhotoPicker(idx)"
                  />
                  <button
                    type="button"
                    :disabled="submitting"
                    :aria-label="`Hapus foto ${idx + 1}`"
                    class="absolute right-1.5 top-1.5 inline-flex h-6 w-6 items-center justify-center rounded-full bg-slate-950/70 text-white transition-colors hover:bg-slate-950"
                    @click.stop="removePhoto(idx)"
                  >
                    <X class="h-3.5 w-3.5" />
                  </button>
                </div>
                <button
                  v-else
                  type="button"
                  :disabled="submitting"
                  :aria-label="`Upload foto ${idx + 1}`"
                  class="flex h-full w-full flex-col items-center justify-center gap-1.5 rounded-xl border-2 border-dashed border-slate-300 bg-white p-2 text-slate-500 transition-colors hover:border-alpharo-400 hover:bg-alpharo-50/30 hover:text-alpharo-700"
                  @click="openPhotoPicker(idx)"
                >
                  <Camera class="h-7 w-7 stroke-[1.75]" />
                  <span class="text-xs font-medium">Upload</span>
                </button>
              </div>
            </div>
            <p class="mt-1.5 text-[11px] text-slate-500">
              Unggah minimal 1 foto (maksimal 3 foto · format JPG, PNG, atau WebP · maks. 5 MB/foto).
            </p>
          </div>

          <!-- Alasan Penolakan / Catatan -->
          <div>
            <label for="warehouse-tracking-note" class="mb-1 block text-xs font-medium text-slate-700">
              <template v-if="decision === 'reject'">Alasan Penolakan <span class="text-rose-500">*</span></template>
              <template v-else>Catatan Penerimaan (Opsional)</template>
            </label>
            <textarea
              id="warehouse-tracking-note"
              v-model="notesOrReason"
              :required="decision === 'reject'"
              :disabled="submitting"
              rows="2"
              maxlength="2000"
              :placeholder="decision === 'reject'
                ? 'Jelaskan kerusakan atau ketidaksesuaian barang agar Supplier dapat mengirim ulang pengganti...'
                : 'Catatan tambahan kondisi kemasan atau serah terima (opsional)...'"
              class="block w-full rounded-lg border bg-white p-2.5 text-xs text-slate-800 focus:outline-hidden focus:ring-2"
              :class="decision === 'reject'
                ? 'border-rose-300 focus:border-rose-500 focus:ring-rose-500/20'
                : 'border-slate-300 focus:border-alpharo-500 focus:ring-alpharo-500/20'"
            ></textarea>
          </div>

          <div class="flex flex-wrap items-center justify-end gap-2 pt-1">
            <button
              type="submit"
              :disabled="submitting || uploadedPhotos.length === 0"
              :class="[
                'ui-btn',
                decision === 'reject'
                  ? 'border border-rose-600 bg-rose-600 text-white hover:bg-rose-700 disabled:opacity-50'
                  : 'ui-btn-primary',
              ]"
            >
              {{ submitting ? 'Menyimpan…' : (decision === 'reject' ? 'Konfirmasi Tolak Barang' : 'Konfirmasi Terima Barang') }}
            </button>
          </div>
        </form>
      </section>

      <p
        v-else-if="waitingInfo"
        class="rounded-lg border border-slate-200 bg-slate-50 px-3.5 py-2.5 text-xs text-slate-600"
      >
        {{ waitingInfo }}
      </p>

      <p
        v-if="delivery.notes && !events.length && !fallbackMilestones.length"
        class="border-l-2 border-slate-200 pl-3 text-xs text-slate-600"
      >
        {{ delivery.notes }}
      </p>

      <!-- Preview Bukti Foto Terbuka -->
      <div v-if="enlargedPhoto" class="rounded-xl border border-slate-200 bg-slate-50 p-3 space-y-2">
        <div class="flex items-center justify-between gap-2">
          <p class="truncate text-xs font-semibold text-slate-800">{{ enlargedPhoto.name }}</p>
          <button type="button" class="rounded-md p-1 text-slate-500 hover:bg-slate-200 hover:text-slate-800" @click="enlargedPhoto = null">
            <X class="h-4 w-4" />
          </button>
        </div>
        <img :src="enlargedPhoto.url" :alt="enlargedPhoto.name" class="max-h-72 w-full rounded-lg border border-slate-200 bg-white object-contain" />
      </div>

      <section>
        <h4 class="border-b border-slate-200 pb-2 font-semibold text-slate-900">Riwayat Pengiriman &amp; Pemeriksaan</h4>

        <p v-if="!events.length && !fallbackMilestones.length" class="py-4 text-xs text-slate-500">
          Belum ada pembaruan pengiriman yang tercatat.
        </p>

        <ol v-else-if="events.length" class="divide-y divide-slate-100">
          <li
            v-for="(event, index) in events"
            :key="event.version || `${event.action}-${index}`"
            class="py-3"
          >
            <div class="flex flex-wrap items-baseline justify-between gap-2">
              <p class="font-medium text-slate-900">{{ actionTitle(event.action) }}</p>
              <time class="text-xs text-slate-500">{{ formatDate(event.timestamp) }}</time>
            </div>
            <p class="mt-0.5 text-xs text-slate-500">
              {{ event.user || 'Petugas tidak dicatat' }}<span v-if="event.role"> · {{ event.role }}</span>
            </p>
            <p v-if="eventStatus(event)" class="mt-2 text-slate-800">
              <ShippingStatusLabel :status="eventStatus(event)" />
            </p>
            <p v-if="eventLocation(event)" class="mt-1 text-xs text-slate-600">
              Lokasi: {{ eventLocation(event) }}
            </p>
            <p v-if="eventNote(event)" class="mt-1 text-xs text-slate-600">
              {{ eventNote(event) }}
            </p>
            <div v-if="photoItemsForReceipt(receiptForEvent(event)).length > 0" class="mt-2 flex flex-wrap gap-1.5">
              <button
                v-for="photo in photoItemsForReceipt(receiptForEvent(event))"
                :key="`${receiptForEvent(event).id}-${photo.index}`"
                type="button"
                :disabled="loadingPhotoKey === `${receiptForEvent(event).id}-${photo.index}`"
                class="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-2.5 py-1 text-xs font-medium text-alpharo-700 hover:bg-slate-50"
                @click="viewReceiptPhoto(receiptForEvent(event), photo)"
              >
                <ImageIcon class="h-3.5 w-3.5" />
                <span>{{ loadingPhotoKey === `${receiptForEvent(event).id}-${photo.index}` ? 'Memuat…' : `Bukti Foto ${photo.index + 1}` }}</span>
              </button>
            </div>
          </li>
        </ol>

        <ol v-else class="divide-y divide-slate-100">
          <li v-for="(milestone, index) in fallbackMilestones" :key="index" class="py-3">
            <p class="font-medium text-slate-900">
              <ShippingStatusLabel :status="milestone.status" fallback="Pembaruan pengiriman" />
            </p>
            <p class="mt-1 text-xs text-slate-500">
              {{ milestone.date || milestone.timestamp || 'Waktu tidak dicatat' }}<span v-if="milestone.location"> · {{ milestone.location }}</span>
            </p>
            <p v-if="milestone.notes" class="mt-1 text-xs text-slate-600">{{ milestone.notes }}</p>
          </li>
        </ol>
      </section>
    </div>
  </Modal>
</template>
