<template>
  <!-- 12. SURAT JALAN — Alpharo (Hal. 15) -->
  <div v-if="view === 'edit_surat_jalan'" class="space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 pb-3">
      <div class="flex items-center gap-2">
        <Truck class="h-6 w-6 text-alpharo-600" />
        <div>
          <h1 class="text-xl font-semibold text-slate-900">Surat Jalan</h1>
          <p class="text-xs text-slate-500">Kop CV. Alpharo Artha Jaya beserta tabel pengiriman barang (Nama Barang, Volume, Satuan, Ceklist √).</p>
        </div>
      </div>
      <button type="button" class="ui-btn ui-btn-secondary ui-btn-sm" @click="$emit('back')">
        <ArrowLeft class="h-3.5 w-3.5" /><span>Kembali</span>
      </button>
    </div>

    <SpjDocContextBar mode="alpharo" :context="context" :doc-date="suratJalanForm.doc_date" />

    <div class="ui-panel rounded-xl border border-slate-200 bg-white p-5 space-y-4 text-xs">
      <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
        <div>
          <label for="spj-suratjalanform-doc-number" class="mb-1 block font-medium text-slate-600">Nomor Surat Jalan</label>
          <input id="spj-suratjalanform-doc-number" type="text" v-model="suratJalanForm.doc_number" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 font-semibold text-slate-900" />
        </div>
        <div>
          <label for="spj-suratjalanform-doc-date" class="mb-1 block font-medium text-slate-600">Tanggal</label>
          <input id="spj-suratjalanform-doc-date" type="text" placeholder="dd/mm/yyyy (mis. 31/12/2026)" v-model="suratJalanForm.doc_date" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 font-semibold text-slate-900" />
        </div>
        <div>
          <label for="spj-suratjalanform-nama-supir" class="mb-1 block font-medium text-slate-600">Nama Supir / Pengantar</label>
          <select
            id="spj-suratjalanform-nama-supir"
            v-model="suratJalanForm.nama_supir"
            :disabled="isDriverLocked"
            class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 font-semibold text-slate-900 disabled:bg-slate-50 disabled:text-slate-600"
          >
            <option value="">-- Pilih Driver --</option>
            <option v-for="opt in driverOptions" :key="opt.value" :value="opt.value">
              {{ opt.label }}
            </option>
          </select>
        </div>
      </div>

      <p class="rounded-lg bg-slate-50/70 px-3.5 py-2.5 text-slate-700">
        Bersama surat ini kami kirimkan barang sesuai dengan Surat Pesanan dari <strong>{{ context.school.displayName }}</strong> dalam rangka kegiatan <strong>{{ context.activityWithSub }}</strong> Tahun Anggaran <strong>{{ context.fiscalYear }}</strong>:
      </p>

      <div class="space-y-2">
        <div class="flex items-center justify-between">
          <p class="font-semibold text-slate-800">Daftar Barang yang Dikirim</p>
          <button v-if="!linkedOrder" type="button" class="ui-btn ui-btn-tonal ui-btn-sm" @click="$emit('add-sj-item')">
            <Plus class="h-3.5 w-3.5" /><span>Tambah Barang</span>
          </button>
        </div>
        <div class="overflow-x-auto">
          <table class="ui-table w-full border border-slate-200 border-collapse text-left text-xs">
            <thead class="border-b border-slate-200 bg-slate-50 font-semibold text-slate-700">
              <tr>
                <th class="w-10 p-2 text-center">No</th>
                <th class="p-2">Nama Barang dan Spesifikasi</th>
                <th class="w-28 p-2 text-center">Volume</th>
                <th class="w-28 p-2 text-center">Satuan</th>
                <th class="w-24 p-2 text-center">Keterangan</th>
                <th v-if="!linkedOrder" class="w-14 p-2 text-center">Aksi</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
              <tr v-for="(it, idx) in suratJalanForm.items" :key="idx" class="hover:bg-slate-50/50">
                <td class="p-2 text-center font-medium text-slate-500">{{ idx + 1 }}</td>
                <td class="p-2">
                  <input type="text" :readonly="linkedOrder" v-model="it.code" :aria-label="`Nama atau kode barang baris ${idx + 1}`" placeholder="Nama / spesifikasi barang" class="w-full rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 font-medium text-slate-900" />
                </td>
                <td class="p-2 text-center">
                  <input type="number" :readonly="linkedOrder" min="1" v-model.number="it.qty_sent" :aria-label="`Jumlah kirim baris ${idx + 1}`" class="w-24 rounded-lg border border-slate-300 bg-white px-2 py-1.5 text-center font-semibold text-slate-900" />
                </td>
                <td class="p-2 text-center">
                  <input type="text" :readonly="linkedOrder" v-model="it.unit" :aria-label="`Satuan baris ${idx + 1}`" placeholder="UNIT" class="w-24 rounded-lg border border-slate-300 bg-white px-2 py-1.5 text-center text-slate-800" />
                </td>
                <td class="p-2 text-center font-bold text-green-700">√</td>
                <td v-if="!linkedOrder" class="p-2 text-center">
                  <button type="button" class="ui-btn ui-icon-btn ui-btn-danger-ghost" :aria-label="`Hapus barang baris ${idx + 1}`" @click="$emit('remove-sj-item', idx)">
                    <Trash2 class="h-4 w-4" />
                  </button>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </div>

    <SpjSignersPreview :columns="[
      { heading: 'Penerima Barang/Jasa', org: context.school.displayName, name: context.signers.picName },
      { heading: 'Pengirim Barang/Jasa', org: context.companyName, name: suratJalanForm.nama_supir || '........................', sub: 'Driver' },
    ]" />

    <div class="flex flex-wrap items-center justify-end gap-2.5 border-t border-slate-200 pt-3">
      <button type="button" class="ui-btn ui-btn-tonal ui-btn-sm" :disabled="busy" @click="$emit('generate', 'surat_jalan', 'word')">
        <Sparkles class="h-4 w-4" /><span>Cetak SJ Word</span>
      </button>
      <button type="button" class="ui-btn ui-btn-tonal ui-btn-sm" :disabled="busy" @click="$emit('generate', 'surat_jalan', 'pdf')">
        <Printer class="h-4 w-4" /><span>Cetak SJ PDF</span>
      </button>
      <button type="button" class="ui-btn ui-btn-secondary ui-btn-sm" @click="$emit('back')">Batal</button>
      <button type="button" :disabled="busy" class="ui-btn ui-btn-primary" @click="$emit('save', 'surat_jalan')">Simpan</button>
    </div>
  </div>

  <!-- 13. FAKTUR — Alpharo (Hal. 16) -->
  <div v-else-if="view === 'edit_faktur'" class="space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 pb-3">
      <div class="flex items-center gap-2">
        <Receipt class="h-6 w-6 text-alpharo-600" />
        <div>
          <h1 class="text-xl font-semibold text-slate-900">Faktur Penjualan</h1>
          <p class="text-xs text-slate-500">Faktur resmi CV. Alpharo Artha Jaya beserta tabel 8 kolom Netto/PPN/Bruto dan rekening Bank DKI Jakarta.</p>
        </div>
      </div>
      <button type="button" class="ui-btn ui-btn-secondary ui-btn-sm" @click="$emit('back')">
        <ArrowLeft class="h-3.5 w-3.5" /><span>Kembali</span>
      </button>
    </div>

    <SpjDocContextBar mode="alpharo" :context="context" :doc-date="fakturForm.doc_date" />

    <div class="ui-panel rounded-xl border border-slate-200 bg-white p-5 space-y-4 text-xs">
      <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
        <div>
          <label for="spj-fakturform-doc-number" class="mb-1 block font-medium text-slate-600">Nomor Faktur</label>
          <input
            id="spj-fakturform-doc-number"
            type="text"
            :readonly="linkedOrder && Boolean(activeProject?.finance_data?.invoice_number)"
            v-model="fakturForm.doc_number"
            class="w-full rounded-lg border border-slate-300 bg-slate-50 px-3 py-2 font-semibold text-slate-900"
          />
        </div>
        <div>
          <label for="spj-fakturform-doc-date" class="mb-1 block font-medium text-slate-600">Tanggal *</label>
          <input
            id="spj-fakturform-doc-date"
            type="text"
            :readonly="linkedOrder && Boolean(activeProject?.finance_data?.invoice_date)"
            v-model="fakturForm.doc_date"
            class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 font-semibold text-slate-900"
          />
        </div>
      </div>

      <SpjTaxItemsTable
        title="Rincian Faktur (8 Kolom Sesuai Laporan)"
        :sub-header="context.subActivity.toUpperCase()"
        :items="fakturForm.items"
        :editable="!linkedOrder"
        name-key="code"
        name-placeholder="Nama barang"
        name-aria-prefix="Nama atau kode barang"
        add-label="Tambah Baris"
        :override-subtotal="linkedOrder ? fakturForm.subtotal : null"
        :override-vat="linkedOrder ? fakturForm.ppn : null"
        :override-gross="linkedOrder ? fakturForm.total_harga : null"
        @add-row="$emit('add-faktur-item')"
        @remove-row="$emit('remove-faktur-item', $event)"
        @recalculate="$emit('recalculate-faktur')"
      />

      <div class="rounded-lg bg-slate-50/70 p-3.5 text-xs">
        <p class="font-semibold text-slate-800">Informasi Rekening Pembayaran pada Faktur:</p>
        <p class="mt-1 text-slate-700">
          Bank: <strong>{{ alpharoInfo.bankName }}</strong> · Nomor Rekening: <strong class="font-mono">{{ alpharoInfo.bankAccount }}</strong> · Atas Nama: <strong>{{ alpharoInfo.bankHolder }}</strong>
        </p>
      </div>
    </div>

    <SpjSignersPreview :columns="[{ heading: context.companyName, name: context.signers.directorName, sub: context.signers.directorTitle }]" />

    <div class="flex flex-wrap items-center justify-end gap-2.5 border-t border-slate-200 pt-3">
      <button type="button" class="ui-btn ui-btn-tonal ui-btn-sm" :disabled="busy" @click="$emit('generate', 'faktur', 'word')">
        <Sparkles class="h-4 w-4" /><span>Cetak Faktur Word</span>
      </button>
      <button type="button" class="ui-btn ui-btn-tonal ui-btn-sm" :disabled="busy" @click="$emit('generate', 'faktur', 'pdf')">
        <Printer class="h-4 w-4" /><span>Cetak Faktur PDF</span>
      </button>
      <button type="button" class="ui-btn ui-btn-secondary ui-btn-sm" @click="$emit('back')">Batal</button>
      <button type="button" :disabled="busy" class="ui-btn ui-btn-primary" @click="$emit('save', 'faktur')">
        <CheckCircle2 class="h-4 w-4" /><span>Simpan</span>
      </button>
    </div>
  </div>

  <!-- 14. KUITANSI — Alpharo (Hal. 17) -->
  <div v-else-if="view === 'edit_kuitansi'" class="space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 pb-3">
      <div class="flex items-center gap-2">
        <CreditCard class="h-6 w-6 text-alpharo-600" />
        <div>
          <h1 class="text-xl font-semibold text-slate-900">Kuitansi Pembayaran</h1>
          <p class="text-xs text-slate-500">Menampilkan susunan persis lembar KUITANSI resmi CV. Alpharo Artha Jaya.</p>
        </div>
      </div>
      <div class="flex items-center gap-2">
        <button type="button" class="ui-btn ui-btn-secondary ui-btn-sm" @click="$emit('open-receipt-history')">
          <Clock class="h-3.5 w-3.5" /><span>Lihat Riwayat Kuitansi</span>
        </button>
        <button type="button" class="ui-btn ui-btn-secondary ui-btn-sm" @click="$emit('back')">
          <ArrowLeft class="h-3.5 w-3.5" /><span>Kembali</span>
        </button>
      </div>
    </div>

    <SpjDocContextBar mode="alpharo" :context="context" :show-recipient="false" />

    <div class="ui-panel rounded-xl border border-slate-200 bg-white p-5 space-y-4 text-xs">
      <div class="grid grid-cols-1 gap-4 md:grid-cols-3">
        <div>
          <label for="spj-kuitansiform-doc-number" class="mb-1 block font-medium text-slate-600">No. Kuitansi</label>
          <input id="spj-kuitansiform-doc-number" type="text" v-model="kuitansiForm.doc_number" class="w-full rounded-lg border border-slate-300 bg-slate-50 px-3 py-2 font-semibold text-slate-900" />
        </div>
        <div>
          <label for="spj-kuitansiform-doc-date" class="mb-1 block font-medium text-slate-600">Tanggal Kuitansi</label>
          <input id="spj-kuitansiform-doc-date" type="text" placeholder="dd/mm/yyyy (mis. 31/12/2026)" v-model="kuitansiForm.doc_date" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 font-semibold text-slate-900" />
        </div>
        <div>
          <label for="spj-kuitansiform-metode" class="mb-1 block font-medium text-slate-600">Metode</label>
          <input v-if="linkedOrder" id="spj-kuitansiform-metode" type="text" readonly :value="kuitansiForm.metode || 'Belum tersedia'" class="w-full rounded-lg border border-slate-300 bg-slate-100 px-3 py-2 font-semibold text-slate-800" />
          <select v-else id="spj-kuitansiform-metode" v-model="kuitansiForm.metode" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 font-semibold text-slate-900">
            <option value="">Pilih metode</option>
            <option value="Tunai">Tunai</option>
            <option value="Transfer Bank DKI">Transfer Bank DKI</option>
            <option value="Transfer Bank Lain">Transfer Bank Lain</option>
          </select>
        </div>
      </div>

      <div class="space-y-3 rounded-xl bg-slate-50/70 p-4">
        <div>
          <label for="spj-kuitansiform-terima-dari" class="mb-1 block font-medium text-slate-600">Sudah Terima Dari</label>
          <input id="spj-kuitansiform-terima-dari" type="text" readonly :value="context.school.sudahTerimaDari" class="w-full rounded-lg border border-slate-300 bg-slate-100 px-3 py-2 font-bold text-slate-900" />
        </div>

        <div>
          <label for="spj-kuitansiform-terbilang" class="mb-1 block font-medium text-slate-600">Uang Sejumlah</label>
          <input id="spj-kuitansiform-terbilang" type="text" readonly :value="`# ${kuitansiTerbilang} #`" class="w-full rounded-lg border border-slate-300 bg-slate-100 px-3 py-2 font-semibold italic text-slate-800" />
        </div>

        <div>
          <label for="spj-kuitansiform-untuk-pembayaran" class="mb-1 block font-medium text-slate-600">Untuk Pembayaran</label>
          <textarea id="spj-kuitansiform-untuk-pembayaran" v-model="kuitansiForm.untuk_pembayaran" rows="2" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 leading-relaxed text-slate-900"></textarea>
        </div>

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
          <div>
            <label for="spj-kuitansiform-jumlah" class="mb-1 block font-medium text-slate-600">Jumlah</label>
            <input
              id="spj-kuitansiform-jumlah"
              type="text"
              :readonly="linkedOrder"
              v-model="kuitansiForm.jumlah"
              class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-right font-bold text-slate-900"
            />
          </div>
          <div>
            <label for="spj-kuitansiform-keterangan" class="mb-1 block font-medium text-slate-600">Catatan Tambahan (Opsional)</label>
            <input id="spj-kuitansiform-keterangan" type="text" v-model="kuitansiForm.keterangan" placeholder="Kosongkan bila tidak diperlukan" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-slate-800" />
          </div>
        </div>
      </div>
    </div>

    <SpjSignersPreview :columns="[{ dateLine: cityDate(kuitansiForm.doc_date), heading: context.companyName, name: context.signers.directorName, sub: context.signers.directorTitle }]" />

    <div class="flex flex-wrap items-center justify-end gap-2.5 border-t border-slate-200 pt-3">
      <button type="button" class="ui-btn ui-btn-tonal ui-btn-sm" :disabled="busy" @click="$emit('generate', 'kuitansi', 'word')">
        <Sparkles class="h-4 w-4" /><span>Cetak Kuitansi Word</span>
      </button>
      <button type="button" class="ui-btn ui-btn-tonal ui-btn-sm" :disabled="busy" @click="$emit('generate', 'kuitansi', 'pdf')">
        <Printer class="h-4 w-4" /><span>Cetak Kuitansi PDF</span>
      </button>
      <button type="button" class="ui-btn ui-btn-secondary ui-btn-sm" @click="$emit('back')">Batal</button>
      <button type="button" :disabled="busy" class="ui-btn ui-btn-primary" @click="$emit('save', 'kuitansi')">
        <CheckCircle2 class="h-4 w-4" /><span>Simpan</span>
      </button>
    </div>
  </div>

  <!-- RIWAYAT KUITANSI -->
  <div v-else-if="view === 'riwayat_kuitansi'" class="space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 pb-3">
      <div>
        <div class="flex items-center gap-2">
          <Clock class="h-6 w-6 text-alpharo-600" />
          <h1 class="text-xl font-semibold text-slate-900">Riwayat Kuitansi</h1>
        </div>
        <p class="mt-0.5 text-[13px] text-slate-500">
          {{ fakturForm?.doc_number || '—' }} - {{ activeProject?.project_name || '—' }}
        </p>
      </div>
      <button type="button" class="ui-btn ui-btn-secondary ui-btn-sm" @click="$emit('back')">
        <ArrowLeft class="h-3.5 w-3.5" /><span>Kembali</span>
      </button>
    </div>

    <section class="ui-panel space-y-3 rounded-xl border border-slate-200 bg-white p-5">
      <h2 class="text-base font-semibold text-slate-900">Kuitansi tersimpan</h2>
      <dl class="grid gap-3 text-sm sm:grid-cols-2">
        <div><dt class="text-slate-600">Pelanggan</dt><dd class="font-medium text-slate-900">{{ activeProject?.customer_name || '—' }}</dd></div>
        <div><dt class="text-slate-600">Status keuangan proyek</dt><dd class="font-medium text-slate-900">{{ financeStatusLabel }}</dd></div>
        <div><dt class="text-slate-600">Nilai invoice</dt><dd class="font-medium text-slate-900">{{ activeProject?.invoice_value == null ? '—' : formatRupiah(activeProject.invoice_value) }}</dd></div>
        <div><dt class="text-slate-600">Pembayaran tercatat</dt><dd class="font-medium text-slate-900">{{ activeProject?.invoice_paid == null ? '—' : formatRupiah(activeProject.invoice_paid) }}</dd></div>
      </dl>
      <template v-if="savedReceipt">
        <dl class="grid gap-3 border-t border-slate-200 pt-3 text-sm sm:grid-cols-2">
          <div><dt class="text-slate-600">Nomor kuitansi</dt><dd class="font-medium text-slate-900">{{ savedReceipt.doc_number || '—' }}</dd></div>
          <div><dt class="text-slate-600">Tanggal</dt><dd class="font-medium text-slate-900">{{ savedReceipt.doc_date || '—' }}</dd></div>
        </dl>
        <button type="button" class="ui-btn ui-btn-secondary ui-btn-sm" @click="$emit('open-receipt-form')">Buka Form Kuitansi</button>
      </template>
      <p v-else class="text-sm text-slate-600">Belum ada kuitansi tersimpan untuk proyek ini.</p>
    </section>
  </div>

  <!-- 15. LAMPIRAN DOKUMENTASI PEKERJAAN — Alpharo (Hal. 18) -->
  <div v-else-if="view === 'bukti_foto'" class="space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 pb-3">
      <div>
        <div class="flex items-center gap-2">
          <Camera class="h-6 w-6 text-alpharo-600" />
          <h1 class="text-xl font-semibold text-slate-900">Lampiran Dokumentasi Pekerjaan</h1>
        </div>
        <p class="mt-0.5 text-xs text-slate-500">
          Menampilkan identitas Lokasi, Pekerjaan, dan slot foto dokumentasi sesuai halaman terakhir SPJ.
        </p>
      </div>
      <button type="button" class="ui-btn ui-btn-secondary ui-btn-sm" @click="$emit('back')">
        <ArrowLeft class="h-3.5 w-3.5" /><span>Kembali</span>
      </button>
    </div>

    <SpjDocContextBar mode="alpharo" :context="context" :show-recipient="false" />

    <div class="ui-panel rounded-xl border border-slate-200 bg-white p-5 text-xs">
      <div class="grid grid-cols-1 gap-4 md:grid-cols-3">
        <div>
          <label for="spj-buktifotoform-customer-name" class="mb-1 block font-medium text-slate-600">Instansi / Sekolah</label>
          <input id="spj-buktifotoform-customer-name" type="text" v-model="buktiFotoForm.customer_name" class="w-full rounded-lg border border-slate-300 bg-slate-50 px-3 py-2 font-semibold text-slate-800" />
        </div>
        <div>
          <label for="spj-buktifotoform-lokasi" class="mb-1 block font-medium text-slate-600">Lokasi Pekerjaan</label>
          <input id="spj-buktifotoform-lokasi" type="text" v-model="buktiFotoForm.lokasi" :placeholder="context.school.displayName" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 font-semibold text-slate-900" />
        </div>
        <div>
          <label for="spj-buktifotoform-project-name" class="mb-1 block font-medium text-slate-600">Pekerjaan</label>
          <input id="spj-buktifotoform-project-name" type="text" v-model="buktiFotoForm.project_name" class="w-full rounded-lg border border-slate-300 bg-slate-50 px-3 py-2 font-semibold text-slate-800" />
        </div>
      </div>
    </div>

    <div class="ui-panel rounded-xl border border-slate-200 bg-white p-5">
      <div class="mb-4 flex items-center gap-2 text-sm font-semibold text-slate-800">
        <Camera class="h-4 w-4 text-alpharo-600" />
        <span>Dokumentasi Foto Pekerjaan</span>
      </div>

      <div class="grid grid-cols-1 gap-6 md:grid-cols-3">
        <div
          v-for="photo in buktiFotoForm.photos"
          :key="photo.id"
          class="flex flex-col justify-between"
        >
          <div>
            <button
              type="button"
              :aria-label="`Pilih atau ganti Foto ${photo.id}`"
              @click="openPhotoPicker(photo.id)"
              class="group relative flex h-44 w-full cursor-pointer flex-col items-center justify-center overflow-hidden rounded-lg border border-dashed border-slate-300 bg-slate-50 p-3 text-center transition-colors hover:border-alpharo-400 hover:bg-alpharo-50/40 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-alpharo-500 focus-visible:ring-offset-2"
            >
              <template v-if="photo.data_url || photo.preview_url">
                <img :src="photo.data_url || photo.preview_url" :alt="`Foto dokumentasi ${photo.id}`" class="h-full w-full object-contain" />
                <span class="pointer-events-none absolute inset-x-3 bottom-2 rounded-md bg-slate-900/75 px-2.5 py-1 text-xs font-medium text-white opacity-0 transition-opacity group-hover:opacity-100">
                  Klik untuk ganti foto
                </span>
              </template>
              <template v-else>
                <Camera aria-hidden="true" class="mb-2 h-8 w-8 text-slate-400 transition-colors group-hover:text-alpharo-600" />
                <p class="text-[13px] font-semibold text-slate-700 transition-colors group-hover:text-alpharo-700">Foto {{ photo.id }}</p>
                <p class="mt-1 text-xs text-slate-500">Klik kartu atau pilih berkas (JPG/PNG maks. 3 MB)</p>
              </template>
            </button>
          </div>

          <div class="mt-3 flex items-center justify-between gap-2">
            <input
              :ref="(el) => setPhotoInputRef(photo.id, el)"
              type="file"
              accept="image/jpeg,image/png"
              :aria-label="`Unggah Foto ${photo.id}`"
              @change="$emit('set-photo', $event, photo)"
              class="min-w-0 flex-1 text-[13px] text-slate-500 file:mr-2 file:cursor-pointer file:rounded-lg file:border-0 file:bg-alpharo-50 file:px-2.5 file:py-1 file:text-xs file:font-semibold file:text-alpharo-700 hover:file:bg-alpharo-100"
            />
            <button type="button" class="ui-btn ui-btn-danger-ghost ui-btn-sm shrink-0" @click="$emit('reset-photo', photo)">
              Reset
            </button>
          </div>
        </div>
      </div>
    </div>

    <div class="flex flex-wrap items-center justify-end gap-2.5 border-t border-slate-200 pt-3">
      <button type="button" class="ui-btn ui-btn-tonal ui-btn-sm" :disabled="busy || !hasDocumentation" @click="$emit('generate', 'bukti_foto', 'word')">
        <Sparkles class="h-4 w-4" /><span>Cetak Bukti Foto Word</span>
      </button>
      <button type="button" class="ui-btn ui-btn-tonal ui-btn-sm" :disabled="busy || !hasDocumentation" @click="$emit('generate', 'bukti_foto', 'pdf')">
        <Printer class="h-4 w-4" /><span>Cetak Bukti Foto PDF</span>
      </button>
      <button type="button" class="ui-btn ui-btn-secondary ui-btn-sm" @click="$emit('back')">Batal</button>
      <button type="button" :disabled="busy" class="ui-btn ui-btn-primary" @click="$emit('save', 'bukti_foto')">
        <CheckCircle2 class="h-4 w-4" /><span>Simpan</span>
      </button>
    </div>
  </div>
</template>

<script setup>
import { computed } from 'vue';
import {
  ArrowLeft,
  Camera,
  CheckCircle2,
  Clock,
  CreditCard,
  Plus,
  Printer,
  Receipt,
  Sparkles,
  Trash2,
  Truck,
} from 'lucide-vue-next';
import SpjDocContextBar from './SpjDocContextBar.vue';
import SpjTaxItemsTable from './SpjTaxItemsTable.vue';
import SpjSignersPreview from './SpjSignersPreview.vue';
import { ALPHARO_INFO, formatIndonesianDateParts } from '../../utils/spjReportModel';

const props = defineProps({
  view: { type: String, required: true },
  context: { type: Object, required: true },
  activeProject: { type: Object, default: null },
  linkedOrder: { type: Boolean, default: false },
  busy: { type: Boolean, default: false },
  hasDocumentation: { type: Boolean, default: false },
  kuitansiTerbilang: { type: String, default: '' },
  financeStatusLabel: { type: String, default: '' },
  savedReceipt: { type: Object, default: null },
  suratJalanForm: { type: Object, required: true },
  fakturForm: { type: Object, required: true },
  kuitansiForm: { type: Object, required: true },
  buktiFotoForm: { type: Object, required: true },
  drivers: { type: Array, default: () => [] },
});

defineEmits([
  'back',
  'save',
  'generate',
  'add-sj-item',
  'remove-sj-item',
  'add-faktur-item',
  'remove-faktur-item',
  'recalculate-faktur',
  'open-receipt-history',
  'open-receipt-form',
  'set-photo',
  'reset-photo',
]);

const alpharoInfo = ALPHARO_INFO;
const formatRupiah = (v) => `Rp ${Number(v || 0).toLocaleString('id-ID')}`;
const cityDate = (d) => `${props.context.city}, ${formatIndonesianDateParts(d).full}`;

const isDriverLocked = computed(() => Boolean(props.linkedOrder && props.activeProject?.warehouse_data?.shipment_id));

const driverOptions = computed(() => {
  const list = (props.drivers || [])
    .filter((d) => d?.is_active !== false && String(d?.name || '').trim() !== '')
    .map((d) => ({
      value: d.name,
      label: d.name,
    }));
  const current = String(props.suratJalanForm?.nama_supir || '').trim();
  if (current && !list.some((opt) => opt.value === current)) {
    list.unshift({ value: current, label: current });
  }
  return list;
});

const photoInputs = new Map();

function setPhotoInputRef(photoId, el) {
  if (el) {
    photoInputs.set(photoId, el);
  } else {
    photoInputs.delete(photoId);
  }
}

function openPhotoPicker(photoId) {
  photoInputs.get(photoId)?.click();
}
</script>
