<template>
  <AppLayout>
    <!-- TOP HEADER (Only on list view) -->
    <template #header v-if="currentView === 'list'">
      <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
          <h1 class="text-2xl font-semibold text-slate-900 tracking-tight">Dokumen SPJ (Surat Pertanggungjawaban)</h1>
          <p class="text-sm text-slate-500">
            Susun dokumen proyek yang sudah lunas dan periksa kelengkapan berkas sebelum pengiriman.
          </p>
        </div>

        <div class="flex flex-wrap items-center gap-2.5">
          <button
            type="button"
            class="ui-btn ui-btn-secondary ui-btn-sm"
            @click="openProjectDataView"
            :disabled="Boolean(bundleDownloadingFormat) || !activeProject || isLoadingProject || Boolean(projectLoadError) || isBulkGenerating || Boolean(isGeneratingKey)"
          >
            <FolderKanban class="w-4 h-4 text-alpharo-600" />
            <span>Data Project</span>
          </button>

          <button
            type="button"
            :disabled="Boolean(bundleDownloadingFormat) || !selectedDocKeys.length || isLoadingProject || Boolean(projectLoadError) || isBulkGenerating || Boolean(isGeneratingKey)"
            class="ui-btn ui-btn-generate"
            @click="handleBulkGenerate"
          >
            <RotateCcw v-if="isBulkGenerating" class="w-4 h-4 animate-spin" />
            <Layers v-else class="w-4 h-4" />
            <span>{{ isBulkGenerating ? 'Memproses Dokumen...' : `Generate Terpilih (${selectedDocKeys.length})` }}</span>
          </button>

          <button
            type="button"
            class="ui-btn ui-btn-word"
            :disabled="!canDownloadBundle"
            @click="handleDownloadBundle('docx')"
          >
            <RotateCcw v-if="bundleDownloadingFormat === 'docx'" class="w-4 h-4 animate-spin" />
            <FileText v-else class="w-4 h-4" />
            <span>{{ bundleDownloadingFormat === 'docx' ? 'Menyusun Word...' : 'Unduh SPJ Gabungan (Word)' }}</span>
          </button>

          <button
            type="button"
            class="ui-btn ui-btn-pdf"
            :disabled="!canDownloadBundle"
            @click="handleDownloadBundle('pdf')"
          >
            <RotateCcw v-if="bundleDownloadingFormat === 'pdf'" class="w-4 h-4 animate-spin" />
            <FileDown v-else class="w-4 h-4" />
            <span>{{ bundleDownloadingFormat === 'pdf' ? 'Menyusun PDF...' : 'Unduh SPJ Gabungan (PDF)' }}</span>
          </button>
        </div>
      </div>
    </template>

    <!-- VIEW 1: DAFTAR 15 DOKUMEN SPJ -->
    <div v-if="currentView === 'list'">
      <div class="mb-5 space-y-4">
        <div class="ui-panel bg-white rounded-xl border border-slate-200 p-4 sm:p-5 shadow-2xs">
          <div class="grid grid-cols-1 lg:grid-cols-12 gap-4 items-center">
            <div class="lg:col-span-5">
              <label for="spj-active-project" class="block text-[13px] font-semibold text-slate-700 mb-1.5">
                Pilih Proyek dengan Pembayaran Lunas
              </label>
              <div class="relative">
                <select
                  id="spj-active-project"
                  v-model="selectedProjectId"
                  :disabled="isBulkGenerating || Boolean(isGeneratingKey) || Boolean(bundleDownloadingFormat) || !projectsList.length"
                  class="w-full pl-3 pr-10 py-2.5 text-[13px] sm:text-sm font-semibold text-slate-900 bg-slate-50 border border-slate-300 rounded-lg focus:ring-2 focus:ring-alpharo-400 focus:border-alpharo-400"
                  @change="handleProjectChange"
                >
                  <option v-for="proj in projectsList" :key="proj.project_id" :value="proj.project_id">
                    {{ proj.project_id }} — {{ proj.project_name }} ({{ proj.customer_name }})
                  </option>
                </select>
              </div>
            </div>

            <div v-if="activeProject" class="lg:col-span-7 grid min-w-0 grid-cols-2 gap-3 text-xs sm:grid-cols-4 lg:border-l lg:border-slate-100 lg:pl-4">
              <div>
                <p class="text-slate-600 text-[13px] font-medium">Customer</p>
                <p class="font-semibold text-slate-800 truncate" :title="activeProject?.customer_name">
                  {{ activeProject?.customer_name || '-' }}
                </p>
              </div>
              <div>
                <p class="text-slate-600 text-[13px] font-medium">Marketing</p>
                <p class="font-semibold text-slate-800 truncate">
                  {{ activeProject?.marketing_name || '-' }}
                </p>
              </div>
              <div>
                <p class="text-slate-600 text-[13px] font-medium">Nilai Project / Pagu</p>
                <p class="font-semibold text-slate-900 tabular-nums truncate">
                  {{ (activeProject.project_value ?? activeProject.budget_ceiling) == null ? '—' : formatRupiah(activeProject.project_value ?? activeProject.budget_ceiling) }}
                </p>
              </div>
              <div>
                <p class="text-slate-600 text-[13px] font-medium">Sumber Dana</p>
                <p class="font-semibold text-slate-800">
                  {{ activeProject?.funding_source || '-' }} {{ activeProject?.fiscal_year ? `(${activeProject.fiscal_year})` : '' }}
                </p>
              </div>
            </div>
          </div>
        </div>

        <p v-if="isLoadingProject" role="status" class="text-sm text-slate-600">Memuat data proyek SPJ…</p>
        <div v-else-if="projectLoadError" role="alert" class="flex flex-wrap items-center gap-3 text-sm text-rose-700">
          <span>{{ projectLoadError }}</span>
          <button type="button" class="ui-btn ui-btn-secondary ui-btn-sm" @click="selectedProjectId ? loadProjectData(selectedProjectId) : loadProjectList()">Coba lagi</button>
        </div>
        <p v-else-if="!projectsList.length" class="text-sm text-slate-600">Belum ada proyek dengan pembayaran lunas untuk penyusunan SPJ.</p>

        <!-- METRICS STRIP -->
        <div v-if="activeProject && !projectLoadError" class="grid grid-cols-2 xl:grid-cols-4 gap-3">
          <div class="ui-panel bg-white p-3.5 rounded-xl border border-slate-200 flex items-start justify-between gap-2.5 shadow-2xs min-w-0">
            <div class="min-w-0 flex-1">
              <p class="text-[13px] text-slate-600 font-medium">Total Dokumen</p>
              <p class="text-sm sm:text-base font-semibold text-slate-900 mt-0.5">{{ documentItems.length }} Dokumen</p>
            </div>
            <ClipboardCheck class="w-4 h-4 text-alpharo-600 shrink-0 mt-0.5" />
          </div>

          <div class="ui-panel bg-white p-3.5 rounded-xl border border-slate-200 flex items-start justify-between gap-2.5 shadow-2xs min-w-0">
            <div class="min-w-0 flex-1">
              <p class="text-[13px] text-slate-600 font-medium">Siap Dibuat</p>
              <p class="text-sm sm:text-base font-semibold text-slate-900 mt-0.5">{{ readyCount }} Dokumen</p>
            </div>
            <CheckCircle2 class="w-4 h-4 text-green-600 shrink-0 mt-0.5" />
          </div>

          <div class="ui-panel bg-white p-3.5 rounded-xl border border-slate-200 flex items-start justify-between gap-2.5 shadow-2xs min-w-0">
            <div class="min-w-0 flex-1">
              <p class="text-[13px] text-slate-600 font-medium">Sudah Terbit (Final)</p>
              <p class="text-sm sm:text-base font-semibold text-slate-900 mt-0.5">{{ completedCount }} Dokumen</p>
            </div>
            <FileCheck2 class="w-4 h-4 text-alpharo-600 shrink-0 mt-0.5" />
          </div>

          <div class="ui-panel bg-white p-3.5 rounded-xl border border-slate-200 flex items-start justify-between gap-2.5 shadow-2xs min-w-0">
            <div class="min-w-0 flex-1">
              <p class="text-[13px] text-slate-600 font-medium">Status Keuangan</p>
              <p
                class="font-semibold text-slate-900 leading-tight mt-0.5 text-[13px] sm:text-sm"
                :title="formatFinanceStatusFull(activeProject?.finance_status)"
              >
                {{ formatFinanceStatus(activeProject?.finance_status) }}
              </p>
            </div>
            <CreditCard class="w-4 h-4 text-slate-500 shrink-0 mt-0.5" />
          </div>
        </div>

        <!-- PANEL REALISASI & VERIFIKASI AKHIR SPJ: BARANG + DOKUMEN (POIN 5) -->
        <section
          v-if="activeProject && !projectLoadError && spjReadiness?.realization"
          data-testid="spj-realization-panel"
          aria-label="Realisasi Penerimaan Barang dan Verifikasi Dokumen SPJ"
          class="ui-panel bg-white rounded-xl border border-slate-200 p-4 sm:p-5 shadow-2xs space-y-4"
        >
          <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 pb-3 border-b border-slate-100">
            <div>
              <h2 class="text-sm font-semibold text-slate-900">Verifikasi Realisasi SPJ: Penerimaan Barang &amp; Dokumen</h2>
              <p class="text-xs text-slate-500 mt-0.5">
                Proyek SPJ dinyatakan selesai setelah seluruh barang diterima pemesan dan berkas SPJ lengkap telah diserahkan/diterima instansi.
              </p>
            </div>
            <StatusBadge
              :status="spjReadiness.realization.is_verified_complete
                ? 'Dokumen & Barang Terverifikasi'
                : spjReadiness.realization.documents.delivery_status_label"
            />
          </div>

          <div class="grid grid-cols-1 md:grid-cols-3 gap-4 md:divide-x md:divide-slate-200 text-xs">
            <div class="space-y-1">
              <span class="font-semibold text-slate-700 block">1. Berkas SPJ Pra-Kirim</span>
              <p class="font-semibold" :class="spjReadiness.realization.documents.pre_dispatch_ready ? 'text-green-700' : 'text-amber-700'">
                {{ spjReadiness.realization.documents.pre_dispatch_ready ? 'Lengkap (Siap Pengiriman Gudang)' : 'Menunggu Kelengkapan Pra-Kirim' }}
              </p>
              <p class="text-slate-500 leading-relaxed">
                SPK / Surat Pesanan, Faktur, Kuitansi, dan Surat Jalan untuk keberangkatan armada.
              </p>
            </div>

            <div class="md:pl-4 space-y-1">
              <span class="font-semibold text-slate-700 block">2. Status Penerimaan Barang</span>
              <p class="font-semibold tabular-nums" :class="spjReadiness.realization.goods.is_received_complete ? 'text-green-700' : 'text-amber-700'">
                {{ spjReadiness.realization.goods.status_label }}
              </p>
              <p class="text-slate-500 leading-relaxed tabular-nums">
                Terkirim {{ spjReadiness.realization.goods.shipped_qty }}/{{ spjReadiness.realization.goods.ordered_qty }} unit
                · Diterima {{ spjReadiness.realization.goods.received_qty }}/{{ spjReadiness.realization.goods.ordered_qty }} unit
                <template v-if="spjReadiness.realization.goods.last_received_by">
                  (oleh {{ spjReadiness.realization.goods.last_received_by }})
                </template>
              </p>
            </div>

            <div class="md:pl-4 space-y-1">
              <span class="font-semibold text-slate-700 block">3. Status Penerimaan Dokumen SPJ</span>
              <p class="font-semibold" :class="spjReadiness.realization.is_verified_complete ? 'text-green-700' : 'text-slate-900'">
                {{ spjReadiness.realization.documents.delivery_status_label }}
              </p>
              <p v-if="spjReadiness.realization.documents.missing_post_delivery_docs?.length" class="text-slate-500 leading-relaxed">
                Berkas serah terima belum terbit: {{ spjReadiness.realization.documents.missing_post_delivery_docs.join(', ') }}.
              </p>
              <p v-else-if="spjReadiness.realization.is_verified_complete" class="text-green-700 leading-relaxed">
                Diterima oleh <strong>{{ spjReadiness.realization.documents.received_by }}</strong>
                <template v-if="spjReadiness.realization.documents.verified_by_name">
                  · Diverifikasi {{ spjReadiness.realization.documents.verified_by_name }}
                </template>
              </p>
              <p v-else class="text-slate-500 leading-relaxed">
                Seluruh {{ spjReadiness.realization.documents.total_post_delivery_count }} dokumen serah terima pasca-kirim sudah siap.
              </p>
            </div>
          </div>

          <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 pt-3 border-t border-slate-100 text-xs">
            <p class="text-slate-600">
              <template v-if="spjReadiness.realization.is_verified_complete">
                Realisasi proyek SPJ selesai: seluruh barang dan berkas dokumen SPJ telah terverifikasi diterima lengkap.
              </template>
              <template v-else-if="!spjReadiness.realization.can_handover_documents">
                Terbitkan berkas SPJ pra-kirim dan pasca-kirim (Hasil Pemeriksaan, BAST Sekolah, BAST Perusahaan, Bukti Foto) untuk menyerahkan &amp; memverifikasi SPJ.
              </template>
              <template v-else-if="!spjReadiness.realization.goods.is_received_complete">
                Dokumen SPJ siap diserahkan. Verifikasi selesai akhir akan aktif otomatis setelah seluruh barang dikonfirmasi diterima oleh pemesan.
              </template>
              <template v-else>
                Barang telah diterima lengkap dan seluruh dokumen SPJ siap. Silakan catat verifikasi penerimaan dokumen SPJ.
              </template>
            </p>

            <div v-if="!spjReadiness.realization.is_verified_complete" class="flex flex-wrap items-center gap-2 shrink-0">
              <button
                v-if="spjReadiness.realization.documents.delivery_status === 'BELUM_DISERAHKAN'"
                type="button"
                class="ui-btn ui-btn-secondary ui-btn-sm"
                :disabled="!spjReadiness.realization.can_handover_documents || isVerifyingRealization"
                @click="handleRecordHandover"
              >
                <Send class="w-3.5 h-3.5" />
                <span>Catat Dokumen Diserahkan</span>
              </button>
              <button
                type="button"
                class="ui-btn ui-btn-primary ui-btn-sm"
                :disabled="!spjReadiness.realization.can_verify_complete || isVerifyingRealization"
                @click="openVerifyRealizationModal"
              >
                <CheckCircle2 class="w-3.5 h-3.5" />
                <span>Verifikasi Barang &amp; Dokumen Diterima</span>
              </button>
            </div>
          </div>
        </section>
      </div>

      <!-- SPJ CHECKLIST -->
      <section v-if="activeProject && !projectLoadError" aria-label="Dokumen SPJ" class="ui-panel min-w-0 rounded-xl border border-slate-200 bg-white p-4 shadow-2xs sm:p-6">
        <div class="flex min-w-0 flex-col gap-3 border-b border-slate-200 pb-4 lg:flex-row lg:items-center lg:justify-between">
          <label class="inline-flex min-w-0 cursor-pointer items-start gap-2 text-[13px] font-semibold leading-relaxed text-slate-700">
            <input
              type="checkbox"
              :disabled="isBulkGenerating || !selectableDocuments.length"
              :checked="isAllSelected"
              :indeterminate.prop="isIndeterminate"
              @change="toggleSelectAll"
              class="mt-0.5 h-4 w-4 shrink-0 cursor-pointer rounded-lg border-slate-300 text-alpharo-600 focus:ring-alpharo-400"
            />
            <span>Pilih Semua Dokumen Siap ({{ selectedDocKeys.length }}/{{ selectableDocuments.length }})</span>
          </label>
          <div aria-label="Keterangan status dokumen" class="flex min-w-0 flex-wrap items-center gap-x-4 gap-y-2 text-xs text-slate-600">
            <span class="inline-flex items-center gap-1.5"><span class="h-1.5 w-1.5 shrink-0 rounded-full bg-green-600"></span>Siap Dibuat</span>
            <span class="inline-flex items-center gap-1.5"><span class="h-1.5 w-1.5 shrink-0 rounded-full bg-slate-400"></span>Isi Manual (Dokumentasi)</span>
            <span class="inline-flex items-center gap-1.5"><span class="h-1.5 w-1.5 shrink-0 rounded-full bg-alpharo-600"></span>Sudah Digenerate</span>
          </div>
        </div>

        <p v-if="!documentItems.length" class="py-4 text-sm text-slate-600">Belum ada dokumen pada proyek ini.</p>
        <ol v-else class="min-w-0 divide-y divide-slate-200">
          <li
            v-for="item in documentItems"
            :key="item.doc_key"
            :data-doc-key="item.doc_key"
            :aria-label="item.doc_name"
            :class="[
              'grid min-w-0 gap-3 py-4 transition-colors sm:gap-4 xl:grid-cols-[minmax(0,1fr)_auto] xl:items-start',
              selectedDocKeys.includes(item.doc_key) ? 'bg-alpharo-50/60' : 'hover:bg-slate-50/70'
            ]"
          >
            <div class="grid min-w-0 grid-cols-[1rem_1.25rem_minmax(0,1fr)] items-start gap-x-3">
              <input
                type="checkbox"
                :disabled="isBulkGenerating || !item.is_data_complete"
                :value="item.doc_key"
                v-model="selectedDocKeys"
                :aria-label="'Pilih dokumen ' + item.doc_name"
                class="mt-1 h-4 w-4 shrink-0 cursor-pointer rounded-lg border-slate-300 text-alpharo-600 focus:ring-alpharo-400"
              />
              <span class="pt-0.5 text-center font-mono text-xs leading-relaxed text-slate-500">{{ item.doc_order }}</span>
              <div class="flex min-w-0 items-start gap-2">
                <component :is="item.iconComponent" class="mt-0.5 h-4 w-4 shrink-0 text-slate-500" />
                <div class="min-w-0">
                  <div class="flex min-w-0 flex-wrap items-baseline gap-x-2 gap-y-1">
                    <h3 class="min-w-0 wrap-anywhere text-sm font-semibold leading-relaxed text-slate-900">{{ item.doc_name }}</h3>
                    <span class="text-xs leading-relaxed text-slate-500">{{ item.doc_key === 'bukti_foto' ? 'Lampiran dokumentasi' : item.supportsUpload ? 'Template / Upload' : 'Template' }}</span>
                  </div>
                  <div class="mt-1 flex min-w-0 flex-wrap gap-x-3 gap-y-1 text-xs leading-relaxed text-slate-500">
                    <span v-if="item.doc_number" class="min-w-0 wrap-anywhere font-mono">No: {{ item.doc_number }}</span>
                    <span v-if="item.doc_date">Tgl: {{ item.doc_date }}</span>
                    <span v-if="!item.doc_number && !item.doc_date" class="min-w-0 wrap-anywhere">{{ item.defaultDescription }}</span>
                  </div>
                  <div class="mt-2 flex min-w-0 flex-wrap items-start gap-x-4 gap-y-1.5 text-xs leading-relaxed">
                    <span v-if="item.hasGeneratedFile" class="font-medium text-alpharo-700">Sudah Digenerate</span>
                    <span v-else-if="item.status === 'DOKUMEN_EKSTERNAL' && item.source_file_path" class="font-medium text-alpharo-700">Berkas eksternal tersimpan</span>
                    <span v-else-if="item.is_data_complete" class="inline-flex items-center gap-1.5 font-medium text-green-700">
                      <CheckCircle2 class="h-3.5 w-3.5 shrink-0" />Siap Dibuat
                    </span>
                    <span v-else-if="item.doc_key === 'bukti_foto'" class="inline-flex items-center gap-1.5 font-medium text-slate-600">
                      <Camera class="h-3.5 w-3.5 shrink-0" />Isi Manual Dokumentasi
                    </span>
                    <span v-else class="text-slate-600">{{ item.missing_requirements?.join(' · ') || 'Data transaksi perlu diperiksa.' }}</span>
                  </div>
                </div>
              </div>
            </div>

            <div role="group" :aria-label="'Aksi ' + item.doc_name" class="grid min-w-0 grid-cols-2 gap-2 sm:flex sm:flex-wrap sm:items-center xl:justify-end">
              <button type="button" class="ui-btn ui-btn-secondary ui-btn-sm" :disabled="Boolean(bundleDownloadingFormat)" @click="openDocumentForm(item)">
                <Eye class="h-3.5 w-3.5 shrink-0" /><span>Buka Form</span>
              </button>
              <button type="button" :disabled="Boolean(bundleDownloadingFormat) || Boolean(isGeneratingKey) || isBulkGenerating || (!item.hasGeneratedFile && !item.is_data_complete)" :class="['ui-btn ui-btn-sm', item.hasGeneratedFile ? 'ui-btn-word' : 'ui-btn-generate']" @click="handleSingleGenerate(item)">
                <RotateCcw v-if="isGeneratingKey === item.doc_key" class="h-3.5 w-3.5 shrink-0 animate-spin" /><FileText v-else-if="item.hasGeneratedFile" class="h-3.5 w-3.5 shrink-0" /><Layers v-else class="h-3.5 w-3.5 shrink-0" />
                <span>{{ item.hasGeneratedFile ? 'Unduh Word' : 'Generate' }}</span>
              </button>
              <button v-if="item.supportsUpload" type="button" class="ui-btn ui-btn-secondary ui-btn-sm" :disabled="Boolean(bundleDownloadingFormat)" @click="openUploadExternalModal(item)" title="Unggah berkas eksternal atau bukti foto">
                <Upload class="h-3.5 w-3.5 shrink-0" /><span>Upload</span>
              </button>
              <button v-if="item.source_file_path" type="button" class="ui-btn ui-btn-secondary ui-btn-sm" @click="downloadWithFeedback(item.doc_key, 'original')">Berkas Upload</button>
              <button type="button" :class="['ui-btn ui-btn-pdf ui-btn-sm', { 'col-span-2 sm:col-span-1': !item.supportsUpload }]" :disabled="Boolean(bundleDownloadingFormat) || Boolean(isGeneratingKey) || isBulkGenerating || (!item.hasGeneratedFile && !item.is_data_complete)" :title="item.hasGeneratedFile ? 'Pratinjau PDF tersimpan' : 'Buat dokumen dan tampilkan PDF'" @click="openPdfPreview(item)">
                <Printer class="h-3.5 w-3.5 shrink-0" /><span>PDF / Cetak</span>
              </button>
            </div>
          </li>
        </ol>
      </section>
    </div>

    <!-- DOCUMENTS 1..6: PLANNING & PROCUREMENT -->
    <SpjPlanningProcurementForms
      v-else-if="['edit_cover_project', 'edit_perencanaan', 'edit_hps', 'edit_spph', 'edit_penawaran', 'edit_nego'].includes(currentView)"
      :view="currentView"
      :context="reportContext"
      :linked-order="linkedOrder"
      :busy="formBusy"
      :project-items="normalizedProjectItems"
      :cover-form="coverProjectForm"
      :perencanaan-form="perencanaanForm"
      :hps-form="hpsForm"
      :spph-form="spphForm"
      :penawaran-form="penawaranForm"
      :nego-form="negoForm"
      @back="goBackToList"
      @edit-project="openProjectDataView"
      @save="saveByDocKey"
      @generate="handleSaveAndGenerate"
      @add-perencanaan-item="addPerencanaanItem"
      @remove-perencanaan-item="removePerencanaanItem"
      @add-hps-item="addHpsItem"
      @remove-hps-item="removeHpsItem"
      @add-spph-item="addSpphItem"
      @remove-spph-item="removeSpphItem"
    />

    <!-- DOCUMENTS 7..11: CONTRACT, INSPECTION, & DEDICATED BAST SEKOLAH / BAST PERUSAHAAN -->
    <SpjContractHandoverForms
      v-else-if="['edit_permintaan_penawaran', 'edit_spk', 'edit_hasil_pemeriksaan', 'edit_bast_sekolah', 'edit_bast_company'].includes(currentView)"
      :view="currentView"
      :context="reportContext"
      :busy="formBusy"
      :handover-date-hint="handoverDateHint"
      :project-items="normalizedProjectItems"
      :surat-pesanan-form="suratPesananForm"
      :spk-form="spkForm"
      :hasil-pemeriksaan-form="hasilPemeriksaanForm"
      :bast-sekolah-form="bastSekolahForm"
      :bast-company-form="bastCompanyForm"
      @back="goBackToList"
      @edit-project="openProjectDataView"
      @save="saveByDocKey"
      @generate="handleSaveAndGenerate"
    />

    <!-- DOCUMENTS 12..15: DELIVERY, BILLING, RECEIPT, & DOCUMENTATION -->
    <SpjBillingDocumentationForms
      v-else-if="['edit_surat_jalan', 'edit_faktur', 'edit_kuitansi', 'riwayat_kuitansi', 'bukti_foto'].includes(currentView)"
      :view="currentView"
      :context="reportContext"
      :active-project="activeProject"
      :linked-order="linkedOrder"
      :busy="formBusy"
      :has-documentation="hasDocumentation"
      :kuitansi-terbilang="kuitansiTerbilang"
      :finance-status-label="formatFinanceStatusFull(activeProject?.finance_status)"
      :saved-receipt="savedReceipt"
      :surat-jalan-form="suratJalanForm"
      :faktur-form="fakturForm"
      :kuitansi-form="kuitansiForm"
      :bukti-foto-form="buktiFotoForm"
      :drivers="activeDrivers"
      @back="goBackToList"
      @save="saveByDocKey"
      @generate="handleSaveAndGenerate"
      @add-sj-item="addSuratJalanItem"
      @remove-sj-item="removeSuratJalanItem"
      @add-faktur-item="addFakturItemRow"
      @remove-faktur-item="removeFakturItemRow"
      @recalculate-faktur="recalculateFaktur"
      @open-receipt-history="currentView = 'riwayat_kuitansi'"
      @open-receipt-form="currentView = 'edit_kuitansi'"
      @set-photo="setDocumentationPhoto"
      @reset-photo="resetDocumentationPhoto"
    />

    <!-- VIEW: DATA PROJECT -->
    <div v-else-if="currentView === 'data_project'" class="space-y-5">
      <div class="flex flex-wrap items-center justify-between gap-3 pb-3 border-b border-slate-200">
        <div class="flex items-center gap-2">
          <FolderKanban class="w-6 h-6 text-alpharo-600" />
          <div>
            <h1 class="text-xl font-semibold text-slate-900">Data Project</h1>
            <p class="text-[13px] text-slate-500">Administrasi memiliki hak penuh mengedit data proyek, anggaran, penanggung jawab, logistik, dan daftar barang.</p>
          </div>
        </div>
        <button type="button" class="ui-btn ui-btn-secondary ui-btn-sm" @click="goBackToList">
          <ArrowLeft class="w-3.5 h-3.5" /><span>Kembali</span>
        </button>
      </div>

      <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-5 text-xs">
        <div class="ui-panel bg-white rounded-xl border border-slate-200 shadow-2xs p-4 space-y-3">
          <p class="font-semibold text-sm text-slate-800 flex items-center gap-1.5">
            <Info class="w-4 h-4 text-alpharo-600" />
            <span>1. Identitas Project</span>
          </p>
          <div>
            <label for="spj-data-project-id-project" class="block text-slate-600 mb-1">ID Project</label>
            <input id="spj-data-project-id-project" type="text" readonly :value="projectForm?.project_id" class="w-full px-3 py-2 bg-slate-100 border border-slate-300 rounded-lg font-semibold text-slate-600" />
          </div>
          <div>
            <label for="spj-projectform-project-name" class="block text-slate-600 mb-1">Nama Project *</label>
            <input id="spj-projectform-project-name" type="text" v-model="projectForm.project_name" class="w-full px-3 py-2 bg-white border border-slate-300 rounded-lg font-semibold text-slate-900 focus:ring-2 focus:ring-alpharo-400" />
          </div>
          <div>
            <label for="spj-project-customer" class="block text-slate-600 mb-1">Customer / Klien Sekolah *</label>
            <input id="spj-project-customer" type="text" :readonly="linkedOrder" v-model="projectForm.customer_name" @change="changeProjectCustomer" class="w-full px-3 py-2 bg-white border border-slate-300 rounded-lg font-semibold text-slate-900 focus:ring-2 focus:ring-alpharo-400" />
          </div>
          <div>
            <label for="spj-projectform-marketing-name" class="block text-slate-600 mb-1">Petugas Marketing</label>
            <input id="spj-projectform-marketing-name" type="text" v-model="projectForm.marketing_name" class="w-full px-3 py-2 bg-white border border-slate-300 rounded-lg text-slate-800" />
          </div>
        </div>

        <div class="ui-panel bg-white rounded-xl border border-slate-200 shadow-2xs p-4 space-y-3">
          <p class="font-semibold text-sm text-slate-800 flex items-center gap-1.5">
            <Calculator class="w-4 h-4 text-alpharo-600" />
            <span>2. Pengadaan & Anggaran</span>
          </p>
          <div>
            <label for="spj-projectform-activity-name" class="block text-slate-600 mb-1">Nama Kegiatan Pengadaan</label>
            <input id="spj-projectform-activity-name" type="text" v-model="projectForm.activity_name" placeholder="Pelaksanaan Administrasi Kegiatan Sekolah" class="w-full px-3 py-2 bg-white border border-slate-300 rounded-lg text-slate-900" />
          </div>
          <div class="grid grid-cols-2 gap-2">
            <div>
              <label for="spj-projectform-activity-detail" class="block text-slate-600 mb-1">Rincian / Sub Kegiatan</label>
              <input id="spj-projectform-activity-detail" type="text" v-model="projectForm.activity_detail" placeholder="ADYWIYATA" class="w-full px-3 py-2 bg-white border border-slate-300 rounded-lg font-semibold text-slate-900" />
            </div>
            <div>
              <label for="spj-projectform-category" class="block text-slate-600 mb-1">Kategori Pengadaan</label>
              <input id="spj-projectform-category" type="text" :readonly="Boolean(linkedOrder)" v-model="projectForm.category" placeholder="Pengadaan Barang" :class="['w-full px-3 py-2 border rounded-lg', linkedOrder ? 'bg-slate-100 border-slate-200 text-slate-700 font-semibold cursor-not-allowed' : 'bg-white border-slate-300 text-slate-800']" />
            </div>
          </div>
          <div class="grid grid-cols-2 gap-2">
            <div>
              <label for="spj-projectform-funding-source" class="block text-slate-600 mb-1">Sumber Dana</label>
              <input id="spj-projectform-funding-source" type="text" v-model="projectForm.funding_source" class="w-full px-3 py-2 bg-white border border-slate-300 rounded-lg font-semibold" />
            </div>
            <div>
              <label for="spj-projectform-fiscal-year" class="block text-slate-600 mb-1">Tahun Anggaran</label>
              <input id="spj-projectform-fiscal-year" type="text" v-model="projectForm.fiscal_year" class="w-full px-3 py-2 bg-white border border-slate-300 rounded-lg font-semibold" />
            </div>
          </div>
          <div>
            <label for="spj-projectform-budget-ceiling" class="block text-slate-600 mb-1">Pagu Anggaran (Rp)</label>
            <input id="spj-projectform-budget-ceiling" type="number" v-model.number="projectForm.budget_ceiling" class="w-full px-3 py-2 bg-white border border-slate-300 rounded-lg font-semibold text-slate-900" />
          </div>
          <div>
            <label for="spj-projectform-account-code" class="block text-slate-600 mb-1">Kode Rekening Anggaran</label>
            <input id="spj-projectform-account-code" type="text" v-model="projectForm.account_code" placeholder="5.1.02.01.01.0024" class="w-full px-3 py-2 bg-white border border-slate-300 rounded-lg text-slate-700" />
          </div>
        </div>

        <div class="ui-panel bg-white rounded-xl border border-slate-200 shadow-2xs p-4 space-y-3">
          <p class="font-semibold text-sm text-slate-800 flex items-center gap-1.5">
            <Calendar class="w-4 h-4 text-alpharo-600" />
            <span>3. Nilai & Jadwal</span>
          </p>
          <div>
            <label for="spj-projectform-project-value" class="block text-slate-600 mb-1">Nilai Project Kontrak (Rp)</label>
            <input id="spj-projectform-project-value" type="number" v-model.number="projectForm.project_value" :readonly="linkedOrder" class="w-full px-3 py-2 bg-white border border-slate-300 rounded-lg font-semibold text-slate-900" />
          </div>
          <div>
            <label for="spj-projectform-invoice-value" class="block text-slate-600 mb-1">Nilai Invoice / Tagihan (Rp)</label>
            <input id="spj-projectform-invoice-value" type="number" v-model.number="projectForm.invoice_value" :readonly="linkedOrder" class="w-full px-3 py-2 bg-white border border-slate-300 rounded-lg font-semibold text-slate-900" />
          </div>
          <div class="grid grid-cols-2 gap-2">
            <div>
              <label for="spj-projectform-start-date" class="block text-slate-600 mb-1">Tgl Mulai</label>
              <input id="spj-projectform-start-date" type="date" v-model="projectForm.start_date" class="w-full px-3 py-2 bg-white border border-slate-300 rounded-lg text-[13px]" />
            </div>
            <div>
              <label for="spj-projectform-end-date" class="block text-slate-600 mb-1">Tgl Selesai</label>
              <input id="spj-projectform-end-date" type="date" v-model="projectForm.end_date" class="w-full px-3 py-2 bg-white border border-slate-300 rounded-lg text-[13px]" />
            </div>
          </div>
        </div>

        <div class="ui-panel bg-white rounded-xl border border-slate-200 shadow-2xs p-4 space-y-3">
          <p class="font-semibold text-sm text-slate-800 flex items-center gap-1.5">
            <GraduationCap class="w-4 h-4 text-alpharo-600" />
            <span>4. Penanggung Jawab Klien</span>
          </p>
          <div>
            <label for="spj-projectform-pic-name" class="block text-slate-600 mb-1">Nama Kepala Sekolah / PPK *</label>
            <input id="spj-projectform-pic-name" type="text" v-model="projectForm.pic_name" class="w-full px-3 py-2 bg-white border border-slate-300 rounded-lg font-semibold text-slate-900" />
          </div>
          <div>
            <label for="spj-projectform-pic-nip" class="block text-slate-600 mb-1">NIP Penanggung Jawab</label>
            <input id="spj-projectform-pic-nip" type="text" v-model="projectForm.pic_nip" class="w-full px-3 py-2 bg-white border border-slate-300 rounded-lg text-slate-800" />
          </div>
          <div>
            <label for="spj-projectform-pic-title" class="block text-slate-600 mb-1">Jabatan Resmi</label>
            <input id="spj-projectform-pic-title" type="text" v-model="projectForm.pic_title" placeholder="Kepala Sekolah" class="w-full px-3 py-2 bg-white border border-slate-300 rounded-lg text-slate-800" />
          </div>
          <div>
            <label for="spj-projectform-city-signature" class="block text-slate-600 mb-1">Kota Tempat Tanda Tangan</label>
            <input id="spj-projectform-city-signature" type="text" v-model="projectForm.city_signature" placeholder="Bogor" class="w-full px-3 py-2 bg-white border border-slate-300 rounded-lg text-slate-800" />
          </div>
        </div>

        <div class="ui-panel bg-white rounded-xl border border-slate-200 shadow-2xs p-4 space-y-3 lg:col-span-2">
          <p class="font-semibold text-sm text-slate-800 flex items-center gap-1.5">
            <Truck class="w-4 h-4 text-alpharo-600" />
            <span>5. Data Gudang & Keuangan</span>
          </p>
          <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <div>
              <label for="spj-projectform-warehouse-data-driver-name" class="block text-slate-600 mb-1">Nama Supir / Pengantar</label>
              <select
                id="spj-projectform-warehouse-data-driver-name"
                v-model="projectForm.warehouse_data.driver_name"
                :disabled="linkedOrder"
                class="w-full px-3 py-2 bg-white border border-slate-300 rounded-lg font-medium text-slate-900 disabled:bg-slate-50 disabled:text-slate-600"
              >
                <option value="">-- Pilih Driver --</option>
                <option v-for="opt in projectDriverOptions" :key="opt.value" :value="opt.value">
                  {{ opt.label }}
                </option>
              </select>
            </div>
            <div>
              <label for="spj-projectform-warehouse-status" class="block text-slate-600 mb-1">Status Pengiriman Gudang</label>
              <select id="spj-projectform-warehouse-status" v-model="projectForm.warehouse_status" :disabled="linkedOrder" class="w-full px-3 py-2 bg-white border border-slate-300 rounded-lg font-semibold text-slate-900">
                <option value="TERKIRIM">TERKIRIM (Lengkap Diterima)</option>
                <option value="DALAM_PERJALANAN">DALAM PERJALANAN</option>
                <option value="PROSES">DALAM PROSES PACKING</option>
                <option value="PENDING">PENDING DI GUDANG</option>
              </select>
            </div>
            <div>
              <label for="spj-projectform-finance-status" class="block text-slate-600 mb-1">Status Pembayaran Keuangan</label>
              <select id="spj-projectform-finance-status" v-model="projectForm.finance_status" :disabled="linkedOrder" class="w-full px-3 py-2 bg-white border border-slate-300 rounded-lg font-semibold text-alpharo-800">
                <option value="LUNAS">LUNAS</option>
                <option value="MENUNGGU_PEMBAYARAN">MENUNGGU PEMBAYARAN</option>
                <option value="BELUM_LUNAS">BELUM LUNAS</option>
                <option value="SEBAGIAN">DIBAYAR SEBAGIAN</option>
              </select>
            </div>
          </div>
        </div>
      </div>

      <section aria-label="Kop Surat Instansi" class="ui-panel space-y-4 rounded-xl border border-slate-200 bg-white p-4 text-xs sm:p-5">
        <div>
          <h2 class="text-sm font-semibold text-slate-800">Kop Surat Instansi</h2>
          <p class="mt-1 text-[13px] leading-relaxed text-slate-500">Mengikuti sekolah asal pesanan. Lengkapi sekali untuk dipakai pada seluruh dokumen yang diterbitkan sekolah dalam proyek ini.</p>
        </div>
        <div class="grid min-w-0 grid-cols-1 gap-4 md:grid-cols-2">
          <div v-for="field in letterheadFields" :key="field.key" :class="field.key === 'letterheadAddress' ? 'md:col-span-2' : ''">
            <label :for="'spj-kop-' + field.key" class="mb-1 block font-medium text-slate-600">{{ field.label }}</label>
            <textarea v-if="field.key === 'letterheadAddress'" :id="'spj-kop-' + field.key" v-model="projectForm.metadata.customer_profile[field.key]" rows="2" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-[13px] text-slate-900"></textarea>
            <input v-else :id="'spj-kop-' + field.key" v-model="projectForm.metadata.customer_profile[field.key]" type="text" :placeholder="field.placeholder || ''" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-[13px] text-slate-900" />
          </div>
        </div>
        <div class="flex flex-wrap items-center gap-3 border-t border-slate-100 pt-4">
          <img v-if="projectForm.metadata.customer_profile.logoDataUrl" :src="projectForm.metadata.customer_profile.logoDataUrl" alt="Logo instansi untuk kop surat" class="h-16 w-16 object-contain" />
          <div class="min-w-0">
            <label for="spj-kop-logo" class="mb-1 block font-medium text-slate-600">Logo Instansi / Daerah</label>
            <input id="spj-kop-logo" type="file" accept="image/png,image/jpeg" @change="setLetterheadLogo" class="w-full max-w-sm text-[13px] text-slate-600" />
            <p class="mt-1 text-[13px] text-slate-500">JPG/PNG, maksimal 1 MB. Gunakan logo resmi yang sesuai dengan instansi.</p>
          </div>
          <button v-if="projectForm.metadata.customer_profile.logoDataUrl" type="button" class="ui-btn ui-btn-danger-ghost ui-btn-sm" @click="projectForm.metadata.customer_profile.logoDataUrl = ''">Hapus Logo</button>
        </div>
      </section>

      <div class="ui-panel bg-white rounded-xl border border-slate-200 shadow-2xs p-4 sm:p-5 space-y-3 text-xs">
        <div class="space-y-1">
          <p class="font-semibold text-sm text-slate-800 flex items-center gap-1.5">
            <ClipboardCheck class="w-4 h-4 text-alpharo-600" />
            <span>Daftar Rincian Barang / Komponen Transaksi</span>
          </p>
          <p class="text-[13px] text-slate-600">{{ linkedOrder ? 'Rincian barang berasal dari pesanan terkait.' : 'Rincian barang digunakan pada dokumen SPJ proyek ini.' }}</p>
        </div>

        <SpjTaxItemsTable
          title="Rincian Barang Proyek"
          :items="projectForm.items"
          :editable="!linkedOrder"
          name-placeholder="Nama barang / spesifikasi"
          add-label="Tambah Barang"
          @add-row="addProjectItem"
          @remove-row="removeProjectItem"
        />
      </div>

      <div class="flex flex-wrap items-center justify-end gap-2.5 pt-3 border-t border-slate-200">
        <button type="button" class="ui-btn ui-btn-secondary ui-btn-sm" @click="goBackToList">Batal</button>
        <button type="button" :disabled="isSavingDoc" class="ui-btn ui-btn-primary" @click="saveProjectData">
          <CheckCircle2 class="w-4 h-4" />
          <span>{{ isSavingDoc ? 'Menyimpan...' : 'Simpan Data Project' }}</span>
        </button>
      </div>
    </div>

    <!-- Canonical server PDF preview -->
    <Modal v-model="showPdfModal" :title="`Pratinjau PDF: ${pdfDocItem?.doc_name || 'Dokumen SPJ'}`" size="xl">
      <p v-if="isPdfLoading" role="status" class="py-12 text-center text-sm text-slate-500">Menyiapkan PDF dari data dokumen...</p>
      <iframe v-else-if="pdfPreviewUrl" ref="pdfPreviewFrame" :src="pdfPreviewUrl" :title="`PDF ${pdfDocItem?.doc_name || 'Dokumen SPJ'}`" class="h-[65vh] w-full rounded-lg border border-slate-200"></iframe>
      <template #footer>
        <button type="button" class="ui-btn ui-btn-secondary ui-btn-sm" @click="showPdfModal = false">Tutup</button>
        <button type="button" :disabled="isPdfLoading || !pdfPreviewUrl" class="ui-btn ui-btn-secondary ui-btn-sm" @click="printDocument">Cetak</button>
        <button type="button" :disabled="isPdfLoading || !pdfPreviewUrl" class="ui-btn ui-btn-pdf" @click="downloadWithFeedback(pdfDocItem.doc_key, 'pdf')"><FileDown class="w-4 h-4" /><span>Unduh PDF</span></button>
      </template>
    </Modal>

    <!-- UPLOAD MODAL UNTUK BERKAS EKSTERNAL -->
    <Modal v-model="showUploadModal" :title="`Unggah Berkas Eksternal: ${uploadDocItem?.doc_name || ''}`" size="md">
      <div class="space-y-4 text-xs">
        <div>
          <label for="spj-external-number" class="block font-medium text-slate-700 mb-1">Nomor Dokumen (Opsional)</label>
          <input id="spj-external-number" type="text" v-model="uploadMeta.doc_number" class="w-full px-3 py-2 bg-slate-50 border border-slate-300 rounded-lg" />
        </div>
        <div>
          <label for="spj-external-file" class="block font-medium text-slate-700 mb-1">Pilih File (PDF, Word, JPG, PNG)</label>
          <input id="spj-external-file" type="file" @change="handleFileUploadChange" class="w-full text-[13px] text-slate-500" />
        </div>
      </div>
      <template #footer>
        <button type="button" class="ui-btn ui-btn-secondary ui-btn-sm" @click="showUploadModal = false">Batal</button>
        <button type="button" :disabled="!selectedUploadFile || isUploading" class="ui-btn ui-btn-primary" @click="submitUploadExternal">
          {{ isUploading ? 'Mengunggah...' : 'Unggah' }}
        </button>
      </template>
    </Modal>

    <!-- MODAL VERIFIKASI AKHIR REALISASI SPJ (BARANG & DOKUMEN DITERIMA) -->
    <Modal
      v-model="showVerifyRealizationModal"
      title="Verifikasi Penerimaan Barang & Dokumen SPJ"
      subtitle="Pastikan berkas fisik/digital SPJ lengkap telah diterima dan ditandatangani oleh pihak sekolah/instansi"
      size="md"
    >
      <form class="space-y-4 text-xs" @submit.prevent="submitVerifyRealization('verify_complete')">
        <div>
          <label for="spj-verify-receiver" class="block font-semibold text-slate-700 mb-1">
            Nama Penerima Berkas Dokumen SPJ di Instansi <span class="text-rose-600">*</span>
          </label>
          <input
            id="spj-verify-receiver"
            v-model="realizationForm.doc_received_by"
            type="text"
            required
            placeholder="Contoh: Drs. Hendra Kusuma (Kepala Sekolah / Bendahara)"
            class="w-full px-3 py-2 bg-white border border-slate-300 rounded-lg text-slate-900 font-semibold"
          />
        </div>
        <div>
          <label for="spj-verify-notes" class="block font-semibold text-slate-700 mb-1">
            Catatan Verifikasi &amp; Serah Terima (Opsional)
          </label>
          <textarea
            id="spj-verify-notes"
            v-model="realizationForm.doc_verification_notes"
            rows="2"
            placeholder="Contoh: Bundel 15 dokumen SPJ & BAST asli bertanda tangan telah diterima lengkap."
            class="w-full px-3 py-2 bg-white border border-slate-300 rounded-lg text-slate-800"
          ></textarea>
        </div>
        <div class="flex items-center justify-end gap-2 pt-2 border-t border-slate-100">
          <button type="button" class="ui-btn ui-btn-secondary ui-btn-sm" :disabled="isVerifyingRealization" @click="showVerifyRealizationModal = false">
            Batal
          </button>
          <button type="submit" class="ui-btn ui-btn-primary" :disabled="isVerifyingRealization || !realizationForm.doc_received_by.trim()">
            <CheckCircle2 class="w-4 h-4" />
            <span>{{ isVerifyingRealization ? 'Memverifikasi...' : 'Konfirmasi Verifikasi Selesai' }}</span>
          </button>
        </div>
      </form>
    </Modal>
  </AppLayout>
</template>

<script setup>
import { computed, onBeforeUnmount, onMounted, ref, shallowRef, watch } from 'vue';
import {
  ArrowLeft,
  Briefcase,
  Building,
  Calculator,
  Calendar,
  Camera,
  CheckCircle2,
  ClipboardCheck,
  CreditCard,
  Download,
  Eye,
  FileCheck2,
  FileDown,
  FileText,
  FolderKanban,
  GraduationCap,
  Inbox,
  Info,
  Layers,
  Mail,
  MessageSquare,
  Printer,
  Receipt,
  RotateCcw,
  SearchCheck,
  Send,
  Truck,
  Upload,
} from 'lucide-vue-next';
import AppLayout from '../../components/layout/AppLayout.vue';
import Modal from '../../components/common/Modal.vue';
import StatusBadge from '../../components/common/StatusBadge.vue';
import SpjTaxItemsTable from '../../components/spj/SpjTaxItemsTable.vue';
import SpjPlanningProcurementForms from '../../components/spj/SpjPlanningProcurementForms.vue';
import SpjContractHandoverForms from '../../components/spj/SpjContractHandoverForms.vue';
import SpjBillingDocumentationForms from '../../components/spj/SpjBillingDocumentationForms.vue';
import { useToast } from '../../services/toast';
import spjService from '../../services/spjService';
import { driverService, driverState } from '../../services/driverService';
import { store } from '../../stores/mockData';
import { customerProfile, expandSchoolName, findProjectCustomer } from '../../services/customerProfile';
import { VAT_PERCENT, calculateItemsTaxTotals, formatTerbilang } from '../../utils/salesTax';
import { buildSpjReportContext } from '../../utils/spjReportModel';

const letterheadFields = [
  { key: 'orgFullName', label: 'Nama Resmi Sekolah / Instansi', placeholder: 'Contoh: SEKOLAH MENENGAH ATAS NEGERI 2 BOGOR' },
  { key: 'province', label: 'Provinsi' },
  { key: 'governmentName', label: 'Nama Pemerintah / Yayasan', placeholder: 'Otomatis dari provinsi jika belum diisi' },
  { key: 'educationOffice', label: 'Dinas / Unit Organisasi', placeholder: 'DINAS PENDIDIKAN' },
  { key: 'letterheadAddress', label: 'Alamat Kop Surat' },
  { key: 'orgPhone', label: 'Telepon Instansi' },
  { key: 'fax', label: 'Faksimile' },
  { key: 'website', label: 'Laman / Website' },
  { key: 'email', label: 'Surel / Email' },
  { key: 'postalCode', label: 'Kode Pos' },
];

function projectWithLetterhead(project) {
  const profile = customerProfile(project.metadata?.customer_profile || project.customer_profile || {});
  profile.name ||= project.customer_name || '';
  profile.orgFullName ||= expandSchoolName(project.customer_name || '');
  return { ...project, metadata: { ...project.metadata, customer_profile: profile } };
}

function changeProjectCustomer() {
  const client = findProjectCustomer(projectForm.value, store.clients);
  projectForm.value.customer_code = client?.code || '';
  const prof = customerProfile(client || { name: projectForm.value.customer_name, orgFullName: projectForm.value.customer_name });
  prof.orgFullName ||= expandSchoolName(projectForm.value.customer_name || '');
  projectForm.value.metadata.customer_profile = prof;
}

const toast = useToast();

const activeDrivers = computed(() => driverState.items.filter((d) => d.is_active !== false));
const projectDriverOptions = computed(() => {
  const list = activeDrivers.value.map((d) => ({
    value: d.name,
    label: d.name,
  }));
  const current = String(projectForm.value?.warehouse_data?.driver_name || '').trim();
  if (current && !list.some((opt) => opt.value === current)) {
    list.unshift({ value: current, label: current });
  }
  return list;
});

const currentView = ref('list');
const projectsList = ref([]);
const selectedProjectId = ref('');
const isLoadingProject = ref(true);
const projectLoadError = ref('');
let projectRequest = 0;
const activeProject = ref(null);
const documentItems = ref([]);
const selectableDocuments = computed(() => documentItems.value.filter((item) => item.is_data_complete));
const selectedDocKeys = ref([]);

const isBulkGenerating = ref(false);
const isGeneratingKey = ref(null);
const isSavingDoc = ref(false);
const bundleDownloadingFormat = ref('');
const isUploading = ref(false);
const formBusy = computed(() => Boolean(isGeneratingKey.value) || isBulkGenerating.value || isSavingDoc.value);
const canDownloadBundle = computed(() => Boolean(
  activeProject.value
  && selectableDocuments.value.length > 0
  && !isLoadingProject.value
  && !projectLoadError.value
  && !isBulkGenerating.value
  && !isGeneratingKey.value
  && !bundleDownloadingFormat.value
));

const showPdfModal = ref(false);
const showUploadModal = ref(false);
const showVerifyRealizationModal = ref(false);
const isVerifyingRealization = ref(false);
const spjReadiness = ref(null);
const realizationForm = ref({
  doc_received_by: '',
  doc_verification_notes: '',
});
const uploadDocItem = ref(null);
const pdfDocItem = ref(null);
const isPdfLoading = ref(false);
const pdfPreviewUrl = ref('');
const pdfPreviewFrame = ref(null);
let pdfRequest = 0;
watch(showPdfModal, (open) => { if (!open) releasePdfPreview(); }, { flush: 'sync' });
onBeforeUnmount(() => {
  releasePdfPreview();
  releasePhotoPreviews();
});
const selectedUploadFile = ref(null);
const uploadMeta = ref({ doc_number: '', doc_date: '', notes: '' });
let photoPreviewSeq = 0;

// 1:1 Document Form States (zero dead/unprinted fields)
const projectForm = ref({ items: [], warehouse_data: {}, finance_data: {}, metadata: { customer_profile: {} } });
const coverProjectForm = ref({ doc_number: '', doc_date: '', activity_name: '', project_name: '', customer_name: '', account_code: '', fiscal_year: '', keterangan: '' });
const perencanaanForm = ref({ doc_number: '', doc_date: '', activity_name: '', category: '', funding_source: '', fiscal_year: '', lokasi_pekerjaan: '', waktu_pelaksanaan: '', pic_nip: '', items: [] });
const hpsForm = ref({ doc_number: '', doc_date: '', activity_name: '', activity_detail: '', budget_ceiling: 0, account_code: '', funding_source: '', pic_nip: '', items: [] });
const spphForm = ref({ doc_number: '', doc_date: '', content: '', pic_nip: '', items: [] });
const penawaranForm = ref({ doc_number: '', doc_date: '', content: '' });
const negoForm = ref({ doc_number: '', doc_date: '', jam_negosiasi: '', tempat_negosiasi: '', nego_result: '', pic_nip: '', items: [] });
const suratPesananForm = ref({ doc_number: '', doc_date: '', content: '', pic_nip: '' });
const spkForm = ref({ doc_number: '', doc_date: '', paket_pekerjaan: '', instruksi_penyedia: '', pic_nip: '' });
const hasilPemeriksaanForm = ref({ doc_number: '', doc_date: '', hasil_pemeriksaan: '', catatan: '', pic_nip: '' });
const bastSekolahForm = ref({ doc_number: '', doc_date: '', keterangan: '', pic_nip: '' });
const bastCompanyForm = ref({ doc_number: '', doc_date: '', content: '', pic_nip: '' });
const suratJalanForm = ref({ doc_number: '', doc_date: '', nama_supir: '', items: [] });
const fakturForm = ref({ doc_number: '', doc_date: '', items: [], subtotal: 0, vat_rate: VAT_PERCENT, ppn: 0, total_harga: 0, terbilang: '' });
const kuitansiForm = ref({ doc_number: '', doc_date: '', metode: '', jumlah: '', untuk_pembayaran: '', keterangan: '' });
const buktiFotoForm = ref({ doc_number: '', doc_date: '', project_name: '', customer_name: '', lokasi: '', photos: [] });

const iconMap = {
  cover_project: shallowRef(FolderKanban),
  perencanaan: shallowRef(ClipboardCheck),
  hps: shallowRef(Calculator),
  spph: shallowRef(Mail),
  penawaran: shallowRef(Send),
  klarifikasi_nego: shallowRef(MessageSquare),
  permintaan_penawaran: shallowRef(Inbox),
  spk: shallowRef(Briefcase),
  hasil_pemeriksaan: shallowRef(SearchCheck),
  bast_sekolah: shallowRef(GraduationCap),
  bast_company: shallowRef(Building),
  surat_jalan: shallowRef(Truck),
  faktur: shallowRef(Receipt),
  kuitansi: shallowRef(CreditCard),
  bukti_foto: shallowRef(Camera),
};

const linkedOrder = computed(() => Boolean(activeProject.value?.metadata?.source_order_number));
const normalizedProjectItems = computed(() => normalizeItems(activeProject.value?.items || []));
const reportContext = computed(() => buildSpjReportContext(activeProject.value, documentItems.value));
const handoverDateHint = computed(() => {
  const project = activeProject.value;
  const date = project?.warehouse_data?.delivery_date || project?.end_date || project?.finance_data?.paid_at;
  return date ? String(date).slice(0, 10) : 'Mengikuti tanggal dokumen';
});
const hasDocumentation = computed(() => Boolean(
  getDocumentByKey('bukti_foto')?.source_file_path
  || buktiFotoForm.value.photos?.some((photo) => photo.data_url || photo.file_path)
));
const kuitansiTerbilang = computed(() => {
  const rawVal = linkedOrder.value && activeProject.value?.invoice_paid != null
    ? Number(activeProject.value.invoice_paid)
    : Number(String(kuitansiForm.value.jumlah || '').replace(/[^0-9]/g, '')) || 0;
  return formatTerbilang(rawVal);
});
const savedReceipt = computed(() => {
  const receipt = getDocumentByKey('kuitansi');
  return receipt && (receipt.file_path || receipt.doc_number || Object.keys(receipt.form_data || {}).length) ? receipt : null;
});
const readyCount = computed(() => documentItems.value.filter((d) => d.is_data_complete).length);
const completedCount = computed(() => documentItems.value.filter((d) => d.hasGeneratedFile || (d.status === 'DOKUMEN_EKSTERNAL' && d.source_file_path)).length);
const isAllSelected = computed(() => selectableDocuments.value.length > 0 && selectedDocKeys.value.length === selectableDocuments.value.length);
const isIndeterminate = computed(() => selectedDocKeys.value.length > 0 && selectedDocKeys.value.length < selectableDocuments.value.length);

function toggleSelectAll(e) {
  selectedDocKeys.value = e.target.checked ? selectableDocuments.value.map((d) => d.doc_key) : [];
}

onMounted(() => {
  void loadDriverOptions();
  void loadProjectList();
});

async function loadDriverOptions() {
  try {
    await driverService.fetchDrivers();
    if (!suratJalanForm.value.nama_supir && activeDrivers.value.length > 0) {
      suratJalanForm.value.nama_supir = activeDrivers.value[0].name;
    }
  } catch {
    // Keep existing driver value if catalog fails to load.
  }
}

async function loadProjectList() {
  isLoadingProject.value = true;
  projectLoadError.value = '';
  try {
    const result = await spjService.getProjects();
    projectsList.value = result.data;
  } catch {
    projectLoadError.value = 'Daftar proyek SPJ belum dapat dimuat.';
    isLoadingProject.value = false;
    return;
  }
  if (projectsList.value.length > 0) {
    const requestedProject = new URLSearchParams(window.location.search).get('project');
    const selected = projectsList.value.find((project) => project.project_id === requestedProject);
    selectedProjectId.value = (selected || projectsList.value[0]).project_id;
    if (requestedProject && !selected) toast.error('Proyek yang diminta tidak tersedia. Periksa pilihan proyek.');
    await loadProjectData(selectedProjectId.value);
  } else {
    isLoadingProject.value = false;
  }
}

async function loadProjectData(projectId) {
  const request = ++projectRequest;
  isLoadingProject.value = true;
  projectLoadError.value = '';
  try {
    const res = await spjService.getDocuments(projectId);
    if (request !== projectRequest) return;
    if (res.success) {
      activeProject.value = res.project;
      spjReadiness.value = res.readiness || null;
      documentItems.value = [...(res.data || [])].sort((a, b) => a.doc_order - b.doc_order).map((d) => ({
        ...d,
        supportsUpload: d.is_external || d.doc_key === 'spk' || d.phase === 'post_delivery',
        hasGeneratedFile: d.is_current_generation !== undefined
          ? Boolean(d.is_current_generation)
          : (d.status === 'FINAL' && Boolean(d.file_path)),
        iconComponent: iconMap[d.doc_key] || shallowRef(FolderKanban),
        defaultDescription: getDefaultDocDescription(d.doc_key),
      }));

      selectedDocKeys.value = selectedDocKeys.value.filter((key) => selectableDocuments.value.some((item) => item.doc_key === key));
      initDocumentForms();
    }
  } catch {
    if (request !== projectRequest) return;
    projectLoadError.value = `Dokumen proyek ${projectId} belum dapat dimuat.`;
  } finally {
    if (request === projectRequest) isLoadingProject.value = false;
  }
}

async function handleDownloadBundle(format) {
  if (!canDownloadBundle.value) return;
  const fileFormat = format === 'docx' ? 'docx' : 'pdf';
  const projectId = selectedProjectId.value;
  bundleDownloadingFormat.value = fileFormat;
  try {
    const response = await spjService.downloadBundle(projectId, fileFormat);
    triggerBlobDownload(response, `SPJ_GABUNGAN_${projectId}.${fileFormat}`);
    await loadProjectData(projectId);
    toast.success(`SPJ gabungan (${fileFormat === 'docx' ? 'Word' : 'PDF'}) berhasil diunduh sesuai urutan.`);
  } catch (error) {
    toast.error(await documentError(error));
  } finally {
    bundleDownloadingFormat.value = '';
  }
}

async function handleProjectChange() {
  activeProject.value = null;
  spjReadiness.value = null;
  documentItems.value = [];
  selectedDocKeys.value = [];
  await loadProjectData(selectedProjectId.value);
}

function openVerifyRealizationModal() {
  const defaultReceiver =
    spjReadiness.value?.realization?.documents?.received_by
    || spjReadiness.value?.realization?.goods?.last_received_by
    || activeProject.value?.pic_name
    || '';
  realizationForm.value = {
    doc_received_by: defaultReceiver,
    doc_verification_notes: spjReadiness.value?.realization?.documents?.verification_notes || '',
  };
  showVerifyRealizationModal.value = true;
}

async function handleRecordHandover() {
  await submitVerifyRealization('handover');
}

async function submitVerifyRealization(action) {
  if (!selectedProjectId.value || isVerifyingRealization.value) return;
  isVerifyingRealization.value = true;
  try {
    const res = await spjService.verifyRealization(selectedProjectId.value, {
      action,
      doc_received_by: realizationForm.value.doc_received_by.trim(),
      doc_verification_notes: realizationForm.value.doc_verification_notes.trim(),
    });
    spjReadiness.value = res.data || spjReadiness.value;
    if (res.project) {
      activeProject.value = { ...activeProject.value, ...res.project };
    }
    showVerifyRealizationModal.value = false;
    toast.success(res.message || 'Status realisasi SPJ berhasil diperbarui.');
    await loadProjectData(selectedProjectId.value);
  } catch (error) {
    toast.error(await documentError(error));
  } finally {
    isVerifyingRealization.value = false;
  }
}

function getDefaultDocDescription(key) {
  const map = {
    cover_project: 'Sampul resmi Surat Pertanggungjawaban (Organisasi/SKPD, Kegiatan, Rincian Kegiatan, Kode Rekening, Pelaksana)',
    perencanaan: 'Dokumen Perencanaan (6 butir syarat penyedia) beserta Lampiran Dokumen Perencanaan',
    hps: 'Harga Perkiraan Sendiri yang ditetapkan Kepala Sekolah / PPK',
    spph: 'Surat Permintaan Penawaran Harga dari satuan pendidikan kepada penyedia',
    penawaran: 'Surat Penawaran Harga resmi dari CV. Alpharo Artha Jaya',
    klarifikasi_nego: 'Undangan Klarifikasi beserta Berita Acara Hasil Negosiasi Harga',
    permintaan_penawaran: 'Surat Pesanan pembelian langsung berdasarkan hasil negosiasi',
    spk: 'Surat Perintah Kerja resmi pelaksanaan pengadaan barang/jasa',
    hasil_pemeriksaan: 'Surat Hasil Pemeriksaan fisik barang oleh Bendahara & Tim Pemeriksa',
    bast_sekolah: 'Berita Acara Serah Terima barang/jasa format resmi satuan pendidikan',
    bast_company: 'Berita Acara Serah Terima barang/jasa format CV. Alpharo Artha Jaya',
    surat_jalan: 'Surat Jalan pengiriman barang dari CV. Alpharo Artha Jaya ke lokasi',
    faktur: 'Faktur penjualan resmi beserta rincian rekening Bank DKI Jakarta',
    kuitansi: 'Kuitansi tanda terima pembayaran resmi CV. Alpharo Artha Jaya',
    bukti_foto: 'Lampiran dokumentasi foto pemeriksaan dan serah terima pekerjaan',
  };
  return map[key] || 'Dokumen administrasi kelengkapan SPJ';
}

function initDocumentForms() {
  const p = activeProject.value;
  if (!p) return;

  projectForm.value = projectWithLetterhead(p);
  const ctx = reportContext.value;
  const items = normalizeItems(p.items || []);

  // 1. Cover Project
  const cpDoc = getDocumentByKey('cover_project');
  const cpSaved = cpDoc?.form_data || {};
  const rawCoverNotes = cpSaved.keterangan === 'Surat Pertanggungjawaban (SPJ) Pengadaan Barang/Jasa' ? '' : (cpSaved.keterangan || '');
  coverProjectForm.value = {
    doc_number: cpDoc?.doc_number || cpSaved.doc_number || '',
    doc_date: cpDoc?.doc_date || cpSaved.doc_date || '',
    activity_name: cpSaved.activity_name || p.activity_name || p.project_name || '',
    project_name: cpSaved.project_name || p.activity_detail || p.project_name || '',
    customer_name: cpSaved.customer_name || p.customer_name || '',
    account_code: cpSaved.account_code || p.account_code || '',
    fiscal_year: cpSaved.fiscal_year || p.fiscal_year || '',
    keterangan: rawCoverNotes,
  };

  const defaultNip = String(p.pic_nip || '').trim();

  // 2. Perencanaan
  const perDoc = getDocumentByKey('perencanaan');
  const perSaved = perDoc?.form_data || {};
  perencanaanForm.value = {
    doc_number: perDoc?.doc_number || perSaved.doc_number || '',
    doc_date: perDoc?.doc_date || perSaved.doc_date || '',
    activity_name: perSaved.activity_name || p.activity_name || p.project_name || '',
    category: linkedOrder.value ? (p.category || 'Pengadaan Barang') : (perSaved.category || p.category || 'Belanja Bahan-Bahan Lainnya'),
    funding_source: perSaved.funding_source || p.funding_source || '',
    fiscal_year: perSaved.fiscal_year || p.fiscal_year || '',
    lokasi_pekerjaan: perSaved.lokasi_pekerjaan || p.customer_name || '',
    waktu_pelaksanaan: perSaved.waktu_pelaksanaan || '',
    pic_nip: perSaved.pic_nip ?? defaultNip,
    items: perSaved.items?.length ? JSON.parse(JSON.stringify(perSaved.items)) : JSON.parse(JSON.stringify(items)),
  };

  // 3. HPS
  const hpsDoc = getDocumentByKey('hps');
  const hpsSaved = hpsDoc?.form_data || {};
  hpsForm.value = {
    doc_number: hpsDoc?.doc_number || hpsSaved.doc_number || '',
    doc_date: hpsDoc?.doc_date || hpsSaved.doc_date || '',
    activity_name: hpsSaved.activity_name || p.activity_name || p.project_name || '',
    activity_detail: hpsSaved.activity_detail || p.activity_detail || p.project_name || '',
    budget_ceiling: hpsSaved.budget_ceiling ?? p.budget_ceiling ?? p.project_value ?? 0,
    account_code: hpsSaved.account_code || p.account_code || '',
    funding_source: hpsSaved.funding_source || p.funding_source || '',
    pic_nip: hpsSaved.pic_nip ?? defaultNip,
    items: hpsSaved.items?.length ? JSON.parse(JSON.stringify(hpsSaved.items)) : JSON.parse(JSON.stringify(items)),
  };

  // 4. SPPH
  const spphDoc = getDocumentByKey('spph');
  const spphSaved = spphDoc?.form_data || {};
  const legacySpph = `Sehubungan dengan rencana pelaksanaan kegiatan ${p.project_name || ''}, dengan ini kami meminta penawaran harga untuk pekerjaan pengadaan sebagaimana terlampir.`;
  spphForm.value = {
    doc_number: spphDoc?.doc_number || spphSaved.doc_number || '',
    doc_date: spphDoc?.doc_date || spphSaved.doc_date || '',
    content: (spphSaved.content && spphSaved.content !== legacySpph) ? spphSaved.content : ctx.defaults.narasiSpph,
    pic_nip: spphSaved.pic_nip ?? defaultNip,
    items: spphSaved.items?.length ? JSON.parse(JSON.stringify(spphSaved.items)) : JSON.parse(JSON.stringify(items)),
  };

  // 5. Penawaran
  const penDoc = getDocumentByKey('penawaran');
  const penSaved = penDoc?.form_data || {};
  penawaranForm.value = {
    doc_number: penDoc?.doc_number || penSaved.doc_number || '',
    doc_date: penDoc?.doc_date || penSaved.doc_date || '',
    content: penSaved.content || ctx.defaults.narasiPenawaran,
  };

  // 6. Klarifikasi & Negosiasi
  const negoDoc = getDocumentByKey('klarifikasi_nego');
  const negoSaved = negoDoc?.form_data || {};
  negoForm.value = {
    doc_number: negoDoc?.doc_number || negoSaved.doc_number || '',
    doc_date: negoDoc?.doc_date || negoSaved.doc_date || '',
    jam_negosiasi: negoSaved.jam_negosiasi || 'Pukul 09.00 WIB - selesai',
    tempat_negosiasi: negoSaved.tempat_negosiasi || p.customer_name || '',
    nego_result: negoSaved.nego_result || 'Sepakat',
    pic_nip: negoSaved.pic_nip ?? defaultNip,
    items: negoSaved.items?.length
      ? JSON.parse(JSON.stringify(negoSaved.items))
      : items.map((it) => ({
          ...it,
          original_price: it.price,
          nego_price: it.price_nego ?? it.price,
        })),
  };

  // 7. Surat Pesanan
  const pesananDoc = getDocumentByKey('permintaan_penawaran');
  const pesananSaved = pesananDoc?.form_data || {};
  const legacyPesanan = `Sehubungan dengan kegiatan ${p.project_name || 'pengadaan barang'}, dengan ini kami mengajukan permintaan pembelian langsung kepada saudara.`;
  suratPesananForm.value = {
    doc_number: pesananDoc?.doc_number || pesananSaved.doc_number || '',
    doc_date: pesananDoc?.doc_date || pesananSaved.doc_date || '',
    content: (pesananSaved.content && pesananSaved.content !== legacyPesanan) ? pesananSaved.content : ctx.defaults.narasiPesanan,
    pic_nip: pesananSaved.pic_nip ?? defaultNip,
  };

  // 8. SPK
  const spkDoc = getDocumentByKey('spk');
  const spkSaved = spkDoc?.form_data || {};
  spkForm.value = {
    doc_number: spkDoc?.doc_number || spkSaved.doc_number || '',
    doc_date: spkDoc?.doc_date || spkSaved.doc_date || '',
    paket_pekerjaan: spkSaved.paket_pekerjaan || p.activity_detail || p.project_name || '',
    instruksi_penyedia: spkSaved.instruksi_penyedia || ctx.defaults.instruksiPenyedia,
    pic_nip: spkSaved.pic_nip ?? defaultNip,
  };

  // 9. Hasil Pemeriksaan
  const hpDoc = getDocumentByKey('hasil_pemeriksaan');
  const hpSaved = hpDoc?.form_data || {};
  hasilPemeriksaanForm.value = {
    doc_number: hpDoc?.doc_number || hpSaved.doc_number || '',
    doc_date: hpDoc?.doc_date || hpSaved.doc_date || '',
    hasil_pemeriksaan: hpSaved.hasil_pemeriksaan || 'Baik / Sesuai Spesifikasi',
    catatan: hpSaved.catatan || '',
    pic_nip: hpSaved.pic_nip ?? defaultNip,
  };

  // 10. BAST Sekolah (Dedicated State)
  const bsDoc = getDocumentByKey('bast_sekolah');
  const bsSaved = bsDoc?.form_data || {};
  bastSekolahForm.value = {
    doc_number: bsDoc?.doc_number || bsSaved.doc_number || '',
    doc_date: bsDoc?.doc_date || bsSaved.doc_date || '',
    keterangan: bsSaved.keterangan || '',
    pic_nip: bsSaved.pic_nip ?? defaultNip,
  };

  // 11. BAST Perusahaan (Dedicated State)
  const bcDoc = getDocumentByKey('bast_company');
  const bcSaved = bcDoc?.form_data || {};
  bastCompanyForm.value = {
    doc_number: bcDoc?.doc_number || bcSaved.doc_number || '',
    doc_date: bcDoc?.doc_date || bcSaved.doc_date || '',
    content: bcSaved.content || bcSaved.isi_bast || ctx.defaults.narasiBastCompany,
    pic_nip: bcSaved.pic_nip ?? defaultNip,
  };

  // 12. Surat Jalan
  const sjDoc = getDocumentByKey('surat_jalan');
  const sjSaved = sjDoc?.form_data || {};
  const whData = p.warehouse_data || {};
  const resolvedDriverName = whData.driver_name || sjSaved.nama_supir || activeDrivers.value[0]?.name || '';
  suratJalanForm.value = {
    doc_number: sjDoc?.doc_number || sjSaved.doc_number || '',
    doc_date: sjDoc?.doc_date || sjSaved.doc_date || '',
    nama_supir: resolvedDriverName,
    items: !linkedOrder.value && sjSaved.items?.length
      ? JSON.parse(JSON.stringify(sjSaved.items)).map((it) => ({
          code: it.code || it.item_name || '',
          qty_sent: it.qty_sent ?? it.quantity ?? 1,
          unit: it.unit || 'UNIT',
        }))
      : items.map((it) => ({
          code: it.item_name || it.code || '',
          qty_sent: it.quantity ?? it.volume ?? 1,
          unit: it.unit || 'UNIT',
        })),
  };
  if (projectForm.value) {
    projectForm.value.warehouse_data = {
      ...(projectForm.value.warehouse_data || {}),
      driver_name: whData.driver_name || sjSaved.nama_supir || projectForm.value.warehouse_data?.driver_name || '',
    };
  }

  // 13. Faktur
  const fakturDoc = getDocumentByKey('faktur');
  const fakturSaved = fakturDoc?.form_data || {};
  const finance = p.finance_data || {};
  const initialFakturItems = !linkedOrder.value && fakturSaved.items?.length
    ? JSON.parse(JSON.stringify(fakturSaved.items)).map((it) => ({
        code: it.code || it.item_name || '',
        quantity: it.quantity ?? 1,
        unit: it.unit || 'UNIT',
        price: it.price ?? 0,
        subtotal: it.subtotal ?? 0,
      }))
    : items.map((it) => ({
        code: it.item_name || it.code,
        quantity: it.quantity,
        unit: it.unit || 'UNIT',
        price: it.price_nego ?? it.price,
        subtotal: it.subtotal_nego ?? it.subtotal,
      }));

  fakturForm.value = {
    doc_number: finance.invoice_number || fakturDoc?.doc_number || fakturSaved.doc_number || '',
    doc_date: finance.invoice_date || fakturDoc?.doc_date || fakturSaved.doc_date || '',
    items: initialFakturItems,
    subtotal: 0,
    vat_rate: VAT_PERCENT,
    ppn: 0,
    total_harga: 0,
    terbilang: formatTerbilang(0),
  };
  recalculateFaktur();
  if (linkedOrder.value && finance.subtotal != null && finance.tax != null) {
    const linkedSubtotal = Number(finance.subtotal);
    const linkedVat = Number(finance.tax);
    const linkedGross = Number(p.invoice_value ?? finance.total ?? (linkedSubtotal + linkedVat));
    const computedTotals = calculateItemsTaxTotals(
      initialFakturItems,
      (it) => Number(it.price || 0),
      (it) => Number(it.quantity || 0),
    );
    const vatRate = linkedSubtotal > 0 && linkedVat !== computedTotals.tax
      ? Math.round((linkedVat / linkedSubtotal) * 10000) / 100
      : VAT_PERCENT;
    Object.assign(fakturForm.value, {
      subtotal: linkedSubtotal,
      vat_rate: vatRate,
      ppn: linkedVat,
      total_harga: linkedGross,
      terbilang: formatTerbilang(linkedGross),
    });
  }

  // 14. Kuitansi
  const kuitansiDoc = getDocumentByKey('kuitansi');
  const kuitansiSaved = kuitansiDoc?.form_data || {};
  const nominalKuitansi = p.invoice_paid != null ? formatNumber(p.invoice_paid) : kuitansiSaved.jumlah ?? '';
  kuitansiForm.value = {
    doc_number: kuitansiDoc?.doc_number || kuitansiSaved.doc_number || '',
    doc_date: kuitansiDoc?.doc_date || kuitansiSaved.doc_date || '',
    metode: finance.payment_method || kuitansiSaved.metode || '',
    jumlah: nominalKuitansi,
    untuk_pembayaran: kuitansiSaved.untuk_pembayaran || ctx.defaults.untukPembayaranKuitansi,
    keterangan: kuitansiSaved.keterangan && kuitansiSaved.keterangan !== p.project_name ? kuitansiSaved.keterangan : '',
  };

  // 15. Bukti Foto
  releasePhotoPreviews();
  const fotoDoc = getDocumentByKey('bukti_foto');
  const fotoSaved = fotoDoc?.form_data || {};
  buktiFotoForm.value = {
    doc_number: fotoDoc?.doc_number || fotoSaved.doc_number || '',
    doc_date: fotoDoc?.doc_date || fotoSaved.doc_date || '',
    project_name: fotoSaved.project_name || p.activity_detail || p.project_name || '',
    customer_name: fotoSaved.customer_name || p.customer_name || '',
    lokasi: fotoSaved.lokasi || '',
    photos: fotoSaved.photos?.length
      ? JSON.parse(JSON.stringify(fotoSaved.photos)).map((photo, idx) => ({
          id: photo.id ?? idx + 1,
          title: photo.title || `Foto ${idx + 1}`,
          desc: photo.desc ?? '',
          data_url: photo.data_url || '',
          file_path: photo.file_path || '',
          file_name: photo.file_name || '',
          preview_url: '',
        }))
      : [
          { id: 1, title: 'Foto 1', desc: '', data_url: '', file_path: '', file_name: '', preview_url: '' },
          { id: 2, title: 'Foto 2', desc: '', data_url: '', file_path: '', file_name: '', preview_url: '' },
          { id: 3, title: 'Foto 3', desc: '', data_url: '', file_path: '', file_name: '', preview_url: '' },
        ],
  };
  hydrateStoredPhotoPreviews(p.project_id);
}

function getDocumentByKey(docKey) {
  return documentItems.value.find((d) => d.doc_key === docKey) || null;
}

function goBackToList() {
  currentView.value = 'list';
}

function openProjectDataView() {
  const p = activeProject.value || {};
  const sjSavedDriver = getDocumentByKey('surat_jalan')?.form_data?.nama_supir || '';
  const whData = p.warehouse_data ? { ...p.warehouse_data } : {};
  if (!whData.driver_name && (suratJalanForm.value?.nama_supir || sjSavedDriver)) {
    whData.driver_name = suratJalanForm.value?.nama_supir || sjSavedDriver;
  }
  projectForm.value = {
    ...projectWithLetterhead(JSON.parse(JSON.stringify(p))),
    warehouse_data: { driver_name: '', ...whData },
    finance_data: p.finance_data ? { ...p.finance_data } : {},
    items: Array.isArray(p.items) && p.items.length > 0 ? JSON.parse(JSON.stringify(p.items)) : [],
  };
  currentView.value = 'data_project';
}

function addProjectItem() {
  projectForm.value.items.push({ item_name: '', quantity: 1, unit: 'UNIT', price: 0 });
}

function removeProjectItem(idx) {
  if (projectForm.value.items.length > 1) {
    projectForm.value.items.splice(idx, 1);
  } else {
    projectForm.value.items = [{ item_name: '', quantity: 1, unit: 'UNIT', price: 0 }];
  }
}

function addPerencanaanItem() {
  perencanaanForm.value.items.push({ item_name: '', quantity: 1, unit: 'UNIT', price: 0 });
}

function removePerencanaanItem(idx) {
  if (perencanaanForm.value.items.length > 1) perencanaanForm.value.items.splice(idx, 1);
}

function addHpsItem() {
  hpsForm.value.items.push({ item_name: '', quantity: 1, unit: 'UNIT', price: 0 });
}

function removeHpsItem(idx) {
  if (hpsForm.value.items.length > 1) hpsForm.value.items.splice(idx, 1);
}

function addSpphItem() {
  spphForm.value.items.push({ item_name: '', quantity: 1, unit: 'UNIT' });
}

function removeSpphItem(idx) {
  if (spphForm.value.items.length > 1) spphForm.value.items.splice(idx, 1);
}

function addSuratJalanItem() {
  suratJalanForm.value.items.push({ code: '', qty_sent: 1, unit: 'UNIT' });
}

function removeSuratJalanItem(idx) {
  if (suratJalanForm.value.items.length > 1) suratJalanForm.value.items.splice(idx, 1);
}

function openDocumentForm(item) {
  const viewByKey = {
    cover_project: 'edit_cover_project',
    perencanaan: 'edit_perencanaan',
    hps: 'edit_hps',
    spph: 'edit_spph',
    penawaran: 'edit_penawaran',
    klarifikasi_nego: 'edit_nego',
    permintaan_penawaran: 'edit_permintaan_penawaran',
    spk: 'edit_spk',
    hasil_pemeriksaan: 'edit_hasil_pemeriksaan',
    bast_sekolah: 'edit_bast_sekolah',
    bast_company: 'edit_bast_company',
    surat_jalan: 'edit_surat_jalan',
    faktur: 'edit_faktur',
    kuitansi: 'edit_kuitansi',
    bukti_foto: 'bukti_foto',
  };
  const nextView = viewByKey[item.doc_key];
  if (nextView) currentView.value = nextView;
  else openPdfPreview(item);
}

function recalculateFaktur() {
  (fakturForm.value.items || []).forEach((it) => {
    const qty = Number(it.quantity) || 0;
    const price = Number(it.price) || 0;
    it.subtotal = qty > 0 && price >= 0 ? qty * price : 0;
  });
  const totals = calculateItemsTaxTotals(
    fakturForm.value.items || [],
    (it) => Number(it.price || 0),
    (it) => Number(it.quantity || 0),
  );
  fakturForm.value.subtotal = totals.subtotal;
  fakturForm.value.vat_rate = totals.vatRate;
  fakturForm.value.ppn = totals.tax;
  fakturForm.value.total_harga = totals.grandTotal;
  fakturForm.value.terbilang = totals.terbilang;
}

function addFakturItemRow() {
  fakturForm.value.items.push({ code: '', quantity: 1, unit: 'UNIT', price: 0, subtotal: 0 });
}

function removeFakturItemRow(idx) {
  if (fakturForm.value.items.length > 1) {
    fakturForm.value.items.splice(idx, 1);
    recalculateFaktur();
  }
}

async function persistDocumentForm(docKey, formPayload, successMessage, notify = true, syncProjectPatch = null) {
  try {
    const res = await spjService.updateDocument(selectedProjectId.value, docKey, {
      doc_number: formPayload.doc_number,
      doc_date: formPayload.doc_date,
      form_data: formPayload,
    });
    if (syncProjectPatch && !linkedOrder.value) {
      const safePatch = { ...syncProjectPatch };
      delete safePatch.items;
      delete safePatch.warehouse_data;
      if (Object.keys(safePatch).length > 0) {
        await spjService.updateProject(selectedProjectId.value, safePatch);
      }
    }
    if (res.success && notify) {
      toast.success(successMessage);
      currentView.value = 'list';
      await loadProjectData(selectedProjectId.value);
    }
    return res;
  } catch (err) {
    if (!notify) throw err;
    toast.error(await documentError(err));
    return null;
  }
}

function serializeBuktiFotoForm() {
  return {
    ...buktiFotoForm.value,
    photos: (buktiFotoForm.value.photos || []).map(({ preview_url, ...rest }) => rest),
  };
}

function releasePhotoPreviews() {
  photoPreviewSeq++;
  for (const photo of buktiFotoForm.value?.photos || []) {
    if (photo?.preview_url) {
      URL.revokeObjectURL(photo.preview_url);
      photo.preview_url = '';
    }
  }
}

function resetDocumentationPhoto(photo) {
  if (photo.preview_url) URL.revokeObjectURL(photo.preview_url);
  photo.data_url = '';
  photo.file_path = '';
  photo.file_name = '';
  photo.preview_url = '';
}

async function hydrateStoredPhotoPreviews(projectId) {
  if (!projectId) return;
  const seq = ++photoPreviewSeq;
  for (const photo of buktiFotoForm.value.photos || []) {
    if (!photo.file_name || photo.data_url) continue;
    try {
      const blob = await spjService.getDocumentationPhoto(projectId, photo.file_name);
      if (seq !== photoPreviewSeq || selectedProjectId.value !== projectId) return;
      if (photo.preview_url) URL.revokeObjectURL(photo.preview_url);
      photo.preview_url = URL.createObjectURL(blob);
    } catch {
      // Preview unavailable; form remains editable.
    }
  }
}

async function optimizePhotoDataUrl(file) {
  const rawUrl = await new Promise((resolve, reject) => {
    const reader = new FileReader();
    reader.onload = () => resolve(String(reader.result || ''));
    reader.onerror = reject;
    reader.readAsDataURL(file);
  });

  const img = new Image();
  img.src = rawUrl;
  await img.decode();
  if (img.naturalWidth * img.naturalHeight > 24000000) {
    throw new Error('Resolusi foto terlalu besar (maksimal 24 megapiksel).');
  }

  const maxSide = 1600;
  if (img.naturalWidth <= maxSide && img.naturalHeight <= maxSide && file.size <= 500 * 1024) {
    return rawUrl;
  }

  const scale = Math.min(1, maxSide / Math.max(img.naturalWidth, img.naturalHeight));
  const width = Math.max(1, Math.round(img.naturalWidth * scale));
  const height = Math.max(1, Math.round(img.naturalHeight * scale));
  const canvas = document.createElement('canvas');
  canvas.width = width;
  canvas.height = height;
  const ctx = canvas.getContext('2d');
  if (!ctx) return rawUrl;
  ctx.fillStyle = '#FFFFFF';
  ctx.fillRect(0, 0, width, height);
  ctx.drawImage(img, 0, 0, width, height);
  return canvas.toDataURL('image/jpeg', 0.85);
}

async function setDocumentationPhoto(event, photo) {
  const file = event.target.files?.[0];
  if (!file) return;
  if (!['image/jpeg', 'image/png'].includes(file.type) || file.size > 3 * 1024 * 1024) {
    toast.error('Gunakan foto JPG/PNG maksimal 3 MB.');
    event.target.value = '';
    return;
  }
  try {
    const optimized = await optimizePhotoDataUrl(file);
    if (photo.preview_url) {
      URL.revokeObjectURL(photo.preview_url);
      photo.preview_url = '';
    }
    photo.file_path = '';
    photo.file_name = '';
    photo.data_url = optimized;
  } catch (err) {
    toast.error(err?.message || 'Foto gagal dibaca. Pilih ulang berkas.');
  } finally {
    event.target.value = '';
  }
}

async function saveProjectData() {
  if (isSavingDoc.value) return;
  isSavingDoc.value = true;
  try {
    const payload = { ...projectForm.value, metadata: { customer_profile: projectForm.value.metadata.customer_profile } };
    if (linkedOrder.value) {
      for (const key of ['project_value', 'invoice_value', 'invoice_paid', 'finance_status', 'finance_data', 'director_approval', 'warehouse_status', 'warehouse_data', 'items']) delete payload[key];
    }
    const res = await spjService.updateProject(selectedProjectId.value, payload);
    if (res.success) {
      toast.success('Data proyek berhasil diperbarui.');
      currentView.value = 'list';
      await loadProjectData(selectedProjectId.value);
    }
  } catch (err) {
    toast.error(await documentError(err));
  } finally {
    isSavingDoc.value = false;
  }
}

async function setLetterheadLogo(event) {
  const file = event.target.files?.[0];
  if (!file) return;
  try {
    if (!['image/jpeg', 'image/png'].includes(file.type) || file.size > 1024 * 1024) throw new Error('Gunakan logo JPG/PNG maksimal 1 MB.');
    const url = await new Promise((resolve, reject) => {
      const reader = new FileReader();
      reader.onload = () => resolve(reader.result);
      reader.onerror = reject;
      reader.readAsDataURL(file);
    });
    const image = new Image();
    image.src = url;
    await image.decode();
    if (image.naturalWidth * image.naturalHeight > 4000000) throw new Error('Resolusi logo maksimal 4 megapiksel.');
    projectForm.value.metadata.customer_profile.logoDataUrl = url;
  } catch (error) {
    toast.error(error.message || 'Logo gagal dibaca. Pilih ulang berkas.');
  } finally {
    event.target.value = '';
  }
}

const saveHandlers = {
  cover_project: (notify = true) => persistDocumentForm('cover_project', coverProjectForm.value, 'Dokumen Cover Project berhasil disimpan.', notify),
  perencanaan: (notify = true) => {
    const form = JSON.parse(JSON.stringify(perencanaanForm.value));
    return persistDocumentForm('perencanaan', form, 'Dokumen Perencanaan & lampiran berhasil disimpan.', notify, {
      items: form.items,
      activity_name: form.activity_name,
      category: form.category,
      funding_source: form.funding_source,
    });
  },
  hps: (notify = true) => {
    const form = JSON.parse(JSON.stringify(hpsForm.value));
    return persistDocumentForm('hps', form, 'Dokumen HPS & rincian harga berhasil disimpan.', notify, {
      items: form.items,
      activity_name: form.activity_name,
      activity_detail: form.activity_detail,
      budget_ceiling: form.budget_ceiling,
      account_code: form.account_code,
      funding_source: form.funding_source,
    });
  },
  spph: (notify = true) => persistDocumentForm('spph', spphForm.value, 'Dokumen SPPH berhasil disimpan.', notify),
  penawaran: (notify = true) => persistDocumentForm('penawaran', penawaranForm.value, 'Dokumen Penawaran berhasil disimpan.', notify),
  klarifikasi_nego: (notify = true) => persistDocumentForm('klarifikasi_nego', negoForm.value, 'Dokumen Klarifikasi/Nego berhasil disimpan.', notify),
  permintaan_penawaran: (notify = true) => persistDocumentForm('permintaan_penawaran', suratPesananForm.value, 'Surat Pesanan berhasil disimpan.', notify),
  spk: (notify = true) => persistDocumentForm('spk', spkForm.value, 'Dokumen SPK berhasil disimpan.', notify),
  hasil_pemeriksaan: (notify = true) => persistDocumentForm('hasil_pemeriksaan', hasilPemeriksaanForm.value, 'Dokumen Hasil Pemeriksaan berhasil disimpan.', notify),
  bast_sekolah: (notify = true) => persistDocumentForm('bast_sekolah', bastSekolahForm.value, 'Dokumen BAST Sekolah berhasil disimpan.', notify),
  bast_company: (notify = true) => persistDocumentForm('bast_company', bastCompanyForm.value, 'Dokumen BAST Perusahaan berhasil disimpan.', notify),
  surat_jalan: async (notify = true) => {
    const form = JSON.parse(JSON.stringify(suratJalanForm.value));
    const res = await persistDocumentForm('surat_jalan', form, 'Dokumen Surat Jalan berhasil disimpan.', notify, {
      warehouse_data: {
        ...activeProject.value?.warehouse_data,
        driver_name: form.nama_supir,
      },
    });
    if (res?.success !== false) {
      if (projectForm.value) {
        projectForm.value.warehouse_data = {
          ...(projectForm.value.warehouse_data || {}),
          driver_name: form.nama_supir || '',
        };
      }
      if (activeProject.value) {
        activeProject.value.warehouse_data = {
          ...(activeProject.value.warehouse_data || {}),
          driver_name: form.nama_supir || '',
        };
      }
    }
    return res;
  },
  faktur: async (notify = true) => {
    if (!linkedOrder.value) recalculateFaktur();
    const cleanForm = { ...fakturForm.value, terbilang: formatTerbilang(fakturForm.value.total_harga || 0) };
    return persistDocumentForm('faktur', cleanForm, 'Dokumen Faktur berhasil disimpan.', notify);
  },
  kuitansi: async (notify = true) => {
    const rawVal = linkedOrder.value ? Number(activeProject.value.invoice_paid) : Number(String(kuitansiForm.value.jumlah || '').replace(/[^0-9]/g, '')) || 0;
    const cleanForm = { ...kuitansiForm.value, terbilang: formatTerbilang(rawVal) };
    return persistDocumentForm('kuitansi', cleanForm, 'Dokumen Kuitansi berhasil disimpan.', notify);
  },
  bukti_foto: async (notify = true) => {
    const payload = serializeBuktiFotoForm();
    const res = await persistDocumentForm('bukti_foto', payload, 'Lampiran Bukti Foto berhasil disimpan.', notify);
    const serverPhotos = res?.data?.form_data?.photos;
    if (Array.isArray(serverPhotos) && serverPhotos.some((p) => p?.file_path)) {
      const activeSeq = photoPreviewSeq;
      const targetProjectId = selectedProjectId.value;
      serverPhotos.forEach((saved, idx) => {
        const current = buktiFotoForm.value.photos?.[idx];
        if (!current) return;
        if (saved.file_path && current.data_url && !current.preview_url) {
          fetch(current.data_url).then((r) => r.blob()).then((blob) => {
            if (activeSeq !== photoPreviewSeq || selectedProjectId.value !== targetProjectId) return;
            if (current.preview_url) URL.revokeObjectURL(current.preview_url);
            current.preview_url = URL.createObjectURL(blob);
          }).catch(() => {});
        }
        if (saved.file_path) {
          current.file_path = saved.file_path;
          current.file_name = saved.file_name || '';
          current.data_url = '';
        }
      });
    }
    return res;
  },
};

async function saveByDocKey(docKey) {
  if (formBusy.value) return;
  isSavingDoc.value = true;
  try {
    return await saveHandlers[docKey]?.(true);
  } finally {
    isSavingDoc.value = false;
  }
}

async function handleSaveAndGenerate(docKey, format) {
  if (formBusy.value) return;
  const projectId = selectedProjectId.value;
  isGeneratingKey.value = docKey;
  try {
    await saveHandlers[docKey]?.(false);
    const formData = JSON.parse(JSON.stringify(getFormDataForDoc(docKey)));
    const fileFormat = format === 'pdf' ? 'pdf' : 'docx';
    await spjService.generateDocument(projectId, docKey, formData, fileFormat);
    await downloadActiveDocFile(docKey, fileFormat, projectId);
    await loadProjectData(projectId);
    toast.success(`Dokumen ${fileFormat === 'pdf' ? 'PDF' : 'Word'} berhasil dibuat dari data tersimpan.`);
  } catch (error) {
    toast.error(await documentError(error));
  } finally {
    isGeneratingKey.value = null;
  }
}

async function handleSingleGenerate(item) {
  if (isGeneratingKey.value || isBulkGenerating.value) return;
  const projectId = selectedProjectId.value;
  isGeneratingKey.value = item.doc_key;
  try {
    if (!item.hasGeneratedFile) await spjService.generateDocument(projectId, item.doc_key, item.form_data || {});
    await downloadActiveDocFile(item.doc_key, 'docx', projectId);
    await loadProjectData(projectId);
    toast.success(`Dokumen ${item.doc_name} berhasil diunduh.`);
  } catch (error) {
    toast.error(await documentError(error));
  } finally {
    isGeneratingKey.value = null;
  }
}

async function handleBulkGenerate() {
  if (!selectedDocKeys.value.length || isBulkGenerating.value || isGeneratingKey.value) return;
  isBulkGenerating.value = true;
  try {
    const res = await spjService.bulkGenerate(selectedProjectId.value, selectedDocKeys.value);
    if (res.success) {
      if (res.data?.failed_count) toast.error(res.message);
      else toast.success(res.message);
      await loadProjectData(selectedProjectId.value);
    }
  } catch (err) {
    toast.error(await documentError(err));
  } finally {
    isBulkGenerating.value = false;
  }
}

async function documentError(error) {
  let data = error.response?.data;
  if (data instanceof Blob) {
    try { data = JSON.parse(await data.text()); } catch { data = null; }
  }
  return data?.errors ? Object.values(data.errors).flat().join(' ') : data?.message || error.message || 'Dokumen gagal dibuat. Periksa data dan coba lagi.';
}

function triggerBlobDownload(response, fallbackFilename) {
  const disposition = response.headers['content-disposition'] || '';
  const match = disposition.match(/filename="?([^";]+)"?/i);
  const url = URL.createObjectURL(response.data);
  const link = document.createElement('a');
  link.href = url;
  link.download = match ? match[1] : fallbackFilename;
  document.body.appendChild(link);
  link.click();
  link.remove();
  setTimeout(() => URL.revokeObjectURL(url), 1000);
}

async function downloadActiveDocFile(docKey, format = 'docx', projectId = selectedProjectId.value) {
  const response = await spjService.downloadDocument(projectId, docKey, format);
  triggerBlobDownload(response, `${docKey}_${projectId}.${format}`);
}

async function downloadWithFeedback(docKey, format) {
  try { await downloadActiveDocFile(docKey, format); } catch (error) { toast.error(await documentError(error)); }
}

function openUploadExternalModal(item) {
  uploadDocItem.value = item;
  selectedUploadFile.value = null;
  uploadMeta.value = { doc_number: item.doc_number || '', doc_date: item.doc_date || '', notes: '' };
  showUploadModal.value = true;
}

function handleFileUploadChange(e) {
  const file = e.target.files[0];
  if (file) selectedUploadFile.value = file;
}

async function submitUploadExternal() {
  if (isUploading.value || !selectedUploadFile.value || !uploadDocItem.value) return;
  isUploading.value = true;
  try {
    const res = await spjService.uploadExternal(selectedProjectId.value, uploadDocItem.value.doc_key, selectedUploadFile.value, uploadMeta.value);
    if (res.success) {
      toast.success(res.message || 'Berkas eksternal berhasil diunggah.');
      showUploadModal.value = false;
      await loadProjectData(selectedProjectId.value);
    }
  } catch (err) {
    toast.error(await documentError(err));
  } finally {
    isUploading.value = false;
  }
}

async function openPdfPreview(item) {
  if (!item) return;
  releasePdfPreview();
  const request = pdfRequest;
  pdfDocItem.value = item;
  showPdfModal.value = true;
  isPdfLoading.value = true;
  try {
    const projectId = selectedProjectId.value;
    if (!item.hasGeneratedFile) {
      await spjService.generateDocument(projectId, item.doc_key, item.form_data || {}, 'pdf');
      if (selectedProjectId.value === projectId) await loadProjectData(projectId);
    }
    if (request !== pdfRequest) return;
    const response = await spjService.downloadDocument(projectId, item.doc_key, 'pdf');
    if (request === pdfRequest) pdfPreviewUrl.value = URL.createObjectURL(response.data);
  } catch (error) {
    const message = await documentError(error);
    if (request !== pdfRequest) return;
    showPdfModal.value = false;
    toast.error(error.response?.status === 404 && item.hasGeneratedFile ? 'PDF arsip belum tersedia. Buka form lalu buat ulang PDF.' : message);
  } finally {
    if (request === pdfRequest) isPdfLoading.value = false;
  }
}

function releasePdfPreview() {
  pdfRequest++;
  isPdfLoading.value = false;
  if (pdfPreviewUrl.value) URL.revokeObjectURL(pdfPreviewUrl.value);
  pdfPreviewUrl.value = '';
}

function printDocument() {
  try { pdfPreviewFrame.value?.contentWindow?.print(); } catch { toast.info('Gunakan Unduh PDF untuk menyimpan atau mencetak dokumen.'); }
}

function formatRupiah(value) {
  return 'Rp ' + Number(value || 0).toLocaleString('id-ID');
}

function formatNumber(value) {
  return Number(value || 0).toLocaleString('id-ID');
}

function formatFinanceStatus(status) {
  if (!status) return 'Belum tersedia';
  const s = String(status).trim().toUpperCase();
  if (s === 'MENUNGGU_PEMBAYARAN' || s === 'MENUNGGU PEMBAYARAN') return 'Menunggu Bayar';
  if (s === 'BELUM_DIBAYAR' || s === 'BELUM_LUNAS' || s === 'BELUM DIBAYAR') return 'Belum Lunas';
  if (s === 'LUNAS') return 'Lunas';
  if (s === 'SEBAGIAN' || s === 'DIBAYAR_SEBAGIAN') return 'Sebagian';
  return s.replace(/_/g, ' ').toLowerCase().replace(/\b\w/g, (c) => c.toUpperCase());
}

function formatFinanceStatusFull(status) {
  if (!status) return 'Belum tersedia';
  const s = String(status).trim().toUpperCase();
  if (s === 'MENUNGGU_PEMBAYARAN' || s === 'MENUNGGU PEMBAYARAN') return 'Menunggu Pembayaran';
  if (s === 'BELUM_DIBAYAR' || s === 'BELUM_LUNAS' || s === 'BELUM DIBAYAR') return 'Belum Lunas';
  if (s === 'LUNAS') return 'Lunas';
  if (s === 'SEBAGIAN' || s === 'DIBAYAR_SEBAGIAN') return 'Dibayar Sebagian';
  return s.replace(/_/g, ' ').toLowerCase().replace(/\b\w/g, (c) => c.toUpperCase());
}

function normalizeItems(items) {
  if (!Array.isArray(items) || items.length === 0) return [];
  return items.map((it) => {
    const itemName = it.item_name || it.component || it.name || it.code || '';
    const code = it.code || it.item_code || it.sku || '';
    const qty = Number(it.quantity ?? it.volume ?? it.qty ?? it.qty_sent ?? 0);
    const unit = it.unit || it.satuan || 'UNIT';
    const price = Number(it.price ?? it.price_offer ?? it.original_price ?? 0);
    const priceNego = Number(it.price_nego ?? it.nego_price ?? price);
    const subtotal = Number(it.subtotal ?? (qty * price));
    const subtotalNego = Number(it.subtotal_nego ?? (qty * priceNego));
    return {
      ...it,
      item_name: itemName,
      code,
      quantity: qty,
      volume: qty,
      unit,
      price,
      price_offer: price,
      price_nego: priceNego,
      nego_price: priceNego,
      subtotal,
      subtotal_nego: subtotalNego,
    };
  });
}

function getFormDataForDoc(docKey) {
  const forms = {
    cover_project: () => ({ ...coverProjectForm.value }),
    perencanaan: () => ({ ...perencanaanForm.value }),
    hps: () => ({ ...hpsForm.value }),
    spph: () => ({ ...spphForm.value }),
    penawaran: () => ({ ...penawaranForm.value }),
    klarifikasi_nego: () => ({ ...negoForm.value }),
    permintaan_penawaran: () => ({ ...suratPesananForm.value }),
    spk: () => ({ ...spkForm.value }),
    hasil_pemeriksaan: () => ({ ...hasilPemeriksaanForm.value }),
    bast_sekolah: () => ({ ...bastSekolahForm.value }),
    bast_company: () => ({ ...bastCompanyForm.value }),
    surat_jalan: () => ({ ...suratJalanForm.value }),
    faktur: () => ({ ...fakturForm.value }),
    kuitansi: () => ({ ...kuitansiForm.value }),
    bukti_foto: () => serializeBuktiFotoForm(),
  };
  return forms[docKey]?.() || {};
}
</script>
