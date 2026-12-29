<template>
  <AppLayout>
    <template #header>
      <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
          <h1 class="text-2xl font-semibold text-slate-900 tracking-tight">Data Client Rekanan</h1>
          <p class="text-sm text-slate-500 mt-1">
            Database customer sekolah, instansi, dan pemegang kontrak proyek terintegrasi.
          </p>
        </div>
        <Link
          href="/marketing/clients/create"
          class="ui-btn ui-btn-primary"
        >
          <Plus class="w-4 h-4" />
          <span>Tambah Client Baru</span>
        </Link>
      </div>
    </template>

    <div v-if="clientSync.error" role="alert" class="mb-4 rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">
      <p>{{ clientSync.error }}</p>
      <button type="button" class="mt-2 font-semibold underline" @click="storeActions.loadClients()">Muat ulang customer</button>
    </div>
    <!-- DATA TABLE CONTAINER (UNIFIED HEADER FILTER + TABLE, ANTI BOX-IN-BOX) -->
    <div class="ui-panel bg-white rounded-xl border border-slate-200 overflow-hidden">
      <div class="px-4 py-3 bg-slate-50/70 border-b border-slate-200 flex flex-col lg:flex-row lg:items-center justify-between gap-3">
        <div class="flex flex-wrap items-center gap-2">
          <h2 class="text-sm font-semibold text-slate-900">Daftar Customer</h2>
          <span class="ui-count">{{ totalItems }}</span>
          <button
            v-if="searchQuery.trim() || cityFilter"
            type="button"
            class="ml-1 text-xs font-medium text-alpharo-600 hover:text-alpharo-700 hover:underline cursor-pointer"
            @click="resetFilters"
          >
            Reset filter
          </button>
        </div>

        <div class="flex flex-col sm:flex-row sm:items-center gap-2 w-full lg:w-auto">
          <div class="relative flex-1 sm:w-72 lg:w-80">
            <Search class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" />
            <input
              v-model="searchQuery"
              type="text"
              aria-label="Cari ID, nama customer, alamat, kontak, atau email"
              placeholder="Cari ID, nama customer, alamat, kontak, email..."
              class="w-full min-h-[36px] pl-9 pr-8 py-1.5 text-[13px] rounded-lg border border-slate-300 bg-white focus:outline-hidden focus:ring-2 focus:ring-alpharo-600/20 focus:border-alpharo-600 text-slate-800"
            />
            <button
              v-if="searchQuery"
              type="button"
              aria-label="Hapus pencarian customer"
              class="ui-icon-btn ui-btn-ghost absolute right-0.5 top-1/2 -translate-y-1/2"
              @click="searchQuery = ''"
            >
              <X class="w-3.5 h-3.5" />
            </button>
          </div>

          <select
            v-model="cityFilter"
            aria-label="Filter kota customer"
            class="min-h-[36px] text-[13px] px-3 py-1.5 rounded-lg border border-slate-300 bg-white text-slate-700 focus:outline-hidden focus:ring-2 focus:ring-alpharo-600/20 focus:border-alpharo-600"
          >
            <option value="">Semua Kota</option>
            <option v-for="c in availableCities" :key="c" :value="c">{{ c }}</option>
          </select>
        </div>
      </div>
      <div class="overflow-x-auto">
        <table class="ui-table-wide ui-table w-full text-left text-[13px] border-collapse">
          <thead>
            <tr class="bg-slate-50 border-b border-slate-200 text-slate-600 font-semibold text-xs select-none">
              <th v-for="column in clientColumns" :key="column.label" scope="col"
                class="px-4" :class="{ 'text-center': column.label === 'Aksi' }"
                :aria-sort="column.key === sortCol ? (sortAsc ? 'ascending' : 'descending') : undefined">
                <button v-if="column.key" type="button" class="ui-btn ui-btn-ghost ui-btn-sm whitespace-nowrap"
                  @click="sortBy(column.key)">
                  {{ column.label }}
                  <component :is="column.key !== sortCol ? ArrowUpDown : sortAsc ? ArrowUp : ArrowDown"
                    aria-hidden="true" class="h-3.5 w-3.5" />
                </button>
                <span v-else>{{ column.label }}</span>
              </th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-100">
            <tr
              v-for="client in paginatedClients"
              :key="client.id"
              class="hover:bg-slate-50/70 transition-colors"
            >
              <td class="py-3.5 px-4 font-semibold text-alpharo-700 font-mono whitespace-nowrap">
                {{ client.code }}
              </td>
              <td class="py-3.5 px-4 text-slate-800 font-medium whitespace-nowrap">
                {{ client.name }}
              </td>
              <td class="py-3.5 px-4 text-slate-600 max-w-md leading-relaxed text-xs">
                {{ client.address }}
              </td>
              <td class="py-3.5 px-4 text-slate-700 font-medium whitespace-nowrap text-[13px]">
                {{ client.city }}
              </td>
              <td class="py-3.5 px-4 text-slate-700 whitespace-nowrap text-[13px]">
                {{ client.contactPerson }}
              </td>
              <td class="py-3.5 px-4 text-slate-700 font-mono whitespace-nowrap text-[13px]">
                {{ client.phone }}
              </td>
              <td class="py-3.5 px-4 text-slate-600 whitespace-nowrap text-[13px]">
                {{ client.email }}
              </td>
              <td class="py-3.5 px-4 text-center whitespace-nowrap">
                <div class="flex flex-wrap items-center justify-center gap-1.5">
                  <button
                    type="button"
                    class="ui-icon-btn ui-btn-ghost"
                    title="Edit Customer"
                    :aria-label="`Edit customer ${client.name}`"
                    @click="goToEdit(client)"
                  >
                    <Edit3 class="w-4 h-4" />
                  </button>

                  <button
                    type="button"
                    class="ui-icon-btn ui-btn-danger-ghost"
                    title="Hapus Customer"
                    :aria-label="`Hapus customer ${client.name}`"
                    @click="confirmDelete(client)"
                  >
                    <Trash2 class="w-4 h-4" />
                  </button>
                </div>
              </td>
            </tr>

            <tr v-if="filteredClients.length === 0">
              <td colspan="8" class="py-12 text-center text-slate-500"><div class="ui-empty-state">
                Tidak ada data customer yang cocok dengan pencarian.
              </div></td>
            </tr>
          </tbody>
        </table>
      </div>

      <!-- PAGINATION FOOTER -->
      <div class="p-4 bg-white border-t border-slate-200 flex flex-col sm:flex-row items-center justify-between gap-3 text-xs text-slate-600">
        <div>
          <span>
            Menampilkan
            <strong class="font-semibold text-slate-800">{{ totalItems > 0 ? startItemIndex : 0 }}</strong>
            -
            <strong class="font-semibold text-slate-800">{{ endItemIndex }}</strong>
            dari
            <strong class="font-semibold text-slate-800">{{ totalItems }}</strong>
            data
          </span>
        </div>

        <div class="flex items-center gap-1.5 flex-wrap">
          <button
            type="button"
            :disabled="currentPage === 1"
            class="ui-btn ui-btn-secondary ui-btn-sm"
            @click="currentPage = 1"
          >
            Pertama
          </button>
          <button
            type="button"
            :disabled="currentPage === 1"
            class="ui-btn ui-btn-secondary ui-btn-sm"
            @click="currentPage--"
          >
            Sebelumnya
          </button>

          <button
            v-for="page in displayedPages"
            :key="page"
            type="button"
            :aria-current="page === currentPage ? 'page' : undefined"
            :class="[
              'ui-btn ui-btn-sm',
              page === currentPage ? 'ui-btn-primary' : 'ui-btn-secondary',
            ]"
            @click="currentPage = page"
          >
            {{ page }}
          </button>

          <button
            type="button"
            :disabled="currentPage >= totalPages || totalPages === 0"
            class="ui-btn ui-btn-secondary ui-btn-sm"
            @click="currentPage++"
          >
            Berikutnya
          </button>

          <button
            type="button"
            :disabled="currentPage >= totalPages || totalPages === 0"
            class="ui-btn ui-btn-secondary ui-btn-sm"
            @click="currentPage = totalPages"
          >
            Akhir
          </button>

          <div class="ml-1">
            <select
              v-model="itemsPerPage"
              aria-label="Jumlah data per halaman"
              class="px-2.5 py-1.5 text-xs rounded-lg border border-slate-300 bg-white text-slate-700 font-medium focus:outline-hidden focus:ring-2 focus:ring-alpharo-600/20"
              @change="currentPage = 1"
            >
              <option :value="5">5 data</option>
              <option :value="10">10 data</option>
              <option :value="25">25 data</option>
              <option :value="50">50 data</option>
            </select>
          </div>
        </div>
      </div>
    </div>

    <!-- CONFIRM DELETE MODAL -->
    <Modal
      v-model="deleteModalOpen"
      title="Konfirmasi Hapus Customer"
      subtitle="Tindakan ini akan menghapus data client secara permanen"
      size="sm"
    >
      <div v-if="clientToDelete" class="space-y-4">
        <p class="text-[13px] text-slate-600">
          Apakah Anda yakin ingin menghapus data customer
          <strong class="font-semibold text-slate-900">{{ clientToDelete.code }} - {{ clientToDelete.name }}</strong>?
        </p>

        <p class="text-xs text-rose-700 flex items-start gap-2">
          <AlertCircle class="w-4 h-4 text-rose-600 shrink-0 mt-0.5" />
          <span>Customer yang masih dipakai pesanan tidak dapat dihapus.</span>
        </p>

        <div class="pt-3 border-t border-slate-200 flex justify-end gap-2">
          <button
            type="button"
            class="ui-btn ui-btn-secondary"
            @click="deleteModalOpen = false"
          >
            Batal
          </button>
          <button
            type="button"
            class="ui-btn ui-btn-danger"
            :disabled="deleting"
            @click="executeDelete"
          >
            Ya, Hapus Customer
          </button>
        </div>
      </div>
    </Modal>
  </AppLayout>
</template>

<script setup>
import { ref, computed, onMounted, watch } from 'vue';
import { useRouter } from '../../navigation';
import AppLayout from '../../components/layout/AppLayout.vue';
import Modal from '../../components/common/Modal.vue';
import { store, storeActions, clientSync } from '../../stores/mockData';
import { useToast } from '../../services/toast';
import { orderError } from '../../services/orderWorkflow';
import { Search, X, Plus, Edit3, Trash2, AlertCircle, ArrowDown, ArrowUp, ArrowUpDown } from 'lucide-vue-next';

const router = useRouter();
const toast = useToast();

onMounted(() => storeActions.loadClients());
const searchQuery = ref('');
const cityFilter = ref('');
watch([searchQuery, cityFilter], () => {
  currentPage.value = 1;
});

// Sorting
const clientColumns = [
  { key: 'code', label: 'ID' },
  { key: 'name', label: 'Nama Customer' },
  { label: 'Alamat' },
  { key: 'city', label: 'Kota' },
  { key: 'contactPerson', label: 'PIC / Kontak' },
  { key: 'phone', label: 'No HP' },
  { key: 'email', label: 'Email' },
  { label: 'Aksi' },
];
const sortCol = ref('code');
const sortAsc = ref(true);

// Pagination
const currentPage = ref(1);
const itemsPerPage = ref(10);

// Delete Modal
const deleteModalOpen = ref(false);
const clientToDelete = ref(null);

const availableCities = computed(() => {
  const cities = new Set(store.clients.map((c) => c.city).filter(Boolean));
  return Array.from(cities).sort();
});

const sortBy = (col) => {
  if (sortCol.value === col) {
    sortAsc.value = !sortAsc.value;
  } else {
    sortCol.value = col;
    sortAsc.value = true;
  }
};

const resetFilters = () => {
  searchQuery.value = '';
  cityFilter.value = '';
  currentPage.value = 1;
};

const filteredClients = computed(() => {
  let list = store.clients.filter((c) => {
    const q = searchQuery.value.toLowerCase().trim();
    const matchSearch =
      !q ||
      (c.code && c.code.toLowerCase().includes(q)) ||
      (c.name && c.name.toLowerCase().includes(q)) ||
      (c.address && c.address.toLowerCase().includes(q)) ||
      (c.city && c.city.toLowerCase().includes(q)) ||
      (c.contactPerson && c.contactPerson.toLowerCase().includes(q)) ||
      (c.phone && c.phone.toLowerCase().includes(q)) ||
      (c.email && c.email.toLowerCase().includes(q));

    const matchCity = !cityFilter.value || c.city === cityFilter.value;
    return matchSearch && matchCity;
  });

  // Sort
  list.sort((a, b) => {
    let valA = a[sortCol.value] || '';
    let valB = b[sortCol.value] || '';

    if (sortCol.value === 'code') {
      const numA = parseInt(String(valA).replace(/\D/g, ''), 10) || 0;
      const numB = parseInt(String(valB).replace(/\D/g, ''), 10) || 0;
      return sortAsc.value ? numA - numB : numB - numA;
    }

    if (typeof valA === 'string') valA = valA.toLowerCase();
    if (typeof valB === 'string') valB = valB.toLowerCase();

    if (valA < valB) return sortAsc.value ? -1 : 1;
    if (valA > valB) return sortAsc.value ? 1 : -1;
    return 0;
  });

  return list;
});

const totalItems = computed(() => filteredClients.value.length);
const totalPages = computed(() => Math.ceil(totalItems.value / itemsPerPage.value) || 1);
const displayedPages = computed(() => {
  const total = totalPages.value;
  const cur = currentPage.value;
  let start = Math.max(1, cur - 2);
  let end = Math.min(total, start + 4);
  if (end - start < 4) start = Math.max(1, end - 4);
  const pages = [];
  for (let i = start; i <= end; i++) pages.push(i);
  return pages;
});

const startItemIndex = computed(() => totalItems.value ? (currentPage.value - 1) * itemsPerPage.value + 1 : 0);
const endItemIndex = computed(() => Math.min(currentPage.value * itemsPerPage.value, totalItems.value));

const paginatedClients = computed(() => {
  const start = (currentPage.value - 1) * itemsPerPage.value;
  return filteredClients.value.slice(start, start + itemsPerPage.value);
});

const goToEdit = (client) => {
  router.push(`/marketing/clients/${client.id}/edit`);
};

const confirmDelete = (client) => {
  clientToDelete.value = client;
  deleteModalOpen.value = true;
};

const deleting = ref(false);
const executeDelete = async () => {
  if (deleting.value) return;
  deleting.value = true;
  try {
  if (clientToDelete.value) {
    await storeActions.deleteClient(clientToDelete.value.id);
    toast.success(`Customer ${clientToDelete.value.code} (${clientToDelete.value.name}) berhasil dihapus.`);
    deleteModalOpen.value = false;
    clientToDelete.value = null;
    if (currentPage.value > totalPages.value) {
      currentPage.value = totalPages.value;
    }
  }
  } catch (error) { toast.error(orderError(error)); } finally { deleting.value = false; }
};
</script>
