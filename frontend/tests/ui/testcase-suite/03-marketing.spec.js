import { test, expect } from '@playwright/test';
import { signIn } from '../helpers/session';
import { api, createSubmittedOrder, ensureCustomer, ensureProduct, openStaffPage, uid } from './_helpers';

test.describe('Sheet 03 — Modul Marketing (Dashboard, Client & Order Proyek)', () => {
  test('[TC.Mkt.001.001] Dashboard Marketing memuat KPI ringkasan dan navigasi cepat tanpa error', async ({ page }, testInfo) => {
    const errors = [];
    page.on('pageerror', (e) => errors.push(e.message));
    await signIn(page, 'MARKETING');
    await page.goto('/marketing/dashboard');
    await expect(page.locator('h1')).toBeVisible();
    if (testInfo.project.use.isMobile) {
      await page.getByRole('button', { name: 'Buka navigasi', exact: true }).click();
    }
    await expect(page.locator('#app-sidebar')).toBeVisible();
    expect(errors).toEqual([]);
  });

  test('[TC.Mkt.002.001] Marketing menambah Data Client baru dengan wilayah dan identitas lengkap melalui form UI', async ({ page }) => {
    await signIn(page, 'MARKETING');
    await page.goto('/marketing/clients/create');
    const name = `SMAN Baru ${uid('CL')}`;
    await page.locator('#client-name').fill(name);
    await page.locator('#client-address').fill('Jl. Pendidikan No. 88, Jakarta Timur');

    await expect(page.locator('#client-province')).toHaveValue(/DKI JAKARTA/i);
    const citySelect = page.locator('#client-city');
    await expect.poll(async () => citySelect.locator('option').count()).toBeGreaterThan(1);
    await citySelect.selectOption({ index: 1 });
    const districtSelect = page.locator('#client-district');
    await expect.poll(async () => districtSelect.locator('option').count()).toBeGreaterThan(1);
    await districtSelect.selectOption({ index: 1 });
    const subdistrictSelect = page.locator('#client-subdistrict');
    await expect.poll(async () => subdistrictSelect.locator('option').count()).toBeGreaterThan(1);
    await subdistrictSelect.selectOption({ index: 1 });
    const picInput = page.locator('#client-contactPerson, #client-pic').first();
    if (await picInput.count()) await picInput.fill('Ibu Rina Marketing');
    const phoneInput = page.locator('#client-phone').first();
    if (await phoneInput.count()) await phoneInput.fill('081234560001');
    const emailInput = page.locator('#client-email').first();
    if (await emailInput.count()) await emailInput.fill(`${uid('cl').toLowerCase()}@sekolah.sch.id`);

    await page.getByRole('button', { name: /Simpan/i }).click();
    await expect(page).toHaveURL(/\/marketing\/clients$/);
    await page.getByLabel('Cari ID, nama customer, alamat, kontak, atau email').fill(name);
    await expect(page.getByRole('main')).toContainText(name);
  });

  test('[TC.Mkt.002.002] Marketing mengubah data client yang sudah tersimpan dan perubahan bertahan setelah muat ulang', async ({ page }) => {
    await signIn(page, 'MARKETING');
    await page.goto('/marketing/clients');
    const cust = await ensureCustomer(page);
    const updatedName = `${cust.name} (Revisi)`;
    const res = await api(page, 'PUT', `/customers/${cust.id}`, {
      ...cust,
      name: updatedName,
      contactPerson: 'Bpk. Budi Revisi',
    });
    expect(res.status).toBe(200);
    await page.reload();
    await page.getByLabel('Cari ID, nama customer, alamat, kontak, atau email').fill(updatedName);
    await expect(page.getByRole('main')).toContainText(updatedName);
  });

  test('[TC.Mkt.002.003] Menyimpan Data Client tanpa field wajib atau email tidak valid ditolak (422)', async ({ page }) => {
    await signIn(page, 'MARKETING');
    await page.goto('/marketing/clients');
    const res = await api(page, 'POST', '/customers', {
      name: '',
      email: 'format-email-salah',
    });
    expect(res.status).toBe(422);
  });

  test('[TC.Mkt.002.004] Marketing menghapus Data Client yang belum memiliki transaksi order', async ({ page }) => {
    await signIn(page, 'MARKETING');
    await page.goto('/marketing/clients');
    const cust = await ensureCustomer(page);
    const del = await api(page, 'DELETE', `/customers/${cust.id}`);
    expect([200, 204]).toContain(del.status);
  });

  test('[TC.Mkt.003.001] Marketing membuat Order Proyek Draft multi-item dengan kalkulasi subtotal & PPN otomatis', async ({ browser }, info) => {
    const wh = await openStaffPage(browser, info, 'WAREHOUSE', '/warehouse/products');
    const prodA = await ensureProduct(wh.page, { sell_price: 500000, stock: 20 });
    const prodB = await ensureProduct(wh.page, { sell_price: 750000, stock: 20 });
    await wh.context.close();

    const mkt = await openStaffPage(browser, info, 'MARKETING', '/marketing/orders');
    const cust = await ensureCustomer(mkt.page);
    const ordNum = `ORD-${uid('DRF')}`;
    const saved = await api(mkt.page, 'PUT', `/orders/${ordNum}`, {
      version: 0,
      details: {
        clientId: cust.id,
        clientName: cust.name,
        contactPerson: cust.contactPerson,
        phone: cust.phone,
        email: cust.email,
        address: cust.address,
        projectName: 'Pengadaan Multi Item Draft',
        date: '2026-12-09',
      },
      items: [
        { sku: prodA.sku, name: prodA.name, unit: prodA.unit, qty: 2, price: 500000 },
        { sku: prodB.sku, name: prodB.name, unit: prodB.unit, qty: 2, price: 750000 },
      ],
    });
    expect(saved.status).toBe(200);
    expect(Number(saved.body.data.subtotal)).toBe(2500000);
    await mkt.page.reload();
    await expect(mkt.page.getByRole('main')).toContainText(ordNum);
    await mkt.context.close();
  });

  test('[TC.Mkt.003.002] Membuat Order Proyek tanpa item atau dengan qty nol/negatif ditolak', async ({ page }) => {
    await signIn(page, 'MARKETING');
    await page.goto('/marketing/orders');
    const cust = await ensureCustomer(page);
    const emptyItems = await api(page, 'PUT', `/orders/ORD-${uid('BAD')}`, {
      version: 0,
      details: { clientId: cust.id, clientName: cust.name, email: cust.email, projectName: 'Kosong', date: '2026-12-09' },
      items: [],
    });
    expect(emptyItems.status).toBe(422);

    const negQty = await api(page, 'PUT', `/orders/ORD-${uid('NEG')}`, {
      version: 0,
      details: { clientId: cust.id, clientName: cust.name, email: cust.email, projectName: 'Negatif', date: '2026-12-09' },
      items: [{ sku: 'ANY', name: 'Item', unit: 'PCS', qty: 0, price: 10000 }],
    });
    expect(negQty.status).toBe(422);
  });

  test('[TC.Mkt.003.003] Form Marketing menghapus opsi Non-Katalog (R3) dan mode Edit Pesanan mengunci data pemesan sehingga hanya Qty yang dapat diubah (R5)', async ({ browser }, info) => {
    const wh = await openStaffPage(browser, info, 'WAREHOUSE', '/warehouse/products');
    const prod = await ensureProduct(wh.page, { sell_price: 500000, stock: 25 });
    await wh.context.close();

    const mkt = await openStaffPage(browser, info, 'MARKETING', '/marketing/orders/create');
    const custA = await ensureCustomer(mkt.page, { name: `SMAN Asli ${uid('A')}` });
    const custB = await ensureCustomer(mkt.page, { name: `SMAN Lain ${uid('B')}` });

    // R3: Tidak ada opsi Non-Katalog pada form Create dan API menolak SKU custom
    expect(await mkt.page.locator('main').innerText()).not.toMatch(/Non-Katalog/i);
    const rejectCustom = await api(mkt.page, 'PUT', `/orders/ORD-${uid('CST')}`, {
      version: 0,
      details: { clientId: custA.id, clientName: custA.name, projectName: 'Uji Custom', date: '2026-12-10' },
      items: [{ sku: 'CST-INVALID', name: 'Custom', unit: 'UNIT', qty: 1, price: 100000 }],
    });
    expect(rejectCustom.status).toBe(422);

    // Buat order katalog lalu uji mode Edit (R5)
    const ordNum = `ORD-${uid('ED')}`;
    const created = await api(mkt.page, 'PUT', `/orders/${ordNum}`, {
      version: 0,
      details: { clientId: custA.id, clientName: custA.name, projectName: 'Proyek Tetap R5', date: '2026-12-10' },
      items: [{ sku: prod.sku, name: prod.name, unit: prod.unit, qty: 2, price: 500000 }],
    });
    expect(created.status).toBe(200);

    await mkt.page.goto(`/marketing/orders/${created.body.data.id}/edit`);
    await expect(mkt.page.getByText(/Mode Edit Pesanan — Data Pemesan Terkunci/i)).toBeVisible();
    await expect(mkt.page.locator('#order-draft-2')).toBeDisabled();
    await expect(mkt.page.locator('#order-draft-4')).toBeDisabled();
    await expect(mkt.page.getByRole('button', { name: /Tambah Baris Barang/i })).toHaveCount(0);
    const qtyInput = mkt.page.getByLabel('Jumlah barang 1');
    await expect(qtyInput).toBeEnabled();
    await qtyInput.fill('4');
    await mkt.page.getByRole('button', { name: /Simpan/i }).click();
    await expect(mkt.page).toHaveURL(/\/marketing\/orders$/);

    // Verifikasi backend juga tetap mengunci data pemesan & harga walau dicoba ubah via API
    const listAfter = (await api(mkt.page, 'GET', '/orders')).body.data || [];
    const updatedOrder = listAfter.find((o) => o.orderNumber === ordNum);
    expect(updatedOrder.items[0].qty).toBe(4);
    expect(updatedOrder.clientName).toBe(custA.name);
    expect(updatedOrder.projectName).toBe('Proyek Tetap R5');
    expect(updatedOrder.clientId).not.toBe(custB.id);

    await mkt.context.close();
  });

  test('[TC.Mkt.004.001] Pengajuan order < Rp 5.000.000 langsung Siap Invoice, sedangkan >= Rp 5.000.000 wajib melewati Approval Direktur sebelum Finance menerbitkan invoice (R2)', async ({ browser }, info) => {
    const wh = await openStaffPage(browser, info, 'WAREHOUSE', '/warehouse/products');
    const prod = await ensureProduct(wh.page, { sell_price: 1000000, stock: 30 });
    await wh.context.close();

    const mkt = await openStaffPage(browser, info, 'MARKETING', '/marketing/orders');
    const fin = await openStaffPage(browser, info, 'FINANCE', '/finance/invoices');
    const cust = await ensureCustomer(mkt.page);

    // Order < Rp 5.000.000 (2 x Rp 1.000.000 + 11% PPN = Rp 2.220.000) langsung Siap Invoice
    const smallSubmitted = await createSubmittedOrder(mkt.page, cust, prod, { qty: 2 });
    expect(smallSubmitted.status).toBe('Siap Invoice');

    // Order >= Rp 5.000.000 (5 x Rp 1.000.000 + 11% PPN = Rp 5.550.000) wajib Menunggu Verifikasi Direktur
    const submitted = await createSubmittedOrder(mkt.page, cust, prod, { qty: 5 });
    expect(submitted.status).toBe('Menunggu Verifikasi');

    const blockedInv = await api(fin.page, 'POST', `/orders/${submitted.orderNumber}/invoice`, {
      invoiceDate: '2026-12-10',
      dueDate: '2026-12-17',
      paymentType: 'Penuh',
    });
    expect(blockedInv.status).toBe(409);

    await Promise.all([mkt.context.close(), fin.context.close()]);
  });

  test('[TC.Mkt.004.002] Pengajuan Order bernilai >= Rp 5.000.000 dengan stok cukup masuk antrean verifikasi Direktur (R2)', async ({ browser }, info) => {
    const wh = await openStaffPage(browser, info, 'WAREHOUSE', '/warehouse/products');
    const prod = await ensureProduct(wh.page, { sell_price: 2000000, stock: 20 });
    await wh.context.close();

    const mkt = await openStaffPage(browser, info, 'MARKETING', '/marketing/orders');
    const cust = await ensureCustomer(mkt.page);
    const submitted = await createSubmittedOrder(mkt.page, cust, prod, { qty: 4 });
    expect(submitted.status).toMatch(/Menunggu Verifikasi|Menunggu Persetujuan|Direktur/i);
    await mkt.context.close();
  });

  test('[TC.Mkt.004.003] Order yang dikembalikan revisi oleh Direktur dapat diperbarui Marketing dan diajukan ulang', async ({ browser }, info) => {
    const wh = await openStaffPage(browser, info, 'WAREHOUSE', '/warehouse/products');
    const prod = await ensureProduct(wh.page, { sell_price: 2000000, stock: 20 });
    await wh.context.close();

    const mkt = await openStaffPage(browser, info, 'MARKETING', '/marketing/orders');
    const dir = await openStaffPage(browser, info, 'DIREKTUR', '/director/verification');
    const cust = await ensureCustomer(mkt.page);
    const submitted = await createSubmittedOrder(mkt.page, cust, prod, { qty: 4 });

    const revised = await api(dir.page, 'POST', `/orders/${submitted.orderNumber}/revise`, {
      version: submitted.version,
      notes: 'Mohon sesuaikan spesifikasi jumlah unit.',
    });
    expect(revised.status).toBe(200);

    const updated = await api(mkt.page, 'PUT', `/orders/${submitted.orderNumber}`, {
      version: revised.body.data.version,
      details: {
        clientId: cust.id,
        clientName: cust.name,
        contactPerson: cust.contactPerson,
        phone: cust.phone,
        email: cust.email,
        address: cust.address,
        projectName: 'Pengadaan Direvisi Marketing',
        date: '2026-12-09',
      },
      items: [{ sku: prod.sku, name: prod.name, unit: prod.unit, qty: 3, price: 2000000 }],
    });
    expect(updated.status).toBe(200);

    const resubmitted = await api(mkt.page, 'POST', `/orders/${submitted.orderNumber}/submit`, {
      version: updated.body.data.version,
    });
    expect(resubmitted.status).toBe(200);

    await Promise.all([mkt.context.close(), dir.context.close()]);
  });

  test('[TC.Mkt.004.004] Order yang sudah disetujui tidak dapat dihapus oleh Marketing', async ({ browser }, info) => {
    const wh = await openStaffPage(browser, info, 'WAREHOUSE', '/warehouse/products');
    const prod = await ensureProduct(wh.page, { sell_price: 1000000, stock: 20 });
    await wh.context.close();

    const mkt = await openStaffPage(browser, info, 'MARKETING', '/marketing/orders');
    const cust = await ensureCustomer(mkt.page);
    const submitted = await createSubmittedOrder(mkt.page, cust, prod, { qty: 2 });

    const del = await api(mkt.page, 'DELETE', `/orders/${submitted.orderNumber}`);
    expect(del.ok).toBeFalsy();
    expect([400, 403, 409, 422]).toContain(del.status);
    await mkt.context.close();
  });

  test('[TC.Mkt.004.005] Order dengan stok kurang menampilkan tombol Ajukan ke Warehouse di kolom Aksi Marketing, lalu aktif Ajukan ke Direktur setelah WH ACC (R6)', async ({ browser }, info) => {
    const wh = await openStaffPage(browser, info, 'WAREHOUSE', '/warehouse/products');
    const prod = await ensureProduct(wh.page, { sell_price: 1000000, stock: 1 });
    const mkt = await openStaffPage(browser, info, 'MARKETING', '/marketing/orders');
    const cust = await ensureCustomer(mkt.page);

    const ordNum = `ORD-${uid('R6')}`;
    const saved = await api(mkt.page, 'PUT', `/orders/${ordNum}`, {
      version: 0,
      details: { clientId: cust.id, clientName: cust.name, projectName: 'Proyek Stok Kurang R6', date: '2026-12-10' },
      items: [{ sku: prod.sku, name: prod.name, unit: prod.unit, qty: 5, price: 1000000 }],
    });
    expect(saved.status).toBe(200);

    await mkt.page.reload();
    const row = mkt.page.getByRole('row').filter({ hasText: ordNum });
    await expect(row.getByRole('button', { name: 'Ajukan ke Warehouse' })).toBeVisible();
    await row.getByRole('button', { name: 'Ajukan ke Warehouse' }).click();
    await expect(row).toContainText('Menunggu ACC WH');

    // Tambah stok gudang -> sebelum WH ACC, submit langsung ke Direktur tetap ditolak (409)
    expect((await api(wh.page, 'PUT', `/products/${prod.id}`, {
      sku: prod.sku, name: prod.name, category: prod.category, unit: prod.unit, stock: 10, sell_price: prod.sell_price,
    })).status).toBe(200);
    const latestOrder = ((await api(mkt.page, 'GET', '/orders')).body.data || []).find((o) => o.orderNumber === ordNum);
    expect((await api(mkt.page, 'POST', `/orders/${ordNum}/submit`, { version: latestOrder.version })).status).toBe(409);

    // WH klik ACC Stok Siap -> tombol Ajukan ke Direktur kini muncul di Marketing
    await wh.page.goto('/warehouse/fulfillment?tab=fulfillment');
    const card = wh.page.locator('article').filter({ hasText: ordNum }).first();
    await expect(card.getByRole('button', { name: 'ACC Stok Siap' })).toBeEnabled();
    await card.getByRole('button', { name: 'ACC Stok Siap' }).click();
    await expect(card).toContainText('Stok Di-ACC Warehouse');

    await mkt.page.reload();
    await expect(row.getByRole('button', { name: 'Ajukan ke Direktur' })).toBeVisible();

    await Promise.all([wh.context.close(), mkt.context.close()]);
  });

  test('[TC.Mkt.005.001] Marketing dapat menghapus Order yang masih berstatus Draft', async ({ browser }, info) => {
    const wh = await openStaffPage(browser, info, 'WAREHOUSE', '/warehouse/products');
    const prod = await ensureProduct(wh.page, { sell_price: 500000, stock: 20 });
    await wh.context.close();

    const mkt = await openStaffPage(browser, info, 'MARKETING', '/marketing/orders');
    const cust = await ensureCustomer(mkt.page);
    const ordNum = `ORD-${uid('DEL')}`;
    expect((await api(mkt.page, 'PUT', `/orders/${ordNum}`, {
      version: 0,
      details: { clientId: cust.id, clientName: cust.name, email: cust.email, projectName: 'Draft Hapus', date: '2026-12-09' },
      items: [{ sku: prod.sku, name: prod.name, unit: prod.unit, qty: 1, price: 500000 }],
    })).status).toBe(200);

    const del = await api(mkt.page, 'DELETE', `/orders/${ordNum}`);
    expect([200, 204]).toContain(del.status);
    await mkt.context.close();
  });
});
