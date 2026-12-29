<template>
  <AppLayout>
    <template #header>
      <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
          <h1 class="text-2xl font-semibold text-slate-900 tracking-tight">Pusat Notifikasi Terpadu</h1>
          <p class="text-sm text-slate-500 mt-1">
            Pemberitahuan aktivitas operasional antar role sesuai alur proses bisnis TO-BE terintegrasi.
          </p>
        </div>
        <div class="flex items-center gap-2 flex-wrap">
          <button
            type="button"
            class="ui-btn ui-btn-secondary"
            :disabled="busyNotifAction"
            @click="markAllAsRead"
          >
            <CheckCheck class="w-4 h-4 text-green-600" />
            <span>Tandai Semua Sudah Dibaca</span>
          </button>
          <button
            v-if="readCount > 0"
            type="button"
            class="ui-btn ui-btn-danger-ghost"
            :disabled="busyNotifAction"
            @click="clearReadNotifs"
          >
            <Trash2 class="w-4 h-4" />
            <span>Hapus Yang Sudah Dibaca</span>
          </button>
        </div>
      </div>
    </template>

    <!-- FILTER TABS (MARKETING TAB STANDARD: FULL-WIDTH WRAP, ANTI BOX-IN-BOX) -->
    <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
      <div class="flex flex-wrap items-center gap-x-2 gap-y-2.5" role="group" aria-label="Filter notifikasi">
        <button
          type="button"
          class="ui-tab"
          :class="{ 'ui-tab-active': filterTab === 'all' }"
          :aria-pressed="filterTab === 'all'"
          @click="filterTab = 'all'"
        >
          <span>Semua</span>
          <span class="ui-count">{{ roleNotifs.length }}</span>
        </button>
        <button
          type="button"
          class="ui-tab"
          :class="{ 'ui-tab-active': filterTab === 'unread' }"
          :aria-pressed="filterTab === 'unread'"
          @click="filterTab = 'unread'"
        >
          <span>Belum Dibaca</span>
          <span class="ui-count">{{ unreadCount }}</span>
        </button>
        <button
          type="button"
          class="ui-tab"
          :class="{ 'ui-tab-active': filterTab === 'read' }"
          :aria-pressed="filterTab === 'read'"
          @click="filterTab = 'read'"
        >
          <span>Sudah Dibaca</span>
          <span class="ui-count">{{ readCount }}</span>
        </button>
      </div>

      <div class="flex items-center gap-1.5 text-xs text-slate-500">
        <Bell class="w-3.5 h-3.5 text-slate-400 shrink-0" />
        <span>Peran aktif: <strong class="text-slate-800 uppercase">{{ store.currentUser.role }}</strong> ({{ store.currentUser.name }})</span>
      </div>
    </div>

    <!-- MAIN NOTIFICATIONS CONTAINER -->
    <div class="ui-panel bg-white rounded-xl border border-slate-200/90 shadow-2xs overflow-hidden">

      <!-- Notifications List -->
      <div class="divide-y divide-slate-100">
        <div
          v-for="notif in displayedNotifs"
          :key="notif.id"
          :class="[
            notif.isRead ? 'bg-white' : 'bg-alpharo-50/40',
            'p-4 hover:bg-slate-50/80 transition-colors flex items-start gap-3.5 text-xs'
          ]"
        >
          <!-- Category Indicator Icon -->
          <component
            :is="getCategoryBadge(notif.category).icon"
            :class="[getCategoryBadge(notif.category).iconClass, 'w-4 h-4 shrink-0 mt-1']"
          />

          <!-- Body Content -->
          <div class="flex-1 min-w-0">
            <div class="flex items-start justify-between gap-3">
              <div>
                <div class="flex items-center gap-2 flex-wrap">
                  <h2 class="font-semibold text-slate-900 text-sm">{{ notif.title }}</h2>
                  <span
                    :class="[
                      getCategoryBadge(notif.category).badgeClass,
                      'px-2 py-0.5 rounded-md text-xs font-semibold'
                    ]"
                  >
                    {{ getCategoryBadge(notif.category).label }}
                  </span>
                  <span
                    v-if="!notif.isRead"
                    class="inline-flex items-center gap-1 px-2 py-0.5 bg-white border border-slate-200 text-alpharo-700 font-semibold rounded-md text-xs"
                  >
                    <span class="w-1.5 h-1.5 rounded-full bg-alpharo-600"></span>
                    <span>Baru</span>
                  </span>
                </div>
                <p class="text-slate-600 mt-1.5 leading-relaxed text-[13px]">{{ notif.message }}</p>
              </div>

              <!-- Time & Delete -->
              <div class="flex flex-col items-end gap-1.5 shrink-0">
                <span class="text-xs text-slate-500 whitespace-nowrap">{{ notif.time }}</span>
                <button
                  type="button"
                  class="ui-icon-btn ui-btn-danger-ghost"
                  title="Hapus notifikasi ini"
                  :disabled="busyNotifAction"
                  :aria-label="`Hapus notifikasi ${notif.title}`"
                  @click="deleteSingleNotif(notif.id)"
                >
                  <X class="w-4 h-4" />
                </button>
              </div>
            </div>

            <!-- Action Link Buttons -->
            <div class="mt-3 flex flex-wrap items-center gap-3">
              <Link
                v-if="notif.link"
                :href="notif.link"
                class="inline-flex items-center gap-1 font-semibold text-alpharo-600 hover:text-alpharo-800 hover:underline cursor-pointer"
                @click="markSingleAsRead(notif)"
              >
                <span>Buka Halaman Terkait</span>
                <ArrowRight class="w-3.5 h-3.5" />
              </Link>
              <button
                v-if="!notif.isRead"
                type="button"
                class="text-slate-500 hover:text-slate-800 font-medium cursor-pointer"
                @click="markSingleAsRead(notif)"
              >
                Tandai sudah dibaca
              </button>
            </div>
          </div>
        </div>

        <!-- Empty State -->
        <div v-if="displayedNotifs.length === 0" class="p-12 text-center text-slate-600 text-xs space-y-1">
          <CheckCircle2 class="w-8 h-8 text-slate-300 mx-auto mb-2" />
          <p class="font-semibold text-slate-600">Tidak ada notifikasi dalam filter ini.</p>
          <p class="text-xs text-slate-600">Seluruh proses kerja yang ditujukan ke role Anda akan muncul secara langsung di sini.</p>
        </div>
      </div>
    </div>
  </AppLayout>
</template>

<script setup>
import { ref, computed, onMounted } from 'vue';
import AppLayout from '../../components/layout/AppLayout.vue';
import { store } from '../../stores/mockData';
import { useToast } from '../../services/toast';
import { fetchServerNotifications, markNotificationsRead, dismissNotificationsApi } from '../../services/notifications';
import {
  Bell,
  CheckCheck,
  Trash2,
  CheckCircle2,
  ArrowRight,
  X,
  ShoppingBag,
  Package,
  CreditCard,
  FileText,
  AlertTriangle,
  Truck,
  Check,
} from 'lucide-vue-next';

const toast = useToast();
const filterTab = ref('all'); // 'all' | 'unread' | 'read'
const busyNotifAction = ref(false);

const roleNotifs = computed(() => {
  const currentRole = store.currentUser.role;
  return (store.notifications || []).filter(
    (n) => n.role === 'ALL' || (Array.isArray(n.role) ? n.role.includes(currentRole) : n.role === currentRole)
  );
});

const unreadCount = computed(() => roleNotifs.value.filter((n) => !n.isRead).length);
const readCount = computed(() => roleNotifs.value.filter((n) => n.isRead).length);

const displayedNotifs = computed(() => {
  if (filterTab.value === 'unread') {
    return roleNotifs.value.filter((n) => !n.isRead);
  }
  if (filterTab.value === 'read') {
    return roleNotifs.value.filter((n) => n.isRead);
  }
  return roleNotifs.value;
});

onMounted(() => {
  fetchServerNotifications();
});

const markSingleAsRead = async (notif) => {
  if (!notif || notif.isRead || busyNotifAction.value) return;
  busyNotifAction.value = true;
  try {
    await markNotificationsRead([notif.id]);
  } finally {
    busyNotifAction.value = false;
  }
};

const markAllAsRead = async () => {
  if (busyNotifAction.value) return;
  const keys = roleNotifs.value.filter((n) => !n.isRead).map((n) => n.id);
  if (!keys.length) {
    toast.info('Semua notifikasi sudah ditandai dibaca.');
    return;
  }
  busyNotifAction.value = true;
  try {
    await markNotificationsRead(keys);
    toast.success('Semua notifikasi berhasil ditandai telah dibaca.');
  } finally {
    busyNotifAction.value = false;
  }
};

const clearReadNotifs = async () => {
  if (busyNotifAction.value) return;
  const keys = roleNotifs.value.filter((n) => n.isRead).map((n) => n.id);
  if (!keys.length) return;
  busyNotifAction.value = true;
  try {
    await dismissNotificationsApi(keys);
    toast.info('Notifikasi yang sudah dibaca telah dibersihkan.');
  } finally {
    busyNotifAction.value = false;
  }
};

const deleteSingleNotif = async (notifId) => {
  if (busyNotifAction.value) return;
  busyNotifAction.value = true;
  try {
    await dismissNotificationsApi([notifId]);
  } finally {
    busyNotifAction.value = false;
  }
};

const getCategoryBadge = (category) => {
  switch (category) {
    case 'order':
      return {
        label: 'Pesanan & Proyek',
        icon: ShoppingBag,
        iconClass: 'text-alpharo-600',
        badgeClass: 'bg-white text-alpharo-700 border border-slate-200',
      };
    case 'procurement':
    case 'purchase':
      return {
        label: 'Pengadaan Supplier',
        icon: ShoppingBag,
        iconClass: 'text-alpharo-600',
        badgeClass: 'bg-white text-slate-700 border border-slate-200',
      };
    case 'warehouse':
      return {
        label: 'Gudang & Stok',
        icon: Package,
        iconClass: 'text-alpharo-600',
        badgeClass: 'bg-white text-slate-700 border border-slate-200',
      };
    case 'finance':
    case 'invoice':
    case 'payment':
      return {
        label: 'Keuangan & Pembayaran',
        icon: CreditCard,
        iconClass: 'text-green-600',
        badgeClass: 'bg-white text-slate-700 border border-slate-200',
      };
    case 'approval':
      return {
        label: 'Persetujuan Direktur',
        icon: Check,
        iconClass: 'text-amber-600',
        badgeClass: 'bg-white text-amber-700 border border-slate-200',
      };
    case 'document':
      return {
        label: 'Dokumen SPJ',
        icon: FileText,
        iconClass: 'text-slate-500',
        badgeClass: 'bg-slate-50 text-slate-700 border border-slate-200',
      };
    case 'shipment':
      return {
        label: 'Pengiriman & Resi',
        icon: Truck,
        iconClass: 'text-alpharo-600',
        badgeClass: 'bg-white text-slate-700 border border-slate-200',
      };
    case 'warning':
      return {
        label: 'Kendala / Peringatan',
        icon: AlertTriangle,
        iconClass: 'text-rose-600',
        badgeClass: 'bg-white text-rose-700 border border-slate-200',
      };
    default:
      return {
        label: 'Informasi',
        icon: Bell,
        iconClass: 'text-slate-500',
        badgeClass: 'bg-slate-50 text-slate-700 border border-slate-200',
      };
  }
};
</script>
