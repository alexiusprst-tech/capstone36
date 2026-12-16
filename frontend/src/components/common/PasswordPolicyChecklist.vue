<template>
  <div class="rounded-lg border border-slate-200 bg-slate-50/80 p-3.5 text-xs space-y-2" aria-live="polite">
    <p class="font-semibold text-slate-700">Ketentuan Kata Sandi Baru:</p>
    <ul class="space-y-1.5">
      <li
        v-for="rule in evaluation.rules"
        :key="rule.key"
        class="flex items-center gap-2 transition-colors"
        :class="rule.met ? 'text-green-700 font-medium' : 'text-slate-600'"
      >
        <CheckCircle2 v-if="rule.met" class="w-3.5 h-3.5 text-green-600 shrink-0" aria-hidden="true" />
        <Circle v-else class="w-3.5 h-3.5 text-slate-400 shrink-0" aria-hidden="true" />
        <span>{{ rule.label }}</span>
      </li>
    </ul>
  </div>
</template>

<script setup>
import { computed } from 'vue';
import { CheckCircle2, Circle } from 'lucide-vue-next';
import { evaluatePasswordPolicy } from '../../utils/passwordPolicy';

const props = defineProps({
  password: { type: String, default: '' },
  currentPassword: { type: String, default: '' },
  confirmation: { type: String, default: '' },
});

const evaluation = computed(() =>
  evaluatePasswordPolicy(props.password, props.currentPassword, props.confirmation),
);
</script>
