<template>
  <!-- 1. COVER PROJECT (Hal. 1) -->
  <div v-if="view === 'edit_cover_project'" class="space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 pb-3">
      <div class="flex items-center gap-2">
        <FolderKanban class="h-6 w-6 text-alpharo-600" />
        <div>
          <h1 class="text-xl font-semibold text-slate-900">Sampul Surat Pertanggungjawaban (Cover SPJ)</h1>
          <p class="text-xs text-slate-500">Menampilkan 6 baris identitas sampul dan blok instansi sesuai halaman pertama cetakan SPJ.</p>
        </div>
      </div>
      <button type="button" class="ui-btn ui-btn-secondary ui-btn-sm" @click="$emit('back')">
        <ArrowLeft class="h-3.5 w-3.5" /><span>Kembali</span>
      </button>
    </div>

    <div class="ui-panel rounded-xl border border-slate-200 bg-white p-5 sm:p-6 space-y-5 text-xs">
      <div class="text-center space-y-2 border-b border-slate-100 pb-4">
        <img
          v-if="context.school.logoDataUrl"
          :src="context.school.logoDataUrl"
          alt="Logo sampul instansi"
          class="mx-auto h-16 w-16 object-contain"
        />
        <p class="text-base font-bold tracking-wide text-slate-900">SURAT PERTANGGUNGJAWABAN</p>
      </div>

      <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
        <div>
          <label for="spj-coverprojectform-customer-name" class="mb-1 block font-medium text-slate-600">Organisasi / SKPD</label>
          <input id="spj-coverprojectform-customer-name" type="text" v-model="coverForm.customer_name" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 font-semibold text-slate-900" />
        </div>
        <div>
          <label for="spj-coverprojectform-activity-name" class="mb-1 block font-medium text-slate-600">Kegiatan</label>
          <input id="spj-coverprojectform-activity-name" type="text" v-model="coverForm.activity_name" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 font-semibold text-slate-900" />
        </div>
        <div>
          <label for="spj-coverprojectform-project-name" class="mb-1 block font-medium text-slate-600">Rincian Kegiatan</label>
          <input id="spj-coverprojectform-project-name" type="text" v-model="coverForm.project_name" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 font-semibold text-slate-900" />
        </div>
        <div>
          <label for="spj-coverprojectform-account-code" class="mb-1 block font-medium text-slate-600">Kode Rekening</label>
          <input id="spj-coverprojectform-account-code" type="text" v-model="coverForm.account_code" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 font-semibold text-slate-900" />
        </div>
        <div>
          <label for="spj-coverprojectform-fiscal-year" class="mb-1 block font-medium text-slate-600">Tahun Anggaran</label>
          <input id="spj-coverprojectform-fiscal-year" type="text" v-model="coverForm.fiscal_year" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 font-semibold text-slate-900" />
        </div>
        <div>
          <label for="spj-coverprojectform-pelaksana" class="mb-1 block font-medium text-slate-600">Pelaksana</label>
          <input id="spj-coverprojectform-pelaksana" type="text" readonly :value="context.companyName" class="w-full rounded-lg border border-slate-300 bg-slate-100 px-3 py-2 font-bold text-slate-800" />
        </div>
      </div>

      <div>
        <label for="spj-coverprojectform-keterangan" class="mb-1 block font-medium text-slate-600">Catatan Tambahan Sampul (Opsional)</label>
        <textarea id="spj-coverprojectform-keterangan" v-model="coverForm.keterangan" rows="2" placeholder="Kosongkan bila tidak ada catatan tambahan pada sampul" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-slate-800"></textarea>
      </div>

      <div class="rounded-lg bg-slate-50/70 p-4 text-center space-y-0.5">
        <p class="text-xs font-semibold uppercase tracking-wide text-slate-500 mb-1">Kaki Sampul Instansi</p>
        <p class="font-medium text-slate-700">{{ context.school.governmentName }}</p>
        <p class="font-semibold text-slate-800">{{ context.school.departmentName }}</p>
        <p class="text-sm font-bold text-slate-900">{{ context.school.upperName }}</p>
        <p v-if="context.school.address !== '—'" class="text-slate-600">{{ context.school.address }}</p>
        <p class="font-semibold tracking-widest text-slate-700 uppercase pt-1">{{ context.city }}</p>
      </div>
    </div>

    <div class="flex flex-wrap items-center justify-end gap-2.5 border-t border-slate-200 pt-3">
      <button type="button" class="ui-btn ui-btn-word ui-btn-sm" :disabled="busy" @click="$emit('generate', 'cover_project', 'word')">
        <FileText class="h-4 w-4" /><span>Cetak Cover Word</span>
      </button>
      <button type="button" class="ui-btn ui-btn-pdf ui-btn-sm" :disabled="busy" @click="$emit('generate', 'cover_project', 'pdf')">
        <FileDown class="h-4 w-4" /><span>Cetak Cover PDF</span>
      </button>
      <button type="button" class="ui-btn ui-btn-secondary ui-btn-sm" @click="$emit('back')">Batal</button>
      <button type="button" :disabled="busy" class="ui-btn ui-btn-primary" @click="$emit('save', 'cover_project')">
        <CheckCircle2 class="h-4 w-4" /><span>Simpan</span>
      </button>
    </div>
  </div>

  <!-- 2. DOKUMEN PERENCANAAN + LAMPIRAN (Hal. 2 & Hal. 3 — Tanpa Kolom Harga/PPN) -->
  <div v-else-if="view === 'edit_perencanaan'" class="space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 pb-3">
      <div class="flex items-center gap-2">
        <ClipboardCheck class="h-6 w-6 text-alpharo-600" />
        <div>
          <h1 class="text-xl font-semibold text-slate-900">Dokumen Perencanaan & Lampiran</h1>
          <p class="text-xs text-slate-500">Mencetak 2 halaman: Tabel 6 Butir Perencanaan (Hal. 1) &amp; Lampiran Komponen tanpa harga (Hal. 2).</p>
        </div>
      </div>
      <button type="button" class="ui-btn ui-btn-secondary ui-btn-sm" @click="$emit('back')">
        <ArrowLeft class="h-3.5 w-3.5" /><span>Kembali</span>
      </button>
    </div>

    <SpjDocContextBar mode="school" :context="context" @edit-project="$emit('edit-project')" />

    <div class="ui-panel rounded-xl border border-slate-200 bg-white p-5 space-y-4 text-xs">
      <p class="text-sm font-bold text-slate-900">Halaman 1 — DOKUMEN PERENCANAAN</p>
      <div class="grid grid-cols-1 gap-4 md:grid-cols-3">
        <div>
          <label for="spj-perencanaanform-doc-date" class="mb-1 block font-medium text-slate-600">Tanggal Perencanaan *</label>
          <input id="spj-perencanaanform-doc-date" type="text" v-model="perencanaanForm.doc_date" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 font-semibold text-slate-900" />
        </div>
        <div>
          <label for="spj-perencanaanform-activity-name" class="mb-1 block font-medium text-slate-600">Nama Kegiatan Pengadaan</label>
          <input id="spj-perencanaanform-activity-name" type="text" v-model="perencanaanForm.activity_name" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 font-semibold text-slate-900" />
        </div>
        <div>
          <label for="spj-perencanaanform-category" class="mb-1 block font-medium text-slate-600">Kategori Pengadaan</label>
          <input id="spj-perencanaanform-category" type="text" :readonly="Boolean(linkedOrder)" v-model="perencanaanForm.category" placeholder="Pengadaan Barang" :class="['w-full rounded-lg border px-3 py-2 font-semibold', linkedOrder ? 'border-slate-200 bg-slate-100 text-slate-700 cursor-not-allowed' : 'border-slate-300 bg-white text-slate-900']" />
        </div>
      </div>

      <div class="overflow-x-auto">
        <table class="ui-table w-full border border-slate-200 border-collapse text-left text-xs">
          <thead class="border-b border-slate-200 bg-slate-50 font-semibold text-slate-700">
            <tr>
              <th class="w-12 p-2 text-center">NO</th>
              <th class="w-1/2 p-2">JENIS</th>
              <th class="p-2">KETERANGAN PADA CETAKAN</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-100">
            <tr><td class="p-2 text-center">1</td><td class="p-2">Jumlah barang/jasa</td><td class="p-2 font-medium text-slate-700">Terlampir</td></tr>
            <tr><td class="p-2 text-center">2</td><td class="p-2">Spesifikasi/ruang lingkup barang/jasa</td><td class="p-2 font-medium text-slate-700">Terlampir</td></tr>
            <tr>
              <td class="p-2 text-center">3</td>
              <td class="p-2"><label for="spj-perencanaanform-waktu-pelaksanaan">Waktu serah terima</label></td>
              <td class="p-2">
                <input id="spj-perencanaanform-waktu-pelaksanaan" type="text" v-model="perencanaanForm.waktu_pelaksanaan" :placeholder="context.refs.endDateLong" class="w-full rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 font-semibold text-slate-900" />
              </td>
            </tr>
            <tr>
              <td class="p-2 text-center">4</td>
              <td class="p-2"><label for="spj-perencanaanform-lokasi-pekerjaan">Lokasi serah terima</label></td>
              <td class="p-2">
                <input id="spj-perencanaanform-lokasi-pekerjaan" type="text" v-model="perencanaanForm.lokasi_pekerjaan" :placeholder="context.school.displayName" class="w-full rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 font-semibold text-slate-900" />
              </td>
            </tr>
            <tr>
              <td class="p-2 text-center">5</td>
              <td class="p-2"><label for="spj-perencanaanform-funding-source">Alokasi anggaran</label></td>
              <td class="p-2">
                <input id="spj-perencanaanform-funding-source" type="text" v-model="perencanaanForm.funding_source" class="w-full rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 font-semibold text-slate-900" />
              </td>
            </tr>
            <tr>
              <td class="p-2 text-center">6</td>
              <td class="p-2">Persyaratan Penyedia</td>
              <td class="p-2 text-slate-600">Perorangan/Badan Usaha: a. Akte Perusahaan · b. NPWP Perusahaan · c. NIB · d. SIUP · e. TDP</td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>

    <div class="ui-panel rounded-xl border border-slate-200 bg-white p-5 space-y-3 text-xs">
      <div class="flex flex-wrap items-center justify-between gap-2">
        <div>
          <p class="text-sm font-bold text-slate-900">Halaman 2 — LAMPIRAN DOKUMEN PERENCANAAN</p>
          <p class="text-slate-500">Sesuai laporan resmi, tabel lampiran perencanaan hanya memuat Komponen, Volume, dan Satuan.</p>
        </div>
        <button v-if="!linkedOrder" type="button" class="ui-btn ui-btn-tonal ui-btn-sm" @click="$emit('add-perencanaan-item')">
          <Plus class="h-3.5 w-3.5" /><span>Tambah Komponen</span>
        </button>
      </div>

      <div class="overflow-x-auto">
        <table class="ui-table w-full border border-slate-200 border-collapse text-left text-xs">
          <thead class="border-b border-slate-200 bg-slate-50 font-semibold text-slate-700">
            <tr>
              <th class="w-10 p-2 text-center">No.</th>
              <th class="p-2">Komponen</th>
              <th class="w-28 p-2 text-center">Volume</th>
              <th class="w-28 p-2 text-center">Satuan</th>
              <th v-if="!linkedOrder" class="w-14 p-2 text-center">Aksi</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-100">
            <tr v-for="(it, idx) in perencanaanForm.items" :key="idx" class="hover:bg-slate-50/50">
              <td class="p-2 text-center font-medium text-slate-500">{{ idx + 1 }}</td>
              <td class="p-2">
                <input type="text" v-model="it.item_name" :readonly="Boolean(linkedOrder)" :aria-label="`Nama barang baris ${idx + 1}`" placeholder="Nama spesifikasi barang" :class="['w-full rounded-lg border border-slate-300 px-2.5 py-1.5 font-medium text-slate-900', linkedOrder ? 'bg-slate-100 cursor-not-allowed' : 'bg-white']" />
              </td>
              <td class="p-2 text-center">
                <input type="number" min="1" v-model.number="it.quantity" :readonly="Boolean(linkedOrder)" :aria-label="`Jumlah baris ${idx + 1}`" :class="['w-24 rounded-lg border border-slate-300 px-2 py-1.5 text-center font-semibold text-slate-900', linkedOrder ? 'bg-slate-100 cursor-not-allowed' : 'bg-white']" />
              </td>
              <td class="p-2 text-center">
                <input type="text" v-model="it.unit" :readonly="Boolean(linkedOrder)" :aria-label="`Satuan baris ${idx + 1}`" placeholder="UNIT" :class="['w-24 rounded-lg border border-slate-300 px-2 py-1.5 text-center text-slate-800', linkedOrder ? 'bg-slate-100 cursor-not-allowed' : 'bg-white']" />
              </td>
              <td v-if="!linkedOrder" class="p-2 text-center">
                <button type="button" class="ui-btn ui-icon-btn ui-btn-danger-ghost" :aria-label="`Hapus barang baris ${idx + 1}`" @click="$emit('remove-perencanaan-item', idx)">
                  <Trash2 class="h-4 w-4" />
                </button>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>

    <SpjSignersPreview
      id-prefix="spj-perencanaan"
      v-model:nip="perencanaanForm.pic_nip"
      :columns="[{ dateLine: cityDate(perencanaanForm.doc_date), heading: 'Kepala Sekolah', name: context.signers.picName, editableNip: true }]"
    />

    <div class="flex flex-wrap items-center justify-end gap-2.5 border-t border-slate-200 pt-3">
      <button type="button" class="ui-btn ui-btn-word ui-btn-sm" :disabled="busy" @click="$emit('generate', 'perencanaan', 'word')">
        <FileText class="h-4 w-4" /><span>Cetak Perencanaan Word</span>
      </button>
      <button type="button" class="ui-btn ui-btn-pdf ui-btn-sm" :disabled="busy" @click="$emit('generate', 'perencanaan', 'pdf')">
        <FileDown class="h-4 w-4" /><span>Cetak Perencanaan PDF</span>
      </button>
      <button type="button" class="ui-btn ui-btn-secondary ui-btn-sm" @click="$emit('back')">Batal</button>
      <button type="button" :disabled="busy" class="ui-btn ui-btn-primary" @click="$emit('save', 'perencanaan')">
        <CheckCircle2 class="h-4 w-4" /><span>Simpan</span>
      </button>
    </div>
  </div>

  <!-- 3. HARGA PERKIRAAN SENDIRI / HPS (Hal. 4) -->
  <div v-else-if="view === 'edit_hps'" class="space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 pb-3">
      <div class="flex items-center gap-2">
        <Calculator class="h-6 w-6 text-alpharo-600" />
        <div>
          <h1 class="text-xl font-semibold text-slate-900">Harga Perkiraan Sendiri (HPS)</h1>
          <p class="text-xs text-slate-500">Menampilkan 5 baris identitas anggaran dan tabel 8 kolom Netto/PPN/Bruto sesuai cetakan HPS.</p>
        </div>
      </div>
      <button type="button" class="ui-btn ui-btn-secondary ui-btn-sm" @click="$emit('back')">
        <ArrowLeft class="h-3.5 w-3.5" /><span>Kembali</span>
      </button>
    </div>

    <SpjDocContextBar mode="school" :context="context" @edit-project="$emit('edit-project')" />

    <div class="ui-panel rounded-xl border border-slate-200 bg-white p-5 space-y-4 text-xs">
      <div class="grid grid-cols-1 gap-4 md:grid-cols-3">
        <div>
          <label for="spj-hpsform-activity-name" class="mb-1 block font-medium text-slate-600">Nama Kegiatan</label>
          <input id="spj-hpsform-activity-name" type="text" v-model="hpsForm.activity_name" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 font-semibold text-slate-900" />
        </div>
        <div>
          <label for="spj-hpsform-sub-activity" class="mb-1 block font-medium text-slate-600">Nama Pekerjaan</label>
          <input id="spj-hpsform-sub-activity" type="text" v-model="hpsForm.activity_detail" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 font-semibold text-slate-900" />
        </div>
        <div>
          <label for="spj-hpsform-doc-date" class="mb-1 block font-medium text-slate-600">Tanggal Penetapan *</label>
          <input id="spj-hpsform-doc-date" type="text" v-model="hpsForm.doc_date" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 font-semibold text-slate-900" />
        </div>
        <div>
          <label for="spj-hpsform-pagu" class="mb-1 block font-medium text-slate-600">Pagu Anggaran (Rp)</label>
          <input id="spj-hpsform-pagu" type="number" min="0" v-model.number="hpsForm.budget_ceiling" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 font-semibold text-slate-900" />
        </div>
        <div>
          <label for="spj-hpsform-account-code" class="mb-1 block font-medium text-slate-600">No. Rekening</label>
          <input id="spj-hpsform-account-code" type="text" v-model="hpsForm.account_code" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 font-semibold text-slate-900" />
        </div>
        <div>
          <label for="spj-hpsform-funding-source" class="mb-1 block font-medium text-slate-600">Sumber Dana</label>
          <input id="spj-hpsform-funding-source" type="text" v-model="hpsForm.funding_source" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 font-semibold text-slate-900" />
        </div>
      </div>

      <SpjTaxItemsTable
        title="Tabel Harga Perkiraan Sendiri (8 Kolom Sesuai Laporan)"
        :items="hpsForm.items"
        :editable="!linkedOrder"
        @add-row="$emit('add-hps-item')"
        @remove-row="$emit('remove-hps-item', $event)"
      />
    </div>

    <SpjSignersPreview
      id-prefix="spj-hps"
      v-model:nip="hpsForm.pic_nip"
      :columns="[{ heading: 'Mengetahui, Kepala Sekolah', name: context.signers.picName, editableNip: true }]"
    />

    <div class="flex flex-wrap items-center justify-end gap-2.5 border-t border-slate-200 pt-3">
      <button type="button" class="ui-btn ui-btn-word ui-btn-sm" :disabled="busy" @click="$emit('generate', 'hps', 'word')">
        <FileText class="h-4 w-4" /><span>Cetak HPS Word</span>
      </button>
      <button type="button" class="ui-btn ui-btn-pdf ui-btn-sm" :disabled="busy" @click="$emit('generate', 'hps', 'pdf')">
        <FileDown class="h-4 w-4" /><span>Cetak HPS PDF</span>
      </button>
      <button type="button" class="ui-btn ui-btn-secondary ui-btn-sm" @click="$emit('back')">Batal</button>
      <button type="button" :disabled="busy" class="ui-btn ui-btn-primary" @click="$emit('save', 'hps')">Simpan</button>
    </div>
  </div>

  <!-- 4. SPPH — Permintaan Penawaran Harga (Hal. 5) -->
  <div v-else-if="view === 'edit_spph'" class="space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 pb-3">
      <div class="flex items-center gap-2">
        <Mail class="h-6 w-6 text-alpharo-600" />
        <div>
          <h1 class="text-xl font-semibold text-slate-900">Surat Permintaan Penawaran Harga (SPPH)</h1>
          <p class="text-xs text-slate-500">Surat resmi sekolah kepada penyedia beserta daftar kebutuhan barang tanpa kolom harga.</p>
        </div>
      </div>
      <button type="button" class="ui-btn ui-btn-secondary ui-btn-sm" @click="$emit('back')">
        <ArrowLeft class="h-3.5 w-3.5" /><span>Kembali</span>
      </button>
    </div>

    <SpjDocContextBar mode="school" :context="context" @edit-project="$emit('edit-project')" />

    <div class="ui-panel rounded-xl border border-slate-200 bg-white p-5 space-y-4 text-xs">
      <div class="grid grid-cols-1 gap-4 md:grid-cols-12">
        <div class="md:col-span-7 grid grid-cols-1 sm:grid-cols-2 gap-3">
          <div>
            <label for="spj-spphform-doc-number" class="mb-1 block font-medium text-slate-600">Nomor Surat SPPH</label>
            <input id="spj-spphform-doc-number" type="text" v-model="spphForm.doc_number" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 font-semibold text-slate-900" />
          </div>
          <div>
            <label for="spj-spphform-doc-date" class="mb-1 block font-medium text-slate-600">Tanggal Surat *</label>
            <input id="spj-spphform-doc-date" type="text" v-model="spphForm.doc_date" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 font-semibold text-slate-900" />
          </div>
          <div class="sm:col-span-2 rounded-lg bg-slate-50/70 px-3 py-2 text-slate-600">
            Sifat: <strong class="text-slate-800">Biasa</strong> · Lampiran: <strong class="text-slate-800">-</strong> · Perihal: <strong class="text-slate-800">Permintaan Penawaran Harga</strong>
          </div>
        </div>
        <div class="md:col-span-5 rounded-lg bg-slate-50/70 p-3 space-y-0.5">
          <p class="text-slate-500">{{ cityDate(spphForm.doc_date) }}</p>
          <p class="font-semibold text-slate-800 pt-1">Kepada: {{ context.companyName }}</p>
          <p class="text-slate-600">Ruko Cibubur Indah Blok B No. 6, Jl. Lapangan Tembak Cibubur - Jakarta Timur</p>
        </div>
      </div>

      <div>
        <label for="spj-spphform-content" class="mb-1 block font-medium text-slate-600">Dengan hormat, (Narasi Pembuka SPPH)</label>
        <textarea id="spj-spphform-content" v-model="spphForm.content" rows="3" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 leading-relaxed text-slate-800"></textarea>
      </div>

      <div class="space-y-2">
        <div class="flex items-center justify-between">
          <p class="font-semibold text-slate-800">Daftar Kebutuhan Barang yang Diminta</p>
          <button v-if="!linkedOrder" type="button" class="ui-btn ui-btn-tonal ui-btn-sm" @click="$emit('add-spph-item')">
            <Plus class="h-3.5 w-3.5" /><span>Tambah Barang</span>
          </button>
        </div>
        <div class="overflow-x-auto">
          <table class="ui-table w-full border border-slate-200 border-collapse text-left text-xs">
            <thead class="border-b border-slate-200 bg-slate-50 font-semibold text-slate-700">
              <tr>
                <th class="w-10 p-2 text-center">No.</th>
                <th class="p-2">Komponen</th>
                <th class="w-28 p-2 text-center">Volume</th>
                <th class="w-28 p-2 text-center">Satuan</th>
                <th v-if="!linkedOrder" class="w-14 p-2 text-center">Aksi</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
              <tr v-for="(it, idx) in spphForm.items" :key="idx" class="hover:bg-slate-50/50">
                <td class="p-2 text-center font-medium text-slate-500">{{ idx + 1 }}</td>
                <td class="p-2">
                  <input type="text" :readonly="linkedOrder" v-model="it.item_name" :aria-label="`Nama barang baris ${idx + 1}`" placeholder="Nama barang / spesifikasi" class="w-full rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 font-medium text-slate-900" />
                </td>
                <td class="p-2 text-center">
                  <input type="number" :readonly="linkedOrder" min="1" v-model.number="it.quantity" :aria-label="`Jumlah baris ${idx + 1}`" class="w-24 rounded-lg border border-slate-300 bg-white px-2 py-1.5 text-center font-semibold text-slate-900" />
                </td>
                <td class="p-2 text-center">
                  <input type="text" :readonly="linkedOrder" v-model="it.unit" :aria-label="`Satuan baris ${idx + 1}`" placeholder="UNIT" class="w-24 rounded-lg border border-slate-300 bg-white px-2 py-1.5 text-center text-slate-800" />
                </td>
                <td v-if="!linkedOrder" class="p-2 text-center">
                  <button type="button" class="ui-btn ui-icon-btn ui-btn-danger-ghost" :aria-label="`Hapus barang baris ${idx + 1}`" @click="$emit('remove-spph-item', idx)">
                    <Trash2 class="h-4 w-4" />
                  </button>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>

      <p class="rounded-lg bg-slate-50/70 p-3 text-slate-600 leading-relaxed">
        Untuk itu kami mohon kepada saudara untuk dapat mengirimkan spesifikasi yang lebih rinci, mengenai daftar harga, serta sistem pembayarannya. Perihal pemesanan barang tersebut, akan segera kami lakukan setelah mendapatkan informasi kembali dari saudara. Atas perhatiannya kami ucapkan terima kasih.
      </p>
    </div>

    <SpjSignersPreview
      id-prefix="spj-spph"
      v-model:nip="spphForm.pic_nip"
      :columns="[{ heading: 'Kepala Sekolah', name: context.signers.picName, editableNip: true }]"
    />

    <div class="flex flex-wrap items-center justify-end gap-2.5 border-t border-slate-200 pt-3">
      <button type="button" class="ui-btn ui-btn-word ui-btn-sm" :disabled="busy" @click="$emit('generate', 'spph', 'word')">
        <FileText class="h-4 w-4" /><span>Cetak SPPH Word</span>
      </button>
      <button type="button" class="ui-btn ui-btn-pdf ui-btn-sm" :disabled="busy" @click="$emit('generate', 'spph', 'pdf')">
        <FileDown class="h-4 w-4" /><span>Cetak SPPH PDF</span>
      </button>
      <button type="button" class="ui-btn ui-btn-secondary ui-btn-sm" @click="$emit('back')">Batal</button>
      <button type="button" :disabled="busy" class="ui-btn ui-btn-primary" @click="$emit('save', 'spph')">
        <CheckCircle2 class="h-4 w-4" /><span>Simpan</span>
      </button>
    </div>
  </div>

  <!-- 5. SURAT PENAWARAN HARGA — Alpharo (Hal. 6) -->
  <div v-else-if="view === 'edit_penawaran'" class="space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 pb-3">
      <div class="flex items-center gap-2">
        <Send class="h-6 w-6 text-alpharo-600" />
        <div>
          <h1 class="text-xl font-semibold text-slate-900">Surat Penawaran Harga</h1>
          <p class="text-xs text-slate-500">Kop resmi CV. Alpharo Artha Jaya beserta narasi penawaran dan tabel rincian 8 kolom.</p>
        </div>
      </div>
      <button type="button" class="ui-btn ui-btn-secondary ui-btn-sm" @click="$emit('back')">
        <ArrowLeft class="h-3.5 w-3.5" /><span>Kembali</span>
      </button>
    </div>

    <SpjDocContextBar mode="alpharo" :context="context" :doc-date="penawaranForm.doc_date" />

    <div class="ui-panel rounded-xl border border-slate-200 bg-white p-5 space-y-4 text-xs">
      <div class="grid grid-cols-1 gap-4 md:grid-cols-3">
        <div>
          <label for="spj-penawaranform-doc-number" class="mb-1 block font-medium text-slate-600">Nomor Surat Penawaran</label>
          <input id="spj-penawaranform-doc-number" type="text" v-model="penawaranForm.doc_number" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 font-semibold text-slate-900" />
        </div>
        <div>
          <label for="spj-penawaranform-doc-date" class="mb-1 block font-medium text-slate-600">Tanggal</label>
          <input id="spj-penawaranform-doc-date" type="text" v-model="penawaranForm.doc_date" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 font-semibold text-slate-900" />
        </div>
        <div class="rounded-lg bg-slate-50/70 px-3 py-2 flex items-center text-slate-600">
          Perihal: <strong class="ml-1 text-slate-900">Surat Penawaran Harga</strong>
        </div>
      </div>

      <div>
        <label for="spj-penawaranform-content" class="mb-1 block font-medium text-slate-600">Dengan Hormat, (Isi Narasi Surat Penawaran)</label>
        <textarea id="spj-penawaranform-content" v-model="penawaranForm.content" rows="3" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 leading-relaxed text-slate-800"></textarea>
      </div>

      <SpjTaxItemsTable
        title="Rincian Penawaran Harga (8 Kolom Sesuai Laporan)"
        :sub-header="context.subActivity.toUpperCase()"
        :items="projectItems"
        :editable="false"
        price-field="price_offer"
      />

      <div class="rounded-lg bg-slate-50/70 p-3 text-slate-600 space-y-1">
        <p class="font-semibold text-slate-700">Keterangan pada Surat Penawaran:</p>
        <p>• Harga tersebut sudah termasuk PPN dan biaya pengiriman ke lokasi.</p>
        <p>• Penawaran ini berlaku selama 14 (empat belas) hari kalender sejak tanggal surat ini.</p>
      </div>
    </div>

    <SpjSignersPreview :columns="[{ heading: 'Hormat kami,', org: context.companyName, name: context.signers.directorName, sub: context.signers.directorTitle }]" />

    <div class="flex flex-wrap items-center justify-end gap-2.5 border-t border-slate-200 pt-3">
      <button type="button" class="ui-btn ui-btn-word ui-btn-sm" :disabled="busy" @click="$emit('generate', 'penawaran', 'word')">
        <FileText class="h-4 w-4" /><span>Cetak Penawaran Word</span>
      </button>
      <button type="button" class="ui-btn ui-btn-pdf ui-btn-sm" :disabled="busy" @click="$emit('generate', 'penawaran', 'pdf')">
        <FileDown class="h-4 w-4" /><span>Cetak Penawaran PDF</span>
      </button>
      <button type="button" class="ui-btn ui-btn-secondary ui-btn-sm" @click="$emit('back')">Batal</button>
      <button type="button" :disabled="busy" class="ui-btn ui-btn-primary" @click="$emit('save', 'penawaran')">Simpan</button>
    </div>
  </div>

  <!-- 6. UNDANGAN KLARIFIKASI & DOKUMEN HASIL NEGOSIASI (Hal. 7 & Hal. 8) -->
  <div v-else-if="view === 'edit_nego'" class="space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 pb-3">
      <div class="flex items-center gap-2">
        <MessageSquare class="h-6 w-6 text-alpharo-600" />
        <div>
          <h1 class="text-xl font-semibold text-slate-900">Undangan Klarifikasi & Dokumen Hasil Negosiasi</h1>
          <p class="text-xs text-slate-500">Mencetak 2 halaman: Surat Undangan Klarifikasi (Hal. 1) &amp; Berita Acara Hasil Negosiasi (Hal. 2).</p>
        </div>
      </div>
      <button type="button" class="ui-btn ui-btn-secondary ui-btn-sm" @click="$emit('back')">
        <ArrowLeft class="h-3.5 w-3.5" /><span>Kembali</span>
      </button>
    </div>

    <SpjDocContextBar mode="school" :context="context" @edit-project="$emit('edit-project')" />

    <div class="ui-panel rounded-xl border border-slate-200 bg-white p-5 space-y-4 text-xs">
      <p class="text-sm font-bold text-slate-900">Halaman 1 — UNDANGAN KLARIFIKASI</p>
      <p class="text-slate-600">
        Merujuk Surat Penawaran Nomor <strong class="text-slate-800">{{ context.refs.penawaranNumber }}</strong> tanggal <strong class="text-slate-800">{{ context.refs.penawaranDateLong }}</strong>.
      </p>
      <div class="grid grid-cols-1 gap-4 md:grid-cols-4">
        <div>
          <label for="spj-negoform-doc-number" class="mb-1 block font-medium text-slate-600">Nomor Undangan/Nego</label>
          <input id="spj-negoform-doc-number" type="text" v-model="negoForm.doc_number" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 font-semibold text-slate-900" />
        </div>
        <div>
          <label for="spj-negoform-doc-date" class="mb-1 block font-medium text-slate-600">Tanggal Undangan &amp; Nego</label>
          <input id="spj-negoform-doc-date" type="text" v-model="negoForm.doc_date" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 font-semibold text-slate-900" />
        </div>
        <div>
          <label for="spj-negoform-jam-negosiasi" class="mb-1 block font-medium text-slate-600">Waktu Undangan</label>
          <input id="spj-negoform-jam-negosiasi" type="text" v-model="negoForm.jam_negosiasi" placeholder="Pukul 09.00 WIB - selesai" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 font-semibold text-slate-900" />
        </div>
        <div>
          <label for="spj-negoform-tempat" class="mb-1 block font-medium text-slate-600">Tempat Klarifikasi</label>
          <input id="spj-negoform-tempat" type="text" v-model="negoForm.tempat_negosiasi" :placeholder="context.school.displayName" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 font-semibold text-slate-900" />
        </div>
      </div>
    </div>

    <div class="ui-panel rounded-xl border border-slate-200 bg-white p-5 space-y-4 text-xs">
      <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
          <p class="text-sm font-bold text-slate-900">Halaman 2 — DOKUMEN HASIL NEGOSIASI</p>
          <p class="text-slate-500">Calon Penyedia: {{ context.companyName }} · Tanggal Terima Barang/Jasa: {{ context.refs.endDateLong }}</p>
        </div>
        <div class="w-full sm:w-64">
          <label for="spj-negoform-nego-result" class="mb-1 block font-medium text-slate-600">Hasil Negosiasi</label>
          <input id="spj-negoform-nego-result" type="text" v-model="negoForm.nego_result" placeholder="Sepakat" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-1.5 font-semibold text-slate-900" />
        </div>
      </div>

      <div class="overflow-x-auto">
        <table class="ui-table-wide ui-table w-full border border-slate-200 border-collapse text-left text-xs">
          <thead class="border-b border-slate-200 bg-slate-50 font-semibold text-slate-700">
            <tr>
              <th class="w-10 p-2 text-center">No</th>
              <th class="p-2">Nama Barang dan Spesifikasi</th>
              <th class="w-20 p-2 text-center">Jumlah (QTY)</th>
              <th class="w-20 p-2 text-center">Satuan</th>
              <th class="w-32 p-2 text-right">Harga Penawaran</th>
              <th class="w-36 p-2 text-right">Harga Negosiasi</th>
              <th class="w-28 p-2 text-center">Keterangan</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-100">
            <tr v-for="(it, idx) in (negoForm.items || [])" :key="idx">
              <td class="p-2 text-center font-medium text-slate-500">{{ idx + 1 }}</td>
              <td class="p-2 font-medium text-slate-900">{{ it.item_name }}</td>
              <td class="p-2 text-center font-semibold text-slate-900">{{ it.quantity }}</td>
              <td class="p-2 text-center text-slate-700">{{ it.unit || 'UNIT' }}</td>
              <td class="p-2 text-right text-slate-600 tabular-nums">{{ formatRupiah(it.original_price) }}</td>
              <td class="p-2 text-right">
                <input
                  type="number"
                  min="0"
                  :readonly="linkedOrder"
                  v-model.number="it.nego_price"
                  :aria-label="`Harga negosiasi baris ${idx + 1}`"
                  class="w-32 rounded-lg border border-slate-300 bg-white px-2 py-1 text-right font-semibold text-slate-900"
                />
              </td>
              <td class="p-2 text-center font-semibold text-green-700">Disetujui</td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>

    <SpjSignersPreview
      id-prefix="spj-nego"
      v-model:nip="negoForm.pic_nip"
      :columns="[
        { heading: 'Penyedia,', org: context.companyName, name: context.signers.directorName, sub: context.signers.directorTitle },
        { dateLine: cityDate(negoForm.doc_date), heading: 'Pelaksana, Kepala Sekolah', name: context.signers.picName, editableNip: true },
      ]"
    />

    <div class="flex flex-wrap items-center justify-end gap-2.5 border-t border-slate-200 pt-3">
      <button type="button" class="ui-btn ui-btn-word ui-btn-sm" :disabled="busy" @click="$emit('generate', 'klarifikasi_nego', 'word')">
        <FileText class="h-4 w-4" /><span>Cetak Nego Word</span>
      </button>
      <button type="button" class="ui-btn ui-btn-pdf ui-btn-sm" :disabled="busy" @click="$emit('generate', 'klarifikasi_nego', 'pdf')">
        <FileDown class="h-4 w-4" /><span>Cetak Nego PDF</span>
      </button>
      <button type="button" class="ui-btn ui-btn-secondary ui-btn-sm" @click="$emit('back')">Batal</button>
      <button type="button" :disabled="busy" class="ui-btn ui-btn-primary" @click="$emit('save', 'klarifikasi_nego')">Simpan</button>
    </div>
  </div>
</template>

<script setup>
import {
  ArrowLeft,
  Calculator,
  CheckCircle2,
  ClipboardCheck,
  FileDown,
  FileText,
  FolderKanban,
  Mail,
  MessageSquare,
  Plus,
  Send,
  Trash2,
} from 'lucide-vue-next';
import SpjDocContextBar from './SpjDocContextBar.vue';
import SpjTaxItemsTable from './SpjTaxItemsTable.vue';
import SpjSignersPreview from './SpjSignersPreview.vue';
import { formatIndonesianDateParts } from '../../utils/spjReportModel';

const props = defineProps({
  view: { type: String, required: true },
  context: { type: Object, required: true },
  linkedOrder: { type: Boolean, default: false },
  busy: { type: Boolean, default: false },
  projectItems: { type: Array, default: () => [] },
  coverForm: { type: Object, required: true },
  perencanaanForm: { type: Object, required: true },
  hpsForm: { type: Object, required: true },
  spphForm: { type: Object, required: true },
  penawaranForm: { type: Object, required: true },
  negoForm: { type: Object, required: true },
});

defineEmits([
  'back',
  'edit-project',
  'save',
  'generate',
  'add-perencanaan-item',
  'remove-perencanaan-item',
  'add-hps-item',
  'remove-hps-item',
  'add-spph-item',
  'remove-spph-item',
]);

const formatRupiah = (v) => `Rp ${Number(v || 0).toLocaleString('id-ID')}`;
const cityDate = (d) => `${props.context.city}, ${formatIndonesianDateParts(d).full}`;
</script>
