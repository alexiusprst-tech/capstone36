import { test, expect } from '@playwright/test';
import { signIn } from './helpers/session';

test('Warehouse Cek Resi shows shipping status without duplicating notes or Catatan Posisi Supplier', async ({ page }, info) => {
  const expected = [
    ['Sedang Dipersiapkan & Dikemas (Packing)', 'Sedang Dipersiapkan & Dikemas', '📦'],
    ['Kurir Mengambil Barang (Dispatched)', 'Kurir Mengambil Barang (Dispatched)', '🚚'],
    ['Menuju Alamat Gudang CV Alpharo (Out for Delivery)', 'Menuju Alamat Gudang (Out for Delivery)', '📍'],
    ['Penundaan Pengiriman / Kendala Rute (Delayed)', 'Penundaan Pengiriman / Kendala Rute', '⚠️'],
    ['Barang Pengganti Sedang Dikirim (Retur)', 'Barang Pengganti Sedang Dikirim (Retur)', '🚚'],
  ];
  const packagingNote = 'Barang dikemas rapi dalam kemasan bersegel resmi garansi distributor.';
  const purchaseWithHistory = {
    id: 1,
    purchase_code: 'PO-STATUS-ICONS',
    status: 'DIPESAN',
    progress_persisted: true,
    progress_version: 6,
    default_supplier: 'Supplier Tampilan',
    project_name: 'Project Status',
    total_price: 100,
    receipts: [],
    receipt_summary: [],
    delivery_info: {
      shipping_status: expected[2][0],
      courier: 'Kurir Pengujian',
      tracking_number: 'RESI-ICONS',
      current_location: 'Gudang Supplier (Supplier Tampilan)',
      notes: packagingNote,
      milestones: [
        {
          status: expected[1][0],
          timestamp: '27 Nov 2026 10.55 WIB',
          location: 'Gudang Supplier (Supplier Tampilan)',
          notes: packagingNote,
        },
      ],
    },
    progress_history: expected.map(([status], index) => ({
      version: index + 1,
      action: index ? 'tracking' : 'dispatch',
      user: 'Petugas Supplier',
      role: 'SUPPLIER',
      timestamp: `2026-11-20T0${index}:00:00Z`,
      before: index ? { delivery_info: { shipping_status: expected[index - 1][0], notes: packagingNote } } : {},
      after: { delivery_info: { shipping_status: status, notes: packagingNote } },
    })),
  };

  const legacyPurchaseFallback = {
    id: 2,
    purchase_code: 'PO-LEGACY-MILESTONES',
    status: 'DIPESAN',
    progress_persisted: true,
    progress_version: 1,
    default_supplier: 'Supplier Lama',
    total_price: 100,
    receipts: [],
    receipt_summary: [],
    delivery_info: {
      shipping_status: expected[1][0],
      courier: 'Kurir Lama',
      tracking_number: 'RESI-LAMA',
      milestones: [
        { status: 'Kurir Menjemput Paket (Dispatched)' },
        { status: 'Menunggu jadwal bongkar' },
        { status: '' },
      ],
    },
    progress_history: [],
  };

  await signIn(page, 'WAREHOUSE');
  const errors = [];
  const writes = [];
  page.on('pageerror', error => errors.push(error.message));
  page.on('request', request => {
    if (new URL(request.url()).pathname.startsWith('/api/') && request.method() !== 'GET') writes.push(request.url());
  });
  await page.route('**/api/purchases', route =>
    route.fulfill({ json: { success: true, data: [purchaseWithHistory, legacyPurchaseFallback] } }),
  );

  await page.goto('/warehouse/fulfillment?tab=inbound');
  const card = page.locator('article').filter({ has: page.getByRole('heading', { name: 'PO-STATUS-ICONS', exact: true }) });
  await expect(card.locator('[data-shipping-status]').getByTestId('shipping-status-icon')).toHaveText('📍');

  await page.getByRole('button', { name: 'Cek Resi PO-STATUS-ICONS', exact: true }).click();
  const tracking = page.getByRole('dialog', { name: 'Tracking Pengiriman PO-STATUS-ICONS', exact: true });
  const current = tracking.locator('dl > div').filter({ hasText: 'Status Pengiriman' });
  await expect(current).toContainText('Menuju Alamat Gudang (Out for Delivery)');
  await expect(current.getByTestId('shipping-status-icon')).toHaveText('📍');

  // Assert zero duplicate Catatan Posisi Supplier section and packaging note appears ONLY ONCE (not 3x!).
  await expect(tracking.getByText('Catatan Posisi Supplier')).toHaveCount(0);
  await expect(tracking.getByText(packagingNote, { exact: true })).toHaveCount(1);
  await expect(tracking.locator('ol')).toHaveCount(1);

  for (const [, label, icon] of expected) {
    const event = tracking.locator('ol').first().locator('li').filter({ hasText: label });
    await expect(event.locator('[data-shipping-status]')).toContainText(label);
    await expect(event.getByTestId('shipping-status-icon')).toHaveText(icon);
    await expect(event.getByTestId('shipping-status-icon')).toHaveAttribute('aria-hidden', 'true');
  }
  await tracking.getByRole('button', { name: 'Tutup dialog', exact: true }).click();

  // Fallback milestones still render cleanly when progress_history is empty.
  await page.getByRole('button', { name: 'Cek Resi PO-LEGACY-MILESTONES', exact: true }).click();
  const fallbackDialog = page.getByRole('dialog', { name: 'Tracking Pengiriman PO-LEGACY-MILESTONES', exact: true });
  const fallbackList = fallbackDialog.locator('ol').first();
  await expect(fallbackList).toContainText('Kurir Mengambil Barang (Dispatched)');
  await expect(fallbackList).toContainText('Menunggu jadwal bongkar');
  const blank = fallbackList.locator('li').last();
  await expect(blank).toContainText('Pembaruan pengiriman');
  await expect(blank.getByTestId('shipping-status-icon')).toHaveText('ℹ️');

  expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(info.project.use.viewport.width + 1);
  expect(writes).toEqual([]);
  expect(errors).toEqual([]);
});
