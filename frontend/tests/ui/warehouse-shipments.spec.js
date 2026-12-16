import { test, expect } from '@playwright/test';
import { signIn } from './helpers/session';

test('warehouse dispatches order and updates arrival status inside Detail with live realtime sync to Customer Portal', async ({ context, page }) => {
  const consoleErrors = [];
  page.on('console', (msg) => {
    if (msg.type() === 'error') consoleErrors.push(msg.text());
  });

  const orderResi = 'ORD-2026-014';
  const state = {
    queue: [
      {
        sales_order_id: 101,
        order_number: orderResi,
        invoice_number: 'INV-2026-014',
        paid_at: '2026-11-26',
        customer_name: 'SDN 01 Menteng',
        project_name: 'Pengadaan Printer Administrasi Sekolah',
        destination_address: 'Jl. Besuki No. 4, Menteng, Jakarta Pusat',
        grand_total: 4500000,
        payment_status: 'Lunas',
        spj_project_id: 'PR00001',
        spj_ready: true,
        spj_bundle_version: 1,
        missing_requirements: [],
        stock_ready: true,
        default_courier_name: 'Armada Internal CV Alpharo',
        surat_jalan_number: '015/SJ-AAJ/XI/2026',
        default_driver_name: 'Pak Hendra Wijaya',
        suggested_tracking_number: orderResi,
        items: [{ sku: 'ELK-PRN-01', name: 'Printer Multifungsi Sekolah', qty: 3, unit: 'UNIT' }],
        total_qty: 3,
        surat_jalan_pdf_url: '/api/spj/projects/PR00001/documents/surat_jalan/download?format=pdf',
      },
      {
        sales_order_id: 102,
        order_number: 'ORD-2026-015',
        invoice_number: 'INV-2026-015',
        paid_at: '2026-11-26',
        customer_name: 'SDN 05 Gambir',
        project_name: 'Pengadaan Kertas Ujian',
        destination_address: 'Jl. Gambir Raya No. 12, Jakarta Pusat',
        grand_total: 1200000,
        payment_status: 'Lunas',
        spj_project_id: 'PR00002',
        spj_ready: false,
        spj_bundle_version: null,
        missing_requirements: ['Lengkapi Surat Jalan versi terkini.'],
        stock_ready: true,
        default_courier_name: 'Armada Internal CV Alpharo',
        surat_jalan_number: 'SURAT_JALAN-PR00002/2026',
        default_driver_name: '',
        suggested_tracking_number: 'ORD-2026-015',
        items: [{ sku: 'ATK-KRT-01', name: 'Kertas HVS A4 80gsm', qty: 20, unit: 'RIM' }],
        total_qty: 20,
        surat_jalan_pdf_url: null,
      },
    ],
    shipments: [],
    counts: {
      ready_to_ship: 1,
      awaiting_spj: 1,
      shipped: 0,
      delivered: 0,
    },
  };

  let productStock = 10;
  const movements = [];

  await signIn(page, 'WAREHOUSE');

  await context.route('**/api/warehouse/shipments', (route) =>
    route.fulfill({ json: { success: true, data: state } })
  );

  await context.route('**/api/products**', (route) =>
    route.fulfill({
      json: {
        success: true,
        data: [
          {
            id: 1,
            sku: 'ELK-PRN-01',
            name: 'Printer Multifungsi Sekolah',
            category: 'Elektronik',
            unit: 'UNIT',
            stock: productStock,
            allocated_stock: state.shipments.length ? 0 : 3,
            available_stock: 7,
            min_stock: 2,
            sell_price: 1500000,
            status: 'Tersedia',
          },
        ],
      },
    })
  );

  await context.route('**/api/inventory/movements**', (route) =>
    route.fulfill({
      json: {
        success: true,
        data: movements,
        meta: { current_page: 1, last_page: 1, per_page: 5, total: movements.length },
      },
    })
  );

  await context.route(`**/api/warehouse/orders/${orderResi}/ship`, async (route) => {
    const body = route.request().postDataJSON();
    const readyOrder = state.queue.find((q) => q.order_number === orderResi);
    state.queue = state.queue.filter((q) => q.order_number !== orderResi);
    const created = {
      id: 501,
      shipment_number: 'SHP-20261126-0001',
      sales_order_id: readyOrder.sales_order_id,
      order_number: readyOrder.order_number,
      invoice_number: readyOrder.invoice_number,
      customer_name: readyOrder.customer_name,
      project_name: readyOrder.project_name,
      spj_project_id: readyOrder.spj_project_id,
      spj_bundle_version: 1,
      surat_jalan_number: readyOrder.surat_jalan_number,
      status: 'Dikirim',
      courier_name: 'Armada Internal CV Alpharo',
      tracking_number: readyOrder.order_number,
      driver_name: body.driver_name || readyOrder.default_driver_name,
      destination_address: body.destination_address,
      items: readyOrder.items,
      total_qty: readyOrder.total_qty,
      notes: body.notes,
      arrival_notes: null,
      dispatched_by_name: 'Petugas Gudang',
      dispatched_at: '2026-11-26T06:45:00.000Z',
      arrived_at: null,
      surat_jalan_pdf_url: readyOrder.surat_jalan_pdf_url,
    };
    state.shipments.unshift(created);
    state.counts.ready_to_ship = 0;
    state.counts.shipped = 1;
    productStock = 7;
    movements.unshift({
      id: 901,
      sku_snapshot: 'ELK-PRN-01',
      name_snapshot: 'Printer Multifungsi Sekolah',
      unit_snapshot: 'UNIT',
      type: 'SHIPMENT',
      delta: -3,
      reason: `Pengiriman ${orderResi}`,
      actor: { name: 'Petugas Gudang' },
    });

    await route.fulfill({ status: 201, json: { success: true, data: created } });
  });

  await context.route('**/api/warehouse/shipments/SHP-20261126-0001/status', async (route) => {
    const target = state.shipments[0];
    target.status = 'Tiba di Lokasi';
    target.arrived_at = '2026-11-26T08:10:00.000Z';
    await route.fulfill({ status: 200, json: { success: true, data: target } });
  });

  await context.route(`**/api/public/orders/${orderResi}`, (route) => {
    const activeShipment = state.shipments[0] || null;
    return route.fulfill({
      json: {
        success: true,
        data: {
          order: {
            orderNumber: orderResi,
            projectId: 'PR00001',
            projectName: 'Pengadaan Printer Administrasi Sekolah',
            clientName: 'SDN 01 Menteng',
            date: '2026-11-26',
            status: 'Lunas',
            subtotal: 4500000,
            tax: 0,
            grandTotal: 4500000,
            items: [{ name: 'Printer Multifungsi Sekolah', qty: 3, unit: 'UNIT', price: 1500000, total: 4500000 }],
            timeline: [{ stage: 'Barang Dikirim Gudang', notes: `Dikirim melalui Armada Internal CV Alpharo (No. Resi: ${orderResi}).` }],
          },
          invoiceSent: true,
          invoice: {
            invoiceNumber: 'INV-2026-014',
            totalAmount: 4500000,
            paidAmount: 4500000,
            remainingAmount: 0,
            status: 'Lunas',
            isPaid: true,
            paymentMethods: [],
          },
          shipment: activeShipment
            ? {
                shipmentNumber: activeShipment.shipment_number,
                trackingNumber: activeShipment.tracking_number,
                courierName: activeShipment.courier_name,
                driverName: activeShipment.driver_name,
                destinationAddress: activeShipment.destination_address,
                status: activeShipment.status,
                dispatchedAt: activeShipment.dispatched_at,
                arrivedAt: activeShipment.arrived_at,
                arrivalNotes: activeShipment.arrival_notes,
              }
            : null,
        },
      },
    });
  });

  await page.goto('/warehouse/shipments');

  const readyRow = page.getByRole('row').filter({ hasText: orderResi });
  const waitSpjRow = page.getByRole('row').filter({ hasText: 'ORD-2026-015' });
  await expect(readyRow).toContainText('Siap Dikirim');
  await expect(readyRow.getByRole('button', { name: 'Surat Jalan' })).toHaveCount(0);
  await expect(waitSpjRow.getByRole('button', { name: 'Proses Pengiriman' })).toHaveCount(0);

  await readyRow.getByRole('button', { name: 'Detail', exact: true }).click();
  const queueDrawer = page.getByRole('dialog', { name: 'Detail Pesanan Pengiriman' });
  await expect(queueDrawer.getByRole('button', { name: 'Unduh Surat Jalan PDF' })).toBeVisible();
  await expect(queueDrawer.getByRole('button', { name: 'Proses Pengiriman' })).toHaveCount(0);
  await page.keyboard.press('Escape');

  await readyRow.getByRole('button', { name: 'Proses Pengiriman' }).click();
  const dialog = page.getByRole('dialog', { name: 'Catat Keberangkatan Pengiriman Barang' });
  await expect(dialog.getByLabel('Jasa Kirim / Armada')).toHaveValue('Armada Internal CV Alpharo');
  await expect(dialog.getByLabel('Nomor Resi Pengiriman')).toHaveValue(orderResi);
  await dialog.getByRole('button', { name: 'Konfirmasi Keberangkatan' }).click();
  await expect(dialog).toHaveCount(0);

  // Open second tab as Customer watching /portal?tab=tracking in real time
  const customerPage = await context.newPage();
  customerPage.on('console', (msg) => {
    if (msg.type() === 'error') consoleErrors.push(msg.text());
  });
  await customerPage.goto('/portal?tab=tracking');
  await customerPage.getByRole('textbox', { name: 'Nomor Order, ID Proyek, atau Nomor Invoice' }).fill(orderResi);
  await customerPage.getByRole('button', { name: 'Cek Pesanan & Tagihan' }).click();
  await expect(customerPage.getByText('Informasi Pengiriman & Kurir Pengantar')).toBeVisible();
  await expect(customerPage.locator('[data-status="Sedang Dikirim"]')).toBeVisible();
  await expect(customerPage.locator('[data-status="Sedang Dikirim"]')).toHaveClass(/text-amber-700/);

  // Warehouse opens Detail on the active shipment and clicks the single Tiba di Lokasi button (no notes input)
  const shippedRow = page.getByRole('row').filter({ hasText: 'SHP-20261126-0001' });
  await expect(shippedRow.locator('[data-status="Sedang Dikirim"]')).toHaveClass(/text-amber-700/);
  await shippedRow.getByRole('button', { name: 'Detail', exact: true }).click();
  const shipDrawer = page.getByRole('dialog', { name: 'Detail Pengiriman Barang' });
  await expect(shipDrawer.getByLabel(/Catatan Kedatangan/i)).toHaveCount(0);
  await shipDrawer.getByRole('button', { name: 'Tiba di Lokasi', exact: true }).click();

  // Button disappears after single transition and status becomes Tiba di Lokasi (green)
  await expect(shipDrawer.getByRole('button', { name: 'Tiba di Lokasi', exact: true })).toHaveCount(0);
  await expect(shippedRow.locator('[data-status="Tiba di Lokasi"]')).toHaveClass(/text-green-700/);

  // Customer Portal tab automatically updates in REAL TIME without manual reload!
  await expect(customerPage.locator('[data-status="Tiba di Lokasi"]')).toBeVisible();
  await expect(customerPage.locator('[data-status="Tiba di Lokasi"]')).toHaveClass(/text-green-700/);
  const stageFour = customerPage.locator('div').filter({ hasText: /^4\. SPJ & KirimTiba di Lokasi$/ });
  await expect(stageFour.locator('p').nth(1)).toHaveClass(/text-green-700/);
  await expect(stageFour.locator('svg')).toHaveClass(/text-green-600/);

  await customerPage.close();
  expect(consoleErrors).toEqual([]);
});
