<template>
  <AppLayout>
    <template #header>
      <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
          <h1 class="text-2xl font-semibold text-slate-900 tracking-tight">Data Supplier</h1>
          <p class="text-sm text-slate-500 mt-1">
            Database rekanan pemasok barang, rekening pembayaran, dan legalitas NPWP.
          </p>
        </div>

        <div class="flex items-center flex-wrap gap-2">
          <button
            type="button"
            class="ui-btn ui-btn-tonal"
            :aria-expanded="showProbisInfo"
            title="Klik untuk melihat peran Supplier pada Alur PROBIS TO-BE"
            @click="showProbisInfo = !showProbisInfo"
          >
            <Info class="w-4 h-4" />
            <span>Alur PROBIS TO-BE</span>
          </button>

          <button
            type="button"
            class="ui-btn ui-btn-primary"
            @click="openAddModal"
          >
            <Plus class="w-4 h-4" />
            <span>Tambah Supplier</span>
          </button>
        </div>
      </div>
    </template>

    <div v-if="supplierLoadError" role="alert" class="mb-4 rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">
      <p>Data supplier belum dapat dimuat dari server. Periksa koneksi sebelum menggunakan data ini.</p>
      <button type="button" class="mt-2 underline font-semibold" @click="loadSuppliers">Muat ulang supplier</button>
    </div>

    <!-- PROBIS TO-BE CONTEXT BANNER -->
    <div
      v-if="showProbisInfo"
      class="bg-alpharo-50/80 border border-alpharo-200 rounded-xl p-4 mb-5 text-[13px] text-slate-700"
    >
      <div class="flex items-start justify-between gap-3">
        <div class="flex items-start gap-2.5">
          <Info class="w-5 h-5 text-alpharo-600 shrink-0 mt-0.5" />
          <div class="space-y-1">
            <h2 class="font-semibold text-alpharo-900 text-sm">Peran Finance & Supplier dalam Alur Bisnis TO-BE (CV Alpharo Artha Jaya)</h2>
            <p class="leading-relaxed text-slate-600 text-[13px]">
              Berdasarkan alur proses bisnis TO-BE:
            </p>
            <ul class="list-disc list-inside space-y-0.5 text-slate-600 text-xs pl-1">
              <li><strong>Tahap 4 (Pengadaan Barang):</strong> Jika stok di gudang tidak tersedia, Warehouse mengajukan kebutuhan pengadaan ke Finance. Finance bertugas memesan barang ke supplier sesuai database ini.</li>
              <li><strong>Tahap 5 (Pemeriksaan Fisik Gudang):</strong> Warehouse memeriksa barang yang dikirim supplier. Apabila terdapat ketidaksesuaian/cacat fisik, divisi Finance yang menindaklanjuti ketidaksesuaian kepada supplier untuk penggantian/pemenuhan ulang.</li>
              <li><strong>Faktur & Pembayaran:</strong> Finance melakukan verifikasi faktur pembelian, jatuh tempo, serta penyelesaian pembayaran supplier.</li>
            </ul>
          </div>
        </div>
        <button
          type="button"
          aria-label="Tutup informasi alur PROBIS"
          class="ui-icon-btn ui-btn-ghost shrink-0"
          @click="showProbisInfo = false"
        >
          <X class="w-4 h-4" />
        </button>
      </div>
    </div>

    <!-- PENCARIAN CARD -->
    <div class="ui-panel bg-white rounded-xl border border-slate-200 mb-5 overflow-hidden">
      <div class="p-4 sm:p-5">
        <label for="finance-supplier-search" class="block text-[13px] font-medium text-slate-700 mb-2">Pencarian</label>
        <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-2.5">
          <div class="relative flex-1">
            <input
              id="finance-supplier-search"
              v-model="searchQuery"
              type="text"
              placeholder="Cari ID / nama / alamat / kontak / no HP / email / NPWP"
              class="w-full pl-3.5 pr-12 py-2 text-[13px] rounded-lg border border-slate-300 bg-white placeholder:text-slate-500 focus:outline-hidden focus:ring-2 focus:ring-alpharo-600/20 focus:border-alpharo-600 transition-all text-slate-800"
              @keydown.enter.prevent="handleSearch"
            />
            <button
              v-if="searchQuery"
              type="button"
              aria-label="Hapus pencarian"
              class="ui-icon-btn ui-btn-ghost absolute right-0.5 top-1/2 -translate-y-1/2"
              title="Hapus pencarian"
              @click="clearSearch"
            >
              <X class="w-4 h-4" />
            </button>
          </div>

          <div class="flex items-center gap-2">
            <button
              type="button"
              class="ui-btn ui-btn-tonal"
              @click="handleSearch"
            >
              <Search class="w-4 h-4" />
              <span>Cari</span>
            </button>

            <button
              type="button"
              class="ui-btn ui-btn-secondary"
              @click="handleReset"
            >
              <RotateCcw class="w-4 h-4" />
              <span>Reset</span>
            </button>

            <button
              type="button"
              class="ui-btn ui-btn-secondary"
              @click="exportToExcel"
            >
              <FileSpreadsheet class="w-4 h-4 text-green-600" aria-hidden="true" />
              <span>Excel</span>
            </button>
          </div>
        </div>
      </div>
    </div>

    <!-- DATA TABLE CONTAINER -->
    <div class="ui-panel bg-white rounded-xl border border-slate-200 overflow-hidden">
      <div class="overflow-x-auto">
        <table class="ui-table-wide ui-table w-full text-left text-[13px] border-collapse">
          <thead>
            <tr class="bg-slate-50 border-b border-slate-200 text-slate-600 font-semibold text-xs select-none">
              <th v-for="column in supplierColumns" :key="column.label" scope="col"
                :aria-sort="column.key === sortCol ? (sortDir === 'asc' ? 'ascending' : 'descending') : undefined"
                class="px-4 whitespace-nowrap" :class="column.label === 'Aksi' ? 'text-center' : 'text-left'">
                <button v-if="column.key" type="button" class="ui-btn ui-btn-ghost ui-btn-sm"
                  @click="sortByCol(column.key)">
                  {{ column.label }}
                  <component :is="column.key !== sortCol ? ArrowUpDown : sortDir === 'asc' ? ArrowUp : ArrowDown"
                    class="size-3.5" aria-hidden="true" />
                </button>
                <span v-else>{{ column.label }}</span>
              </th>
            </tr>
          </thead>

          <tbody class="divide-y divide-slate-100">
            <tr
              v-for="sup in paginatedSuppliers"
              :key="sup.id || sup.code"
              class="hover:bg-slate-50/70 transition-colors"
            >
              <td class="py-3.5 px-4 font-semibold text-alpharo-700 font-mono whitespace-nowrap">
                {{ sup.code || `SUP${String(sup.id).padStart(5, '0')}` }}
              </td>

              <td class="py-3.5 px-4 font-medium text-slate-900 whitespace-nowrap">
                <div class="flex items-center gap-2">
                  <span>{{ sup.name }}</span>
                  <span
                    v-if="sup.status === 'Nonaktif'"
                    class="px-1.5 py-0.5 bg-slate-100 text-slate-600 rounded-md text-xs font-semibold"
                  >
                    Nonaktif
                  </span>
                </div>
              </td>

              <td class="py-3.5 px-4 text-slate-600 max-w-xs md:max-w-sm truncate text-[13px] leading-relaxed" :title="sup.address">
                {{ sup.address || '-' }}
              </td>

              <td class="py-3.5 px-4 text-slate-700 whitespace-nowrap">
                {{ sup.contactPerson || sup.contact_person || '-' }}
              </td>

              <td class="py-3.5 px-4 text-slate-700 font-mono whitespace-nowrap">
                {{ sup.phone || '-' }}
              </td>

              <td class="py-3.5 px-4 text-slate-600 whitespace-nowrap">
                {{ sup.email || '-' }}
              </td>

              <td class="py-3.5 px-4 text-slate-700 font-mono whitespace-nowrap">
                {{ sup.npwp || '-' }}
              </td>

              <td class="py-3.5 px-4 text-center whitespace-nowrap">
                <div class="flex items-center justify-center gap-1.5">
                  <button
                    type="button"
                    class="ui-icon-btn ui-btn-ghost"
                    title="Lihat Detail Supplier"
                    :aria-label="`Lihat detail supplier ${sup.name}`"
                    @click="openDetailModal(sup)"
                  >
                    <Eye class="w-4 h-4" />
                  </button>

                  <button
                    type="button"
                    class="ui-icon-btn ui-btn-ghost"
                    title="Edit Data Supplier"
                    :aria-label="`Edit supplier ${sup.name}`"
                    @click="openEditModal(sup)"
                  >
                    <Edit3 class="w-4 h-4" />
                  </button>

                  <button
                    type="button"
                    class="ui-icon-btn ui-btn-danger-ghost"
                    title="Hapus Supplier"
                    :aria-label="`Hapus supplier ${sup.name}`"
                    @click="confirmDelete(sup)"
                  >
                    <Trash2 class="w-4 h-4" />
                  </button>
                </div>
              </td>
            </tr>

            <tr v-if="filteredSuppliers.length === 0">
              <td colspan="8" class="py-12 text-center text-slate-500 font-medium text-[13px]"><div class="ui-empty-state">
                Tidak ada data
              </div></td>
            </tr>
          </tbody>
        </table>
      </div>

      <!-- PAGINATION FOOTER -->
      <div class="p-4 bg-white border-t border-slate-200 flex flex-col sm:flex-row items-center justify-between gap-3 text-xs text-slate-600 select-none">
        <div>
          <span>
            Menampilkan
            <strong class="font-semibold text-slate-800">{{ totalItems > 0 ? startItemIndex : 0 }}</strong>
            -
            <strong class="font-semibold text-slate-800">{{ endItemIndex }}</strong>
            dari
            <strong class="font-semibold text-slate-800">{{ totalItems }}</strong>
            data
          </span>
        </div>

        <div class="flex items-center gap-1.5 flex-wrap">
          <button
            type="button"
            :disabled="currentPage === 1 || totalPages === 0"
            class="ui-btn ui-btn-secondary ui-btn-sm"
            @click="currentPage = 1"
          >
            Pertama
          </button>

          <button
            type="button"
            :disabled="currentPage === 1 || totalPages === 0"
            class="ui-btn ui-btn-secondary ui-btn-sm"
            @click="currentPage--"
          >
            Sebelumnya
          </button>

          <button
            v-for="page in displayedPages"
            :key="page"
            :aria-current="currentPage === page ? 'page' : undefined"
            type="button"
            :class="[
              'ui-btn ui-btn-sm',
              currentPage === page ? 'ui-btn-primary' : 'ui-btn-secondary'
            ]"
            @click="currentPage = page"
          >
            {{ page }}
          </button>

          <button
            type="button"
            :disabled="currentPage >= totalPages || totalPages === 0"
            class="ui-btn ui-btn-secondary ui-btn-sm"
            @click="currentPage++"
          >
            Berikutnya
          </button>

          <div class="relative ml-1">
            <select
              v-model="perPage"
              aria-label="Jumlah data per halaman"
              class="px-2.5 py-1.5 pr-6 text-[13px] rounded-lg border border-slate-300 bg-white text-slate-700 focus:outline-hidden focus:ring-2 focus:ring-alpharo-600/20 cursor-pointer"
              @change="handlePerPageChange"
            >
              <option :value="10">10 data</option>
              <option :value="25">25 data</option>
              <option :value="50">50 data</option>
              <option :value="100">100 data</option>
            </select>
          </div>
        </div>
      </div>
    </div>

    <!-- MODAL TAMBAH & EDIT SUPPLIER -->
    <Modal
      v-model="supplierModalOpen"
      :title="isEditing ? 'Edit Data Supplier' : 'Tambah Supplier Baru'"
      :subtitle="isEditing ? 'Perbarui informasi profil dan legalitas supplier' : 'Lengkapi data rekanan pengadaan barang CV Alpharo'"
      size="2xl"
    >
      <form class="space-y-4" @submit.prevent="saveSupplier">
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
          <div>
            <label class="block text-[13px] font-medium text-slate-700 mb-1" for="supplier-code">
              ID / Kode Supplier <span class="text-rose-600">*</span>
            </label>
            <input id="supplier-code"
              v-model="supplierForm.code"
              type="text"
              placeholder="Contoh: SUP00001"
              required
              class="w-full px-3 py-2 text-[13px] border border-slate-300 rounded-lg focus:outline-hidden focus:ring-2 focus:ring-alpharo-600/20 focus:border-alpharo-600 font-mono bg-slate-50"
            />
          </div>

          <div>
            <label class="block text-[13px] font-medium text-slate-700 mb-1" for="supplier-status">Status Keaktifan</label>
            <select id="supplier-status"
              v-model="supplierForm.status"
              class="w-full px-3 py-2 text-[13px] border border-slate-300 rounded-lg focus:outline-hidden focus:ring-2 focus:ring-alpharo-600/20 focus:border-alpharo-600 bg-white cursor-pointer"
            >
              <option value="Aktif">Aktif</option>
              <option value="Nonaktif">Nonaktif</option>
            </select>
          </div>

          <div class="sm:col-span-2">
            <label class="block text-[13px] font-medium text-slate-700 mb-1" for="supplier-name">
              Nama Supplier / Perusahaan <span class="text-rose-600">*</span>
            </label>
            <input id="supplier-name"
              v-model="supplierForm.name"
              type="text"
              placeholder="Contoh: PT Synnex Metrodata Indonesia"
              required
              class="w-full px-3 py-2 text-[13px] border border-slate-300 rounded-lg focus:outline-hidden focus:ring-2 focus:ring-alpharo-600/20 focus:border-alpharo-600"
            />
          </div>

          <div>
            <label class="block text-[13px] font-medium text-slate-700 mb-1" for="supplier-contactPerson">PIC / Kontak</label>
            <input id="supplier-contactPerson"
              v-model="supplierForm.contactPerson"
              type="text"
              placeholder="Contoh: Hendra Gunawan (Sales)"
              class="w-full px-3 py-2 text-[13px] border border-slate-300 rounded-lg focus:outline-hidden focus:ring-2 focus:ring-alpharo-600/20 focus:border-alpharo-600"
            />
          </div>

          <div>
            <label class="block text-[13px] font-medium text-slate-700 mb-1" for="supplier-phone">No HP / Telepon / WhatsApp</label>
            <input id="supplier-phone"
              v-model="supplierForm.phone"
              type="text"
              placeholder="Contoh: 021-29345800 / 081298765432"
              class="w-full px-3 py-2 text-[13px] border border-slate-300 rounded-lg focus:outline-hidden focus:ring-2 focus:ring-alpharo-600/20 focus:border-alpharo-600 font-mono"
            />
          </div>

          <div>
            <label class="block text-[13px] font-medium text-slate-700 mb-1" for="supplier-email">Email</label>
            <input id="supplier-email"
              v-model="supplierForm.email"
              type="email"
              placeholder="Contoh: sales@synnexmetrodata.com"
              class="w-full px-3 py-2 text-[13px] border border-slate-300 rounded-lg focus:outline-hidden focus:ring-2 focus:ring-alpharo-600/20 focus:border-alpharo-600"
            />
          </div>

          <div>
            <label class="block text-[13px] font-medium text-slate-700 mb-1" for="supplier-npwp">NPWP Supplier</label>
            <input id="supplier-npwp"
              v-model="supplierForm.npwp"
              type="text"
              placeholder="Contoh: 01.345.678.9-031.000"
              class="w-full px-3 py-2 text-[13px] border border-slate-300 rounded-lg focus:outline-hidden focus:ring-2 focus:ring-alpharo-600/20 focus:border-alpharo-600 font-mono"
            />
          </div>

          <div>
            <label class="block text-[13px] font-medium text-slate-700 mb-1" for="supplier-bankName">Nama Bank</label>
            <input id="supplier-bankName"
              v-model="supplierForm.bankName"
              type="text"
              placeholder="Contoh: BCA / Mandiri / BNI"
              class="w-full px-3 py-2 text-[13px] border border-slate-300 rounded-lg focus:outline-hidden focus:ring-2 focus:ring-alpharo-600/20 focus:border-alpharo-600"
            />
          </div>

          <div>
            <label class="block text-[13px] font-medium text-slate-700 mb-1" for="supplier-bankAccountNumber">Nomor Rekening</label>
            <input id="supplier-bankAccountNumber"
              v-model="supplierForm.bankAccountNumber"
              type="text"
              placeholder="Contoh: 5001239841"
              class="w-full px-3 py-2 text-[13px] border border-slate-300 rounded-lg focus:outline-hidden focus:ring-2 focus:ring-alpharo-600/20 focus:border-alpharo-600 font-mono"
            />
          </div>

          <div class="sm:col-span-2">
            <label class="block text-[13px] font-medium text-slate-700 mb-1" for="supplier-bankAccountName">Atas Nama Rekening</label>
            <input id="supplier-bankAccountName"
              v-model="supplierForm.bankAccountName"
              type="text"
              placeholder="Contoh: PT Synnex Metrodata Indonesia"
              class="w-full px-3 py-2 text-[13px] border border-slate-300 rounded-lg focus:outline-hidden focus:ring-2 focus:ring-alpharo-600/20 focus:border-alpharo-600"
            />
          </div>

          <div class="sm:col-span-2">
            <label class="block text-[13px] font-medium text-slate-700 mb-1" for="supplier-address">Alamat Kantor / Gudang</label>
            <textarea id="supplier-address"
              v-model="supplierForm.address"
              rows="2"
              placeholder="Alamat lengkap supplier..."
              class="w-full px-3 py-2 text-[13px] border border-slate-300 rounded-lg focus:outline-hidden focus:ring-2 focus:ring-alpharo-600/20 focus:border-alpharo-600"
            ></textarea>
          </div>

          <div class="sm:col-span-2">
            <label class="block text-[13px] font-medium text-slate-700 mb-1" for="supplier-notes">Catatan / Spesialisasi Pengadaan</label>
            <textarea id="supplier-notes"
              v-model="supplierForm.notes"
              rows="2"
              placeholder="Catatan barang/layanan, kontak darurat, atau ketentuan retur barang..."
              class="w-full px-3 py-2 text-[13px] border border-slate-300 rounded-lg focus:outline-hidden focus:ring-2 focus:ring-alpharo-600/20 focus:border-alpharo-600"
            ></textarea>
          </div>
        </div>

        <div class="flex items-center justify-end gap-2 pt-3 border-t border-slate-200">
          <button
            type="button"
            class="ui-btn ui-btn-secondary"
            @click="supplierModalOpen = false"
          >
            Batal
          </button>
          <button
            type="submit"
            :disabled="supplierSaving"
            class="ui-btn ui-btn-primary"
          >
            {{ isEditing ? 'Simpan Perubahan' : 'Simpan Supplier' }}
          </button>
        </div>
      </form>
    </Modal>

    <!-- MODAL DETAIL SUPPLIER -->
    <Modal
      v-model="detailModalOpen"
      title="Detail Profil Supplier"
      subtitle="Informasi lengkap data rekanan pengadaan barang CV Alpharo"
      max-width="2xl"
    >
      <div v-if="selectedSupplier" class="space-y-4">
        <div class="pb-4 border-b border-slate-200 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
          <div>
            <div class="flex items-center gap-2">
              <span class="px-2 py-0.5 bg-slate-50 text-slate-700 border border-slate-200 font-mono font-semibold rounded-md text-xs">
                {{ selectedSupplier.code || `SUP${String(selectedSupplier.id).padStart(5, '0')}` }}
              </span>
              <span
                :class="[
                  selectedSupplier.status === 'Nonaktif' ? 'bg-slate-50 text-slate-600 border border-slate-200' : 'bg-white text-green-700 border border-slate-200',
                  'px-2 py-0.5 rounded-md text-xs font-semibold inline-flex items-center gap-1.5'
                ]"
              >
                <span class="w-1.5 h-1.5 rounded-full" :class="selectedSupplier.status === 'Nonaktif' ? 'bg-slate-400' : 'bg-green-600'"></span>
                {{ selectedSupplier.status || 'Aktif' }}
              </span>
            </div>
            <h2 class="text-base font-semibold text-slate-900 mt-1.5">{{ selectedSupplier.name }}</h2>
          </div>

          <button
            type="button"
            class="ui-btn ui-btn-primary ui-btn-sm"
            @click="goToPurchaseCreate(selectedSupplier)"
          >
            <ShoppingBag class="w-3.5 h-3.5" />
            <span>Buat PO Pembelian</span>
          </button>
        </div>

        <dl class="grid grid-cols-1 sm:grid-cols-2 gap-x-6 gap-y-3 text-[13px]">
          <div>
            <dt class="text-slate-500 text-xs font-medium">PIC / Kontak</dt>
            <dd class="font-semibold text-slate-800 text-sm mt-0.5">
              {{ selectedSupplier.contactPerson || selectedSupplier.contact_person || '-' }}
            </dd>
          </div>

          <div>
            <dt class="text-slate-500 text-xs font-medium">Nomor HP / Telepon</dt>
            <dd class="font-semibold text-slate-800 text-sm mt-0.5 font-mono">
              {{ selectedSupplier.phone || '-' }}
            </dd>
          </div>

          <div>
            <dt class="text-slate-500 text-xs font-medium">Email Resmi</dt>
            <dd class="font-semibold text-slate-800 mt-0.5">
              {{ selectedSupplier.email || '-' }}
            </dd>
          </div>

          <div>
            <dt class="text-slate-500 text-xs font-medium">NPWP Supplier</dt>
            <dd class="font-semibold text-slate-800 mt-0.5 font-mono">
              {{ selectedSupplier.npwp || '-' }}
            </dd>
          </div>

          <div class="sm:col-span-2 pt-3 border-t border-slate-200">
            <dt class="text-slate-700 text-xs font-semibold mb-1.5">Informasi Pembayaran Bank (Finance)</dt>
            <dd class="grid grid-cols-1 sm:grid-cols-3 gap-3">
              <div>
                <span class="text-slate-500 text-xs block">Bank:</span>
                <span class="font-semibold text-slate-800">{{ selectedSupplier.bankName || selectedSupplier.bank_name || '-' }}</span>
              </div>
              <div>
                <span class="text-slate-500 text-xs block">No Rekening:</span>
                <span class="font-mono font-semibold text-slate-800">{{ selectedSupplier.bankAccountNumber || selectedSupplier.bank_account_number || '-' }}</span>
              </div>
              <div>
                <span class="text-slate-500 text-xs block">Atas Nama:</span>
                <span class="font-semibold text-slate-800">{{ selectedSupplier.bankAccountName || selectedSupplier.bank_account_name || selectedSupplier.name }}</span>
              </div>
            </dd>
          </div>

          <div class="sm:col-span-2 pt-3 border-t border-slate-200">
            <dt class="text-slate-500 text-xs font-medium">Alamat Kantor / Gudang</dt>
            <dd class="text-slate-700 leading-relaxed mt-0.5">
              {{ selectedSupplier.address || '-' }}
            </dd>
          </div>

          <div v-if="selectedSupplier.notes" class="sm:col-span-2 pt-3 border-t border-slate-200">
            <dt class="text-slate-500 text-xs font-medium">Catatan / Spesialisasi Pengadaan</dt>
            <dd class="text-slate-700 leading-relaxed mt-0.5">
              {{ selectedSupplier.notes }}
            </dd>
          </div>
        </dl>

        <div class="flex items-center justify-between pt-3 border-t border-slate-200">
          <div class="flex items-center gap-2">
            <a
              v-if="selectedSupplier.email"
              :href="`mailto:${selectedSupplier.email}`"
              class="ui-btn ui-btn-secondary ui-btn-sm"
            >
              <span>Kirim Email</span>
            </a>
          </div>

          <div class="flex items-center gap-2">
            <button
              type="button"
              class="ui-btn ui-btn-tonal ui-btn-sm"
              @click="openEditFromDetail"
            >
              Edit Data
            </button>
            <button
              type="button"
              class="ui-btn ui-btn-secondary ui-btn-sm"
              @click="detailModalOpen = false"
            >
              Tutup
            </button>
          </div>
        </div>
      </div>
    </Modal>

    <!-- MODAL CONFIRM DELETE -->
    <Modal
      v-model="deleteModalOpen"
      title="Konfirmasi Hapus Supplier"
      size="md"
    >
      <div v-if="deletingSupplier" class="space-y-3">
        <p class="text-[13px] text-slate-600 leading-relaxed">
          Apakah Anda yakin ingin menghapus data supplier
          <strong class="text-slate-900">{{ deletingSupplier.name }}</strong> ({{ deletingSupplier.code }})?
        </p>
        <p class="text-[13px] text-amber-800 bg-amber-50 p-2.5 rounded-lg border border-amber-200">
          Data supplier yang sudah memiliki histori transaksi pembelian (PO) disarankan untuk dinonaktifkan daripada dihapus permanen.
        </p>
        <div class="flex justify-end gap-2 pt-2 border-t border-slate-200">
          <button
            type="button"
            class="ui-btn ui-btn-secondary"
            @click="deleteModalOpen = false"
          >
            Batal
          </button>
          <button
            type="button"
            class="ui-btn ui-btn-danger"
            @click="executeDelete"
          >
            Hapus Supplier
          </button>
        </div>
      </div>
    </Modal>
  </AppLayout>
</template>

<script setup>
import { ref, computed, onMounted } from 'vue';
import { useRouter } from '../../navigation';
import AppLayout from '../../components/layout/AppLayout.vue';
import Modal from '../../components/common/Modal.vue';
import { store } from '../../stores/mockData';
import { useToast } from '../../services/toast';
import api from '../../services/api';
import { orderError } from '../../services/orderWorkflow';
import writeXlsxFile from 'write-excel-file/browser';
import {
  ArrowDown,
  ArrowUp,
  ArrowUpDown,
  Plus,
  Search,
  RotateCcw,
  FileSpreadsheet,
  Edit3,
  Trash2,
  Eye,
  ShoppingBag,
  Info,
  X,
} from 'lucide-vue-next';

const router = useRouter();
const toast = useToast();

// State
const isLoading = ref(false);
const showProbisInfo = ref(false);
const suppliersList = ref([]);

// Search Query (Matching placeholder: Cari ID / nama / alamat / kontak / no HP / email / NPWP)
const searchQuery = ref('');
const appliedSearch = ref('');

// Sorting: default sorted by code ascending
const supplierColumns = [
  { key: 'code', label: 'ID' }, { key: 'name', label: 'Nama Supplier' },
  { label: 'Alamat' }, { key: 'contactPerson', label: 'PIC / Kontak' },
  { key: 'phone', label: 'No HP' }, { key: 'email', label: 'Email' },
  { key: 'npwp', label: 'NPWP' }, { label: 'Aksi' },
];
const sortCol = ref('code');
const sortDir = ref('asc');

// Pagination: matching screenshot default 10 per page
const currentPage = ref(1);
const perPage = ref(10);

// Modals State
const supplierModalOpen = ref(false);
const detailModalOpen = ref(false);
const deleteModalOpen = ref(false);
const isEditing = ref(false);
const selectedSupplier = ref(null);
const deletingSupplier = ref(null);

// Form State
const supplierForm = ref({
  id: null,
  code: '',
  name: '',
  contactPerson: '',
  phone: '',
  email: '',
  address: '',
  npwp: '',
  bankName: '',
  bankAccountNumber: '',
  bankAccountName: '',
  status: 'Aktif',
  notes: '',
});

// Helper: load suppliers from API or store
const supplierLoadError = ref(false);
const loadSuppliers = async () => {
  isLoading.value = true;
  try {
    const res = await api.get('/suppliers?per_page=all');
    if (res.data?.success && Array.isArray(res.data.data)) {
      suppliersList.value = res.data.data.map((s) => ({
        id: s.id,
        code: s.code,
        name: s.name,
        contactPerson: s.contact_person || s.contactPerson || '',
        phone: s.phone || '',
        email: s.email || '',
        address: s.address || '',
        npwp: s.npwp || '',
        bankName: s.bank_name || s.bankName || '',
        bankAccountNumber: s.bank_account_number || s.bankAccountNumber || '',
        bankAccountName: s.bank_account_name || s.bankAccountName || s.name,
        status: s.is_active === false ? 'Nonaktif' : (s.status || 'Aktif'),
        notes: s.notes || '',
      }));
      // Sync to store
      store.suppliers = [...suppliersList.value];
      supplierLoadError.value = false;
    } else {
      throw new Error('API returned empty supplier list');
    }
  } catch (err) {
    supplierLoadError.value = true;
    suppliersList.value = [];
  } finally {
    isLoading.value = false;
  }
};

// Filtered suppliers based on search query across ID, nama, alamat, kontak, no HP, email, NPWP
const filteredSuppliers = computed(() => {
  let list = [...suppliersList.value];
  const query = (appliedSearch.value || '').trim().toLowerCase();

  if (query) {
    list = list.filter((s) => {
      const code = (s.code || '').toLowerCase();
      const name = (s.name || '').toLowerCase();
      const address = (s.address || '').toLowerCase();
      const contact = (s.contactPerson || s.contact_person || '').toLowerCase();
      const phone = (s.phone || '').toLowerCase();
      const email = (s.email || '').toLowerCase();
      const npwp = (s.npwp || '').toLowerCase();

      return (
        code.includes(query) ||
        name.includes(query) ||
        address.includes(query) ||
        contact.includes(query) ||
        phone.includes(query) ||
        email.includes(query) ||
        npwp.includes(query)
      );
    });
  }

  // Sorting
  list.sort((a, b) => {
    let aVal = a[sortCol.value] ?? '';
    let bVal = b[sortCol.value] ?? '';

    if (sortCol.value === 'contactPerson') {
      aVal = a.contactPerson || a.contact_person || '';
      bVal = b.contactPerson || b.contact_person || '';
    }

    if (typeof aVal === 'string') {
      const comp = aVal.localeCompare(bVal, undefined, { numeric: true, sensitivity: 'base' });
      return sortDir.value === 'asc' ? comp : -comp;
    }

    if (aVal < bVal) return sortDir.value === 'asc' ? -1 : 1;
    if (aVal > bVal) return sortDir.value === 'asc' ? 1 : -1;
    return 0;
  });

  return list;
});

// Pagination calculations
const totalItems = computed(() => filteredSuppliers.value.length);
const totalPages = computed(() => Math.ceil(totalItems.value / perPage.value) || 1);
const startItemIndex = computed(() => (currentPage.value - 1) * perPage.value + 1);
const endItemIndex = computed(() => Math.min(currentPage.value * perPage.value, totalItems.value));

const paginatedSuppliers = computed(() => {
  const start = (currentPage.value - 1) * perPage.value;
  return filteredSuppliers.value.slice(start, start + perPage.value);
});

// Dynamic pagination page numbers (display max 5 pages)
const displayedPages = computed(() => {
  const pages = [];
  const total = totalPages.value;
  const cur = currentPage.value;

  let start = Math.max(1, cur - 2);
  let end = Math.min(total, start + 4);

  if (end - start < 4) {
    start = Math.max(1, end - 4);
  }

  for (let i = start; i <= end; i++) {
    pages.push(i);
  }
  return pages;
});

// Search Actions
const handleSearch = () => {
  appliedSearch.value = searchQuery.value;
  currentPage.value = 1;
};

const clearSearch = () => {
  searchQuery.value = '';
  appliedSearch.value = '';
  currentPage.value = 1;
};

const handleReset = () => {
  searchQuery.value = '';
  appliedSearch.value = '';
  sortCol.value = 'code';
  sortDir.value = 'asc';
  currentPage.value = 1;
  perPage.value = 10;
};

// Sort Handler
const sortByCol = (col) => {
  if (sortCol.value === col) {
    sortDir.value = sortDir.value === 'asc' ? 'desc' : 'asc';
  } else {
    sortCol.value = col;
    sortDir.value = 'asc';
  }
};

const handlePerPageChange = () => {
  currentPage.value = 1;
};

// Auto generate next supplier code
const generateNextSupplierCode = () => {
  let nextNum = 1;
  if (suppliersList.value.length > 0) {
    const nums = suppliersList.value.map((s) => {
      const m = (s.code || '').match(/(\d+)/);
      return m ? parseInt(m[1], 10) : (s.id || 0);
    });
    nextNum = Math.max(...nums, 0) + 1;
  }
  return `SUP${String(nextNum).padStart(5, '0')}`;
};

// Modal Openers
const openAddModal = () => {
  isEditing.value = false;
  supplierForm.value = {
    id: null,
    code: generateNextSupplierCode(),
    name: '',
    contactPerson: '',
    phone: '',
    email: '',
    address: '',
    npwp: '',
    bankName: '',
    bankAccountNumber: '',
    bankAccountName: '',
    status: 'Aktif',
    notes: '',
  };
  supplierModalOpen.value = true;
};

const openEditModal = (sup) => {
  isEditing.value = true;
  supplierForm.value = {
    id: sup.id,
    code: sup.code || '',
    name: sup.name || '',
    contactPerson: sup.contactPerson || sup.contact_person || '',
    phone: sup.phone || '',
    email: sup.email || '',
    address: sup.address || '',
    npwp: sup.npwp || '',
    bankName: sup.bankName || sup.bank_name || '',
    bankAccountNumber: sup.bankAccountNumber || sup.bank_account_number || '',
    bankAccountName: sup.bankAccountName || sup.bank_account_name || sup.name,
    status: sup.status || 'Aktif',
    notes: sup.notes || '',
  };
  supplierModalOpen.value = true;
};

const openDetailModal = (sup) => {
  selectedSupplier.value = sup;
  detailModalOpen.value = true;
};

const openEditFromDetail = () => {
  const sup = selectedSupplier.value;
  detailModalOpen.value = false;
  if (sup) openEditModal(sup);
};

const confirmDelete = (sup) => {
  deletingSupplier.value = sup;
  deleteModalOpen.value = true;
};

// Save Supplier (Create or Update)
const supplierSaving = ref(false);
const saveSupplier = async () => {
  if (supplierSaving.value) return;
  if (!supplierForm.value.name.trim()) {
    toast.error('Nama Supplier wajib diisi.');
    return;
  }

  const payload = {
    code: supplierForm.value.code,
    name: supplierForm.value.name,
    contact_person: supplierForm.value.contactPerson,
    phone: supplierForm.value.phone,
    email: supplierForm.value.email,
    address: supplierForm.value.address,
    npwp: supplierForm.value.npwp,
    bank_name: supplierForm.value.bankName,
    bank_account_number: supplierForm.value.bankAccountNumber,
    bank_account_name: supplierForm.value.bankAccountName,
    is_active: supplierForm.value.status === 'Aktif',
    notes: supplierForm.value.notes,
  };

  supplierSaving.value = true;
  try {
    if (isEditing.value) {
      await api.put('/suppliers/' + encodeURIComponent(supplierForm.value.id || supplierForm.value.code), payload);
    } else {
      await api.post('/suppliers', payload);
    }
    await loadSuppliers();
    toast.success('Data supplier berhasil disimpan ke server.');
    supplierModalOpen.value = false;
  } catch (error) {
    toast.error(orderError(error));
  } finally {
    supplierSaving.value = false;
  }
};

// Execute Delete
const executeDelete = async () => {
  if (!deletingSupplier.value) return;
  const target = deletingSupplier.value;
  try {
    const identifier = target.id || target.code;
    if (!identifier) throw new Error('Identitas supplier tidak tersedia. Muat ulang data dari server.');
    await api.delete('/suppliers/' + encodeURIComponent(identifier));
    toast.success(`Supplier ${target.name} berhasil dihapus.`);
    deleteModalOpen.value = false;
    deletingSupplier.value = null;
    await loadSuppliers();
  } catch (e) {
    toast.error(orderError(e));
  }
};

// Quick Navigation to Purchase Order Creation for this supplier (Conforms to PROBIS TO-BE)
const goToPurchaseCreate = (sup) => {
  if (detailModalOpen.value) detailModalOpen.value = false;
  router.push({
    path: '/finance/purchases/create',
    query: {
      supplier: sup.name,
      supplier_code: sup.code,
    },
  });
};

// Export to Excel (write-excel-file/browser)
const exportToExcel = async () => {
  const listToExport = filteredSuppliers.value.length > 0 ? filteredSuppliers.value : suppliersList.value;

  if (listToExport.length === 0) {
    toast.error('Tidak ada data supplier untuk diexport.');
    return;
  }

  const headerRow = [
    'No', 'ID Supplier', 'Nama Supplier', 'Alamat', 'Contact Person', 'No HP',
    'Email', 'NPWP', 'Bank', 'No Rekening', 'Atas Nama', 'Status', 'Catatan',
  ].map((value) => ({ value, fontWeight: 'bold', type: String }));

  const dataRows = listToExport.map((s, idx) => [
    { value: idx + 1, type: Number },
    { value: String(s.code || `SUP${String(s.id).padStart(5, '0')}`), type: String },
    { value: String(s.name || ''), type: String },
    { value: String(s.address || '-'), type: String },
    { value: String(s.contactPerson || s.contact_person || '-'), type: String },
    { value: String(s.phone || '-'), type: String },
    { value: String(s.email || '-'), type: String },
    { value: String(s.npwp || '-'), type: String },
    { value: String(s.bankName || s.bank_name || '-'), type: String },
    { value: String(s.bankAccountNumber || s.bank_account_number || '-'), type: String },
    { value: String(s.bankAccountName || s.bank_account_name || s.name || '-'), type: String },
    { value: String(s.status || 'Aktif'), type: String },
    { value: String(s.notes || '-'), type: String },
  ]);

  const columns = [6, 14, 35, 45, 25, 18, 30, 22, 15, 20, 30, 12, 35].map((width) => ({ width }));
  const dateStr = new Date().toISOString().slice(0, 10).replace(/-/g, '');
  try {
    await writeXlsxFile([headerRow, ...dataRows], {
      columns,
      sheet: 'Data Supplier',
      fileName: `Data_Supplier_Alpharo_${dateStr}.xlsx`,
    });
    toast.success(`Berhasil mengexport ${listToExport.length} data supplier ke Excel.`);
  } catch {
    toast.error('Gagal mengexport data supplier ke Excel.');
  }
};

// Lifecycle
onMounted(async () => {
  await loadSuppliers();
});
</script>

