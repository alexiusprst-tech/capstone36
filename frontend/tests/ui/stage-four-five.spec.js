import { test, expect } from '@playwright/test';
import { signIn } from './helpers/session';

test('Wide request and verification tables support keyboard scrolling', async ({ page }, info) => {
  async function checkTable(name) {
    const region = page.getByRole('region', { name });
    await expect(region.getByRole('table')).toBeVisible();
    await region.focus();
    await expect(region).toBeFocused();
    if (info.project.name === 'mobile') {
      await page.keyboard.press('ArrowRight');
      await expect.poll(() => region.evaluate(node => node.scrollLeft)).toBeGreaterThan(0);
    }
  }
  await page.goto('/portal?tab=request');
  await checkTable(/Rincian Barang Kebutuhan/);
  await signIn(page, 'DIREKTUR');
  await page.goto('/director/verification');
  const filters = page.getByRole('group', { name: 'Filter verifikasi pesanan' });
  for (const [button, heading] of [
    [/Antrean Menunggu Telaah/, /Antrean Menunggu Telaah Direktur/],
    [/Riwayat Keputusan/, /Riwayat Keputusan/],
  ]) {
    const filter = filters.getByRole('button', { name: button });
    await filter.focus();
    await page.keyboard.press('Space');
    await expect(filter).toHaveAttribute('aria-pressed', 'true');
    await expect(filters.locator('[aria-pressed="true"]')).toHaveCount(1);
    await checkTable(heading);
  }
});

test('Warehouse Stage 4 keeps sortable catalog, filter groups and all 6 routes usable at each viewport', async ({ page }, info) => {
  test.setTimeout(180000);
  await signIn(page, 'WAREHOUSE');
  await page.emulateMedia({ reducedMotion: 'reduce' });
  const errors = [];
  page.on('pageerror', error => errors.push(error.message));

  for (const route of ['dashboard', 'products', 'inventory', 'fulfillment', 'delivery-notes', 'shipments']) {
    await page.goto('/warehouse/' + route);
    await expect(page.locator('h1')).toHaveCount(1);
    await expect(page.locator('h1')).toBeVisible();
    expect(await page.evaluate(() => document.documentElement.scrollWidth - innerWidth), route).toBeLessThanOrEqual(1);

    if (route === 'products') {
      const nameBtn = page.getByRole('button', { name: 'Nama Barang', exact: true });
      await nameBtn.focus();
      await page.keyboard.press('Enter');
      await expect(page.getByRole('columnheader', { name: 'Nama Barang' })).toHaveAttribute('aria-sort', 'ascending');
      await page.keyboard.press('Space');
      await expect(page.getByRole('columnheader', { name: 'Nama Barang' })).toHaveAttribute('aria-sort', 'descending');
    }

    if (route === 'fulfillment' || route === 'shipments') {
      const groups = { fulfillment: 'Alur pengadaan', shipments: 'Status pengiriman' };
      const group = page.getByRole('group', { name: groups[route], exact: true });
      const buttons = group.getByRole('button');
      await buttons.nth(1).focus();
      await page.keyboard.press('Space');
      // Fulfillment tabs switch through an Inertia query visit, so allow for server latency.
      await expect(buttons.nth(1)).toHaveAttribute('aria-pressed', 'true', { timeout: 15000 });
      await expect(buttons.first()).toHaveAttribute('aria-pressed', 'false');
      await expect(buttons.nth(1)).toHaveCSS('background-color', 'rgb(37, 99, 235)');
      await expect(buttons.first()).toHaveCSS('background-color', 'rgb(255, 255, 255)');
      if (info.project.name === 'mobile') {
        expect((await buttons.nth(1).boundingBox()).height).toBeGreaterThanOrEqual(44);
      }
    }

    if (route === 'shipments') {
      await page.evaluate(() => { document.body.style.zoom = '200%'; });
      expect(await page.evaluate(() => document.documentElement.scrollWidth - innerWidth)).toBeLessThanOrEqual(1);
      await page.evaluate(() => { document.body.style.zoom = ''; });
    }
  }
  expect(errors).toEqual([]);
});

test('Administration Stage 4 and Common Stage 5 views remain clean and accessible at each viewport', async ({ page }, info) => {
  test.setTimeout(180000);
  await signIn(page, 'ADMINISTRASI');
  await page.emulateMedia({ reducedMotion: 'reduce' });
  const errors = [];
  page.on('pageerror', error => errors.push(error.message));

  for (const route of ['/administration/dashboard', '/administration/spj', '/administration/notifications', '/administration/profile']) {
    await page.goto(route);
    await expect(page.locator('h1')).toHaveCount(1);
    await expect(page.locator('h1')).toBeVisible();
    expect(await page.evaluate(() => document.documentElement.scrollWidth - innerWidth), route).toBeLessThanOrEqual(1);

    if (route === '/administration/notifications') {
      const group = page.getByRole('group', { name: 'Filter notifikasi', exact: true });
      const buttons = group.getByRole('button');
      await buttons.nth(1).focus();
      await page.keyboard.press('Space');
      await expect(buttons.nth(1)).toHaveAttribute('aria-pressed', 'true');
      await expect(buttons.nth(1)).toHaveCSS('background-color', 'rgb(37, 99, 235)');
      await expect(buttons.first()).toHaveCSS('background-color', 'rgb(255, 255, 255)');
      if (info.project.name === 'mobile') {
        expect((await buttons.nth(1).boundingBox()).height).toBeGreaterThanOrEqual(44);
      }
    }
  }
  expect(errors).toEqual([]);
});

test('Public Portal and Supplier Portal Stage 5 enforce button hierarchy, white KPI cards and keyboard tabs', async ({ page }, info) => {
  test.setTimeout(180000);
  await page.emulateMedia({ reducedMotion: 'reduce' });
  const errors = [];
  page.on('pageerror', error => errors.push(error.message));

  await page.goto('/portal?tab=request');
  await expect(page.locator('h1')).toHaveCount(1);
  expect(await page.evaluate(() => document.documentElement.scrollWidth - innerWidth)).toBeLessThanOrEqual(1);
  const catalogBtn = page.getByRole('button', { name: 'Pilih dari Master Katalog', exact: true });
  const customBtn = page.getByRole('button', { name: 'Tambah Item Custom', exact: true });
  await expect(catalogBtn).toHaveCSS('background-color', 'rgb(37, 99, 235)');
  await expect(customBtn).toHaveCSS('background-color', 'rgb(255, 255, 255)');

  await page.goto('/portal?tab=tracking');
  await expect(page.locator('h1')).toHaveCount(1);
  expect(await page.evaluate(() => document.documentElement.scrollWidth - innerWidth)).toBeLessThanOrEqual(1);

  await signIn(page, 'SUPPLIER');
  await page.goto('/supplier/portal');
  await expect(page.locator('h1')).toHaveCount(1);
  expect(await page.evaluate(() => document.documentElement.scrollWidth - innerWidth)).toBeLessThanOrEqual(1);

  const logoutBtn = page.getByRole('button', { name: 'Keluar dari portal supplier', exact: true });
  await expect(logoutBtn).toHaveCSS('background-color', 'rgb(255, 255, 255)');

  const group = page.getByRole('group', { name: 'Menu layanan supplier', exact: true });
  const tabs = group.getByRole('button');
  await tabs.nth(1).focus();
  await page.keyboard.press('Space');
  await expect(tabs.nth(1)).toHaveAttribute('aria-pressed', 'true');
  await expect(tabs.nth(1)).toHaveCSS('background-color', 'rgb(37, 99, 235)');
  await expect(tabs.first()).toHaveCSS('background-color', 'rgb(255, 255, 255)');
  if (info.project.name === 'mobile') {
    expect((await tabs.nth(1).boundingBox()).height).toBeGreaterThanOrEqual(44);
  }

  expect(errors).toEqual([]);
});
