import crypto from 'node:crypto';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { expect } from '@playwright/test';
import { signIn } from '../helpers/session';

export const ONE_PIXEL_PNG = Buffer.from(
  'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jWioAAAAASUVORK5CYII=',
  'base64',
);

export const ONE_PIXEL_JPEG_FAKE_TEXT = Buffer.from('this-is-plain-text-not-an-image', 'utf8');

let seq = 0;
export function uid(prefix = 'QA') {
  seq += 1;
  return `${prefix}-${Date.now().toString(36).toUpperCase()}-${seq}`;
}

export async function api(page, method, routePath, data, extraHeaders = {}) {
  return page.evaluate(
    async ({ method, routePath, data, extraHeaders }) => {
      const token = document.cookie
        .split('; ')
        .find((c) => c.startsWith('XSRF-TOKEN='))
        ?.slice(11);
      const response = await fetch('/api' + routePath, {
        method,
        credentials: 'same-origin',
        headers: {
          Accept: 'application/json',
          'Content-Type': 'application/json',
          ...(token ? { 'X-XSRF-TOKEN': decodeURIComponent(token) } : {}),
          ...(extraHeaders || {}),
        },
        ...(data === undefined ? {} : { body: JSON.stringify(data) }),
      });
      const text = await response.text();
      let body = null;
      try {
        body = JSON.parse(text);
      } catch {
        body = { raw: text };
      }
      return { status: response.status, ok: response.ok, body };
    },
    { method, routePath, data, extraHeaders },
  );
}

export async function fetchBinaryStatus(page, routePath, method = 'GET', data) {
  return page.evaluate(
    async ({ routePath, method, data }) => {
      const token = document.cookie
        .split('; ')
        .find((c) => c.startsWith('XSRF-TOKEN='))
        ?.slice(11);
      const response = await fetch('/api' + routePath, {
        method,
        credentials: 'same-origin',
        headers: {
          Accept: '*/*',
          ...(data !== undefined ? { 'Content-Type': 'application/json' } : {}),
          ...(token ? { 'X-XSRF-TOKEN': decodeURIComponent(token) } : {}),
        },
        ...(data === undefined ? {} : { body: JSON.stringify(data) }),
      });
      return { status: response.status, ok: response.ok, contentType: response.headers.get('content-type') || '' };
    },
    { routePath, method, data },
  );
}

export async function openStaffPage(browser, info, role, targetUrl = '/', customEmail) {
  const context = await browser.newContext({
    viewport: info.project.use.viewport,
    isMobile: info.project.use.isMobile,
    hasTouch: info.project.use.hasTouch,
  });
  const page = await context.newPage();
  await signIn(page, role, customEmail);
  await page.goto(targetUrl);
  return { context, page };
}

export async function openGuestPage(browser, info, targetUrl) {
  const context = await browser.newContext({
    viewport: info.project.use.viewport,
    isMobile: info.project.use.isMobile,
    hasTouch: info.project.use.hasTouch,
  });
  const page = await context.newPage();
  if (targetUrl) await page.goto(targetUrl);
  return { context, page };
}

export async function loginViaUi(page, email, password) {
  await page.goto('/login');
  await page.getByLabel('Email perusahaan', { exact: true }).fill(email);
  await page.getByLabel('Kata sandi', { exact: true }).fill(password);
  await page.getByRole('button', { name: 'Masuk ke sistem', exact: true }).click();
}

export async function createActivatedSupplierPage(browser, info, { name, email }) {
  const dir = await openStaffPage(browser, info, 'DIREKTUR', '/director/accounts');
  const created = await api(dir.page, 'POST', '/admin/accounts', {
    name,
    email,
    role: 'SUPPLIER',
    password: 'ui-test-password',
    password_confirmation: 'ui-test-password',
  });
  expect(created.status).toBe(201);
  await dir.context.close();

  // Newly created accounts require first-login password change; complete it once so /supplier/portal opens directly.
  const ctx = await browser.newContext({
    viewport: info.project.use.viewport,
    isMobile: info.project.use.isMobile,
    hasTouch: info.project.use.hasTouch,
  });
  const page = await ctx.newPage();
  await signIn(page, 'SUPPLIER', email);
  await page.goto('/change-password');
  const changed = await api(page, 'PUT', '/auth/password', {
    current_password: 'ui-test-password',
    password: 'SupplierReady#2026',
    password_confirmation: 'SupplierReady#2026',
  });
  expect(changed.status).toBe(200);
  await page.goto('/supplier/portal');
  return { context: ctx, page };
}

export async function sendSupplierProgress(supPage, poCode, action, version, progress = {}) {
  return api(supPage, 'POST', `/purchases/${poCode}/supplier-progress`, {
    action,
    version,
    progress,
  });
}

export async function deliverInvoice(finPage, orderNumber) {
  let res = await api(finPage, 'POST', `/orders/${orderNumber}/invoice/delivery`);
  if (res.status === 503) {
    // ui-test-mailbox intentionally fails count===2 once to exercise retry resilience.
    res = await api(finPage, 'POST', `/orders/${orderNumber}/invoice/delivery`);
  }
  expect(res.status).toBe(200);
  return res;
}

export function getMailboxDir() {
  const scratch = fileURLToPath(new URL('../../../.ui-review/inertia-ui/', import.meta.url));
  const dirFile = path.join(scratch, 'mailbox-directory');
  if (!fs.existsSync(dirFile)) return null;
  return path.join(scratch, fs.readFileSync(dirFile, 'utf8').trim());
}

export function findInvoiceTokenInMailbox(recipientEmail, orderNumber) {
  const mailbox = getMailboxDir();
  if (!mailbox || !fs.existsSync(mailbox)) return null;
  const files = fs
    .readdirSync(mailbox)
    .filter((f) => !recipientEmail || f.toLowerCase().startsWith(`${recipientEmail.toLowerCase()}-`))
    .sort();
  for (const file of files.reverse()) {
    const content = fs.readFileSync(path.join(mailbox, file), 'utf8').replace(/=\r?\n/g, '');
    if (!orderNumber || content.includes(orderNumber)) {
      const match = content.match(/\/invoice-access\/([a-f0-9]{64})/i);
      if (match?.[1]) return match[1];
    }
  }
  return null;
}

export function mailboxHasRecipient(recipientEmail) {
  const mailbox = getMailboxDir();
  if (!mailbox || !fs.existsSync(mailbox)) return false;
  return fs
    .readdirSync(mailbox)
    .some((f) => f.toLowerCase().startsWith(`${recipientEmail.toLowerCase()}-`));
}

export async function ensureProduct(warehousePage, overrides = {}) {
  const code = overrides.sku || uid('SKU');
  const res = await api(warehousePage, 'POST', '/products', {
    sku: code,
    name: overrides.name || `Barang Uji ${code}`,
    category: overrides.category || 'Elektronik',
    unit: overrides.unit || 'UNIT',
    stock: overrides.stock ?? 30,
    min_stock: overrides.min_stock ?? 2,
    sell_price: overrides.sell_price ?? 1500000,
    hpp: overrides.hpp ?? 1100000,
  });
  expect(res.status).toBe(201);
  return res.body.data;
}

export async function ensureCustomer(marketingPage, overrides = {}) {
  const tag = uid('CS');
  const res = await api(marketingPage, 'POST', '/customers', {
    code: overrides.code || tag,
    name: overrides.name || `SMAN Uji ${tag}`,
    type: overrides.type || 'SMA',
    contactPerson: overrides.contactPerson || 'Bpk. Ahmad Penguji',
    email: overrides.email || 'caps26-desktop@example.test',
    phone: overrides.phone || '081234567890',
    province: overrides.province || 'DKI JAKARTA',
    city: overrides.city || 'JAKARTA TIMUR',
    district: overrides.district || 'CIRACAS',
    subdistrict: overrides.subdistrict || 'RAMBUTAN',
    address: overrides.address || 'Jl. Pengujian No. 10, Ciracas, Jakarta Timur',
  });
  expect(res.status).toBe(201);
  return res.body.data;
}

export async function rejectPurchaseViaApi(whPage, whContext, po, { qty, reason, photoBuffer = ONE_PIXEL_PNG }) {
  const xsrf = decodeURIComponent((await whContext.cookies()).find((c) => c.name === 'XSRF-TOKEN')?.value || '');
  const items = JSON.stringify([
    { line_index: 0, accepted_qty: 0, rejected_qty: qty, reason },
  ]);
  return whPage.request.post(`/api/purchases/${encodeURIComponent(po.purchase_code)}/receive`, {
    headers: { Accept: 'application/json', Referer: 'http://localhost:5174/', 'X-XSRF-TOKEN': xsrf },
    multipart: {
      idempotency_key: crypto.randomUUID(),
      version: String(po.progress_version || 0),
      received_date: '2026-12-09',
      notes: reason,
      items,
      'proof_photos[]': { name: 'bukti-tolak.png', mimeType: 'image/png', buffer: photoBuffer },
    },
  });
}

export async function settleOrderWithProof(browser, info, finPage, orderNumber, invoice) {
  const portalToken = findInvoiceTokenInMailbox(null, orderNumber);
  expect(portalToken).toBeTruthy();
  const authHeaders = { 'X-Customer-Access-Token': portalToken };

  const guest = await openGuestPage(
    browser,
    info,
    `/portal?tab=tracking&order=${encodeURIComponent(orderNumber)}&token=${encodeURIComponent(portalToken)}`,
  );
  const payInit = await api(guest.page, 'POST', `/public/orders/${encodeURIComponent(orderNumber)}/pay`, {
    method: 'Virtual Account',
    bank: 'bca',
  }, authHeaders);
  expect([200, 201]).toContain(payInit.status);
  const ledgerInit = await api(finPage, 'GET', `/orders/${orderNumber}/payments`);
  const paymentId =
    payInit.body?.data?.payment?.id
    || payInit.body?.data?.invoice?.payment?.id
    || ledgerInit.body?.data?.activePayment?.id
    || ledgerInit.body?.data?.payments?.[0]?.id;
  expect(paymentId).toBeTruthy();

  const up = await guest.page.request.post(`/api/public/orders/${encodeURIComponent(orderNumber)}/proof`, {
    headers: { Accept: 'application/json', ...authHeaders },
    multipart: {
      payment_id: String(paymentId),
      proof: { name: 'bukti-lunas.png', mimeType: 'image/png', buffer: ONE_PIXEL_PNG },
    },
  });
  expect([200, 201]).toContain(up.status());
  await guest.context.close();

  const ledger = await api(finPage, 'GET', `/orders/${orderNumber}/payments`);
  expect(ledger.status).toBe(200);
  const settle = await api(finPage, 'POST', `/orders/${orderNumber}/payments/manual-settlement`, {
    invoiceNumber: invoice.invoiceNumber,
    amount: invoice.totalAmount,
    proofId: ledger.body.data.proof.id,
  });
  expect(settle.status).toBe(200);
  return settle;
}

export async function approveOrderAsDirector(browser, info, orderNumber) {
  const dir = await openStaffPage(browser, info, 'DIREKTUR', '/director/verification');
  const ordersRes = await api(dir.page, 'GET', '/orders');
  const current = (ordersRes.body?.data || []).find((o) => o.orderNumber === orderNumber);
  if (current && current.status === 'Siap Invoice') {
    await dir.context.close();
    return current;
  }
  const approved = await api(dir.page, 'POST', `/orders/${encodeURIComponent(orderNumber)}/approve`, {
    notes: 'Disetujui Direktur (automated test).',
  });
  expect(approved.status).toBe(200);
  await dir.context.close();
  return approved.body.data;
}

export async function createSubmittedOrder(marketingPage, customer, product, { qty = 2, price, orderNumber } = {}) {
  const ordNum = orderNumber || `ORD-${uid('TC')}`;
  const unitPrice = price ?? product.sell_price ?? 1500000;
  const saved = await api(marketingPage, 'PUT', `/orders/${ordNum}`, {
    version: 0,
    details: {
      clientId: customer.id,
      clientName: customer.name,
      contactPerson: customer.contactPerson || customer.contact_person || 'PIC Uji',
      phone: customer.phone || '081234567890',
      email: customer.email,
      address: customer.address || 'Jl. Pengujian No. 10',
      projectName: `Pengadaan ${product.name}`,
      date: '2026-12-09',
    },
    items: [
      {
        sku: product.sku,
        name: product.name,
        unit: product.unit || 'UNIT',
        qty,
        price: unitPrice,
      },
    ],
  });
  expect(saved.status).toBe(200);
  const submitted = await api(marketingPage, 'POST', `/orders/${ordNum}/submit`, {
    version: saved.body.data.version,
  });
  expect(submitted.status).toBe(200);
  return submitted.body.data;
}
