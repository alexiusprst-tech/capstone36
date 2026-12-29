<template>
  <AppLayout>
    <template #header>
      <div>
        <h1 class="text-2xl font-semibold tracking-tight text-slate-900">Kelola Akun</h1>
        <p class="mt-1 text-sm text-slate-500">Buat akun untuk seluruh divisi dan lihat akun yang terdaftar.</p>
      </div>
    </template>

    <div class="min-w-0 space-y-5">

      <div
        v-if="errorMessage"
        role="alert"
        class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-700"
      >
        {{ errorMessage }}
      </div>
      <div
        v-if="successMessage"
        role="status"
        class="rounded-xl border border-alpharo-200 bg-alpharo-50 px-4 py-3 text-sm text-alpharo-800"
      >
        {{ successMessage }}
      </div>

      <section class="ui-panel rounded-xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
        <h2 class="text-lg font-semibold text-slate-900">Buat Akun Baru</h2>
        <form class="mt-5 grid gap-4 md:grid-cols-2" @submit.prevent="createAccount">
          <label class="block text-sm font-medium text-slate-700">
            Nama lengkap
            <input
              v-model.trim="form.name"
              required
              maxlength="255"
              autocomplete="name"
              class="mt-1.5 w-full rounded-lg border border-slate-300 px-3 py-2.5 text-slate-900 outline-none focus:border-alpharo-500 focus:ring-2 focus:ring-alpharo-100"
            />
          </label>
          <label class="block text-sm font-medium text-slate-700">
            Email
            <input
              v-model.trim="form.email"
              required
              type="email"
              autocomplete="email"
              class="mt-1.5 w-full rounded-lg border border-slate-300 px-3 py-2.5 text-slate-900 outline-none focus:border-alpharo-500 focus:ring-2 focus:ring-alpharo-100"
            />
          </label>
          <label class="block text-sm font-medium text-slate-700">
            Divisi
            <select
              v-model="form.role"
              required
              class="mt-1.5 w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-slate-900 outline-none focus:border-alpharo-500 focus:ring-2 focus:ring-alpharo-100"
            >
              <option disabled value="">Pilih divisi</option>
              <option v-for="division in creatableDivisions" :key="division.role" :value="division.role">
                {{ division.label }}
              </option>
            </select>
          </label>
          <label v-if="form.role === 'SUPPLIER'" class="block text-sm font-medium text-slate-700">
            Mitra Supplier Terkait
            <select
              v-model="form.supplier_id"
              class="mt-1.5 w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-slate-900 outline-none focus:border-alpharo-500 focus:ring-2 focus:ring-alpharo-100"
            >
              <option value="">Cocokkan otomatis berdasarkan email</option>
              <option v-for="sup in supplierOptions" :key="sup.id" :value="sup.id">
                {{ sup.code }} — {{ sup.name }}
              </option>
            </select>
          </label>
          <label v-if="form.role === 'CLIENT'" class="block text-sm font-medium text-slate-700">
            Instansi Client Terkait
            <select
              v-model="form.customer_id"
              class="mt-1.5 w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-slate-900 outline-none focus:border-alpharo-500 focus:ring-2 focus:ring-alpharo-100"
            >
              <option value="">Cocokkan otomatis berdasarkan email</option>
              <option v-for="cust in customerOptions" :key="cust.id" :value="cust.id">
                {{ cust.code }} — {{ cust.name }}
              </option>
            </select>
          </label>
          <label class="block text-sm font-medium text-slate-700">
            Kata sandi awal (opsional)
            <input
              v-model="form.password"
              type="password"
              minlength="8"
              autocomplete="new-password"
              placeholder="Kosongkan untuk sandi default: password123"
              class="mt-1.5 w-full rounded-lg border border-slate-300 px-3 py-2.5 text-slate-900 outline-none focus:border-alpharo-500 focus:ring-2 focus:ring-alpharo-100"
            />
            <span class="mt-1.5 block text-xs font-normal text-slate-500">
              Jika dikosongkan, sandi awal otomatis <strong class="font-mono text-slate-700">password123</strong>. Akun baru wajib mengganti kata sandi saat login pertama.
            </span>
          </label>
          <div class="md:col-span-2">
            <button
              type="submit"
              :disabled="isCreating"
              class="ui-btn ui-btn-primary"
            >
              {{ isCreating ? 'Menyimpan...' : 'Buat Akun' }}
            </button>
          </div>
        </form>
      </section>

      <section class="ui-panel overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
        <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-3 border-b border-slate-200 bg-slate-50/70 px-4 py-3 sm:px-5">
          <div class="flex flex-wrap items-center gap-2">
            <h2 class="text-sm font-semibold text-slate-900">Daftar Akun</h2>
            <span class="ui-count">{{ filteredAccounts.length }}</span>
            <button
              v-if="accountSearch.trim() || roleFilter"
              type="button"
              class="ml-1 text-xs font-medium text-alpharo-600 hover:text-alpharo-700 hover:underline cursor-pointer"
              @click="accountSearch = ''; roleFilter = ''"
            >
              Reset filter
            </button>
          </div>

          <div class="flex flex-wrap items-center gap-2 w-full lg:w-auto">
            <div class="relative flex-1 sm:w-64">
              <Search class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" />
              <input
                v-model="accountSearch"
                type="text"
                aria-label="Cari nama atau email akun"
                placeholder="Cari nama atau email..."
                class="w-full min-h-[36px] pl-9 pr-8 py-1.5 text-[13px] rounded-lg border border-slate-300 bg-white text-slate-800 focus:outline-hidden focus:ring-2 focus:ring-alpharo-600/20 focus:border-alpharo-600"
              />
              <button
                v-if="accountSearch"
                type="button"
                aria-label="Hapus pencarian akun"
                class="ui-icon-btn ui-btn-ghost absolute right-0.5 top-1/2 -translate-y-1/2"
                @click="accountSearch = ''"
              >
                <X class="w-3.5 h-3.5" />
              </button>
            </div>

            <select
              v-model="roleFilter"
              aria-label="Filter peran akun"
              class="min-h-[36px] px-3 py-1.5 text-[13px] rounded-lg border border-slate-300 bg-white text-slate-700 focus:outline-hidden focus:ring-2 focus:ring-alpharo-600/20 focus:border-alpharo-600"
            >
              <option value="">Semua Peran</option>
              <option v-for="division in divisions" :key="division.role" :value="division.role">
                {{ division.label }}
              </option>
            </select>

            <button
              type="button"
              :disabled="isLoading"
              class="ui-btn ui-btn-secondary min-h-[36px] py-1.5"
              @click="loadAccounts"
            >
              {{ isLoading ? 'Memuat...' : 'Muat ulang' }}
            </button>
          </div>
        </div>

        <div v-if="isLoading && !accounts.length" class="px-6 py-10 text-center text-sm text-slate-500">
          Memuat daftar akun...
        </div>
        <div v-else-if="!accounts.length" class="px-6 py-10 text-center text-sm text-slate-500">
          Belum ada akun yang terdaftar.
        </div>
        <div v-else-if="!filteredAccounts.length" class="px-6 py-10 text-center text-sm text-slate-500">
          Tidak ada akun yang cocok dengan filter pencarian.
        </div>
        <div v-else class="overflow-x-auto">
          <table class="ui-table min-w-full divide-y divide-slate-200 text-left text-sm">
            <thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-500">
              <tr>
                <th class="px-5 py-3 font-semibold sm:px-6">Nama</th>
                <th class="px-5 py-3 font-semibold sm:px-6">Email</th>
                <th class="px-5 py-3 font-semibold sm:px-6">Divisi</th>
                <th class="px-5 py-3 font-semibold sm:px-6">Mitra Terikat</th>
                <th class="px-5 py-3 font-semibold sm:px-6">Dibuat</th>
                <th class="px-5 py-3 font-semibold text-right sm:px-6">Aksi</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
              <tr v-for="account in filteredAccounts" :key="account.id">
                <td class="whitespace-nowrap px-5 py-3.5 font-medium text-slate-900 sm:px-6">{{ account.name }}</td>
                <td class="whitespace-nowrap px-5 py-3.5 text-slate-600 sm:px-6">{{ account.email }}</td>
                <td class="whitespace-nowrap px-5 py-3.5 text-slate-600 sm:px-6">{{ divisionLabel(account.role) }}</td>
                <td class="px-5 py-3.5 text-slate-600 sm:px-6">
                  <template v-if="account.role === 'CLIENT'">
                    <span v-if="linkedCustomerLabel(account)" class="text-xs font-medium text-slate-800">{{ linkedCustomerLabel(account) }}</span>
                    <div v-else class="flex flex-wrap items-center gap-1.5">
                      <select
                        v-model="pendingBinding[account.id]"
                        aria-label="Pilih instansi client untuk akun"
                        class="rounded-md border border-amber-300 bg-amber-50/60 px-2 py-1 text-xs text-slate-800"
                      >
                        <option value="">Belum terikat — pilih instansi</option>
                        <option v-for="cust in customerOptions" :key="cust.id" :value="cust.id">
                          {{ cust.code }} — {{ cust.name }}
                        </option>
                      </select>
                      <button
                        v-if="pendingBinding[account.id]"
                        type="button"
                        class="ui-btn ui-btn-tonal ui-btn-sm"
                        :disabled="bindingId === account.id"
                        @click="saveAccountBinding(account)"
                      >
                        {{ bindingId === account.id ? 'Menyimpan...' : 'Ikat' }}
                      </button>
                    </div>
                  </template>
                  <template v-else-if="account.role === 'SUPPLIER'">
                    <span v-if="linkedSupplierLabel(account)" class="text-xs font-medium text-slate-800">{{ linkedSupplierLabel(account) }}</span>
                    <div v-else class="flex flex-wrap items-center gap-1.5">
                      <select
                        v-model="pendingBinding[account.id]"
                        aria-label="Pilih mitra supplier untuk akun"
                        class="rounded-md border border-amber-300 bg-amber-50/60 px-2 py-1 text-xs text-slate-800"
                      >
                        <option value="">Belum terikat — pilih supplier</option>
                        <option v-for="sup in supplierOptions" :key="sup.id" :value="sup.id">
                          {{ sup.code }} — {{ sup.name }}
                        </option>
                      </select>
                      <button
                        v-if="pendingBinding[account.id]"
                        type="button"
                        class="ui-btn ui-btn-tonal ui-btn-sm"
                        :disabled="bindingId === account.id"
                        @click="saveAccountBinding(account)"
                      >
                        {{ bindingId === account.id ? 'Menyimpan...' : 'Ikat' }}
                      </button>
                    </div>
                  </template>
                  <span v-else class="text-xs text-slate-400">Internal CV</span>
                </td>
                <td class="whitespace-nowrap px-5 py-3.5 text-slate-500 sm:px-6">{{ formatDate(account.created_at) }}</td>
                <td class="whitespace-nowrap px-5 py-3.5 text-right sm:px-6">
                  <button
                    v-if="account.id !== currentUserId"
                    type="button"
                    class="ui-btn ui-btn-danger-ghost ui-btn-sm"
                    :disabled="deletingId === account.id"
                    :aria-label="`Hapus akun ${account.name}`"
                    @click="openDeleteModal(account)"
                  >
                    <Trash2 class="w-3.5 h-3.5" aria-hidden="true" />
                    <span>Hapus</span>
                  </button>
                  <span v-else class="text-xs font-medium text-slate-400">Akun aktif</span>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </section>
    </div>

    <Modal v-model="deleteModalOpen" title="Konfirmasi Hapus Akun" size="sm">
      <div v-if="deletingAccount" class="space-y-3 text-sm">
        <p class="text-slate-600 leading-relaxed">
          Apakah Anda yakin ingin menghapus akun
          <strong class="text-slate-900">{{ deletingAccount.name }}</strong>
          (<span class="font-mono text-xs">{{ deletingAccount.email }}</span> — {{ divisionLabel(deletingAccount.role) }})?
        </p>
        <p class="text-xs text-amber-800 bg-amber-50 p-2.5 rounded-lg border border-amber-200">
          Akun yang dihapus tidak dapat lagi masuk ke sistem. Jika akun sudah terikat riwayat transaksi operasional, penghapusan akan ditolak secara otomatis.
        </p>
        <div class="flex justify-end gap-2 pt-2 border-t border-slate-200">
          <button type="button" class="ui-btn ui-btn-secondary" :disabled="Boolean(deletingId)" @click="deleteModalOpen = false">
            Batal
          </button>
          <button type="button" class="ui-btn ui-btn-danger" :disabled="Boolean(deletingId)" @click="confirmDeleteAccount">
            {{ deletingId ? 'Menghapus...' : 'Hapus Akun' }}
          </button>
        </div>
      </div>
    </Modal>
  </AppLayout>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { Search, Trash2, X } from 'lucide-vue-next';
import AppLayout from '../../components/layout/AppLayout.vue';
import Modal from '../../components/common/Modal.vue';
import api from '../../services/api';

const page = usePage();
const currentUserId = computed(() => page.props?.auth?.user?.id ?? null);

const divisions = [
  { role: 'MARKETING', label: 'Marketing' },
  { role: 'DIREKTUR', label: 'Direktur' },
  { role: 'ADMINISTRASI', label: 'Administrasi (Admin)' },
  { role: 'WAREHOUSE', label: 'Warehouse' },
  { role: 'FINANCE', label: 'Finance' },
  { role: 'CLIENT', label: 'Client / Sekolah' },
  { role: 'SUPPLIER', label: 'Supplier / Vendor' },
];

const creatableRoles = ref(['MARKETING', 'DIREKTUR', 'ADMINISTRASI', 'WAREHOUSE', 'FINANCE', 'CLIENT', 'SUPPLIER']);
const creatableDivisions = computed(() =>
  divisions.filter((division) => creatableRoles.value.includes(division.role)),
);

const accounts = ref([]);
const accountSearch = ref('');
const roleFilter = ref('');
const filteredAccounts = computed(() => {
  const q = accountSearch.value.trim().toLowerCase();
  return accounts.value.filter((acc) => {
    const matchRole = !roleFilter.value || acc.role === roleFilter.value;
    const matchQuery = !q
      || String(acc.name || '').toLowerCase().includes(q)
      || String(acc.email || '').toLowerCase().includes(q);
    return matchRole && matchQuery;
  });
});
const supplierOptions = ref([]);
const customerOptions = ref([]);
const isLoading = ref(false);
const isCreating = ref(false);
const deletingId = ref(null);
const bindingId = ref(null);
const pendingBinding = ref({});
const deleteModalOpen = ref(false);
const deletingAccount = ref(null);
const errorMessage = ref('');
const successMessage = ref('');
const form = ref({
  name: '',
  email: '',
  role: '',
  password: '',
  supplier_id: '',
  customer_id: '',
});

const responseError = (error, fallback) => {
  const validationMessage = Object.values(error.response?.data?.errors || {}).flat()[0];
  return validationMessage || error.response?.data?.message || fallback;
};

const loadAccounts = async () => {
  isLoading.value = true;
  errorMessage.value = '';

  try {
    const [response, supRes, custRes] = await Promise.all([
      api.get('/admin/accounts'),
      api.get('/suppliers?per_page=-1').catch(() => ({ data: { data: [] } })),
      api.get('/customers').catch(() => ({ data: { data: [] } })),
    ]);
    accounts.value = response.data.users || [];
    if (Array.isArray(response.data.creatable_roles) && response.data.creatable_roles.length) {
      creatableRoles.value = response.data.creatable_roles;
    }
    supplierOptions.value = Array.isArray(supRes.data?.data) ? supRes.data.data : [];
    customerOptions.value = Array.isArray(custRes.data?.data) ? custRes.data.data : [];
  } catch (error) {
    errorMessage.value = responseError(error, 'Gagal memuat daftar akun.');
  } finally {
    isLoading.value = false;
  }
};

const createAccount = async () => {
  errorMessage.value = '';
  successMessage.value = '';

  isCreating.value = true;
  try {
    const payload = {
      name: form.value.name,
      email: form.value.email,
      role: form.value.role,
    };
    if (form.value.password) {
      payload.password = form.value.password;
    }
    if (form.value.role === 'SUPPLIER' && form.value.supplier_id) {
      payload.supplier_id = Number(form.value.supplier_id);
    }
    if (form.value.role === 'CLIENT' && form.value.customer_id) {
      payload.customer_id = Number(form.value.customer_id);
    }
    const response = await api.post('/admin/accounts', payload);
    accounts.value.unshift(response.data.user);
    const defaultNote = response.data.default_password_used
      ? ' Sandi awal: password123 (wajib diganti saat login pertama).'
      : ' User wajib mengganti kata sandi saat login pertama.';
    successMessage.value = `Akun ${response.data.user.name} berhasil dibuat.${defaultNote}`;
    form.value = { name: '', email: '', role: '', password: '', supplier_id: '', customer_id: '' };
  } catch (error) {
    errorMessage.value = responseError(error, 'Gagal membuat akun.');
  } finally {
    isCreating.value = false;
  }
};

const openDeleteModal = (account) => {
  deletingAccount.value = account;
  deleteModalOpen.value = true;
};

const confirmDeleteAccount = async () => {
  const target = deletingAccount.value;
  if (!target || deletingId.value) return;

  errorMessage.value = '';
  successMessage.value = '';
  deletingId.value = target.id;
  try {
    const { data } = await api.delete(`/admin/accounts/${target.id}`);
    accounts.value = accounts.value.filter((a) => a.id !== target.id);
    successMessage.value = data?.message || `Akun ${target.name} berhasil dihapus.`;
    deleteModalOpen.value = false;
    deletingAccount.value = null;
  } catch (error) {
    errorMessage.value = responseError(error, 'Gagal menghapus akun.');
    deleteModalOpen.value = false;
  } finally {
    deletingId.value = null;
  }
};

const linkedCustomerLabel = (account) => {
  if (account.customer?.name) return `${account.customer.code || ''} — ${account.customer.name}`.replace(/^ — /, '');
  if (!account.customer_id) return '';
  const match = customerOptions.value.find((c) => Number(c.id) === Number(account.customer_id));
  return match ? `${match.code} — ${match.name}` : `Customer #${account.customer_id}`;
};

const linkedSupplierLabel = (account) => {
  if (account.supplier?.name) return `${account.supplier.code || ''} — ${account.supplier.name}`.replace(/^ — /, '');
  if (!account.supplier_id) return '';
  const match = supplierOptions.value.find((s) => Number(s.id) === Number(account.supplier_id));
  return match ? `${match.code} — ${match.name}` : `Supplier #${account.supplier_id}`;
};

const saveAccountBinding = async (account) => {
  const targetId = Number(pendingBinding.value[account.id] || 0);
  if (!targetId || bindingId.value) return;
  errorMessage.value = '';
  successMessage.value = '';
  bindingId.value = account.id;
  try {
    const payload = account.role === 'CLIENT' ? { customer_id: targetId } : { supplier_id: targetId };
    const { data } = await api.patch(`/admin/accounts/${account.id}`, payload);
    accounts.value = accounts.value.map((a) => (a.id === account.id ? data.user : a));
    delete pendingBinding.value[account.id];
    successMessage.value = data.message || `Ikatan mitra akun ${account.name} berhasil disimpan.`;
  } catch (error) {
    errorMessage.value = responseError(error, 'Gagal memperbarui ikatan mitra akun.');
  } finally {
    bindingId.value = null;
  }
};

const divisionLabel = (role) => divisions.find((division) => division.role === role)?.label || role;

const formatDate = (date) => new Intl.DateTimeFormat('id-ID', { dateStyle: 'medium' }).format(new Date(date));

onMounted(loadAccounts);
</script>
