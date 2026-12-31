@php
    $customer = $invoice->customer ?? null;
    $paymentsCollection = collect($invoice->payments ?? []);
    $verifiedPaid = (float) ($paymentsCollection->count() > 0
        ? $paymentsCollection->where('status', 'verified')->sum('amount')
        : ($invoice->total_paid ?? 0));
    $pendingPaid = (float) ($paymentsCollection->count() > 0
        ? $paymentsCollection->where('status', 'pending')->sum('amount')
        : 0);
    $totalAmount = (float) ($invoice->amount ?? 0);
    $discountAmount = (float) ($invoice->discount_amount ?? 0);
    $discountReason = trim((string) ($invoice->discount_reason ?? ''));
    $grossAmount = $discountAmount > 0
        ? (float) ($invoice->original_amount ?: ($totalAmount + $discountAmount))
        : $totalAmount;
    $remaining = max(0, $totalAmount - $verifiedPaid);

    $taxPpn = (float) ($customer->tax_ppn ?? \App\Models\Setting::get('tax_ppn', '0'));
    $subtotal = $grossAmount;
    $taxAmount = 0;
    if ($taxPpn > 0) {
        $subtotal = round($grossAmount / (1 + ($taxPpn / 100)));
        $taxAmount = $grossAmount - $subtotal;
    }

    $banks = $banks ?? (json_decode(\App\Models\Setting::get('payment_banks', '[]'), true) ?: []);
    $activeTemplate = \App\Http\Controllers\SettingController::resolveInvoiceTemplate($template ?? null);

    $isPaid = (($invoice->status ?? '') === 'paid' || ($totalAmount > 0 && $remaining <= 0));
    $isPartial = (!$isPaid && (($invoice->status ?? '') === 'partial' || $verifiedPaid > 0));
    $statusLabel = $isPaid ? 'LUNAS' : ($isPartial ? 'BAYAR SEBAGIAN' : 'BELUM LUNAS');
    $docTitle = $isPaid ? 'KWITANSI PEMBAYARAN' : 'INVOICE TAGIHAN';

    $lastPayment = $paymentsCollection->where('status', 'verified')->sortByDesc('payment_date')->first()
        ?? $paymentsCollection->sortByDesc('payment_date')->first();
    $isCustomerView = !empty($isCustomerPortal) || (auth()->check() && strtolower((string) (auth()->user()->role ?? '')) === 'customer');
    $collectorName = $lastPayment?->collector?->name
        ?? ($isCustomerView ? 'Admin Billing' : (auth()->user()->name ?? 'Admin Billing'));

    $issuedDateStr = !empty($invoice->issued_date)
        ? \Carbon\Carbon::parse($invoice->issued_date)->translatedFormat('d F Y')
        : (!empty($invoice->created_at) ? \Carbon\Carbon::parse($invoice->created_at)->translatedFormat('d F Y') : '-');
    $dueDateStr = !empty($invoice->due_date)
        ? \Carbon\Carbon::parse($invoice->due_date)->translatedFormat('d F Y')
        : '-';
    $promiseDateStr = (!empty($invoice->promise_date) && !$isPaid)
        ? \Carbon\Carbon::parse($invoice->promise_date)->translatedFormat('d F Y')
        : null;

    $companyName = $company['name'] ?? config('app.name', 'VIZBILL');
    $areaName = $customer?->areaModel?->name ?? ($customer?->area ?? '-');
    $packageName = $customer?->package?->name ?? 'Paket Internet Reguler';
    $packageSpeed = $customer?->package?->speed_mbps ?? null;
    $billingModeLabel = (!empty($invoice->is_prorata) || ($invoice->billing_type ?? '') === 'prorata') ? 'Tagihan Prorata' : 'Langganan Bulanan';
    $verifyHash = strtoupper(substr(md5(($invoice->invoice_number ?? 'INV') . '|' . $totalAmount), 0, 10));

    $palettes = [
        'executive_indigo' => [
            'headerBg' => '#1e1b4b', 'headerText' => '#ffffff', 'headerSub' => '#c7d2fe', 'headerBorder' => '#4338ca',
            'accent' => '#4338ca', 'accentSoft' => '#eef2ff', 'accentBorder' => '#c7d2fe',
            'thBg' => '#eef2ff', 'thText' => '#312e81', 'cardBg' => '#f8fafc', 'cardBorder' => '#e2e8f0',
            'totalBg' => '#1e1b4b', 'totalText' => '#ffffff', 'font' => 'DejaVu Sans, Helvetica, Arial, sans-serif',
        ],
        'emerald_fintech' => [
            'headerBg' => '#065f46', 'headerText' => '#ffffff', 'headerSub' => '#a7f3d0', 'headerBorder' => '#10b981',
            'accent' => '#059669', 'accentSoft' => '#ecfdf5', 'accentBorder' => '#a7f3d0',
            'thBg' => '#ecfdf5', 'thText' => '#065f46', 'cardBg' => '#f7fcfa', 'cardBorder' => '#d1fae5',
            'totalBg' => '#065f46', 'totalText' => '#ffffff', 'font' => 'DejaVu Sans, Helvetica, Arial, sans-serif',
        ],
        'obsidian_gold' => [
            'headerBg' => '#11141c', 'headerText' => '#f8e7b5', 'headerSub' => '#cbd5e1', 'headerBorder' => '#d4af37',
            'accent' => '#9a6e14', 'accentSoft' => '#fdfaf0', 'accentBorder' => '#ead79c',
            'thBg' => '#141821', 'thText' => '#f3d78a', 'cardBg' => '#fcfbf7', 'cardBorder' => '#e9dec2',
            'totalBg' => '#11141c', 'totalText' => '#f8e7b5', 'font' => 'DejaVu Sans, Helvetica, Arial, sans-serif',
        ],
        'royal_violet' => [
            'headerBg' => '#3b0764', 'headerText' => '#ffffff', 'headerSub' => '#e9d5ff', 'headerBorder' => '#7c3aed',
            'accent' => '#7c3aed', 'accentSoft' => '#f5f3ff', 'accentBorder' => '#ddd6fe',
            'thBg' => '#f5f3ff', 'thText' => '#5b21b6', 'cardBg' => '#faf8ff', 'cardBorder' => '#e9d5ff',
            'totalBg' => '#3b0764', 'totalText' => '#ffffff', 'font' => 'DejaVu Sans, Helvetica, Arial, sans-serif',
        ],
        'ocean_corporate' => [
            'headerBg' => '#ffffff', 'headerText' => '#0f172a', 'headerSub' => '#475569', 'headerBorder' => '#1d4ed8',
            'accent' => '#1d4ed8', 'accentSoft' => '#eff6ff', 'accentBorder' => '#bfdbfe',
            'thBg' => '#0f294a', 'thText' => '#ffffff', 'cardBg' => '#f8fbff', 'cardBorder' => '#dbeafe',
            'totalBg' => '#0f294a', 'totalText' => '#ffffff', 'font' => 'DejaVu Sans, Helvetica, Arial, sans-serif',
        ],
        'nordic_minimal' => [
            'headerBg' => '#ffffff', 'headerText' => '#0f172a', 'headerSub' => '#64748b', 'headerBorder' => '#0f172a',
            'accent' => '#0f172a', 'accentSoft' => '#f8fafc', 'accentBorder' => '#cbd5e1',
            'thBg' => '#f8fafc', 'thText' => '#0f172a', 'cardBg' => '#ffffff', 'cardBorder' => '#e2e8f0',
            'totalBg' => '#0f172a', 'totalText' => '#ffffff', 'font' => 'DejaVu Sans, Helvetica, Arial, sans-serif',
        ],
        'warm_ivory' => [
            'headerBg' => '#f8f2e6', 'headerText' => '#2a1d11', 'headerSub' => '#6b543c', 'headerBorder' => '#d9b982',
            'accent' => '#b45309', 'accentSoft' => '#fef9ef', 'accentBorder' => '#ead7b7',
            'thBg' => '#f6efe2', 'thText' => '#47321d', 'cardBg' => '#fcf9f3', 'cardBorder' => '#e8dac2',
            'totalBg' => '#3b2614', 'totalText' => '#fef3c7', 'font' => 'DejaVu Sans, Helvetica, Arial, sans-serif',
        ],
    ];
    $p = $palettes[$activeTemplate] ?? $palettes['executive_indigo'];

    // Adaptive transparent logo recoloring for DomPDF (since DomPDF ignores CSS filter)
    $renderedLogo = $logoBase64 ?? null;
    if (!empty($renderedLogo) && extension_loaded('gd') && str_starts_with($renderedLogo, 'data:image/')) {
        try {
            $commaPos = strpos($renderedLogo, ',');
            $rawImgBytes = $commaPos !== false ? base64_decode(substr($renderedLogo, $commaPos + 1), true) : false;
            if ($rawImgBytes !== false) {
                $srcImg = @imagecreatefromstring($rawImgBytes);
                if ($srcImg !== false) {
                    $srcW = imagesx($srcImg);
                    $srcH = imagesy($srcImg);
                    // Only recolor when image actually has transparent corners (PNG/WebP with alpha)
                    $c0 = imagecolorsforindex($srcImg, imagecolorat($srcImg, 0, 0));
                    $c1 = imagecolorsforindex($srcImg, imagecolorat($srcImg, max(0, $srcW - 1), 0));
                    $hasTransparentBg = ($c0['alpha'] >= 100 && $c1['alpha'] >= 100);

                    if ($hasTransparentBg) {
                        $maxW = 360;
                        $dstW = $srcW > $maxW ? $maxW : $srcW;
                        $dstH = $srcW > $maxW ? max(1, (int) round($srcH * ($maxW / $srcW))) : $srcH;

                        $workImg = imagecreatetruecolor($dstW, $dstH);
                        imagealphablending($workImg, false);
                        imagesavealpha($workImg, true);
                        $clear = imagecolorallocatealpha($workImg, 0, 0, 0, 127);
                        imagefilledrectangle($workImg, 0, 0, $dstW, $dstH, $clear);
                        imagecopyresampled($workImg, $srcImg, 0, 0, 0, 0, $dstW, $dstH, $srcW, $srcH);

                        $targetHex = $activeTemplate === 'thermal_pro'
                            ? '#000000'
                            : ($activeTemplate === 'ocean_corporate' ? '#0f294a' : ($p['headerText'] ?? '#ffffff'));
                        $hexClean = ltrim($targetHex, '#');
                        $tr = hexdec(substr($hexClean, 0, 2));
                        $tg = hexdec(substr($hexClean, 2, 2));
                        $tb = hexdec(substr($hexClean, 4, 2));

                        for ($y = 0; $y < $dstH; $y++) {
                            for ($x = 0; $x < $dstW; $x++) {
                                $rgba = imagecolorsforindex($workImg, imagecolorat($workImg, $x, $y));
                                if ($rgba['alpha'] < 127) {
                                    $col = imagecolorallocatealpha($workImg, $tr, $tg, $tb, $rgba['alpha']);
                                    imagesetpixel($workImg, $x, $y, $col);
                                }
                            }
                        }

                        ob_start();
                        imagepng($workImg, null, 6);
                        $tintedPng = ob_get_clean();
                        imagedestroy($workImg);

                        if (!empty($tintedPng)) {
                            $renderedLogo = 'data:image/png;base64,' . base64_encode($tintedPng);
                        }
                    }
                    imagedestroy($srcImg);
                }
            }
        } catch (\Throwable $e) {
            // Fallback to original $logoBase64 safely
        }
    }
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>{{ $docTitle }} #{{ $invoice->invoice_number }}</title>
    <style>
        @page {
            @if($activeTemplate === 'thermal_pro')
                margin: 2.5mm 3mm;
            @elseif(($paper ?? 'a4') === 'a5')
                size: A5 portrait;
                margin: 4mm 5mm;
            @else
                size: A4 portrait;
                margin: 7mm 9mm;
            @endif
        }
        * { box-sizing: border-box; }
        body {
            font-family: {{ $activeTemplate === 'thermal_pro' ? 'DejaVu Sans Mono, Courier, monospace' : $p['font'] }};
            font-size: {{ $activeTemplate === 'thermal_pro' ? '8.5px' : (($paper ?? 'a4') === 'a5' ? '7.4px' : '9.2px') }};
            line-height: {{ ($paper ?? 'a4') === 'a5' ? '1.22' : '1.32' }};
            color: #1e293b;
            margin: 0;
            padding: 0;
            background: #ffffff;
        }
        table { width: 100%; border-collapse: collapse; }
        .mono { font-family: DejaVu Sans Mono, Courier, monospace; }
        .text-right { text-align: right; }
        .text-center { text-align: center; }
        .fw-bold { font-weight: bold; }

        /* Header */
        .hero-box {
            background: {{ $p['headerBg'] }};
            color: {{ $p['headerText'] }};
            border-bottom: 2px solid {{ $p['headerBorder'] }};
            padding: {{ ($paper ?? 'a4') === 'a5' ? '7px 10px' : '11px 14px' }};
            margin-bottom: {{ ($paper ?? 'a4') === 'a5' ? '5px' : '9px' }};
        }
        .company-title {
            font-size: {{ ($paper ?? 'a4') === 'a5' ? '11px' : '14.5px' }};
            font-weight: bold;
            color: {{ $p['headerText'] }};
            margin: 0 0 1px 0;
        }
        .company-sub {
            font-size: {{ ($paper ?? 'a4') === 'a5' ? '6.6px' : '8.2px' }};
            color: {{ $p['headerSub'] }};
            line-height: 1.25;
        }
        .badge {
            display: inline-block;
            padding: {{ ($paper ?? 'a4') === 'a5' ? '1.5px 6px' : '2px 8px' }};
            border-radius: 10px;
            font-size: {{ ($paper ?? 'a4') === 'a5' ? '6.8px' : '8px' }};
            font-weight: bold;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        .badge-paid { background: #10b981; color: #ffffff; }
        .badge-partial { background: #f59e0b; color: #ffffff; }
        .badge-unpaid { background: #ef4444; color: #ffffff; }

        /* KPI Row */
        .kpi-table { margin-bottom: {{ ($paper ?? 'a4') === 'a5' ? '5px' : '9px' }}; }
        .kpi-cell {
            background: {{ $p['accentSoft'] }};
            border: 1px solid {{ $p['accentBorder'] }};
            padding: {{ ($paper ?? 'a4') === 'a5' ? '4px 6px' : '6px 9px' }};
            vertical-align: top;
        }
        .kpi-label {
            font-size: {{ ($paper ?? 'a4') === 'a5' ? '6.4px' : '7.5px' }};
            font-weight: bold;
            text-transform: uppercase;
            color: #64748b;
            margin-bottom: 1px;
        }
        .kpi-val {
            font-size: {{ ($paper ?? 'a4') === 'a5' ? '8.6px' : '11px' }};
            font-weight: bold;
            color: #0f172a;
        }

        /* Info Cards */
        .card-cell {
            background: {{ $p['cardBg'] }};
            border: 1px solid {{ $p['cardBorder'] }};
            padding: {{ ($paper ?? 'a4') === 'a5' ? '5px 7px' : '8px 10px' }};
            vertical-align: top;
        }
        .eyebrow {
            font-size: {{ ($paper ?? 'a4') === 'a5' ? '6.8px' : '7.8px' }};
            font-weight: bold;
            text-transform: uppercase;
            letter-spacing: 0.4px;
            color: {{ $p['accent'] }};
            border-bottom: 1px solid {{ $p['cardBorder'] }};
            padding-bottom: 2px;
            margin-bottom: 3px;
        }
        .meta-inner td {
            padding: {{ ($paper ?? 'a4') === 'a5' ? '1px 0' : '1.5px 0' }};
            font-size: {{ ($paper ?? 'a4') === 'a5' ? '7px' : '8.8px' }};
            vertical-align: top;
        }
        .meta-lbl { color: #64748b; font-weight: bold; width: 39%; }
        .meta-val { color: #0f172a; }

        /* Items Table */
        .items-table { margin: {{ ($paper ?? 'a4') === 'a5' ? '5px 0' : '9px 0' }}; }
        .items-table th {
            background: {{ $p['thBg'] }};
            color: {{ $p['thText'] }};
            font-size: {{ ($paper ?? 'a4') === 'a5' ? '6.8px' : '8px' }};
            font-weight: bold;
            text-transform: uppercase;
            padding: {{ ($paper ?? 'a4') === 'a5' ? '4px 6px' : '6px 9px' }};
            border: 1px solid {{ $p['cardBorder'] }};
            text-align: left;
        }
        .items-table td {
            padding: {{ ($paper ?? 'a4') === 'a5' ? '4px 6px' : '7px 9px' }};
            border: 1px solid {{ $p['cardBorder'] }};
            font-size: {{ ($paper ?? 'a4') === 'a5' ? '7.3px' : '9.2px' }};
            vertical-align: top;
        }

        /* Totals */
        .totals-box {
            border: 1px solid {{ $p['cardBorder'] }};
        }
        .totals-box td {
            padding: {{ ($paper ?? 'a4') === 'a5' ? '2.5px 6px' : '4.5px 9px' }};
            border-bottom: 1px solid #eef2f6;
            font-size: {{ ($paper ?? 'a4') === 'a5' ? '7.2px' : '9px' }};
        }
        .totals-grand td {
            background: {{ $p['totalBg'] }};
            color: {{ $p['totalText'] }};
            font-size: {{ ($paper ?? 'a4') === 'a5' ? '8.4px' : '10.5px' }};
            font-weight: bold;
            padding: {{ ($paper ?? 'a4') === 'a5' ? '5px 6px' : '7px 9px' }};
            border: none;
        }
        .stamp {
            display: inline-block;
            margin-top: {{ ($paper ?? 'a4') === 'a5' ? '4px' : '8px' }};
            padding: {{ ($paper ?? 'a4') === 'a5' ? '2.5px 8px' : '5px 14px' }};
            border: 1.5px solid;
            font-size: {{ ($paper ?? 'a4') === 'a5' ? '7.5px' : '10px' }};
            font-weight: bold;
            letter-spacing: 1px;
            text-transform: uppercase;
        }
        .stamp-paid { border-color: #10b981; color: #047857; background: #ecfdf5; }
        .stamp-partial { border-color: #f59e0b; color: #b45309; background: #fffbeb; }
        .stamp-unpaid { border-color: #ef4444; color: #b91c1c; background: #fef2f2; }

        .history-table { margin-top: 6px; }
        .history-table th {
            background: {{ $p['cardBg'] }};
            color: #475569;
            font-size: 8.2px;
            font-weight: bold;
            text-transform: uppercase;
            padding: 5px 8px;
            border: 1px solid {{ $p['cardBorder'] }};
            text-align: left;
        }
        .history-table td {
            padding: 5px 8px;
            border: 1px solid {{ $p['cardBorder'] }};
            font-size: 8.8px;
        }

        .sign-table { margin-top: {{ ($paper ?? 'a4') === 'a5' ? '6px' : '12px' }}; page-break-inside: avoid; }
        .sign-table td { width: 50%; text-align: center; vertical-align: top; font-size: {{ ($paper ?? 'a4') === 'a5' ? '7px' : '8.8px' }}; }
        .sign-space { height: {{ ($paper ?? 'a4') === 'a5' ? '16px' : '30px' }}; }
        .sign-line {
            display: inline-block;
            min-width: {{ ($paper ?? 'a4') === 'a5' ? '110px' : '140px' }};
            border-top: 1px solid #334155;
            padding-top: 2px;
            font-weight: bold;
            color: #0f172a;
        }
        .footer-bar {
            margin-top: {{ ($paper ?? 'a4') === 'a5' ? '5px' : '10px' }};
            border-top: 1px dashed #cbd5e1;
            padding-top: 4px;
            font-size: {{ ($paper ?? 'a4') === 'a5' ? '6.6px' : '7.5px' }};
            color: #64748b;
        }
    </style>
</head>
<body>
    @if($activeTemplate === 'thermal_pro')
        <!-- ══ THERMAL POS PDF (80mm) ══ -->
        <div class="text-center" style="margin-bottom: 6px;">
            @if(!empty($renderedLogo))
                <img src="{{ $renderedLogo }}" alt="Logo" style="max-height: 34px; max-width: 140px; margin-bottom: 4px;"><br>
            @endif
            <div style="font-size: 11px; font-weight: bold; text-transform: uppercase;">{{ $companyName }}</div>
            <div style="font-size: 7.8px; color: #334155;">{{ $company['address'] ?? '' }}</div>
            @if(!empty($company['phone']))
                <div style="font-size: 7.8px; color: #334155;">WA/Telp: {{ $company['phone'] }}</div>
            @endif
            <div style="display: inline-block; margin-top: 4px; padding: 2px 8px; border: 1.5px solid #0f172a; font-weight: bold; font-size: 9px;">{{ $statusLabel }}</div>
        </div>

        <div style="border-top: 1.5px solid #0f172a; margin: 6px 0;"></div>

        <table>
            <tr><td>No. Inv</td><td class="text-right fw-bold">#{{ $invoice->invoice_number }}</td></tr>
            <tr><td>Periode</td><td class="text-right">{{ $invoice->period_label ?? '-' }}</td></tr>
            <tr><td>Terbit</td><td class="text-right">{{ $issuedDateStr }}</td></tr>
            <tr><td>Tempo</td><td class="text-right fw-bold">{{ $dueDateStr }}</td></tr>
        </table>

        <div style="border-top: 1px dashed #475569; margin: 6px 0;"></div>

        <table>
            <tr><td>Pelanggan</td><td class="text-right fw-bold">{{ $customer?->name ?? 'Pelanggan' }}</td></tr>
            <tr><td>ID Pel.</td><td class="text-right">{{ $customer?->customer_code ?? '-' }}</td></tr>
            <tr><td>Wilayah</td><td class="text-right">{{ $areaName }}</td></tr>
        </table>

        <div style="border-top: 1px dashed #475569; margin: 6px 0;"></div>

        <div class="fw-bold">{{ $packageName }}@if($packageSpeed) ({{ $packageSpeed }} Mbps)@endif</div>
        <div style="font-size: 7.8px; color: #475569; margin-bottom: 4px;">{{ $billingModeLabel }}</div>
        <table>
            <tr><td>Subtotal</td><td class="text-right">Rp {{ number_format($subtotal, 0, ',', '.') }}</td></tr>
            @if($taxPpn > 0)
                <tr><td>PPN ({{ $taxPpn }}%)</td><td class="text-right">Rp {{ number_format($taxAmount, 0, ',', '.') }}</td></tr>
            @endif
            @if($discountAmount > 0)
                <tr style="color: #047857; font-weight: bold;">
                    <td>Diskon{{ $discountReason !== '' ? ' (' . \Illuminate\Support\Str::limit($discountReason, 20) . ')' : '' }}</td>
                    <td class="text-right">-Rp {{ number_format($discountAmount, 0, ',', '.') }}</td>
                </tr>
            @endif
            <tr><td class="fw-bold" style="font-size: 10px; padding-top: 3px;">TOTAL</td><td class="text-right fw-bold" style="font-size: 10px; padding-top: 3px;">Rp {{ number_format($totalAmount, 0, ',', '.') }}</td></tr>
            <tr><td>Terbayar</td><td class="text-right">Rp {{ number_format($verifiedPaid, 0, ',', '.') }}</td></tr>
            <tr><td class="fw-bold">SISA</td><td class="text-right fw-bold">Rp {{ number_format($remaining, 0, ',', '.') }}</td></tr>
        </table>

        @if(!empty($banks) && !$isPaid)
            <div style="border-top: 1px dashed #475569; margin: 6px 0;"></div>
            <div class="fw-bold" style="font-size: 8px; margin-bottom: 2px;">TRANSFER RESMI:</div>
            @foreach(array_slice($banks, 0, 2) as $bank)
                <div style="font-size: 8px; margin-bottom: 2px;">
                    <strong>{{ $bank['bank_name'] ?? $bank['name'] ?? 'BANK' }}</strong> {{ $bank['account_number'] ?? $bank['number'] ?? '-' }}<br>
                    a.n {{ $bank['account_name'] ?? $bank['holder'] ?? '-' }}
                </div>
            @endforeach
        @endif

        <div style="border-top: 1.5px solid #0f172a; margin: 7px 0;"></div>
        <div class="text-center" style="font-size: 7.8px; color: #334155;">
            Kasir: <strong>{{ $collectorName }}</strong><br>
            Cetak: {{ now()->format('d/m/Y H:i') }} WIB<br>
            Verifikasi: <strong>{{ $verifyHash }}</strong><br>
            Terima kasih atas kepercayaan Anda.
        </div>
    @else
        <!-- ══ EXECUTIVE A4 PDF (MATCHES ACTIVE TEMPLATE) ══ -->
        <div class="hero-box">
            <table>
                <tr>
                    <td style="width: 65%; vertical-align: middle;">
                        <table>
                            <tr>
                                @if(!empty($renderedLogo))
                                    <td style="width: 1%; padding-right: 14px; vertical-align: middle;">
                                        <img src="{{ $renderedLogo }}" alt="Logo" style="max-width: 155px; max-height: 44px; display: block;">
                                    </td>
                                @endif
                                <td style="vertical-align: middle;">
                                    <div class="company-title">{{ $companyName }}</div>
                                    <div class="company-sub">
                                        {{ $company['address'] ?? 'Layanan Akses Internet Fiber Optik Cepat & Stabil' }}<br>
                                        @if(!empty($company['phone'])) Telp/WA: {{ $company['phone'] }} @endif
                                        @if(!empty($company['email'])) | {{ $company['email'] }} @endif
                                    </div>
                                </td>
                            </tr>
                        </table>
                    </td>
                    <td style="width: 35%; text-align: right; vertical-align: middle;">
                        <div style="font-size: 8.5px; font-weight: bold; letter-spacing: 1px; color: {{ $p['headerSub'] }}; text-transform: uppercase;">
                            {{ $docTitle }}
                        </div>
                        <div class="mono fw-bold" style="font-size: 15px; color: {{ $p['headerText'] }}; margin: 2px 0 6px 0;">
                            #{{ $invoice->invoice_number }}
                        </div>
                        <span class="badge {{ $isPaid ? 'badge-paid' : ($isPartial ? 'badge-partial' : 'badge-unpaid') }}">
                            {{ $statusLabel }}
                        </span>
                    </td>
                </tr>
            </table>
        </div>

        <!-- KPI STRIP -->
        <table class="kpi-table">
            <tr>
                <td class="kpi-cell" style="width: 32%;">
                    <div class="kpi-label">Periode Layanan</div>
                    <div class="kpi-val" style="color: {{ $p['accent'] }};">{{ $invoice->period_label ?? '-' }}</div>
                </td>
                <td style="width: 2%;"></td>
                <td class="kpi-cell" style="width: 32%;">
                    <div class="kpi-label">Jatuh Tempo</div>
                    <div class="kpi-val" style="color: {{ $isPaid ? '#059669' : '#dc2626' }};">{{ $dueDateStr }}</div>
                </td>
                <td style="width: 2%;"></td>
                <td class="kpi-cell" style="width: 32%;">
                    <div class="kpi-label">{{ $isPaid ? 'Total Terbayar' : 'Sisa Tagihan' }}</div>
                    <div class="kpi-val mono" style="color: {{ $isPaid ? '#059669' : '#dc2626' }};">
                        Rp {{ number_format($isPaid ? $totalAmount : $remaining, 0, ',', '.') }}
                    </div>
                </td>
            </tr>
        </table>

        <!-- CUSTOMER & META -->
        <table>
            <tr>
                <td class="card-cell" style="width: 52%;">
                    <div class="eyebrow">Ditagihkan Kepada</div>
                    <table class="meta-inner">
                        <tr><td class="meta-lbl">Pelanggan</td><td class="meta-val fw-bold">{{ $customer?->name ?? 'Pelanggan' }}</td></tr>
                        <tr><td class="meta-lbl">ID Pelanggan</td><td class="meta-val mono fw-bold" style="color: {{ $p['accent'] }};">{{ $customer?->customer_code ?? '-' }}</td></tr>
                        <tr><td class="meta-lbl">Telepon / WA</td><td class="meta-val">{{ $customer?->phone ?? '-' }}</td></tr>
                        <tr><td class="meta-lbl">Wilayah / Area</td><td class="meta-val">{{ $areaName }}</td></tr>
                        <tr><td class="meta-lbl">Alamat</td><td class="meta-val">{{ $customer?->address ?? '-' }}</td></tr>
                    </table>
                </td>
                <td style="width: 2%;"></td>
                <td class="card-cell" style="width: 46%;">
                    <div class="eyebrow">Informasi Dokumen</div>
                    <table class="meta-inner">
                        <tr><td class="meta-lbl">Nomor Invoice</td><td class="meta-val mono fw-bold">{{ $invoice->invoice_number }}</td></tr>
                        <tr><td class="meta-lbl">Tanggal Terbit</td><td class="meta-val">{{ $issuedDateStr }}</td></tr>
                        <tr><td class="meta-lbl">Batas Bayar</td><td class="meta-val fw-bold" style="color: {{ $isPaid ? '#059669' : '#dc2626' }};">{{ $dueDateStr }}</td></tr>
                        @if($promiseDateStr)
                            <tr><td class="meta-lbl">Janji Bayar</td><td class="meta-val fw-bold" style="color: #7c3aed;">{{ $promiseDateStr }}</td></tr>
                        @endif
                        @if($lastPayment)
                            <tr><td class="meta-lbl">Tgl Pembayaran</td><td class="meta-val fw-bold" style="color: #059669;">{{ \Carbon\Carbon::parse($lastPayment->payment_date)->format('d/m/Y') }} ({{ strtoupper($lastPayment->payment_method ?? 'CASH') }})</td></tr>
                        @endif
                        <tr><td class="meta-lbl">Kode Verifikasi</td><td class="meta-val mono fw-bold">{{ $verifyHash }}</td></tr>
                    </table>
                </td>
            </tr>
        </table>

        <!-- ITEMS TABLE -->
        <table class="items-table">
            <thead>
                <tr>
                    <th style="width: 7%;" class="text-center">No</th>
                    <th style="width: 51%;">Deskripsi Layanan</th>
                    <th style="width: 20%;">Periode</th>
                    <th style="width: 22%;" class="text-right">Jumlah (Rp)</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td class="text-center mono fw-bold">01</td>
                    <td>
                        <div class="fw-bold" style="color: #0f172a;">
                            {{ $packageName }}@if($packageSpeed) ({{ $packageSpeed }} Mbps)@endif
                        </div>
                        <div style="font-size: 8.5px; color: #64748b; margin-top: 2px;">
                            {{ $billingModeLabel }}
                            @if(!empty($invoice->notes)) &middot; {{ $invoice->notes }} @endif
                        </div>
                    </td>
                    <td>{{ $invoice->period_label ?? '-' }}</td>
                    <td class="text-right mono fw-bold">Rp {{ number_format($subtotal, 0, ',', '.') }}</td>
                </tr>
                @if($taxPpn > 0)
                    <tr>
                        <td class="text-center mono fw-bold">02</td>
                        <td>Pajak Pertambahan Nilai (PPN {{ $taxPpn }}%)</td>
                        <td>{{ $invoice->period_label ?? '-' }}</td>
                        <td class="text-right mono">Rp {{ number_format($taxAmount, 0, ',', '.') }}</td>
                    </tr>
                @endif
            </tbody>
        </table>

        <!-- BANKS & TOTALS -->
        <table>
            <tr>
                <td style="width: 52%; padding-right: 10px; vertical-align: top;">
                    @if(!empty($banks) && count($banks) > 0)
                        <div class="card-cell">
                            <div class="eyebrow">Rekening Transfer Resmi</div>
                            <table>
                                @foreach($banks as $bank)
                                    <tr>
                                        <td style="padding: 3px 0; font-weight: bold; width: 28%; color: {{ $p['accent'] }}; font-size: 9px;">{{ $bank['bank_name'] ?? $bank['name'] ?? 'BANK' }}</td>
                                        <td class="mono fw-bold" style="padding: 3px 0; width: 38%; font-size: 9.5px;">{{ $bank['account_number'] ?? $bank['number'] ?? '-' }}</td>
                                        <td style="padding: 3px 0; color: #475569; font-size: 8.5px;">a.n {{ $bank['account_name'] ?? $bank['holder'] ?? '-' }}</td>
                                    </tr>
                                @endforeach
                            </table>
                        </div>
                    @endif

                    <div class="stamp {{ $isPaid ? 'stamp-paid' : ($isPartial ? 'stamp-partial' : 'stamp-unpaid') }}">
                        {{ $isPaid ? 'LUNAS / TERVERIFIKASI' : ($isPartial ? 'BAYAR SEBAGIAN' : 'MENUNGGU PEMBAYARAN') }}
                    </div>
                </td>
                <td style="width: 48%; vertical-align: top;">
                    <table class="totals-box">
                        <tr>
                            <td style="color: #475569;">Subtotal</td>
                            <td class="text-right mono fw-bold">Rp {{ number_format($subtotal, 0, ',', '.') }}</td>
                        </tr>
                        @if($taxPpn > 0)
                            <tr>
                                <td style="color: #475569;">PPN ({{ $taxPpn }}%)</td>
                                <td class="text-right mono fw-bold">Rp {{ number_format($taxAmount, 0, ',', '.') }}</td>
                            </tr>
                        @endif
                        @if($discountAmount > 0)
                            <tr>
                                <td style="color: #047857; font-weight: bold;">Diskon{{ $discountReason !== '' ? ' (' . $discountReason . ')' : '' }}</td>
                                <td class="text-right mono fw-bold" style="color: #047857;">- Rp {{ number_format($discountAmount, 0, ',', '.') }}</td>
                            </tr>
                        @endif
                        @if($verifiedPaid > 0)
                            <tr>
                                <td style="color: #059669; font-weight: bold;">Sudah Dibayar (Valid)</td>
                                <td class="text-right mono fw-bold" style="color: #059669;">- Rp {{ number_format($verifiedPaid, 0, ',', '.') }}</td>
                            </tr>
                        @endif
                        @if($pendingPaid > 0)
                            <tr>
                                <td style="color: #d97706; font-weight: bold;">Menunggu Validasi</td>
                                <td class="text-right mono fw-bold" style="color: #d97706;">Rp {{ number_format($pendingPaid, 0, ',', '.') }}</td>
                            </tr>
                        @endif
                        <tr class="totals-grand">
                            <td>TOTAL TAGIHAN</td>
                            <td class="text-right mono">Rp {{ number_format($totalAmount, 0, ',', '.') }}</td>
                        </tr>
                        <tr style="background: {{ $remaining > 0 ? '#fef2f2' : '#ecfdf5' }};">
                            <td style="font-weight: bold; color: {{ $remaining > 0 ? '#b91c1c' : '#047857' }};">
                                {{ $remaining > 0 ? 'Sisa Harus Dibayar' : 'Status Pembayaran' }}
                            </td>
                            <td class="text-right mono fw-bold" style="color: {{ $remaining > 0 ? '#b91c1c' : '#047857' }};">
                                {{ $remaining > 0 ? 'Rp ' . number_format($remaining, 0, ',', '.') : 'LUNAS (Rp 0)' }}
                            </td>
                        </tr>
                    </table>
                </td>
            </tr>
        </table>

        <!-- PAYMENT HISTORY -->
        @if($paymentsCollection->count() > 0)
            <div style="margin-top: 12px;">
                <div style="font-size: 9px; font-weight: bold; text-transform: uppercase; color: #475569; margin-bottom: 4px;">
                    Riwayat Penerimaan Pembayaran Tagihan Ini
                </div>
                <table class="history-table">
                    <thead>
                        <tr>
                            <th style="width: 6%;" class="text-center">No</th>
                            <th style="width: 18%;">Tanggal</th>
                            <th style="width: 17%;">Metode</th>
                            <th style="width: 25%;">Petugas / Kasir</th>
                            <th style="width: 14%;" class="text-center">Status</th>
                            <th style="width: 20%;" class="text-right">Nominal</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($paymentsCollection as $idx => $pay)
                            <tr>
                                <td class="text-center mono">{{ $idx + 1 }}</td>
                                <td>{{ !empty($pay->payment_date) ? \Carbon\Carbon::parse($pay->payment_date)->format('d/m/Y') : '-' }}</td>
                                <td class="fw-bold" style="text-transform: uppercase;">{{ $pay->payment_method ?? 'CASH' }}</td>
                                <td>{{ $pay->collector?->name ?? 'Sistem / Kasir' }}</td>
                                <td class="text-center fw-bold" style="color: {{ ($pay->status ?? '') === 'verified' ? '#059669' : '#d97706' }};">
                                    {{ ($pay->status ?? '') === 'verified' ? 'VALID' : 'PENDING' }}
                                </td>
                                <td class="text-right mono fw-bold">Rp {{ number_format((float)$pay->amount, 0, ',', '.') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        <!-- SIGNATURES -->
        <table class="sign-table">
            <tr>
                <td>
                    <div>Pelanggan / Penyetor,</div>
                    <div class="sign-space"></div>
                    <div class="sign-line">{{ $customer?->name ?? 'Pelanggan' }}</div>
                    <div style="font-size: 8px; color: #64748b; margin-top: 2px;">Pelanggan Layanan Internet</div>
                </td>
                <td>
                    <div>{{ now()->translatedFormat('d F Y') }} &middot; Petugas / Kasir,</div>
                    <div class="sign-space"></div>
                    <div class="sign-line">{{ $collectorName }}</div>
                    <div style="font-size: 8px; color: #64748b; margin-top: 2px;">{{ $companyName }}</div>
                </td>
            </tr>
        </table>

        <div class="footer-bar">
            <table>
                <tr>
                    <td>Dokumen sah diterbitkan oleh sistem billing <strong>{{ $companyName }}</strong>.</td>
                    <td class="text-right mono">Dicetak {{ now()->format('d/m/Y H:i') }} WIB &middot; #{{ $verifyHash }}</td>
                </tr>
            </table>
        </div>
    @endif
</body>
</html>
