<template>
  <AppLayout>
    <template #header>
      <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <h1 class="text-xl sm:text-2xl font-semibold text-slate-900 tracking-tight">Data Barang</h1>

        <div class="flex items-center flex-wrap gap-2.5">
          <Link href="/warehouse/inventory" class="ui-btn ui-btn-secondary">
            <span>Stok &amp; Mutasi</span>
          </Link>
          <!-- Import Excel Button (Secondary Style) -->
          <button
            type="button"
            class="ui-btn ui-btn-secondary"
            @click="openImportModal"
          >
            <FileSpreadsheet class="w-4 h-4 text-green-600" aria-hidden="true" />
            <span>Import Excel</span>
          </button>

          <!-- Barang Diarsipkan Toggle Button -->
          <button
            type="button"
            :aria-pressed="viewingArchived"
            :class="['ui-btn', viewingArchived ? 'ui-btn-tonal' : 'ui-btn-secondary']"
            @click="toggleArchivedView"
          >
            <Archive class="w-4 h-4" :class="viewingArchived ? 'text-alpharo-700' : 'text-slate-500'" aria-hidden="true" />
            <span>Barang Diarsipkan</span>
            <span class="ui-count">{{ archivedTotalCount }}</span>
          </button>

          <!-- Kategori Button -->
          <button
            type="button"
            class="ui-btn ui-btn-secondary"
            @click="categoryModalOpen = true"
          >
            <Tags class="w-4 h-4 text-slate-500" />
            <span>Kategori</span>
            <span class="ui-count">{{ categoriesList.length }}</span>
          </button>

          <!-- Satuan Button -->
          <button
            type="button"
            class="ui-btn ui-btn-secondary"
            @click="unitModalOpen = true"
          >
            <Flag class="w-4 h-4 text-slate-500" />
            <span>Satuan</span>
            <span class="ui-count">{{ unitsList.length }}</span>
          </button>

          <!-- Tambah Button (Primary CTA) -->
          <button
            type="button"
            class="ui-btn ui-btn-primary"
            @click="openAddModal"
          >
            <Plus class="w-4 h-4 stroke-[2.5]" />
            <span>Tambah Barang</span>
          </button>
        </div>
      </div>
    </template>
    <p v-if="catalogOffline" role="alert" class="mb-5 px-4 py-3 text-sm text-amber-800 bg-amber-50 border-l-4 border-amber-400">
      Katalog server gagal dimuat. Data contoh ditampilkan untuk referensi; perubahan dinonaktifkan agar stok tidak tercatat keliru.
      <button type="button" class="ml-2 underline font-semibold" :disabled="isLoading" @click="initializeCatalog">Muat ulang katalog</button>
    </p>

    <!-- Katalog barang (Unified Header Filter + Table, Anti Box-in-Box) -->
    <div class="ui-panel bg-white rounded-xl border border-slate-200/90 shadow-2xs overflow-hidden mb-5">
      <div class="px-4 py-3 bg-slate-50/70 border-b border-slate-200 flex flex-col xl:flex-row xl:items-center justify-between gap-3">
        <div class="flex flex-wrap items-center gap-2">
          <h2 class="text-sm font-semibold text-slate-900">
            {{ viewingArchived ? 'Daftar Barang Diarsipkan' : 'Daftar Barang Katalog' }}
          </h2>
          <span class="ui-count">{{ totalItems.toLocaleString('id-ID') }}</span>
          <button
            v-if="searchQuery.trim() || selectedCategory || selectedUnit || selectedStatus"
            type="button"
            class="ml-1 text-xs font-medium text-alpharo-600 hover:text-alpharo-700 hover:underline cursor-pointer"
            @click="handleReset"
          >
            Reset filter
          </button>
        </div>

        <form class="flex flex-wrap items-center gap-2" @submit.prevent="handleSearch">
          <div class="relative w-full sm:w-60 lg:w-64">
            <label for="warehouse-search" class="sr-only">Pencarian barang</label>
            <Search class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" />
            <input
              id="warehouse-search"
              v-model="searchQuery"
              type="text"
              placeholder="Cari SKU, nama, kategori..."
              class="w-full min-h-[36px] pl-9 pr-8 py-1.5 text-[13px] rounded-lg border border-slate-300 bg-white placeholder:text-slate-500 focus:outline-hidden focus:ring-2 focus:ring-alpharo-600/20 focus:border-alpharo-600"
              @input="onSearchInput"
              @keydown.enter.prevent="handleSearch"
            />
            <button
              v-if="searchQuery"
              type="button"
              class="ui-icon-btn ui-btn-ghost absolute right-0.5 top-1/2 -translate-y-1/2"
              title="Hapus pencarian"
              aria-label="Hapus pencarian"
              @click="clearSearch"
            >
              <X class="w-3.5 h-3.5" />
            </button>
          </div>

          <label for="warehouse-category" class="sr-only">Kategori</label>
          <select
            id="warehouse-category"
            v-model="selectedCategory"
            aria-label="Filter kategori barang"
            class="min-h-[36px] px-3 py-1.5 text-[13px] rounded-lg border border-slate-300 bg-white text-slate-700 focus:outline-hidden focus:ring-2 focus:ring-alpharo-600/20 focus:border-alpharo-600 cursor-pointer max-w-44"
            @change="onFilterChange"
          >
            <option value="">Semua Kategori</option>
            <option v-for="cat in categoriesList" :key="cat" :value="cat">{{ cat }}</option>
          </select>

          <label for="warehouse-product-2" class="sr-only">Satuan</label>
          <select
            id="warehouse-product-2"
            v-model="selectedUnit"
            aria-label="Filter satuan barang"
            class="min-h-[36px] px-3 py-1.5 text-[13px] rounded-lg border border-slate-300 bg-white text-slate-700 focus:outline-hidden focus:ring-2 focus:ring-alpharo-600/20 focus:border-alpharo-600 cursor-pointer"
            @change="onFilterChange"
          >
            <option value="">Semua Satuan</option>
            <option v-for="u in unitsList" :key="u" :value="u">{{ u }}</option>
          </select>

          <label for="warehouse-product-3" class="sr-only">Status stok</label>
          <select
            id="warehouse-product-3"
            v-model="selectedStatus"
            aria-label="Filter status stok barang"
            :disabled="viewingArchived"
            class="min-h-[36px] px-3 py-1.5 text-[13px] rounded-lg border border-slate-300 bg-white text-slate-700 focus:outline-hidden focus:ring-2 focus:ring-alpharo-600/20 focus:border-alpharo-600 cursor-pointer disabled:bg-slate-50 disabled:text-slate-400"
            @change="onFilterChange"
          >
            <option value="">{{ viewingArchived ? 'Diarsipkan' : 'Semua Status' }}</option>
            <option value="Tersedia">Tersedia</option>
            <option value="Menipis">Menipis</option>
            <option value="Habis">Habis</option>
          </select>

          <button
            type="button"
            class="ui-btn ui-btn-secondary min-h-[36px] py-1.5"
            title="Export katalog barang aktif ke file Excel (.xlsx) — barang diarsipkan tidak disertakan"
            :disabled="activeFilteredProducts.length === 0"
            @click="exportToExcel"
          >
            <FileSpreadsheet class="w-3.5 h-3.5 stroke-[2.5] text-green-600" aria-hidden="true" />
            <span>Excel</span>
          </button>
        </form>
      </div>

      <div
        v-if="viewingArchived"
        class="px-4 py-2.5 bg-amber-50/60 border-b border-slate-200 flex flex-wrap items-center justify-between gap-3 text-xs"
      >
        <span class="text-slate-700">
          Barang diarsipkan disembunyikan dari katalog aktif dan tidak ikut diekspor ke Excel. Klik <strong>Pulihkan</strong> untuk mengaktifkan kembali.
        </span>
        <button
          type="button"
          class="ui-btn ui-btn-secondary ui-btn-sm shrink-0"
          @click="setActiveView"
        >
          Kembali ke Katalog Aktif
        </button>
      </div>
      <!-- Loading State -->
      <div v-if="isLoading" class="p-12 text-center text-slate-500 flex flex-col items-center justify-center gap-3">
        <RefreshCw class="w-8 h-8 text-alpharo-600 motion-safe:animate-spin" />
        <span class="text-xs font-medium">Memuat katalog data barang...</span>
      </div>

      <!-- Table Container -->
      <div v-else class="overflow-x-auto">
        <table class="ui-table-wide ui-table w-full text-left text-xs border-collapse">
          <thead>
            <tr class="bg-slate-50/90 border-b border-slate-200 text-slate-700 font-semibold text-xs select-none">
              <th v-for="column in productColumns" :key="column.key" scope="col"
                :aria-sort="column.key === sortBy ? (sortDir === 'asc' ? 'ascending' : 'descending') : undefined"
                class="px-4 whitespace-nowrap" :class="column.align">
                <button type="button" class="ui-btn ui-btn-ghost ui-btn-sm" @click="toggleSort(column.key)">
                  {{ column.label }}
                  <component :is="column.key !== sortBy ? ArrowUpDown : sortDir === 'asc' ? ArrowUp : ArrowDown"
                    class="size-3.5" aria-hidden="true" />
                </button>
              </th>

              <!-- Status -->
              <th class="py-3 px-4 text-center whitespace-nowrap">
                <span>Status</span>
              </th>

              <!-- Aksi -->
              <th class="py-3 px-4 text-center whitespace-nowrap">
                <span>Aksi</span>
              </th>
            </tr>
          </thead>

          <tbody class="divide-y divide-slate-100">
            <tr v-if="paginatedProducts.length === 0">
              <td colspan="10" class="py-12 text-center text-slate-500"><div class="ui-empty-state">
                <div class="flex flex-col items-center justify-center gap-2">
                  <Package class="w-8 h-8 text-slate-300" />
                  <span class="text-xs font-semibold text-slate-700">Tidak ada data barang yang sesuai dengan pencarian / filter.</span>
                  <span v-if="searchQuery || selectedCategory || selectedUnit || selectedStatus" class="text-xs text-slate-500">
                    Coba ubah kata kunci pencarian atau klik tombol Reset.
                  </span>
                </div>
              </div></td>
            </tr>

            <tr
              v-for="p in paginatedProducts"
              :key="p.id || p.sku"
              class="hover:bg-slate-50/70 transition-colors group"
            >
              <!-- ID / SKU (blue bold text like image) -->
              <td class="py-3 px-4 font-mono font-semibold text-alpharo-600 whitespace-nowrap">
                {{ p.sku }}
              </td>

              <!-- Nama Barang -->
              <td class="py-3 px-4 text-slate-800 font-medium">
                <div>{{ p.name }}</div>
                <div v-if="p.description" class="text-xs text-slate-500 truncate max-w-xs mt-0.5" :title="p.description">
                  {{ p.description }}
                </div>
              </td>

              <!-- Kategori -->
              <td class="py-3 px-4 text-slate-600 whitespace-nowrap">
                {{ p.category }}
              </td>

              <!-- Satuan -->
              <td class="py-3 px-4 text-slate-600 text-center font-semibold text-[13px] uppercase whitespace-nowrap">
                {{ p.unit }}
              </td>

              <!-- Stok -->
              <td class="py-3 px-4 text-right font-mono font-semibold text-slate-800">
                {{ (Number(p.stock) || 0).toLocaleString('id-ID') }}
              </td>

              <!-- Harga Beli Terakhir -->
              <td class="py-3 px-4 text-right font-mono text-slate-700 whitespace-nowrap">
                Rp {{ (Number(p.last_buy_price) || 0).toLocaleString('id-ID') }}
              </td>

              <!-- HPP -->
              <td class="py-3 px-4 text-right font-mono text-slate-700 whitespace-nowrap">
                Rp {{ (Number(p.hpp) || 0).toLocaleString('id-ID') }}
              </td>

              <!-- Harga Jual -->
              <td class="py-3 px-4 text-right font-mono font-semibold text-slate-800 whitespace-nowrap">
                Rp {{ (Number(p.sell_price || p.price) || 0).toLocaleString('id-ID') }}
              </td>

              <!-- Status Barang Badge -->
              <td class="py-3 px-4 text-center whitespace-nowrap">
                <StatusBadge :status="viewingArchived ? 'Diarsipkan' : (p.status || 'Tersedia')" />
              </td>

              <!-- Aksi per barang -->
              <td class="py-3 px-4 text-center whitespace-nowrap">
                <div v-if="viewingArchived" class="inline-flex items-center gap-1.5">
                  <button
                    type="button"
                    class="ui-btn ui-btn-secondary ui-btn-sm"
                    :disabled="catalogBusy"
                    title="Pulihkan ke Katalog Aktif"
                    :aria-label="`Pulihkan barang ${p.name}`"
                    @click="restoreProduct(p)"
                  >
                    <RotateCcw class="w-3.5 h-3.5 text-slate-600" aria-hidden="true" />
                    <span>Pulihkan</span>
                  </button>
                </div>
                <div v-else class="inline-flex items-center gap-1.5">
                  <button
                    type="button"
                    class="ui-icon-btn ui-btn-ghost"
                    title="Edit Data Barang"
                    :aria-label="`Edit barang ${p.name}`"
                    @click="openEditModal(p)"
                  >
                    <Edit class="w-3.5 h-3.5 stroke-[2.2]" />
                  </button>

                  <button
                    type="button"
                    class="ui-icon-btn ui-btn-danger-ghost"
                    title="Arsipkan Data Barang"
                    :aria-label="`Arsipkan barang ${p.name}`"
                    @click="confirmDelete(p)"
                  >
                    <Archive class="w-3.5 h-3.5" aria-hidden="true" />
                  </button>
                </div>
              </td>
            </tr>
          </tbody>

          <!-- TOTAL SUMMARY ROW (matching Total row in screenshot) -->
          <tfoot>
            <tr class="bg-slate-50/70 border-t border-slate-200 font-semibold text-slate-800 text-xs">
              <td colspan="4" class="py-3 px-4 text-right pr-6">
                Total
              </td>
              <td class="py-3 px-4 text-right font-mono text-slate-900">
                {{ totalStockSum.toLocaleString('id-ID') }}
              </td>
              <td colspan="5"></td>
            </tr>
          </tfoot>
        </table>
      </div>

      <!-- TABLE FOOTER & PAGINATION (Matching image: "Menampilkan 1 - 10 dari 2.196 data", First, Prev, 1 2 3 ... Next Last, 10 data) -->
      <div class="px-4 py-3.5 border-t border-slate-200 flex flex-col sm:flex-row items-center justify-between gap-3 text-xs text-slate-600 bg-white">
        <!-- Display Info -->
        <div>
          Menampilkan <span class="font-semibold text-slate-800">{{ paginationInfo.from }}</span> -
          <span class="font-semibold text-slate-800">{{ paginationInfo.to }}</span> dari
          <span class="font-semibold text-slate-800">{{ totalItems.toLocaleString('id-ID') }}</span> data
          <span v-if="searchQuery" class="text-slate-500 ml-1">(difilter dari total data)</span>
        </div>

        <!-- Pagination Controls -->
        <div class="flex items-center flex-wrap gap-2">
          <div class="flex flex-wrap items-center gap-1">
            <!-- First -->
            <button
              type="button"
              class="ui-btn ui-btn-secondary ui-btn-sm"
              :disabled="currentPage <= 1"
              @click="goToPage(1)"
            >
              Awal
            </button>

            <!-- First -->
            <button
              type="button"
              class="ui-btn ui-btn-secondary ui-btn-sm"
              :disabled="currentPage <= 1"
              @click="goToPage(1)"
            >
              Pertama
            </button>

            <!-- Prev -->
            <button
              type="button"
              class="ui-btn ui-btn-secondary ui-btn-sm"
              :disabled="currentPage <= 1"
              @click="goToPage(currentPage - 1)"
            >
              Sebelumnya
            </button>

            <!-- Page Numbers -->
            <template v-for="(page, index) in visiblePages" :key="page === '...' ? `gap-${index}` : page">
              <span v-if="page === '...'" class="px-2 py-1 text-slate-500">...</span>
              <button
                v-else
                type="button"
                :class="['ui-btn ui-btn-sm', currentPage === page ? 'ui-btn-primary' : 'ui-btn-secondary']"
                :aria-current="currentPage === page ? 'page' : undefined"
                :aria-label="`Halaman ${page}`"
                @click="goToPage(page)"
              >
                {{ page }}
              </button>
            </template>

            <!-- Next -->
            <button
              type="button"
              class="ui-btn ui-btn-secondary ui-btn-sm"
              :disabled="currentPage >= totalPages"
              @click="goToPage(currentPage + 1)"
            >
              Berikutnya
            </button>

            <!-- Last -->
            <button
              type="button"
              class="ui-btn ui-btn-secondary ui-btn-sm"
              :disabled="currentPage >= totalPages"
              @click="goToPage(totalPages)"
            >
              Akhir
            </button>
          </div>

          <!-- Per Page Select (e.g. "10 data") -->
          <div class="flex items-center gap-1.5 ml-2 border-l border-slate-200 pl-3">
            <select
              aria-label="Jumlah barang per halaman"
              v-model.number="perPage"
              class="px-2 py-1 text-[13px] border border-slate-300 rounded-lg bg-white text-slate-700 focus:outline-hidden focus:ring-1 focus:ring-alpharo-600 cursor-pointer"
              @change="handlePerPageChange"
            >
              <option :value="10">10 data</option>
              <option :value="25">25 data</option>
              <option :value="50">50 data</option>
              <option :value="100">100 data</option>
              <option :value="250">250 data</option>
              <option :value="500">500 data</option>
            </select>
          </div>
        </div>
      </div>
    </div>

    <!-- ======================================================== -->
    <!-- MODAL 1: IMPORT EXCEL (4-STEP WORKFLOW)                   -->
    <!-- Download Template > Upload File Excel > Preview > Validasi & Simpan -->
    <!-- ======================================================== -->
    <Modal
      v-model="importModalOpen"
      title="Import Data Barang via Excel"
      subtitle="Proses impor data massal: Download Template > Upload Excel > Preview > Validasi & Simpan"
      size="2xl"
    >
      <div class="space-y-6">
        <!-- Step Indicator -->
        <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 border-b border-slate-200 pb-4">
          <!-- Step 1 -->
          <button
            type="button"
            class="flex items-center gap-2 text-left py-1.5 px-1 rounded-md transition-colors cursor-pointer"
            :aria-current="importStep === 1 ? 'step' : undefined"
            :class="importStep === 1 ? 'text-alpharo-700 font-semibold' : importStep > 1 ? 'text-slate-900 font-semibold' : 'text-slate-500'"
            @click="importStep = 1"
          >
            <div
              class="w-6 h-6 rounded-full flex items-center justify-center text-xs font-semibold shrink-0"
              :class="importStep === 1 ? 'bg-white border-2 border-alpharo-600 text-alpharo-700' : importStep > 1 ? 'bg-green-600 text-white' : 'bg-slate-200 text-slate-600'"
            >
              <Check v-if="importStep > 1" class="w-3.5 h-3.5 stroke-[3]" />
              <span v-else>1</span>
            </div>
            <div class="truncate">
              <div class="text-xs leading-tight">Langkah 1</div>
              <div class="text-xs truncate">Download Template</div>
            </div>
          </button>

          <!-- Step 2 -->
          <button
            type="button"
            class="flex items-center gap-2 text-left py-1.5 px-1 rounded-md transition-colors cursor-pointer"
            :aria-current="importStep === 2 ? 'step' : undefined"
            :class="importStep === 2 ? 'text-alpharo-700 font-semibold' : importStep > 2 ? 'text-slate-900 font-semibold' : 'text-slate-500'"
            @click="importStep = 2"
          >
            <div
              class="w-6 h-6 rounded-full flex items-center justify-center text-xs font-semibold shrink-0"
              :class="importStep === 2 ? 'bg-white border-2 border-alpharo-600 text-alpharo-700' : importStep > 2 ? 'bg-green-600 text-white' : 'bg-slate-200 text-slate-600'"
            >
              <Check v-if="importStep > 2" class="w-3.5 h-3.5 stroke-[3]" />
              <span v-else>2</span>
            </div>
            <div class="truncate">
              <div class="text-xs leading-tight">Langkah 2</div>
              <div class="text-xs truncate">Upload File Excel</div>
            </div>
          </button>

          <!-- Step 3 -->
          <button
            type="button"
            class="flex items-center gap-2 text-left py-1.5 px-1 rounded-md transition-colors cursor-pointer disabled:opacity-50"
            :aria-current="importStep === 3 ? 'step' : undefined"
            :class="importStep === 3 ? 'text-alpharo-700 font-semibold' : importStep > 3 ? 'text-slate-900 font-semibold' : 'text-slate-500'"
            :disabled="parsedExcelData.length === 0"
            @click="parsedExcelData.length > 0 && (importStep = 3)"
          >
            <div
              class="w-6 h-6 rounded-full flex items-center justify-center text-xs font-semibold shrink-0"
              :class="importStep === 3 ? 'bg-white border-2 border-alpharo-600 text-alpharo-700' : importStep > 3 ? 'bg-green-600 text-white' : 'bg-slate-200 text-slate-600'"
            >
              <Check v-if="importStep > 3" class="w-3.5 h-3.5 stroke-[3]" />
              <span v-else>3</span>
            </div>
            <div class="truncate">
              <div class="text-xs leading-tight">Langkah 3</div>
              <div class="text-xs truncate">Preview Data</div>
            </div>
          </button>

          <!-- Step 4 -->
          <button
            type="button"
            class="flex items-center gap-2 text-left py-1.5 px-1 rounded-md transition-colors cursor-pointer disabled:opacity-50"
            :aria-current="importStep === 4 ? 'step' : undefined"
            :class="importStep === 4 ? 'text-alpharo-700 font-semibold' : 'text-slate-500'"
            :disabled="parsedExcelData.length === 0"
            @click="runValidationAndProceed"
          >
            <div
              class="w-6 h-6 rounded-full flex items-center justify-center text-xs font-semibold shrink-0"
              :class="importStep === 4 ? 'bg-white border-2 border-alpharo-600 text-alpharo-700' : 'bg-slate-200 text-slate-600'"
            >
              <span>4</span>
            </div>
            <div class="truncate">
              <div class="text-xs leading-tight">Langkah 4</div>
              <div class="text-xs truncate">Validasi & Simpan</div>
            </div>
          </button>
        </div>

        <!-- =================== STEP 1: DOWNLOAD TEMPLATE =================== -->
        <div v-if="importStep === 1" class="space-y-4">
          <div class="pb-4 border-b border-slate-200 text-xs">
            <h3 class="font-semibold flex items-center gap-2 text-sm text-slate-900 mb-1">
              <FileDown class="w-4 h-4 text-alpharo-600" />
              Format Template Resmi Import Data Barang
            </h3>
            <p class="text-slate-600 leading-relaxed">
              Gunakan file template Excel yang telah disesuaikan agar proses parsing dan validasi data barang berjalan otomatis. Anda dapat mendownload template resmi berisi contoh data atau template kosong.
            </p>
          </div>

          <!-- Download Action -->
          <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 py-1">
            <div class="flex items-start gap-3">
              <FileSpreadsheet class="w-5 h-5 text-green-600 shrink-0 mt-0.5" aria-hidden="true" />
              <div>
                <div class="flex items-center flex-wrap gap-2">
                  <h3 class="font-semibold text-slate-900 text-sm">File Template Excel Data Barang</h3>
                  <span class="text-xs font-semibold text-slate-700 bg-slate-50 border border-slate-200 px-2 py-0.5 rounded-md">Template Resmi</span>
                </div>
                <p class="text-[13px] text-slate-500 mt-1 leading-relaxed">
                  Download file template resmi yang berisi format susunan kolom data barang yang kompatibel dengan sistem.
                </p>
              </div>
            </div>

            <button
              type="button"
              class="ui-btn ui-btn-tonal shrink-0"
              @click="downloadOfficialTemplate"
            >
              <Download class="w-4 h-4 stroke-[2.5]" />
              <span>Download Template Excel (.xlsx)</span>
            </button>
          </div>
        </div>

        <!-- =================== STEP 2: UPLOAD FILE EXCEL =================== -->
        <div v-if="importStep === 2" class="space-y-4">
          <!-- Drag & Drop Area -->
          <div
            class="relative border-2 border-dashed rounded-xl p-8 text-center focus-within:ring-2 focus-within:ring-alpharo-600"
            :class="isDragging ? 'border-alpharo-600 bg-alpharo-50/40' : 'border-slate-300 hover:border-slate-400 bg-slate-50/40'"
            @dragover.prevent="isDragging = true"
            @dragleave.prevent="isDragging = false"
            @drop.prevent="handleFileDrop"
          >
            <input
              aria-label="Pilih file Excel data barang"
              type="file"
              accept=".xlsx,.xls,.csv"
              class="absolute inset-0 size-full cursor-pointer opacity-0"
              @change="handleFileSelect"
            />

            <div class="flex flex-col items-center justify-center gap-2.5">
              <UploadCloud class="w-8 h-8 text-alpharo-600 stroke-[2]" />
              <div>
                <p class="text-sm font-semibold text-slate-800">Tarik & Lepas File Excel Anda Di Sini</p>
                <p class="text-[13px] text-slate-500 mt-1">atau klik untuk memilih file dari komputer (.xlsx, .xls, .csv)</p>
              </div>
              <div class="text-xs text-slate-500 font-mono">
                Mendukung file template RKAS & standar data barang (hingga puluhan ribu baris)
              </div>
            </div>
          </div>

          <!-- Quick Test Option: Load RKAS directly from server -->
          <div class="pt-4 border-t border-slate-200 flex flex-col sm:flex-row items-start sm:items-center justify-between gap-3 text-xs">
            <div>
              <span class="font-semibold text-slate-900 block">Ingin langsung menguji dengan data lengkap?</span>
              <span class="text-slate-600">Muat otomatis data barang dari katalog RKAS resmi tanpa perlu upload manual.</span>
            </div>
            <button
              type="button"
              class="ui-btn ui-btn-secondary shrink-0"
              @click="loadSampleRkasData"
            >
              Gunakan File RKAS Resmi
            </button>
          </div>

          <!-- File Uploaded Info -->
          <div v-if="uploadedFileName" class="pt-3 border-t border-slate-200 flex items-center justify-between text-xs font-mono">
            <div class="flex items-center gap-2 text-slate-800 truncate">
              <FileSpreadsheet class="w-4 h-4 text-green-600" />
              <span class="font-semibold truncate">{{ uploadedFileName }}</span>
              <span class="text-slate-500">({{ uploadedFileSize }})</span>
            </div>
            <span class="px-2.5 py-0.5 bg-white text-green-700 border border-slate-200 rounded-md font-semibold text-xs">Terbaca</span>
          </div>
        </div>

        <!-- =================== STEP 3: PREVIEW DATA =================== -->
        <div v-if="importStep === 3" class="space-y-4">
          <!-- Summary Strip -->
          <div class="grid grid-cols-2 sm:grid-cols-4 divide-y sm:divide-y-0 sm:divide-x divide-slate-200 border-y border-slate-200 py-3">
            <div class="py-1.5 sm:py-0 sm:px-3 first:pl-0">
              <div class="text-xs text-slate-500 uppercase font-semibold">Total Baris</div>
              <div class="text-lg font-semibold font-mono text-slate-900">{{ parsedExcelData.length.toLocaleString('id-ID') }}</div>
            </div>
            <div class="py-1.5 sm:py-0 sm:px-3">
              <div class="text-xs text-slate-500 uppercase font-semibold">Kategori Ditemukan</div>
              <div class="text-lg font-semibold font-mono text-slate-900">{{ detectedCategoriesCount }}</div>
            </div>
            <div class="py-1.5 sm:py-0 sm:px-3">
              <div class="text-xs text-slate-500 uppercase font-semibold">Satuan Ditemukan</div>
              <div class="text-lg font-semibold font-mono text-slate-900">{{ detectedUnitsCount }}</div>
            </div>
            <div class="py-1.5 sm:py-0 sm:px-3 last:pr-0">
              <div class="text-xs text-slate-500 uppercase font-semibold">Duplikat ID Terdeteksi</div>
              <div class="text-lg font-semibold font-mono" :class="detectedDuplicatesCount > 0 ? 'text-amber-700' : 'text-slate-900'">{{ detectedDuplicatesCount }}</div>
            </div>
          </div>

          <!-- Duplicate Resolution Options -->
          <div class="pb-3.5 border-b border-slate-200 text-xs flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div>
              <span class="font-semibold text-slate-800 block">Kebijakan Jika ID Barang Sudah Ada:</span>
              <span class="text-slate-500 text-xs">Tentukan tindakan bila SKU di Excel telah terdaftar pada database.</span>
            </div>
            <div class="flex flex-wrap items-center gap-3">
              <label class="inline-flex items-center gap-1.5 cursor-pointer">
                <input v-model="duplicateMode" name="warehouse-import-duplicates" type="radio" value="update" class="text-alpharo-600" />
                <span>Perbarui Data (Update)</span>
              </label>
              <label class="inline-flex items-center gap-1.5 cursor-pointer">
                <input v-model="duplicateMode" name="warehouse-import-duplicates" type="radio" value="skip" class="text-alpharo-600" />
                <span>Lewati (Skip)</span>
              </label>
              <label class="inline-flex items-center gap-1.5 cursor-pointer">
                <input v-model="duplicateMode" name="warehouse-import-duplicates" type="radio" value="auto_id" class="text-alpharo-600" />
                <span>ID Baru Otomatis</span>
              </label>
            </div>
          </div>

          <!-- Preview Table with internal search -->
          <div>
            <div class="flex items-center justify-between mb-2">
              <span class="text-xs font-semibold text-slate-800">
                Tampilan Data Excel ({{ filteredPreviewRows.length }} baris ditemukan):
              </span>
              <div class="relative w-56">
                <Search class="w-3.5 h-3.5 text-slate-500 absolute left-2.5 top-1/2 -translate-y-1/2 pointer-events-none" />
                <input
                  aria-label="Cari baris pratinjau"
                  v-model="previewSearch"
                  type="text"
                  placeholder="Cari ID, nama, kategori..."
                  class="w-full pl-8 pr-2.5 py-1 text-[13px] border border-slate-300 rounded-md bg-white"
                />
              </div>
            </div>

            <div class="border-y border-slate-200 overflow-x-auto max-h-72">
              <table class="ui-table-wide ui-table w-full text-left text-xs border-collapse">
                <thead class="bg-slate-50 sticky top-0 z-10 border-b border-slate-200 text-slate-700 font-semibold text-xs">
                  <tr>
                    <th class="py-2 px-3">#</th>
                    <th class="py-2 px-3">ID Barang</th>
                    <th class="py-2 px-3">Nama Barang</th>
                    <th class="py-2 px-3">Kategori</th>
                    <th class="py-2 px-3">Satuan</th>
                    <th class="py-2 px-3 text-right">Stok</th>
                    <th class="py-2 px-3 text-right">Harga Jual</th>
                    <th class="py-2 px-3 text-center">Status</th>
                  </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                  <tr v-for="(row, idx) in filteredPreviewRows.slice(0, 15)" :key="idx" class="hover:bg-slate-50">
                    <td class="py-2 px-3 text-slate-500 font-mono text-[13px]">{{ idx + 1 }}</td>
                    <td class="py-2 px-3 font-mono font-semibold text-slate-900">{{ row.sku }}</td>
                    <td class="py-2 px-3 font-medium text-slate-800">{{ row.name }}</td>
                    <td class="py-2 px-3 text-slate-600">{{ row.category }}</td>
                    <td class="py-2 px-3 text-slate-600 uppercase">{{ row.unit }}</td>
                    <td class="py-2 px-3 text-right font-mono">{{ row.stock }}</td>
                    <td class="py-2 px-3 text-right font-mono">Rp {{ (row.sell_price || row.price || 0).toLocaleString('id-ID') }}</td>
                    <td class="py-2 px-3 text-center"><span class="px-1.5 py-0.5 rounded-md border border-slate-200 bg-white text-xs text-slate-700">{{ row.status || 'Tersedia' }}</span></td>
                  </tr>
                </tbody>
              </table>
            </div>
          </div>
        </div>

        <!-- =================== STEP 4: VALIDASI & SIMPAN =================== -->
        <div v-if="importStep === 4" class="space-y-4">
          <!-- Validation Summary Strip -->
          <div class="grid grid-cols-1 sm:grid-cols-3 divide-y sm:divide-y-0 sm:divide-x divide-slate-200 border-y border-slate-200 py-3">
            <div class="py-1.5 sm:py-0 sm:px-3 first:pl-0">
              <div class="flex items-center gap-2 font-semibold text-xs text-slate-700 mb-1">
                <CheckCircle2 class="w-4 h-4 text-green-600" />
                <span>Data Valid & Siap Impor</span>
              </div>
              <div class="text-xl font-semibold font-mono text-green-700">{{ validationStats.validCount.toLocaleString('id-ID') }} baris</div>
            </div>

            <div class="py-1.5 sm:py-0 sm:px-3">
              <div class="flex items-center gap-2 font-semibold text-xs text-slate-700 mb-1">
                <AlertTriangle class="w-4 h-4 text-amber-600" />
                <span>Peringatan / Duplikat SKU</span>
              </div>
              <div class="text-xl font-semibold font-mono text-amber-700">{{ validationStats.duplicateCount.toLocaleString('id-ID') }} baris</div>
              <div class="text-xs text-slate-500 mt-0.5">Aksi: {{ duplicateMode === 'update' ? 'Diperbarui' : duplicateMode === 'skip' ? 'Dilewati' : 'Dibuat SKU baru' }}</div>
            </div>

            <div class="py-1.5 sm:py-0 sm:px-3 last:pr-0">
              <div class="flex items-center gap-2 font-semibold text-xs text-slate-700 mb-1">
                <AlertCircle class="w-4 h-4 text-rose-600" />
                <span>Data Tidak Valid (Error)</span>
              </div>
              <div class="text-xl font-semibold font-mono text-rose-700">{{ validationStats.errorCount.toLocaleString('id-ID') }} baris</div>
            </div>
          </div>

          <!-- Search & Filter Validation -->
          <div class="flex flex-col sm:flex-row items-center justify-between gap-3">
            <!-- Search Bar in Validation -->
            <div class="relative w-full sm:w-64">
              <Search class="w-3.5 h-3.5 text-slate-500 absolute left-2.5 top-1/2 -translate-y-1/2 pointer-events-none" />
              <input
                aria-label="Cari hasil validasi"
                v-model="validationSearch"
                type="text"
                placeholder="Cari data validasi..."
                class="w-full min-h-[34px] pl-8 pr-2.5 py-1.5 text-[13px] border border-slate-300 rounded-lg bg-white"
              />
            </div>

            <div class="flex items-center gap-1.5">
              <button
                type="button"
                class="ui-tab"
                :aria-pressed="validationFilter === 'all'"
                :class="{ 'ui-tab-active': validationFilter === 'all' }"
                @click="validationFilter = 'all'"
              >
                <span>Semua</span> <span class="ui-count">{{ validatedRows.length }}</span>
              </button>
              <button
                type="button"
                class="ui-tab"
                :aria-pressed="validationFilter === 'valid'"
                :class="{ 'ui-tab-active': validationFilter === 'valid' }"
                @click="validationFilter = 'valid'"
              >
                <span>Valid</span> <span class="ui-count">{{ validationStats.validCount }}</span>
              </button>
              <button
                v-if="validationStats.errorCount > 0"
                type="button"
                class="ui-tab"
                :aria-pressed="validationFilter === 'error'"
                :class="{ 'ui-tab-active': validationFilter === 'error' }"
                @click="validationFilter = 'error'"
              >
                <span>Error</span> <span class="ui-count">{{ validationStats.errorCount }}</span>
              </button>
            </div>
          </div>

          <!-- Validation Log List -->
          <div class="border-y border-slate-200 text-xs">
            <div class="max-h-64 overflow-y-auto divide-y divide-slate-100">
              <div
                v-for="(row, idx) in filteredValidatedRows.slice(0, 50)"
                :key="idx"
                class="px-3 py-2 flex items-center justify-between hover:bg-slate-50"
              >
                <div class="flex items-center gap-3">
                  <span
                    :class="[
                      'w-2 h-2 rounded-full',
                      row.validationStatus === 'valid' ? 'bg-green-600' : row.validationStatus === 'warning' ? 'bg-amber-500' : 'bg-rose-500'
                    ]"
                  ></span>
                  <span class="font-mono font-semibold text-slate-900 text-xs">{{ row.sku }}</span>
                  <span class="text-slate-800 font-medium">{{ row.name }}</span>
                  <span class="text-xs text-slate-500">({{ row.category }} • {{ row.unit }})</span>
                </div>

                <div class="flex items-center gap-2">
                  <span
                    v-if="row.validationStatus === 'valid'"
                    class="px-2 py-0.5 rounded-md text-xs font-semibold bg-white text-green-700 border border-slate-200"
                  >
                    Siap Disimpan
                  </span>
                  <span
                    v-else-if="row.validationStatus === 'warning'"
                    class="px-2 py-0.5 rounded-md text-xs font-semibold bg-white text-amber-700 border border-slate-200"
                  >
                    {{ row.validationMessage }}
                  </span>
                  <span
                    v-else
                    class="px-2 py-0.5 rounded-md text-xs font-semibold bg-white text-rose-700 border border-slate-200"
                  >
                    {{ row.validationMessage }}
                  </span>
                </div>
              </div>
            </div>
          </div>

          <!-- Progress bar when saving -->
          <div v-if="isSavingImport" role="status" class="pt-3 border-t border-slate-200 text-center">
            <div class="flex items-center justify-center gap-2 text-xs font-semibold text-alpharo-700">
              <RefreshCw class="w-4 h-4 motion-safe:animate-spin" />
              <span>Menyimpan {{ validatedRows.length }} data barang ke sistem database...</span>
            </div>
          </div>
        </div>
      </div>

      <!-- Modal Footer -->
      <template #footer>
        <div class="flex flex-wrap items-center justify-between gap-2 w-full">
          <button
            type="button"
            class="ui-btn ui-btn-secondary"
            @click="importModalOpen = false"
          >
            Batal
          </button>

          <div class="flex flex-wrap items-center gap-2">
            <!-- Back Button -->
            <button
              v-if="importStep > 1"
              type="button"
              class="ui-btn ui-btn-secondary"
              @click="importStep--"
            >
              Kembali
            </button>

            <!-- Step 1 Next -->
            <button
              v-if="importStep === 1"
              type="button"
              class="ui-btn ui-btn-primary"
              @click="importStep = 2"
            >
              Lanjut ke Upload File
            </button>

            <!-- Step 2 Next -->
            <button
              v-if="importStep === 2"
              type="button"
              class="ui-btn ui-btn-primary"
              :disabled="parsedExcelData.length === 0"
              @click="importStep = 3"
            >
              Lanjut ke Preview Data ({{ parsedExcelData.length }})
            </button>

            <!-- Step 3 Next -->
            <button
              v-if="importStep === 3"
              type="button"
              class="ui-btn ui-btn-primary"
              @click="runValidationAndProceed"
            >
              Lanjut ke Validasi & Simpan
            </button>

            <!-- Step 4 Execute Save -->
            <button
              v-if="importStep === 4"
              type="button"
              class="ui-btn ui-btn-primary"
              :disabled="isSavingImport || validationStats.validCount === 0"
              @click="saveImportedData"
            >
              <CheckCircle2 class="w-4 h-4 stroke-[2.5]" />
              <span>Simpan {{ validationStats.validCount }} Data Barang</span>
            </button>
          </div>
        </div>
      </template>
    </Modal>

    <!-- ======================================================== -->
    <!-- MODAL 2: MANAJEMEN KATEGORI BARANG (WITH SEARCH BAR)     -->
    <!-- ======================================================== -->
    <Modal
      v-model="categoryModalOpen"
      title="Manajemen Kategori Barang"
      subtitle="Kelola master kategori untuk pengelompokan material dan persediaan"
      size="lg"
    >
      <div class="space-y-4">
        <!-- Search Category Bar -->
        <div class="flex items-center gap-2">
          <div class="relative flex-1">
            <Search class="w-4 h-4 text-slate-500 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" />
            <input
              aria-label="Cari kategori"
              v-model="searchCategoryQuery"
              type="text"
              placeholder="Cari nama kategori..."
              class="w-full min-h-[36px] pl-9 pr-10 py-1.5 text-[13px] rounded-lg border border-slate-300 bg-white placeholder:text-slate-500 focus:outline-hidden focus:ring-2 focus:ring-alpharo-600/20 focus:border-alpharo-600"
            />
            <button
              v-if="searchCategoryQuery"
              type="button"
              class="ui-icon-btn ui-btn-ghost absolute right-0 top-1/2 -translate-y-1/2"
              aria-label="Hapus pencarian kategori"
              @click="searchCategoryQuery = ''"
            >
              <X class="w-3.5 h-3.5" />
            </button>
          </div>
        </div>

        <!-- Add Category Form -->
        <div class="pt-3 border-t border-slate-200">
          <h3 class="text-xs font-semibold text-slate-800 mb-2">Tambah Kategori Baru</h3>
          <form class="flex flex-wrap items-center gap-2" @submit.prevent="createCategory">
            <input
              aria-label="Nama kategori baru"
              v-model="newCategoryName"
              type="text"
              required
              placeholder="Nama kategori baru (misal: Bahan Kimia & Lab)"
              class="min-w-0 flex-1 px-3 py-1.5 text-[13px] rounded-lg border border-slate-300 bg-white"
            />
            <button
              type="submit"
              :disabled="catalogBusy"
              class="ui-btn ui-btn-primary"
            >
              + Simpan Kategori
            </button>
          </form>
        </div>

        <!-- Category List Table -->
        <div class="border-y border-slate-200">
          <div class="px-3 py-2 bg-slate-50 border-b border-slate-200 flex items-center justify-between text-xs font-semibold text-slate-700">
            <span>Daftar Kategori:</span>
            <span class="text-slate-500 font-normal">Menampilkan {{ filteredCategoriesWithCounts.length }} dari {{ categoriesList.length }} kategori</span>
          </div>

          <div class="max-h-64 overflow-x-auto overflow-y-auto">
          <table class="ui-table w-full text-left text-xs border-collapse">
            <thead class="bg-slate-50 sticky top-0 z-10 border-b border-slate-200 text-slate-700 font-semibold text-xs">
              <tr>
                <th class="py-2.5 px-3">#</th>
                <th class="py-2.5 px-3">Nama Kategori</th>
                <th class="py-2.5 px-3 text-center">Jumlah Barang</th>
                <th class="py-2.5 px-3 text-right">Aksi</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
              <tr v-if="filteredCategoriesWithCounts.length === 0">
                <td colspan="4" class="py-6 text-center text-slate-500"><div class="ui-empty-state">
                  Tidak ada kategori yang cocok dengan "{{ searchCategoryQuery }}".
                </div></td>
              </tr>
              <tr v-for="(cat, index) in filteredCategoriesWithCounts" :key="cat.name" class="hover:bg-slate-50">
                <td class="py-2.5 px-3 text-slate-500 font-mono text-[13px]">{{ index + 1 }}</td>
                <td class="py-2.5 px-3 font-semibold text-slate-800">
                  <input
                    v-if="editingCatName === cat.name"
                    aria-label="Nama kategori"
                    v-model="editCatInput"
                    class="px-2 py-0.5 border rounded-lg text-[13px] w-full"
                    @keyup.enter="saveEditCategory(cat.name)"
                  />
                  <span v-else>{{ cat.name }}</span>
                </td>
                <td class="py-2.5 px-3 text-center">
                  <span class="text-slate-700 font-semibold tabular-nums">{{ cat.count }}</span>
                </td>
                <td class="py-2.5 px-3 text-right">
                  <div class="inline-flex items-center gap-1.5">
                    <button
                      v-if="editingCatName === cat.name"
                      type="button"
                      class="ui-btn ui-btn-tonal ui-btn-sm"
                      @click="saveEditCategory(cat.name)"
                    >
                      Simpan
                    </button>
                    <button
                      v-else
                      type="button"
                      class="ui-icon-btn ui-btn-ghost"
                      title="Edit Nama Kategori"
                      :aria-label="`Edit kategori ${cat.name}`"
                      @click="startEditCategory(cat.name)"
                    >
                      <Edit class="w-3.5 h-3.5" />
                    </button>
                    <button
                      type="button"
                      class="ui-icon-btn ui-btn-danger-ghost"
                      title="Hapus Kategori"
                      :aria-label="`Hapus kategori ${cat.name}`"
                      @click="deleteCategory(cat.name, cat.count)"
                    >
                      <Trash2 class="w-3.5 h-3.5" />
                    </button>
                  </div>
                </td>
              </tr>
            </tbody>
          </table>
          </div>
        </div>
      </div>

      <template #footer>
        <button
          type="button"
          class="ui-btn ui-btn-secondary"
          @click="categoryModalOpen = false"
        >
          Tutup
        </button>
      </template>
    </Modal>

    <!-- ======================================================== -->
    <!-- MODAL 3: MANAJEMEN SATUAN BARANG (WITH SEARCH BAR)        -->
    <!-- ======================================================== -->
    <Modal
      v-model="unitModalOpen"
      title="Manajemen Satuan Barang"
      subtitle="Kelola standar unit ukuran (KG, UNIT, BUAH, PCS, M3, DUS, dll)"
      size="lg"
    >
      <div class="space-y-4">
        <!-- Search Unit Bar -->
        <div class="flex items-center gap-2">
          <div class="relative flex-1">
            <Search class="w-4 h-4 text-slate-500 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" />
            <input
              aria-label="Cari satuan"
              v-model="searchUnitQuery"
              type="text"
              placeholder="Cari nama satuan..."
              class="w-full min-h-[36px] pl-9 pr-10 py-1.5 text-[13px] rounded-lg border border-slate-300 bg-white placeholder:text-slate-500 focus:outline-hidden focus:ring-2 focus:ring-alpharo-600/20 focus:border-alpharo-600 uppercase"
            />
            <button
              v-if="searchUnitQuery"
              type="button"
              class="ui-icon-btn ui-btn-ghost absolute right-0 top-1/2 -translate-y-1/2"
              aria-label="Hapus pencarian satuan"
              @click="searchUnitQuery = ''"
            >
              <X class="w-3.5 h-3.5" />
            </button>
          </div>
        </div>

        <!-- Add Unit Form -->
        <div class="pt-3 border-t border-slate-200">
          <h3 class="text-xs font-semibold text-slate-800 mb-2">Tambah Satuan Baru</h3>
          <form class="flex flex-wrap items-center gap-2" @submit.prevent="createUnit">
            <input
              aria-label="Nama satuan baru"
              v-model="newUnitName"
              type="text"
              required
              placeholder="Contoh: LITER, PACK, ROLL, TUBE"
              class="min-w-0 flex-1 px-3 py-1.5 text-[13px] rounded-lg border border-slate-300 bg-white uppercase"
            />
            <button
              type="submit"
              :disabled="catalogBusy"
              class="ui-btn ui-btn-primary"
            >
              + Simpan Satuan
            </button>
          </form>
        </div>

        <!-- Unit List Table -->
        <div class="border-y border-slate-200">
          <div class="px-3 py-2 bg-slate-50 border-b border-slate-200 flex items-center justify-between text-xs font-semibold text-slate-700">
            <span>Daftar Satuan:</span>
            <span class="text-slate-500 font-normal">Menampilkan {{ filteredUnitsWithCounts.length }} dari {{ unitsList.length }} satuan</span>
          </div>

          <div class="max-h-64 overflow-x-auto overflow-y-auto">
          <table class="ui-table w-full text-left text-xs border-collapse">
            <thead class="bg-slate-50 sticky top-0 z-10 border-b border-slate-200 text-slate-700 font-semibold text-xs">
              <tr>
                <th class="py-2.5 px-3">#</th>
                <th class="py-2.5 px-3">Nama Satuan</th>
                <th class="py-2.5 px-3 text-center">Jumlah Barang</th>
                <th class="py-2.5 px-3 text-right">Aksi</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
              <tr v-if="filteredUnitsWithCounts.length === 0">
                <td colspan="4" class="py-6 text-center text-slate-500"><div class="ui-empty-state">
                  Tidak ada satuan yang cocok dengan "{{ searchUnitQuery }}".
                </div></td>
              </tr>
              <tr v-for="(u, index) in filteredUnitsWithCounts" :key="u.name" class="hover:bg-slate-50">
                <td class="py-2.5 px-3 text-slate-500 font-mono text-[13px]">{{ index + 1 }}</td>
                <td class="py-2.5 px-3 font-semibold text-slate-800 uppercase">
                  <input
                    v-if="editingUnitName === u.name"
                    aria-label="Nama satuan"
                    v-model="editUnitInput"
                    class="px-2 py-0.5 border rounded-lg text-[13px] w-full uppercase"
                    @keyup.enter="saveEditUnit(u.name)"
                  />
                  <span v-else>{{ u.name }}</span>
                </td>
                <td class="py-2.5 px-3 text-center">
                  <span class="text-slate-700 font-semibold tabular-nums">{{ u.count }}</span>
                </td>
                <td class="py-2.5 px-3 text-right">
                  <div class="inline-flex items-center gap-1.5">
                    <button
                      v-if="editingUnitName === u.name"
                      type="button"
                      class="ui-btn ui-btn-tonal ui-btn-sm"
                      @click="saveEditUnit(u.name)"
                    >
                      Simpan
                    </button>
                    <button
                      v-else
                      type="button"
                      class="ui-icon-btn ui-btn-ghost"
                      title="Edit Satuan"
                      :aria-label="`Edit satuan ${u.name}`"
                      @click="startEditUnit(u.name)"
                    >
                      <Edit class="w-3.5 h-3.5" />
                    </button>
                    <button
                      type="button"
                      class="ui-icon-btn ui-btn-danger-ghost"
                      title="Hapus Satuan"
                      :aria-label="`Hapus satuan ${u.name}`"
                      @click="deleteUnit(u.name, u.count)"
                    >
                      <Trash2 class="w-3.5 h-3.5" />
                    </button>
                  </div>
                </td>
              </tr>
            </tbody>
          </table>
          </div>
        </div>
      </div>

      <template #footer>
        <button
          type="button"
          class="ui-btn ui-btn-secondary"
          @click="unitModalOpen = false"
        >
          Tutup
        </button>
      </template>
    </Modal>

    <!-- ======================================================== -->
    <!-- MODAL 4: TAMBAH / EDIT BARANG                             -->
    <!-- ======================================================== -->
    <Modal
      v-model="productModalOpen"
      :title="editingProduct ? 'Edit Data Barang' : 'Tambah Barang Baru'"
      :subtitle="editingProduct ? `ID / SKU: ${editingProduct.sku}` : 'Daftarkan item material atau produk baru ke persediaan'"
      size="lg"
    >
      <form class="space-y-4 text-xs" @submit.prevent="saveProduct">
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
          <div>
            <label for="warehouse-product-4" class="block font-semibold text-slate-700 mb-1">ID / SKU Barang</label>
            <input id="warehouse-product-4"
              v-model="prodForm.sku"
              :readonly="!!editingProduct"
              required
              placeholder="Contoh: A00000002 atau BRG-001"
              class="w-full px-3 py-2 border rounded-lg font-mono"
            />
          </div>

          <div>
            <label for="warehouse-product-5" class="block font-semibold text-slate-700 mb-1">Status Barang</label>
            <select id="warehouse-product-5" :value="Number(prodForm.stock) <= 0 ? 'Habis' : Number(prodForm.stock) <= Number(prodForm.min_stock) ? 'Menipis' : 'Tersedia'" disabled class="w-full px-3 py-2 border rounded-lg bg-slate-50 text-slate-700">
              <option value="Tersedia">Tersedia</option>
              <option value="Menipis">Menipis</option>
              <option value="Habis">Habis</option>
            </select>
            <p class="mt-1 text-[13px] text-slate-500">Status dihitung dari stok fisik dan batas minimum.</p>
          </div>
        </div>

        <div>
          <label for="warehouse-product-6" class="block font-semibold text-slate-700 mb-1">Nama Barang / Material</label>
          <input id="warehouse-product-6"
            v-model="prodForm.name"
            required
            placeholder="Nama lengkap barang spesifik"
            class="w-full px-3 py-2 border rounded-lg"
          />
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
          <div>
            <label for="warehouse-product-7" class="block font-semibold text-slate-700 mb-1">Kategori</label>
            <input id="warehouse-product-7"
              v-model="prodForm.category"
              list="cat-datalist"
              required
              placeholder="Pilih atau ketik kategori"
              class="w-full px-3 py-2 border rounded-lg"
            />
            <datalist id="cat-datalist">
              <option v-for="c in categoriesList" :key="c" :value="c" />
            </datalist>
          </div>

          <div>
            <label for="warehouse-product-8" class="block font-semibold text-slate-700 mb-1">Satuan</label>
            <input id="warehouse-product-8"
              v-model="prodForm.unit"
              list="unit-datalist"
              required
              placeholder="KG, UNIT, BUAH, PCS, DUS..."
              class="w-full px-3 py-2 border rounded-lg uppercase"
            />
            <datalist id="unit-datalist">
              <option v-for="u in unitsList" :key="u" :value="u" />
            </datalist>
          </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
          <div>
            <label for="warehouse-product-9" class="block font-semibold text-slate-700 mb-1">Stok Persediaan</label>
            <input id="warehouse-product-9"
              v-model.number="prodForm.stock"
              type="number"
              min="0"
              class="w-full px-3 py-2 border rounded-lg text-right font-mono"
            />
          </div>
          <div>
            <label for="warehouse-product-10" class="block font-semibold text-slate-700 mb-1">Harga Beli Terakhir (Rp)</label>
            <input id="warehouse-product-10"
              v-model.number="prodForm.last_buy_price"
              type="number"
              min="0"
              class="w-full px-3 py-2 border rounded-lg text-right font-mono"
            />
          </div>
          <div>
            <label for="warehouse-product-11" class="block font-semibold text-slate-700 mb-1">HPP (Rp)</label>
            <input id="warehouse-product-11"
              v-model.number="prodForm.hpp"
              type="number"
              min="0"
              class="w-full px-3 py-2 border rounded-lg text-right font-mono"
            />
          </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
          <div>
            <label for="warehouse-product-12" class="block font-semibold text-slate-700 mb-1">Harga Jual (Rp)</label>
            <input id="warehouse-product-12"
              v-model.number="prodForm.sell_price"
              type="number"
              min="0"
              class="w-full px-3 py-2 border rounded-lg text-right font-mono font-semibold text-slate-900"
            />
          </div>
          <div>
            <label for="warehouse-product-13" class="block font-semibold text-slate-700 mb-1">Batas Minimum Stok</label>
            <input id="warehouse-product-13"
              v-model.number="prodForm.min_stock"
              type="number"
              min="0"
              class="w-full px-3 py-2 border rounded-lg text-right font-mono"
            />
          </div>
        </div>

        <div>
          <label for="warehouse-product-14" class="block font-semibold text-slate-700 mb-1">Deskripsi / Sumber RKAS</label>
          <textarea id="warehouse-product-14"
            v-model="prodForm.description"
            rows="2"
            placeholder="Catatan tambahan, spesifikasi atau info sumber"
            class="w-full px-3 py-2 border rounded-lg"
          ></textarea>
        </div>

        <div class="flex justify-end gap-2.5 pt-3 border-t border-slate-200">
          <button
            type="button"
            class="ui-btn ui-btn-secondary"
            @click="productModalOpen = false"
          >
            Batal
          </button>
          <button
            type="submit"
            :disabled="catalogBusy"
            class="ui-btn ui-btn-primary"
          >
            {{ catalogBusy ? 'Menyimpan...' : 'Simpan Data Barang' }}
          </button>
        </div>
      </form>
    </Modal>

    <!-- ======================================================== -->
    <!-- MODAL 5: KONFIRMASI HAPUS                                 -->
    <!-- ======================================================== -->
    <Modal
      v-model="deleteModalOpen"
      title="Konfirmasi Arsipkan Barang"
      subtitle="Riwayat stok tetap tersimpan"
      size="sm"
    >
      <div v-if="deletingProduct" class="space-y-3 text-xs">
        <p class="text-slate-600">
          Arsipkan barang berikut dari katalog aktif? Stok dan riwayatnya tetap tersimpan.
        </p>
        <div class="pt-3 border-t border-slate-200">
          <div class="font-mono font-semibold text-rose-700">{{ deletingProduct.sku }}</div>
          <div class="font-semibold text-slate-800 text-sm mt-0.5">{{ deletingProduct.name }}</div>
          <div class="text-xs text-slate-500 mt-1">{{ deletingProduct.category }} • Satuan: {{ deletingProduct.unit }}</div>
        </div>
      </div>

      <template #footer>
        <div class="flex items-center justify-end gap-2">
          <button
            type="button"
            class="ui-btn ui-btn-secondary"
            @click="deleteModalOpen = false"
          >
            Batal
          </button>
          <button
            type="button"
            :disabled="catalogBusy"
            class="ui-btn ui-btn-danger"
            @click="executeDelete"
          >
            {{ catalogBusy ? 'Mengarsipkan...' : 'Arsipkan Barang' }}
          </button>
        </div>
      </template>
    </Modal>
  </AppLayout>
</template>

<script setup>
import { ref, computed, onMounted, watch } from 'vue';
import AppLayout from '../../components/layout/AppLayout.vue';
import StatusBadge from '../../components/common/StatusBadge.vue';
import Modal from '../../components/common/Modal.vue';
import { store } from '../../stores/mockData';
import { useToast } from '../../services/toast';
import api from '../../services/api';
import readXlsxFile from 'read-excel-file/browser';
import writeXlsxFile from 'write-excel-file/browser';
import {
  Package,
  FileSpreadsheet,
  Tags,
  Flag,
  Plus,
  Search,
  RotateCcw,
  Download,
  UploadCloud,
  FileDown,
  CheckCircle2,
  AlertTriangle,
  AlertCircle,
  Edit,
  Trash2,
  Check,
  X,
  RefreshCw,
  ArrowUp,
  ArrowDown,
  ArrowUpDown,
  Archive,
} from 'lucide-vue-next';

const toast = useToast();

// Main In-Memory Catalog State (holds all items for instant reactive filtering)
const isLoading = ref(false);
const catalogOffline = ref(false);
const catalogBusy = ref(false);
const catalogError = error => Object.values(error.response?.data?.errors || {}).flat().join(' ') || error.response?.data?.message || error.message || 'Perubahan belum tersimpan di server.';
async function saveCatalog(change) {
  if (catalogBusy.value) return false;
  if (catalogOffline.value) { toast.error('Katalog contoh hanya dapat dibaca. Muat ulang data server sebelum menyimpan perubahan.'); return false; }
  catalogBusy.value = true;
  try { await change(); return true; }
  catch (error) { toast.error(catalogError(error)); return false; }
  finally { catalogBusy.value = false; }
}
const allCatalogProducts = ref([]);
const archivedCatalogProducts = ref([]);
const archivedTotalCount = ref(0);
const viewingArchived = ref(false);

// Filters
const searchQuery = ref('');
const selectedCategory = ref('');
const selectedUnit = ref('');
const selectedStatus = ref('');

// Sorting
const productColumns = [
  { key: 'sku', label: 'ID', align: 'text-left' },
  { key: 'name', label: 'Nama Barang', align: 'text-left' },
  { key: 'category', label: 'Kategori', align: 'text-left' },
  { key: 'unit', label: 'Satuan', align: 'text-center' },
  { key: 'stock', label: 'Stok', align: 'text-right' },
  { key: 'last_buy_price', label: 'Harga Beli Terakhir', align: 'text-right' },
  { key: 'hpp', label: 'HPP', align: 'text-right' },
  { key: 'sell_price', label: 'Harga Jual', align: 'text-right' },
];
const sortBy = ref('sku');
const sortDir = ref('asc');

// Pagination
const currentPage = ref(1);
const perPage = ref(10);

// Categories & Units Lists
const categoriesList = ref([]);
const unitsList = ref([]);

// Modals State
const importModalOpen = ref(false);
const categoryModalOpen = ref(false);
const unitModalOpen = ref(false);
const productModalOpen = ref(false);
const deleteModalOpen = ref(false);

// Modal Search Bars
const searchCategoryQuery = ref('');
const searchUnitQuery = ref('');
const previewSearch = ref('');
const validationSearch = ref('');

// Add / Edit Product Form
const editingProduct = ref(null);
const deletingProduct = ref(null);
const prodForm = ref({
  sku: '',
  name: '',
  category: '',
  unit: 'PCS',
  stock: 0,
  min_stock: 10,
  last_buy_price: 0,
  hpp: 0,
  sell_price: 0,
  status: 'Tersedia',
  description: '',
});

// Category & Unit Edit State
const newCategoryName = ref('');
const editingCatName = ref(null);
const editCatInput = ref('');

const newUnitName = ref('');
const editingUnitName = ref(null);
const editUnitInput = ref('');

// Import Excel Wizard State
const importStep = ref(1);
const isDragging = ref(false);
const uploadedFileName = ref('');
const uploadedFileSize = ref('');
const parsedExcelData = ref([]);
const duplicateMode = ref('update'); // 'update', 'skip', 'auto_id'
const validationFilter = ref('all');
const validatedRows = ref([]);
const isSavingImport = ref(false);

// ========================================================
// CORE INSTANT REACTIVE SEARCH & FILTER ENGINE
// ========================================================
function applyCatalogFilters(sourceList, { includeStatus = true } = {}) {
  let list = sourceList;

  if (searchQuery.value && searchQuery.value.trim()) {
    const words = searchQuery.value.toLowerCase().trim().split(/\s+/).filter(Boolean);
    list = list.filter((p) => {
      const fullText = `${p.sku || ''} ${p.name || ''} ${p.category || ''} ${p.unit || ''} ${p.description || ''}`.toLowerCase();
      return words.every((w) => fullText.includes(w));
    });
  }

  if (selectedCategory.value) {
    list = list.filter((p) => p.category === selectedCategory.value);
  }

  if (selectedUnit.value) {
    list = list.filter((p) => (p.unit || '').toUpperCase() === selectedUnit.value.toUpperCase());
  }

  if (includeStatus && selectedStatus.value) {
    list = list.filter((p) => (p.status || 'Tersedia') === selectedStatus.value);
  }

  return [...list].sort((a, b) => {
    let va = a[sortBy.value] ?? '';
    let vb = b[sortBy.value] ?? '';
    if (sortBy.value === 'stock' || sortBy.value === 'last_buy_price' || sortBy.value === 'hpp' || sortBy.value === 'sell_price') {
      va = Number(va) || 0;
      vb = Number(vb) || 0;
      return sortDir.value === 'asc' ? va - vb : vb - va;
    }
    return sortDir.value === 'asc'
      ? String(va).localeCompare(String(vb), undefined, { numeric: true })
      : String(vb).localeCompare(String(va), undefined, { numeric: true });
  });
}

// Strict active-only catalog list used for active view AND Excel export (never includes archived products)
const activeFilteredProducts = computed(() => {
  const activeOnly = allCatalogProducts.value.filter((p) => !p.deleted_at && !p.is_archived);
  return applyCatalogFilters(activeOnly, { includeStatus: true });
});

const filteredProducts = computed(() => {
  if (viewingArchived.value) {
    return applyCatalogFilters(archivedCatalogProducts.value, { includeStatus: false });
  }
  return activeFilteredProducts.value;
});

const totalItems = computed(() => filteredProducts.value.length);
const totalStockSum = computed(() => filteredProducts.value.reduce((sum, p) => sum + (Number(p.stock) || 0), 0));
const totalPages = computed(() => Math.max(1, Math.ceil(totalItems.value / perPage.value)));

const paginatedProducts = computed(() => {
  const start = (currentPage.value - 1) * perPage.value;
  return filteredProducts.value.slice(start, start + perPage.value);
});

const paginationInfo = computed(() => {
  if (totalItems.value === 0) return { from: 0, to: 0 };
  const from = (currentPage.value - 1) * perPage.value + 1;
  const to = Math.min(currentPage.value * perPage.value, totalItems.value);
  return { from, to };
});

const visiblePages = computed(() => {
  const total = totalPages.value;
  const current = currentPage.value;
  if (total <= 7) {
    return Array.from({ length: total }, (_, i) => i + 1);
  }
  const pages = [];
  pages.push(1);
  if (current > 3) pages.push('...');
  const start = Math.max(2, current - 1);
  const end = Math.min(total - 1, current + 1);
  for (let i = start; i <= end; i++) pages.push(i);
  if (current < total - 2) pages.push('...');
  pages.push(total);
  return pages;
});

// Search Bar Event Handlers
const onSearchInput = () => {
  currentPage.value = 1;
};

const clearSearch = () => {
  searchQuery.value = '';
  currentPage.value = 1;
};

const onFilterChange = () => {
  currentPage.value = 1;
};

const handleSearch = () => {
  currentPage.value = 1;
};

const handleReset = () => {
  searchQuery.value = '';
  selectedCategory.value = '';
  selectedUnit.value = '';
  selectedStatus.value = '';
  sortBy.value = 'sku';
  sortDir.value = 'asc';
  currentPage.value = 1;
};

const toggleSort = (col) => {
  if (sortBy.value === col) {
    sortDir.value = sortDir.value === 'asc' ? 'desc' : 'asc';
  } else {
    sortBy.value = col;
    sortDir.value = 'asc';
  }
  currentPage.value = 1;
};

const goToPage = (page) => {
  if (page < 1 || page > totalPages.value) return;
  currentPage.value = page;
};

const handlePerPageChange = () => {
  currentPage.value = 1;
};

// ========================================================
// CATEGORIES & UNITS MANAGEMENT WITH SEARCH
// ========================================================
const categoriesWithCounts = computed(() => {
  return categoriesList.value.map((catName) => {
    const count = allCatalogProducts.value.filter((p) => p.category === catName).length;
    return { name: catName, count };
  });
});

const filteredCategoriesWithCounts = computed(() => {
  if (!searchCategoryQuery.value.trim()) return categoriesWithCounts.value;
  const q = searchCategoryQuery.value.toLowerCase().trim();
  return categoriesWithCounts.value.filter((c) => c.name.toLowerCase().includes(q));
});

const unitsWithCounts = computed(() => {
  return unitsList.value.map((unitName) => {
    const count = allCatalogProducts.value.filter((p) => (p.unit || '').toUpperCase() === unitName.toUpperCase()).length;
    return { name: unitName, count };
  });
});

const filteredUnitsWithCounts = computed(() => {
  if (!searchUnitQuery.value.trim()) return unitsWithCounts.value;
  const q = searchUnitQuery.value.toLowerCase().trim();
  return unitsWithCounts.value.filter((u) => u.name.toLowerCase().includes(q));
});

// Category Actions
const createCategory = async () => {
  const name = newCategoryName.value.trim();
  if (!name || !await saveCatalog(() => api.post('/products/categories', { name }))) return;
  categoriesList.value = [...new Set([...categoriesList.value, name])].sort();
  newCategoryName.value = '';
  toast.success('Kategori berhasil disimpan di server.');
};

const startEditCategory = (catName) => {
  editingCatName.value = catName;
  editCatInput.value = catName;
};

const saveEditCategory = async (oldName) => {
  const name = editCatInput.value.trim();
  if (!name || name === oldName) { editingCatName.value = null; return; }
  const ok = await saveCatalog(async () => {
    const { data } = await api.get('/products/categories');
    const record = data.data.find(item => item.name === oldName);
    if (!record) throw new Error('Kategori belum tersimpan di server. Muat ulang katalog.');
    await api.put('/products/categories/' + record.id, { name });
  });
  if (!ok) return;
  await initializeCatalog(); editingCatName.value = null;
  toast.success('Kategori berhasil diperbarui di server.');
};

const deleteCategory = async (name, count) => {
  if (count > 0) { toast.error('Kategori masih digunakan oleh barang.'); return; }
  const ok = await saveCatalog(async () => {
    const { data } = await api.get('/products/categories');
    const record = data.data.find(item => item.name === name);
    if (!record) throw new Error('Kategori tidak ditemukan di server.');
    await api.delete('/products/categories/' + record.id);
  });
  if (!ok) return;
  categoriesList.value = categoriesList.value.filter(item => item !== name);
  toast.success('Kategori berhasil dihapus di server.');
};

// Unit Actions
const createUnit = async () => {
  const name = newUnitName.value.trim().toUpperCase();
  if (!name || !await saveCatalog(() => api.post('/products/units', { name }))) return;
  unitsList.value = [...new Set([...unitsList.value, name])].sort();
  newUnitName.value = ''; toast.success('Satuan berhasil disimpan di server.');
};

const startEditUnit = (unitName) => {
  editingUnitName.value = unitName;
  editUnitInput.value = unitName;
};

const saveEditUnit = async (oldName) => {
  const name = editUnitInput.value.trim().toUpperCase();
  if (!name || name === oldName) { editingUnitName.value = null; return; }
  const ok = await saveCatalog(async () => {
    const { data } = await api.get('/products/units');
    const record = data.data.find(item => item.name === oldName);
    if (!record) throw new Error('Satuan belum tersimpan di server.');
    await api.put('/products/units/' + record.id, { name });
  });
  if (!ok) return;
  await initializeCatalog(); editingUnitName.value = null;
  toast.success('Satuan berhasil diperbarui di server.');
};

const deleteUnit = async (name, count) => {
  if (count > 0) { toast.error('Satuan masih digunakan oleh barang.'); return; }
  const ok = await saveCatalog(async () => {
    const { data } = await api.get('/products/units');
    const record = data.data.find(item => item.name === name);
    if (!record) throw new Error('Satuan tidak ditemukan di server.');
    await api.delete('/products/units/' + record.id);
  });
  if (!ok) return;
  unitsList.value = unitsList.value.filter(item => item !== name);
  toast.success('Satuan berhasil dihapus di server.');
};

// ========================================================
// ADD / EDIT / DELETE PRODUCT ACTIONS
// ========================================================
const openAddModal = () => {
  editingProduct.value = null;
  prodForm.value = {
    sku: `A${String(allCatalogProducts.value.length + 2).padStart(8, '0')}`,
    name: '',
    category: categoriesList.value[0] || 'Umum',
    unit: 'PCS',
    stock: 0,
    min_stock: 10,
    last_buy_price: 0,
    hpp: 0,
    sell_price: 0,
    status: 'Tersedia',
    description: '',
  };
  productModalOpen.value = true;
};

const openEditModal = (p) => {
  editingProduct.value = p;
  prodForm.value = {
    sku: p.sku,
    name: p.name,
    category: p.category,
    unit: p.unit,
    stock: p.stock ?? 0,
    min_stock: p.min_stock ?? 10,
    last_buy_price: p.last_buy_price ?? 0,
    hpp: p.hpp ?? 0,
    sell_price: p.sell_price ?? p.price ?? 0,
    status: p.status || 'Tersedia',
    description: p.description || '',
  };
  productModalOpen.value = true;
};

const saveProduct = async () => {
  const payload = { ...prodForm.value };
  const ok = await saveCatalog(async () => {
    if (editingProduct.value) {
      if (!editingProduct.value.id) throw new Error('Barang belum tersimpan di server. Muat ulang katalog.');
      await api.put('/products/' + editingProduct.value.id, payload);
    } else await api.post('/products', payload);
  });
  if (!ok) return;
  await initializeCatalog(); productModalOpen.value = false;
  toast.success('Data barang berhasil disimpan di server.');
};

const confirmDelete = (p) => {
  deletingProduct.value = p;
  deleteModalOpen.value = true;
};

const executeDelete = async () => {
  const product = deletingProduct.value;
  if (!product) return;
  const ok = await saveCatalog(async () => {
    if (!product.id) throw new Error('Barang belum tersimpan di server. Muat ulang katalog.');
    await api.delete('/products/' + product.id);
  });
  if (!ok) return;
  await initializeCatalog();
  if (viewingArchived.value) await loadArchivedCatalog();
  deleteModalOpen.value = false;
  deletingProduct.value = null;
  toast.success('Barang berhasil diarsipkan di server.');
};

const loadArchivedCatalog = async () => {
  if (catalogOffline.value) {
    archivedCatalogProducts.value = [];
    return;
  }
  isLoading.value = true;
  try {
    const { data } = await api.get('/products', { params: { archived: 1, per_page: 5000 } });
    if (data?.success && Array.isArray(data.data)) {
      archivedCatalogProducts.value = data.data.map(item => ({
        ...item,
        is_archived: true,
        price: Number(item.sell_price ?? item.price ?? 0),
        minStock: item.min_stock ?? item.minStock ?? 10,
      }));
      archivedTotalCount.value = Number(data.meta?.archived_total ?? archivedCatalogProducts.value.length);
    }
  } catch (error) {
    toast.error(catalogError(error));
  } finally {
    isLoading.value = false;
  }
};

const toggleArchivedView = async () => {
  viewingArchived.value = !viewingArchived.value;
  currentPage.value = 1;
  if (viewingArchived.value) {
    selectedStatus.value = '';
    await loadArchivedCatalog();
  }
};

const setActiveView = () => {
  viewingArchived.value = false;
  currentPage.value = 1;
};

const restoreProduct = async (product) => {
  if (!product?.id) return;
  const ok = await saveCatalog(async () => {
    await api.post(`/products/${product.id}/restore`);
  });
  if (!ok) return;
  await Promise.all([initializeCatalog(), loadArchivedCatalog()]);
  toast.success(`Barang ${product.sku} berhasil dipulihkan ke katalog aktif.`);
};

// ========================================================
// IMPORT EXCEL LOGIC & WIZARD
// ========================================================
const openImportModal = () => {
  importStep.value = 1;
  parsedExcelData.value = [];
  uploadedFileName.value = '';
  uploadedFileSize.value = '';
  validatedRows.value = [];
  previewSearch.value = '';
  validationSearch.value = '';
  validationFilter.value = 'all';
  importModalOpen.value = true;
};

const downloadOfficialTemplate = () => {
  try {
    toast.info('Menyiapkan file template data barang...');
    const link = document.createElement('a');
    link.href = '/templates/data_barang_template (2).xlsx';
    link.setAttribute('download', 'data_barang_template (2).xlsx');
    document.body.appendChild(link);
    link.click();
    document.body.removeChild(link);
    toast.success('Template data barang resmi berhasil didownload.');
  } catch {
    downloadBlankTemplate();
  }
};

const downloadBlankTemplate = () => {
  const wsData = [
    [
      'ID Barang',
      'Kategori',
      'Nama Barang',
      'Deskripsi',
      'Satuan',
      'Stok',
      'Harga Beli Terakhir',
      'HPP',
      'Harga Jual',
      'Tanggal Dibuat',
      'Update Oleh',
      'Tanggal Update',
    ],
    [
      'A00000002',
      'Laboratorium & Bahan Kimia',
      'Abate',
      'Sumber: Standar Pengadaan RKAS 2026',
      'KG',
      52,
      79800,
      83300,
      99725,
      '2026-10-01 06:04:19',
      'SYSTEM',
      '2026-10-01 06:04:19',
    ],
    [
      'A00000003',
      'Elektronik, Komputer & Peralatan Listrik',
      'Ac Split',
      'Sumber: Standar Pengadaan RKAS 2026',
      'UNIT',
      5,
      10079000,
      10382500,
      12143400,
      '2026-10-01 06:04:19',
      'SYSTEM',
      '2026-10-01 06:04:19',
    ],
  ];

  const rows = wsData.map((row, rowIdx) =>
    row.map((cell) => ({
      value: cell,
      fontWeight: rowIdx === 0 ? 'bold' : undefined,
      type: typeof cell === 'number' ? Number : String,
    })),
  );
  const columns = [14, 30, 35, 45, 10, 10, 18, 15, 18, 20, 14, 20].map((width) => ({ width }));
  writeXlsxFile(rows, { columns, sheet: 'Data Barang', fileName: 'template_kosong_data_barang.xlsx' })
    .then(() => toast.success('Template Excel kosong berhasil didownload.'))
    .catch(() => toast.error('Gagal membuat file template Excel.'));
};


const handleFileSelect = (e) => {
  const file = e.target.files?.[0];
  if (file) processExcelFile(file);
};

const handleFileDrop = (e) => {
  isDragging.value = false;
  const file = e.dataTransfer.files?.[0];
  if (file) processExcelFile(file);
};

const parseCsvRows = (rawText) => {
  const rows = [];
  let row = [];
  let cell = '';
  let inQuotes = false;
  const text = String(rawText || '').replace(/^\uFEFF/, '');
  for (let i = 0; i < text.length; i++) {
    const ch = text[i];
    if (inQuotes) {
      if (ch === '"') {
        if (text[i + 1] === '"') {
          cell += '"';
          i++;
        } else {
          inQuotes = false;
        }
      } else {
        cell += ch;
      }
    } else if (ch === '"') {
      inQuotes = true;
    } else if (ch === ',') {
      row.push(cell.trim());
      cell = '';
    } else if (ch === '\r' || ch === '\n') {
      if (ch === '\r' && text[i + 1] === '\n') i++;
      row.push(cell.trim());
      if (row.some((c) => c !== '')) rows.push(row);
      row = [];
      cell = '';
    } else {
      cell += ch;
    }
  }
  row.push(cell.trim());
  if (row.some((c) => c !== '')) rows.push(row);
  return rows;
};

const processExcelFile = async (file) => {
  uploadedFileName.value = file.name;
  uploadedFileSize.value = ` KB`;

  try {
    let json = [];
    if (file.name.toLowerCase().endsWith('.csv')) {
      const text = await file.text();
      json = parseCsvRows(text);
    } else {
      const parsedSheets = await readXlsxFile(file);
      json = Array.isArray(parsedSheets?.[0]?.data) ? parsedSheets[0].data : parsedSheets;
    }

    if (json.length <= 1) {
      toast.error('File Excel kosong atau tidak memiliki baris data.');
      return;
    }

    // Map headers
    const headers = json[0].map((h) => String(h || '').trim().toLowerCase());
    const findColIdx = (keywords) => {
      return headers.findIndex((h) => keywords.some((k) => h.includes(k)));
    };

    const skuIdx = findColIdx(['id barang', 'id', 'sku', 'kode']);
    const catIdx = findColIdx(['kategori', 'category']);
    const nameIdx = findColIdx(['nama barang', 'nama', 'material', 'item']);
    const descIdx = findColIdx(['deskripsi', 'keterangan', 'sumber', 'spesifikasi']);
    const unitIdx = findColIdx(['satuan', 'unit']);
    const stockIdx = findColIdx(['stok', 'stock', 'qty']);
    const buyIdx = findColIdx(['harga beli terakhir', 'harga beli', 'beli terakhir', 'beli']);
    const hppIdx = findColIdx(['hpp', 'harga pokok']);
    let sellIdx = findColIdx(['harga jual', 'harga_jual', 'jual']);
    if (sellIdx === -1) sellIdx = findColIdx(['harga', 'price']);
    const statusIdx = findColIdx(['status']);

    const parsed = [];
    for (let r = 1; r < json.length; r++) {
      const row = json[r];
      if (!row || row.length === 0) continue;

      const sku = String(skuIdx !== -1 ? row[skuIdx] || '' : `A${String(r).padStart(8, '0')}`).trim();
      const name = String(nameIdx !== -1 ? row[nameIdx] || '' : '').trim();
      const category = String(catIdx !== -1 ? row[catIdx] || '' : 'Umum').trim();
      const unit = String(unitIdx !== -1 ? row[unitIdx] || 'PCS' : 'PCS').trim().toUpperCase();
      const desc = descIdx !== -1 && row[descIdx] ? String(row[descIdx]).trim() : '';

      const parseNum = (val) => {
        if (!val) return 0;
        if (typeof val === 'number') return val;
        const clean = String(val).replace(/[^0-9.-]/g, '');
        return parseFloat(clean) || 0;
      };

      const stock = parseInt(parseNum(stockIdx !== -1 ? row[stockIdx] : 0));
      const lastBuy = parseNum(buyIdx !== -1 ? row[buyIdx] : 0);
      const hpp = parseNum(hppIdx !== -1 ? row[hppIdx] : 0);
      const sellPrice = parseNum(sellIdx !== -1 ? row[sellIdx] : 0);
      const status = statusIdx !== -1 && row[statusIdx] ? String(row[statusIdx]).trim() : (stock > 0 ? 'Tersedia' : 'Habis');

      if (name) {
        parsed.push({
          sku,
          name,
          category,
          unit,
          description: desc,
          stock,
          min_stock: 10,
          last_buy_price: lastBuy,
          hpp,
          sell_price: sellPrice,
          status,
        });
      }
    }

    parsedExcelData.value = parsed;
    toast.success(`Berhasil membaca ${parsed.length} data barang dari Excel.`);
    importStep.value = 3;
  } catch {
    toast.error('Gagal membaca file Excel. Pastikan format file sesuai.');
  }
};

const loadSampleRkasData = async () => {
  try {
    const { data: json } = await api.get('/products/rkas-seed');
    if (Array.isArray(json?.products)) {
      parsedExcelData.value = json.products;
      uploadedFileName.value = 'data_barang_template (2).xlsx';
      uploadedFileSize.value = '186.9 KB';
      toast.success(`Berhasil memuat ${json.products.length.toLocaleString('id-ID')} data RKAS resmi.`);
      importStep.value = 3;
    }
  } catch (err) {
    toast.error('Gagal memuat template RKAS lokal.');
  }
};

const detectedCategoriesCount = computed(() => {
  const set = new Set(parsedExcelData.value.map((p) => p.category).filter(Boolean));
  return set.size;
});

const detectedUnitsCount = computed(() => {
  const set = new Set(parsedExcelData.value.map((p) => p.unit).filter(Boolean));
  return set.size;
});

const detectedDuplicatesCount = computed(() => {
  const existingSet = new Set(allCatalogProducts.value.map((p) => p.sku));
  return parsedExcelData.value.filter((p) => existingSet.has(p.sku)).length;
});

// Search within Preview data
const filteredPreviewRows = computed(() => {
  let list = parsedExcelData.value;
  if (previewSearch.value && previewSearch.value.trim()) {
    const words = previewSearch.value.toLowerCase().trim().split(/\s+/).filter(Boolean);
    list = list.filter((p) => {
      const text = `${p.sku || ''} ${p.name || ''} ${p.category || ''} ${p.unit || ''}`.toLowerCase();
      return words.every((w) => text.includes(w));
    });
  }
  return list;
});

// Step 4 Validation Engine
const runValidationAndProceed = () => {
  const existingMap = new Map();
  allCatalogProducts.value.forEach((p) => existingMap.set(p.sku, p));

  const validated = parsedExcelData.value.map((item) => {
    const errors = [];
    const warnings = [];

    if (!item.name || !item.name.trim()) {
      errors.push('Nama Barang wajib diisi.');
    }
    if (!item.unit || !item.unit.trim()) {
      errors.push('Satuan wajib diisi.');
    }
    if (!item.category || !item.category.trim()) {
      errors.push('Kategori wajib diisi.');
    }

    if (item.stock < 0) {
      errors.push('Stok tidak boleh negatif.');
    }

    if (existingMap.has(item.sku)) {
      if (duplicateMode.value === 'update') {
        warnings.push('ID sudah ada (Akan diperbarui).');
      } else if (duplicateMode.value === 'skip') {
        warnings.push('ID sudah ada (Akan dilewati).');
      } else {
        warnings.push('ID sudah ada (Akan di-generate SKU baru).');
      }
    }

    let status = 'valid';
    let message = 'Siap disimpan';

    if (errors.length > 0) {
      status = 'error';
      message = errors.join('; ');
    } else if (warnings.length > 0) {
      status = 'warning';
      message = warnings.join('; ');
    }

    return {
      ...item,
      validationStatus: status,
      validationMessage: message,
    };
  });

  validatedRows.value = validated;
  importStep.value = 4;
};

const validationStats = computed(() => {
  const validCount = validatedRows.value.filter((r) => r.validationStatus === 'valid' || r.validationStatus === 'warning').length;
  const duplicateCount = validatedRows.value.filter((r) => r.validationStatus === 'warning').length;
  const errorCount = validatedRows.value.filter((r) => r.validationStatus === 'error').length;
  return { validCount, duplicateCount, errorCount };
});

// Search within Validation rows
const filteredValidatedRows = computed(() => {
  let list = validatedRows.value;
  if (validationFilter.value === 'valid') {
    list = list.filter((r) => r.validationStatus !== 'error');
  } else if (validationFilter.value === 'error') {
    list = list.filter((r) => r.validationStatus === 'error');
  }

  if (validationSearch.value && validationSearch.value.trim()) {
    const words = validationSearch.value.toLowerCase().trim().split(/\s+/).filter(Boolean);
    list = list.filter((r) => {
      const text = `${r.sku || ''} ${r.name || ''} ${r.category || ''} ${r.unit || ''} ${r.validationMessage || ''}`.toLowerCase();
      return words.every((w) => text.includes(w));
    });
  }

  return list;
});

// Save Imported Data
const saveImportedData = async () => {
  if (isSavingImport.value) return;
  const items = validatedRows.value.filter(item => item.validationStatus !== 'error');
  if (!items.length) { toast.error('Tidak ada baris valid untuk disimpan.'); return; }
  isSavingImport.value = true;
  let message = '';
  const ok = await saveCatalog(async () => {
    const { data } = await api.post('/products/import', { items, duplicate_mode: duplicateMode.value });
    message = data.message;
  });
  isSavingImport.value = false;
  if (!ok) return;
  await initializeCatalog(); importModalOpen.value = false; currentPage.value = 1;
  toast.success(message || 'Impor berhasil disimpan di server.');
};

// Export to Excel (Strictly Active Catalog Only — Archived Items Excluded)
const exportToExcel = async () => {
  const exportItems = activeFilteredProducts.value.filter((p) => !p.deleted_at && !p.is_archived);
  if (exportItems.length === 0) {
    toast.error('Tidak ada data barang aktif untuk diexport.');
    return;
  }

  const headerRow = [
    'ID Barang',
    'Kategori',
    'Nama Barang',
    'Deskripsi',
    'Satuan',
    'Stok',
    'Harga Beli Terakhir',
    'HPP',
    'Harga Jual',
    'Status',
  ].map((value) => ({ value, fontWeight: 'bold', type: String }));

  const dataRows = exportItems.map((p) => [
    { value: String(p.sku || ''), type: String },
    { value: String(p.category || ''), type: String },
    { value: String(p.name || ''), type: String },
    { value: String(p.description || ''), type: String },
    { value: String(p.unit || ''), type: String },
    { value: Number(p.stock || 0), type: Number },
    { value: Number(p.last_buy_price || 0), type: Number },
    { value: Number(p.hpp || 0), type: Number },
    { value: Number(p.sell_price || p.price || 0), type: Number },
    { value: String(p.status || 'Tersedia'), type: String },
  ]);

  const columns = [14, 30, 40, 35, 10, 10, 18, 15, 18, 12].map((width) => ({ width }));
  const dateStr = new Date().toISOString().slice(0, 10).replace(/-/g, '');
  try {
    await writeXlsxFile([headerRow, ...dataRows], {
      columns,
      sheet: 'Data Barang',
      fileName: `Data_Barang_Export_${dateStr}.xlsx`,
    });
    toast.success(`Export ${exportItems.length} data barang ke Excel berhasil.`);
  } catch {
    toast.error('Gagal mengexport data barang ke Excel.');
  }
};

// Initialize Catalog Data (Real-time synchronization with store.products)
const initializeCatalog = async () => {
  isLoading.value = true;
  let serverCategories = [];
  let serverUnits = [];
  try {
    const [prodRes, catRes, unitRes] = await Promise.all([
      api.get('/products?per_page=5000'),
      api.get('/products/categories').catch(() => ({ data: { data: [] } })),
      api.get('/products/units').catch(() => ({ data: { data: [] } })),
    ]);
    const data = prodRes.data;
    if (!data.success || !Array.isArray(data.data)) throw new Error('Respons katalog tidak valid.');
    store.products = data.data
      .filter(item => !item.deleted_at && !item.is_archived)
      .map(item => ({ ...item, price: Number(item.sell_price ?? item.price ?? 0), minStock: item.min_stock ?? item.minStock ?? 10 }));
    archivedTotalCount.value = Number(data.meta?.archived_total ?? 0);
    serverCategories = Array.isArray(catRes.data?.data) ? catRes.data.data.map(item => item?.name).filter(Boolean) : [];
    serverUnits = Array.isArray(unitRes.data?.data) ? unitRes.data.data.map(item => String(item?.name || '').toUpperCase()).filter(Boolean) : [];
    catalogOffline.value = false;
  } catch (error) {
    catalogOffline.value = true;
    /* Retain the last visible snapshot, explicitly marked read-only; never fetch public static seed. */
  } finally {
    allCatalogProducts.value = [...store.products];
    categoriesList.value = [...new Set([...serverCategories, ...store.products.map(item => item.category).filter(Boolean)])].sort();
    unitsList.value = [...new Set([...serverUnits, ...store.products.map(item => String(item.unit || '').toUpperCase()).filter(Boolean)])].sort();
    isLoading.value = false;
  }
};

// Watch store.products for instant real-time changes (e.g. goods receipt ACC from supplier)
watch(
  () => store.products,
  (newProds) => {
    if (Array.isArray(newProds)) {
      allCatalogProducts.value = [...newProds];
    }
  },
  { deep: true }
);

onMounted(async () => {
  await initializeCatalog();
});
</script>
