<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <style>
        @page { size: A4 portrait; margin: 12mm 15mm 25mm 15mm; }
        body { font-family: Helvetica, DejaVu Sans, sans-serif; font-size: 11.5pt; line-height: 1.45; color: #000; margin: 0; }
        .page-background { position: fixed; left: -15mm; top: -12mm; width: 210mm; height: 297mm; z-index: -1; }
        .header-bar { width: 100%; border-collapse: collapse; margin: 0 0 11mm 6mm; }
        .header-bar td { vertical-align: middle; padding: 0; }
        .header-logo { width: 14mm; padding-right: 3mm; }
        .header-logo img { width: 13mm; height: 13mm; display: block; }
        .company-name { font-size: 14pt; font-weight: bold; color: #0b70c9; letter-spacing: 0.4pt; line-height: 1.15; }
        .company-sub { font-size: 7.5pt; font-weight: bold; color: #e5a50a; letter-spacing: 0.5pt; margin-top: 1pt; }
        .title { text-align: center; font-size: 17pt; font-weight: bold; letter-spacing: 0.5pt; margin: 0 0 2pt; }
        .doc-number { text-align: center; font-size: 11.5pt; font-weight: normal; margin: 0 0 11mm; }
        table.info { width: 100%; border-collapse: collapse; margin-bottom: 13mm; }
        table.info td { padding: 4.5pt 3pt; vertical-align: top; font-size: 11.5pt; }
        table.info td.label { width: 27%; font-weight: normal; }
        table.info td.colon { width: 3%; text-align: center; }
        table.info td.value { width: 70%; font-style: italic; font-weight: normal; }
        table.closing { width: 100%; border-collapse: collapse; margin-top: 6mm; }
        table.closing td { vertical-align: top; }
        table.closing td.amount-cell { width: 53%; padding-top: 3mm; padding-left: 10mm; }
        table.closing td.sign-cell { width: 47%; padding-left: 14mm; text-align: left; font-size: 11.5pt; }
        .amount-svg { width: 62mm; height: 13.5mm; display: block; }
        .sign-date { margin: 0 0 2pt; }
        .sign-regards { margin: 0 0 22mm; }
        .sign-name { font-weight: normal; margin: 0; }
        .sign-role { margin: 1pt 0 0; }
        .footer-bar { position: fixed; left: 16mm; right: 15mm; bottom: -16mm; font-size: 8.5pt; color: #0878BD; text-align: left; line-height: 1.38; }
        .footer-row { margin-bottom: 1.5pt; }
        .footer-icon { width: 9pt; height: 9pt; vertical-align: middle; margin-right: 4pt; }
        .footer-nib { padding-left: 13pt; font-weight: bold; }
    </style>
</head>
<body>
@if(!empty($assets['background']))
    <img class="page-background" src="{{ $assets['background'] }}" alt="">
@endif

<table class="header-bar">
    <tr>
        @if(!empty($assets['logo']))
            <td class="header-logo"><img src="{{ $assets['logo'] }}" alt="Logo"></td>
        @endif
        <td>
            <div class="company-name">CV. ALPHARO ARTHA JAYA</div>
            <div class="company-sub">GENERAL CONTRACTOR &amp; SUPPLIER</div>
        </td>
    </tr>
</table>

<div class="title">{{ $title ?? 'KUITANSI' }}</div>
<div class="doc-number">Nomor : {{ $receiptNumber }}</div>

<table class="info">
    <tr>
        <td class="label">Sudah Terima dari</td>
        <td class="colon">:</td>
        <td class="value">{{ $clientName }}</td>
    </tr>
    <tr>
        <td class="label">Banyaknya Uang</td>
        <td class="colon">:</td>
        <td class="value">{{ $amountWords }}</td>
    </tr>
    <tr>
        <td class="label">Pembayaran</td>
        <td class="colon">:</td>
        <td class="value">{{ $paymentDescription }}</td>
    </tr>
</table>

@if(!empty($extraNotes))
<p style="font-size: 10.5pt; margin: 0 0 4mm;">Catatan: {{ $extraNotes }}</p>
@endif

<table class="closing">
    <tr>
        <td class="amount-cell">
            <img class="amount-svg" src="{{ $amountBoxSvg }}" alt="{{ $amountFormatted }}">
        </td>
        <td class="sign-cell">
            <p class="sign-date">{{ $city ?? 'Jakarta' }}, {{ $printedDate }}</p>
            <p class="sign-regards">Hormat Kami,</p>
            <p class="sign-name">{{ $directorName ?? 'Franklin Janwar' }}</p>
            <p class="sign-role">{{ $directorTitle ?? 'Direktur' }}</p>
        </td>
    </tr>
</table>

<div class="footer-bar">
    <div class="footer-row">
        @if(!empty($assets['icons'][0]))<img class="footer-icon" src="{{ $assets['icons'][0] }}" alt="">@endif
        0821 9455 5127
    </div>
    <div class="footer-row">
        @if(!empty($assets['icons'][1]))<img class="footer-icon" src="{{ $assets['icons'][1] }}" alt="">@endif
        alpharoarthajaya@gmail.com
    </div>
    <div class="footer-row">
        @if(!empty($assets['icons'][2]))<img class="footer-icon" src="{{ $assets['icons'][2] }}" alt="">@endif
        RUKO CIBUBUR INDAH BLOK B NO.6 JL LAPANGAN TEMBAK RT 002 RW 011, Cibubur, Ciracas, Jakarta Timur, DKI JAKARTA, 13720
    </div>
    <div class="footer-nib">NIB : 1712220003498, NPWP : 62.137.251.5-009.000, AHU-0076815-AH.01.14 Tahun 2022</div>
</div>
</body>
</html>
