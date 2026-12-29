import { test, expect } from '@playwright/test';
import {
  ONE_PIXEL_PNG,
  api,
  createActivatedSupplierPage,
  ensureProduct,
  openStaffPage,
  rejectPurchaseViaApi,
  sendSupplierProgress,
  uid,
} from './_helpers';

async function createSupplierAndPo(browser, info, { qty = 3, hargaBeli = 900000 } = {}) {
  const tag = uid('SUP');
  const email = `sup-${tag.toLowerCase()}@example.test`;
  const name = `PT Supplier ${tag}`;

  const wh = await openStaffPage(browser, info, 'WAREHOUSE', '/warehouse/products');
  const fin = await openStaffPage(browser, info, 'FINANCE', '/finance/purchases');
  const prod = await ensureProduct(wh.page, { stock: 4, hpp: hargaBeli, sell_price: hargaBeli + 300000 });
  const supplier = (await api(fin.page, 'POST', '/suppliers', {
    name,
    email,
    phone: '081244445555',
    bank_name: 'BCA',
    bank_account_number: '9988776655',
    bank_account_name: name,
  })).body.data;
  const sup = await createActivatedSupplierPage(browser, info, { name: `Admin ${name}`, email });

  const mr = (await api(wh.page, 'POST', '/warehouse/requests', {
    purpose: `Pengadaan Supplier ${tag}`,
    items: [{ sku: prod.sku, qty, est_price: hargaBeli }],
  })).body.data;
  const po = (await api(fin.page, 'POST', '/purchases', {
    warehouse_request_id: mr.id,
    transaction_date: '2026-12-09',
    supplier_id: supplier.id,
    payment_method: 'Transfer',
    items: [{ sku: prod.sku, qty, harga_beli: hargaBeli }],
  })).body.data;

  await sup.page.reload();
  return { wh, fin, sup, prod, supplier, po, email, name, tag };
}

test.describe('Sheet 08 — Modul Portal Supplier (Isolasi, Tagihan, Pengiriman & Retur Kirim Ulang)', () => {
  test('[TC.Sup.001.001] Isolasi Portal Supplier: Supplier hanya melihat PO miliknya sendiri dan tidak melihat PO supplier lain', async ({ browser }, info) => {
    const a = await createSupplierAndPo(browser, info);
    const b = await createSupplierAndPo(browser, info);

    await a.sup.page.reload();
    await expect(a.sup.page.getByRole('article', { name: `PO ${a.po.purchase_code}`, exact: true })).toBeVisible();
    await expect(a.sup.page.getByRole('article', { name: `PO ${b.po.purchase_code}`, exact: true })).toHaveCount(0);

    await Promise.all([
      a.wh.context.close(), a.fin.context.close(), a.sup.context.close(),
      b.wh.context.close(), b.fin.context.close(), b.sup.context.close(),
    ]);
  });

  test('[TC.Sup.002.001] Supplier mengonfirmasi PO, mengirim Invoice ke Finance, dan memverifikasi bukti pembayaran hingga Lunas', async ({ browser }, info) => {
    test.setTimeout(60000);
    const ctx = await createSupplierAndPo(browser, info);
    const poRow = ctx.sup.page.getByRole('article', { name: `PO ${ctx.po.purchase_code}`, exact: true });

    await poRow.getByRole('button', { name: 'Konfirmasi PO' }).click();
    await ctx.sup.page.getByRole('dialog').getByRole('button', { name: /Konfirmasi|Terima/ }).last().click();

    await poRow.getByRole('button', { name: 'Kirim Invoice ke Finance' }).click();
    const invDlg = ctx.sup.page.getByRole('dialog');
    const invNo = `INV-S-${ctx.tag}`;
    await invDlg.getByLabel(/Nomor Invoice Supplier/).fill(invNo);
    await invDlg.getByRole('button', { name: 'Kirim Invoice ke Finance', exact: true }).click();
    await expect(poRow).toContainText('Invoice terkirim');

    // Finance buat instruksi VA lalu unggah bukti transfer
    const payInit = await api(ctx.fin.page, 'POST', `/purchases/${ctx.po.id}/payments/instruction`, { method: 'Virtual Account', bank: 'bca' });
    expect([200, 201]).toContain(payInit.status);
    const xsrf = decodeURIComponent((await ctx.fin.context.cookies()).find((c) => c.name === 'XSRF-TOKEN')?.value || '');
    const up = await ctx.fin.page.request.post(`/api/purchases/${ctx.po.id}/payments/proof`, {
      headers: { Accept: 'application/json', Referer: 'http://localhost:5174/', 'X-XSRF-TOKEN': xsrf },
      multipart: {
        payment_id: String(payInit.body?.data?.id || ''),
        proof: { name: 'transfer.png', mimeType: 'image/png', buffer: ONE_PIXEL_PNG },
      },
    });
    expect([200, 201]).toContain(up.status());

    // Supplier cek invoice & tandai lunas
    await ctx.sup.page.reload();
    await poRow.getByRole('button', { name: `Cek Invoice ${ctx.po.purchase_code}`, exact: true }).click();
    const supInvDlg = ctx.sup.page.getByRole('dialog', { name: `Invoice Supplier: ${invNo}`, exact: true });
    await supInvDlg.getByRole('button', { name: 'Tandai lunas', exact: true }).click();
    await ctx.sup.page.getByRole('dialog', { name: 'Konfirmasi pelunasan invoice PO', exact: true }).getByRole('button', { name: 'Konfirmasi lunas', exact: true }).click();
    await expect(supInvDlg).toContainText('Lunas');

    await Promise.all([ctx.wh.context.close(), ctx.fin.context.close(), ctx.sup.context.close()]);
  });

  test('[TC.Sup.002.002] Penolakan bukti pembayaran Finance oleh Supplier tanpa mengisi alasan ditolak (422)', async ({ browser }, info) => {
    const ctx = await createSupplierAndPo(browser, info);

    expect((await sendSupplierProgress(ctx.sup.page, ctx.po.purchase_code, 'confirm', ctx.po.progress_version || 0, {
      supplier_confirmation_date: '2026-12-09',
    })).status).toBe(200);
    expect((await api(ctx.sup.page, 'POST', `/purchases/${ctx.po.id}/supplier-invoice`, {
      invoice_number: `INV-R-${ctx.tag}`,
      invoice_date: '2026-12-09',
      due_date: '2026-12-16',
    })).status).toBe(200);

    const payInit = await api(ctx.fin.page, 'POST', `/purchases/${ctx.po.id}/payments/instruction`, { method: 'Virtual Account', bank: 'bca' });
    expect([200, 201]).toContain(payInit.status);
    const xsrf = decodeURIComponent((await ctx.fin.context.cookies()).find((c) => c.name === 'XSRF-TOKEN')?.value || '');
    const up = await ctx.fin.page.request.post(`/api/purchases/${ctx.po.id}/payments/proof`, {
      headers: { Accept: 'application/json', Referer: 'http://localhost:5174/', 'X-XSRF-TOKEN': xsrf },
      multipart: {
        payment_id: String(payInit.body?.data?.id || ''),
        proof: { name: 'bukti.png', mimeType: 'image/png', buffer: ONE_PIXEL_PNG },
      },
    });
    expect([200, 201]).toContain(up.status());
    const payments = await api(ctx.fin.page, 'GET', `/purchases/${ctx.po.id}/payments`);
    const proofId = payments.body.data.proof.id;

    const badReject = await api(ctx.sup.page, 'POST', `/purchases/${ctx.po.id}/payments/proofs/${proofId}/reject`, { reason: '' });
    expect(badReject.status).toBe(422);

    await Promise.all([ctx.wh.context.close(), ctx.fin.context.close(), ctx.sup.context.close()]);
  });

  test('[TC.Sup.002.003] Supplier dapat mengirim barang ke Warehouse sekaligus mengirim Invoice ke Finance secara bersamaan dalam satu aksi (R1)', async ({ browser }, info) => {
    test.setTimeout(60000);
    const ctx = await createSupplierAndPo(browser, info);
    const poRow = ctx.sup.page.getByRole('article', { name: `PO ${ctx.po.purchase_code}`, exact: true });

    await poRow.getByRole('button', { name: 'Konfirmasi PO' }).click();
    await ctx.sup.page.getByRole('dialog').getByRole('button', { name: /Konfirmasi|Terima/ }).last().click();

    await poRow.getByRole('button', { name: 'Kirim Barang' }).click();
    const dlg = ctx.sup.page.getByRole('dialog');
    await expect(dlg.locator('#supplier-dispatch-also-invoice')).toBeChecked();
    await dlg.getByRole('button', { name: 'Kirim Barang & Invoice Sekarang' }).click();
    await expect(dlg).toHaveCount(0);

    await expect(poRow).toContainText('Invoice terkirim');
    await expect(poRow).toContainText(/Dijemput kurir|Kelola Pengiriman/i);

    await Promise.all([ctx.wh.context.close(), ctx.fin.context.close(), ctx.sup.context.close()]);
  });

  test('[TC.Sup.003.001] Supplier memperbarui progres pengiriman bertahap hingga status Menuju Alamat Gudang', async ({ browser }, info) => {
    const ctx = await createSupplierAndPo(browser, info);

    const c1 = await sendSupplierProgress(ctx.sup.page, ctx.po.purchase_code, 'confirm', ctx.po.progress_version || 0, {
      supplier_confirmation_date: '2026-12-09',
    });
    expect(c1.status).toBe(200);

    const c2 = await sendSupplierProgress(ctx.sup.page, ctx.po.purchase_code, 'dispatch', c1.body.data.progress_version, {
      delivery_info: {
        courier: 'SiCepat Cargo',
        tracking_number: `SC-${ctx.tag}`,
        surat_jalan: `SJ-${ctx.tag}`,
        dispatch_date: '2026-12-09',
        est_arrival: '2026-12-10',
        shipping_status: 'Dalam Perjalanan',
        current_location: 'Transit Bekasi',
      },
    });
    expect(c2.status).toBe(200);

    const arrive = await sendSupplierProgress(ctx.sup.page, ctx.po.purchase_code, 'tracking', c2.body.data.progress_version, {
      delivery_info: {
        shipping_status: 'Menuju Alamat Gudang',
        current_location: 'Jl. Gudang CV Alpharo',
      },
    });
    expect(arrive.status).toBe(200);

    await ctx.sup.page.goto('/supplier/portal?tab=shipments');
    await expect(ctx.sup.page.getByRole('main')).toContainText(`SC-${ctx.tag}`);

    await Promise.all([ctx.wh.context.close(), ctx.fin.context.close(), ctx.sup.context.close()]);
  });

  test('[TC.Sup.003.002] Pembaruan progres pengiriman dengan aksi tidak dikenal ditolak (422)', async ({ browser }, info) => {
    const ctx = await createSupplierAndPo(browser, info);
    const res = await sendSupplierProgress(ctx.sup.page, ctx.po.purchase_code, 'invalid_action_xyz', ctx.po.progress_version || 0, {});
    expect(res.status).toBe(422);
    await Promise.all([ctx.wh.context.close(), ctx.fin.context.close(), ctx.sup.context.close()]);
  });

  test('[TC.Sup.004.001] Setelah Warehouse menolak barang via Cek Resi, Supplier langsung melihat tombol Kirim Ulang tanpa menunggu Tindak Lanjut Finance dan dapat menyelesaikan Ronde 2 hingga diterima Warehouse', async ({ browser }, info) => {
    test.setTimeout(90000);
    const ctx = await createSupplierAndPo(browser, info, { qty: 3 });
    const stockStart = ctx.prod.stock;

    // Ronde 1: Supplier kirim barang hingga Menuju Alamat Gudang
    const c1 = await sendSupplierProgress(ctx.sup.page, ctx.po.purchase_code, 'confirm', ctx.po.progress_version || 0, {
      supplier_confirmation_date: '2026-12-09',
    });
    expect(c1.status).toBe(200);

    const c2 = await sendSupplierProgress(ctx.sup.page, ctx.po.purchase_code, 'dispatch', c1.body.data.progress_version, {
      delivery_info: {
        courier: 'JNE Trucking',
        tracking_number: `R1-${ctx.tag}`,
        surat_jalan: `SJ1-${ctx.tag}`,
        dispatch_date: '2026-12-09',
        est_arrival: '2026-12-10',
        shipping_status: 'Menuju Alamat Gudang',
        current_location: 'Depan Gudang CV',
      },
    });
    expect(c2.status).toBe(200);

    // Warehouse tolak barang di modal Cek Resi (unggah foto + alasan)
    const rej = await rejectPurchaseViaApi(ctx.wh.page, ctx.wh.context, c2.body.data, {
      qty: 3,
      reason: '2 unit pecah pada pengiriman pertama',
    });
    expect(rej.status()).toBe(200);
    expect(Number((await api(ctx.wh.page, 'GET', `/products/${ctx.prod.id}`)).body.data.stock)).toBe(stockStart);

    // Ambil progress_version terbaru setelah penolakan Warehouse
    const poListAfterRej = (await api(ctx.sup.page, 'GET', '/purchases')).body.data || [];
    const poAfterRej = poListAfterRej.find((p) => p.purchase_code === ctx.po.purchase_code);
    expect(poAfterRej).toBeTruthy();

    // Supplier reload -> tombol Kirim Ulang langsung tersedia TANPA menunggu Finance Tindak Lanjut!
    await ctx.sup.page.reload();
    const poRow = ctx.sup.page.getByRole('article', { name: `PO ${ctx.po.purchase_code}`, exact: true });
    await expect(poRow.getByRole('button', { name: 'Kirim Ulang' })).toBeVisible();

    // Supplier kirim ulang pengganti (langsung berhasil -> default status Barang Pengganti Sedang Dikirim (Retur))
    const reship = await sendSupplierProgress(ctx.sup.page, ctx.po.purchase_code, 'replacement', poAfterRej.progress_version, {
      delivery_info: {
        courier: 'JNE Trucking',
        tracking_number: `R2-${ctx.tag}`,
        surat_jalan: `SJ2-${ctx.tag}`,
        dispatch_date: '2026-12-09',
        est_arrival: '2026-12-10',
        notes: 'Pengiriman ulang unit baru segel pabrik',
      },
    });
    expect(reship.status).toBe(200);

    // Sebelum ronde 2 mencapai Menuju Alamat Gudang, Warehouse masih terkunci
    const lockedRound2 = await api(ctx.wh.page, 'POST', `/purchases/${ctx.po.id}/receive`, {
      decision: 'accept',
      notes: 'Harus ditolak sebelum Menuju Alamat Gudang',
    });
    expect(lockedRound2.ok).toBeFalsy();
    expect([409, 422]).toContain(lockedRound2.status);

    // Supplier update ronde 2 -> Menuju Alamat Gudang
    const r2Arrive = await sendSupplierProgress(ctx.sup.page, ctx.po.purchase_code, 'tracking', reship.body.data.progress_version, {
      delivery_info: {
        shipping_status: 'Menuju Alamat Gudang',
        current_location: 'Gudang Utama CV Alpharo',
      },
    });
    expect(r2Arrive.status).toBe(200);

    // Warehouse buka Cek Resi -> unggah foto -> Terima Barang -> stok bertambah tepat +3!
    await ctx.wh.page.goto('/warehouse/fulfillment?tab=inbound');
    const whCard = ctx.wh.page.locator('article').filter({ hasText: ctx.po.purchase_code }).first();
    await whCard.getByRole('button', { name: /Cek Resi/ }).click();
    const modal = ctx.wh.page.getByRole('dialog');
    await modal.locator('input[type="file"]').setInputFiles({
      name: 'terima-ronde2.png',
      mimeType: 'image/png',
      buffer: ONE_PIXEL_PNG,
    });
    await modal.getByRole('button', { name: /Terima Barang/i }).last().click();
    await expect(modal).toHaveCount(0);

    const prodEnd = (await api(ctx.wh.page, 'GET', `/products/${ctx.prod.id}`)).body.data;
    expect(Number(prodEnd.stock)).toBe(stockStart + 3);

    await Promise.all([ctx.wh.context.close(), ctx.fin.context.close(), ctx.sup.context.close()]);
  });

  test('[TC.Sup.004.002] Pengiriman ulang (replacement) tanpa nomor resi atau kurir wajib ditolak (422)', async ({ browser }, info) => {
    const ctx = await createSupplierAndPo(browser, info, { qty: 2 });

    const c1 = await sendSupplierProgress(ctx.sup.page, ctx.po.purchase_code, 'confirm', ctx.po.progress_version || 0, {
      supplier_confirmation_date: '2026-12-09',
    });
    expect(c1.status).toBe(200);
    const c2 = await sendSupplierProgress(ctx.sup.page, ctx.po.purchase_code, 'dispatch', c1.body.data.progress_version, {
      delivery_info: {
        courier: 'JNE',
        tracking_number: `R1-${ctx.tag}`,
        surat_jalan: `SJ1-${ctx.tag}`,
        dispatch_date: '2026-12-09',
        est_arrival: '2026-12-10',
        shipping_status: 'Menuju Alamat Gudang',
      },
    });
    expect(c2.status).toBe(200);

    const rej = await rejectPurchaseViaApi(ctx.wh.page, ctx.wh.context, c2.body.data, {
      qty: 2,
      reason: 'Barang rusak',
    });
    expect(rej.status()).toBe(200);

    const poList = (await api(ctx.sup.page, 'GET', '/purchases')).body.data || [];
    const poAfterRej = poList.find((p) => p.purchase_code === ctx.po.purchase_code);

    const badReship = await sendSupplierProgress(ctx.sup.page, ctx.po.purchase_code, 'replacement', poAfterRej.progress_version, {
      delivery_info: {
        courier: '',
        tracking_number: '',
      },
    });
    expect(badReship.status).toBe(422);

    await Promise.all([ctx.wh.context.close(), ctx.fin.context.close(), ctx.sup.context.close()]);
  });
});
