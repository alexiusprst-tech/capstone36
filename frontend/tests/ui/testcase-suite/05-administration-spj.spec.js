import { test, expect } from '@playwright/test';
import { signIn } from '../helpers/session';
import {
  ONE_PIXEL_JPEG_FAKE_TEXT,
  ONE_PIXEL_PNG,
  api,
  approveOrderAsDirector,
  createSubmittedOrder,
  deliverInvoice,
  ensureCustomer,
  ensureProduct,
  fetchBinaryStatus,
  openStaffPage,
  settleOrderWithProof,
  uid,
} from './_helpers';

async function preparePaidOrderForSpj(browser, info) {
  const wh = await openStaffPage(browser, info, 'WAREHOUSE', '/warehouse/products');
  const mkt = await openStaffPage(browser, info, 'MARKETING', '/marketing/orders');
  const fin = await openStaffPage(browser, info, 'FINANCE', '/finance/invoices');

  const prod = await ensureProduct(wh.page, { sell_price: 1000000, stock: 25 });
  const cust = await ensureCustomer(mkt.page);
  const ord = await createSubmittedOrder(mkt.page, cust, prod, { qty: 2 });
  await approveOrderAsDirector(browser, info, ord.orderNumber);

  const invCode = `INV-${uid('SPJ')}`;
  const inv = await api(fin.page, 'POST', `/orders/${ord.orderNumber}/invoice`, {
    invoiceNumber: invCode,
    invoiceDate: '2026-12-09',
    dueDate: '2026-12-16',
    paymentType: 'Penuh',
  });
  expect(inv.status).toBe(200);
  await deliverInvoice(fin.page, ord.orderNumber);
  await settleOrderWithProof(browser, info, fin.page, ord.orderNumber, inv.body.data.invoice);

  await Promise.all([wh.context.close(), mkt.context.close(), fin.context.close()]);
  return { ord, cust, prod, invCode };
}

test.describe('Sheet 05 — Modul Administrasi & SPJ', () => {
  test.beforeEach(() => {
    test.setTimeout(60000);
  });
  test('[TC.Adm.001.001] Dashboard Administrasi menampilkan ringkasan antrean proyek SPJ tanpa error', async ({ page }) => {
    const errors = [];
    page.on('pageerror', (e) => errors.push(e.message));
    await signIn(page, 'ADMINISTRASI');
    await page.goto('/administration/dashboard');
    await expect(page.locator('h1')).toBeVisible();
    await page.goto('/administration/spj');
    await expect(page.locator('h1')).toBeVisible();
    expect(errors).toEqual([]);
  });

  test('[TC.Adm.002.001] Administrasi menetapkan Driver aktif (tanpa plat) pada dokumen Surat Jalan SPJ dan menyimpannya ke proyek', async ({ browser }, info) => {
    const { ord } = await preparePaidOrderForSpj(browser, info);
    const adm = await openStaffPage(browser, info, 'ADMINISTRASI', '/administration/spj');

    const spjList = await api(adm.page, 'GET', '/spj/projects');
    expect(spjList.status).toBe(200);
    const spj = spjList.body.data.find((p) => p.metadata?.source_order_number === ord.orderNumber);
    expect(spj).toBeTruthy();

    const sjNum = `019/SJ-AAJ/${uid('DRV')}`;
    const upd = await api(adm.page, 'PUT', `/spj/projects/${spj.project_id}/documents/surat_jalan`, {
      doc_number: sjNum,
      form_data: { doc_number: sjNum, nama_supir: 'Budi Santoso' },
    });
    expect(upd.status).toBe(200);

    const doc = await api(adm.page, 'GET', `/spj/projects/${spj.project_id}/documents/surat_jalan`);
    expect(doc.status).toBe(200);
    expect(JSON.stringify(doc.body)).toContain('Budi Santoso');

    await adm.page.reload();
    await expect(adm.page.getByRole('main')).toContainText(ord.orderNumber);
    await adm.context.close();
  });

  test('[TC.Adm.002.002] Akses detail proyek SPJ dengan ID tidak terdaftar mengembalikan 404', async ({ page }) => {
    await signIn(page, 'ADMINISTRASI');
    await page.goto('/administration/spj');
    const res = await api(page, 'GET', '/spj/projects/PR-TIDAK-ADA-999');
    expect(res.status).toBe(404);
  });

  test('[TC.Adm.003.001] Administrasi men-generate dokumen SPJ individual (SPK, Faktur, Kuitansi, Surat Jalan) dan mengunduh PDF-nya', async ({ browser }, info) => {
    const { ord } = await preparePaidOrderForSpj(browser, info);
    const adm = await openStaffPage(browser, info, 'ADMINISTRASI', '/administration/spj');

    const spjList = await api(adm.page, 'GET', '/spj/projects');
    const spj = spjList.body.data.find((p) => p.metadata?.source_order_number === ord.orderNumber);
    expect(spj).toBeTruthy();

    expect((await api(adm.page, 'PUT', `/spj/projects/${spj.project_id}/documents/surat_jalan`, {
      doc_number: `SJ-${uid('G')}`,
      form_data: { doc_number: `SJ-${uid('G')}`, nama_supir: 'Agus Setiawan' },
    })).status).toBe(200);

    for (const key of ['spk', 'faktur', 'kuitansi', 'surat_jalan']) {
      const gen = await api(adm.page, 'POST', `/spj/projects/${spj.project_id}/documents/${key}/generate`);
      expect(gen.status).toBe(200);
    }

    const dl = await fetchBinaryStatus(adm.page, `/spj/projects/${spj.project_id}/documents/surat_jalan/download?format=pdf`);
    expect(dl.status).toBe(200);
    await adm.context.close();
  });

  test('[TC.Adm.003.002] Administrasi menjalankan Bulk Generate dokumen SPJ sekaligus dalam satu proyek', async ({ browser }, info) => {
    const { ord } = await preparePaidOrderForSpj(browser, info);
    const adm = await openStaffPage(browser, info, 'ADMINISTRASI', '/administration/spj');

    const spjList = await api(adm.page, 'GET', '/spj/projects');
    const spj = spjList.body.data.find((p) => p.metadata?.source_order_number === ord.orderNumber);
    expect(spj).toBeTruthy();

    const bulk = await api(adm.page, 'POST', `/spj/projects/${spj.project_id}/bulk-generate`, {
      doc_keys: ['spk', 'faktur', 'kuitansi'],
    });
    expect(bulk.status).toBe(200);
    await adm.context.close();
  });

  test('[TC.Adm.004.001] Administrasi mengunggah bukti foto / dokumen eksternal valid pada proyek SPJ', async ({ browser }, info) => {
    const { ord } = await preparePaidOrderForSpj(browser, info);
    const adm = await openStaffPage(browser, info, 'ADMINISTRASI', '/administration/spj');
    const spjList = await api(adm.page, 'GET', '/spj/projects');
    const spj = spjList.body.data.find((p) => p.metadata?.source_order_number === ord.orderNumber);
    const xsrf = decodeURIComponent((await adm.context.cookies()).find((c) => c.name === 'XSRF-TOKEN')?.value || '');

    const up = await adm.page.request.post(`/api/spj/projects/${spj.project_id}/documents/bukti_foto/upload-external`, {
      headers: { Accept: 'application/json', Referer: 'http://localhost:5174/', 'X-XSRF-TOKEN': xsrf },
      multipart: {
        file: {
          name: 'foto-serah-terima.png',
          mimeType: 'image/png',
          buffer: ONE_PIXEL_PNG,
        },
      },
    });
    expect([200, 201]).toContain(up.status());
    await adm.context.close();
  });

  test('[TC.Adm.004.002] Unggah dokumen eksternal dengan format file tidak diizinkan ditolak (422)', async ({ browser }, info) => {
    const { ord } = await preparePaidOrderForSpj(browser, info);
    const adm = await openStaffPage(browser, info, 'ADMINISTRASI', '/administration/spj');
    const spjList = await api(adm.page, 'GET', '/spj/projects');
    const spj = spjList.body.data.find((p) => p.metadata?.source_order_number === ord.orderNumber);
    const xsrf = decodeURIComponent((await adm.context.cookies()).find((c) => c.name === 'XSRF-TOKEN')?.value || '');

    const up = await adm.page.request.post(`/api/spj/projects/${spj.project_id}/documents/bukti_foto/upload-external`, {
      headers: { Accept: 'application/json', Referer: 'http://localhost:5174/', 'X-XSRF-TOKEN': xsrf },
      multipart: {
        file: {
          name: 'script-berbahaya.txt',
          mimeType: 'text/plain',
          buffer: ONE_PIXEL_JPEG_FAKE_TEXT,
        },
      },
    });
    expect(up.status()).toBe(422);
    await adm.context.close();
  });

  test('[TC.Adm.005.001] Administrasi menandai proyek SPJ Siap (Mark Ready) dan mengunduh Bundle ZIP dokumen', async ({ browser }, info) => {
    const { ord } = await preparePaidOrderForSpj(browser, info);
    const adm = await openStaffPage(browser, info, 'ADMINISTRASI', '/administration/spj');
    const spjList = await api(adm.page, 'GET', '/spj/projects');
    const spj = spjList.body.data.find((p) => p.metadata?.source_order_number === ord.orderNumber);

    expect((await api(adm.page, 'PUT', `/spj/projects/${spj.project_id}/documents/surat_jalan`, {
      doc_number: `SJ-${uid('RDY')}`,
      form_data: { doc_number: `SJ-${uid('RDY')}`, nama_supir: 'Rudi Hartono' },
    })).status).toBe(200);

    for (const key of ['spk', 'faktur', 'kuitansi', 'surat_jalan']) {
      expect((await api(adm.page, 'POST', `/spj/projects/${spj.project_id}/documents/${key}/generate`)).status).toBe(200);
    }

    const docs = await api(adm.page, 'GET', `/spj/projects/${spj.project_id}/documents`);
    if (!docs.body.readiness?.ready) {
      expect((await api(adm.page, 'POST', `/spj/projects/${spj.project_id}/mark-ready`)).status).toBe(200);
    }

    const bundle = await fetchBinaryStatus(adm.page, `/spj/projects/${spj.project_id}/bundle`, 'POST', { format: 'pdf' });
    expect(bundle.status).toBe(200);
    await adm.context.close();
  });
});
