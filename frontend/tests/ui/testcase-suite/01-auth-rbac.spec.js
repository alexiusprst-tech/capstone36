import { test, expect } from '@playwright/test';
import { signIn } from '../helpers/session';
import { api, loginViaUi, openStaffPage, uid } from './_helpers';

test.describe('Sheet 01 — Autentikasi, Password, Profil, Notifikasi & RBAC', () => {
  test.describe.configure({ mode: 'serial' });

  test('[TC.Auth.001.001] Login valid mengarahkan setiap 7 role (internal, client & supplier) ke halaman beranda masing-masing', async ({ browser }, info) => {
    test.setTimeout(90000);
    const cases = [
      ['marketing@example.test', /\/marketing\/dashboard$/],
      ['direktur@example.test', /\/director\/dashboard$/],
      ['administrasi@example.test', /\/administration\/dashboard$/],
      ['warehouse@example.test', /\/warehouse\/dashboard$/],
      ['finance@example.test', /\/finance\/dashboard$/],
      ['client@example.test', /\/portal(\?.*)?$/],
      ['supplier@example.test', /\/supplier\/portal/],
    ];
    for (const [email, expectedUrl] of cases) {
      const ctx = await browser.newContext({ viewport: info.project.use.viewport });
      const page = await ctx.newPage();
      await loginViaUi(page, email, 'ui-test-password');
      await expect(page).toHaveURL(expectedUrl);
      await ctx.close();
    }
  });

  test('[TC.Auth.001.002] Login dengan kata sandi salah ditolak dengan pesan error', async ({ page }) => {
    await loginViaUi(page, 'marketing@example.test', 'sandi-salah-999');
    await expect(page.getByRole('alert')).toBeVisible();
    await expect(page).toHaveURL(/\/login/);
  });

  test('[TC.Auth.001.003] Login dengan email tidak terdaftar ditolak dengan pesan error', async ({ page }) => {
    await loginViaUi(page, 'tidak.terdaftar@alpharo.test', 'ui-test-password');
    await expect(page.getByRole('alert')).toBeVisible();
    await expect(page).toHaveURL(/\/login/);
  });

  test('[TC.Auth.001.004] Toggle Lihat/Tutup kata sandi pada halaman Login berfungsi', async ({ page }) => {
    await page.goto('/login');
    const pwd = page.getByLabel('Kata sandi', { exact: true });
    await pwd.fill('Rahasia123!');
    await expect(pwd).toHaveAttribute('type', 'password');
    await page.getByRole('button', { name: 'Tampilkan kata sandi', exact: true }).click();
    await expect(pwd).toHaveAttribute('type', 'text');
    await page.getByRole('button', { name: 'Sembunyikan kata sandi', exact: true }).click();
    await expect(pwd).toHaveAttribute('type', 'password');
  });

  test('[TC.Auth.002.001] Akun baru dengan sandi default password123 wajib ganti sandi saat login pertama lalu masuk dashboard', async ({ browser }, info) => {
    test.setTimeout(60000);
    const email = `firstlogin-${uid('u').toLowerCase()}@example.test`;
    const dir = await openStaffPage(browser, info, 'DIREKTUR', '/director/accounts');
    const created = await api(dir.page, 'POST', '/admin/accounts', {
      name: 'User Login Pertama',
      email,
      role: 'MARKETING',
    });
    expect(created.status).toBe(201);
    await dir.context.close();

    const ctx = await browser.newContext({ viewport: info.project.use.viewport });
    const page = await ctx.newPage();
    await loginViaUi(page, email, 'password123');
    await expect(page).toHaveURL(/\/change-password$/);
    await expect(page.getByRole('heading', { name: 'Buat Kata Sandi Pribadi' })).toBeVisible();

    await page.locator('#change-current-password').fill('password123');
    await page.locator('#change-new-password').fill('AlpharoBaru#2026');
    await page.locator('#change-confirm-password').fill('AlpharoBaru#2026');
    await page.getByRole('button', { name: 'Simpan & Lanjutkan' }).click();
    await expect(page).toHaveURL(/\/marketing\/dashboard$/);
    await ctx.close();
  });

  test('[TC.Auth.002.002] Akun wajib ganti sandi ditolak saat memaksa akses dashboard sebelum ganti sandi', async ({ browser }, info) => {
    const email = `mustchg-${uid('u').toLowerCase()}@example.test`;
    const dir = await openStaffPage(browser, info, 'DIREKTUR', '/director/accounts');
    expect((await api(dir.page, 'POST', '/admin/accounts', { name: 'User Paksa', email, role: 'WAREHOUSE' })).status).toBe(201);
    await dir.context.close();

    const ctx = await browser.newContext({ viewport: info.project.use.viewport });
    const page = await ctx.newPage();
    await loginViaUi(page, email, 'password123');
    await expect(page).toHaveURL(/\/change-password$/);
    await page.goto('/warehouse/dashboard');
    await expect(page).toHaveURL(/\/change-password$/);
    await ctx.close();
  });

  test('[TC.Auth.002.003] Ubah kata sandi dengan konfirmasi tidak cocok atau sandi lemah ditolak oleh validasi', async ({ browser }, info) => {
    const email = `weakpwd-${uid('u').toLowerCase()}@example.test`;
    const dir = await openStaffPage(browser, info, 'DIREKTUR', '/director/accounts');
    expect((await api(dir.page, 'POST', '/admin/accounts', { name: 'User Lemah', email, role: 'FINANCE' })).status).toBe(201);
    await dir.context.close();

    const ctx = await browser.newContext({ viewport: info.project.use.viewport });
    const page = await ctx.newPage();
    await loginViaUi(page, email, 'password123');
    await expect(page).toHaveURL(/\/change-password$/);

    await page.locator('#change-current-password').fill('password123');
    await page.locator('#change-new-password').fill('AlpharoBaru#2026');
    await page.locator('#change-confirm-password').fill('Berbeda#2026');
    await page.getByRole('button', { name: 'Simpan & Lanjutkan' }).click();
    await expect(page.getByRole('alert')).toBeVisible();
    await expect(page).toHaveURL(/\/change-password$/);
    await ctx.close();
  });

  test('[TC.Auth.003.001] Pengguna belum login mengakses rute internal diarahkan ke halaman Login', async ({ page }) => {
    await page.goto('/finance/purchases');
    await expect(page).toHaveURL(/\/login\?redirect=/);
    await page.goto('/director/accounts');
    await expect(page).toHaveURL(/\/login\?redirect=/);
  });

  test('[TC.Auth.003.002] Kontrol RBAC menolak akses lintas role ke halaman dan API role lain', async ({ page }) => {
    await signIn(page, 'MARKETING');
    await page.goto('/director/accounts');
    await expect(page).toHaveURL(/\/marketing\/dashboard$/);

    await page.goto('/finance/purchases');
    await expect(page).toHaveURL(/\/marketing\/dashboard$/);

    const forbiddenApi = await api(page, 'GET', '/admin/accounts');
    expect(forbiddenApi.status).toBe(403);
  });

  test('[TC.Auth.003.003] Logout mengakhiri sesi server, mengarahkan ke Portal Publik, dan mencegah akses kembali ke halaman internal', async ({ page }, testInfo) => {
    await signIn(page, 'WAREHOUSE');
    await page.goto('/warehouse/dashboard');
    if (testInfo.project.use.isMobile) {
      await page.getByRole('button', { name: 'Buka navigasi', exact: true }).click();
    }
    await page.getByRole('button', { name: 'Keluar dari sistem', exact: true }).first().click();
    await expect(page).toHaveURL(/\/portal(\?.*)?$/);
    await page.goto('/warehouse/dashboard');
    await expect(page).toHaveURL(/\/login\?redirect=/);
  });

  test('[TC.Auth.004.001] Endpoint lupa kata sandi menerima email valid dan memproses permintaan reset', async ({ page }) => {
    await page.goto('/login');
    const res = await api(page, 'POST', '/auth/forgot-password', { email: 'marketing@example.test' });
    expect([200, 202]).toContain(res.status);
  });

  test('[TC.Auth.004.002] Endpoint lupa kata sandi menolak format email tidak valid', async ({ page }) => {
    await page.goto('/login');
    const res = await api(page, 'POST', '/auth/forgot-password', { email: 'bukan-email-valid' });
    expect(res.status).toBe(422);
  });

  test('[TC.Auth.005.001] Halaman Profil menampilkan identitas, peran aktif, dan matriks wewenang pengguna', async ({ page }) => {
    await signIn(page, 'MARKETING');
    await page.goto('/marketing/profile');
    await expect(page.getByRole('heading', { name: 'Profil Pengguna & Hak Akses' })).toBeVisible();
    await expect(page.getByText('marketing@example.test')).toBeVisible();
    await expect(page.getByRole('heading', { name: /Wewenang & Hak Akses Peran/ })).toBeVisible();
  });

  test('[TC.Auth.005.002] Pusat Notifikasi tampil rapi, badge notifikasi hanya angka tanpa card, dan aksi tandai dibaca berfungsi', async ({ page }) => {
    await signIn(page, 'MARKETING');
    await page.goto('/marketing/notifications');
    await expect(page.getByRole('heading', { name: 'Pusat Notifikasi Terpadu' })).toBeVisible();
    await page.getByRole('button', { name: 'Buka pusat notifikasi', exact: true }).click();
    const popover = page.locator('#notification-panel');
    await expect(popover).toBeVisible();
    await expect(popover.locator('.ui-count')).toHaveText(/^\d+$/);
    await expect(popover).not.toContainText(/\d+\s+Baru/);
    await page.getByRole('button', { name: 'Buka pusat notifikasi', exact: true }).click();
    await page.getByRole('button', { name: 'Tandai Semua Sudah Dibaca' }).click();
    await expect(page.getByRole('button', { name: /^Belum Dibaca\s+0$/ })).toBeVisible();
  });
});
