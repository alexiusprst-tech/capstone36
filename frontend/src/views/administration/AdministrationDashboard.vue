<template>
  <AppLayout>
    <template #header>
      <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
          <h1 class="text-2xl font-semibold tracking-tight text-slate-900">Dashboard Administrasi</h1>
          <p class="mt-1 text-sm text-slate-500">
            Pantau kesiapan berkas, kelengkapan dokumentasi, dan penyusunan buku SPJ proyek lunas.
          </p>
        </div>
        <div class="flex flex-wrap gap-2">
          <Link href="/administration/spj" class="ui-btn ui-btn-primary">
            <FolderCheck class="h-4 w-4" />
            <span>Kelola Dokumen SPJ</span>
          </Link>
        </div>
      </div>
    </template>

    <!-- ACTION STRIP: ONLY SHOWN WHEN PROJECTS NEED ACTION -->
    <div
      v-if="loaded && firstIncompleteProject"
      class="bg-white border border-slate-200 rounded-xl p-4 mb-5 flex flex-col sm:flex-row sm:items-center justify-between gap-4"
    >
      <div class="flex items-start gap-3">
        <Camera v-if="summary.waitingDocumentationCount > 0" class="w-5 h-5 text-amber-600 shrink-0 mt-0.5" />
        <FileCheck2 v-else class="w-5 h-5 text-alpharo-600 shrink-0 mt-0.5" />
        <div>
          <h2 class="text-sm font-semibold text-slate-900">
            {{ summary.incompleteCount }} proyek lunas menunggu penyelesaian berkas SPJ
          </h2>
          <p class="text-xs text-slate-600 mt-0.5">
            <template v-if="summary.waitingDocumentationCount > 0">
              Dokumen utama otomatis siap dibuat; lengkapi unggahan <strong>Lampiran Dokumentasi Pekerjaan (No. 15)</strong> atau unduh buku SPJ gabungan.
            </template>
            <template v-else>
              Seluruh data telah lengkap. Terbitkan berkas tersisa untuk mengunduh buku SPJ gabungan.
            </template>
          </p>
        </div>
      </div>
      <Link :href="projectUrl(firstIncompleteProject)" class="ui-btn ui-btn-tonal ui-btn-sm shrink-0">
        <span>Buka Proyek Prioritas</span>
        <ChevronRight class="w-4 h-4" />
      </Link>
    </div>

    <!-- 4 DISTINCT KPI CARDS (ZERO DUPLICATE PANELS, ZERO ACCOUNT COUNTS) -->
    <div class="mb-5 grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
      <KpiCard
        title="Proyek SPJ Lunas"
        :value="summary.totalProjects"
        :unavailable="!loaded"
        unit="proyek"
        subtitle="Antrean proyek siap SPJ"
        :icon-component="FileCheck2"
        icon-variant="blue"
      />
      <KpiCard
        title="Total Nilai Kontrak SPJ"
        :value="summary.totalContractValue"
        :unavailable="!loaded"
        :is-currency="true"
        subtitle="Akumulasi nilai proyek lunas"
        :icon-component="Wallet"
        icon-variant="slate"
      />
      <KpiCard
        title="Menunggu Dokumentasi"
        :value="summary.waitingDocumentationCount"
        :unavailable="!loaded"
        unit="proyek"
        :subtitle="summary.waitingDocumentationCount > 0 ? 'Kurang lampiran foto (No. 15)' : 'Semua dokumentasi lengkap'"
        :icon-component="Camera"
        icon-variant="amber"
      />
      <KpiCard
        title="SPJ Lengkap (15/15)"
        :value="summary.completeCount"
        :unavailable="!loaded"
        unit="proyek"
        subtitle="Siap unduh buku gabungan"
        :icon-component="FolderCheck"
        icon-variant="green"
      />
    </div>

    <p v-if="error" role="alert" class="mb-4 flex flex-wrap items-center gap-3 text-sm text-rose-700">
      <span>{{ error }}</span>
      <button type="button" class="ui-btn ui-btn-secondary ui-btn-sm" @click="loadProjects">Coba lagi</button>
    </p>
    <p v-else-if="!loaded" role="status" class="mb-4 text-sm text-slate-600">Memuat proyek SPJ…</p>

    <div class="dashboard-workspace flex min-w-0 flex-col gap-5">
      <!-- UNIFIED SPJ PROJECT TABLE -->
      <section aria-label="Daftar Proyek dan Kelengkapan SPJ" class="ui-panel min-w-0 rounded-xl border border-slate-200 bg-white p-5">
        <div class="flex flex-col gap-3 border-b border-slate-100 pb-4 mb-4 sm:flex-row sm:items-center sm:justify-between">
          <div>
            <h2 class="text-base font-semibold text-slate-900">Daftar Proyek & Kelengkapan SPJ</h2>
            <p class="mt-0.5 text-xs text-slate-500">Ringkasan terpadu progres penerbitan dan kesiapan berkas per proyek</p>
          </div>

          <div role="group" aria-label="Filter status proyek SPJ" class="inline-flex flex-wrap gap-2">
            <button
              v-for="tab in filterTabs"
              :key="tab.key"
              type="button"
              :aria-pressed="activeFilter === tab.key"
              @click="activeFilter = tab.key"
              :class="['ui-tab', { 'ui-tab-active': activeFilter === tab.key }]"
            >
              <span>{{ tab.label }}</span>
              <span class="ui-count">{{ tab.count }}</span>
            </button>
          </div>
        </div>

        <div class="overflow-x-auto xl:max-h-[26rem]">
          <table class="ui-table-wide ui-table w-full text-left text-[13px] border-collapse">
            <thead>
              <tr class="bg-slate-50/70 border-b border-slate-200 text-slate-600 font-semibold uppercase text-xs tracking-wider">
                <th scope="col" class="py-2.5 px-4 whitespace-nowrap">Proyek</th>
                <th scope="col" class="py-2.5 px-4">Instansi / Sekolah</th>
                <th scope="col" class="py-2.5 px-4 text-right whitespace-nowrap">Nilai Proyek</th>
                <th scope="col" class="py-2.5 px-4 w-52">Progres Berkas</th>
                <th scope="col" class="py-2.5 px-4 whitespace-nowrap">Status Kelengkapan</th>
                <th scope="col" class="py-2.5 px-4 text-right whitespace-nowrap">Aksi</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
              <tr v-for="project in filteredProjects" :key="project.project_id" class="hover:bg-slate-50/60 transition-colors">
                <td class="py-3 px-4">
                  <span class="block font-mono text-xs font-semibold text-slate-900">{{ project.project_id }}</span>
                  <span class="block text-xs text-slate-600 mt-0.5">{{ project.project_name || '—' }}</span>
                </td>
                <td class="py-3 px-4">
                  <div class="font-semibold text-slate-900 leading-snug">{{ project.customer_name || '—' }}</div>
                  <div class="text-xs text-slate-500 mt-0.5">
                    {{ project.funding_source || 'BOP' }}{{ project.fiscal_year ? ` · TA ${project.fiscal_year}` : '' }}
                  </div>
                </td>
                <td class="py-3 px-4 text-right font-semibold text-slate-900 tabular-nums whitespace-nowrap">
                  {{ project.contractValue > 0 ? formatRupiah(project.contractValue) : '—' }}
                </td>
                <td class="py-3 px-4">
                  <div class="flex items-center justify-between text-xs font-medium text-slate-700 mb-1">
                    <span>{{ project.issuedCount }} / {{ project.totalDocs }} terbit</span>
                    <span class="tabular-nums text-slate-500">{{ project.progressPercent }}%</span>
                  </div>
                  <progress
                    :aria-label="`Progres dokumen ${project.project_id}`"
                    :value="project.progressPercent"
                    max="100"
                    class="h-2 w-full accent-alpharo-600"
                  ></progress>
                </td>
                <td class="py-3 px-4 whitespace-nowrap">
                  <span
                    :class="[
                      'inline-flex items-center gap-1.5 rounded-md border px-2 py-0.5 text-xs font-semibold bg-white',
                      project.statusKey === 'complete'
                        ? 'border-slate-200 text-green-700'
                        : project.statusKey === 'waiting_photo'
                          ? 'border-slate-200 text-amber-700'
                          : 'border-slate-200 text-alpharo-700'
                    ]"
                  >
                    <CheckCircle2 v-if="project.statusKey === 'complete'" class="h-3.5 w-3.5 shrink-0" />
                    <Camera v-else-if="project.statusKey === 'waiting_photo'" class="h-3.5 w-3.5 shrink-0" />
                    <Sparkles v-else class="h-3.5 w-3.5 shrink-0" />
                    <span>{{ project.statusLabel }}</span>
                  </span>
                </td>
                <td class="py-3 px-4 text-right whitespace-nowrap">
                  <Link
                    :href="projectUrl(project)"
                    class="ui-btn ui-btn-tonal ui-btn-sm"
                    :aria-label="`Proses dokumen ${project.project_id}`"
                  >
                    <span>Kelola SPJ</span>
                  </Link>
                </td>
              </tr>
              <tr v-if="loaded && !filteredProjects.length">
                <td colspan="6" class="py-8 px-4 text-center text-sm text-slate-500">
                  {{ projects.length ? 'Tidak ada proyek pada kategori filter ini.' : 'Belum ada proyek lunas dalam antrean SPJ.' }}
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </section>

      <ActivityLogCard class="dashboard-activity" />
    </div>
  </AppLayout>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue';
import { Link } from '@inertiajs/vue3';
import {
  Camera,
  CheckCircle2,
  ChevronRight,
  FileCheck2,
  FolderCheck,
  Sparkles,
  Wallet,
} from 'lucide-vue-next';
import AppLayout from '../../components/layout/AppLayout.vue';
import KpiCard from '../../components/common/KpiCard.vue';
import ActivityLogCard from '../../components/common/ActivityLogCard.vue';
import spjService from '../../services/spjService';
import { store, storeActions } from '../../stores/mockData';
import { summarizeSpjProjectsForDashboard } from '../../utils/spjReportModel';

const projects = ref([]);
const loaded = ref(false);
const error = ref('');
const activeFilter = ref('all');

const projectUrl = (project) => `/administration/spj?project=${encodeURIComponent(project.project_id)}`;
const formatRupiah = (val) => `Rp ${Number(val || 0).toLocaleString('id-ID')}`;

const summary = computed(() => summarizeSpjProjectsForDashboard(projects.value));

const filterTabs = computed(() => [
  { key: 'all', label: 'Semua', count: summary.value.totalProjects },
  { key: 'incomplete', label: 'Perlu Dilengkapi', count: summary.value.incompleteCount },
  { key: 'complete', label: 'Lengkap 15/15', count: summary.value.completeCount },
]);

const filteredProjects = computed(() => {
  if (activeFilter.value === 'complete') {
    return summary.value.rows.filter((row) => row.statusKey === 'complete');
  }
  if (activeFilter.value === 'incomplete') {
    return summary.value.rows.filter((row) => row.statusKey !== 'complete');
  }
  return summary.value.rows;
});

const firstIncompleteProject = computed(() => summary.value.rows.find((row) => row.statusKey !== 'complete') || null);

function syncSpjActivityLogs(projectList) {
  for (const project of projectList || []) {
    const docs = Array.isArray(project?.documents) ? project.documents : [];
    const issuedDocs = docs.filter((d) => (d.status === 'FINAL' && d.file_path) || (d.status === 'DOKUMEN_EKSTERNAL' && d.source_file_path));
    if (issuedDocs.length > 0) {
      const latestStamp = issuedDocs
        .map((d) => d.updated_at || project.updated_at)
        .filter(Boolean)
        .sort()
        .slice(-1)[0] || project.updated_at || new Date().toISOString();
      const id = `spj-progress-${project.project_id}-${issuedDocs.length}`;
      if (!store.activityLogs.some((log) => log.id === id)) {
        store.activityLogs.unshift({
          id,
          action: issuedDocs.length >= 15 ? 'SPJ Lengkap Terbit (15/15)' : `Penerbitan Berkas SPJ (${issuedDocs.length}/15)`,
          target: project.project_id,
          details: `${project.customer_name || 'Instansi'} — ${project.project_name || 'Proyek SPJ'}`,
          user: store.currentUser?.role === 'ADMINISTRASI' ? store.currentUser.name : 'Divisi Administrasi',
          role: 'ADMINISTRASI',
          timestamp: latestStamp,
        });
      }
    }
  }
}

async function loadProjects() {
  loaded.value = false;
  error.value = '';
  try {
    const [{ data }] = await Promise.all([
      spjService.getProjects(),
      storeActions.loadOrders().catch(() => {}),
    ]);
    projects.value = Array.isArray(data) ? data : [];
    syncSpjActivityLogs(projects.value);
    loaded.value = true;
  } catch {
    error.value = 'Daftar proyek SPJ belum dapat dimuat.';
  }
}

onMounted(loadProjects);
</script>
