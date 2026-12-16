<script setup>
import { onBeforeUnmount, ref } from 'vue';
import { Image as ImageIcon } from 'lucide-vue-next';
import { purchaseWorkflow } from '../../services/purchaseWorkflow';
import { orderError } from '../../services/orderWorkflow';
import { useToast } from '../../services/toast';

const props = defineProps({
  purchaseId: { type: [Number, String], default: null },
  receipts: { type: Array, default: () => [] },
});

const toast = useToast();
const previews = ref({});
const loadingKey = ref('');
const openKeys = ref(new Set());

const date = value => value ? String(value).slice(0, 10) : 'Tanggal tidak dicatat';

function photoItems(receipt) {
  if (!receipt) return [];
  if (Array.isArray(receipt.proof_photo_items) && receipt.proof_photo_items.length > 0) {
    return receipt.proof_photo_items;
  }
  if (receipt.has_proof_photo) {
    return [{ index: 0, name: receipt.proof_photo_name || `Bukti Foto #${receipt.id}` }];
  }
  return [];
}

async function togglePhoto(receipt, photo) {
  if (!receipt?.id || !props.purchaseId) return;
  const index = Number(photo?.index ?? 0);
  const key = `${receipt.id}-${index}`;
  const next = new Set(openKeys.value);
  if (next.has(key)) {
    next.delete(key);
    openKeys.value = next;
    return;
  }
  if (!previews.value[key]) {
    loadingKey.value = key;
    try {
      const blob = await purchaseWorkflow.getReceiptPhoto(props.purchaseId, receipt.id, index);
      previews.value = { ...previews.value, [key]: URL.createObjectURL(blob) };
    } catch (cause) {
      toast.error(orderError(cause));
      return;
    } finally {
      loadingKey.value = '';
    }
  }
  next.add(key);
  openKeys.value = next;
}

onBeforeUnmount(() => {
  for (const url of Object.values(previews.value)) {
    if (url) URL.revokeObjectURL(url);
  }
});
</script>
<template>
  <details class="border-t border-slate-200 pt-3 text-xs">
    <summary class="cursor-pointer font-semibold text-slate-700 hover:text-slate-900">Riwayat Penerimaan ({{ receipts.length }})</summary>
    <p v-if="!receipts.length" class="pt-2 text-slate-500">Belum ada pemeriksaan penerimaan.</p>
    <div v-for="receipt in receipts" :key="receipt.id || receipt.idempotency_key" class="mt-3 border-t border-slate-100 pt-3">
      <div class="flex flex-wrap items-start justify-between gap-2">
        <p class="font-semibold">Penerimaan #{{ receipt.id }} · {{ date(receipt.received_date) }}</p>
        <p class="text-slate-600">Penerima: {{ receipt.receiver?.name || receipt.receiver_name || 'Tidak dicatat (data historis)' }}</p>
      </div>
      <p v-if="receipt.notes" class="mt-2 text-slate-600">{{ receipt.notes }}</p>
      <div v-if="photoItems(receipt).length > 0 && purchaseId" class="mt-2 space-y-2">
        <div class="flex flex-wrap gap-1.5">
          <button
            v-for="photo in photoItems(receipt)"
            :key="`${receipt.id}-${photo.index}`"
            type="button"
            :disabled="loadingKey === `${receipt.id}-${photo.index}`"
            class="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-2.5 py-1 text-xs font-medium text-alpharo-700 hover:bg-slate-50"
            @click="togglePhoto(receipt, photo)"
          >
            <ImageIcon class="h-3.5 w-3.5" />
            <span>{{ loadingKey === `${receipt.id}-${photo.index}` ? 'Memuat…' : (openKeys.has(`${receipt.id}-${photo.index}`) ? `Tutup Foto ${photo.index + 1}` : `Bukti Foto ${photo.index + 1}`) }}</span>
          </button>
        </div>
        <div class="grid max-w-md grid-cols-3 gap-2">
          <template v-for="photo in photoItems(receipt)" :key="`img-${receipt.id}-${photo.index}`">
            <img
              v-if="openKeys.has(`${receipt.id}-${photo.index}`) && previews[`${receipt.id}-${photo.index}`]"
              :src="previews[`${receipt.id}-${photo.index}`]"
              :alt="photo.name || `Bukti foto ${photo.index + 1}`"
              class="aspect-square w-full rounded-lg border border-slate-200 bg-white object-cover"
            />
          </template>
        </div>
      </div>
      <div class="mt-3 min-w-0 sm:overflow-x-auto">
        <table class="block w-full min-w-0 text-left sm:table sm:min-w-[540px]">
          <thead class="hidden border-b bg-slate-50 text-slate-500 sm:table-header-group"><tr><th class="p-2">Barang</th><th class="p-2 text-right">Diterima</th><th class="p-2 text-right">Ditolak / Retur</th><th class="p-2">Alasan Penolakan</th></tr></thead>
          <tbody class="block divide-y divide-slate-100 sm:table-row-group"><tr v-for="(line, index) in receipt.lines || []" :key="index" class="grid min-w-0 grid-cols-2 sm:table-row">
            <td class="col-span-2 block min-w-0 break-words p-2 sm:table-cell">{{ line.name || line.sku }}<span class="block break-all text-xs text-slate-500">{{ line.sku }} · {{ line.unit }}</span></td>
            <td class="block min-w-0 p-2 sm:table-cell sm:text-right"><span class="mb-1 block text-xs text-slate-500 sm:hidden">Diterima</span>{{ line.accepted_qty }}</td>
            <td class="block min-w-0 p-2 sm:table-cell sm:text-right"><span class="mb-1 block text-xs text-slate-500 sm:hidden">Ditolak / Retur</span>{{ line.rejected_qty }}</td>
            <td class="col-span-2 block min-w-0 break-words p-2 sm:table-cell"><span class="mb-1 block text-xs text-slate-500 sm:hidden">Alasan Penolakan</span>{{ line.reason || '—' }}</td>
          </tr></tbody>
        </table>
      </div>
    </div>
  </details>
</template>
