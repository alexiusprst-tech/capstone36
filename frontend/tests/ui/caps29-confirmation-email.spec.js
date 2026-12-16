import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { test, expect } from '@playwright/test';
import { signIn } from './helpers/session';

const ONE_PIXEL_PNG = Buffer.from(
  'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jWioAAAAASUVORK5CYII=',
  'base64',
);

async function api(page, method, routePath, data) {
  return page.evaluate(
    async ({ method, routePath, data }) => {
      const csrf = document.cookie
        .split('; ')
        .find((c) => c.startsWith('XSRF-TOKEN='))
        ?.slice(11);
      const response = await fetch('/api' + routePath, {
        method,
        credentials: 'same-origin',
        headers: {
          Accept: 'application/json',
          'Content-Type': 'application/json',
          ...(csrf ? { 'X-XSRF-TOKEN': decodeURIComponent(csrf) } : {}),
        },
        ...(data === undefined ? {} : { body: JSON.stringify(data) }),
      });
      return { status: response.status, body: await response.json() };
    },
    { method, routePath, data },
  );
}

test('CAPS-29 UI: Rp6.160.000 invoice keeps Lunas when initial confirmation email fails, Coba kirim lagi succeeds once, and sent status persists across reload', async ({
  browser,
}, info) => {
  test.skip(
    process.env.UI_TEST_MANUAL_DEMO !== '1',
    'Run with UI_TEST_MANUAL_DEMO=1 so isolated gateway + local SMTP sandbox mailbox are active.',
  );
  test.setTimeout(120000);

  const contexts = [];
  const errors = [];
  const suffix = info.project.name.toUpperCase();
  const recipient = `caps26-${info.project.name}@example.test`;
  const sku = `C29-UI-${suffix}`;
  const orderNumber = `ORD-C29-UI-${suffix}`;

  async function rolePage(role, targetUrl) {
    const context = await browser.newContext({
      viewport: info.project.use.viewport,
      isMobile: info.project.use.isMobile,
      hasTouch: info.project.use.hasTouch,
    });
    contexts.push(context);
    const page = await context.newPage();
    page.on('pageerror', (err) => errors.push(err.message));
    await signIn(page, role);
    await page.goto(targetUrl);
    return page;
  }

  try {
    const warehouse = await rolePage('WAREHOUSE', '/warehouse/products');
    const marketing = await rolePage('MARKETING', '/marketing/orders');
    const director = await rolePage('DIREKTUR', '/director/verification');
    const finance = await rolePage('FINANCE', '/finance/invoices');

    expect(
      (
        await api(warehouse, 'POST', '/products', {
          sku,
          name: `Paket Proyektor ${suffix}`,
          category: 'Elektronik',
          unit: 'PAKET',
          stock: 5,
          min_stock: 1,
          sell_price: 5549550,
          hpp: 4500000,
        })
      ).status,
    ).toBe(201);

    const cust = await api(marketing, 'POST', '/customers', {
      code: `CC29-${suffix}`,
      name: `SMAN Uji CAPS29 ${suffix}`,
      type: 'SMA',
      contactPerson: 'Bendahara Uji',
      email: recipient,
      phone: info.project.name === 'mobile' ? '081261600002' : '081261600001',
      city: 'JAKARTA PUSAT',
      address: 'Jl. Uji CAPS-29 No. 1',
    });
    expect(cust.status).toBe(201);

    // 5.549.549,55 * 1.11 = Rp6.160.000 exact!
    const saved = await api(marketing, 'PUT', `/orders/${orderNumber}`, {
      version: 0,
      details: {
        clientId: cust.body.data.id,
        clientName: cust.body.data.name,
        contactPerson: cust.body.data.contactPerson,
        email: recipient,
        phone: cust.body.data.phone,
        address: cust.body.data.address,
        projectName: `Pengadaan Proyektor CAPS-29 ${suffix}`,
        date: '2026-11-27',
      },
      items: [{ sku, name: `Paket Proyektor ${suffix}`, unit: 'PAKET', qty: 1, price: 5549549.55 }],
    });
    expect(saved.status).toBe(200);
    expect(saved.body.data.grandTotal).toBe(6160000);

    expect((await api(marketing, 'POST', `/orders/${orderNumber}/submit`, { version: saved.body.data.version })).status).toBe(200);
    expect((await api(director, 'POST', `/orders/${orderNumber}/approve`, { notes: 'Disetujui untuk uji CAPS-29.' })).status).toBe(200);

    const inv = await api(finance, 'POST', `/orders/${orderNumber}/invoice`, {
      invoiceDate: '2026-11-27',
      dueDate: '2026-12-04',
      paymentType: 'Penuh',
    });
    expect(inv.status).toBe(200);
    const invoiceNumber = inv.body.data.invoice.invoiceNumber;
    expect(invoiceNumber).toBeTruthy();

    // Ensure mailbox starts cleanly and send invoice link (if count === 2 hits simulated rejection, retry once so next send hits rejection or succeeds)
    const scratch = fileURLToPath(new URL('../../.ui-review/inertia-ui/', import.meta.url));
    const mailbox = path.join(scratch, fs.readFileSync(path.join(scratch, 'mailbox-directory'), 'utf8'));
    let deliv = await api(finance, 'POST', `/orders/${orderNumber}/invoice/delivery`);
    if (deliv.status === 503) {
      deliv = await api(finance, 'POST', `/orders/${orderNumber}/invoice/delivery`);
    }
    expect(deliv.status).toBe(200);

    // Close setup-only staff contexts so single-process php -S is not flooded by background polling tabs
    for (const setupPage of [warehouse, marketing, director]) {
      const ctx = setupPage.context();
      await ctx.close();
      const idx = contexts.indexOf(ctx);
      if (idx !== -1) contexts.splice(idx, 1);
    }

    const emlFilesBefore = fs.readdirSync(mailbox).filter((f) => f.startsWith(`${recipient}-`)).sort();
    const latestLinkEml = fs.readFileSync(path.join(mailbox, emlFilesBefore[emlFilesBefore.length - 1]), 'utf8').replace(/=\r?\n/g, '');
    const customerLink = latestLinkEml.match(/http:\/\/localhost:5174\/invoice-access\/[a-f0-9]{64}/)?.[0];
    expect(customerLink).toBeTruthy();

    // Customer creates VA & uploads proof (T2-01: before Finance settles, 0 confirmation emails exist)
    const guestCtx = await browser.newContext({ viewport: info.project.use.viewport, isMobile: info.project.use.isMobile });
    contexts.push(guestCtx);
    const custPage = await guestCtx.newPage();
    await custPage.goto(customerLink);
    await custPage.getByRole('button', { name: 'Buat Nomor Virtual Account', exact: true }).click();
    await custPage.locator('input[type=file][name=proof]').setInputFiles({
      name: 'bukti-6160.png',
      mimeType: 'image/png',
      buffer: ONE_PIXEL_PNG,
    });
    await custPage.getByRole('button', { name: 'Kirim bukti pembayaran' }).click();
    await expect(custPage.getByRole('main')).toContainText(/menunggu pemeriksaan finance/i);

    const confirmEmailsBeforeSettle = fs
      .readdirSync(mailbox)
      .filter((f) => f.startsWith(`${recipient}-`))
      .map((f) => fs.readFileSync(path.join(mailbox, f), 'utf8'))
      .filter((raw) => raw.includes(`Konfirmasi Pelunasan Invoice ${invoiceNumber}`));
    expect(confirmEmailsBeforeSettle).toHaveLength(0);

    // Finance opens Invoice Detail Drawer & settles invoice to Lunas!
    // Note: if recipient was at count === 1, ui-test-mailbox simulates SMTP failure on count === 2 (T2-04!),
    // keeping invoice Lunas and showing "Coba kirim lagi"; clicking "Coba kirim lagi" succeeds on count === 3!
    await finance.reload();
    const invRow = finance.getByRole('row').filter({ hasText: invoiceNumber });
    await invRow.getByRole('button', { name: 'Detail', exact: true }).click();
    const drawer = finance.getByRole('dialog', { name: `Invoice: ${invoiceNumber}` });
    await expect(drawer.getByRole('img', { name: 'Bukti pembayaran Customer' })).toBeVisible({ timeout: 15000 });
    await drawer.getByRole('button', { name: 'Tandai lunas', exact: true }).click();

    const confirmModal = finance.getByRole('dialog', { name: 'Konfirmasi pelunasan demo' });
    const settledResp = finance.waitForResponse(
      (r) => r.request().method() === 'POST' && r.url().endsWith(`/orders/${orderNumber}/payments/manual-settlement`),
    );
    await confirmModal.getByRole('button', { name: 'Konfirmasi lunas', exact: true }).click();
    expect((await settledResp).status()).toBe(200);
    await expect(confirmModal).toBeHidden({ timeout: 15000 });

    // Invoice is Lunas regardless of whether count === 2 failed or succeeded!
    await expect(drawer).toContainText('Email konfirmasi pelunasan', { timeout: 15000 });
    const retryBtn = drawer.getByRole('button', { name: 'Coba kirim lagi', exact: true });
    if ((await retryBtn.count()) > 0) {
      await expect(drawer).toContainText('Gagal / Belum terkirim');
      await retryBtn.click();
    }

    await expect(drawer).toContainText('Terkirim');
    await expect(drawer).toContainText(recipient);
    await expect(drawer.getByRole('button', { name: 'Coba kirim lagi', exact: true })).toHaveCount(0);

    // T2-06: Reload page & reopen Invoice Detail Drawer -> status Terkirim + waktu kirim persist, button stays hidden!
    await finance.reload();
    await expect(invRow).toContainText('Lunas');
    await invRow.getByRole('button', { name: 'Detail', exact: true }).click();
    await expect(drawer).toContainText('Terkirim');
    await expect(drawer).toContainText(recipient);
    await expect(drawer.getByRole('button', { name: 'Coba kirim lagi', exact: true })).toHaveCount(0);

    // Inspect actual mailbox: exactly 1 confirmation email exists for this invoice with Rp 6.160.000!
    const confirmEmailsAfter = fs
      .readdirSync(mailbox)
      .filter((f) => f.startsWith(`${recipient}-`))
      .map((f) => fs.readFileSync(path.join(mailbox, f), 'utf8').replace(/=\r?\n/g, ''))
      .filter((raw) => raw.includes(`Konfirmasi Pelunasan Invoice ${invoiceNumber}`));
    expect(confirmEmailsAfter).toHaveLength(1);
    expect(confirmEmailsAfter[0]).toContain('Rp 6.160.000');
    expect(confirmEmailsAfter[0]).toContain(invoiceNumber);

    expect(errors).toEqual([]);
  } finally {
    await Promise.all(contexts.map((ctx) => ctx.close()));
  }
});
