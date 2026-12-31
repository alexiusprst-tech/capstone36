# CAPS ERP — CV Alpharo Artha Jaya

Sistem Informasi Enterprise Resource Planning (ERP) Pengadaan Barang & Jasa Sekolah (RKAS/BOS) untuk **CV Alpharo Artha Jaya**.

## Arsitektur Deploy (Konsisten)
- **Frontend (Edge Proxy):** **Vercel** ([vercel.json](vercel.json)) — meneruskan seluruh rute Inertia.js & API ke backend Fly.io tanpa mengubah arsitektur monolit Vue 3 + Inertia.js v2.
- **Backend (App Server):** **Fly.io** ([fly.toml](fly.toml) & [Dockerfile](Dockerfile)) — region `sin` (Singapore), `php:8.3-apache` non-root `UID 1000`, port `8080`, asset Vite ter-build di dalam image.
- **Database & Object Storage:** **Supabase** — PostgreSQL 17.12 (`ap-southeast-1`, Session Pooler port `5432`) + S3 private bucket `caps-private` (`OperationalStorage`).

## Stack Teknologi
- **Backend:** Laravel 13 (PHP 8.3), Sanctum & Session RBAC (7 Peran), Dompdf & FPDI (SPJ 14 Dokumen).
- **Frontend:** Vue 3 (`<script setup>` ESM), Inertia.js v2, Tailwind CSS v4, Vite 6.
- **Container Runtime:** Docker Multi-Stage (`node:20-alpine` -> `php:8.3-apache`, non-root `UID 1000`, Port `8080`).

## Catatan Menjalankan Lokal
```powershell
Set-Location backend
php artisan serve --host=127.0.0.1 --port=8000
```
Atau ekspos demo sementara tanpa kartu kredit menggunakan Cloudflare Tunnel:
```powershell
cloudflared tunnel --url http://127.0.0.1:8000
```
