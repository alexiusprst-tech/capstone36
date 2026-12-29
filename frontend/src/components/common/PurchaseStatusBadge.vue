<script setup>
defineProps({ label: { type: String, default: '' }, tone: { type: String, default: 'neutral' } });
const tones = {
  blue: 'bg-white text-alpharo-700 border-slate-200',
  green: 'bg-white text-green-700 border-slate-200',
  amber: 'bg-white text-amber-700 border-slate-200',
  red: 'bg-white text-rose-700 border-slate-200',
  neutral: 'bg-slate-50 text-slate-600 border-slate-200',
};
const dots = {
  blue: 'bg-alpharo-600',
  green: 'bg-green-600',
  amber: 'bg-amber-600',
  red: 'bg-rose-600',
  neutral: 'bg-slate-400',
};
</script>
<template>
  <span :class="['ui-status inline-flex items-center gap-1.5 rounded-md border px-2.5 py-0.5 text-xs font-medium whitespace-nowrap', tones[tone] || tones.neutral]">
    <span :class="['w-1.5 h-1.5 rounded-full shrink-0', dots[tone] || dots.neutral]"></span>
    <span>{{ label }}</span>
  </span>
</template>
