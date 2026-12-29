#!/usr/bin/env python3
"""
Deterministic Excel Test-Case Workbook Generator for ERP CAPS (CV Alpharo Artha Jaya).

Reads actual execution results from Playwright JSON reporter output
(`docs/testing/playwright-results.json`) and generates `docs/testing/CAPS_Test_Cases.xlsx`
following the exact visual layout and column specification of `docs/testing/template_test_case.xlsx`.
"""

from __future__ import annotations

import argparse
import datetime as dt
import json
import re
import sys
from pathlib import Path
from typing import Any

import openpyxl
from openpyxl.styles import Alignment, Border, Font, PatternFill, Side

CASE_ID_RE = re.compile(r"\[(TC\.[A-Za-z]+\.\d{3}\.\d{3})\]")

COLUMN_WIDTHS = {
    "A": 16.14,
    "B": 19.57,
    "C": 23.00,
    "D": 12.57,
    "E": 31.00,
    "F": 30.00,
    "G": 7.86,
    "H": 33.00,
    "I": 33.29,
    "J": 23.43,
}

HEADERS = [
    "Scenario ID",
    "Case ID",
    "Test Scenario",
    "Type",
    "Test Case",
    "Pre Condition",
    "Steps",
    "Steps Description",
    "Expected Result",
    "Status (Pass/Fail)",
]

# Official 91 Test Cases synchronized 1-to-1 with frontend/tests/ui/testcase-suite/01..08-*.spec.js (R1-R10)
SHEETS_SPEC: list[dict[str, Any]] = [
    {
        "name": "01_Auth_RBAC",
        "spec_file": "01-auth-rbac.spec.js",
        "page": "Autentikasi, Password Pertama, Profil, Notifikasi & RBAC (/login, /change-password, /.../profile, /.../notifications)",
        "technique": "Black-Box Testing (Equivalence Partitioning, State Transition & RBAC)",
        "cases": [
            {
                "scenario_id": "TS.Auth.001",
                "case_id": "TC.Auth.001.001",
                "scenario": "Login valid seluruh 7 role",
                "type": "Positive",
                "title": "User login dengan kredensial valid untuk seluruh 7 role (Marketing, Direktur, Administrasi, Warehouse, Finance, Client, Supplier)",
                "pre": "Akun aktif untuk masing-masing 7 role terdaftar di database sistem",
                "steps": [
                    ("Buka halaman /login dan masukkan email serta kata sandi valid tiap role", "Input email dan kata sandi diterima oleh form login"),
                    ("Klik tombol 'Masuk ke sistem'", "Sistem memverifikasi sesi dan mengarahkan setiap role ke halaman beranda resminya (/.../dashboard, /portal, /supplier/portal)"),
                ],
            },
            {
                "scenario_id": "TS.Auth.001",
                "case_id": "TC.Auth.001.002",
                "scenario": "Login kata sandi salah",
                "type": "Negative",
                "title": "User mencoba login menggunakan kata sandi yang salah",
                "pre": "Akun terdaftar aktif dan user berada di halaman /login",
                "steps": [
                    ("Masukkan email valid dan kata sandi salah lalu klik 'Masuk ke sistem'", "Sistem menolak login, menampilkan alert error, dan tetap berada di /login"),
                ],
            },
            {
                "scenario_id": "TS.Auth.001",
                "case_id": "TC.Auth.001.003",
                "scenario": "Login email tidak terdaftar",
                "type": "Negative",
                "title": "User mencoba login menggunakan alamat email yang belum terdaftar",
                "pre": "User berada di halaman /login",
                "steps": [
                    ("Masukkan email tidak terdaftar lalu klik 'Masuk ke sistem'", "Sistem menolak autentikasi dan menampilkan pesan error pada alert"),
                ],
            },
            {
                "scenario_id": "TS.Auth.001",
                "case_id": "TC.Auth.001.004",
                "scenario": "Toggle visibilitas kata sandi",
                "type": "Positive",
                "title": "User mengklik tombol Tampilkan/Sembunyikan kata sandi pada halaman Login",
                "pre": "User berada di halaman /login dan mengisi field kata sandi",
                "steps": [
                    ("Klik tombol 'Tampilkan kata sandi'", "Tipe input berubah dari password menjadi text"),
                    ("Klik tombol 'Sembunyikan kata sandi'", "Tipe input kembali menjadi password"),
                ],
            },
            {
                "scenario_id": "TS.Auth.002",
                "case_id": "TC.Auth.002.001",
                "scenario": "Wajib ganti sandi login pertama",
                "type": "Positive",
                "title": "Akun baru bersandi default password123 wajib ganti sandi saat login pertama lalu masuk ke dashboard",
                "pre": "Direktur membuat akun baru dengan sandi default password123 (must_change_password = true)",
                "steps": [
                    ("Login menggunakan email akun baru dan kata sandi awal 'password123'", "Sistem otomatis mengalihkan pengguna ke halaman /change-password"),
                    ("Isi kata sandi saat ini, kata sandi baru valid, dan konfirmasi lalu klik 'Simpan & Lanjutkan'", "Kata sandi diperbarui dan sistem mengarahkan ke dashboard sesuai role"),
                ],
            },
            {
                "scenario_id": "TS.Auth.002",
                "case_id": "TC.Auth.002.002",
                "scenario": "Cegah bypass ganti sandi awal",
                "type": "Negative",
                "title": "Akun wajib ganti sandi mencoba mengakses langsung URL dashboard sebelum mengganti sandi",
                "pre": "Akun baru sudah login pertama dan masih memiliki flag must_change_password = true",
                "steps": [
                    ("Akses langsung URL /warehouse/dashboard melalui browser", "Middleware EnsurePasswordChanged menolak bypass dan tetap mengarahkan ke /change-password"),
                ],
            },
            {
                "scenario_id": "TS.Auth.002",
                "case_id": "TC.Auth.002.003",
                "scenario": "Konfirmasi sandi baru tidak cocok",
                "type": "Negative",
                "title": "User mengisi konfirmasi kata sandi baru yang tidak cocok saat login pertama",
                "pre": "Akun baru berada di halaman /change-password",
                "steps": [
                    ("Isi kata sandi baru dan konfirmasi yang berbeda lalu klik 'Simpan & Lanjutkan'", "Validasi menolak penyimpanan dan menampilkan alert kesalahan konfirmasi"),
                ],
            },
            {
                "scenario_id": "TS.Auth.003",
                "case_id": "TC.Auth.003.001",
                "scenario": "Proteksi rute internal tanpa sesi",
                "type": "Negative",
                "title": "Pengunjung tanpa login mencoba membuka halaman internal (/finance/purchases, /director/accounts)",
                "pre": "Browser tidak memiliki sesi login aktif",
                "steps": [
                    ("Akses langsung URL /finance/purchases dan /director/accounts", "Sistem mengarahkan pengguna ke halaman /login?redirect=..."),
                ],
            },
            {
                "scenario_id": "TS.Auth.003",
                "case_id": "TC.Auth.003.002",
                "scenario": "Kontrol akses lintas role (RBAC)",
                "type": "Negative",
                "title": "Role Marketing mencoba membuka halaman & endpoint API milik Direktur/Finance",
                "pre": "User login sebagai MARKETING",
                "steps": [
                    ("Buka URL /director/accounts dan /finance/purchases", "EnsurePageRole menolak akses lintas role dan mengembalikan ke /marketing/dashboard"),
                    ("Panggil endpoint GET /api/admin/accounts", "EnsureApiAccess menolak akses dengan status HTTP 403 Forbidden"),
                ],
            },
            {
                "scenario_id": "TS.Auth.003",
                "case_id": "TC.Auth.003.003",
                "scenario": "Logout & invalidasi sesi server",
                "type": "Positive",
                "title": "User melakukan Logout lalu mencoba mengakses kembali halaman terproteksi",
                "pre": "User login sebagai WAREHOUSE di /warehouse/dashboard",
                "steps": [
                    ("Klik tombol 'Keluar dari sistem'", "Sesi server berakhir dan pengguna diarahkan ke /portal"),
                    ("Akses kembali /warehouse/dashboard", "Sistem menolak akses dan mengarahkan kembali ke /login?redirect=..."),
                ],
            },
            {
                "scenario_id": "TS.Auth.004",
                "case_id": "TC.Auth.004.001",
                "scenario": "Permintaan lupa kata sandi valid",
                "type": "Positive",
                "title": "Sistem memproses permintaan reset kata sandi untuk email terdaftar",
                "pre": "Email marketing@example.test terdaftar di database",
                "steps": [
                    ("Kirim POST /api/auth/forgot-password dengan email terdaftar", "Server merespons sukses (200/202) dan memproses tautan reset kata sandi"),
                ],
            },
            {
                "scenario_id": "TS.Auth.004",
                "case_id": "TC.Auth.004.002",
                "scenario": "Permintaan lupa kata sandi invalid",
                "type": "Negative",
                "title": "Sistem menolak permintaan lupa kata sandi dengan format email tidak valid",
                "pre": "Pengguna belum login",
                "steps": [
                    ("Kirim POST /api/auth/forgot-password dengan nilai 'bukan-email-valid'", "Server menolak input dengan status HTTP 422 Unprocessable Entity"),
                ],
            },
            {
                "scenario_id": "TS.Auth.005",
                "case_id": "TC.Auth.005.001",
                "scenario": "Halaman Profil & wewenang peran",
                "type": "Positive",
                "title": "User membuka halaman Profil untuk memeriksa identitas akun dan matriks wewenang peran",
                "pre": "User login sebagai MARKETING",
                "steps": [
                    ("Buka halaman /marketing/profile", "Halaman menampilkan nama, email, peran aktif, dan daftar wewenang role tanpa error"),
                ],
            },
            {
                "scenario_id": "TS.Auth.005",
                "case_id": "TC.Auth.005.002",
                "scenario": "Pusat Notifikasi & Tandai Dibaca",
                "type": "Positive",
                "title": "User membuka Pusat Notifikasi, melihat badge angka bersih tanpa box abu, dan menandai semua terbaca",
                "pre": "User login sebagai MARKETING",
                "steps": [
                    ("Buka /marketing/notifications dan klik 'Tandai Semua Sudah Dibaca' jika aktif", "Tab filter 'Belum Dibaca' menampilkan angka 0 secara konsisten"),
                ],
            },
        ],
    },
    {
        "name": "02_Portal_Publik",
        "spec_file": "02-public-portal.spec.js",
        "page": "Portal Publik Rekanan Opsi 1 & Tautan Invoice (/portal, /invoice-access/{token})",
        "technique": "Black-Box Testing (Equivalence Partitioning & State Transition)",
        "cases": [
            {
                "scenario_id": "TS.Port.001",
                "case_id": "TC.Port.001.001",
                "scenario": "Profil perusahaan publik",
                "type": "Positive",
                "title": "Pengunjung membuka gerbang utama / dan tab Profil Perusahaan di /portal?tab=profile tanpa login",
                "pre": "Aplikasi aktif dan diakses sebagai tamu publik",
                "steps": [
                    ("Buka URL / lalu periksa pengalihan ke /portal?tab=profile", "Gerbang awal / mengarah ke /portal, profil resmi CV Alpharo Artha Jaya tampil utuh dengan tombol Masuk dan tanpa tombol Keluar"),
                ],
            },
            {
                "scenario_id": "TS.Port.001",
                "case_id": "TC.Port.001.002",
                "scenario": "Katalog produk aktif publik",
                "type": "Positive",
                "title": "Pengunjung membuka tab Ajukan Kebutuhan dan memuat katalog produk aktif",
                "pre": "Tersedia minimal 1 produk aktif berharga jual > 0 di katalog",
                "steps": [
                    ("Buka /portal?tab=request dan muat GET /api/public/catalog", "API mengembalikan 200 OK berisi daftar produk aktif pada katalog portal"),
                ],
            },
            {
                "scenario_id": "TS.Port.002",
                "case_id": "TC.Port.002.001",
                "scenario": "Pengajuan pesanan mandiri valid",
                "type": "Positive",
                "title": "Rekanan mengajukan pesanan barang katalog melalui portal publik dan melacak nomor order yang terbentuk",
                "pre": "Produk katalog aktif tersedia di database",
                "steps": [
                    ("Kirim pengajuan pesanan valid dengan identitas instansi, wilayah, dan item katalog", "Sistem menerbitkan nomor order baru (200/201) dengan harga resmi server"),
                    ("Buka /portal?tab=tracking&order=<nomor_order>", "Rincian status dan nomor order tampil pada halaman pelacakan publik"),
                ],
            },
            {
                "scenario_id": "TS.Port.002",
                "case_id": "TC.Port.002.002",
                "scenario": "Pengajuan pesanan publik tidak valid",
                "type": "Negative",
                "title": "Rekanan mengirim pengajuan pesanan tanpa item dan dengan format email tidak valid",
                "pre": "Pengunjung berada di portal publik",
                "steps": [
                    ("Kirim POST /api/public/orders dengan items kosong dan email 'bukan-email'", "Backend menolak permintaan dengan status HTTP 422"),
                ],
            },
            {
                "scenario_id": "TS.Port.003",
                "case_id": "TC.Port.003.001",
                "scenario": "Lacak pesanan terbuka (Opsi 1)",
                "type": "Positive",
                "title": "Pengunjung melacak pesanan berdasarkan nomor order dan langsung melihat detail tagihan tanpa gerbang token",
                "pre": "Order sudah diterbitkan dan dikirim invoicenya oleh Finance",
                "steps": [
                    ("Buka /portal?tab=tracking, masukkan nomor order valid, klik 'Cek Pesanan & Tagihan'", "Detail klien dan nomor invoice tampil langsung sesuai kebijakan Portal Terbuka (Opsi 1)"),
                ],
            },
            {
                "scenario_id": "TS.Port.003",
                "case_id": "TC.Port.003.002",
                "scenario": "Lacak nomor order tidak ditemukan",
                "type": "Negative",
                "title": "Pengunjung mencari nomor order yang tidak terdaftar di sistem",
                "pre": "Pengunjung berada di /portal?tab=tracking",
                "steps": [
                    ("Masukkan 'ORD-TIDAK-ADA-99999' lalu klik 'Cek Pesanan & Tagihan'", "Sistem menampilkan alert bahwa nomor pesanan tidak ditemukan"),
                ],
            },
            {
                "scenario_id": "TS.Port.004",
                "case_id": "TC.Port.004.001",
                "scenario": "Buat VA Midtrans & unggah bukti bayar",
                "type": "Positive",
                "title": "Klien membuat instruksi Virtual Account Midtrans dan mengunggah bukti pembayaran di Portal Publik",
                "pre": "Invoice order sudah diterbitkan dan dikirim oleh Finance",
                "steps": [
                    ("Buka detail order di /portal?tab=tracking lalu klik 'Bayar dengan VA'", "Nomor Virtual Account Midtrans berhasil diterbitkan"),
                    ("Pilih gambar bukti transfer PNG lalu klik 'Kirim bukti pembayaran'", "Bukti pembayaran tersimpan dan pratinjau tampil di halaman portal"),
                ],
            },
            {
                "scenario_id": "TS.Port.004",
                "case_id": "TC.Port.004.002",
                "scenario": "Bayar sebelum invoice terbit",
                "type": "Negative",
                "title": "Klien mencoba membuat instruksi pembayaran sebelum Finance menerbitkan invoice",
                "pre": "Order baru diajukan dan belum memiliki invoice",
                "steps": [
                    ("Kirim POST /api/public/orders/{order}/pay", "Backend menolak pembuatan pembayaran (HTTP 400/403/409/422)"),
                ],
            },
            {
                "scenario_id": "TS.Port.004",
                "case_id": "TC.Port.004.003",
                "scenario": "Unggah bukti bayar format dilarang",
                "type": "Negative",
                "title": "Klien mengunggah berkas teks (.txt) alih-alih gambar pada unggah bukti pembayaran",
                "pre": "Instruksi pembayaran invoice aktif di portal publik",
                "steps": [
                    ("Unggah file malicious.txt (text/plain) ke endpoint /proof", "Backend menolak berkas tidak valid dengan status HTTP 422"),
                ],
            },
            {
                "scenario_id": "TS.Port.005",
                "case_id": "TC.Port.005.001",
                "scenario": "Konfirmasi Barang Diterima (confirm-once)",
                "type": "Positive",
                "title": "Klien mengonfirmasi penerimaan barang beserta foto bukti setelah pengiriman tiba dan tombol terkunci selesai",
                "pre": "Order lunas, SPJ siap, dan Warehouse sudah memberangkatkan pengiriman",
                "steps": [
                    ("Buka /portal?tab=tracking dan klik 'Konfirmasi Barang Diterima'", "Modal konfirmasi penerimaan barang terbuka"),
                    ("Isi nama penerima, unggah foto bukti, lalu klik 'Simpan Konfirmasi Penerimaan'", "Status order menjadi Selesai, tombol terkunci (confirm-once), dan nama penerima tampil permanen"),
                ],
            },
            {
                "scenario_id": "TS.Port.005",
                "case_id": "TC.Port.005.002",
                "scenario": "Konfirmasi terima sebelum dikirim",
                "type": "Negative",
                "title": "Klien mencoba mengonfirmasi penerimaan barang sebelum Warehouse memberangkatkan pengiriman",
                "pre": "Order belum dikirim oleh Warehouse",
                "steps": [
                    ("Kirim POST /api/public/orders/{order}/confirm-receipt", "Backend menolak konfirmasi karena pengiriman belum diberangkatkan"),
                ],
            },
            {
                "scenario_id": "TS.Port.006",
                "case_id": "TC.Port.006.001",
                "scenario": "Tautan email invoice bertoken valid",
                "type": "Positive",
                "title": "Klien membuka tautan /invoice-access/{token} dari email tagihan resmi Finance",
                "pre": "Finance sudah mengirim email invoice ke mailbox uji",
                "steps": [
                    ("Buka URL /invoice-access/{token} dari email invoice", "Halaman merespons HTTP 200 OK dan memuat rincian tagihan invoice"),
                ],
            },
            {
                "scenario_id": "TS.Port.006",
                "case_id": "TC.Port.006.002",
                "scenario": "Tautan email invoice token palsu",
                "type": "Negative",
                "title": "Pengunjung mengakses /invoice-access/{token} menggunakan token palsu 64 karakter hex",
                "pre": "Token tidak terdaftar pada tabel invoice_deliveries",
                "steps": [
                    ("Akses URL /invoice-access/aaaa...64x", "Server menolak akses dengan status HTTP 404 Not Found"),
                ],
            },
        ],
    },
    {
        "name": "03_Marketing",
        "spec_file": "03-marketing.spec.js",
        "page": "Modul Marketing — Dashboard, Data Client & Order Proyek R2/R3/R5/R6 (/marketing/*)",
        "technique": "Black-Box Testing (Equivalence Partitioning, Boundary Value & State Transition)",
        "cases": [
            {
                "scenario_id": "TS.Mkt.001",
                "case_id": "TC.Mkt.001.001",
                "scenario": "Dashboard Marketing",
                "type": "Positive",
                "title": "Marketing membuka Dashboard dan memverifikasi ringkasan KPI serta navigasi tanpa error",
                "pre": "User login sebagai MARKETING",
                "steps": [
                    ("Buka halaman /marketing/dashboard", "Heading halaman, kartu KPI, dan navigasi sidebar tampil bersih tanpa pageerror"),
                ],
            },
            {
                "scenario_id": "TS.Mkt.002",
                "case_id": "TC.Mkt.002.001",
                "scenario": "Tambah Data Client baru via UI",
                "type": "Positive",
                "title": "Marketing menambah Data Client rekanan lengkap dengan dropdown wilayah berjenjang dan kontak PIC",
                "pre": "User login sebagai MARKETING",
                "steps": [
                    ("Buka /marketing/clients/create, isi nama instansi, alamat, wilayah, PIC, telepon, dan email", "Seluruh input form terisi valid"),
                    ("Klik tombol 'Simpan'", "Redirect ke /marketing/clients dan instansi baru tampil di tabel daftar client"),
                ],
            },
            {
                "scenario_id": "TS.Mkt.002",
                "case_id": "TC.Mkt.002.002",
                "scenario": "Edit Data Client & persistensi",
                "type": "Positive",
                "title": "Marketing memperbarui informasi client yang sudah tersimpan dan perubahan bertahan setelah muat ulang",
                "pre": "Data client sudah tersimpan di database",
                "steps": [
                    ("Perbarui nama dan kontak client melalui PUT /api/customers/{id} lalu reload halaman", "Server merespons 200 OK dan nama hasil revisi tetap tampil setelah reload"),
                ],
            },
            {
                "scenario_id": "TS.Mkt.002",
                "case_id": "TC.Mkt.002.003",
                "scenario": "Tambah Client field wajib kosong/invalid",
                "type": "Negative",
                "title": "Marketing mencoba menyimpan client tanpa nama wajib dan dengan format email tidak valid",
                "pre": "User login sebagai MARKETING",
                "steps": [
                    ("Kirim POST /api/customers dengan nama kosong dan email salah", "Server menolak penyimpanan dengan status HTTP 422"),
                ],
            },
            {
                "scenario_id": "TS.Mkt.002",
                "case_id": "TC.Mkt.002.004",
                "scenario": "Hapus Data Client tanpa order",
                "type": "Positive",
                "title": "Marketing menghapus Data Client yang belum memiliki transaksi pesanan",
                "pre": "Data client belum terikat pada pesanan proyek manapun",
                "steps": [
                    ("Kirim DELETE /api/customers/{id}", "Data client berhasil dihapus (HTTP 200/204)"),
                ],
            },
            {
                "scenario_id": "TS.Mkt.003",
                "case_id": "TC.Mkt.003.001",
                "scenario": "Buat Order Proyek Draft multi-item",
                "type": "Positive",
                "title": "Marketing membuat Order Proyek Draft multi-item dengan kalkulasi otomatis subtotal dan PPN 11%",
                "pre": "Data client dan 2 produk katalog aktif tersedia",
                "steps": [
                    ("Simpan order Draft berisi 2 item katalog (2x500.000 + 2x750.000)", "Order tersimpan dengan subtotal tepat Rp 2.500.000 dan tampil di /marketing/orders"),
                ],
            },
            {
                "scenario_id": "TS.Mkt.003",
                "case_id": "TC.Mkt.003.002",
                "scenario": "Buat Order tanpa item / qty <= 0",
                "type": "Negative",
                "title": "Marketing mencoba menyimpan order proyek dengan daftar barang kosong atau kuantitas 0",
                "pre": "User login sebagai MARKETING dan client tersedia",
                "steps": [
                    ("Kirim PUT /api/orders/{no} dengan items=[] serta percobaan kedua dengan qty=0", "Kedua permintaan ditolak server dengan status HTTP 422"),
                ],
            },
            {
                "scenario_id": "TS.Mkt.003",
                "case_id": "TC.Mkt.003.003",
                "scenario": "Blokir item Non-Katalog (R3) & kunci Edit Qty (R5)",
                "type": "Positive",
                "title": "Form order menghapus opsi Non-Katalog (R3) dan mode Edit Pesanan mengunci data pemesan sehingga hanya Qty yang dapat diubah (R5)",
                "pre": "Produk katalog dan 2 data client tersedia",
                "steps": [
                    ("Cek form /marketing/orders/create dan coba kirim SKU custom ke API", "Tidak ada tombol Non-Katalog di UI dan SKU custom ditolak server dengan HTTP 422 (R3)"),
                    ("Buka /marketing/orders/{id}/edit pada order Draft existing, ubah Qty dari 2 menjadi 4, lalu Simpan", "Data pemesan terkunci, hanya Qty yang berubah menjadi 4 dan instansi tetap terjaga di server (R5)"),
                ],
            },
            {
                "scenario_id": "TS.Mkt.004",
                "case_id": "TC.Mkt.004.001",
                "scenario": "Ambang batas R2 (< Rp 5 juta vs >= Rp 5 juta)",
                "type": "Positive",
                "title": "Pengajuan order < Rp 5.000.000 otomatis Siap Invoice, sedangkan >= Rp 5.000.000 wajib melewati Approval Direktur sebelum Finance menerbitkan invoice (R2)",
                "pre": "Produk katalog dengan stok cukup tersedia",
                "steps": [
                    ("Submit order < Rp 5.000.000 (Rp 2.220.000 termasuk PPN) dan order kedua >= Rp 5.000.000 (Rp 5.550.000)", "Order < Rp 5 juta langsung berstatus Siap Invoice; order >= Rp 5 juta masuk status Menunggu Verifikasi"),
                    ("Finance mencoba menerbitkan invoice pada order >= Rp 5 juta yang belum disetujui Direktur", "Server menolak penerbitan invoice prematur dengan HTTP 409 Conflict"),
                ],
            },
            {
                "scenario_id": "TS.Mkt.004",
                "case_id": "TC.Mkt.004.002",
                "scenario": "Submit Order >= Rp 5 juta ke antrean Direktur",
                "type": "Positive",
                "title": "Pengajuan Order bernilai >= Rp 5.000.000 dengan stok cukup masuk ke antrean verifikasi Direktur (R2)",
                "pre": "Produk memiliki stok cukup dan grand total pesanan >= Rp 5.000.000",
                "steps": [
                    ("Buat dan ajukan (submit) order proyek senilai >= Rp 5.000.000", "Status order berubah menjadi Menunggu Verifikasi Direktur"),
                ],
            },
            {
                "scenario_id": "TS.Mkt.004",
                "case_id": "TC.Mkt.004.003",
                "scenario": "Perbaikan & submit ulang Order Revisi",
                "type": "Positive",
                "title": "Order yang dikembalikan revisi oleh Direktur dapat diperbarui Marketing dan diajukan kembali",
                "pre": "Order >= Rp 5.000.000 berada di antrean verifikasi Direktur",
                "steps": [
                    ("Direktur mengembalikan order dengan catatan instruksi revisi", "Status order kembali ke Draft (mode Revisi Direktur)"),
                    ("Marketing memperbarui rincian/kuantitas pesanan lalu melakukan submit ulang", "Order berhasil diajukan kembali ke Direktur (200 OK)"),
                ],
            },
            {
                "scenario_id": "TS.Mkt.004",
                "case_id": "TC.Mkt.004.004",
                "scenario": "Cegah hapus Order yang sudah disetujui",
                "type": "Negative",
                "title": "Marketing mencoba menghapus order yang sudah berstatus Siap Invoice / Disetujui",
                "pre": "Order sudah disubmit dan melewati tahap Draft",
                "steps": [
                    ("Kirim DELETE /api/orders/{orderNumber}", "Backend menolak penghapusan order aktif (HTTP 400/403/409/422)"),
                ],
            },
            {
                "scenario_id": "TS.Mkt.004",
                "case_id": "TC.Mkt.004.005",
                "scenario": "Alur Order kurang stok ke Warehouse (R6)",
                "type": "Positive",
                "title": "Order kurang stok menampilkan tombol Ajukan ke Warehouse, menolak submit sebelum WH ACC, lalu aktif setelah ACC Stok Siap (R6)",
                "pre": "Stok produk hanya 1 unit sedangkan pesanan membutuhkan 5 unit",
                "steps": [
                    ("Klik 'Ajukan ke Warehouse' pada baris order kurang stok di /marketing/orders", "Status kesiapan menampilkan 'Menunggu ACC WH' dan submit langsung ke Direktur ditolak (409)"),
                    ("Setelah stok terpenuhi, Warehouse klik 'ACC Stok Siap' lalu Marketing memuat ulang daftar order", "Status tercatat 'Stok Di-ACC Warehouse' dan tombol pengajuan Marketing aktif"),
                ],
            },
            {
                "scenario_id": "TS.Mkt.005",
                "case_id": "TC.Mkt.005.001",
                "scenario": "Hapus Order berstatus Draft",
                "type": "Positive",
                "title": "Marketing menghapus order yang masih berstatus Draft",
                "pre": "Order baru tersimpan sebagai Draft",
                "steps": [
                    ("Kirim DELETE /api/orders/{orderNumber} pada order Draft", "Order Draft berhasil dihapus dari sistem (HTTP 200/204)"),
                ],
            },
        ],
    },
    {
        "name": "04_Direktur",
        "spec_file": "04-director.spec.js",
        "page": "Modul Direktur R2 & R9 — 3 Fitur Utama: Dashboard, Approval Pesanan & Pengelola Akun (/director/*)",
        "technique": "Black-Box Testing (State Transition, Equivalence Partitioning & Authorization)",
        "cases": [
            {
                "scenario_id": "TS.Dir.001",
                "case_id": "TC.Dir.001.001",
                "scenario": "Dashboard Eksekutif & 3 Menu Utama (R9)",
                "type": "Positive",
                "title": "Dashboard Eksekutif Direktur memuat KPI tanpa error dan sidebar hanya menampilkan tepat 3 fitur utama (R9)",
                "pre": "User login sebagai DIREKTUR",
                "steps": [
                    ("Buka /director/dashboard dan periksa item navigasi sidebar", "Dashboard tampil tanpa pageerror dan sidebar hanya memuat tepat 3 menu: Dashboard, Approval Pesanan, Pengelola Akun"),
                ],
            },
            {
                "scenario_id": "TS.Dir.002",
                "case_id": "TC.Dir.002.001",
                "scenario": "Persetujuan Order >= Rp 5 juta (Approve)",
                "type": "Positive",
                "title": "Direktur menelaah dan menyetujui (Approve) order >= Rp 5.000.000 sehingga berpindah ke Siap Invoice & tercatat di Riwayat Keputusan",
                "pre": "Ada order >= Rp 5.000.000 berstatus Menunggu Verifikasi Direktur",
                "steps": [
                    ("Buka /director/verification dan klik 'Muat Ulang Antrean'", "Baris order tampil pada antrean menunggu telaah"),
                    ("Setujui order dengan catatan lalu buka tab 'Riwayat Keputusan'", "Status order berubah menjadi Siap Invoice dan nomor order tampil di Riwayat Keputusan"),
                ],
            },
            {
                "scenario_id": "TS.Dir.002",
                "case_id": "TC.Dir.002.002",
                "scenario": "Cegah persetujuan ganda (idempotensi)",
                "type": "Negative",
                "title": "Direktur mencoba menyetujui ulang order yang sudah pernah disetujui sebelumnya",
                "pre": "Order sudah berstatus Siap Invoice",
                "steps": [
                    ("Kirim POST /api/orders/{order}/approve untuk kedua kalinya", "Backend menolak aksi persetujuan ganda (HTTP 400/409/422)"),
                ],
            },
            {
                "scenario_id": "TS.Dir.003",
                "case_id": "TC.Dir.003.001",
                "scenario": "Pengembalian Revisi dengan alasan",
                "type": "Positive",
                "title": "Direktur mengembalikan order ke Marketing untuk revisi disertai catatan alasan yang jelas",
                "pre": "Ada order pada antrean verifikasi Direktur",
                "steps": [
                    ("Kirim aksi POST /api/orders/{order}/revise disertai catatan instruksi revisi", "Order kembali ke Marketing untuk direvisi dan catatan alasan tersimpan"),
                ],
            },
            {
                "scenario_id": "TS.Dir.003",
                "case_id": "TC.Dir.003.002",
                "scenario": "Pengembalian Revisi tanpa alasan",
                "type": "Negative",
                "title": "Direktur mencoba mengembalikan order untuk revisi dengan catatan alasan kosong",
                "pre": "Ada order pada antrean verifikasi Direktur",
                "steps": [
                    ("Kirim POST /api/orders/{order}/revise dengan notes kosong", "Server menolak dengan status HTTP 422 Unprocessable Entity"),
                ],
            },
            {
                "scenario_id": "TS.Dir.004",
                "case_id": "TC.Dir.004.001",
                "scenario": "Redirect rute lama Monitoring Direktur (R9)",
                "type": "Positive",
                "title": "Akses ke rute lama /director/monitoring otomatis diarahkan kembali ke Dashboard Eksekutif (R9)",
                "pre": "User login sebagai DIREKTUR",
                "steps": [
                    ("Akses URL /director/monitoring pada browser", "Sistem otomatis mengalihkan URL ke /director/dashboard tanpa error"),
                ],
            },
            {
                "scenario_id": "TS.Dir.005",
                "case_id": "TC.Dir.005.001",
                "scenario": "Redirect rute lama Laporan Direktur (R9)",
                "type": "Positive",
                "title": "Akses ke rute lama /director/reports otomatis diarahkan kembali ke Dashboard Eksekutif (R9)",
                "pre": "User login sebagai DIREKTUR",
                "steps": [
                    ("Akses URL /director/reports pada browser", "Sistem otomatis mengalihkan URL ke /director/dashboard tanpa error"),
                ],
            },
            {
                "scenario_id": "TS.Dir.006",
                "case_id": "TC.Dir.006.001",
                "scenario": "Buat Akun Baru (sandi default) & Hapus Akun",
                "type": "Positive",
                "title": "Direktur membuat akun staf baru melalui UI Pengelola Akun dengan sandi awal password123 lalu menghapusnya",
                "pre": "User login sebagai DIREKTUR di /director/accounts",
                "steps": [
                    ("Isi Nama lengkap, Email, pilih Divisi, lalu klik 'Buat Akun'", "Notifikasi sukses muncul dan akun baru tampil pada tabel Daftar Akun"),
                    ("Hapus akun uji melalui DELETE /api/admin/accounts/{id}", "Akun uji berhasil dihapus dengan status HTTP 200 OK"),
                ],
            },
            {
                "scenario_id": "TS.Dir.006",
                "case_id": "TC.Dir.006.002",
                "scenario": "Buat Akun dengan email duplikat",
                "type": "Negative",
                "title": "Direktur mencoba membuat akun baru memakai alamat email yang sudah terdaftar",
                "pre": "Email marketing@example.test sudah terdaftar di sistem",
                "steps": [
                    ("Kirim POST /api/admin/accounts dengan email marketing@example.test", "Backend menolak duplikasi email dengan HTTP 422"),
                ],
            },
            {
                "scenario_id": "TS.Dir.006",
                "case_id": "TC.Dir.006.003",
                "scenario": "Cegah hapus akun sendiri",
                "type": "Negative",
                "title": "Direktur mencoba menghapus akun miliknya sendiri yang sedang aktif login",
                "pre": "User login sebagai DIREKTUR",
                "steps": [
                    ("Kirim DELETE /api/admin/accounts/{id_sendiri}", "Backend menolak penghapusan akun sendiri (HTTP 400/403/422)"),
                ],
            },
        ],
    },
    {
        "name": "05_Administrasi_SPJ",
        "spec_file": "05-administration-spj.spec.js",
        "page": "Modul Administrasi & Dokumen SPJ 14+1 (/administration/dashboard, /administration/spj)",
        "technique": "Black-Box Testing (Workflow & Document Lifecycle Testing)",
        "cases": [
            {
                "scenario_id": "TS.Adm.001",
                "case_id": "TC.Adm.001.001",
                "scenario": "Dashboard & Halaman SPJ Administrasi",
                "type": "Positive",
                "title": "Administrasi membuka Dashboard dan halaman Dokumen SPJ tanpa error",
                "pre": "User login sebagai ADMINISTRASI",
                "steps": [
                    ("Buka /administration/dashboard dan /administration/spj", "Kedua halaman tampil bersih tanpa JavaScript pageerror"),
                ],
            },
            {
                "scenario_id": "TS.Adm.002",
                "case_id": "TC.Adm.002.001",
                "scenario": "Penetapan Driver pada Surat Jalan SPJ",
                "type": "Positive",
                "title": "Administrasi menetapkan & menyimpan nama pengemudi (tanpa nomor plat) pada Surat Jalan SPJ proyek",
                "pre": "Order sudah lunas sehingga proyek SPJ terbentuk otomatis",
                "steps": [
                    ("Simpan nomor Surat Jalan dan nama_supir 'Budi Santoso' pada dokumen surat_jalan proyek", "API merespons 200 OK dan data pengemudi tersimpan pada proyek SPJ"),
                    ("Muat ulang halaman /administration/spj", "Nomor order dan proyek SPJ tampil pada daftar proyek"),
                ],
            },
            {
                "scenario_id": "TS.Adm.002",
                "case_id": "TC.Adm.002.002",
                "scenario": "Akses proyek SPJ tidak ditemukan",
                "type": "Negative",
                "title": "Administrasi meminta detail proyek SPJ dengan kode proyek yang tidak terdaftar",
                "pre": "User login sebagai ADMINISTRASI",
                "steps": [
                    ("Kirim GET /api/spj/projects/PR-TIDAK-ADA-999", "Backend mengembalikan status HTTP 404 Not Found"),
                ],
            },
            {
                "scenario_id": "TS.Adm.003",
                "case_id": "TC.Adm.003.001",
                "scenario": "Generate Dokumen SPJ Individual & Unduh PDF",
                "type": "Positive",
                "title": "Administrasi men-generate SPK, Faktur, Kuitansi, dan Surat Jalan lalu mengunduh PDF Surat Jalan",
                "pre": "Proyek SPJ aktif dan data Surat Jalan sudah dilengkapi",
                "steps": [
                    ("Jalankan generate pada dokumen spk, faktur, kuitansi, dan surat_jalan", "Keempat dokumen berhasil digenerate menjadi FINAL (200 OK)"),
                    ("Unduh PDF melalui GET /api/spj/projects/{id}/documents/surat_jalan/download?format=pdf", "Berkas PDF resmi terunduh dengan status HTTP 200 OK"),
                ],
            },
            {
                "scenario_id": "TS.Adm.003",
                "case_id": "TC.Adm.003.002",
                "scenario": "Bulk Generate Dokumen SPJ",
                "type": "Positive",
                "title": "Administrasi menjalankan Bulk Generate untuk beberapa dokumen SPJ sekaligus",
                "pre": "Proyek SPJ aktif tersedia",
                "steps": [
                    ("Kirim POST /api/spj/projects/{id}/bulk-generate untuk [spk, faktur, kuitansi]", "Seluruh dokumen terproses sekaligus dengan status HTTP 200 OK"),
                ],
            },
            {
                "scenario_id": "TS.Adm.004",
                "case_id": "TC.Adm.004.001",
                "scenario": "Upload Bukti Foto SPJ valid",
                "type": "Positive",
                "title": "Administrasi mengunggah berkas gambar PNG sebagai bukti foto dokumentasi SPJ",
                "pre": "Proyek SPJ aktif tersedia",
                "steps": [
                    ("Unggah foto-serah-terima.png pada slot bukti_foto proyek SPJ", "Berkas foto tersimpan dengan respons HTTP 200/201"),
                ],
            },
            {
                "scenario_id": "TS.Adm.004",
                "case_id": "TC.Adm.004.002",
                "scenario": "Upload Bukti Foto format dilarang",
                "type": "Negative",
                "title": "Administrasi mencoba mengunggah berkas teks (.txt) ke slot bukti foto SPJ",
                "pre": "Proyek SPJ aktif tersedia",
                "steps": [
                    ("Unggah berkas script-berbahaya.txt (text/plain) ke endpoint upload-external", "Server menolak tipe berkas dengan status HTTP 422"),
                ],
            },
            {
                "scenario_id": "TS.Adm.005",
                "case_id": "TC.Adm.005.001",
                "scenario": "Tandai Siap (Mark Ready) & Unduh Bundle ZIP",
                "type": "Positive",
                "title": "Administrasi menandai proyek SPJ siap kirim dan mengunduh arsip Bundle ZIP PDF",
                "pre": "Dokumen prasyarat SPJ proyek sudah digenerate",
                "steps": [
                    ("Kirim POST /api/spj/projects/{id}/mark-ready", "Snapshot SpjReadyBundle terbentuk dan status proyek siap dikirim"),
                    ("Kirim POST /api/spj/projects/{id}/bundle dengan format pdf", "Server mengembalikan arsip Bundle ZIP dengan HTTP 200 OK"),
                ],
            },
        ],
    },
    {
        "name": "06_Warehouse",
        "spec_file": "06-warehouse.spec.js",
        "page": "Modul Warehouse — Produk, Driver, MR Otomatis R7, Cek Resi 3 Foto, Pengiriman & Mutasi (/warehouse/*)",
        "technique": "Black-Box Testing (Equivalence Partitioning, Boundary Value & State Transition)",
        "cases": [
            {
                "scenario_id": "TS.Whs.001",
                "case_id": "TC.Whs.001.001",
                "scenario": "CRUD Barang, Arsip, Restore & Template Excel",
                "type": "Positive",
                "title": "Warehouse menambah, mengubah, mengarsipkan, memulihkan produk, serta mengunduh template Excel katalog",
                "pre": "User login sebagai WAREHOUSE",
                "steps": [
                    ("Tambah produk baru lalu perbarui nama, stok, dan harga jual", "Produk tersimpan (201) dan terperbarui (200)"),
                    ("Arsipkan produk (DELETE), pulihkan kembali (POST /restore), dan unduh template Excel", "Produk terarsip, berhasil dipulihkan, dan template Excel terunduh (200)"),
                ],
            },
            {
                "scenario_id": "TS.Whs.001",
                "case_id": "TC.Whs.001.002",
                "scenario": "Tambah Barang SKU duplikat & stok negatif",
                "type": "Negative",
                "title": "Warehouse mencoba menambah produk dengan SKU duplikat atau stok awal bernilai negatif",
                "pre": "Minimal 1 produk terdaftar di katalog gudang",
                "steps": [
                    ("Kirim POST /api/products dengan SKU duplikat serta percobaan kedua dengan stock=-3", "Kedua permintaan ditolak server dengan status HTTP 422"),
                ],
            },
            {
                "scenario_id": "TS.Whs.002",
                "case_id": "TC.Whs.002.001",
                "scenario": "CRUD Master Driver tanpa nomor plat",
                "type": "Positive",
                "title": "Warehouse mengelola Master Driver armada internal tanpa kolom nomor plat kendaraan",
                "pre": "User login sebagai WAREHOUSE",
                "steps": [
                    ("Tambah, ubah, dan hapus data driver via /api/drivers serta periksa halaman pengiriman", "CRUD sukses dan tidak ada kolom/label 'Nomor Plat' pada UI"),
                ],
            },
            {
                "scenario_id": "TS.Whs.002",
                "case_id": "TC.Whs.002.002",
                "scenario": "Tambah Master Driver tanpa nama",
                "type": "Negative",
                "title": "Warehouse mencoba menyimpan data driver baru dengan nama kosong",
                "pre": "User login sebagai WAREHOUSE",
                "steps": [
                    ("Kirim POST /api/drivers dengan name=''", "Server menolak input kosong dengan status HTTP 422"),
                ],
            },
            {
                "scenario_id": "TS.Whs.003",
                "case_id": "TC.Whs.003.001",
                "scenario": "Buat MR & tanpa tombol Batalkan di Warehouse",
                "type": "Positive",
                "title": "Warehouse membuat Permintaan Material (MR) dan memastikan tombol Batalkan tidak ditampilkan",
                "pre": "User login sebagai WAREHOUSE di /warehouse/fulfillment?tab=requests",
                "steps": [
                    ("Buat Material Request baru untuk produk kurang stok lalu muat ulang halaman", "MR baru tampil di daftar permintaan material"),
                    ("Periksa tombol aksi pada baris MR", "Tombol 'Batalkan' tidak muncul pada role Warehouse (count = 0)"),
                ],
            },
            {
                "scenario_id": "TS.Whs.003",
                "case_id": "TC.Whs.003.002",
                "scenario": "Buat MR dengan qty <= 0",
                "type": "Negative",
                "title": "Warehouse mencoba membuat Material Request dengan kuantitas 0",
                "pre": "User login sebagai WAREHOUSE",
                "steps": [
                    ("Kirim POST /api/warehouse/requests dengan qty=0", "Backend menolak permintaan dengan status HTTP 422"),
                ],
            },
            {
                "scenario_id": "TS.Whs.003",
                "case_id": "TC.Whs.003.003",
                "scenario": "Pengadaan Otomatis kekurangan stok order (R7)",
                "type": "Positive",
                "title": "Warehouse mengajukan pengadaan otomatis berdasarkan selisih kekurangan stok order dengan dropdown Supplier & metode Transfer (R7)",
                "pre": "Order Marketing membutuhkan 7 unit sedangkan stok gudang hanya 2 unit (kurang 5 unit)",
                "steps": [
                    ("Buka /warehouse/fulfillment?tab=fulfillment dan klik 'Ajukan Pengadaan (Otomatis)' pada kartu order", "Form pengadaan otomatis terisi qty kekurangan = 5 dan metode pembayaran 'Transfer'"),
                    ("Pilih Supplier dari dropdown lalu klik 'Simpan Pengajuan'", "Material Request tersimpan dan terhubung langsung ke nomor pesanan terkait"),
                ],
            },
            {
                "scenario_id": "TS.Whs.004",
                "case_id": "TC.Whs.004.001",
                "scenario": "Tab Penerimaan tanpa auto-refresh 10s & Cek Resi biru solid",
                "type": "Positive",
                "title": "Halaman Penerimaan PO (?tab=inbound) bebas auto-refresh 10 detik, memakai tombol Muat Ulang manual, Cek Resi biru solid, tanpa teks 'Siap diperiksa'",
                "pre": "Terdapat PO aktif yang sedang dikirim oleh Supplier",
                "steps": [
                    ("Buka /warehouse/fulfillment?tab=inbound dan klik tombol manual 'Muat Ulang'", "Tidak ada teks auto-refresh 10 detik maupun 'Siap diperiksa', tombol Muat Ulang berfungsi"),
                    ("Periksa gaya visual tombol 'Cek Resi' pada kartu PO", "Tombol Cek Resi menggunakan kelas primer biru solid (ui-btn-primary)"),
                ],
            },
            {
                "scenario_id": "TS.Whs.005",
                "case_id": "TC.Whs.005.001",
                "scenario": "Terima Barang di Cek Resi (3 kartu foto) & stok bertambah",
                "type": "Positive",
                "title": "Warehouse menerima barang PO melalui modal Cek Resi (unggah pada 3 kartu foto, hapus x, konfirmasi) dan stok + mutasi IN tercatat",
                "pre": "Status pengiriman Supplier sudah mencapai 'Menuju Alamat Gudang' (qty PO = 4)",
                "steps": [
                    ("Klik 'Cek Resi' dan verifikasi 3 slot upload foto persegi tampil", "Modal menampilkan 3 kartu 'Upload foto 1..3'"),
                    ("Unggah 2 foto PNG lalu hapus foto ke-2 dengan tombol ×", "Indikator jumlah foto berubah dari '2 / 3 foto' menjadi '1 / 3 foto'"),
                    ("Isi catatan pemeriksaan dan klik 'Terima Barang'", "Modal menutup, stok produk bertambah tepat +4 unit, dan mutasi stok masuk tercatat"),
                ],
            },
            {
                "scenario_id": "TS.Whs.005",
                "case_id": "TC.Whs.005.002",
                "scenario": "Unggah non-gambar di Cek Resi 3 foto",
                "type": "Negative",
                "title": "Warehouse memilih berkas teks (.txt) pada input bukti foto di modal Cek Resi",
                "pre": "Modal Cek Resi terbuka pada PO berstatus 'Menuju Alamat Gudang'",
                "steps": [
                    ("Pilih berkas bukan-foto.txt pada input file bukti pemeriksaan", "Validasi UI menolak dengan pesan format JPG/PNG/WebP dan hitungan tetap '0 / 3 foto'"),
                ],
            },
            {
                "scenario_id": "TS.Whs.006",
                "case_id": "TC.Whs.006.001",
                "scenario": "Gating form Terima/Tolak sebelum Menuju Alamat Gudang",
                "type": "Negative",
                "title": "Form Terima/Tolak di modal Cek Resi terkunci dan API receive ditolak saat pengiriman masih 'Dalam Perjalanan'",
                "pre": "PO masih berstatus pengiriman 'Dalam Perjalanan'",
                "steps": [
                    ("Buka modal 'Cek Resi' pada PO tersebut", "Pesan tunggu 'Menuju Alamat Gudang' tampil dan slot unggah foto terkunci"),
                    ("Kirim POST /api/purchases/{id}/receive secara langsung", "Backend menolak penerimaan prematur dengan HTTP 409/422"),
                ],
            },
            {
                "scenario_id": "TS.Whs.006",
                "case_id": "TC.Whs.006.002",
                "scenario": "Tolak Barang di Cek Resi & stok tetap utuh",
                "type": "Positive",
                "title": "Warehouse memilih Tolak Barang di modal Cek Resi beserta foto bukti kerusakan & alasan penolakan",
                "pre": "PO berstatus pengiriman 'Menuju Alamat Gudang'",
                "steps": [
                    ("Pilih radio 'Tolak Barang', unggah foto bukti, dan isi alasan penolakan", "Tombol konfirmasi Tolak Barang aktif"),
                    ("Klik 'Tolak Barang'", "PO berpindah ke status retur/penolakan dan stok fisik gudang tidak bertambah"),
                ],
            },
            {
                "scenario_id": "TS.Whs.006",
                "case_id": "TC.Whs.006.003",
                "scenario": "Tolak Barang tanpa alasan penolakan",
                "type": "Negative",
                "title": "Warehouse mengirim keputusan Tolak Barang dengan alasan penolakan kosong",
                "pre": "PO berstatus pengiriman 'Menuju Alamat Gudang'",
                "steps": [
                    ("Kirim POST /api/purchases/{id}/receive dengan rejected_qty > 0 dan alasan kosong", "Backend menolak permintaan dengan status HTTP 422"),
                ],
            },
            {
                "scenario_id": "TS.Whs.007",
                "case_id": "TC.Whs.007.001",
                "scenario": "Pengiriman Outbound (Driver terkunci SPJ) & potong stok",
                "type": "Positive",
                "title": "Warehouse mencatat keberangkatan outbound dengan Nama Pengemudi terkunci dari Surat Jalan SPJ, memotong stok, dan menandai Tiba di Lokasi",
                "pre": "Order lunas, SPJ siap dengan driver 'Hendra Wijaya', stok awal 15 unit (pesanan 3 unit)",
                "steps": [
                    ("Verifikasi stok awal 15 unit lalu buka modal 'Proses Pengiriman' di /warehouse/shipments", "Field Nama Pengemudi terisi 'Hendra Wijaya' (readonly) dan Nomor Resi = nomor order"),
                    ("Klik 'Konfirmasi Keberangkatan'", "Pengiriman tercatat dan stok fisik berkurang tepat 1× menjadi 12 unit"),
                    ("Klik 'Detail' → 'Tiba di Lokasi' serta cek /warehouse/inventory dan /warehouse/delivery-notes", "Status berubah ke 'Tiba di Lokasi' dan riwayat mutasi serta surat jalan tampil akurat"),
                ],
            },
            {
                "scenario_id": "TS.Whs.007",
                "case_id": "TC.Whs.007.002",
                "scenario": "Cegah kirim outbound sebelum lunas & SPJ siap",
                "type": "Negative",
                "title": "Warehouse mencoba memberangkatkan pengiriman untuk order yang belum lunas / belum siap SPJ",
                "pre": "Order baru disubmit Marketing (belum lunas & belum memiliki SpjReadyBundle)",
                "steps": [
                    ("Kirim POST /api/warehouse/orders/{order}/ship", "Backend menolak keberangkatan dengan status HTTP 400/409/422"),
                ],
            },
        ],
    },
    {
        "name": "07_Finance",
        "spec_file": "07-finance.spec.js",
        "page": "Modul Finance — Supplier (R10), PO Transfer Midtrans (R8), Pembayaran, Invoice & Laporan (/finance/*)",
        "technique": "Black-Box Testing (Equivalence Partitioning, Boundary Value & Financial Calculation)",
        "cases": [
            {
                "scenario_id": "TS.Fin.001",
                "case_id": "TC.Fin.001.001",
                "scenario": "CRUD Master Supplier & kepatuhan R10 (0 wa.me)",
                "type": "Positive",
                "title": "Finance melakukan CRUD Master Data Supplier lengkap dengan rekening bank dan halaman bebas tautan WhatsApp (R10)",
                "pre": "User login sebagai FINANCE di /finance/suppliers",
                "steps": [
                    ("Tambah supplier baru, perbarui nama & telepon, lalu cari pada tabel /finance/suppliers", "Data supplier tampil akurat dan tidak ada tautan wa.me pada halaman Finance (R10)"),
                    ("Hapus supplier uji melalui DELETE /api/suppliers/{id}", "Supplier uji berhasil dihapus (200 OK)"),
                ],
            },
            {
                "scenario_id": "TS.Fin.001",
                "case_id": "TC.Fin.001.002",
                "scenario": "Tambah Supplier field wajib kosong / email salah",
                "type": "Negative",
                "title": "Finance mencoba menyimpan Master Supplier dengan nama kosong dan format email tidak valid",
                "pre": "User login sebagai FINANCE",
                "steps": [
                    ("Kirim POST /api/suppliers dengan name='' dan email='email-salah'", "Server menolak penyimpanan dengan status HTTP 422"),
                ],
            },
            {
                "scenario_id": "TS.Fin.002",
                "case_id": "TC.Fin.002.001",
                "scenario": "Buat PO Transfer (Midtrans VA/QRIS) & Diskon Rp (R8)",
                "type": "Positive",
                "title": "Form Tambah PO mengunci Metode Pembayaran ke 'Transfer (Midtrans VA / QRIS)' (readonly) dan memotong Diskon Pembelian Rp 250.000",
                "pre": "Material Request senilai 2×Rp 1.000.000 dan supplier aktif tersedia",
                "steps": [
                    ("Buka /finance/purchases/create?requestCode=<MR> dan periksa field Metode Pembayaran", "Input #purchase-method bernilai 'Transfer (Midtrans VA / QRIS)' dengan atribut readonly"),
                    ("Pilih supplier, isi Diskon Pembelian = 250000, lalu klik 'Simpan Pembelian'", "Grand Total otomatis Rp 1.750.000 dan PO tersimpan dengan payment_method='Transfer'"),
                ],
            },
            {
                "scenario_id": "TS.Fin.002",
                "case_id": "TC.Fin.002.002",
                "scenario": "Buat PO diskon negatif / melebihi subtotal",
                "type": "Negative",
                "title": "Finance mencoba membuat PO dengan nominal diskon melebihi subtotal atau bernilai negatif",
                "pre": "Material Request dan supplier aktif tersedia",
                "steps": [
                    ("Kirim POST /api/purchases dengan discount=900000 (subtotal 500000) serta discount=-50000", "Kedua permintaan ditolak server dengan status HTTP 422"),
                ],
            },
            {
                "scenario_id": "TS.Fin.003",
                "case_id": "TC.Fin.003.001",
                "scenario": "Pembayaran PO via VA Midtrans & unggah bukti",
                "type": "Positive",
                "title": "Finance membuka modal Cek Invoice PO, menerbitkan Nomor VA Midtrans, dan mengunggah bukti pembayaran ke Supplier",
                "pre": "Supplier telah mengonfirmasi PO dan mengirimkan Invoice Supplier ke Finance",
                "steps": [
                    ("Klik 'Cek Invoice' pada kartu PO → klik 'Bayar' → klik 'Buat Nomor VA'", "Nomor Virtual Account Midtrans PO (112233445566) berhasil diterbitkan"),
                    ("Unggah gambar bukti pembayaran PNG lalu klik 'Kirim Bukti Pembayaran'", "Bukti tersimpan dan status menampilkan 'Menunggu pemeriksaan Supplier'"),
                ],
            },
            {
                "scenario_id": "TS.Fin.003",
                "case_id": "TC.Fin.003.002",
                "scenario": "Unggah bukti pembayaran PO format invalid",
                "type": "Negative",
                "title": "Finance mencoba mengunggah berkas teks (.txt) sebagai bukti pembayaran PO Supplier",
                "pre": "PO sudah memiliki Invoice Supplier aktif",
                "steps": [
                    ("Unggah berkas invalid.txt ke POST /api/purchases/{po}/payments/proof", "Backend menolak berkas tidak didukung dengan status HTTP 422"),
                ],
            },
            {
                "scenario_id": "TS.Fin.004",
                "case_id": "TC.Fin.004.001",
                "scenario": "Terbit Invoice Customer, Unduh PDF & Kirim Email",
                "type": "Positive",
                "title": "Finance menerbitkan Invoice Customer, mengunduh PDF resmi, dan mengirim email invoice ke mailbox uji",
                "pre": "Order sudah berstatus Siap Invoice",
                "steps": [
                    ("Terbitkan invoice via POST /api/orders/{order}/invoice lalu unduh PDF", "Invoice terbit (200) dan berkas PDF berhasil diunduh (200)"),
                    ("Kirim email invoice via POST /api/orders/{order}/invoice/delivery", "Pengiriman email berhasil (200) dan masuk ke mailbox penerima uji"),
                ],
            },
            {
                "scenario_id": "TS.Fin.005",
                "case_id": "TC.Fin.005.001",
                "scenario": "Verifikasi bukti bayar Customer (Tolak & Lunas)",
                "type": "Positive",
                "title": "Finance menolak bukti transfer tanpa alasan (422), menolak dengan alasan valid, lalu menyetujui bukti perbaikan hingga Lunas",
                "pre": "Customer sudah membuat VA Midtrans dan mengunggah bukti transfer di portal publik",
                "steps": [
                    ("Kirim penolakan bukti dengan alasan kosong lalu ulangi dengan alasan valid", "Alasan kosong ditolak (422); alasan valid berhasil menolak bukti (200)"),
                    ("Customer mengunggah bukti perbaikan lalu Finance menjalankan manual-settlement", "Status pembayaran order berubah menjadi Lunas (200 OK)"),
                ],
            },
            {
                "scenario_id": "TS.Fin.006",
                "case_id": "TC.Fin.006.001",
                "scenario": "Dashboard & Laporan Keuangan Finance",
                "type": "Positive",
                "title": "Finance membuka Dashboard dan Laporan Keuangan untuk memeriksa pemasukan, pengeluaran PO, dan piutang",
                "pre": "User login sebagai FINANCE",
                "steps": [
                    ("Buka /finance/dashboard dan /finance/reports", "Kedua halaman merender KPI pemasukan, pengeluaran, dan piutang bersih tanpa pageerror"),
                ],
            },
        ],
    },
    {
        "name": "08_Portal_Supplier",
        "spec_file": "08-supplier-portal.spec.js",
        "page": "Modul Portal Supplier — Isolasi PO, Pengiriman & Invoice Paralel (R1), serta Retur Kirim Ulang (/supplier/portal)",
        "technique": "Black-Box Testing (Security Isolation, Workflow & End-to-End Return Cycle)",
        "cases": [
            {
                "scenario_id": "TS.Sup.001",
                "case_id": "TC.Sup.001.001",
                "scenario": "Isolasi data PO antar Supplier",
                "type": "Positive",
                "title": "Supplier A login ke Portal Supplier hanya melihat PO miliknya sendiri dan tidak dapat melihat PO Supplier B",
                "pre": "Terdapat 2 akun Supplier berbeda dengan masing-masing 1 PO aktif",
                "steps": [
                    ("Login sebagai Supplier A dan buka /supplier/portal", "Kartu PO milik Supplier A tampil, sedangkan PO milik Supplier B sama sekali tidak tampil (count = 0)"),
                ],
            },
            {
                "scenario_id": "TS.Sup.002",
                "case_id": "TC.Sup.002.001",
                "scenario": "Konfirmasi PO, Kirim Invoice & Verifikasi Lunas",
                "type": "Positive",
                "title": "Supplier mengonfirmasi PO, mengirim Invoice ke Finance, memeriksa bukti pembayaran Finance, dan mengonfirmasi Lunas",
                "pre": "PO baru masuk ke Portal Supplier",
                "steps": [
                    ("Klik 'Konfirmasi PO' lalu klik 'Kirim Invoice ke Finance' dan isi nomor invoice", "Status tagihan berubah menjadi 'Invoice terkirim'"),
                    ("Setelah Finance membuat VA & unggah bukti bayar, buka 'Cek Invoice' → 'Tandai lunas' → 'Konfirmasi lunas'", "Status pembayaran PO berubah menjadi 'Lunas'"),
                ],
            },
            {
                "scenario_id": "TS.Sup.002",
                "case_id": "TC.Sup.002.002",
                "scenario": "Tolak bukti bayar Finance tanpa alasan",
                "type": "Negative",
                "title": "Supplier mencoba menolak bukti pembayaran Finance tanpa mengisi alasan penolakan",
                "pre": "Finance sudah mengunggah bukti pembayaran pada PO Supplier",
                "steps": [
                    ("Kirim POST /api/purchases/{po}/payments/proofs/{proof}/reject dengan reason kosong", "Backend menolak permintaan dengan status HTTP 422"),
                ],
            },
            {
                "scenario_id": "TS.Sup.002",
                "case_id": "TC.Sup.002.003",
                "scenario": "Kirim Barang & Invoice secara paralel/bersamaan (R1)",
                "type": "Positive",
                "title": "Supplier mengirim barang ke Warehouse sekaligus mengirim Invoice ke Finance secara bersamaan dalam satu aksi (R1)",
                "pre": "PO sudah dikonfirmasi oleh Supplier",
                "steps": [
                    ("Klik 'Kirim Barang', pastikan opsi kirim invoice bersamaan aktif, lalu klik 'Kirim Barang & Invoice Sekarang'", "Pengiriman barang tercatat sekaligus status tagihan berubah menjadi 'Invoice terkirim' (R1)"),
                ],
            },
            {
                "scenario_id": "TS.Sup.003",
                "case_id": "TC.Sup.003.001",
                "scenario": "Progres pengiriman hingga Menuju Alamat Gudang",
                "type": "Positive",
                "title": "Supplier mencatat pengiriman (kurir & resi) lalu memperbarui progres hingga 'Menuju Alamat Gudang' dan memeriksa arsip",
                "pre": "PO sudah dikonfirmasi oleh Supplier",
                "steps": [
                    ("Kirim aksi dispatch ('Dalam Perjalanan') lalu aksi tracking ke 'Menuju Alamat Gudang'", "Kedua pembaruan progres berhasil disimpan (200 OK)"),
                    ("Buka /supplier/portal?tab=shipments", "Nomor resi pengiriman tampil pada Arsip Pengiriman & Surat Jalan Supplier"),
                ],
            },
            {
                "scenario_id": "TS.Sup.003",
                "case_id": "TC.Sup.003.002",
                "scenario": "Aksi progres pengiriman tidak dikenal",
                "type": "Negative",
                "title": "Supplier mengirim payload aksi progres pengiriman yang tidak valid",
                "pre": "PO aktif milik Supplier",
                "steps": [
                    ("Kirim POST /api/purchases/{code}/supplier-progress dengan action='invalid_action_xyz'", "Backend menolak aksi tidak valid dengan status HTTP 422"),
                ],
            },
            {
                "scenario_id": "TS.Sup.004",
                "case_id": "TC.Sup.004.001",
                "scenario": "Retur Kirim Ulang Langsung (tanpa tunggu Finance) & Ronde 2",
                "type": "Positive",
                "title": "Setelah QC Warehouse menolak barang, Supplier langsung mengklik Kirim Ulang tanpa menunggu Finance hingga Ronde 2 diterima Gudang",
                "pre": "Pengiriman Ronde 1 sudah mencapai 'Menuju Alamat Gudang' lalu ditolak QC Warehouse",
                "steps": [
                    ("Warehouse menolak barang Ronde 1 di Cek Resi dengan foto bukti & alasan", "Penolakan tersimpan (200 OK) dan stok gudang tetap tidak bertambah"),
                    ("Supplier reload Portal Supplier dan langsung mengirim aksi 'Kirim Ulang' (replacement) tanpa tindak lanjut Finance", "Tombol 'Kirim Ulang' langsung aktif dan pengiriman pengganti berhasil tercatat (200 OK)"),
                    ("Verifikasi Warehouse terkunci sebelum Ronde 2 mencapai 'Menuju Alamat Gudang', lalu Supplier update ke 'Menuju Alamat Gudang'", "Penerimaan prematur ditolak (409/422), lalu pembaruan status Ronde 2 sukses (200 OK)"),
                    ("Warehouse buka Cek Resi Ronde 2, unggah foto bukti, dan klik 'Terima Barang'", "PO selesai diterima lengkap dan stok gudang bertambah tepat sesuai qty PO (+3)"),
                ],
            },
            {
                "scenario_id": "TS.Sup.004",
                "case_id": "TC.Sup.004.002",
                "scenario": "Kirim Ulang tanpa nama kurir / nomor resi",
                "type": "Negative",
                "title": "Supplier mencoba mengirim barang pengganti (replacement) tanpa mengisi kurir dan nomor resi",
                "pre": "PO sudah ditolak QC Warehouse pada Ronde 1",
                "steps": [
                    ("Kirim POST supplier-progress action='replacement' dengan courier='' dan tracking_number=''", "Backend menolak permintaan dengan status HTTP 422"),
                ],
            },
        ],
    },
]


def parse_playwright_results(json_path: Path) -> dict[str, str]:
    raw = json.loads(json_path.read_text(encoding="utf-8"))
    results: dict[str, str] = {}

    def walk_suite(suite: dict[str, Any]) -> None:
        for spec in suite.get("specs", []):
            title = str(spec.get("title") or "")
            m = CASE_ID_RE.search(title)
            if not m:
                continue
            cid = m.group(1)
            tests = spec.get("tests") or []
            passed = bool(spec.get("ok")) and len(tests) > 0
            for t in tests:
                t_results = t.get("results") or []
                if not t_results or any(r.get("status") != "passed" for r in t_results):
                    passed = False
            prev = results.get(cid)
            status_str = "Pass" if passed else "Fail"
            if prev == "Fail":
                results[cid] = "Fail"
            else:
                results[cid] = status_str
        for child in suite.get("suites", []):
            walk_suite(child)

    for root_suite in raw.get("suites", []):
        walk_suite(root_suite)

    return results


def build_workbook(results: dict[str, str], execution_date: str, strict: bool = True) -> openpyxl.Workbook:
    expected_ids = [c["case_id"] for s in SHEETS_SPEC for c in s["cases"]]
    missing = [cid for cid in expected_ids if cid not in results]
    if strict and missing:
        raise RuntimeError(f"Playwright JSON is missing {len(missing)} expected Case IDs: {missing}")

    wb = openpyxl.Workbook()
    ws_sum = wb.active
    ws_sum.title = "00_Ringkasan"

    thin_side = Side(border_style="thin", color="BFBFBF")
    dark_side = Side(border_style="thin", color="000000")
    grid_border = Border(left=dark_side, right=dark_side, top=dark_side, bottom=dark_side)
    sum_border = Border(left=thin_side, right=thin_side, top=thin_side, bottom=thin_side)

    fill_top_bar = PatternFill("solid", fgColor="D9D9D9")
    fill_navy = PatternFill("solid", fgColor="1E3A5F")
    fill_meta_yellow = PatternFill("solid", fgColor="FFC000")
    fill_orange = PatternFill("solid", fgColor="F89C1B")
    fill_purple = PatternFill("solid", fgColor="77287D")
    fill_pass = PatternFill("solid", fgColor="E2EFDA")
    fill_fail = PatternFill("solid", fgColor="FCE4D6")
    fill_total = PatternFill("solid", fgColor="EDEDED")

    font_meta = Font(name="Arial", size=14, bold=True, color="000000")
    font_banner = Font(name="Arial", size=16, bold=True, color="FFFFFF")
    font_tbl_hdr = Font(name="Arial", size=11, bold=True, color="FFFFFF")
    font_cell = Font(name="Arial", size=10, bold=False, color="000000")
    font_cell_bold = Font(name="Arial", size=10, bold=True, color="000000")
    font_pass = Font(name="Arial", size=10, bold=True, color="1E6B34")
    font_fail = Font(name="Arial", size=10, bold=True, color="9C1C1C")

    align_center = Alignment(horizontal="center", vertical="center", wrap_text=True)
    align_left = Alignment(horizontal="left", vertical="center", wrap_text=True)

    sheet_last_rows: dict[str, int] = {}

    for sheet_def in SHEETS_SPEC:
        ws = wb.create_sheet(title=sheet_def["name"])
        ws.views.sheetView[0].showGridLines = True
        ws.freeze_panes = "A9"

        for col_letter, width in COLUMN_WIDTHS.items():
            ws.column_dimensions[col_letter].width = width

        ws.merge_cells("A1:J1")
        ws["A1"].fill = fill_top_bar
        ws.row_dimensions[1].height = 12
        ws.row_dimensions[2].height = 10

        meta_rows = [
            (3, "Website : http://localhost:5174 (CAPS — CV Alpharo Artha Jaya)"),
            (4, f"Page : {sheet_def['page']}"),
            (5, f"Teknik Testing : {sheet_def['technique']}"),
        ]
        for r_idx, text in meta_rows:
            ws.merge_cells(start_row=r_idx, start_column=1, end_row=r_idx, end_column=5)
            ws.row_dimensions[r_idx].height = 24
            for c_idx in range(1, 6):
                cell = ws.cell(r_idx, c_idx)
                cell.fill = fill_meta_yellow
                cell.border = grid_border
            ws.cell(r_idx, 1, text).font = font_meta
            ws.cell(r_idx, 1).alignment = align_left

        ws.merge_cells("A6:J7")
        ws.row_dimensions[6].height = 20
        ws.row_dimensions[7].height = 20
        for r_idx in (6, 7):
            for c_idx in range(1, 11):
                c = ws.cell(r_idx, c_idx)
                c.fill = fill_orange
                c.border = grid_border
        ws["A6"] = "Format Test Case"
        ws["A6"].font = font_banner
        ws["A6"].alignment = align_center

        ws.row_dimensions[8].height = 28
        for c_idx, h_text in enumerate(HEADERS, start=1):
            c = ws.cell(8, c_idx, h_text)
            c.fill = fill_purple
            c.font = font_tbl_hdr
            c.alignment = align_center
            c.border = grid_border

        cur_row = 9
        for case in sheet_def["cases"]:
            cid = case["case_id"]
            status_val = results.get(cid, "Not Run")
            for step_idx, (step_desc, exp_res) in enumerate(case["steps"], start=1):
                if step_idx == 1:
                    row_vals = [
                        case["scenario_id"],
                        cid,
                        case["scenario"],
                        case["type"],
                        case["title"],
                        case["pre"],
                        step_idx,
                        step_desc,
                        exp_res,
                        status_val,
                    ]
                else:
                    row_vals = ["", "", "", "", "", "", step_idx, step_desc, exp_res, status_val]

                max_len = max(len(str(v)) for v in row_vals)
                ws.row_dimensions[cur_row].height = max(30, min(90, 18 * ((max_len // 34) + 1)))

                for c_idx, val in enumerate(row_vals, start=1):
                    cell = ws.cell(cur_row, c_idx, val)
                    cell.border = grid_border
                    if c_idx in (3, 5, 6, 8, 9):
                        cell.alignment = align_left
                    else:
                        cell.alignment = align_center

                    if c_idx == 10:
                        if val == "Pass":
                            cell.fill = fill_pass
                            cell.font = font_pass
                        elif val == "Fail":
                            cell.fill = fill_fail
                            cell.font = font_fail
                        else:
                            cell.font = font_cell_bold
                    else:
                        cell.font = font_cell

                cur_row += 1

        sheet_last_rows[sheet_def["name"]] = cur_row - 1

    # Populate 00_Ringkasan with dynamic Excel-2007 formulas
    sum_widths = {"A": 8, "B": 28, "C": 18, "D": 14, "E": 14, "F": 14, "G": 14, "H": 16}
    for col_letter, width in sum_widths.items():
        ws_sum.column_dimensions[col_letter].width = width

    ws_sum.merge_cells("A1:H1")
    ws_sum["A1"].fill = fill_top_bar
    ws_sum.row_dimensions[1].height = 12

    ws_sum.merge_cells("A2:H3")
    ws_sum.row_dimensions[2].height = 22
    ws_sum.row_dimensions[3].height = 22
    for r_idx in (2, 3):
        for c_idx in range(1, 9):
            ws_sum.cell(r_idx, c_idx).fill = fill_navy
    ws_sum["A2"] = "RINGKASAN HASIL PENGUJIAN OTOMATIS BLACK-BOX (PLAYWRIGHT) — WEBSITE CAPS"
    ws_sum["A2"].font = font_banner
    ws_sum["A2"].alignment = align_center

    ws_sum.merge_cells("A4:H4")
    ws_sum.row_dimensions[4].height = 24
    ws_sum["A4"] = (
        f"CV Alpharo Artha Jaya · Lingkungan Terisolasi http://localhost:5174 "
        f"(SQLite + Mock Midtrans + Local SMTP) · Tanggal Eksekusi: {execution_date}"
    )
    ws_sum["A4"].font = Font(name="Arial", size=10, italic=True, color="1E3A5F")
    ws_sum["A4"].alignment = align_center

    sum_headers = ["No", "Nama Sheet / Modul", "Total Test Case", "Positive", "Negative", "Pass", "Fail", "Pass Rate"]
    ws_sum.row_dimensions[6].height = 26
    for c_idx, h_text in enumerate(sum_headers, start=1):
        c = ws_sum.cell(6, c_idx, h_text)
        c.fill = fill_purple
        c.font = font_tbl_hdr
        c.alignment = align_center
        c.border = sum_border

    for idx, sheet_def in enumerate(SHEETS_SPEC, start=1):
        r = 6 + idx
        sn = sheet_def["name"]
        last_r = sheet_last_rows[sn]
        ws_sum.row_dimensions[r].height = 24

        ws_sum.cell(r, 1, idx).alignment = align_center
        ws_sum.cell(r, 2, sn).alignment = align_left
        ws_sum.cell(r, 3, f"=COUNTA('{sn}'!B9:B{last_r})").alignment = align_center
        ws_sum.cell(r, 4, f"=COUNTIFS('{sn}'!B9:B{last_r},\"<>\",'{sn}'!D9:D{last_r},\"Positive\")").alignment = align_center
        ws_sum.cell(r, 5, f"=COUNTIFS('{sn}'!B9:B{last_r},\"<>\",'{sn}'!D9:D{last_r},\"Negative\")").alignment = align_center
        ws_sum.cell(r, 6, f"=COUNTIFS('{sn}'!B9:B{last_r},\"<>\",'{sn}'!J9:J{last_r},\"Pass\")").alignment = align_center
        ws_sum.cell(r, 7, f"=COUNTIFS('{sn}'!B9:B{last_r},\"<>\",'{sn}'!J9:J{last_r},\"Fail\")").alignment = align_center
        rate_cell = ws_sum.cell(r, 8, f"=IFERROR(F{r}/C{r},0)")
        rate_cell.alignment = align_center
        rate_cell.number_format = "0.0%"

        for c_idx in range(1, 9):
            c = ws_sum.cell(r, c_idx)
            c.border = sum_border
            c.font = font_cell
            if c_idx == 6:
                c.fill = fill_pass
                c.font = font_pass
            elif c_idx == 7:
                c.fill = fill_fail
                c.font = font_fail

    tot_r = 6 + len(SHEETS_SPEC) + 1
    first_r = 7
    last_mod_r = tot_r - 1
    ws_sum.row_dimensions[tot_r].height = 26
    ws_sum.cell(tot_r, 1, "")
    ws_sum.cell(tot_r, 2, "TOTAL KESELURUHAN").alignment = align_center
    ws_sum.cell(tot_r, 3, f"=SUM(C{first_r}:C{last_mod_r})").alignment = align_center
    ws_sum.cell(tot_r, 4, f"=SUM(D{first_r}:D{last_mod_r})").alignment = align_center
    ws_sum.cell(tot_r, 5, f"=SUM(E{first_r}:E{last_mod_r})").alignment = align_center
    ws_sum.cell(tot_r, 6, f"=SUM(F{first_r}:F{last_mod_r})").alignment = align_center
    ws_sum.cell(tot_r, 7, f"=SUM(G{first_r}:G{last_mod_r})").alignment = align_center
    tot_rate = ws_sum.cell(tot_r, 8, f"=IFERROR(F{tot_r}/C{tot_r},0)")
    tot_rate.alignment = align_center
    tot_rate.number_format = "0.0%"

    for c_idx in range(1, 9):
        c = ws_sum.cell(tot_r, c_idx)
        c.fill = fill_total
        c.font = font_cell_bold
        c.border = grid_border

    return wb


def main() -> int:
    repo_root = Path(__file__).resolve().parent.parent
    parser = argparse.ArgumentParser(description="Generate CAPS_Test_Cases.xlsx from Playwright JSON output.")
    parser.add_argument(
        "--results",
        type=Path,
        default=repo_root / "docs" / "testing" / "playwright-results.json",
        help="Path to Playwright JSON reporter output.",
    )
    parser.add_argument(
        "--output",
        type=Path,
        default=repo_root / "docs" / "testing" / "CAPS_Test_Cases.xlsx",
        help="Output .xlsx workbook path.",
    )
    parser.add_argument(
        "--date",
        default=dt.date.today().strftime("%d %B %Y"),
        help="Execution date label shown on 00_Ringkasan.",
    )
    parser.add_argument(
        "--allow-partial",
        action="store_true",
        help="Allow generating workbook even when some Case IDs are missing from Playwright JSON.",
    )
    args = parser.parse_args()

    if not args.results.is_file():
        print(f"ERROR: Playwright JSON results file not found: {args.results}", file=sys.stderr)
        return 1

    results = parse_playwright_results(args.results)
    wb = build_workbook(results, execution_date=args.date, strict=not args.allow_partial)
    args.output.parent.mkdir(parents=True, exist_ok=True)
    wb.save(args.output)

    expected_ids = [c["case_id"] for s in SHEETS_SPEC for c in s["cases"]]
    passed = sum(1 for cid in expected_ids if results.get(cid) == "Pass")
    failed = sum(1 for cid in expected_ids if results.get(cid) == "Fail")
    print(f"Generated {args.output} ({len(expected_ids)} cases: {passed} Pass, {failed} Fail)")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
