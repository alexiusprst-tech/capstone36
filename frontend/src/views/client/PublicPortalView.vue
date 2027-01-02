<template>
  <div class="portal-shell ui-scope min-h-screen flex flex-col font-sans text-slate-800">
    <a href="#portal-content" class="skip-link">Lewati ke konten</a>
    <header class="company-portal-header sticky top-0 z-40">
      <div class="company-portal-header-inner">
        <button type="button" class="company-portal-brand" aria-label="Beranda profil CV Alpharo Artha Jaya" @click="setTab('profile')">
          <AlpharoLogo theme="dark" size="md" :show-tagline="true" />
        </button>
        <nav class="company-portal-nav" aria-label="Navigasi portal publik">
          <button v-for="tab in portalTabs" :key="tab.key" type="button" :aria-current="activeTab === tab.key ? 'page' : undefined" :class="{ 'is-active': activeTab === tab.key }" @click="setTab(tab.key)">
            <component :is="tab.icon" class="size-4" />
            <span>{{ tab.label }}</span>
          </button>
        </nav>
        <div v-if="authenticatedClient" class="flex items-center gap-2 shrink-0">
          <span class="hidden sm:inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-slate-50 px-2.5 py-1.5 text-xs font-semibold text-slate-700 max-w-[200px] truncate" :title="authenticatedClient.name">
            <User class="size-3.5 text-alpharo-600 shrink-0" />
            <span class="truncate">{{ authenticatedClient.name }}</span>
          </span>
          <button type="button" class="company-staff-login company-staff-logout cursor-pointer" @click="handleClientLogout">
            <LogOut class="size-4" />
            <span>Keluar</span>
          </button>
        </div>
        <Link v-else href="/login" class="company-staff-login"><LogIn class="size-4" /><span>Masuk</span></Link>
      </div>
    </header>

    <section v-if="activeTab !== 'profile'" class="bg-white border-b border-slate-200 px-5 py-7">
      <div class="max-w-7xl mx-auto">
        <p class="text-xs text-alpharo-600 font-semibold uppercase tracking-widest mb-2">Portal Publik Rekanan</p>
        <h1 class="text-xl sm:text-2xl font-semibold text-slate-900">{{ portalTabs.find(tab => tab.key === activeTab)?.title }}</h1>
        <p class="text-xs sm:text-sm text-slate-500 mt-2">Layanan mandiri pengadaan, logistik & pembayaran CV Alpharo Artha Jaya.</p>
      </div>
    </section>

    <!-- CONTENT BODY -->
    <main id="portal-content" class="flex-1 w-full" :class="activeTab === 'profile' ? 'bg-white' : 'max-w-7xl mx-auto p-4 sm:p-6 lg:p-8'">
      
      <!-- ============================================================== -->
      <!-- TAB 1: PROFIL PERUSAHAAN (COMPANY PROFILE) -->
      <!-- ============================================================== -->
      <CompanyProfile v-if="activeTab === 'profile'" @navigate="setTab" />

      <!-- ============================================================== -->
      <!-- TAB 2: AJUKAN KEBUTUHAN BARANG (PENGADAAN MANDIRI REKANAN) -->
      <!-- ============================================================== -->
      <div v-if="activeTab === 'request'" class="space-y-5">
        <!-- ALUR PROSES BANNER (1-LEVEL CLEAN PANEL) -->
        <div class="ui-panel bg-white border border-slate-200 rounded-xl p-4 sm:p-5 flex flex-col md:flex-row items-start md:items-center justify-between gap-3">
          <div class="flex items-start gap-2.5">
            <ClipboardCheck class="w-4 h-4 text-alpharo-600 shrink-0 mt-0.5" />
            <div>
              <h2 class="text-xs sm:text-sm font-semibold text-slate-900">Alur Pengadaan Mandiri Rekanan & Sekolah</h2>
              <p class="text-xs text-slate-600 mt-0.5 leading-relaxed">
                1. Ajukan Kebutuhan &rarr; 2. Pemenuhan Stok &rarr; 3. Persetujuan Direktur &rarr; 4. Invoice &amp; Pembayaran Terverifikasi (VA / QRIS) &rarr; 5. SPJ Lengkap &amp; Pengiriman.
              </p>
            </div>
          </div>
          <span class="inline-flex items-center gap-1.5 text-xs font-medium text-slate-600 shrink-0">
            <span class="w-1.5 h-1.5 rounded-full bg-green-600"></span>
            {{ catalogTotalAll.toLocaleString('id-ID') }} SKU Katalog Terhubung
          </span>
        </div>

        <!-- MAIN PROCUREMENT REQUEST FORM -->
        <form class="space-y-5" @submit.prevent="handleSubmitRequest">
          <div class="grid grid-cols-1 lg:grid-cols-2 gap-5 items-start">
            
            <!-- CARD 1: DATA INSTANSI & PEMOHON -->
            <div class="ui-panel bg-white rounded-xl border border-slate-200/90 shadow-2xs">
              <div class="px-5 py-3.5 rounded-t-xl border-b border-slate-100 flex items-center justify-between bg-slate-50/50">
                <div class="flex items-center gap-2">
                  <School class="w-4 h-4 text-alpharo-600" />
                  <h3 class="font-semibold text-slate-800 text-sm">1. Data Instansi & Pemohon</h3>
                </div>
                <span class="text-xs font-medium text-slate-500">Identitas PIC</span>
              </div>

              <div class="p-5 space-y-4">
                <div>
                  <label for="portal-client" class="block text-xs font-semibold text-slate-700 mb-1.5">
                    Nama Sekolah / Instansi Rekanan <span class="text-rose-500">*</span>
                  </label>
                  <select
                    id="portal-client"
                    v-model="form.clientId"
                    required
                    class="w-full px-3 py-2 text-[13px] rounded-lg border border-slate-300 bg-white text-slate-800 focus:outline-hidden focus:ring-2 focus:ring-alpharo-600/20 focus:border-alpharo-600"
                    @change="onClientSelect"
                  >
                    <option value="" disabled selected>Pilih Instansi Rekanan Terdaftar</option>
                    <option v-for="c in portalCustomers" :key="c.id" :value="c.id">
                      {{ c.name }} — {{ c.code }}{{ c.city ? ` (${c.city})` : '' }}
                    </option>
                  </select>
                  <div
                    role="note"
                    data-testid="unregistered-customer-notice"
                    class="mt-2.5 rounded-lg border border-slate-200 bg-slate-50/90 p-3 text-xs text-slate-600 flex items-start gap-2.5"
                  >
                    <Info class="w-4 h-4 text-alpharo-600 shrink-0 mt-0.5" />
                    <div class="space-y-1.5 leading-relaxed">
                      <p>
                        <strong class="text-slate-800">Sekolah atau instansi Anda belum terdaftar?</strong>
                        Silakan hubungi <strong>Tim Marketing CV Alpharo Artha Jaya</strong> terlebih dahulu untuk pendaftaran rekanan resmi agar data legalitas &amp; dokumen SPJ tercatat valid.
                      </p>
                      <div class="flex flex-wrap items-center gap-x-4 gap-y-1 pt-0.5 font-semibold">
                        <a
                          href="https://wa.me/6282194555127?text=Halo%20Tim%20Marketing%20CV%20Alpharo%20Artha%20Jaya,%20instansi%20kami%20belum%20terdaftar%20di%20Portal%20Pengadaan%20dan%20ingin%20mendaftar%20sebagai%20rekanan%20resmi."
                          target="_blank"
                          rel="noopener noreferrer"
                          class="inline-flex items-center gap-1 text-alpharo-700 hover:text-alpharo-800 hover:underline"
                        >
                          <Phone class="w-3.5 h-3.5 shrink-0" />
                          <span>WhatsApp Marketing: 0821-9455-5127</span>
                        </a>
                        <a
                          href="mailto:alpharoarthajaya@gmail.com?subject=Pendaftaran%20Instansi%20Rekanan%20Baru"
                          class="inline-flex items-center gap-1 text-slate-700 hover:text-alpharo-700 hover:underline"
                        >
                          <Mail class="w-3.5 h-3.5 shrink-0" />
                          <span>alpharoarthajaya@gmail.com</span>
                        </a>
                      </div>
                    </div>
                  </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                  <div>
                    <label for="portal-pic" class="block text-xs font-semibold text-slate-700 mb-1.5">
                      Nama PIC / Penanggung Jawab <span class="text-rose-500">*</span>
                    </label>
                    <input
                      id="portal-pic"
                      v-model="form.contactPerson"
                      type="text"
                      required
                      placeholder="Nama lengkap PIC pemesan..."
                      class="w-full px-3 py-2 text-[13px] rounded-lg border border-slate-300 focus:outline-hidden focus:ring-2 focus:ring-alpharo-600/20 focus:border-alpharo-600"
                    />
                  </div>
                  <div>
                    <label for="portal-phone" class="block text-xs font-semibold text-slate-700 mb-1.5">
                      Nomor WhatsApp / HP <span class="text-rose-500">*</span>
                    </label>
                    <input
                      id="portal-phone"
                      v-model="form.phone"
                      type="text"
                      required
                      placeholder="0812-xxxx-xxxx"
                      class="w-full px-3 py-2 text-[13px] rounded-lg border border-slate-300 focus:outline-hidden focus:ring-2 focus:ring-alpharo-600/20 focus:border-alpharo-600"
                    />
                  </div>
                </div>

                <div>
                  <label for="portal-email" class="block text-xs font-semibold text-slate-700 mb-1.5">
                    Email Resmi Instansi / PIC <span class="text-rose-500">*</span>
                  </label>
                  <input
                    id="portal-email"
                    v-model="form.email"
                    type="email"
                    required
                    placeholder="email@sekolah.sch.id"
                    class="w-full px-3 py-2 text-[13px] rounded-lg border border-slate-300 focus:outline-hidden focus:ring-2 focus:ring-alpharo-600/20 focus:border-alpharo-600"
                  />
                </div>

                <div>
                  <label for="portal-marketing" class="block text-xs font-semibold text-slate-700 mb-1.5">
                    Pilih Staf Marketing yang Menangani <span class="text-rose-500">*</span>
                  </label>
                  <select
                    id="portal-marketing"
                    v-model="form.marketingName"
                    required
                    class="w-full px-3 py-2 text-[13px] rounded-lg border border-slate-300 bg-white text-slate-800 focus:outline-hidden focus:ring-2 focus:ring-alpharo-600/20 focus:border-alpharo-600"
                  >
                    <option value="" disabled>Pilih Staf Marketing yang Menangani</option>
                    <option v-for="m in marketingOptions" :key="m.name" :value="m.name">
                      {{ m.name }} &bull; {{ m.title || 'Marketing Officer' }}<template v-if="m.phone"> ({{ m.phone }})</template>
                    </option>
                  </select>
                  <p class="text-xs text-slate-500 mt-1">
                    Pilih staf pemasaran CV Alpharo yang akan mengawal pengadaan dan menyusun penawaran resmi untuk instansi Anda.
                  </p>
                </div>

                <!-- WILAYAH DKI JAKARTA CASCADER -->
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                  <div>
                    <label for="portal-city" class="block text-xs font-semibold text-slate-700 mb-1">Kota Administrasi</label>
                    <select
                      id="portal-city"
                      v-model="form.city"
                      class="w-full px-2.5 py-1.5 text-[13px] rounded-lg border border-slate-300 bg-white"
                      @change="onCityChange"
                    >
                      <option value="">Pilih Kota</option>
                      <option v-for="kota in availableCities" :key="kota" :value="kota">
                        {{ kota }}
                      </option>
                    </select>
                  </div>
                  <div>
                    <label for="portal-district" class="block text-xs font-semibold text-slate-700 mb-1">Kecamatan</label>
                    <select
                      id="portal-district"
                      v-model="form.district"
                      :disabled="!form.city"
                      class="w-full px-2.5 py-1.5 text-[13px] rounded-lg border border-slate-300 bg-white disabled:bg-slate-100"
                      @change="onDistrictChange"
                    >
                      <option value="">Pilih Kecamatan</option>
                      <option v-for="kec in availableDistricts" :key="kec" :value="kec">
                        {{ kec }}
                      </option>
                    </select>
                  </div>
                  <div>
                    <label for="portal-subdistrict" class="block text-xs font-semibold text-slate-700 mb-1">Kelurahan</label>
                    <select
                      id="portal-subdistrict"
                      v-model="form.subdistrict"
                      :disabled="!form.district"
                      class="w-full px-2.5 py-1.5 text-[13px] rounded-lg border border-slate-300 bg-white disabled:bg-slate-100"
                    >
                      <option value="">Pilih Kelurahan</option>
                      <option v-for="kel in availableSubdistricts" :key="kel" :value="kel">
                        {{ kel }}
                      </option>
                    </select>
                  </div>
                </div>

                <div>
                  <label for="portal-address" class="block text-xs font-semibold text-slate-700 mb-1.5">
                    Alamat Lengkap Lokasi Pengiriman <span class="text-rose-500">*</span>
                  </label>
                  <textarea
                    id="portal-address"
                    v-model="form.address"
                    rows="2"
                    required
                    placeholder="Jl. ..., No. Gedung, RT/RW, Patokan..."
                    class="w-full px-3 py-2 text-[13px] rounded-lg border border-slate-300 focus:outline-hidden focus:ring-2 focus:ring-alpharo-600/20 focus:border-alpharo-600"
                  ></textarea>
                </div>
              </div>
            </div>

            <!-- CARD 2: INFORMASI PROYEK & RENCANA PENGADAAN -->
            <div class="ui-panel bg-white rounded-xl border border-slate-200/90 shadow-2xs">
              <div class="px-5 py-3.5 rounded-t-xl border-b border-slate-100 flex items-center justify-between bg-slate-50/50">
                <div class="flex items-center gap-2">
                  <FolderKanban class="w-4 h-4 text-alpharo-600" />
                  <h3 class="font-semibold text-slate-800 text-sm">2. Ruang Lingkup & Waktu Kebutuhan</h3>
                </div>
                <span class="text-xs font-medium text-slate-500">Target Waktu</span>
              </div>

              <div class="p-5 space-y-4">
                <div>
                  <label for="portal-project-name" class="block text-xs font-semibold text-slate-700 mb-1.5">
                    Judul Pengadaan / Nama Kebutuhan <span class="text-rose-500">*</span>
                  </label>
                  <input
                    id="portal-project-name"
                    v-model="form.projectName"
                    type="text"
                    required
                    placeholder="Contoh: Pengadaan Meja Kursi Belajar & Papan Tulis Kelas TA 2026"
                    class="w-full px-3 py-2 text-[13px] rounded-lg border border-slate-300 focus:outline-hidden focus:ring-2 focus:ring-alpharo-600/20 focus:border-alpharo-600 font-medium text-slate-800"
                  />
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                  <div>
                    <label for="portal-category" class="block text-xs font-semibold text-slate-700 mb-1.5">
                      Kategori Pengadaan
                    </label>
                    <input
                      id="portal-category"
                      type="text"
                      :value="form.category"
                      readonly
                      class="w-full px-3 py-2 text-[13px] rounded-lg border border-slate-200 bg-slate-100 text-slate-700 font-semibold cursor-not-allowed"
                    />
                    <p class="mt-1 text-xs text-slate-500">Terstandar otomatis untuk keseragaman pencatatan dokumen SPJ.</p>
                  </div>

                  <div>
                    <label for="portal-urgency" class="block text-xs font-semibold text-slate-700 mb-1.5">
                      Tingkat Urgensi Kebutuhan <span class="text-rose-500">*</span>
                    </label>
                    <select
                      id="portal-urgency"
                      v-model="form.urgency"
                      required
                      class="w-full px-3 py-2 text-[13px] rounded-lg border border-slate-300 bg-white"
                    >
                      <option value="Normal">Normal (1-2 Minggu)</option>
                      <option value="Prioritas">Prioritas (3-5 Hari)</option>
                      <option value="Mendesak">Mendesak (&le; 48 Jam)</option>
                    </select>
                  </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                  <div>
                    <label for="portal-target-date" class="block text-xs font-semibold text-slate-700 mb-1.5">
                      Target Tanggal Dibutuhkan / Tiba <span class="text-rose-500">*</span>
                    </label>
                    <input
                      id="portal-target-date"
                      v-model="form.targetDeliveryDate"
                      type="date"
                      required
                      class="w-full px-3 py-2 text-[13px] rounded-lg border border-slate-300 bg-white focus:outline-hidden focus:ring-2 focus:ring-alpharo-600/20 focus:border-alpharo-600"
                    />
                  </div>

                  <div>
                    <label for="portal-funding" class="block text-xs font-semibold text-slate-700 mb-1.5">
                      Sumber Anggaran <span class="text-rose-500">*</span>
                    </label>
                    <select
                      id="portal-funding"
                      v-model="form.fundingSource"
                      required
                      class="w-full px-3 py-2 text-[13px] rounded-lg border border-slate-300 bg-white text-slate-800 focus:outline-hidden focus:ring-2 focus:ring-alpharo-600/20 focus:border-alpharo-600"
                    >
                      <option value="" disabled>Pilih Sumber Anggaran</option>
                      <option value="BOP">BOP</option>
                      <option value="BOS">BOS</option>
                      <option value="APBD">APBD</option>
                      <option value="Mandiri / Komite">Mandiri / Komite</option>
                      <option value="DAK Fisik">DAK Fisik</option>
                    </select>
                  </div>
                </div>

                <div>
                  <label for="portal-description" class="block text-xs font-semibold text-slate-700 mb-1.5">
                    Deskripsi Kebutuhan
                  </label>
                  <textarea
                    id="portal-description"
                    v-model="form.description"
                    rows="3"
                    placeholder="Jelaskan kebutuhan pengadaan sarpras atau spesifikasi umum ruangan yang akan dipasang..."
                    class="w-full px-3 py-2 text-[13px] rounded-lg border border-slate-300"
                  ></textarea>
                </div>
              </div>
            </div>
          </div>

          <!-- CARD 3: DAFTAR BARANG YANG DIAJUKAN (INTERACTIVE ITEM PICKER) -->
          <div class="ui-panel bg-white rounded-xl border border-slate-200/90 shadow-2xs">
            <div class="px-5 py-4 rounded-t-xl border-b border-slate-100 flex flex-col sm:flex-row sm:items-center justify-between gap-3 bg-slate-50/50">
              <div>
                <div class="flex items-center gap-2">
                  <Boxes class="w-4 h-4 text-alpharo-600" />
                  <h3 id="request-items-heading" class="font-semibold text-slate-800 text-sm">3. Rincian Barang Kebutuhan yang Diajukan</h3>
                </div>
                <p class="text-xs text-slate-500 mt-0.5">
                  Pilih item dari master katalog resmi CV Alpharo ({{ catalogTotalAll.toLocaleString('id-ID') }} SKU) atau tambahkan spesifikasi khusus instansi Anda.
                </p>
              </div>

              <div class="flex flex-wrap items-center gap-2">
                <button
                  type="button"
                  class="ui-btn ui-btn-primary"
                  @click="openCatalogModal"
                >
                  <Search class="w-4 h-4" />
                  <span>Pilih dari Master Katalog</span>
                </button>
              </div>
            </div>

            <div>
              <!-- ITEMS TABLE (FLUSH INSIDE PANEL, NO DOUBLE FRAME) -->
              <div>
                <div role="region" tabindex="0" aria-labelledby="request-items-heading" class="overflow-x-auto">
                  <table class="ui-table-wide ui-table w-full text-left text-xs border-collapse">
                    <thead class="bg-slate-50 border-b border-slate-200 text-slate-600 font-semibold uppercase text-xs">
                      <tr>
                        <th class="py-2.5 px-3 w-10 text-center">No</th>
                        <th class="py-2.5 px-3 min-w-[200px]">Nama Barang & SKU</th>
                        <th class="py-2.5 px-3 min-w-[180px]">Spesifikasi / Catatan</th>
                        <th class="py-2.5 px-3 w-28 text-center">Jumlah (Qty)</th>
                        <th class="py-2.5 px-3 w-24 text-center">Satuan</th>
                        <th class="py-2.5 px-3 w-32 text-right">Est. Harga Satuan</th>
                        <th class="py-2.5 px-3 w-36 text-right">Est. Subtotal</th>
                        <th class="py-2.5 px-3 w-12 text-center">Aksi</th>
                      </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                      <tr
                        v-for="(item, idx) in form.items"
                        :key="idx"
                        class="hover:bg-slate-50/70 transition-colors"
                      >
                        <td class="py-3 px-3 text-center text-slate-600 font-mono">{{ idx + 1 }}</td>
                        <td class="py-3 px-3">
                          <div class="font-semibold text-slate-900">{{ item.name }}</div>
                          <div class="flex items-center gap-2 mt-0.5">
                            <span class="font-mono text-xs text-slate-500">{{ item.sku }}</span>
                            <span class="text-xs font-medium text-slate-500">&bull; Katalog</span>
                          </div>
                        </td>
                        <td class="py-3 px-3">
                          <input
                            v-model="item.specs"
                            type="text"
                            :aria-label="`Spesifikasi barang ${idx + 1}`"
                            placeholder="Merk/tipe/warna tertentu..."
                            class="w-full px-2 py-1 text-xs border border-slate-300 rounded-lg focus:border-alpharo-600 bg-white"
                          />
                        </td>
                        <td class="py-3 px-3 text-center">
                          <input
                            v-model.number="item.qty"
                            type="number"
                            min="1"
                            required
                            :aria-label="`Jumlah barang ${idx + 1}`"
                            class="w-20 px-2 py-1 text-xs text-center border border-slate-300 rounded-lg font-semibold focus:border-alpharo-600"
                          />
                        </td>
                        <td class="py-3 px-3 text-center">
                          <span class="font-semibold text-slate-700 bg-slate-100 px-2 py-1 rounded-md text-xs">
                            {{ item.unit }}
                          </span>
                        </td>
                        <td class="py-3 px-3 text-right font-mono tabular-nums text-slate-800 whitespace-nowrap">
                          Rp {{ Number(item.price || 0).toLocaleString('id-ID') }}
                        </td>
                        <td class="py-3 px-3 text-right font-mono font-semibold text-slate-900 whitespace-nowrap">
                          Rp {{ (Number(item.qty || 0) * Number(item.price || 0)).toLocaleString('id-ID') }}
                        </td>
                        <td class="py-3 px-3 text-center">
                          <button
                            type="button"
                            class="ui-icon-btn ui-btn-danger-ghost"
                            title="Hapus Barang"
                            :aria-label="`Hapus barang ${item.name || idx + 1}`"
                            @click="removeItem(idx)"
                          >
                            <Trash2 class="w-4 h-4" />
                          </button>
                        </td>
                      </tr>

                      <!-- EMPTY STATE -->
                      <tr v-if="form.items.length === 0">
                        <td colspan="8" class="py-10 text-center"><div class="ui-empty-state">
                          <div class="max-w-sm mx-auto text-center space-y-2">
                            <ShoppingBag class="w-10 h-10 text-slate-300 mx-auto" />
                            <p class="text-xs font-semibold text-slate-700">Belum Ada Barang yang Ditambahkan</p>
                            <p class="text-xs text-slate-600">
                              Klik tombol <strong>"Pilih dari Master Katalog"</strong> untuk memilih dari {{ catalogTotalAll.toLocaleString('id-ID') }} SKU katalog resmi CV Alpharo.
                            </p>
                          </div>
                        </div></td>
                      </tr>
                    </tbody>
                  </table>
                </div>

                <!-- SUMMARY FOOTER -->
                <div class="bg-slate-50/90 border-t border-slate-200 p-4 sm:p-5 flex flex-col sm:flex-row items-center justify-between gap-4">
                  <div class="text-xs text-slate-500 space-y-0.5">
                    <div>Jumlah Barang: <strong class="text-slate-900">{{ form.items.length }}</strong> jenis</div>
                    <div>Total Unit Fisik: <strong class="text-slate-900">{{ totalQty }}</strong> kuantitas</div>
                  </div>

                  <div class="w-full sm:w-auto sm:min-w-[320px] space-y-1.5 text-xs">
                    <div class="flex items-center justify-between text-slate-600">
                      <span>Estimasi Subtotal:</span>
                      <span class="font-mono font-semibold text-slate-900">Rp {{ subtotal.toLocaleString('id-ID') }}</span>
                    </div>
                    <div class="flex items-center justify-between text-slate-600">
                      <span>Estimasi PPN (11%):</span>
                      <span class="font-mono text-slate-800">Rp {{ tax.toLocaleString('id-ID') }}</span>
                    </div>
                    <div class="flex items-center justify-between pt-1.5 border-t border-slate-200 text-sm font-semibold text-slate-900">
                      <span>Total Estimasi Proyek:</span>
                      <span class="font-mono text-base tabular-nums">Rp {{ grandTotal.toLocaleString('id-ID') }}</span>
                    </div>
                  </div>
                </div>
              </div>
            </div>
          </div>


          <!-- SUBMIT ACTION BAR -->
          <div class="ui-panel bg-white rounded-xl border border-slate-200/90 shadow-xs p-4 sm:p-5 flex flex-col sm:flex-row items-center justify-between gap-4">
            <div class="flex items-center gap-2 text-xs text-slate-500">
              <ShieldCheck class="w-4 h-4 text-alpharo-600 shrink-0" />
              <span>Pengajuan akan tercatat resmi dengan nomor resi tracking & langsung dinotifikasikan ke Marketing.</span>
            </div>

            <div class="flex flex-wrap items-center gap-3 w-full sm:w-auto justify-end">
              <button
                type="button"
                class="ui-btn ui-btn-secondary"
                @click="resetForm"
              >
                Reset
              </button>
              <button
                type="submit"
                :disabled="form.items.length === 0 || isSubmitting"
                class="ui-btn ui-btn-primary ui-btn-lg"
              >
                <Send class="w-4 h-4" />
                <span>{{ isSubmitting ? 'Mengirimkan...' : 'Kirim Pengajuan Kebutuhan Barang' }}</span>
              </button>
            </div>
          </div>
        </form>
      </div>

      <!-- ============================================================== -->
      <!-- TAB 2: CEK PESANAN & PEMBAYARAN MIDTRANS BERDASARKAN NO. ORDER -->
      <!-- ============================================================== -->
      <div v-if="activeTab === 'tracking'" class="space-y-5 max-w-5xl mx-auto">
        <!-- KOTAK PENCARIAN NOMOR ORDER (SATU PINTU DI DALAM SISTEM) -->
        <div class="ui-panel bg-white rounded-xl border border-slate-200 p-6 sm:p-8 shadow-xs text-center space-y-4">
          <div class="max-w-2xl mx-auto">
            <h2 class="text-base sm:text-lg font-semibold text-slate-900">Lacak Pesanan &amp; Pembayaran Tagihan</h2>
            <p class="text-xs text-slate-500 mt-1 leading-relaxed">
              Masukkan <strong>Nomor Order / Resi Pengiriman</strong> (mis. <span class="font-mono">ORD-2026-012</span>), <strong>ID Proyek</strong>, atau <strong>Nomor Invoice</strong> untuk melihat progres pesanan, pelacakan kurir internal, dan pembayaran.
            </p>

            <form class="mt-4 flex flex-col sm:flex-row items-center gap-2" @submit.prevent="handleSearchResi">
              <div class="relative w-full">
                <Search class="w-4 h-4 text-slate-400 absolute left-3.5 top-1/2 -translate-y-1/2 pointer-events-none" />
                <input
                  v-model="trackingInput"
                  type="text"
                  required
                  aria-label="Nomor Order, ID Proyek, atau Nomor Invoice"
                  placeholder="Ketik Nomor Order, ID Proyek, atau No. Invoice (mis. ORD-2026-012)..."
                  class="w-full pl-10 pr-4 py-2.5 text-xs sm:text-sm rounded-lg border border-slate-300 font-mono font-semibold focus:outline-hidden focus:ring-2 focus:ring-alpharo-600 bg-slate-50/50"
                />
              </div>
              <button
                type="submit"
                :disabled="searchingOrder"
                class="ui-btn ui-btn-primary ui-btn-lg w-full sm:w-auto shrink-0"
              >
                <Search class="w-4 h-4" />
                <span>{{ searchingOrder ? 'Memeriksa...' : 'Cek Pesanan & Tagihan' }}</span>
              </button>
            </form>
            <div v-if="recentSessionOrders.length > 0" class="mt-3 flex flex-wrap items-center justify-center gap-1.5 text-xs">
              <span class="text-slate-500">Pengajuan baru sesi ini:</span>
              <button
                v-for="rec in recentSessionOrders"
                :key="rec.orderNumber"
                type="button"
                class="px-2.5 py-1 rounded-md bg-alpharo-50 hover:bg-alpharo-100 text-alpharo-700 border border-alpharo-200 font-mono font-semibold transition-colors cursor-pointer"
                @click="quickTrackOrder(rec.orderNumber)"
              >
                {{ rec.orderNumber }}
              </button>
            </div>
            <p class="text-xs text-slate-500 mt-2">
              Masukkan Nomor Order Anda untuk melihat status pesanan, tagihan invoice, pembayaran, dan konfirmasi penerimaan barang.
            </p>
            <div
              v-if="lookupError"
              role="alert"
              class="mt-3 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-left text-xs leading-relaxed text-amber-900 flex items-start gap-2.5"
            >
              <AlertCircle class="w-4 h-4 shrink-0 mt-0.5 text-amber-600" />
              <span>{{ lookupError }}</span>
            </div>
          </div>
        </div>

        <!-- HASIL PENCARIAN PESANAN DARI SERVER (SINGLE SURFACE, DIVIDED SECTIONS) -->
        <div v-if="portalResult" class="space-y-5">
          <div class="ui-panel bg-white rounded-xl border border-slate-200/90 shadow-xs divide-y divide-slate-200 overflow-hidden">
            <div class="p-5 sm:p-6 flex flex-col sm:flex-row sm:items-start sm:justify-between gap-4">
              <div>
                <div class="flex items-center gap-2 mb-1">
                  <span class="font-mono font-semibold text-slate-900 text-lg select-all">{{ portalResult.order.orderNumber }}</span>
                  <button
                    type="button"
                    class="ui-icon-btn ui-btn-secondary"
                    :title="copiedOrderNumber === portalResult.order.orderNumber ? 'Tersalin' : 'Salin Nomor Order'"
                    aria-label="Salin Nomor Order"
                    @click="copyOrderNumber(portalResult.order.orderNumber)"
                  >
                    <Check v-if="copiedOrderNumber === portalResult.order.orderNumber" class="w-3.5 h-3.5 text-green-600" />
                    <Copy v-else class="w-3.5 h-3.5" />
                  </button>
                  <StatusBadge :status="portalResult.order.status" />
                </div>
                <h3 class="text-sm sm:text-base font-semibold text-slate-800">
                  {{ portalResult.order.projectName || 'Pelacakan Operasional Pesanan' }}
                </h3>
                <p class="text-xs text-slate-500 mt-0.5">
                  <template v-if="portalResult.order.clientName">
                    Instansi: <strong class="text-slate-800">{{ portalResult.order.clientName }}</strong>
                    <span v-if="portalResult.order.projectId || portalResult.order.date"> &bull; </span>
                  </template>
                  <span v-if="portalResult.order.projectId">ID Proyek: <strong class="font-mono text-slate-700">{{ portalResult.order.projectId }}</strong></span>
                  <span v-if="portalResult.order.date"> &bull; Tanggal: {{ portalResult.order.date }}</span>
                  <span v-if="portalResult.authorized === false && Number(portalResult.order.itemCount || 0) > 0">
                    &bull; Muatan: <strong class="text-slate-700">{{ portalResult.order.itemCount }} jenis barang</strong>
                  </span>
                </p>
                <p v-if="Number(portalResult.order.grandTotal || 0) > 0" class="text-xs text-slate-500 mt-1">
                  Estimasi / Nilai Total: <strong class="font-mono tabular-nums text-slate-900">Rp {{ Number(portalResult.order.grandTotal || 0).toLocaleString('id-ID') }}</strong>
                  <span v-if="portalResult.order.marketingName"> &bull; PIC Marketing: <strong class="text-slate-700">{{ portalResult.order.marketingName }}</strong></span>
                </p>
              </div>
              <button
                type="button"
                class="ui-btn ui-btn-secondary self-start"
                :disabled="searchingOrder"
                @click="handleSearchResi"
              >
                Muat Ulang Status
              </button>
            </div>

            <!-- VERIFIKASI AKSES PEMESAN (CAPS-26/32/34 PRIVACY ISOLATION) -->
            <div v-if="portalResult.requiresVerification" class="p-5 sm:p-6 bg-slate-50/60 space-y-3">
              <div class="flex items-start gap-2.5">
                <ShieldCheck class="w-4 h-4 text-alpharo-600 shrink-0 mt-0.5" />
                <div class="space-y-1">
                  <h3 class="text-xs sm:text-sm font-semibold text-slate-900">
                    Verifikasi Akses Pemesan untuk Data Privat &amp; Konfirmasi
                  </h3>
                  <p class="text-xs text-slate-600 leading-relaxed">
                    Demi privasi instansi pemesan, mengetahui nomor order dan email/telepon umum hanya membuka pelacakan operasional minimum. Untuk melihat invoice, bukti pembayaran, atau mengonfirmasi penerimaan barang, buka <strong>tautan pribadi aktif</strong> yang dikirim ke kontak terdaftar<template v-if="portalResult.verificationHint"> (<span class="font-mono font-semibold text-slate-800">{{ portalResult.verificationHint }}</span>)</template>, tempel tautan/token akses 64-karakter dari email invoice di bawah ini, atau masuk melalui akun pemilik.
                  </p>
                </div>
              </div>

              <p
                v-if="portalResult.tokenInvalid"
                role="alert"
                class="rounded-lg border border-amber-200 bg-amber-50 px-3.5 py-2 text-xs font-medium text-amber-900"
              >
                Tautan akses sebelumnya sudah kedaluwarsa atau telah dicabut oleh Finance. Gunakan tautan invoice aktif terbaru dari email resmi instansi Anda.
              </p>

              <form class="flex flex-col sm:flex-row sm:items-center gap-2 pt-1" @submit.prevent="handleVerifyCustomerAccess">
                <label for="portal-verify-credential" class="sr-only">Tautan atau token akses 64-karakter dari email invoice</label>
                <input
                  id="portal-verify-credential"
                  v-model="verifyCredential"
                  type="text"
                  required
                  placeholder="Tempel tautan /invoice-access/... atau token 64-karakter dari email..."
                  class="w-full sm:max-w-md px-3.5 py-2 text-xs rounded-lg border border-slate-300 bg-white text-slate-900 focus:outline-hidden focus:ring-2 focus:ring-alpharo-600"
                />
                <button
                  type="submit"
                  :disabled="verifyingAccess || !verifyCredential.trim()"
                  class="ui-btn ui-btn-primary shrink-0"
                >
                  <ShieldCheck class="w-4 h-4" />
                  <span>{{ verifyingAccess ? 'Memverifikasi...' : 'Verifikasi Akses Pemesan' }}</span>
                </button>
              </form>

              <p v-if="verifyError" role="alert" class="text-xs font-medium text-rose-700">
                {{ verifyError }}
              </p>
            </div>

            <!-- STEPPER PROSES BPMN (FLAT DIVIDED STRIP, NO 4 BOXES) -->
            <div class="p-5 sm:p-6">
              <h3 class="text-xs font-semibold text-slate-900 mb-3">
                Progres Pesanan &amp; Pembayaran
              </h3>
              <div class="grid grid-cols-2 sm:grid-cols-4 divide-y sm:divide-y-0 sm:divide-x divide-slate-200 border-y border-slate-200">
                <div
                  v-for="(st, sIdx) in trackingStages"
                  :key="sIdx"
                  :class="[
                    st.current ? 'border-b-2 border-b-alpharo-600' : '',
                    'py-3 px-3 text-center transition-colors'
                  ]"
                >
                  <div class="flex items-center justify-center mb-1">
                    <component
                      :is="st.done ? CheckCircle2 : st.current ? Clock : Circle"
                      :class="[
                        st.done ? 'text-green-600' : st.current ? 'text-alpharo-600' : 'text-slate-300',
                        'w-4 h-4'
                      ]"
                    />
                  </div>
                  <p class="text-xs font-semibold leading-tight" :class="st.done ? 'text-slate-900' : st.current ? 'text-alpharo-700' : 'text-slate-500'">{{ st.label }}</p>
                  <p class="text-xs mt-0.5 leading-tight" :class="st.done ? 'text-green-700' : st.current ? 'text-alpharo-700 font-medium' : 'text-slate-400'">{{ st.detail }}</p>
                </div>
              </div>
            </div>

            <!-- ============================================================== -->
            <!-- PEMBAYARAN TAGIHAN MIDTRANS (FLAT SECTION, ZERO NESTED CARDS)  -->
            <!-- ============================================================== -->
            <div class="p-5 sm:p-6 space-y-4">
              <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                <div>
                  <h3 class="text-sm font-semibold text-slate-900">Pembayaran Invoice</h3>
                  <p class="text-xs text-slate-500 mt-0.5">
                    {{ portalManualPayment ? 'Pembayaran invoice melalui Virtual Account atau QRIS dengan verifikasi Finance.' : 'Pembayaran invoice melalui Virtual Account atau QRIS.' }}
                  </p>
                </div>
                <StatusBadge v-if="portalResult.invoiceSent && portalResult.invoice" :status="portalResult.invoice.isPaid ? 'Lunas' : (portalResult.invoice.status || 'Belum Dibayar')" />
              </div>

              <!-- KONDISI 0: BELUM TERVERIFIKASI SEBAGAI PEMESAN -->
              <div v-if="portalResult.requiresVerification" class="py-4 text-center space-y-1.5 text-xs text-slate-500 border-t border-slate-100">
                <ShieldCheck class="w-5 h-5 text-alpharo-600 mx-auto" />
                <p class="font-semibold text-slate-800 text-sm">
                  {{ portalResult.invoiceSent ? 'Tagihan Tersedia untuk Pemesan Terverifikasi' : 'Menunggu Penerbitan & Pengiriman Invoice Finance' }}
                </p>
                <p class="max-w-lg mx-auto text-slate-500 leading-relaxed">
                  {{ portalResult.invoiceSent
                    ? 'Invoice telah diterbitkan oleh Finance. Selesaikan verifikasi identitas pemesan di atas atau buka tautan pribadi dari email resmi instansi untuk melihat nominal, VA/QRIS, dan bukti pembayaran.'
                    : `Rincian tagihan akan tersedia bagi pemesan terverifikasi setelah Finance mengirim invoice untuk pesanan ${portalResult.order.orderNumber}.` }}
                </p>
              </div>

              <!-- KONDISI 1: INVOICE BELUM DIKIRIM FINANCE -->
              <div v-else-if="!portalResult.invoiceSent || !portalResult.invoice" class="py-4 text-center space-y-1.5 text-xs text-slate-500 border-t border-slate-100">
                <Clock class="w-5 h-5 text-amber-600 mx-auto" />
                <p class="font-semibold text-slate-800 text-sm">Invoice Belum Dikirim oleh Finance</p>
                <p class="max-w-lg mx-auto text-slate-500 leading-relaxed">
                  Rincian tagihan akan tersedia setelah Finance mengirim invoice untuk pesanan <strong>{{ portalResult.order.orderNumber }}</strong>.
                </p>
              </div>

              <!-- KONDISI 2: SUDAH LUNAS (FLAT SUMMARY, NO INNER BOX, NO DUPLICATE BADGE) -->
              <div v-else-if="portalResult.invoice.isPaid" class="pt-3 border-t border-slate-100 space-y-3 text-xs">
                <dl class="grid grid-cols-2 sm:grid-cols-4 gap-4">
                  <div>
                    <dt class="text-slate-500">No. Invoice</dt>
                    <dd class="mt-0.5 font-mono font-semibold text-slate-900">{{ portalResult.invoice.invoiceNumber }}</dd>
                  </div>
                  <div>
                    <dt class="text-slate-500">Total Dibayar</dt>
                    <dd class="mt-0.5 font-mono font-semibold tabular-nums text-slate-900">Rp {{ Number(portalResult.invoice.totalAmount || 0).toLocaleString('id-ID') }}</dd>
                  </div>
                  <div v-if="portalResult.invoice.paidMethod">
                    <dt class="text-slate-500">Metode</dt>
                    <dd class="mt-0.5 font-semibold text-slate-900">{{ portalResult.invoice.paidMethod }}<template v-if="!portalManualPayment && portalResult.invoice.paidChannel"> ({{ portalResult.invoice.paidChannel }})</template></dd>
                  </div>
                  <div v-if="portalResult.invoice.paidAt">
                    <dt class="text-slate-500">{{ portalManualPayment ? 'Waktu Pencatatan' : 'Waktu Verifikasi' }}</dt>
                    <dd class="mt-0.5 font-semibold text-slate-900">{{ formatWib(portalResult.invoice.paidAt) }}</dd>
                  </div>
                  <div v-if="!portalManualPayment && portalResult.invoice.paidReference" class="col-span-2 sm:col-span-4">
                    <dt class="text-slate-500">Referensi Midtrans</dt>
                    <dd class="mt-0.5 font-mono font-semibold text-slate-900">{{ portalResult.invoice.paidReference }}</dd>
                  </div>
                </dl>
                <p class="text-xs text-slate-600 pt-2 border-t border-slate-100">
                  {{ portalManualPayment ? 'Pembayaran telah diverifikasi dan dicatat lunas oleh Finance CV Alpharo.' : 'Pembayaran Anda telah tercatat resmi melalui Midtrans.' }} Administrasi dapat menyiapkan SPJ pra-kirim.
                </p>
                <div v-if="portalManualPayment && portalResult.proof?.imageUrl" class="pt-3 border-t border-slate-100 space-y-2">
                  <p class="text-xs font-semibold text-slate-700">Bukti pembayaran yang diunggah</p>
                  <img
                    :src="portalResult.proof.imageUrl"
                    alt="Bukti pembayaran yang diunggah"
                    class="max-h-72 w-auto max-w-full object-contain rounded-lg border border-slate-200 bg-white p-1"
                    loading="lazy"
                  />
                </div>
              </div>

              <!-- KONDISI 3: INVOICE SUDAH DIKIRIM FINANCE & MENUNGGU PEMBAYARAN -->
              <div v-else class="pt-3 border-t border-slate-100 space-y-5 text-xs">
                <!-- Ringkasan Tagihan (Flat Divided Strip) -->
                <dl class="grid grid-cols-2 lg:grid-cols-4 gap-4 pb-4 border-b border-slate-200">
                  <div>
                    <dt class="text-xs text-slate-500">No. Invoice</dt>
                    <dd class="text-sm font-semibold font-mono text-slate-900 mt-0.5">{{ portalResult.invoice.invoiceNumber }}</dd>
                    <p class="text-xs text-slate-500 mt-0.5">Terbit: {{ portalResult.invoice.invoiceDate || '-' }}</p>
                  </div>
                  <div>
                    <dt class="text-xs text-slate-500">Total Tagihan</dt>
                    <dd class="text-sm font-semibold font-mono tabular-nums text-slate-900 mt-0.5">Rp {{ Number(portalResult.invoice.totalAmount || 0).toLocaleString('id-ID') }}</dd>
                    <p class="text-xs text-slate-500 mt-0.5">Pembayaran Penuh (100%)</p>
                  </div>
                  <div>
                    <dt class="text-xs text-slate-500">Sisa Tagihan</dt>
                    <dd class="text-sm font-semibold font-mono tabular-nums text-rose-700 mt-0.5">Rp {{ Number(portalResult.invoice.remainingAmount || 0).toLocaleString('id-ID') }}</dd>
                    <p class="text-xs text-amber-700 mt-0.5">Menunggu Pelunasan</p>
                  </div>
                  <div>
                    <dt class="text-xs text-slate-500">Jatuh Tempo</dt>
                    <dd class="text-sm font-semibold text-slate-900 mt-0.5">{{ portalResult.invoice.dueDate || '-' }}</dd>
                    <p class="text-xs text-slate-500 mt-0.5">{{ (portalResult.invoice.paymentMethods || []).join(' / ') }}</p>
                  </div>
                </dl>

                <div v-if="portalManualPayment" class="space-y-2.5 pb-4 border-b border-slate-200">
                  <strong class="text-slate-900 block">{{ portalProofLabel }}</strong>
                  <template v-if="portalResult.invoice.proofStatus === 'pending'">
                    <p class="text-slate-600">
                      Bukti dikirim pada {{ formatWib(portalResult.proof?.submittedAt) }}. Finance sedang memeriksa bukti pembayaran Anda.
                    </p>
                    <div v-if="portalResult.proof?.imageUrl" class="pt-1 space-y-1.5">
                      <p class="text-xs font-semibold text-slate-700">Bukti pembayaran yang diunggah</p>
                      <img
                        :src="portalResult.proof.imageUrl"
                        alt="Bukti pembayaran yang diunggah"
                        class="max-h-72 w-auto max-w-full object-contain rounded-lg border border-slate-200 bg-white p-1"
                      />
                    </div>
                  </template>
                  <template v-else-if="portalResult.invoice.proofStatus === 'rejected'">
                    <p class="text-rose-700 font-medium">
                      {{ portalResult.proof?.reason || portalResult.invoice.proofReason || 'Bukti pembayaran belum sesuai. Silakan unggah bukti pengganti.' }}
                    </p>
                    <p class="text-slate-600">
                      Unggah gambar bukti pembayaran pengganti langsung pada bagian <strong>Bukti pembayaran</strong> di bawah ini.
                    </p>
                  </template>
                  <p v-else class="text-slate-600">
                    Gunakan simulator Midtrans Sandbox sesuai instruksi VA atau QRIS di bawah, lalu unggah gambar tangkapan layar bukti pembayaran langsung di halaman ini.
                  </p>
                  <div>
                    <button type="button" class="ui-btn ui-btn-secondary" :disabled="portalPaymentBusy" @click="verifyPortalPaymentStatus">
                      {{ portalPaymentBusy ? 'Memuat…' : 'Muat ulang status' }}
                    </button>
                  </div>
                </div>
                <template v-if="!portalManualPayment || portalResult.invoice.proofStatus !== 'pending'">
                <div v-if="portalResult.payment" class="space-y-4 pb-4 border-b border-slate-200">
                  <div class="flex flex-wrap items-center justify-between gap-2">
                    <div>
                      <h4 class="text-sm font-semibold text-slate-900">Instruksi Pembayaran Midtrans</h4>
                      <p class="text-xs text-slate-500 font-mono">Ref: {{ portalResult.payment.providerOrderId }}</p>
                    </div>
                    <StatusBadge :status="portalResult.payment.statusLabel" />
                  </div>

                  <dl class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div>
                      <dt class="text-xs text-slate-500">Metode / Kanal</dt>
                      <dd class="mt-0.5 font-semibold text-slate-900">{{ portalResult.payment.paymentMethod }}<template v-if="portalResult.payment.vaBank"> · {{ portalResult.payment.vaBank }}</template></dd>
                    </div>
                    <div>
                      <dt class="text-xs text-slate-500">Nominal Bayar Pas</dt>
                      <dd class="mt-0.5 font-mono font-semibold tabular-nums text-slate-900">Rp {{ Number(portalResult.payment.amount || 0).toLocaleString('id-ID') }}</dd>
                    </div>
                    <div>
                      <dt class="text-xs text-slate-500">Batas Waktu Bayar</dt>
                      <dd class="mt-0.5 font-semibold text-slate-900">{{ formatWib(portalResult.payment.expiresAt) }}</dd>
                    </div>
                  </dl>

                  <!-- VA COPY STRIP -->
                  <div
                    v-if="portalResult.payment.status === 'pending' && portalResult.payment.paymentMethod === 'Virtual Account' && portalResult.payment.vaNumber"
                    class="p-4 rounded-xl border border-dashed border-slate-300 flex flex-col sm:flex-row sm:items-center justify-between gap-3"
                  >
                    <div>
                      <span class="text-xs font-semibold text-slate-600">Nomor Virtual Account ({{ portalResult.payment.vaBank }})</span>
                      <p class="font-mono text-xl font-bold text-slate-900 tracking-wider mt-0.5 select-all">{{ portalResult.payment.vaNumber }}</p>
                    </div>
                    <button
                      type="button"
                      class="ui-btn ui-btn-secondary self-start sm:self-center"
                      @click="copyPaymentValue(portalResult.payment.vaNumber, 'Nomor Virtual Account disalin.')"
                    >
                      Salin Nomor VA
                    </button>
                  </div>

                  <!-- QRIS DISPLAY -->
                  <div
                    v-else-if="portalResult.payment.status === 'pending' && portalResult.payment.paymentMethod === 'QRIS' && (portalResult.payment.qrisUrl || portalResult.payment.qrisString)"
                    class="py-3 text-center space-y-2"
                  >
                    <img
                      v-if="portalResult.payment.qrisUrl"
                      :src="portalResult.payment.qrisUrl"
                      alt="Kode QRIS Midtrans"
                      class="w-56 h-56 mx-auto object-contain rounded-lg"
                    />
                    <div v-if="portalResult.payment.qrisUrl" class="flex flex-wrap items-center justify-center gap-2 pt-1">
                      <a
                        :href="portalResult.payment.qrisUrl"
                        download="QRIS.png"
                        target="_blank"
                        rel="noreferrer"
                        class="underline text-xs font-medium text-slate-700 hover:text-alpharo-600"
                      >
                        Unduh QRIS
                      </a>
                      <button
                        type="button"
                        class="ui-btn ui-btn-secondary"
                        @click="copyPaymentValue(portalResult.payment.qrisUrl, 'Tautan QRIS disalin.')"
                      >
                        Salin tautan QRIS
                      </button>
                    </div>
                    <p v-if="!portalManualPayment" class="text-xs text-slate-500">Pindai kode QRIS melalui aplikasi pembayaran Anda.</p>
                  </div>

                  <!-- EXPIRED / FAILED NOTICE -->
                  <p v-else-if="portalResult.payment.status !== 'pending'" class="text-rose-700 font-medium">
                    Instruksi pembayaran ini berstatus <strong>{{ portalResult.payment.statusLabel }}</strong>. Silakan buat percobaan pembayaran baru di bawah ini (invoice tetap sama).
                  </p>

                  <!-- SIMULATOR & UNGGAH BUKTI PEMBAYARAN LANGSUNG DI PORTAL -->
                  <div v-if="portalManualPayment && hasActivePortalInstruction" class="pt-1 space-y-4">
                    <div v-if="portalResult.payment.simulatorUrl">
                      <a :href="portalResult.payment.simulatorUrl" target="_blank" rel="noreferrer" class="ui-btn ui-btn-secondary">Buka simulator Midtrans</a>
                    </div>

                    <form
                      class="pt-4 border-t border-slate-200 space-y-3"
                      enctype="multipart/form-data"
                      @submit.prevent="submitPortalProof"
                    >
                      <div>
                        <label for="portal-payment-proof" class="text-xs font-semibold text-slate-900 block">Bukti pembayaran</label>
                        <p id="portal-proof-help" class="text-xs text-slate-500 mt-0.5">
                          Pilih tangkapan layar hasil simulasi dengan referensi transaksi dan nominal terlihat. JPG atau PNG, maksimal 2 MB.
                        </p>
                      </div>

                      <div class="p-4 rounded-lg border border-dashed border-slate-300 bg-slate-50/50 flex flex-col items-center justify-center gap-3 text-center">
                        <input
                          id="portal-payment-proof"
                          ref="portalProofInputRef"
                          type="file"
                          name="proof"
                          accept="image/jpeg,image/png"
                          aria-describedby="portal-proof-help"
                          class="sr-only"
                          @change="onPortalProofSelect"
                        />
                        <img
                          v-if="portalProofPreviewUrl"
                          :src="portalProofPreviewUrl"
                          alt="Pratinjau bukti pembayaran yang dipilih"
                          class="max-h-72 w-auto max-w-full object-contain rounded-lg border border-slate-200 bg-white p-1"
                        />
                        <p v-else class="text-xs text-slate-500">
                          Belum ada gambar bukti pembayaran yang dipilih.
                        </p>
                        <label
                          for="portal-payment-proof"
                          class="ui-btn ui-btn-secondary cursor-pointer"
                        >
                          {{ portalProofPreviewUrl ? 'Ganti Gambar Bukti' : 'Pilih Gambar Bukti (JPG/PNG)' }}
                        </label>
                      </div>

                      <p v-if="portalProofError" role="alert" class="text-xs text-rose-700 font-medium">
                        {{ portalProofError }}
                      </p>

                      <div>
                        <button
                          type="submit"
                          :disabled="!portalProofFile || portalProofSubmitting"
                          class="ui-btn ui-btn-primary"
                        >
                          {{ portalProofSubmitting ? 'Mengirim bukti...' : 'Kirim bukti pembayaran' }}
                        </button>
                      </div>
                    </form>
                  </div>
                  <div v-else-if="!portalManualPayment" class="pt-2 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                    <button
                      type="button"
                      :disabled="portalPaymentBusy"
                      class="ui-btn ui-btn-primary"
                      @click="verifyPortalPaymentStatus"
                    >
                      {{ portalPaymentBusy ? 'Memverifikasi ke Midtrans...' : 'Saya Sudah Bayar — Verifikasi Status' }}
                    </button>
                    <span class="text-xs text-slate-500">
                      Status pelunasan diverifikasi otomatis dari Midtrans tanpa perlu mengunggah bukti transfer.
                    </span>
                  </div>
                </div>

                <!-- PILIHAN BAYAR VA & QRIS MIDTRANS (FLAT DIVIDED COLUMNS) -->
                <div v-if="portalResult.midtransConfigured && Number(portalResult.invoice.totalAmount || 0) > 0">
                  <details v-if="hasActivePortalInstruction">
                    <summary class="cursor-pointer font-semibold text-slate-700 hover:text-slate-900">
                      Ingin ganti bank Virtual Account atau pindah ke QRIS?
                    </summary>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4 md:divide-x md:divide-slate-200 mt-3 pt-3 border-t border-slate-100">
                      <div class="space-y-2.5">
                        <div>
                          <p class="font-semibold text-slate-900">Ganti Bank Virtual Account</p>
                          <p class="text-xs text-slate-500 mt-0.5">Pilih bank VA Midtrans untuk invoice yang sama.</p>
                        </div>
                        <div class="flex flex-wrap items-center gap-2">
                          <select v-model="portalSelectedBank" aria-label="Pilih bank Virtual Account" class="px-3 py-2 rounded-lg border border-slate-300 bg-white text-xs">
                            <option value="bca">BCA Virtual Account</option>
                            <option value="bni">BNI Virtual Account</option>
                            <option value="bri">BRI Virtual Account</option>
                            <option value="permata">Permata Virtual Account</option>
                          </select>
                          <button
                            type="button"
                            :disabled="portalPaymentBusy"
                            class="ui-btn ui-btn-secondary"
                            @click="startPortalPayment('Virtual Account')"
                          >
                            Tampilkan / Ganti VA
                          </button>
                        </div>
                      </div>

                      <div class="md:pl-4 space-y-2.5">
                        <div>
                          <p class="font-semibold text-slate-900">Bayar dengan QRIS</p>
                          <p class="text-xs text-slate-500 mt-0.5">Tampilkan kode QRIS Midtrans untuk dipindai.</p>
                        </div>
                        <button
                          type="button"
                          :disabled="portalPaymentBusy"
                          class="ui-btn ui-btn-secondary"
                          @click="startPortalPayment('QRIS')"
                        >
                          Buat Kode QRIS
                        </button>
                      </div>
                    </div>
                  </details>

                  <div v-else class="space-y-3">
                    <p class="font-semibold text-slate-800">Pilih Metode Pembayaran (Midtrans)</p>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4 md:divide-x md:divide-slate-200">
                      <div class="space-y-3">
                        <div>
                          <p class="font-semibold text-slate-900 text-sm">Virtual Account</p>
                          <p class="text-xs text-slate-500 mt-0.5">Transfer antar bank (BCA, BNI, BRI, atau Permata) dengan nominal terkunci otomatis.</p>
                        </div>
                        <div class="flex flex-wrap items-center gap-2">
                          <select v-model="portalSelectedBank" aria-label="Pilih bank Virtual Account" class="px-3 py-2 rounded-lg border border-slate-300 bg-white text-xs">
                            <option value="bca">BCA Virtual Account</option>
                            <option value="bni">BNI Virtual Account</option>
                            <option value="bri">BRI Virtual Account</option>
                            <option value="permata">Permata Virtual Account</option>
                          </select>
                          <button
                            type="button"
                            :disabled="portalPaymentBusy"
                            class="ui-btn ui-btn-primary"
                            @click="startPortalPayment('Virtual Account')"
                          >
                            {{ portalPaymentBusy ? 'Memproses...' : (portalResult.payment ? 'Buat Nomor VA Baru' : 'Bayar dengan VA') }}
                          </button>
                        </div>
                      </div>

                      <div class="md:pl-4 space-y-3 flex flex-col justify-between">
                        <div>
                          <p class="font-semibold text-slate-900 text-sm">QRIS</p>
                          <p class="text-xs text-slate-500 mt-0.5">{{ portalManualPayment ? 'Buat QRIS untuk simulator Midtrans Sandbox.' : 'Pindai melalui aplikasi mobile banking atau e-wallet yang mendukung QRIS.' }}</p>
                        </div>
                        <div>
                          <button
                            type="button"
                            :disabled="portalPaymentBusy"
                            class="ui-btn ui-btn-tonal"
                            @click="startPortalPayment('QRIS')"
                          >
                            {{ portalPaymentBusy ? 'Memproses...' : (portalResult.payment ? 'Buat Kode QRIS Baru' : 'Bayar dengan QRIS') }}
                          </button>
                        </div>
                      </div>
                    </div>
                  </div>
                </div>
                <p v-else-if="!portalResult.midtransConfigured" class="text-amber-800 font-medium">
                  Gateway pembayaran Midtrans belum aktif pada server. Hubungi tim Finance CV Alpharo Artha Jaya.
                </p>
                </template>
              </div>
            </div>

            <!-- INFORMASI PENGIRIMAN & KURIR INTERNAL CV ALPHARO (FLAT SECTION) -->
            <div v-if="portalResult.shipment" class="p-5 sm:p-6 space-y-3">
              <div class="flex flex-wrap items-center justify-between gap-2">
                <div>
                  <h3 class="text-sm font-semibold text-slate-900">Informasi Pengiriman &amp; Kurir Pengantar</h3>
                  <p class="text-xs text-slate-500 mt-0.5">
                    Pengiriman barang dilayani langsung oleh armada pengantar internal CV Alpharo Artha Jaya.
                  </p>
                </div>
                <StatusBadge :status="portalShipmentBadgeStatus" />
              </div>

              <!-- RINGKASAN PROGRES PENGIRIMAN BERTAHAP & REALISASI DOKUMEN SPJ -->
              <div
                v-if="portalResult.deliverySummary || portalResult.spjRealization"
                class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs bg-slate-50/70 rounded-lg p-3 border border-slate-200/80"
              >
                <div v-if="portalResult.deliverySummary">
                  <span class="text-slate-500 block">Progres Penerimaan Barang</span>
                  <strong class="text-slate-900 font-semibold mt-0.5 block tabular-nums">
                    {{ portalResult.deliverySummary.receivedQty }} / {{ portalResult.deliverySummary.orderedQty }} unit diterima
                    <span class="font-normal text-slate-600">
                      ({{ portalResult.deliverySummary.shippedQty }} dikirim · {{ portalResult.deliverySummary.totalBatches }} tahap)
                    </span>
                  </strong>
                </div>
                <div v-if="portalResult.spjRealization">
                  <span class="text-slate-500 block">Status Realisasi Dokumen SPJ</span>
                  <strong
                    class="font-semibold mt-0.5 block"
                    :class="portalResult.spjRealization.isVerifiedComplete ? 'text-green-700' : 'text-slate-900'"
                  >
                    {{ portalResult.spjRealization.docDeliveryStatusLabel }}
                  </strong>
                </div>
              </div>

              <dl class="grid grid-cols-1 sm:grid-cols-3 gap-3 text-xs border-y border-slate-200 py-3">
                <div>
                  <dt class="text-slate-500">Nomor Resi Pengiriman</dt>
                  <dd class="mt-0.5 font-mono font-semibold text-alpharo-700 select-all">{{ portalResult.shipment.trackingNumber }}</dd>
                </div>
                <div>
                  <dt class="text-slate-500">Jasa Pengantar</dt>
                  <dd class="mt-0.5 font-semibold text-slate-900">{{ portalResult.shipment.courierName }}</dd>
                </div>
                <div>
                  <dt class="text-slate-500">Nama Pengemudi Pengantar</dt>
                  <dd class="mt-0.5 font-semibold text-slate-900">{{ portalResult.shipment.driverName || 'Tim Pengantar CV Alpharo' }}</dd>
                </div>
                <div v-if="portalResult.shipment.destinationAddress" class="sm:col-span-2">
                  <dt class="text-slate-500">Alamat Tujuan</dt>
                  <dd class="mt-0.5 text-slate-800">{{ portalResult.shipment.destinationAddress }}</dd>
                </div>
                <div v-if="portalResult.shipment.dispatchedAt">
                  <dt class="text-slate-500">Waktu Keberangkatan</dt>
                  <dd class="mt-0.5 text-slate-800">{{ formatWib(portalResult.shipment.dispatchedAt) }}</dd>
                </div>
                <div v-if="portalResult.shipment.arrivedAt">
                  <dt class="text-slate-500">Waktu Tiba di Lokasi</dt>
                  <dd class="mt-0.5 font-semibold text-green-700">{{ formatWib(portalResult.shipment.arrivedAt) }}</dd>
                </div>
                <div v-if="portalResult.shipment.receivedAt" class="sm:col-span-2">
                  <dt class="text-slate-500">Waktu Konfirmasi Diterima Pemesan</dt>
                  <dd class="mt-0.5 font-semibold text-green-700">
                    {{ formatWib(portalResult.shipment.receivedAt) }}
                    <span v-if="portalResult.shipment.receivedByName" class="text-slate-800 font-normal">
                      &bull; Diterima oleh <strong>{{ portalResult.shipment.receivedByName }}</strong>
                    </span>
                  </dd>
                  <p v-if="portalResult.shipment.receiptNotes" class="mt-1 text-slate-600">
                    Catatan penerima: {{ portalResult.shipment.receiptNotes }}
                  </p>
                  <div v-if="portalResult.shipment.receiptPhotoUrl" class="mt-2.5 space-y-1.5">
                    <p class="text-xs font-semibold text-slate-700">Bukti foto penerimaan barang</p>
                    <img
                      :src="portalResult.shipment.receiptPhotoUrl"
                      alt="Bukti foto penerimaan barang"
                      class="max-h-64 w-auto max-w-full rounded-lg border border-slate-200 bg-white object-contain p-1"
                    />
                  </div>
                </div>
              </dl>

              <!-- RIWAYAT PENGIRIMAN BERTAHAP (JIKA LEBIH DARI 1 TAHAP) -->
              <div v-if="portalResult.shipments?.length > 1" class="pt-2 space-y-2">
                <h4 class="text-xs font-semibold text-slate-800">Rincian Tahap Pengiriman ({{ portalResult.shipments.length }} Tahap)</h4>
                <div class="divide-y divide-slate-200 border-y border-slate-200 text-xs">
                  <div
                    v-for="batch in portalResult.shipments"
                    :key="batch.id"
                    class="py-3 flex flex-col sm:flex-row sm:items-center justify-between gap-2.5"
                  >
                    <div class="space-y-0.5">
                      <div class="flex flex-wrap items-center gap-2">
                        <span class="font-semibold text-slate-900">{{ batch.batchLabel }}</span>
                        <span class="font-mono text-alpharo-700 font-semibold">{{ batch.trackingNumber }}</span>
                        <span class="text-slate-500">· {{ batch.totalQty }} unit</span>
                        <StatusBadge :status="batch.status === 'Diterima' ? 'Diterima' : (batch.status === 'Tiba di Lokasi' ? 'Tiba di Lokasi' : 'Sedang Dikirim')" />
                      </div>
                      <p v-if="batch.items?.length" class="text-slate-600">
                        {{ batch.items.map((it) => `${it.name} (${it.qty} ${it.unit})`).join(', ') }}
                      </p>
                      <p v-if="batch.receivedAt" class="text-green-700 font-medium">
                        Diterima {{ formatWib(batch.receivedAt) }}<template v-if="batch.receivedByName"> oleh {{ batch.receivedByName }}</template>
                      </p>
                    </div>
                    <button
                      v-if="batch.canConfirmReceipt && !portalResult.requiresVerification"
                      type="button"
                      class="ui-btn ui-btn-secondary ui-btn-sm self-start sm:self-center shrink-0"
                      @click="openConfirmReceiptModal(batch)"
                    >
                      <CheckCircle2 class="w-3.5 h-3.5" />
                      <span>Konfirmasi {{ batch.batchLabel }}</span>
                    </button>
                  </div>
                </div>
              </div>

              <!-- KONFIRMASI PENERIMAAN SATU KALI OLEH CUSTOMER (CAPS-32) -->
              <div
                v-if="portalResult.shipment.canConfirmReceipt && !portalResult.requiresVerification"
                class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pt-1"
              >
                <p class="text-xs text-slate-600">
                  Barang{{ portalResult.shipments?.length > 1 ? ` (${portalResult.shipment.batchLabel})` : '' }} sudah tiba dan diperiksa di lokasi instansi? Catat konfirmasi penerimaan resmi.
                </p>
                <button
                  type="button"
                  class="ui-btn ui-btn-primary shrink-0 self-start sm:self-center"
                  @click="openConfirmReceiptModal(portalResult.shipment)"
                >
                  <CheckCircle2 class="w-4 h-4" />
                  <span>Konfirmasi Barang Diterima</span>
                </button>
              </div>
              <p
                v-else-if="portalResult.shipment.canConfirmReceipt && portalResult.requiresVerification"
                class="text-xs text-slate-500 pt-1"
              >
                Verifikasi akses pemesan di atas apabila barang telah diterima di lokasi dan Anda ingin mencatat konfirmasi penerimaan.
              </p>
              <p
                v-else-if="portalResult.shipment.receivedAt"
                class="text-xs font-medium text-green-700 flex items-center gap-1.5 pt-1"
              >
                <CheckCircle2 class="w-4 h-4 text-green-600 shrink-0" />
                <span>Penerimaan barang telah dikonfirmasi oleh pemesan dan tercatat pada Gudang CV Alpharo.</span>
              </p>
            </div>

            <!-- ITEMS SUMMARY -->
            <div v-if="portalResult.order.items?.length" class="p-5 sm:p-6">
              <h3 id="tracking-items-heading" class="text-xs font-semibold text-slate-900 mb-2.5">
                Rincian Barang Pesanan
              </h3>
              <div role="region" tabindex="0" aria-labelledby="tracking-items-heading" class="border-y border-slate-200 overflow-x-auto">
                <table class="ui-table-wide ui-table w-full text-left text-xs">
                  <thead class="bg-slate-50 border-b border-slate-200 text-slate-600 font-semibold text-xs">
                    <tr>
                      <th class="py-2.5 px-3">No</th>
                      <th class="py-2.5 px-3">Nama Barang</th>
                      <th class="py-2.5 px-3 text-center">Kuantitas</th>
                      <th class="py-2.5 px-3 text-center">Satuan</th>
                      <th class="py-2.5 px-3 text-right">Harga Satuan</th>
                      <th class="py-2.5 px-3 text-right">Subtotal</th>
                    </tr>
                  </thead>
                  <tbody class="divide-y divide-slate-100">
                    <tr v-for="(it, idx) in portalResult.order.items" :key="idx" class="hover:bg-slate-50">
                      <td class="py-2.5 px-3 text-slate-600 font-mono">{{ idx + 1 }}</td>
                      <td class="py-2.5 px-3 font-semibold text-slate-900">{{ it.name }}</td>
                      <td class="py-2.5 px-3 text-center font-semibold text-slate-800">{{ it.qty }}</td>
                      <td class="py-2.5 px-3 text-center text-slate-600">{{ it.unit }}</td>
                      <td class="py-2.5 px-3 text-right font-mono text-slate-700">Rp {{ Number(it.price || 0).toLocaleString('id-ID') }}</td>
                      <td class="py-2.5 px-3 text-right font-mono font-semibold text-slate-900">Rp {{ Number(it.total || (Number(it.qty || 0) * Number(it.price || 0))).toLocaleString('id-ID') }}</td>
                    </tr>
                  </tbody>
                </table>
              </div>
            </div>
            <!-- RIWAYAT PROGRES PESANAN (FLAT DIVIDED LIST, NO BOX PER ITEM) -->
            <div v-if="portalResult.order.timeline?.length" class="p-5 sm:p-6">
              <h3 class="text-xs font-semibold text-slate-900 mb-2">
                Riwayat Aktivitas Pesanan
              </h3>
              <ol class="divide-y divide-slate-100 text-xs">
                <li
                  v-for="(ev, eIdx) in portalResult.order.timeline"
                  :key="eIdx"
                  class="flex items-start gap-3 py-2.5 first:pt-0 last:pb-0"
                >
                  <CheckCircle2 class="w-4 h-4 text-green-600 shrink-0 mt-0.5" />
                  <div class="min-w-0 flex-1">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                      <span class="font-semibold text-slate-800">{{ ev.stage }}</span>
                      <span v-if="ev.timestamp" class="text-xs text-slate-500">{{ formatWib(ev.timestamp) }}</span>
                    </div>
                    <p v-if="ev.notes" class="text-xs text-slate-600 mt-0.5 leading-relaxed">{{ ev.notes }}</p>
                  </div>
                </li>
              </ol>
            </div>
          </div>
        </div>

        <!-- SEARCH NOT FOUND -->
        <div v-else-if="hasSearched && !searchingOrder && !portalResult" class="ui-panel bg-white rounded-xl border border-slate-200 p-8 text-center space-y-2">
          <AlertCircle class="w-10 h-10 text-amber-500 mx-auto" />
          <p class="text-sm font-semibold text-slate-800">Nomor Order Tidak Ditemukan</p>
          <p class="text-xs text-slate-500 max-w-md mx-auto">
            Pastikan Nomor Order, ID Proyek, atau Nomor Invoice yang Anda masukkan sudah benar dan tercatat di sistem (contoh: <strong class="font-mono text-alpharo-600">ORD-2026-012</strong>).
          </p>
        </div>
      </div>
    </main>

    <!-- ============================================================== -->
    <!-- MODALS SECTION -->
    <!-- ============================================================== -->

    <!-- MODAL 1: MASTER CATALOG QUICK PICKER -->
    <Modal
      v-model="catalogModalOpen"
      :title="`Pilih Barang dari Master Katalog CV Alpharo (${catalogTotalAll.toLocaleString('id-ID')} SKU)`"
      subtitle="Cari berdasarkan kode SKU, nama barang, atau kategori. Satuan resmi akan otomatis terkunci."
      size="xl"
    >
      <div class="space-y-4">
        <!-- Search & Filter Controls -->
        <div class="grid grid-cols-1 sm:grid-cols-12 gap-3 items-center">
          <div class="sm:col-span-7 relative">
            <Search class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" />
            <input
              v-model="catalogSearch"
              type="text"
              aria-label="Cari SKU atau nama barang"
              placeholder="Cari SKU atau nama barang (misal: Laptop, Meja, Proyektor, Semen)..."
              class="w-full min-h-[36px] pl-9 pr-3 py-1.5 text-[13px] rounded-lg border border-slate-300 focus:outline-hidden focus:ring-2 focus:ring-alpharo-600/20 focus:border-alpharo-600"
              @input="onCatalogFilterChange"
            />
          </div>
          <div class="sm:col-span-5">
            <select
              v-model="catalogCategory"
              aria-label="Filter kategori katalog"
              class="w-full min-h-[36px] px-3 py-1.5 text-[13px] rounded-lg border border-slate-300 bg-white text-slate-700"
              @change="onCatalogFilterChange(true)"
            >
              <option value="">Semua Kategori</option>
              <option v-for="cat in availableCategories" :key="cat" :value="cat">
                {{ cat }}
              </option>
            </select>
          </div>
        </div>

        <!-- Catalog List Table -->
        <div class="border-y border-slate-200 max-h-[380px] overflow-auto">
          <table class="ui-table-wide ui-table w-full text-left text-xs">
            <thead class="bg-slate-50 border-b border-slate-200 sticky top-0 z-10 text-slate-600 font-semibold text-xs">
              <tr>
                <th class="py-2 px-3">SKU & Kategori</th>
                <th class="py-2 px-3">Nama Barang</th>
                <th class="py-2 px-3 text-center">Satuan</th>
                <th class="py-2.5 px-3 text-center whitespace-nowrap min-w-[130px]">Status Stok</th>
                <th class="py-2.5 px-3 text-right whitespace-nowrap min-w-[120px]">Harga Acuan</th>
                <th class="py-2.5 px-3 text-center whitespace-nowrap w-24">Aksi</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
              <tr v-if="catalogLoading">
                <td colspan="6" class="py-10 text-center text-xs text-slate-500">
                  Memuat data katalog barang dari server...
                </td>
              </tr>
              <tr
                v-for="prod in filteredCatalog"
                v-else
                :key="prod.id || prod.sku"
                class="hover:bg-alpharo-50/40 transition-colors"
              >
                <td class="py-2.5 px-3">
                  <div class="font-mono font-semibold text-slate-800 text-xs">{{ prod.sku }}</div>
                  <div class="text-xs text-slate-500">{{ prod.category || 'Umum' }}</div>
                </td>
                <td class="py-2.5 px-3 font-medium text-slate-900">
                  {{ prod.name }}
                </td>
                <td class="py-2.5 px-3 text-center font-semibold text-slate-700">
                  <span class="bg-slate-100 px-2 py-0.5 rounded-md text-xs">{{ prod.unit }}</span>
                </td>
                <td class="py-2.5 px-3 text-center whitespace-nowrap">
                  <span
                    :class="[
                      prod.stock > 0 ? 'bg-white text-green-700 border-slate-200' : 'bg-white text-amber-700 border-slate-200',
                      'inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-md text-xs font-medium border whitespace-nowrap'
                    ]"
                  >
                    <span
                      class="w-1.5 h-1.5 rounded-full shrink-0"
                      :class="prod.stock > 0 ? 'bg-green-600' : 'bg-amber-600'"
                    ></span>
                    <span>{{ prod.stock > 0 ? 'Tersedia (' + prod.stock + ')' : 'PO Gudang' }}</span>
                  </span>
                </td>
                <td class="py-2.5 px-3 text-right font-mono text-slate-800 font-semibold whitespace-nowrap">
                  Rp {{ Number(prod.price || 0).toLocaleString('id-ID') }}
                </td>
                <td class="py-2.5 px-3 text-center whitespace-nowrap">
                  <button
                    type="button"
                    class="ui-btn ui-btn-primary ui-btn-sm"
                    @click="addCatalogItemToForm(prod)"
                  >
                    Pilih
                  </button>
                </td>
              </tr>
              <tr v-if="!catalogLoading && filteredCatalog.length === 0">
                <td colspan="6" class="py-8 text-center text-xs text-slate-600"><div class="ui-empty-state">
                  Tidak ditemukan barang yang sesuai filter pencarian.
                </div></td>
              </tr>
            </tbody>
          </table>
        </div>

        <div class="flex flex-wrap items-center justify-between gap-2 text-xs text-slate-500 pt-2 border-t border-slate-100">
          <span>
            Menampilkan {{ filteredCatalog.length }} dari {{ catalogTotalMatched.toLocaleString('id-ID') }} barang acuan
            <template v-if="catalogLastPage > 1">(Hal {{ catalogPage }} / {{ catalogLastPage }})</template>
          </span>
          <div class="flex flex-wrap items-center gap-2">
            <button
              v-if="catalogLastPage > 1"
              type="button"
              :disabled="catalogPage <= 1 || catalogLoading"
              class="ui-btn ui-btn-secondary ui-btn-sm"
              @click="goToCatalogPage(catalogPage - 1)"
            >
              Sebelumnya
            </button>
            <button
              v-if="catalogLastPage > 1"
              type="button"
              :disabled="catalogPage >= catalogLastPage || catalogLoading"
              class="ui-btn ui-btn-secondary ui-btn-sm"
              @click="goToCatalogPage(catalogPage + 1)"
            >
              Berikutnya
            </button>
            <button
              type="button"
              class="ui-btn ui-btn-secondary ui-btn-sm"
              @click="catalogModalOpen = false"
            >
              Selesai Memilih
            </button>
          </div>
        </div>
      </div>
    </Modal>

    <!-- MODAL 3: SUCCESS SUBMISSION MODAL -->
    <Modal
      v-model="successModalOpen"
      title="Pengajuan Kebutuhan Berhasil Terkirim!"
      subtitle="Permohonan pesanan Anda telah berhasil dicatat dalam sistem ERP CV Alpharo Artha Jaya."
      size="md"
    >
      <div class="text-center py-2 space-y-4">
        <CheckCircle2 class="w-10 h-10 text-green-600 mx-auto" />

        <div>
          <p class="text-xs text-slate-500 font-semibold">Nomor Kode Pengajuan Anda</p>
          <div class="mt-1.5 inline-flex items-center justify-center gap-2">
            <p class="text-xl font-semibold font-mono text-slate-900 tracking-wider select-all">{{ createdOrder?.orderNumber }}</p>
            <button
              v-if="createdOrder?.orderNumber"
              type="button"
              class="ui-icon-btn ui-btn-secondary"
              :title="copiedOrderNumber === createdOrder.orderNumber ? 'Tersalin' : 'Salin Nomor Order'"
              aria-label="Salin Nomor Order"
              @click="copyOrderNumber(createdOrder.orderNumber)"
            >
              <Check v-if="copiedOrderNumber === createdOrder.orderNumber" class="w-4 h-4 text-green-600" />
              <Copy v-else class="w-4 h-4" />
            </button>
          </div>
          <p class="text-xs text-slate-600 mt-2 font-medium">{{ createdOrder?.projectName }}</p>
          <p class="text-xs text-slate-500">Total Estimasi: <strong class="text-slate-800 tabular-nums">Rp {{ Number(createdOrder?.grandTotal || 0).toLocaleString('id-ID') }}</strong></p>
        </div>

        <div class="pt-3 border-t border-slate-200 text-left text-xs text-slate-600 space-y-1">
          <p class="font-semibold text-slate-900 flex items-center gap-1.5">
            <Info class="w-4 h-4 text-alpharo-600 shrink-0" />
            <span>Langkah Selanjutnya</span>
          </p>
          <p class="leading-relaxed">
            Staf Marketing yang Anda pilih, <strong>{{ createdOrder?.marketingName || 'Tim Marketing CV Alpharo' }}</strong>, akan segera memverifikasi ketersediaan stok & menghubungi PIC pemesan ({{ createdOrder?.contactPerson }}) untuk penerbitan Surat Penawaran Harga (SPH). Anda dapat memantau setiap proses melalui tab Lacak Pesanan & Pembayaran.
          </p>
        </div>

        <div class="flex flex-wrap items-center justify-center gap-3 pt-2">
          <button
            type="button"
            class="ui-btn ui-btn-primary"
            @click="viewInTracking(createdOrder?.orderNumber)"
          >
            <Truck class="w-4 h-4" />
            <span>Lacak Pengajuan Ini Sekarang</span>
          </button>
          <button
            type="button"
            class="ui-btn ui-btn-secondary"
            @click="createNewAnother"
          >
            Ajukan Pesanan Lain
          </button>
        </div>
      </div>
    </Modal>

    <!-- MODAL 4: CONFIRM RECEIPT MODAL (CAPS-32) -->
    <Modal
      v-model="confirmModalOpen"
      title="Konfirmasi Penerimaan Barang oleh Pemesan"
      subtitle="Pastikan seluruh fisik barang telah diperiksa dan diterima di lokasi sekolah/instansi Anda. Pencatatan ini hanya dapat dilakukan satu kali."
      size="md"
    >
      <form class="space-y-4 text-xs" @submit.prevent="submitReceiptConfirmation">
        <div class="pb-3 border-b border-slate-200 space-y-0.5">
          <p class="font-semibold text-slate-900 flex items-center gap-1.5">
            <CheckCircle2 class="w-4 h-4 text-green-600 shrink-0" />
            <span>Konfirmasi untuk Pesanan: {{ searchedOrder?.orderNumber }}</span>
          </p>
          <p v-if="searchedOrder?.projectName" class="text-xs text-slate-600 pl-5">{{ searchedOrder.projectName }}</p>
        </div>

        <p
          v-if="receiptError"
          role="alert"
          class="rounded-lg border border-rose-200 bg-rose-50 px-3 py-2 text-xs font-medium text-rose-800"
        >
          {{ receiptError }}
        </p>

        <div>
          <label for="receipt-name" class="block font-semibold text-slate-700 mb-1">
            Nama Petugas Penerima / PIC di Lokasi <span class="text-rose-500">*</span>
          </label>
          <input
            id="receipt-name"
            v-model="receiptForm.recipientName"
            type="text"
            required
            placeholder="Contoh: Bpk. Supriyadi (Kepala Sarpras / Guru)"
            class="w-full px-3 py-2 text-xs rounded-lg border border-slate-300"
          />
        </div>

        <div>
          <label for="receipt-photo" class="block font-semibold text-slate-700 mb-1">
            Bukti Foto Penerimaan Barang <span class="text-rose-500">*</span>
          </label>
          <p id="receipt-photo-help" class="text-xs text-slate-500 mb-2">
            Unggah foto kondisi barang yang diterima di lokasi. Format JPG atau PNG, maksimal 3 MB.
          </p>
          <input
            id="receipt-photo"
            ref="receiptPhotoInputRef"
            type="file"
            name="receipt_photo"
            accept="image/jpeg,image/png"
            aria-describedby="receipt-photo-help"
            class="sr-only"
            @change="onReceiptPhotoSelect"
          />
          <button
            type="button"
            :aria-label="receiptPhotoPreviewUrl ? 'Ganti bukti foto penerimaan barang' : 'Pilih bukti foto penerimaan barang'"
            @click="openReceiptPhotoPicker"
            class="group relative flex min-h-44 w-full cursor-pointer flex-col items-center justify-center overflow-hidden rounded-lg border border-dashed border-slate-300 bg-slate-50 p-3 text-center transition-colors hover:border-alpharo-400 hover:bg-alpharo-50/40 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-alpharo-500 focus-visible:ring-offset-2"
          >
            <template v-if="receiptPhotoPreviewUrl">
              <img
                :src="receiptPhotoPreviewUrl"
                alt="Pratinjau bukti foto penerimaan barang"
                class="max-h-56 w-auto max-w-full rounded object-contain"
              />
              <span class="pointer-events-none absolute inset-x-3 bottom-2 rounded-md bg-slate-900/75 px-2.5 py-1 text-xs font-medium text-white opacity-0 transition-opacity group-hover:opacity-100">
                Klik untuk ganti foto
              </span>
            </template>
            <template v-else>
              <Camera aria-hidden="true" class="mb-2 h-8 w-8 text-slate-400 transition-colors group-hover:text-alpharo-600" />
              <p class="text-[13px] font-semibold text-slate-700 transition-colors group-hover:text-alpharo-700">
                Unggah Bukti Foto Penerimaan
              </p>
              <p class="mt-1 text-xs text-slate-500">Klik area ini untuk memilih foto (JPG/PNG maks. 3 MB)</p>
            </template>
          </button>
          <div v-if="receiptPhotoFile" class="mt-2 flex items-center justify-between gap-2 text-xs text-slate-600">
            <span class="truncate">{{ receiptPhotoFile.name }}</span>
            <button
              type="button"
              class="ui-btn ui-btn-danger-ghost ui-btn-sm shrink-0"
              :disabled="receiptSubmitting"
              @click="clearReceiptPhotoSelection"
            >
              Hapus foto
            </button>
          </div>
        </div>

        <p class="text-xs text-slate-500 flex items-start gap-2">
          <Info class="w-4 h-4 text-slate-400 shrink-0 mt-0.5" />
          <span>
            Konfirmasi digital ini mencatat waktu penerimaan di server dan memperbarui status pengiriman pada Gudang menjadi <strong>Selesai (Diterima)</strong>, terpisah dari pengarsipan dokumen BAST fisik bertanda tangan.
          </span>
        </p>

        <div class="flex flex-wrap items-center justify-end gap-2 pt-2 border-t border-slate-100">
          <button
            type="button"
            class="ui-btn ui-btn-secondary"
            :disabled="receiptSubmitting"
            @click="confirmModalOpen = false"
          >
            Batal
          </button>
          <button
            type="submit"
            :disabled="receiptSubmitting"
            class="ui-btn ui-btn-primary"
          >
            <CheckCircle2 class="w-4 h-4" />
            <span>{{ receiptSubmitting ? 'Menyimpan...' : 'Simpan Konfirmasi Penerimaan' }}</span>
          </button>
        </div>
      </form>
    </Modal>

    <!-- PUBLIC FOOTER -->
    <footer class="mt-auto border-t border-slate-200 bg-white py-8 px-4 sm:px-6 lg:px-8 text-xs text-slate-500">
      <div class="max-w-7xl mx-auto flex flex-col md:flex-row items-center justify-between gap-4">
        <div>
          <p class="font-semibold text-slate-800">CV. Alpharo Artha Jaya — Portal Publik Rekanan & Layanan Pengadaan Mandiri</p>
          <p class="text-slate-600 text-xs mt-0.5">Mitra Terpercaya Pengadaan Sarana Prasarana Sekolah & Instansi di DKI Jakarta</p>
        </div>
        <div class="flex flex-wrap items-center gap-4 text-xs">
          <button type="button" class="text-alpharo-600 font-semibold hover:underline cursor-pointer" @click="setTab('request')">Ajukan Kebutuhan</button>
          <span>&bull;</span>
          <button type="button" class="text-alpharo-600 font-semibold hover:underline cursor-pointer" @click="setTab('tracking')">Lacak Pesanan & Pembayaran</button>
          <template v-if="!authenticatedClient">
            <span>&bull;</span>
            <Link href="/login" class="text-slate-700 font-semibold hover:underline">Masuk</Link>
          </template>
        </div>
      </div>
    </footer>
  </div>
</template>

<script setup>
import { ref, reactive, computed, onMounted, onBeforeUnmount } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { useRoute } from '../../navigation';
import { store } from '../../stores/mockData';
import api from '../../services/api';
import { logout } from '../../services/session';
import { paymentWorkflow, proofLabels } from '../../services/paymentWorkflow';
import { orderError } from '../../services/orderWorkflow';
import { useToast } from '../../services/toast';
import { useLiveRefresh } from '../../composables/useLiveRefresh';
import { onRealtimeShipmentUpdate } from '../../services/realtime';
import { calculateItemsTaxTotals } from '../../utils/salesTax';
import AlpharoLogo from '../../components/common/AlpharoLogo.vue';
import CompanyProfile from '../../components/company/CompanyProfile.vue';
import Modal from '../../components/common/Modal.vue';
import StatusBadge from '../../components/common/StatusBadge.vue';

// Lucide Icons
import {
  Truck,
  ShoppingBag,
  Search,
  Camera,
  CheckCircle2,
  Check,
  Copy,
  Clock,
  Circle,
  AlertCircle,
  LogIn,
  LogOut,
  User,
  School,
  Info,
  ClipboardCheck,
  Trash2,
  Send,
  FolderKanban,
  Boxes,
  ShieldCheck,
  Building2,
  Phone,
  Mail,
} from 'lucide-vue-next';

const page = usePage();
const route = useRoute();
const toast = useToast();

const authenticatedClient = computed(() => {
  const authUser = page.props?.auth?.user;
  if (authUser && String(authUser.role || '').toUpperCase() === 'CLIENT') {
    return authUser;
  }
  return null;
});

const handleClientLogout = async () => {
  try {
    await logout();
  } catch {
    toast.error('Sesi lokal dibersihkan, namun gagal menutup sesi di server.');
  }
};

// Active tab: 'profile' | 'request' | 'tracking'
const activeTab = ref('profile');
const portalTabs = [
  { key: 'profile', label: 'Profil Perusahaan', title: 'Profil Perusahaan', icon: Building2 },
  { key: 'request', label: 'Ajukan Kebutuhan', title: 'Ajukan Kebutuhan Pengadaan Mandiri Rekanan', icon: ClipboardCheck },
  { key: 'tracking', label: 'Lacak Pesanan & Pembayaran', title: 'Lacak Pesanan, Pengiriman & Pembayaran Tagihan', icon: Truck },
];

const syncPortalUrl = (tab, orderCode = null) => {
  if (typeof window === 'undefined') return;
  const url = new URL(window.location.href);
  url.searchParams.set('tab', tab);
  url.searchParams.delete('token');
  url.searchParams.delete('access_token');
  if (tab === 'tracking' && orderCode) {
    url.searchParams.set('order', orderCode);
  } else if (tab !== 'tracking') {
    url.searchParams.delete('order');
    url.searchParams.delete('resi');
  }
  window.history.replaceState(window.history.state, '', url.pathname + url.search + url.hash);
};

const setTab = (tabName, orderCode = null) => {
  const target = (tabName === 'payment' || tabName === 'pembayaran') ? 'tracking' : tabName;
  activeTab.value = target;
  syncPortalUrl(target, orderCode);
  if (typeof window !== 'undefined') {
    window.scrollTo({ top: 0, behavior: 'smooth' });
  }
};

// ==========================================
// 1. STATE & LOGIC: AJUKAN KEBUTUHAN (TAB 1)
// ==========================================
const catalogModalOpen = ref(false);
const successModalOpen = ref(false);
const isSubmitting = ref(false);
const createdOrder = ref(null);

const catalogSearch = ref('');
const catalogCategory = ref('');

const portalMarketingStaff = ref([]);

const marketingOptions = computed(() => {
  if (portalMarketingStaff.value.length > 0) {
    return portalMarketingStaff.value;
  }
  return [{ id: 0, name: 'Tim Marketing CV Alpharo' }];
});

const form = reactive({
  clientId: 1,
  clientName: '',
  contactPerson: '',
  phone: '',
  email: '',
  marketingName: 'Budi Hartono, S.T.',
  city: 'JAKARTA TIMUR',
  district: 'Makasar',
  subdistrict: 'Kebon Pala',
  address: '',
  projectName: '',
  category: 'Pengadaan Barang',
  urgency: 'Normal',
  targetDeliveryDate: '',
  fundingSource: '',
  description: '',
  notes: '',
  items: [],
});

// Wilayah DKI Jakarta Data
const availableCities = computed(() => {
  return Object.keys(store.wilayahDki || {});
});

const availableDistricts = computed(() => {
  if (!form.city || !store.wilayahDki?.[form.city]) return [];
  return Object.keys(store.wilayahDki[form.city]);
});

const availableSubdistricts = computed(() => {
  if (!form.city || !form.district || !store.wilayahDki?.[form.city]?.[form.district]) return [];
  return store.wilayahDki[form.city][form.district];
});

const onCityChange = () => {
  form.district = '';
  form.subdistrict = '';
};

const onDistrictChange = () => {
  form.subdistrict = '';
};

const portalCustomersList = ref([]);
const portalCustomers = computed(() => {
  return portalCustomersList.value.length > 0 ? portalCustomersList.value : (store.clients || []);
});

const loadPublicCustomers = async () => {
  try {
    const { data } = await api.get('/public/customers');
    if (data?.meta?.total_catalog != null) {
      catalogTotalAll.value = Number(data.meta.total_catalog);
    }
    if (Array.isArray(data?.meta?.marketing_staff) && data.meta.marketing_staff.length > 0) {
      portalMarketingStaff.value = data.meta.marketing_staff;
      if (!form.marketingName || !portalMarketingStaff.value.some((m) => m.name === form.marketingName)) {
        form.marketingName = portalMarketingStaff.value[0].name;
      }
    }
    if (Array.isArray(data?.data)) {
      portalCustomersList.value = data.data;
      if (portalCustomersList.value.length > 0) {
        const boundCustomerId = Number(authenticatedClient.value?.customer_id || 0);
        if (boundCustomerId > 0 && portalCustomersList.value.some((item) => item.id === boundCustomerId)) {
          form.clientId = boundCustomerId;
        } else {
          const exists = portalCustomersList.value.some((item) => item.id === Number(form.clientId));
          if (!exists) {
            form.clientId = portalCustomersList.value[0].id;
          }
        }
        onClientSelect();
      }
    }
  } catch {
    // Fallback to store.clients if offline
  }
};

const onClientSelect = () => {
  const c = portalCustomers.value.find((item) => item.id === Number(form.clientId));
  if (c) {
    form.clientName = c.name;
    form.contactPerson = c.contactPerson || '';
    form.phone = c.phone || '';
    form.email = c.email || '';
    form.city = c.city || 'JAKARTA TIMUR';
    form.district = c.district || '';
    form.subdistrict = c.subdistrict || '';
    form.address = c.address || '';
  }
};

const totalQty = computed(() => {
  return form.items.reduce((sum, it) => sum + Number(it.qty || 0), 0);
});

const portalTaxTotals = computed(() => calculateItemsTaxTotals(
  form.items,
  (it) => Number(it.price || 0),
  (it) => Number(it.qty || 0),
));
const subtotal = computed(() => portalTaxTotals.value.subtotal);
const tax = computed(() => portalTaxTotals.value.tax);
const grandTotal = computed(() => portalTaxTotals.value.grandTotal);

const catalogItems = ref([]);
const catalogCategories = ref([]);
const catalogLoading = ref(false);
const catalogPage = ref(1);
const catalogLastPage = ref(1);
const catalogTotalMatched = ref(0);
const catalogTotalAll = ref(0);
let catalogDebounceTimer = null;

const availableCategories = computed(() => {
  if (catalogCategories.value.length > 0) return catalogCategories.value;
  const cats = new Set((store.products || []).map((p) => p.category).filter(Boolean));
  return Array.from(cats);
});

const filteredCatalog = computed(() => catalogItems.value);

const loadPublicCatalog = async (page = 1) => {
  catalogLoading.value = true;
  try {
    const { data } = await api.get('/public/catalog', {
      params: {
        search: catalogSearch.value.trim() || undefined,
        category: catalogCategory.value || undefined,
        page,
        per_page: 30,
      },
    });
    catalogItems.value = data.data || [];
    catalogPage.value = data.meta?.current_page || 1;
    catalogLastPage.value = data.meta?.last_page || 1;
    catalogTotalMatched.value = Number(data.meta?.total ?? catalogItems.value.length);
    if (data.meta?.total_catalog != null) {
      catalogTotalAll.value = Number(data.meta.total_catalog);
    }
    if (Array.isArray(data.meta?.categories) && data.meta.categories.length > 0) {
      catalogCategories.value = data.meta.categories;
    }
  } catch (error) {
    toast.error('Gagal memuat katalog barang dari server: ' + orderError(error));
  } finally {
    catalogLoading.value = false;
  }
};

const onCatalogFilterChange = (immediate = false) => {
  clearTimeout(catalogDebounceTimer);
  if (immediate === true) {
    loadPublicCatalog(1);
  } else {
    catalogDebounceTimer = setTimeout(() => loadPublicCatalog(1), 250);
  }
};

const goToCatalogPage = (page) => {
  if (page < 1 || page > catalogLastPage.value || catalogLoading.value) return;
  loadPublicCatalog(page);
};

const openCatalogModal = () => {
  catalogModalOpen.value = true;
  loadPublicCatalog(1);
};

const addCatalogItemToForm = (prod) => {
  const existing = form.items.find((it) => it.sku === prod.sku);
  if (existing) {
    existing.qty += 1;
    toast.info(`Kuantitas ${prod.name} ditambah (+1)`);
  } else {
    form.items.push({
      productId: prod.id,
      sku: prod.sku,
      name: prod.name,
      specs: '',
      qty: 1,
      unit: prod.unit || 'Unit',
      price: Number(prod.price || 0),
      isCatalog: true,
    });
    toast.success(`${prod.name} ditambahkan ke daftar kebutuhan`);
  }
};

const removeItem = (idx) => {
  form.items.splice(idx, 1);
};

const resetForm = () => {
  form.projectName = '';
  form.description = '';
  form.notes = '';
  form.items = [];
};

const createNewAnother = () => {
  successModalOpen.value = false;
  resetForm();
  onClientSelect();
};

const RECENT_ORDERS_KEY = 'alpharo_portal_recent_orders';
const loadRecentSessionOrders = () => {
  if (typeof window === 'undefined') return [];
  try {
    const raw = JSON.parse(sessionStorage.getItem(RECENT_ORDERS_KEY) || '[]');
    return Array.isArray(raw) ? raw.filter((r) => r?.orderNumber).slice(0, 5) : [];
  } catch {
    return [];
  }
};
const recentSessionOrders = ref(loadRecentSessionOrders());
const rememberSessionOrder = (order) => {
  if (!order?.orderNumber || typeof window === 'undefined') return;
  const next = [
    { orderNumber: order.orderNumber, projectName: order.projectName || '' },
    ...recentSessionOrders.value.filter((r) => r.orderNumber !== order.orderNumber),
  ].slice(0, 5);
  recentSessionOrders.value = next;
  try {
    sessionStorage.setItem(RECENT_ORDERS_KEY, JSON.stringify(next));
  } catch {}
};

const viewInTracking = async (orderCode) => {
  successModalOpen.value = false;
  const code = String(orderCode || '').trim();
  setTab('tracking', code || null);
  if (code) {
    trackingInput.value = code;
    await handleSearchResi();
  }
};

const quickTrackOrder = async (orderCode) => {
  trackingInput.value = orderCode;
  await handleSearchResi();
};

const handleSubmitRequest = async () => {
  if (form.items.length === 0) {
    toast.error('Daftar barang kebutuhan tidak boleh kosong!');
    return;
  }
  if (!form.projectName) {
    toast.error('Judul pengadaan kebutuhan wajib diisi!');
    return;
  }
  if (isSubmitting.value) return;

  isSubmitting.value = true;
  try {
    const rawAddr = String(form.address || '').trim();
    const lowerAddr = rawAddr.toLowerCase();
    const extraRegion = [form.subdistrict, form.district, form.city]
      .map((part) => String(part || '').trim())
      .filter((part) => part && !lowerAddr.includes(part.toLowerCase()));
    const composedAddress = [rawAddr, ...extraRegion].filter(Boolean).join(', ');

    const { data } = await api.post('/public/orders', {
      clientId: form.clientId,
      clientName: form.clientName,
      contactPerson: form.contactPerson,
      phone: form.phone,
      email: form.email,
      marketingName: form.marketingName,
      address: composedAddress,
      projectName: form.projectName,
      category: form.category,
      urgency: form.urgency,
      targetDeliveryDate: form.targetDeliveryDate || null,
      fundingSource: form.fundingSource || null,
      description: form.description || null,
      notes: form.notes || null,
      items: form.items.map((it) => ({
        sku: it.sku || null,
        name: it.name,
        unit: it.unit || 'Unit',
        specs: it.specs || '',
        qty: Number(it.qty || 1),
        price: Number(it.price || 0),
      })),
    });

    createdOrder.value = data.data;
    if (data.data?.orderNumber && data.data?.accessToken) {
      paymentWorkflow.savePortalAccessToken(data.data.orderNumber, data.data.accessToken);
    }
    rememberSessionOrder(data.data);
    successModalOpen.value = true;
    toast.success(`Pengajuan kebutuhan ${data.data?.orderNumber || ''} berhasil tersimpan di sistem!`);
  } catch (error) {
    toast.error('Gagal mengirim pengajuan: ' + orderError(error));
  } finally {
    isSubmitting.value = false;
  }
};

// ==========================================
// 2. STATE & LOGIC: CEK PESANAN & PEMBAYARAN MIDTRANS (TAB 2)
// ==========================================
const trackingInput = ref('');
const portalResult = ref(null);
const portalManualPayment = computed(() => {
  const invoice = portalResult.value?.invoice;
  return invoice?.isPaid ? invoice.paymentSource === 'manual_demo' : Boolean(portalResult.value?.manualDemoEnabled);
});
const searchingOrder = ref(false);
const portalPaymentBusy = ref(false);
const portalSelectedBank = ref('bca');
const portalProofInputRef = ref(null);
const portalProofFile = ref(null);
const portalProofPreviewUrl = ref('');
const portalProofError = ref('');
const portalProofSubmitting = ref(false);
const hasSearched = ref(false);
const confirmModalOpen = ref(false);
const verifyCredential = ref('');
const verifyingAccess = ref(false);
const verifyError = ref('');
const lookupError = ref('');
const receiptSubmitting = ref(false);
const receiptError = ref('');
const searchedOrder = computed(() => portalResult.value?.order || null);

const receiptForm = reactive({
  recipientName: '',
});
const receiptPhotoInputRef = ref(null);
const receiptPhotoFile = ref(null);
const receiptPhotoPreviewUrl = ref('');

const clearReceiptPhotoSelection = () => {
  if (receiptPhotoPreviewUrl.value) {
    URL.revokeObjectURL(receiptPhotoPreviewUrl.value);
  }
  receiptPhotoPreviewUrl.value = '';
  receiptPhotoFile.value = null;
  if (receiptPhotoInputRef.value) {
    receiptPhotoInputRef.value.value = '';
  }
};

const openReceiptPhotoPicker = () => {
  receiptPhotoInputRef.value?.click();
};

const onReceiptPhotoSelect = (event) => {
  const file = event?.target?.files?.[0] || null;
  if (receiptPhotoPreviewUrl.value) {
    URL.revokeObjectURL(receiptPhotoPreviewUrl.value);
    receiptPhotoPreviewUrl.value = '';
  }
  receiptError.value = '';

  if (!file) {
    receiptPhotoFile.value = null;
    return;
  }

  if (!['image/jpeg', 'image/png'].includes(file.type) || file.size > 3 * 1024 * 1024) {
    receiptPhotoFile.value = null;
    if (receiptPhotoInputRef.value) {
      receiptPhotoInputRef.value.value = '';
    }
    receiptError.value = 'Pilih foto bukti penerimaan dalam format JPG atau PNG, maksimal 3 MB.';
    return;
  }

  receiptPhotoFile.value = file;
  receiptPhotoPreviewUrl.value = URL.createObjectURL(file);
};

const wibFormatter = new Intl.DateTimeFormat('id-ID', {
  timeZone: 'Asia/Jakarta',
  dateStyle: 'medium',
  timeStyle: 'short',
});

const formatWib = (value) => {
  if (!value) return '-';
  const d = new Date(value);
  return Number.isFinite(d.getTime()) ? `${wibFormatter.format(d)} WIB` : value;
};

const hasActivePortalInstruction = computed(() => {
  const pay = portalResult.value?.payment;
  return Boolean(pay && pay.status === 'pending' && (pay.vaNumber || pay.qrisUrl || pay.qrisString));
});

const clearPortalProofSelection = () => {
  if (portalProofPreviewUrl.value) {
    URL.revokeObjectURL(portalProofPreviewUrl.value);
  }
  portalProofPreviewUrl.value = '';
  portalProofFile.value = null;
  portalProofError.value = '';
  if (portalProofInputRef.value) {
    portalProofInputRef.value.value = '';
  }
};

const onPortalProofSelect = (event) => {
  const file = event?.target?.files?.[0] || null;
  if (portalProofPreviewUrl.value) {
    URL.revokeObjectURL(portalProofPreviewUrl.value);
    portalProofPreviewUrl.value = '';
  }
  portalProofError.value = '';

  if (!file) {
    portalProofFile.value = null;
    return;
  }

  if (!['image/jpeg', 'image/png'].includes(file.type) || file.size > 2 * 1024 * 1024) {
    portalProofFile.value = null;
    if (portalProofInputRef.value) {
      portalProofInputRef.value.value = '';
    }
    portalProofError.value = 'Pilih gambar bukti pembayaran dalam format JPG atau PNG, maksimal 2 MB.';
    return;
  }

  portalProofFile.value = file;
  portalProofPreviewUrl.value = URL.createObjectURL(file);
};

const submitPortalProof = async () => {
  const orderNumber = portalResult.value?.order?.orderNumber;
  const paymentId = portalResult.value?.payment?.id;
  if (!orderNumber || !paymentId) {
    toast.error('Muat ulang halaman dan pastikan instruksi pembayaran Midtrans masih aktif.');
    return;
  }
  if (!portalProofFile.value) {
    portalProofError.value = 'Pilih gambar bukti pembayaran terlebih dahulu.';
    return;
  }
  if (portalProofSubmitting.value) return;

  portalProofSubmitting.value = true;
  portalProofError.value = '';
  try {
    const res = await paymentWorkflow.publicSubmitProof(orderNumber, paymentId, portalProofFile.value);
    portalResult.value = res.data;
    clearPortalProofSelection();
    toast.success(res.message || 'Bukti pembayaran berhasil dikirim dan menunggu pemeriksaan Finance.');
  } catch (error) {
    const msg = orderError(error) || 'Gagal mengunggah bukti pembayaran.';
    portalProofError.value = msg;
  } finally {
    portalProofSubmitting.value = false;
  }
};

const handleSearchResi = async () => {
  const raw = String(trackingInput.value || '').trim();
  if (!raw) {
    clearPortalProofSelection();
    portalResult.value = null;
    return;
  }

  // Jika pengguna menempelkan tautan /invoice-access/<64-hex>, langsung arahkan ke halaman bertoken.
  const tokenMatch = raw.match(/\/invoice-access\/([a-f0-9]{64})/i) || raw.match(/^([a-f0-9]{64})$/i);
  if (tokenMatch) {
    if (typeof window !== 'undefined') {
      window.location.assign(`/invoice-access/${tokenMatch[1].toLowerCase()}`);
    }
    return;
  }

  const normalized = raw.replace(/[\s\u200B-\u200D\uFEFF\u00A0]+/g, '').toUpperCase();
  const prevOrder = portalResult.value?.order?.orderNumber;
  trackingInput.value = normalized;
  hasSearched.value = true;
  searchingOrder.value = true;
  verifyError.value = '';
  lookupError.value = '';
  try {
    const data = await paymentWorkflow.publicLookupOrder(normalized);
    if (prevOrder && data?.order?.orderNumber !== prevOrder) {
      clearPortalProofSelection();
      verifyCredential.value = '';
    }
    portalResult.value = data;
    if (data?.order?.orderNumber) {
      syncPortalUrl('tracking', data.order.orderNumber);
    }
    if (data?.payment?.vaBank) {
      portalSelectedBank.value = data.payment.vaBank.toLowerCase();
    }
  } catch (error) {
    clearPortalProofSelection();
    portalResult.value = null;
    const msg = orderError(error) || `Nomor order "${normalized}" tidak ditemukan.`;
    lookupError.value = msg;
  } finally {
    searchingOrder.value = false;
  }
};

const handleVerifyCustomerAccess = async () => {
  const orderNumber = portalResult.value?.order?.orderNumber || trackingInput.value;
  const credential = verifyCredential.value.trim();
  if (!orderNumber || !credential || verifyingAccess.value) return;

  verifyingAccess.value = true;
  verifyError.value = '';
  try {
    const res = await paymentWorkflow.publicVerifyAccess(orderNumber, credential);
    portalResult.value = res.data;
    verifyCredential.value = '';
    if (res.data?.payment?.vaBank) {
      portalSelectedBank.value = res.data.payment.vaBank.toLowerCase();
    }
    toast.success(res.message || 'Akses pemesan berhasil diverifikasi.');
  } catch (error) {
    const msg = orderError(error) || 'Data verifikasi tidak sesuai dengan identitas pemesan.';
    verifyError.value = msg;
  } finally {
    verifyingAccess.value = false;
  }
};

const startPortalPayment = async (method) => {
  const orderNumber = portalResult.value?.order?.orderNumber;
  if (!orderNumber || portalPaymentBusy.value) return;
  portalPaymentBusy.value = true;
  try {
    const currentStatus = portalResult.value?.payment?.status;
    const forceNew = Boolean(currentStatus && currentStatus !== 'pending');
    const res = await paymentWorkflow.publicCreatePayment(orderNumber, {
      method,
      bank: portalSelectedBank.value,
      forceNew,
    });
    portalResult.value = res.data;
    toast.success(res.message || 'Instruksi pembayaran Midtrans berhasil disiapkan.');
  } catch (error) {
    toast.error(orderError(error));
  } finally {
    portalPaymentBusy.value = false;
  }
};

const verifyPortalPaymentStatus = async () => {
  const orderNumber = portalResult.value?.order?.orderNumber;
  if (!orderNumber || portalPaymentBusy.value) return;
  portalPaymentBusy.value = true;
  try {
    const res = await paymentWorkflow.publicCheckStatus(orderNumber);
    portalResult.value = res.data;
    if (res.data?.invoice?.isPaid) {
      toast.success(res.message || 'Pembayaran berhasil diverifikasi LUNAS.');
    } else {
      toast.info(res.message || 'Status pembayaran terbaru telah diperbarui.');
    }
  } catch (error) {
    toast.error(orderError(error));
  } finally {
    portalPaymentBusy.value = false;
  }
};

const copyPaymentValue = async (value, message) => {
  try {
    await navigator.clipboard.writeText(String(value));
    toast.success(message);
  } catch {
    toast.info(String(value));
  }
};

const copiedOrderNumber = ref('');
let copyOrderTimer = null;

const copyOrderNumber = async (orderNumber) => {
  if (!orderNumber) return;
  const text = String(orderNumber).trim();
  try {
    if (navigator.clipboard?.writeText) {
      await navigator.clipboard.writeText(text);
    } else {
      const textarea = document.createElement('textarea');
      textarea.value = text;
      textarea.setAttribute('readonly', '');
      textarea.style.position = 'fixed';
      textarea.style.opacity = '0';
      document.body.appendChild(textarea);
      textarea.select();
      document.execCommand('copy');
      document.body.removeChild(textarea);
    }
    copiedOrderNumber.value = text;
    clearTimeout(copyOrderTimer);
    copyOrderTimer = setTimeout(() => { copiedOrderNumber.value = ''; }, 2000);
    toast.success(`Nomor Order ${text} berhasil disalin.`);
  } catch {
    toast.info(text);
  }
};

const portalProofLabel = computed(() => proofLabels[portalResult.value?.invoice?.proofStatus] || 'Simulasi pembayaran');

const portalShipmentBadgeStatus = computed(() => {
  if (portalResult.value?.deliverySummary?.isPartial && !portalResult.value?.deliverySummary?.allDeliveredAndReceived) {
    return 'Pengiriman Bertahap';
  }
  const st = portalResult.value?.shipment?.status;
  if (st === 'Dikirim') return 'Sedang Dikirim';
  if (st === 'Tiba di Lokasi') return 'Tiba di Lokasi';
  if (st === 'Diterima') return 'Selesai';
  return st || 'Sedang Dikirim';
});

const trackingStages = computed(() => {
  const res = portalResult.value;
  if (!res?.order) return [];
  const invoiceSent = Boolean(res.invoiceSent);
  const isPaid = Boolean(res.invoice?.isPaid || res.order.status === 'Lunas');
  const shipStatus = res.shipment?.status || '';
  const isDone =
    res.order.status === 'Selesai'
    || res.order.status === 'Terkirim'
    || shipStatus === 'Tiba di Lokasi'
    || shipStatus === 'Diterima';
  const stepFourDetail = shipStatus === 'Tiba di Lokasi'
    ? 'Tiba di Lokasi'
    : isDone
      ? 'Selesai'
      : shipStatus === 'Dikirim'
        ? 'Sedang Dikirim'
        : isPaid
          ? 'Diproses SPJ & Kirim'
          : 'Menunggu Lunas';

  return [
    { label: '1. Pesanan', detail: res.order.status || 'Tercatat', done: true, current: false },
    { label: '2. Invoice Finance', detail: invoiceSent ? 'Sudah Dikirim' : 'Menunggu Finance', done: invoiceSent, current: !invoiceSent },
    { label: '3. Pembayaran', detail: isPaid ? 'Lunas' : invoiceSent ? (portalManualPayment.value ? portalProofLabel.value : 'Menunggu Bayar VA/QRIS') : 'Belum Aktif', done: isPaid, current: invoiceSent && !isPaid },
    { label: '4. SPJ & Kirim', detail: stepFourDetail, done: isDone, current: isPaid && !isDone },
  ];
});

let unsubscribeShipmentRealtime = null;

async function refreshTrackedOrderSilently() {
  const code = portalResult.value?.order?.orderNumber;
  if (!code || searchingOrder.value) return;
  try {
    const fresh = await paymentWorkflow.publicLookupOrder(code);
    if (fresh?.order?.orderNumber === code) {
      portalResult.value = fresh;
    }
  } catch {
    // retain last known state during background poll
  }
}

useLiveRefresh(refreshTrackedOrderSilently, {
  intervalMs: 5000,
  immediate: false,
  enabled: () =>
    activeTab.value === 'tracking'
    && Boolean(portalResult.value?.order?.orderNumber)
    && portalResult.value?.shipment?.status !== 'Diterima',
});

const activeReceiptShipmentId = ref(null);

const openConfirmReceiptModal = (targetBatch = null) => {
  receiptError.value = '';
  activeReceiptShipmentId.value = targetBatch?.id || portalResult.value?.shipment?.id || null;
  clearReceiptPhotoSelection();
  confirmModalOpen.value = true;
};

const submitReceiptConfirmation = async () => {
  const orderNumber = portalResult.value?.order?.orderNumber;
  const recipientName = receiptForm.recipientName.trim();
  if (!orderNumber || !recipientName || receiptSubmitting.value) return;
  if (!receiptPhotoFile.value) {
    receiptError.value = 'Unggah bukti foto penerimaan barang terlebih dahulu.';
    return;
  }

  receiptSubmitting.value = true;
  receiptError.value = '';
  try {
    const res = await paymentWorkflow.publicConfirmReceipt(orderNumber, {
      recipientName,
      receiptPhoto: receiptPhotoFile.value,
      shipmentId: activeReceiptShipmentId.value,
    });
    portalResult.value = res.data;
    clearReceiptPhotoSelection();
    confirmModalOpen.value = false;
    toast.success(res.message || 'Konfirmasi penerimaan barang berhasil disimpan.');
  } catch (error) {
    const msg = orderError(error) || 'Gagal menyimpan konfirmasi penerimaan barang.';
    receiptError.value = msg;
    toast.error(msg);
  } finally {
    receiptSubmitting.value = false;
  }
};

// ==========================================
// LIFECYCLE HOOK
// ==========================================
const handlePageShow = (event) => {
  if (event?.persisted) {
    portalResult.value = null;
    if (trackingInput.value) {
      void handleSearchResi();
    }
  }
};

onMounted(() => {
  if (typeof window !== 'undefined') {
    window.addEventListener('pageshow', handlePageShow);
  }
  // Query param sync (capture private ?token= once into sessionStorage, then scrub URL via syncPortalUrl)
  const qTab = route.query.tab;
  const qOrder = route.query.order || route.query.resi;
  const qToken = route.query.token || route.query.access_token;
  if (qOrder && qToken) {
    paymentWorkflow.savePortalAccessToken(String(qOrder), String(qToken));
  }
  if (qTab === 'payment' || qTab === 'pembayaran') {
    activeTab.value = 'tracking';
    if (qOrder) {
      trackingInput.value = String(qOrder);
      handleSearchResi();
    }
  } else if (qTab === 'tracking' || qTab === 'lacak' || qOrder) {
    activeTab.value = 'tracking';
    if (qOrder) {
      trackingInput.value = String(qOrder);
      handleSearchResi();
    }
  } else if (qTab === 'request' || qTab === 'pesanan' || qTab === 'order') {
    activeTab.value = 'request';
  } else {
    // Default tab saat membuka portal: Profil Perusahaan
    activeTab.value = 'profile';
  }

  // Prepopulate client data in request form from authoritative server endpoint
  onClientSelect();
  void loadPublicCustomers();
  unsubscribeShipmentRealtime = onRealtimeShipmentUpdate((payload) => {
    if (
      portalResult.value?.order?.orderNumber
      && (!payload?.orderNumber || payload.orderNumber === portalResult.value.order.orderNumber)
    ) {
      void refreshTrackedOrderSilently();
    }
  });
});

onBeforeUnmount(() => {
  if (typeof window !== 'undefined') {
    window.removeEventListener('pageshow', handlePageShow);
  }
  clearTimeout(catalogDebounceTimer);
  clearTimeout(copyOrderTimer);
  clearPortalProofSelection();
  clearReceiptPhotoSelection();
  if (unsubscribeShipmentRealtime) unsubscribeShipmentRealtime();
});
</script>

<style scoped>
.company-portal-header { background: color-mix(in srgb, var(--color-white) 96%, transparent); border-bottom: 1px solid var(--color-slate-200); backdrop-filter: blur(12px); }
.company-portal-header-inner { width: min(1200px, 100% - 64px); min-height: 88px; margin-inline: auto; display: flex; align-items: center; justify-content: space-between; gap: 24px; }
.company-portal-brand { text-align: left; cursor: pointer; flex-shrink: 0; }
.company-portal-nav { display: flex; align-self: stretch; align-items: stretch; gap: 26px; }
.company-portal-nav button { display: inline-flex; position: relative; align-items: center; justify-content: center; gap: 7px; color: var(--color-slate-600); font-size: 13px; font-weight: 500; cursor: pointer; }
.company-portal-nav button > svg { display: none; }
.company-portal-nav button::after { position: absolute; content: ''; height: 2px; bottom: 20px; inset-inline: 0; background: transparent; }
.company-portal-nav button:hover, .company-portal-nav button.is-active { color: var(--color-alpharo-700); }
.company-portal-nav button.is-active::after { background: var(--color-alpharo-600); }
.company-staff-login { display: inline-flex; justify-content: center; align-items: center; gap: 6px; font-size: 13px; font-weight: 600; color: #fff; border: 1px solid var(--color-alpharo-600); background: var(--color-alpharo-600); box-shadow: 0 1px 2px #1e3a8a14; border-radius: 8px; min-height: 38px; padding: 8px 14px; transition: background-color .15s, border-color .15s, color .15s; }
.company-staff-login:hover { background: var(--color-alpharo-700); border-color: var(--color-alpharo-700); }
.company-staff-login:focus-visible { outline: 2px solid var(--color-alpharo-600); outline-offset: 2px; }
.company-staff-logout { color: var(--color-slate-700); border-color: var(--color-slate-300); background: #fff; box-shadow: none; }
.company-staff-logout:hover { background: var(--color-slate-50); border-color: var(--color-slate-400); color: var(--color-slate-900); }
@media (max-width: 1100px) {
  .company-portal-header-inner { gap: 18px; }
  .company-portal-nav { gap: 16px; }

}
@media (max-width: 900px) {
  .company-portal-header-inner { display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: 0 12px; padding-top: 14px; }
  .company-portal-nav { grid-column: 1 / -1; grid-row: 2; justify-content: space-between; gap: 12px; min-height: 55px; }

  .company-portal-nav button::after { bottom: 0; }
  .company-staff-login { grid-column: 2; grid-row: 1; }
}
@media (max-width: 767px) {
  .company-portal-header-inner { width: calc(100% - 40px); }
  .company-portal-brand :deep(.w-10) { width: 32px; height: 32px; }


  .company-staff-login { font-size: 12px; padding: 6px 8px; }
  .company-portal-nav { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 8px; min-height: 52px; }
  .company-portal-nav button { padding-block: 4px; font-size: 12px; line-height: 1.35; }
  .company-portal-brand { min-width: 0; }

}
@media (max-width: 359px) {
  .company-portal-header-inner { width: calc(100% - 32px); }
  .company-staff-login { gap: 4px; padding-inline: 7px; }
  .company-portal-nav { gap: 7px; }

}
</style>
