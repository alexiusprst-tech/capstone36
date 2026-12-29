<template>
  <div class="portal-shell ui-scope min-h-screen flex flex-col font-sans text-slate-800 overflow-x-clip">
    <!-- TOP ENTERPRISE HEADER -->
    <header class="portal-topbar sticky top-0 z-40">
      <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 h-20 flex items-center justify-between gap-2 min-w-0">
        <!-- Logo & Portal Title -->
        <div class="flex items-center gap-3 min-w-0 flex-1">
          <AlpharoLogo theme="dark" size="sm" :show-tagline="true" class="shrink-0" />
          <div class="hidden md:block pl-4 border-l border-slate-200 min-w-0">
            <span class="text-xs font-semibold text-alpharo-600 uppercase tracking-widest flex items-center gap-1.5 truncate">
              <Truck class="w-3.5 h-3.5 shrink-0" />
              <span class="truncate">Portal Vendor & Supplier Rekanan</span>
            </span>
            <span class="hidden lg:block text-xs text-slate-500 truncate">
              Penerimaan PO, Konfirmasi Pengadaan & Pengiriman Barang CV Alpharo
            </span>
          </div>
        </div>

        <!-- Supplier Profile & Logout -->
        <div class="flex items-center gap-2 shrink-0">
          <!-- Compact Active Supplier Label -->
          <span class="hidden xl:block text-xs font-medium text-slate-600 truncate max-w-52">
            {{ currentSupplier?.name || store.currentUser?.name || 'Mitra Supplier' }}
          </span>

          <Link
            href="/supplier/notifications"
            class="ui-icon-btn ui-btn-ghost"
            title="Notifikasi Supplier"
            aria-label="Buka notifikasi supplier"
          >
            <Bell class="w-4 h-4" />
          </Link>

          <!-- Logout Button -->
          <button
            type="button"
            @click="handleLogout"
            class="ui-btn ui-btn-secondary ui-btn-sm"
            aria-label="Keluar dari portal supplier"
            title="Keluar ke Halaman Login"
          >
            <LogOut class="w-3.5 h-3.5" />
            <span class="hidden sm:inline">Keluar</span>
          </button>
        </div>
      </div>
    </header>

    <!-- HERO / SUPPLIER PROFILE CARD -->
    <div class="bg-white border-b border-slate-200/90 py-5 px-4 sm:px-6 lg:px-8 shadow-2xs">
      <div class="max-w-7xl mx-auto flex flex-col md:flex-row md:items-center justify-between gap-4">
        <div>
          <div class="flex items-center gap-2 mb-1">
            <span class="px-2.5 py-0.5 bg-alpharo-50 text-alpharo-700 font-medium text-xs rounded-md border border-alpharo-200">
              Vendor Resmi CV Alpharo Artha Jaya
            </span>
            <span class="text-xs text-slate-500 font-mono">Kode: {{ currentSupplier?.code || '-' }}</span>
          </div>
          <h1 class="text-xl sm:text-2xl font-semibold text-slate-900 tracking-tight flex items-center gap-2">
            <span>{{ currentSupplier?.name || store.currentUser?.name || 'Mitra Supplier' }}</span>
            <CheckCircle class="w-5 h-5 text-green-600 shrink-0" title="Status Rekanan Aktif & Terverifikasi" />
          </h1>
          <p class="text-xs text-slate-500 mt-1 max-w-3xl leading-relaxed">
            PIC: <strong class="text-slate-700">{{ currentSupplier?.contactPerson || 'Sales Team' }}</strong> ({{ currentSupplier?.phone || '-' }}) &bull;
            Alamat: {{ currentSupplier?.address || 'Jakarta' }} &bull; NPWP: <span class="font-mono text-slate-700">{{ currentSupplier?.npwp || '-' }}</span> &bull; Rekening: <span class="font-mono text-slate-700">{{ currentSupplier?.bankName }} {{ currentSupplier?.bankAccountNumber }} (a.n {{ currentSupplier?.bankAccountName }})</span>
          </p>
        </div>

        <!-- Direct Contact Trigger -->
        <div class="flex items-center gap-2 shrink-0">
          <a
            href="mailto:finance@alpharo.co.id?subject=Koordinasi%20PO%20Supplier"
            class="ui-btn ui-btn-secondary"
          >
            <Mail class="w-4 h-4 text-alpharo-600" />
            <span>Hubungi Finance Alpharo</span>
          </a>
        </div>
      </div>
    </div>

    <!-- MAIN BODY CONTAINER -->
    <main class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6 flex-1 w-full space-y-5">
      <!-- STATS OVERVIEW CARDS (UNBOXED CLEAN ICONS) -->
      <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 sm:gap-4">
        <!-- 1. Total PO Masuk -->
        <div class="ui-panel bg-white p-4 sm:p-5 rounded-xl border border-slate-200">
          <div class="flex items-start justify-between gap-2 mb-2">
            <span class="text-xs font-medium text-slate-500">Total PO Masuk</span>
            <ShoppingBag class="w-4 h-4 text-alpharo-600 shrink-0 mt-0.5" />
          </div>
          <div class="text-xl sm:text-2xl font-semibold tabular-nums text-slate-900">
            {{ supplierPurchases.length }}
          </div>
          <div class="text-xs text-slate-500 mt-1">Dari Finance CV Alpharo</div>
        </div>

        <!-- 2. Menunggu Konfirmasi -->
        <div class="ui-panel bg-white p-4 sm:p-5 rounded-xl border border-slate-200">
          <div class="flex items-start justify-between gap-2 mb-2">
            <span class="text-xs font-medium text-slate-500">Perlu Konfirmasi</span>
            <Clock class="w-4 h-4 text-amber-600 shrink-0 mt-0.5" />
          </div>
          <div class="text-xl sm:text-2xl font-semibold tabular-nums text-slate-900">
            {{ pendingConfirmationCount }}
          </div>
          <div class="text-xs text-amber-700 font-medium mt-1">Harap segera diverifikasi</div>
        </div>

        <!-- 3. Sedang Disiapkan / Dikirim -->
        <div class="ui-panel bg-white p-4 sm:p-5 rounded-xl border border-slate-200">
          <div class="flex items-start justify-between gap-2 mb-2">
            <span class="text-xs font-medium text-slate-500">Dalam Proses / Kirim</span>
            <Truck class="w-4 h-4 text-alpharo-600 shrink-0 mt-0.5" />
          </div>
          <div class="text-xl sm:text-2xl font-semibold tabular-nums text-slate-900">
            {{ inProgressDeliveryCount }}
          </div>
          <div class="text-xs text-slate-500 mt-1">Pengiriman ke gudang</div>
        </div>

        <!-- 4. Selesai Diterima Gudang -->
        <div class="ui-panel bg-white p-4 sm:p-5 rounded-xl border border-slate-200">
          <div class="flex items-start justify-between gap-2 mb-2">
            <span class="text-xs font-medium text-slate-500">Selesai / Diterima</span>
            <CheckCircle2 class="w-4 h-4 text-green-600 shrink-0 mt-0.5" />
          </div>
          <div class="text-xl sm:text-2xl font-semibold tabular-nums text-slate-900">
            {{ completedCount }}
          </div>
          <div class="text-xs text-green-700 font-medium mt-1">Tuntas diperiksa fisik</div>
        </div>
      </div>

      <!-- TABS NAVIGATION -->
      <div class="flex flex-wrap items-center gap-x-2 gap-y-2.5" role="group" aria-label="Menu layanan supplier">
        <button
          v-for="t in tabs"
          :key="t.key"
          type="button"
          class="ui-tab"
          :class="{ 'ui-tab-active': activeTab === t.key }"
          :aria-pressed="activeTab === t.key"
          @click="switchTab(t.key)"
        >
          <component :is="t.icon" class="w-4 h-4" />
          <span>{{ t.label }}</span>
          <span
            v-if="t.badge !== null && t.badge !== undefined"
            class="ui-count"
          >
            {{ t.badge }}
          </span>
        </button>
      </div>

      <!-- ======================================================== -->
      <!-- TAB 1: DAFTAR PESANAN PEMBELIAN MASUK (PO DARI FINANCE)    -->
      <!-- ======================================================== -->
      <section v-if="activeTab === 'orders'" class="space-y-4">
        <section aria-label="Daftar pesanan supplier" class="ui-panel @container min-w-0 rounded-xl border border-slate-200 bg-white shadow-xs">
          <header class="flex flex-col gap-3 border-b border-slate-200 bg-slate-50/70 px-4 py-3 @3xl:flex-row @3xl:items-center @3xl:justify-between">
            <div class="flex flex-wrap items-center gap-2">
              <h2 class="text-sm font-semibold text-slate-900">Pesanan Masuk</h2>
              <span class="ui-count">{{ filteredPurchases.length }}<span class="sr-only"> pesanan</span></span>
              <button
                v-if="orderSearch.trim() || statusFilter"
                type="button"
                class="ml-1 text-xs font-medium text-alpharo-600 hover:text-alpharo-700 hover:underline cursor-pointer"
                @click="orderSearch = ''; statusFilter = ''"
              >
                Reset filter
              </button>
            </div>
            <div class="grid min-w-0 gap-2 @md:grid-cols-[minmax(0,1fr)_auto]">
              <div class="relative">
                <Search aria-hidden="true" class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-slate-400" />
                <input
                  v-model="orderSearch"
                  type="text"
                  aria-label="Cari pesanan pembelian"
                  placeholder="Cari PO, faktur, atau barang…"
                  class="min-h-[36px] w-full rounded-lg border border-slate-300 bg-white py-1.5 pl-9 pr-8 text-[13px] focus:outline-hidden focus:ring-2 focus:ring-alpharo-600/20 focus:border-alpharo-600 @3xl:w-72"
                />
                <button
                  v-if="orderSearch"
                  type="button"
                  aria-label="Hapus pencarian pesanan"
                  class="ui-icon-btn ui-btn-ghost absolute right-0.5 top-1/2 -translate-y-1/2"
                  @click="orderSearch = ''"
                >
                  <X class="size-3.5" />
                </button>
              </div>
              <select
                v-model="statusFilter"
                aria-label="Filter status pesanan"
                class="min-h-[36px] rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-[13px] text-slate-700 focus:outline-hidden focus:ring-2 focus:ring-alpharo-600/20 focus:border-alpharo-600"
              >
                <option value="">Semua Status Pesanan</option>
                <option value="Menunggu Konfirmasi">Menunggu Konfirmasi</option>
                <option value="Dikonfirmasi Supplier">Disiapkan</option>
                <option value="Dikirim ke Gudang CV">Dalam Pengiriman</option>
                <option value="Diterima Gudang">Diterima Gudang</option>
                <option value="Ketidaksesuaian">Ketidaksesuaian / Retur</option>
              </select>
            </div>
          </header>
          <div v-if="filteredPurchases.length === 0" class="px-4 py-12 text-center text-slate-500">
            <ShoppingBag class="mx-auto mb-2 h-10 w-10 text-slate-300" />
            <p class="text-xs font-semibold text-slate-700">{{ supplierPurchases.length ? 'Tidak ada pesanan yang sesuai pencarian atau status.' : 'Belum ada pesanan pembelian dari Finance.' }}</p>
          </div>

          <template v-else>
            <div aria-hidden="true" class="hidden items-center gap-4 border-b border-slate-200 bg-slate-50 px-5 py-3 text-xs font-semibold text-slate-600 @min-[64rem]:grid @min-[64rem]:grid-cols-[minmax(0,1.1fr)_minmax(0,1.15fr)_minmax(0,0.8fr)_minmax(0,0.68fr)_21.5rem]">
              <span>PO &amp; Keperluan</span><span>Rincian Barang</span><span class="text-right">Total PO</span><span>Status</span><span class="text-right">Aksi</span>
            </div>
            <ol class="min-w-0 divide-y divide-slate-200">
              <li v-for="p in filteredPurchases" :key="p.purchase_code || p.id">
                <article :aria-label="'PO ' + p.purchase_code" class="grid min-w-0 grid-cols-2 gap-3 p-4 @min-[64rem]:gap-4 @min-[64rem]:px-5 @min-[64rem]:grid-cols-[minmax(0,1.1fr)_minmax(0,1.15fr)_minmax(0,0.8fr)_minmax(0,0.68fr)_21.5rem]">
                  <div class="col-span-2 min-w-0 @min-[64rem]:col-span-1">
                    <h3 class="wrap-anywhere font-mono text-xs font-semibold leading-relaxed text-slate-900">{{ p.purchase_code }}</h3>
                    <p class="mt-1 text-xs text-slate-500">{{ displayOrderDate(p.transaction_date) }}</p>
                    <p class="mt-2 wrap-anywhere text-sm text-slate-700">{{ poScopeLabel(p) }}</p>
                  </div>
                  <div class="col-span-2 min-w-0 @min-[64rem]:col-span-1">
                    <p class="mb-1 text-xs text-slate-500 @min-[64rem]:hidden">Rincian Barang</p>
                    <PurchaseItemList v-if="p.items?.length" :items="p.items" />
                    <span v-else class="text-xs text-slate-500">Rincian belum tersedia</span>
                  </div>
                  <div class="min-w-0 @min-[64rem]:text-right">
                    <p class="mb-1 text-xs text-slate-500 @min-[64rem]:hidden">Total PO</p>
                    <p class="wrap-anywhere text-sm font-semibold tabular-nums text-slate-900">Rp {{ Number(p.total_price ?? p.subtotal ?? 0).toLocaleString('id-ID') }}</p>
                    <p v-if="p.payment_status === 'PAID'" class="mt-1 text-xs font-semibold leading-relaxed text-green-700">Lunas</p>
                    <p v-else-if="p.proof_status === 'pending'" class="mt-1 text-xs font-semibold leading-relaxed text-amber-800">Bukti bayar masuk · Perlu verifikasi</p>
                    <p v-else-if="p.proof_status === 'rejected'" class="mt-1 text-xs font-medium leading-relaxed text-rose-700">Bukti ditolak · Menunggu perbaikan Finance</p>
                    <p v-else-if="p.payment_status === 'UNPAID' || p.supplier_invoice" class="mt-1 text-xs leading-relaxed text-slate-600">Invoice terkirim · Menunggu pembayaran Finance</p>
                  </div>
                  <div class="flex min-w-0 flex-col items-start gap-1.5">
                    <p class="text-xs text-slate-500 @min-[64rem]:hidden">Status</p>
                    <span :data-order-status="getOrderStatus(p).label" :class="getOrderStatus(p).color" class="inline-flex max-w-full items-center gap-1.5 text-xs font-medium leading-relaxed">
                      <span aria-hidden="true" class="h-1.5 w-1.5 shrink-0 rounded-full bg-current"></span>
                      <span class="min-w-0 wrap-anywhere">{{ getOrderStatus(p).label }}</span>
                    </span>
                  </div>
                  <div class="col-span-2 flex flex-wrap min-w-0 items-center gap-1.5 self-start @min-[64rem]:justify-end border-t border-slate-100 pt-3 @min-[64rem]:col-span-1 @min-[64rem]:border-0 @min-[64rem]:pt-0">
                      <template v-if="!isReceiptConfirmedByWarehouse(p)">
                        <button v-if="p.supplier_status === 'Menunggu Konfirmasi' || !p.supplier_status" type="button" class="ui-btn ui-btn-primary ui-btn-sm shrink-0 min-h-11 @min-[64rem]:min-h-9" @click="openConfirmModal(p)">
                          <Check aria-hidden="true" class="h-3.5 w-3.5 shrink-0" /><span>Konfirmasi PO</span>
                        </button>
                        <button v-else-if="p.supplier_status === 'Dikonfirmasi Supplier' || p.supplier_status === 'Sedang Disiapkan'" type="button" class="ui-btn ui-btn-primary ui-btn-sm shrink-0 min-h-11 @min-[64rem]:min-h-9" @click="openDispatchModal(p)">
                          <Truck aria-hidden="true" class="h-3.5 w-3.5 shrink-0" /><span>Kirim Barang</span>
                        </button>
                        <button v-else-if="needsSupplierReshipment(p)" type="button" class="ui-btn ui-btn-primary ui-btn-sm shrink-0 min-h-11 @min-[64rem]:min-h-9" @click="openResolutionModal(p)">
                          <RefreshCw aria-hidden="true" class="h-3.5 w-3.5 shrink-0" /><span>Kirim Ulang</span>
                        </button>
                        <button
                          v-else-if="p.supplier_status === 'Dikirim ke Gudang CV' || p.supplier_status === 'Barang Pengganti Dikirim' || p.delivery_info?.shipping_status"
                          type="button"
                          :class="[
                            'ui-btn ui-btn-sm shrink-0 min-h-11 @min-[64rem]:min-h-9',
                            p.proof_status === 'pending' && p.payment_status !== 'PAID' ? 'ui-btn-tonal' : 'ui-btn-primary',
                          ]"
                          @click="openManageShippingModal(p)"
                        >
                          <Truck aria-hidden="true" class="h-3.5 w-3.5 shrink-0" /><span>Kelola Pengiriman</span>
                        </button>
                      </template>
                      <button
                        v-if="canSendSupplierInvoice(p)"
                        aria-label="Kirim Invoice ke Finance" title="Kirim Invoice ke Finance"
                        type="button"
                        class="ui-btn ui-btn-secondary ui-btn-sm shrink-0 min-h-11 min-w-11 @min-[64rem]:min-h-9"
                        @click="openSupplierInvoiceModal(p)"
                      >
                        <FileText aria-hidden="true" class="h-3.5 w-3.5 shrink-0" /><span class="hidden @min-[24rem]:inline">Kirim Invoice</span>
                      </button>
                      <button
                        v-else-if="hasSupplierInvoice(p)"
                        :aria-label="`Cek Invoice ${p.purchase_code}`"
                        :title="p.proof_status === 'pending' && p.payment_status !== 'PAID' ? 'Periksa Bukti Pembayaran Finance' : 'Cek Invoice & Bukti Pembayaran'"
                        type="button"
                        :class="[
                          'ui-btn ui-btn-sm shrink-0 min-h-11 min-w-11 @min-[64rem]:min-h-9',
                          p.proof_status === 'pending' && p.payment_status !== 'PAID' ? 'ui-btn-primary' : 'ui-btn-secondary',
                        ]"
                        @click="openSupplierInvoiceView(p)"
                      >
                        <FileText aria-hidden="true" class="h-3.5 w-3.5 shrink-0" />
                        <span>{{ p.proof_status === 'pending' && p.payment_status !== 'PAID' ? 'Verifikasi Bukti' : 'Cek Invoice' }}</span>
                      </button>
                      <button type="button" aria-label="Detail" title="Detail pesanan" class="group ui-btn ui-btn-secondary ui-btn-sm shrink-0 min-h-11 min-w-11 @min-[64rem]:min-h-9" @click="openDetail(p)">
                        <Eye aria-hidden="true" class="h-3.5 w-3.5 shrink-0" /><span class="hidden group-only:inline @min-[24rem]:inline">Detail</span>
                      </button>
                  </div>
                </article>
              </li>
            </ol>
          </template>
        </section>
      </section>

      <!-- ======================================================== -->
      <!-- TAB 2: PENGIRIMAN & SURAT JALAN SUPPLIER (FLAT DIVIDED)  -->
      <!-- ======================================================== -->
      <section v-if="activeTab === 'shipments'" class="space-y-4">
        <div class="ui-panel bg-white rounded-xl border border-slate-200/90 shadow-2xs overflow-hidden">
          <div class="px-4 py-4 sm:px-5 border-b border-slate-200">
            <h2 class="text-sm font-semibold text-slate-900">Arsip Pengiriman & Surat Jalan Supplier</h2>
            <p class="text-xs text-slate-500 mt-0.5">
              Daftar pengiriman barang fisik dari pihak supplier ke gudang logistik CV Alpharo Artha Jaya.
            </p>
          </div>

          <div v-if="dispatchedPurchases.length === 0" class="text-center py-10 px-4 text-slate-500 text-xs">
            <Truck class="w-8 h-8 text-slate-300 mx-auto mb-2" />
            <p class="font-semibold text-slate-700">Belum ada riwayat pengiriman barang.</p>
            <p class="text-slate-600 mt-0.5">Konfirmasi pesanan di tab "Pesanan Masuk" lalu klik "Kirim Barang ke CV".</p>
          </div>

          <div v-else class="divide-y divide-slate-200">
            <div
              v-for="p in dispatchedPurchases"
              :key="p.purchase_code"
              class="p-4 sm:p-5 space-y-3"
            >
              <div class="flex flex-wrap items-center justify-between gap-2">
                <div class="text-xs">
                  <span class="font-mono font-semibold text-slate-900">{{ p.delivery_info?.surat_jalan || 'SJ-PENDING' }}</span>
                  <span class="text-slate-400 mx-1.5">&bull;</span>
                  <span class="font-medium text-slate-800">
                    PO: <button type="button" @click="openDetail(p)" class="font-mono text-alpharo-600 hover:text-alpharo-900 hover:underline font-semibold cursor-pointer">{{ p.purchase_code }}</button> &bull; {{ poScopeLabel(p) }}
                  </span>
                </div>
                <span
                  :class="[
                    p.supplier_status === 'Diterima Gudang' ? 'text-green-700' : 'text-alpharo-700',
                    'inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-md text-xs font-medium bg-white border border-slate-200'
                  ]"
                >
                  <span class="w-1.5 h-1.5 rounded-full shrink-0" :class="p.supplier_status === 'Diterima Gudang' ? 'bg-green-600' : 'bg-alpharo-600'"></span>
                  <span>{{ p.supplier_status === 'Diterima Gudang' ? 'Diterima Gudang CV' : 'Dalam Perjalanan' }}</span>
                </span>
              </div>

              <dl class="grid grid-cols-1 sm:grid-cols-3 gap-2 text-xs text-slate-600">
                <div><dt class="text-slate-500 inline">Ekspedisi / Kurir:</dt> <dd class="inline font-medium text-slate-800">{{ p.delivery_info?.courier || '-' }}</dd></div>
                <div><dt class="text-slate-500 inline">No. Resi / Plat:</dt> <dd class="inline font-mono font-semibold text-slate-900">{{ p.delivery_info?.tracking_number || '-' }}</dd></div>
                <div><dt class="text-slate-500 inline">Tgl Kirim / Est:</dt> <dd class="inline text-slate-800">{{ p.delivery_info?.dispatch_date || p.transaction_date }} &bull; {{ p.delivery_info?.est_arrival || '-' }}</dd></div>
              </dl>
              <div v-if="p.delivery_info?.shipping_status" class="text-alpharo-700 font-medium text-xs flex items-center gap-1.5">
                <Truck class="w-3.5 h-3.5 shrink-0" />
                <span>Status Kurir: {{ p.delivery_info.shipping_status }}</span>
              </div>
              <p v-if="p.delivery_info?.notes" class="text-xs text-slate-500 italic">
                "{{ p.delivery_info?.notes }}"
              </p>

              <!-- Items delivered -->
              <PurchaseItemList :items="p.items" class="border-t border-slate-100 pt-2.5" />

              <div class="pt-2.5 border-t border-slate-100 flex flex-wrap items-center justify-between gap-2">
                <span class="text-xs text-slate-500 font-mono">
                  Update: {{ p.delivery_info?.last_updated || 'Terkirim' }}
                </span>
                <div class="flex items-center gap-1.5">
                  <button
                    v-if="!isReceiptConfirmedByWarehouse(p) && (p.supplier_status === 'Dikirim ke Gudang CV' || p.supplier_status === 'Barang Pengganti Dikirim')"
                    type="button"
                    class="ui-btn ui-btn-tonal ui-btn-sm"
                    @click="openManageShippingModal(p)"
                  >
                    <Truck class="w-3.5 h-3.5" />
                    <span>Update Status Kurir</span>
                  </button>
                  <button
                    type="button"
                    class="ui-btn ui-btn-secondary ui-btn-sm"
                    @click="openDetail(p)"
                  >
                    Detail
                  </button>
                </div>
              </div>
            </div>
          </div>
        </div>
      </section>

      <!-- ======================================================== -->
      <!-- TAB 3: TINDAK LANJUT KETIDAKSESUAIAN / RETUR (FLAT)      -->
      <!-- ======================================================== -->
      <section v-if="activeTab === 'discrepancy'" class="space-y-4">
        <div class="ui-panel bg-white rounded-xl border border-slate-200/90 shadow-2xs overflow-hidden">
          <div class="flex items-center gap-2.5 px-4 py-4 sm:px-5 border-b border-slate-200">
            <AlertTriangle class="w-4 h-4 text-amber-600 shrink-0" />
            <div>
              <h2 class="text-sm font-semibold text-slate-900">Tindak Lanjut Ketidaksesuaian Barang (PROBIS TO-BE Tahap 5b)</h2>
              <p class="text-xs text-slate-500">
                Pemberitahuan dari Gudang & Finance mengenai kerusakan atau ketidaksesuaian fisik barang yang memerlukan penggantian/resolusi.
              </p>
            </div>
          </div>

          <!-- Discrepancy Items -->
          <div v-if="discrepancyPurchases.length === 0" class="text-center py-12 px-4 text-slate-500 text-xs">
            <CheckCircle2 class="w-8 h-8 text-green-600 mx-auto mb-2" />
            <p class="font-semibold text-slate-800 text-sm">Tidak Ada Laporan Ketidaksesuaian!</p>
            <p class="text-slate-600 mt-0.5">Semua barang yang dikirimkan ke gudang CV Alpharo dalam kondisi baik dan sesuai spesifikasi.</p>
          </div>

          <div v-else class="divide-y divide-slate-200">
            <div
              v-for="p in discrepancyPurchases"
              :key="p.purchase_code"
              class="p-4 sm:p-5 space-y-4"
            >
              <div class="space-y-3">
                <div class="flex items-center justify-between gap-2 flex-wrap">
                  <div class="flex items-center flex-wrap gap-2">
                    <span
                      v-if="p.supplier_status === 'Barang Pengganti Dikirim'"
                      class="px-2.5 py-0.5 rounded-md text-xs font-medium bg-white text-alpharo-700 border border-slate-200 inline-flex items-center gap-1.5"
                    >
                      <span class="w-1.5 h-1.5 rounded-full bg-alpharo-600 shrink-0"></span>
                      <span>Barang Pengganti Sedang Dikirim ke Gudang</span>
                    </span>
                    <span
                      v-else
                      class="px-2.5 py-0.5 rounded-md text-xs font-medium bg-white text-rose-700 border border-slate-200 inline-flex items-center gap-1.5"
                    >
                      <span class="w-1.5 h-1.5 rounded-full bg-rose-600 shrink-0"></span>
                      <span>Kerusakan Dilaporkan Gudang (Butuh Penggantian)</span>
                    </span>
                    <span class="font-mono text-xs font-semibold text-slate-900">PO: {{ p.purchase_code }}</span>
                  </div>
                  <span class="text-xs font-mono text-slate-500">
                    Dilaporkan: {{ p.discrepancy_reported_at || p.discrepancy_info?.date || 'Hari ini' }}
                  </span>
                </div>

                <div class="text-xs font-semibold text-slate-900">
                  Keperluan: {{ poScopeLabel(p) }} &bull; Surat Jalan Awal: <span class="font-mono text-slate-700">{{ p.delivery_info?.surat_jalan || '-' }}</span>
                </div>

                <!-- Rincian Keluhan Kerusakan dari Gudang (Flat, No Nested Card) -->
                <div class="text-xs space-y-2.5 pt-2 border-t border-slate-100">
                  <div class="font-semibold text-rose-700 flex items-center gap-1.5">
                    <AlertTriangle class="w-3.5 h-3.5 text-rose-600 shrink-0" />
                    <span>Laporan Kerusakan / Ketidaksesuaian Fisik dari Gudang:</span>
                  </div>
                  <p class="text-slate-700 leading-relaxed border-l-2 border-slate-200 pl-3 italic">
                    "{{ getDiscrepancySummaryText(p) }}"
                  </p>

                  <!-- Rincian Barang yang Diretur (Flat Divided List) -->
                  <div
                    v-if="getRejectedItemsForSupplier(p).length > 0"
                    class="pt-2 border-t border-slate-100"
                  >
                    <p class="font-semibold text-slate-800 mb-1.5 flex items-center gap-1.5">
                      <span class="w-1.5 h-1.5 rounded-full bg-rose-600"></span>
                      <span>Barang yang Harus Dikirim Ulang / Diretur ({{ getRejectedItemsForSupplier(p).length }} item):</span>
                    </p>
                    <div class="divide-y divide-slate-100 border-y border-slate-200">
                      <div
                        v-for="(di, diIdx) in getRejectedItemsForSupplier(p)"
                        :key="diIdx"
                        class="py-2 flex flex-col sm:flex-row sm:items-center justify-between gap-1"
                      >
                        <div>
                          <span class="font-semibold text-slate-900">{{ di.barang }}</span>
                          <span v-if="di.notes" class="text-slate-600 block text-xs">
                            Alasan Penolakan: <span class="italic text-rose-700">{{ di.notes }}</span>
                          </span>
                        </div>
                        <div class="shrink-0 sm:text-right">
                          <span class="font-mono font-semibold text-rose-700 text-xs">
                            Ditolak: {{ di.damaged_qty }} {{ di.unit }}
                          </span>
                          <span v-if="di.total_qty" class="text-xs text-slate-500 block font-mono">
                            dari total {{ di.total_qty }} {{ di.unit }}
                          </span>
                        </div>
                      </div>
                    </div>
                  </div>

                  <!-- Barang yang Diterima dalam Kondisi Baik (Tidak Diretur) -->
                  <div
                    v-if="(p.undamaged_items && p.undamaged_items.length > 0) || (p.discrepancy_info?.undamaged_items && p.discrepancy_info.undamaged_items.length > 0)"
                    class="pt-2"
                  >
                    <p class="font-semibold text-slate-800 mb-1 flex items-center gap-1.5">
                      <CheckCircle2 class="w-3.5 h-3.5 text-green-600" />
                      <span>Barang yang Diterima Kondisi Baik (Tidak Perlu Diganti):</span>
                    </p>
                    <div class="flex flex-wrap gap-x-3 gap-y-1 text-xs text-green-700 font-mono">
                      <span
                        v-for="(ui, uiIdx) in (p.undamaged_items || p.discrepancy_info?.undamaged_items || [])"
                        :key="uiIdx"
                      >
                        &bull; {{ ui.barang }} ({{ ui.good_qty || ui.total_qty }} {{ ui.unit }})
                      </span>
                    </div>
                  </div>
                </div>

                <!-- Bukti Foto Penolakan dari Penerimaan Gudang (Terautentikasi) -->
                <div
                  v-if="getRejectedPhotoEntries(p).length > 0"
                  class="mt-3 pt-3 border-t border-slate-100"
                >
                  <p class="text-xs font-semibold text-slate-800 mb-2 flex items-center gap-1.5">
                    <Camera class="w-4 h-4 text-rose-600" />
                    <span>Bukti Foto Penolakan Gudang ({{ getRejectedPhotoEntries(p).length }} File):</span>
                  </p>
                  <div class="flex flex-wrap gap-2">
                    <button
                      v-for="entry in getRejectedPhotoEntries(p)"
                      :key="entry.key"
                      type="button"
                      :disabled="loadingReceiptPhotoKey === `${p.id}-${entry.key}`"
                      class="ui-btn ui-btn-secondary ui-btn-sm"
                      @click="openWarehouseReceiptPhoto(p, entry)"
                    >
                      <Eye class="w-3.5 h-3.5" />
                      <span>{{ loadingReceiptPhotoKey === `${p.id}-${entry.key}` ? 'Memuat foto…' : entry.label }}</span>
                    </button>
                  </div>
                </div>

                <!-- Galeri Bukti Foto / Video Kerusakan dari Gudang -->
                <div
                  v-if="(p.discrepancy_media && p.discrepancy_media.length > 0) || (p.discrepancy_info?.media && p.discrepancy_info.media.length > 0)"
                  class="mt-3 pt-3 border-t border-amber-200/60"
                >
                  <p class="text-xs font-semibold text-slate-800 mb-2 flex items-center gap-1.5">
                    <Camera class="w-4 h-4 text-rose-600" />
                    <span>Bukti Foto & Video Kerusakan yang Diunggah Gudang ({{ (p.discrepancy_media || p.discrepancy_info?.media || []).length }} File):</span>
                  </p>
                  <div class="flex items-center gap-3 overflow-x-auto pb-2 pt-1 select-none">
                    <button
                      v-for="(m, mIdx) in (p.discrepancy_media || p.discrepancy_info?.media || [])"
                      :key="mIdx"
                      type="button"
                      :aria-label="`Lihat bukti ${m.name || mIdx + 1}`"
                      class="w-24 h-24 sm:w-28 sm:h-28 rounded-xl overflow-hidden relative shadow-2xs group cursor-pointer border border-slate-200 bg-slate-950 shrink-0"
                      title="Klik untuk pratinjau pop-up"
                      @click="openMediaPreview(m)"
                    >
                      <img
                        v-if="m.type === 'image'"
                        :src="m.url"
                        :alt="m.name"
                        class="w-full h-full object-cover group-hover:scale-105 transition-transform"
                      />
                      <div v-else class="w-full h-full relative flex items-center justify-center bg-black">
                        <video
                          :src="m.url"
                          class="w-full h-full object-cover group-hover:scale-105 transition-transform"
                          preload="metadata"
                        ></video>
                        <span class="absolute bottom-1.5 left-1.5 px-1.5 py-0.5 bg-black/75 backdrop-blur-xs text-white rounded-md text-xs font-mono flex items-center gap-1 font-semibold z-10">
                          <Video class="w-3 h-3 text-white" />
                          <span>{{ m.duration || '0:24' }}</span>
                        </span>
                      </div>
                      <div class="absolute inset-0 bg-black/0 group-hover:bg-black/25 transition-colors pointer-events-none flex items-center justify-center">
                        <span class="opacity-0 group-hover:opacity-100 p-1.5 bg-black/60 text-white rounded-full transition-opacity">
                          <Eye class="w-4 h-4" />
                        </span>
                      </div>
                    </button>
                  </div>
                </div>

                <!-- Info Barang Pengganti yang Telah Dikirim (Flat Section) -->
                <div
                  v-if="p.supplier_status === 'Barang Pengganti Dikirim'"
                  class="mt-3 pt-3 border-t border-slate-100 text-xs space-y-1 text-slate-700"
                >
                  <div class="font-semibold flex items-center gap-1.5 text-alpharo-700">
                    <CheckCircle2 class="w-4 h-4 text-alpharo-600" />
                    <span>Informasi Barang Pengganti (Skenario 1 - Redelivery):</span>
                  </div>
                  <div class="grid grid-cols-1 sm:grid-cols-3 gap-2 pt-1 font-mono text-xs">
                    <div>No. SJ Pengganti: <strong class="text-slate-900">{{ p.discrepancy_resolution?.replacement_surat_jalan || p.delivery_info?.surat_jalan }}</strong></div>
                    <div>Kurir: <strong class="text-slate-900">{{ p.discrepancy_resolution?.courier || p.delivery_info?.courier }}</strong></div>
                    <div>Resi/Plat: <strong class="text-slate-900">{{ p.discrepancy_resolution?.tracking_number || p.delivery_info?.tracking_number }}</strong></div>
                  </div>
                  <p class="text-xs text-slate-600 italic pt-1">
                    "{{ p.discrepancy_resolution?.notes || 'Barang pengganti telah dikirimkan kembali ke gudang CV Alpharo.' }}"
                  </p>
                </div>
              </div>

              <!-- Action Resolution Button -->
              <div class="pt-3 border-t border-slate-100 flex items-center justify-between flex-wrap gap-2">
                <span class="text-xs text-slate-500">
                  <template v-if="isReceiptConfirmedByWarehouse(p)">Barang pengganti telah diterima lengkap oleh Gudang CV Alpharo.</template>
                  <template v-else-if="p.supplier_status === 'Barang Pengganti Dikirim'">Perbarui status pengiriman ke Menuju Alamat Gudang saat armada mendekati gudang agar Gudang dapat memeriksa barang pengganti.</template>
                  <template v-else>Harap segera kirim ulang barang pengganti agar alur pemenuhan stok tidak terhambat.</template>
                </span>
                <button
                  v-if="needsSupplierReshipment(p) && !isReceiptConfirmedByWarehouse(p)"
                  type="button"
                  class="ui-btn ui-btn-primary"
                  @click="openResolutionModal(p)"
                >
                  <RefreshCw class="w-3.5 h-3.5" />
                  <span>Kirim Ulang Barang Pengganti</span>
                </button>
                <button
                  v-else-if="p.supplier_status === 'Barang Pengganti Dikirim' && !isReceiptConfirmedByWarehouse(p)"
                  type="button"
                  class="ui-btn ui-btn-primary"
                  @click="openManageShippingModal(p)"
                >
                  <Truck class="w-3.5 h-3.5" />
                  <span>Kelola Pengiriman</span>
                </button>
              </div>
            </div>
          </div>
        </div>
      </section>

      <!-- ======================================================== -->
      <!-- TAB 4: PROFIL & DATA REKENING SUPPLIER                   -->
      <!-- ======================================================== -->
      <section v-if="activeTab === 'profile'" class="space-y-4">
        <div class="ui-panel bg-white rounded-xl border border-slate-200/90 shadow-2xs p-5 max-w-3xl">
          <h2 class="text-sm font-semibold text-slate-900 mb-4 pb-2 border-b border-slate-200">
            Informasi Profil & Rekening Pembayaran Supplier
          </h2>

          <div class="space-y-3 text-xs">
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
              <div>
                <label for="supplier-name" class="block font-semibold text-slate-600 mb-1">Nama Perusahaan Supplier</label>
                <input id="supplier-name"
                  :value="currentSupplier?.name"
                  readonly
                  class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-lg text-slate-800 font-semibold"
                />
              </div>
              <div>
                <label for="supplier-code" class="block font-semibold text-slate-600 mb-1">Kode Vendor</label>
                <input id="supplier-code"
                  :value="currentSupplier?.code"
                  readonly
                  class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-lg text-slate-800 font-mono font-semibold"
                />
              </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
              <div>
                <label for="supplier-contact-person" class="block font-semibold text-slate-600 mb-1">Contact Person (PIC)</label>
                <input id="supplier-contact-person"
                  :value="currentSupplier?.contactPerson"
                  readonly
                  class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-lg text-slate-800"
                />
              </div>
              <div>
                <label for="supplier-phone" class="block font-semibold text-slate-600 mb-1">Nomor Telepon / WhatsApp</label>
                <input id="supplier-phone"
                  :value="currentSupplier?.phone"
                  readonly
                  class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-lg text-slate-800 font-mono"
                />
              </div>
            </div>

            <div>
              <label for="supplier-email" class="block font-semibold text-slate-600 mb-1">Alamat Email Resmi</label>
              <input id="supplier-email"
                :value="currentSupplier?.email"
                readonly
                class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-lg text-slate-800 font-mono"
              />
            </div>

            <div>
              <label for="supplier-address" class="block font-semibold text-slate-600 mb-1">Alamat Kantor / Gudang Supplier</label>
              <textarea id="supplier-address"
                :value="currentSupplier?.address"
                readonly
                rows="2"
                class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-lg text-slate-800"
              ></textarea>
            </div>

            <div class="pt-3 border-t border-slate-200">
              <h3 class="text-xs font-semibold text-slate-900 mb-2 uppercase">Rekening Pembayaran dari Finance Alpharo</h3>
              <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                <div>
                  <label for="supplier-bank-name" class="block font-semibold text-slate-600 mb-1">Bank</label>
                  <input id="supplier-bank-name"
                    :value="currentSupplier?.bankName || '—'"
                    readonly
                    class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-lg text-slate-800 font-semibold"
                  />
                </div>
                <div>
                  <label for="supplier-bank-account-number" class="block font-semibold text-slate-600 mb-1">Nomor Rekening</label>
                  <input id="supplier-bank-account-number"
                    :value="currentSupplier?.bankAccountNumber || '-'"
                    readonly
                    class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-lg text-slate-800 font-mono font-semibold"
                  />
                </div>
                <div>
                  <label for="supplier-bank-account-name" class="block font-semibold text-slate-600 mb-1">Atas Nama Rekening</label>
                  <input id="supplier-bank-account-name"
                    :value="currentSupplier?.bankAccountName || '—'"
                    readonly
                    class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-lg text-slate-800"
                  />
                </div>
              </div>
            </div>
          </div>
        </div>
      </section>
    </main>

    <!-- ======================================================== -->
    <!-- MODAL 1: KONFIRMASI PESANAN (TERIMA PO)                   -->
    <!-- ======================================================== -->
    <Modal
      v-model="confirmModalOpen"
      :title="'Konfirmasi Penerimaan PO: ' + (activePO?.purchase_code || '')"
      subtitle="Verifikasi ketersediaan stok barang sebelum memproses pengiriman ke gudang CV Alpharo."
      size="lg"
    >
      <div v-if="activePO" class="space-y-4 text-xs">
        <p class="text-slate-600 leading-relaxed pb-3 border-b border-slate-200">
          Dengan mengonfirmasi pesanan ini, status PO akan diperbarui menjadi <strong class="text-slate-900">Dikonfirmasi Supplier</strong> dan notifikasi otomatis dikirimkan ke Tim Finance serta Gudang CV Alpharo Artha Jaya.
        </p>

        <div class="border-y border-slate-200 overflow-x-auto">
          <table class="ui-table w-full text-left text-xs">
            <thead class="bg-slate-50 border-b border-slate-200 text-slate-600 font-semibold">
              <tr>
                <th class="py-2 px-3">Nama Barang</th>
                <th class="py-2 px-3 text-center">Jumlah</th>
                <th class="py-2 px-3 text-right">Harga Beli</th>
                <th class="py-2 px-3 text-right">Subtotal</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
              <tr v-for="(it, idx) in activePO.items" :key="idx">
                <td class="py-2 px-3 font-medium text-slate-800">{{ it.barang || it.name }}</td>
                <td class="py-2 px-3 text-center font-semibold font-mono">{{ it.qty }}</td>
                <td class="py-2 px-3 text-right font-mono">Rp {{ Number(it.harga_beli || 0).toLocaleString('id-ID') }}</td>
                <td class="py-2 px-3 text-right font-mono font-semibold text-slate-900">Rp {{ Number(it.subtotal || 0).toLocaleString('id-ID') }}</td>
              </tr>
            </tbody>
          </table>
        </div>

        <div>
          <label for="supplier-confirm-notes" class="block font-semibold text-slate-700 mb-1">Catatan Konfirmasi / Estimasi Siap Kirim</label>
          <textarea id="supplier-confirm-notes"
            v-model="confirmNotes"
            rows="2"
            placeholder="Contoh: Stok tersedia lengkap di gudang kami. Siap dikirim besok pagi."
            class="w-full px-3 py-2 border border-slate-300 rounded-lg focus:outline-hidden focus:ring-1 focus:ring-alpharo-400 text-xs"
          ></textarea>
        </div>

        <div class="flex flex-wrap items-center justify-between gap-2 pt-3 border-t border-slate-200">
          <button
            type="button"
            :disabled="submittingConfirm"
            class="ui-btn ui-btn-danger-ghost ui-btn-sm"
            @click="openRejectModal(activePO)"
          >
            Tolak Pesanan / Stok Kosong
          </button>
          <div class="flex items-center gap-2">
            <button
              type="button"
              :disabled="submittingConfirm"
              class="ui-btn ui-btn-secondary"
              @click="confirmModalOpen = false"
            >
              Batal
            </button>
            <button
              type="button"
              :disabled="submittingConfirm"
              class="ui-btn ui-btn-primary"
              @click="submitConfirmPO"
            >
              {{ submittingConfirm ? 'Memproses...' : 'Ya, Terima PO' }}
            </button>
          </div>
        </div>
      </div>
    </Modal>

    <!-- ======================================================== -->
    <!-- MODAL: PENOLAKAN PESANAN / KENDALA STOK SUPPLIER          -->
    <!-- ======================================================== -->
    <Modal
      v-model="rejectModalOpen"
      :title="'Tolak Pesanan PO: ' + (activePO?.purchase_code || '')"
      subtitle="Berikan alasan atau kendala penolakan agar Tim Finance dapat memproses alternatif pengadaan."
      size="md"
    >
      <div v-if="activePO" class="space-y-4 text-xs">
        <div class="pb-3 border-b border-slate-200 flex items-start gap-2.5">
          <AlertTriangle class="w-4 h-4 text-rose-600 shrink-0 mt-0.5" />
          <div class="leading-relaxed">
            <p class="font-semibold text-slate-900">Konfirmasi Penolakan Pesanan</p>
            <p class="mt-0.5 text-slate-600">Status pesanan akan diubah menjadi <strong class="text-rose-700">Ditolak Supplier</strong> dan notifikasi otomatis dikirimkan ke Tim Finance serta Gudang CV Alpharo.</p>
          </div>
        </div>

        <div>
          <label for="supplier-reject-reason" class="block font-semibold text-slate-700 mb-1.5">
            Alasan Penolakan / Kendala Stok Supplier <span class="text-rose-500">*</span>
          </label>
          <textarea id="supplier-reject-reason"
            v-model="rejectReason"
            rows="3"
            required
            placeholder="Ketikkan alasan kendala stok atau alasan penolakan pesanan ini..."
            class="w-full px-3 py-2 border border-slate-300 rounded-lg focus:outline-hidden focus:ring-2 focus:ring-rose-500/20 focus:border-rose-500 text-xs bg-slate-50 focus:bg-white transition-all text-slate-800"
          ></textarea>
        </div>

        <div>
          <span class="text-xs font-semibold text-slate-500 mb-1.5 block">Pilih Opsi Cepat:</span>
          <div class="flex flex-wrap gap-1.5">
            <button
              v-for="opt in commonRejectReasons"
              :key="opt"
              type="button"
              class="px-2.5 py-1 rounded-md border border-slate-200 bg-white hover:bg-slate-50 text-xs text-slate-700 cursor-pointer transition-colors"
              @click="rejectReason = opt"
            >
              {{ opt }}
            </button>
          </div>
        </div>

        <div class="flex flex-wrap items-center justify-end gap-2 pt-3 border-t border-slate-200">
          <button
            type="button"
            class="ui-btn ui-btn-secondary"
            @click="rejectModalOpen = false"
          >
            Batal
          </button>
          <button
            type="button"
            :disabled="!rejectReason.trim() || submittingReject"
            class="ui-btn ui-btn-danger"
            @click="submitRejectPO"
          >
            <span>{{ submittingReject ? 'Mengirim...' : 'Kirim Penolakan' }}</span>
          </button>
        </div>
      </div>
    </Modal>

    <!-- ======================================================== -->
    <!-- MODAL 2: INPUT PENGIRIMAN & SURAT JALAN SUPPLIER          -->
    <!-- ======================================================== -->
    <Modal
      v-model="dispatchModalOpen"
      :title="'Kirim Barang ke CV Alpharo: ' + (activePO?.purchase_code || '')"
      subtitle="Input nomor surat jalan dan data armada ekspedisi untuk penerimaan gudang CV Alpharo."
      size="lg"
    >
      <form v-if="activePO" class="space-y-4 text-xs" @submit.prevent="submitDispatch">
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
          <div>
            <label for="supplier-dispatch-form-surat-jalan" class="block font-semibold text-slate-700 mb-1">
              Nomor Surat Jalan Supplier <span class="text-rose-500">*</span>
            </label>
            <input id="supplier-dispatch-form-surat-jalan"
              v-model="dispatchForm.surat_jalan"
              type="text"
              required
              placeholder="Contoh: SJ/SNX/X/2026/041"
              class="w-full px-3 py-2 border border-slate-300 rounded-lg focus:outline-hidden focus:ring-1 focus:ring-alpharo-500 text-xs font-mono font-semibold"
            />
          </div>

          <div>
            <label for="supplier-dispatch-form-courier" class="block font-semibold text-slate-700 mb-1">
              Ekspedisi / Armada Pengantar <span class="text-rose-500">*</span>
            </label>
            <select id="supplier-dispatch-form-courier"
              v-model="dispatchForm.courier"
              required
              class="w-full px-3 py-2 border border-slate-300 rounded-lg focus:outline-hidden focus:ring-1 focus:ring-alpharo-500 text-xs cursor-pointer bg-white"
            >
              <option value="Armada Internal Supplier (Driver Perusahaan)">Armada Internal Supplier (Driver Perusahaan)</option>
              <option value="JNE Trucking (JTR)">JNE Trucking (JTR)</option>
              <option value="Deliveree Box">Deliveree Box</option>
              <option value="Lalamove Van / Pick-up">Lalamove Van / Pick-up</option>
              <option value="SiCepat Cargo">SiCepat Cargo</option>
            </select>
          </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
          <div>
            <label for="supplier-dispatch-form-tracking-number" class="block font-semibold text-slate-700 mb-1">No. Resi / Plat Truk</label>
            <input id="supplier-dispatch-form-tracking-number"
              v-model="dispatchForm.tracking_number"
              type="text"
              placeholder="Contoh: B 9481 UYT"
              class="w-full px-3 py-2 border border-slate-300 rounded-lg focus:outline-hidden focus:ring-1 focus:ring-alpharo-500 text-xs font-mono"
            />
          </div>

          <div>
            <label for="supplier-dispatch-form-dispatch-date" class="block font-semibold text-slate-700 mb-1">Tanggal Pengiriman</label>
            <input id="supplier-dispatch-form-dispatch-date"
              v-model="dispatchForm.dispatch_date"
              type="date"
              required
              class="w-full px-3 py-2 border border-slate-300 rounded-lg focus:outline-hidden focus:ring-1 focus:ring-alpharo-500 text-xs"
            />
          </div>

          <div>
            <label for="supplier-dispatch-form-est-arrival" class="block font-semibold text-slate-700 mb-1">Estimasi Tiba di CV</label>
            <input id="supplier-dispatch-form-est-arrival"
              v-model="dispatchForm.est_arrival"
              type="date"
              required
              class="w-full px-3 py-2 border border-slate-300 rounded-lg focus:outline-hidden focus:ring-1 focus:ring-alpharo-500 text-xs"
            />
          </div>
        </div>

        <div>
          <label for="supplier-dispatch-form-notes" class="block font-semibold text-slate-700 mb-1">Catatan Pengiriman / Kemasan</label>
          <textarea id="supplier-dispatch-form-notes"
            v-model="dispatchForm.notes"
            rows="2"
            placeholder="Contoh: Dikemas dalam 4 koli kayu standar garansi resmi, mohon diverifikasi bersama driver saat serah terima."
            class="w-full px-3 py-2 border border-slate-300 rounded-lg focus:outline-hidden focus:ring-1 focus:ring-alpharo-500 text-xs"
          ></textarea>
        </div>

        <div
          v-if="canSendSupplierInvoice(activePO)"
          class="rounded-xl border border-slate-200 bg-slate-50/80 p-3.5 space-y-3"
        >
          <label class="flex items-start gap-2.5 cursor-pointer select-none">
            <input
              id="supplier-dispatch-also-invoice"
              v-model="dispatchForm.also_send_invoice"
              type="checkbox"
              class="mt-0.5 rounded border-slate-300 text-alpharo-600 focus:ring-alpharo-500"
            />
            <span class="text-xs leading-relaxed text-slate-700">
              <strong class="text-slate-900">Sekaligus Kirim Invoice Tagihan ke Finance</strong>
              <span class="block text-slate-500">
                Pengiriman barang ke Warehouse dan pengiriman tagihan ke Finance diproses bersamaan dalam satu aksi.
              </span>
            </span>
          </label>

          <div v-if="dispatchForm.also_send_invoice" class="grid grid-cols-1 sm:grid-cols-3 gap-3 pt-1">
            <div>
              <label for="supplier-dispatch-invoice-number" class="block font-semibold text-slate-700 mb-1">
                No. Invoice Supplier <span class="text-rose-500">*</span>
              </label>
              <input
                id="supplier-dispatch-invoice-number"
                v-model="dispatchForm.invoice_number"
                type="text"
                required
                class="w-full px-3 py-2 border border-slate-300 rounded-lg bg-white text-xs font-mono font-semibold"
              />
            </div>
            <div>
              <label for="supplier-dispatch-invoice-date" class="block font-semibold text-slate-700 mb-1">
                Tanggal Invoice <span class="text-rose-500">*</span>
              </label>
              <input
                id="supplier-dispatch-invoice-date"
                v-model="dispatchForm.invoice_date"
                type="date"
                required
                class="w-full px-3 py-2 border border-slate-300 rounded-lg bg-white text-xs"
              />
            </div>
            <div>
              <label for="supplier-dispatch-invoice-due" class="block font-semibold text-slate-700 mb-1">
                Jatuh Tempo <span class="text-rose-500">*</span>
              </label>
              <input
                id="supplier-dispatch-invoice-due"
                v-model="dispatchForm.due_date"
                :min="dispatchForm.invoice_date"
                type="date"
                required
                class="w-full px-3 py-2 border border-slate-300 rounded-lg bg-white text-xs"
              />
            </div>
          </div>
        </div>

        <div class="flex flex-wrap items-center justify-end gap-2 pt-3 border-t border-slate-200">
          <button
            type="button"
            class="ui-btn ui-btn-secondary"
            @click="dispatchModalOpen = false"
          >
            Batal
          </button>
          <button
            type="submit"
            :disabled="submittingDispatch"
            class="ui-btn ui-btn-primary"
          >
            <Truck class="w-3.5 h-3.5" />
            <span>{{ dispatchForm.also_send_invoice && canSendSupplierInvoice(activePO) ? 'Kirim Barang & Invoice Sekarang' : 'Kirim Barang Sekarang' }}</span>
          </button>
        </div>
      </form>
    </Modal>

    <!-- ======================================================== -->
    <!-- MODAL 3: DETAIL PO & CETAK DOKUMEN RESMI                  -->
    <!-- ======================================================== -->
    <Modal
      v-model="detailModalOpen"
      :title="'Dokumen Purchase Order: ' + (activePO?.purchase_code || '')"
      subtitle="Surat Pesanan Pembelian resmi dari CV Alpharo Artha Jaya."
      size="xl"
    >
      <div v-if="activePO" class="space-y-4 text-xs">
        <!-- Official PO Header View (Flat inside Modal, no nested ui-panel or boxes) -->
        <div class="space-y-4 font-sans">
          <!-- Kop Perusahaan Alpharo -->
          <div class="flex items-start justify-between border-b-2 border-slate-900 pb-3">
            <div>
              <h2 class="text-base font-semibold text-slate-900 uppercase tracking-tight">CV ALPHARO ARTHA JAYA</h2>
              <p class="text-xs text-slate-600">General Contractor &amp; Supplier</p>
              <p class="text-xs text-slate-500">Ruko Cibubur Indah Blok B No. 6, Jl. Lapangan Tembak, Cibubur, Ciracas, Jakarta Timur, DKI Jakarta 13720</p>
            </div>
            <div class="text-right">
              <span class="inline-block px-2.5 py-0.5 bg-slate-900 text-white font-mono font-semibold text-xs rounded-md">
                PURCHASE ORDER (PO)
              </span>
              <p class="font-mono text-xs font-semibold text-slate-800 mt-1">{{ activePO.purchase_code }}</p>
              <p class="text-xs text-slate-500 font-mono">Tgl: {{ activePO.transaction_date }}</p>
            </div>
          </div>

          <!-- PO Target Info (Flat 2-column divided grid) -->
          <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 sm:divide-x sm:divide-slate-200 pb-3 border-b border-slate-200 text-xs">
            <div>
              <span class="text-xs font-semibold text-slate-500 block mb-1">Ditujukan Kepada Supplier</span>
              <p class="font-semibold text-slate-900">{{ activePO.default_supplier }}</p>
              <p class="text-slate-600 text-xs mt-0.5">{{ currentSupplier?.address || '-' }}</p>
              <p class="text-slate-600 text-xs">Kontak: {{ currentSupplier?.contactPerson }} ({{ currentSupplier?.phone }})</p>
            </div>
            <div class="sm:pl-4">
              <span class="text-xs font-semibold text-slate-500 block mb-1">Informasi Pengadaan</span>
              <p class="font-semibold text-slate-900">{{ poScopeLabel(activePO) }}</p>
              <p v-if="activePO.project_id" class="text-slate-600 text-xs mt-0.5">Kode Proyek: <span class="font-mono">{{ activePO.project_id }}</span></p>
              <p v-if="poInvoiceNumber(activePO)" class="wrap-anywhere text-xs text-slate-600">No. Invoice Supplier: <span class="font-mono">{{ poInvoiceNumber(activePO) }}</span></p>
              <p class="text-slate-600 text-xs">Metode Pembayaran: <span class="font-semibold text-slate-900">{{ activePO.payment_method }}</span></p>
              <p class="mt-1 wrap-anywhere text-xs text-slate-600">Status: <span :class="getOrderStatus(activePO).color">{{ getOrderStatus(activePO).label }}</span></p>
              <p v-if="activePO.delivery_info?.shipping_status && !isReceiptConfirmedByWarehouse(activePO)" class="mt-1 wrap-anywhere text-xs leading-relaxed text-slate-600">Perjalanan: {{ activePO.delivery_info.shipping_status }}</p>
            </div>
          </div>

          <!-- Items Table -->
          <div class="overflow-x-auto">
          <table class="ui-table w-full text-left text-xs border-y border-slate-200">
            <thead class="bg-slate-50 border-b border-slate-200 text-slate-700 font-semibold">
              <tr>
                <th class="py-2 px-3">No</th>
                <th class="py-2 px-3">Deskripsi Barang / SKU</th>
                <th class="py-2 px-3 text-center">Jumlah</th>
                <th class="py-2 px-3 text-right">Harga Satuan (Rp)</th>
                <th class="py-2 px-3 text-right">Subtotal (Rp)</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-200">
              <tr v-for="(it, idx) in activePO.items" :key="idx">
                <td class="py-2 px-3 text-slate-500 font-mono">{{ idx + 1 }}</td>
                <td class="py-2 px-3 font-medium text-slate-900">{{ it.barang || it.name }}</td>
                <td class="py-2 px-3 text-center font-semibold font-mono">{{ it.qty }}</td>
                <td class="py-2 px-3 text-right font-mono">{{ Number(it.harga_beli || 0).toLocaleString('id-ID') }}</td>
                <td class="py-2 px-3 text-right font-mono font-semibold">{{ Number(it.subtotal || 0).toLocaleString('id-ID') }}</td>
              </tr>
            </tbody>
            <tfoot class="bg-slate-50 font-semibold border-t border-slate-200">
              <tr>
                <td colspan="4" class="py-2 px-3 text-right uppercase text-xs">Total Transaksi Pembelian:</td>
                <td class="py-2 px-3 text-right font-mono tabular-nums text-slate-900 text-sm">
                  Rp {{ Number(activePO.total_price ?? activePO.subtotal ?? 0).toLocaleString('id-ID') }}
                </td>
              </tr>
            </tfoot>
          </table>
          </div>

          <!-- Print only delivery text -->
          <div v-if="activePO.delivery_info" class="hidden print:block p-3 border border-slate-300 rounded-lg text-xs space-y-1">
            <div><strong>No. Surat Jalan:</strong> {{ activePO.delivery_info.surat_jalan }} &bull; <strong>Kurir:</strong> {{ activePO.delivery_info.courier }} ({{ activePO.delivery_info.tracking_number }})</div>
            <div><strong>Tgl Kirim:</strong> {{ activePO.delivery_info.dispatch_date }} &bull; <strong>Estimasi Tiba:</strong> {{ activePO.delivery_info.est_arrival }}</div>
          </div>
        </div>

        <div class="flex flex-wrap items-center justify-between gap-2 pt-3 border-t border-slate-200">
          <button
            type="button"
            class="ui-btn ui-btn-secondary"
            @click="printPO"
          >
            <Printer class="w-3.5 h-3.5" />
            <span>Cetak Dokumen PO</span>
          </button>
          <button
            type="button"
            class="ui-btn ui-btn-secondary"
            @click="detailModalOpen = false"
          >
            Tutup
          </button>
        </div>
      </div>
    </Modal>

    <!-- ======================================================== -->
    <!-- MODAL 4: RESOLUSI RETUR / BARANG PENGGANTI (TAHAP 5b)     -->
    <!-- ======================================================== -->
    <Modal
      v-model="resolutionModalOpen"
      :title="'Kirim Ulang Barang Pengganti: ' + (activePO?.purchase_code || '')"
      subtitle="Kirimkan barang pengganti untuk item yang ditolak Gudang CV Alpharo."
      size="md"
    >
      <form v-if="activePO" class="space-y-4 text-xs" @submit.prevent="submitResolution">
        <div v-if="getRejectedItemsForSupplier(activePO).length > 0" class="rounded-lg border border-amber-200 bg-amber-50/70 p-3 space-y-1.5">
          <p class="font-semibold text-amber-900">Ringkasan Penolakan Gudang:</p>
          <ul class="space-y-1 text-slate-700">
            <li v-for="(di, idx) in getRejectedItemsForSupplier(activePO)" :key="idx">
              <span class="font-medium text-slate-900">{{ di.barang }}</span>
              ({{ di.damaged_qty }} {{ di.unit }})
              <span v-if="di.notes" class="text-rose-700">— {{ di.notes }}</span>
            </li>
          </ul>
          <div v-if="getRejectedPhotoEntries(activePO).length > 0" class="pt-1 flex flex-wrap gap-1.5">
            <button
              v-for="entry in getRejectedPhotoEntries(activePO)"
              :key="entry.key"
              type="button"
              :disabled="loadingReceiptPhotoKey === `${activePO.id}-${entry.key}`"
              class="ui-btn ui-btn-secondary ui-btn-sm bg-white"
              @click="openWarehouseReceiptPhoto(activePO, entry)"
            >
              <Eye class="w-3.5 h-3.5" />
              <span>{{ loadingReceiptPhotoKey === `${activePO.id}-${entry.key}` ? 'Memuat foto…' : entry.label }}</span>
            </button>
          </div>
        </div>
        <p class="text-slate-600 leading-relaxed">
          Setelah barang pengganti diberangkatkan, perbarui status melalui <strong>Kelola Pengiriman</strong> menjadi <strong>Menuju Alamat Gudang</strong> agar Gudang dapat menerima atau memeriksa barang pengganti.
        </p>
        <div>
          <label for="supplier-resolution-form-replacement-surat-jalan" class="block font-semibold text-slate-700 mb-1">
            No. Surat Jalan Pengganti / Retur <span class="text-rose-500">*</span>
          </label>
          <input id="supplier-resolution-form-replacement-surat-jalan"
            v-model="resolutionForm.replacement_surat_jalan"
            type="text"
            required
            placeholder="Contoh: SJ-REP/SNX/2026/001"
            class="w-full px-3 py-2 border border-slate-300 rounded-lg font-mono font-semibold text-xs"
          />
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
          <div>
            <label for="supplier-resolution-form-courier" class="block font-semibold text-slate-700 mb-1">Kurir / Ekspedisi Pengganti</label>
            <input id="supplier-resolution-form-courier"
              v-model="resolutionForm.courier"
              type="text"
              required
              placeholder="Armada Supplier / Driver Pabrik"
              class="w-full px-3 py-2 border border-slate-300 rounded-lg text-xs"
            />
          </div>
          <div>
            <label for="supplier-resolution-form-tracking-number" class="block font-semibold text-slate-700 mb-1">No. Resi / Plat Mobil</label>
            <input id="supplier-resolution-form-tracking-number"
              v-model="resolutionForm.tracking_number"
              type="text"
              placeholder="B 1234 XYZ"
              class="w-full px-3 py-2 border border-slate-300 rounded-lg text-xs font-mono"
            />
          </div>
        </div>

        <div>
          <label for="supplier-resolution-form-action" class="block font-semibold text-slate-700 mb-1">Tindakan Resolusi</label>
          <select id="supplier-resolution-form-action"
            v-model="resolutionForm.action"
            class="w-full px-3 py-2 border border-slate-300 rounded-lg text-xs bg-white cursor-pointer"
          >
            <option value="Penggantian Unit Baru 100% Sesuai Spesifikasi">Penggantian Unit Baru 100% Sesuai Spesifikasi (Skenario 1)</option>
            <option value="Pengiriman Kekurangan Item / Qty Tambahan">Pengiriman Kekurangan Item / Qty Tambahan</option>
            <option value="Koreksi dan Servis Resmi Garansi Supplier">Koreksi dan Servis Resmi Garansi Supplier</option>
          </select>
        </div>

        <div>
          <label for="supplier-resolution-form-notes" class="block font-semibold text-slate-700 mb-1">Catatan untuk Gudang & Finance Alpharo</label>
          <textarea id="supplier-resolution-form-notes"
            v-model="resolutionForm.notes"
            rows="2"
            placeholder="Contoh: Unit pengganti baru telah dikirim hari ini via kurir internal, segel utuh dan siap diperiksa kembali."
            class="w-full px-3 py-2 border border-slate-300 rounded-lg text-xs"
          ></textarea>
        </div>

        <div class="flex flex-wrap items-center justify-end gap-2 pt-3 border-t border-slate-200">
          <button
            type="button"
            class="ui-btn ui-btn-secondary"
            @click="resolutionModalOpen = false"
          >
            Batal
          </button>
          <button
            type="submit"
            :disabled="submittingResolution"
            class="ui-btn ui-btn-primary"
          >
            <RefreshCw class="w-3.5 h-3.5" />
            <span>{{ submittingResolution ? 'Mengirim...' : 'Kirim Barang Pengganti' }}</span>
          </button>
        </div>
      </form>
    </Modal>

    <!-- MODAL 5: PREVIEW MEDIA BUKTI KERUSAKAN GUDANG (FULL SIZE) -->
    <Modal
      v-model="mediaPreviewModalOpen"
      :title="activePreviewMedia?.name || 'Bukti Media Kerusakan Fisik'"
      subtitle="Bukti foto atau video kerusakan barang yang diunggah oleh Tim Gudang CV Alpharo"
      size="lg"
    >
      <div v-if="activePreviewMedia" class="flex flex-col items-center justify-center p-2 text-xs">
        <img
          v-if="activePreviewMedia.type === 'image'"
          :src="activePreviewMedia.url"
          :alt="activePreviewMedia.name"
          class="max-h-[65vh] max-w-full rounded-xl object-contain shadow-lg border border-slate-200"
        />
        <video
          v-else
          :src="activePreviewMedia.url"
          controls
          autoplay
          class="max-h-[65vh] w-full rounded-xl bg-black shadow-lg"
        ></video>
        <div class="mt-3 text-slate-500 font-mono text-center">
          Nama File: <strong>{{ activePreviewMedia.name }}</strong> &bull; Ukuran: {{ activePreviewMedia.size || '-' }}
        </div>
      </div>
    </Modal>

    <!-- ======================================================== -->
    <!-- MODAL 6: KELOLA STATUS PENGIRIMAN REAL-TIME (SUPPLIER)     -->
    <!-- ======================================================== -->
    <Modal
      v-model="manageShippingModalOpen"
      :title="'Kelola Status Pengiriman: ' + (activePO?.purchase_code || '')"
      subtitle="Perbarui status pergerakan kurir dan posisi pengiriman secara real-time ke Gudang CV Alpharo."
      size="lg"
    >
      <form v-if="activePO" class="space-y-4 text-xs" @submit.prevent="submitManageShipping">
        <!-- Info Ringkas Pengiriman & Petunjuk Alur (Flat Header, No Boxes) -->
        <div class="pb-3 border-b border-slate-200 space-y-1.5">
          <div class="flex flex-wrap items-center justify-between gap-2">
            <div>
              <span class="text-xs text-slate-500">Surat Jalan Supplier: </span>
              <span class="font-mono font-semibold text-slate-900">{{ activePO.delivery_info?.surat_jalan || 'SJ-VENDOR' }}</span>
              <span class="text-xs text-slate-600 ml-1.5">({{ poScopeLabel(activePO) }})</span>
            </div>
            <span class="text-xs font-mono font-semibold text-slate-700">
              PO: {{ activePO.purchase_code }}
            </span>
          </div>
          <p class="text-xs text-slate-500 leading-relaxed">
            Perbarui progres kurir selama pengiriman ke gudang CV Alpharo. Konfirmasi fisik kedatangan dilakukan oleh Tim Gudang saat kurir tiba.
          </p>
        </div>

        <!-- Form Input Real-time Status -->
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
          <div>
            <label for="supplier-manage-shipping-form-shipping-status" class="block font-semibold text-slate-700 mb-1">
              Status Perjalanan Kurir Saat Ini <span class="text-rose-500">*</span>
            </label>
            <select id="supplier-manage-shipping-form-shipping-status"
              v-model="manageShippingForm.shipping_status"
              required
              class="w-full px-3 py-2 border border-slate-300 rounded-lg focus:outline-hidden focus:ring-2 focus:ring-alpharo-500/20 focus:border-alpharo-500 text-xs cursor-pointer bg-white font-medium"
            >
              <option v-for="option in shippingStatusOptions" :key="option.value" :value="option.value">{{ option.label }}</option>
            </select>
          </div>

          <div>
            <label for="supplier-manage-shipping-form-location" class="block font-semibold text-slate-700 mb-1">
              Posisi / Titik Lokasi Terkini Kurir <span class="text-rose-500">*</span>
            </label>
            <input id="supplier-manage-shipping-form-location"
              v-model="manageShippingForm.location"
              type="text"
              required
              placeholder="Contoh: Tol Jakarta-Cikampek KM 14 / Hub Cakung"
              class="w-full px-3 py-2 border border-slate-300 rounded-lg focus:outline-hidden focus:ring-2 focus:ring-alpharo-500/20 focus:border-alpharo-500 text-xs bg-white text-slate-900"
            />
          </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
          <div>
            <label for="supplier-manage-shipping-form-courier" class="block font-semibold text-slate-700 mb-1">Ekspedisi / Kurir</label>
            <input id="supplier-manage-shipping-form-courier"
              v-model="manageShippingForm.courier"
              type="text"
              class="w-full px-3 py-2 border border-slate-300 rounded-lg focus:outline-hidden focus:ring-2 focus:ring-alpharo-500/20 focus:border-alpharo-500 text-xs bg-white"
            />
          </div>

          <div>
            <label for="supplier-manage-shipping-form-tracking-number" class="block font-semibold text-slate-700 mb-1">No. Resi / Plat Mobil</label>
            <input id="supplier-manage-shipping-form-tracking-number"
              v-model="manageShippingForm.tracking_number"
              type="text"
              class="w-full px-3 py-2 border border-slate-300 rounded-lg focus:outline-hidden focus:ring-2 focus:ring-alpharo-500/20 focus:border-alpharo-500 text-xs font-mono font-semibold bg-white"
            />
          </div>

          <div>
            <label for="supplier-manage-shipping-form-est-arrival" class="block font-semibold text-slate-700 mb-1">Estimasi Tiba (ETA)</label>
            <input id="supplier-manage-shipping-form-est-arrival"
              v-model="manageShippingForm.est_arrival"
              type="text"
              placeholder="Contoh: Hari ini, 16:30 WIB"
              class="w-full px-3 py-2 border border-slate-300 rounded-lg focus:outline-hidden focus:ring-2 focus:ring-alpharo-500/20 focus:border-alpharo-500 text-xs bg-white"
            />
          </div>
        </div>

        <div>
          <label for="supplier-manage-shipping-form-notes" class="block font-semibold text-slate-700 mb-1">Catatan Tambahan Kurir / Kondisi Pengiriman</label>
          <textarea id="supplier-manage-shipping-form-notes"
            v-model="manageShippingForm.notes"
            rows="2"
            placeholder="Contoh: Driver Pak Joko (0812-xxxx-xxxx), armada truk colt diesel B 9123 ABC sudah keluar tol dekat lokasi gudang."
            class="w-full px-3 py-2 border border-slate-300 rounded-lg focus:outline-hidden focus:ring-2 focus:ring-alpharo-500/20 focus:border-alpharo-500 text-xs bg-white text-slate-800"
          ></textarea>
        </div>

        <!-- Riwayat Checkpoint Pengiriman Sebelumnya (Flat Divided List) -->
        <div v-if="activePO.delivery_info?.milestones?.length" class="pt-3 border-t border-slate-200 space-y-2">
          <p class="font-semibold text-slate-800 text-xs">Riwayat checkpoint terkirim</p>
          <div class="divide-y divide-slate-100 max-h-36 overflow-y-auto pr-1">
            <div
              v-for="ms in activePO.delivery_info.milestones"
              :key="ms.id"
              class="py-2 text-xs flex items-center justify-between gap-2"
            >
              <div>
                <span class="font-semibold text-slate-900">{{ ms.status }}</span>
                <span class="text-slate-500 ml-1.5">&bull; {{ ms.location }}</span>
                <p v-if="ms.notes" class="text-slate-500 italic text-xs mt-0.5">{{ ms.notes }}</p>
              </div>
              <span class="text-xs font-mono text-slate-500 shrink-0">{{ ms.timestamp }}</span>
            </div>
          </div>
        </div>

        <!-- Footer Actions -->
        <div class="flex flex-wrap items-center justify-end gap-2 pt-3 border-t border-slate-200">
          <button
            type="button"
            class="ui-btn ui-btn-secondary"
            @click="manageShippingModalOpen = false"
          >
            Batal
          </button>
          <button
            type="submit"
            :disabled="submittingShipping"
            class="ui-btn ui-btn-primary"
          >
            <Truck class="w-3.5 h-3.5" />
            <span>{{ submittingShipping ? 'Menyimpan...' : 'Simpan Update Kurir' }}</span>
          </button>
        </div>
      </form>
    </Modal>

    <!-- ======================================================== -->
    <!-- MODAL 7: KIRIM INVOICE TAGIHAN PO KE FINANCE             -->
    <!-- ======================================================== -->
    <Modal
      v-model="supplierInvoiceModalOpen"
      :title="'Kirim Invoice ke Finance: ' + (activePO?.purchase_code || '')"
      subtitle="Terbitkan dan kirim tagihan resmi PO ke Finance CV Alpharo untuk dibayar melalui Midtrans (VA / QRIS)."
      size="md"
    >
      <form v-if="activePO" class="space-y-4 text-xs" @submit.prevent="submitSupplierInvoice">
        <dl class="pb-3 border-b border-slate-200 space-y-1.5">
          <div class="flex justify-between">
            <dt class="text-slate-500">Kode PO</dt>
            <dd class="font-mono font-semibold text-slate-900">{{ activePO.purchase_code }}</dd>
          </div>
          <div class="flex justify-between gap-3">
            <dt class="text-slate-500">Keperluan</dt>
            <dd class="font-semibold text-slate-800 text-right">{{ poScopeLabel(activePO) }}</dd>
          </div>
          <div class="flex justify-between pt-1.5 border-t border-slate-100">
            <dt class="text-slate-700 font-semibold">Nilai Tagihan (Terkunci dari PO)</dt>
            <dd class="font-mono font-bold tabular-nums text-slate-900">Rp {{ Number(activePO.total_price || 0).toLocaleString('id-ID') }}</dd>
          </div>
        </dl>

        <div>
          <label for="supplier-supplier-invoice-form-invoice-number" class="block font-semibold text-slate-700 mb-1">Nomor Invoice Supplier <span class="text-rose-500">*</span></label>
          <input id="supplier-supplier-invoice-form-invoice-number"
            v-model="supplierInvoiceForm.invoice_number"
            type="text"
            required
            maxlength="100"
            placeholder="Contoh: INV-SUP-2026-001"
            class="w-full px-3 py-2 border border-slate-300 rounded-lg font-mono text-xs bg-white"
          />
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
          <div>
            <label for="supplier-supplier-invoice-form-invoice-date" class="block font-semibold text-slate-700 mb-1">Tanggal Invoice <span class="text-rose-500">*</span></label>
            <input id="supplier-supplier-invoice-form-invoice-date"
              v-model="supplierInvoiceForm.invoice_date"
              type="date"
              required
              class="w-full px-3 py-2 border border-slate-300 rounded-lg text-xs bg-white"
            />
          </div>
          <div>
            <label for="supplier-supplier-invoice-form-due-date" class="block font-semibold text-slate-700 mb-1">Tanggal Jatuh Tempo <span class="text-rose-500">*</span></label>
            <input id="supplier-supplier-invoice-form-due-date"
              v-model="supplierInvoiceForm.due_date"
              type="date"
              :min="supplierInvoiceForm.invoice_date"
              required
              class="w-full px-3 py-2 border border-slate-300 rounded-lg text-xs bg-white"
            />
          </div>
        </div>

        <div>
          <label for="supplier-supplier-invoice-form-notes" class="block font-semibold text-slate-700 mb-1">Catatan Tagihan (Opsional)</label>
          <textarea id="supplier-supplier-invoice-form-notes"
            v-model="supplierInvoiceForm.notes"
            rows="2"
            maxlength="2000"
            placeholder="Contoh: Mohon pelunasan sesuai nilai PO melalui Midtrans VA/QRIS."
            class="w-full px-3 py-2 border border-slate-300 rounded-lg text-xs bg-white"
          ></textarea>
        </div>

        <div class="flex flex-wrap items-center justify-end gap-2 pt-3 border-t border-slate-200">
          <button
            type="button"
            class="ui-btn ui-btn-secondary"
            @click="supplierInvoiceModalOpen = false"
          >
            Batal
          </button>
          <button
            type="submit"
            :disabled="sendingSupplierInvoice"
            class="ui-btn ui-btn-primary"
          >
            {{ sendingSupplierInvoice ? 'Mengirim Invoice...' : 'Kirim Invoice ke Finance' }}
          </button>
        </div>
      </form>
    </Modal>

    <PurchaseInvoiceModal
      v-model="supplierInvoiceViewOpen"
      :purchase="activePO"
      role="supplier"
      @updated="onSupplierInvoiceUpdated"
    />
  </div>
</template>

<script setup>
import { ref, computed, watch, onMounted, onUnmounted } from 'vue';
import { Link } from '@inertiajs/vue3';
import { useRoute, useRouter } from '../../navigation';
import AlpharoLogo from '../../components/common/AlpharoLogo.vue';
import Modal from '../../components/common/Modal.vue';
import PurchaseInvoiceModal from '../../components/common/PurchaseInvoiceModal.vue';
import { store, storeActions } from '../../stores/mockData';
import { useToast } from '../../services/toast';
import PurchaseItemList from '../../components/common/PurchaseItemList.vue';
import { SHIPPING_STATUS, SUPPLIER_SHIPPING_STATUS_OPTIONS, normalizeShippingStatus } from '../../services/shippingStatus';
import api from '../../services/api';
import { purchaseWorkflow } from '../../services/purchaseWorkflow';
import { orderError } from '../../services/orderWorkflow';
import { logout } from '../../services/session';
import {
  Truck,
  LogOut,
  Bell,
  Mail,
  CheckCircle,
  CheckCircle2,
  ShoppingBag,
  Clock,
  Search,
  Check,
  RefreshCw,
  AlertTriangle,
  Printer,
  User,
  Camera,
  Video,
  Eye,
  FileText,
  X,
} from 'lucide-vue-next';

const router = useRouter();
const route = useRoute();
const toast = useToast();
const handleLogout = async () => {
  try { await logout(); } catch (error) { toast.error(orderError(error)); }
};

const serverSupplier = ref(null);
async function loadAuthenticatedSupplier() {
  try {
    const { data } = await api.get('/suppliers', { params: { per_page: 'all' } });
    const row = Array.isArray(data?.data) ? data.data[0] : null;
    if (row) {
      serverSupplier.value = {
        ...row,
        contactPerson: row.contactPerson || row.contact_person || store.currentUser?.name || row.name,
        bankName: row.bankName || row.bank_name || '',
        bankAccountNumber: row.bankAccountNumber || row.bank_account_number || '',
        bankAccountName: row.bankAccountName || row.bank_account_name || '',
      };
    }
  } catch {
    /* Fallback to store supplier records when offline. */
  }
}

let purchaseRefreshTimer;
const refreshPurchases = () => {
  if (document.visibilityState === 'visible') storeActions.loadPurchases().catch(() => {});
};
onMounted(() => {
  loadAuthenticatedSupplier();
  storeActions.loadPurchases().catch(error => toast.error(orderError(error)));
  window.addEventListener('focus', refreshPurchases);
  purchaseRefreshTimer = window.setInterval(refreshPurchases, 30000);
});
onUnmounted(() => {
  window.removeEventListener('focus', refreshPurchases);
  window.clearInterval(purchaseRefreshTimer);
});

const validTabs = ['orders', 'shipments', 'discrepancy', 'profile'];
const activeTab = ref(validTabs.includes(route.query.tab) ? route.query.tab : 'orders');
watch(() => route.query.tab, tab => { activeTab.value = validTabs.includes(tab) ? tab : 'orders'; });
const switchTab = tab => {
  activeTab.value = tab;
  router.replace({ query: { ...route.query, tab } });
};
const orderSearch = ref('');
const statusFilter = ref('');

const detailModalOpen = ref(false);
const confirmModalOpen = ref(false);
const rejectModalOpen = ref(false);
const rejectReason = ref('');
const commonRejectReasons = [
  'Stok barang kosong di gudang prinsipal',
  'Spesifikasi barang diskontinu / EOL',
  'Harga beli berubah dari prinsipal',
  'Estimasi pengiriman melebihi batas waktu tender',
];
const dispatchModalOpen = ref(false);
const resolutionModalOpen = ref(false);
const manageShippingModalOpen = ref(false);
const mediaPreviewModalOpen = ref(false);
const activePreviewMedia = ref(null);

const activePO = ref(null);
const confirmNotes = ref('');

const manageShippingForm = ref({
  shipping_status: SHIPPING_STATUS.DISPATCHED,
  location: '',
  courier: '',
  tracking_number: '',
  est_arrival: '',
  notes: '',
});

const openMediaPreview = (mediaItem) => {
  activePreviewMedia.value = mediaItem;
  mediaPreviewModalOpen.value = true;
};

const dispatchForm = ref({
  surat_jalan: '',
  courier: 'Armada Internal Supplier (Driver Perusahaan)',
  tracking_number: '',
  dispatch_date: new Date().toISOString().split('T')[0],
  est_arrival: new Date(Date.now() + 86400000).toISOString().split('T')[0],
  notes: '',
});

const resolutionForm = ref({
  replacement_surat_jalan: '',
  action: 'Penggantian Unit Baru 100% Sesuai Spesifikasi',
  courier: 'Armada Internal Supplier (Driver Pengganti)',
  tracking_number: '',
  dispatch_date: new Date().toISOString().split('T')[0],
  est_arrival: new Date(Date.now() + 86400000).toISOString().split('T')[0],
  notes: '',
});

// Detect current active supplier
const currentSupplier = computed(() => {
  if (serverSupplier.value) return serverSupplier.value;
  const user = store.currentUser;
  if (user?.email) {
    const s = (store.suppliers || []).find((x) => x.email?.toLowerCase() === user.email?.toLowerCase());
    if (s) return s;
  }
  if (user?.supplierId) {
    const s = (store.suppliers || []).find((x) => x.id === user.supplierId);
    if (s) return s;
  }
  if (user?.supplierName) {
    const s = (store.suppliers || []).find((x) => x.name.toLowerCase() === user.supplierName.toLowerCase());
    if (s) return s;
  }
  // Tidak ada fallback data dummy: tampilkan placeholder netral sampai profil server termuat.
  return {
    id: null,
    code: '',
    name: store.currentUser?.name || '',
    contactPerson: '',
    phone: '',
    email: store.currentUser?.email || '',
    npwp: '',
    bankName: '',
    bankAccountNumber: '',
    bankAccountName: '',
  };
});

// Purchases belonging to this supplier
const supplierPurchases = computed(() => {
  const supId = currentSupplier.value?.id;
  const supName = (currentSupplier.value?.name || '').toLowerCase();
  const supEmail = (currentSupplier.value?.email || '').toLowerCase();
  return (store.purchases || []).filter((p) => {
    if (serverSupplier.value && supId && p.supplier_id) {
      return Number(p.supplier_id) === Number(supId);
    }
    const pSup = (p.default_supplier || '').toLowerCase();
    const pEmail = (p.supplier_email || '').toLowerCase();
    const hasItem = p.items?.some((i) => (i.supplier || '').toLowerCase().includes(supName));
    return (supName && pSup.includes(supName)) || (supEmail && pEmail === supEmail) || hasItem;
  });
});

const pendingConfirmationCount = computed(() => {
  return supplierPurchases.value.filter(
    (p) => p.supplier_status === 'Menunggu Konfirmasi' || !p.supplier_status
  ).length;
});

const inProgressDeliveryCount = computed(() => {
  return supplierPurchases.value.filter(
    (p) => !isReceiptConfirmedByWarehouse(p)
      && ['Dikonfirmasi Supplier', 'Sedang Disiapkan', 'Dikirim ke Gudang CV', 'Barang Pengganti Dikirim'].includes(p.supplier_status)
  ).length;
});

const completedCount = computed(() => {
  return supplierPurchases.value.filter((p) => isReceiptConfirmedByWarehouse(p)).length;
});

const tabs = computed(() => [
  { key: 'orders', label: 'Pesanan Pembelian Masuk', icon: ShoppingBag, badge: pendingConfirmationCount.value },
  { key: 'shipments', label: 'Surat Jalan & Pengiriman', icon: Truck, badge: dispatchedPurchases.value.length },
  { key: 'discrepancy', label: 'Tindak Lanjut Barang / Retur', icon: AlertTriangle, badge: discrepancyPurchases.value.length },
  { key: 'profile', label: 'Profil Rekanan & Rekening', icon: User, badge: null },
]);

const poScopeLabel = (p) => p?.project_name || p?.request_purpose || p?.notes || 'Pengadaan Stok Gudang CV Alpharo';
const poInvoiceNumber = (p) => p?.supplier_invoice?.invoice_number || p?.invoice_number || '';

const poDateFormat = new Intl.DateTimeFormat('id-ID', { day: '2-digit', month: 'short', year: 'numeric', timeZone: 'Asia/Jakarta' });
function displayOrderDate(value) {
  if (!value) return '—';
  const date = new Date(value);
  return Number.isNaN(date.getTime()) ? value : poDateFormat.format(date);
}

const filteredPurchases = computed(() => {
  return supplierPurchases.value.filter((p) => {
    if (statusFilter.value) {
      let group = p.supplier_status || 'Menunggu Konfirmasi';
      if (isReceiptConfirmedByWarehouse(p)) group = 'Diterima Gudang';
      else if (group === 'Sedang Disiapkan') group = 'Dikonfirmasi Supplier';
      else if (group === 'Ketidaksesuaian Fisik (Menunggu Retur)') group = 'Ketidaksesuaian';
      else if (group === 'Barang Pengganti Dikirim') group = 'Dikirim ke Gudang CV';
      if (group !== statusFilter.value) return false;
    }
    if (orderSearch.value) {
      const q = orderSearch.value.toLowerCase();
      const code = (p.purchase_code || '').toLowerCase();
      const inv = poInvoiceNumber(p).toLowerCase();
      const proj = poScopeLabel(p).toLowerCase();
      const hasItem = p.items?.some((i) => (i.barang || i.name || '').toLowerCase().includes(q));
      if (!code.includes(q) && !inv.includes(q) && !proj.includes(q) && !hasItem) {
        return false;
      }
    }
    return true;
  });
});

const dispatchedPurchases = computed(() => {
  return supplierPurchases.value.filter(
    (p) => p.delivery_info || p.supplier_status === 'Dikirim ke Gudang CV' || p.supplier_status === 'Diterima Gudang'
  );
});

const discrepancyPurchases = computed(() => {
  return supplierPurchases.value.filter(
    (p) => p.discrepancy_reason ||
           p.discrepancy_info ||
           (Array.isArray(p.return_items) && p.return_items.length > 0) ||
           p.supplier_status === 'Ketidaksesuaian Fisik (Menunggu Retur)' ||
           p.supplier_status === 'Barang Pengganti Dipesan' ||
           p.supplier_status === 'Barang Pengganti Dikirim' ||
           p.supplier_status === 'Ketidaksesuaian'
  );
});

const needsSupplierReshipment = (p) => {
  if (!p) return false;
  return ['Ketidaksesuaian Fisik (Menunggu Retur)', 'Ketidaksesuaian', 'Barang Pengganti Dipesan'].includes(p.supplier_status);
};

const getRejectedItemsForSupplier = (p) => {
  if (!p) return [];
  const rawDiscrepancy = Array.isArray(p.discrepancy_items) && p.discrepancy_items.length > 0
    ? p.discrepancy_items
    : (Array.isArray(p.discrepancy_info?.items) && p.discrepancy_info.items.length > 0 ? p.discrepancy_info.items : null);
  if (rawDiscrepancy) {
    return rawDiscrepancy.map((item) => ({
      barang: item.barang || item.name || item.sku || 'Barang',
      damaged_qty: Number(item.damaged_qty ?? item.rejected_qty ?? 0),
      total_qty: Number(item.total_qty ?? item.expected_qty ?? 0),
      unit: item.unit || 'UNIT',
      notes: item.notes || item.reason || '',
    }));
  }
  if (Array.isArray(p.return_items) && p.return_items.length > 0) {
    return p.return_items.map((item) => ({
      barang: item.name || item.barang || item.sku || 'Barang',
      damaged_qty: Number(item.rejected_qty ?? 0),
      total_qty: 0,
      unit: item.unit || 'UNIT',
      notes: item.reason || '',
    }));
  }
  return [];
};

const getDiscrepancySummaryText = (p) => {
  if (!p) return '';
  if (p.discrepancy_reason) return p.discrepancy_reason;
  if (p.discrepancy_info?.notes) return p.discrepancy_info.notes;
  const items = getRejectedItemsForSupplier(p);
  if (items.length > 0) {
    return items.map((item) => `${item.barang} (${item.damaged_qty} ${item.unit})${item.notes ? `: ${item.notes}` : ''}`).join('; ');
  }
  return 'Spesifikasi barang tidak sesuai atau terdapat kerusakan fisik saat diperiksa di gudang.';
};

const receiptPhotoUrls = ref({});
const loadingReceiptPhotoKey = ref('');

const getRejectedPhotoEntries = (p) => {
  if (!p || !Array.isArray(p.receipts)) return [];
  const entries = [];
  for (const r of p.receipts) {
    const hasRejected = Array.isArray(r.lines) && r.lines.some((line) => Number(line.rejected_qty) > 0);
    if (!hasRejected) continue;
    const items = Array.isArray(r.proof_photo_items) && r.proof_photo_items.length > 0
      ? r.proof_photo_items
      : (r.has_proof_photo ? [{ index: 0, name: r.proof_photo_name || `Bukti Foto #${r.id}` }] : []);
    for (const item of items) {
      entries.push({
        key: `${r.id}-${item.index}`,
        receiptId: r.id,
        index: Number(item.index ?? 0),
        name: item.name || `Bukti Foto ${Number(item.index ?? 0) + 1}`,
        label: `Bukti Foto ${Number(item.index ?? 0) + 1}`,
      });
    }
  }
  return entries;
};

const openWarehouseReceiptPhoto = async (purchase, entry) => {
  if (!purchase?.id || !entry?.receiptId) return;
  const key = `${purchase.id}-${entry.key}`;
  if (receiptPhotoUrls.value[key]) {
    openMediaPreview({
      type: 'image',
      url: receiptPhotoUrls.value[key],
      name: entry.name,
      size: '',
    });
    return;
  }
  loadingReceiptPhotoKey.value = key;
  try {
    const blob = await purchaseWorkflow.getReceiptPhoto(purchase.id, entry.receiptId, entry.index);
    const url = URL.createObjectURL(blob);
    receiptPhotoUrls.value = { ...receiptPhotoUrls.value, [key]: url };
    openMediaPreview({
      type: 'image',
      url,
      name: entry.name,
      size: '',
    });
  } catch (error) {
    toast.error(orderError(error));
  } finally {
    loadingReceiptPhotoKey.value = '';
  }
};

onUnmounted(() => {
  for (const url of Object.values(receiptPhotoUrls.value)) {
    if (url) URL.revokeObjectURL(url);
  }
});

// Open Modals
const openDetail = (p) => {
  activePO.value = p;
  detailModalOpen.value = true;
};

const openConfirmModal = (p) => {
  activePO.value = p;
  confirmNotes.value = 'Stok barang tersedia lengkap di gudang kami dan siap diproses.';
  confirmModalOpen.value = true;
};

const submittingConfirm = ref(false);
const submittingReject = ref(false);

const submitConfirmPO = async () => {
  if (!activePO.value || submittingConfirm.value) return;
  submittingConfirm.value = true;
  try {
    await storeActions.confirmPurchaseOrderBySupplier(activePO.value.purchase_code, confirmNotes.value);
    toast.success(`Pesanan ${activePO.value.purchase_code} berhasil dikonfirmasi!`);
    confirmModalOpen.value = false;
  } catch (error) {
    toast.error(orderError(error));
  } finally {
    submittingConfirm.value = false;
  }
};

const openRejectModal = (p) => {
  activePO.value = p;
  rejectReason.value = '';
  confirmModalOpen.value = false;
  rejectModalOpen.value = true;
};

const submitRejectPO = async () => {
  if (!activePO.value || !rejectReason.value.trim() || submittingReject.value) return;
  submittingReject.value = true;
  try {
    await storeActions.rejectPurchaseOrderBySupplier(activePO.value.purchase_code, rejectReason.value.trim());
    toast.error(`Pesanan ${activePO.value.purchase_code} ditolak. Tim Finance telah menerima notifikasi.`);
    rejectModalOpen.value = false;
  } catch (error) {
    toast.error(orderError(error));
  } finally {
    submittingReject.value = false;
  }
};

const submittingDispatch = ref(false);

const openDispatchModal = (p) => {
  activePO.value = p;
  const randNum = Math.floor(100 + Math.random() * 900);
  const codeShort = (currentSupplier.value?.code || 'SUP').slice(-3);
  const today = new Date().toLocaleDateString('en-CA', { timeZone: 'Asia/Jakarta' });
  const due = new Date(Date.now() + 14 * 86400000).toLocaleDateString('en-CA', { timeZone: 'Asia/Jakarta' });
  dispatchForm.value = {
    surat_jalan: `SJ/${codeShort}/${new Date().getFullYear()}/${randNum}`,
    courier: 'Armada Internal Supplier (Driver Perusahaan)',
    tracking_number: `B ${Math.floor(1000 + Math.random() * 9000)} ${['UYT', 'JKT', 'BGR', 'SMN'][Math.floor(Math.random() * 4)]}`,
    dispatch_date: today,
    est_arrival: new Date(Date.now() + 86400000).toLocaleDateString('en-CA', { timeZone: 'Asia/Jakarta' }),
    notes: 'Barang dikemas rapi dalam kemasan bersegel resmi garansi distributor.',
    also_send_invoice: canSendSupplierInvoice(p),
    invoice_number: String(p.purchase_code || '').replace(/^PO-/i, 'INVS-') || `INVS-${p.id}`,
    invoice_date: today,
    due_date: due,
  };
  dispatchModalOpen.value = true;
};

const submitDispatch = async () => {
  if (!activePO.value || submittingDispatch.value) return;
  submittingDispatch.value = true;
  try {
    const targetPo = activePO.value;
    const sendInvoiceTogether = Boolean(dispatchForm.value.also_send_invoice) && canSendSupplierInvoice(targetPo);
    await storeActions.dispatchSupplierDelivery(targetPo.purchase_code, dispatchForm.value);
    if (sendInvoiceTogether) {
      try {
        const updated = await purchaseWorkflow.sendSupplierInvoice(targetPo.id, {
          invoice_number: dispatchForm.value.invoice_number,
          invoice_date: dispatchForm.value.invoice_date,
          due_date: dispatchForm.value.due_date,
          notes: dispatchForm.value.notes || '',
        });
        if (updated) {
          storeActions.mergePurchases([updated]);
        }
        toast.success(`Barang PO ${targetPo.purchase_code} diberangkatkan ke Gudang & Invoice ${dispatchForm.value.invoice_number} terkirim ke Finance!`);
      } catch (invError) {
        toast.warning(`Barang berhasil diberangkatkan, tetapi pengiriman invoice gagal: ${orderError(invError)}. Silakan klik tombol Kirim Invoice.`);
      }
    } else {
      toast.success(`Barang PO ${targetPo.purchase_code} telah diberangkatkan ke CV Alpharo! Surat Jalan: ${dispatchForm.value.surat_jalan}`);
    }
    dispatchModalOpen.value = false;
  } catch (error) {
    toast.error(orderError(error));
  } finally {
    submittingDispatch.value = false;
  }
};

const openResolutionModal = (p) => {
  activePO.value = p;
  const randNum = Math.floor(100 + Math.random() * 900);
  const codeShort = (currentSupplier.value?.code || 'SUP').slice(-3);
  resolutionForm.value = {
    replacement_surat_jalan: p.discrepancy_resolution?.replacement_surat_jalan || `SJ-REP/${codeShort}/${new Date().getFullYear()}/${randNum}`,
    action: p.discrepancy_resolution?.action || 'Penggantian Unit Baru 100% Sesuai Spesifikasi',
    courier: p.discrepancy_resolution?.courier || 'Armada Internal Supplier (Driver Pengganti)',
    tracking_number: p.discrepancy_resolution?.tracking_number || `B ${Math.floor(1000 + Math.random() * 9000)} ${['UYT', 'JKT', 'BGR', 'SMN'][Math.floor(Math.random() * 4)]}`,
    dispatch_date: new Date().toISOString().split('T')[0],
    est_arrival: new Date(Date.now() + 86400000).toISOString().split('T')[0],
    notes: p.discrepancy_resolution?.notes || 'Unit pengganti telah diperiksa lolos QC dan dikirimkan kembali ke gudang CV Alpharo.',
  };
  resolutionModalOpen.value = true;
};

const submitResolution = async () => {
  if (!activePO.value || submittingResolution.value) return;
  submittingResolution.value = true;
  try {
    await storeActions.resolveSupplierDiscrepancy(activePO.value.purchase_code, resolutionForm.value);
    toast.success(`Barang pengganti telah dikirim untuk PO ${activePO.value.purchase_code}!`);
    resolutionModalOpen.value = false;
  } catch (error) {
    toast.error(orderError(error));
  } finally {
    submittingResolution.value = false;
  }
};

const isReceiptConfirmedByWarehouse = (p) => {
  if (!p) return false;
  const s = String(p.supplier_status || '').toLowerCase();
  const st = String(p.status || '').toLowerCase();
  if (
    st === 'perlu_tindak_lanjut' ||
    st === 'diterima_sebagian' ||
    needsSupplierReshipment(p) ||
    s === 'barang pengganti dikirim' ||
    s === 'dikirim ke gudang cv'
  ) {
    return false;
  }
  return s.includes('diterima gudang') || st === 'diterima_gudang';
};

// Compact display labels only; persisted workflow values remain unchanged.
const getOrderStatus = (p) => {
  const status = p.supplier_status;
  if (isReceiptConfirmedByWarehouse(p)) return { label: 'Diterima gudang', color: 'text-green-700 font-semibold' };
  if (!status || status === 'Menunggu Konfirmasi') return { label: 'Menunggu konfirmasi', color: 'text-amber-800' };
  if (['Dikonfirmasi Supplier', 'Sedang Disiapkan'].includes(status)) return { label: 'Disiapkan', color: 'text-alpharo-700' };
  if (needsSupplierReshipment(p)) return { label: 'Perlu kirim ulang', color: 'text-rose-700' };
  if (status === 'Diterima Sebagian') return { label: 'Diterima sebagian', color: 'text-amber-800' };

  const shippingStatus = p.delivery_info?.shipping_status;
  if (shippingStatus) {
    const labels = {
      [SHIPPING_STATUS.PACKING]: { label: 'Dikemas', color: 'text-alpharo-700' },
      [SHIPPING_STATUS.DISPATCHED]: { label: 'Dijemput kurir', color: 'text-alpharo-700' },
      [SHIPPING_STATUS.OUT_FOR_DELIVERY]: { label: 'Menuju gudang', color: 'text-alpharo-700' },
      [SHIPPING_STATUS.ARRIVED]: { label: 'Tiba di gudang', color: 'text-alpharo-700' },
      [SHIPPING_STATUS.DELAYED]: { label: 'Pengiriman tertunda', color: 'text-amber-800' },
      [SHIPPING_STATUS.REPLACEMENT]: { label: 'Pengganti dikirim', color: 'text-alpharo-700' },
      [SHIPPING_STATUS.RETURN_PENDING]: { label: 'Perlu kirim ulang', color: 'text-rose-700' },
    };
    return labels[normalizeShippingStatus(shippingStatus)] || { label: shippingStatus, color: 'text-slate-600' };
  }
  if (status === 'Dikirim ke Gudang CV') return { label: 'Dalam pengiriman', color: 'text-alpharo-700' };
  if (status === 'Barang Pengganti Dikirim') return { label: 'Pengganti dikirim', color: 'text-alpharo-700' };
  return { label: status, color: 'text-slate-600' };
};

const shippingStatusOptions = computed(() => {
  return SUPPLIER_SHIPPING_STATUS_OPTIONS;
});

const openManageShippingModal = (p) => {
  activePO.value = p;
  let status = normalizeShippingStatus(p.delivery_info?.shipping_status);
  // Supplier cannot set or maintain ARRIVED ("Barang sudah sampai di gudang"); fallback to OUT_FOR_DELIVERY
  if (status === SHIPPING_STATUS.ARRIVED || status === SHIPPING_STATUS.RETURN_PENDING) {
    status = SHIPPING_STATUS.OUT_FOR_DELIVERY;
  }
  manageShippingForm.value = {
    shipping_status: status || SHIPPING_STATUS.DISPATCHED,
    location: p.delivery_info?.current_location || 'Dalam Perjalanan Menuju Gudang CV Alpharo',
    courier: p.delivery_info?.courier || 'Armada Internal Supplier',
    tracking_number: p.delivery_info?.tracking_number || '-',
    est_arrival: p.delivery_info?.est_arrival || 'Hari ini',
    notes: p.delivery_info?.notes || '',
  };
  manageShippingModalOpen.value = true;
};

const submittingResolution = ref(false);
const submittingShipping = ref(false);

const submitManageShipping = async () => {
  if (!activePO.value || submittingShipping.value) return;
  submittingShipping.value = true;
  try {
    await storeActions.updateSupplierShipmentStatus(activePO.value.purchase_code, manageShippingForm.value);
    toast.success(`Status pengiriman PO ${activePO.value.purchase_code} berhasil diperbarui secara real-time!`);
    manageShippingModalOpen.value = false;
  } catch (error) {
    toast.error(orderError(error));
  } finally {
    submittingShipping.value = false;
  }
};

const supplierInvoiceModalOpen = ref(false);
const supplierInvoiceViewOpen = ref(false);
const sendingSupplierInvoice = ref(false);
const supplierInvoiceForm = ref({
  invoice_number: '',
  invoice_date: '',
  due_date: '',
  notes: '',
});

const hasSupplierInvoice = (p) => Boolean(
  p && (p.supplier_invoice || p.payment_status === 'UNPAID' || p.payment_status === 'PAID'),
);

const openSupplierInvoiceView = (p) => {
  activePO.value = p;
  supplierInvoiceViewOpen.value = true;
};

const onSupplierInvoiceUpdated = (updated) => {
  if (updated) {
    storeActions.mergePurchases([updated]);
    activePO.value = updated;
  }
  storeActions.loadPurchases().catch(() => {});
};

const canSendSupplierInvoice = (p) => {
  if (!p || !p.id) return false;
  if (p.status === 'DIBATALKAN' || p.payment_status === 'PAID' || p.payment_status === 'UNPAID' || p.supplier_invoice) return false;
  if (Number(p.total_price || 0) <= 0) return false;
  const st = p.supplier_status || 'Menunggu Konfirmasi';
  return !['Menunggu Konfirmasi', 'Ditolak Supplier'].includes(st);
};

const openSupplierInvoiceModal = (p) => {
  activePO.value = p;
  const today = new Date().toLocaleDateString('en-CA', { timeZone: 'Asia/Jakarta' });
  const due = new Date(Date.now() + 14 * 86400000).toLocaleDateString('en-CA', { timeZone: 'Asia/Jakarta' });
  supplierInvoiceForm.value = {
    invoice_number: String(p.purchase_code || '').replace(/^PO-/i, 'INVS-') || `INVS-${p.id}`,
    invoice_date: today,
    due_date: due,
    notes: '',
  };
  supplierInvoiceModalOpen.value = true;
};

const submitSupplierInvoice = async () => {
  if (!activePO.value || sendingSupplierInvoice.value) return;
  sendingSupplierInvoice.value = true;
  try {
    const updated = await purchaseWorkflow.sendSupplierInvoice(activePO.value.id, supplierInvoiceForm.value);
    if (updated) {
      storeActions.mergePurchases([updated]);
    }
    toast.success(`Invoice ${supplierInvoiceForm.value.invoice_number} berhasil dikirim ke Finance untuk pembayaran Midtrans.`);
    supplierInvoiceModalOpen.value = false;
  } catch (error) {
    toast.error(orderError(error));
  } finally {
    sendingSupplierInvoice.value = false;
  }
};

const printPO = () => {
  window.print();
};
</script>

