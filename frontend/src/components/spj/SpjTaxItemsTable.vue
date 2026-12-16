<template>
  <div class="space-y-2.5">
    <div class="flex flex-wrap items-center justify-between gap-2">
      <div>
        <p class="text-xs font-semibold text-slate-800">{{ title }}</p>
        <p v-if="subtitle" class="text-xs text-slate-500">{{ subtitle }}</p>
      </div>
      <button
        v-if="editable"
        type="button"
        class="ui-btn ui-btn-tonal ui-btn-sm"
        @click="$emit('add-row')"
      >
        <Plus class="h-3.5 w-3.5" />
        <span>{{ addLabel }}</span>
      </button>
    </div>

    <div class="overflow-x-auto">
      <table class="ui-table-wide ui-table w-full border border-slate-200 border-collapse text-left text-xs">
        <thead class="border-b border-slate-200 bg-slate-50 font-semibold text-slate-700">
          <tr>
            <th class="w-10 p-2 text-center">No.</th>
            <th class="p-2">Komponen</th>
            <th class="w-20 p-2 text-center">Volume</th>
            <th class="w-24 p-2 text-center">Satuan</th>
            <th class="w-32 p-2 text-right">Harga</th>
            <th class="w-32 p-2 text-right">Netto</th>
            <th class="w-28 p-2 text-right">PPN {{ formatRate(allocated.vatRate) }}%</th>
            <th class="w-32 p-2 text-right">Bruto</th>
            <th v-if="editable" class="w-12 p-2 text-center">Aksi</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
          <tr v-if="subHeader" class="bg-slate-50/50">
            <td :colspan="editable ? 9 : 8" class="px-3 py-1.5 font-semibold uppercase text-slate-800">
              {{ subHeader }}
            </td>
          </tr>
          <tr v-for="(raw, idx) in items" :key="idx" class="hover:bg-slate-50/50">
            <td class="p-2 text-center font-medium text-slate-500">{{ idx + 1 }}</td>
            <td class="p-2">
              <input
                v-if="editable"
                type="text"
                v-model="raw[nameKey]"
                :aria-label="`${nameAriaPrefix} baris ${idx + 1}`"
                :placeholder="namePlaceholder"
                class="w-full rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 font-medium text-slate-900 focus:ring-1 focus:ring-alpharo-400"
                @input="$emit('recalculate')"
              />
              <div v-else class="font-medium text-slate-900">
                {{ allocated.items[idx]?.name || '—' }}
                <span v-if="allocated.items[idx]?.specs" class="block text-xs text-slate-500">{{ allocated.items[idx].specs }}</span>
              </div>
            </td>
            <td class="p-2 text-center">
              <input
                v-if="editable"
                type="number"
                min="1"
                v-model.number="raw.quantity"
                :aria-label="`Jumlah baris ${idx + 1}`"
                class="w-20 rounded-lg border border-slate-300 bg-white px-2 py-1.5 text-center font-semibold text-slate-900"
                @input="$emit('recalculate')"
              />
              <span v-else class="font-semibold text-slate-900 tabular-nums">{{ allocated.items[idx]?.quantity ?? 0 }}</span>
            </td>
            <td class="p-2 text-center">
              <input
                v-if="editable"
                type="text"
                v-model="raw.unit"
                :aria-label="`Satuan baris ${idx + 1}`"
                placeholder="UNIT"
                class="w-20 rounded-lg border border-slate-300 bg-white px-2 py-1.5 text-center text-slate-800"
                @input="$emit('recalculate')"
              />
              <span v-else class="text-slate-700">{{ allocated.items[idx]?.unit || 'UNIT' }}</span>
            </td>
            <td class="p-2 text-right">
              <input
                v-if="editable"
                type="number"
                min="0"
                v-model.number="raw.price"
                :aria-label="`Harga satuan baris ${idx + 1}`"
                class="w-28 rounded-lg border border-slate-300 bg-white px-2 py-1.5 text-right font-semibold text-slate-900"
                @input="$emit('recalculate')"
              />
              <span v-else class="font-medium text-slate-800 tabular-nums">{{ formatRupiah(allocated.items[idx]?.price || 0) }}</span>
            </td>
            <td class="p-2 text-right font-medium text-slate-800 tabular-nums">
              {{ formatRupiah(allocated.items[idx]?.netto || 0) }}
            </td>
            <td class="p-2 text-right text-slate-700 tabular-nums">
              {{ formatRupiah(allocated.items[idx]?.vat || 0) }}
            </td>
            <td class="p-2 text-right font-semibold text-slate-900 tabular-nums">
              {{ formatRupiah(allocated.items[idx]?.bruto || 0) }}
            </td>
            <td v-if="editable" class="p-2 text-center">
              <button
                type="button"
                class="ui-btn ui-icon-btn ui-btn-danger-ghost"
                :aria-label="`Hapus barang baris ${idx + 1}`"
                @click="$emit('remove-row', idx)"
              >
                <Trash2 class="h-4 w-4" />
              </button>
            </td>
          </tr>
        </tbody>
        <tfoot class="border-t border-slate-200 bg-slate-50 font-semibold">
          <tr>
            <td colspan="5" class="p-2 text-center text-slate-800">JUMLAH</td>
            <td class="p-2 text-right text-slate-900 tabular-nums">{{ formatRupiah(allocated.subtotal) }}</td>
            <td class="p-2 text-right text-slate-900 tabular-nums">{{ formatRupiah(allocated.vat) }}</td>
            <td class="p-2 text-right text-slate-900 tabular-nums">{{ formatRupiah(allocated.gross) }}</td>
            <td v-if="editable"></td>
          </tr>
        </tfoot>
      </table>
    </div>

    <div role="region" aria-label="Ringkasan nilai dokumen" class="rounded-lg border border-slate-200 bg-slate-50/70 p-3.5 text-xs">
      <div class="grid gap-2 sm:grid-cols-2 sm:items-center">
        <div class="space-y-1">
          <span class="font-medium text-slate-500">Terbilang: </span>
          <span class="font-semibold italic text-slate-900">{{ allocated.terbilang }}</span>
        </div>
        <div class="space-y-1 sm:text-right">
          <div>
            <span class="text-slate-500">Jumlah Total (Netto): </span>
            <span class="font-semibold text-slate-800 tabular-nums">{{ formatRupiah(allocated.subtotal) }}</span>
            <span class="mx-1.5 text-slate-300">·</span>
            <span class="text-slate-500">PPN {{ formatRate(allocated.vatRate) }}%: </span>
            <span class="font-semibold text-slate-800 tabular-nums">{{ formatRupiah(allocated.vat) }}</span>
          </div>
          <div class="text-sm">
            <span class="font-semibold text-slate-900">Total Pembayaran: </span>
            <span class="font-bold text-slate-900 tabular-nums">{{ formatRupiah(allocated.gross) }}</span>
          </div>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup>
import { computed } from 'vue';
import { Plus, Trash2 } from 'lucide-vue-next';
import { allocateLineTaxItems } from '../../utils/spjReportModel';

const props = defineProps({
  title: { type: String, default: 'Rincian Barang & Perhitungan PPN (Sesuai Tabel Laporan)' },
  subtitle: { type: String, default: '' },
  subHeader: { type: String, default: '' },
  items: { type: Array, default: () => [] },
  editable: { type: Boolean, default: false },
  nameKey: { type: String, default: 'item_name' },
  namePlaceholder: { type: String, default: 'Nama uraian barang' },
  nameAriaPrefix: { type: String, default: 'Nama barang' },
  addLabel: { type: String, default: 'Tambah Komponen' },
  priceField: { type: String, default: 'price' },
  overrideSubtotal: { type: Number, default: null },
  overrideVat: { type: Number, default: null },
  overrideGross: { type: Number, default: null },
});

defineEmits(['add-row', 'remove-row', 'recalculate']);

const allocated = computed(() => allocateLineTaxItems(props.items, {
  priceGetter: (it) => Number(it?.[props.priceField] ?? it?.price_nego ?? it?.price ?? 0),
  qtyGetter: (it) => Number(it?.quantity ?? it?.volume ?? 0),
  overrideSubtotal: props.overrideSubtotal,
  overrideVat: props.overrideVat,
  overrideGross: props.overrideGross,
}));

const formatRupiah = (v) => `Rp ${Number(v || 0).toLocaleString('id-ID')}`;
const formatRate = (v) => Number(v ?? 11).toLocaleString('id-ID');
</script>
