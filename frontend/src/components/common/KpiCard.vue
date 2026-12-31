<template>
  <div class="ui-panel kpi-card h-full bg-white rounded-xl border border-slate-200/90 p-4 sm:p-5 hover:border-alpharo-200 transition-all duration-200 flex flex-col justify-between min-w-0 overflow-hidden group">
    <div class="flex items-start justify-between gap-2.5">
      <div class="flex-1 min-w-0">
        <!-- Title with graceful multi-line or tooltip -->
        <p
          :title="title"
          class="text-xs font-medium text-slate-500 leading-snug line-clamp-2"
        >
          {{ title }}
        </p>

        <!-- Value Container: Guaranteed No Wrap on Currency Prefix, Responsive Sizing -->
        <div class="mt-2 min-w-0">
          <div v-if="isCurrency" class="flex items-baseline gap-1 min-w-0 overflow-hidden" :title="unavailable ? 'Data belum tersedia' : `${valuePrefix ? `${valuePrefix} ` : ''}Rp ${formattedNumber}`">
            <span v-if="!unavailable && valuePrefix" :class="[valueColorClass, 'text-xs font-bold font-mono shrink-0 select-none']">{{ valuePrefix }}</span>
            <span v-if="!unavailable" class="text-xs font-bold text-slate-400 font-mono shrink-0 select-none">Rp</span>
            <span
              :class="[
                valueFontSizeClass,
                valueColorClass,
                'font-semibold tracking-tight tabular-nums max-w-full whitespace-nowrap truncate'
              ]"
            >
              {{ formattedNumber }}
            </span>
          </div>

          <div v-else class="flex flex-wrap items-baseline gap-x-2 gap-y-1 min-w-0" :title="String(value)">
            <span
              :class="[
                valueFontSizeClass,
                valueColorClass,
                'font-semibold tracking-tight tabular-nums max-w-full whitespace-nowrap truncate'
              ]"
            >
              {{ formattedNumber }}
            </span>
            <span v-if="unit" class="text-xs font-semibold text-slate-400 shrink-0">
              {{ unit }}
            </span>
          </div>
        </div>
      </div>

      <!-- Unboxed Clean Icon -->
      <component
        v-if="iconComponent"
        :is="iconComponent"
        :class="[iconColorClass, 'w-4 h-4 shrink-0 mt-0.5']"
        :stroke-width="1.8"
      />
    </div>

    <!-- Subtitle / Trend Footer (Full readable text, zero mid-word ellipsis clipping) -->
    <div v-if="subtitle || trend" class="mt-3 pt-2.5 border-t border-slate-100 flex flex-col gap-1 text-xs min-w-0">
      <div v-if="trend" class="flex items-center">
        <span
          :class="[
            trendPositive ? 'text-green-700' : 'text-amber-700',
            'font-semibold whitespace-nowrap tabular-nums text-xs leading-tight'
          ]"
        >
          {{ trend }}
        </span>
      </div>
      <p v-if="subtitle" class="text-slate-500 leading-snug break-words">
        {{ subtitle }}
      </p>
    </div>
  </div>
</template>

<script setup>
import { computed } from 'vue';

const props = defineProps({
  title: { type: String, required: true },
  unavailable: { type: Boolean, default: false },
  value: { type: [Number, String], required: true },
  unit: { type: String, default: '' },
  isCurrency: { type: Boolean, default: false },
  valuePrefix: { type: String, default: '' },
  valueVariant: { type: String, default: 'default' }, // 'default', 'green', 'rose'
  iconComponent: { type: [Object, Function], default: null },
  iconVariant: { type: String, default: 'blue' }, // 'blue', 'green', 'amber', 'rose', 'slate'
  subtitle: { type: String, default: '' },
  trend: { type: String, default: '' },
  trendPositive: { type: Boolean, default: true },
});

const formattedNumber = computed(() => {
  if (props.unavailable || (typeof props.value === 'number' && !Number.isFinite(props.value))) return '—';
  if (typeof props.value === 'number') {
    return props.value.toLocaleString('id-ID');
  }
  return String(props.value || '0');
});

const valueFontSizeClass = computed(() => {
  const strLen = formattedNumber.value.length;
  if (props.isCurrency) {
    if (strLen > 12) return 'text-sm sm:text-base xl:text-lg';  // e.g. 1.234.567.890
    if (strLen > 9) return 'text-base sm:text-lg xl:text-xl';   // e.g. 187.606.990
    return 'text-lg sm:text-xl xl:text-2xl';                    // e.g. 0 / 2.220.000
  }
  if (strLen > 8) return 'text-lg sm:text-xl';
  if (strLen > 5) return 'text-xl sm:text-2xl';
  return 'text-2xl';
});

const valueColorClass = computed(() => {
  if (props.valueVariant === 'green') return 'text-green-700';
  if (props.valueVariant === 'rose') return 'text-rose-700';
  return 'text-slate-900';
});

const iconColorClass = computed(() => {
  const variants = { green: 'text-green-600', amber: 'text-amber-600', rose: 'text-rose-600', slate: 'text-slate-500' };
  return variants[props.iconVariant] || 'text-alpharo-600';
});
</script>
