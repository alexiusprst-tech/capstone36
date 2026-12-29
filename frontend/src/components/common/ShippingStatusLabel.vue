<script setup>
import { computed } from 'vue';
import { AlertTriangle, Flag, Info, MapPin, Package, Truck } from 'lucide-vue-next';
import { presentShippingStatus } from '../../services/shippingStatus';

const props = defineProps({ status: { type: String, default: '' }, fallback: { type: String, default: 'Belum tersedia' } });
const ICONS = { package: Package, truck: Truck, 'map-pin': MapPin, flag: Flag, alert: AlertTriangle, info: Info };
const presentation = computed(() => presentShippingStatus(props.status, props.fallback));
const iconComponent = computed(() => ICONS[presentation.value.icon] || Info);
const iconTone = computed(() => (presentation.value.icon === 'alert' ? 'text-amber-600' : 'text-slate-500'));
</script>
<template>
  <span class="inline-flex min-w-0 max-w-full items-start gap-1.5 leading-relaxed" :data-shipping-status="presentation.label">
    <component
      :is="iconComponent"
      aria-hidden="true"
      data-testid="shipping-status-icon"
      :data-icon="presentation.icon"
      :class="['mt-0.5 h-3.5 w-3.5 shrink-0', iconTone]"
      :stroke-width="2"
    />
    <span class="min-w-0 break-words">{{ presentation.label }}</span>
  </span>
</template>
