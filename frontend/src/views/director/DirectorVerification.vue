<template>
  <AppLayout>
    <template #header>
      <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
          <h1 class="text-2xl font-semibold text-slate-900 tracking-tight">Approval Pesanan</h1>
          <p class="text-sm text-slate-500 mt-1">
            Otorisasi eksekutif Direktur atas setiap pesanan dengan stok teralokasi penuh sebelum Finance dapat menerbitkan invoice dan pembayaran.
          </p>
        </div>
        <button
          type="button"
          class="ui-btn ui-btn-secondary self-start sm:self-auto"
          :disabled="orderSync.loading || orderSync.busy"
          @click="reloadOrders"
        >
          <RefreshCw :class="['w-4 h-4', orderSync.loading ? 'animate-spin' : '']" />
          <span>Muat Ulang Antrean</span>
        </button>
      </div>
    </template>

    <p v-if="legacyPendingCount" class="mb-4 text-xs text-amber-700">
      {{ legacyPendingCount }} pengajuan lama perlu divalidasi ulang Marketing agar rincian dan alokasi stok tersimpan di server.
    </p>

    <!-- 2 CLEAN TABS: PENDING QUEUE & EXECUTIVE DECISION HISTORY -->
    <div role="group" aria-label="Filter verifikasi pesanan" class="flex flex-wrap items-center gap-2 mb-5">
      <button
        type="button"
        :class="['ui-tab', activeTab === 'pending' ? 'ui-tab-active' : '']"
        :aria-pressed="activeTab === 'pending'"
        @click="switchTab('pending')"
      >
        <span>Antrean Menunggu Telaah</span>
        <span
          :class="[
            'px-1.5 py-0.5 rounded-md text-xs font-semibold',
            activeTab === 'pending' ? 'bg-white/20 text-white' : 'bg-slate-100 text-slate-700',
          ]"
        >
          {{ syncMessage ? '—' : pendingOrders.length }}
        </span>
      </button>

      <button
        type="button"
        :class="['ui-tab', activeTab === 'history' ? 'ui-tab-active' : '']"
        :aria-pressed="activeTab === 'history'"
        @click="switchTab('history')"
      >
        <Clock class="w-3.5 h-3.5" />
        <span>Riwayat Keputusan</span>
        <span
          :class="[
            'px-1.5 py-0.5 rounded-md text-xs font-semibold',
            activeTab === 'history' ? 'bg-white/20 text-white' : 'bg-slate-100 text-slate-700',
          ]"
        >
          {{ syncMessage ? '—' : pastDecisions.length }}
        </span>
      </button>
    </div>

    <!-- TAB 1: PENDING APPROVAL TABLE -->
    <div v-if="activeTab === 'pending'" class="space-y-5">
      <div class="ui-panel bg-white rounded-xl border border-slate-200 overflow-hidden">
        <div class="px-5 py-3.5 bg-slate-50/70 border-b border-slate-200 flex flex-wrap items-center justify-between gap-2">
          <div class="flex items-center gap-2">
            <span class="w-2.5 h-2.5 rounded-full" :class="pendingOrders.length > 0 ? 'bg-amber-500' : 'bg-green-600'"></span>
            <h2 id="pending-orders-heading" class="text-sm font-semibold text-slate-900">
              Antrean Menunggu Telaah Direktur <span v-if="!syncMessage">({{ pendingOrders.length }} Order)</span>
            </h2>
          </div>
          <span class="text-xs text-slate-500">
            Klik <strong class="text-alpharo-600 font-semibold">Telaah &amp; Putuskan</strong> untuk memeriksa margin, stok, lalu menyetujui atau meminta revisi Marketing
          </span>
        </div>

        <div role="region" tabindex="0" aria-labelledby="pending-orders-heading" class="overflow-x-auto">
          <table class="ui-table-wide ui-table w-full text-left text-[13px] border-collapse">
            <thead>
              <tr class="bg-slate-50 border-b border-slate-200 text-slate-600 font-semibold uppercase text-xs tracking-wider">
                <th class="py-3 px-4 whitespace-nowrap">No. Order</th>
                <th class="py-3 px-4">Instansi &amp; Proyek</th>
                <th class="py-3 px-4 whitespace-nowrap">Waktu Pengajuan</th>
                <th class="py-3 px-4 text-center whitespace-nowrap">Estimasi Margin</th>
                <th class="py-3 px-4 text-right whitespace-nowrap">Total Nilai</th>
                <th class="py-3 px-4 whitespace-nowrap">Pengaju</th>
                <th class="py-3 px-4 text-center whitespace-nowrap">Status</th>
                <th class="py-3 px-4 text-right whitespace-nowrap">Aksi Eksekutif</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
              <tr
                v-for="order in pendingOrders"
                :key="order.id"
                tabindex="0"
                :class="[
                  selectedOrder?.id === order.id ? 'bg-alpharo-50/40' : 'hover:bg-slate-50/80',
                  'transition-colors cursor-pointer',
                ]"
                @click="openVerificationModal(order)"
                @keydown.enter.prevent="openVerificationModal(order)"
              >
                <td class="py-3.5 px-4 font-mono font-semibold text-slate-900 whitespace-nowrap">
                  {{ order.orderNumber }}
                </td>
                <td class="py-3.5 px-4 min-w-[200px]">
                  <span class="font-semibold text-slate-900 block">{{ order.clientName }}</span>
                  <span class="text-xs text-slate-500 block truncate max-w-xs">{{ order.projectName || 'Pengadaan Barang & Jasa' }}</span>
                </td>
                <td class="py-3.5 px-4 text-slate-600 whitespace-nowrap">
                  {{ order.submittedAt ? formatExecutiveDateTime(order.submittedAt) : order.date }}
                </td>
                <td class="py-3.5 px-4 text-center whitespace-nowrap">
                  <span
                    class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md border border-slate-200 bg-white text-xs font-semibold"
                    :class="rowMarginBadgeClass(order)"
                  >
                    {{ rowMarginLabel(order) }}
                  </span>
                </td>
                <td class="py-3.5 px-4 text-right font-mono tabular-nums font-semibold text-slate-900 whitespace-nowrap">
                  Rp {{ Number(order.grandTotal || 0).toLocaleString('id-ID') }}
                </td>
                <td class="py-3.5 px-4 text-slate-700 whitespace-nowrap">
                  {{ order.submittedBy || 'Marketing' }}
                </td>
                <td class="py-3.5 px-4 text-center whitespace-nowrap">
                  <StatusBadge :status="order.status" />
                </td>
                <td class="py-3.5 px-4 text-right whitespace-nowrap">
                  <button
                    type="button"
                    class="ui-btn ui-btn-tonal ui-btn-sm"
                    title="Buka dialog telaah kelaikan margin dan putuskan order"
                    @click.stop="openVerificationModal(order)"
                  >
                    <Eye class="w-3.5 h-3.5" />
                    <span>Telaah &amp; Putuskan</span>
                  </button>
                </td>
              </tr>

              <tr v-if="pendingOrders.length === 0">
                <td colspan="8" class="py-12 text-center text-slate-500">
                  <div class="ui-empty-state">
                    <p v-if="syncMessage" role="status">{{ syncMessage }}</p>
                    <div v-else class="flex flex-col items-center justify-center gap-2">
                      <CheckCircle2 class="w-6 h-6 text-green-600" />
                      <p class="font-medium text-slate-700">Tidak ada pengajuan yang menunggu keputusan Direktur.</p>
                    </div>
                  </div>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </div>

    <!-- TAB 2: EXECUTIVE DECISION HISTORY (APPROVALS + REVISIONS) -->
    <div v-else class="ui-panel bg-white rounded-xl border border-slate-200 overflow-hidden">
      <div class="px-5 py-3.5 bg-slate-50/70 border-b border-slate-200 flex flex-wrap items-center justify-between gap-2">
        <div class="flex items-center gap-2">
          <Clock class="w-4 h-4 text-alpharo-600" />
          <h2 id="order-history-heading" class="font-semibold text-slate-900 text-sm">
            Riwayat Keputusan Otorisasi Direktur ({{ pastDecisions.length }} Keputusan)
          </h2>
        </div>
        <span class="text-xs text-slate-500">Mencakup persetujuan ke Finance maupun instruksi revisi ke Marketing</span>
      </div>

      <div role="region" tabindex="0" aria-labelledby="order-history-heading" class="overflow-x-auto">
        <table class="ui-table-wide ui-table w-full text-left text-[13px] border-collapse">
          <thead>
            <tr class="bg-slate-50 border-b border-slate-200 text-slate-600 font-semibold uppercase text-xs tracking-wider">
              <th class="py-3 px-4 whitespace-nowrap">No. Order</th>
              <th class="py-3 px-4">Instansi &amp; Proyek</th>
              <th class="py-3 px-4 whitespace-nowrap">Waktu Keputusan</th>
              <th class="py-3 px-4 whitespace-nowrap">Pejabat</th>
              <th class="py-3 px-4 text-right whitespace-nowrap">Nilai Kontrak</th>
              <th class="py-3 px-4 text-center whitespace-nowrap">Keputusan Direktur</th>
              <th class="py-3 px-4">Catatan / Instruksi</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-100">
            <tr v-for="decision in pastDecisions" :key="decision.key" class="hover:bg-slate-50/70 transition-colors">
              <td class="py-3.5 px-4 font-mono font-semibold text-slate-900 whitespace-nowrap">{{ decision.orderNumber }}</td>
              <td class="py-3.5 px-4 min-w-[180px]">
                <span class="font-semibold text-slate-900 block">{{ decision.clientName }}</span>
                <span class="text-xs text-slate-500 block truncate max-w-xs">{{ decision.projectName }}</span>
              </td>
              <td class="py-3.5 px-4 text-slate-600 whitespace-nowrap">{{ decision.displayDate }}</td>
              <td class="py-3.5 px-4 text-slate-700 whitespace-nowrap">{{ decision.actor }}</td>
              <td class="py-3.5 px-4 text-right font-mono tabular-nums font-semibold text-slate-900 whitespace-nowrap">
                Rp {{ decision.grandTotal.toLocaleString('id-ID') }}
              </td>
              <td class="py-3.5 px-4 text-center whitespace-nowrap">
                <StatusBadge :status="decision.decisionLabel" />
              </td>
              <td class="py-3.5 px-4 text-slate-600 italic max-w-sm break-words">"{{ decision.notes }}"</td>
            </tr>

            <tr v-if="pastDecisions.length === 0">
              <td colspan="7" class="py-10 text-center text-slate-500">
                <div class="ui-empty-state">
                  {{ syncMessage || 'Belum ada riwayat keputusan Direktur.' }}
                </div>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>

    <!-- FOCUSED 2-COLUMN EXECUTIVE VERIFICATION & DECISION MODAL -->
    <Modal
      v-model="verificationModalOpen"
      :title="`Telaah & Keputusan Verifikasi Order: ${selectedOrder?.orderNumber || ''}`"
      :subtitle="`${selectedOrder?.clientName || ''} • ${selectedOrder?.projectName || 'Pengadaan'} (Diajukan: ${selectedOrder?.submittedAt ? formatExecutiveDateTime(selectedOrder.submittedAt) : selectedOrder?.date || '-'})`"
      size="xl"
    >
      <div v-if="selectedOrder" class="space-y-4 text-[13px]">
        <p
          v-if="decisionError"
          role="alert"
          class="rounded-lg border border-rose-200 bg-rose-50 px-3.5 py-2.5 text-xs font-medium text-rose-800"
        >
          {{ decisionError }}
        </p>

        <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 lg:divide-x lg:divide-slate-200">
          <!-- LEFT COLUMN (7 COLS): CLIENT METADATA + ITEM & LIVE STOCK ALLOCATION -->
          <div class="lg:col-span-7 space-y-4">
            <div>
              <h3 class="font-semibold text-sm text-slate-900 flex items-center gap-2 pb-2 border-b border-slate-200 mb-3">
                <Building class="w-4 h-4 text-alpharo-600" />
                <span>1. Profil Instansi &amp; Rincian Kontrak</span>
              </h3>
              <dl class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs">
                <div>
                  <dt class="text-slate-500">Instansi Pelanggan</dt>
                  <dd class="font-semibold text-slate-900 text-[13px] mt-0.5">{{ selectedOrder.clientName }}</dd>
                </div>
                <div>
                  <dt class="text-slate-500">Nama Kegiatan / Proyek</dt>
                  <dd class="font-medium text-slate-800 text-[13px] mt-0.5">{{ selectedOrder.projectName || '-' }}</dd>
                </div>
                <div>
                  <dt class="text-slate-500">Pengaju &amp; Tanggal</dt>
                  <dd class="text-slate-700 mt-0.5">{{ selectedOrder.submittedBy || 'Marketing' }} · {{ selectedOrder.submittedAt ? formatExecutiveDateTime(selectedOrder.submittedAt) : selectedOrder.date }}</dd>
                </div>
                <div>
                  <dt class="text-slate-500">Alamat Tujuan</dt>
                  <dd class="text-slate-700 mt-0.5">{{ selectedOrder.customerProfile?.address || selectedOrder.address || 'Mengikuti profil instansi terdaftar' }}</dd>
                </div>
              </dl>
              <p v-if="selectedOrder.notes" class="mt-3 pt-2.5 border-t border-slate-100 text-xs text-slate-600 italic">
                Catatan Marketing: "{{ selectedOrder.notes }}"
              </p>
            </div>

            <div>
              <div class="flex items-center justify-between pb-2 border-b border-slate-200 mb-2">
                <h3 class="font-semibold text-sm text-slate-900 flex items-center gap-2">
                  <Box class="w-4 h-4 text-alpharo-600" />
                  <span>2. Rincian Barang &amp; Verifikasi Alokasi Stok</span>
                </h3>
                <span class="text-xs font-medium text-slate-500">{{ (selectedOrder.items || []).length }} Baris Barang</span>
              </div>

              <div class="border-y border-slate-200 max-h-64 overflow-auto">
                <table class="ui-table w-full text-left text-xs">
                  <thead class="bg-slate-50 border-b border-slate-200 text-slate-600 font-semibold sticky top-0">
                    <tr>
                      <th class="py-2 px-2">Barang / SKU</th>
                      <th class="py-2 px-2 text-center whitespace-nowrap">Qty</th>
                      <th class="py-2 px-2 text-center whitespace-nowrap">Alokasi</th>
                      <th class="py-2 px-2 text-right whitespace-nowrap">Harga Jual</th>
                      <th class="py-2 px-2 text-right whitespace-nowrap">Subtotal</th>
                    </tr>
                  </thead>
                  <tbody class="divide-y divide-slate-100">
                    <tr v-for="(it, idx) in (selectedOrder.items || [])" :key="it.id || `${it.sku}-${idx}`">
                      <td class="py-2.5 px-2 min-w-[130px]">
                        <span class="font-medium text-slate-900 block leading-snug">{{ it.name }}</span>
                        <span class="font-mono text-slate-500">{{ it.sku || '-' }}</span>
                      </td>
                      <td class="py-2.5 px-2 text-center whitespace-nowrap font-medium text-slate-800">
                        {{ it.qty }} {{ it.unit || 'Unit' }}
                      </td>
                      <td class="py-2.5 px-2 text-center whitespace-nowrap">
                        <span
                          v-if="getStockInfo(it).found"
                          :class="[
                            'px-2 py-0.5 rounded-md font-semibold border border-slate-200 bg-white inline-block',
                            getStockInfo(it).isReady ? 'text-green-700' : 'text-rose-700',
                          ]"
                        >
                          {{ getStockInfo(it).isReady ? `Teralokasi (${getStockInfo(it).stock})` : `Kurang (${getStockInfo(it).stock})` }}
                        </span>
                        <span v-else class="px-2 py-0.5 rounded-md font-medium bg-white text-slate-600 border border-slate-200 inline-block">
                          Non-Katalog
                        </span>
                      </td>
                      <td class="py-2.5 px-2 text-right whitespace-nowrap font-mono tabular-nums text-slate-700">
                        Rp {{ Number(it.price || 0).toLocaleString('id-ID') }}
                      </td>
                      <td class="py-2.5 px-2 text-right font-semibold whitespace-nowrap font-mono tabular-nums text-slate-900">
                        Rp {{ Number(it.total || ((it.qty || 0) * (it.price || 0))).toLocaleString('id-ID') }}
                      </td>
                    </tr>
                  </tbody>
                </table>
              </div>
            </div>
          </div>

          <!-- RIGHT COLUMN (5 COLS): MARGIN FEASIBILITY & EXECUTIVE DECISION -->
          <div class="lg:col-span-5 lg:pl-6 flex flex-col justify-between space-y-4">
            <div>
              <h3 class="font-semibold text-sm text-slate-900 flex items-center gap-2 pb-2 border-b border-slate-200 mb-3">
                <DollarSign class="w-4 h-4 text-alpharo-600" />
                <span>3. Evaluasi Finansial &amp; Kelaikan Margin</span>
              </h3>

              <dl class="space-y-2.5 text-[13px]">
                <div class="flex justify-between text-slate-600">
                  <dt>Subtotal Nilai Jual (DPP):</dt>
                  <dd class="font-mono tabular-nums font-medium text-slate-900">Rp {{ Number(computedFinancials.subtotal).toLocaleString('id-ID') }}</dd>
                </div>
                <div class="flex justify-between text-slate-500 text-xs">
                  <dt>Estimasi Modal Katalog (HPP):</dt>
                  <dd class="font-mono tabular-nums">{{ formatCost(computedFinancials.hpp) }}</dd>
                </div>
                <div class="pt-2 border-t border-dashed border-slate-200 flex justify-between items-center">
                  <dt class="font-semibold text-slate-700">Estimasi Gross Margin:</dt>
                  <dd :class="['font-mono tabular-nums font-semibold', computedFinancials.grossMarginRp === null ? 'text-slate-500' : computedFinancials.grossMarginRp < 0 ? 'text-rose-700' : 'text-green-700']">
                    {{ formatCost(computedFinancials.grossMarginRp) }}
                    <span v-if="computedFinancials.grossMarginPct !== null" class="text-xs">({{ computedFinancials.grossMarginPct }}%)</span>
                  </dd>
                </div>
                <div class="flex items-center justify-between text-xs">
                  <dt class="text-slate-500">Indikator Kelaikan:</dt>
                  <dd
                    class="inline-flex items-center gap-1.5 font-semibold"
                    :class="computedFinancials.marginTone === 'green' ? 'text-green-700' : computedFinancials.marginTone === 'amber' ? 'text-amber-700' : computedFinancials.marginTone === 'rose' ? 'text-rose-700' : 'text-slate-600'"
                  >
                    <CheckCircle2 v-if="computedFinancials.marginTone === 'green'" class="w-3.5 h-3.5 text-green-600" />
                    <AlertTriangle v-else class="w-3.5 h-3.5 text-amber-600" />
                    <span>{{ computedFinancials.marginFeasibility }}</span>
                  </dd>
                </div>
                <div class="pt-2 border-t border-slate-200 flex justify-between text-slate-600">
                  <dt>PPN (11%):</dt>
                  <dd class="font-mono tabular-nums">Rp {{ Number(computedFinancials.tax).toLocaleString('id-ID') }}</dd>
                </div>
                <div class="pt-2 border-t border-slate-200 flex justify-between font-semibold text-sm text-slate-900">
                  <dt>Grand Total Kontrak:</dt>
                  <dd class="font-mono tabular-nums text-slate-900">Rp {{ Number(computedFinancials.grandTotal).toLocaleString('id-ID') }}</dd>
                </div>
              </dl>
            </div>

            <div class="space-y-2 pt-3 border-t border-slate-100">
              <label for="director-verification-notes" class="block text-xs font-semibold text-slate-700">
                Catatan Persetujuan / Instruksi Revisi Direktur
              </label>
              <textarea
                id="director-verification-notes"
                ref="notesInput"
                v-model="directorNotes"
                rows="3"
                maxlength="2000"
                placeholder="Catatan persetujuan untuk Marketing dan Finance..."
                class="w-full px-3 py-2 text-[13px] rounded-lg border border-slate-300 bg-white focus:ring-2 focus:ring-alpharo-600/20 focus:border-alpharo-600 focus:outline-hidden"
                @input="decisionError = ''"
              ></textarea>
              <p class="text-xs text-slate-500 leading-relaxed">
                Opsional saat menyetujui order ke Finance; <strong class="text-slate-700">wajib diisi</strong> apabila mengembalikan pesanan ke Marketing untuk direvisi.
              </p>
            </div>
          </div>
        </div>
      </div>

      <template #footer>
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2.5 w-full">
          <button
            type="button"
            class="ui-btn ui-btn-secondary"
            :disabled="orderSync.busy"
            @click="verificationModalOpen = false"
          >
            Tutup Dialog
          </button>

          <div class="flex flex-wrap items-center justify-end gap-2">
            <button
              type="button"
              class="ui-btn ui-btn-danger-ghost border border-rose-200"
              :disabled="orderSync.busy"
              @click="executeRevise(selectedOrder)"
            >
              <RotateCcw class="w-4 h-4" />
              <span>Kembalikan untuk Revisi</span>
            </button>

            <button
              type="button"
              class="ui-btn ui-btn-primary"
              :disabled="orderSync.busy"
              @click="executeApprove(selectedOrder)"
            >
              <CheckCircle2 class="w-4 h-4" />
              <span>Setujui Order (Approve)</span>
            </button>
          </div>
        </div>
      </template>
    </Modal>
  </AppLayout>
</template>

<script setup>
import { ref, computed, onMounted, watch } from 'vue';
import { useRoute, useRouter } from '../../navigation';
import AppLayout from '../../components/layout/AppLayout.vue';
import StatusBadge from '../../components/common/StatusBadge.vue';
import Modal from '../../components/common/Modal.vue';
import { store, storeActions, orderSync } from '../../stores/mockData';
import { orderError } from '../../services/orderWorkflow';
import { useToast } from '../../services/toast';
import {
  directorExecutiveState,
  refreshDirectorExecutiveData,
  getAuthoritativeOrders,
  computeOrderFinancials,
  extractDirectorDecisions,
  formatExecutiveDateTime,
} from '../../services/directorExecutiveService';

import {
  CheckCircle2,
  Clock,
  Eye,
  Building,
  Box,
  DollarSign,
  AlertTriangle,
  RefreshCw,
  RotateCcw,
} from 'lucide-vue-next';

const route = useRoute();
const router = useRouter();
const toast = useToast();

const activeTab = ref('pending');
const selectedOrder = ref(null);
const verificationModalOpen = ref(false);
const directorNotes = ref('');
const decisionError = ref('');
const notesInput = ref(null);

const syncMessage = computed(() => {
  if (orderSync.loading) return 'Memuat data pesanan…';
  return orderSync.error ? 'Data pesanan belum tersedia.' : '';
});

const pendingOrders = computed(() =>
  (store.orders || []).filter(o => o.serverManaged && o.status === 'Menunggu Verifikasi'),
);
const legacyPendingCount = computed(() =>
  (store.orders || []).filter(order => !order.serverManaged && order.status === 'Menunggu Verifikasi').length,
);

const pastDecisions = computed(() =>
  extractDirectorDecisions(getAuthoritativeOrders()),
);

const catalogSource = computed(() =>
  directorExecutiveState.products.length ? directorExecutiveState.products : (store.products || []),
);

const computedFinancials = computed(() =>
  computeOrderFinancials(selectedOrder.value, catalogSource.value),
);

const formatCost = value => value === null ? 'Belum tersedia' : `Rp ${Number(value).toLocaleString('id-ID')}`;

function rowMarginLabel(order) {
  const fin = computeOrderFinancials(order, catalogSource.value);
  return fin.grossMarginPct === null ? 'HPP n/a' : `${fin.grossMarginPct}%`;
}

function rowMarginBadgeClass(order) {
  const tone = computeOrderFinancials(order, catalogSource.value).marginTone;
  if (tone === 'green') return 'text-green-700';
  if (tone === 'amber') return 'text-amber-700';
  if (tone === 'rose') return 'text-rose-700';
  return 'text-slate-500';
}

function getStockInfo(item) {
  if (selectedOrder.value?.serverManaged) {
    const stock = (selectedOrder.value.stockReadiness?.items || []).find(line => line.sku === item?.sku);
    return {
      found: Boolean(stock),
      stock: stock?.allocated ?? 0,
      isReady: Boolean(stock) && Number(stock.shortage || 0) === 0,
      unit: item?.unit || 'Unit',
    };
  }
  return { found: false, stock: 0, isReady: true, unit: item?.unit || 'Unit' };
}

function switchTab(tab) {
  activeTab.value = tab;
  const nextQuery = { ...route.query, tab };
  delete nextQuery.order;
  router.replace({ query: nextQuery });
}

function openVerificationModal(order) {
  selectedOrder.value = order;
  directorNotes.value = '';
  decisionError.value = '';
  verificationModalOpen.value = true;
}

function tryOpenRequestedOrder() {
  const targetOrderNo = route.query.order;
  if (!targetOrderNo) return;
  const match = pendingOrders.value.find(o => o.orderNumber === targetOrderNo);
  if (match) {
    openVerificationModal(match);
    const nextQuery = { ...route.query };
    delete nextQuery.order;
    router.replace({ query: nextQuery });
  }
}

watch(pendingOrders, () => {
  if (!verificationModalOpen.value && route.query.order) {
    tryOpenRequestedOrder();
  }
});

onMounted(() => {
  if (route.query.tab === 'history') {
    activeTab.value = 'history';
  }
  refreshDirectorExecutiveData({ silent: true }).catch(() => {});
  tryOpenRequestedOrder();
});

async function reloadOrders() {
  try {
    await storeActions.loadOrders();
  } catch {
    // Error banner is handled by AppLayout / orderSync.error
  }
}

async function executeApprove(order) {
  if (!order || orderSync.busy) return;
  decisionError.value = '';
  try {
    await storeActions.approveOrder(order.id, directorNotes.value.trim() || 'Disetujui oleh Direktur.');
    toast.success(`Pesanan ${order.orderNumber} disetujui dan siap diperiksa Finance.`);
    verificationModalOpen.value = false;
    directorNotes.value = '';
    selectedOrder.value = pendingOrders.value[0] || null;
  } catch (error) {
    decisionError.value = orderError(error);
    toast.error(decisionError.value);
  }
}

async function executeRevise(order) {
  if (!order || orderSync.busy) return;
  const notes = directorNotes.value.trim();
  if (!notes) {
    decisionError.value = 'Isi catatan instruksi revisi terlebih dahulu agar Marketing mengetahui bagian yang perlu diperbaiki.';
    notesInput.value?.focus();
    return;
  }
  decisionError.value = '';
  try {
    await storeActions.reviseOrder(order.id, notes);
    toast.info(`Pesanan ${order.orderNumber} dikembalikan ke Marketing (Draft) untuk direvisi.`);
    verificationModalOpen.value = false;
    directorNotes.value = '';
    selectedOrder.value = pendingOrders.value[0] || null;
  } catch (error) {
    decisionError.value = orderError(error);
    toast.error(decisionError.value);
  }
}
</script>
