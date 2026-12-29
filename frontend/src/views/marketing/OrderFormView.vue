<template>
  <AppLayout>
    <template #header>
      <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
          <div class="flex items-center gap-2 mb-1">
            <Link
              href="/marketing/orders"
              class="inline-flex items-center gap-1 text-xs font-semibold text-slate-500 hover:text-slate-800 transition-colors"
            >
              <ArrowLeft class="w-3.5 h-3.5" />
              <span>Kembali ke Daftar Order</span>
            </Link>
          </div>
          <h1 class="text-2xl font-semibold text-slate-900 tracking-tight">
            {{ isEdit ? 'Edit Order & Proyek' : 'Tambah Order & Proyek Baru' }}
          </h1>
          <p class="text-sm text-slate-500 mt-0.5">
            {{ isEdit ? (isRevisionEdit ? `Revisi Pesanan ${form.projectId} — perbaiki rincian proyek & barang sesuai catatan Direktur` : (isUnreviewedPortalOrder ? `Tinjau Pengajuan Portal ${form.projectId} — lengkapi rincian SPJ, penanggung jawab, dan barang sebelum diajukan` : `Mode edit pesanan ${form.projectId} — hanya jumlah barang (Qty) yang dapat diperbarui`)) : 'Lengkapi data project, pengadaan, jadwal, penanggung jawab, dan nomor dokumen resmi' }}
          </p>
        </div>
      </div>
    </template>

    <div v-if="clientSync.error" role="alert" class="mb-4 rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900">
      <p>{{ clientSync.error }}</p>
      <button type="button" class="mt-2 underline font-semibold" @click="storeActions.loadClients()">Muat ulang customer</button>
    </div>
    <form class="space-y-5 max-w-7xl mx-auto pb-12" @submit.prevent="handleSubmit">
      <!-- BANNER INSTRUKSI REVISI DIREKTUR -->
      <div
        v-if="isRevisionEdit"
        role="status"
        class="p-4 bg-amber-50/80 border border-amber-200 rounded-xl flex items-start gap-3"
      >
        <Info class="w-5 h-5 text-amber-700 shrink-0 mt-0.5" />
        <div class="text-xs text-amber-900 leading-relaxed">
          <p class="font-semibold text-sm text-amber-950">Mode Revisi Direktur — Perbaikan Rincian &amp; Barang Dibuka</p>
          <p class="mt-0.5">
            <strong>Catatan Direktur:</strong> {{ revisionNoteText }}
          </p>
        </div>
      </div>

      <!-- BANNER MODE EDIT PESANAN (R5: HANYA JUMLAH BARANG YANG DAPAT DIUBAH) -->
      <div
        v-else-if="isLockedByR5"
        role="status"
        class="p-4 bg-amber-50/80 border border-amber-200 rounded-xl flex items-start gap-3"
      >
        <Info class="w-5 h-5 text-amber-700 shrink-0 mt-0.5" />
        <div class="text-xs text-amber-900 leading-relaxed">
          <p class="font-semibold text-sm text-amber-950">Mode Edit Pesanan — Data Pemesan Terkunci (Default)</p>
          <p class="mt-0.5">
            Data pemesan, rincian proyek, pengadaan, jadwal, nomor dokumen, jenis barang, dan harga satuan bersifat tetap (default). Anda hanya dapat mengubah <strong>Jumlah Qty</strong> barang di bawah.
          </p>
        </div>
      </div>

      <!-- BANNER JIKA MERINCI DARI PENGAJUAN KLIEN -->
      <div
        v-if="fromClientOrder"
        class="p-4 bg-white border border-slate-200 rounded-xl flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4"
      >
        <div class="flex items-start gap-3">
          <ClipboardList class="w-5 h-5 text-alpharo-600 shrink-0 mt-0.5" />
          <div>
            <div class="flex items-center flex-wrap gap-2">
              <span class="text-[13px] font-semibold text-slate-900">Merinci Pengajuan Rekanan Klien:</span>
              <span class="font-mono font-semibold text-slate-800 bg-slate-50 border border-slate-200 px-2 py-0.5 rounded-md text-xs">
                {{ fromClientOrder.orderNumber }} &bull; {{ fromClientOrder.clientName }}
              </span>
            </div>
            <p class="text-xs text-slate-600 mt-0.5">
              Data instansi, permohonan proyek, dan {{ (fromClientOrder.items || []).length }} item barang telah dimuat otomatis. Silakan lengkapi spesifikasi pengadaan & nomor dokumen resmi di bawah.
            </p>
          </div>
        </div>
        <Link
          href="/marketing/orders"
          class="text-xs font-semibold text-alpharo-700 hover:text-alpharo-900 underline whitespace-nowrap"
        >
          ← Kembali ke Daftar Order
        </Link>
      </div>

      <!-- 4-CARD 2x2 GRID (TERKUNCI PADA MODE EDIT REGULER R5, TERBUKA SAAT REVISI DIREKTUR) -->
      <fieldset :disabled="isLockedByR5" :class="['space-y-5 min-w-0', isLockedByR5 ? 'opacity-90' : '']">
      <div class="grid grid-cols-1 lg:grid-cols-2 gap-5 items-start">
        
        <!-- CARD 1: DATA PROJECT -->
        <div class="ui-panel bg-white rounded-xl border border-slate-200">
          <div class="px-5 py-3.5 rounded-t-xl border-b border-slate-100 flex items-center gap-2.5 bg-slate-50/50">
            <FolderKanban class="w-4 h-4 text-slate-700" />
            <h2 class="font-semibold text-slate-800 text-sm">Data Project</h2>
          </div>
          
          <div class="p-5 space-y-4">
            <div>
              <label for="order-draft-1" class="block text-xs font-medium text-slate-700 mb-1.5">ID Project</label>
              <input id="order-draft-1"
                :value="displayProjectId"
                type="text"
                disabled
                readonly
                class="w-full px-3.5 py-2 text-[13px] rounded-lg border border-slate-200 bg-slate-100 text-slate-600 font-mono font-semibold cursor-not-allowed focus:outline-hidden"
              />
            </div>

            <div>
              <label for="order-draft-2" class="block text-xs font-medium text-slate-700 mb-1.5">
                Nama Project <span class="text-rose-600">*</span>
              </label>
              <input id="order-draft-2"
                v-model="form.projectName"
                type="text"
                required
                placeholder="Masukkan nama project / pekerjaan..."
                class="w-full px-3.5 py-2 text-[13px] rounded-lg border border-slate-300 focus:outline-hidden focus:ring-2 focus:ring-alpharo-600/20 focus:border-alpharo-600 text-slate-800"
              />
            </div>

            <div>
              <label for="order-draft-3" class="block text-xs font-medium text-slate-700 mb-1.5">Deskripsi</label>
              <textarea id="order-draft-3"
                v-model="form.description"
                rows="3"
                placeholder="Deskripsi ruang lingkup project..."
                class="w-full px-3.5 py-2 text-[13px] rounded-lg border border-slate-300 focus:outline-hidden focus:ring-2 focus:ring-alpharo-600/20 focus:border-alpharo-600 text-slate-800 resize-y"
              ></textarea>
            </div>

            <div>
              <label for="order-draft-4" class="block text-xs font-medium text-slate-700 mb-1.5">
                Customer <span class="text-rose-600">*</span>
              </label>
              <div class="flex items-center gap-2">
                <select id="order-draft-4"
                  v-model="form.customerId"
                  :disabled="isLockedByR5"
                  required
                  :class="['flex-1 px-3.5 py-2 text-[13px] rounded-lg border text-slate-800 focus:outline-hidden focus:ring-2 focus:ring-alpharo-600/20 focus:border-alpharo-600', isLockedByR5 ? 'border-slate-200 bg-slate-100 cursor-not-allowed' : 'border-slate-300 bg-white']"
                  @change="onCustomerChange"
                >
                  <option value="" disabled>Pilih Customer</option>
                  <option v-for="c in store.clients" :key="c.id" :value="c.id">
                    {{ c.name }} ({{ c.code }})
                  </option>
                </select>
                <button
                  v-if="!isLockedByR5"
                  type="button"
                  class="ui-icon-btn ui-btn-tonal shrink-0"
                  title="Tambah Customer"
                  aria-label="Tambah Customer"
                  @click="quickCustomerModalOpen = true"
                >
                  <Plus class="w-4 h-4" />
                </button>
              </div>
            </div>

            <div>
              <label for="order-marketingName" class="block text-xs font-medium text-slate-700 mb-1.5">
                Marketing <span class="text-rose-600">*</span>
              </label>
              <select id="order-marketingName"
                v-model="form.marketingName"
                class="w-full px-3.5 py-2 text-[13px] rounded-lg border border-slate-300 bg-white text-slate-800 focus:outline-hidden focus:ring-2 focus:ring-alpharo-600/20 focus:border-alpharo-600"
              >
                <option value="" disabled>Pilih Marketing</option>
                <option v-for="name in marketingNames" :key="name" :value="name">{{ name }}</option>
              </select>
            </div>

            <div>
              <label for="order-draft-5" class="block text-xs font-medium text-slate-700 mb-1.5">
                Perusahaan Pelaksana <span class="text-rose-600">*</span>
              </label>
              <input id="order-draft-5"
                type="text"
                v-model="form.company"
                readonly
                disabled
                class="w-full px-3.5 py-2 text-[13px] rounded-lg border border-slate-200 bg-slate-100 text-slate-700 font-semibold cursor-not-allowed focus:outline-hidden"
              />
            </div>
          </div>
        </div>

        <!-- CARD 2: DATA PENGADAAN -->
        <div class="ui-panel bg-white rounded-xl border border-slate-200">
          <div class="px-5 py-3.5 rounded-t-xl border-b border-slate-100 flex items-center gap-2.5 bg-slate-50/50">
            <ClipboardList class="w-4 h-4 text-slate-700" />
            <h2 class="font-semibold text-slate-800 text-sm">Data Pengadaan</h2>
          </div>
          
          <div class="p-5 space-y-4">
            <div>
              <label for="order-draft-6" class="block text-xs font-medium text-slate-700 mb-1.5">Nama Kegiatan</label>
              <input id="order-draft-6"
                v-model="form.namaKegiatan"
                type="text"
                class="w-full px-3.5 py-2 text-[13px] rounded-lg border border-slate-300 focus:outline-hidden focus:ring-2 focus:ring-alpharo-600/20 focus:border-alpharo-600 text-slate-800"
              />
            </div>

            <div>
              <label for="order-draft-7" class="block text-xs font-medium text-slate-700 mb-1.5">Rincian Kegiatan</label>
              <input id="order-draft-7"
                v-model="form.rincianKegiatan"
                type="text"
                class="w-full px-3.5 py-2 text-[13px] rounded-lg border border-slate-300 focus:outline-hidden focus:ring-2 focus:ring-alpharo-600/20 focus:border-alpharo-600 text-slate-800"
              />
            </div>

            <div>
              <label for="order-draft-8" class="block text-xs font-medium text-slate-700 mb-1.5">Kode Rekening</label>
              <input id="order-draft-8"
                type="text"
                value="52323628813 (Bank DKI Jakarta - a.n. CV ALPHARO ARTHA JAYA)"
                disabled
                readonly
                class="w-full px-3.5 py-2 text-[13px] rounded-lg border border-slate-200 bg-slate-100 text-slate-700 font-mono font-semibold cursor-not-allowed focus:outline-hidden"
              />
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
              <div>
                <label for="order-draft-9" class="block text-xs font-medium text-slate-700 mb-1.5">Tahun Anggaran</label>
                <input id="order-draft-9"
                  v-model="form.tahunAnggaran"
                  type="text"
                  placeholder="2026"
                  class="w-full px-3.5 py-2 text-[13px] rounded-lg border border-slate-300 focus:outline-hidden focus:ring-2 focus:ring-alpharo-600/20 focus:border-alpharo-600 text-slate-800 font-mono"
                />
              </div>

              <div>
                <label for="order-draft-10" class="block text-xs font-medium text-slate-700 mb-1.5">Sumber Dana</label>
                <select id="order-draft-10"
                  v-model="form.sumberDana"
                  class="w-full px-3.5 py-2 text-[13px] rounded-lg border border-slate-300 bg-white text-slate-800 focus:outline-hidden focus:ring-2 focus:ring-alpharo-600/20 focus:border-alpharo-600"
                >
                  <option value="BOP">BOP</option>
                  <option value="BOS">BOS</option>
                  <option value="APBD">APBD</option>
                  <option value="Mandiri / Komite">Mandiri / Komite</option>
                  <option value="DAK Fisik">DAK Fisik</option>
                </select>
              </div>
            </div>

            <div>
              <label for="order-draft-11" class="block text-xs font-medium text-slate-700 mb-1.5">Kategori Barang/Jasa</label>
              <select id="order-draft-11"
                v-model="form.kategori"
                class="w-full px-3.5 py-2 text-[13px] rounded-lg border border-slate-300 bg-white text-slate-800 focus:outline-hidden focus:ring-2 focus:ring-alpharo-600/20 focus:border-alpharo-600"
              >
                <option value="Barang/Jasa">Barang/Jasa</option>
                <option value="Pengadaan Barang">Pengadaan Barang</option>
                <option value="Jasa Pemborongan/Konstruksi">Jasa Pemborongan/Konstruksi</option>
                <option value="Jasa Pemeliharaan">Jasa Pemeliharaan</option>
              </select>
            </div>

            <div>
              <label for="order-draft-12" class="block text-xs font-medium text-slate-700 mb-1.5">Pagu Anggaran</label>
              <input id="order-draft-12"
                v-model.number="form.paguAnggaran"
                type="number"
                min="0"
                class="w-full px-3.5 py-2 text-[13px] rounded-lg border border-slate-300 focus:outline-hidden focus:ring-2 focus:ring-alpharo-600/20 focus:border-alpharo-600 text-slate-800 text-right font-mono tabular-nums"
              />
            </div>
          </div>
        </div>

        <!-- CARD 3: NILAI DAN JADWAL -->
        <div class="ui-panel bg-white rounded-xl border border-slate-200">
          <div class="px-5 py-3.5 rounded-t-xl border-b border-slate-100 flex items-center gap-2.5 bg-slate-50/50">
            <CalendarClock class="w-4 h-4 text-slate-700" />
            <h2 class="font-semibold text-slate-800 text-sm">Nilai dan Jadwal</h2>
          </div>
          
          <div class="p-5 space-y-4">
            <div>
              <label for="order-draft-13" class="block text-xs font-medium text-slate-700 mb-1.5">
                Tgl Mulai <span class="text-rose-600">*</span>
              </label>
              <input id="order-draft-13"
                v-model="form.tglMulai"
                type="date"
                class="w-full px-3.5 py-2 text-[13px] rounded-lg border border-slate-300 bg-white focus:outline-hidden focus:ring-2 focus:ring-alpharo-600/20 focus:border-alpharo-600 text-slate-800"
              />
            </div>

            <div>
              <label for="order-draft-14" class="block text-xs font-medium text-slate-700 mb-1.5">
                Estimasi Tgl Selesai <span class="text-rose-600">*</span>
              </label>
              <input id="order-draft-14"
                v-model="form.estimasiSelesai"
                type="date"
                class="w-full px-3.5 py-2 text-[13px] rounded-lg border border-slate-300 bg-white focus:outline-hidden focus:ring-2 focus:ring-alpharo-600/20 focus:border-alpharo-600 text-slate-800"
              />
            </div>

            <div>
              <label for="order-draft-15" class="block text-xs font-medium text-slate-700 mb-1.5">Nilai Project (termasuk PPN 11%)</label>
              <input id="order-draft-15"
                :value="calculatedGrandTotal" readonly
                type="number"
                min="0"
                class="w-full px-3.5 py-2 text-[13px] rounded-lg border border-slate-300 focus:outline-hidden focus:ring-2 focus:ring-alpharo-600/20 focus:border-alpharo-600 text-slate-800 text-right font-mono tabular-nums font-semibold"
                aria-description="Total barang termasuk PPN 11%, dibulatkan ke rupiah penuh"
              />
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
              <div>
                <label for="order-draft-16" class="block text-xs font-medium text-slate-700 mb-1.5">Nilai Invoice</label>
                <input id="order-draft-16"
                  :value="form.nilaiInvoice"
                  type="number"
                  disabled
                  readonly
                  class="w-full px-3.5 py-2 text-[13px] rounded-lg border border-slate-200 bg-slate-100 text-slate-600 text-right font-mono tabular-nums cursor-not-allowed"
                />
              </div>

              <div>
                <label for="order-draft-17" class="block text-xs font-medium text-slate-700 mb-1.5">Invoice Dibayar</label>
                <input id="order-draft-17"
                  :value="form.invoiceDibayar"
                  type="number"
                  disabled
                  readonly
                  class="w-full px-3.5 py-2 text-[13px] rounded-lg border border-slate-200 bg-slate-100 text-slate-600 text-right font-mono tabular-nums cursor-not-allowed"
                />
              </div>
            </div>
          </div>
        </div>

        <!-- CARD 4: PENANGGUNG JAWAB DOKUMEN -->
        <div class="ui-panel bg-white rounded-xl border border-slate-200">
          <div class="px-5 py-3.5 rounded-t-xl border-b border-slate-100 flex items-center gap-2.5 bg-slate-50/50">
            <UserCheck class="w-4 h-4 text-slate-700" />
            <h2 class="font-semibold text-slate-800 text-sm">Penanggung Jawab Dokumen</h2>
          </div>
          
          <div class="p-5 space-y-4">
            <div>
              <label for="order-draft-18" class="block text-xs font-medium text-slate-700 mb-1.5">Nama Penanggung Jawab <span class="text-rose-600">*</span></label>
              <input id="order-draft-18"
                v-model="form.penanggungJawabNama"
                type="text"
                placeholder="Contoh: Bpk. Supri, M.Pd."
                class="w-full px-3.5 py-2 text-[13px] rounded-lg border border-slate-300 bg-white text-slate-800 focus:outline-hidden focus:ring-2 focus:ring-alpharo-600/20 focus:border-alpharo-600"
              />
            </div>

            <div>
              <label for="order-draft-19" class="block text-xs font-medium text-slate-700 mb-1.5">Jabatan Penanggung Jawab</label>
              <input id="order-draft-19"
                v-model="form.penanggungJawabJabatan"
                type="text"
                placeholder="Contoh: Kepala Sekolah / Kuasa Pengguna Anggaran"
                class="w-full px-3.5 py-2 text-[13px] rounded-lg border border-slate-300 bg-white text-slate-800 focus:outline-hidden focus:ring-2 focus:ring-alpharo-600/20 focus:border-alpharo-600"
              />
            </div>

            <div>
              <label for="order-draft-20" class="block text-xs font-medium text-slate-700 mb-1.5">NIP Penanggung Jawab</label>
              <input id="order-draft-20"
                v-model="form.penanggungJawabNip"
                type="text"
                placeholder="Contoh: 19720815 199803 1 004"
                class="w-full px-3.5 py-2 text-[13px] rounded-lg border border-slate-300 bg-white text-slate-800 font-mono focus:outline-hidden focus:ring-2 focus:ring-alpharo-600/20 focus:border-alpharo-600"
              />
            </div>

            <div>
              <label for="order-draft-21" class="block text-xs font-medium text-slate-700 mb-1.5">Kota Tanda Tangan</label>
              <input id="order-draft-21"
                v-model="form.kotaTandaTangan"
                type="text"
                placeholder="Contoh: Jakarta Timur"
                class="w-full px-3.5 py-2 text-[13px] rounded-lg border border-slate-300 bg-white text-slate-800 focus:outline-hidden focus:ring-2 focus:ring-alpharo-600/20 focus:border-alpharo-600"
              />
            </div>
          </div>
        </div>
      </div>

      <!-- CARD 5: PREVIEW NOMOR DOKUMEN COMPANY -->
      <div class="ui-panel bg-white rounded-xl border border-slate-200">
        <div class="px-5 py-3.5 rounded-t-xl border-b border-slate-100 flex items-center gap-2.5 bg-slate-50/50">
          <Hash class="w-4 h-4 text-slate-700" />
          <h2 class="font-semibold text-slate-800 text-sm">Preview Nomor Dokumen Perusahaan</h2>
        </div>

        <div class="p-5 space-y-4">
          <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
            <div>
              <label for="order-draft-22" class="block text-xs font-medium text-slate-700 mb-1.5">Penawaran</label>
              <input id="order-draft-22"
                v-model="form.docNumbers.penawaran"
                type="text"
                placeholder="001/SPH/AAJ/X/2026"
                class="w-full px-3.5 py-2 text-[13px] rounded-lg border border-slate-300 bg-white text-slate-800 font-mono focus:outline-hidden focus:ring-2 focus:ring-alpharo-600/20 focus:border-alpharo-600"
              />
            </div>

            <div>
              <label for="order-draft-23" class="block text-xs font-medium text-slate-700 mb-1.5">Surat Jalan</label>
              <input id="order-draft-23"
                v-model="form.docNumbers.suratJalan"
                type="text"
                placeholder="001/SJ/AAJ/X/2026"
                class="w-full px-3.5 py-2 text-[13px] rounded-lg border border-slate-300 bg-white text-slate-800 font-mono focus:outline-hidden focus:ring-2 focus:ring-alpharo-600/20 focus:border-alpharo-600"
              />
            </div>

            <div>
              <label for="order-draft-24" class="block text-xs font-medium text-slate-700 mb-1.5">Faktur</label>
              <input id="order-draft-24"
                v-model="form.docNumbers.faktur"
                type="text"
                placeholder="001/FP/AAJ/X/2026"
                class="w-full px-3.5 py-2 text-[13px] rounded-lg border border-slate-300 bg-white text-slate-800 font-mono focus:outline-hidden focus:ring-2 focus:ring-alpharo-600/20 focus:border-alpharo-600"
              />
            </div>

            <div>
              <label for="order-draft-25" class="block text-xs font-medium text-slate-700 mb-1.5">Kuitansi</label>
              <input id="order-draft-25"
                v-model="form.docNumbers.kuitansi"
                type="text"
                placeholder="001/KW/AAJ/X/2026"
                class="w-full px-3.5 py-2 text-[13px] rounded-lg border border-slate-300 bg-white text-slate-800 font-mono focus:outline-hidden focus:ring-2 focus:ring-alpharo-600/20 focus:border-alpharo-600"
              />
            </div>
          </div>

          <div class="flex items-start gap-1.5 text-xs text-slate-500 pt-1">
            <Info class="w-4 h-4 text-slate-400 shrink-0 mt-0.5" />
            <p>
              Nomor dapat diubah. Saat Project disimpan, nomor akan dicadangkan dan dipakai oleh dokumen pertama pada masing-masing jenis.
            </p>
          </div>
        </div>
      </div>
      </fieldset>

      <!-- DAFTAR BARANG YANG DIPESAN -->
      <div class="ui-panel bg-white rounded-xl border border-slate-200">
        <button
          type="button"
          class="w-full px-5 py-3.5 rounded-t-xl border-b border-slate-100 flex items-center justify-between bg-slate-50/50 hover:bg-slate-100/50 transition-colors text-left"
          @click="showItemsSection = !showItemsSection"
        >
          <div class="flex items-center gap-2.5">
            <Boxes class="w-4 h-4 text-slate-700" />
            <div>
              <h2 class="font-semibold text-slate-800 text-sm">Rincian Barang / Material Pengadaan</h2>
              <p class="text-xs text-slate-500">
                {{ form.items.length }} item barang terdaftar &bull; Total Kalkulasi: Rp {{ calculatedItemsTotal.toLocaleString('id-ID') }}
              </p>
            </div>
          </div>
          <ChevronDown :class="[showItemsSection ? 'rotate-180' : '', 'w-4 h-4 text-slate-500 transition-transform']" />
        </button>

        <div v-if="showItemsSection" class="p-5 space-y-4">
          <div class="flex items-center justify-between gap-3">
            <p class="text-[13px] text-slate-600">
              {{ isLockedByR5 ? 'Ubah jumlah barang (Qty) yang dipesan sesuai kebutuhan. Jenis barang dan harga satuan terkunci.' : 'Pilih barang resmi yang terdaftar pada Master Katalog gudang:' }}
            </p>
            <button
              v-if="!isLockedByR5"
              type="button"
              class="ui-btn ui-btn-tonal ui-btn-sm"
              @click="addItemRow"
            >
              <Plus class="w-3.5 h-3.5" />
              <span>Tambah Baris Barang</span>
            </button>
          </div>

          <div class="overflow-x-auto">
            <table class="ui-table w-full text-left text-[13px] border-collapse">
              <thead class="hidden sm:table-header-group">
                <tr class="bg-slate-50 border-b border-slate-200 text-slate-600 font-semibold uppercase text-xs">
                  <th class="py-2.5 px-3">Produk / Material Gudang</th>
                  <th class="py-2.5 px-3 text-center w-28">Jumlah Qty</th>
                  <th class="py-2.5 px-3 text-right w-36">Harga Satuan (Rp)</th>
                  <th class="py-2.5 px-3 text-right w-40">Subtotal</th>
                  <th v-if="!isLockedByR5" class="py-2.5 px-3 text-center w-12">Hapus</th>
                </tr>
              </thead>
              <tbody class="block divide-y divide-slate-100 sm:table-row-group">
                <tr v-for="(it, idx) in form.items" :key="idx" class="grid grid-cols-2 gap-x-3 px-3 py-3 hover:bg-slate-50/50 sm:table-row sm:p-0">
                  <td class="col-span-2 block min-w-0 space-y-1.5 pb-3 sm:table-cell sm:px-3 sm:py-2.5">
                    <span class="mb-1 block text-xs font-medium text-slate-500 sm:hidden">Produk / Material Gudang</span>
                    <template v-if="isLockedByR5">
                      <div class="min-w-0 py-0.5 text-[13px]">
                        <p class="font-semibold text-slate-900 break-words">{{ it.name }}</p>
                        <p class="text-xs font-mono text-slate-500 mt-0.5">{{ it.sku }} · {{ it.unit }}</p>
                      </div>
                    </template>
                    <template v-else>
                      <SearchableSelect
                        v-model="it.productId"
                        :aria-label="`Barang pesanan ${idx + 1}`"
                        :options="productOptions"
                        placeholder="Pilih barang dari Master Katalog..."
                        search-placeholder="Cari nama, kode, atau satuan barang..."
                        @change="onProductSelect(it)"
                      />
                      <p v-if="it.sku && it.name" class="text-xs text-slate-600 px-1">
                        <span class="font-mono font-semibold text-slate-700">{{ it.sku }}</span> · {{ it.name }}
                      </p>
                      <p v-if="catalogSynced && it.sku && !store.products.some(product => product.sku === it.sku)" class="text-xs leading-relaxed text-amber-800">
                        Barang ini belum terdaftar di katalog gudang. Pilih barang resmi dari Master Katalog.
                      </p>
                    </template>
                    <p v-if="it.specs" class="text-xs text-slate-600 border-l-2 border-amber-500 pl-2">
                      <strong>Permintaan Klien:</strong> {{ it.specs }}
                    </p>
                  </td>
                  <td class="block min-w-0 py-2 sm:table-cell sm:px-3 sm:py-2.5">
                    <span class="mb-1 block text-xs font-medium text-slate-500 sm:hidden">Jumlah</span>
                    <input
                      v-model.number="it.qty"
                      type="number"
                      min="1"
                      step="1"
                      required
                      :aria-label="`Jumlah barang ${idx + 1}`"
                      class="w-full px-2.5 py-1.5 text-[13px] rounded-lg border border-slate-300 bg-white text-center font-semibold focus:outline-hidden focus:ring-2 focus:ring-alpharo-600/20 focus:border-alpharo-600"
                    />
                    <p class="mt-1 text-center text-xs text-slate-500">{{ it.unit }}</p>
                  </td>
                  <td class="block min-w-0 py-2 sm:table-cell sm:px-3 sm:py-2.5">
                    <span class="mb-1 block text-xs font-medium text-slate-500 sm:hidden">Harga Satuan (Rp)</span>
                    <input
                      v-model.number="it.price"
                      step="0.01"
                      min="0"
                      :disabled="isLockedByR5 || hasCatalogPrice(it)"
                      :readonly="isLockedByR5 || hasCatalogPrice(it)"
                      :aria-label="`Harga barang ${idx + 1}`"
                      type="number"
                      :class="[
                        'w-full px-2.5 py-1.5 text-[13px] rounded-lg border text-right font-mono tabular-nums',
                        (isLockedByR5 || hasCatalogPrice(it)) ? 'border-slate-200 bg-slate-100 text-slate-600 cursor-not-allowed' : 'border-slate-300 bg-white text-slate-800',
                      ]"
                    />
                    <p v-if="!isLockedByR5 && catalogSynced && it.productId && !(Number(it.price) > 0)" class="mt-1 text-xs leading-relaxed text-amber-800">Harga jual belum diisi. Isi harga penawaran.</p>
                  </td>
                  <td class="block min-w-0 py-2 font-mono tabular-nums font-semibold text-slate-900 sm:table-cell sm:px-3 sm:py-2.5 sm:text-right">
                    <span class="mb-1 block font-sans text-xs font-medium text-slate-500 sm:hidden">Subtotal</span>
                    Rp {{ ((it.qty || 0) * (it.price || 0)).toLocaleString('id-ID') }}
                  </td>
                  <td v-if="!isLockedByR5" class="block self-end justify-self-end py-2 text-center sm:table-cell sm:px-3 sm:py-2.5">
                    <button
                      type="button"
                      :aria-label="`Hapus barang ${idx + 1}`"
                      class="ui-btn ui-btn-danger-ghost ui-btn-sm"
                      @click="removeItemRow(idx)"
                    >
                      <Trash2 class="w-4 h-4" />
                      <span class="text-xs sm:hidden">Hapus</span>
                    </button>
                  </td>
                </tr>
                <tr v-if="form.items.length === 0">
                  <td :colspan="isLockedByR5 ? 4 : 5" class="py-6 text-center text-slate-500"><div class="ui-empty-state">
                    Belum ada item barang ditambahkan. Klik "Tambah Baris Barang" untuk memilih dari Master Katalog.
                  </div></td>
                </tr>
              </tbody>
            </table>
          </div>

          <div v-if="!isLockedByR5" class="flex flex-wrap items-center justify-between gap-2 pt-3 border-t border-slate-200 text-[13px]">
            <span class="text-slate-600">Gunakan total kalkulasi barang sebagai Nilai Project:</span>
            <button
              v-if="calculatedItemsTotal > 0"
              type="button"
              class="ui-btn ui-btn-secondary ui-btn-sm"
              @click="applyItemsTotalToProject"
            >
              Terapkan Rp {{ calculatedItemsTotal.toLocaleString('id-ID') }} ke Nilai Project
            </button>
          </div>
        </div>
      </div>

      <!-- ACTION BUTTONS -->
      <div class="flex items-center justify-end gap-3 pt-4">
        <Link
          href="/marketing/orders"
          class="ui-btn ui-btn-secondary"
        >
          Batal
        </Link>

        <button
          type="submit" :disabled="orderSync.busy || orderSync.loading"
          class="ui-btn ui-btn-primary"
        >
          <CheckSquare class="w-4 h-4" />
          <span>Simpan</span>
        </button>
      </div>
    </form>

    <!-- TAMBAH CUSTOMER MODAL (PERSIS SESUAI GAMBAR TANGKAPAN LAYAR) -->
    <CustomerFormModal
      :show="quickCustomerModalOpen"
      @close="quickCustomerModalOpen = false"
      @saved="onCustomerCreated"
    />


  </AppLayout>
</template>

<script setup>
import { ref, computed, onMounted, watch } from 'vue';
import { useRouter, useRoute } from '../../navigation';
import AppLayout from '../../components/layout/AppLayout.vue';
import CustomerFormModal from '../../components/common/CustomerFormModal.vue';
import { store, storeActions, orderSync, clientSync } from '../../stores/mockData';
import { orderError } from '../../services/orderWorkflow';
import api from '../../services/api';
import SearchableSelect from '../../components/common/SearchableSelect.vue';
import { useToast } from '../../services/toast';
import { calculateItemsTaxTotals } from '../../utils/salesTax';
import {
  ArrowLeft,
  FolderKanban,
  ClipboardList,
  CalendarClock,
  UserCheck,
  Hash,
  Boxes,
  Plus,
  Trash2,
  ChevronDown,
  Info,
  CheckSquare,
} from 'lucide-vue-next';

const router = useRouter();
const route = useRoute();
const toast = useToast();
const catalogSynced = ref(false);
const productOptions = computed(() =>
  store.products.map(product => ({
    value: product.id,
    label: `[${product.sku}] ${product.name}`,
    description: `Tersedia: ${product.available_stock ?? product.stock} ${product.unit}`,
    searchText: `${product.sku} ${product.name} ${product.unit}`,
  })),
);

const isEdit = computed(() => Boolean(route.params.id));
const editingOrderRecord = computed(() =>
  isEdit.value ? store.orders.find((o) => String(o.id) === String(route.params.id)) || null : null
);
const isRevisionEdit = computed(() => Boolean(
  isEdit.value && (editingOrderRecord.value?.directorRevisionPending || editingOrderRecord.value?.revisionNotes)
));
const isUnreviewedPortalOrder = computed(() => Boolean(
  isEdit.value
  && editingOrderRecord.value?.source === 'public_portal'
  && !editingOrderRecord.value?.stockReservedByMarketing
));
const isLockedByR5 = computed(() => isEdit.value && !isRevisionEdit.value && !isUnreviewedPortalOrder.value);
const revisionNoteText = computed(() =>
  editingOrderRecord.value?.revisionNotes || editingOrderRecord.value?.approvalNotes || 'Periksa kembali rincian pesanan dan barang.'
);
const hasCatalogPrice = (it) => {
  const prod = store.products.find((p) => (it.productId && p.id === Number(it.productId)) || (it.sku && p.sku === it.sku));
  return Number(prod?.sell_price || 0) > 0;
};
const marketingNames = computed(() => [...new Set([
  'Budi Hartono, S.T.', 'Ahmad Fauzi', 'Rina Wijaya, S.E.', 'Staff Pemasaran Internal',
  store.currentUser?.name, form.value.marketingName,
].filter(Boolean))]);
const showItemsSection = ref(true);

const ROMAN_MONTHS = ['I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX', 'X', 'XI', 'XII'];
function currentWibPeriod() {
  const [year, month] = new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Jakarta', year: 'numeric', month: '2-digit' })
    .format(new Date())
    .split('-');
  return { romanMonth: ROMAN_MONTHS[Number(month) - 1] || 'I', year };
}

const quickCustomerModalOpen = ref(false);

const fromClientOrder = ref(null);
const existingProjectNumbers = ref([]);

// Dynamic next project ID
const displayProjectId = computed(() => {
  if (isEdit.value && form.value.projectId) {
    return form.value.projectId;
  }
  const orderNums = (store.orders || []).map(o => {
    const num = parseInt(String(o.projectId || o.details?.projectId || '').replace(/\D/g, ''), 10);
    return isNaN(num) ? 0 : num;
  });
  const allNums = [...orderNums, ...existingProjectNumbers.value, store.orders.length];
  const maxNum = Math.max(0, ...allNums);
  return `PR${String(maxNum + 1).padStart(5, '0')}`;
});


const todayDate = new Date().toISOString().split('T')[0];

const form = ref({
  id: null,
  fromOrderId: null,
  projectId: '',
  projectName: '',
  description: '',
  customerId: '',
  marketingName: '',
  company: 'CV Alpharo Artha Jaya',
  namaKegiatan: '',
  rincianKegiatan: '',
  kodeRekening: '',
  tahunAnggaran: '2026',
  sumberDana: 'BOP',
  kategori: 'Barang/Jasa',
  paguAnggaran: 0,
  tglMulai: todayDate,
  estimasiSelesai: todayDate,
  nilaiProject: 0,
  nilaiInvoice: 0,
  invoiceDibayar: 0,
  penanggungJawabNama: '',
  penanggungJawabJabatan: '',
  penanggungJawabNip: '',
  kotaTandaTangan: '',
  docNumbers: {
    penawaran: '',
    suratJalan: '',
    faktur: '',
    kuitansi: '',
  },
  items: [],
});

const orderTaxTotals = computed(() => calculateItemsTaxTotals(
  form.value.items,
  (it) => Number(it.price || 0),
  (it) => Number(it.qty || 0),
));
const calculatedItemsTotal = computed(() => orderTaxTotals.value.subtotal);
const calculatedGrandTotal = computed(() => orderTaxTotals.value.grandTotal);
watch(calculatedGrandTotal, total => { form.value.nilaiProject = total; form.value.nilaiInvoice = total; });

const applyItemsTotalToProject = () => {
  form.value.nilaiProject = calculatedGrandTotal.value;
  form.value.nilaiInvoice = calculatedGrandTotal.value;
  form.value.paguAnggaran = calculatedItemsTotal.value;
  toast.info(`Nilai Project diperbarui: Rp ${calculatedGrandTotal.value.toLocaleString('id-ID')} (termasuk PPN 11%)`);
};

const onCustomerChange = () => {
  const client = store.clients.find((c) => c.id === Number(form.value.customerId));
  if (client) {
    form.value.kotaTandaTangan = client.city || 'Jakarta Timur';
    if (client.contactPerson) {
      form.value.penanggungJawabNama = client.contactPerson;
      form.value.penanggungJawabJabatan = 'Kepala Sekolah / Kuasa Pengguna Anggaran';
      form.value.penanggungJawabNip = '';
    }
  }
};

function cleanOrderSeq(orderLike, fallbackSeq = 1) {
  const ordMatch = String(orderLike?.orderNumber || '').match(/(\d+)$/);
  if (ordMatch) return ordMatch[1].slice(-3).padStart(3, '0');
  const srvNum = Number(orderLike?.serverId || String(orderLike?.id || '').replace(/\D+/g, ''));
  return String(srvNum > 0 ? srvNum : fallbackSeq).padStart(3, '0');
}

function sanitizeDocNumbersMap(docNumbers, fallbackSeq = '001') {
  if (!docNumbers || typeof docNumbers !== 'object') return null;
  const cleaned = {};
  for (const [k, v] of Object.entries(docNumbers)) {
    cleaned[k] = typeof v === 'string'
      ? v.trim().replace(/^server-(\d+)\//i, (_, digits) => `${String(digits || fallbackSeq).padStart(3, '0')}/`)
      : v;
  }
  return cleaned;
}

const updateDocNumbers = () => {
  form.value.company = 'CV Alpharo Artha Jaya';

  const nextNum = String((store.orders?.length || 0) + 1).padStart(3, '0');
  const { romanMonth, year } = currentWibPeriod();

  form.value.docNumbers = {
    penawaran: `${nextNum}/SPH/AAJ/${romanMonth}/${year}`,
    suratJalan: `${nextNum}/SJ/AAJ/${romanMonth}/${year}`,
    faktur: `${nextNum}/FP/AAJ/${romanMonth}/${year}`,
    kuitansi: `${nextNum}/KW/AAJ/${romanMonth}/${year}`,
  };
};

const addItemRow = () => {
  if (isLockedByR5.value) return;
  form.value.items.push({
    productId: null,
    name: '',
    sku: '',
    qty: 1,
    unit: '',
    price: 0,
  });
};

const removeItemRow = (idx) => {
  if (isLockedByR5.value) return;
  form.value.items.splice(idx, 1);
};

const onProductSelect = (it) => {
  const prod = store.products.find((p) => p.id === Number(it.productId));
  if (prod) {
    it.name = prod.name;
    it.sku = prod.sku;
    it.unit = prod.unit;
    it.price = prod.sell_price || prod.price || 0;
  }
};

const onCustomerCreated = (newClient) => {
  form.value.customerId = newClient.id;
  onCustomerChange();
  toast.success(`Customer ${newClient.name} terpilih otomatis!`);
};

const initForm = async () => {
  await Promise.all([storeActions.loadClients(), storeActions.loadOrders()]);
  try {
    const projRes = await api.get('/spj/projects');
    if (Array.isArray(projRes.data?.data)) {
      existingProjectNumbers.value = projRes.data.data.map(p => {
        const num = parseInt(String(p.project_id || '').replace(/\D/g, ''), 10);
        return isNaN(num) ? 0 : num;
      });
    }
  } catch { /* Ignored */ }
  try {
    const response = await api.get('/products?per_page=5000');
    if (Array.isArray(response.data.data)) store.products = response.data.data.map(product => ({
      ...product, price: product.sell_price ?? product.price, costPrice: product.hpp ?? product.costPrice,
    }));
    catalogSynced.value = Array.isArray(response.data.data);
  } catch { toast.warning('Katalog gudang belum tersinkron. Pengajuan tetap akan diperiksa dari stok server.'); }

  if (isEdit.value) {
    const existing = store.orders.find((o) => String(o.id) === String(route.params.id));
    if (existing) {
      if (existing.status !== 'Draft') {
        toast.error('Rincian pesanan terkunci setelah diajukan.');
        router.replace('/marketing/orders');
        return;
      }
      form.value = {
        ...form.value,
        id: existing.id,
        version: existing.version,
        projectId: existing.projectId || `PR${cleanOrderSeq(existing).padStart(5, '0')}`,
        projectName: existing.projectName || '',
        description: existing.description || '',
        customerId: existing.clientId || '',
        marketingName: existing.marketingName || existing.submittedBy || store.currentUser?.name || 'Budi Hartono, S.T.',
        company: 'CV Alpharo Artha Jaya',
        namaKegiatan: existing.namaKegiatan || existing.projectName || '',
        rincianKegiatan: existing.rincianKegiatan || '',
        kodeRekening: existing.kodeRekening || '52323628813',
        tahunAnggaran: existing.tahunAnggaran || '2026',
        sumberDana: existing.sumberDana || 'BOP',
        kategori: existing.kategori || 'Barang/Jasa',
        paguAnggaran: existing.paguAnggaran || existing.grandTotal || 0,
        tglMulai: existing.date || todayDate,
        estimasiSelesai: existing.estimasiSelesai || todayDate,
        nilaiProject: existing.grandTotal || 0,
        nilaiInvoice: existing.nilaiInvoice || existing.grandTotal || 0,
        invoiceDibayar: existing.invoiceDibayar || 0,
        penanggungJawabNama: existing.penanggungJawabNama || existing.contactPerson || '',
        penanggungJawabJabatan: existing.penanggungJawabJabatan || (existing.contactPerson ? 'Kepala Sekolah / Kuasa Pengguna Anggaran' : ''),
        penanggungJawabNip: existing.penanggungJawabNip || '',
        kotaTandaTangan: existing.kotaTandaTangan || store.clients.find(c => c.id === Number(existing.clientId))?.city || 'Jakarta Timur',
        docNumbers: sanitizeDocNumbersMap(existing.docNumbers, cleanOrderSeq(existing)) || (() => {
          const { romanMonth, year } = currentWibPeriod();
          const num = cleanOrderSeq(existing);
          return {
            penawaran: `${num}/SPH/AAJ/${romanMonth}/${year}`,
            suratJalan: `${num}/SJ/AAJ/${romanMonth}/${year}`,
            faktur: `${num}/FP/AAJ/${romanMonth}/${year}`,
            kuitansi: `${num}/KW/AAJ/${romanMonth}/${year}`,
          };
        })(),
        items: existing.items && existing.items.length ? existing.items.map(item => ({ ...item, productId: store.products.find(product => product.sku === item.sku)?.id ?? null })) : [],
      };
      showItemsSection.value = true;
    }
  } else if (route.query.fromOrderId) {
    const target = String(route.query.fromOrderId).trim();
    const fromOrder = store.orders.find(
      (o) =>
        String(o.id) === target ||
        (o.orderNumber && o.orderNumber.trim().toUpperCase() === target.toUpperCase())
    );
    if (fromOrder) {
      fromClientOrder.value = fromOrder;
      form.value.fromOrderId = fromOrder.id;
      form.value.version = fromOrder.version;
      form.value.projectId = displayProjectId.value;
      form.value.projectName = fromOrder.projectName || '';
      form.value.description = fromOrder.notes || `Pengajuan kebutuhan dari rekanan ${fromOrder.clientName}`;
      form.value.customerId = fromOrder.clientId || '';

      form.value.marketingName = fromOrder.marketingName || store.currentUser?.name || 'Budi Hartono, S.T.';
      form.value.company = 'CV Alpharo Artha Jaya';
      form.value.namaKegiatan = fromOrder.projectName || '';
      form.value.rincianKegiatan = fromOrder.notes || '';
      form.value.kodeRekening = '52323628813';
      form.value.tahunAnggaran = '2026';
      form.value.sumberDana = 'BOP';
      form.value.kategori = 'Barang/Jasa';
      form.value.paguAnggaran = fromOrder.grandTotal || 0;
      form.value.nilaiProject = fromOrder.grandTotal || fromOrder.subtotal || 0;
      form.value.nilaiInvoice = fromOrder.grandTotal || 0;
      form.value.invoiceDibayar = 0;
      form.value.items = fromOrder.items && fromOrder.items.length ? JSON.parse(JSON.stringify(fromOrder.items)) : [];
      showItemsSection.value = true;
      updateDocNumbers();
      onCustomerChange();
      if (fromOrder.contactPerson) {
        form.value.penanggungJawabNama = fromOrder.contactPerson;
        form.value.penanggungJawabJabatan = 'Kepala Sekolah / Kuasa Pengguna Anggaran';
        form.value.penanggungJawabNip = '';
      }
    }
  } else {
    form.value.projectId = displayProjectId.value;
    form.value.marketingName = '';
    form.value.company = 'CV Alpharo Artha Jaya';
    updateDocNumbers();
    form.value.items = [];
  }
};

onMounted(initForm);
watch(() => [route.params.id, route.query.fromOrderId], initForm);

const handleSubmit = async () => {
  if (orderSync.busy) return;
  if (!form.value.customerId) {
    toast.error('Silakan pilih Customer terlebih dahulu.');
    return;
  }
  if (!form.value.projectName) {
    toast.error('Nama Project wajib diisi.');
    return;
  }

  const client = store.clients.find((c) => c.id === Number(form.value.customerId)) || { name: 'Customer' };

  // Final items from form (R3: wajib barang dari Master Katalog)
  if (!form.value.items.length || form.value.items.some(item => !item.sku || !item.name || !Number.isInteger(Number(item.qty)) || !(Number(item.qty) > 0) || !Number.isFinite(Number(item.price)) || Number(item.price) < 0)) {
    toast.error('Lengkapi barang dari Master Katalog, jumlah (bilangan bulat >= 1), dan harga pesanan terlebih dahulu.');
    return;
  }
  if (!isLockedByR5.value && catalogSynced.value && form.value.items.some(item => !store.products.some(p => p.sku === item.sku))) {
    toast.error('Semua barang pesanan wajib dipilih dari Master Katalog gudang (barang custom tidak diperbolehkan).');
    return;
  }
  const finalItems = form.value.items;

  const payload = {
    projectId: displayProjectId.value,
    clientId: Number(form.value.customerId),
    projectName: form.value.projectName,
    description: form.value.description,
    company: form.value.company || 'CV Alpharo Artha Jaya',
    marketingName: form.value.marketingName || store.currentUser?.name,
    namaKegiatan: form.value.namaKegiatan,
    rincianKegiatan: form.value.rincianKegiatan,
    kodeRekening: '52323628813',
    nomorRekening: '52323628813',
    bankPenerima: 'Bank DKI Jakarta (a.n. CV ALPHARO ARTHA JAYA)',
    tahunAnggaran: form.value.tahunAnggaran,
    sumberDana: form.value.sumberDana,
    kategori: form.value.kategori,
    paguAnggaran: form.value.paguAnggaran,
    tglMulai: form.value.tglMulai,
    estimasiSelesai: form.value.estimasiSelesai,
    nilaiProject: form.value.nilaiProject,
    nilaiInvoice: form.value.nilaiInvoice,
    invoiceDibayar: form.value.invoiceDibayar,
    penanggungJawabNama: form.value.penanggungJawabNama,
    penanggungJawabJabatan: form.value.penanggungJawabJabatan,
    penanggungJawabNip: form.value.penanggungJawabNip,
    kotaTandaTangan: form.value.kotaTandaTangan,
    docNumbers: form.value.docNumbers,
    submitDirectly: false, // Disimpan sebagai project / order
    items: finalItems,
  };

  try {
    const target = form.value.id || form.value.fromOrderId;
    if (target) {
      const existing = store.orders.find(order => String(order.id) === String(target));
      if (!existing || !['Draft', 'Diajukan Client'].includes(existing.status)) {
        throw new Error('Rincian pesanan terkunci setelah diajukan.');
      }
      const customerChanged = Number(existing.clientId) !== Number(form.value.customerId);
      const customerOverrides = customerChanged
        ? {
            address: client.address || '',
            phone: client.phone || '',
            email: client.email || '',
            contactPerson: client.contactPerson || '',
            customerProfile: undefined,
          }
        : {};
      await storeActions.saveOrderDraft({
        ...existing,
        ...customerOverrides,
        ...payload,
        docNumbers: sanitizeDocNumbersMap(payload.docNumbers, cleanOrderSeq(existing)) || payload.docNumbers,
        version: form.value.version ?? existing.version,
        clientName: client.name,
      });
      toast.success(isLockedByR5.value ? 'Jumlah barang pesanan berhasil diperbarui.' : 'Perubahan pesanan tersimpan. Ajukan ke Warehouse bila stok kurang, atau teruskan pesanan bila stok siap.');
    } else {
      await storeActions.createOrder(payload);
      toast.success('Draft pesanan tersimpan. Ajukan ke Warehouse bila stok kurang, atau teruskan pesanan bila stok siap.');
    }
    router.push('/marketing/orders');
  } catch (error) { toast.error(orderError(error)); }
};
</script>
