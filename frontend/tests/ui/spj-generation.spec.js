import { test, expect } from '@playwright/test';
import { signIn } from './helpers/session';

function pdfFixture() {
  const stream = 'BT /F1 12 Tf 40 780 Td (Dokumen SPJ terisi) Tj ET';
  const objects = ['<</Type/Catalog/Pages 2 0 R>>', '<</Type/Pages/Kids [3 0 R]/Count 1>>', '<</Type/Page/Parent 2 0 R/MediaBox [0 0 595 842]/Resources<</Font<</F1 4 0 R>>>>/Contents 5 0 R>>', '<</Type/Font/Subtype/Type1/BaseFont/Helvetica>>', `<</Length ${stream.length}>>\nstream\n${stream}\nendstream`];
  let pdf = '%PDF-1.4\n';
  const offsets = [0];
  objects.forEach((object, index) => { offsets.push(Buffer.byteLength(pdf)); pdf += `${index + 1} 0 obj\n${object}\nendobj\n`; });
  const xref = Buffer.byteLength(pdf);
  pdf += `xref\n0 6\n0000000000 65535 f \n${offsets.slice(1).map(offset => `${String(offset).padStart(10, '0')} 00000 n \n`).join('')}trailer\n<</Size 6/Root 1 0 R>>\nstartxref\n${xref}\n%%EOF`;
  return Buffer.from(pdf);
}

async function openSpj(page, { failSave = false, profile = null, linked = false, items = null, documentKeys = ['perencanaan', 'bast_sekolah', 'bast_company', 'bukti_foto'] } = {}) {
  await signIn(page, 'ADMINISTRASI');
  const project = { project_id: 'SPJ-TEST', project_name: 'Pengadaan Workshop', customer_name: 'SMK Contoh',
    activity_name: 'Pengadaan Peralatan', funding_source: 'BOS', fiscal_year: '2026', project_value: 90000,
    items: [{ item_name: 'Gelas', quantity: 2, unit: 'Buah', price: 15000 }, { item_name: 'Piring', quantity: 3, unit: 'Buah', price: 20000 }] };
  if (items) project.items = items;
  project.warehouse_status = 'PENDING';
  project.warehouse_data = {};
  if (profile) project.customer_profile = profile;
  if (linked) Object.assign(project, {
    metadata: { source_order_number: 'SO-241' }, invoice_value: 99000, invoice_paid: 99000,
    finance_data: { invoice_number: 'FK-241', subtotal: 90000, tax: 9000, payment_method: 'QRIS' },
  });
  const docs = documentKeys.map((key, i) => ({
    doc_key: key, doc_order: i + 1, doc_name: key === 'perencanaan' ? 'Perencanaan' : key,
    doc_number: `${key}/2026`, doc_date: '07/11/2026', status: 'DRAFT', is_data_complete: key !== 'bukti_foto',
    phase: ['faktur', 'kuitansi', 'surat_jalan', 'spk', 'permintaan_penawaran'].includes(key) ? 'pre_dispatch' : key === 'perencanaan' ? 'supporting' : 'post_delivery',
    form_data: { content: `Isi khusus ${key}` },
  }));
  const calls = [];
  await page.route('**/api/**', async route => {
    const request = route.request();
    const path = new URL(request.url()).pathname;
    const payload = request.headers()['content-type']?.includes('application/json') ? request.postDataJSON() : null;
    calls.push({ path, method: request.method(), payload });
    if (path.endsWith('/upload-external')) {
      const doc = docs.find(item => path.endsWith('/' + item.doc_key + '/upload-external'));
      Object.assign(doc, { source_file_path: 'external/bukti.pdf', status: 'DOKUMEN_EKSTERNAL', is_data_complete: true });
      return route.fulfill({ json: { success: true, data: doc } });
    }
    if (path.endsWith('/download')) {
      const format = new URL(request.url()).searchParams.get('format');
      const body = format === 'pdf' ? pdfFixture() : Buffer.from('PK-fixture-filled-word');
      return route.fulfill({ body, contentType: format === 'pdf' ? 'application/pdf' : 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', headers: { 'Content-Disposition': `attachment; filename="hasil.${format}"` } });
    }
    if (request.method() === 'PUT' && path.includes('/documents/')) {
      if (failSave) return route.fulfill({ status: 422, json: { message: 'Tanggal dokumen tidak valid.', errors: { doc_date: ['Tanggal dokumen tidak valid.'] } } });
      const doc = docs.find(item => path.endsWith('/' + item.doc_key));
      Object.assign(doc, payload, { form_data: { ...doc.form_data, ...payload.form_data } });
      if (doc.doc_key === 'bukti_foto') doc.is_data_complete = Boolean(doc.source_file_path || doc.form_data.photos?.some(photo => photo.data_url));
      return route.fulfill({ json: { success: true, data: doc } });
    }
    if (request.method() === 'PUT') return route.fulfill({ json: { success: true, data: Object.assign(project, payload) } });
    if (path.endsWith('/generate')) {
      const doc = docs.find(item => path.endsWith('/' + item.doc_key + '/generate'));
      Object.assign(doc, { status: 'FINAL', file_path: doc.doc_key + '.docx' });
      return route.fulfill({ json: { success: true, data: doc } });
    }
    if (path.endsWith('/bundle') && request.method() === 'POST') {
      const format = payload?.format === 'docx' ? 'docx' : 'pdf';
      docs.forEach(doc => {
        if (doc.is_data_complete && doc.status !== 'DOKUMEN_EKSTERNAL') {
          Object.assign(doc, { status: 'FINAL', file_path: doc.doc_key + '.docx' });
        }
      });
      const body = format === 'pdf' ? pdfFixture() : Buffer.from('PK-fixture-bundle-word');
      return route.fulfill({
        body,
        contentType: format === 'pdf' ? 'application/pdf' : 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        headers: { 'Content-Disposition': `attachment; filename="SPJ_GABUNGAN_SPJ-TEST.${format}"` },
      });
    }
    if (path.endsWith('/documents')) return route.fulfill({ json: { success: true, project, data: docs } });
    if (path === '/api/spj/projects') return route.fulfill({ json: { success: true, data: [project] } });
    return route.fulfill({ json: { data: [] } });
  });
  await page.goto('/administration/spj');
  await expect(page.locator('[data-doc-key]')).toHaveCount(documentKeys.length);
  return calls;
}

test('SPJ saves current inputs before downloading Word and PDF', async ({ page }) => {
  const calls = await openSpj(page);
  await page.locator('[data-doc-key="perencanaan"]').getByRole('button', { name: 'Buka Form' }).click();
  await page.getByPlaceholder('Nama spesifikasi barang').first().fill('Gelas Kaca Terbaru');
  for (const format of ['Word', 'PDF']) {
    const downloadPromise = page.waitForEvent('download');
    await page.getByRole('button', { name: `Cetak Perencanaan ${format}`, exact: true }).click();
    const download = await downloadPromise;
    expect(download.suggestedFilename()).toBe(`hasil.${format === 'Word' ? 'docx' : 'pdf'}`);
    const generate = calls.filter(call => call.path.endsWith('/generate')).at(-1);
    expect(generate.payload.form_data.items[0].item_name).toBe('Gelas Kaca Terbaru');
    expect(generate.payload.format).toBe(format === 'Word' ? 'docx' : 'pdf');
    expect(calls.findIndex(call => call.method === 'PUT' && call.path.endsWith('/perencanaan'))).toBeLessThan(calls.indexOf(generate));
    await expect(page.getByRole('button', { name: `Cetak Perencanaan ${format}`, exact: true })).toBeEnabled();
  }
});

test('SPJ blocks generation when saving fails and displays the actual validation error', async ({ page }) => {
  const calls = await openSpj(page, { failSave: true });
  await page.locator('[data-doc-key="perencanaan"]').getByRole('button', { name: 'Buka Form' }).click();
  await page.getByRole('button', { name: 'Cetak Perencanaan Word', exact: true }).click();
  await expect(page.getByText('Tanggal dokumen tidak valid.', { exact: true })).toBeVisible();
  expect(calls.some(call => call.path.endsWith('/generate') || call.path.endsWith('/download'))).toBe(false);
});

test('Administrasi can open uploads for SPK and BAST while warehouse is pending', async ({ page }) => {
  await openSpj(page, { documentKeys: ['spk', 'bast_sekolah'] });
  for (const key of ['spk', 'bast_sekolah']) {
    await page.locator(`[data-doc-key="${key}"]`).getByRole('button', { name: 'Upload' }).click();
    const modal = page.getByRole('dialog', { name: 'Unggah Berkas Eksternal: ' + key });
    await expect(modal.locator('input[type=file]')).toBeVisible();
    await modal.getByRole('button', { name: 'Batal' }).click();
  }
});

test('BAST Company uses its own form and document key', async ({ page }) => {
  const calls = await openSpj(page);
  await page.locator('[data-doc-key="bast_company"]').getByRole('button', { name: 'Buka Form' }).click();
  await expect(page.locator('textarea')).toHaveValue('Isi khusus bast_company');
  await page.locator('textarea').fill('Serah terima oleh perusahaan');
  const downloadPromise = page.waitForEvent('download');
  await page.getByRole('button', { name: 'Cetak BAST Word', exact: true }).click();
  await downloadPromise;
  expect(calls.find(call => call.path.endsWith('/bast_company/generate')).payload.form_data.content).toBe('Serah terima oleh perusahaan');
  expect(calls.some(call => call.method === 'PUT' && call.path.endsWith('/bast_sekolah'))).toBe(false);
});

test('documentation photos are previewed and included in saved generation data', async ({ page }) => {
  const calls = await openSpj(page);
  await page.locator('[data-doc-key="bukti_foto"]').getByRole('button', { name: 'Buka Form' }).click();
  const png = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZkAAAAASUVORK5CYII=', 'base64');
  await page.locator('input[type="file"]').first().setInputFiles({ name: 'foto.png', mimeType: 'image/png', buffer: png });
  await expect(page.locator('img[alt="Foto dokumentasi 1"]')).toBeVisible();
  const downloadPromise = page.waitForEvent('download');
  await page.getByRole('button', { name: 'Cetak Bukti Foto Word', exact: true }).click();
  await downloadPromise;
  expect(calls.find(call => call.path.endsWith('/bukti_foto/generate')).payload.form_data.photos[0].data_url).toMatch(/^data:image\/png;base64,/);
});

test('PDF preview displays the server file and its download uses the PDF endpoint', async ({ page }) => {
  const calls = await openSpj(page);
  await page.locator('[data-doc-key="perencanaan"]').getByRole('button', { name: 'PDF / Cetak', exact: true }).click();
  await expect(page.locator('iframe[title="PDF Perencanaan"]')).toHaveAttribute('src', /^blob:/);
  const downloadPromise = page.waitForEvent('download');
  await page.getByRole('button', { name: 'Unduh PDF', exact: true }).click();
  expect((await downloadPromise).suggestedFilename()).toBe('hasil.pdf');
  expect(calls.filter(call => call.path.endsWith('/download'))).toHaveLength(2);
  await page.getByRole('button', { name: 'Tutup', exact: true }).click();
  await expect(page.locator('iframe[title="PDF Perencanaan"]')).toHaveCount(0);
});

test('Administration edits the project school letterhead once and persists its contacts and logo', async ({ page }, testInfo) => {
  const calls = await openSpj(page, { profile: { orgFullName: 'SMK Negeri 1 Bogor', province: 'JAWA BARAT', letterheadAddress: 'Jalan Sekolah A', orgPhone: '0251-123456', email: 'admin@sekolah-a.test', postalCode: '16111' } });
  await page.getByRole('button', { name: 'Data Project', exact: true }).click();
  const header = page.getByRole('region', { name: 'Kop Surat Instansi', exact: true });
  await expect(header.getByLabel('Nama Resmi Sekolah / Instansi', { exact: true })).toHaveValue('SMK Negeri 1 Bogor');
  await expect(header.getByLabel('Provinsi', { exact: true })).toHaveValue('JAWA BARAT');
  await expect(header.getByLabel('Alamat Kop Surat', { exact: true })).toHaveValue('Jalan Sekolah A');
  await header.getByLabel('Telepon Instansi', { exact: true }).fill('0251-999999');
  await header.getByLabel('Nama Pemerintah / Yayasan', { exact: true }).fill('PEMERINTAH PROVINSI JAWA BARAT');
  await header.getByLabel('Dinas / Unit Organisasi', { exact: true }).fill('DINAS PENDIDIKAN');
  await header.getByLabel('Logo Instansi / Daerah', { exact: true }).setInputFiles({ name: 'logo.png', mimeType: 'image/png', buffer: Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZkAAAAASUVORK5CYII=', 'base64') });
  await expect(header.getByAltText('Logo instansi untuk kop surat')).toBeVisible();
  await header.screenshot({ path: testInfo.outputPath('kop-surat.png') });
  await page.getByRole('button', { name: 'Simpan Data Project', exact: true }).click();
  await expect(page.getByRole('button', { name: 'Data Project', exact: true })).toBeVisible();
  const saved = calls.find(call => call.method === 'PUT' && call.path === '/api/spj/projects/SPJ-TEST').payload.metadata.customer_profile;
  expect(saved).toMatchObject({ orgFullName: 'SMK Negeri 1 Bogor', governmentName: 'PEMERINTAH PROVINSI JAWA BARAT', orgPhone: '0251-999999', email: 'admin@sekolah-a.test', postalCode: '16111' });
  expect(saved.logoDataUrl).toMatch(/^data:image\/png;base64,/);
  await page.getByRole('button', { name: 'Data Project', exact: true }).click();
  await expect(page.getByLabel('Telepon Instansi', { exact: true })).toHaveValue('0251-999999');
  await page.getByLabel('Customer / Klien Sekolah *', { exact: true }).fill('SMP Sekolah B');
  await page.getByLabel('Customer / Klien Sekolah *', { exact: true }).press('Tab');
  await expect(page.getByLabel('Nama Resmi Sekolah / Instansi', { exact: true })).toHaveValue('SMP Sekolah B');
  await expect(page.getByLabel('Telepon Instansi', { exact: true })).toHaveValue('');
  await expect(page.getByLabel('Surel / Email', { exact: true })).toHaveValue('');
  await expect(page.getByAltText('Logo instansi untuk kop surat')).toHaveCount(0);
});


test('SPJ lists fifteen documents in order and selects fourteen until documentation is uploaded', async ({ page }) => {
  const keys = ['cover_project', 'perencanaan', 'hps', 'spph', 'penawaran', 'klarifikasi_nego', 'permintaan_penawaran',
    'spk', 'hasil_pemeriksaan', 'bast_sekolah', 'bast_company', 'surat_jalan', 'faktur', 'kuitansi', 'bukti_foto'];
  const calls = await openSpj(page, { linked: true, documentKeys: keys });
  const section = page.getByRole('region', { name: 'Dokumen SPJ', exact: true });
  const list = section.getByRole('list');
  await expect(list).toHaveCount(1);
  expect(await list.getByRole('listitem').evaluateAll(rows => rows.map(row => row.dataset.docKey))).toEqual(keys);
  await expect(section.getByText('Butuh Data Role')).toHaveCount(0);
  await expect(section.getByText(/Butuh:/)).toHaveCount(0);
  const photo = list.locator('[data-doc-key="bukti_foto"]');
  await expect(photo).toContainText('Isi Manual Dokumentasi');
  await expect(photo.getByRole('checkbox')).toBeDisabled();
  await expect(photo.getByRole('button', { name: 'Buka Form' })).toBeEnabled();
  await section.getByRole('checkbox', { name: /Pilih Semua/ }).check();
  await expect(list.locator('input:checked')).toHaveCount(14);
  await page.getByRole('button', { name: 'Generate Terpilih (14)' }).click();
  await expect.poll(() => calls.find(call => call.path.endsWith('/bulk-generate'))?.payload?.doc_keys).toEqual(keys.slice(0, 14));
  await photo.getByRole('button', { name: 'Upload' }).click();
  const upload = page.getByRole('dialog', { name: /Unggah Berkas Eksternal/ });
  await upload.locator('input[type=file]').setInputFiles({ name: 'Foto-Dokumentasi.pdf', mimeType: 'application/pdf', buffer: pdfFixture() });
  await upload.getByRole('button', { name: 'Unggah', exact: true }).click();
  await expect(upload).toBeHidden();
  await expect(photo.getByRole('checkbox')).toBeEnabled();
  await expect(photo.getByRole('button', { name: 'Berkas Upload' })).toBeVisible();
});

test('SPJ generates only the selected documents and replaces legacy mark-ready button with combined downloads', async ({ page }) => {
  await openSpj(page);
  const batches = [];
  await page.route('**/api/spj/projects/SPJ-TEST/bulk-generate', async route => {
    batches.push(route.request().postDataJSON().doc_keys);
    await route.fulfill({ json: { success: true, message: 'Dokumen berhasil dibuat.', data: { success_count: 2, failed_count: 0 } } });
  });

  await expect(page.getByRole('button', { name: /Tandai SPJ Siap/ })).toHaveCount(0);
  const wordBundleBtn = page.getByRole('button', { name: 'Unduh SPJ Gabungan (Word)', exact: true });
  await expect(wordBundleBtn).toHaveCSS('display', 'flex');
  const generate = page.getByRole('button', { name: /Generate Terpilih/ });
  await expect(generate).toBeDisabled();
  for (const key of ['perencanaan', 'bast_company']) {
    const row = page.locator(`[data-doc-key="${key}"]`);
    const selection = row.getByRole('checkbox');
    await selection.focus();
    await page.keyboard.press('Space');
    await expect(selection).toBeChecked();
  }
  await expect(generate).toHaveAccessibleName('Generate Terpilih (2)');
  await generate.click();
  await expect.poll(() => batches).toEqual([['perencanaan', 'bast_company']]);
  await expect(page.getByRole('button', { name: 'Unduh SPJ Gabungan (Word)', exact: true })).toBeEnabled();
  await expect(page.getByRole('button', { name: 'Unduh SPJ Gabungan (PDF)', exact: true })).toBeEnabled();
});

test('Administrasi downloads the combined ordered SPJ bundle in Word and PDF and refreshes generated statuses', async ({ page }) => {
  const calls = await openSpj(page);
  await expect(page.getByRole('region', { name: 'Dokumen SPJ' }).getByRole('list')).toHaveCount(1);

  const wordPromise = page.waitForEvent('download');
  await page.getByRole('button', { name: 'Unduh SPJ Gabungan (Word)', exact: true }).click();
  const wordDownload = await wordPromise;
  expect(wordDownload.suggestedFilename()).toBe('SPJ_GABUNGAN_SPJ-TEST.docx');

  const pdfPromise = page.waitForEvent('download');
  await page.getByRole('button', { name: 'Unduh SPJ Gabungan (PDF)', exact: true }).click();
  const pdfDownload = await pdfPromise;
  expect(pdfDownload.suggestedFilename()).toBe('SPJ_GABUNGAN_SPJ-TEST.pdf');

  expect(calls.filter(call => call.method === 'POST' && call.path.endsWith('/bundle')).map(call => call.payload.format)).toEqual(['docx', 'pdf']);
  await expect(page.locator('[data-doc-key="perencanaan"]')).toContainText('Sudah Digenerate');
  await expect(page.locator('[data-doc-key="bukti_foto"]')).toContainText('Isi Manual Dokumentasi');
});

test('an order-linked planning document saves without rewriting order lines', async ({ page }) => {
  const calls = await openSpj(page, { linked: true });
  await page.locator('[data-doc-key="perencanaan"]').getByRole('button', { name: 'Buka Form' }).click();
  const download = page.waitForEvent('download');
  await page.getByRole('button', { name: 'Cetak Perencanaan Word', exact: true }).click();
  await download;
  expect(calls.some(call => call.method === 'PUT' && call.path.endsWith('/documents/perencanaan'))).toBe(true);
  expect(calls.some(call => call.method === 'PUT' && call.path.endsWith('/projects/SPJ-TEST'))).toBe(false);
});

test('SPK and Faktur show the automatic PPN and total in words for a gallon of drinking water', async ({ page }) => {
  await openSpj(page, { documentKeys: ['spk', 'faktur'], items: [
    { item_name: 'Air Mineral (Isi Ulang 19 Ltr)', unit: 'GALON', quantity: 1, price: 21999 },
  ] });
  for (const key of ['spk', 'faktur']) {
    await page.locator('[data-doc-key="' + key + '"]').getByRole('button', { name: 'Buka Form' }).click();
    const totals = page.getByRole('region', { name: 'Ringkasan nilai dokumen' });
    await expect(totals).toContainText('Rp 21.999');
    await expect(totals).toContainText('PPN 11%');
    await expect(totals).toContainText('Rp 2.420');
    await expect(totals).toContainText('Rp 24.419');
    await expect(totals).toContainText(/Dua Puluh Empat Ribu Empat Ratus Sembilan Belas Rupiah/i);
    await expect(page.getByText(/\bPPh\b/i)).toHaveCount(0);
    await page.getByRole('button', { name: 'Kembali', exact: true }).click();
  }
});

test('outdated FINAL documents regenerate automatically before downloading Word or previewing PDF', async ({ page }) => {
  const calls = await openSpj(page, { documentKeys: ['spk'], items: [
    { item_name: 'Air Mineral (Isi Ulang 19 Ltr)', unit: 'GALON', quantity: 1, price: 21999 },
  ] });
  await page.route('**/api/spj/projects/SPJ-TEST/documents', route => route.fulfill({
    json: {
      success: true,
      project: {
        project_id: 'SPJ-TEST', project_name: 'Pengadaan Workshop', customer_name: 'SMK Contoh',
        activity_name: 'Pengadaan Peralatan', funding_source: 'BOS', fiscal_year: '2026', project_value: 24419,
        items: [{ item_name: 'Air Mineral (Isi Ulang 19 Ltr)', unit: 'GALON', quantity: 1, price: 21999 }],
      },
      readiness: { ready: false, eligible: false, version: null, missing: [] },
      data: [{
        doc_key: 'spk', doc_order: 1, doc_name: 'SPK', doc_number: 'SPK-PR2026013/2026', doc_date: '07/11/2026',
        status: 'FINAL', file_path: 'generated_docs/spj/spk_old_v7.docx', is_current_generation: false,
        is_data_complete: true, phase: 'pre_dispatch', form_data: {},
      }],
    },
  }));
  await page.reload();
  const generateBtn = page.locator('[data-doc-key="spk"]').getByRole('button', { name: 'Generate', exact: true });
  await expect(generateBtn).toBeVisible();
  const downloadPromise = page.waitForEvent('download');
  await generateBtn.click();
  await downloadPromise;
  expect(calls.some(call => call.method === 'POST' && call.path.endsWith('/spk/generate'))).toBe(true);
});

test('linked payment and transport forms use confirmed source fields', async ({ page }) => {
  await openSpj(page, { linked: true, documentKeys: ['faktur', 'kuitansi', 'surat_jalan'] });
  const group = page.getByRole('region', { name: 'Dokumen SPJ', exact: true });
  await group.locator('[data-doc-key="faktur"]').getByRole('button', { name: 'Buka Form' }).click();
  await expect(page.getByLabel('Nomor Faktur', { exact: true })).toHaveValue('FK-241');
  await page.getByRole('button', { name: 'Kembali', exact: true }).click();
  await group.locator('[data-doc-key="kuitansi"]').getByRole('button', { name: 'Buka Form' }).click();
  await expect(page.getByLabel('Metode', { exact: true })).toHaveValue('QRIS');
  await expect(page.getByLabel('Jumlah', { exact: true })).toHaveValue('99.000');
  await expect(page.getByLabel('Jumlah', { exact: true })).toHaveJSProperty('readOnly', true);
  await page.getByRole('button', { name: 'Kembali', exact: true }).click();
  await group.locator('[data-doc-key="surat_jalan"]').getByRole('button', { name: 'Buka Form' }).click();
  await expect(page.getByLabel('Nama Supir / Pengantar', { exact: true })).toHaveValue('');
  await expect(page.getByLabel('Nomor Plat Kendaraan', { exact: true })).toHaveCount(0);
  await page.getByLabel('Nama Supir / Pengantar', { exact: true }).fill('Sopir yang ditunjuk');
  await expect(page.getByLabel('Nama Supir / Pengantar', { exact: true })).toHaveValue('Sopir yang ditunjuk');
});

test('SPJ keeps unavailable project data distinct from an empty document list and retries loading', async ({ page }) => {
  await openSpj(page);
  await page.route('**/api/spj/projects/SPJ-TEST/documents', route => route.fulfill({
    status: 503,
    json: { message: 'Layanan dokumen sementara tidak tersedia.' },
  }), { times: 1 });
  await page.reload();
  await expect(page.getByRole('alert').filter({ hasText: 'Dokumen proyek SPJ-TEST belum dapat dimuat.' })).toBeVisible();
  await expect(page.getByText('Total Dokumen', { exact: true })).toHaveCount(0);
  await expect(page.getByRole('button', { name: 'Data Project', exact: true })).toBeDisabled();
  await page.getByRole('button', { name: 'Coba lagi', exact: true }).click();
  await expect(page.locator('[data-doc-key]')).toHaveCount(4);
  await expect(page.getByRole('button', { name: 'Data Project', exact: true })).toBeEnabled();
});

test('SPJ can preview a second document while a dismissed PDF request is still pending', async ({ page }) => {
  await openSpj(page);
  const pendingUrl = '**/api/spj/projects/SPJ-TEST/documents/perencanaan/download?format=pdf';
  let pending;
  await page.route(pendingUrl, route => { pending = route; });
  await page.locator('[data-doc-key="perencanaan"]').getByRole('button', { name: 'PDF / Cetak' }).click();
  await expect.poll(() => Boolean(pending)).toBeTruthy();
  await page.getByRole('button', { name: 'Tutup', exact: true }).click();
  await page.locator('[data-doc-key="bast_company"]').getByRole('button', { name: 'PDF / Cetak' }).click();
  const secondPreview = page.locator('iframe[title="PDF bast_company"]');
  await expect(secondPreview).toHaveAttribute('src', /^blob:/);
  const loadedUrl = await secondPreview.getAttribute('src');
  await pending.fulfill({ status: 503, json: { message: 'Pratinjau pertama gagal.' } });
  await expect(secondPreview).toBeVisible();
  await expect(secondPreview).toHaveAttribute('src', loadedUrl);
});

test('BAST Sekolah and BAST Perusahaan open distinct 1:1 report forms matching their printed structure', async ({ page }) => {
  await openSpj(page, { documentKeys: ['bast_sekolah', 'bast_company', 'penawaran'] });

  // 1. BAST Sekolah: School Kop + PIHAK PERTAMA (Penyedia) -> PIHAK KEDUA (Sekolah) + 5-column handover table
  await page.locator('[data-doc-key="bast_sekolah"]').getByRole('button', { name: 'Buka Form' }).click();
  await expect(page.getByRole('heading', { name: 'Berita Acara Serah Terima — Format Satuan Pendidikan' })).toBeVisible();
  await expect(page.getByText('1. PIHAK PERTAMA (Yang Menyerahkan)')).toBeVisible();
  await expect(page.getByText('2. PIHAK KEDUA (Yang Menerima)')).toBeVisible();
  await expect(page.getByRole('columnheader', { name: 'Jumlah Diserahkan' })).toBeVisible();
  await expect(page.getByLabel('Pernyataan Serah Terima')).toHaveCount(0);
  await page.getByRole('button', { name: 'Kembali', exact: true }).click();

  // 2. BAST Perusahaan: Alpharo Stationery + PIHAK PERTAMA (Sekolah) & PIHAK KEDUA (Penyedia + NPWP) + Uraian Kegiatan
  await page.locator('[data-doc-key="bast_company"]').getByRole('button', { name: 'Buka Form' }).click();
  await expect(page.getByRole('heading', { name: 'Berita Acara Serah Terima Barang/Jasa — Format Perusahaan' })).toBeVisible();
  await expect(page.getByText('PIHAK PERTAMA (Penerima Barang/Jasa)')).toBeVisible();
  await expect(page.getByText('NPWP: 62.137.251.5-009.000', { exact: true })).toBeVisible();
  await expect(page.getByLabel('Pernyataan Serah Terima')).toHaveValue('Isi khusus bast_company');
  await page.getByRole('button', { name: 'Kembali', exact: true }).click();

  // 3. Penawaran: Pre-filled narrative + 8-column Netto/PPN/Bruto table (no NIP on Alpharo offer)
  await page.locator('[data-doc-key="penawaran"]').getByRole('button', { name: 'Buka Form' }).click();
  await expect(page.getByRole('columnheader', { name: 'Netto' })).toBeVisible();
  await expect(page.getByRole('columnheader', { name: 'Bruto' })).toBeVisible();
  await expect(page.getByText('Gelas')).toBeVisible();
  await expect(page.getByLabel('NIP Penandatangan', { exact: true })).toHaveCount(0);
});

test('all NIP-bearing SPJ document forms allow manual NIP entry and persist pic_nip on generation', async ({ page }) => {
  const nipDocs = [
    'perencanaan', 'hps', 'spph', 'klarifikasi_nego',
    'permintaan_penawaran', 'spk', 'hasil_pemeriksaan', 'bast_sekolah', 'bast_company',
  ];
  const calls = await openSpj(page, { documentKeys: [...nipDocs, 'faktur'] });

  for (const key of nipDocs) {
    await page.locator(`[data-doc-key="${key}"]`).getByRole('button', { name: 'Buka Form' }).click();
    const nipInput = page.getByLabel('NIP Penandatangan', { exact: true });
    await expect(nipInput).toBeVisible();
    await page.getByRole('button', { name: 'Kembali', exact: true }).click();
  }

  await page.locator('[data-doc-key="bast_sekolah"]').getByRole('button', { name: 'Buka Form' }).click();
  await page.getByLabel('NIP Penandatangan', { exact: true }).fill('19820415 200901 1 003');
  const downloadPromise = page.waitForEvent('download');
  await page.getByRole('button', { name: 'Cetak BAST Word', exact: true }).click();
  await downloadPromise;
  expect(calls.find((c) => c.path.endsWith('/bast_sekolah/generate')).payload.form_data.pic_nip).toBe('19820415 200901 1 003');

  await page.getByRole('button', { name: 'Kembali', exact: true }).click();
  await page.locator('[data-doc-key="faktur"]').getByRole('button', { name: 'Buka Form' }).click();
  await expect(page.getByLabel('NIP Penandatangan', { exact: true })).toHaveCount(0);
});

test('stored documentation photos load from protected file endpoint and do not resend base64 on generate', async ({ page }) => {
  const png = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZkAAAAASUVORK5CYII=', 'base64');
  const calls = await openSpj(page, { documentKeys: ['bukti_foto'] });
  const fileName = 'photo_' + 'a'.repeat(32) + '.png';
  await page.route(`**/api/spj/projects/SPJ-TEST/documents/bukti_foto/photos/${fileName}`, route => route.fulfill({
    status: 200,
    contentType: 'image/png',
    body: png,
  }));
  await page.route('**/api/spj/projects/SPJ-TEST/documents/bukti_foto', async route => {
    const payload = route.request().postDataJSON();
    calls.push({ method: 'PUT', path: new URL(route.request().url()).pathname, payload });
    await route.fulfill({
      json: {
        success: true,
        data: {
          doc_key: 'bukti_foto',
          status: 'DRAFT',
          is_data_complete: true,
          form_data: {
            ...payload.form_data,
            photos: payload.form_data.photos.map((p, idx) => idx === 0 ? {
              id: p.id, title: p.title, desc: p.desc,
              file_path: `generated_docs/spj/spj-test/photos/${fileName}`,
              file_name: fileName,
            } : p),
          },
        },
      },
    });
  });

  await page.locator('[data-doc-key="bukti_foto"]').getByRole('button', { name: 'Buka Form' }).click();
  await page.locator('input[type="file"]').first().setInputFiles({ name: 'foto.png', mimeType: 'image/png', buffer: png });
  const downloadPromise = page.waitForEvent('download');
  await page.getByRole('button', { name: 'Cetak Bukti Foto Word', exact: true }).click();
  await downloadPromise;

  const genCall = calls.find(call => call.path.endsWith('/bukti_foto/generate'));
  expect(genCall.payload.form_data.photos[0].file_name).toBe(fileName);
  expect(genCall.payload.form_data.photos[0].data_url).toBe('');
});
