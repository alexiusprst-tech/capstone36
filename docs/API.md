# API & Route Contract — Sistem Informasi Operasional CV Alpharo Artha Jaya

**Version:** 2.3  
**Baseline:** 30 Desember 2026 (Pasca Revisi R1–R10, CAPS-30/32 Aktif, & Migrasi Supabase PostgreSQL 17.12).  
**Backend:** Laravel 13.x / PHP 8.3+  
**Frontend:** Vue 3 + Inertia.js v2 + Tailwind CSS v4  
**Database:** Supabase PostgreSQL 17.12 (SQLite `:memory:` terisolasi untuk pengujian otomatis)  
**Authentication:** Laravel Sanctum (Stateful Session + CSRF / Bearer Token)  
**Authorization:** `EnsureApiAccess` + `EnsurePageRole` + Controller-level RBAC & Ownership Checks

---

## 1. Purpose

Dokumen ini mendefinisikan kontrak lengkap rute halaman Inertia dan endpoint API internal untuk **Sistem Informasi Operasional CV Alpharo Artha Jaya**. Kontrak ini bersumber langsung dari implementasi aktif pada [routes/api.php](../backend/routes/api.php), [routes/web.php](../backend/routes/web.php), [config/pages.php](../backend/config/pages.php), [EnsureApiAccess.php](../backend/app/Http/Middleware/EnsureApiAccess.php), serta seluruh controller dan service domain terkait.

Ruang lingkup endpoint mencakup:
- Autentikasi sesi web & token Sanctum.
- Pengelolaan Master Data (Customer, Katalog Barang/Kategori/Satuan, Supplier, Wilayah DKI).
- Siklus Pesanan Penjualan (*Sales Order*), alokasi stok, dan persetujuan Direktur (`>= Rp5.000.000`).
- Siklus Pengadaan Gudang–Finance–Supplier (*Material Request* → *Purchase Order* → *Receiving/QC* → *Follow-up & Replacement*).
- Penerbitan Invoice Finance (DOCX/PDF/Pratinjau) dan arsip dokumen.
- Pengelolaan Template & Dokumen SPJ (15 jenis dokumen).
- Manajemen Akun internal dan jejak audit/mutasi stok (*Stock Ledger*).

API internal memakai autentikasi sesuai peran. Login dan referensi wilayah tersedia untuk publik. Customer membuka invoice melalui rute web dengan token khusus yang dijelaskan di bagian 10. Bagian 19 mencatat kontrak Sprint 2 yang masih direncanakan.

---

## 2. General Conventions

### 2.1 Base URL
- **Development:** `http://localhost:8000` (API prefix `/api`).
- **Production:** mengikuti `APP_URL`.
- Kirim header `Accept: application/json` untuk seluruh request API; `Content-Type: application/json` untuk payload JSON; `multipart/form-data` untuk unggah berkas.

### 2.2 Authentication
- Seluruh endpoint API selain `POST /api/auth/login`, `GET /api/regions`, dan `GET /api/regions/tree` wajib melewati middleware `auth:sanctum`.
- Halaman web terproteksi wajib melewati middleware `auth` dan `EnsurePageRole`.
- **Unduhan dokumen & template** (`/api/orders/{order}/invoice/download`, `/api/documents/{id}/download`, `/api/document-templates/{id}/download-*`, `/api/spj/projects/{id}/documents/{docKey}/download`) tetap memerlukan autentikasi dan otorisasi peran.

### 2.3 Authorization Chain
Otorisasi **tidak boleh** hanya dilakukan di frontend. Backend wajib menjalankan rantai pemeriksaan:

```text
Authentication (auth / auth:sanctum)
  → Role Middleware (EnsurePageRole / EnsureApiAccess)
  → Controller Role & Ownership Check
  → Transactional Lock (inventory_locks / lockForUpdate) & Business Rule
```

### 2.4 Non-Uniform Response Envelope Notice
Respons API aktif **tidak seragam** di seluruh modul:
- **Orders & Customers:** umumnya `{ "data": ... }`
- **Products, Purchases, Suppliers, Documents, SPJ:** umumnya `{ "success": true, "message": "...", "data": ..., "meta": ... }`
- Gunakan kontrak masing-masing endpoint; jangan mengasumsikan semua respons memakai `{ "status": "success" }`.

---

## 3. Role Matrix

Lima peran internal (`INTERNAL`): `MARKETING`, `WAREHOUSE`, `FINANCE`, `ADMINISTRASI`, `DIREKTUR`.  
Dua peran eksternal: `SUPPLIER`, `CLIENT`.

| Modul | MARKETING | WAREHOUSE | FINANCE | ADMINISTRASI | DIREKTUR | SUPPLIER | CLIENT |
| :--- | :---: | :---: | :---: | :---: | :---: | :---: | :---: |
| Dashboard Role | ✓ | ✓ | ✓ | ✓ | ✓ | Portal | Portal Publik |
| Wilayah (`/api/regions`) | Publik | Publik | Publik | Publik | Publik | Publik | Publik |
| Customer (`/api/customers`) | CRUD | Read | Read | Read | Read | - | - |
| Katalog Barang, Kategori, Satuan | Read | CRUD + Import/Restore | Read | Read | Read | - | - |
| Stock Ledger (`/api/inventory/movements`) | Read | Read | Read | Read | Read | - | - |
| Sales Order — Draft & Submit | CRUD + Submit | Read | Read | Read | Read | - | - |
| Sales Order — Approval (`>= Rp5jt`) | - | - | - | - | Approve / Revise | - | - |
| Sales Order — Terbitkan Invoice | - | - | Issue | - | - | - | - |
| Invoice Delivery & Revoke (`/invoice/delivery`) | - | - | Read + Send + Revoke | - | - | - | - |
| Pembayaran Midtrans (`/api/payments/*`) | Read | Read | Read + Create Instruction + Sync | Read | Read | - | Create/Check via `/invoice-access/{token}` |
| Tautan Invoice Customer (`/invoice-access/{token}`) | - | - | - | - | - | - | Publik bertoken (64-hex) |
| Invoice Download (PDF/DOCX/Preview) | Read | - | Read | Read | Read | - | Read (milik sendiri) |
| Supplier Master (`/api/suppliers`) | Read | Read | CRUD | Read | Read | Read (scope) | - |
| Material Request (`/api/warehouse/requests`) | Read | Create + Cancel | Read | Read | Read | - | - |
| Purchase Order (`/api/purchases`) | Read | Read + Receive | Create + Followup | Read | Read | Read (PO sendiri) | - |
| PO Progress (`/supplier-progress`) | - | Arrival / Discrepancy | Followup / Recovery | - | - | Confirm / Dispatch / Tracking / Replacement / Reject | - |
| Template Dokumen (`/api/document-templates`) | Read | Read | Read | Read + Upload + Toggle | Read | - | - |
| Arsip Dokumen (`/api/documents`) | Read + Write | Read | Read + Write | Read + Write | Read | - | - |
| SPJ (`/api/spj/*`) | Read | Read | Read | CRUD + Generate + Upload | Read | - | - |
| Manajemen Akun (`/api/admin/accounts`) | - | - | - | - | Manage (controller-scoped) | - | - |

---

## 4. HTTP Methods & Action Conventions

```text
GET    → Read / Halaman Inertia / Download
POST   → Create / Workflow Action / Import / Upload
PUT    → Full Update / Idempotent Upsert (Order Draft)
DELETE → Delete / Soft Archive
```

Seluruh aksi transisi workflow menggunakan `POST /{resource}/{id}/{action}`, misalnya:
- `POST /api/orders/{order}/stock-check`
- `POST /api/orders/{order}/submit`
- `POST /api/orders/{order}/approve`
- `POST /api/orders/{order}/invoice`
- `POST /api/products/{id}/restore`
- `POST /api/warehouse/requests/{code}/cancel`
- `POST /api/purchases/{id}/receive`
- `POST /api/purchases/{code}/supplier-progress`

---

## 5. Standard HTTP Status Codes

| Code | Meaning | Penggunaan di Sistem |
| :---: | :--- | :--- |
| `200` | OK | Read, update, transisi workflow, unduh berkas berhasil |
| `201` | Created | Resource baru berhasil dibuat (customer, product, PO, MR, dokumen) |
| `302` | Found | Redirect login/logout/route alias web Inertia |
| `401` | Unauthenticated | Sesi habis atau token Sanctum tidak valid / belum login |
| `403` | Forbidden | Peran tidak berhak atau akses objek milik pihak lain (`CLIENT`/`SUPPLIER`) |
| `404` | Not Found | Resource, nomor order, invoice, atau berkas fisik tidak ditemukan |
| `409` | Conflict | Konflik versi (*optimistic lock*), transisi status tidak valid, duplikasi invoice/PO/MR, SKU terarsip, stok di bawah alokasi aktif, retry UUID dengan payload berbeda, hapus master yang masih direferensikan transaksi |
| `422` | Unprocessable Entity | Validasi input gagal, stok belum siap saat submit/approve/invoice, satuan tidak sesuai master, jatuh tempo sebelum tanggal invoice, pilihan `Termin` pada versi pembayaran penuh |
| `429` | Too Many Requests | Rate limit login (`throttle:10,1`) terlampaui |
| `500` | Internal Server Error | Kegagalan tak terduga server (detail hanya dicatat ke log Laravel, bukan ke UI) |
| `503` | Service Unavailable | Layanan eksternal/konverter/database sementara tidak tersedia |

---

## 6. Standard Validation & Error Response

Validasi gagal mengembalikan `HTTP 422`:

```json
{
  "message": "The given data was invalid.",
  "errors": {
    "dueDate": [
      "The due date field must be a date after or equal to invoice date."
    ]
  }
}
```

Untuk request unduhan (`responseType: 'blob'`), frontend wajib mem-parse body JSON error dari `Blob` agar pesan error server tetap tampil utuh ke pengguna (bukan sekadar `"Request failed with status code ..."`).

---

## 7. Authentication & Public Reference

### 7.1 Web Session (Inertia)
- `GET /` → redirect ke home sesuai role (`config('pages.homes')`) atau `/portal` (gerbang publik).
- `GET /login` → halaman login publik.
- `POST /login` → autentikasi sesi (`throttle:10,1`), redirect `302` ke dashboard role.
- `POST /logout` → keluar sesi (`auth`), mencabut token aktif, dan klien diarahkan ke `/portal`.
- `GET /templates/{filename}` → unduh template Excel data barang (`data_barang_template (2).xlsx`).

### 7.2 API Auth (Sanctum)
- `POST /api/auth/login` — Publik, `throttle:10,1`. Request: `email`, `password`.
- `GET /api/auth/user` — Terautentikasi. Mengembalikan profil user aktif.
- `POST /api/auth/logout` — Terautentikasi. Mencabut token akses aktif.

### 7.3 Wilayah Referensi (Publik)
- `GET /api/regions` — Daftar wilayah administratif DKI Jakarta.
- `GET /api/regions/tree` — Hirarki Provinsi → Kota → Kecamatan → Kelurahan + Kode Pos.

---

## 8. Customer Management (`CAPS-11`)

Prefix: `/api/customers` — Read: `INTERNAL`, Write: `MARKETING`.

| Method | Endpoint | Kontrak & Aturan |
| :--- | :--- | :--- |
| `GET` | `/api/customers` | Daftar customer server; query `search` opsional |
| `GET` | `/api/customers/{identifier}` | Detail berdasarkan ID atau kode (`CS00001`), menyertakan `version` |
| `POST` | `/api/customers` | Buat customer; wajib `name`, `contactPerson`, `phone` (7–15 digit), `address`; ID, kode, dan `version` awal dibuat server |
| `PUT` | `/api/customers/{identifier}` | Update customer; `version` wajib (*optimistic locking*, mismatch → `409`) |
| `DELETE` | `/api/customers/{identifier}` | Hapus customer; ditolak `409` jika masih direferensikan `sales_orders` |

---

## 9. Katalog Barang, Kategori, Satuan & Stock Ledger (`CAPS-10`)

Read: `INTERNAL`, Write: `WAREHOUSE`.

| Method | Endpoint | Kontrak & Aturan |
| :--- | :--- | :--- |
| `GET` | `/api/products` | Daftar barang aktif dengan `allocated_stock` & `available_stock`; query: `search`, `category`, `unit`, `status`, `sort_by` (whitelisted), `sort_dir`, `per_page` |
| `GET` | `/api/products/{id}` | Detail barang |
| `POST` | `/api/products` | Tambah barang baru; SKU unik (termasuk arsip → `409`); status dihitung server (`Habis` / `Menipis` / `Tersedia`); mencatat `OPENING` di stock ledger |
| `PUT` | `/api/products/{id}` | Update barang; SKU permanen (`409` jika diubah); stok tidak boleh `< allocated_stock` (`409`); satuan terkunci selama ada alokasi/pengadaan aktif (`409`) |
| `DELETE` | `/api/products/{id}` | Soft-delete (arsip); ditolak `409` jika ada alokasi aktif atau pengadaan berjalan |
| `POST` | `/api/products/{id}/restore` | Memulihkan barang terarsip |
| `GET` | `/api/products/template` | Unduh template resmi `data_barang_template (2).xlsx` |
| `POST` | `/api/products/import` | Impor massal JSON `items[]` (1–10.000 baris, parsed di frontend), `duplicate_mode`: `update\|skip\|auto_id`. Mode `update` menolak `409` jika SKU terarsip, stok `< alokasi aktif`, atau ubah satuan saat ada alokasi/pengadaan aktif |
| `GET/POST/PUT/DELETE` | `/api/products/categories` (`/{id}`) | Master kategori barang |
| `GET/POST/PUT/DELETE` | `/api/products/units` (`/{id}`) | Master satuan barang (perubahan satuan terpakai alokasi/pengadaan → `409`) |
| `GET` | `/api/inventory/movements` | Stock ledger read-only; filter `search`, `type`, `product_id`, paginasi maks 100 |

---

## 10. Sales Orders, Approval & Invoice (`CAPS-12`, `CAPS-15`, `CAPS-16`, `CAPS-23`, `CAPS-25`)

| Method | Endpoint | Role | Kontrak & Aturan |
| :--- | :--- | :--- | :--- |
| `GET` | `/api/orders` | `INTERNAL` | Daftar order + `stockReadiness` (termasuk `estimatedUnitCost` nullable), `procurement`, `timeline`, `invoice` |
| `PUT` | `/api/orders/{number}` | `MARKETING` | Buat (`version: 0`) atau ubah Draft (`version` terkini, mismatch → `409`). Hanya status `Draft` (`409` jika sudah diajukan). SKU/qty terkunci selama ada PO aktif (`409`). Total + PPN 11% dihitung server dalam sen lalu dibulatkan sekali ke rupiah. Harga harus `> Rp0`. Menyinkronkan proyek SPJ |
| `DELETE` | `/api/orders/{order}` | `MARKETING` | Hapus Draft tanpa riwayat MR (`409` jika sudah diajukan atau punya MR); melepaskan alokasi & realokasi Draft lain |
| `POST` | `/api/orders/{order}/stock-check` | `MARKETING` | Hitung ulang alokasi stok Draft (`409` jika bukan Draft) |
| `POST` | `/api/orders/{order}/submit` | `MARKETING` | Wajib `{ "version": <int> }`. Seluruh item harus terdaftar & teralokasi penuh (`422` jika belum siap). `grand_total < 5.000.000` → `Siap Invoice`; `grand_total >= 5.000.000` → `Menunggu Verifikasi` |
| `POST` | `/api/orders/{order}/approve` | `DIREKTUR` | Hanya status `Menunggu Verifikasi` & `grand_total >= 5.000.000` (`409` jika tidak). `notes` opsional (maks 2.000 karakter). Memeriksa ulang stok (`422` jika stok fisik turun). Hasil: `Siap Invoice` |
| `POST` | `/api/orders/{order}/revise` | `DIREKTUR` | Hanya status `Menunggu Verifikasi` & `grand_total >= 5.000.000` (`409` jika tidak). `notes` **wajib** (1–2.000 karakter, `422` jika kosong). Mengembalikan pesanan ke `Draft` dengan `revisionNotes` untuk diperbaiki (termasuk koreksi instansi customer) dan diajukan ulang oleh Marketing |
| `POST` | `/api/orders/{order}/invoice` | `FINANCE` | Hanya status `Siap Invoice` + `isApprovedForInvoice()` + belum punya invoice (`409` jika duplikat/belum disetujui). Payload: `invoiceDate` (`Y-m-d`), `dueDate` (`>= invoiceDate`), opsional `paymentType: "Penuh"`, `terminCount: 1` (nilai lain → `422`). Nomor unik `INV-<tahun>-S<id>`, metode `["Virtual Account", "QRIS"]`, status order → `Menunggu Pembayaran`. Bila `INVOICE_USE_DEFAULT_RECIPIENT=true` pada `mailtrap_demo`, server otomatis mencoba pengiriman email pertama dan mengembalikan ringkasan `delivery: { sent, recipient }` tanpa membatalkan invoice bila pengiriman gagal |
| `GET` | `/api/orders/{order}/invoice/download` | `FINANCE`, `MARKETING`, `DIREKTUR`, `ADMINISTRASI`, `CLIENT` (milik `client_id` sendiri) | Query `format=pdf\|docx` (default `pdf`), `preview=1` (inline disposition). Menggunakan master `Kuitansi-TEMPLATE.docx`. Konversi PDF mencoba `soffice` / Word COM (Windows lokal) lalu fallback ke **Dompdf** (`resources/views/invoice/kuitansi.blade.php`) dengan kop A4, watermark, kotak jajar genjang kuning, dan footer identik dengan Word. Tidak memutasi status pembayaran |
| `GET` | `/api/orders/{order}/invoice/delivery` | `FINANCE` | Status pengiriman email invoice (`recipient`, `defaultRecipient`, `channel`, `latest: { status, channel, recipient, createdAt }`, `active`, `expiresAt`) |
| `POST` | `/api/orders/{order}/invoice/delivery` | `FINANCE` | Kirim / kirim ulang email tautan invoice ke email customer terdaftar (atau `default_recipient` uji bila aktif). Mengabaikan override `recipient` dari body request. Menolak `409` bila invoice belum terbit atau pengiriman sedang `pending`, `422` bila email customer belum valid, `503` bila transport gagal (tautan lama yang aktif tetap dipertahankan sampai pengiriman pengganti berhasil) |
| `DELETE` | `/api/orders/{order}/invoice/delivery` | `FINANCE` | Mencabut (`revoked_at`) seluruh tautan akses invoice aktif untuk pesanan tersebut |
| `GET` | `/invoice-access/{token}` | Publik bertoken (tanpa sesi `web`) | Halaman HTML invoice terbatas (`CustomerInvoiceController`) dengan token 64-hex (dicocokkan terhadap `token_hash` SHA-256 di `invoice_deliveries`). Menampilkan instruksi VA/QRIS Midtrans, status pembayaran (`Menunggu`, `Kedaluwarsa`, `Gagal`, `Lunas`), serta form pilih VA/QRIS |
| `POST` | `/invoice-access/{token}/pay` | Publik bertoken (`throttle:20,1`) | Customer memilih metode `Virtual Account` (`bca\|bni\|bri\|permata`) atau `QRIS` untuk menghasilkan/menampilkan ulang instruksi Midtrans Core API |
| `POST` | `/invoice-access/{token}/check-status` | Publik bertoken (`throttle:20,1`) | Customer memeriksa status seluruh percobaan `pending` aktif pada invoice tersebut langsung ke Midtrans Status API |
| `GET` | `/api/public/orders/{orderNumber}` | Publik (`throttle:30,1`, exact match `order_number` / `tracking_number`) | Lookup satu pesanan di `/portal`. Mengetahui nomor order dan email/telepon saja hanya mengembalikan data pelacakan operasional minimum (`requiresVerification: true`, `invoice: null`, harga/bukti disembunyikan). Rincian tagihan, opsi bayar, dan konfirmasi penerimaan hanya terbuka bila request membawa tautan/token pengiriman invoice aktif (`X-Customer-Access-Token` / `?token=` / cookie `caps_portal_auth` dari `/invoice-access/{token}`) atau **sesi akun pemilik (`role === CLIENT`) yang masih aktif**. Sesudah logout (`POST /logout` atau `POST /api/auth/logout`), kredensial turunan dari sesi akun lama langsung ditolak baik pada order biasa maupun proyek legacy (`SpjProject`) |
| `POST` | `/api/public/orders/{orderNumber}/verify-access` | Publik (`throttle:portal-verify-access`) | Memverifikasi kepemilikan Customer menggunakan tautan/token pengiriman invoice aktif (`64-hex` atau URL `/invoice-access/{token}` yang dikirim ke kontak terdaftar) atau sesi akun pemilik (`CLIENT`) yang sedang aktif. Input berupa email atau nomor telepon saja **ditolak `403`**. Token turunan jalur akun (`src = account`) wajib disertai sesi login aktif dan otomatis tidak berlaku begitu pengguna logout |
| `POST` | `/api/public/orders/{orderNumber}/pay` | Publik terverifikasi pemilik (`throttle:20,1`) | Customer yang terotorisasi membuat/menampilkan ulang instruksi VA/QRIS Midtrans langsung dari dalam `/portal` (`403` bila belum terverifikasi, sudah logout dari jalur akun, atau menggunakan token berkas bukti; `409` bila Finance belum mengirim invoice atau akses dicabut) |
| `POST` | `/api/public/orders/{orderNumber}/proof` | Publik terverifikasi pemilik (`throttle:portal-submit-proof`) | Customer yang terotorisasi mengunggah bukti pembayaran simulasi (`payment_id`, berkas `proof` JPG/PNG `<= 2 MB`) pada mode demo |
| `GET` | `/api/public/orders/{orderNumber}/proof-file` | Publik berkredensial berkas / sesi pemilik (`throttle:30,1`) | Mengambil satu gambar bukti pembayaran. URL bertoken anonim (`?v={id}&access_token=capst1...`, `typ = proof_file`) **hanya diterbitkan bila terikat ke `InvoiceDelivery` yang masih aktif**, pesanan, dan `proof_id`/hash berkas terkait. Saat tautan invoice sudah kedaluwarsa pada pesanan `Lunas` (atau diakses lewat jalur akun), pemilik yang masih login (`CLIENT`) tetap dapat melihat bukti melalui sesi terautentikasi (`/proof-file?v={id}` tanpa `access_token`), dan **sesudah logout URL tersebut ditolak `403`**. Pencabutan tautan oleh Finance (`DELETE /invoice/delivery`) tetap menutup akses (`404`) termasuk pada pesanan `Lunas` |
| `POST` | `/api/public/orders/{orderNumber}/check-status` | Publik terverifikasi Customer (`throttle:20,1`) | Customer yang terotorisasi memverifikasi status pembayaran ke Midtrans dari dalam `/portal` |
| `POST` | `/api/public/orders/{orderNumber}/confirm-receipt` | Publik terverifikasi Customer (`throttle:portal-confirm-receipt`) | Customer yang terotorisasi mengonfirmasi penerimaan barang 1 kali (`recipient_name`, `recipient_phone`, `receipt_notes`) setelah status pengiriman `Dikirim` atau `Tiba di Lokasi` (`CAPS-32`). Mengubah status pengiriman → `Diterima` dan order → `Selesai`; klik ulang ditolak `409` |
| `GET` | `/api/warehouse/shipments` | `INTERNAL` | Daftar antrean pesanan lunas siap kirim (`queue`), riwayat pengiriman armada (`shipments`), dan ringkasan `counts` (`CAPS-30`) |
| `POST` | `/api/warehouse/orders/{order}/ship` | `WAREHOUSE` | Mencatat keberangkatan pengiriman armada internal (`driver_name`, `destination_address`, `notes`); mewajibkan `Lunas + SPJ pra-kirim Siap`, menyegel `spj_ready_bundles`, mengurangi stok fisik 1 kali (`StockLedger` `SHIPMENT`), dan melepas alokasi (`CAPS-30`) |
| `PATCH` | `/api/warehouse/shipments/{shipment}/status` | `WAREHOUSE` | Mencatat armada pengantar telah **`Tiba di Lokasi`** (`arrived_at`), terpisah dari konfirmasi **`Diterima`** oleh Customer |
| `GET` | `/api/payments` | `INTERNAL` | Daftar seluruh percobaan & pelunasan pembayaran Midtrans; filter `status` (`paid\|pending\|expired\|failed`, dengan `failed` mencakup `failed` & `cancelled`) & `search`, plus ringkasan `meta.counts` & `meta.totalPaidAmount` |
| `GET` | `/api/orders/{order}/payments` | `INTERNAL` | Riwayat percobaan & instruksi pembayaran terbaru untuk pesanan tertentu |
| `POST` | `/api/orders/{order}/payments/instruction` | `FINANCE` | Membuat/menampilkan ulang instruksi Midtrans VA (`bca\|bni\|bri\|permata`) atau QRIS (`force_new` opsional untuk percobaan baru pasca-expired/gagal) |
| `POST` | `/api/payments/{payment}/sync` | `FINANCE` | Sinkronisasi & verifikasi status transaksi langsung ke Midtrans Core API (`/v2/{order_id}/status`) |
| `POST` | `/api/payments/{payment}/resend-confirmation` | `FINANCE` | Kirim ulang email konfirmasi pelunasan idempoten jika pengiriman awal pasca-commit gagal (`TC31`); tidak mengirim email ganda bila sudah terkirim |
| `POST` | `/api/payments/midtrans/notification` | Publik (verifikasi `SHA-512` signature Midtrans) | Webhook notifikasi server-to-server Midtrans: memverifikasi `signature_key`, mencatat seluruh keputusan (`not_found`, `rejected_signature`, `rejected_mismatch`, `applied_*`, `ignored_*`) di `payment_webhook_events`, mencocokkan nominal/mata uang + Get Status, memperbarui status lunas + SPJ atomik, tidak downgrade lunas, dan mengirim email konfirmasi lunas idempoten pasca-commit |

---

### Menghubungkan Midtrans Sandbox

1. Pilih **Sandbox → Settings → Access Keys → General Credentials → Payment**. Gunakan Server Key dengan izin **Core API → Write** untuk pembuatan instruksi dan pengecekan status. Simpan di `MIDTRANS_SERVER_KEY` pada `backend/.env` dan tetapkan `MIDTRANS_IS_PRODUCTION=false`. Untuk menerima webhook, isi juga `MIDTRANS_SIGNATURE_SECRET_KEY` dari **Signature Secret Key** merchant. Sinkronisasi lokal cukup memakai Server Key. [Dokumentasi kredensial](https://docs.midtrans.com/docs/access-keys)
2. Dari folder backend jalankan `php artisan migrate` dan `php artisan config:clear`. Periksa rute dengan `php artisan route:list --path=payments`.
3. Sediakan URL HTTPS staging yang dapat diakses Midtrans. Pada **Settings → Configuration → Payment Notification URL**, simpan `https://<host-staging>/api/payments/midtrans/notification`. Untuk membuka invoice dari luar komputer, isi `APP_URL` dengan origin publik yang sama.
4. Terbitkan invoice uji di Finance. Customer membuka tautan invoice dan memilih VA atau QRIS. Untuk membuat instruksi lewat API Finance, kirim `{"method":"Virtual Account","bank":"bni"}` atau `{"method":"QRIS"}` ke rute instruksi di atas. Nominal berasal dari invoice tersimpan. Pengulangan untuk kanal aktif memakai instruksi yang sama.
5. Bayar instruksi melalui simulator Sandbox untuk kanal terkait. Periksa webhook atau jalankan rute sinkronisasi Finance saat pengujian lokal. Backend memeriksa signature webhook, lalu mengambil Get Status dengan Server Key dan mencocokkan referensi, nominal, serta mata uang. Verifikasi bahwa invoice menjadi **Lunas**, saldo nol, dan pengiriman ulang notifikasi tidak menambah pelunasan.

Rujukan resmi: [Charge](https://docs.midtrans.com/reference/charge-transactions-1), [Get Status](https://docs.midtrans.com/reference/get-transaction-status), [pengaturan webhook](https://docs.midtrans.com/docs/https-notification-webhooks).

### Pengiriman invoice kepada customer (CAPS-26)

Dengan `INVOICE_MAILER=mailtrap_demo` dan `INVOICE_USE_DEFAULT_RECIPIENT=true`, penerbitan melalui `POST /api/orders/{order}/invoice` otomatis mengirim pemberitahuan ke `MAILTRAP_DEMO_RECIPIENT`. Respons menyertakan `delivery.sent` dan `delivery.recipient` di samping `data`. Kegagalan pengiriman mempertahankan invoice yang sudah diterbitkan. Finance dapat mencoba kembali melalui rute pengiriman pada tabel. Kirim ulang menggunakan tujuan yang sama, termasuk saat email customer kosong.

Dengan opsi default nonaktif, pengiriman dilakukan oleh Finance ke alamat customer. Dalam mode demo, alamat yang cocok dengan penerima demo memakai Mailtrap Email Sending dan alamat lain memakai Sandbox. Ringkasan menyajikan `defaultRecipient`, `channel` tujuan berikutnya dan `latest.channel` percobaan terakhir. Status `sent` berarti penyedia menerima pesan.

| Metode | Rute | Akses dan hasil |
| --- | --- | --- |
| GET | `/api/orders/{order}/invoice/delivery` | Finance membaca alamat tujuan efektif, status upaya terakhir, keaktifan dan kedaluwarsa tautan. |
| POST | `/api/orders/{order}/invoice/delivery` | Finance mengirim atau mengirim ulang invoice yang sudah terbit. Server memilih penerima. Pengiriman yang diterima penyedia email menghasilkan tautan baru dan menggantikan tautan sebelumnya. |
| DELETE | `/api/orders/{order}/invoice/delivery` | Finance mencabut akses customer untuk pesanan itu. Riwayat pengiriman tetap tercatat. |
| GET | `/invoice-access/{token}` | Customer membuka satu invoice melalui email tanpa login. Token tidak berlaku, sudah dicabut, kedaluwarsa, atau penerima yang berubah menghasilkan respons 404 yang sama. |

Ringkasan Finance ada dalam `data` dengan field `recipient`, `latest` (status, recipient, createdAt), `active`, dan `expiresAt`. Tautan hanya dikirim lewat email. Finance mendapat 409 saat invoice belum terbit atau pengiriman masih berjalan, 422 saat kontak belum valid, dan 503 saat penyedia email gagal. Gagal kirim ulang mempertahankan tautan sebelumnya yang masih sah. Pengiriman dan pencabutan mempertahankan nilai serta status pembayaran.

## 11. Supplier Master

Prefix: `/api/suppliers` — Read: `INTERNAL` + `SUPPLIER` (scoped), Write: `FINANCE`.
- `GET /api/suppliers`, `GET /api/suppliers/{id}`
- `POST /api/suppliers`, `PUT /api/suppliers/{id}`, `DELETE /api/suppliers/{id}`

---

## 12. Pengadaan: Material Request, Purchase Order & Penerimaan (`CAPS-13`, `CAPS-14`, `CAPS-17`, `CAPS-18`)

| Method | Endpoint | Role | Kontrak & Aturan |
| :--- | :--- | :--- | :--- |
| `GET` | `/api/warehouse/requests` | `INTERNAL` | Daftar MR beserta referensi order, estimasi draft `PB...`, dan PO terkait |
| `POST` | `/api/warehouse/requests` | `WAREHOUSE` | Buat MR dari order Draft dengan kekurangan nyata (`order_number` atau `sales_order_id`, `purpose`, `items[]`, opsional `procurement_draft`). Qty dibatasi maksimal sisa kekurangan; estimasi dihitung server |
| `POST` | `/api/warehouse/requests/{code}/cancel` | `WAREHOUSE` | Batalkan MR yang belum memiliki PO (`409` jika sudah punya PO atau sudah dibatalkan) |
| `GET` | `/api/purchases` | `INTERNAL`, `SUPPLIER` (PO sendiri) | Daftar PO beserta ringkasan penerimaan, progres supplier, dan riwayat receipt |
| `POST` | `/api/purchases` | `FINANCE` | Terbitkan 1 PO dari 1 MR valid (`warehouse_request_id`/`warehouse_request_code`, supplier aktif tunggal, `transaction_date`, `payment_method`, `items[]`). Status awal `DIPESAN`; **tidak** menambah stok fisik |
| `POST` | `/api/purchases/{id}/receive` | `WAREHOUSE` | Penerimaan per baris: `version`, `idempotency_key` (UUID), `received_date`, `items[]` (`line_index`, `accepted_qty`, `rejected_qty`, `reason` wajib jika ada penolakan). Retry UUID + payload sama → idempoten (`replayed: true`); payload beda → `409`. Hanya `accepted_qty` menambah stok & ledger |
| `POST` | `/api/purchases/{code}/supplier-progress` | `WAREHOUSE` (`arrival`, `discrepancy`), `FINANCE` (`followup`, `recover`, aksi PO), `SUPPLIER` (`confirm`, `dispatch`, `tracking`, `replacement`, `reject`) | Payload: `action`, `version` (`progress_version`), `progress`. Penolakan QC mengaktifkan `pending_followup=true`; Supplier dapat langsung mengirim ulang barang pengganti (`replacement`) atau ditindaklanjuti lebih dulu oleh Finance (`followup`) |
| `POST` | `/api/purchases/{purchase}/supplier-invoice` | `SUPPLIER` (milik sendiri) | Supplier mengirim tagihan invoice PO ke Finance setelah PO dikonfirmasi (`invoice_number`, `invoice_date`, `due_date`, `notes` opsional). Mengubah `payment_status` → `UNPAID` (`409` jika belum dikonfirmasi atau sudah dikirim) |
| `GET` | `/api/purchases/{purchase}/payments` | `INTERNAL`, `SUPPLIER` (PO sendiri) | Daftar percobaan & instruksi pembayaran Midtrans terbaru untuk PO tertentu |
| `POST` | `/api/purchases/{purchase}/payments/instruction` | `FINANCE` | Finance membuat/menampilkan ulang instruksi Midtrans VA (`bca\|bni\|bri\|permata`) atau QRIS untuk membayar invoice PO Supplier (`409` jika Supplier belum mengirim invoice atau PO sudah lunas) |
| `POST` | `/api/purchases/{purchase}/payments/check-status` | `FINANCE` | Finance memeriksa seluruh percobaan `pending` aktif PO langsung ke Midtrans Status API; menandai `payment_status = PAID` atomik bila terverifikasi lunas |
| `GET` | `/api/purchase-payments` | `INTERNAL`, `SUPPLIER` (scoped) | Daftar seluruh pembayaran PO ke Supplier (`status`, `search`, `meta.counts`, `meta.totalPaidAmount`) |
| `POST` | `/api/purchase-payments/{purchasePayment}/sync` | `FINANCE` | Sinkronisasi satu percobaan pembayaran PO ke Midtrans Status API |

---

## 13. Dokumen Template, Arsip Dokumen & Akun Internal

| Method | Endpoint | Role | Kontrak & Aturan |
| :--- | :--- | :--- | :--- |
| `GET` | `/api/document-templates`, `/{id}` | `INTERNAL` | Katalog master template dokumen |
| `GET` | `/api/document-templates/{id}/download-blank`, `/download-master` | `INTERNAL` | Unduh template kosong/master `.docx` |
| `POST` | `/api/document-templates/{id}/upload` | `ADMINISTRASI` | Unggah/perbarui file master `.docx` (maks 10MB) |
| `POST` | `/api/document-templates/{id}/toggle-status` | `ADMINISTRASI` | Aktifkan/nonaktifkan template (`DocumentTemplateController::toggleStatus`) |
| `GET` | `/api/documents`, `/{id}/download` | `INTERNAL` | Daftar & unduh arsip dokumen order |
| `POST` | `/api/documents/generate` | `ADMINISTRASI`, `MARKETING`, `FINANCE` | Generate arsip dari template; kategori `FAKTUR`/`INVOICE` memverifikasi `isApprovedForInvoice()` (`409`). Tidak membuat `sales_orders.invoice` |
| `POST` | `/api/documents/upload-scan` | `ADMINISTRASI`, `MARKETING`, `FINANCE` | Unggah scan basah (`pdf,docx,jpg,jpeg,png`, maks 20MB) |
| `DELETE` | `/api/documents/{id}` | `ADMINISTRASI` | Hapus arsip dokumen |
| `GET`, `POST`, `PATCH`, `DELETE` | `/api/admin/accounts`, `/{user}` | `DIREKTUR` (controller-scoped) | Daftar, pembuatan, pengikatan mitra `CLIENT`/`SUPPLIER`, dan penghapusan akun oleh Direktur |

---

## 14. SPJ Aktif (`/api/spj/*`)

Read: `INTERNAL`, Write: `ADMINISTRASI`.

| Method | Endpoint | Perilaku Aktif & Catatan Batas |
| :--- | :--- | :--- |
| `GET` | `/api/spj/projects`, `/api/spj/projects/{id}` | Daftar menampilkan transaksi lunas terverifikasi. Detail per ID dapat dibaca oleh peran internal. |
| `GET` | `/api/spj/projects/{id}/documents`, `/{docKey}` | Daftar menyertakan fase tiap dokumen serta objek `readiness` tingkat proyek. Detail menampilkan data dan validasi satu dokumen. |
| `PUT` | `/api/spj/projects/{id}` | Update metadata administratif proyek |
| `PUT` | `/api/spj/projects/{id}/documents/{docKey}` | Simpan form isian dokumen |
| `POST` | `/api/spj/projects/{id}/documents/{docKey}/generate`, `/bulk-generate` | Generate dokumen `.docx`/`.pdf` per dokumen |
| `GET` | `/api/spj/projects/{id}/documents/{docKey}/download` | Unduh Word/PDF hasil generate atau unggahan asli dengan `format=docx/pdf/original`. Jika belum tersedia, server mengembalikan 404. |
| `POST` | `/api/spj/projects/{id}/mark-ready` | Administrasi. Mengembalikan `data.ready`, `eligible`, `missing`, `version`, `ready_at`, dan `ready_by`. Bundel belum lengkap menghasilkan 422. Permintaan ulang untuk bundel yang sama mengembalikan versi yang sama. |
| `POST` | `/api/spj/projects/{id}/documents/{docKey}/upload-external` | Simpan berkas eksternal/susulan terpisah dari hasil generate |

---

## 15. Status Transition Contracts

### 15.1 Sales Order (s.d. CAPS-25)
```text
Draft
  ├─ (grand_total <  Rp5.000.000 & stok siap) ──▶ Siap Invoice
  └─ (grand_total >= Rp5.000.000 & stok siap) ──▶ Menunggu Verifikasi
                                                      │ (approve Direktur)
                                                      ▼
                                                  Siap Invoice
                                                      │ (issue invoice Finance)
                                                      ▼
                                                Menunggu Pembayaran
```
Transisi tidak sah atau aksi berulang wajib ditolak dengan `409 Conflict`.

### 15.2 Purchase Order
```text
DIPESAN ──▶ DITERIMA_SEBAGIAN / PERLU_TINDAK_LANJUT ──▶ DITERIMA_GUDANG
```
Jika terdapat barang ditolak saat QC (`rejected_qty > 0`), `pending_followup = true` menandai perlunya tindak lanjut; Supplier dapat langsung mengirim ulang barang pengganti (*fast-track replacement*) atau menunggu catatan tindak lanjut Finance (`followup`).

---

## 16. Concurrency, Transactions & Idempotency

- Seluruh operasi mutasi stok, alokasi, MR, PO, penerimaan, tindak lanjut, dan transisi order wajib berjalan dalam `InventoryTransaction::run(...)` dengan kunci mutex `inventory_locks.id = 1` + `lockForUpdate()` dan retry deadlock.
- **Optimistic Locking (`version`):** `PUT /api/customers/{id}`, `PUT /api/orders/{number}`, `POST /api/orders/{order}/submit`, `POST /api/purchases/{id}/receive`, `POST /api/purchases/{code}/supplier-progress`.
- **Idempotency (`idempotency_key` UUID):** `POST /api/purchases/{id}/receive` mencegah penambahan stok ganda saat retry jaringan.

---

## 17. Security, Upload/Download & Backend Source of Truth

1. **Backend Source of Truth:** Frontend **tidak boleh** menentukan nilai otoritatif: `role`, `created_by`, `submitted_by`, `approved_by`, `approved_at`, `version`, `subtotal`, `tax`, `grand_total`, `invoiceNumber`, `status` barang/order/PO, `allocated_stock`, atau `available_stock`.
2. **File Upload Security:** Validasi ekstensi, MIME type, dan ukuran berkas; nama/path penyimpanan ditentukan server di `storage/app/`; berkas sensitif tidak diekspos tanpa autentikasi.
3. **Sorting & Pagination Whitelist:** Seluruh parameter `sort_by`/`sort_dir` wajib menggunakan whitelist kolom; `per_page` dibatasi sesuai kontrak endpoint.
4. **Database Error Translation:** Pelanggaran constraint unik/FK/konflik bisnis diterjemahkan menjadi `409` atau `422` yang dapat dipahami pengguna — dilarang membocorkan query SQL, stack trace, atau kredensial.

---

## 18. Inertia Role-Specific Page Routes (`config/pages.php`)

- **Gerbang Awal & Publik:** `/` (redirect ke `/portal` bagi tamu atau dashboard role jika sudah login), `/portal` (alias: `/company-profile`, `/tracking`, `/client/*`), `/login`, `/change-password` (wajib bagi akun `must_change_password = true`)
- **MARKETING:** `/marketing/dashboard`, `/marketing/clients`, `/marketing/clients/create`, `/marketing/clients/{id}/edit`, `/marketing/orders`, `/marketing/orders/create`, `/marketing/orders/{id}/edit`, `/marketing/notifications`, `/marketing/profile`
- **DIREKTUR:** `/director/dashboard`, `/director/verification`, `/director/accounts`, `/director/notifications`, `/director/profile` *(rute lama `/director/monitoring`, `/director/reports`, dan `/administration/accounts` dialihkan otomatis)*
- **ADMINISTRASI:** `/administration/dashboard`, `/administration/spj`, `/administration/notifications`, `/administration/profile`
- **WAREHOUSE:** `/warehouse/dashboard`, `/warehouse/products`, `/warehouse/inventory`, `/warehouse/fulfillment`, `/warehouse/shipments`, `/warehouse/delivery-notes`, `/warehouse/notifications`, `/warehouse/profile`
- **FINANCE:** `/finance/dashboard`, `/finance/suppliers`, `/finance/purchases`, `/finance/purchases/create`, `/finance/invoices`, `/finance/payments`, `/finance/reports`, `/finance/notifications`, `/finance/profile` *(rute lama `/finance/monitoring` dialihkan otomatis)*
- **SUPPLIER:** `/supplier/portal`, `/supplier/notifications`

---

## 19. Endpoint Tambahan Aktif (Pasca Sprint 2 & Revisi R1–R10)

Seluruh kemampuan Sprint 2 (`CAPS-30` & `CAPS-32`) beserta revisi `R1–R10` sudah **aktif** di `backend/routes/api.php`:
- **Auth & Password:** `PUT /api/auth/password`, `POST /api/auth/forgot-password`, `POST /api/auth/reset-password`
- **Portal Publik:** `GET /api/public/catalog`, `GET /api/public/customers`, `POST /api/public/orders`, `GET /api/public/orders/{orderNumber}`, `POST /api/public/orders/{orderNumber}/verify-access`, `POST /api/public/orders/{orderNumber}/{pay,proof,check-status,confirm-receipt}`, `GET /api/public/orders/{orderNumber}/{proof-file,receipt-photo}`
- **Order R6 & Reminder:** `POST /api/orders/{order}/request-warehouse`, `POST /api/warehouse/orders/{order}/approve-stock`, `POST /api/orders/{order}/reject`, `POST /api/orders/{order}/remind-marketing`
- **Pengiriman, Driver & SPJ Bundle:** `GET/POST/PUT/DELETE /api/drivers`, `GET /api/warehouse/shipments/{shipment}/receipt-photo`, `POST /api/spj/projects/{id}/bundle`
- **Pembayaran & Bukti PO:** `POST /api/purchases/{code}/cancel`, `GET /api/purchases/{id}/receipts/{receipt}/photo`, `POST/GET /api/purchases/{purchase}/payments/proof*`
- **Notifikasi:** `GET /api/notifications`, `POST /api/notifications/read`, `POST /api/notifications/dismiss`

---

## 20. Implementation Rule & Definition of Done

Setiap penambahan atau perubahan endpoint wajib memenuhi:
1. Selaras dengan [PRD.md](PRD.md), [DATABASE.md](DATABASE.md), [SCHEMA.md](SCHEMA.md), [ARCHITECTURE.md](ARCHITECTURE.md), [RULES.md](RULES.md), dan [DESIGN.md](DESIGN.md).
2. Route terdaftar dengan autentikasi (`auth` / `auth:sanctum`) dan otorisasi berlapis (`EnsureApiAccess` + controller/ownership check).
3. Validasi input lengkap (`422`), aturan bisnis + locking transaksional (`409`), dan error handling tanpa kebocoran internal (`500`/`503`).
4. Audit/ledger/history dicatat oleh server untuk mutasi transaksi.
5. Terhubung ke halaman Inertia/Vue dengan loading state, success feedback, dan error state yang jelas.
6. Memiliki feature test PHPUnit (serta unit/UI test bila relevan) yang lulus penuh.
7. Dokumen `docs/API.md` ini diperbarui setiap kali kontrak endpoint berubah.

## Bukti simulasi dan pelunasan invoice Customer

Mode `INVOICE_MANUAL_DEMO=true` dalam lingkungan lokal atau pengujian dengan Midtrans Sandbox menerbitkan instruksi QRIS/VA untuk simulasi. Customer mengirim `POST /invoice-access/{token}/proof` sebagai multipart dengan `payment_id` dan berkas `proof` (JPG/PNG maksimal 2 MiB). Tautan invoice pribadi harus aktif. Mengirim bukti mempertahankan sisa tagihan sampai Finance menyetujuinya.

Finance mengambil bukti terbaru melalui `GET /api/orders/{order}/payments` pada `data.proof` dan memeriksa gambar melalui `GET /api/orders/{order}/payments/proofs/{proof}/file`. Finance dapat mengembalikan bukti melalui `POST /api/orders/{order}/payments/proofs/{proof}/reject` dengan `reason`, atau menyetujui pelunasan melalui `POST /api/orders/{order}/payments/manual-settlement` dengan `proofId`, `invoiceNumber` dan `amount` dalam rupiah. Server memeriksa keterkaitan bukti, instruksi, invoice dan nominal sebelum memperbarui status.

Konfirmasi yang sama menyimpan satu pelunasan beserta metode pembayaran, waktu dan petugas. Bukti yang ditolak dapat diganti melalui pengajuan baru. Hanya persetujuan Finance yang membuka tahap SPJ pada alur demo.

Daftar pembayaran Finance mengembalikan `meta.manualDemoEnabled`. Detail pembayaran pesanan dan lookup portal mengembalikan `data.manualDemoEnabled`. Pada invoice lunas, gunakan `invoice.paymentSource` untuk menampilkan sumber historis. Memuat ulang status di portal dalam mode demo membaca catatan lokal.
