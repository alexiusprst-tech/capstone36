import { test, expect } from '@playwright/test';
import { signIn } from './helpers/session';

test('Supplier can read, filter and open the actions for incoming orders', async ({ page }, testInfo) => {
  await signIn(page, 'SUPPLIER');
  const supplier = 'PT Synnex Metrodata Indonesia';
  const base = {
    default_supplier: supplier, supplier_email: 'sales@synnexmetrodata.com',
    transaction_date: '2026-11-27', project_name: 'Pengadaan ruang kelas',
    items: [{ name: 'AC Split', qty: 7, unit: 'UNIT', supplier }],
  };
  const pending = { ...base, id: 981, purchase_code: 'PB2026112701M8CND5APDBNB6GAXGKYMR8F5D', supplier_status: 'Sedang Disiapkan', total_price: 1253000 };
  const received = { ...base, id: 982, purchase_code: 'PB20261108QA-SUPPLIER', supplier_status: 'Diterima Gudang', subtotal: 250000, total_price: 0,
    items: [{ name: 'Aglaonema Carmen (tinggi 30–50 cm)', qty: 100, unit: 'UNIT', supplier }] };
  const invoiced = { ...pending, id: 983, purchase_code: 'PB20261127-INVOICE', payment_status: 'UNPAID' };
  const shipped = { ...pending, id: 984, purchase_code: 'PB20261127-RESI', supplier_status: 'Dikirim ke Gudang CV' };
  await page.route('**/api/purchases', route => route.fulfill({ json: { data: [pending, received, invoiced, shipped] } }));
  await page.goto('/supplier/portal');
  const list = page.getByRole('region', { name: 'Daftar pesanan supplier' });
  const po = list.getByRole('article', { name: 'PO ' + pending.purchase_code, exact: true });
  const done = list.getByRole('article', { name: 'PO ' + received.purchase_code, exact: true });
  const filter = list.getByRole('combobox', { name: 'Filter status pesanan' });
  const search = list.getByRole('searchbox', { name: 'Cari pesanan pembelian' });
  await expect(po).toContainText('27 Nov 2026');
  await expect(po).toContainText('7 UNIT');
  await expect(po).toContainText('Rp 1.253.000');
  await expect(done).toContainText('Rp 0');
  await expect(done.getByRole('button')).toHaveCount(1);
  await expect(done.getByRole('button', { name: 'Detail' })).toBeVisible();
  expect(await list.evaluate(el => el.scrollWidth <= el.clientWidth + 1)).toBe(true);
  const billed = list.getByRole('article', { name: 'PO ' + invoiced.purchase_code, exact: true });
  await expect(billed).toContainText('Invoice terkirim · Menunggu pembayaran Finance');
  await expect(billed.getByRole('button', { name: 'Kirim Invoice ke Finance' })).toHaveCount(0);
  const originalViewport = page.viewportSize();
  for (const width of [originalViewport.width, testInfo.project.name === 'mobile' ? 320 : 1080]) {
    await page.setViewportSize({ ...originalViewport, width });
    for (const record of [po, billed, list.getByRole('article', { name: 'PO ' + shipped.purchase_code, exact: true })]) {
      const actions = await record.getByRole('button').evaluateAll(buttons => buttons.map(button => {
        const { top, left, right } = button.getBoundingClientRect();
        return { top, left, right };
      }));
      for (let i = 1; i < actions.length; i++) {
        expect(Math.abs(actions[i].top - actions[0].top)).toBeLessThan(2);
        expect(actions[i].left).toBeGreaterThan(actions[i - 1].right);
      }
      expect(await record.evaluate(el => el.scrollWidth <= el.clientWidth + 1)).toBe(true);
    }
  }
  await page.setViewportSize(originalViewport);
  await list.screenshot({ path: testInfo.outputPath('pesanan-masuk-supplier.png') });
  await filter.selectOption('Dikonfirmasi Supplier');
  await expect(po).toBeVisible();
  await expect(done).toHaveCount(0);
  for (const [action, title] of [
    ['Kirim Barang', 'Kirim Barang ke CV Alpharo'],
    ['Kirim Invoice ke Finance', 'Kirim Invoice ke Finance'],
    ['Detail', 'Dokumen Purchase Order'],
  ]) {
    await po.getByRole('button', { name: action, exact: true }).click();
    const dialog = page.getByRole('dialog', { name: title + ': ' + pending.purchase_code });
    await expect(dialog).toBeVisible();
    await page.keyboard.press('Escape');
    await expect(dialog).toBeHidden();
  }
  await filter.selectOption('');
  await search.fill('carmen');
  await expect(done).toBeVisible();
  await expect(po).toHaveCount(0);
  await search.fill('tidak-ada-kecocokan');
  await expect(list).toContainText('Tidak ada pesanan yang sesuai pencarian atau status.');
});
