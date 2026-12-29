<template>
  <div class="ui-panel rounded-xl border border-slate-200 bg-slate-50/70 p-4 text-xs">
    <div v-if="mode === 'school'" class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
      <div class="flex items-start gap-3 min-w-0">
        <img
          v-if="context.school.logoDataUrl"
          :src="context.school.logoDataUrl"
          alt="Logo instansi"
          class="h-12 w-12 shrink-0 rounded border border-slate-200 bg-white object-contain p-1"
        />
        <div class="min-w-0 space-y-0.5">
          <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">
            Kop Surat Satuan Pendidikan (Tercetak di Atas Laporan)
          </p>
          <p class="font-medium text-slate-700">{{ context.school.governmentName }} · {{ context.school.departmentName }}</p>
          <p class="text-sm font-bold text-slate-900">{{ context.school.upperName || '—' }}</p>
          <p class="text-slate-600">
            {{ context.school.address }}
            <template v-if="context.school.phone && context.school.phone !== '—'"> · Telp: {{ context.school.phone }}</template>
            <template v-if="context.school.postalCode"> · Kode Pos: {{ context.school.postalCode }}</template>
          </p>
        </div>
      </div>
      <button type="button" class="ui-btn ui-btn-secondary ui-btn-sm shrink-0" @click="$emit('edit-project')">
        <span>Ubah Kop / Data Project</span>
      </button>
    </div>

    <div v-else class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
      <div class="space-y-0.5">
        <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">
          Kop Resmi Penyedia (Tercetak pada Stationery Perusahaan)
        </p>
        <p class="text-sm font-bold text-alpharo-700">{{ context.companyName }}</p>
        <p class="font-medium text-slate-700">GENERAL CONTRACTOR &amp; SUPPLIER</p>
        <p class="text-slate-600">
          Ruko Cibubur Indah Blok B No. 6, Jl. Lapangan Tembak Cibubur, Jakarta Timur · NPWP: 62.137.251.5-009.000
        </p>
      </div>
      <div v-if="showRecipient" class="rounded-lg border border-slate-200 bg-white px-3.5 py-2.5 sm:max-w-xs">
        <p class="text-xs font-medium text-slate-500">{{ cityDateLabel }}</p>
        <p class="mt-1 font-semibold text-slate-800">Kepada Yth. Kepala {{ context.school.displayName || '—' }}</p>
        <p class="text-slate-600">{{ context.school.address }}</p>
      </div>
    </div>
  </div>
</template>

<script setup>
import { computed } from 'vue';
import { formatIndonesianDateParts } from '../../utils/spjReportModel';

const props = defineProps({
  mode: { type: String, default: 'school' }, // 'school' | 'alpharo'
  context: { type: Object, required: true },
  docDate: { type: String, default: '' },
  showRecipient: { type: Boolean, default: true },
});

defineEmits(['edit-project']);

const cityDateLabel = computed(() => `${props.context.city}, ${formatIndonesianDateParts(props.docDate).full}`);
</script>
