import { test, expect } from '@playwright/test';
import { signIn } from './helpers/session';

const ONE_PIXEL_PNG = Buffer.from(
  'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jWioAAAAASUVORK5CYII=',
  'base64',
);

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

test('Finance PO card shows Cek Resi, Detail PO, Cek Invoice; Finance pays and uploads proof; Supplier inspects, rejects, and approves to Lunas', async ({
  browser,
}, info) => {
  test.skip(
    process.env.UI_TEST_MANUAL_DEMO !== '1',
    'Run with UI_TEST_MANUAL_DEMO=1 so isolated Midtrans charge + private proof storage are active.',
  );
  test.setTimeout(120000);

  const contexts = [];
  const errors = [];
  const suffix = info.project.name.toUpperCase();
  const sku = `PO-PRF-${suffix}`;
  const supplierEmail = `supplier-proof-${info.project.name}@example.test`;
  const supplierName = `PT Rekanan Bukti ${suffix}`;
  const invoiceNumber = `INV-SUP-E2E-${suffix}`;

  async function pageFor(role, url, customEmail) {
    const context = await browser.newContext({
      viewport: info.project.use.viewport,
      isMobile: info.project.use.isMobile,
      hasTouch: info.project.use.hasTouch,
    });
    contexts.push(context);
    const page = await context.newPage();
    page.on('pageerror', error => errors.push(error.message));
    await signIn(page, role, customEmail);
    await page.goto(url);
    return page;
  }

  try {
    const director = await pageFor('DIREKTUR', '/director/accounts');
    const createdAccount = await api(director, 'POST', '/admin/accounts', {
      name: `Admin ${supplierName}`,
      email: supplierEmail,
      role: 'SUPPLIER',
      password: 'ui-test-password',
      password_confirmation: 'ui-test-password',
    });
    expect(createdAccount.status).toBe(201);

    const warehouse = await pageFor('WAREHOUSE', '/warehouse/requests');
    const finance = await pageFor('FINANCE', '/finance/purchases');

    const createdSupplier = await api(finance, 'POST', '/suppliers', {
      name: supplierName,
      email: supplierEmail,
      phone: '081288889999',
      bank_name: 'BCA',
      bank_account_number: '8800112233',
      bank_account_name: supplierName,
    });
    expect(createdSupplier.status).toBe(201);

    const createdProduct = await api(warehouse, 'POST', '/products', {
      sku,
      name: `Server Rack ${suffix}`,
      category: 'TI',
      unit: 'UNIT',
      stock: 0,
    });
    expect(createdProduct.status).toBe(201);

    const createdRequest = await api(warehouse, 'POST', '/warehouse/requests', {
      purpose: `Pengadaan server ${suffix}`,
      items: [{ sku, qty: 2, est_price: 1500000 }],
    });
    expect(createdRequest.status).toBe(201);

    const createdPo = await api(finance, 'POST', '/purchases', {
      warehouse_request_id: createdRequest.body.data.id,
      transaction_date: '2026-11-27',
      supplier_id: createdSupplier.body.data.id,
      payment_method: 'Transfer',
      items: [{ sku, qty: 2, harga_beli: 1500000 }],
    });
    expect(createdPo.status).toBe(201);
    const poCode = createdPo.body.data.purchase_code;

    // 1. Finance checks PO card: 3 standard buttons (Cek Resi, Detail PO, Cek Invoice) and NO Bayar Supplier button on card.
    await finance.reload();
    const poCard = finance.locator('article').filter({ hasText: poCode });
    await expect(poCard).toBeVisible();
    await expect(poCard.getByRole('button', { name: `Cek Resi ${poCode}`, exact: true })).toBeVisible();
    await expect(poCard.getByRole('button', { name: `Detail PO ${poCode}`, exact: true })).toBeVisible();
    await expect(poCard.getByRole('button', { name: `Cek Invoice ${poCode}`, exact: true })).toBeVisible();
    await expect(poCard.getByRole('button', { name: /Bayar Supplier|Bukti Lunas/ })).toHaveCount(0);

    // Clicking Cek Invoice before Supplier sends invoice shows empty state without Bayar button.
    await poCard.getByRole('button', { name: `Cek Invoice ${poCode}`, exact: true }).click();
    const emptyInvoiceDialog = finance.getByRole('dialog');
    await expect(emptyInvoiceDialog).toContainText('Supplier Belum Mengirimkan Invoice Tagihan');
    await expect(emptyInvoiceDialog.getByRole('button', { name: 'Bayar', exact: true })).toHaveCount(0);
    await emptyInvoiceDialog.getByRole('button', { name: 'Tutup', exact: true }).click();

    // 2. Supplier confirms PO and sends official Supplier Invoice.
    const supplier = await pageFor('SUPPLIER', '/supplier/portal', supplierEmail);
    const supplierRow = supplier.getByRole('article', { name: `PO ${poCode}`, exact: true });
    await expect(supplierRow).toBeVisible();
    await supplierRow.getByRole('button', { name: 'Konfirmasi PO' }).click();
    await supplier.getByRole('dialog').getByRole('button', { name: /Konfirmasi|Terima/ }).last().click();

    await expect(supplierRow.getByRole('button', { name: 'Kirim Invoice ke Finance' })).toBeVisible();
    await supplierRow.getByRole('button', { name: 'Kirim Invoice ke Finance' }).click();
    const sendInvDialog = supplier.getByRole('dialog');
    await sendInvDialog.getByLabel(/Nomor Invoice Supplier/).fill(invoiceNumber);
    await sendInvDialog.getByRole('button', { name: 'Kirim Invoice ke Finance', exact: true }).click();
    await expect(supplierRow).toContainText('Invoice terkirim · Menunggu pembayaran Finance');

    // 3. Finance opens Cek Invoice -> sees Bayar button inside invoice -> generates VA -> uploads payment proof.
    await finance.reload();
    await expect(poCard).toContainText('Invoice Supplier Masuk');
    await poCard.getByRole('button', { name: `Cek Invoice ${poCode}`, exact: true }).click();

    const invoiceDialog = finance.getByRole('dialog', { name: `Invoice Supplier: ${invoiceNumber}`, exact: true });
    await expect(invoiceDialog).toContainText(invoiceNumber);
    await expect(invoiceDialog.getByRole('button', { name: 'Bayar', exact: true })).toBeVisible();
    await invoiceDialog.getByRole('button', { name: 'Bayar', exact: true }).click();

    await invoiceDialog.getByRole('button', { name: 'Buat Nomor VA', exact: true }).click();
    await expect(invoiceDialog).toContainText('112233445566');

    await invoiceDialog.locator('input[type="file"][name="proof"]').setInputFiles({
      name: 'bukti-bayar-awal.png',
      mimeType: 'image/png',
      buffer: ONE_PIXEL_PNG,
    });
    await expect(invoiceDialog.getByAltText('Pratinjau bukti pembayaran yang dipilih')).toBeVisible();
    await invoiceDialog.getByRole('button', { name: 'Kirim Bukti Pembayaran', exact: true }).click();

    await expect(invoiceDialog).toContainText('Menunggu pemeriksaan Supplier');
    await expect(invoiceDialog.getByAltText('Bukti pembayaran Finance')).toBeVisible();
    await invoiceDialog.getByRole('button', { name: 'Tutup', exact: true }).click();
    await expect(poCard).toContainText('Bukti Dikirim · Menunggu Supplier');

    // 4. Supplier sees incoming proof, inspects image, and tests rejecting first.
    await supplier.reload();
    await expect(supplierRow).toContainText('Bukti bayar masuk · Perlu verifikasi');
    await supplierRow.getByRole('button', { name: `Cek Invoice ${poCode}`, exact: true }).click();

    const supplierInvoiceDialog = supplier.getByRole('dialog', { name: `Invoice Supplier: ${invoiceNumber}`, exact: true });
    await expect(supplierInvoiceDialog.getByAltText('Bukti pembayaran Finance')).toBeVisible();
    await expect(supplierInvoiceDialog.getByRole('button', { name: 'Tandai lunas', exact: true })).toBeEnabled();
    await supplierInvoiceDialog.getByRole('button', { name: 'Tolak bukti', exact: true }).click();

    const rejectDialog = supplier.getByRole('dialog', { name: 'Tolak bukti pembayaran Finance', exact: true });
    await rejectDialog.getByLabel('Alasan penolakan', { exact: true }).fill('Nominal pada gambar belum terbaca jelas');
    await rejectDialog.getByRole('button', { name: 'Kirim penolakan', exact: true }).click();
    await expect(supplierInvoiceDialog).toContainText('Alasan penolakan Supplier: Nominal pada gambar belum terbaca jelas');
    await supplierInvoiceDialog.getByRole('button', { name: 'Tutup', exact: true }).click();

    // 5. Finance sees rejection reason inside Cek Invoice and uploads replacement proof.
    await finance.reload();
    await expect(poCard).toContainText('Bukti Perlu Diperbaiki');
    await poCard.getByRole('button', { name: `Cek Invoice ${poCode}`, exact: true }).click();
    await expect(invoiceDialog).toContainText('Alasan penolakan Supplier: Nominal pada gambar belum terbaca jelas');
    await expect(invoiceDialog).toContainText('Unggah Bukti Pembayaran Pengganti');

    await invoiceDialog.locator('input[type="file"][name="proof"]').setInputFiles({
      name: 'bukti-bayar-valid.png',
      mimeType: 'image/png',
      buffer: ONE_PIXEL_PNG,
    });
    await invoiceDialog.getByRole('button', { name: 'Kirim Bukti Pembayaran', exact: true }).click();
    await expect(invoiceDialog).toContainText('Menunggu pemeriksaan Supplier');
    await invoiceDialog.getByRole('button', { name: 'Tutup', exact: true }).click();

    // 6. Supplier opens Cek Invoice, sees replacement proof, and clicks Tandai lunas.
    await supplier.reload();
    await supplierRow.getByRole('button', { name: `Cek Invoice ${poCode}`, exact: true }).click();
    await expect(supplierInvoiceDialog.getByAltText('Bukti pembayaran Finance')).toBeVisible();
    await expect(supplierInvoiceDialog.getByRole('button', { name: 'Tandai lunas', exact: true })).toBeEnabled();
    await supplierInvoiceDialog.getByRole('button', { name: 'Tandai lunas', exact: true }).click();

    const approveDialog = supplier.getByRole('dialog', { name: 'Konfirmasi pelunasan invoice PO', exact: true });
    await approveDialog.getByRole('button', { name: 'Konfirmasi lunas', exact: true }).click();

    await expect(supplierInvoiceDialog).toContainText('Lunas');
    await supplierInvoiceDialog.getByRole('button', { name: 'Tutup', exact: true }).click();
    await expect(supplierRow).toContainText('Lunas');

    // 7. Finance verifies Bayar Supplier: Lunas on PO card and consistency in Manajemen Pembayaran.
    await finance.reload();
    await expect(poCard).toContainText('Bayar Supplier: Lunas');
    await finance.goto('/finance/payments');
    await finance.getByRole('button', { name: 'Pembayaran PO Supplier (Keluar)', exact: true }).click();
    const paymentRow = finance.locator('tr').filter({ hasText: invoiceNumber });
    await expect(paymentRow).toContainText('Lunas');
    await expect(paymentRow.getByRole('link', { name: 'Cek Invoice', exact: true })).toBeVisible();

    expect(await finance.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(
      info.project.use.viewport.width + 1,
    );
    expect(await supplier.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(
      info.project.use.viewport.width + 1,
    );
    expect(errors).toEqual([]);
  } finally {
    for (const context of contexts) await context.close();
  }
});
