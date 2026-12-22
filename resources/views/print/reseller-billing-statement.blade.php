<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Rekap Penagihan Reseller - {{ $resellerName }}</title>
    <style>
        @page { size: A4 portrait; margin: 12mm 14mm; }
        * { box-sizing: border-box; }
        body {
            font-family: Helvetica, Arial, sans-serif;
            font-size: 10px;
            line-height: 1.4;
            color: #1e293b;
            margin: 0;
            padding: {{ ($isPdf ?? false) ? '0' : '16px 20px 40px' }};
            background: {{ ($isPdf ?? false) ? '#ffffff' : '#f1f5f9' }};
        }
        .toolbar {
            max-width: 820px;
            margin: 0 auto 14px auto;
            background: #0f172a;
            color: #ffffff;
            padding: 10px 16px;
            border-radius: 10px;
        }
        .toolbar table { width: 100%; border-collapse: collapse; }
        .btn {
            display: inline-block;
            padding: 7px 14px;
            border-radius: 6px;
            font-size: 11px;
            font-weight: bold;
            text-decoration: none;
            border: none;
            cursor: pointer;
            margin-left: 5px;
        }
        .btn-print { background: #4f46e5; color: #ffffff; }
        .btn-pdf { background: #dc2626; color: #ffffff; }
        .btn-close { background: #475569; color: #ffffff; }
        .sheet {
            background: #ffffff;
            width: 100%;
            @if(!($isPdf ?? false))
            max-width: 820px;
            margin: 0 auto;
            padding: 24px 28px;
            border: 1px solid #cbd5e1;
            box-shadow: 0 4px 20px rgba(15, 23, 42, 0.06);
            border-radius: 10px;
            @endif
        }
        .kop { width: 100%; border-collapse: collapse; border-bottom: 2.5px solid #0f172a; margin-bottom: 12px; }
        .kop td { vertical-align: middle; padding-bottom: 8px; }
        .company-name { font-size: 15px; font-weight: bold; text-transform: uppercase; color: #0f172a; }
        .company-sub { font-size: 8.8px; color: #475569; margin-top: 2px; }
        .doc-title { font-size: 13px; font-weight: bold; color: #1e3a8a; text-transform: uppercase; text-align: right; }
        .doc-sub { font-size: 8.5px; color: #475569; text-align: right; margin-top: 2px; }
        .info-box {
            width: 100%;
            border-collapse: collapse;
            background: #f8fafc;
            border: 1px solid #cbd5e1;
            margin-bottom: 12px;
        }
        .info-box td { padding: 7px 10px; font-size: 9.2px; vertical-align: top; }
        .kpi-grid { width: 100%; border-collapse: separate; border-spacing: 6px 0; margin: 0 -6px 14px -6px; }
        .kpi-card { border: 1px solid #cbd5e1; border-radius: 6px; padding: 8px 10px; background: #f8fafc; }
        .kpi-label { font-size: 7.5px; font-weight: bold; text-transform: uppercase; color: #64748b; }
        .kpi-val { font-size: 12px; font-weight: bold; color: #0f172a; margin-top: 2px; }
        .section-title {
            font-size: 10px;
            font-weight: bold;
            text-transform: uppercase;
            color: #0f172a;
            background: #e2e8f0;
            padding: 5px 8px;
            border-left: 3.5px solid #4f46e5;
            margin: 12px 0 6px 0;
        }
        .tbl { width: 100%; border-collapse: collapse; margin-bottom: 10px; }
        .tbl th {
            background: #1e293b;
            color: #ffffff;
            font-size: 8.2px;
            font-weight: bold;
            text-transform: uppercase;
            padding: 5.5px 6px;
            border: 1px solid #1e293b;
            text-align: left;
        }
        .tbl td {
            padding: 5px 6px;
            border: 1px solid #cbd5e1;
            font-size: 8.8px;
            vertical-align: top;
        }
        .tbl tbody tr:nth-child(even) { background: #f8fafc; }
        .text-right { text-align: right !important; }
        .text-center { text-align: center !important; }
        .mono { font-family: "Courier New", Courier, monospace; }
        .badge { display: inline-block; padding: 1px 5px; border-radius: 4px; font-size: 7.5px; font-weight: bold; text-transform: uppercase; }
        .badge-credit { background: #dcfce7; color: #166534; }
        .badge-debit { background: #fee2e2; color: #991b1b; }
        .badge-partial { background: #fef3c7; color: #92400e; }
        .sign-table { width: 100%; border-collapse: collapse; margin-top: 22px; page-break-inside: avoid; }
        .sign-table td { width: 50%; text-align: center; font-size: 9.2px; vertical-align: top; }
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
                <td><strong style="font-size:12px;">🖨️ Rekap Transaksi &amp; Penagihan Reseller: {{ $resellerName }}</strong></td>
                <td class="text-right">
                    <button type="button" onclick="window.print()" class="btn btn-print">🖨️ Cetak (Ctrl+P)</button>
                    <a href="{{ route('reseller-billing.print-reseller', array_filter(['reseller' => $reseller->id, 'start_date' => $startDate, 'end_date' => $endDate, 'mode' => 'pdf'])) }}" class="btn btn-pdf">📄 Download PDF</a>
                    <button type="button" onclick="window.close()" class="btn btn-close">Tutup</button>
                </td>
            </tr>
        </table>
    </div>
@endif

<div class="sheet">
    <table class="kop">
        <tr>
            <td style="width:58%;">
                <div class="company-name">{{ $companyName }}</div>
                @if(!empty($companyAddress) || !empty($companyPhone))
                    <div class="company-sub">{{ trim(($companyAddress ?? '') . (!empty($companyPhone) ? ' | Telp: ' . $companyPhone : '')) }}</div>
                @endif
            </td>
            <td style="width:42%;">
                <div class="doc-title">Rekap Transaksi &amp; Tagihan Reseller</div>
                <div class="doc-sub">Dicetak: {{ $printDate }} &middot; Petugas: {{ $collectorName }}</div>
            </td>
        </tr>
    </table>

    <table class="info-box">
        <tr>
            <td style="width:52%;">
                <div><strong>Nama Reseller:</strong> {{ $resellerName }}</div>
                <div><strong>Kode / ID:</strong> <span class="mono">{{ $resellerCode }}</span></div>
                <div><strong>Wilayah / Area:</strong> {{ $resellerArea }}</div>
            </td>
            <td style="width:48%;">
                <div><strong>No. HP / WA:</strong> <span class="mono">{{ $resellerPhone }}</span></div>
                <div><strong>Alamat:</strong> {{ $resellerAddress }}</div>
                <div><strong>Periode Data:</strong> {{ ($startDate || $endDate) ? (($startDate ?? 'Awal') . ' s/d ' . ($endDate ?? 'Sekarang')) : 'Semua Waktu' }}</div>
            </td>
        </tr>
    </table>

    <table class="kpi-grid">
        <tr>
            <td style="width:20%;"><div class="kpi-card"><div class="kpi-label">Saldo Dompet Aktif</div><div class="kpi-val mono">Rp {{ number_format($summary['balance'], 0, ',', '.') }}</div></div></td>
            <td style="width:20%;"><div class="kpi-card"><div class="kpi-label">Total Kredit Masuk</div><div class="kpi-val mono" style="color:#047857;">Rp {{ number_format($summary['total_credit'], 0, ',', '.') }}</div></div></td>
            <td style="width:20%;"><div class="kpi-card"><div class="kpi-label">Total Kasbon</div><div class="kpi-val mono">Rp {{ number_format($summary['total_kasbon'], 0, ',', '.') }}</div></div></td>
            <td style="width:20%;"><div class="kpi-card" style="background:#fffbeb;border-color:#fde68a;"><div class="kpi-label" style="color:#b45309;">Wajib Setor Konsinyasi</div><div class="kpi-val mono" style="color:#b45309;">Rp {{ number_format($summary['consignment_unsettled_amount'] ?? 0, 0, ',', '.') }}</div></div></td>
            <td style="width:20%;"><div class="kpi-card" style="background:#fff1f2;border-color:#fecdd3;"><div class="kpi-label" style="color:#be123c;">Sisa Tagihan Kasbon</div><div class="kpi-val mono" style="color:#be123c;">Rp {{ number_format($summary['total_piutang'], 0, ',', '.') }}</div></div></td>
        </tr>
    </table>

    @if($invoices->isNotEmpty())
        <div class="section-title">1. Rincian Tagihan Kasbon Deposit</div>
        <table class="tbl">
            <thead>
                <tr>
                    <th style="width:18%;">No. Invoice</th>
                    <th style="width:13%;">Tgl Terbit</th>
                    <th style="width:13%;">Jatuh Tempo</th>
                    <th style="width:12%;">Status</th>
                    <th style="width:15%;" class="text-right">Nominal</th>
                    <th style="width:14%;" class="text-right">Terbayar</th>
                    <th style="width:15%;" class="text-right">Sisa Tagihan</th>
                </tr>
            </thead>
            <tbody>
                @foreach($invoices as $inv)
                    <tr>
                        <td class="mono"><strong>{{ $inv->invoice_number }}</strong></td>
                        <td>{{ $inv->issued_date ? $inv->issued_date->format('d/m/Y') : '-' }}</td>
                        <td>{{ $inv->due_date ? $inv->due_date->format('d/m/Y') : '-' }}</td>
                        <td>
                            @if($inv->status === 'paid')
                                <span class="badge badge-credit">Lunas</span>
                            @elseif($inv->status === 'partial')
                                <span class="badge badge-partial">Sebagian</span>
                            @else
                                <span class="badge badge-debit">Belum Lunas</span>
                            @endif
                        </td>
                        <td class="text-right mono">Rp {{ number_format($inv->amount, 0, ',', '.') }}</td>
                        <td class="text-right mono" style="color:#047857;">Rp {{ number_format($inv->verified_paid, 0, ',', '.') }}</td>
                        <td class="text-right mono"><strong style="color:#be123c;">Rp {{ number_format($inv->remaining_amount, 0, ',', '.') }}</strong></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    @if($voucherSummary->isNotEmpty())
        <div class="section-title">Rekap Penjualan Voucher Reseller</div>
        <table class="tbl">
            <thead>
                <tr>
                    <th>Profil Voucher</th>
                    <th class="text-center">Total</th>
                    <th class="text-center">Tersedia</th>
                    <th class="text-center">Terjual</th>
                    <th class="text-right">Harga / Fee</th>
                    <th class="text-right">Setoran Net</th>
                    <th class="text-right">Konsinyasi Belum Setor</th>
                </tr>
            </thead>
            <tbody>
                @foreach($voucherSummary as $vs)
                    <tr>
                        <td><strong>{{ $vs['profile_name'] }}</strong></td>
                        <td class="text-center mono">{{ $vs['total_qty'] }}</td>
                        <td class="text-center mono">{{ $vs['available_qty'] }}</td>
                        <td class="text-center mono"><strong>{{ $vs['sold_qty'] }}</strong></td>
                        <td class="text-right mono">Rp {{ number_format($vs['price'], 0, ',', '.') }} / -{{ number_format($vs['fee_reseller'], 0, ',', '.') }}</td>
                        <td class="text-right mono"><strong>Rp {{ number_format($vs['sold_net_total'], 0, ',', '.') }}</strong></td>
                        <td class="text-right mono" style="color:{{ ($vs['consignment_unsettled_total'] ?? 0) > 0 ? '#b45309' : '#64748b' }};font-weight:bold;">
                            Rp {{ number_format($vs['consignment_unsettled_total'] ?? 0, 0, ',', '.') }}
                            @if(($vs['consignment_unsettled_qty'] ?? 0) > 0)
                                ({{ $vs['consignment_unsettled_qty'] }} pcs)
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <div class="section-title">Riwayat Mutasi Transaksi Saldo Reseller ({{ $transactions->count() }} terakhir)</div>
    <table class="tbl">
        <thead>
            <tr>
                <th style="width:16%;">Tanggal</th>
                <th style="width:16%;">Referensi</th>
                <th style="width:10%;" class="text-center">Jenis</th>
                <th style="width:40%;">Keterangan Transaksi</th>
                <th style="width:18%;" class="text-right">Nominal</th>
            </tr>
        </thead>
        <tbody>
            @forelse($transactions as $tx)
                <tr>
                    <td>{{ $tx->created_at ? $tx->created_at->timezone(config('billing.timezone', 'Asia/Jakarta'))->format('d/m/Y H:i') : '-' }}</td>
                    <td class="mono">{{ $tx->reference_id ?: ('TX-' . $tx->id) }}</td>
                    <td class="text-center">
                        <span class="badge {{ $tx->type === 'credit' ? 'badge-credit' : 'badge-debit' }}">
                            {{ $tx->type === 'credit' ? 'Kredit (+)' : 'Debit (-)' }}
                        </span>
                    </td>
                    <td>{{ $tx->description }}</td>
                    <td class="text-right mono" style="font-weight:bold;color:{{ $tx->type === 'credit' ? '#047857' : '#be123c' }};">
                        {{ $tx->type === 'credit' ? '+' : '-' }}Rp {{ number_format($tx->amount, 0, ',', '.') }}
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="5" class="text-center" style="color:#64748b;padding:12px;">Belum ada riwayat mutasi saldo pada periode ini.</td>
                </tr>
            @endforelse
        </tbody>
    </table>

    <table class="sign-table">
        <tr>
            <td>
                <div>Petugas Penagihan,</div>
                <div class="sign-space"></div>
                <div class="sign-line">{{ $collectorName }}</div>
            </td>
            <td>
                <div>Mitra / Reseller,</div>
                <div class="sign-space"></div>
                <div class="sign-line">{{ $resellerName }}</div>
            </td>
        </tr>
    </table>
</div>
</body>
</html>
