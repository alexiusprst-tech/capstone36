<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    @php
        $key = $content['key'] ?? '';
        $isSchool = !empty($content['school_header']);
        $isCover = $key === 'cover_project';
        $head = $content['institutional_header'] ?? [];
        $schoolDisplay = $content['school_display_name'] ?? $content['customer_name'] ?? '';
        $schoolAddress = $content['school_address'] ?? $content['address'] ?? '-';
        $schoolPhone = $content['school_phone'] ?? '-';
        $city = $content['city'] ?: 'Jakarta';
        $printedDate = $content['printed_date'] ?? $content['date'];
        $cityDate = $content['city_date'] ?? ($city.', '.$printedDate);
        $picName = $content['pic_name'] ?: '..................................';
        $picNip = !empty($content['pic_nip']) ? 'NIP. '.$content['pic_nip'] : 'NIP. ..........................';
        $picTitle = $content['pic_title'] ?: 'Kepala Sekolah';
        $directorName = $content['director_name'] ?? 'Franklin Janwar';
        $directorTitle = $content['director_title'] ?? 'Direktur';
        $subUpper = mb_strtoupper($content['sub_activity'] ?: $content['activity']);
        $vatRateText = $content['vat_rate_text'] ?? '11';
        $money = fn ($v) => 'Rp '.number_format((float) $v, 0, ',', '.');
        $cityChars = preg_split('//u', mb_strtoupper(preg_replace('/\s+.*$/u', '', $city)), -1, PREG_SPLIT_NO_EMPTY);
        $spacedCity = $cityChars ? implode(' ', $cityChars) : mb_strtoupper($city);
        $coverContact = trim(($head['contacts'] ?? '').' '.($head['online'] ?? ''));
        $driverLine = ($content['driver_name'] ?? '') !== '' ? $content['driver_name'] : '........................';
        $rawLok = $content['lokasi_pekerjaan'] ?? '';
        $lokDoc = ($rawLok !== '' && !str_contains(mb_strtolower($rawLok), mb_strtolower($schoolDisplay)))
            ? $schoolDisplay.' — '.$rawLok
            : ($rawLok !== '' ? $rawLok : $schoolDisplay);
    @endphp
    <style>
        @if($isCover)
        @page { size: A4 portrait; margin: 12mm 13mm; }
        body { font-family: 'Times New Roman', Times, serif; font-size: 12pt; line-height: 1.38; color: #000; margin: 0; }
        @elseif($isSchool)
        @page { size: A4 portrait; margin: 10mm 14mm 12mm 14mm; }
        body { font-family: 'Times New Roman', Times, serif; font-size: 11pt; line-height: 1.34; color: #000; margin: 0; }
        @elseif($key === 'bast_company')
        @page { size: A4 portrait; margin: 10mm 15mm 23mm 15mm; }
        body { font-family: DejaVu Sans, Helvetica, sans-serif; font-size: 9pt; line-height: 1.24; color: #000; margin: 0; }
        @else
        @page { size: A4 portrait; margin: 12mm 15mm 25mm 15mm; }
        body { font-family: DejaVu Sans, Helvetica, sans-serif; font-size: 9.8pt; line-height: 1.36; color: #000; margin: 0; }
        @endif

        .page-break { page-break-before: always; }
        p { margin: 5pt 0; overflow-wrap: break-word; }
        table { border-collapse: collapse; width: 100%; table-layout: fixed; }
        tr { page-break-inside: avoid; }
        th, td { vertical-align: top; overflow-wrap: break-word; }

        /* Cover SPJ Ornamental Frame (Hal. 1) */
        .cover-outer { border: 3pt solid #111; padding: 3pt; page-break-inside: avoid; }
        .cover-inner { border: 1.5pt solid #555; padding: 12mm 14mm 10mm; height: 234mm; position: relative; }
        .cover-logo { text-align: center; margin: 3mm 0 10mm; }
        .cover-logo img { width: 37mm; height: auto; max-height: 43mm; }
        .cover-title { text-align: center; font-size: 15pt; font-weight: bold; margin: 0 0 14mm; letter-spacing: 0.3pt; }
        .cover-kv td { padding: 2.5pt 2pt; font-size: 12pt; }
        .cover-bottom { position: absolute; left: 12mm; right: 12mm; bottom: 12mm; text-align: center; line-height: 1.32; }

        /* School Kop Surat (Hal. 2-5, 7-12) */
        .school-kop { width: 100%; border: 0; margin: 0; font-family: 'Times New Roman', Times, serif; }
        .school-kop td { padding: 0; text-align: center; vertical-align: middle; line-height: 1.18; }
        .school-kop .emblem { width: 14%; text-align: left; vertical-align: top; }
        .school-kop .emblem img { width: 21mm; height: auto; max-height: 24mm; }
        .school-kop .identity { width: 86%; }
        .kop-gov { font-size: 11.5pt; }
        .kop-dept { font-size: 12.5pt; }
        .kop-name { font-size: 13pt; font-weight: bold; }
        .kop-addr { font-size: 10pt; }
        .kop-city { font-size: 10.5pt; letter-spacing: 1.5pt; margin-top: 1pt; }
        .kop-postal { text-align: right; font-size: 10pt; margin: 1pt 0 10pt; padding-bottom: 3pt; border-bottom: 2.5pt double #000; }

        /* Alpharo Official Stationery (Hal. 6, 14-18) */
        .page-background { position: fixed; left: -15mm; top: -12mm; width: 210mm; height: 297mm; z-index: -1; }
        .alpharo-header-bar { width: auto; table-layout: auto; border-collapse: collapse; margin: 0 0 6mm 5mm; }
        .alpharo-header-bar td { vertical-align: middle; padding: 0; }
        .alpharo-header-logo { width: 14mm; padding-right: 3mm; }
        .alpharo-header-logo img { width: 13mm; height: 13mm; display: block; }
        .alpharo-company-name { font-size: 13.5pt; font-weight: bold; color: #0b70c9; letter-spacing: 0.4pt; line-height: 1.15; white-space: nowrap; }
        .alpharo-company-sub { font-size: 7.5pt; font-weight: bold; color: #e5a50a; letter-spacing: 0.5pt; margin-top: 1pt; white-space: nowrap; }
        .alpharo-footer-bar { position: fixed; left: 16mm; right: 15mm; bottom: -16mm; font-size: 7.8pt; color: #0878BD; text-align: left; line-height: 1.35; }
        .alpharo-footer-row { margin-bottom: 1.2pt; }
        .alpharo-footer-icon { width: 8.5pt; height: 8.5pt; vertical-align: middle; margin-right: 4pt; }
        .alpharo-footer-nib { padding-left: 12.5pt; font-weight: bold; }

        /* Shared Headings, KV & Tables */
        .doc-title { text-align: center; font-size: 12.5pt; font-weight: bold; margin: 4pt 0 2pt; }
        .doc-sub { text-align: center; font-size: 10.5pt; margin: 0 0 10pt; }
        .kv td { padding: 1.8pt 2pt; }
        .tbl-bdr th, .tbl-bdr td { border: 0.75pt solid #000; padding: 3.5pt 3.5pt; font-size: 9pt; }
        .tbl-bdr th { font-weight: bold; text-align: center; vertical-align: middle; font-size: 8.8pt; }
        .gold-head th { background-color: #FFC000; color: #000; font-weight: bold; text-align: center; }
        .text-center { text-align: center; }
        .text-right { text-align: right; }
        .bold { font-weight: bold; }
        .italic { font-style: italic; }
        .sign-gap { height: 18mm; }
        .sign-gap-sm { height: 14mm; }
        .photo-box { margin: 8pt 0; text-align: center; page-break-inside: avoid; }
        .photo-box img { max-width: 100%; max-height: 92mm; border: 0.5pt solid #cbd5e1; }
    </style>
</head>
<body>

{{-- Helper macro for School Kop --}}
@php
    $renderSchoolKop = function () use ($head, $letterhead, $spacedCity) {
        $gov = $head['government'] ?: 'PEMERINTAH PROVINSI DAERAH KHUSUS IBUKOTA JAKARTA';
        $dept = $head['department'] ?: 'DINAS PENDIDIKAN';
        $name = mb_strtoupper($head['name'] ?? '');
        $addr = $head['address'] ?? '';
        $contact = trim(($head['contacts'] ?? '').' '.($head['online'] ?? ''));
        $postal = $head['postal_code'] ?? '';
        $logoUrl = $letterhead['url'] ?? '';
        return '<table class="school-kop"><tr>'
            .'<td class="emblem">'.($logoUrl !== '' ? '<img src="'.e($logoUrl).'" alt="Logo">' : '').'</td>'
            .'<td class="identity">'
            .'<div class="kop-gov">'.e($gov).'</div>'
            .'<div class="kop-dept">'.e($dept).'</div>'
            .'<div class="kop-name">'.e($name).'</div>'
            .($addr !== '' ? '<div class="kop-addr">'.e($addr).'</div>' : '')
            .($contact !== '' ? '<div class="kop-addr">'.e($contact).'</div>' : '')
            .'<div class="kop-city">'.e($spacedCity).'</div>'
            .'</td></tr></table>'
            .'<div class="kop-postal">Kode Pos: '.e($postal).'</div>';
    };
@endphp

@if(!$isSchool && !$isCover && !empty($alpharoAssets['background']))
    <img class="page-background" src="{{ $alpharoAssets['background'] }}" alt="">
    <table class="alpharo-header-bar">
        <tr>
            @if(!empty($alpharoAssets['logo']))
                <td class="alpharo-header-logo"><img src="{{ $alpharoAssets['logo'] }}" alt="Logo"></td>
            @endif
            <td>
                <div class="alpharo-company-name">CV. ALPHARO ARTHA JAYA</div>
                <div class="alpharo-company-sub">GENERAL CONTRACTOR &amp; SUPPLIER</div>
            </td>
        </tr>
    </table>
@endif

{{-- 1. COVER SPJ (Hal. 1) --}}
@if($key === 'cover_project')
    <div class="cover-outer">
        <div class="cover-inner">
            <div class="cover-logo">
                @if(!empty($coverEmblem))<img src="{{ $coverEmblem }}" alt="Logo Instansi">@endif
            </div>
            <div class="cover-title">SURAT PERTANGGUNGJAWABAN</div>
            <table class="cover-kv">
                <tr><td style="width:28%">Organisasi/SKPD</td><td style="width:3%">:</td><td style="width:69%">{{ $content['school_official_name'] ?: $schoolDisplay }}</td></tr>
                <tr><td>Kegiatan</td><td>:</td><td>{{ $content['activity'] }}</td></tr>
                <tr><td>Rincian Kegiatan</td><td>:</td><td>{{ $content['sub_activity'] }}</td></tr>
                <tr><td>Kode Rekening</td><td>:</td><td>{{ $content['account_code'] }}</td></tr>
                <tr><td>Tahun Anggaran</td><td>:</td><td>{{ $content['fiscal_year'] }}</td></tr>
                <tr><td>Pelaksana</td><td>:</td><td class="bold">{{ $content['company_name'] }}</td></tr>
            </table>
            @if(!empty($content['custom_notes']))
                <p style="margin-top:8mm; font-size:10.5pt;">Catatan: {{ $content['custom_notes'] }}</p>
            @endif
            <div class="cover-bottom">
                <div style="font-size:11.5pt;">{{ ($head['government'] ?? '') ?: 'PEMERINTAH PROVINSI DAERAH KHUSUS IBUKOTA JAKARTA' }}</div>
                <div style="font-size:13.5pt;">{{ ($head['department'] ?? '') ?: 'DINAS PENDIDIKAN' }}</div>
                <div style="font-size:12pt; font-weight:bold;">{{ $content['school_upper'] }}</div>
                @if($schoolAddress !== '' && $schoolAddress !== '-')<div style="font-size:11pt;">{{ $schoolAddress }}</div>@endif
                @if($coverContact !== '')<div style="font-size:10.5pt;">{{ $coverContact }}</div>@endif
                <div style="font-size:11.5pt; letter-spacing:2pt; margin-top:2pt;">{{ $spacedCity }}</div>
            </div>
        </div>
    </div>

{{-- 2. DOKUMEN PERENCANAAN + LAMPIRAN (Hal. 2 & Hal. 3 — 2 Pages) --}}
@elseif($key === 'perencanaan')
    {!! $renderSchoolKop() !!}
    <div class="doc-title" style="margin-bottom:10pt;">DOKUMEN PERENCANAAN</div>
    <table class="kv" style="margin-bottom:8pt;">
        <tr><td style="width:29%">Nama Satuan Pendidikan</td><td style="width:2%">:</td><td style="width:69%">{{ $schoolDisplay }}</td></tr>
        <tr><td>Alamat Satuan Pendidikan</td><td>:</td><td>{{ $schoolAddress }}</td></tr>
        <tr><td>Kategori Barang/Jasa</td><td>:</td><td>{{ $content['category'] }}</td></tr>
    </table>
    <table class="tbl-bdr" style="margin-bottom:14pt;">
        <thead>
            <tr><th style="width:8%">NO</th><th style="width:46%">JENIS</th><th style="width:46%">KETERANGAN</th></tr>
        </thead>
        <tbody>
            <tr><td class="text-center">1</td><td>Jumlah barang/jasa</td><td class="text-center">Terlampir</td></tr>
            <tr><td class="text-center">2</td><td>Spesifikasi/ruang lingkup barang/jasa</td><td class="text-center">Terlampir</td></tr>
            <tr><td class="text-center">3</td><td>Waktu serah terima</td><td class="text-center">{{ $content['waktu_pelaksanaan'] }}</td></tr>
            <tr><td class="text-center">4</td><td>Lokasi serah terima</td><td class="text-center">{{ $content['lokasi_pekerjaan'] ?: $schoolDisplay }}</td></tr>
            <tr><td class="text-center">5</td><td>Alokasi anggaran</td><td class="text-center">{{ $content['funding_source'] }}</td></tr>
            <tr>
                <td class="text-center" style="vertical-align:middle;">6</td>
                <td style="vertical-align:middle;">Persyaratan Penyedia</td>
                <td>Perorangan/Badan Usaha<br>Memenuhi syarat sebagai berikut:<br>&nbsp;&nbsp;&nbsp;&nbsp;a. Akte Perusahaan<br>&nbsp;&nbsp;&nbsp;&nbsp;b. NPWP Perusahaan<br>&nbsp;&nbsp;&nbsp;&nbsp;c. NIB<br>&nbsp;&nbsp;&nbsp;&nbsp;d. SIUP<br>&nbsp;&nbsp;&nbsp;&nbsp;e. TDP</td>
            </tr>
        </tbody>
    </table>
    <table><tr><td style="width:58%"></td><td style="width:42%">{{ $cityDate }}<br><br>Kepala Sekolah<div class="sign-gap"></div>{{ $picName }}<br>{{ $picNip }}</td></tr></table>

    <div style="page-break-before: always;">
    {!! $renderSchoolKop() !!}
    <div class="doc-title" style="margin-bottom:10pt;">LAMPIRAN DOKUMEN PERENCANAAN</div>
    <table class="kv" style="margin-bottom:10pt;">
        <tr><td style="width:29%">Nama Satuan Pendidikan</td><td style="width:2%">:</td><td style="width:69%">{{ $schoolDisplay }}</td></tr>
        <tr><td>Alamat Satuan Pendidikan</td><td>:</td><td>{{ $schoolAddress }}</td></tr>
        <tr><td>Kategori Barang/Jasa</td><td>:</td><td>{{ $content['category'] }}</td></tr>
    </table>
    <table class="tbl-bdr" style="margin-bottom:16pt;">
        <thead>
            <tr><th style="width:7%">No.</th><th style="width:63%">Komponen</th><th colspan="2" style="width:30%">Volume</th></tr>
        </thead>
        <tbody>
            @foreach($content['items'] as $it)
                <tr>
                    <td class="text-center">{{ $it['no'] }}</td>
                    <td>{{ $it['name'] }}@if($it['specs'] !== '')<br>{{ $it['specs'] }}@endif</td>
                    <td class="text-center" style="width:15%">{{ $it['quantity_text'] }}</td>
                    <td class="text-center" style="width:15%">{{ $it['unit'] }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
    @if(!empty($content['custom_notes']))<p>Catatan: {{ $content['custom_notes'] }}</p>@endif
    <table><tr><td style="width:58%"></td><td style="width:42%">{{ $cityDate }}<br><br>Kepala Sekolah<div class="sign-gap"></div>{{ $picName }}<br>{{ $picNip }}</td></tr></table>
    </div>

{{-- 3. HARGA PERKIRAAN SENDIRI (Hal. 4) --}}
@elseif($key === 'hps')
    {!! $renderSchoolKop() !!}
    <div class="doc-title" style="margin-bottom:10pt;">HARGA PERKIRAAN SENDIRI</div>
    <table class="kv" style="margin-bottom:8pt;">
        <tr><td style="width:23%">Nama Kegiatan</td><td style="width:2%">:</td><td style="width:75%">{{ $content['activity'] }}</td></tr>
        <tr><td>Nama Pekerjaan</td><td>:</td><td>{{ $content['sub_activity'] }}</td></tr>
        <tr><td>Pagu</td><td>:</td><td>{{ $content['pagu_formatted'] }}</td></tr>
        <tr><td>No. Rekening</td><td>:</td><td>{{ $content['account_code'] }}</td></tr>
        <tr><td>Sumber Dana</td><td>:</td><td>{{ $content['funding_source'] }}</td></tr>
    </table>
    <table class="tbl-bdr">
        <thead>
            <tr>
                <th style="width:6%">No.</th><th style="width:24%">Komponen</th><th style="width:10%">Volume</th><th style="width:9.5%">Satuan</th>
                <th style="width:12%">Harga</th><th style="width:12.5%">Netto</th><th style="width:12.5%">PPN {{ $vatRateText }}%</th><th style="width:13.5%">Bruto</th>
            </tr>
        </thead>
        <tbody>
            @foreach($content['items'] as $it)
                <tr>
                    <td class="text-center">{{ $it['no'] }}</td>
                    <td>{{ $it['name'] }}@if($it['specs'] !== '')<br>{{ $it['specs'] }}@endif</td>
                    <td class="text-center">{{ $it['quantity_text'] }}</td>
                    <td class="text-center">{{ $it['unit'] }}</td>
                    <td class="text-right">{{ $money($it['price']) }}</td>
                    <td class="text-right">{{ $money($it['display_total']) }}</td>
                    <td class="text-right">{{ $money($it['vat']) }}</td>
                    <td class="text-right">{{ $money($it['gross']) }}</td>
                </tr>
            @endforeach
            <tr>
                <td colspan="5" class="text-center bold">JUMLAH</td>
                <td class="text-right bold">{{ $money($content['subtotal']) }}</td>
                <td class="text-right bold">{{ $money($content['vat']) }}</td>
                <td class="text-right bold">{{ $money($content['gross']) }}</td>
            </tr>
        </tbody>
    </table>
    <p style="margin:8pt 0 16pt;">Terbilang : {{ $content['terbilang'] }}</p>
    @if(!empty($content['custom_notes']))<p>Catatan: {{ $content['custom_notes'] }}</p>@endif
    <table><tr><td style="width:60%"></td><td style="width:40%">Mengetahui,<br>Kepala Sekolah<div class="sign-gap"></div>{{ $picName }}<br>{{ $picNip }}</td></tr></table>

{{-- 4. SPPH — Permintaan Penawaran Harga (Hal. 5) --}}
@elseif($key === 'spph')
    {!! $renderSchoolKop() !!}
    <table style="margin-bottom:8pt;">
        <tr>
            <td style="width:56%">
                <table class="kv">
                    <tr><td style="width:25%">Nomor</td><td style="width:4%">:</td><td>{{ $content['number'] }}</td></tr>
                    <tr><td>Sifat</td><td>:</td><td>Biasa</td></tr>
                    <tr><td>Lampiran</td><td>:</td><td>-</td></tr>
                    <tr><td>Perihal</td><td>:</td><td>Permintaan Penawaran Harga</td></tr>
                </table>
            </td>
            <td style="width:44%; padding-left:10pt;">
                <div>{{ $cityDate }}</div>
                <div style="margin-top:10pt;">Kepada<br>CV. ALPHARO ARTHA JAYA<br>Ruko Cibubur Indah Blok B No. 6<br>Jl. Lapangan Tembak Cibubur -<br>Jakarta Timur<br>Di Tempat</div>
            </td>
        </tr>
    </table>
    <p>Dengan hormat,</p>
    <p style="text-align:justify;">{{ $content['narasi_spph'] }}</p>
    <table class="tbl-bdr" style="margin:8pt 0;">
        <thead><tr><th style="width:7%">No.</th><th style="width:63%">Komponen</th><th colspan="2" style="width:30%">Volume</th></tr></thead>
        <tbody>
            @foreach($content['items'] as $it)
                <tr>
                    <td class="text-center">{{ $it['no'] }}</td>
                    <td>{{ $it['name'] }}@if($it['specs'] !== '')<br>{{ $it['specs'] }}@endif</td>
                    <td class="text-center" style="width:15%">{{ $it['quantity_text'] }}</td>
                    <td class="text-center" style="width:15%">{{ $it['unit'] }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
    <p style="text-align:justify;">Untuk itu kami mohon kepada saudara untuk dapat mengirimkan spesifikasi yang lebih rinci, mengenai daftar harga, serta sistem pembayarannya. Perihal pemesanan barang tersebut, akan segera kami lakukan setelah mendapatkan informasi kembali dari saudara. Atas perhatiannya kami ucapkan terima kasih.</p>
    @if(!empty($content['custom_notes']))<p>Catatan: {{ $content['custom_notes'] }}</p>@endif
    <table style="margin-top:10pt;"><tr><td style="width:58%"></td><td style="width:42%">Kepala Sekolah<div class="sign-gap"></div>{{ $picName }}<br>{{ $picNip }}</td></tr></table>

{{-- 5. SURAT PENAWARAN HARGA — Alpharo (Hal. 6) --}}
@elseif($key === 'penawaran')
    <table style="margin-bottom:6pt;">
        <tr>
            <td style="width:56%">
                <table class="kv">
                    <tr><td style="width:24%">No.</td><td style="width:4%">:</td><td>{{ $content['number'] }}</td></tr>
                    <tr><td>Perihal</td><td>:</td><td>Surat Penawaran Harga</td></tr>
                    <tr><td>Lampiran</td><td>:</td><td>-</td></tr>
                </table>
            </td>
            <td style="width:44%; padding-left:8pt;">
                <div>{{ $cityDate }}</div>
                <div style="margin-top:8pt;">Kepada Yth.<br>Kepala {{ $schoolDisplay }}<br>{{ $schoolAddress }}</div>
            </td>
        </tr>
    </table>
    <p>Dengan Hormat,</p>
    <p style="text-align:justify;">{{ $content['narasi_penawaran'] }}</p>
    <p class="bold" style="margin:6pt 0;">{{ $content['gross_dash'] }} ({{ $content['terbilang'] }})</p>
    <p style="margin-bottom:4pt;">dengan rincian sebagai berikut :</p>
    <table class="tbl-bdr">
        <thead class="gold-head">
            <tr>
                <th style="width:6%">No.</th><th style="width:24%">Komponen</th><th style="width:10%">Volume</th><th style="width:9.5%">Satuan</th>
                <th style="width:12%">Harga</th><th style="width:12.5%">Netto</th><th style="width:12.5%">PPN {{ $vatRateText }}%</th><th style="width:13.5%">Bruto</th>
            </tr>
        </thead>
        <tbody>
            <tr><td colspan="8" class="bold">{{ $subUpper }}</td></tr>
            @foreach($content['items'] as $it)
                <tr>
                    <td class="text-center">{{ $it['no'] }}</td>
                    <td>{{ $it['name'] }}@if($it['specs'] !== '')<br>{{ $it['specs'] }}@endif</td>
                    <td class="text-center">{{ $it['quantity_text'] }}</td>
                    <td class="text-center">{{ $it['unit'] }}</td>
                    <td class="text-right">{{ $money($it['price']) }}</td>
                    <td class="text-right">{{ $money($it['display_total']) }}</td>
                    <td class="text-right">{{ $money($it['vat']) }}</td>
                    <td class="text-right">{{ $money($it['gross']) }}</td>
                </tr>
            @endforeach
            <tr>
                <td colspan="5" class="text-center bold">JUMLAH</td>
                <td class="text-right bold">{{ $money($content['subtotal']) }}</td>
                <td class="text-right bold">{{ $money($content['vat']) }}</td>
                <td class="text-right bold">{{ $money($content['gross']) }}</td>
            </tr>
        </tbody>
    </table>
    <p style="margin:6pt 0 2pt;">Keterangan:</p>
    <p style="margin:1pt 0 1pt 12pt;">• Harga tersebut sudah termasuk PPN dan biaya pengiriman ke lokasi.</p>
    <p style="margin:1pt 0 6pt 12pt;">• Penawaran ini berlaku selama 14 (empat belas) hari kalender sejak tanggal surat ini.</p>
    <p style="text-align:justify;">Demikian surat penawaran harga ini kami sampaikan. Atas perhatian dan kerja samanya kami ucapkan terima kasih.</p>
    @if(!empty($content['custom_notes']))<p>Catatan: {{ $content['custom_notes'] }}</p>@endif
    <table style="margin-top:8pt;"><tr><td style="width:58%"></td><td style="width:42%">Hormat kami,<br>CV. ALPHARO ARTHA JAYA<div class="sign-gap-sm"></div>{{ $directorName }}<br>{{ $directorTitle }}</td></tr></table>

{{-- 6. UNDANGAN KLARIFIKASI & DOKUMEN HASIL NEGOSIASI (Hal. 7 & Hal. 8 — 2 Pages) --}}
@elseif($key === 'klarifikasi_nego')
    {!! $renderSchoolKop() !!}
    <table style="margin-bottom:8pt;">
        <tr>
            <td style="width:56%">
                <table class="kv">
                    <tr><td style="width:25%">Nomor</td><td style="width:4%">:</td><td>{{ $content['number'] }}</td></tr>
                    <tr><td>Lampiran</td><td>:</td><td>-</td></tr>
                    <tr><td>Perihal</td><td>:</td><td>Undangan Klarifikasi</td></tr>
                </table>
            </td>
            <td style="width:44%; padding-left:10pt;">
                <div>{{ $cityDate }}</div>
                <div style="margin-top:10pt;">Kepada<br>CV. ALPHARO ARTHA JAYA<br>Ruko Cibubur Indah Blok B No. 6<br>Jl. Lapangan Tembak Cibubur -<br>Jakarta Timur<br>Di Tempat</div>
            </td>
        </tr>
    </table>
    <p>Dengan hormat</p>
    <p style="text-align:justify;">Berdasarkan surat saudara nomor : {{ $content['penawaran_number'] ?: $content['number'] }} tanggal {{ $content['penawaran_date_long'] }} tentang Penawaran Harga, dengan ini saya mengundang saudara untuk berpartisipasi dalam proses Pengadaan Barang dan Jasa yang diselenggarakan oleh {{ $schoolDisplay }}, pada :</p>
    <table class="kv" style="width:82%; margin:8pt 0 8pt 18%;">
        <tr><td style="width:22%">Hari</td><td style="width:3%">:</td><td>{{ $content['nego_day_name'] }}</td></tr>
        <tr><td>Tanggal</td><td>:</td><td>{{ $content['nego_date_long'] }}</td></tr>
        <tr><td>Waktu</td><td>:</td><td>{{ $content['jam_negosiasi'] }}</td></tr>
        <tr><td>Tempat</td><td>:</td><td style="white-space:pre-line;">{{ $content['tempat_negosiasi'] ?: ($schoolDisplay."\n".$schoolAddress) }}</td></tr>
        <tr><td>Acara</td><td>:</td><td>Negosiasi dan Klarifikasi</td></tr>
        <tr><td>Catatan</td><td>:</td><td>Membawa Dokumen Penawaran</td></tr>
    </table>
    <p style="text-align:justify;">Mengingat pentingnya acara tersebut, harap hadir tepat pada waktunya. Atas perhatiannya diucapkan terima kasih.</p>
    <table style="margin-top:12pt;"><tr><td style="width:58%"></td><td style="width:42%">Kepala Sekolah<div class="sign-gap"></div>{{ $picName }}<br>{{ $picNip }}</td></tr></table>

    <div style="page-break-before: always;">
    {!! $renderSchoolKop() !!}
    <div class="doc-title" style="margin-bottom:10pt;">DOKUMEN HASIL NEGOSIASI</div>
    <table class="kv" style="margin-bottom:8pt;">
        <tr><td style="width:33%">Nama Satuan Pendidikan</td><td style="width:2%">:</td><td>{{ $schoolDisplay }}</td></tr>
        <tr><td>Alamat Satuan Pendidikan</td><td>:</td><td>{{ $schoolAddress }}</td></tr>
        <tr><td>Nama Calon Penyedia</td><td>:</td><td>CV. ALPHARO ARTHA JAYA</td></tr>
        <tr><td>Alamat Calon Penyedia</td><td>:</td><td>Ruko Cibubur Indah Blok B No. 6</td></tr>
        <tr><td>Tanggal Terima Barang/Jasa</td><td>:</td><td>{{ $content['waktu_pelaksanaan'] }}</td></tr>
        <tr><td>Hasil Negosiasi</td><td>:</td><td>{{ $content['nego_result'] }}</td></tr>
    </table>
    <table class="tbl-bdr" style="margin-bottom:12pt;">
        <thead>
            <tr>
                <th style="width:6%">No</th><th style="width:36%">Nama Barang dan Spesifikasi</th>
                <th colspan="2" style="width:16%">Jumlah<br>(QTY)</th>
                <th style="width:15%">Harga<br>Penawaran</th><th style="width:15%">Harga<br>Negosiasi</th><th style="width:12%">Keterangan</th>
            </tr>
        </thead>
        <tbody>
            @foreach($content['items'] as $it)
                <tr>
                    <td class="text-center">{{ $it['no'] }}</td>
                    <td>{{ $it['name'] }}@if($it['specs'] !== '')<br>{{ $it['specs'] }}@endif</td>
                    <td class="text-center" style="width:7%">{{ $it['quantity_text'] }}</td>
                    <td class="text-center" style="width:9%">{{ $it['unit'] }}</td>
                    <td class="text-right">{{ $money($it['offer']) }}</td>
                    <td class="text-right">{{ $money($it['price']) }}</td>
                    <td class="text-center">Disetujui</td>
                </tr>
            @endforeach
        </tbody>
    </table>
    @if(!empty($content['custom_notes']))<p>Catatan: {{ $content['custom_notes'] }}</p>@endif
    <table>
        <tr><td style="width:55%"></td><td style="width:45%">{{ $content['nego_city_date'] }}<br>&nbsp;</td></tr>
        <tr>
            <td>Penyedia,<br>CV. ALPHARO ARTHA JAYA<div class="sign-gap"></div>{{ $directorName }}<br>{{ $directorTitle }}</td>
            <td>Pelaksana,<br>Kepala Sekolah<div class="sign-gap"></div>{{ $picName }}<br>{{ $picNip }}</td>
        </tr>
    </table>
    </div>

{{-- 7. SURAT PESANAN (Hal. 9) --}}
@elseif($key === 'permintaan_penawaran')
    {!! $renderSchoolKop() !!}
    <div class="doc-title">SURAT PESANAN</div>
    <div class="doc-sub">Nomor : {{ $content['number'] }}</div>
    <table style="margin-bottom:8pt;">
        <tr><td style="width:56%"></td><td style="width:44%">Kepada<br>CV. ALPHARO ARTHA JAYA<br>Ruko Cibubur Indah Blok B No. 6<br>Jl. Lapangan Tembak Cibubur –<br>Jakarta Timur<br>Di Tempat</td></tr>
    </table>
    <p style="text-align:justify;">{{ $content['narasi_pesanan'] }}</p>
    <table class="tbl-bdr" style="margin:6pt 0;">
        <thead>
            <tr>
                <th style="width:6%">No.</th><th style="width:24%">Komponen</th><th style="width:10%">Volume</th><th style="width:9.5%">Satuan</th>
                <th style="width:12%">Harga</th><th style="width:12.5%">Netto</th><th style="width:12.5%">PPN {{ $vatRateText }}%</th><th style="width:13.5%">Bruto</th>
            </tr>
        </thead>
        <tbody>
            @foreach($content['items'] as $it)
                <tr>
                    <td class="text-center">{{ $it['no'] }}</td>
                    <td>{{ $it['name'] }}@if($it['specs'] !== '')<br>{{ $it['specs'] }}@endif</td>
                    <td class="text-center">{{ $it['quantity_text'] }}</td>
                    <td class="text-center">{{ $it['unit'] }}</td>
                    <td class="text-right">{{ $money($it['price']) }}</td>
                    <td class="text-right">{{ $money($it['display_total']) }}</td>
                    <td class="text-right">{{ $money($it['vat']) }}</td>
                    <td class="text-right">{{ $money($it['gross']) }}</td>
                </tr>
            @endforeach
            <tr>
                <td colspan="5" class="text-center bold">JUMLAH</td>
                <td class="text-right bold">{{ $money($content['subtotal']) }}</td>
                <td class="text-right bold">{{ $money($content['vat']) }}</td>
                <td class="text-right bold">{{ $money($content['gross']) }}</td>
            </tr>
        </tbody>
    </table>
    <p class="italic">Terbilang : {{ $content['terbilang'] }}</p>
    <p style="text-align:justify;">Demikian surat pesanan ini kami sampaikan untuk dilaksanakan sebagaimana mestinya. Atas perhatian dan kerjasamanya kami ucapkan terima kasih.</p>
    @if(!empty($content['custom_notes']))<p>Catatan: {{ $content['custom_notes'] }}</p>@endif
    <table style="margin-top:8pt;"><tr><td style="width:58%"></td><td style="width:42%">{{ $cityDate }}<br><br>Kepala Sekolah<div class="sign-gap"></div>{{ $picName }}<br>{{ $picNip }}</td></tr></table>

{{-- 8. SURAT PERINTAH KERJA (SPK) — Full Boxed Form (Hal. 10) --}}
@elseif($key === 'spk')
    {!! $renderSchoolKop() !!}
    <table class="tbl-bdr">
        <tbody>
            <tr>
                <td colspan="3" rowspan="3" class="bold" style="vertical-align:middle; font-size:10.5pt;">SURAT PERINTAH KERJA (SPK)</td>
                <td colspan="4">Nama Satuan Pendidikan : {{ $schoolDisplay }}</td>
            </tr>
            <tr><td colspan="4">Nomor SPK : {{ $content['number'] }}</td></tr>
            <tr><td colspan="4">Tanggal SPK : {{ $printedDate }}</td></tr>
            <tr>
                <td colspan="3" rowspan="4" style="vertical-align:middle;">Paket Pekerjaan : {{ $content['sub_activity'] ?: $content['activity'] }}</td>
                <td colspan="4">Tanggal Negosiasi : {{ $content['nego_date_long'] }}</td>
            </tr>
            <tr><td colspan="4">SPK ini mulai berlaku efektif terhitung sejak</td></tr>
            <tr><td colspan="4">tanggal ditetapkan dan penyelesaian keseluruhan</td></tr>
            <tr><td colspan="4">pekerjaan sebagaimana dimaksud dalam SPK ini.</td></tr>
            <tr>
                <td colspan="7">Waktu Pelaksanaan: Pengadaan Barang dilaksanakan mulai tanggal {{ $content['start_date_long'] }} sampai dengan {{ $content['end_date_long'] }}, Termasuk Pengiriman dan Serah Terima Barang.</td>
            </tr>
            <tr><td colspan="7" class="text-center">RINCIAN PEKERJAAN</td></tr>
            <tr>
                <td class="text-center" style="width:5%">No</td>
                <td class="text-center" style="width:39%">Uraian Barang/Jasa</td>
                <td class="text-center" style="width:7%">Jumlah (QTY)</td>
                <td class="text-center" style="width:9%">Satuan</td>
                <td class="text-center" style="width:14%">Spesifikasi / Satuan Ukuran</td>
                <td class="text-center" style="width:13%">Harga Satuan</td>
                <td class="text-center" style="width:13%">Total Harga</td>
            </tr>
            @foreach($content['items'] as $it)
                <tr>
                    <td class="text-center">{{ $it['no'] }}</td>
                    <td>{{ $it['name'] }}</td>
                    <td class="text-center" style="width:7%">{{ $it['quantity_text'] }}</td>
                    <td class="text-center" style="width:9%">{{ $it['unit'] }}</td>
                    <td class="text-center">{{ $it['specs'] }}</td>
                    <td class="text-right">{{ $money($it['price']) }}</td>
                    <td class="text-right">{{ $money($it['display_total']) }}</td>
                </tr>
            @endforeach
            <tr>
                <td colspan="6" class="text-right" style="border-right:0;">Jumlah Total<br>PPN {{ $vatRateText }}%<br>Total Pembayaran</td>
                <td class="text-right" style="border-left:0;">{{ $money($content['subtotal']) }}<br>{{ $money($content['vat']) }}<br><span class="bold">{{ $money($content['gross']) }}</span></td>
            </tr>
            <tr><td colspan="7" class="bold">Terbilang : {{ $content['terbilang'] }}</td></tr>
            <tr>
                <td colspan="7" style="border-bottom:0;">
                    INSTRUKSI KE PENYEDIA :<br>{{ $content['instruksi_penyedia'] }}
                    @if(!empty($content['custom_notes']))<br>Catatan: {{ $content['custom_notes'] }}@endif
                </td>
            </tr>
            <tr>
                <td colspan="3" class="text-center" style="border-top:0; padding-top:8pt;">
                    &nbsp;<br>Penyedia<div class="sign-gap"></div>{{ $directorName }}<br>{{ $directorTitle }}
                </td>
                <td colspan="4" class="text-center" style="border-top:0; padding-top:8pt;">
                    {{ $cityDate }}<br>Pelaksana<div class="sign-gap"></div>{{ $picName }}<br>{{ $picNip }}
                </td>
            </tr>
        </tbody>
    </table>

{{-- 9. SURAT HASIL PEMERIKSAAN (Hal. 11) --}}
@elseif($key === 'hasil_pemeriksaan')
    {!! $renderSchoolKop() !!}
    <div class="doc-title">SURAT HASIL PEMERIKSAAN</div>
    <div class="doc-sub">Nomor : {{ $content['number'] }}</div>
    <p>{{ $content['spelled_legal_date'] }}, sesuai dengan</p>
    <table class="kv" style="margin-bottom:6pt;">
        <tr><td style="width:28%">Nomor Surat Pesanan</td><td style="width:2%">:</td><td>{{ $content['order_number'] }}</td></tr>
        <tr><td>Tanggal</td><td>:</td><td>{{ $content['order_date_long'] }}</td></tr>
        <tr><td>Nama Pekerjaan</td><td>:</td><td>{{ $content['sub_activity'] }}</td></tr>
        <tr><td>Tahun</td><td>:</td><td>{{ $content['fiscal_year'] }}</td></tr>
    </table>
    <p>Yang bertanda tangan di bawah ini :</p>
    <table class="kv" style="margin-bottom:6pt;">
        <tr><td style="width:28%">Nama</td><td style="width:2%">:</td><td>{{ $picName }}</td></tr>
        <tr><td>Jabatan</td><td>:</td><td>{{ $picTitle }}</td></tr>
        <tr><td>Nama Satuan Pendidikan</td><td>:</td><td>{{ $schoolDisplay }}</td></tr>
        <tr><td>Alamat Satuan Pendidikan</td><td>:</td><td>{{ $schoolAddress }}</td></tr>
        <tr><td>No. Telepon</td><td>:</td><td>{{ $schoolPhone }}</td></tr>
    </table>
    <p style="text-align:justify;">Telah melakukan pemeriksaan terhadap hasil pekerjaan sesuai surat pemesanan dimaksud dengan rincian sebagai berikut :</p>
    <table class="tbl-bdr" style="margin:6pt 0;">
        <thead>
            <tr>
                <th style="width:5%">No</th><th style="width:44%">Nama Barang / Jasa</th><th style="width:10%">Jumlah</th>
                <th style="width:10%">Satuan</th><th style="width:11%">Spesifikasi</th><th style="width:10%">Kondisi</th><th style="width:10%">Ceklist</th>
            </tr>
        </thead>
        <tbody>
            @foreach($content['items'] as $it)
                <tr>
                    <td class="text-center">{{ $it['no'] }}</td>
                    <td>{{ $it['name'] }}</td>
                    <td class="text-center">{{ $it['quantity_text'] }}</td>
                    <td class="text-center">{{ $it['unit'] }}</td>
                    <td class="text-center">Sesuai</td>
                    <td class="text-center">Baik</td>
                    <td class="text-center"></td>
                </tr>
            @endforeach
        </tbody>
    </table>
    <p>Demikian Surat Hasil Pemeriksaan ini dibuat dengan sebenarnya untuk dipergunakan sebagaimana seharusnya.</p>
    @if(!empty($content['custom_notes']))<p>Catatan: {{ $content['custom_notes'] }}</p>@endif
    <table style="margin-top:8pt;">
        <tr>
            <td style="width:55%">CV. ALPHARO ARTHA JAYA<div class="sign-gap-sm"></div>{{ $directorName }}<br>{{ $directorTitle }}</td>
            <td style="width:45%">{{ $picTitle }}<div class="sign-gap-sm"></div>{{ $picName }}<br>{{ $picNip }}</td>
        </tr>
        <tr>
            <td style="padding-top:10pt;">
                PEMERIKSA BARANG<br><br>
                1. ................................. (&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;)<br><br>
                2. ................................. (&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;)<br><br>
                3. ................................. (&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;)
            </td>
            <td style="padding-top:10pt;">
                Mengetahui<br>Kepala Sekolah<div class="sign-gap-sm"></div>{{ $picName }}<br>{{ $picNip }}
            </td>
        </tr>
    </table>

{{-- 10. BERITA ACARA SERAH TERIMA — Sekolah (Hal. 12 & Hal. 13) --}}
@elseif($key === 'bast_sekolah')
    {!! $renderSchoolKop() !!}
    <div class="doc-title">BERITA ACARA SERAH TERIMA</div>
    <div class="doc-sub">NOMOR : {{ $content['number'] }}</div>
    <p>{{ $content['spelled_legal_date'] }}, sesuai dengan</p>
    <table class="kv" style="margin-bottom:6pt;">
        <tr><td style="width:28%">Nomor Surat Pemesanan</td><td style="width:2%">:</td><td>{{ $content['order_number'] }}</td></tr>
        <tr><td>Tanggal</td><td>:</td><td>{{ $content['order_date_long'] }}</td></tr>
        <tr><td>Nama Pekerjaan</td><td>:</td><td>{{ $content['sub_activity'] }}</td></tr>
        <tr><td>Tahun</td><td>:</td><td>{{ $content['fiscal_year'] }}</td></tr>
    </table>
    <p>Yang bertanda tangan di bawah ini :</p>
    <table class="kv">
        <tr><td style="width:28%">1. Nama</td><td style="width:2%">:</td><td>{{ $directorName }}</td></tr>
        <tr><td>Jabatan</td><td>:</td><td>{{ $directorTitle }}</td></tr>
        <tr><td>Nama Penyedia</td><td>:</td><td>CV. ALPHARO ARTHA JAYA</td></tr>
        <tr><td>Alamat Penyedia</td><td>:</td><td>Ruko Cibubur Indah Blok B No. 6, Jl. Lapangan Tembak, Jakarta Timur</td></tr>
    </table>
    <p style="margin:2pt 0 6pt;">Sebagai pihak yang menyerahkan, selanjutnya disebut PIHAK PERTAMA</p>
    <table class="kv">
        <tr><td style="width:28%">2. Nama</td><td style="width:2%">:</td><td>{{ $picName }}</td></tr>
        <tr><td>Jabatan</td><td>:</td><td>{{ $picTitle }}</td></tr>
        <tr><td>Nama Satuan Pendidikan</td><td>:</td><td>{{ $schoolDisplay }}</td></tr>
        <tr><td>Alamat Satuan Pendidikan</td><td>:</td><td>{{ $schoolAddress }}</td></tr>
        <tr><td>No. Telepon</td><td>:</td><td>{{ $schoolPhone }}</td></tr>
    </table>
    <p style="margin:2pt 0 6pt;">Sebagai pihak yang menerima, selanjutnya disebut PIHAK KEDUA</p>
    <p style="text-align:justify;">PIHAK PERTAMA menyerahkan hasil pekerjaan {{ $content['sub_activity'] }} kepada PIHAK KEDUA, dan PIHAK KEDUA telah menerima hasil pekerjaan tersebut dalam jumlah yang lengkap dan kondisi yang baik sesuai dengan rincian berikut :</p>
    <table class="tbl-bdr" style="margin:6pt 0;">
        <thead>
            <tr>
                <th style="width:6%">No</th><th style="width:52%">Nama Barang / Jasa</th>
                <th style="width:15%">Jumlah<br>Diserahkan</th><th style="width:15%">Jumlah<br>Diterima</th><th style="width:12%">Kondisi</th>
            </tr>
        </thead>
        <tbody>
            @foreach($content['items'] as $it)
                <tr>
                    <td class="text-center">{{ $it['no'] }}</td>
                    <td>{{ $it['name'] }}</td>
                    <td class="text-center">{{ $it['quantity_text'] }} {{ $it['unit'] }}</td>
                    <td class="text-center">{{ $it['quantity_text'] }} {{ $it['unit'] }}</td>
                    <td class="text-center">Baik</td>
                </tr>
            @endforeach
        </tbody>
    </table>
    <p style="text-align:justify;">Berita Acara Serah Terima ini berfungsi sebagai bukti serah terima hasil pekerjaan kepada PIHAK KEDUA, untuk selanjutnya dicatat pada buku penerimaan barang Satuan Pendidikan.</p>
    <p>Demikian Berita Acara Serah Terima ini dibuat dengan sebenarnya untuk dipergunakan sebagaimana seharusnya.</p>
    @if(!empty($content['custom_notes']))<p>Catatan: {{ $content['custom_notes'] }}</p>@endif
    <table style="margin-top:8pt;">
        <tr>
            <td style="width:55%">PIHAK PERTAMA<div class="sign-gap-sm"></div>{{ $directorName }}<br>{{ $directorTitle }}</td>
            <td style="width:45%">PIHAK KEDUA<div class="sign-gap-sm"></div>{{ $picName }}<br>{{ $picNip }}</td>
        </tr>
        <tr>
            <td style="padding-top:10pt;">
                PENERIMA BARANG<br><br>
                1. ................................. (&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;)<br><br>
                2. ................................. (&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;)<br><br>
                3. ................................. (&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;)
            </td>
            <td style="padding-top:10pt;">
                Mengetahui<br>Kepala Sekolah<div class="sign-gap-sm"></div>{{ $picName }}<br>{{ $picNip }}
            </td>
        </tr>
    </table>

{{-- 11. BERITA ACARA SERAH TERIMA BARANG/JASA — Alpharo (Hal. 14) --}}
@elseif($key === 'bast_company')
    <div class="doc-title" style="font-size:11.5pt; margin:0 0 1pt;">BERITA ACARA SERAH TERIMA BARANG/JASA</div>
    <div class="doc-sub" style="font-size:9.5pt; margin-bottom:4pt;">Nomor : {{ $content['number'] }}</div>
    <p style="font-size:8.9pt; margin:2pt 0;">{{ $content['spelled_legal_date'] }}, bertempat di {{ $schoolDisplay }}, kami yang bertanda tangan di bawah ini:</p>
    <p style="font-size:8.9pt; margin:3pt 0 1pt;">PIHAK PERTAMA (PENERIMA BARANG/JASA) :</p>
    <table class="kv" style="font-size:8.9pt;">
        <tr><td style="width:26%; padding:1pt 2pt;">Nama</td><td style="width:2%; padding:1pt 2pt;">:</td><td style="padding:1pt 2pt;">{{ $picName }}</td></tr>
        <tr><td style="padding:1pt 2pt;">Jabatan</td><td style="padding:1pt 2pt;">:</td><td style="padding:1pt 2pt;">{{ $picTitle }}</td></tr>
        <tr><td style="padding:1pt 2pt;">Alamat</td><td style="padding:1pt 2pt;">:</td><td style="padding:1pt 2pt;">{{ $schoolAddress }}</td></tr>
    </table>
    <p style="font-size:8.9pt; margin:1.5pt 0 4pt;">Dalam hal ini bertindak untuk dan atas nama {{ $schoolDisplay }} sebagai PIHAK PERTAMA</p>
    <p style="font-size:8.9pt; margin:2pt 0 1pt;">PIHAK KEDUA (PENYERAH BARANG/JASA) :</p>
    <table class="kv" style="font-size:8.9pt; padding-bottom:3pt; border-bottom:0.75pt solid #000;">
        <tr><td style="width:26%; padding:1pt 2pt;">Nama</td><td style="width:2%; padding:1pt 2pt;">:</td><td style="padding:1pt 2pt;">{{ $directorName }}</td></tr>
        <tr><td style="padding:1pt 2pt;">Jabatan</td><td style="padding:1pt 2pt;">:</td><td style="padding:1pt 2pt;">{{ $directorTitle }} CV. ALPHARO ARTHA JAYA</td></tr>
        <tr><td style="padding:1pt 2pt;">Alamat Perusahaan</td><td style="padding:1pt 2pt;">:</td><td style="padding:1pt 2pt;">Ruko Cibubur Indah Blok B No. 6, Jl. Lapangan Tembak, Jakarta Timur</td></tr>
        <tr><td style="padding:1pt 2pt;">NPWP</td><td style="padding:1pt 2pt;">:</td><td style="padding:1pt 2pt;">62.137.251.5-009.000</td></tr>
    </table>
    <p style="font-size:8.9pt; margin:3pt 0;">Kedua belah pihak dengan ini menyatakan bahwa:<br>PIHAK PERTAMA telah menerima hasil pekerjaan Belanja Barang dan Jasa berupa kegiatan:</p>
    <table class="kv" style="font-size:8.9pt; font-weight:bold; border-top:0.75pt solid #000; border-bottom:0.75pt solid #000; margin:2pt 0;">
        <tr><td style="width:26%; padding:1pt 2pt;">Uraian</td><td style="width:2%; padding:1pt 2pt;">:</td><td style="padding:1pt 2pt;">Keterangan</td></tr>
        <tr><td style="padding:1pt 2pt;">Nama Kegiatan</td><td style="padding:1pt 2pt;">:</td><td style="padding:1pt 2pt;">{{ $content['activity'] }}</td></tr>
        <tr><td style="padding:1pt 2pt;">Sub Kegiatan</td><td style="padding:1pt 2pt;">:</td><td style="padding:1pt 2pt;">{{ $content['sub_activity'] }}</td></tr>
        <tr><td style="padding:1pt 2pt;">Tahun Anggaran</td><td style="padding:1pt 2pt;">:</td><td style="padding:1pt 2pt;">{{ $content['fiscal_year'] }}</td></tr>
        <tr><td style="padding:1pt 2pt;">Sumber Dana</td><td style="padding:1pt 2pt;">:</td><td style="padding:1pt 2pt;">{{ $content['expanded_funding_source'] }}</td></tr>
        <tr><td style="padding:1pt 2pt;">Lokasi Kegiatan</td><td style="padding:1pt 2pt;">:</td><td style="padding:1pt 2pt;">{{ $schoolDisplay }}</td></tr>
    </table>
    <p style="font-size:8.9pt; margin:3pt 0; text-align:justify;">yang diserahkan oleh CV. ALPHARO ARTHA JAYA kepada {{ $schoolDisplay }}, sebagaimana daftar barang/jasa terlampir.</p>
    <p style="font-size:8.9pt; margin:2pt 0; text-align:justify;">{{ $content['narasi_bast_company'] }}</p>
    @if(!empty($content['custom_notes']))<p style="font-size:8.6pt; margin:2pt 0;">Catatan: {{ $content['custom_notes'] }}</p>@endif
    <table style="font-size:8.9pt; margin-top:3pt;">
        <tr>
            <td style="width:58%">
                PIHAK PERTAMA<br>TIM PENERIMA<br>
                1. {{ $picName }} : ....................<br>
                2. .......................... : ....................<br>
                3. .......................... : ....................
            </td>
            <td style="width:42%">
                PIHAK KEDUA<br>CV. ALPHARO ARTHA JAYA<div style="height:8.5mm;"></div>{{ $directorName }}<br>{{ $directorTitle }}
            </td>
        </tr>
    </table>
    <div style="text-align:center; font-size:8.9pt; margin-top:2pt;">
        Mengetahui,<br>Kepala {{ $schoolDisplay }}<div style="height:8.5mm;"></div>{{ $picName }}<br>{{ $picNip }}
    </div>

{{-- 12. SURAT JALAN — Alpharo (Hal. 15) --}}
@elseif($key === 'surat_jalan')
    <div class="doc-title" style="font-size:14pt;">SURAT JALAN</div>
    <div class="doc-sub">Nomor : {{ $content['number'] }}</div>
    <table style="margin-bottom:8pt;">
        <tr><td style="width:56%"></td><td style="width:44%">{{ $cityDate }}<br>Kepala {{ $schoolDisplay }}<br>{{ $schoolAddress }}</td></tr>
    </table>
    <p>Dengan Hormat,<br>Bersama surat ini kami kirimkan barang sesuai dengan Surat Pesanan dari {{ $schoolDisplay }} dalam rangka kegiatan:</p>
    <p><span class="bold">{{ $content['activity_with_sub'] }}</span> Tahun Anggaran {{ $content['fiscal_year'] }}.</p>
    <p>Adapun rincian barang yang dikirim adalah sebagai berikut :</p>
    <table class="tbl-bdr" style="margin:6pt 0 10pt;">
        <thead class="gold-head">
            <tr><th style="width:6%">No</th><th style="width:56%">Nama Barang dan Spesifikasi</th><th colspan="2" style="width:22%">Volume</th><th style="width:16%">Keterangan</th></tr>
        </thead>
        <tbody>
            <tr><td colspan="5" class="bold">{{ $subUpper }}</td></tr>
            @foreach($content['items'] as $it)
                <tr>
                    <td class="text-center">{{ $it['no'] }}</td>
                    <td>{{ $it['name'] }}@if($it['specs'] !== '')<br>{{ $it['specs'] }}@endif</td>
                    <td class="text-center" style="width:11%">{{ $it['quantity_text'] }}</td>
                    <td class="text-center" style="width:11%">{{ $it['unit'] }}</td>
                    <td class="text-center">√</td>
                </tr>
            @endforeach
        </tbody>
    </table>
    <p style="text-align:justify;">Barang-barang tersebut telah diperiksa dalam kondisi baik dan lengkap sebelum dikirim. Demikian surat jalan ini kami buat untuk digunakan sebagaimana mestinya.</p>
    @if(!empty($content['custom_notes']))<p>Catatan: {{ $content['custom_notes'] }}</p>@endif
    <table style="margin-top:10pt;">
        <tr>
            <td style="width:56%">Penerima Barang/Jasa<br>{{ $schoolDisplay }}<div class="sign-gap"></div>{{ $content['pic_name'] ?: '..................................' }}</td>
            <td style="width:44%">Pengirim Barang/Jasa<br>CV. ALPHARO ARTHA JAYA<div class="sign-gap"></div>{{ $driverLine }}<br>Driver</td>
        </tr>
    </table>

{{-- 13. FAKTUR — Alpharo (Hal. 16) --}}
@elseif($key === 'faktur')
    <table style="margin-bottom:6pt;">
        <tr>
            <td style="width:56%"></td>
            <td style="width:44%">
                <div>{{ $cityDate }}</div>
                <div style="margin-top:8pt;">Kepada Yth.<br>Kepala {{ $schoolDisplay }}<br>{{ $schoolAddress }}</div>
            </td>
        </tr>
    </table>
    <div style="font-family:'Times New Roman', Times, serif; font-size:22pt; font-weight:bold; letter-spacing:0.6pt; margin:4pt 0 1pt;">FAKTUR</div>
    <div style="font-size:10.5pt; margin-bottom:6pt;">No. {{ $content['number'] }}</div>
    <table class="tbl-bdr">
        <thead class="gold-head">
            <tr>
                <th style="width:6%">No.</th><th style="width:24%">Komponen</th><th style="width:10%">Volume</th><th style="width:9.5%">Satuan</th>
                <th style="width:12%">Harga</th><th style="width:12.5%">Netto</th><th style="width:12.5%">PPN {{ $vatRateText }}%</th><th style="width:13.5%">Bruto</th>
            </tr>
        </thead>
        <tbody>
            <tr><td colspan="8" class="bold">{{ $subUpper }}</td></tr>
            @foreach($content['items'] as $it)
                <tr>
                    <td class="text-center">{{ $it['no'] }}</td>
                    <td>{{ $it['name'] }}@if($it['specs'] !== '')<br>{{ $it['specs'] }}@endif</td>
                    <td class="text-center">{{ $it['quantity_text'] }}</td>
                    <td class="text-center">{{ $it['unit'] }}</td>
                    <td class="text-right">{{ $money($it['price']) }}</td>
                    <td class="text-right">{{ $money($it['display_total']) }}</td>
                    <td class="text-right">{{ $money($it['vat']) }}</td>
                    <td class="text-right">{{ $money($it['gross']) }}</td>
                </tr>
            @endforeach
            <tr>
                <td colspan="5" class="text-center bold">JUMLAH</td>
                <td class="text-right bold">{{ $money($content['subtotal']) }}</td>
                <td class="text-right bold">{{ $money($content['vat']) }}</td>
                <td class="text-right bold">{{ $money($content['gross']) }}</td>
            </tr>
        </tbody>
    </table>
    <p class="italic" style="margin:8pt 0 12pt;">Terbilang : {{ $content['terbilang'] }}</p>
    @if(!empty($content['custom_notes']))<p>Catatan: {{ $content['custom_notes'] }}</p>@endif
    <table>
        <tr>
            <td style="width:60%">
                <div>Pembayaran dapat dilakukan melalui rekening:</div>
                <table class="kv" style="margin-top:3pt;">
                    <tr><td style="width:36%">Bank</td><td style="width:4%">:</td><td>DKI JAKARTA</td></tr>
                    <tr><td>Nomor Rekening</td><td>:</td><td>52323628813</td></tr>
                    <tr><td>Atas Nama</td><td>:</td><td>CV ALPHARO ARTHA JAYA</td></tr>
                </table>
            </td>
            <td style="width:40%">
                CV. ALPHARO ARTHA JAYA<div class="sign-gap"></div>{{ $directorName }}<br>{{ $directorTitle }}
            </td>
        </tr>
    </table>

{{-- 15. LAMPIRAN DOKUMENTASI PEKERJAAN — Alpharo (Hal. 18) --}}
@elseif($key === 'bukti_foto')
    <table class="kv" style="font-size:10.5pt; margin-bottom:10pt;">
        <tr class="bold"><td style="width:20%">Lampiran</td><td style="width:3%">:</td><td>Dokumentasi Pekerjaan</td></tr>
        <tr><td>Lokasi</td><td>:</td><td>{{ $lokDoc }}</td></tr>
        <tr><td>Pekerjaan</td><td>:</td><td>{{ $content['sub_activity'] }}</td></tr>
        <tr><td>Dokumentasi</td><td>:</td><td></td></tr>
    </table>
    @foreach($content['blocks'] as $block)
        @if(($block['type'] ?? '') === 'image')
            <div class="photo-box">
                <img src="data:{{ $block['mime'] }};base64,{{ $block['data'] }}" alt="Dokumentasi pekerjaan">
            </div>
        @elseif(($block['type'] ?? '') === 'paragraph' && !empty($block['text']))
            <p>{{ $block['text'] }}</p>
        @endif
    @endforeach
    @if(!empty($content['custom_notes']))<p>Catatan: {{ $content['custom_notes'] }}</p>@endif
@endif

@if(!$isSchool && !$isCover && !empty($alpharoAssets['background']))
<div class="alpharo-footer-bar">
    <div class="alpharo-footer-row">
        @if(!empty($alpharoAssets['icons'][0]))<img class="alpharo-footer-icon" src="{{ $alpharoAssets['icons'][0] }}" alt="">@endif
        0821 9455 5127
    </div>
    <div class="alpharo-footer-row">
        @if(!empty($alpharoAssets['icons'][1]))<img class="alpharo-footer-icon" src="{{ $alpharoAssets['icons'][1] }}" alt="">@endif
        alpharoarthajaya@gmail.com
    </div>
    <div class="alpharo-footer-row">
        @if(!empty($alpharoAssets['icons'][2]))<img class="alpharo-footer-icon" src="{{ $alpharoAssets['icons'][2] }}" alt="">@endif
        RUKO CIBUBUR INDAH BLOK B NO.6 JL LAPANGAN TEMBAK RT 002 RW 011, Cibubur, Ciracas, Jakarta Timur, DKI JAKARTA, 13720
    </div>
    <div class="alpharo-footer-nib">NIB : 1712220003498, NPWP : 62.137.251.5-009.000, AHU-0076815-AH.01.14 Tahun 2022</div>
</div>
@endif

</body>
</html>
