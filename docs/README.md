# Dokumentasi Sistem Informasi Operasional CV Alpharo Artha Jaya

Baseline sinkronisasi: **27 November 2026 WIB** (`git commit bac1d38` + perubahan kerja lokal Tahap 1–3). Referensi proses adalah [gambar BPMN revisi](references/PROBIS-TO-BE-Revisi.png), pembacaan terurut di [PROBIS_TO_BE.md](PROBIS_TO_BE.md), snapshot audit Jira CAPS tanggal 27 November 2026, serta implementasi aktif dalam repositori ini.

Urutan bisnis wajib:
**stok/QC terpenuhi → Marketing mengajukan → Direktur bila nilai >Rp5.000.000 (≤Rp5.000.000 langsung Siap Invoice) → Finance menerbitkan & mengirim invoice → pembayaran terverifikasi Lunas → Administrasi menyiapkan SPJ pra-kirim → Warehouse mengirim barang bersama SPJ (`Dikirim` → `Tiba di Lokasi`) → Customer terverifikasi mengonfirmasi penerimaan 1 kali (`Diterima` / `Selesai`)**. BAST bertanda tangan basah dan foto penerimaan menjadi lampiran susulan pasca-penyerahan tanpa menahan pengiriman Gudang.

---

## 1. Indeks Dokumen & Titik Masuk Serah Terima

| Dokumen | Fungsi & Isi Utama |
| --- | --- |
| **[SPRINT2_HANDOVER.md](SPRINT2_HANDOVER.md)** | **Titik masuk serah terima Sprint 2 (`CAPS-35` s.d. `CAPS-38`)**: panduan operasional per role dengan label tombol UI aktif, rekonsiliasi satu transaksi ujung ke ujung (`ORD-S2-E2E-6160` · `Rp6.160.000`), cabang pendamping, indeks bukti per tiket, dan tabel keputusan penerimaan |
| **[CAPS23_APPROVAL.md](CAPS23_APPROVAL.md)** | Kontrak rinci alur Marketing → Warehouse → pengajuan approval, cabang stok tersedia vs pengadaan, aturan batas tepat `Rp5.000.000` vs `> Rp5.000.000` (`SalesTax::totals`), keputusan Direktur (approve & revisi), dan gerbang invoice Finance |
| **[USER_FLOW.md](USER_FLOW.md)** | Alur interaksi setiap role dari pencatatan pesanan, pengadaan, invoice, pembayaran, SPJ pra-kirim, dispatch Gudang, konfirmasi penerimaan Customer, hingga lampiran susulan |
| **[SPJ_GENERATION.md](SPJ_GENERATION.md)** | Generator 15 dokumen SPJ (Word `.docx` & PDF `.pdf`), bundel gabungan, syarat kesiapan pra-kirim (`SpjReadiness`), serta pemisahan lampiran susulan |
| **[API.md](API.md)** | Kontrak rute halaman Inertia dan endpoint API aktif (termasuk verifikasi akses portal Customer, konfirmasi penerimaan `CAPS-32`, klaim email pelunasan `CAPS-29`, dan pembayaran PO Supplier) |
| **[PROBIS_TO_BE.md](PROBIS_TO_BE.md)** | Pembacaan langkah demi langkah diagram BPMN To-Be revisi beserta batas notasinya |
| **[RULES.md](RULES.md)** | Aturan bisnis lintas modul dan gerbang otorisasi/locking yang wajib ditegakkan server |
| **[PRD.md](PRD.md)** | 46 kebutuhan fungsional (`FR-*`) per role beserta keterlacakan tiket Jira |
| **[DATABASE.md](DATABASE.md)** & **[SCHEMA.md](SCHEMA.md)** | Struktur tabel database aktif, JSON cast, status domain, dan kepemilikan sumber data |
| **[ARCHITECTURE.md](ARCHITECTURE.md)**, **[DESIGN.md](DESIGN.md)**, **[INERTIA.md](INERTIA.md)** | Arsitektur Laravel 13 + Inertia 2 + Vue 3.5, konvensi desain UI, serta cara menjalankan halaman |
| **[BPMN_JIRA_AUDIT.md](BPMN_JIRA_AUDIT.md)** | Catatan audit awal kesiapan BPMN dan matriks kasus uji `TC01`–`TC35` (20 November 2026) |
| **[SPRINT1_PROGRESS.md](SPRINT1_PROGRESS.md)**, **[SPRINT1_COMPLETION.md](SPRINT1_COMPLETION.md)** | Bukti historis penyelesaian Sprint 1 (`CAPS-7` s.d. `CAPS-22`) |

---

## 2. Cara Menjalankan Sistem secara Lokal

Backend menggunakan **Laravel `^13.17` / PHP `^8.3`** (Sanctum, Inertia 2, Dompdf, FPDI, Reverb) dan frontend menggunakan **Vue `3.5` + Inertia 2 + Vite 6 + Tailwind CSS 4**. Basis data operasional lokal menggunakan **MariaDB `10.4` (InnoDB)**; suite pengujian otomatis menggunakan **SQLite terisolasi** agar tidak mengubah database operasional.

### 2.1 Membangun Aset Frontend & Menjalankan Server
```powershell
# 1. Build aset frontend produksi ke backend/public/build
Set-Location frontend; npm run build

# 2. Jalankan migrasi pada database lokal (tinjau/backup DB operasional sebelum migrasi)
Set-Location ../backend; php artisan migrate

# 3. Jalankan server aplikasi Laravel (default http://127.0.0.1:8000)
php artisan serve
```

### 2.2 Memilih Mode Pembayaran (`Mode Demo Manual` vs `Midtrans Sandbox`)
Atur variabel pada `backend/.env` lalu jalankan `php artisan config:clear`:

| Mode | Konfigurasi `backend/.env` | Perilaku Sistem & Cara Demo |
| --- | --- | --- |
| **Mode Demo Operasional** *(Disarankan untuk demo tanpa webhook publik)* | `INVOICE_MANUAL_DEMO=true`<br>`MIDTRANS_SERVER_KEY=<Server-Key-Sandbox>`<br>`MIDTRANS_IS_PRODUCTION=false` | Customer membuat instruksi VA/QRIS Midtrans Sandbox melalui tautan invoice `/invoice-access/{token}` atau `/portal`, menjalankan simulasi di simulator Sandbox, lalu mengunggah bukti JPG/PNG (`<= 2 MB`). Tagihan tetap `Belum Dibayar` sampai Finance membuka **Finance → Invoice → Detail** dan menekan **`Tandai lunas`** → **`Konfirmasi lunas`**. |
| **Mode Verifikasi Langsung Midtrans Sandbox** | `INVOICE_MANUAL_DEMO=false`<br>`MIDTRANS_SERVER_KEY=<Server-Key-Sandbox>`<br>`MIDTRANS_SIGNATURE_SECRET_KEY=<Secret>`<br>`MIDTRANS_IS_PRODUCTION=false` | Pelunasan diverifikasi langsung dari Midtrans Core API (`/v2/{order_id}/status`) melalui tombol Customer **`Saya Sudah Bayar — Verifikasi Status`**, tombol Finance **`Verifikasi ke Midtrans`** (`/finance/payments`), atau webhook `POST /api/payments/midtrans/notification` ber-signature `SHA-512`. |

### 2.3 Memilih Kanal Email (`Mailtrap Sandbox`, `Mailtrap Demo`, atau `SMTP`)
- **Mailtrap Sandbox (`INVOICE_MAILER=mailtrap_sandbox`)**: isi `MAILTRAP_SANDBOX_TOKEN` dan `MAILTRAP_SANDBOX_INBOX_ID` pada `backend/.env`. Seluruh pengiriman tautan invoice (`CAPS-26`) dan email konfirmasi pelunasan (`CAPS-29`) dikirim ke inbox Sandbox terpilih.
- **Mailtrap Demo Satu Inbox (`INVOICE_MAILER=mailtrap_demo`)**: isi `INVOICE_USE_DEFAULT_RECIPIENT=true`, `MAILTRAP_DEMO_TOKEN`, dan `MAILTRAP_DEMO_RECIPIENT`. Penerbitan invoice otomatis mengirim pemberitahuan pertama ke alamat demo tersebut.
- **Rekonsiliasi Email Konfirmasi Pelunasan (`CAPS-29`)**: setelah invoice `Lunas`, sistem mengklaim pengiriman secara atomik (`processing`) sebelum memanggil mailer. Jika pengiriman gagal sebelum diterima server email (`failed`), Finance melihat tombol **`Coba kirim lagi`**. Jika koneksi terputus setelah pengiriman dimulai, gateway mengembalikan `504`, respons HTTP `200` tidak memuat hasil `success` yang dapat dibaca, atau klaim melewati 2 menit tanpa catatan hasil akhir, status ditandai **`Perlu diperiksa`** (`needs_check`) dan tombol **`Coba kirim lagi`** disembunyikan untuk mencegah email ganda.

---

## 3. Panduan Operasional per Role & Penelusuran Transaksi

Panduan lengkap langkah demi langkah untuk setiap peran (lengkap dengan menu, prasyarat, label tombol UI aktif, hasil yang terlihat, dan penanganan gagal) tersedia di **[SPRINT2_HANDOVER.md — Bagian 3](SPRINT2_HANDOVER.md#3-panduan-operasional-langkah-demi-langkah-menggunakan-label-tombol-ui-aktif)**:
1. **Marketing** (`/marketing/orders`, `/marketing/orders/create`): **`Buat Order Baru`** → **`Simpan`** → **`Ajukan ke Finance`** (`<= Rp5.000.000`) atau **`Ajukan ke Direktur`** (`> Rp5.000.000`).
2. **Warehouse — Pengadaan & QC** (`/warehouse/fulfillment`): pengajuan MR kekurangan stok → penerimaan & QC per baris (`accepted_qty` / `rejected_qty`).
3. **Direktur** (`/director/verification`, `/director/monitoring`, `/director/dashboard`): **`Telaah & Putuskan`** → **`Setujui Order (Approve)`** atau **`Kembalikan untuk Revisi`** (catatan wajib), serta pemantauan lintas 4 divisi.
4. **Finance — Invoice & Pembayaran Customer** (`/finance/invoices`, `/finance/payments`): **`Terbitkan Invoice`** → **`Detail`** → **`Kirim invoice`** → pemeriksaan bukti bayar (**`Tandai lunas`** / **`Tolak bukti`**) → pemantauan email konfirmasi (**`Coba kirim lagi`** bila `Gagal / Belum terkirim`).
5. **Finance & Supplier — Pembayaran PO Pembelian** (`/finance/purchases`, `/supplier/portal`): tombol **`Cek Resi`**, **`Detail PO`**, dan **`Cek Invoice`** → Finance mengunggah bukti bayar tagihan PO → Supplier memeriksa bukti dan menekan **`Tandai Lunas`** (terpisah dari invoice penjualan Customer).
6. **Administrasi — Dokumen SPJ** (`/administration/spj`): memilih proyek dari pesanan lunas → **`Pilih Semua Dokumen Siap (14/14)`** → **`Generate Terpilih (14)`** → **`Unduh SPJ Gabungan (Word)`** / **`(PDF)`**, serta **`Upload`** lampiran susulan (`BAST` bertanda tangan & `Lampiran Dokumentasi Pekerjaan`).
7. **Warehouse — Pengiriman Armada** (`/warehouse/shipments`): **`Proses Pengiriman`** → **`Konfirmasi Keberangkatan`** (`SHP-...`, stok fisik berkurang 1 kali) → **`Detail`** → **`Tiba di Lokasi`**.
8. **Customer — Portal Pelacakan & Penerimaan** (`/portal?tab=tracking` & `/invoice-access/{token}`): verifikasi akses pemesan → **`Konfirmasi Barang Diterima`** → **`Simpan Konfirmasi Penerimaan`** (idempoten 1 kali, bertahan setelah reload).

---

## 4. Menjalankan Pengujian & Membuka Indeks Bukti

Seluruh perintah di bawah telah diuji pada revisi ini dan menggunakan database uji terisolasi (tidak menjalankan `migrate:fresh` pada database operasional MariaDB):

```powershell
# 1. Suite Verifikasi Serah Terima Ujung ke Ujung Sprint 2 (CAPS-35, CAPS-36, CAPS-37, CAPS-38 + cabang pendamping)
Set-Location backend; php artisan test --filter=Sprint2HandoverEndToEndTest

# 2. Suite Terarah Perbaikan P1 & P2 (Privasi Portal & Konfirmasi Terima CAPS-26/32/34, Email Pelunasan CAPS-29, Approval CAPS-23, SPJ & Dispatch CAPS-24/30)
Set-Location backend; php artisan test --filter="CustomerPortalPrivacyAndReceiptTest|Caps29ConfirmationEmailTest|Caps23ApprovalCasesTest|WarehouseShipmentTest|SpjReadinessTest|MidtransPaymentTest|PurchasePaymentProofTest"

# 3. Suite Backend PHPUnit Penuh
Set-Location backend; php artisan test

# 4. Unit Test Frontend (Vitest)
Set-Location ../frontend; npm run test:unit

# 5. Suite Regresi Terpilih Browser Playwright (Desktop & Mobile 390px dengan Server & SMTP Uji Terisolasi)
Set-Location frontend; $env:UI_TEST_MANUAL_DEMO='1'; npx playwright test tests/ui/customer-privacy-and-receipt.spec.js tests/ui/caps29-confirmation-email.spec.js tests/ui/warehouse-shipments.spec.js --workers=2
```

### Status Snapshot Jira & Indeks Bukti (Diperbarui 27 November 2026 · 18:29 WIB)
- Pada snapshot audit **27 November 2026 WIB**: Sprint 1 (`16/16` Story `Done`, `56/56` Subtugas `Done`, `Closed`); Sprint 2 (`15/16` Story `Done`, `CAPS-38` `To Do`).
- **Yang sudah ditutup dan terbukti sekarang (`bac1d38` + perubahan kerja lokal Tahap 1–3 & `CAPS-151`):**
  - **Regresi penuh yang dijalankan pada sesi ini:** PHPUnit backend **`299/299` lulus (`4.684` assertion, `0` gagal, `0` dilewati)**, unit frontend **`32/32` lulus**, `npm run build` **sukses**, dan Playwright `customer-privacy-and-receipt.spec.js` **`4/4` lulus (`desktop` & `mobile`)**.
  - **`CAPS-151` direkomendasikan `Done`:** (1) akses yang diperoleh lewat akun `CLIENT` mengikuti sesi pemilik yang masih aktif dan tertutup segera sesudah logout pada order biasa maupun proyek legacy (termasuk **Logout → Kembali → Muat ulang** serta perpindahan akun Customer A → Customer B pada browser yang sama); (2) aplikasi tidak menerbitkan token gambar anonim (`proof_file`) tanpa `InvoiceDelivery` aktif — jalur akun memakai akses sesi terautentikasi yang langsung menolak pembacaan berkas (`403`) sesudah logout, sedangkan pencabutan Finance tetap menutup akses (`404`) pada pesanan `Lunas`.
  - **`CAPS-36` direkomendasikan disahkan (`Done`):** satu transaksi **Midtrans Sandbox aktual** (`ORD-SBX-20261127-6160` · `Rp6.160.000` · `INV-2026-S000001` · `INV-2026-S000001-LXISV9` · BCA VA `4582****************602` · `mailtrap_demo`) telah tertelusur utuh dari approval Direktur, instruksi Midtrans Sandbox aktual & pembacaan status provider terpisah dari pelunasan Opsi B Finance, 14 dokumen SPJ & segel bundel `v1`, dispatch Gudang (`SHP-20261127-0001`, stok `5 → 4`), pembedaan waktu `Tiba di Lokasi` (`18:28:59 WIB`) dari `Diterima` Customer (`18:29:01 WIB`), hingga lampiran susulan BAST bertanda tangan & foto.
  - **`CAPS-29` layak `Done`**, **`CAPS-35` bukti integrasi diterima**, **`CAPS-37` & `CAPS-153` siap dipakai sebagai bahan operasional demo**.
- **Yang menunggu pemilik proses sebelum perubahan status Jira & penutupan Sprint 2:** **`CAPS-152`** telah memiliki rekam eksekusi QA lokal pada Sandbox aktual tetapi masih menunggu konfirmasi/saksi sesi demo bersama pemilik proses/klien, sehingga **`CAPS-38`** diajukan untuk **review & pengesahan pemilik proses** sebelum Sprint 2 ditutup di Jira.
- Buka **[Indeks Bukti Serah Terima & Tabel Keputusan Akhir di SPRINT2_HANDOVER.md](SPRINT2_HANDOVER.md#5-indeks-bukti-serah-terima-terpadu-sprint-2--caps-23-sd-caps-38)** untuk menelusuri bukti setiap kriteria penerimaan.
