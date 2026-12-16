import { test, expect } from '@playwright/test';
import { signIn } from './helpers/session';

test('Finance Stage 3 keeps filters, sortable headers and navigation usable at each viewport', async ({ page }, info) => {
  test.setTimeout(180000);
  await signIn(page, 'FINANCE');
  await page.emulateMedia({ reducedMotion: 'reduce' });
  const errors = [];
  page.on('pageerror', error => errors.push(error.message));
  for (const route of ['dashboard', 'suppliers', 'purchases', 'purchases/create', 'invoices', 'payments', 'monitoring', 'reports']) {
    await page.goto('/finance/' + route);
    await expect(page.locator('h1')).toHaveCount(1);
    await expect(page.locator('h1')).toBeVisible();
    expect(await page.evaluate(() => document.documentElement.scrollWidth - innerWidth), route).toBeLessThanOrEqual(1);
    if (route === 'suppliers') {
      const name = page.getByRole('button', { name: 'Nama Supplier', exact: true });
      await name.focus();
      await page.keyboard.press('Enter');
      await expect(page.getByRole('columnheader', {name:'Nama Supplier'})).toHaveAttribute('aria-sort','ascending');
      await page.keyboard.press('Space');
      await expect(page.getByRole('columnheader', {name:'Nama Supplier'})).toHaveAttribute('aria-sort','descending');
    }
    if (route === 'payments' || route === 'invoices' || route === 'purchases' || route === 'monitoring' || route === 'reports') {
      const groups = { payments: 'Arah pembayaran', purchases: 'Status purchase order', invoices: 'Status invoice', monitoring: 'Filter status tagihan', reports: 'Jenis laporan' };
      const group = page.getByRole('group', { name: groups[route], exact: true });
      const buttons = group.getByRole('button');
      await buttons.nth(1).focus();
      await page.keyboard.press('Space');
      await expect(buttons.nth(1)).toHaveAttribute('aria-pressed','true');
      await expect(buttons.first()).toHaveAttribute('aria-pressed','false');
      await expect(buttons.nth(1)).toHaveCSS('background-color','rgb(37, 99, 235)');
      await expect(buttons.first()).toHaveCSS('background-color','rgb(255, 255, 255)');
      if (info.project.name === 'mobile') {
        expect((await buttons.nth(1).boundingBox()).height).toBeGreaterThanOrEqual(44);
      }
    }
    if (route === 'payments') {
      await page.screenshot({path: info.outputPath('finance-payments.png')});
      await page.evaluate(() => document.body.style.zoom = '200%');
      expect(await page.evaluate(() => document.documentElement.scrollWidth - innerWidth)).toBeLessThanOrEqual(1);
    }
    if (route === 'invoices') {
      const table = page.getByRole('region', { name: 'Daftar Tagihan Invoice Terbit' });
      await table.focus();
      await expect(table).toBeFocused();
      await expect(table).toHaveCSS('outline-style', 'solid');
      if (info.project.name === 'mobile') {
        await page.keyboard.press('ArrowRight');
        await expect.poll(() => table.evaluate(node => node.scrollLeft)).toBeGreaterThan(0);
      }
    }
  }
  expect(errors).toEqual([]);
});
