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
        <div class="flex items-center justify-between border-b border-slate-200 px-5 py-4 sm:px-6">
          <div>
            <h2 class="text-lg font-semibold text-slate-900">Daftar Akun</h2>
            <p class="mt-1 text-sm text-slate-500">{{ accounts.length }} akun</p>
          </div>
          <button
            type="button"
            :disabled="isLoading"
            class="ui-btn ui-btn-secondary"
            @click="loadAccounts"
          >
            {{ isLoading ? 'Memuat...' : 'Muat ulang' }}
          </button>
        </div>

        <div v-if="isLoading && !accounts.length" class="px-6 py-10 text-center text-sm text-slate-500">
          Memuat daftar akun...
        </div>
        <div v-else-if="!accounts.length" class="px-6 py-10 text-center text-sm text-slate-500">
          Belum ada akun yang terdaftar.
        </div>
        <div v-else class="overflow-x-auto">
          <table class="ui-table min-w-full divide-y divide-slate-200 text-left text-sm">
            <thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-500">
              <tr>
                <th class="px-5 py-3 font-semibold sm:px-6">Nama</th>
                <th class="px-5 py-3 font-semibold sm:px-6">Email</th>
                <th class="px-5 py-3 font-semibold sm:px-6">Divisi</th>
                <th class="px-5 py-3 font-semibold sm:px-6">Dibuat</th>
                <th class="px-5 py-3 font-semibold text-right sm:px-6">Aksi</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
              <tr v-for="account in accounts" :key="account.id">
                <td class="whitespace-nowrap px-5 py-3.5 font-medium text-slate-900 sm:px-6">{{ account.name }}</td>
                <td class="whitespace-nowrap px-5 py-3.5 text-slate-600 sm:px-6">{{ account.email }}</td>
                <td class="whitespace-nowrap px-5 py-3.5 text-slate-600 sm:px-6">{{ divisionLabel(account.role) }}</td>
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
import { Trash2 } from 'lucide-vue-next';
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
const isLoading = ref(false);
const isCreating = ref(false);
const deletingId = ref(null);
const deleteModalOpen = ref(false);
const deletingAccount = ref(null);
const errorMessage = ref('');
const successMessage = ref('');
const form = ref({
  name: '',
  email: '',
  role: '',
  password: '',
});

const responseError = (error, fallback) => {
  const validationMessage = Object.values(error.response?.data?.errors || {}).flat()[0];
  return validationMessage || error.response?.data?.message || fallback;
};

const loadAccounts = async () => {
  isLoading.value = true;
  errorMessage.value = '';

  try {
    const response = await api.get('/admin/accounts');
    accounts.value = response.data.users || [];
    if (Array.isArray(response.data.creatable_roles) && response.data.creatable_roles.length) {
      creatableRoles.value = response.data.creatable_roles;
    }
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
    const response = await api.post('/admin/accounts', payload);
    accounts.value.unshift(response.data.user);
    const defaultNote = response.data.default_password_used
      ? ' Sandi awal: password123 (wajib diganti saat login pertama).'
      : ' User wajib mengganti kata sandi saat login pertama.';
    successMessage.value = `Akun ${response.data.user.name} berhasil dibuat.${defaultNote}`;
    form.value = { name: '', email: '', role: '', password: '' };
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

const divisionLabel = (role) => divisions.find((division) => division.role === role)?.label || role;

const formatDate = (date) => new Intl.DateTimeFormat('id-ID', { dateStyle: 'medium' }).format(new Date(date));

onMounted(loadAccounts);
</script>
