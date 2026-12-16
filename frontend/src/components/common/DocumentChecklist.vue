<template>
  <div class="space-y-3">
    <div class="flex items-center justify-between">
      <span class="text-xs font-semibold text-slate-700">
        Kelengkapan Dokumen
      </span>
      <span class="text-xs font-semibold text-slate-800 tabular-nums">
        {{ completeCount }} / 4 Lengkap
      </span>
    </div>

    <!-- Progress bar -->
    <div class="w-full bg-slate-200 h-1.5 rounded-full overflow-hidden">
      <div
        :class="[
          completeCount === 4 ? 'bg-green-600' : completeCount >= 2 ? 'bg-alpharo-600' : 'bg-amber-500',
          'h-full transition-all duration-300'
        ]"
        :style="{ width: `${(completeCount / 4) * 100}%` }"
      ></div>
    </div>

    <!-- Document Items (flat 1-level grid with dividers, no box-in-box) -->
    <div class="grid grid-cols-2 sm:grid-cols-4 divide-y sm:divide-y-0 sm:divide-x divide-slate-200 border-y border-slate-200 text-xs">
      <div
        v-for="doc in docEntries"
        :key="doc.key"
        class="py-2.5 sm:px-3 first:sm:pl-0 last:sm:pr-0 flex flex-col justify-between gap-1"
      >
        <div class="flex items-center justify-between gap-1.5 font-medium" :class="doc.data?.status === 'Lengkap' ? 'text-slate-900' : 'text-slate-600'">
          <span class="truncate">{{ doc.label }}</span>
          <CheckCircle2 v-if="doc.data?.status === 'Lengkap'" class="w-3.5 h-3.5 text-green-600 shrink-0" aria-hidden="true" />
          <Circle v-else class="w-3.5 h-3.5 text-slate-300 shrink-0" aria-hidden="true" />
        </div>
        <span class="text-xs truncate font-mono" :class="doc.data?.status === 'Lengkap' ? 'text-green-700 font-medium' : 'text-slate-500'">
          {{ doc.data?.number || 'Belum Dibuat' }}
        </span>
      </div>
    </div>
  </div>
</template>

<script setup>
import { computed } from 'vue';
import { CheckCircle2, Circle } from 'lucide-vue-next';

const props = defineProps({
  documents: {
    type: Object,
    default: () => ({}),
  },
});

const docEntries = computed(() => [
  { key: 'po', label: 'Purchase Order (PO)', data: props.documents?.po },
  { key: 'suratJalan', label: 'Surat Jalan', data: props.documents?.suratJalan },
  { key: 'bast', label: 'BAST', data: props.documents?.bast },
  { key: 'faktur', label: 'Faktur', data: props.documents?.faktur },
]);

const completeCount = computed(() => {
  return docEntries.value.filter((d) => d.data?.status === 'Lengkap').length;
});
</script>
