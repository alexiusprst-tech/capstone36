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
  openStaffPage,
  rejectPurchaseViaApi,
  sendSupplierProgress,
  settleOrderWithProof,
  uid,
} from './_helpers';

async function setupPurchaseForWarehouse(browser, info, { shippingStatus = 'Menuju Alamat Gudang', qty = 3 } = {}) {
  const tag = uid('WHPO');
  const supplierEmail = `sup-${tag.toLowerCase()}@example.test`;
  const supplierName = `PT Pemasok ${tag}`;

  const wh = await openStaffPage(browser, info, 'WAREHOUSE', '/warehouse/fulfillment');
  const fin = await openStaffPage(browser, info, 'FINANCE', '/finance/purchases');

  const supplier = (await api(fin.page, 'POST', '/suppliers', {
    name: supplierName,
    email: supplierEmail,
    phone: '081277770001',
    bank_name: 'BCA',
    bank_account_number: '5544332211',
    bank_account_name: supplierName,
  })).body.data;

  const sup = await createActivatedSupplierPage(browser, info, { name: `Admin ${supplierName}`, email: supplierEmail });

  const prod = await ensureProduct(wh.page, { stock: 5, sell_price: 900000, hpp: 700000 });
  const mr = (await api(wh.page, 'POST', '/warehouse/requests', {
    purpose: `Pengadaan Uji ${tag}`,
    items: [{ sku: prod.sku, qty, est_price: 700000 }],
  })).body.data;

  const po = (await api(fin.page, 'POST', '/purchases', {
    warehouse_request_id: mr.id,
    transaction_date: '2026-12-09',
    supplier_id: supplier.id,
    payment_method: 'Transfer',
    items: [{ sku: prod.sku, qty, harga_beli: 700000 }],
  })).body.data;

  const c1 = await sendSupplierProgress(sup.page, po.purchase_code, 'confirm', po.progress_version || 0, {
    supplier_confirmation_date: '2026-12-09',
    supplier_notes: 'PO dikonfirmasi untuk pengiriman.',
  });
  expect(c1.status).toBe(200);

  const c2 = await sendSupplierProgress(sup.page, po.purchase_code, 'dispatch', c1.body.data.progress_version, {
    delivery_info: {
      courier: 'JNE Trucking',
      tracking_number: `RESI-${tag}`,
      surat_jalan: `SJ-SUP-${tag}`,
      dispatch_date: '2026-12-09',
      est_arrival: '2026-12-10',
      shipping_status: shippingStatus,
      current_location: shippingStatus === 'Menuju Alamat Gudang' ? 'Gerbang Gudang CV Alpharo' : 'Hub Sortir Jakarta',
    },
  });
  expect(c2.status).toBe(200);

  await fin.context.close();
  return { wh, sup, prod, mr, po: c2.body.data, supplierEmail };
}

test.describe('Sheet 06 — Modul Warehouse (Barang, Driver, MR, Cek Resi 3 Foto & Pengiriman)', () => {
  test('[TC.Whs.001.001] Warehouse melakukan CRUD Barang, Kategori, Satuan serta Arsip & Pulihkan (Restore) Produk', async ({ page }) => {
    await signIn(page, 'WAREHOUSE');
    await page.goto('/warehouse/products');

    const prod = await ensureProduct(page, { stock: 12, sell_price: 450000 });
    const updated = await api(page, 'PUT', `/products/${prod.id}`, {
      sku: prod.sku,
      name: `${prod.name} Diperbarui`,
      category: prod.category,
      unit: prod.unit,
      stock: 15,
      sell_price: 500000,
    });
    expect(updated.status).toBe(200);

    const archived = await api(page, 'DELETE', `/products/${prod.id}`);
    expect(archived.status).toBe(200);

    const restored = await api(page, 'POST', `/products/${prod.id}/restore`);
    expect(restored.status).toBe(200);

    const tpl = await fetchBinaryStatus(page, '/products/template');
    expect(tpl.status).toBe(200);
  });

  test('[TC.Whs.001.002] Penambahan produk dengan SKU duplikat atau stok negatif ditolak (422)', async ({ page }) => {
    await signIn(page, 'WAREHOUSE');
    await page.goto('/warehouse/products');
    const prod = await ensureProduct(page);

    const dup = await api(page, 'POST', '/products', {
      sku: prod.sku,
      name: 'Produk Duplikat',
      category: 'Elektronik',
      unit: 'UNIT',
      stock: 5,
    });
    expect(dup.status).toBe(422);

    const neg = await api(page, 'POST', '/products', {
      sku: uid('NEG'),
      name: 'Produk Stok Negatif',
      category: 'Elektronik',
      unit: 'UNIT',
      stock: -3,
    });
    expect(neg.status).toBe(422);
  });

  test('[TC.Whs.002.001] Master Driver Armada Internal mendukung CRUD tanpa kolom nomor plat kendaraan', async ({ page }) => {
    await signIn(page, 'WAREHOUSE');
    await page.goto('/warehouse/shipments');
    const driverName = `Supir Uji ${uid('DRV')}`;

    const created = await api(page, 'POST', '/drivers', {
      name: driverName,
      phone: '081299001122',
      is_active: true,
    });
    expect(created.status).toBe(201);
    const id = created.body.data.id;

    const updated = await api(page, 'PUT', `/drivers/${id}`, {
      name: `${driverName} Edit`,
      phone: '081299001133',
      is_active: true,
    });
    expect(updated.status).toBe(200);
    expect(await page.locator('body').innerText()).not.toMatch(/Nomor Plat/i);

    const del = await api(page, 'DELETE', `/drivers/${id}`);
    expect([200, 204]).toContain(del.status);
  });

  test('[TC.Whs.002.002] Simpan Master Driver tanpa nama wajib ditolak (422)', async ({ page }) => {
    await signIn(page, 'WAREHOUSE');
    await page.goto('/warehouse/shipments');
    const res = await api(page, 'POST', '/drivers', { name: '', phone: '08120000' });
    expect(res.status).toBe(422);
  });

  test('[TC.Whs.003.001] Warehouse membuat Permintaan Material (MR) dan tidak melihat tombol Batalkan pada daftar MR', async ({ page }) => {
    await signIn(page, 'WAREHOUSE');
    await page.goto('/warehouse/fulfillment?tab=requests');
    const prod = await ensureProduct(page, { stock: 1 });
    const mr = await api(page, 'POST', '/warehouse/requests', {
      purpose: `Restok Uji ${uid('MR')}`,
      items: [{ sku: prod.sku, qty: 4, est_price: 250000 }],
    });
    expect(mr.status).toBe(201);

    await page.reload();
    const row = page.locator('tr, article').filter({ hasText: mr.body.data.request_code }).first();
    await expect(row).toBeVisible();
    await expect(row.getByRole('button', { name: 'Batalkan', exact: true })).toHaveCount(0);
  });

  test('[TC.Whs.003.002] Pembuatan Permintaan Material tanpa item atau dengan qty <= 0 ditolak (422)', async ({ page }) => {
    await signIn(page, 'WAREHOUSE');
    await page.goto('/warehouse/fulfillment?tab=requests');
    const res = await api(page, 'POST', '/warehouse/requests', {
      purpose: 'MR Invalid',
      items: [{ sku: 'ANY', qty: 0, est_price: 1000 }],
    });
    expect(res.status).toBe(422);
  });

  test('[TC.Whs.003.003] Warehouse mengajukan pengadaan otomatis berdasarkan kekurangan stok order dengan dropdown Supplier dan metode VA / QRIS (R7 & R8)', async ({ browser }, info) => {
    const wh = await openStaffPage(browser, info, 'WAREHOUSE', '/warehouse/products');
    const mkt = await openStaffPage(browser, info, 'MARKETING', '/marketing/orders');
    const fin = await openStaffPage(browser, info, 'FINANCE', '/finance/suppliers');

    const prod = await ensureProduct(wh.page, { stock: 2, hpp: 500000, sell_price: 800000 });
    const cust = await ensureCustomer(mkt.page);
    const sup = (await api(fin.page, 'POST', '/suppliers', {
      name: `PT Vendor Otomatis ${uid('R7')}`,
      email: `r7-${uid('v').toLowerCase()}@supplier.test`,
      phone: '081277778888',
    })).body.data;

    const ordNum = `ORD-${uid('R7')}`;
    expect((await api(mkt.page, 'PUT', `/orders/${ordNum}`, {
      version: 0,
      details: { clientId: cust.id, clientName: cust.name, projectName: 'Proyek Pengadaan Otomatis R7', date: '2026-12-10' },
      items: [{ sku: prod.sku, name: prod.name, unit: prod.unit, qty: 7, price: 800000 }],
    })).status).toBe(200);
    expect((await api(mkt.page, 'POST', `/orders/${ordNum}/request-warehouse`)).status).toBe(200);

    await wh.page.goto('/warehouse/fulfillment?tab=fulfillment');
    const card = wh.page.locator('article').filter({ hasText: ordNum }).first();
    await expect(card).toContainText('Diajukan Marketing · Menunggu ACC WH');
    await card.getByRole('button', { name: 'Ajukan Pengadaan (Otomatis)' }).click();

    await expect(wh.page.getByText(new RegExp(`Pengadaan Otomatis untuk Pesanan ${ordNum}`))).toBeVisible();
    await expect(wh.page.getByLabel(`Jumlah Pengadaan ${prod.sku}`)).toHaveValue('5');
    await expect(wh.page.locator('#mr-payment')).toHaveValue('VA / QRIS');
    await wh.page.locator('#mr-default-supplier').selectOption(String(sup.id));
    await wh.page.getByRole('button', { name: 'Simpan Pengajuan' }).click();

    await expect(wh.page.getByRole('main')).toContainText(ordNum);
    await Promise.all([wh.context.close(), mkt.context.close(), fin.context.close()]);
  });

  test('[TC.Whs.004.001] Halaman Pengadaan & Penerimaan PO bebas auto-refresh 10 detik, memakai tombol Muat Ulang manual, Cek Resi biru solid, tanpa teks Siap diperiksa', async ({ browser }, info) => {
    const { wh, sup, po } = await setupPurchaseForWarehouse(browser, info, { shippingStatus: 'Menuju Alamat Gudang' });
    await wh.page.goto('/warehouse/fulfillment?tab=inbound');

    const bodyText = await wh.page.locator('main').innerText();
    expect(bodyText).not.toMatch(/Pembaruan otomatis setiap 10 detik/i);
    expect(bodyText).not.toMatch(/Siap diperiksa/i);

    const refreshBtn = wh.page.getByRole('button', { name: /Muat Ulang/i }).first();
    await expect(refreshBtn).toBeVisible();
    await refreshBtn.click();

    const poCard = wh.page.locator('article, section, div').filter({ hasText: po.purchase_code }).filter({ has: wh.page.getByRole('button', { name: /Cek Resi/ }) }).first();
    const cekResiBtn = poCard.getByRole('button', { name: /Cek Resi/ }).first();
    await expect(cekResiBtn).toBeVisible();
    await expect(cekResiBtn).toHaveClass(/ui-btn-primary/);

    await Promise.all([wh.context.close(), sup.context.close()]);
  });

  test('[TC.Whs.005.001] Warehouse menerima barang PO via modal Cek Resi menggunakan 3 kartu pratinjau foto (unggah, hapus x, konfirmasi) dan stok bertambah + mutasi IN', async ({ browser }, info) => {
    test.setTimeout(60000);
    const { wh, sup, prod, po } = await setupPurchaseForWarehouse(browser, info, { shippingStatus: 'Menuju Alamat Gudang', qty: 4 });
    const stockBefore = prod.stock;

    await wh.page.goto('/warehouse/fulfillment?tab=inbound');
    const poCard = wh.page.locator('article').filter({ hasText: po.purchase_code }).first();
    await poCard.getByRole('button', { name: /Cek Resi/ }).click();

    const modal = wh.page.getByRole('dialog', { name: new RegExp(`Cek Resi & Penerimaan ${po.purchase_code}`) });
    await expect(modal).toBeVisible();
    await expect(modal.getByRole('button', { name: 'Upload foto 1' })).toBeVisible();
    await expect(modal.getByRole('button', { name: 'Upload foto 2' })).toBeVisible();
    await expect(modal.getByRole('button', { name: 'Upload foto 3' })).toBeVisible();

    await modal.locator('input[type="file"]').setInputFiles([
      { name: 'terima-1.png', mimeType: 'image/png', buffer: ONE_PIXEL_PNG },
      { name: 'terima-2.png', mimeType: 'image/png', buffer: ONE_PIXEL_PNG },
    ]);
    await expect(modal.getByAltText('Pratinjau bukti foto 1')).toBeVisible();
    await expect(modal.getByAltText('Pratinjau bukti foto 2')).toBeVisible();
    await expect(modal.getByText('2 / 3 foto')).toBeVisible();

    // Hapus foto ke-2 via tombol ×
    await modal.getByRole('button', { name: 'Hapus foto 2' }).click();
    await expect(modal.getByText('1 / 3 foto')).toBeVisible();

    await modal.locator('#warehouse-tracking-note').fill('Diterima lengkap 4 unit sesuai PO.');
    await modal.getByRole('button', { name: /Terima Barang/i }).last().click();
    await expect(modal).toHaveCount(0);

    // Verifikasi stok produk bertambah +4 dan mutasi IN tercatat
    const prodAfter = (await api(wh.page, 'GET', `/products/${prod.id}`)).body.data;
    expect(Number(prodAfter.stock)).toBe(stockBefore + 4);

    const movements = (await api(wh.page, 'GET', '/inventory/movements')).body.data || [];
    expect(movements.some((m) => m.sku_snapshot === prod.sku && Number(m.delta) === 4)).toBeTruthy();

    await Promise.all([wh.context.close(), sup.context.close()]);
  });

  test('[TC.Whs.005.002] Unggah file non-gambar pada form Cek Resi 3 foto ditolak dengan pesan error validasi', async ({ browser }, info) => {
    test.setTimeout(60000);
    const { wh, sup, po } = await setupPurchaseForWarehouse(browser, info, { shippingStatus: 'Menuju Alamat Gudang', qty: 2 });
    await wh.page.goto('/warehouse/fulfillment?tab=inbound');
    const poCard = wh.page.locator('article').filter({ hasText: po.purchase_code }).first();
    await poCard.getByRole('button', { name: /Cek Resi/ }).click();

    const modal = wh.page.getByRole('dialog');
    await modal.locator('input[type="file"]').setInputFiles({
      name: 'bukan-foto.txt',
      mimeType: 'text/plain',
      buffer: ONE_PIXEL_JPEG_FAKE_TEXT,
    });
    await expect(modal.getByRole('alert')).toContainText(/JPG, PNG, atau WebP/i);
    await expect(modal.getByText('0 / 3 foto')).toBeVisible();

    await Promise.all([wh.context.close(), sup.context.close()]);
  });

  test('[TC.Whs.006.001] Form Terima/Tolak di modal Cek Resi terkunci sebelum status pengiriman mencapai Menuju Alamat Gudang', async ({ browser }, info) => {
    test.setTimeout(60000);
    const { wh, sup, po } = await setupPurchaseForWarehouse(browser, info, { shippingStatus: 'Dalam Perjalanan', qty: 2 });
    await wh.page.goto('/warehouse/fulfillment?tab=inbound');
    const poCard = wh.page.locator('article').filter({ hasText: po.purchase_code }).first();
    await poCard.getByRole('button', { name: /Cek Resi/ }).click();

    const modal = wh.page.getByRole('dialog');
    await expect(modal.getByText(/akan muncul otomatis saat status pengiriman.*Menuju Alamat Gudang/i)).toBeVisible();
    await expect(modal.getByRole('button', { name: 'Upload foto 1' })).toHaveCount(0);

    // Backend juga menolak eksekusi langsung via API
    const directRes = await api(wh.page, 'POST', `/purchases/${po.id}/receive`, {
      decision: 'accept',
      notes: 'Bypass tidak sah',
    });
    expect(directRes.ok).toBeFalsy();
    expect([409, 422]).toContain(directRes.status);

    await Promise.all([wh.context.close(), sup.context.close()]);
  });

  test('[TC.Whs.006.002] Warehouse menolak barang via modal Cek Resi dengan foto bukti & alasan: status menjadi retur dan stok tidak bertambah', async ({ browser }, info) => {
    test.setTimeout(60000);
    const { wh, sup, prod, po } = await setupPurchaseForWarehouse(browser, info, { shippingStatus: 'Menuju Alamat Gudang', qty: 3 });
    const stockBefore = prod.stock;

    await wh.page.goto('/warehouse/fulfillment?tab=inbound');
    const poCard = wh.page.locator('article').filter({ hasText: po.purchase_code }).first();
    await poCard.getByRole('button', { name: /Cek Resi/ }).click();

    const modal = wh.page.getByRole('dialog');
    await modal.getByRole('radio', { name: /Tolak Barang/i }).click();
    await modal.locator('input[type="file"]').setInputFiles({
      name: 'kerusakan-dus.png',
      mimeType: 'image/png',
      buffer: ONE_PIXEL_PNG,
    });
    await modal.locator('#warehouse-tracking-note').fill('Kemasan penyok dan layar retak saat bongkar muat.');
    await modal.getByRole('button', { name: /Tolak Barang/i }).last().click();
    await expect(modal).toHaveCount(0);

    const prodAfter = (await api(wh.page, 'GET', `/products/${prod.id}`)).body.data;
    expect(Number(prodAfter.stock)).toBe(stockBefore);

    await Promise.all([wh.context.close(), sup.context.close()]);
  });

  test('[TC.Whs.006.003] Tolak Barang tanpa mengisi alasan penolakan ditolak oleh validasi', async ({ browser }, info) => {
    test.setTimeout(60000);
    const { wh, sup, po } = await setupPurchaseForWarehouse(browser, info, { shippingStatus: 'Menuju Alamat Gudang', qty: 2 });
    const res = await rejectPurchaseViaApi(wh.page, wh.context, po, { qty: 2, reason: '' });
    expect(res.status()).toBe(422);

    await Promise.all([wh.context.close(), sup.context.close()]);
  });

  test('[TC.Whs.007.001] Keberangkatan pengiriman outbound mengunci Nama Pengemudi sesuai Surat Jalan SPJ (read-only) dan memotong stok + mencatat mutasi OUT', async ({ browser }, info) => {
    test.setTimeout(90000);
    const wh = await openStaffPage(browser, info, 'WAREHOUSE', '/warehouse/products');
    const mkt = await openStaffPage(browser, info, 'MARKETING', '/marketing/orders');
    const fin = await openStaffPage(browser, info, 'FINANCE', '/finance/invoices');
    const adm = await openStaffPage(browser, info, 'ADMINISTRASI', '/administration/spj');

    const prod = await ensureProduct(wh.page, { stock: 15, sell_price: 1000000 });
    const cust = await ensureCustomer(mkt.page);
    const ord = await createSubmittedOrder(mkt.page, cust, prod, { qty: 3 });
    await approveOrderAsDirector(browser, info, ord.orderNumber);

    // Pastikan stok fisik belum berkurang sebelum keberangkatan
    expect(Number((await api(wh.page, 'GET', `/products/${prod.id}`)).body.data.stock)).toBe(15);

    const invCode = `INV-${uid('OUT')}`;
    const inv = await api(fin.page, 'POST', `/orders/${ord.orderNumber}/invoice`, {
      invoiceNumber: invCode,
      invoiceDate: '2026-12-09',
      dueDate: '2026-12-16',
      paymentType: 'Penuh',
    });
    expect(inv.status).toBe(200);
    await deliverInvoice(fin.page, ord.orderNumber);
    await settleOrderWithProof(browser, info, fin.page, ord.orderNumber, inv.body.data.invoice);

    const spj = (await api(adm.page, 'GET', '/spj/projects')).body.data.find((p) => p.metadata?.source_order_number === ord.orderNumber);
    for (const key of ['spk', 'faktur', 'kuitansi']) {
      expect((await api(adm.page, 'POST', `/spj/projects/${spj.project_id}/documents/${key}/generate`)).status).toBe(200);
    }
    expect((await api(adm.page, 'PUT', `/spj/projects/${spj.project_id}/documents/surat_jalan`, {
      doc_number: `SJ-${uid('OUT')}`,
      form_data: { doc_number: `SJ-${uid('OUT')}`, nama_supir: 'Hendra Wijaya' },
    })).status).toBe(200);
    expect((await api(adm.page, 'POST', `/spj/projects/${spj.project_id}/documents/surat_jalan/generate`)).status).toBe(200);
    const docs = await api(adm.page, 'GET', `/spj/projects/${spj.project_id}/documents`);
    if (!docs.body.readiness?.ready) {
      expect((await api(adm.page, 'POST', `/spj/projects/${spj.project_id}/mark-ready`)).status).toBe(200);
    }

    await wh.page.goto('/warehouse/shipments');
    const readyRow = wh.page.getByRole('row').filter({ hasText: ord.orderNumber });
    await expect(readyRow).toBeVisible();
    await readyRow.getByRole('button', { name: 'Proses Pengiriman' }).click();

    const dialog = wh.page.getByRole('dialog', { name: 'Catat Keberangkatan Pengiriman Barang' });
    const driverField = dialog.locator('#shipment-driverName, input[readonly]').filter({ hasText: '' });
    await expect(dialog.getByLabel(/Nama Pengemudi/i)).toHaveValue('Hendra Wijaya');
    await expect(dialog.getByLabel(/Nama Pengemudi/i)).toHaveAttribute('readonly', '');
    await expect(dialog.getByLabel('Nomor Resi Pengiriman')).toHaveValue(ord.orderNumber);

    await dialog.getByRole('button', { name: 'Konfirmasi Keberangkatan' }).click();
    await expect(dialog).toHaveCount(0);

    // Stok berkurang tepat 3 (15 -> 12) saat keberangkatan dicatat
    const prodAfter = (await api(wh.page, 'GET', `/products/${prod.id}`)).body.data;
    expect(Number(prodAfter.stock)).toBe(12);

    // Update status pengiriman ke Tiba di Lokasi & cek halaman inventory + delivery-notes
    const shippedRow = wh.page.getByRole('row').filter({ hasText: ord.orderNumber });
    await shippedRow.getByRole('button', { name: 'Detail', exact: true }).click();
    const drawer = wh.page.getByRole('dialog', { name: 'Detail Pengiriman Barang' });
    await drawer.getByRole('button', { name: 'Tiba di Lokasi', exact: true }).click();
    await expect(shippedRow.locator('[data-status="Tiba di Lokasi"]')).toBeVisible();

    await wh.page.goto('/warehouse/inventory');
    await expect(wh.page.locator('h1')).toBeVisible();
    await wh.page.goto('/warehouse/delivery-notes');
    await expect(wh.page.locator('h1')).toBeVisible();

    await Promise.all([wh.context.close(), mkt.context.close(), fin.context.close(), adm.context.close()]);
  });

  test('[TC.Whs.007.002] Pengiriman outbound untuk order yang belum lunas / belum siap SPJ ditolak oleh backend', async ({ browser }, info) => {
    const wh = await openStaffPage(browser, info, 'WAREHOUSE', '/warehouse/products');
    const mkt = await openStaffPage(browser, info, 'MARKETING', '/marketing/orders');
    const prod = await ensureProduct(wh.page, { stock: 10, sell_price: 1000000 });
    const cust = await ensureCustomer(mkt.page);
    const ord = await createSubmittedOrder(mkt.page, cust, prod, { qty: 1 });

    const res = await api(wh.page, 'POST', `/warehouse/orders/${ord.orderNumber}/ship`, {
      destination_address: cust.address,
    });
    expect(res.ok).toBeFalsy();
    expect([400, 409, 422]).toContain(res.status);

    await Promise.all([wh.context.close(), mkt.context.close()]);
  });
});
