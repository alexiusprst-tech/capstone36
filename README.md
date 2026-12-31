---
title: CAPS ERP - CV Alpharo Artha Jaya
emoji: 🏢
colorFrom: blue
colorTo: indigo
sdk: docker
app_port: 7860
---

# CAPS ERP — CV Alpharo Artha Jaya

Sistem Informasi Enterprise Resource Planning (ERP) Pengadaan Barang & Jasa Sekolah (RKAS/BOS) untuk **CV Alpharo Artha Jaya**.

## Arsitektur & Teknologi
- **Backend:** Laravel 13 (PHP 8.3), Sanctum & Session RBAC (7 Peran), Dompdf & FPDI (SPJ 14 Dokumen).
- **Frontend:** Vue 3 (`<script setup>` ESM), Inertia.js v2, Tailwind CSS v4, Vite 6.
- **Database & Storage:** Supabase PostgreSQL 17 + Supabase Storage S3 (`OperationalStorage`).
- **Container Runtime:** Docker Multi-Stage (`node:20-alpine` -> `php:8.3-apache`, non-root `UID 1000`, Port `7860`).

## Akses Langsung (Direct URL)
Gunakan **Direct URL** (`https://<username>-<space-name>.hf.space/portal`) agar aplikasi berjalan penuh di top-level browser (tanpa pembatasan cookie iframe).
