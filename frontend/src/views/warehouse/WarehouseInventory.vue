<template>
  <AppLayout>
    <template #header>
      <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
          <h1 class="text-2xl font-semibold text-slate-900 tracking-tight">Stok & Mutasi Persediaan</h1>
          <p class="text-sm text-slate-500 mt-1">Riwayat stok fisik yang tersimpan di server, termasuk saldo awal, penyesuaian, dan penerimaan pembelian.</p>
        </div>
        <button type="button" class="ui-btn ui-btn-primary" @click="router.push('/warehouse/products')">Kelola Stok di Data Barang</button>
      </div>
    </template>
    <p class="mb-5 text-sm text-slate-600">Alokasi pesanan mengurangi stok tersedia, tanpa mengubah stok fisik atau membuat mutasi. Saldo awal migrasi mencatat stok saat ledger mulai digunakan.</p>
    <div class="ui-panel bg-white rounded-xl border border-slate-200 shadow-xs overflow-hidden">
      <div class="px-4 py-3 bg-slate-50/70 border-b border-slate-200 flex flex-col lg:flex-row lg:items-center justify-between gap-3">
        <div class="flex flex-wrap items-center gap-2">
          <h2 class="text-sm font-semibold text-slate-900">Riwayat Mutasi Fisik</h2>
          <span class="ui-count">{{ number(meta.total) }}</span>
          <button
            v-if="search.trim() || type"
            type="button"
            class="ml-1 text-xs font-medium text-alpharo-600 hover:text-alpharo-700 hover:underline cursor-pointer"
            @click="search = ''; type = ''; load(1)"
          >
            Reset filter
          </button>
        </div>

        <form class="flex flex-wrap items-center gap-2 w-full lg:w-auto" @submit.prevent="load(1)">
          <div class="relative flex-1 sm:w-64 lg:w-72">
            <label for="movement-search" class="sr-only">Cari SKU, barang, atau referensi</label>
            <Search class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" />
            <input
              id="movement-search"
              v-model="search"
              maxlength="255"
              class="w-full min-h-[36px] pl-9 pr-8 py-1.5 border border-slate-300 rounded-lg text-[13px] bg-white focus:outline-hidden focus:ring-2 focus:ring-alpharo-600/20 focus:border-alpharo-600"
              placeholder="Cari SKU, barang, referensi..."
            />
            <button
              v-if="search"
              type="button"
              aria-label="Hapus pencarian mutasi"
              class="ui-icon-btn ui-btn-ghost absolute right-0.5 top-1/2 -translate-y-1/2"
              @click="search = ''; load(1)"
            >
              <X class="w-3.5 h-3.5" />
            </button>
          </div>
          <label for="movement-type" class="sr-only">Jenis mutasi</label>
          <select
            id="movement-type"
            v-model="type"
            aria-label="Jenis mutasi"
            class="min-h-[36px] border border-slate-300 rounded-lg px-3 py-1.5 text-[13px] bg-white text-slate-700"
            @change="load(1)"
          >
            <option value="">Semua Jenis</option>
            <option value="OPENING">Saldo awal</option>
            <option value="ADJUSTMENT">Penyesuaian</option>
            <option value="RECEIPT">Penerimaan pembelian</option>
            <option value="SHIPMENT">Pengiriman pesanan</option>
          </select>
          <button type="submit" :disabled="loading" class="ui-btn ui-btn-secondary min-h-[36px] py-1.5">Terapkan</button>
        </form>
      </div>
      <div v-if="error" role="alert" class="p-5 text-sm text-rose-700 bg-rose-50">{{ error }} <button type="button" class="ui-btn ui-btn-secondary ui-btn-sm ml-2" @click="load(meta.current_page)">Coba lagi</button></div>
      <p v-else-if="loading" role="status" class="p-6 text-sm text-slate-500">Memuat riwayat mutasi dari server…</p>
      <p v-else-if="!movements.length" class="p-6 text-sm text-slate-500">Tidak ada riwayat mutasi untuk filter ini.</p>
      <div v-else class="overflow-x-auto">
        <table class="ui-table-wide ui-table w-full text-left text-xs border-collapse">
          <thead class="bg-slate-50 text-slate-600 border-b border-slate-200"><tr>
            <th class="p-4">Waktu</th><th class="p-4">SKU & Barang</th><th class="p-4">Jenis</th><th class="p-4 text-right">Perubahan</th><th class="p-4 text-right">Sebelum → Sesudah</th><th class="p-4">Referensi & Alasan</th><th class="p-4">Petugas</th>
          </tr></thead>
          <tbody class="divide-y divide-slate-100">
            <tr v-for="movement in movements" :key="movement.id" class="hover:bg-slate-50">
              <td class="p-4 whitespace-nowrap text-slate-500">{{ formatDate(movement.created_at) }}</td>
              <td class="p-4"><span class="block font-semibold">{{ movement.name_snapshot }}</span><span class="font-mono text-slate-500">{{ movement.sku_snapshot }}</span></td>
              <td class="p-4 whitespace-nowrap">{{ labels[movement.type] || movement.type }}</td>
              <td class="p-4 text-right font-mono font-semibold" :class="movement.delta > 0 ? 'text-green-700' : movement.delta < 0 ? 'text-rose-700' : 'text-slate-600'">{{ movement.delta > 0 ? '+' : '' }}{{ number(movement.delta) }}</td>
              <td class="p-4 text-right whitespace-nowrap font-mono">{{ number(movement.before_stock) }} → {{ number(movement.after_stock) }}</td>
              <td class="p-4 min-w-48"><span v-if="movement.reference_id" class="block font-mono">{{ movement.reference_type }} #{{ movement.reference_id }}</span><span class="text-slate-600">{{ movement.reason || '—' }}</span></td>
              <td class="p-4">{{ movement.actor?.name || (movement.reference_type === 'migration' ? 'Migrasi sistem' : 'Sistem / petugas tidak tersedia') }}</td>
            </tr>
          </tbody>
        </table>
      </div>
      <div class="p-4 border-t border-slate-200 flex flex-wrap items-center justify-between gap-3 text-xs text-slate-600">
        <span>{{ number(meta.total) }} mutasi · Halaman {{ meta.current_page }} dari {{ meta.last_page }}</span>
        <div class="flex gap-2">
          <button type="button" :disabled="loading || meta.current_page <= 1" class="ui-btn ui-btn-secondary ui-btn-sm" @click="load(meta.current_page - 1)">Sebelumnya</button>
          <button type="button" :disabled="loading || meta.current_page >= meta.last_page" class="ui-btn ui-btn-secondary ui-btn-sm" @click="load(meta.current_page + 1)">Berikutnya</button>
        </div>
      </div>
    </div>
  </AppLayout>
</template>
<script setup>
import { onMounted, ref } from 'vue';
import { Search, X } from 'lucide-vue-next';
import { useRouter } from '../../navigation';
import AppLayout from '../../components/layout/AppLayout.vue';
import api from '../../services/api';
const router = useRouter();
const movements = ref([]);
const search = ref('');
const type = ref('');
const loading = ref(false);
const error = ref('');
const meta = ref({ current_page: 1, last_page: 1, total: 0 });
const labels = { OPENING: 'Saldo awal', ADJUSTMENT: 'Penyesuaian', RECEIPT: 'Penerimaan pembelian', SHIPMENT: 'Pengiriman pesanan' };
const number = (value) => Number(value || 0).toLocaleString('id-ID');
const formatDate = (value) => value ? new Date(value).toLocaleString('id-ID') : '—';
let requestId = 0;
async function load(page = 1) {
  const id = ++requestId;
  loading.value = true;
  error.value = '';
  try {
    const response = await api.get('/inventory/movements', { params: { page, per_page: 25, search: search.value || undefined, type: type.value || undefined } });
    if (id !== requestId) return;
    movements.value = response.data.data;
    meta.value = response.data.meta;
  } catch (err) {
    if (id !== requestId) return;
    error.value = err.response?.data?.message || 'Riwayat mutasi gagal dimuat. Periksa koneksi lalu coba lagi.';
  } finally {
    if (id === requestId) loading.value = false;
  }
}
onMounted(() => load());
</script>
