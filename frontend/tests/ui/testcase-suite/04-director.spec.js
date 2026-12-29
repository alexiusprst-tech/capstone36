import { test, expect } from '@playwright/test';
import { signIn } from '../helpers/session';
import { api, createSubmittedOrder, ensureCustomer, ensureProduct, openStaffPage, uid } from './_helpers';

test.describe('Sheet 04 — Modul Direktur (3 Fitur Utama: Dashboard, Approval Pesanan & Pengelola Akun)', () => {
  test('[TC.Dir.001.001] Dashboard Eksekutif Direktur memuat KPI tanpa error dan sidebar hanya menampilkan tepat 3 fitur utama (R9)', async ({ page }) => {
    const errors = [];
    page.on('pageerror', (e) => errors.push(e.message));
    await signIn(page, 'DIREKTUR');
    await page.goto('/director/dashboard');
    await expect(page.locator('h1')).toBeVisible();
    const sidebarLinks = page.locator('#app-sidebar nav a');
    await expect(sidebarLinks).toHaveCount(3);
    await expect(page.locator('#app-sidebar nav')).toContainText('Dashboard');
    await expect(page.locator('#app-sidebar nav')).toContainText('Approval Pesanan');
    await expect(page.locator('#app-sidebar nav')).toContainText('Pengelola Akun');
    await expect(page.locator('a[href*="/director/monitoring"]')).toHaveCount(0);
    await expect(page.locator('a[href*="/director/reports"]')).toHaveCount(0);
    expect(errors).toEqual([]);
  });

  test('[TC.Dir.002.001] Direktur menelaah dan menyetujui (Approve) order >= Rp 5.000.000 sehingga berpindah ke Siap Invoice', async ({ browser }, info) => {
    test.setTimeout(60000);
    const wh = await openStaffPage(browser, info, 'WAREHOUSE', '/warehouse/products');
    const prod = await ensureProduct(wh.page, { sell_price: 2500000, stock: 20 });
    await wh.context.close();

    const mkt = await openStaffPage(browser, info, 'MARKETING', '/marketing/orders');
    const cust = await ensureCustomer(mkt.page);
    const ord = await createSubmittedOrder(mkt.page, cust, prod, { qty: 3 });
    await mkt.context.close();

    const dir = await openStaffPage(browser, info, 'DIREKTUR', '/director/verification');
    await dir.page.getByRole('button', { name: 'Muat Ulang Antrean' }).click();
    const row = dir.page.getByRole('row').filter({ hasText: ord.orderNumber });
    await expect(row).toBeVisible({ timeout: 15000 });

    const approved = await api(dir.page, 'POST', `/orders/${ord.orderNumber}/approve`, {
      version: ord.version,
      notes: 'Disetujui Direktur untuk eksekusi.',
    });
    expect(approved.status).toBe(200);
    expect(approved.body.data.status).toMatch(/Siap Invoice|Disetujui/i);

    await dir.page.reload();
    await dir.page.getByRole('button', { name: /Riwayat Keputusan/ }).click();
    await expect(dir.page.getByRole('main')).toContainText(ord.orderNumber);
    await dir.context.close();
  });

  test('[TC.Dir.002.002] Persetujuan ulang pada order yang sudah disetujui sebelumnya ditolak (idempotensi/konflik status)', async ({ browser }, info) => {
    const wh = await openStaffPage(browser, info, 'WAREHOUSE', '/warehouse/products');
    const prod = await ensureProduct(wh.page, { sell_price: 2500000, stock: 20 });
    await wh.context.close();

    const mkt = await openStaffPage(browser, info, 'MARKETING', '/marketing/orders');
    const cust = await ensureCustomer(mkt.page);
    const ord = await createSubmittedOrder(mkt.page, cust, prod, { qty: 3 });
    await mkt.context.close();

    const dir = await openStaffPage(browser, info, 'DIREKTUR', '/director/verification');
    const first = await api(dir.page, 'POST', `/orders/${ord.orderNumber}/approve`, { version: ord.version });
    expect(first.status).toBe(200);

    const second = await api(dir.page, 'POST', `/orders/${ord.orderNumber}/approve`, { version: first.body.data.version });
    expect(second.ok).toBeFalsy();
    expect([400, 409, 422]).toContain(second.status);
    await dir.context.close();
  });

  test('[TC.Dir.003.001] Direktur mengembalikan order untuk revisi dengan catatan alasan yang jelas', async ({ browser }, info) => {
    const wh = await openStaffPage(browser, info, 'WAREHOUSE', '/warehouse/products');
    const prod = await ensureProduct(wh.page, { sell_price: 3000000, stock: 20 });
    await wh.context.close();

    const mkt = await openStaffPage(browser, info, 'MARKETING', '/marketing/orders');
    const cust = await ensureCustomer(mkt.page);
    const ord = await createSubmittedOrder(mkt.page, cust, prod, { qty: 3 });
    await mkt.context.close();

    const dir = await openStaffPage(browser, info, 'DIREKTUR', '/director/verification');
    const revised = await api(dir.page, 'POST', `/orders/${ord.orderNumber}/revise`, {
      version: ord.version,
      notes: 'Margin di bawah batas minimum perusahaan.',
    });
    expect(revised.status).toBe(200);
    expect(revised.body.data.status).toMatch(/Draft|Revisi/i);
    expect(revised.body.data.revisionNotes || revised.body.data.revision_notes || '').toContain('Margin');
    await dir.context.close();
  });

  test('[TC.Dir.003.002] Pengembalian revisi tanpa mengisi catatan alasan ditolak oleh validasi', async ({ browser }, info) => {
    const wh = await openStaffPage(browser, info, 'WAREHOUSE', '/warehouse/products');
    const prod = await ensureProduct(wh.page, { sell_price: 3000000, stock: 20 });
    await wh.context.close();

    const mkt = await openStaffPage(browser, info, 'MARKETING', '/marketing/orders');
    const cust = await ensureCustomer(mkt.page);
    const ord = await createSubmittedOrder(mkt.page, cust, prod, { qty: 3 });
    await mkt.context.close();

    const dir = await openStaffPage(browser, info, 'DIREKTUR', '/director/verification');
    const res = await api(dir.page, 'POST', `/orders/${ord.orderNumber}/revise`, {
      version: ord.version,
      notes: '',
    });
    expect(res.status).toBe(422);
    await dir.context.close();
  });

  test('[TC.Dir.004.001] Rute lama Monitoring Direktur otomatis diarahkan kembali ke Dashboard Eksekutif (R9)', async ({ page }) => {
    const errors = [];
    page.on('pageerror', (e) => errors.push(e.message));
    await signIn(page, 'DIREKTUR');
    await page.goto('/director/monitoring');
    await expect(page).toHaveURL(/\/director\/dashboard$/);
    await expect(page.locator('h1')).toBeVisible();
    expect(errors).toEqual([]);
  });

  test('[TC.Dir.005.001] Rute lama Laporan Direktur otomatis diarahkan kembali ke Dashboard Eksekutif (R9)', async ({ page }) => {
    const errors = [];
    page.on('pageerror', (e) => errors.push(e.message));
    await signIn(page, 'DIREKTUR');
    await page.goto('/director/reports');
    await expect(page).toHaveURL(/\/director\/dashboard$/);
    await expect(page.locator('h1')).toBeVisible();
    expect(errors).toEqual([]);
  });

  test('[TC.Dir.006.001] Direktur membuat akun baru melalui UI Kelola Akun dengan sandi default password123 dan dapat menghapusnya', async ({ page }) => {
    await signIn(page, 'DIREKTUR');
    await page.goto('/director/accounts');
    const email = `acct-${uid('dir').toLowerCase()}@example.test`;
    const name = `Staf Baru ${uid('D')}`;

    await page.getByLabel('Nama lengkap').fill(name);
    await page.getByLabel('Email', { exact: true }).fill(email);
    await page.getByLabel('Divisi').selectOption('WAREHOUSE');
    await page.getByRole('button', { name: 'Buat Akun', exact: true }).click();

    await expect(page.getByRole('status')).toBeVisible();
    const row = page.getByRole('row').filter({ hasText: email });
    await expect(row).toBeVisible();

    const list = await api(page, 'GET', '/admin/accounts');
    const created = (list.body.users || []).find((u) => u.email === email);
    expect(created).toBeTruthy();
    expect((await api(page, 'DELETE', `/admin/accounts/${created.id}`)).status).toBe(200);
  });

  test('[TC.Dir.006.002] Pembuatan akun dengan email duplikat ditolak (422)', async ({ page }) => {
    await signIn(page, 'DIREKTUR');
    await page.goto('/director/accounts');
    const res = await api(page, 'POST', '/admin/accounts', {
      name: 'Duplikat Marketing',
      email: 'marketing@example.test',
      role: 'MARKETING',
    });
    expect(res.status).toBe(422);
  });

  test('[TC.Dir.006.003] Direktur dicegah menghapus akun miliknya sendiri yang sedang aktif', async ({ page }) => {
    await signIn(page, 'DIREKTUR');
    await page.goto('/director/accounts');
    const me = await api(page, 'GET', '/auth/user');
    const del = await api(page, 'DELETE', `/admin/accounts/${me.body.user.id}`);
    expect(del.ok).toBeFalsy();
    expect([400, 403, 422]).toContain(del.status);
  });
});
