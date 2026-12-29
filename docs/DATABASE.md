# Database — struktur aktif dan kebutuhan TO-BE

Baseline 20 November 2026. Sumber struktur adalah [migrasi](../backend/database/migrations) dan [model](../backend/app/Models), bukan contoh JSON browser. Dokumen ini tidak menjalankan migrasi. Lingkungan operasional yang diperiksa menggunakan koneksi mysql/MariaDB 10.4 InnoDB; QA memakai SQLite terisolasi. Uji konkurensi juga perlu dilakukan pada engine tujuan, karena SQLite tidak membuktikan seluruh perilaku row lock InnoDB.

## Tabel dan relasi domain aktif

| Tabel | Isi utama dan relasi |
| --- | --- |
| `users` | Akun, role; dipakai pelaku order, approval, receipt dan ledger |
| `customers` | Kode unik, nama/kontak/telepon/alamat, email/city nullable, profile JSON, version, created_by |
| `products`, `product_categories`, `product_units` | SKU unik, satuan/kategori, stok fisik integer, nilai biaya/jual; produk mempunyai soft delete |
| `suppliers` | Kode unik, identitas/kontak/alamat/detail supplier, is_active |
| `sales_orders` | Nomor unik, customer_id nullable untuk legacy, created_by, status/version, details/items/history JSON, subtotal/tax/grand_total rupiah integer, submitted/approved actor+time, approval_notes, invoice JSON nullable |
| `sales_order_allocations` | sales_order_id + product_id + qty; unik gabungan order/produk; tidak mengurangi stock fisik |
| `invoice_deliveries` | Satu percobaan email per baris, terkait sales order, customer, nomor invoice dan pengguna Finance. Menyimpan penerima, status, waktu, hash SHA-256 token yang unik, kedaluwarsa dan pencabutan. |
| `warehouse_requests` | request_code unik, tanggal, sales_order_id, requested_by_id, order_items_hash, items JSON, total_est_cost decimal(15,2), status, purchase_code nullable, procurement_draft JSON nullable |
| `purchase_transactions` | purchase_code unik, MR ID/kode, supplier_id, snapshot default_supplier, tanggal/faktur, items JSON, subtotal/discount/total_price decimal(15,2), status, pending_followup, supplier_progress/history JSON, progress_version |
| `purchase_receipts` | purchase_transaction_id, UUID retry dan hash payload, tanggal, received_by_id, notes, legacy |
| `purchase_receipt_lines` | receipt ID, product ID, line_index, snapshot SKU/nama/satuan, accepted_qty/rejected_qty, reason |
| `inventory_locks` | Baris mutex inventory ID 1 untuk urutan transaksi stok/alokasi |
| `inventory_movements` | product_id/actor_id, type, reference_type/id, delta, before_stock/after_stock, snapshot SKU/nama, reason, timestamps |
| `spj_projects` | project_id string unik, identitas/profil proyek, nilai invoice/payment salinan, status lama, items/metadata/director_approval/warehouse_data/finance_data JSON |
| `spj_documents` | FK project_id string, doc_key/doc_order, status, requirements, nomor/tanggal, form_data, file_path, source_file_path, version |
| `document_templates`, `order_documents` | Master dokumen dan hasil dokumen order; terpisah dari tabel SPJ |
| `drivers` | Master pengemudi armada internal Gudang (`name`, `phone`, `is_active`) |
| `user_notification_states` | Status baca/hapus notifikasi per pengguna (`user_id`, `notification_key`, `read_at`, `cleared_at`) |
| `sales_order_shipments` | Pengiriman outbound pesanan lunas + SPJ siap (`shipment_number`, `spj_ready_bundle_id`, `tracking_number`, resi/foto serah terima) |
| `invoice_payments`, `invoice_payment_proofs` | Instruksi & percobaan pembayaran Midtrans VA/QRIS untuk Invoice Customer beserta bukti bayar privat |
| `purchase_payments`, `purchase_payment_proofs` | Instruksi & percobaan pembayaran Transfer PO Supplier via Midtrans VA/QRIS beserta bukti bayar Finance |
| `payment_webhook_events` | Log idempotensi callback/rekonsiliasi Midtrans untuk `invoice_payments` dan `purchase_payments` |
| `spj_ready_bundles` | Snapshot tersegel bundel SPJ pra-kirim (`fingerprint`, `manifest`, `version`, `ready_by`) sebagai syarat dispatch Gudang |
| `regions` | Referensi wilayah |

Tabel framework seperti token Sanctum, session/cache/job tetap ada sesuai migrasi. Daftar domain ini bukan klaim hanya ada sejumlah tertentu tabel pada seluruh database. Ledger dan alokasi tidak memiliki model Eloquent untuk setiap tabel; sumber otoritas tetap migrasi/service.

```mermaid
erDiagram
    customers ||--o{ sales_orders : customer_id
    sales_orders ||--o{ invoice_deliveries : sales_order_id
    customers ||--o{ invoice_deliveries : customer_id
    sales_orders ||--o{ sales_order_allocations : sales_order_id
    products ||--o{ sales_order_allocations : product_id
    sales_orders ||--o{ warehouse_requests : sales_order_id
    warehouse_requests ||--o{ purchase_transactions : warehouse_request_id
    suppliers ||--o{ purchase_transactions : supplier_id
    purchase_transactions ||--o{ purchase_receipts : purchase_transaction_id
    purchase_receipts ||--o{ purchase_receipt_lines : purchase_receipt_id
    products ||--o{ purchase_receipt_lines : product_id
    products ||--o{ inventory_movements : product_id
    spj_projects ||--o{ spj_documents : project_id
```

Garis ERD menggambarkan relasi referensi/logis; jangan menyimpulkan semuanya memiliki foreign key atau kardinalitas unik yang ditegakkan database. Contohnya `purchase_transactions.warehouse_request_id` pada migrasi awal adalah unsigned bigint nullable, bukan FK/unique; service membatasi satu PO per MR dalam transaksi. `sales_orders.details.projectId`/`spj_projects.metadata.source_order_number` adalah referensi JSON, bukan FK formal. Order legacy boleh belum punya customer_id. Perbaikan constraint perlu migrasi terpisah setelah audit data.

## Integritas yang sudah terlihat pada struktur

- Nomor order/MR/PO/customer/supplier unik. Alokasi unik `(sales_order_id, product_id)`.
- Receipt unik `(purchase_transaction_id, idempotency_key)` dan baris receipt unik `(purchase_receipt_id, line_index)`; payload_hash membedakan retry identik dari konflik.
- Dokumen SPJ unik `(project_id, doc_key)`; project_id mengacu kunci string proyek. Source upload terpisah dari hasil generate sejak migrasi preservasi upload.
- Ledger mempunyai index `(product_id,id)` dan `(type,id)` untuk histori. Referensi transaksi dicatat bersama delta dan stok sebelum/sesudah; ledger pembukaan migrasi tidak menambah stok fisik lagi.
- Relasi customer/order dan produk/receipt membatasi penghapusan sesuai migrasi. Arsip barang menjaga referensi historis; data legacy tidak dipadankan berdasarkan kemiripan nama.

## Risiko struktur aktif yang harus diatasi dalam backlog

Migrasi awal PO mempunyai default `LUNAS`, meskipun controller baru secara eksplisit menyimpan `DIPESAN`. Migrasi awal proyek SPJ juga memberi default `DISETUJUI`, `TERKIRIM`, `LUNAS`; jalur `SpjProjectFromOrder` baru menimpa menjadi Draft/Pending/Menunggu Pembayaran. Default lama tetap tidak boleh menjadi bukti bisnis. Nilai `invoice_paid`/finance_status pada proyek bukan ledger pembayaran provider.

Approval order dan `spj_projects.director_approval` terpisah; sinkronisasi otomatis approval/pembayaran/pengiriman menyeluruh belum tersedia. Proyek yang menerima order kedua dengan instansi sama belum mengagregasi nilai/barang kedua secara otomatis; jangan menyebut total proyek sebagai rekap multi-order yang terjamin. Keputusan agregasi harus jelas sebelum SPJ memakai banyak order.

## Tabel Kapabilitas Pembayaran, SPJ Pra-Kirim & Pengiriman Aktif (53 Migrasi)

Seluruh kebutuhan target Sprint 2 kini telah aktif melalui 53 migrasi terintegrasi:
- **Pembayaran Customer & PO Supplier (Midtrans):** `invoice_payments`, `invoice_payment_proofs`, `purchase_payments`, `purchase_payment_proofs`, dan `payment_webhook_events`.
- **Segel SPJ Pra-Kirim & Pengiriman Armada:** `spj_ready_bundles`, `sales_order_shipments`, dan `drivers`.

Pembayaran invoice Customer memakai `invoice_payments` dan `payment_webhook_events`. Pada simulasi Sandbox yang memerlukan persetujuan Finance, `invoice_payments.requires_manual_review` menandai instruksi yang harus diperiksa. Tabel `invoice_payment_proofs` menyimpan referensi pembayaran, lokasi berkas privat, MIME, hash, status, alasan penolakan, petugas serta waktu pemeriksaan. Arsip pembayaran sebelum fitur ini tetap dapat dibaca tanpa lampiran. Rancangan pengiriman Customer dan cakupan multi-order perlu dicocokkan dengan migrasi masing-masing.

## Perlindungan operasi

Backup database dan file terkait sebelum migrasi operasional; review rencana backfill/rollback terlebih dahulu. Tidak menjalankan seeder contoh atau `migrate:fresh` pada data pengguna. Uji menggunakan database/file output terisolasi. Arsip, histori dan referensi dokumen yang sudah ikut pengiriman harus dipertahankan meskipun ada revisi master. Detail bentuk data dan transisi di [SCHEMA.md](SCHEMA.md).
