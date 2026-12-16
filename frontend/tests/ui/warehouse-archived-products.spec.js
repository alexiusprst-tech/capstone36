import fs from 'node:fs';
import { test, expect } from '@playwright/test';
import * as XLSX from 'xlsx';
import { signIn } from './helpers/session';

async function api(page, method, path, data) {
  return page.evaluate(
    async ({ method, path, data }) => {
      const token = document.cookie
        .split('; ')
        .find(c => c.startsWith('XSRF-TOKEN='))
        ?.slice(11);
      const response = await fetch('/api' + path, {
        method,
        credentials: 'same-origin',
        headers: {
          Accept: 'application/json',
          'Content-Type': 'application/json',
          ...(token ? { 'X-XSRF-TOKEN': decodeURIComponent(token) } : {}),
        },
        ...(data === undefined ? {} : { body: JSON.stringify(data) }),
      });
      return { status: response.status, body: await response.json() };
    },
    { method, path, data },
  );
}

test('Warehouse Excel icons are green, archived products can be viewed and restored, and Excel export excludes archived items', async ({
  page,
}, info) => {
  test.setTimeout(90000);
  const errors = [];
  page.on('pageerror', err => errors.push(err.message));

  const suffix = info.project.name.toUpperCase();
  const activeSku = `WH-ACT-${suffix}`;
  const archivedSku = `WH-ARC-${suffix}`;

  await signIn(page, 'WAREHOUSE');
  await page.goto('/warehouse/products');

  // Create two distinct products for this worker.
  const activeCreate = await api(page, 'POST', '/products', {
    sku: activeSku,
    name: `Barang Aktif Ekspor ${suffix}`,
    category: 'QA Gudang',
    unit: 'PCS',
    stock: 15,
    sell_price: 120000,
  });
  expect(activeCreate.status).toBe(201);

  const archiveCreate = await api(page, 'POST', '/products', {
    sku: archivedSku,
    name: `Barang Arsip Gudang ${suffix}`,
    category: 'QA Gudang',
    unit: 'PCS',
    stock: 8,
    sell_price: 95000,
  });
  expect(archiveCreate.status).toBe(201);

  await page.reload();

  // 1. Verify Import Excel & Export Excel icons use green color (text-green-600), not blue.
  const importBtnIcon = page.getByRole('button', { name: 'Import Excel', exact: true }).locator('svg').first();
  const exportBtn = page.getByRole('button', { name: 'Excel', exact: true });
  const exportBtnIcon = exportBtn.locator('svg').first();

  await expect(importBtnIcon).toHaveClass(/text-green-600/);
  await expect(exportBtnIcon).toHaveClass(/text-green-600/);

  // 2. Archive the second product from the UI.
  await page.getByPlaceholder('Cari ID / nama / satuan / kategori').fill(archivedSku);
  await page.getByRole('button', { name: 'Cari', exact: true }).click();

  const targetRow = page.getByRole('row').filter({ hasText: archivedSku });
  await expect(targetRow).toBeVisible();
  await targetRow.getByRole('button', { name: `Arsipkan barang Barang Arsip Gudang ${suffix}`, exact: true }).click();

  const confirmDialog = page.getByRole('dialog', { name: 'Konfirmasi Arsipkan Barang', exact: true });
  await confirmDialog.getByRole('button', { name: 'Arsipkan Barang', exact: true }).click();

  await expect(page.getByRole('row').filter({ hasText: archivedSku })).toHaveCount(0);

  // Clear search so both worker items match category/prefix if active.
  await page.getByRole('button', { name: 'Reset', exact: true }).click();
  await page.getByPlaceholder('Cari ID / nama / satuan / kategori').fill(`WH-`);
  await page.getByRole('button', { name: 'Cari', exact: true }).click();

  // 3. Export Excel from active view -> must include activeSku and MUST NOT include archivedSku!
  const firstDownloadPromise = page.waitForEvent('download');
  await exportBtn.click();
  const firstDownload = await firstDownloadPromise;
  const firstWb = XLSX.read(fs.readFileSync(await firstDownload.path()), { type: 'buffer' });
  const firstRows = XLSX.utils.sheet_to_json(firstWb.Sheets['Data Barang']);
  const firstExportedSkus = firstRows.map(r => r['ID Barang']);
  expect(firstExportedSkus).toContain(activeSku);
  expect(firstExportedSkus).not.toContain(archivedSku);

  // 4. Switch to "Barang Diarsipkan" view -> see archivedSku with status "Diarsipkan" and "Pulihkan" action.
  const archiveToggleBtn = page.getByRole('button', { name: /Barang Diarsipkan/ });
  await archiveToggleBtn.click();
  await expect(page.getByText('Daftar Barang Diarsipkan', { exact: true })).toBeVisible();

  await page.getByPlaceholder('Cari ID / nama / satuan / kategori').fill(suffix);
  await page.getByRole('button', { name: 'Cari', exact: true }).click();

  const archivedRow = page.getByRole('row').filter({ hasText: archivedSku });
  await expect(archivedRow).toBeVisible();
  await expect(archivedRow).toContainText('Diarsipkan');

  // Exporting Excel even while viewing archived list still exports ONLY active items (excludes archivedSku!).
  const secondDownloadPromise = page.waitForEvent('download');
  await exportBtn.click();
  const secondDownload = await secondDownloadPromise;
  const secondWb = XLSX.read(fs.readFileSync(await secondDownload.path()), { type: 'buffer' });
  const secondRows = XLSX.utils.sheet_to_json(secondWb.Sheets['Data Barang']);
  const secondExportedSkus = secondRows.map(r => r['ID Barang']);
  expect(secondExportedSkus).toContain(activeSku);
  expect(secondExportedSkus).not.toContain(archivedSku);

  // 5. Restore archived product back to active catalog.
  await archivedRow.getByRole('button', { name: `Pulihkan barang Barang Arsip Gudang ${suffix}`, exact: true }).click();
  await expect(page.getByRole('row').filter({ hasText: archivedSku })).toHaveCount(0);

  await page.getByRole('button', { name: 'Kembali ke Katalog Aktif', exact: true }).click();
  await expect(page.getByRole('row').filter({ hasText: archivedSku })).toBeVisible();

  expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(
    info.project.use.viewport.width + 1,
  );
  expect(errors).toEqual([]);
});
