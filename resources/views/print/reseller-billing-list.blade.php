<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>{{ $reportTitle }} - {{ $printDate }}</title>
    <style>
        @page {
            size: A4 landscape;
            margin: 10mm 12mm;
        }
        * { box-sizing: border-box; }
        body {
            font-family: Helvetica, Arial, sans-serif;
            font-size: 9.5px;
            line-height: 1.35;
            color: #1e293b;
            margin: 0;
            padding: {{ ($isPdf ?? false) ? '0' : '16px 20px 40px' }};
            background: {{ ($isPdf ?? false) ? '#ffffff' : '#f1f5f9' }};
        }
        .sheet {
            background: #ffffff;
            width: 100%;
            @if(!($isPdf ?? false))
            max-width: 1220px;
            margin: 0 auto;
            padding: 22px 26px;
            border: 1px solid #cbd5e1;
            box-shadow: 0 4px 20px rgba(15, 23, 42, 0.06);
            border-radius: 10px;
            @endif
        }
        .toolbar {
            max-width: 1220px;
            margin: 0 auto 14px auto;
            background: #0f172a;
            color: #ffffff;
            padding: 12px 18px;
            border-radius: 10px;
            border: 1px solid #334155;
        }
        .toolbar-table { width: 100%; border-collapse: collapse; }
        .toolbar-btn {
            display: inline-block;
            padding: 7px 14px;
            font-size: 11px;
            font-weight: bold;
            text-decoration: none;
            border-radius: 6px;
            cursor: pointer;
            border: none;
            margin-left: 4px;
        }
        .btn-print { background: #4f46e5; color: #ffffff; }
        .btn-pdf { background: #dc2626; color: #ffffff; }
        .btn-scope { background: #1e293b; color: #cbd5e1; border: 1px solid #475569; padding: 6px 11px; font-size: 10px; }
        .btn-scope-active { background: #f59e0b; color: #0f172a; border: 1px solid #fbbf24; padding: 6px 11px; font-size: 10px; font-weight: bold; }
        .btn-close { background: #475569; color: #ffffff; }
        .header-table {
            width: 100%;
            border-collapse: collapse;
            border-bottom: 2.5px solid #0f172a;
            margin-bottom: 10px;
        }
        .header-table td { vertical-align: middle; padding-bottom: 8px; }
        .company-name { font-size: 15px; font-weight: bold; color: #0f172a; text-transform: uppercase; margin: 0 0 2px 0; }
        .company-sub { font-size: 9px; color: #475569; margin: 0; }
        .report-title { font-size: 13px; font-weight: bold; color: #1e3a8a; text-transform: uppercase; margin: 0 0 2px 0; text-align: right; }
        .report-meta { font-size: 8.5px; color: #475569; text-align: right; }
        .filter-strip {
            width: 100%;
            border-collapse: collapse;
            background: #f8fafc;
            border: 1px solid #cbd5e1;
            margin-bottom: 10px;
        }
        .filter-strip td { padding: 6px 10px; font-size: 8.8px; color: #334155; }
        .kpi-table { width: 100%; border-collapse: separate; border-spacing: 6px 0; margin: 0 -6px 12px -6px; }
        .kpi-card {
            border: 1px solid #cbd5e1;
            border-radius: 6px;
            padding: 7px 10px;
            background: #f8fafc;
        }
        .kpi-label { font-size: 7.5px; font-weight: bold; text-transform: uppercase; color: #64748b; letter-spacing: 0.4px; }
        .kpi-value { font-size: 12px; font-weight: bold; color: #0f172a; margin-top: 2px; }
        .kpi-sub { font-size: 8px; color: #475569; margin-top: 1px; }
        .data-table { width: 100%; border-collapse: collapse; margin-top: 4px; }
        .data-table th {
            background: #1e293b;
            color: #ffffff;
            font-size: 8.2px;
            font-weight: bold;
            text-transform: uppercase;
            letter-spacing: 0.3px;
            padding: 6px 6px;
            border: 1px solid #1e293b;
            text-align: left;
        }
        .data-table td {
            padding: 5.5px 6px;
            border: 1px solid #cbd5e1;
            vertical-align: top;
            font-size: 8.6px;
        }
        .data-table tbody tr:nth-child(even) { background: #f8fafc; }
        .text-right { text-align: right !important; }
        .text-center { text-align: center !important; }
        .mono { font-family: "Courier New", Courier, monospace; }
        .badge {
            display: inline-block;
            padding: 1.5px 5px;
            border-radius: 4px;
            font-size: 7.5px;
            font-weight: bold;
            text-transform: uppercase;
        }
        .badge-unpaid { background: #fee2e2; color: #991b1b; }
        .badge-partial { background: #fef3c7; color: #92400e; }
        .badge-paid { background: #dcfce7; color: #166534; }
        .badge-info { background: #e0e7ff; color: #3730a3; }
        .tfoot-row td {
            background: #e2e8f0 !important;
            font-weight: bold;
            color: #0f172a;
            font-size: 9px;
            border-top: 2px solid #0f172a;
        }
        .sign-table { width: 100%; border-collapse: collapse; margin-top: 18px; page-break-inside: avoid; }
        .sign-table td { width: 33.33%; text-align: center; vertical-align: top; font-size: 8.8px; padding: 0 10px; }
        .sign-space { height: 48px; }
        .sign-line { border-top: 1px solid #334155; display: inline-block; min-width: 150px; padding-top: 3px; font-weight: bold; }
        @media print {
            body { background: #ffffff; padding: 0; }
            .toolbar { display: none !important; }
            .sheet { max-width: none; border: none; box-shadow: none; padding: 0; border-radius: 0; }
        }
    </style>
</head>
<body>
@if(!($isPdf ?? false))
    @php
        $baseParams = array_filter($filters ?? [], fn($v) => $v !== null && $v !== '');
        $resellerUrl = route('reseller-billing.print', array_merge($baseParams, ['scope' => 'resellers', 'tab' => 'resellers']));
        $invoiceUrl = route('reseller-billing.print', array_merge($baseParams, ['scope' => 'invoices', 'tab' => ($activeTab === 'resellers' ? 'unpaid' : $activeTab)]));
        $pdfUrl = route('reseller-billing.print', array_merge($baseParams, ['scope' => $scope, 'mode' => 'pdf']));
    @endphp
    <div class="toolbar">
        <table class="toolbar-table">
            <tr>
                <td>
                    <strong style="font-size:12px;">🖨️ Lembar Cetak Penagihan Reseller</strong>
                    <span style="margin-left:10px;">
                        <a href="{{ $resellerUrl }}" class="toolbar-btn {{ $scope === 'resellers' ? 'btn-scope-active' : 'btn-scope' }}">Data Reseller Transaksi</a>
                        <a href="{{ $invoiceUrl }}" class="toolbar-btn {{ $scope === 'invoices' ? 'btn-scope-active' : 'btn-scope' }}">Daftar Tagihan Kasbon</a>
                    </span>
                </td>
                <td class="text-right">
                    <button type="button" onclick="window.print()" class="toolbar-btn btn-print">🖨️ Cetak (Ctrl+P)</button>
                    <a href="{{ $pdfUrl }}" class="toolbar-btn btn-pdf">📄 Download PDF</a>
                    <button type="button" onclick="window.close()" class="toolbar-btn btn-close">Tutup</button>
                </td>
            </tr>
        </table>
    </div>
@endif

<div class="sheet">
    <!-- KOP -->
    <table class="header-table">
        <tr>
            <td style="width:60%;">
                <div class="company-name">{{ $companyName }}</div>
                @if(!empty($companyAddress) || !empty($companyPhone))
                    <div class="company-sub">{{ trim(($companyAddress ?? '') . (!empty($companyPhone) ? ' | Telp: ' . $companyPhone : '')) }}</div>
                @endif
            </td>
            <td style="width:40%;">
                <div class="report-title">{{ $reportTitle }}</div>
                <div class="report-meta">
                    Dicetak: {{ $printDate }} &middot; Petugas: {{ $collectorName }}
                </div>
            </td>
        </tr>
    </table>

    <!-- FILTER INFO -->
    <table class="filter-strip">
        <tr>
            <td><strong>Wilayah / Area:</strong> {{ $areaLabel }}</td>
            <td><strong>Periode:</strong>
                @if(!empty($filters['start_date']) || !empty($filters['end_date']))
                    {{ $filters['start_date'] ?? 'Awal' }} s/d {{ $filters['end_date'] ?? 'Sekarang' }}
                @else
                    Semua Tanggal
                @endif
            </td>
            <td><strong>Pencarian:</strong> {{ !empty($filters['search']) ? $filters['search'] : '-' }}</td>
            <td class="text-right"><strong>Total Data:</strong> {{ $scope === 'resellers' ? $resellers->count() . ' Reseller' : $invoices->count() . ' Tagihan' }}</td>
        </tr>
    </table>

    @if($scope === 'resellers')
        @php
            $sumBalance = (float) $resellers->sum('balance');
            $sumCredit = (float) $resellers->sum('total_credit');
            $sumDebit = (float) $resellers->sum('total_debit');
            $sumKasbon = (float) $resellers->sum('total_kasbon');
            $sumPiutang = (float) $resellers->sum('piutang');
            $sumKonsinyasi = (float) $resellers->sum('consignment_unsettled_amount');
            $sumTx = (int) $resellers->sum('tx_count');
        @endphp

        <table class="kpi-table">
            <tr>
                <td style="width:20%;"><div class="kpi-card"><div class="kpi-label">Reseller Bertransaksi</div><div class="kpi-value">{{ number_format($resellers->count(), 0, ',', '.') }}</div><div class="kpi-sub">{{ number_format($sumTx, 0, ',', '.') }} total aktivitas</div></div></td>
                <td style="width:20%;"><div class="kpi-card"><div class="kpi-label">Total Saldo Dompet</div><div class="kpi-value">Rp {{ number_format($sumBalance, 0, ',', '.') }}</div><div class="kpi-sub">Saldo aktif beredar</div></div></td>
                <td style="width:20%;"><div class="kpi-card"><div class="kpi-label">Total Kredit / Deposit</div><div class="kpi-value" style="color:#047857;">Rp {{ number_format($sumCredit, 0, ',', '.') }}</div><div class="kpi-sub">Pemakaian: Rp {{ number_format($sumDebit, 0, ',', '.') }}</div></div></td>
                <td style="width:20%;"><div class="kpi-card" style="background:#fffbeb;border-color:#fde68a;"><div class="kpi-label" style="color:#b45309;">Wajib Setor Konsinyasi</div><div class="kpi-value" style="color:#b45309;">Rp {{ number_format($sumKonsinyasi, 0, ',', '.') }}</div><div class="kpi-sub">Dari voucher terjual</div></div></td>
                <td style="width:20%;"><div class="kpi-card" style="background:#fff1f2;border-color:#fecdd3;"><div class="kpi-label" style="color:#be123c;">Total Sisa Tagihan Kasbon</div><div class="kpi-value" style="color:#be123c;">Rp {{ number_format($sumPiutang, 0, ',', '.') }}</div><div class="kpi-sub">Kasbon: Rp {{ number_format($sumKasbon, 0, ',', '.') }}</div></div></td>
            </tr>
        </table>

        <table class="data-table">
            <thead>
                <tr>
                    <th style="width:3%;" class="text-center">No</th>
                    <th style="width:17%;">Nama Reseller / Kode</th>
                    <th style="width:12%;">Wilayah &amp; No. HP</th>
                    <th style="width:11%;" class="text-right">Saldo Dompet</th>
                    <th style="width:12%;" class="text-right">Deposit / Pakai</th>
                    <th style="width:11%;" class="text-right">Total Kasbon</th>
                    <th style="width:11%;" class="text-right">Sisa Piutang</th>
                    <th style="width:12%;">Transaksi Terakhir</th>
                    <th style="width:11%;" class="text-center">Bayar &amp; Paraf</th>
                </tr>
            </thead>
            <tbody>
                @forelse($resellers as $idx => $r)
                    <tr>
                        <td class="text-center">{{ $idx + 1 }}</td>
                        <td>
                            <strong>{{ $r['name'] }}</strong><br>
                            <span class="mono" style="color:#475569;font-size:8px;">{{ $r['code'] }}</span>
                            <span class="badge badge-info">{{ $r['type'] }}</span>
                        </td>
                        <td>
                            <div>{{ $r['area_name'] }}</div>
                            <div class="mono" style="color:#334155;font-size:8px;">{{ $r['phone'] }}</div>
                            @if(!empty($r['address']) && $r['address'] !== '-')
                                <div style="color:#64748b;font-size:7.6px;">{{ \Illuminate\Support\Str::limit($r['address'], 42) }}</div>
                            @endif
                        </td>
                        <td class="text-right mono"><strong>Rp {{ number_format($r['balance'], 0, ',', '.') }}</strong></td>
                        <td class="text-right mono">
                            <div style="color:#047857;">+Rp {{ number_format($r['total_credit'], 0, ',', '.') }}</div>
                            <div style="color:#64748b;font-size:8px;">-Rp {{ number_format($r['total_debit'], 0, ',', '.') }}</div>
                        </td>
                        <td class="text-right mono">
                            <div>Rp {{ number_format($r['total_kasbon'], 0, ',', '.') }}</div>
                            <div style="color:#047857;font-size:7.8px;">Bayar: Rp {{ number_format($r['total_paid'], 0, ',', '.') }}</div>
                        </td>
                        <td class="text-right mono">
                            <strong style="color:{{ $r['piutang'] > 0 ? '#be123c' : '#166534' }};">Rp {{ number_format($r['piutang'], 0, ',', '.') }}</strong>
                            @if(($r['consignment_unsettled_amount'] ?? 0) > 0)
                                <div style="color:#b45309;font-weight:bold;font-size:8px;">Setor Konsinyasi: Rp {{ number_format($r['consignment_unsettled_amount'], 0, ',', '.') }} ({{ $r['consignment_unsettled_qty'] ?? 0 }} pcs)</div>
                            @endif
                            @if($r['pending_amount'] > 0)
                                <div style="color:#b45309;font-size:7.6px;">Pending: Rp {{ number_format($r['pending_amount'], 0, ',', '.') }}</div>
                            @endif
                            @if($r['next_due_date'])
                                <div style="color:#64748b;font-size:7.6px;">Tempo: {{ \Carbon\Carbon::parse($r['next_due_date'])->format('d/m/Y') }}</div>
                            @endif
                        </td>
                        <td>
                            <div style="font-size:8px;"><strong>{{ $r['tx_count'] }}</strong> transaksi</div>
                            <div style="color:#475569;font-size:7.6px;">{{ $r['last_tx_at'] ? \Carbon\Carbon::parse($r['last_tx_at'])->timezone(config('billing.timezone', 'Asia/Jakarta'))->format('d/m/Y H:i') : '-' }}</div>
                            <div style="color:#64748b;font-size:7.4px;">{{ \Illuminate\Support\Str::limit($r['last_tx_label'], 45) }}</div>
                        </td>
                        <td>
                            <div style="height:26px;border-bottom:1px dotted #94a3b8;margin-bottom:2px;"></div>
                            <div style="font-size:7.2px;color:#64748b;text-align:center;">Nominal / Paraf</div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="9" class="text-center" style="padding:18px;color:#64748b;">Tidak ada data reseller bertransaksi untuk filter ini.</td>
                    </tr>
                @endforelse
            </tbody>
            @if($resellers->isNotEmpty())
                <tfoot>
                    <tr class="tfoot-row">
                        <td colspan="3" class="text-right">TOTAL KESELURUHAN ({{ $resellers->count() }} RESELLER)</td>
                        <td class="text-right mono">Rp {{ number_format($sumBalance, 0, ',', '.') }}</td>
                        <td class="text-right mono">+Rp {{ number_format($sumCredit, 0, ',', '.') }}</td>
                        <td class="text-right mono">Rp {{ number_format($sumKasbon, 0, ',', '.') }}</td>
                        <td class="text-right mono" style="color:#be123c;">
                            <div>Rp {{ number_format($sumPiutang, 0, ',', '.') }}</div>
                            @if($sumKonsinyasi > 0)
                                <div style="color:#b45309;font-size:8px;">Konsinyasi: Rp {{ number_format($sumKonsinyasi, 0, ',', '.') }}</div>
                            @endif
                        </td>
                        <td colspan="2"></td>
                    </tr>
                </tfoot>
            @endif
        </table>
    @else
        @php
            $sumAmount = (float) $invoices->sum('amount');
            $sumVerified = (float) $invoices->sum('verified_paid');
            $sumPending = (float) $invoices->sum('pending_paid');
            $sumRemaining = (float) $invoices->sum('remaining_amount');
        @endphp

        <table class="kpi-table">
            <tr>
                <td style="width:25%;"><div class="kpi-card"><div class="kpi-label">Jumlah Tagihan Kasbon</div><div class="kpi-value">{{ number_format($invoices->count(), 0, ',', '.') }} Tagihan</div></div></td>
                <td style="width:25%;"><div class="kpi-card"><div class="kpi-label">Total Nominal Kasbon</div><div class="kpi-value">Rp {{ number_format($sumAmount, 0, ',', '.') }}</div></div></td>
                <td style="width:25%;"><div class="kpi-card"><div class="kpi-label">Sudah Terbayar (Lunas)</div><div class="kpi-value" style="color:#047857;">Rp {{ number_format($sumVerified, 0, ',', '.') }}</div><div class="kpi-sub">Pending validasi: Rp {{ number_format($sumPending, 0, ',', '.') }}</div></div></td>
                <td style="width:25%;"><div class="kpi-card" style="background:#fff1f2;border-color:#fecdd3;"><div class="kpi-label" style="color:#be123c;">Total Sisa Tagihan</div><div class="kpi-value" style="color:#be123c;">Rp {{ number_format($sumRemaining, 0, ',', '.') }}</div></div></td>
            </tr>
        </table>

        <table class="data-table">
            <thead>
                <tr>
                    <th style="width:3%;" class="text-center">No</th>
                    <th style="width:13%;">No. Tagihan</th>
                    <th style="width:17%;">Reseller &amp; Wilayah</th>
                    <th style="width:10%;">No. HP / WA</th>
                    <th style="width:11%;" class="text-right">Total Kasbon</th>
                    <th style="width:10%;" class="text-right">Terbayar</th>
                    <th style="width:11%;" class="text-right">Sisa Tagihan</th>
                    <th style="width:11%;">Tempo / Janji</th>
                    <th style="width:14%;" class="text-center">Setoran &amp; Paraf</th>
                </tr>
            </thead>
            <tbody>
                @forelse($invoices as $idx => $inv)
                    @php
                        $rName = $inv->customer?->name ?? $inv->customer?->reseller?->user?->name ?? 'Reseller';
                        $rPhone = $inv->customer?->phone ?? $inv->customer?->reseller?->user?->phone ?? '-';
                        $rArea = $inv->customer?->areaModel?->name ?? $inv->customer?->area ?? '-';
                    @endphp
                    <tr>
                        <td class="text-center">{{ $idx + 1 }}</td>
                        <td>
                            <strong class="mono">{{ $inv->invoice_number }}</strong><br>
                            @if($inv->status === 'paid')
                                <span class="badge badge-paid">Lunas</span>
                            @elseif($inv->status === 'partial')
                                <span class="badge badge-partial">Sebagian</span>
                            @else
                                <span class="badge badge-unpaid">Belum Lunas</span>
                            @endif
                        </td>
                        <td>
                            <strong>{{ $rName }}</strong><br>
                            <span style="color:#475569;font-size:8px;">{{ $rArea }}</span>
                            @if($inv->notes)
                                <div style="color:#64748b;font-size:7.4px;">{{ \Illuminate\Support\Str::limit($inv->notes, 45) }}</div>
                            @endif
                        </td>
                        <td class="mono">{{ $rPhone }}</td>
                        <td class="text-right mono">Rp {{ number_format($inv->amount, 0, ',', '.') }}</td>
                        <td class="text-right mono" style="color:#047857;">
                            Rp {{ number_format($inv->verified_paid, 0, ',', '.') }}
                            @if($inv->pending_paid > 0)
                                <div style="color:#b45309;font-size:7.6px;">Pend: Rp {{ number_format($inv->pending_paid, 0, ',', '.') }}</div>
                            @endif
                        </td>
                        <td class="text-right mono"><strong style="color:#be123c;">Rp {{ number_format($inv->remaining_amount, 0, ',', '.') }}</strong></td>
                        <td>
                            <div>Tempo: {{ $inv->due_date ? $inv->due_date->format('d/m/Y') : '-' }}</div>
                            @if($inv->promise_date)
                                <div style="color:#6d28d9;font-weight:bold;font-size:7.8px;">Janji: {{ $inv->promise_date->format('d/m/Y') }}</div>
                            @endif
                        </td>
                        <td>
                            <div style="height:26px;border-bottom:1px dotted #94a3b8;margin-bottom:2px;"></div>
                            <div style="font-size:7.2px;color:#64748b;text-align:center;">Nominal / Paraf Reseller</div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="9" class="text-center" style="padding:18px;color:#64748b;">Tidak ada tagihan kasbon reseller untuk filter ini.</td>
                    </tr>
                @endforelse
            </tbody>
            @if($invoices->isNotEmpty())
                <tfoot>
                    <tr class="tfoot-row">
                        <td colspan="4" class="text-right">TOTAL ({{ $invoices->count() }} TAGIHAN)</td>
                        <td class="text-right mono">Rp {{ number_format($sumAmount, 0, ',', '.') }}</td>
                        <td class="text-right mono">Rp {{ number_format($sumVerified, 0, ',', '.') }}</td>
                        <td class="text-right mono" style="color:#be123c;">Rp {{ number_format($sumRemaining, 0, ',', '.') }}</td>
                        <td colspan="2"></td>
                    </tr>
                </tfoot>
            @endif
        </table>
    @endif

    <table class="sign-table">
        <tr>
            <td>
                <div>Dibuat Oleh / Petugas Penagih,</div>
                <div class="sign-space"></div>
                <div class="sign-line">{{ $collectorName }}</div>
            </td>
            <td>
                <div>Diperiksa Oleh / Admin Keuangan,</div>
                <div class="sign-space"></div>
                <div class="sign-line">( ............................................ )</div>
            </td>
            <td>
                <div>Disetujui Oleh / Pimpinan,</div>
                <div class="sign-space"></div>
                <div class="sign-line">( ............................................ )</div>
            </td>
        </tr>
    </table>
</div>
</body>
</html>
