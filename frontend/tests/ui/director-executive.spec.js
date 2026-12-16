import { test, expect } from '@playwright/test';
import fs from 'node:fs';
import * as XLSX from 'xlsx';
import { signIn } from './helpers/session';

async function api(page, method, path, data) {
  return page.evaluate(async ({ method, path, data }) => {
    const csrf = document.cookie.split('; ').find(c => c.startsWith('XSRF-TOKEN='))?.slice(11);
    const response = await fetch('/api' + path, {
      method,
      credentials: 'same-origin',
      headers: {
        Accept: 'application/json',
        'Content-Type': 'application/json',
        ...(csrf ? { 'X-XSRF-TOKEN': decodeURIComponent(csrf) } : {}),
      },
      ...(data === undefined ? {} : { body: JSON.stringify(data) }),
    });
    const body = await response.json();
    return { status: response.status, data: body.data, body };
  }, { method, path, data });
}

test('Director reviews >5M order margin, returns to Marketing for revision, approves revised order, monitors divisions, and exports real Excel report', async ({ browser }, testInfo) => {
  test.setTimeout(120000);
  const contexts = [];
  const errors = [];
  const suffix = `${testInfo.project.name.toUpperCase()}-${Date.now().toString().slice(-5)}`;
  const sku = `DIR-${suffix}`;
  const orderNumber = `ORD-DIR-${suffix}`;

  async function openRole(role, path) {
    const context = await browser.newContext({
      viewport: testInfo.project.use.viewport,
      isMobile: testInfo.project.use.isMobile,
      hasTouch: testInfo.project.use.hasTouch,
    });
    contexts.push(context);
    const page = await context.newPage();
    page.on('pageerror', err => errors.push(err.message));
    await signIn(page, role);
    await page.goto(path);
    return page;
  }

  try {
    const warehouse = await openRole('WAREHOUSE', '/warehouse/dashboard');
    const prodRes = await api(warehouse, 'POST', '/products', {
      sku,
      name: `Server Rack Eksekutif ${suffix}`,
      category: 'Infrastruktur',
      unit: 'UNIT',
      stock: 5,
      min_stock: 1,
      hpp: 4800000,
      sell_price: 5000000,
    });
    expect(prodRes.status).toBe(201);

    const marketing = await openRole('MARKETING', '/marketing/orders');
    const custRes = await api(marketing, 'POST', '/customers', {
      name: `SMAN Unggulan ${suffix}`,
      contactPerson: 'Kepala Sarpras',
      phone: '081299887766',
      address: 'Jl. Pendidikan Raya No. 10',
    });
    expect(custRes.status).toBe(201);

    const createdOrder = await api(marketing, 'PUT', `/orders/${orderNumber}`, {
      version: 0,
      details: {
        clientId: custRes.data.id,
        clientName: custRes.data.name,
        projectName: `Pengadaan Ruang Server ${suffix}`,
        date: '2026-11-27',
      },
      items: [{ sku, name: prodRes.data.name, unit: 'UNIT', qty: 1, price: 5000000 }],
    });
    expect(createdOrder.status).toBe(200);

    const submittedFirst = await api(marketing, 'POST', `/orders/${orderNumber}/submit`, {
      version: createdOrder.data.version,
    });
    expect(submittedFirst.status).toBe(200);
    expect(submittedFirst.data.status).toBe('Menunggu Verifikasi');

    // 1. Director Dashboard shows real pending queue (> Rp 5 Jt) without fake hardcoded charts
    const director = await openRole('DIREKTUR', '/director/dashboard');
    await expect(director.getByText('Besi Beton Ulir')).toHaveCount(0);
    const dashRow = director.getByRole('row').filter({ hasText: orderNumber });
    await expect(dashRow).toContainText('4% (Rendah)');
    await dashRow.getByRole('link', { name: /Telaah & Putuskan/ }).click();

    // 2. Director Verification opens the order dialog directly and enforces notes on revision
    await expect(director).toHaveURL(/\/director\/verification/);
    await expect(director.getByRole('button', { name: /Order Ditahan/i })).toHaveCount(0);
    const dialog = director.getByRole('dialog', { name: `Telaah & Keputusan Verifikasi Order: ${orderNumber}` });
    await expect(dialog).toBeVisible();
    await expect(dialog).toContainText('Margin Rendah (4%)');

    await dialog.getByRole('button', { name: 'Kembalikan untuk Revisi', exact: true }).click();
    await expect(dialog.getByRole('alert')).toContainText('Isi catatan instruksi revisi terlebih dahulu');

    const revisionInstruction = `Sesuaikan harga jual minimal Rp 6.000.000 agar margin sehat (${suffix}).`;
    await dialog.getByPlaceholder('Catatan persetujuan untuk Marketing dan Finance...').fill(revisionInstruction);
    await dialog.getByRole('button', { name: 'Kembalikan untuk Revisi', exact: true }).click();
    await expect(dialog).toHaveCount(0);

    // 3. Marketing sees revision instruction on Draft order, updates price to 6,000,000 (20% margin), and resubmits
    await marketing.reload();
    const mktRow = marketing.getByRole('row').filter({ hasText: orderNumber });
    await expect(mktRow).toContainText('Draft');
    await expect(mktRow).toContainText('Revisi Direktur:');

    const latestDraft = (await api(marketing, 'GET', '/orders')).data.find(o => o.orderNumber === orderNumber);
    const updatedOrder = await api(marketing, 'PUT', `/orders/${orderNumber}`, {
      version: latestDraft.version,
      details: {
        clientId: custRes.data.id,
        clientName: custRes.data.name,
        projectName: `Pengadaan Ruang Server ${suffix}`,
        date: '2026-11-27',
      },
      items: [{ sku, name: prodRes.data.name, unit: 'UNIT', qty: 1, price: 6000000 }],
    });
    expect(updatedOrder.status).toBe(200);
    expect((await api(marketing, 'POST', `/orders/${orderNumber}/submit`, { version: updatedOrder.data.version })).status).toBe(200);

    // 4. Director approves the revised order and checks Riwayat Keputusan shows BOTH decisions
    await director.reload();
    const pendingRow2 = director.getByRole('row').filter({ hasText: orderNumber });
    await expect(pendingRow2).toContainText('20%');
    await pendingRow2.getByRole('button', { name: 'Telaah & Putuskan', exact: true }).click();
    const dialog2 = director.getByRole('dialog', { name: `Telaah & Keputusan Verifikasi Order: ${orderNumber}` });
    await expect(dialog2).toContainText('Margin Sehat (20%)');
    await dialog2.getByPlaceholder('Catatan persetujuan untuk Marketing dan Finance...').fill('Margin 20% telah sehat, lanjutkan penerbitan invoice.');
    await dialog2.getByRole('button', { name: 'Setujui Order (Approve)', exact: true }).click();
    await expect(dialog2).toHaveCount(0);

    await director.getByRole('button', { name: /Riwayat Keputusan/ }).click();
    const historyRows = director.getByRole('row').filter({ hasText: orderNumber });
    await expect(historyRows).toHaveCount(2);
    await expect(director.locator('tbody')).toContainText('Dikembalikan untuk Revisi');
    await expect(director.locator('tbody')).toContainText('Disetujui');

    // 5. Director Operational Monitoring across 4 divisions (zero legacy 0/4 Lengkap or Hold buttons)
    await director.goto('/director/monitoring');
    await expect(director.getByRole('button', { name: /Tahan \(Hold\)/i })).toHaveCount(0);
    const monRow = director.getByRole('row').filter({ hasText: orderNumber });
    await expect(monRow).toContainText('Siap Invoice');
    await monRow.getByRole('button', { name: 'Detail', exact: true }).click();
    const orderDrawer = director.getByRole('dialog', { name: `Rincian Kontrak Eksekutif: ${orderNumber}` });
    await expect(orderDrawer).toContainText('Margin Sehat (20%)');
    await orderDrawer.getByRole('button', { name: 'Tutup', exact: true }).click();

    await director.getByRole('button', { name: /Dokumen & SPJ/ }).click();
    await expect(director.locator('#page-content')).toContainText('15 Dokumen SPJ');
    await expect(director.getByRole('columnheader', { name: 'BAST' })).toHaveCount(0);
    await expect(director.locator('#page-content')).not.toContainText('/ 4 Lengkap');

    // 6. Director Reports reactive filtering + real .xlsx file download
    await director.goto('/director/reports');
    await director.getByLabel('Cari Kata Kunci', { exact: true }).fill(orderNumber);
    await expect(director.locator('#page-content tbody tr')).toHaveCount(1);
    await expect(director.locator('#page-content tfoot')).toContainText('TOTAL REKAPITULASI (1 Baris)');
    await expect(director.locator('#page-content tfoot')).toContainText('Rp 6.660.000');

    const downloadPromise = director.waitForEvent('download');
    await director.getByRole('button', { name: 'Ekspor Excel (.xlsx)', exact: true }).click();
    const download = await downloadPromise;
    expect(download.suggestedFilename()).toMatch(/^Laporan_Direktur_sales_\d{8}\.xlsx$/);
    const wb = XLSX.read(fs.readFileSync(await download.path()), { type: 'buffer' });
    const rows = XLSX.utils.sheet_to_json(wb.Sheets[wb.SheetNames[0]]);
    expect(rows.length).toBe(2); // 1 filtered order row + 1 TOTAL REKAPITULASI row
    expect(rows[0]['No. Order']).toBe(orderNumber);
    expect(rows[1]['No. Order']).toContain('TOTAL REKAPITULASI');

    expect(errors).toEqual([]);
  } finally {
    for (const ctx of contexts) await ctx.close();
  }
});
