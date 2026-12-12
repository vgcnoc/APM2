<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Nota Kasbon #{{ $invoice->invoice_number }}</title>
    <style>
        @page { size: A4 portrait; margin: 14mm; }
        * { box-sizing: border-box; }
        body {
            font-family: Helvetica, Arial, sans-serif;
            font-size: 10.5px;
            line-height: 1.45;
            color: #1e293b;
            margin: 0;
            padding: {{ ($isPdf ?? false) ? '0' : '16px 20px 40px' }};
            background: {{ ($isPdf ?? false) ? '#ffffff' : '#f1f5f9' }};
        }
        .toolbar {
            max-width: 720px;
            margin: 0 auto 14px auto;
            background: #0f172a;
            color: #ffffff;
            padding: 10px 16px;
            border-radius: 10px;
        }
        .toolbar table { width: 100%; border-collapse: collapse; }
        .btn { display: inline-block; padding: 7px 14px; border-radius: 6px; font-size: 11px; font-weight: bold; text-decoration: none; border: none; cursor: pointer; margin-left: 5px; }
        .btn-print { background: #4f46e5; color: #ffffff; }
        .btn-pdf { background: #dc2626; color: #ffffff; }
        .btn-close { background: #475569; color: #ffffff; }
        .sheet {
            background: #ffffff;
            width: 100%;
            @if(!($isPdf ?? false))
            max-width: 720px;
            margin: 0 auto;
            padding: 26px 30px;
            border: 1px solid #cbd5e1;
            box-shadow: 0 4px 20px rgba(15, 23, 42, 0.06);
            border-radius: 10px;
            @endif
        }
        .kop { width: 100%; border-collapse: collapse; border-bottom: 2.5px solid #0f172a; margin-bottom: 14px; }
        .kop td { vertical-align: middle; padding-bottom: 8px; }
        .company-name { font-size: 15px; font-weight: bold; text-transform: uppercase; color: #0f172a; }
        .company-sub { font-size: 9px; color: #475569; }
        .doc-title { font-size: 14px; font-weight: bold; color: #1e3a8a; text-transform: uppercase; text-align: right; }
        .doc-meta { font-size: 9px; color: #475569; text-align: right; }
        .meta-table { width: 100%; border-collapse: collapse; background: #f8fafc; border: 1px solid #cbd5e1; margin-bottom: 14px; }
        .meta-table td { padding: 8px 12px; vertical-align: top; font-size: 9.8px; }
        .tbl { width: 100%; border-collapse: collapse; margin-bottom: 14px; }
        .tbl th { background: #1e293b; color: #ffffff; padding: 7px 8px; font-size: 9px; text-transform: uppercase; border: 1px solid #1e293b; text-align: left; }
        .tbl td { padding: 7px 8px; border: 1px solid #cbd5e1; font-size: 9.6px; }
        .text-right { text-align: right !important; }
        .text-center { text-align: center !important; }
        .mono { font-family: "Courier New", Courier, monospace; }
        .summary-box { width: 55%; margin-left: auto; border-collapse: collapse; margin-bottom: 16px; }
        .summary-box td { padding: 5px 8px; border: 1px solid #cbd5e1; font-size: 10px; }
        .summary-total td { background: #fff1f2; color: #be123c; font-weight: bold; font-size: 11px; border-top: 2px solid #be123c; }
        .summary-paid td { background: #ecfdf5; color: #047857; font-weight: bold; font-size: 11px; border-top: 2px solid #047857; }
        .badge { display: inline-block; padding: 2px 7px; border-radius: 4px; font-size: 8.5px; font-weight: bold; text-transform: uppercase; }
        .badge-paid { background: #dcfce7; color: #166534; }
        .badge-partial { background: #fef3c7; color: #92400e; }
        .badge-unpaid { background: #fee2e2; color: #991b1b; }
        .sign-table { width: 100%; border-collapse: collapse; margin-top: 24px; }
        .sign-table td { width: 50%; text-align: center; font-size: 9.6px; }
        .sign-space { height: 55px; }
        .sign-line { border-top: 1px solid #334155; display: inline-block; min-width: 170px; padding-top: 4px; font-weight: bold; }
        @media print {
            body { background: #ffffff; padding: 0; }
            .toolbar { display: none !important; }
            .sheet { max-width: none; border: none; box-shadow: none; padding: 0; border-radius: 0; }
        }
    </style>
</head>
<body>
@if(!($isPdf ?? false))
    <div class="toolbar">
        <table>
            <tr>
                <td><strong style="font-size:12px;">🖨️ Nota Tagihan Kasbon #{{ $invoice->invoice_number }}</strong></td>
                <td class="text-right">
                    <button type="button" onclick="window.print()" class="btn btn-print">🖨️ Cetak (Ctrl+P)</button>
                    <a href="{{ route('reseller-billing.print-invoice', ['invoice' => $invoice->id, 'mode' => 'pdf']) }}" class="btn btn-pdf">📄 Download PDF</a>
                    <button type="button" onclick="window.close()" class="btn btn-close">Tutup</button>
                </td>
            </tr>
        </table>
    </div>
@endif

<div class="sheet">
    <table class="kop">
        <tr>
            <td style="width:55%;">
                <div class="company-name">{{ $companyName }}</div>
                @if(!empty($companyAddress) || !empty($companyPhone))
                    <div class="company-sub">{{ trim(($companyAddress ?? '') . (!empty($companyPhone) ? ' | Telp: ' . $companyPhone : '')) }}</div>
                @endif
            </td>
            <td style="width:45%;">
                <div class="doc-title">{{ $invoice->status === 'paid' ? 'Kwitansi Pelunasan Kasbon' : 'Nota Penagihan Kasbon Reseller' }}</div>
                <div class="doc-meta mono">No: {{ $invoice->invoice_number }} &middot; {{ $printDate }}</div>
            </td>
        </tr>
    </table>

    <table class="meta-table">
        <tr>
            <td style="width:52%;">
                <div><strong>Kepada Reseller:</strong> {{ $resellerName }}</div>
                <div><strong>Kode / ID:</strong> <span class="mono">{{ $resellerCode }}</span></div>
                <div><strong>Wilayah / Area:</strong> {{ $resellerArea }}</div>
                <div><strong>No. HP / WA:</strong> <span class="mono">{{ $resellerPhone }}</span></div>
            </td>
            <td style="width:48%;">
                <div><strong>Tanggal Terbit:</strong> {{ $invoice->issued_date ? $invoice->issued_date->format('d M Y') : '-' }}</div>
                <div><strong>Jatuh Tempo:</strong> {{ $invoice->due_date ? $invoice->due_date->format('d M Y') : '-' }}</div>
                @if($invoice->promise_date)
                    <div><strong>Janji Bayar:</strong> {{ $invoice->promise_date->format('d M Y') }}</div>
                @endif
                <div><strong>Status:</strong>
                    @if($invoice->status === 'paid')
                        <span class="badge badge-paid">Lunas</span>
                    @elseif($invoice->status === 'partial')
                        <span class="badge badge-partial">Bayar Sebagian</span>
                    @else
                        <span class="badge badge-unpaid">Belum Lunas</span>
                    @endif
                </div>
            </td>
        </tr>
    </table>

    <table class="tbl">
        <thead>
            <tr>
                <th style="width:65%;">Deskripsi Tagihan</th>
                <th style="width:35%;" class="text-right">Nominal</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td>
                    <strong>Tagihan Kasbon Deposit Saldo Voucher Reseller</strong><br>
                    <span style="color:#475569;font-size:8.8px;">{{ $invoice->notes ?: 'Deposit saldo voucher reseller' }}</span>
                </td>
                <td class="text-right mono"><strong>Rp {{ number_format($invoice->amount, 0, ',', '.') }}</strong></td>
            </tr>
        </tbody>
    </table>

    @if($invoice->payments->isNotEmpty())
        <div style="font-weight:bold;font-size:9.5px;margin-bottom:5px;text-transform:uppercase;">Riwayat Pembayaran / Cicilan</div>
        <table class="tbl">
            <thead>
                <tr>
                    <th>Tanggal</th>
                    <th>Metode</th>
                    <th>Penagih</th>
                    <th>Status</th>
                    <th class="text-right">Nominal</th>
                </tr>
            </thead>
            <tbody>
                @foreach($invoice->payments as $p)
                    <tr>
                        <td>{{ $p->payment_date ? $p->payment_date->format('d/m/Y') : '-' }}</td>
                        <td>{{ strtoupper($p->payment_method ?? 'CASH') }}</td>
                        <td>{{ $p->collector?->name ?? '-' }}</td>
                        <td>{{ $p->status === 'verified' ? 'Terverifikasi' : 'Menunggu Validasi' }}</td>
                        <td class="text-right mono">Rp {{ number_format($p->amount, 0, ',', '.') }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <table class="summary-box">
        <tr>
            <td>Total Kasbon</td>
            <td class="text-right mono">Rp {{ number_format($invoice->amount, 0, ',', '.') }}</td>
        </tr>
        <tr>
            <td>Sudah Terbayar (Terverifikasi)</td>
            <td class="text-right mono" style="color:#047857;">Rp {{ number_format($verifiedPaid, 0, ',', '.') }}</td>
        </tr>
        @if($pendingPaid > 0)
            <tr>
                <td>Setoran Pending Validasi</td>
                <td class="text-right mono" style="color:#b45309;">Rp {{ number_format($pendingPaid, 0, ',', '.') }}</td>
            </tr>
        @endif
        <tr class="{{ $remaining > 0 ? 'summary-total' : 'summary-paid' }}">
            <td>{{ $remaining > 0 ? 'SISA TAGIHAN' : 'STATUS LUNAS' }}</td>
            <td class="text-right mono">Rp {{ number_format($remaining, 0, ',', '.') }}</td>
        </tr>
    </table>

    <table class="sign-table">
        <tr>
            <td>
                <div>Petugas Penagihan,</div>
                <div class="sign-space"></div>
                <div class="sign-line">{{ $collectorName }}</div>
            </td>
            <td>
                <div>Reseller / Penerima,</div>
                <div class="sign-space"></div>
                <div class="sign-line">{{ $resellerName }}</div>
            </td>
        </tr>
    </table>
</div>
</body>
</html>
