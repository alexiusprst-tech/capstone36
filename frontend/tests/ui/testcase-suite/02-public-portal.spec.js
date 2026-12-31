import { test, expect } from '@playwright/test';
import {
  ONE_PIXEL_JPEG_FAKE_TEXT,
  ONE_PIXEL_PNG,
  api,
  approveOrderAsDirector,
  createSubmittedOrder,
  deliverInvoice,
  ensureCustomer,
  ensureProduct,
  findInvoiceTokenInMailbox,
  openGuestPage,
  openStaffPage,
  settleOrderWithProof,
  uid,
} from './_helpers';

test.describe('Sheet 02 — Portal Publik Rekanan (Opsi 1) & Tautan Invoice', () => {
  test('[TC.Port.001.001] Gerbang awal / mengarah ke /portal dan menampilkan profil resmi CV Alpharo Artha Jaya dengan tombol Masuk tanpa tombol Keluar (R4)', async ({ page }) => {
    await page.goto('/');
    await expect(page).toHaveURL(/\/portal(\?.*)?$/);
    await page.goto('/portal?tab=profile');
    await expect(page.getByText(/CV\.?\s*Alpharo Artha Jaya/i).first()).toBeVisible();
    await expect(page.getByRole('navigation', { name: 'Navigasi portal publik' })).toBeVisible();
    await expect(page.locator('header.company-portal-header').getByRole('link', { name: /^Masuk$/i })).toBeVisible();
    await expect(page.getByRole('button', { name: /^Keluar$/i })).toHaveCount(0);
  });

  test('[TC.Port.001.002] Katalog produk publik dapat diakses dan menampilkan SKU aktif melalui API & UI', async ({ page }) => {
    await page.goto('/portal?tab=request');
    const catalog = await api(page, 'GET', '/public/catalog');
    expect(catalog.status).toBe(200);
    expect(Array.isArray(catalog.body.data)).toBeTruthy();
    await expect(page.getByText(/SKU Katalog Terhubung/i)).toBeVisible();
  });

  test('[TC.Port.002.001] Rekanan berhasil mengajukan kebutuhan barang secara mandiri melalui /api/public/orders & melihatnya di pelacakan', async ({ browser }, info) => {
    const wh = await openStaffPage(browser, info, 'WAREHOUSE', '/warehouse/products');
    const mkt = await openStaffPage(browser, info, 'MARKETING', '/marketing/clients');
    const prod = await ensureProduct(wh.page, { sell_price: 1200000, stock: 25 });
    const cust = await ensureCustomer(mkt.page);
    await Promise.all([wh.context.close(), mkt.context.close()]);

    const guest = await openGuestPage(browser, info, '/portal?tab=request');
    const created = await api(guest.page, 'POST', '/public/orders', {
      clientId: cust.id,
      clientName: cust.name,
      contactPerson: 'Ibu Sari Portal',
      phone: '081299990001',
      email: cust.email,
      address: cust.address,
      projectName: 'Pengadaan Alat Peraga Portal',
      items: [{ sku: prod.sku, name: prod.name, unit: prod.unit, qty: 2, price: prod.sell_price }],
    });
    expect([200, 201]).toContain(created.status);
    const orderNum = created.body?.data?.orderNumber || created.body?.data?.order_number;
    expect(orderNum).toBeTruthy();

    await guest.page.goto(`/portal?tab=tracking&order=${encodeURIComponent(orderNum)}`);
    await expect(guest.page.getByRole('main')).toContainText(orderNum);
    await guest.context.close();
  });

  test('[TC.Port.002.002] Portal publik tidak memiliki fitur Tambah Item Custom (R3) dan menolak item non-katalog atau email tidak valid (422)', async ({ browser }, info) => {
    const mkt = await openStaffPage(browser, info, 'MARKETING', '/marketing/clients');
    const cust = await ensureCustomer(mkt.page);
    await mkt.context.close();

    const guest = await openGuestPage(browser, info, '/portal?tab=request');
    await expect(guest.page.getByRole('button', { name: /Tambah Item Custom/i })).toHaveCount(0);
    const badEmpty = await api(guest.page, 'POST', '/public/orders', {
      clientName: 'Sekolah Tanpa Item',
      contactPerson: 'PIC Uji',
      phone: '0812000000',
      email: 'bukan-email',
      items: [],
    });
    expect(badEmpty.status).toBe(422);

    const badCustom = await api(guest.page, 'POST', '/public/orders', {
      clientId: cust.id,
      contactPerson: 'PIC Uji',
      phone: '0812000000',
      email: cust.email,
      projectName: 'Uji Non Katalog',
      items: [{ sku: 'CUSTOM-999', name: 'Barang Custom', unit: 'UNIT', qty: 1, price: 100000 }],
    });
    expect(badCustom.status).toBe(422);
    await guest.context.close();
  });

  test('[TC.Port.003.001] Pelacakan pesanan menyamarkan PII bagi publik anonim dan membuka detail tagihan penuh setelah verifikasi token pemesan', async ({ browser }, info) => {
    const wh = await openStaffPage(browser, info, 'WAREHOUSE', '/warehouse/products');
    const mkt = await openStaffPage(browser, info, 'MARKETING', '/marketing/orders');
    const fin = await openStaffPage(browser, info, 'FINANCE', '/finance/invoices');

    const prod = await ensureProduct(wh.page, { sell_price: 1500000, stock: 20 });
    const cust = await ensureCustomer(mkt.page);
    const ord = await createSubmittedOrder(mkt.page, cust, prod, { qty: 2 });
    await approveOrderAsDirector(browser, info, ord.orderNumber);

    const invCode = `INV-${uid('OP1')}`;
    const invRes = await api(fin.page, 'POST', `/orders/${ord.orderNumber}/invoice`, {
      invoiceNumber: invCode,
      invoiceDate: '2026-12-09',
      dueDate: '2026-12-16',
      paymentType: 'Penuh',
    });
    expect(invRes.status).toBe(200);
    const actualInvNumber = invRes.body.data.invoice.invoiceNumber;
    await deliverInvoice(fin.page, ord.orderNumber);
    const token = findInvoiceTokenInMailbox(cust.email, ord.orderNumber);
    expect(token).toBeTruthy();

    const guest = await openGuestPage(browser, info, '/portal?tab=tracking');
    await guest.page.getByRole('textbox', { name: 'Nomor Order, ID Proyek, atau Nomor Invoice' }).fill(ord.orderNumber);
    await guest.page.getByRole('button', { name: 'Cek Pesanan & Tagihan' }).click();

    // Tanpa token: status umum terlihat, PII instansi tersamarkan, dan gerbang verifikasi muncul
    await expect(guest.page.getByText('Verifikasi Akses Pemesan untuk Data Privat & Konfirmasi')).toBeVisible();
    await expect(guest.page.getByRole('main')).not.toContainText(cust.name);

    // Setelah verifikasi token resmi dari email: detail instansi & nomor invoice tampil penuh
    await guest.page.locator('#portal-verify-credential').fill(token);
    await guest.page.getByRole('button', { name: 'Verifikasi Akses Pemesan' }).click();

    await expect(guest.page.getByRole('main')).toContainText(cust.name);
    await expect(guest.page.getByRole('main')).toContainText(actualInvNumber);
    await expect(guest.page.getByText('Verifikasi Akses Pemesan untuk Data Privat & Konfirmasi')).toHaveCount(0);

    await Promise.all([wh.context.close(), mkt.context.close(), fin.context.close(), guest.context.close()]);
  });

  test('[TC.Port.003.002] Pencarian nomor order tidak terdaftar pada portal publik menampilkan pesan tidak ditemukan', async ({ page }) => {
    await page.goto('/portal?tab=tracking');
    await page.getByRole('textbox', { name: 'Nomor Order, ID Proyek, atau Nomor Invoice' }).fill('ORD-TIDAK-ADA-99999');
    await page.getByRole('button', { name: 'Cek Pesanan & Tagihan' }).click();
    await expect(page.getByRole('alert')).toBeVisible();
  });

  test('[TC.Port.004.001] Klien pada Portal Publik Opsi 1 dapat membuat instruksi VA dan mengunggah bukti transfer pembayaran', async ({ browser }, info) => {
    test.setTimeout(60000);
    const wh = await openStaffPage(browser, info, 'WAREHOUSE', '/warehouse/products');
    const mkt = await openStaffPage(browser, info, 'MARKETING', '/marketing/orders');
    const fin = await openStaffPage(browser, info, 'FINANCE', '/finance/invoices');

    const prod = await ensureProduct(wh.page, { sell_price: 1000000, stock: 20 });
    const cust = await ensureCustomer(mkt.page);
    const ord = await createSubmittedOrder(mkt.page, cust, prod, { qty: 2 });
    await approveOrderAsDirector(browser, info, ord.orderNumber);

    expect((await api(fin.page, 'POST', `/orders/${ord.orderNumber}/invoice`, {
      invoiceNumber: `INV-${uid('PAY')}`,
      invoiceDate: '2026-12-09',
      dueDate: '2026-12-16',
      paymentType: 'Penuh',
    })).status).toBe(200);
    await deliverInvoice(fin.page, ord.orderNumber);
    const token = findInvoiceTokenInMailbox(cust.email, ord.orderNumber);
    expect(token).toBeTruthy();

    const guest = await openGuestPage(
      browser,
      info,
      `/portal?tab=tracking&order=${encodeURIComponent(ord.orderNumber)}&token=${encodeURIComponent(token)}`,
    );
    await guest.page.getByRole('button', { name: 'Bayar dengan VA' }).click();
    await guest.page.locator('input[type=file][name=proof]').setInputFiles({
      name: 'bukti-transfer-portal.png',
      mimeType: 'image/png',
      buffer: ONE_PIXEL_PNG,
    });
    await guest.page.getByRole('button', { name: 'Kirim bukti pembayaran' }).click();
    await expect(guest.page.getByRole('img', { name: 'Bukti pembayaran yang diunggah' })).toBeVisible();

    await Promise.all([wh.context.close(), mkt.context.close(), fin.context.close(), guest.context.close()]);
  });

  test('[TC.Port.004.002] Permintaan bayar pada order yang belum diterbitkan invoicenya ditolak oleh sistem', async ({ browser }, info) => {
    const wh = await openStaffPage(browser, info, 'WAREHOUSE', '/warehouse/products');
    const mkt = await openStaffPage(browser, info, 'MARKETING', '/marketing/orders');
    const prod = await ensureProduct(wh.page, { sell_price: 1000000, stock: 20 });
    const cust = await ensureCustomer(mkt.page);
    const ord = await createSubmittedOrder(mkt.page, cust, prod, { qty: 2 });

    const guest = await openGuestPage(browser, info, '/portal?tab=tracking');
    const payRes = await api(guest.page, 'POST', `/public/orders/${ord.orderNumber}/pay`, { method: 'VA' });
    expect(payRes.ok).toBeFalsy();
    expect([400, 403, 409, 422]).toContain(payRes.status);

    await Promise.all([wh.context.close(), mkt.context.close(), guest.context.close()]);
  });

  test('[TC.Port.004.003] Unggah bukti transfer dengan format file non-gambar/tidak diizinkan ditolak', async ({ browser }, info) => {
    const wh = await openStaffPage(browser, info, 'WAREHOUSE', '/warehouse/products');
    const mkt = await openStaffPage(browser, info, 'MARKETING', '/marketing/orders');
    const fin = await openStaffPage(browser, info, 'FINANCE', '/finance/invoices');
    const prod = await ensureProduct(wh.page, { sell_price: 1000000, stock: 20 });
    const cust = await ensureCustomer(mkt.page);
    const ord = await createSubmittedOrder(mkt.page, cust, prod, { qty: 1 });
    await approveOrderAsDirector(browser, info, ord.orderNumber);

    expect((await api(fin.page, 'POST', `/orders/${ord.orderNumber}/invoice`, {
      invoiceNumber: `INV-${uid('BAD')}`,
      invoiceDate: '2026-12-09',
      dueDate: '2026-12-16',
      paymentType: 'Penuh',
    })).status).toBe(200);
    await deliverInvoice(fin.page, ord.orderNumber);
    const token = findInvoiceTokenInMailbox(cust.email, ord.orderNumber);
    expect(token).toBeTruthy();

    const guest = await openGuestPage(browser, info, `/portal?tab=tracking&order=${encodeURIComponent(ord.orderNumber)}`);
    // Tanpa token ditolak 403 (anti-BOLA)
    const unauthRes = await guest.page.request.post(`/api/public/orders/${encodeURIComponent(ord.orderNumber)}/proof`, {
      multipart: {
        proof: { name: 'malicious.txt', mimeType: 'text/plain', buffer: ONE_PIXEL_JPEG_FAKE_TEXT },
      },
      headers: { Accept: 'application/json' },
    });
    expect(unauthRes.status()).toBe(403);

    // Dengan token valid, file non-gambar ditolak validasi 422
    const res = await guest.page.request.post(`/api/public/orders/${encodeURIComponent(ord.orderNumber)}/proof`, {
      multipart: {
        proof: {
          name: 'malicious.txt',
          mimeType: 'text/plain',
          buffer: ONE_PIXEL_JPEG_FAKE_TEXT,
        },
      },
      headers: { Accept: 'application/json', 'X-Customer-Access-Token': token },
    });
    expect(res.status()).toBe(422);

    await Promise.all([wh.context.close(), mkt.context.close(), fin.context.close(), guest.context.close()]);
  });

  test('[TC.Port.005.001] Klien mengonfirmasi penerimaan barang setelah pengiriman Warehouse dan status terkunci selesai', async ({ browser }, info) => {
    test.setTimeout(90000);
    const wh = await openStaffPage(browser, info, 'WAREHOUSE', '/warehouse/products');
    const mkt = await openStaffPage(browser, info, 'MARKETING', '/marketing/orders');
    const fin = await openStaffPage(browser, info, 'FINANCE', '/finance/invoices');
    const adm = await openStaffPage(browser, info, 'ADMINISTRASI', '/administration/spj');

    const prod = await ensureProduct(wh.page, { sell_price: 1000000, stock: 20 });
    const cust = await ensureCustomer(mkt.page);
    const ord = await createSubmittedOrder(mkt.page, cust, prod, { qty: 2 });
    await approveOrderAsDirector(browser, info, ord.orderNumber);

    const invCode = `INV-${uid('RCP')}`;
    const inv = await api(fin.page, 'POST', `/orders/${ord.orderNumber}/invoice`, {
      invoiceNumber: invCode,
      invoiceDate: '2026-12-09',
      dueDate: '2026-12-16',
      paymentType: 'Penuh',
    });
    expect(inv.status).toBe(200);
    await deliverInvoice(fin.page, ord.orderNumber);
    await settleOrderWithProof(browser, info, fin.page, ord.orderNumber, inv.body.data.invoice);

    const spjList = await api(adm.page, 'GET', '/spj/projects');
    const spj = spjList.body.data.find((p) => p.metadata?.source_order_number === ord.orderNumber);
    for (const k of ['spk', 'faktur', 'kuitansi']) {
      expect((await api(adm.page, 'POST', `/spj/projects/${spj.project_id}/documents/${k}/generate`)).status).toBe(200);
    }
    expect((await api(adm.page, 'PUT', `/spj/projects/${spj.project_id}/documents/surat_jalan`, {
      doc_number: `SJ-${uid('RC')}`,
      form_data: { doc_number: `SJ-${uid('RC')}`, nama_supir: 'Hendra Wijaya' },
    })).status).toBe(200);
    expect((await api(adm.page, 'POST', `/spj/projects/${spj.project_id}/documents/surat_jalan/generate`)).status).toBe(200);
    const docs = await api(adm.page, 'GET', `/spj/projects/${spj.project_id}/documents`);
    if (!docs.body.readiness?.ready) {
      expect((await api(adm.page, 'POST', `/spj/projects/${spj.project_id}/mark-ready`)).status).toBe(200);
    }

    expect((await api(wh.page, 'POST', `/warehouse/orders/${ord.orderNumber}/ship`, {
      destination_address: cust.address,
    })).status).toBe(201);

    const token = findInvoiceTokenInMailbox(cust.email, ord.orderNumber);
    expect(token).toBeTruthy();

    const guest = await openGuestPage(
      browser,
      info,
      `/portal?tab=tracking&order=${encodeURIComponent(ord.orderNumber)}&token=${encodeURIComponent(token)}`,
    );
    const confirmBtn = guest.page.getByRole('button', { name: 'Konfirmasi Barang Diterima' });
    await expect(confirmBtn).toBeVisible();
    await confirmBtn.click();

    const dlg = guest.page.getByRole('dialog', { name: 'Konfirmasi Penerimaan Barang oleh Pemesan' });
    await dlg.locator('#receipt-name').fill('Bpk. Heru Sarpras');
    await dlg.locator('#receipt-photo').setInputFiles({
      name: 'bukti-terima-klien.png',
      mimeType: 'image/png',
      buffer: ONE_PIXEL_PNG,
    });
    const notesField = dlg.locator('textarea').first();
    if (await notesField.count()) {
      await notesField.fill('Barang lengkap & utuh sesuai surat jalan.');
    }
    await dlg.getByRole('button', { name: 'Simpan Konfirmasi Penerimaan' }).click();
    await expect(dlg).toHaveCount(0);
    await expect(guest.page.getByRole('button', { name: 'Konfirmasi Barang Diterima' })).toHaveCount(0);
    await expect(guest.page.getByText('Bpk. Heru Sarpras', { exact: true }).first()).toBeVisible();

    await Promise.all([wh.context.close(), mkt.context.close(), fin.context.close(), adm.context.close(), guest.context.close()]);
  });

  test('[TC.Port.005.002] Konfirmasi penerimaan barang sebelum pesanan dikirim Warehouse ditolak sistem', async ({ browser }, info) => {
    const wh = await openStaffPage(browser, info, 'WAREHOUSE', '/warehouse/products');
    const mkt = await openStaffPage(browser, info, 'MARKETING', '/marketing/orders');
    const prod = await ensureProduct(wh.page, { sell_price: 1000000, stock: 20 });
    const cust = await ensureCustomer(mkt.page);
    const ord = await createSubmittedOrder(mkt.page, cust, prod, { qty: 1 });

    const guest = await openGuestPage(browser, info, '/portal?tab=tracking');
    const res = await api(guest.page, 'POST', `/public/orders/${ord.orderNumber}/confirm-receipt`, {
      recipient_name: 'Belum Dikirim',
      receipt_notes: 'Harus ditolak',
    });
    expect(res.ok).toBeFalsy();
    expect([400, 403, 409, 422]).toContain(res.status);

    await Promise.all([wh.context.close(), mkt.context.close(), guest.context.close()]);
  });

  test('[TC.Port.006.001] Tautan akses invoice resmi (/invoice-access/{token}) dengan token valid menampilkan detail tagihan', async ({ browser }, info) => {
    const wh = await openStaffPage(browser, info, 'WAREHOUSE', '/warehouse/products');
    const mkt = await openStaffPage(browser, info, 'MARKETING', '/marketing/orders');
    const fin = await openStaffPage(browser, info, 'FINANCE', '/finance/invoices');

    const prod = await ensureProduct(wh.page, { sell_price: 1000000, stock: 20 });
    const cust = await ensureCustomer(mkt.page);
    const ord = await createSubmittedOrder(mkt.page, cust, prod, { qty: 1 });
    await approveOrderAsDirector(browser, info, ord.orderNumber);
    const invCode = `INV-${uid('TOK')}`;
    const invRes = await api(fin.page, 'POST', `/orders/${ord.orderNumber}/invoice`, {
      invoiceNumber: invCode,
      invoiceDate: '2026-12-09',
      dueDate: '2026-12-16',
      paymentType: 'Penuh',
    });
    expect(invRes.status).toBe(200);
    const actualInvNumber = invRes.body.data.invoice.invoiceNumber;
    await deliverInvoice(fin.page, ord.orderNumber);

    const token = findInvoiceTokenInMailbox(cust.email, ord.orderNumber);
    expect(token).toBeTruthy();

    const guest = await openGuestPage(browser, info);
    const resp = await guest.page.goto(`/invoice-access/${token}`);
    expect(resp.status()).toBe(200);
    await expect(guest.page.locator('body')).toContainText(actualInvNumber);

    await Promise.all([wh.context.close(), mkt.context.close(), fin.context.close(), guest.context.close()]);
  });

  test('[TC.Port.006.002] Tautan akses invoice dengan token palsu atau dicabut mengembalikan 404', async ({ page }) => {
    const resp = await page.goto('/invoice-access/' + 'a'.repeat(64));
    expect(resp.status()).toBe(404);
  });
});
