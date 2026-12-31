import { test, expect } from '@playwright/test';
import { signIn } from '../helpers/session';
import {
  ONE_PIXEL_JPEG_FAKE_TEXT,
  ONE_PIXEL_PNG,
  api,
  approveOrderAsDirector,
  createActivatedSupplierPage,
  createSubmittedOrder,
  deliverInvoice,
  ensureCustomer,
  ensureProduct,
  fetchBinaryStatus,
  findInvoiceTokenInMailbox,
  mailboxHasRecipient,
  openGuestPage,
  openStaffPage,
  sendSupplierProgress,
  uid,
} from './_helpers';

test.describe('Sheet 07 — Modul Finance (Supplier, PO Transfer & Diskon, Pembayaran, Invoice & Laporan)', () => {
  test('[TC.Fin.001.001] Finance melakukan CRUD Master Data Supplier lengkap dengan rekening bank', async ({ page }) => {
    await signIn(page, 'FINANCE');
    await page.goto('/finance/suppliers');
    const tag = uid('SUP');
    const created = await api(page, 'POST', '/suppliers', {
      name: `PT Supplier Uji ${tag}`,
      email: `${tag.toLowerCase()}@supplier.test`,
      phone: '081233334444',
      address: 'Jl. Industri Raya No. 12',
      bank_name: 'Mandiri',
      bank_account_number: '1230004567890',
      bank_account_name: `PT Supplier Uji ${tag}`,
    });
    expect(created.status).toBe(201);
    const id = created.body.data.id;

    const updated = await api(page, 'PUT', `/suppliers/${id}`, {
      name: `PT Supplier Uji ${tag} Tbk`,
      email: `${tag.toLowerCase()}@supplier.test`,
      phone: '081233339999',
    });
    expect(updated.status).toBe(200);

    await page.reload();
    const searchInput = page.locator('#finance-supplier-search');
    await searchInput.fill(`PT Supplier Uji ${tag} Tbk`);
    await searchInput.press('Enter');
    await expect(page.getByRole('main')).toContainText(`PT Supplier Uji ${tag} Tbk`);
    // R10: Pastikan tidak ada link WhatsApp/Chat API di halaman Data Supplier Finance
    await expect(page.locator('a[href*="wa.me"]')).toHaveCount(0);

    expect((await api(page, 'DELETE', `/suppliers/${id}`)).status).toBe(200);
  });

  test('[TC.Fin.001.002] Menyimpan Master Supplier dengan nama kosong atau email tidak valid ditolak (422)', async ({ page }) => {
    await signIn(page, 'FINANCE');
    await page.goto('/finance/suppliers');
    const res = await api(page, 'POST', '/suppliers', {
      name: '',
      email: 'email-salah',
    });
    expect(res.status).toBe(422);
  });

  test('[TC.Fin.002.001] Form Tambah PO Finance mengunci Metode Pembayaran ke Transfer (readonly) dan menghitung Diskon Pembelian (Rp) ke Total', async ({ browser }, info) => {
    const wh = await openStaffPage(browser, info, 'WAREHOUSE', '/warehouse/products');
    const fin = await openStaffPage(browser, info, 'FINANCE', '/finance/suppliers');

    const prod = await ensureProduct(wh.page, { stock: 1, hpp: 1000000, sell_price: 1300000 });
    const sup = (await api(fin.page, 'POST', '/suppliers', {
      name: `PT Vendor Diskon ${uid('D')}`,
      email: `diskon-${uid('d').toLowerCase()}@supplier.test`,
      phone: '081211112222',
    })).body.data;

    const mr = (await api(wh.page, 'POST', '/warehouse/requests', {
      purpose: `Pengadaan Diskon ${uid('MR')}`,
      items: [{ sku: prod.sku, qty: 2, est_price: 1000000 }],
    })).body.data;

    await fin.page.goto(`/finance/purchases/create?requestCode=${encodeURIComponent(mr.request_code)}`);
    const methodInput = fin.page.locator('#purchase-method');
    await expect(methodInput).toHaveValue('Transfer (Midtrans VA / QRIS)');
    await expect(methodInput).toHaveAttribute('readonly', '');

    await fin.page.locator('#purchase-supplier').selectOption(String(sup.id));
    await fin.page.locator('#purchase-discount').fill('250000');
    await expect(fin.page.getByRole('main')).toContainText('1.750.000');

    await fin.page.getByRole('button', { name: 'Simpan Pembelian' }).click();
    await expect(fin.page).toHaveURL(/\/finance\/purchases$/);

    const list = (await api(fin.page, 'GET', '/purchases')).body.data || [];
    const createdPo = list.find((p) => p.warehouse_request_code === mr.request_code || Number(p.warehouse_request_id) === Number(mr.id));
    expect(createdPo).toBeTruthy();
    expect(createdPo.payment_method).toBe('Transfer');
    expect(Number(createdPo.discount)).toBe(250000);
    expect(Number(createdPo.total_price)).toBe(1750000);

    await Promise.all([wh.context.close(), fin.context.close()]);
  });

  test('[TC.Fin.002.002] Pembuatan PO dengan diskon negatif atau diskon melebihi subtotal ditolak (422)', async ({ browser }, info) => {
    const wh = await openStaffPage(browser, info, 'WAREHOUSE', '/warehouse/products');
    const fin = await openStaffPage(browser, info, 'FINANCE', '/finance/purchases');

    const prod = await ensureProduct(wh.page, { stock: 1 });
    const sup = (await api(fin.page, 'POST', '/suppliers', {
      name: `PT Vendor Neg ${uid('N')}`,
      email: `neg-${uid('n').toLowerCase()}@supplier.test`,
      phone: '081211113333',
    })).body.data;
    const mr = (await api(wh.page, 'POST', '/warehouse/requests', {
      purpose: `MR Negatif ${uid('N')}`,
      items: [{ sku: prod.sku, qty: 1, est_price: 500000 }],
    })).body.data;

    const overDiscount = await api(fin.page, 'POST', '/purchases', {
      warehouse_request_id: mr.id,
      transaction_date: '2026-12-09',
      supplier_id: sup.id,
      payment_method: 'Transfer',
      discount: 900000,
      items: [{ sku: prod.sku, qty: 1, harga_beli: 500000 }],
    });
    expect(overDiscount.status).toBe(422);

    const negDiscount = await api(fin.page, 'POST', '/purchases', {
      warehouse_request_id: mr.id,
      transaction_date: '2026-12-09',
      supplier_id: sup.id,
      payment_method: 'Transfer',
      discount: -50000,
      items: [{ sku: prod.sku, qty: 1, harga_beli: 500000 }],
    });
    expect(negDiscount.status).toBe(422);

    await Promise.all([wh.context.close(), fin.context.close()]);
  });

  test('[TC.Fin.003.001] Finance mengunggah bukti pembayaran transfer ke Supplier setelah invoice supplier diterima', async ({ browser }, info) => {
    test.setTimeout(60000);
    const tag = uid('FPAY');
    const supEmail = `fpay-${tag.toLowerCase()}@example.test`;

    const wh = await openStaffPage(browser, info, 'WAREHOUSE', '/warehouse/products');
    const fin = await openStaffPage(browser, info, 'FINANCE', '/finance/purchases');
    const prod = await ensureProduct(wh.page, { stock: 0 });
    const supRec = (await api(fin.page, 'POST', '/suppliers', {
      name: `PT Bukti Bayar ${tag}`,
      email: supEmail,
      phone: '081255556666',
      bank_name: 'BCA',
      bank_account_number: '1122334455',
      bank_account_name: `PT Bukti Bayar ${tag}`,
    })).body.data;
    const sup = await createActivatedSupplierPage(browser, info, { name: `Admin ${tag}`, email: supEmail });

    const mr = (await api(wh.page, 'POST', '/warehouse/requests', {
      purpose: `PO Bukti ${tag}`,
      items: [{ sku: prod.sku, qty: 2, est_price: 800000 }],
    })).body.data;
    const po = (await api(fin.page, 'POST', '/purchases', {
      warehouse_request_id: mr.id,
      transaction_date: '2026-12-09',
      supplier_id: supRec.id,
      payment_method: 'Transfer',
      items: [{ sku: prod.sku, qty: 2, harga_beli: 800000 }],
    })).body.data;

    expect((await sendSupplierProgress(sup.page, po.purchase_code, 'confirm', po.progress_version || 0, {
      supplier_confirmation_date: '2026-12-09',
    })).status).toBe(200);
    expect((await api(sup.page, 'POST', `/purchases/${po.id}/supplier-invoice`, {
      invoice_number: `INV-SUP-${tag}`,
      invoice_date: '2026-12-09',
      due_date: '2026-12-16',
    })).status).toBe(200);

    await fin.page.reload();
    const poCard = fin.page.locator('article').filter({ hasText: po.purchase_code });
    await poCard.getByRole('button', { name: `Cek Invoice ${po.purchase_code}`, exact: true }).click();
    const dlg = fin.page.getByRole('dialog');
    await dlg.getByRole('button', { name: 'Bayar', exact: true }).click();
    await dlg.getByRole('button', { name: 'Buat Nomor VA', exact: true }).click();
    await expect(dlg).toContainText('112233445566');
    await dlg.locator('input[type="file"][name="proof"]').setInputFiles({
      name: 'bukti-transfer-finance.png',
      mimeType: 'image/png',
      buffer: ONE_PIXEL_PNG,
    });
    await dlg.getByRole('button', { name: 'Kirim Bukti Pembayaran', exact: true }).click();
    await expect(dlg).toContainText('Menunggu pemeriksaan Supplier');

    await Promise.all([wh.context.close(), fin.context.close(), sup.context.close()]);
  });

  test('[TC.Fin.003.002] Unggah bukti pembayaran PO dengan file non-gambar/tidak didukung ditolak (422)', async ({ browser }, info) => {
    const tag = uid('FBAD');
    const supEmail = `fbad-${tag.toLowerCase()}@example.test`;

    const wh = await openStaffPage(browser, info, 'WAREHOUSE', '/warehouse/products');
    const fin = await openStaffPage(browser, info, 'FINANCE', '/finance/purchases');
    const prod = await ensureProduct(wh.page, { stock: 0 });
    const supRec = (await api(fin.page, 'POST', '/suppliers', { name: `PT Bad ${tag}`, email: supEmail })).body.data;
    const sup = await createActivatedSupplierPage(browser, info, { name: `Admin ${tag}`, email: supEmail });

    const mr = (await api(wh.page, 'POST', '/warehouse/requests', { purpose: `MR ${tag}`, items: [{ sku: prod.sku, qty: 1, est_price: 500000 }] })).body.data;
    const po = (await api(fin.page, 'POST', '/purchases', {
      warehouse_request_id: mr.id,
      transaction_date: '2026-12-09',
      supplier_id: supRec.id,
      payment_method: 'Transfer',
      items: [{ sku: prod.sku, qty: 1, harga_beli: 500000 }],
    })).body.data;

    expect((await sendSupplierProgress(sup.page, po.purchase_code, 'confirm', po.progress_version || 0, {
      supplier_confirmation_date: '2026-12-09',
    })).status).toBe(200);
    expect((await api(sup.page, 'POST', `/purchases/${po.id}/supplier-invoice`, { invoice_number: `INV-B-${tag}`, invoice_date: '2026-12-09', due_date: '2026-12-16' })).status).toBe(200);

    const xsrf = decodeURIComponent((await fin.context.cookies()).find((c) => c.name === 'XSRF-TOKEN')?.value || '');
    const res = await fin.page.request.post(`/api/purchases/${po.id}/payments/proof`, {
      headers: { Accept: 'application/json', Referer: 'http://localhost:5174/', 'X-XSRF-TOKEN': xsrf },
      multipart: {
        proof: { name: 'invalid.txt', mimeType: 'text/plain', buffer: ONE_PIXEL_JPEG_FAKE_TEXT },
      },
    });
    expect(res.status()).toBe(422);

    await Promise.all([wh.context.close(), fin.context.close(), sup.context.close()]);
  });

  test('[TC.Fin.004.001] Finance menerbitkan Invoice Customer, mengunduh PDF, dan mengirim email invoice ke mailbox uji', async ({ browser }, info) => {
    const wh = await openStaffPage(browser, info, 'WAREHOUSE', '/warehouse/products');
    const mkt = await openStaffPage(browser, info, 'MARKETING', '/marketing/orders');
    const fin = await openStaffPage(browser, info, 'FINANCE', '/finance/invoices');

    const prod = await ensureProduct(wh.page, { stock: 20, sell_price: 1000000 });
    const cust = await ensureCustomer(mkt.page);
    const ord = await createSubmittedOrder(mkt.page, cust, prod, { qty: 2 });
    await approveOrderAsDirector(browser, info, ord.orderNumber);

    const invCode = `INV-${uid('DLV')}`;
    expect((await api(fin.page, 'POST', `/orders/${ord.orderNumber}/invoice`, {
      invoiceNumber: invCode,
      invoiceDate: '2026-12-09',
      dueDate: '2026-12-16',
      paymentType: 'Penuh',
    })).status).toBe(200);

    const pdf = await fetchBinaryStatus(fin.page, `/orders/${ord.orderNumber}/invoice/download`);
    expect(pdf.status).toBe(200);

    await deliverInvoice(fin.page, ord.orderNumber);
    expect(mailboxHasRecipient(cust.email)).toBeTruthy();

    await Promise.all([wh.context.close(), mkt.context.close(), fin.context.close()]);
  });

  test('[TC.Fin.005.001] Finance memverifikasi bukti pembayaran manual Customer (Tolak dengan alasan, lalu Setujui menjadi Lunas)', async ({ browser }, info) => {
    test.setTimeout(60000);
    const wh = await openStaffPage(browser, info, 'WAREHOUSE', '/warehouse/products');
    const mkt = await openStaffPage(browser, info, 'MARKETING', '/marketing/orders');
    const fin = await openStaffPage(browser, info, 'FINANCE', '/finance/payments');

    const prod = await ensureProduct(wh.page, { stock: 20, sell_price: 1000000 });
    const cust = await ensureCustomer(mkt.page);
    const ord = await createSubmittedOrder(mkt.page, cust, prod, { qty: 1 });
    await approveOrderAsDirector(browser, info, ord.orderNumber);
    const invCode = `INV-${uid('SET')}`;
    const inv = await api(fin.page, 'POST', `/orders/${ord.orderNumber}/invoice`, {
      invoiceNumber: invCode,
      invoiceDate: '2026-12-09',
      dueDate: '2026-12-16',
      paymentType: 'Penuh',
    });
    expect(inv.status).toBe(200);
    const actualInvNumber = inv.body.data.invoice.invoiceNumber;
    await deliverInvoice(fin.page, ord.orderNumber);
    const portalToken = findInvoiceTokenInMailbox(cust.email, ord.orderNumber);
    expect(portalToken).toBeTruthy();
    const authHeaders = { 'X-Customer-Access-Token': portalToken };

    const guest = await openGuestPage(
      browser,
      info,
      `/portal?tab=tracking&order=${encodeURIComponent(ord.orderNumber)}&token=${encodeURIComponent(portalToken)}`,
    );
    const payInit = await api(guest.page, 'POST', `/public/orders/${encodeURIComponent(ord.orderNumber)}/pay`, {
      method: 'Virtual Account',
      bank: 'bca',
    }, authHeaders);
    expect([200, 201]).toContain(payInit.status);
    const ledgerInit = await api(fin.page, 'GET', `/orders/${ord.orderNumber}/payments`);
    const paymentId =
      payInit.body?.data?.payment?.id
      || ledgerInit.body?.data?.activePayment?.id
      || ledgerInit.body?.data?.payments?.[0]?.id;
    expect(paymentId).toBeTruthy();

    const up1 = await guest.page.request.post(`/api/public/orders/${encodeURIComponent(ord.orderNumber)}/proof`, {
      headers: { Accept: 'application/json', ...authHeaders },
      multipart: {
        payment_id: String(paymentId),
        proof: { name: 'blur.png', mimeType: 'image/png', buffer: ONE_PIXEL_PNG },
      },
    });
    expect([200, 201]).toContain(up1.status());

    const ledger1 = await api(fin.page, 'GET', `/orders/${ord.orderNumber}/payments`);
    const proofId1 = ledger1.body.data.proof.id;

    // Tolak tanpa alasan ditolak (422)
    const badRej = await api(fin.page, 'POST', `/orders/${ord.orderNumber}/payments/proofs/${proofId1}/reject`, { reason: '' });
    expect(badRej.status).toBe(422);

    // Tolak dengan alasan berhasil
    const goodRej = await api(fin.page, 'POST', `/orders/${ord.orderNumber}/payments/proofs/${proofId1}/reject`, { reason: 'Nominal transfer tidak terlihat jelas' });
    expect(goodRej.status).toBe(200);

    // Customer unggah ulang bukti valid, lalu Finance setujui menjadi Lunas
    const up2 = await guest.page.request.post(`/api/public/orders/${encodeURIComponent(ord.orderNumber)}/proof`, {
      headers: { Accept: 'application/json', ...authHeaders },
      multipart: {
        payment_id: String(paymentId),
        proof: { name: 'jelas.png', mimeType: 'image/png', buffer: ONE_PIXEL_PNG },
      },
    });
    expect([200, 201]).toContain(up2.status());
    const ledger2 = await api(fin.page, 'GET', `/orders/${ord.orderNumber}/payments`);
    const settle = await api(fin.page, 'POST', `/orders/${ord.orderNumber}/payments/manual-settlement`, {
      invoiceNumber: actualInvNumber,
      amount: inv.body.data.invoice.totalAmount,
      proofId: ledger2.body.data.proof.id,
    });
    expect(settle.status).toBe(200);

    await Promise.all([wh.context.close(), mkt.context.close(), fin.context.close(), guest.context.close()]);
  });

  test('[TC.Fin.006.001] Halaman Laporan Keuangan & Dashboard Finance memuat ringkasan pemasukan, pengeluaran, dan piutang tanpa error', async ({ page }) => {
    const errors = [];
    page.on('pageerror', (e) => errors.push(e.message));
    await signIn(page, 'FINANCE');
    await page.goto('/finance/dashboard');
    await expect(page.locator('h1')).toBeVisible();
    await page.goto('/finance/reports');
    await expect(page.locator('h1')).toBeVisible();
    expect(errors).toEqual([]);
  });
});
