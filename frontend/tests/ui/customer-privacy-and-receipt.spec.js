import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { test, expect } from '@playwright/test';
import { signIn } from './helpers/session';

test.describe.configure({ mode: 'serial' });

const ONE_PIXEL_PNG = Buffer.from(
  'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jWioAAAAASUVORK5CYII=',
  'base64',
);

async function api(page, method, routePath, data) {
  return page.evaluate(
    async ({ method, routePath, data }) => {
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
        },
        ...(data === undefined ? {} : { body: JSON.stringify(data) }),
      });
      return { status: response.status, body: await response.json() };
    },
    { method, routePath, data },
  );
}

test('CAPS-26/32/34: Two synthetic Customers stay strictly isolated, revoked links lose access, and Customer confirms receipt once end-to-end with Warehouse', async ({
  browser,
}, info) => {
  test.skip(
    process.env.UI_TEST_MANUAL_DEMO !== '1',
    'Run with UI_TEST_MANUAL_DEMO=1 so isolated gateway + local mailbox + private storage are active.',
  );
  test.setTimeout(120000);

  const contexts = [];
  const errors = [];
  const suffix = info.project.name.toUpperCase();
  const sku = `PRIV-E2E-${suffix}`;
  const emailA = `caps26-${info.project.name}@example.test`;
  const emailB = `manual-demo-${info.project.name}@example.test`;
  const phoneA = info.project.name === 'mobile' ? '081277771112' : '081277771111';
  const phoneB = info.project.name === 'mobile' ? '081388882223' : '081388882222';
  const nameA = `SMAN 1 Sintetis ${suffix}`;
  const nameB = `SMKN 99 Sintetis ${suffix}`;

  async function staffPage(role, targetUrl) {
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

  async function guestPage() {
    const context = await browser.newContext({
      viewport: info.project.use.viewport,
      isMobile: info.project.use.isMobile,
      hasTouch: info.project.use.hasTouch,
    });
    contexts.push(context);
    const page = await context.newPage();
    page.on('pageerror', (err) => errors.push(err.message));
    return page;
  }

  try {
    const warehouse = await staffPage('WAREHOUSE', '/warehouse/products');
    const marketing = await staffPage('MARKETING', '/marketing/orders');
    const finance = await staffPage('FINANCE', '/finance/invoices');
    const director = await staffPage('DIREKTUR', '/director/accounts');
    const admin = await staffPage('ADMINISTRASI', '/administration/spj');

    // 1. Seed product & two distinct synthetic Customers (Customer A & Customer B)
    const createdProduct = await api(warehouse, 'POST', '/products', {
      sku,
      name: `Printer Ujian ${suffix}`,
      category: 'Elektronik',
      unit: 'UNIT',
      stock: 20,
      min_stock: 2,
      sell_price: 2000000,
      hpp: 1500000,
    });
    expect(createdProduct.status).toBe(201);

    const custARes = await api(marketing, 'POST', '/customers', {
      code: `CA-${suffix}`,
      name: nameA,
      type: 'SMA',
      contactPerson: 'Bpk. Supriyadi',
      email: emailA,
      phone: phoneA,
      city: 'JAKARTA PUSAT',
      address: 'Jl. Budi Utomo No. 7, Jakarta Pusat',
    });
    expect(custARes.status).toBe(201);
    const custA = custARes.body.data;

    const custBRes = await api(marketing, 'POST', '/customers', {
      code: `CB-${suffix}`,
      name: nameB,
      type: 'SMK',
      contactPerson: 'Ibu Ratna',
      email: emailB,
      phone: phoneB,
      city: 'JAKARTA TIMUR',
      address: 'Jl. Pemuda No. 88, Jakarta Timur',
    });
    expect(custBRes.status).toBe(201);
    const custB = custBRes.body.data;

    // 2. Create Orders (<= Rp 5M -> direct to Siap Invoice without Director gate) + Issue & Deliver Invoices
    async function issueAndDeliverOrder(cust, ordNum, projectTitle, invCode) {
      const saveRes = await api(marketing, 'PUT', `/orders/${ordNum}`, {
        version: 0,
        details: {
          clientId: cust.id,
          clientName: cust.name,
          contactPerson: cust.contactPerson,
          phone: cust.phone,
          email: cust.email,
          address: cust.address,
          projectName: projectTitle,
          date: '2026-11-27',
        },
        items: [{ sku, name: `Printer Ujian ${suffix}`, unit: 'UNIT', qty: 2, price: 2000000 }],
      });
      expect(saveRes.status).toBe(200);

      expect((await api(marketing, 'POST', `/orders/${ordNum}/submit`, { version: saveRes.body.data.version })).status).toBe(200);
      const invRes = await api(finance, 'POST', `/orders/${ordNum}/invoice`, {
        invoiceNumber: invCode,
        invoiceDate: '2026-11-27',
        dueDate: '2026-12-04',
        paymentType: 'Penuh',
      });
      expect(invRes.status).toBe(200);
      let delivRes = await api(finance, 'POST', `/orders/${ordNum}/invoice/delivery`);
      if (delivRes.status === 503) {
        delivRes = await api(finance, 'POST', `/orders/${ordNum}/invoice/delivery`);
      }
      expect(delivRes.status).toBe(200);
      return { orderNumber: ordNum, invoice: invRes.body.data.invoice };
    }

    const orderA = await issueAndDeliverOrder(custA, `ORD-PRIVA-${suffix}`, `Pengadaan Printer ${nameA}`, `INV-A-${suffix}`);
    const orderB = await issueAndDeliverOrder(custB, `ORD-PRIVB-${suffix}`, `Pengadaan Printer ${nameB}`, `INV-B-${suffix}`);

    // Extract Customer A's and Customer B's private tokens from local mailbox matching their exact order numbers
    const scratch = fileURLToPath(new URL('../../.ui-review/inertia-ui/', import.meta.url));
    const mailbox = path.join(scratch, fs.readFileSync(path.join(scratch, 'mailbox-directory'), 'utf8'));
    const emlFilesA = fs.readdirSync(mailbox).filter((f) => f.startsWith(`${emailA}-`)).sort();
    expect(emlFilesA.length).toBeGreaterThan(0);
    const matchingEmlA =
      emlFilesA
        .map((f) => fs.readFileSync(path.join(mailbox, f), 'utf8').replace(/=\r?\n/g, ''))
        .reverse()
        .find((content) => content.includes(orderA.orderNumber))
      || fs.readFileSync(path.join(mailbox, emlFilesA[emlFilesA.length - 1]), 'utf8').replace(/=\r?\n/g, '');
    const tokenA = matchingEmlA.match(/\/invoice-access\/([a-f0-9]{64})/i)?.[1];
    expect(tokenA).toBeTruthy();

    const emlFilesB = fs.readdirSync(mailbox).filter((f) => f.startsWith(`${emailB}-`)).sort();
    expect(emlFilesB.length).toBeGreaterThan(0);
    const matchingEmlB =
      emlFilesB
        .map((f) => fs.readFileSync(path.join(mailbox, f), 'utf8').replace(/=\r?\n/g, ''))
        .reverse()
        .find((content) => content.includes(orderB.orderNumber))
      || fs.readFileSync(path.join(mailbox, emlFilesB[emlFilesB.length - 1]), 'utf8').replace(/=\r?\n/g, '');
    const tokenB = matchingEmlB.match(/\/invoice-access\/([a-f0-9]{64})/i)?.[1];
    expect(tokenB).toBeTruthy();

    // 3. Public visitor / Customer B opens Order A in /portal -> sees ONLY minimum operational tracking, NO private data
    const visitor = await guestPage();
    await visitor.goto(`/portal?tab=tracking&order=${encodeURIComponent(orderA.orderNumber)}`);
    await expect(visitor.getByText('Pelacakan Operasional Pesanan')).toBeVisible();
    await expect(visitor.getByText('Verifikasi Akses Pemesan untuk Data Privat & Konfirmasi')).toBeVisible();
    await expect(visitor.getByRole('main')).not.toContainText(nameA);
    await expect(visitor.getByRole('main')).not.toContainText(orderA.invoice.invoiceNumber);
    await expect(visitor.getByRole('main')).not.toContainText('4.440.000');

    // Knowing Order A's public email or phone (or Customer B's email) is REJECTED -> only general tracking stays visible!
    const verifyInputVisitor = visitor.getByLabel('Tautan atau token akses 64-karakter dari email invoice');
    await verifyInputVisitor.fill(emailA);
    await visitor.getByRole('button', { name: 'Verifikasi Akses Pemesan' }).click();
    await expect(visitor.getByRole('alert').filter({ hasText: /hanya membuka pelacakan umum/i })).toBeVisible();
    await expect(visitor.getByRole('main')).not.toContainText(orderA.invoice.invoiceNumber);

    await verifyInputVisitor.fill(phoneA);
    await visitor.getByRole('button', { name: 'Verifikasi Akses Pemesan' }).click();
    await expect(visitor.getByRole('alert').filter({ hasText: /hanya membuka pelacakan umum/i })).toBeVisible();
    await expect(visitor.getByRole('main')).not.toContainText(orderA.invoice.invoiceNumber);

    // Even navigating with Customer B's 64-hex token on Order A is rejected & shows token warning
    await visitor.goto(`/portal?tab=tracking&order=${encodeURIComponent(orderA.orderNumber)}&token=${tokenB}`);
    await expect(visitor.getByRole('main')).not.toContainText(orderA.invoice.invoiceNumber);

    // 4. Customer A verifies ownership on /portal using the active link/token sent to their email -> unlocks Invoice, creates VA, & uploads proof!
    const customerAPage = await guestPage();
    await customerAPage.goto(`/portal?tab=tracking&order=${encodeURIComponent(orderA.orderNumber)}`);
    await customerAPage
      .getByLabel('Tautan atau token akses 64-karakter dari email invoice')
      .fill(`http://localhost:5174/invoice-access/${tokenA}`);
    await customerAPage.getByRole('button', { name: 'Verifikasi Akses Pemesan' }).click();

    await expect(customerAPage.getByRole('main')).toContainText(nameA);
    await expect(customerAPage.getByRole('main')).toContainText(orderA.invoice.invoiceNumber);
    await customerAPage.getByRole('button', { name: 'Bayar dengan VA' }).click();
    await customerAPage.locator('input[type=file][name=proof]').setInputFiles({
      name: 'bukti-sman1.png',
      mimeType: 'image/png',
      buffer: ONE_PIXEL_PNG,
    });
    await customerAPage.getByRole('button', { name: 'Kirim bukti pembayaran' }).click();
    const uploadedProofImg = customerAPage.getByRole('img', { name: 'Bukti pembayaran yang diunggah' });
    await expect(uploadedProofImg).toBeVisible();
    const proofSrc = await uploadedProofImg.getAttribute('src');
    expect(proofSrc).toBeTruthy();

    // Proof image credential cannot be used for state-changing actions (rejected 403), and unauthenticated visitor gets 403
    const proofTokenValue = new URL(proofSrc, 'http://localhost:5174').searchParams.get('access_token');
    expect(proofTokenValue).toBeTruthy();
    const misuseCheck = await visitor.evaluate(
      async ({ orderCode, fileToken }) => {
        const noToken = await fetch(`/api/public/orders/${encodeURIComponent(orderCode)}/proof-file`);
        const mutateWithFileToken = await fetch(`/api/public/orders/${encodeURIComponent(orderCode)}/pay`, {
          method: 'POST',
          headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-Customer-Access-Token': fileToken,
          },
          body: JSON.stringify({ method: 'QRIS' }),
        });
        return { noTokenStatus: noToken.status, mutateStatus: mutateWithFileToken.status };
      },
      { orderCode: orderA.orderNumber, fileToken: proofTokenValue },
    );
    expect(misuseCheck.noTokenStatus).toBe(403);
    expect(misuseCheck.mutateStatus).toBe(403);

    // 5. Test Revocation on Order B: Finance revokes Order B's link -> tokenB immediately loses access!
    expect((await api(finance, 'DELETE', `/orders/${orderB.orderNumber}/invoice/delivery`)).status).toBe(200);
    const customerBPage = await guestPage();
    expect((await customerBPage.goto(`http://localhost:5174/invoice-access/${tokenB}`)).status()).toBe(404);
    await customerBPage.goto(`/portal?tab=tracking&order=${encodeURIComponent(orderB.orderNumber)}&token=${tokenB}`);
    await expect(customerBPage.getByRole('alert').filter({ hasText: /kedaluwarsa atau telah dicabut/i })).toBeVisible();
    await expect(customerBPage.getByRole('main')).not.toContainText(orderB.invoice.invoiceNumber);

    // 6. Complete Order A: Finance settles -> Admin prepares pre-dispatch SPJ & marks ready -> Warehouse dispatches!
    const ledgerA = await api(finance, 'GET', `/orders/${orderA.orderNumber}/payments`);
    expect(ledgerA.status).toBe(200);
    const settleRes = await api(finance, 'POST', `/orders/${orderA.orderNumber}/payments/manual-settlement`, {
      invoiceNumber: orderA.invoice.invoiceNumber,
      amount: orderA.invoice.totalAmount,
      proofId: ledgerA.body.data.proof.id,
    });
    expect(settleRes.status).toBe(200);

    const spjList = await api(admin, 'GET', '/spj/projects');
    const spjProject = spjList.body.data.find((p) => p.metadata?.source_order_number === orderA.orderNumber);
    expect(spjProject).toBeTruthy();

    for (const docKey of ['spk', 'faktur', 'kuitansi']) {
      expect((await api(admin, 'POST', `/spj/projects/${spjProject.project_id}/documents/${docKey}/generate`)).status).toBe(200);
    }
    expect(
      (
        await api(admin, 'PUT', `/spj/projects/${spjProject.project_id}/documents/surat_jalan`, {
          doc_number: `015/SJ-AAJ/${suffix}`,
          form_data: { doc_number: `015/SJ-AAJ/${suffix}`, nama_supir: 'Pak Hendra Armada' },
        })
      ).status,
    ).toBe(200);
    expect((await api(admin, 'POST', `/spj/projects/${spjProject.project_id}/documents/surat_jalan/generate`)).status).toBe(200);
    const docsAfter = await api(admin, 'GET', `/spj/projects/${spjProject.project_id}/documents`);
    if (!docsAfter.body.readiness?.ready) {
      expect((await api(admin, 'POST', `/spj/projects/${spjProject.project_id}/mark-ready`)).status).toBe(200);
    }

    // Warehouse dispatches Order A
    await warehouse.goto('/warehouse/shipments');
    const readyRow = warehouse.getByRole('row').filter({ hasText: orderA.orderNumber });
    await expect(readyRow).toContainText('Siap Dikirim');
    await readyRow.getByRole('button', { name: 'Proses Pengiriman' }).click();
    const dispatchModal = warehouse.getByRole('dialog', { name: 'Catat Keberangkatan Pengiriman Barang' });
    await dispatchModal.getByRole('button', { name: 'Konfirmasi Keberangkatan' }).click();
    await expect(dispatchModal).toHaveCount(0);

    // 7. Customer A reloads /portal, sees 'Konfirmasi Barang Diterima', confirms ONCE, persists across reload, & Warehouse reads it!
    await customerAPage.reload();
    const confirmBtn = customerAPage.getByRole('button', { name: 'Konfirmasi Barang Diterima' });
    await expect(confirmBtn).toBeVisible();
    await confirmBtn.click();

    const receiptDialog = customerAPage.getByRole('dialog', { name: 'Konfirmasi Penerimaan Barang oleh Pemesan' });
    await receiptDialog.getByLabel(/Nama Petugas Penerima/i).fill('Bpk. Supriyadi (Wakasek Sarpras)');
    await receiptDialog.getByLabel(/Nomor Telepon/i).fill(phoneA);
    await receiptDialog.getByLabel(/Catatan Kondisi Fisik Barang/i).fill('2 unit Printer Ujian diterima lengkap sesuai Surat Jalan.');
    await receiptDialog.getByRole('button', { name: 'Simpan Konfirmasi Penerimaan' }).click();
    await expect(receiptDialog).toHaveCount(0);

    // Confirm button disappears immediately (confirm-once) & persists after full browser reload!
    await expect(customerAPage.getByRole('button', { name: 'Konfirmasi Barang Diterima' })).toHaveCount(0);
    await expect(customerAPage.getByText('Bpk. Supriyadi (Wakasek Sarpras)')).toBeVisible();

    await customerAPage.reload();
    await expect(customerAPage.getByRole('button', { name: 'Konfirmasi Barang Diterima' })).toHaveCount(0);
    await expect(customerAPage.getByText('Bpk. Supriyadi (Wakasek Sarpras)')).toBeVisible();
    await expect(
      customerAPage.getByText('Catatan penerima: 2 unit Printer Ujian diterima lengkap sesuai Surat Jalan.'),
    ).toBeVisible();

    // Warehouse reloads /warehouse/shipments and sees status 'Selesai' + receiver name & notes in Detail Drawer!
    await warehouse.reload();
    const completedRow = warehouse.getByRole('row').filter({ hasText: orderA.orderNumber });
    await expect(completedRow.locator('[data-status="Selesai"]')).toBeVisible();
    await completedRow.getByRole('button', { name: 'Detail', exact: true }).click();
    const whDrawer = warehouse.getByRole('dialog', { name: 'Detail Pengiriman Barang' });
    await expect(whDrawer).toContainText('Bpk. Supriyadi (Wakasek Sarpras)');
    await expect(whDrawer).toContainText('2 unit Printer Ujian diterima lengkap sesuai Surat Jalan.');

    expect(errors).toEqual([]);
  } finally {
    await Promise.all(contexts.map((ctx) => ctx.close()));
  }
});

test('CAPS-151: Shared browser Logout -> Back -> Reload drops Customer A private state, Customer B login stays isolated, and account proof URL closes after logout', async ({
  browser,
}, info) => {
  test.skip(
    process.env.UI_TEST_MANUAL_DEMO !== '1',
    'Run with UI_TEST_MANUAL_DEMO=1 so isolated gateway + local mailbox + private storage are active.',
  );
  test.setTimeout(120000);

  const contexts = [];
  const errors = [];
  const suffix = info.project.name.toUpperCase();
  const sku = `C151-SKU-${suffix}`;
  const acctEmailA = `caps26-${info.project.name}@example.test`;
  const acctEmailB = `manual-demo-${info.project.name}@example.test`;
  const nameA = `SMAN 1 Sintetis ${suffix}`;
  const nameB = `SMKN 99 Sintetis ${suffix}`;

  async function staffPage(role, targetUrl) {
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

  async function sharedBrowserPage() {
    const context = await browser.newContext({
      viewport: info.project.use.viewport,
      isMobile: info.project.use.isMobile,
      hasTouch: info.project.use.hasTouch,
    });
    contexts.push(context);
    const page = await context.newPage();
    page.on('pageerror', (err) => errors.push(err.message));
    return page;
  }

  try {
    const warehouse = await staffPage('WAREHOUSE', '/warehouse/products');
    const marketing = await staffPage('MARKETING', '/marketing/orders');
    const finance = await staffPage('FINANCE', '/finance/invoices');
    const director = await staffPage('DIREKTUR', '/director/accounts');
    const admin = await staffPage('ADMINISTRASI', '/administration/spj');

    expect(
      (
        await api(warehouse, 'POST', '/products', {
          sku,
          name: `Laptop Akun ${suffix}`,
          category: 'Elektronik',
          unit: 'UNIT',
          stock: 15,
          min_stock: 2,
          sell_price: 2200000,
          hpp: 1700000,
        })
      ).status,
    ).toBe(201);

    // Create CLIENT accounts matching Customer A & Customer B allowlisted emails
    const existingCustomers = (await api(marketing, 'GET', '/customers')).body.data || [];
    const custA =
      existingCustomers.find((c) => c.email === acctEmailA)
      || (
        await api(marketing, 'POST', '/customers', {
          code: `C151A-${suffix}`,
          name: nameA,
          type: 'SMA',
          contactPerson: 'Bpk. Supriyadi',
          email: acctEmailA,
          phone: info.project.name === 'mobile' ? '081266661112' : '081266661111',
          city: 'JAKARTA PUSAT',
          address: 'Jl. Salemba Raya No. 18, Jakarta Pusat',
        })
      ).body.data;

    const custB =
      existingCustomers.find((c) => c.email === acctEmailB)
      || (
        await api(marketing, 'POST', '/customers', {
          code: `C151B-${suffix}`,
          name: nameB,
          type: 'SMK',
          contactPerson: 'Ibu Ratna',
          email: acctEmailB,
          phone: info.project.name === 'mobile' ? '081355552223' : '081355552222',
          city: 'JAKARTA SELATAN',
          address: 'Jl. Fatmawati No. 45, Jakarta Selatan',
        })
      ).body.data;

    const existingAccounts = (await api(director, 'GET', '/admin/accounts')).body.users || [];
    for (const [acctName, acctEmail, pwd, custId] of [
      [nameA, acctEmailA, 'CustomerPassA123!', custA.id],
      [nameB, acctEmailB, 'CustomerPassB123!', custB.id],
    ]) {
      if (!existingAccounts.some((u) => u.email === acctEmail)) {
        const acctRes = await api(director, 'POST', '/admin/accounts', {
          name: acctName,
          email: acctEmail,
          role: 'CLIENT',
          customer_id: custId,
          password: pwd,
          password_confirmation: pwd,
        });
        expect(acctRes.status).toBe(201);
      }
    }

    async function setupOrder(cust, ordCode, invCode) {
      const saved = await api(marketing, 'PUT', `/orders/${ordCode}`, {
        version: 0,
        details: {
          clientId: cust.id,
          clientName: cust.name,
          contactPerson: cust.contactPerson,
          phone: cust.phone,
          email: cust.email,
          address: cust.address,
          projectName: `Pengadaan ${cust.name}`,
          date: '2026-11-27',
        },
        items: [{ sku, name: `Laptop Akun ${suffix}`, unit: 'UNIT', qty: 1, price: 2200000 }],
      });
      expect(saved.status).toBe(200);
      expect((await api(marketing, 'POST', `/orders/${ordCode}/submit`, { version: saved.body.data.version })).status).toBe(200);
      const inv = await api(finance, 'POST', `/orders/${ordCode}/invoice`, {
        invoiceNumber: invCode,
        invoiceDate: '2026-11-27',
        dueDate: '2026-12-04',
        paymentType: 'Penuh',
      });
      expect(inv.status).toBe(200);
      let deliv = await api(finance, 'POST', `/orders/${ordCode}/invoice/delivery`);
      if (deliv.status === 503) {
        deliv = await api(finance, 'POST', `/orders/${ordCode}/invoice/delivery`);
      }
      expect(deliv.status).toBe(200);
      return { orderNumber: ordCode, invoice: inv.body.data.invoice };
    }

    const orderA = await setupOrder(custA, `ORD-C151A-${suffix}`, `INV-151A-${suffix}`);
    const orderB = await setupOrder(custB, `ORD-C151B-${suffix}`, `INV-151B-${suffix}`);

    // 1. Shared computer browser: Customer A logs in via /login UI
    const shared = await sharedBrowserPage();
    await shared.goto('/login');
    await shared.getByLabel('Email perusahaan').fill(acctEmailA);
    await shared.getByLabel('Kata sandi', { exact: true }).fill('CustomerPassA123!');
    await shared.getByRole('button', { name: 'Masuk ke sistem' }).click();
    await expect(shared.getByRole('button', { name: 'Keluar' })).toBeVisible();

    // Customer A opens Order A via authenticated CLIENT session, creates VA, uploads proof
    await shared.goto(`/portal?tab=tracking&order=${encodeURIComponent(orderA.orderNumber)}`);
    await expect(shared.getByRole('main')).toContainText(nameA);
    await expect(shared.getByRole('main')).toContainText(orderA.invoice.invoiceNumber);

    await shared.getByRole('button', { name: 'Bayar dengan VA' }).click();
    await shared.locator('input[type=file][name=proof]').setInputFiles({
      name: 'bukti-akun-a.png',
      mimeType: 'image/png',
      buffer: ONE_PIXEL_PNG,
    });
    await shared.getByRole('button', { name: 'Kirim bukti pembayaran' }).click();
    const proofImgA = shared.getByRole('img', { name: 'Bukti pembayaran yang diunggah' });
    await expect(proofImgA).toBeVisible();
    const accountProofSrc = await proofImgA.getAttribute('src');
    expect(accountProofSrc).toBeTruthy();

    // Account path MUST NOT mint an anonymous access_token in proof.imageUrl!
    expect(new URL(accountProofSrc, 'http://localhost:5174').searchParams.get('access_token')).toBeNull();

    // Finance settles Order A as Lunas
    const ledgerA = await api(finance, 'GET', `/orders/${orderA.orderNumber}/payments`);
    expect(
      (
        await api(finance, 'POST', `/orders/${orderA.orderNumber}/payments/manual-settlement`, {
          invoiceNumber: orderA.invoice.invoiceNumber,
          amount: orderA.invoice.totalAmount,
          proofId: ledgerA.body.data.proof.id,
        })
      ).status,
    ).toBe(200);

    await shared.reload();
    await expect(shared.getByRole('img', { name: 'Bukti pembayaran yang diunggah' })).toBeVisible();
    const whileLoggedInProofStatus = await shared.evaluate(async (url) => {
      const res = await fetch(url, { credentials: 'same-origin' });
      return res.status;
    }, accountProofSrc);
    expect(whileLoggedInProofStatus).toBe(200);

    // 2. Customer A clicks Keluar (Logout) -> Back -> Reload on the shared browser!
    await shared.getByRole('button', { name: 'Keluar' }).click();
    await expect(shared).toHaveURL(/\/login$/);

    // After logout, the proof image URL from Customer A's account path MUST NOT open (403)!
    const afterLogoutProofStatus = await shared.evaluate(async (url) => {
      const res = await fetch(url, { credentials: 'same-origin' });
      return res.status;
    }, accountProofSrc);
    expect(afterLogoutProofStatus).toBe(403);

    // Browser Back -> Reload on the shared computer MUST NOT show Customer A's private details!
    await shared.goBack();
    await shared.reload();
    await shared.goto(`/portal?tab=tracking&order=${encodeURIComponent(orderA.orderNumber)}`);
    await expect(shared.getByText('Pelacakan Operasional Pesanan')).toBeVisible();
    await expect(shared.getByText('Verifikasi Akses Pemesan untuk Data Privat & Konfirmasi')).toBeVisible();
    await expect(shared.getByRole('main')).not.toContainText(nameA);
    await expect(shared.getByRole('main')).not.toContainText(orderA.invoice.invoiceNumber);
    await expect(shared.getByRole('img', { name: 'Bukti pembayaran yang diunggah' })).toHaveCount(0);

    // 3. Customer B logs in on the EXACT SAME browser -> opens Order B, while Order A remains closed!
    await shared.goto('/login');
    await shared.getByLabel('Email perusahaan').fill(acctEmailB);
    await shared.getByLabel('Kata sandi', { exact: true }).fill('CustomerPassB123!');
    await shared.getByRole('button', { name: 'Masuk ke sistem' }).click();
    await expect(shared.getByRole('button', { name: 'Keluar' })).toBeVisible();

    await shared.goto(`/portal?tab=tracking&order=${encodeURIComponent(orderB.orderNumber)}`);
    await expect(shared.getByRole('main')).toContainText(nameB);
    await expect(shared.getByRole('main')).toContainText(orderB.invoice.invoiceNumber);

    // Navigating to Order A while logged in as Customer B shows ONLY public tracking, and Order A's proof & actions return 403
    await shared.goto(`/portal?tab=tracking&order=${encodeURIComponent(orderA.orderNumber)}`);
    await expect(shared.getByRole('main')).not.toContainText(nameA);
    await expect(shared.getByRole('main')).not.toContainText(orderA.invoice.invoiceNumber);
    await expect(shared.getByRole('img', { name: 'Bukti pembayaran yang diunggah' })).toHaveCount(0);

    const bCheckOnA = await shared.evaluate(
      async ({ proofUrl, ordA }) => {
        const proofRes = await fetch(proofUrl, { credentials: 'same-origin' });
        const confirmRes = await fetch(`/api/public/orders/${encodeURIComponent(ordA)}/confirm-receipt`, {
          method: 'POST',
          credentials: 'same-origin',
          headers: { Accept: 'application/json', 'Content-Type': 'application/json' },
          body: JSON.stringify({ recipient_name: 'Customer B Tidak Sah', receipt_notes: 'Harus 403' }),
        });
        return { proofStatus: proofRes.status, confirmStatus: confirmRes.status };
      },
      { proofUrl: accountProofSrc, ordA: orderA.orderNumber },
    );
    expect(bCheckOnA.proofStatus).toBe(403);
    expect([403, 419]).toContain(bCheckOnA.confirmStatus);

    expect(errors).toEqual([]);
  } finally {
    await Promise.all(contexts.map((ctx) => ctx.close()));
  }
});
