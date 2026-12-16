<template>
  <!-- 7. SURAT PESANAN (Hal. 9) -->
  <div v-if="view === 'edit_permintaan_penawaran'" class="space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 pb-3">
      <div class="flex items-center gap-2">
        <Inbox class="h-6 w-6 text-alpharo-600" />
        <div>
          <h1 class="text-xl font-semibold text-slate-900">Surat Pesanan</h1>
          <p class="text-xs text-slate-500">Surat pemesanan pembelian langsung dari sekolah kepada CV. Alpharo Artha Jaya beserta tabel 8 kolom.</p>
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
          <label for="spj-suratpesananform-doc-number" class="mb-1 block font-medium text-slate-600">Nomor Surat Pesanan</label>
          <input id="spj-suratpesananform-doc-number" type="text" v-model="suratPesananForm.doc_number" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 font-semibold text-slate-900" />
        </div>
        <div>
          <label for="spj-suratpesananform-doc-date" class="mb-1 block font-medium text-slate-600">Tanggal</label>
          <input id="spj-suratpesananform-doc-date" type="text" v-model="suratPesananForm.doc_date" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 font-semibold text-slate-900" />
        </div>
        <div class="rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-slate-600">
          Kepada: <strong class="text-slate-900">{{ context.companyName }}</strong> (Cibubur, Jakarta Timur)
        </div>
      </div>

      <div>
        <label for="spj-suratpesananform-content" class="mb-1 block font-medium text-slate-600">Narasi Pembuka Surat Pesanan</label>
        <textarea id="spj-suratpesananform-content" v-model="suratPesananForm.content" rows="3" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 leading-relaxed text-slate-800"></textarea>
      </div>

      <SpjTaxItemsTable
        title="Tabel Rincian Pesanan (Harga Hasil Negosiasi)"
        :items="projectItems"
        :editable="false"
        price-field="price_nego"
      />
    </div>

    <SpjSignersPreview
      id-prefix="spj-pesanan"
      v-model:nip="suratPesananForm.pic_nip"
      :columns="[{ dateLine: cityDate(suratPesananForm.doc_date), heading: 'Kepala Sekolah', name: context.signers.picName, editableNip: true }]"
    />

    <div class="flex flex-wrap items-center justify-end gap-2.5 border-t border-slate-200 pt-3">
      <button type="button" class="ui-btn ui-btn-tonal ui-btn-sm" :disabled="busy" @click="$emit('generate', 'permintaan_penawaran', 'word')">
        <Sparkles class="h-4 w-4" /><span>Cetak Pesanan Word</span>
      </button>
      <button type="button" class="ui-btn ui-btn-tonal ui-btn-sm" :disabled="busy" @click="$emit('generate', 'permintaan_penawaran', 'pdf')">
        <Printer class="h-4 w-4" /><span>Cetak Pesanan PDF</span>
      </button>
      <button type="button" class="ui-btn ui-btn-secondary ui-btn-sm" @click="$emit('back')">Batal</button>
      <button type="button" class="ui-btn ui-btn-primary" @click="$emit('save', 'permintaan_penawaran')">Simpan</button>
    </div>
  </div>

  <!-- 8. SURAT PERINTAH KERJA / SPK (Hal. 10) -->
  <div v-else-if="view === 'edit_spk'" class="space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 pb-3">
      <div class="flex items-center gap-2">
        <Briefcase class="h-6 w-6 text-alpharo-600" />
        <div>
          <h1 class="text-xl font-semibold text-slate-900">Surat Perintah Kerja (SPK)</h1>
          <p class="text-xs text-slate-500">Format tabel kontrak SPK resmi satuan pendidikan beserta rincian pekerjaan dan instruksi penyedia.</p>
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
          <label for="spj-spkform-doc-number" class="mb-1 block font-medium text-slate-600">Nomor SPK</label>
          <input id="spj-spkform-doc-number" type="text" v-model="spkForm.doc_number" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 font-semibold text-slate-900" />
        </div>
        <div>
          <label for="spj-spkform-doc-date" class="mb-1 block font-medium text-slate-600">Tanggal SPK</label>
          <input id="spj-spkform-doc-date" type="text" v-model="spkForm.doc_date" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 font-semibold text-slate-900" />
        </div>
        <div>
          <label for="spj-spkform-paket-pekerjaan" class="mb-1 block font-medium text-slate-600">Paket Pekerjaan</label>
          <input id="spj-spkform-paket-pekerjaan" type="text" v-model="spkForm.paket_pekerjaan" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 font-semibold text-slate-900" />
        </div>
      </div>

      <div class="grid grid-cols-1 gap-3 rounded-lg border border-slate-200 bg-slate-50 p-3.5 sm:grid-cols-2">
        <div>
          <span class="text-slate-500">Tanggal Negosiasi Rujukan:</span>
          <p class="font-semibold text-slate-800">{{ context.refs.negoDateLong }}</p>
        </div>
        <div>
          <span class="text-slate-500">Waktu Pelaksanaan (Termasuk Pengiriman &amp; Serah Terima):</span>
          <p class="font-semibold text-slate-800">{{ context.refs.startDateLong }} s/d {{ context.refs.endDateLong }}</p>
        </div>
      </div>

      <div class="space-y-2">
        <p class="font-semibold text-slate-800">RINCIAN PEKERJAAN (7 Kolom Tabel Kontrak SPK)</p>
        <div class="overflow-x-auto">
          <table class="ui-table-wide ui-table w-full border border-slate-200 border-collapse text-left text-xs">
            <thead class="border-b border-slate-200 bg-slate-50 font-semibold text-slate-700">
              <tr>
                <th class="w-10 p-2 text-center">No</th>
                <th class="p-2">Uraian Barang/Jasa</th>
                <th class="w-20 p-2 text-center">Jumlah (QTY)</th>
                <th class="w-20 p-2 text-center">Satuan</th>
                <th class="w-32 p-2 text-center">Spesifikasi / Ukuran</th>
                <th class="w-32 p-2 text-right">Harga Satuan</th>
                <th class="w-32 p-2 text-right">Total Harga</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
              <tr v-for="row in spkAllocated.items" :key="row.no">
                <td class="p-2 text-center font-medium text-slate-500">{{ row.no }}</td>
                <td class="p-2 font-medium text-slate-900">{{ row.name }}</td>
                <td class="p-2 text-center font-semibold text-slate-900">{{ row.quantity }}</td>
                <td class="p-2 text-center text-slate-700">{{ row.unit }}</td>
                <td class="p-2 text-center text-slate-600">{{ row.specs || '—' }}</td>
                <td class="p-2 text-right text-slate-800 tabular-nums">{{ formatRupiah(row.price) }}</td>
                <td class="p-2 text-right font-semibold text-slate-900 tabular-nums">{{ formatRupiah(row.netto) }}</td>
              </tr>
            </tbody>
          </table>
        </div>

        <div role="region" aria-label="Ringkasan nilai dokumen" class="rounded-lg border border-slate-200 bg-slate-50/70 p-3.5 text-xs">
          <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
            <div>
              <span class="font-medium text-slate-500">Terbilang: </span>
              <span class="font-semibold italic text-slate-900">{{ spkAllocated.terbilang }}</span>
            </div>
            <div class="space-y-0.5 sm:text-right">
              <div>
                <span class="text-slate-500">Jumlah Total: </span>
                <span class="font-semibold text-slate-800 tabular-nums">{{ formatRupiah(spkAllocated.subtotal) }}</span>
                <span class="mx-1.5 text-slate-300">·</span>
                <span class="text-slate-500">PPN {{ spkAllocated.vatRate }}%: </span>
                <span class="font-semibold text-slate-800 tabular-nums">{{ formatRupiah(spkAllocated.vat) }}</span>
              </div>
              <div class="text-sm">
                <span class="font-semibold text-slate-900">Total Pembayaran: </span>
                <span class="font-bold text-slate-900 tabular-nums">{{ formatRupiah(spkAllocated.gross) }}</span>
              </div>
            </div>
          </div>
        </div>
      </div>

      <div>
        <label for="spj-spkform-instruksi-penyedia" class="mb-1 block font-medium text-slate-600">INSTRUKSI KE PENYEDIA</label>
        <textarea id="spj-spkform-instruksi-penyedia" v-model="spkForm.instruksi_penyedia" rows="3" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 leading-relaxed text-slate-800"></textarea>
      </div>
    </div>

    <SpjSignersPreview
      id-prefix="spj-spk"
      v-model:nip="spkForm.pic_nip"
      :columns="[
        { heading: 'Penyedia', org: context.companyName, name: context.signers.directorName, sub: context.signers.directorTitle },
        { dateLine: cityDate(spkForm.doc_date), heading: 'Pelaksana', name: context.signers.picName, editableNip: true },
      ]"
    />

    <div class="flex flex-wrap items-center justify-end gap-2.5 border-t border-slate-200 pt-3">
      <button type="button" class="ui-btn ui-btn-tonal ui-btn-sm" :disabled="busy" @click="$emit('generate', 'spk', 'word')">
        <Sparkles class="h-4 w-4" /><span>Cetak SPK Word</span>
      </button>
      <button type="button" class="ui-btn ui-btn-tonal ui-btn-sm" :disabled="busy" @click="$emit('generate', 'spk', 'pdf')">
        <Printer class="h-4 w-4" /><span>Cetak SPK PDF</span>
      </button>
      <button type="button" class="ui-btn ui-btn-secondary ui-btn-sm" @click="$emit('back')">Batal</button>
      <button type="button" class="ui-btn ui-btn-primary" @click="$emit('save', 'spk')">Simpan</button>
    </div>
  </div>

  <!-- 9. SURAT HASIL PEMERIKSAAN (Hal. 11) -->
  <div v-else-if="view === 'edit_hasil_pemeriksaan'" class="space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 pb-3">
      <div class="flex items-center gap-2">
        <SearchCheck class="h-6 w-6 text-alpharo-600" />
        <div>
          <h1 class="text-xl font-semibold text-slate-900">Surat Hasil Pemeriksaan</h1>
          <p class="text-xs text-slate-500">Berita acara pemeriksaan fisik barang berdasarkan Surat Pesanan beserta tabel ceklist pemeriksaan.</p>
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
          <label for="spj-hasilpemeriksaanform-doc-number" class="mb-1 block font-medium text-slate-600">Nomor Surat Hasil Pemeriksaan</label>
          <input id="spj-hasilpemeriksaanform-doc-number" type="text" v-model="hasilPemeriksaanForm.doc_number" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 font-semibold text-slate-900" />
        </div>
        <div>
          <label for="spj-hasilpemeriksaanform-doc-date" class="mb-1 block font-medium text-slate-600">Tanggal Pemeriksaan</label>
          <input id="spj-hasilpemeriksaanform-doc-date" type="text" :placeholder="handoverDateHint" v-model="hasilPemeriksaanForm.doc_date" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 font-semibold text-slate-900" />
        </div>
        <div>
          <label for="spj-hasilpemeriksaanform-hasil" class="mb-1 block font-medium text-slate-600">Kesimpulan Pemeriksaan</label>
          <input id="spj-hasilpemeriksaanform-hasil" type="text" v-model="hasilPemeriksaanForm.hasil_pemeriksaan" placeholder="Baik / Sesuai Spesifikasi" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 font-semibold text-slate-900" />
        </div>
      </div>

      <div class="rounded-lg border border-slate-200 bg-slate-50 p-3.5 space-y-2">
        <p class="italic text-slate-700">{{ legalDate(hasilPemeriksaanForm.doc_date) }}, sesuai dengan:</p>
        <div class="grid gap-2 sm:grid-cols-2">
          <div>
            <p class="text-slate-500">Nomor &amp; Tanggal Surat Pesanan:</p>
            <p class="font-semibold text-slate-900">{{ context.refs.orderNumber }} · {{ context.refs.orderDateLong }}</p>
          </div>
          <div>
            <p class="text-slate-500">Pejabat Pemeriksa Satuan Pendidikan:</p>
            <p class="font-semibold text-slate-900">{{ context.signers.picName }} ({{ context.signers.picTitle }} — {{ context.school.displayName }})</p>
          </div>
        </div>
      </div>

      <div class="overflow-x-auto">
        <table class="ui-table w-full border border-slate-200 border-collapse text-left text-xs">
          <thead class="border-b border-slate-200 bg-slate-50 font-semibold text-slate-700">
            <tr>
              <th class="w-10 p-2 text-center">No</th>
              <th class="p-2">Nama Barang / Jasa</th>
              <th class="w-20 p-2 text-center">Jumlah</th>
              <th class="w-20 p-2 text-center">Satuan</th>
              <th class="w-24 p-2 text-center">Spesifikasi</th>
              <th class="w-24 p-2 text-center">Kondisi</th>
              <th class="w-20 p-2 text-center">Ceklist</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-100">
            <tr v-for="(it, idx) in projectItems" :key="idx">
              <td class="p-2 text-center font-medium text-slate-500">{{ idx + 1 }}</td>
              <td class="p-2 font-medium text-slate-900">{{ it.item_name }}</td>
              <td class="p-2 text-center font-semibold text-slate-900">{{ it.quantity }}</td>
              <td class="p-2 text-center text-slate-700">{{ it.unit }}</td>
              <td class="p-2 text-center text-slate-700">Sesuai</td>
              <td class="p-2 text-center font-medium text-green-700">Baik</td>
              <td class="p-2 text-center text-slate-400">[ &nbsp; ]</td>
            </tr>
          </tbody>
        </table>
      </div>

      <div>
        <label for="spj-hasilpemeriksaanform-catatan" class="mb-1 block font-medium text-slate-600">Catatan Pemeriksaan (Opsional)</label>
        <textarea id="spj-hasilpemeriksaanform-catatan" v-model="hasilPemeriksaanForm.catatan" rows="2" placeholder="Tambahkan catatan pemeriksaan fisik bila ada" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-slate-800"></textarea>
      </div>
    </div>

    <SpjSignersPreview
      id-prefix="spj-hp"
      v-model:nip="hasilPemeriksaanForm.pic_nip"
      :columns="[
        { heading: context.companyName, org: '+ Daftar 3 Pemeriksa Barang', name: context.signers.directorName, sub: context.signers.directorTitle },
        { heading: `Mengetahui, ${context.signers.picTitle}`, name: context.signers.picName, editableNip: true },
      ]"
    />

    <div class="flex flex-wrap items-center justify-end gap-2.5 border-t border-slate-200 pt-3">
      <button type="button" class="ui-btn ui-btn-tonal ui-btn-sm" :disabled="busy" @click="$emit('generate', 'hasil_pemeriksaan', 'word')">
        <Sparkles class="h-4 w-4" /><span>Cetak HP Word</span>
      </button>
      <button type="button" class="ui-btn ui-btn-tonal ui-btn-sm" :disabled="busy" @click="$emit('generate', 'hasil_pemeriksaan', 'pdf')">
        <Printer class="h-4 w-4" /><span>Cetak HP PDF</span>
      </button>
      <button type="button" class="ui-btn ui-btn-secondary ui-btn-sm" @click="$emit('back')">Batal</button>
      <button type="button" class="ui-btn ui-btn-primary" @click="$emit('save', 'hasil_pemeriksaan')">Simpan</button>
    </div>
  </div>

  <!-- 10. BERITA ACARA SERAH TERIMA SEKOLAH (Hal. 12–13 — Kop Sekolah & Tabel 5 Kolom) -->
  <div v-else-if="view === 'edit_bast_sekolah'" class="space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 pb-3">
      <div class="flex items-center gap-2">
        <GraduationCap class="h-6 w-6 text-alpharo-600" />
        <div>
          <h1 class="text-xl font-semibold text-slate-900">Berita Acara Serah Terima — Format Satuan Pendidikan</h1>
          <p class="text-xs text-slate-500">Kop sekolah, PIHAK PERTAMA (Penyedia) menyerahkan kepada PIHAK KEDUA (Sekolah) beserta tabel serah terima.</p>
        </div>
      </div>
      <button type="button" class="ui-btn ui-btn-secondary ui-btn-sm" @click="$emit('back')">
        <ArrowLeft class="h-3.5 w-3.5" /><span>Kembali</span>
      </button>
    </div>

    <SpjDocContextBar mode="school" :context="context" @edit-project="$emit('edit-project')" />

    <div class="ui-panel rounded-xl border border-slate-200 bg-white p-5 space-y-4 text-xs">
      <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
        <div>
          <label for="spj-bastsekolah-doc-number" class="mb-1 block font-medium text-slate-600">Nomor BAST Sekolah</label>
          <input id="spj-bastsekolah-doc-number" type="text" v-model="bastSekolahForm.doc_number" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 font-semibold text-slate-900" />
        </div>
        <div>
          <label for="spj-bastsekolah-doc-date" class="mb-1 block font-medium text-slate-600">Tanggal Serah Terima</label>
          <input id="spj-bastsekolah-doc-date" type="text" :placeholder="handoverDateHint" v-model="bastSekolahForm.doc_date" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 font-semibold text-slate-900" />
        </div>
      </div>

      <p class="italic text-slate-700">
        {{ legalDate(bastSekolahForm.doc_date) }}, sesuai Nomor Surat Pemesanan <strong>{{ context.refs.orderNumber }}</strong> tanggal <strong>{{ context.refs.orderDateLong }}</strong> untuk pekerjaan <strong>{{ context.subActivity }}</strong> Tahun <strong>{{ context.fiscalYear }}</strong>:
      </p>

      <div class="grid gap-3 md:grid-cols-2">
        <div class="rounded-lg border border-slate-200 bg-slate-50 p-3.5 space-y-1">
          <p class="text-xs font-bold uppercase tracking-wide text-alpharo-700">1. PIHAK PERTAMA (Yang Menyerahkan)</p>
          <p class="font-semibold text-slate-900">{{ context.signers.directorName }} — {{ context.signers.directorTitle }}</p>
          <p class="text-slate-700">{{ context.companyName }}</p>
          <p class="text-slate-500">Ruko Cibubur Indah, Jl. Lapangan Tembak Blok No. 6, Jakarta Timur</p>
        </div>
        <div class="rounded-lg border border-slate-200 bg-slate-50 p-3.5 space-y-1">
          <p class="text-xs font-bold uppercase tracking-wide text-green-700">2. PIHAK KEDUA (Yang Menerima)</p>
          <p class="font-semibold text-slate-900">{{ context.signers.picName }} — {{ context.signers.picTitle }}</p>
          <p class="text-slate-700">{{ context.school.displayName }}</p>
          <p class="text-slate-500">{{ context.school.address }} · Telp: {{ context.school.phone }}</p>
        </div>
      </div>

      <div class="overflow-x-auto">
        <table class="ui-table w-full border border-slate-200 border-collapse text-left text-xs">
          <thead class="border-b border-slate-200 bg-slate-50 font-semibold text-slate-700">
            <tr>
              <th class="w-10 p-2 text-center">No</th>
              <th class="p-2">Nama Barang / Jasa</th>
              <th class="w-32 p-2 text-center">Jumlah Diserahkan</th>
              <th class="w-32 p-2 text-center">Jumlah Diterima</th>
              <th class="w-24 p-2 text-center">Kondisi</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-100">
            <tr v-for="(it, idx) in projectItems" :key="idx">
              <td class="p-2 text-center font-medium text-slate-500">{{ idx + 1 }}</td>
              <td class="p-2 font-medium text-slate-900">{{ it.item_name }}</td>
              <td class="p-2 text-center font-semibold text-slate-900">{{ it.quantity }} {{ it.unit }}</td>
              <td class="p-2 text-center font-semibold text-slate-900">{{ it.quantity }} {{ it.unit }}</td>
              <td class="p-2 text-center font-medium text-green-700">Baik</td>
            </tr>
          </tbody>
        </table>
      </div>

      <div>
        <label for="spj-bastsekolah-keterangan" class="mb-1 block font-medium text-slate-600">Catatan Tambahan BAST Sekolah (Opsional)</label>
        <textarea id="spj-bastsekolah-keterangan" v-model="bastSekolahForm.keterangan" rows="2" placeholder="Kosongkan bila mengikuti naskah baku serah terima satuan pendidikan" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-slate-800"></textarea>
      </div>
    </div>

    <SpjSignersPreview
      id-prefix="spj-bast-sekolah"
      v-model:nip="bastSekolahForm.pic_nip"
      :columns="[
        { heading: 'PIHAK PERTAMA (+ 3 Penerima Barang)', org: context.companyName, name: context.signers.directorName, sub: context.signers.directorTitle },
        { heading: 'PIHAK KEDUA & Mengetahui Kepala Sekolah', name: context.signers.picName, editableNip: true },
      ]"
    />

    <div class="flex flex-wrap items-center justify-end gap-2.5 border-t border-slate-200 pt-3">
      <button type="button" class="ui-btn ui-btn-tonal ui-btn-sm" :disabled="busy" @click="$emit('generate', 'bast_sekolah', 'word')">
        <Sparkles class="h-4 w-4" /><span>Cetak BAST Word</span>
      </button>
      <button type="button" class="ui-btn ui-btn-tonal ui-btn-sm" :disabled="busy" @click="$emit('generate', 'bast_sekolah', 'pdf')">
        <Printer class="h-4 w-4" /><span>Cetak BAST PDF</span>
      </button>
      <button type="button" class="ui-btn ui-btn-secondary ui-btn-sm" @click="$emit('back')">Batal</button>
      <button type="button" class="ui-btn ui-btn-primary" @click="$emit('save', 'bast_sekolah')">Simpan</button>
    </div>
  </div>

  <!-- 11. BERITA ACARA SERAH TERIMA PERUSAHAAN — Alpharo (Hal. 14) -->
  <div v-else-if="view === 'edit_bast_company'" class="space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 pb-3">
      <div class="flex items-center gap-2">
        <Building class="h-6 w-6 text-alpharo-600" />
        <div>
          <h1 class="text-xl font-semibold text-slate-900">Berita Acara Serah Terima Barang/Jasa — Format Perusahaan</h1>
          <p class="text-xs text-slate-500">Kop resmi CV. Alpharo Artha Jaya, PIHAK PERTAMA (Penerima Sekolah) &amp; PIHAK KEDUA (Penyerah Perusahaan).</p>
        </div>
      </div>
      <button type="button" class="ui-btn ui-btn-secondary ui-btn-sm" @click="$emit('back')">
        <ArrowLeft class="h-3.5 w-3.5" /><span>Kembali</span>
      </button>
    </div>

    <SpjDocContextBar mode="alpharo" :context="context" :show-recipient="false" />

    <div class="ui-panel rounded-xl border border-slate-200 bg-white p-5 space-y-4 text-xs">
      <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
        <div>
          <label for="spj-bastform-doc-number" class="mb-1 block font-medium text-slate-600">Nomor BAST Perusahaan</label>
          <input id="spj-bastform-doc-number" type="text" v-model="bastCompanyForm.doc_number" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 font-semibold text-slate-900" />
        </div>
        <div>
          <label for="spj-bastform-doc-date" class="mb-1 block font-medium text-slate-600">Tanggal</label>
          <input id="spj-bastform-doc-date" type="text" :placeholder="handoverDateHint" v-model="bastCompanyForm.doc_date" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 font-semibold text-slate-900" />
        </div>
      </div>

      <p class="italic text-slate-700">{{ legalDate(bastCompanyForm.doc_date) }}, bertempat di <strong>{{ context.school.displayName }}</strong>:</p>

      <div class="grid gap-3 md:grid-cols-2">
        <div class="rounded-lg border border-slate-200 bg-slate-50 p-3.5 space-y-1">
          <p class="text-xs font-bold uppercase tracking-wide text-green-700">PIHAK PERTAMA (Penerima Barang/Jasa)</p>
          <p class="font-semibold text-slate-900">{{ context.signers.picName }} — {{ context.signers.picTitle }}</p>
          <p class="text-slate-700">Bertindak untuk dan atas nama {{ context.school.displayName }}</p>
          <p class="text-slate-500">{{ context.school.address }}</p>
        </div>
        <div class="rounded-lg border border-slate-200 bg-slate-50 p-3.5 space-y-1">
          <p class="text-xs font-bold uppercase tracking-wide text-alpharo-700">PIHAK KEDUA (Penyerah Barang/Jasa)</p>
          <p class="font-semibold text-slate-900">{{ context.signers.directorName }} — {{ context.signers.directorTitle }} {{ context.companyName }}</p>
          <p class="text-slate-700">Ruko Cibubur Indah Blok B No. 6, Jl. Lapangan Tembak, Jakarta Timur</p>
          <p class="text-slate-500">NPWP: 62.137.251.5-009.000</p>
        </div>
      </div>

      <div class="rounded-lg border border-slate-200 overflow-hidden">
        <table class="w-full text-left text-xs">
          <tbody class="divide-y divide-slate-200">
            <tr class="bg-slate-50 font-semibold text-slate-700"><td class="w-48 px-3 py-1.5">Uraian Kegiatan</td><td class="px-3 py-1.5">Keterangan pada Laporan BAST Perusahaan</td></tr>
            <tr><td class="px-3 py-1.5 font-medium text-slate-600">Nama Kegiatan</td><td class="px-3 py-1.5 font-semibold text-slate-900">{{ context.activity }}</td></tr>
            <tr><td class="px-3 py-1.5 font-medium text-slate-600">Sub Kegiatan</td><td class="px-3 py-1.5 font-semibold text-slate-900">{{ context.subActivity }}</td></tr>
            <tr><td class="px-3 py-1.5 font-medium text-slate-600">Tahun Anggaran</td><td class="px-3 py-1.5 font-semibold text-slate-900">{{ context.fiscalYear }}</td></tr>
            <tr><td class="px-3 py-1.5 font-medium text-slate-600">Sumber Dana</td><td class="px-3 py-1.5 font-semibold text-slate-900">{{ context.expandedFunding }}</td></tr>
            <tr><td class="px-3 py-1.5 font-medium text-slate-600">Lokasi Kegiatan</td><td class="px-3 py-1.5 font-semibold text-slate-900">{{ context.school.displayName }}</td></tr>
          </tbody>
        </table>
      </div>

      <div>
        <label for="spj-bastform-content" class="mb-1 block font-medium text-slate-600">Pernyataan Serah Terima</label>
        <textarea id="spj-bastform-content" v-model="bastCompanyForm.content" rows="3" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 leading-relaxed text-slate-800"></textarea>
      </div>
    </div>

    <SpjSignersPreview
      id-prefix="spj-bast-company"
      v-model:nip="bastCompanyForm.pic_nip"
      :columns="[
        { heading: 'PIHAK PERTAMA (TIM PENERIMA)', org: `Mengetahui Kepala ${context.school.displayName}`, name: context.signers.picName, editableNip: true },
        { heading: 'PIHAK KEDUA', org: context.companyName, name: context.signers.directorName, sub: context.signers.directorTitle },
      ]"
    />

    <div class="flex flex-wrap items-center justify-end gap-2.5 border-t border-slate-200 pt-3">
      <button type="button" class="ui-btn ui-btn-tonal ui-btn-sm" :disabled="busy" @click="$emit('generate', 'bast_company', 'word')">
        <Sparkles class="h-4 w-4" /><span>Cetak BAST Word</span>
      </button>
      <button type="button" class="ui-btn ui-btn-tonal ui-btn-sm" :disabled="busy" @click="$emit('generate', 'bast_company', 'pdf')">
        <Printer class="h-4 w-4" /><span>Cetak BAST PDF</span>
      </button>
      <button type="button" class="ui-btn ui-btn-secondary ui-btn-sm" @click="$emit('back')">Batal</button>
      <button type="button" class="ui-btn ui-btn-primary" @click="$emit('save', 'bast_company')">Simpan</button>
    </div>
  </div>
</template>

<script setup>
import { computed } from 'vue';
import {
  ArrowLeft,
  Briefcase,
  Building,
  GraduationCap,
  Inbox,
  Printer,
  SearchCheck,
  Sparkles,
} from 'lucide-vue-next';
import SpjDocContextBar from './SpjDocContextBar.vue';
import SpjTaxItemsTable from './SpjTaxItemsTable.vue';
import SpjSignersPreview from './SpjSignersPreview.vue';
import {
  allocateLineTaxItems,
  formatIndonesianDateParts,
  formatSpelledLegalDate,
} from '../../utils/spjReportModel';

const props = defineProps({
  view: { type: String, required: true },
  context: { type: Object, required: true },
  busy: { type: Boolean, default: false },
  handoverDateHint: { type: String, default: '' },
  projectItems: { type: Array, default: () => [] },
  suratPesananForm: { type: Object, required: true },
  spkForm: { type: Object, required: true },
  hasilPemeriksaanForm: { type: Object, required: true },
  bastSekolahForm: { type: Object, required: true },
  bastCompanyForm: { type: Object, required: true },
});

defineEmits(['back', 'edit-project', 'save', 'generate']);

const spkAllocated = computed(() => allocateLineTaxItems(props.projectItems, {
  priceGetter: (it) => Number(it?.price_nego ?? it?.nego_price ?? it?.price ?? 0),
  qtyGetter: (it) => Number(it?.quantity ?? 0),
}));

const formatRupiah = (v) => `Rp ${Number(v || 0).toLocaleString('id-ID')}`;
const cityDate = (d) => `${props.context.city}, ${formatIndonesianDateParts(d).full}`;
const legalDate = (d) => formatSpelledLegalDate(d);
</script>
