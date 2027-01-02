<template>
  <span
    :data-status="status"
    :class="[
      plain ? plainClasses : badgeClasses,
      plain
        ? 'inline-flex items-center gap-1.5 text-xs font-medium whitespace-nowrap'
        : 'ui-status inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-md text-xs font-medium transition-colors whitespace-nowrap'
    ]"
  >
    <span aria-hidden="true" :class="[dotClasses, 'w-1.5 h-1.5 rounded-full shrink-0']"></span>
    <slot>{{ status }}</slot>
  </span>
</template>

<script setup>
import { computed } from 'vue';

const props = defineProps({
  status: {
    type: String,
    required: true,
  },
  type: {
    type: String,
    default: 'auto', // 'order', 'document', 'payment', 'warehouse', or 'auto'
  },
  plain: { type: Boolean, default: false },
});

const normalized = computed(() => (props.status || '').toLowerCase().trim());

const colorScheme = computed(() => {
  const s = normalized.value;

  if (s.includes('belum lunas')) return 'warning';

  // Green / Success
  if (
    ['disetujui', 'bukti disetujui', 'lengkap', 'lunas', 'paid', 'tersedia', 'selesai', 'aktif', 'tiba di lokasi', 'diterima', 'diterima lengkap', 'diterima gudang', 'sesuai', 'terverifikasi'].includes(s) ||
    (!s.includes('menunggu') && s.includes('terverifikasi')) ||
    s.includes('diterima lengkap') ||
    s.includes('lunas') ||
    s.includes('tiba di lokasi')
  ) {
    return 'success';
  }

  // Red / Danger
  if (
    ['ditolak', 'bukti perlu diperbaiki', 'tidak tersedia', 'habis', 'jatuh tempo', 'overdue', 'expired', 'kedaluwarsa', 'gagal', 'failed', 'batal', 'dibatalkan', 'nonaktif', 'ditahan', 'on hold', 'hold'].includes(s) ||
    s.includes('tahan') ||
    s.includes('hold') ||
    s.includes('kedaluwarsa') ||
    s.includes('gagal') ||
    s.includes('batal')
  ) {
    return 'danger';
  }

  // Yellow / Amber / Warning
  if (
    ['menunggu verifikasi', 'dikembalikan untuk revisi', 'perlu revisi', 'sedang dikirim', 'sebagian', 'belum dibayar', 'pending', 'draft', 'menipis', 'perlu tindak lanjut', 'barang belum dikirim'].includes(s) ||
    s.includes('revisi') ||
    s.includes('penyusunan') ||
    s.includes('sebagian') ||
    s.includes('bertahap') ||
    s.includes('belum dikirim') ||
    s.includes('menunggu') ||
    s.includes('tindak lanjut')
  ) {
    return 'warning';
  }

  // Blue / Info
  if (
    ['diproses', 'dipesan', 'invoice supplier masuk', 'siap invoice', 'siap dikirim', 'terkirim', 'dalam pengadaan', 'dokumen siap diserahkan'].includes(s) ||
    (!s.includes('belum') && s.includes('diserahkan')) ||
    s.includes('proses') ||
    s.includes('kirim')
  ) {
    return 'info';
  }

  // Brand / Client Submission
  if (['diajukan client', 'pengajuan client', 'diajukan'].includes(s) || s.includes('diajukan')) {
    return 'purple';
  }

  // Neutral / Slate
  return 'neutral';
});

const plainClasses = computed(() => ({
  success: 'text-green-700 font-semibold',
  warning: 'text-amber-700 font-medium',
  info: 'text-alpharo-700 font-medium',
  purple: 'text-alpharo-700 font-semibold',
  danger: 'text-rose-700 font-medium',
  neutral: 'text-slate-600',
})[colorScheme.value]);

const badgeClasses = computed(() => {
  switch (colorScheme.value) {
    case 'success':
      return 'bg-white text-green-700 border border-slate-200 font-medium';
    case 'warning':
      return 'bg-white text-amber-700 border border-slate-200 font-medium';
    case 'info':
      return 'bg-white text-alpharo-700 border border-slate-200 font-medium';
    case 'purple':
      return 'bg-white text-alpharo-700 border border-slate-200 font-semibold';
    case 'danger':
      return 'bg-white text-rose-700 border border-slate-200 font-medium';
    default:
      return 'bg-slate-50 text-slate-600 border border-slate-200';
  }
});

const dotClasses = computed(() => {
  switch (colorScheme.value) {
    case 'success':
      return 'bg-green-600';
    case 'warning':
      return 'bg-amber-600';
    case 'info':
      return 'bg-alpharo-600';
    case 'purple':
      return 'bg-alpharo-600';
    case 'danger':
      return 'bg-rose-600';
    default:
      return 'bg-slate-400';
  }
});
</script>
