<template>
  <div class="min-h-screen bg-slate-50 flex flex-col justify-center py-10 px-4 sm:px-6 lg:px-8">
    <div class="sm:mx-auto sm:w-full sm:max-w-md">
      <div class="flex items-center justify-center gap-3 mb-6">
        <img
          src="/images/logo.png"
          alt="Logo CV. Alpharo Artha Jaya"
          class="w-12 h-12 rounded-lg object-contain"
          width="48"
          height="48"
        />
        <div>
          <strong class="block text-base font-semibold text-slate-900">CV. Alpharo Artha Jaya</strong>
          <span class="text-xs text-slate-500">Keamanan Akun &amp; Login Pertama</span>
        </div>
      </div>

      <div class="ui-panel bg-white rounded-xl border border-slate-200 shadow-xs p-6 sm:p-8">
        <div class="mb-5">
          <div class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md bg-alpharo-50 text-alpharo-700 border border-alpharo-200 text-xs font-semibold mb-3">
            <ShieldCheck class="w-3.5 h-3.5" aria-hidden="true" />
            <span>Wajib Ubah Kata Sandi Awal</span>
          </div>
          <h1 class="text-xl font-semibold text-slate-900 tracking-tight">Buat Kata Sandi Pribadi</h1>
          <p class="mt-1.5 text-xs text-slate-600 leading-relaxed">
            Anda masuk sebagai <strong class="text-slate-900">{{ currentUser?.name || 'Pengguna' }}</strong>
            (<span class="font-mono">{{ currentUser?.email }}</span>).
            Demi keamanan akun, ganti kata sandi awal dengan kata sandi pribadi minimal 8 karakter sebelum melanjutkan.
          </p>
        </div>

        <div
          v-if="errorMessage"
          role="alert"
          class="mb-4 rounded-lg border border-rose-200 bg-rose-50 px-3.5 py-2.5 text-xs font-medium text-rose-700"
        >
          {{ errorMessage }}
        </div>

        <form class="space-y-4 text-[13px]" @submit.prevent="handleSubmit">
          <div>
            <label for="change-current-password" class="block font-medium text-slate-700 mb-1">
              Kata sandi saat ini <span class="text-rose-600">*</span>
            </label>
            <input
              id="change-current-password"
              v-model="form.current_password"
              :type="showPasswords ? 'text' : 'password'"
              required
              autocomplete="current-password"
              placeholder="Masukkan kata sandi saat ini"
              class="w-full px-3 py-2 border border-slate-300 rounded-lg text-slate-900 focus:outline-hidden focus:ring-2 focus:ring-alpharo-600/20 focus:border-alpharo-600"
            />
          </div>

          <div>
            <label for="change-new-password" class="block font-medium text-slate-700 mb-1">
              Kata sandi baru <span class="text-rose-600">*</span>
            </label>
            <input
              id="change-new-password"
              v-model="form.password"
              :type="showPasswords ? 'text' : 'password'"
              required
              minlength="8"
              autocomplete="new-password"
              placeholder="Minimal 8 karakter & berbeda dari sandi awal"
              class="w-full px-3 py-2 border border-slate-300 rounded-lg text-slate-900 focus:outline-hidden focus:ring-2 focus:ring-alpharo-600/20 focus:border-alpharo-600"
            />
          </div>

          <div>
            <label for="change-confirm-password" class="block font-medium text-slate-700 mb-1">
              Konfirmasi kata sandi baru <span class="text-rose-600">*</span>
            </label>
            <input
              id="change-confirm-password"
              v-model="form.password_confirmation"
              :type="showPasswords ? 'text' : 'password'"
              required
              minlength="8"
              autocomplete="new-password"
              placeholder="Ulangi kata sandi baru"
              class="w-full px-3 py-2 border border-slate-300 rounded-lg text-slate-900 focus:outline-hidden focus:ring-2 focus:ring-alpharo-600/20 focus:border-alpharo-600"
            />
          </div>

          <PasswordPolicyChecklist
            :password="form.password"
            :current-password="form.current_password"
            :confirmation="form.password_confirmation"
          />

          <label class="inline-flex items-center gap-2 text-xs text-slate-600 cursor-pointer select-none">
            <input
              v-model="showPasswords"
              type="checkbox"
              class="rounded border-slate-300 text-alpharo-600 focus:ring-alpharo-500"
            />
            <span>Tampilkan kata sandi</span>
          </label>

          <div class="pt-2 flex flex-col sm:flex-row items-stretch sm:items-center justify-between gap-2.5">
            <button
              type="button"
              class="ui-btn ui-btn-secondary"
              :disabled="submitting"
              @click="handleLogout"
            >
              <LogOut class="w-4 h-4" aria-hidden="true" />
              <span>Keluar</span>
            </button>
            <button
              type="submit"
              class="ui-btn ui-btn-primary"
              :disabled="submitting"
            >
              <Lock class="w-4 h-4" aria-hidden="true" />
              <span>{{ submitting ? 'Menyimpan...' : 'Simpan & Lanjutkan' }}</span>
            </button>
          </div>
        </form>
      </div>
    </div>
  </div>
</template>

<script setup>
import { computed, ref } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { Lock, LogOut, ShieldCheck } from 'lucide-vue-next';
import { useRouter } from '../../navigation';
import PasswordPolicyChecklist from '../../components/common/PasswordPolicyChecklist.vue';
import { evaluatePasswordPolicy } from '../../utils/passwordPolicy';
import api from '../../services/api';
import { logout } from '../../services/session';
import { useToast } from '../../services/toast';

const page = usePage();
const router = useRouter();
const toast = useToast();

const currentUser = computed(() => page.props?.auth?.user || null);
const showPasswords = ref(false);
const submitting = ref(false);
const errorMessage = ref('');
const form = ref({
  current_password: '',
  password: '',
  password_confirmation: '',
});

const roleHome = {
  MARKETING: '/marketing/dashboard',
  DIREKTUR: '/director/dashboard',
  ADMINISTRASI: '/administration/dashboard',
  WAREHOUSE: '/warehouse/dashboard',
  FINANCE: '/finance/dashboard',
  CLIENT: '/portal',
  SUPPLIER: '/supplier/portal',
};

const handleSubmit = async () => {
  errorMessage.value = '';
  const policy = evaluatePasswordPolicy(
    form.value.password,
    form.value.current_password,
    form.value.password_confirmation,
  );
  if (!policy.allMet) {
    const firstUnmet = policy.rules.find((r) => !r.met);
    errorMessage.value = `Kata sandi baru belum memenuhi ketentuan: ${firstUnmet?.label || 'Periksa kembali syarat kata sandi'}.`;
    return;
  }

  submitting.value = true;
  try {
    const { data } = await api.put('/auth/password', form.value);
    toast.success(data?.message || 'Kata sandi berhasil diperbarui.');
    const role = data?.user?.role || currentUser.value?.role;
    router.replace(roleHome[role] || '/');
  } catch (error) {
    errorMessage.value = Object.values(error.response?.data?.errors || {}).flat()[0]
      || error.response?.data?.message
      || 'Gagal memperbarui kata sandi. Periksa kembali kata sandi saat ini.';
  } finally {
    submitting.value = false;
  }
};

const handleLogout = async () => {
  try {
    await logout();
  } catch {
    toast.error('Sesi lokal dibersihkan, namun gagal menutup sesi di server.');
  }
};
</script>
