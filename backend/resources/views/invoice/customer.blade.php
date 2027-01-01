@php
    $money = static function ($value) {
        if (!is_numeric($value)) {
            return 'Belum tersedia';
        }
        $amount = round((float) $value, 2);
        return 'Rp '.number_format($amount, floor($amount) == $amount ? 0 : 2, ',', '.');
    };
    $date = static fn ($value) => $value
        ? \Illuminate\Support\Carbon::parse($value)->locale('id')->isoFormat('D MMMM YYYY')
        : 'Belum tersedia';
    $dateTime = static fn ($value) => $value
        ? \Illuminate\Support\Carbon::parse($value)->timezone(config('app.business_timezone', 'Asia/Jakarta'))->locale('id')->isoFormat('D MMMM YYYY, HH:mm').' WIB'
        : 'Belum tersedia';
    $instruction = $invoice['paymentInstruction'] ?? null;
    $isPaid = (bool) ($invoice['isPaid'] ?? (($invoice['status'] ?? '') === 'Lunas'));
    $manual = ($invoice['paymentSource'] ?? null) === 'manual_demo' || (! $isPaid && $manualDemoEnabled);
    $reviewPending = $manual && ($proof['status'] ?? null) === 'pending';
    $methods = $invoice['paymentMethods'] ?? [];
    $bankLabels = ['bca' => 'BCA Virtual Account', 'bni' => 'BNI Virtual Account', 'bri' => 'BRI Virtual Account', 'permata' => 'Permata Virtual Account'];
    $hasActiveInstruction = $instruction && $instruction['status'] === 'pending'
        && (!empty($instruction['vaNumber']) || !empty($instruction['qrisUrl']) || !empty($instruction['qrisString']));
@endphp
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="referrer" content="no-referrer">
    <meta name="robots" content="noindex, nofollow">
    <title>Invoice {{ $invoice['invoiceNumber'] }} | CV Alpharo Artha Jaya</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; background: #f8f9fb; color: #1c2130; font: 1rem/1.55 Inter, "Plus Jakarta Sans", system-ui, -apple-system, sans-serif; }
        main { max-width: 50rem; margin: clamp(1rem, 4vw, 3rem) auto; padding: 0 1rem; overflow-wrap: anywhere; }
        article { background: #fff; border: 1px solid #e5e7ed; border-top: 3px solid #2563eb; border-radius: 12px; box-shadow: 0 1px 3px rgba(28, 33, 48, .04); overflow: hidden; }
        .doc-header { padding: clamp(1.25rem, 3vw, 1.75rem) clamp(1rem, 4vw, 2rem); background: #ffffff; border-bottom: 1px solid #e5e7ed; display: flex; flex-wrap: wrap; align-items: flex-start; justify-content: space-between; gap: 1rem; }
        .doc-body { padding: clamp(1rem, 4vw, 2rem); }
        section { padding-bottom: 1.5rem; }
        section + section { border-top: 1px solid #e2e8f0; padding-top: 1.5rem; }
        section:last-child { padding-bottom: 0; }
        h1, h2, h3, p, dl, dd, ol { margin: 0; }
        h1 { margin-top: .35rem; font-size: 1.5rem; letter-spacing: -.015em; }
        h2 { font-size: 1.05rem; margin-bottom: .85rem; color: #0f172a; }
        h3 { font-size: .975rem; margin-bottom: .35rem; color: #0f172a; }
        .brand { color: #1d4ed8; font-weight: 700; font-size: .9rem; letter-spacing: .01em; }
        .brand-sub { color: #64748b; font-size: .8rem; margin-top: .15rem; }
        .number { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; }
        .inv-tag { display: inline-block; margin-top: .4rem; padding: .2rem .55rem; background: #fff; color: #1e293b; border: 1px solid #e2e8f0; border-radius: .4rem; font-size: .85rem; font-weight: 600; }
        .stepper { list-style: none; display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: .75rem; margin-bottom: 1.5rem; padding: 0 0 1rem; background: transparent; border: 0; border-bottom: 1px solid #e2e8f0; border-radius: 0; }
        .step { display: flex; align-items: center; gap: .5rem; font-size: .8rem; color: #64748b; }
        .step-num { width: 1.5rem; height: 1.5rem; border-radius: 999px; display: inline-flex; align-items: center; justify-content: center; font-weight: 700; font-size: .75rem; flex-shrink: 0; background: #e2e8f0; color: #475569; }
        .step.is-done { color: #15803d; font-weight: 600; }
        .step.is-done .step-num { background: #16a34a; color: #fff; }
        .step.is-active { color: #1d4ed8; font-weight: 700; }
        .step.is-active .step-num { background: #fff; color: #2563eb; box-shadow: inset 0 0 0 2px #2563eb; }
        dl { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: .85rem 1.25rem; }
        dt, .quantity { color: #64748b; font-size: .825rem; }
        dd { font-weight: 600; color: #0f172a; }
        table { width: 100%; border-collapse: collapse; }
        th, td { vertical-align: top; text-align: left; padding: .6rem .35rem; }
        th { border-bottom: 1px solid #cbd5e1; color: #475569; font-size: .825rem; font-weight: 600; }
        tbody tr + tr { border-top: 1px solid #e2e8f0; }
        th:last-child, td:last-child { text-align: right; }
        .quantity { display: block; margin-top: .15rem; }
        .totals { margin: .5rem 0 1rem; border-radius: 0; background: transparent; border: 0; border-bottom: 1px solid #e2e8f0; padding: 0 0 1rem; }
        .amount { font-variant-numeric: tabular-nums; }
        .instruction { margin-top: .65rem; color: #475569; font-size: .925rem; }
        .alert { margin-bottom: 1.25rem; padding: .85rem 1rem; border-radius: .5rem; font-size: .9rem; }
        .alert-ok { background: #f8fafc; border: 1px solid #e2e8f0; border-left: 3px solid #16a34a; color: #1e293b; }
        .alert-err { background: #fef2f2; border: 1px solid #fecaca; color: #991b1b; }
        .badge { display: inline-block; padding: .22rem .6rem; border-radius: 6px; font-size: .78rem; font-weight: 600; border: 1px solid #e2e8f0; background: #ffffff; }
        .badge-paid { background: #ffffff; border-color: #e2e8f0; color: #15803d; }
        .badge-pending { background: #ffffff; border-color: #e2e8f0; color: #b45309; }
        .badge-expired { background: #ffffff; border-color: #e2e8f0; color: #be123c; }
        .paid-card { margin-top: 1rem; padding: 1rem 0 0; border-radius: 0; background: transparent; border: 0; border-top: 1px solid #e2e8f0; color: #1c2130; }
        .paid-card strong { font-size: 1.02rem; }
        .paid-meta { margin-top: .65rem; display: grid; gap: .3rem; font-size: .88rem; }
        .paid-next { margin-top: .75rem; padding-top: .75rem; border-top: 1px solid #f1f5f9; font-size: .85rem; color: #475569; }
        .pay-card { margin-top: 1rem; padding: 1rem 0 0; border: 0; border-top: 1px solid #e2e8f0; background: transparent; border-radius: 0; }
        .va-box { margin: .9rem 0; padding: .85rem 1rem; background: #f8fafc; border: 1.5px dashed #cbd5e1; border-radius: .5rem; display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: .75rem; }
        .va-number { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: 1.35rem; font-weight: 700; letter-spacing: .04em; color: #0f172a; margin-top: .15rem; }
        .qris-wrap { margin: .9rem 0; text-align: center; background: transparent; padding: .75rem 0; border-radius: 0; border: 0; }
        .qris-wrap img { max-width: 240px; width: 100%; height: auto; border-radius: .35rem; }
        .how-to { margin: .85rem 0 0; padding-left: 1.2rem; color: #334155; font-size: .85rem; display: grid; gap: .3rem; }
        .verify-box { margin-top: 1rem; padding-top: 1rem; border-top: 1px solid #e2e8f0; display: flex; flex-direction: column; gap: .5rem; align-items: flex-start; }
        .pay-forms { margin-top: 1rem; display: grid; gap: 0; }
        .pay-option { padding: .85rem 0; border: 0; border-top: 1px solid #f1f5f9; border-radius: 0; background: transparent; }
        .pay-option p { margin-top: .25rem; font-size: .825rem; color: #64748b; }
        .switcher { margin-top: 1rem; border: 0; border-top: 1px solid #e2e8f0; border-radius: 0; background: transparent; padding: .85rem 0 0; }
        .switcher summary { cursor: pointer; font-size: .85rem; font-weight: 600; color: #334155; }
        .row { display: flex; flex-wrap: wrap; gap: .55rem; align-items: center; margin-top: .65rem; }
        select { padding: .55rem .75rem; border: 1px solid #ced1db; border-radius: 8px; font: inherit; font-size: .9rem; background: #fff; color: #1c2130; }
        :where(button, a.btn-secondary, label.btn-secondary) { cursor: pointer; font: inherit; font-size: .9rem; font-weight: 600; line-height: 1.25; padding: .6rem 1.05rem; border-radius: 8px; border: 1px solid transparent; display: inline-flex; align-items: center; justify-content: center; gap: .45rem; text-decoration: none; transition: background-color .15s ease, border-color .15s ease, color .15s ease, box-shadow .15s ease; }
        :is(button, a, input, select, summary):focus-visible { outline: 2px solid #2563eb; outline-offset: 2px; }
        .proof-form { display: grid; justify-items: start; gap: .65rem; margin-top: 1rem; width: 100%; }
        #qr-url { width: 100%; min-width: 0; padding: .6rem; border: 1px solid #ced1db; border-radius: 8px; background: #fff; font: inherit; font-size: .875rem; }
        .proof-form p { margin: 0; }
        .sr-only { position: absolute; width: 1px; height: 1px; padding: 0; margin: -1px; overflow: hidden; clip: rect(0, 0, 0, 0); white-space: nowrap; border: 0; }
        .proof-slot { width: 100%; padding: 1rem; border: 1.5px dashed #cbd5e1; border-radius: .6rem; background: #f8fafc; display: grid; justify-items: center; gap: .75rem; text-align: center; }
        .proof-preview-wrap { width: 100%; display: grid; justify-items: center; gap: .5rem; }
        .proof-preview-wrap[hidden] { display: none !important; }
        .proof-saved { margin-top: .85rem; padding-top: .85rem; border-top: 1px solid #f1f5f9; display: grid; gap: .5rem; justify-items: start; }
        .proof-saved-label { font-size: .825rem; font-weight: 600; color: #334155; }
        .proof-img { display: block; max-width: 100%; max-height: 18rem; width: auto; height: auto; object-fit: contain; border-radius: .5rem; border: 1px solid #e2e8f0; background: #ffffff; padding: .25rem; }
        label.btn-secondary { font-size: .875rem; padding: .55rem 1rem; }
        .review-pending { background: transparent; }
        .review-pending a.btn-secondary { margin-top: 1rem; }
        button:disabled { opacity: .6; cursor: not-allowed; }
        .btn-primary { background: #2563eb; border-color: #2563eb; color: #fff; box-shadow: 0 1px 2px rgba(30, 58, 138, .12); }
        .btn-primary:hover:not(:disabled) { background: #1d4ed8; border-color: #1d4ed8; }
        .btn-pdf { background: #dc2626; border-color: #dc2626; color: #fff; box-shadow: 0 1px 2px rgba(127, 29, 29, .12); }
        .btn-pdf:hover:not(:disabled) { background: #b91c1c; border-color: #b91c1c; }
        .btn-secondary { background: #fff; color: #1e293b; border-color: #94a3b8; box-shadow: 0 1px 2px rgba(15, 23, 42, .06); }
        .btn-secondary:hover:not(:disabled) { background: #f8fafc; border-color: #64748b; color: #0f172a; }
        .btn-secondary:active:not(:disabled) { background: #f1f5f9; }
        .muted { font-size: .825rem; color: #64748b; }
        @media (max-width: 38rem) {
            .stepper { grid-template-columns: 1fr; }
            dl { grid-template-columns: 1fr; }
            :where(button, a.btn-secondary, label.btn-secondary), select, .switcher summary { min-height: 44px; }
            .row > *, .proof-form input, .va-box > * { max-width: 100%; }
        }
        @media (prefers-reduced-motion: reduce) {
            :where(button, a.btn-secondary, label.btn-secondary) { transition: none; }
        }
        @media print {
            body { background: white; }
            main { max-width: none; margin: 0; padding: 0; }
            article { border: 0; box-shadow: none; }
            .no-print { display: none !important; }
        }
    </style>
</head>
<body>
<main>
    <article aria-labelledby="invoice-title">
        <header class="doc-header">
            <div>
                <p class="brand">CV Alpharo Artha Jaya</p>
                <p class="brand-sub">{{ $manual ? 'Pembayaran invoice & konfirmasi bukti transfer' : 'Pembayaran invoice melalui Midtrans' }}</p>
                <h1 id="invoice-title">Invoice Tagihan</h1>
                <p class="number inv-tag">{{ $invoice['invoiceNumber'] }}</p>
            </div>
            <button type="button" class="btn-pdf no-print" onclick="window.print()">Cetak Invoice (PDF)</button>
        </header>

        <div class="doc-body">
            <!-- STEPPER PROSES PEMBAYARAN SESUAI BPMN -->
            <ol class="stepper no-print" aria-label="Tahapan pembayaran invoice">
                <li class="step is-done">
                    <span class="step-num" aria-hidden="true">&#10003;</span>
                    <span>1. Invoice Diterima</span>
                </li>
                <li class="step {{ $isPaid || $reviewPending ? 'is-done' : 'is-active' }}" @if (!$isPaid && !$reviewPending) aria-current="step" @endif>
                    <span class="step-num" aria-hidden="true">{{ $isPaid || $reviewPending ? '✓' : '2' }}</span>
                    <span>2. {{ $manual ? 'Simulasi & bukti pembayaran' : 'Bayar via VA / QRIS' }}</span>
                </li>
                <li class="step {{ $isPaid ? 'is-done' : ($reviewPending ? 'is-active' : '') }}" @if ($isPaid || $reviewPending) aria-current="step" @endif>
                    <span class="step-num" aria-hidden="true">{{ $isPaid ? '✓' : '3' }}</span>
                    <span>3. {{ $manual && ! $isPaid ? 'Pemeriksaan Finance' : 'Lunas' }}</span>
                </li>
            </ol>

            @if (!empty($notice))
                <div class="alert alert-ok" role="status">{{ $notice }}</div>
            @endif
            @if (!empty($errorNotice))
                <div class="alert alert-err" role="alert">{{ $errorNotice }}</div>
            @endif

            <section aria-labelledby="bill-details">
                <h2 id="bill-details">Detail tagihan</h2>
                <dl>
                    <div><dt>Ditagihkan kepada</dt><dd>{{ $invoice['clientName'] ?: 'Belum tersedia' }}</dd></div>
                    <div><dt>Nomor pesanan</dt><dd class="number">{{ $invoice['orderNumber'] }}</dd></div>
                    <div><dt>Tanggal invoice</dt><dd>{{ $date($invoice['invoiceDate']) }}</dd></div>
                    <div><dt>Jatuh tempo</dt><dd>{{ $date($invoice['dueDate']) }}</dd></div>
                </dl>
            </section>

            @if (count($invoice['items']))
                <section aria-labelledby="item-details">
                    <h2 id="item-details">Rincian barang</h2>
                    <table aria-labelledby="item-details">
                        <thead><tr><th scope="col">Barang</th><th scope="col">Subtotal</th></tr></thead>
                        <tbody>
                        @foreach ($invoice['items'] as $item)
                            <tr>
                                <td>{{ $item['name'] ?: 'Nama barang belum tersedia' }}
                                    <span class="quantity">
                                        @if ($item['qty'] !== null && $item['price'] !== null)
                                            {{ $item['qty'] }} {{ $item['unit'] }} &times; {{ $money($item['price']) }}
                                        @else
                                            Jumlah {{ $item['qty'] ?? '—' }} {{ $item['unit'] }} &middot; Harga satuan {{ $money($item['price']) }}
                                        @endif
                                    </span>
                                </td>
                                <td class="amount">{{ $money($item['total']) }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </section>
            @endif

            <section aria-labelledby="payment-details">
                <h2 id="payment-details">Pembayaran</h2>
                <dl class="totals">
                    <div><dt>Total tagihan</dt><dd class="amount">{{ $money($invoice['totalAmount']) }}</dd></div>
                    <div><dt>Sisa tagihan</dt><dd class="amount">{{ $money($invoice['remainingAmount']) }}</dd></div>
                </dl>
                <dl>
                    <div>
                        <dt>Status pembayaran</dt>
                        <dd>
                            <span class="badge {{ $isPaid ? 'badge-paid' : 'badge-pending' }}">
                                {{ $invoice['status'] ?: 'Belum Dibayar' }}
                            </span>
                        </dd>
                    </div>
                    @if (! $isPaid && count($methods))
                        <div><dt>Metode pembayaran</dt><dd>{{ implode(' / ', $methods) }}</dd></div>
                    @endif
                </dl>

                @if ($isPaid)
                    <div class="paid-card" role="status">
                        <strong>Tagihan telah LUNAS.</strong>
                        <div class="paid-meta">
                            @if (!empty($invoice['paidAt']))
                                <div>{{ $manual ? 'Dicatat Finance pada' : 'Diverifikasi otomatis pada' }} {{ $dateTime($invoice['paidAt']) }}</div>
                            @endif
                            @if (!empty($invoice['paidMethod']))
                                <div>Metode: {{ $invoice['paidMethod'] }}@if(! $manual && !empty($invoice['paidChannel'])) ({{ $invoice['paidChannel'] }})@endif</div>
                            @endif
                            @if (! $manual && !empty($invoice['paidReference']))
                                <div class="number">Referensi Midtrans: {{ $invoice['paidReference'] }}</div>
                            @endif
                        </div>
                        <p class="paid-next">
                            {{ $manual ? 'Finance telah mencatat pelunasan demo.' : 'Pembayaran Anda telah tercatat resmi.' }} Administrasi dapat menyiapkan SPJ pra-kirim untuk pesanan ini.
                        </p>
                        @if ($manual && !empty($proof['id']))
                            <div class="proof-saved">
                                <p class="proof-saved-label">Bukti pembayaran yang diunggah</p>
                                <img src="{{ route('invoice.customer.proof-file', ['token' => $token, 'v' => $proof['id']]) }}" alt="Bukti pembayaran yang diunggah" class="proof-img" loading="lazy">
                            </div>
                        @endif
                    </div>
                @elseif ($reviewPending)
                    <div class="pay-card review-pending" role="status">
                        <h3>Menunggu pemeriksaan Finance</h3>
                        <p>Bukti dikirim pada {{ $dateTime($proof['submittedAt']) }}. Status invoice akan diperbarui setelah pemeriksaan.</p>
                        @if (!empty($proof['id']))
                            <div class="proof-saved">
                                <p class="proof-saved-label">Bukti pembayaran yang diunggah</p>
                                <img src="{{ route('invoice.customer.proof-file', ['token' => $token, 'v' => $proof['id']]) }}" alt="Bukti pembayaran yang diunggah" class="proof-img">
                            </div>
                        @endif
                        <a class="btn-secondary no-print" href="{{ route('invoice.customer.access', ['token' => $token]) }}">
                            <svg aria-hidden="true" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12a9 9 0 0 0-9-9 9.75 9.75 0 0 0-6.74 2.74L3 8"/><path d="M3 3v5h5"/><path d="M3 12a9 9 0 0 0 9 9 9.75 9.75 0 0 0 6.74-2.74L21 16"/><path d="M16 16h5v5"/></svg>
                            Muat ulang status
                        </a>
                    </div>
                @else
                    @if ($manual)
                        @if (($proof['status'] ?? null) === 'rejected')
                            <div class="alert alert-err" role="status"><strong>Bukti perlu diperbaiki.</strong> {{ $proof['reason'] }}</div>
                        @endif
                        <p class="instruction">Selesaikan simulasi di Midtrans Sandbox, lalu kirim tangkapan layar hasilnya untuk diperiksa Finance. Gunakan simulator untuk seluruh pembayaran demo.</p>
                    @endif
                    @if (!$instruction)
                        <p class="instruction">Instruksi pembayaran belum tersedia.</p>
                        @if ($midtransConfigured && (float) $invoice['totalAmount'] > 0 && count($methods))
                            <p class="muted" style="margin-top:.35rem;">Pilih salah satu kanal pembayaran Midtrans di bawah ini untuk mendapatkan nomor Virtual Account atau kode QRIS sesuai nominal tagihan Anda.</p>
                        @endif
                    @else
                        <div class="pay-card">
                            <div style="display:flex; flex-wrap:wrap; justify-content:space-between; align-items:center; gap:.5rem;">
                                <h3>Instruksi Pembayaran Midtrans</h3>
                                <span class="badge {{ $instruction['status'] === 'pending' ? 'badge-pending' : 'badge-expired' }}">
                                    {{ $instruction['statusLabel'] }}
                                </span>
                            </div>

                            <dl style="margin-top:.75rem;">
                                <div><dt>Metode</dt><dd>{{ $instruction['paymentMethod'] }}@if (!empty($instruction['vaBank'])) · {{ $instruction['vaBank'] }}@endif</dd></div>
                                <div><dt>Nominal bayar pas</dt><dd class="amount">{{ $money($instruction['amount']) }}</dd></div>
                                <div><dt>Referensi transaksi</dt><dd class="number">{{ $instruction['providerOrderId'] }}</dd></div>
                                <div><dt>Batas waktu bayar</dt><dd>{{ $dateTime($instruction['expiresAt']) }}</dd></div>
                            </dl>

                            @if ($instruction['status'] === 'pending' && $instruction['paymentMethod'] === 'Virtual Account' && !empty($instruction['vaNumber']))
                                <div class="va-box">
                                    <div>
                                        <div class="muted">Nomor Virtual Account ({{ $instruction['vaBank'] }})</div>
                                        <div id="va-number-val" class="va-number">{{ $instruction['vaNumber'] }}</div>
                                    </div>
                                    <button type="button" class="btn-secondary no-print" onclick="copyInstruction('va-number-val')">
                                        Salin Nomor VA
                                    </button>
                                </div>
                                <ol class="how-to no-print">
                                    <li>Salin nomor Virtual Account di atas.</li>
                                    @if ($manual)
                                        <li>Masukkan nomor VA di simulator {{ $instruction['vaBank'] }} dan cocokkan nominal {{ $money($instruction['amount']) }}.</li>
                                        <li>Selesaikan simulasi dan simpan tangkapan layar hasil pembayaran.</li>
                                    @else
                                        <li>Lakukan transfer melalui mobile banking, internet banking, atau ATM sesuai nominal pas (<strong>{{ $money($instruction['amount']) }}</strong>) sebelum batas waktu berakhir.</li>
                                        <li>Setelah transfer berhasil, klik tombol <strong>Saya Sudah Bayar — Verifikasi Status</strong> di bawah ini.</li>
                                    @endif
                                </ol>
                            @elseif ($instruction['status'] === 'pending' && $instruction['paymentMethod'] === 'QRIS' && (!empty($instruction['qrisUrl']) || !empty($instruction['qrisString'])))
                                <div class="qris-wrap">
                                    @if (!empty($instruction['qrisUrl']))
                                        <img src="{{ $instruction['qrisUrl'] }}" alt="Kode QRIS Midtrans">
                                        @if ($manual)
                                            <p><a href="{{ $instruction['qrisUrl'] }}" download="QRIS.png" target="_blank" rel="noreferrer">Unduh QRIS</a></p>
                                            <input id="qr-url" aria-label="Tautan QRIS" readonly value="{{ $instruction['qrisUrl'] }}" onclick="this.select()">
                                            <button type="button" class="btn-secondary no-print" onclick="copyInstruction('qr-url')">Salin tautan QRIS</button>
                                        @else
                                            <p class="muted" style="margin-top:.5rem;">Pindai kode QRIS di atas menggunakan aplikasi e-wallet atau mobile banking Anda.</p>
                                        @endif
                                    @endif
                                </div>
                                <ol class="how-to no-print">
                                    @if ($manual)
                                        <li>Selesaikan pembayaran sesuai nominal {{ $money($instruction['amount']) }} dan simpan tangkapan layar hasilnya.</li>
                                    @else
                                    <li>Buka aplikasi e-wallet atau mobile banking yang mendukung QRIS.</li>
                                    <li>Pindai kode QRIS di atas dan pastikan nominal yang muncul adalah <strong>{{ $money($instruction['amount']) }}</strong>.</li>
                                    <li>Setelah pembayaran selesai, klik tombol <strong>Saya Sudah Bayar — Verifikasi Status</strong> di bawah ini.</li>
                                    @endif
                                </ol>
                            @elseif ($instruction['status'] === 'pending')
                                <p class="instruction">
                                    Instruksi pembayaran sedang menunggu konfirmasi dari Midtrans. Klik <strong>Verifikasi Status Pembayaran</strong> di bawah atau coba buat ulang dengan metode yang sama.
                                </p>
                            @elseif ($instruction['status'] !== 'pending')
                                <p class="instruction" style="color:#991b1b;">
                                    Instruksi pembayaran ini berstatus <strong>{{ $instruction['statusLabel'] }}</strong>. Tagihan invoice tetap sama — silakan buat percobaan pembayaran baru di bawah ini.
                                </p>
                            @endif

                            <p id="payment-copy-feedback" role="status" class="muted no-print"></p>
                            @if ($manual && $hasActiveInstruction)
                                @if (!empty($instruction['simulatorUrl']))
                                    <p class="no-print"><a class="btn-secondary" href="{{ $instruction['simulatorUrl'] }}" target="_blank" rel="noreferrer">Buka simulator Midtrans</a></p>
                                @endif
                                <form method="post" enctype="multipart/form-data" action="{{ route('invoice.customer.proof', ['token' => $token]) }}" class="pay-option proof-form no-print" onsubmit="return submitProofForm(this, 'Mengirim bukti...')">
                                    <input type="hidden" name="payment_id" value="{{ $instruction['id'] }}">
                                    <label for="payment-proof"><strong>Bukti pembayaran</strong></label>
                                    <p id="proof-help">Pilih tangkapan layar hasil simulasi dengan referensi transaksi dan nominal terlihat. JPG atau PNG, maksimal 2 MB.</p>
                                    <div class="proof-slot">
                                        <input id="payment-proof" class="sr-only" type="file" name="proof" accept="image/jpeg,image/png" aria-describedby="proof-help" required onchange="previewProofImage(this)">
                                        <div id="proof-preview-wrap" class="proof-preview-wrap" hidden>
                                            <img id="proof-preview-img" class="proof-img" alt="Pratinjau bukti pembayaran yang dipilih">
                                        </div>
                                        <p id="proof-empty-hint" class="muted">Belum ada gambar bukti pembayaran yang dipilih.</p>
                                        <label id="proof-picker-label" for="payment-proof" class="btn-secondary">Pilih Gambar Bukti (JPG/PNG)</label>
                                    </div>
                                    <p id="proof-client-error" class="muted" style="color:#be123c;" role="alert" hidden></p>
                                    <button type="submit" class="btn-primary">Kirim bukti pembayaran</button>
                                </form>
                            @elseif (! $manual)
                            <form method="post" action="{{ route('invoice.customer.check', ['token' => $token]) }}" class="verify-box no-print" onsubmit="lockFormSubmit(this, 'Memverifikasi ke Midtrans...')">
                                <button type="submit" class="btn-primary">
                                    {{ $instruction['status'] === 'pending' ? 'Saya Sudah Bayar — Verifikasi Status' : 'Periksa Status Pembayaran' }}
                                </button>
                                <span class="muted">Status pelunasan diverifikasi otomatis langsung dari Midtrans. Anda tidak perlu mengunggah foto bukti transfer.</span>
                            </form>
                            @endif
                        </div>
                    @endif

                    @if ($midtransConfigured && (float) $invoice['totalAmount'] > 0 && count($methods))
                        @if ($hasActiveInstruction)
                            <details class="switcher no-print">
                                <summary>Ingin ganti bank Virtual Account atau metode ke QRIS?</summary>
                                <div class="pay-forms">
                                    @if (in_array('Virtual Account', $methods, true))
                                        <form method="post" action="{{ route('invoice.customer.pay', ['token' => $token]) }}" class="pay-option" onsubmit="lockFormSubmit(this, 'Memproses...')">
                                            <input type="hidden" name="method" value="Virtual Account">
                                            <strong>Ganti Bank Virtual Account (Midtrans)</strong>
                                            <p>Pilih bank lain untuk membuat nomor VA pada invoice yang sama.</p>
                                            <div class="row">
                                                <select name="bank" aria-label="Pilih Bank Virtual Account">
                                                    @foreach ($supportedBanks as $b)
                                                        <option value="{{ $b }}" @selected(($instruction['vaBank'] ?? '') === strtoupper($b))>{{ $bankLabels[$b] ?? strtoupper($b) }}</option>
                                                    @endforeach
                                                </select>
                                                <button type="submit" class="btn-secondary">Tampilkan / Ganti Bank VA</button>
                                            </div>
                                        </form>
                                    @endif
                                    @if (in_array('QRIS', $methods, true))
                                        <form method="post" action="{{ route('invoice.customer.pay', ['token' => $token]) }}" class="pay-option" onsubmit="lockFormSubmit(this, 'Memproses...')">
                                            <input type="hidden" name="method" value="QRIS">
                                            <strong>Gunakan QRIS (Midtrans)</strong>
                                            <p>{{ $manual ? 'Gunakan kode QRIS di simulator Midtrans.' : 'Pindai kode QR melalui aplikasi e-wallet atau mobile banking.' }}</p>
                                            <div class="row">
                                                <button type="submit" class="btn-secondary">Buat Kode QRIS</button>
                                            </div>
                                        </form>
                                    @endif
                                </div>
                            </details>
                        @else
                            <div class="pay-forms no-print">
                                @if (in_array('Virtual Account', $methods, true))
                                    <form method="post" action="{{ route('invoice.customer.pay', ['token' => $token]) }}" class="pay-option" onsubmit="lockFormSubmit(this, 'Menyiapkan VA...')">
                                        <input type="hidden" name="method" value="Virtual Account">
                                        @if ($instruction && $instruction['status'] !== 'pending')
                                            <input type="hidden" name="force_new" value="1">
                                        @endif
                                        <strong>Bayar dengan Virtual Account (Midtrans)</strong>
                                        <p>Pilih bank untuk mendapatkan nomor Virtual Account sesuai invoice.</p>
                                        <div class="row">
                                            <select name="bank" aria-label="Pilih Bank Virtual Account">
                                                @foreach ($supportedBanks as $b)
                                                    <option value="{{ $b }}" @selected(($instruction['vaBank'] ?? '') === strtoupper($b))>{{ $bankLabels[$b] ?? strtoupper($b) }}</option>
                                                @endforeach
                                            </select>
                                            <button type="submit" class="btn-primary">
                                                {{ $instruction && $instruction['status'] !== 'pending' ? 'Buat Nomor VA Baru' : 'Buat Nomor Virtual Account' }}
                                            </button>
                                        </div>
                                    </form>
                                @endif

                                @if (in_array('QRIS', $methods, true))
                                    <form method="post" action="{{ route('invoice.customer.pay', ['token' => $token]) }}" class="pay-option" onsubmit="lockFormSubmit(this, 'Menyiapkan QRIS...')">
                                        <input type="hidden" name="method" value="QRIS">
                                        @if ($instruction && $instruction['status'] !== 'pending')
                                            <input type="hidden" name="force_new" value="1">
                                        @endif
                                        <strong>Bayar dengan QRIS (Midtrans)</strong>
                                        <p>{{ $manual ? 'Buat kode QRIS untuk simulasi pembayaran.' : 'Pindai melalui mobile banking atau dompet digital.' }}</p>
                                        <div class="row">
                                            <button type="submit" class="btn-primary">
                                                {{ $instruction && $instruction['status'] !== 'pending' ? 'Buat Kode QRIS Baru' : 'Buat Kode QRIS' }}
                                            </button>
                                        </div>
                                    </form>
                                @endif
                            </div>
                        @endif
                    @elseif (!$midtransConfigured)
                        <p class="muted" style="margin-top:.75rem;">Gateway pembayaran Midtrans belum aktif pada server. Hubungi tim Finance CV Alpharo Artha Jaya.</p>
                    @endif
                @endif
            </section>
        </div>
    </article>
</main>
<script>
    async function copyInstruction(elementId) {
        const source = document.getElementById(elementId);
        const feedback = document.getElementById('payment-copy-feedback');
        if (!source || !feedback) return;
        const label = elementId === 'qr-url' ? 'Tautan QRIS' : 'Nomor VA';
        try {
            await navigator.clipboard.writeText((source.value || source.textContent).trim());
            feedback.textContent = label + ' berhasil disalin.';
        } catch {
            if (source instanceof HTMLInputElement) {
                source.focus();
                source.select();
            } else {
                const range = document.createRange();
                range.selectNodeContents(source);
                const selection = window.getSelection();
                selection.removeAllRanges();
                selection.addRange(range);
            }
            feedback.textContent = label + ' sudah dipilih. Gunakan perintah Salin pada perangkat Anda.';
        }
    }
    var currentProofObjectUrl = null;
    function previewProofImage(input) {
        var wrap = document.getElementById('proof-preview-wrap');
        var img = document.getElementById('proof-preview-img');
        var hint = document.getElementById('proof-empty-hint');
        var picker = document.getElementById('proof-picker-label');
        var err = document.getElementById('proof-client-error');
        if (currentProofObjectUrl) {
            URL.revokeObjectURL(currentProofObjectUrl);
            currentProofObjectUrl = null;
        }
        if (err) {
            err.hidden = true;
            err.textContent = '';
        }
        var file = input && input.files && input.files[0];
        if (!file) {
            if (wrap) wrap.hidden = true;
            if (img) img.removeAttribute('src');
            if (hint) hint.hidden = false;
            if (picker) picker.textContent = 'Pilih Gambar Bukti (JPG/PNG)';
            return;
        }
        if (['image/jpeg', 'image/png'].indexOf(file.type) === -1 || file.size > 2 * 1024 * 1024) {
            input.value = '';
            if (wrap) wrap.hidden = true;
            if (img) img.removeAttribute('src');
            if (hint) hint.hidden = false;
            if (picker) picker.textContent = 'Pilih Gambar Bukti (JPG/PNG)';
            if (err) {
                err.textContent = 'Pilih gambar bukti pembayaran dalam format JPG atau PNG, maksimal 2 MB.';
                err.hidden = false;
            }
            return;
        }
        currentProofObjectUrl = URL.createObjectURL(file);
        if (img) img.src = currentProofObjectUrl;
        if (wrap) wrap.hidden = false;
        if (hint) hint.hidden = true;
        if (picker) picker.textContent = 'Ganti Gambar Bukti';
    }
    function submitProofForm(form, label) {
        var input = form.querySelector('input[type="file"][name="proof"]');
        var err = document.getElementById('proof-client-error');
        if (input && (!input.files || !input.files.length)) {
            if (err) {
                err.textContent = 'Pilih gambar bukti pembayaran terlebih dahulu.';
                err.hidden = false;
            }
            return false;
        }
        lockFormSubmit(form, label);
        return true;
    }
    function lockFormSubmit(form, label) {
        var btn = form.querySelector('button[type="submit"]');
        if (btn) {
            btn.disabled = true;
            btn.textContent = label;
        }
    }
</script>
</body>
</html>
