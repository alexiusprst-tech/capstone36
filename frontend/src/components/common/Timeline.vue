<template>
  <div class="flow-root">
    <ul role="list" class="-mb-8">
      <li v-for="(item, itemIdx) in timeline" :key="itemIdx">
        <div class="relative pb-8">
          <!-- Connecting vertical line -->
          <span
            v-if="itemIdx !== timeline.length - 1"
            :class="item.status === 'completed' ? 'bg-green-500/50' : 'bg-slate-200'"
            class="absolute left-3.5 top-4 -ml-px h-full w-0.5 transition-colors"
            aria-hidden="true"
          ></span>

          <div class="relative flex items-start space-x-3">
            <!-- Stage Icon Pin -->
            <div>
              <div
                :class="[
                  item.status === 'completed'
                    ? 'bg-green-600 text-white'
                    : item.status === 'in_progress'
                    ? 'bg-white text-alpharo-600 border-2 border-alpharo-600'
                    : item.status === 'rejected'
                    ? 'bg-rose-600 text-white'
                    : 'bg-slate-100 text-slate-500 border border-slate-200',
                  'h-7 w-7 rounded-full flex items-center justify-center transition-all shrink-0'
                ]"
              >
                <!-- Completed Check Icon -->
                <svg v-if="item.status === 'completed'" class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor">
                  <path fill-rule="evenodd" d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z" clip-rule="evenodd" />
                </svg>
                <!-- In Progress Clock Icon -->
                <svg v-else-if="item.status === 'in_progress'" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                </svg>
                <!-- Rejected / Ditahan X Icon -->
                <svg v-else-if="item.status === 'rejected'" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M6 18L18 6M6 6l12 12" />
                </svg>
                <!-- Pending Step Number -->
                <span v-else class="text-xs font-semibold">{{ itemIdx + 1 }}</span>
              </div>
            </div>

            <!-- Content -->
            <div class="min-w-0 flex-1 pt-0.5">
              <slot name="event" :item="item">
                <div class="flex flex-wrap items-center justify-between gap-y-1 text-xs">
                  <p class="font-semibold text-slate-900 text-sm flex flex-wrap items-center gap-2">
                    <span>{{ item.stage }}</span>
                      <span
                        v-if="item.status === 'in_progress'"
                        class="inline-flex items-center px-2 py-0.5 rounded-md text-xs font-medium bg-white text-alpharo-700 border border-slate-200"
                      >
                        Aktif Saat Ini
                      </span>
                      <span
                        v-else-if="item.status === 'rejected'"
                        class="inline-flex items-center px-2 py-0.5 rounded-md text-xs font-medium bg-white text-rose-700 border border-slate-200"
                      >
                        Perhatian
                      </span>
                    </p>
                    <span class="text-slate-400 whitespace-nowrap ml-2 font-mono text-xs">
                      {{ item.timestamp || '-' }}
                    </span>
                  </div>

                  <div class="mt-1 flex items-center gap-2 text-xs text-slate-600">
                    <span class="font-medium text-slate-700">{{ item.user }}</span>
                    <span v-if="item.user && item.user !== '-'">•</span>
                    <span
                      :class="[
                        item.status === 'completed'
                          ? 'text-green-700 font-semibold'
                          : item.status === 'in_progress'
                          ? 'text-alpharo-700 font-semibold'
                          : item.status === 'rejected'
                          ? 'text-rose-700 font-semibold'
                          : 'text-slate-400'
                      ]"
                    >
                      {{ item.status === 'completed' ? 'Tuntas' : item.status === 'in_progress' ? 'Sedang Berjalan' : item.status === 'rejected' ? 'Ditolak / Ditahan' : 'Menunggu' }}
                    </span>
                  </div>

                  <p v-if="item.notes && item.notes !== '-'" class="mt-1.5 text-xs text-slate-600 border-l-2 border-slate-200 pl-3 leading-relaxed">
                    {{ item.notes }}
                  </p>
              </slot>
            </div>
          </div>
        </div>
      </li>
    </ul>
  </div>
</template>

<script setup>
defineProps({
  timeline: {
    type: Array,
    default: () => [],
  },
});
</script>
