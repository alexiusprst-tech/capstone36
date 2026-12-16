import { test, expect } from '@playwright/test';
import { signIn } from './helpers/session';

test('Administration Dashboard displays unified SPJ readiness table and KPIs without duplicate panels or account counts', async ({ page }) => {
  await signIn(page, 'ADMINISTRASI');

  const makeDocs = ({ issued = 0, photoDone = false } = {}) => Array.from({ length: 15 }, (_, idx) => ({
    doc_key: idx === 14 ? 'bukti_foto' : `doc_${idx + 1}`,
    doc_order: idx + 1,
    doc_name: idx === 14 ? 'Lampiran Dokumentasi Pekerjaan' : `Dokumen ${idx + 1}`,
    status: idx < issued ? 'FINAL' : 'DRAFT',
    file_path: idx < issued ? `doc_${idx + 1}.docx` : null,
    is_data_complete: idx === 14 ? photoDone : true,
  }));

  await page.route('**/api/spj/projects', async (route) => {
    await route.fulfill({
      json: {
        success: true,
        data: [
          {
            project_id: 'PR2026001',
            project_name: 'Pengadaan Komputer Lab',
            customer_name: 'SMA Negeri 71 Jakarta',
            funding_source: 'BOP',
            fiscal_year: '2026',
            project_value: 25000000,
            documents: makeDocs({ issued: 14, photoDone: false }),
          },
          {
            project_id: 'PR2026002',
            project_name: 'Sarana Adiwiyata',
            customer_name: 'SMA Negeri 76 Jakarta',
            funding_source: 'BOS',
            fiscal_year: '2026',
            project_value: 15000000,
            documents: makeDocs({ issued: 15, photoDone: true }),
          },
        ],
      },
    });
  });

  await page.goto('/administration/dashboard');

  await expect(page.getByRole('heading', { name: 'Dashboard Administrasi', exact: true })).toBeVisible();
  await expect(page.getByText('Rp 40.000.000').or(page.getByText('40.000.000'))).toBeVisible();

  // Verify old duplicated panels and excluded account summary are completely absent
  await expect(page.getByRole('heading', { name: 'Dokumen yang Belum Terbit' })).toHaveCount(0);
  await expect(page.getByRole('heading', { name: 'Dokumen Terbit Terakhir Diperbarui' })).toHaveCount(0);
  await expect(page.getByRole('heading', { name: 'Progres Penerbitan Dokumen' })).toHaveCount(0);
  await expect(page.getByText(/Total Akun|Ringkasan Akun/i)).toHaveCount(0);

  // Verify unified table and filter tabs
  const tableSection = page.getByRole('region', { name: 'Daftar Proyek dan Kelengkapan SPJ', exact: true });
  await expect(tableSection.getByText('PR2026001')).toBeVisible();
  await expect(tableSection.getByText('Kurang Bukti Foto')).toBeVisible();
  await expect(tableSection.getByText('Lengkap (15/15)')).toBeVisible();

  await tableSection.getByRole('button', { name: /Lengkap 15\/15/ }).click();
  await expect(tableSection.getByText('PR2026002')).toBeVisible();
  await expect(tableSection.getByText('PR2026001')).toHaveCount(0);

  await expect(page.getByRole('region', { name: 'Log Aktivitas', exact: true })).toBeVisible();
});
