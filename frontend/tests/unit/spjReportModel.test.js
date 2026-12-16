import test from 'node:test';
import assert from 'node:assert/strict';
import {
  formatIndonesianDateParts,
  formatSpelledLegalDate,
  allocateLineTaxItems,
  buildSpjReportContext,
  summarizeSpjProjectsForDashboard,
} from '../../src/utils/spjReportModel.js';

test('formatIndonesianDateParts and formatSpelledLegalDate match backend SpjDocumentContent output', () => {
  const parts = formatIndonesianDateParts('25/11/2026');
  assert.equal(parts.dayName, 'Rabu');
  assert.equal(parts.full, '25 November 2026');

  const legal = formatSpelledLegalDate('25/11/2026');
  assert.equal(legal, 'Pada hari ini Rabu Tanggal Dua Puluh Lima Bulan November Tahun Dua Ribu Dua Puluh Enam');
});

test('allocateLineTaxItems computes exact proportional Netto, PPN 11%, and Bruto per row', () => {
  const result = allocateLineTaxItems([
    { item_name: 'Air Mineral (Isi Ulang 19 Ltr)', quantity: 1, unit: 'GALON', price: 21999 },
  ]);
  assert.equal(result.subtotal, 21999);
  assert.equal(result.vat, 2420);
  assert.equal(result.gross, 24419);
  assert.equal(result.items.length, 1);
  assert.deepEqual(result.items[0], {
    no: 1,
    name: 'Air Mineral (Isi Ulang 19 Ltr)',
    specs: '',
    quantity: 1,
    unit: 'GALON',
    price: 21999,
    netto: 21999,
    vat: 2420,
    bruto: 24419,
  });
});

test('buildSpjReportContext generates official non-empty narratives matching printed reports', () => {
  const project = {
    project_id: 'PR2026013',
    project_name: 'ADYWIYATA',
    activity_name: 'Pelaksanaan Administrasi Kegiatan Sekolah',
    activity_detail: 'ADYWIYATA',
    category: 'Belanja Bahan-Bahan Lainnya',
    account_code: '5.1.02.01.01.0024',
    customer_name: 'SMA 2 Bogor',
    funding_source: 'BOP',
    fiscal_year: '2026',
    pic_name: 'Drs. Budi Santoso',
    pic_nip: '197001011995121001',
    pic_title: 'Kepala Sekolah',
    city_signature: 'Bogor',
    metadata: {
      customer_profile: {
        orgFullName: 'SEKOLAH MENENGAH ATAS NEGERI 2 BOGOR',
        letterheadAddress: 'Jl. Keranji Ujung No. 1 Bogor',
        orgPhone: '0251-8321111',
      },
    },
  };
  const docs = [
    { doc_key: 'spph', doc_number: 'SPPH/01/2026', doc_date: '02/11/2026' },
    { doc_key: 'penawaran', doc_number: 'SPH/02/2026', doc_date: '03/11/2026' },
    { doc_key: 'klarifikasi_nego', doc_number: 'NEGO/03/2026', doc_date: '04/11/2026' },
    { doc_key: 'permintaan_penawaran', doc_number: 'SP/04/2026', doc_date: '05/11/2026' },
    { doc_key: 'faktur', doc_number: 'FK/05/2026', doc_date: '07/11/2026' },
  ];

  const ctx = buildSpjReportContext(project, docs);
  assert.match(ctx.defaults.narasiSpph, /Pelaksanaan Administrasi Kegiatan Sekolah/);
  assert.match(ctx.defaults.narasiSpph, /5\.1\.02\.01\.01\.0024/);
  assert.match(ctx.defaults.narasiPenawaran, /Menunjuk Surat Permintaan Penawaran Harga tanggal 2 November 2026/);
  assert.match(ctx.defaults.narasiPesanan, /mengajukan permintaan pembelian langsung kepada saudara/);
  assert.match(ctx.defaults.instruksiPenyedia, /Surat Hasil Pemeriksaan dan Berita Acara Serah Terima/);
  assert.match(ctx.defaults.narasiBastCompany, /diterima dalam keadaan baik, lengkap, dan sesuai/);
  assert.match(ctx.defaults.untukPembayaranKuitansi, /FK\/05\/2026/);
  assert.equal(ctx.school.sudahTerimaDari, 'SMA 2 BOGOR (Drs. Budi Santoso)');
  assert.equal(ctx.school.officialName, 'SEKOLAH MENENGAH ATAS NEGERI 2 BOGOR');
});

test('summarizeSpjProjectsForDashboard classifies SPJ readiness without duplicating panels or requiring account counts', () => {
  const makeDocs = ({ issued = 0, photoComplete = false } = {}) => Array.from({ length: 15 }, (_, idx) => {
    const isPhoto = idx === 14;
    const isFinal = idx < issued;
    return {
      doc_key: isPhoto ? 'bukti_foto' : `doc_${idx + 1}`,
      status: isFinal ? 'FINAL' : 'DRAFT',
      file_path: isFinal ? `doc_${idx + 1}.docx` : null,
      is_data_complete: isPhoto ? photoComplete : true,
    };
  });

  const summary = summarizeSpjProjectsForDashboard([
    { project_id: 'P-COMPLETE', project_value: 5000000, documents: makeDocs({ issued: 15, photoComplete: true }) },
    { project_id: 'P-WAIT-PHOTO', project_value: 3000000, documents: makeDocs({ issued: 14, photoComplete: false }) },
    { project_id: 'P-DRAFT', budget_ceiling: 2000000, documents: makeDocs({ issued: 0, photoComplete: false }) },
  ]);

  assert.equal(summary.totalProjects, 3);
  assert.equal(summary.totalContractValue, 10000000);
  assert.equal(summary.waitingDocumentationCount, 2);
  assert.equal(summary.completeCount, 1);
  assert.equal(summary.rows[0].statusKey, 'complete');
  assert.equal(summary.rows[1].statusKey, 'waiting_photo');
  assert.equal(summary.rows[2].statusKey, 'needs_generation');
});
