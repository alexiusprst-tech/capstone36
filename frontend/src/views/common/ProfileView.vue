<template>
  <AppLayout>
    <template #header>
      <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
          <h1 class="text-2xl font-semibold text-slate-900 tracking-tight">Profil Pengguna & Hak Akses</h1>
          <p class="text-sm text-slate-500 mt-1">
            Informasi akun internal, unit kerja divisi, dan wewenang operasional sistem.
          </p>
        </div>
      </div>
    </template>

    <div class="max-w-4xl mx-auto space-y-5">
      <!-- USER OVERVIEW CARD -->
      <div class="ui-panel bg-white rounded-xl border border-slate-200/90 p-5 sm:p-6 shadow-xs flex flex-col sm:flex-row items-center sm:items-start gap-6">
        <img
          :src="store.currentUser.avatar"
          alt="Avatar pengguna"
          class="w-24 h-24 rounded-full object-cover ring-4 ring-slate-100"
        />
        <div class="flex-1 text-center sm:text-left space-y-1">
          <div class="flex flex-col sm:flex-row sm:items-center gap-2">
            <h2 class="text-xl font-semibold text-slate-900">{{ store.currentUser.name }}</h2>
            <span class="inline-flex items-center px-2.5 py-0.5 rounded-md text-xs font-semibold bg-alpharo-50 text-alpharo-700 border border-alpharo-200 w-fit mx-auto sm:mx-0">
              {{ store.currentUser.role }}
            </span>
          </div>
          <p class="text-xs text-slate-500 font-medium">{{ store.currentUser.division }}</p>
          <p class="text-xs text-slate-600 font-mono">{{ store.currentUser.email }}<template v-if="store.currentUser.phone"> &bull; {{ store.currentUser.phone }}</template></p>
          <div class="pt-3 flex flex-wrap gap-2 justify-center sm:justify-start">
            <span class="text-xs bg-slate-50 border border-slate-200 px-2.5 py-1 rounded-md text-slate-700 font-medium">CV Alpharo Artha Jaya</span>
            <span class="inline-flex items-center gap-1.5 text-xs bg-white border border-slate-200 text-green-700 px-2.5 py-1 rounded-md font-semibold">
              <span class="w-1.5 h-1.5 rounded-full bg-green-600"></span>
              <span>Status: Aktif</span>
            </span>
          </div>
        </div>
      </div>

      <!-- ROLE & PERMISSION MATRIX CARD -->
      <div class="ui-panel bg-white rounded-xl border border-slate-200/90 p-5 sm:p-6 shadow-xs">
        <h2 class="text-base font-semibold text-slate-900 mb-3 pb-2 border-b border-slate-100">
          Wewenang &amp; Hak Akses Peran ({{ store.currentUser.role }})
        </h2>
        <ul class="grid grid-cols-1 sm:grid-cols-2 gap-x-6 divide-y divide-slate-100 sm:[&>*:nth-child(-n+2)]:border-t-0 text-[13px]">
          <li
            v-for="(perm, idx) in currentPermissions"
            :key="idx"
            class="py-2.5 flex items-center gap-2.5"
          >
            <CheckCircle2 class="w-4 h-4 text-green-600 shrink-0" aria-hidden="true" />
            <span class="font-medium text-slate-800">{{ perm }}</span>
          </li>
        </ul>
      </div>

      <!-- SECURITY SETTINGS -->
      <div class="ui-panel bg-white rounded-xl border border-slate-200/90 p-5 sm:p-6 shadow-xs">
        <h2 class="text-base font-semibold text-slate-900 mb-4 pb-2 border-b border-slate-100">
          Keamanan &amp; Kata Sandi
        </h2>
        <form class="space-y-4 max-w-md text-[13px]" @submit.prevent="updatePassword">
          <div>
            <label for="profile-current-password" class="block font-medium text-slate-700 mb-1">Kata sandi saat ini</label>
            <input
              id="profile-current-password"
              v-model="currentPassword"
              type="password"
              required
              autocomplete="current-password"
              placeholder="Masukkan kata sandi saat ini"
              class="w-full px-3 py-2 border border-slate-300 rounded-lg text-slate-900"
            />
          </div>
          <div>
            <label for="profile-new-password" class="block font-medium text-slate-700 mb-1">Kata sandi baru</label>
            <input
              id="profile-new-password"
              v-model="newPassword"
              type="password"
              required
              minlength="8"
              autocomplete="new-password"
              placeholder="Minimal 8 karakter..."
              class="w-full px-3 py-2 border border-slate-300 rounded-lg text-slate-900"
            />
          </div>
          <div>
            <label for="profile-confirm-password" class="block font-medium text-slate-700 mb-1">Konfirmasi kata sandi baru</label>
            <input
              id="profile-confirm-password"
              v-model="confirmPassword"
              type="password"
              required
              minlength="8"
              autocomplete="new-password"
              placeholder="Ulangi kata sandi baru..."
              class="w-full px-3 py-2 border border-slate-300 rounded-lg text-slate-900"
            />
          </div>
          <PasswordPolicyChecklist
            :password="newPassword"
            :current-password="currentPassword"
            :confirmation="confirmPassword"
          />
          <button type="submit" :disabled="isUpdatingPassword" class="ui-btn ui-btn-primary">
            {{ isUpdatingPassword ? 'Menyimpan...' : 'Perbarui Kata Sandi' }}
          </button>
        </form>
      </div>
    </div>
  </AppLayout>
</template>

<script setup>
import { ref, computed } from 'vue';
import { CheckCircle2 } from 'lucide-vue-next';
import AppLayout from '../../components/layout/AppLayout.vue';
import PasswordPolicyChecklist from '../../components/common/PasswordPolicyChecklist.vue';
import { evaluatePasswordPolicy } from '../../utils/passwordPolicy';
import { store } from '../../stores/mockData';
import { useToast } from '../../services/toast';
import api from '../../services/api';

const toast = useToast();
const currentPassword = ref('');
const newPassword = ref('');
const confirmPassword = ref('');
const isUpdatingPassword = ref(false);

const currentPermissions = computed(() => {
  const role = store.currentUser.role;
  if (role === 'MARKETING') {
    return [
      'Pendaftaran & Manajemen Rekanan Client (CRUD)',
      'Pembuatan & Pengeditan Draft Order Proyek (CRUD)',
      'Pengajuan Order ke Direktur untuk Verifikasi',
      'Monitoring Siklus Pipeline Order Transaksi',
    ];
  }
  if (role === 'DIREKTUR') {
    return [
      'Dashboard Eksekutif: KPI Penjualan, Piutang & Operasional',
      'Approval / Pengembalian Revisi Seluruh Pesanan (R2)',
      'Pemeriksaan Margin Kontrak & Catatan Keputusan',
      'Pengelolaan Akun Pengguna Internal & Mitra',
    ];
  }
  if (role === 'ADMINISTRASI') {
    return [
      'Penyusunan 15 Dokumen SPJ Proyek',
      'Cetak Dokumen SPJ dalam Format PDF & Word',
      'Penyegelan Bundel SPJ Siap Kirim untuk Gudang',
      'Unggah & Arsip Berkas Eksternal Pendukung SPJ',
    ];
  }
  if (role === 'WAREHOUSE') {
    return [
      'Manajemen Katalog Data Barang & SKU Material Gudang',
      'Pencatatan Mutasi Masuk, Keluar, dan Stock Opname',
      'Pengajuan Kebutuhan Barang (Material Request)',
      'Alokasi Pemenuhan Fisik & Penjadwalan Armada Truk',
    ];
  }
  if (role === 'FINANCE') {
    return [
      'Penerbitan Invoice Tagihan Berdasarkan Order',
      'Pencatatan Pembayaran Tagihan & Penerimaan Kas',
      'Monitoring Umur Piutang (Aging Schedule) Rekanan',
      'Rekonsiliasi Rekening Koran & Laporan Finansial',
    ];
  }
  if (role === 'CLIENT') {
    return [
      'Pemantauan Status & Tracking Progres Pesanan Real-time',
      'Informasi Rincian Invoice Tagihan & Pembayaran',
      'Pengiriman Konfirmasi Pembayaran & Bukti Transfer Bank',
      'Unduh Berkas Proyek: SPJ, Surat Jalan, dan BAST',
    ];
  }
  if (role === 'SUPPLIER') {
    return [
      'Konfirmasi atau Penolakan Purchase Order dari Finance',
      'Pengiriman Barang & Surat Jalan ke Gudang CV Alpharo',
      'Pengiriman Invoice Tagihan PO ke Finance (R1)',
      'Tindak Lanjut Barang Pengganti atas Penolakan Gudang',
    ];
  }
  return [];
});

const updatePassword = async () => {
  if (!currentPassword.value || !newPassword.value) return;
  const policy = evaluatePasswordPolicy(newPassword.value, currentPassword.value, confirmPassword.value);
  if (!policy.allMet) {
    const firstUnmet = policy.rules.find((r) => !r.met);
    toast.error(`Kata sandi baru belum memenuhi ketentuan: ${firstUnmet?.label || 'Periksa syarat kata sandi'}.`);
    return;
  }
  isUpdatingPassword.value = true;
  try {
    const { data } = await api.put('/auth/password', {
      current_password: currentPassword.value,
      password: newPassword.value,
      password_confirmation: confirmPassword.value,
    });
    toast.success(data?.message || 'Kata sandi berhasil diperbarui.');
    currentPassword.value = '';
    newPassword.value = '';
    confirmPassword.value = '';
  } catch (error) {
    const firstError = Object.values(error?.response?.data?.errors || {}).flat()[0];
    toast.error(firstError || error?.response?.data?.message || 'Gagal memperbarui kata sandi.');
  } finally {
    isUpdatingPassword.value = false;
  }
};
</script>
