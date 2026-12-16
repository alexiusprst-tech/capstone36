<?php

namespace Database\Seeders;

use App\Models\DocumentTemplate;
use Illuminate\Database\Seeder;

class DocumentTemplateSeeder extends Seeder
{
    public function run(): void
    {
        $templates = [
            [
                'name' => 'Sampul Surat Pertanggungjawaban (Cover SPJ)',
                'code' => 'COVER_PROJECT',
                'category' => 'SPJ',
                'description' => 'Sampul resmi bundel Surat Pertanggungjawaban (SPJ) berbingkai dengan identitas SKPD dan pelaksana.',
                'file_name' => 'Cover-SPJ-TEMPLATE.docx',
                'file_path' => 'templates/master/Cover-SPJ-TEMPLATE.docx',
                'blank_file_path' => 'templates/blank/Cover-SPJ-TEMPLATE.docx',
                'type' => 'AUTO_FILL',
                'available_variables' => ['organisasi_skpd', 'nama_kegiatan', 'rincian_kegiatan', 'kode_rekening', 'tahun_anggaran', 'nama_pelaksana'],
            ],
            [
                'name' => 'Dokumen Perencanaan & Lampiran Perencanaan',
                'code' => 'PERENCANAAN',
                'category' => 'SPJ',
                'description' => 'Dokumen Perencanaan pengadaan (6 syarat penyedia) beserta Lampiran Komponen & Volume.',
                'file_name' => 'Dokumen-Perencanaan-TEMPLATE.docx',
                'file_path' => 'templates/master/Dokumen-Perencanaan-TEMPLATE.docx',
                'blank_file_path' => 'templates/blank/Dokumen-Perencanaan-TEMPLATE.docx',
                'type' => 'AUTO_FILL',
                'available_variables' => ['nama_satuan_pendidikan', 'alamat_satuan_pendidikan', 'kategori_barang_jasa', 'waktu_serah_terima', 'lokasi_serah_terima', 'sumber_dana'],
            ],
            [
                'name' => 'Berita Acara Serah Terima (BAST) - Sekolah',
                'code' => 'BAST_SEKOLAH',
                'category' => 'BAST',
                'description' => 'Format resmi serah terima barang/jasa untuk instansi sekolah dan dinas pendidikan.',
                'file_name' => 'BAST-Sekolah-TEMPLATE.docx',
                'file_path' => 'templates/master/BAST-Sekolah-TEMPLATE.docx',
                'blank_file_path' => 'templates/blank/BAST-Sekolah-TEMPLATE.docx',
                'type' => 'AUTO_FILL',
                'available_variables' => ['nomor_surat', 'tanggal', 'nama_sekolah', 'alamat_sekolah', 'nama_kepala_sekolah', 'nip_kepala_sekolah', 'nama_perusahaan', 'nama_direktur'],
            ],
            [
                'name' => 'Berita Acara Serah Terima (BAST) - Rekanan Perusahaan',
                'code' => 'BAST_COMPANY',
                'category' => 'BAST',
                'description' => 'Format serah terima pekerjaan/pengadaan barang dan jasa resmi ber-kop CV. Alpharo Artha Jaya.',
                'file_name' => 'BAST-Company-Alpharo-TEMPLATE.docx',
                'file_path' => 'templates/master/BAST-Company-Alpharo-TEMPLATE.docx',
                'blank_file_path' => 'templates/blank/BAST-Company-Alpharo-TEMPLATE.docx',
                'type' => 'AUTO_FILL',
                'available_variables' => ['nomor_surat', 'tanggal', 'nama_client', 'alamat_client', 'pic_client', 'nama_project', 'nomor_order'],
            ],
            [
                'name' => 'Surat Pesanan / Purchase Order (PO)',
                'code' => 'SURAT_PESANAN',
                'category' => 'PO',
                'description' => 'Surat pesanan resmi pengadaan barang/jasa dari satuan pendidikan / klien rekanan.',
                'file_name' => 'Surat-Pesanan-TEMPLATE.docx',
                'file_path' => 'templates/master/Surat-Pesanan-TEMPLATE.docx',
                'blank_file_path' => 'templates/blank/Surat-Pesanan-TEMPLATE.docx',
                'type' => 'AUTO_FILL',
                'available_variables' => ['nomor_po', 'tanggal_po', 'nama_klien', 'alamat_klien', 'daftar_barang', 'subtotal', 'ppn', 'grand_total', 'terbilang'],
            ],
            [
                'name' => 'Surat Jalan Pengiriman Barang',
                'code' => 'SURAT_JALAN',
                'category' => 'SURAT_JALAN',
                'description' => 'Dokumen pengantar pengiriman material dari gudang menuju lokasi penerima.',
                'file_name' => 'Surat-Jalan-TEMPLATE.docx',
                'file_path' => 'templates/master/Surat-Jalan-TEMPLATE.docx',
                'blank_file_path' => 'templates/blank/Surat-Jalan-TEMPLATE.docx',
                'type' => 'AUTO_FILL',
                'available_variables' => ['nomor_surat_jalan', 'tanggal_kirim', 'nama_penerima', 'alamat_tujuan', 'plat_kendaraan', 'nama_supir', 'rincian_barang'],
            ],
            [
                'name' => 'Faktur Tagihan & Pajak PPN 11%',
                'code' => 'FAKTUR',
                'category' => 'FAKTUR',
                'description' => 'Faktur resmi penagihan pembayaran beserta kalkulasi PPN 11% dan rekening Bank DKI Jakarta.',
                'file_name' => 'Faktur-TEMPLATE.docx',
                'file_path' => 'templates/master/Faktur-TEMPLATE.docx',
                'blank_file_path' => 'templates/blank/Faktur-TEMPLATE.docx',
                'type' => 'AUTO_FILL',
                'available_variables' => ['nomor_faktur', 'tanggal_faktur', 'nama_klien', 'subtotal', 'ppn', 'grand_total', 'terbilang'],
            ],
            [
                'name' => 'Surat Perintah Kerja (SPK)',
                'code' => 'SPK',
                'category' => 'SPK',
                'description' => 'Dokumen instruksi dan perjanjian pelaksanaan pekerjaan pengadaan.',
                'file_name' => 'SPK-TEMPLATE.docx',
                'file_path' => 'templates/master/SPK-TEMPLATE.docx',
                'blank_file_path' => 'templates/blank/SPK-TEMPLATE.docx',
                'type' => 'AUTO_FILL',
                'available_variables' => ['nomor_spk', 'tanggal_spk', 'paket_pekerjaan', 'waktu_pelaksanaan', 'subtotal', 'ppn', 'grand_total', 'terbilang'],
            ],
            [
                'name' => 'Surat Penawaran Harga (SPH)',
                'code' => 'PENAWARAN',
                'category' => 'PENAWARAN',
                'description' => 'Surat penawaran harga resmi CV. Alpharo Artha Jaya kepada calon client.',
                'file_name' => 'Penawaran-Alpharo-001-AAJ-SPH-X-2026-TEMPLATE.docx',
                'file_path' => 'templates/master/Penawaran-Alpharo-001-AAJ-SPH-X-2026-TEMPLATE.docx',
                'blank_file_path' => 'templates/blank/Penawaran-Alpharo-001-AAJ-SPH-X-2026-TEMPLATE.docx',
                'type' => 'AUTO_FILL',
                'available_variables' => ['nomor_sph', 'tanggal_sph', 'tujuan_instansi', 'perihal', 'masa_berlaku', 'total_penawaran', 'terbilang'],
            ],
            [
                'name' => 'Harga Perkiraan Sendiri (HPS)',
                'code' => 'HPS',
                'category' => 'SPJ',
                'description' => 'Dokumen kalkulasi HPS dengan PPN 11% untuk kelengkapan administrasi SPJ sekolah.',
                'file_name' => 'HPS-HPS20261001133304-TEMPLATE.docx',
                'file_path' => 'templates/master/HPS-HPS20261001133304-TEMPLATE.docx',
                'blank_file_path' => 'templates/blank/HPS-HPS20261001133304-TEMPLATE.docx',
                'type' => 'AUTO_FILL',
                'available_variables' => ['nama_kegiatan', 'rincian_kegiatan', 'pagu_anggaran', 'kode_rekening', 'sumber_dana', 'total_hps', 'terbilang'],
            ],
            [
                'name' => 'Surat Hasil Pemeriksaan Barang',
                'code' => 'HASIL_PEMERIKSAAN',
                'category' => 'SPJ',
                'description' => 'Surat hasil pemeriksaan fisik dan spesifikasi barang di lokasi satuan pendidikan.',
                'file_name' => 'Hasil-Pemeriksaan-TEMPLATE.docx',
                'file_path' => 'templates/master/Hasil-Pemeriksaan-TEMPLATE.docx',
                'blank_file_path' => 'templates/blank/Hasil-Pemeriksaan-TEMPLATE.docx',
                'type' => 'AUTO_FILL',
                'available_variables' => ['nomor_surat', 'tanggal_periksa', 'nomor_pesanan', 'kondisi_barang'],
            ],
            [
                'name' => 'Undangan Klarifikasi & Dokumen Hasil Negosiasi',
                'code' => 'KLARIFIKASI_NEGO',
                'category' => 'SPJ',
                'description' => 'Undangan klarifikasi beserta Berita Acara hasil negosiasi harga pengadaan (2 halaman).',
                'file_name' => 'Klarifikasi-Nego-KN20261001134628-TEMPLATE.docx',
                'file_path' => 'templates/master/Klarifikasi-Nego-KN20261001134628-TEMPLATE.docx',
                'blank_file_path' => 'templates/blank/Klarifikasi-Nego-KN20261001134628-TEMPLATE.docx',
                'type' => 'AUTO_FILL',
                'available_variables' => ['nomor_surat', 'tanggal_nego', 'jam_nego', 'tempat_nego', 'hasil_nego'],
            ],
            [
                'name' => 'Kuitansi Pembayaran Resmi',
                'code' => 'KUITANSI',
                'category' => 'FINANCE',
                'description' => 'Kuitansi tanda terima pembayaran resmi CV. Alpharo Artha Jaya.',
                'file_name' => 'Kuitansi-TEMPLATE.docx',
                'file_path' => 'templates/master/Kuitansi-TEMPLATE.docx',
                'blank_file_path' => 'templates/blank/Kuitansi-TEMPLATE.docx',
                'type' => 'AUTO_FILL',
                'available_variables' => ['nomor_kuitansi', 'sudah_terima_dari', 'nominal_kuitansi', 'untuk_pembayaran', 'terbilang'],
            ],
            [
                'name' => 'Surat Permintaan Penawaran Harga (SPPH)',
                'code' => 'SPPH',
                'category' => 'SPJ',
                'description' => 'Surat permohonan penawaran harga pengadaan resmi dari satuan pendidikan kepada penyedia.',
                'file_name' => 'SPPH-PR00001-TEMPLATE.docx',
                'file_path' => 'templates/master/SPPH-PR00001-TEMPLATE.docx',
                'blank_file_path' => 'templates/blank/SPPH-PR00001-TEMPLATE.docx',
                'type' => 'AUTO_FILL',
                'available_variables' => ['nomor_spph', 'tanggal_spph', 'nama_kegiatan', 'kode_rekening'],
            ],
            [
                'name' => 'Lampiran Dokumentasi Pekerjaan',
                'code' => 'LAMPIRAN_DOKUMENTASI',
                'category' => 'SPJ',
                'description' => 'Format lembar lampiran dokumentasi foto pemeriksaan dan serah terima pekerjaan.',
                'file_name' => 'Lampiran-Dokumentasi-TEMPLATE.docx',
                'file_path' => 'templates/master/Lampiran-Dokumentasi-TEMPLATE.docx',
                'blank_file_path' => 'templates/blank/Lampiran-Dokumentasi-TEMPLATE.docx',
                'type' => 'BLANK_DOWNLOAD',
                'available_variables' => ['lokasi_dokumentasi', 'rincian_kegiatan'],
            ],
        ];

        foreach ($templates as $item) {
            $fullPath = storage_path('app/'.$item['file_path']);
            $fileSize = file_exists($fullPath) ? filesize($fullPath) : null;

            DocumentTemplate::updateOrCreate(
                ['code' => $item['code']],
                array_merge($item, [
                    'file_size' => $fileSize,
                    'mime_type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                    'is_active' => true,
                ])
            );
        }
    }
}
