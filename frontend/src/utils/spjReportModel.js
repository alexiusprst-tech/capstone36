import { VAT_PERCENT, formatTerbilang, salesTaxTotalsFromCents } from './salesTax.js';
import { expandSchoolName } from '../services/customerProfile.js';

const MONTHS_ID = [
  '',
  'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
  'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember',
];

const DAYS_ID = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];

export const ALPHARO_INFO = Object.freeze({
  companyName: 'CV. ALPHARO ARTHA JAYA',
  tagline: 'GENERAL CONTRACTOR & SUPPLIER',
  addressShort: 'Ruko Cibubur Indah Blok B No. 6, Jl. Lapangan Tembak Cibubur - Jakarta Timur',
  npwp: '62.137.251.5-009.000',
  nib: '1712220003498',
  bankName: 'DKI JAKARTA',
  bankAccount: '52323628813',
  bankHolder: 'CV ALPHARO ARTHA JAYA',
});

export function wordsWithoutCurrency(amount) {
  const withCurrency = formatTerbilang(amount);
  return withCurrency.replace(/\s+Rupiah$/i, '').trim();
}

export function parseFlexibleDate(dateStr) {
  const raw = String(dateStr || '').trim();
  if (/^(\d{1,2})\/(\d{1,2})\/(\d{4})$/.test(raw)) {
    const [, d, m, y] = raw.match(/^(\d{1,2})\/(\d{1,2})\/(\d{4})$/);
    return new Date(Date.UTC(Number(y), Number(m) - 1, Number(d)));
  }
  if (/^(\d{4})-(\d{2})-(\d{2})/.test(raw)) {
    const [, y, m, d] = raw.match(/^(\d{4})-(\d{2})-(\d{2})/);
    return new Date(Date.UTC(Number(y), Number(m) - 1, Number(d)));
  }
  if (/^(\d{1,2})-(\d{1,2})-(\d{4})$/.test(raw)) {
    const [, d, m, y] = raw.match(/^(\d{1,2})-(\d{1,2})-(\d{4})$/);
    return new Date(Date.UTC(Number(y), Number(m) - 1, Number(d)));
  }
  const parsed = raw ? new Date(raw) : new Date();
  if (!Number.isNaN(parsed.getTime())) {
    return new Date(Date.UTC(parsed.getFullYear(), parsed.getMonth(), parsed.getDate()));
  }
  const now = new Date();
  return new Date(Date.UTC(now.getFullYear(), now.getMonth(), now.getDate()));
}

export function formatIndonesianDateParts(dateStr) {
  const dt = parseFlexibleDate(dateStr);
  const dayInt = dt.getUTCDate();
  const monthIdx = dt.getUTCMonth() + 1;
  const year = String(dt.getUTCFullYear());
  const monthName = MONTHS_ID[monthIdx] || 'Januari';
  const dayName = DAYS_ID[dt.getUTCDay()] || 'Senin';
  return {
    dayName,
    day: String(dayInt).padStart(2, '0'),
    dayInt,
    monthName,
    year,
    full: `${dayInt} ${monthName} ${year}`,
  };
}

export function formatSpelledLegalDate(dateStr) {
  const parts = formatIndonesianDateParts(dateStr);
  return `Pada hari ini ${parts.dayName} Tanggal ${wordsWithoutCurrency(parts.dayInt)} Bulan ${parts.monthName} Tahun ${wordsWithoutCurrency(Number(parts.year))}`;
}

/**
 * Mirrors SpjDocumentContent.php proportional line-by-line Netto / PPN / Bruto allocation
 * so 8-column forms (HPS, Penawaran, Surat Pesanan, Faktur) show exact printed numbers.
 */
export function allocateLineTaxItems(
  rawItems = [],
  {
    priceGetter = (it) => Number(it?.price ?? it?.price_offer ?? 0),
    qtyGetter = (it) => Number(it?.quantity ?? it?.volume ?? it?.qty ?? 0),
    overrideSubtotal = null,
    overrideVat = null,
    overrideGross = null,
  } = {},
) {
  const normalized = (rawItems || []).map((line, index) => {
    const qty = Math.max(0, Number(qtyGetter(line)) || 0);
    const price = Math.max(0, Number(priceGetter(line)) || 0);
    const name = String(line?.item_name ?? line?.name ?? line?.component ?? line?.code ?? '').trim();
    const unit = String(line?.unit ?? line?.satuan ?? 'UNIT').trim() || 'UNIT';
    const specs = String(line?.specs ?? line?.description ?? '').trim();
    return {
      no: index + 1,
      name,
      specs,
      quantity: qty,
      unit,
      price,
      rawTotal: Math.round(qty * price * 100) / 100,
    };
  });

  const subtotalCents = Math.round(normalized.reduce((sum, it) => sum + it.rawTotal * 100, 0));
  const computed = salesTaxTotalsFromCents(subtotalCents);
  const subtotal = overrideSubtotal != null ? Number(overrideSubtotal) : computed.subtotal;
  const vat = overrideVat != null ? Number(overrideVat) : computed.tax;
  const gross = overrideGross != null ? Number(overrideGross) : computed.grandTotal;
  const vatRate = subtotal > 0 && vat !== computed.tax
    ? Math.round((vat / subtotal) * 10000) / 100
    : VAT_PERCENT;

  let runningCents = 0;
  let allocatedSubtotal = 0;
  let allocatedVat = 0;

  const items = normalized.map((item) => {
    runningCents += Math.round(item.rawTotal * 100);
    const share = subtotalCents > 0 ? runningCents / subtotalCents : 0;
    const nextSubtotal = Math.round(subtotal * share);
    const nextVat = Math.round(vat * share);
    const lineNetto = nextSubtotal - allocatedSubtotal;
    const lineVat = nextVat - allocatedVat;
    allocatedSubtotal = nextSubtotal;
    allocatedVat = nextVat;
    return {
      no: item.no,
      name: item.name,
      specs: item.specs,
      quantity: item.quantity,
      unit: item.unit,
      price: item.price,
      netto: lineNetto,
      vat: lineVat,
      bruto: lineNetto + lineVat,
    };
  });

  return {
    items,
    subtotal,
    vat,
    gross,
    vatRate,
    terbilang: formatTerbilang(gross),
  };
}

export function buildSpjReportContext(project = {}, documents = []) {
  const p = project || {};
  const docs = Array.isArray(documents) ? documents : [];
  const docByKey = Object.fromEntries(docs.map((d) => [d.doc_key, d]));

  const profile = p.metadata?.customer_profile || p.customer_profile || {};
  const schoolDisplay = String(p.customer_name || profile.name || '').trim();
  const schoolOfficial = String(profile.orgFullName || expandSchoolName(schoolDisplay) || schoolDisplay).trim();
  const schoolAddress = String(profile.letterheadAddress || profile.address || p.metadata?.customer_address || '').trim();
  const schoolPhone = String(profile.orgPhone || profile.phone || '').trim();
  const govName = String(profile.governmentName || 'PEMERINTAH PROVINSI DAERAH KHUSUS IBUKOTA JAKARTA').trim();
  const deptName = String(profile.educationOffice || 'DINAS PENDIDIKAN').trim();
  const postalCode = String(profile.postalCode || '').trim();

  const city = String(p.city_signature || profile.letterheadCity || profile.city || 'Jakarta').trim();
  const activity = String(p.activity_name || p.project_name || '').trim();
  const subActivity = String(p.activity_detail || p.project_name || activity).trim();
  const activityWithSub = subActivity && subActivity.toLowerCase() !== activity.toLowerCase()
    ? `${activity} (${subActivity})`
    : activity;
  const category = String(p.category || 'Belanja Bahan-Bahan Lainnya').trim();
  const accountCode = String(p.account_code || '').trim() || category;
  const fundingRaw = String(p.funding_source || 'BOP').trim() || 'BOP';
  const expandedFunding = fundingRaw.toUpperCase() === 'BOP'
    ? 'Dana Bantuan Operasional Pendidikan (BOP)'
    : (fundingRaw.toUpperCase() === 'BOS' ? 'Dana Bantuan Operasional Sekolah (BOS)' : fundingRaw);
  const fiscalYear = String(p.fiscal_year || new Date().getFullYear()).trim();

  const picName = String(p.pic_name || '').trim();
  const picNip = String(p.pic_nip || '').trim();
  const picTitle = String(p.pic_title || 'Kepala Sekolah').trim() || 'Kepala Sekolah';
  const directorName = String(p.director_approval?.name || 'Franklin Janwar').trim() || 'Franklin Janwar';
  const directorTitle = String(p.director_approval?.title || 'Direktur').trim() || 'Direktur';
  const companyRaw = String(p.company_name || ALPHARO_INFO.companyName).trim();
  const companyName = companyRaw.replace(/\s*\([A-Z]{2}\d+\)\s*$/u, '').trim() || ALPHARO_INFO.companyName;

  const docNumberOf = (key) => String(docByKey[key]?.doc_number || `${key.toUpperCase()}-${p.project_id || 'SPJ'}/${fiscalYear}`).trim();
  const docDateOf = (key) => String(docByKey[key]?.doc_date || '').trim();

  const spphDateLong = formatIndonesianDateParts(docDateOf('spph')).full;
  const penawaranDateLong = formatIndonesianDateParts(docDateOf('penawaran')).full;
  const negoDateParts = formatIndonesianDateParts(docDateOf('klarifikasi_nego'));
  const orderKey = docByKey.permintaan_penawaran ? 'permintaan_penawaran' : 'spk';
  const orderDateLong = formatIndonesianDateParts(docDateOf(orderKey)).full;
  const startDateLong = formatIndonesianDateParts(p.start_date || docDateOf('spk')).full;
  const endDateLong = formatIndonesianDateParts(p.end_date || p.warehouse_data?.delivery_date || docDateOf('spk')).full;
  const fakturRefNumber = String(p.finance_data?.invoice_number || docNumberOf('faktur')).trim();

  const sudahTerimaDari = picName
    ? `${schoolDisplay.toUpperCase()} (${picName})`
    : schoolDisplay.toUpperCase();

  const narasiSpph = `Sehubungan dengan adanya kegiatan ${activity} dengan Kode Rekening ${accountCode}${accountCode !== category ? ` ${category}` : ''} di dalam dana ${fundingRaw} Tahun Anggaran ${fiscalYear}. Bersama ini kami ${schoolDisplay} mengajukan kebutuhan barang yang diperlukan sebagai berikut :`;
  const narasiPenawaran = `Menunjuk Surat Permintaan Penawaran Harga tanggal ${spphDateLong}, perihal permintaan penawaran harga ${schoolDisplay} untuk kegiatan ${subActivity} ${fundingRaw} Tahun Anggaran ${fiscalYear}, bersama ini kami mengajukan penawaran dengan total harga sebesar:`;
  const narasiPesanan = `Sehubungan dengan kegiatan ${activity}, dengan ini kami mengajukan permintaan pembelian langsung kepada saudara untuk dapat dikirimkan tepat pada waktunya, dengan spesifikasi sebagai berikut :`;
  const instruksiPenyedia = 'Penagihan hanya dapat dilakukan setelah penyelesaian pekerjaan yang diperintahkan dalam SPK ini dan dibuktikan dengan Surat Hasil Pemeriksaan dan Berita Acara Serah Terima.';
  const narasiBastCompany = 'Barang/jasa tersebut telah diterima dalam keadaan baik, lengkap, dan sesuai dengan spesifikasi serta ketentuan dalam Surat Pesanan. Demikian Berita Acara Serah Terima Barang/Jasa (BAST) ini dibuat dengan sebenarnya dan tanpa paksaan dari pihak manapun untuk digunakan sebagaimana mestinya.';
  const untukPembayaranKuitansi = `Pembelian Barang/Jasa ${activityWithSub}, yang dibiayai dari ${expandedFunding} Tahun Anggaran ${fiscalYear}${fakturRefNumber ? `, sesuai Faktur Penjualan Nomor: ${fakturRefNumber}` : ''}`;

  return {
    city,
    companyName,
    activity,
    subActivity,
    activityWithSub,
    category,
    accountCode,
    fundingRaw,
    expandedFunding,
    fiscalYear,
    school: {
      displayName: schoolDisplay,
      officialName: schoolOfficial,
      upperName: (schoolOfficial || schoolDisplay).toUpperCase(),
      governmentName: govName,
      departmentName: deptName,
      address: schoolAddress || '—',
      phone: schoolPhone || '—',
      postalCode,
      sudahTerimaDari,
      logoDataUrl: profile.logoDataUrl || '',
    },
    signers: {
      picName: picName || '..................................',
      rawPicName: picName,
      picNip: picNip ? `NIP. ${picNip}` : 'NIP. ..........................',
      rawPicNip: picNip,
      picTitle,
      directorName,
      directorTitle,
    },
    refs: {
      spphNumber: docNumberOf('spph'),
      spphDateLong,
      penawaranNumber: docNumberOf('penawaran'),
      penawaranDateLong,
      negoDayName: negoDateParts.dayName,
      negoDateLong: negoDateParts.full,
      orderNumber: docNumberOf(orderKey),
      orderDateLong,
      fakturNumber: fakturRefNumber,
      startDateLong,
      endDateLong,
    },
    defaults: {
      narasiSpph,
      narasiPenawaran,
      narasiPesanan,
      instruksiPenyedia,
      narasiBastCompany,
      untukPembayaranKuitansi,
    },
  };
}

export function summarizeSpjProjectsForDashboard(rawProjects = []) {
  const isDocIssued = (doc) => Boolean(
    doc?.is_current_generation !== undefined
      ? doc.is_current_generation
      : (doc?.file_path || doc?.status === 'FINAL' || (doc?.status === 'DOKUMEN_EKSTERNAL' && doc?.source_file_path)),
  );

  const rows = (rawProjects || []).map((project) => {
    const documents = Array.isArray(project?.documents) ? project.documents : [];
    const totalDocs = documents.length || 15;
    const issuedCount = documents.filter(isDocIssued).length;
    const readyCount = documents.filter((d) => Boolean(d?.is_data_complete) || isDocIssued(d)).length;
    const photoDoc = documents.find((d) => d.doc_key === 'bukti_foto');
    const hasPhoto = Boolean(photoDoc && (photoDoc.is_data_complete || isDocIssued(photoDoc) || photoDoc.source_file_path));
    const contractValue = Number(project?.project_value ?? project?.invoice_value ?? project?.budget_ceiling ?? 0) || 0;
    const progressPercent = totalDocs > 0 ? Math.round((issuedCount / totalDocs) * 100) : 0;

    let statusKey = 'needs_generation';
    let statusLabel = 'Siap Generate (1–14)';
    if (totalDocs > 0 && issuedCount >= totalDocs) {
      statusKey = 'complete';
      statusLabel = `Lengkap (${issuedCount}/${totalDocs})`;
    } else if (!hasPhoto && issuedCount >= Math.max(1, totalDocs - 1)) {
      statusKey = 'waiting_photo';
      statusLabel = 'Kurang Bukti Foto';
    } else if (issuedCount > 0) {
      statusKey = 'partial';
      statusLabel = `Terbit ${issuedCount}/${totalDocs}`;
    }

    return {
      ...project,
      totalDocs,
      issuedCount,
      readyCount,
      hasPhoto,
      contractValue,
      progressPercent,
      statusKey,
      statusLabel,
    };
  });

  const totalContractValue = rows.reduce((sum, row) => sum + row.contractValue, 0);
  const completeCount = rows.filter((r) => r.statusKey === 'complete').length;
  const waitingDocumentationCount = rows.filter((r) => !r.hasPhoto).length;
  const incompleteCount = rows.length - completeCount;

  return {
    totalProjects: rows.length,
    totalContractValue,
    waitingDocumentationCount,
    completeCount,
    incompleteCount,
    rows,
  };
}
