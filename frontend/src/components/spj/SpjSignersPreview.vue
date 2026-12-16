<template>
  <div class="rounded-xl border border-slate-200 bg-slate-50/60 p-4 text-xs">
    <p class="mb-3 text-xs font-semibold uppercase tracking-wide text-slate-500">
      Blok Penandatangan pada Hasil Cetakan Laporan
    </p>
    <div :class="['grid gap-4', columns.length > 1 ? 'sm:grid-cols-2' : 'sm:grid-cols-1 sm:max-w-md sm:ml-auto']">
      <div
        v-for="(col, idx) in columns"
        :key="idx"
        class="rounded-lg border border-slate-200 bg-white p-3.5 space-y-1.5"
      >
        <p v-if="col.dateLine" class="text-slate-500">{{ col.dateLine }}</p>
        <p class="font-semibold text-slate-800">{{ col.heading }}</p>
        <p v-if="col.org" class="text-slate-600">{{ col.org }}</p>
        <div class="pt-2.5 border-t border-dashed border-slate-200 mt-2 space-y-2">
          <p class="font-bold text-slate-900">{{ col.name }}</p>
          <div v-if="col.editableNip">
            <label :for="`${idPrefix}-pic-nip-${idx}`" class="mb-1 block text-xs font-medium text-slate-600">
              NIP Penandatangan
            </label>
            <input
              :id="`${idPrefix}-pic-nip-${idx}`"
              type="text"
              :value="nip"
              @input="$emit('update:nip', $event.target.value)"
              placeholder="Masukkan NIP"
              class="w-full rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 font-mono text-xs font-semibold text-slate-900 focus:border-alpharo-400 focus:ring-1 focus:ring-alpharo-400"
            />
          </div>
          <p v-else-if="col.sub" class="text-slate-500">{{ col.sub }}</p>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup>
defineProps({
  columns: { type: Array, required: true },
  nip: { type: String, default: '' },
  idPrefix: { type: String, default: 'spj-signer' },
});

defineEmits(['update:nip']);
</script>
