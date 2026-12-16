# Alur pengguna menurut BPMN revisi

Baseline diperbarui **27 November 2026 WIB**; lihat [pembacaan lengkap BPMN](PROBIS_TO_BE.md) dan [panduan operasional & indeks bukti serah terima Sprint 2](SPRINT2_HANDOVER.md). Tidak ada pengiriman paralel dengan invoice.

## 1. Customer dan Marketing membuat pesanan

Customer menyampaikan kebutuhan ke perusahaan. Marketing memilih/melengkapi customer server, membuat Draft dan memilih barang dari master SKU beserta kuantitas, harga jual serta rincian kebutuhan. Simpan memakai versi terbaru. Sistem menyimpan snapshot identitas, menghitung nilai dan menampilkan alokasi/kekurangan per barang.

Jika stok seluruh baris terpenuhi, menuju pengajuan (langkah 4). Jika kurang, Draft tetap tersimpan dan Warehouse melihat kebutuhan untuk pengadaan. Marketing tidak menerbitkan MR Gudang, PO supplier atau Surat Jalan pengiriman customer sebagai pengganti role terkait.

## 2. Warehouse mengajukan kebutuhan, Finance membeli

Warehouse membuka Pengajuan Kebutuhan pada pesanan yang kurang. Form mengikuti pola pembelian yang telah diminta pengguna: header kode rencana otomatis, tanggal, faktur opsional, proyek dari pesanan dan supplier default; tabel barang/supplier/jumlah/harga estimasi/diskon/subtotal; ringkasan total/diskon/metode usulan. Barang dan satuan dari master, kuantitas dibatasi kekurangan. Simpan membentuk MR, **belum PO**.

Finance memilih MR yang masih valid, memeriksa supplier aktif, harga beli/diskon serta seluruh rincian. Perubahan kebutuhan memerlukan pembatalan MR yang belum diproses dan pengajuan ulang. Finance menerbitkan satu PO supplier; status `DIPESAN`. PO ini tidak menambah stok atau menyatakan pembayaran customer lunas.

Supplier/Finance memperbarui konfirmasi dan resi perjalanan barang menuju Gudang. Gudang melihat status beserta ikon dan riwayat pembaruannya. Ini terpisah dari resi pengiriman ke customer pada langkah 8.

## 3. Warehouse menerima dan memeriksa barang

Catat kedatangan, lalu penerimaan/QC per baris dengan jumlah layak dan ditolak. Isi alasan barang ditolak. Ringkasan harus menampilkan dipesan, diterima layak kumulatif, ditolak dan sisa yang masih harus dipenuhi; kedatangan tidak otomatis berarti seluruh barang sesuai.

Jika parsial layak, hanya bagian layak masuk stok/ledger. Jika ada penolakan, Finance melihat antrean tindak lanjut, mencatat referensi dan hasil komunikasi supplier, lalu pengganti dikirim dan QC diulang pada kebutuhan tersisa. Barang ditolak tidak lebih dulu dimasukkan stok lalu diretur dari stok sah. Retry penerimaan yang sama tidak menambah stok lagi.

Setelah seluruh kebutuhan pesanan teralokasi, tampilkan “Siap Diajukan”. Ini indikator kesiapan; status penjualan masih Draft hingga Marketing submit.

## 4. Marketing mengajukan; Direktur bila perlu

Marketing memeriksa rincian final dan mengajukan versi terbaru (**Ajukan ke Finance** untuk nilai `<= Rp5.000.000`, atau **Ajukan ke Direktur** untuk nilai `> Rp5.000.000`). Server memeriksa ulang seluruh alokasi. Detail kemudian terkunci. Nilai final server `> Rp5.000.000` menjadi `Menunggu Verifikasi`; Direktur membuka **Telaah & Putuskan**, membaca rincian, pengaju, waktu aktual, stok, harga dan estimasi HPP bila tersedia, lalu memilih **Setujui Order (Approve)** menjadi `Siap Invoice` atau **Kembalikan untuk Revisi** (dengan catatan wajib) yang mengembalikan status ke `Draft` agar Marketing dapat memperbaiki dan mengajukan kembali.

Nilai `<= Rp5.000.000` (termasuk tepat `Rp5.000.000`) langsung `Siap Invoice` setelah submit; Direktur dapat memantau tanpa menyetujui. Pesanan yang masih `Draft` (termasuk yang sedang menunggu revisi Marketing) atau `Menunggu Verifikasi` tidak dapat diterbitkan invoice oleh Finance (`409 Conflict`).

## 5. Finance menerbitkan dan mengirim invoice

Finance membuka antrean Siap Invoice, memeriksa customer, barang, nilai final, persetujuan bila wajib dan tanggal jatuh tempo. Server menerbitkan satu invoice bernomor unik dari order. Status menjadi `Menunggu Pembayaran`. Finance dapat mempratinjau atau mengunduh kuitansi dan membuka bagian **Pengiriman invoice ke customer** pada detail invoice.

Di lingkungan uji dengan penerima default aktif, **Terbitkan Tagihan** sekaligus mengirim pemberitahuan ke inbox uji yang ditentukan. Finance melihat alamat dan hasil pengiriman pada detail invoice. Saat pengiriman gagal, Finance memilih **Kirim ulang invoice** dari detail tersebut. Di luar mode ini, Finance memeriksa email customer lalu memilih **Kirim invoice**. Penerima membuka tautan untuk membaca nomor, rincian dan saldo tagihan. Jika instruksi VA/QRIS dari provider belum tersedia, halaman menampilkan status tersebut. Kirim ulang mengganti tautan setelah penyedia menerima pesan. **Cabut tautan** mengakhiri akses ke invoice terkait.

## 6. Customer membayar; sistem memverifikasi

Target CAPS-28/31/33: pilih kanal tersedia, server mengambil nominal dari invoice dan membuat instruksi provider dengan masa berlaku. Sistem memverifikasi hasil dari provider. Sambil menunggu, tampilkan status tertunda/gagal/kedaluwarsa sesuai hasil yang valid. Instruksi yang kedaluwarsa dapat diganti percobaannya tanpa invoice kedua.

Belum lunas kembali ke informasi invoice/pembayaran; tidak maju ke SPJ operasional atau pengiriman. Sudah lunas mencatat fakta server dan memicu konfirmasi email uji. Duplikat callback/refresh tidak mengubah jumlah uang atau menggandakan efek.

## 7. Administrasi menyelesaikan SPJ pra-kirim

Administrasi membuka **Dokumen SPJ** (`/administration/spj`) dan memilih pesanan lunas pada **Pilih Proyek dengan Pembayaran Lunas**. Dalam alur demo, pesanan muncul sesudah Finance menyetujui bukti dan mencatat pelunasan.

Setelah pelunasan, Administrasi melihat dokumen 1–15 dalam satu daftar. Gunakan **Pilih Semua Dokumen Siap → Generate Terpilih** untuk membuat dokumen 1–14, atau **Buka Form** untuk menyesuaikan satu surat. Nomor 15 menampilkan **Isi Manual Dokumentasi** sampai ada foto atau berkas eksternal. Administrasi dapat mengunggahnya meski pengiriman masih menunggu. Kesiapan pra-kirim (`SpjReadiness`) otomatis terpenuhi (`eligible = true`) ketika dasar pesanan (`Surat Pesanan` atau `SPK`), `Faktur`, `Kuitansi`, dan `Surat Jalan` versi terkini lengkap; penyegelan versi bundel di `spj_ready_bundles` tercatat saat mengunduh **Unduh SPJ Gabungan (Word)** / **(PDF)**, memanggil `POST /api/spj/projects/{id}/mark-ready`, atau saat Warehouse mengonfirmasi keberangkatan pengiriman.

## 8. Warehouse mengirim bersama SPJ

Pada **Pengiriman Armada** (`/warehouse/shipments`), antrean pengiriman hanya dapat ditindaklanjuti bila pesanan `Lunas` dan SPJ pra-kirim lengkap (`spj_ready = true`). Gudang menekan **Proses Pengiriman**, memeriksa rincian muatan dan Surat Jalan PDF, mengisi nama pengemudi serta alamat tujuan (`Armada Internal CV Alpharo`, nomor resi mengikuti nomor order), lalu menekan **Konfirmasi Keberangkatan**. Server memeriksa ulang semua prasyarat, menyegel bukti versi SPJ dan mengurangi stok fisik tepat satu kali (`StockLedger` `SHIPMENT`). Saat armada tiba di lokasi tujuan, Gudang membuka **Detail** lalu menekan **Tiba di Lokasi** (`arrived_at`).

Jika pembayaran atau SPJ pra-kirim belum sah, server menolak dengan `422` tanpa perubahan stok atau status. Pesan menyebut penghambat yang konkret dan bagian yang bertanggung jawab.

## 9. Pelacakan dan lampiran setelah penyerahan

Pada **Portal Publik** (`/portal?tab=tracking`), mengetahui nomor order/resi dan email atau nomor telepon instansi saja hanya membuka status pelacakan operasional minimum tanpa menampilkan harga, nominal tagihan, nomor VA/QRIS, atau gambar bukti pembayaran. Untuk membuka rincian invoice, mengunggah bukti bayar, atau mencatat penerimaan barang, Customer wajib membuka **tautan pribadi aktif** yang dikirim ke kontak terdaftar (`/invoice-access/{token}` atau `/portal?tab=tracking&order={orderNumber}&token={token}`, atau menempelkan tautan/token 64-karakter tersebut pada kotak verifikasi portal) atau masuk melalui **sesi akun pemilik (`CLIENT`) yang masih aktif** (baik untuk pesanan biasa maupun proyek legacy; sesudah menekan **Keluar** / logout — termasuk **Logout → Kembali → Muat ulang** pada komputer bersama — seluruh kredensial turunan sesi akun langsung berakhir dan tampilan kembali ke pelacakan umum). URL gambar bukti pembayaran (`proof.imageUrl`) yang dapat dibuka tanpa login hanya diterbitkan bila terikat ke `InvoiceDelivery` aktif, pesanan, dan berkas bukti terkait (`typ = proof_file`, ditolak `403` untuk aksi perubahan). Saat tautan kedaluwarsa pada pesanan `Lunas` atau dibuka melalui jalur akun `CLIENT`, pemilik yang masih login melihat bukti lewat sesi terautentikasi tanpa menerbitkan token gambar anonim, dan URL tersebut tidak lagi menampilkan gambar (`403`) segera setelah logout; pencabutan tautan oleh Finance tetap menutup akses (`404`) pada pesanan `Lunas`. Setelah barang berstatus `Dikirim` atau `Tiba di Lokasi`, Customer yang terverifikasi menekan **Konfirmasi Barang Diterima** → **Simpan Konfirmasi Penerimaan** satu kali (`POST /api/public/orders/{orderNumber}/confirm-receipt`), yang mencatat `received_at`, mengubah status pengiriman menjadi `Diterima` dan status pesanan menjadi `Selesai`, serta menolak konfirmasi ulang (`409 Conflict`).

Sesuai keputusan pemilik proses, BAST bertanda tangan dan foto penerimaan dilengkapi setelah penyerahan melalui tombol **Upload** pada `/administration/spj`. Pengiriman yang sah tidak berubah kembali menjadi belum dikirim.

## Pelunasan invoice Customer saat demonstrasi

1. Finance menerbitkan dan mengirim invoice sesuai alur persetujuan pesanan. Customer membuka tautan invoice atau mencari nomor order di portal.
2. Customer memilih QRIS atau Virtual Account. Gunakan URL gambar QR pada simulator QRIS atau salin nomor VA ke simulator bank yang dipilih. Gunakan simulator resmi tanpa dana sungguhan. [Panduan Midtrans Sandbox](https://docs.midtrans.com/docs/testing-payment-on-sandbox)
3. Lewat tautan pribadi di email, Customer mengunggah bukti hasil simulasi berupa JPG atau PNG, maksimal 2 MiB. Tagihan masih terutang saat bukti menunggu pemeriksaan Finance.
4. Di **Finance → Invoice → Detail**, Finance membuka bukti dan mencocokkan tagihan, nominal, serta instruksi pembayaran. Jika bukti perlu diperbaiki, Finance mengisi alasan penolakan dan Customer dapat mengirim ulang. Jika bukti sesuai, Finance menekan **Tandai lunas** dan mengonfirmasi. Customer dapat memuat ulang status. Pelunasan mencatat petugas dan waktu, menjadikan sisa tagihan nol, dan memungkinkan Administrasi melanjutkan SPJ pra-kirim.
5. Pembayaran dari Finance kepada Supplier menunggu revisi diagram tersendiri. Konfirmasi pelunasan invoice Customer hanya berlaku bagi pesanan penjualan terkait.

## Pemulihan kesalahan

Versi usang: muat ulang dan tinjau perubahan, jangan menimpa otomatis. Koneksi gagal: tampilkan bahwa hasil belum diketahui dan gunakan mekanisme retry sesuai endpoint. Hak akses gagal: hentikan aksi dan arahkan ke peran yang tepat. Email gagal: retry pengiriman pesan, bukan transaksi bisnis. Data sumber kurang: tampilkan field/sumber yang harus dilengkapi, jangan mengganti dengan nol, tanggal hari ini, nama contoh atau status selesai.
