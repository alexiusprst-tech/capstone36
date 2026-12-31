<template>
  <Teleport to="body">
    <div class="fixed bottom-4 right-4 left-4 sm:left-auto z-[70] flex flex-col gap-2 sm:max-w-sm pointer-events-none" aria-live="polite" aria-relevant="additions">
      <div
        v-for="toast in toastService.state.toasts"
        :key="toast.id"
        :role="toast.type === 'error' ? 'alert' : 'status'"
        :class="[
          toastClasses(toast.type),
          'pointer-events-auto flex items-center justify-between gap-3 px-4 py-3 rounded-xl shadow-lg border text-xs sm:text-[13px] transition-all'
        ]"
      >
        <div class="flex items-start gap-2.5 min-w-0">
          <CheckCircle2 v-if="toast.type === 'success'" class="w-4 h-4 text-green-600 shrink-0 mt-0.5" aria-hidden="true" />
          <XCircle v-else-if="toast.type === 'error'" class="w-4 h-4 text-rose-600 shrink-0 mt-0.5" aria-hidden="true" />
          <AlertTriangle v-else-if="toast.type === 'warning'" class="w-4 h-4 text-amber-600 shrink-0 mt-0.5" aria-hidden="true" />
          <Info v-else class="w-4 h-4 text-alpharo-600 shrink-0 mt-0.5" aria-hidden="true" />
          <span class="font-medium text-slate-800 leading-snug break-words">{{ toast.message }}</span>
        </div>
        <button
          type="button"
          aria-label="Tutup notifikasi"
          class="ui-icon-btn ui-btn-ghost shrink-0"
          @click="toastService.dismiss(toast.id)"
        >
          <X class="w-4 h-4" aria-hidden="true" />
        </button>
      </div>
    </div>
  </Teleport>
</template>

<script setup>
import { AlertTriangle, CheckCircle2, Info, X, XCircle } from 'lucide-vue-next';
import { useToast } from '../../services/toast';

const toastService = useToast();

const toastClasses = (type) => {
  switch (type) {
    case 'success':
      return 'bg-white border-slate-200';
    case 'error':
      return 'bg-white border-rose-200';
    case 'warning':
      return 'bg-white border-amber-200';
    default:
      return 'bg-white border-slate-200';
  }
};
</script>
