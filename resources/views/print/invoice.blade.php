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

    $rawLogo = $company['logo'] ?? \App\Models\Setting::get('company_logo', null);
    $logoUrl = null;
    if (!empty($rawLogo)) {
        if (str_starts_with($rawLogo, 'http://') || str_starts_with($rawLogo, 'https://') || str_starts_with($rawLogo, 'data:')) {
            $logoUrl = $rawLogo;
        } elseif (str_starts_with($rawLogo, 'storage/') || str_starts_with($rawLogo, '/storage/')) {
            $logoUrl = asset(ltrim($rawLogo, '/'));
        } else {
            $logoUrl = asset('storage/' . ltrim($rawLogo, '/'));
        }
    }

    $isPaid = (($invoice->status ?? '') === 'paid' || ($totalAmount > 0 && $remaining <= 0));
    $isPartial = (!$isPaid && (($invoice->status ?? '') === 'partial' || $verifiedPaid > 0));
    $statusLabel = $isPaid ? 'LUNAS' : ($isPartial ? 'BAYAR SEBAGIAN' : 'BELUM LUNAS');
    $statusKey = $isPaid ? 'paid' : ($isPartial ? 'partial' : 'unpaid');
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
    $companyInitials = strtoupper(mb_substr(preg_replace('/[^A-Za-z0-9]/', '', $companyName) ?: 'VB', 0, 2));
    $areaName = $customer?->areaModel?->name ?? ($customer?->area ?? '-');
    $packageName = $customer?->package?->name ?? 'Paket Internet Reguler';
    $packageSpeed = $customer?->package?->speed_mbps ?? null;
    $billingModeLabel = (!empty($invoice->is_prorata) || ($invoice->billing_type ?? '') === 'prorata') ? 'Tagihan Prorata' : 'Langganan Bulanan';
    $isPreviewMode = !empty($isPreview);
    $verifyHash = strtoupper(substr(md5(($invoice->invoice_number ?? 'INV') . '|' . $totalAmount), 0, 10));

    $templateOptions = [
        'executive_indigo' => ['label' => 'Executive Indigo', 'dot' => '#4338ca'],
        'emerald_fintech'  => ['label' => 'Emerald Fintech',  'dot' => '#059669'],
        'obsidian_gold'    => ['label' => 'Obsidian Gold',    'dot' => '#d4af37'],
        'royal_violet'     => ['label' => 'Royal Violet',     'dot' => '#7c3aed'],
        'ocean_corporate'  => ['label' => 'Ocean Corporate',  'dot' => '#1d4ed8'],
        'nordic_minimal'   => ['label' => 'Nordic Minimal',   'dot' => '#0f172a'],
        'warm_ivory'       => ['label' => 'Warm Ivory',       'dot' => '#b45309'],
        'thermal_pro'      => ['label' => 'Thermal POS',      'dot' => '#475569'],
    ];

    $baseQuery = request()->except(['template', 'status']);
    $buildUrl = function (array $extra) use ($baseQuery) {
        return url()->current() . '?' . http_build_query(array_merge($baseQuery, $extra));
    };
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $docTitle }} #{{ $invoice->invoice_number }} - {{ $companyName }}</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@500;600;700&family=Playfair+Display:wght@600;700;800&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        * { box-sizing: border-box; }
        body {
            margin: 0;
            padding: 0;
            font-family: 'Plus Jakarta Sans', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif;
            font-size: 12.5px;
            line-height: 1.5;
            color: #1e293b;
            background: #e8eef5;
            -webkit-font-smoothing: antialiased;
        }
        .mono {
            font-family: 'JetBrains Mono', ui-monospace, monospace;
            font-variant-numeric: tabular-nums;
        }

        /* ── Sticky Action Toolbar (Screen Only) ──────────────────── */
        .toolbar {
            position: sticky;
            top: 0;
            z-index: 100;
            background: rgba(15, 23, 42, 0.94);
            backdrop-filter: blur(12px);
            border-bottom: 1px solid rgba(255, 255, 255, 0.10);
            color: #f8fafc;
            padding: 10px 18px;
        }
        .toolbar-inner {
            max-width: 1120px;
            margin: 0 auto;
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
        }
        .toolbar-left {
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .toolbar-title {
            font-size: 13px;
            font-weight: 800;
            color: #ffffff;
            letter-spacing: -0.01em;
        }
        .toolbar-badge {
            font-size: 10px;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 0.06em;
            padding: 3px 8px;
            border-radius: 999px;
            background: rgba(245, 158, 11, 0.18);
            color: #fcd34d;
            border: 1px solid rgba(245, 158, 11, 0.35);
        }
        .tpl-switcher {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 4px;
            background: rgba(255, 255, 255, 0.06);
            padding: 4px;
            border-radius: 12px;
            border: 1px solid rgba(255, 255, 255, 0.08);
        }
        .tpl-pill {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 5px 10px;
            border-radius: 8px;
            font-size: 11px;
            font-weight: 600;
            color: #cbd5e1;
            text-decoration: none;
            transition: all 0.15s ease;
        }
        .tpl-pill:hover {
            color: #ffffff;
            background: rgba(255, 255, 255, 0.10);
        }
        .tpl-pill.active {
            color: #ffffff;
            background: #4f46e5;
            box-shadow: 0 2px 10px rgba(79, 70, 229, 0.45);
        }
        .tpl-dot {
            width: 8px;
            height: 8px;
            border-radius: 999px;
            border: 1px solid rgba(255,255,255,0.45);
        }
        .toolbar-actions {
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .btn-tool {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 7px 14px;
            border-radius: 10px;
            font-size: 12px;
            font-weight: 700;
            text-decoration: none;
            border: 1px solid transparent;
            cursor: pointer;
            transition: all 0.15s ease;
        }
        .btn-pdf {
            background: rgba(255, 255, 255, 0.10);
            color: #f8fafc;
            border-color: rgba(255, 255, 255, 0.18);
        }
        .btn-pdf:hover {
            background: rgba(255, 255, 255, 0.18);
        }
        .btn-print {
            background: linear-gradient(135deg, #6366f1 0%, #4f46e5 100%);
            color: #ffffff;
            box-shadow: 0 4px 14px rgba(99, 102, 241, 0.35);
        }
        .btn-print:hover {
            filter: brightness(1.08);
            transform: translateY(-1px);
        }

        /* ── Canvas Wrapper ───────────────────────────────────────── */
        .stage {
            padding: 28px 16px 56px;
            display: flex;
            justify-content: center;
        }

        /* ═══════════════════════════════════════════════════════════
           SHARED A4 EXECUTIVE INVOICE SYSTEM + 7 PREMIUM PALETTES
           ═══════════════════════════════════════════════════════════ */
        .sheet {
            --accent: #4338ca;
            --accent-2: #6366f1;
            --accent-soft: #eef2ff;
            --accent-border: #c7d2fe;
            --header-bg: linear-gradient(135deg, #0f172a 0%, #1e1b4b 55%, #3730a3 100%);
            --header-text: #ffffff;
            --header-sub: rgba(224, 231, 255, 0.84);
            --header-border: transparent;
            --table-head-bg: #f8fafc;
            --table-head-text: #475569;
            --card-bg: #f8fafc;
            --card-border: #e2e8f0;
            --total-bg: linear-gradient(135deg, #1e1b4b 0%, #3730a3 100%);
            --total-text: #ffffff;
            --display-font: 'Plus Jakarta Sans', sans-serif;

            width: 100%;
            max-width: 820px;
            background: #ffffff;
            border-radius: 20px;
            box-shadow: 0 20px 55px rgba(15, 23, 42, 0.13), 0 2px 8px rgba(15, 23, 42, 0.05);
            border: 1px solid #dde5f0;
            overflow: hidden;
            position: relative;
        }

        /* 1. Executive Indigo */
        .tpl-executive_indigo {
            --accent: #4338ca;
            --accent-2: #6366f1;
            --accent-soft: #eef2ff;
            --accent-border: #c7d2fe;
            --header-bg: linear-gradient(135deg, #0f172a 0%, #1e1b4b 52%, #4338ca 100%);
            --header-text: #ffffff;
            --header-sub: #c7d2fe;
            --table-head-bg: #eef2ff;
            --table-head-text: #312e81;
            --total-bg: linear-gradient(135deg, #1e1b4b 0%, #4338ca 100%);
            --total-text: #ffffff;
            --logo-filter: brightness(0) invert(1);
        }

        /* 2. Emerald Fintech */
        .tpl-emerald_fintech {
            --accent: #059669;
            --accent-2: #0d9488;
            --accent-soft: #ecfdf5;
            --accent-border: #a7f3d0;
            --header-bg: #ffffff;
            --header-text: #064e3b;
            --header-sub: #475569;
            --header-border: #d1fae5;
            --table-head-bg: #ecfdf5;
            --table-head-text: #065f46;
            --card-bg: #f7fcfa;
            --card-border: #d1fae5;
            --total-bg: linear-gradient(135deg, #065f46 0%, #059669 100%);
            --total-text: #ffffff;
            --logo-filter: brightness(0) saturate(100%) invert(21%) sepia(48%) saturate(1280%) hue-rotate(132deg) brightness(92%) contrast(96%);
        }
        .tpl-emerald_fintech::before {
            content: '';
            display: block;
            height: 7px;
            background: linear-gradient(90deg, #059669 0%, #14b8a6 55%, #34d399 100%);
        }

        /* 3. Obsidian Gold VIP */
        .tpl-obsidian_gold {
            --accent: #b4831a;
            --accent-2: #d4af37;
            --accent-soft: #fdfaf0;
            --accent-border: #ead79c;
            --header-bg: linear-gradient(135deg, #0b0d13 0%, #171c26 65%, #232936 100%);
            --header-text: #f8e7b5;
            --header-sub: #cbd5e1;
            --header-border: #d4af37;
            --table-head-bg: #141821;
            --table-head-text: #f3d78a;
            --card-bg: #fcfbf7;
            --card-border: #e9dec2;
            --total-bg: linear-gradient(135deg, #11141c 0%, #242a38 100%);
            --total-text: #f8e7b5;
            --display-font: 'Playfair Display', Georgia, serif;
            --logo-filter: brightness(0) invert(89%) sepia(26%) saturate(520%) hue-rotate(354deg) brightness(102%) contrast(94%);
        }
        .tpl-obsidian_gold .sheet-header {
            border-bottom: 3px solid #d4af37;
        }

        /* 4. Royal Violet Studio */
        .tpl-royal_violet {
            --accent: #7c3aed;
            --accent-2: #a855f7;
            --accent-soft: #f5f3ff;
            --accent-border: #ddd6fe;
            --header-bg: linear-gradient(135deg, #1e0838 0%, #4c1d95 52%, #7c3aed 100%);
            --header-text: #ffffff;
            --header-sub: #e9d5ff;
            --table-head-bg: #f5f3ff;
            --table-head-text: #5b21b6;
            --card-bg: #faf8ff;
            --card-border: #e9d5ff;
            --total-bg: linear-gradient(135deg, #3b0764 0%, #7c3aed 100%);
            --total-text: #ffffff;
            --logo-filter: brightness(0) invert(1);
        }

        /* 5. Ocean Corporate (B2B) */
        .tpl-ocean_corporate {
            --accent: #1d4ed8;
            --accent-2: #0284c7;
            --accent-soft: #eff6ff;
            --accent-border: #bfdbfe;
            --header-bg: #ffffff;
            --header-text: #0f172a;
            --header-sub: #475569;
            --header-border: #1d4ed8;
            --table-head-bg: #0f294a;
            --table-head-text: #ffffff;
            --card-bg: #f8fbff;
            --card-border: #dbeafe;
            --total-bg: #0f294a;
            --total-text: #ffffff;
            --logo-filter: brightness(0) saturate(100%) invert(14%) sepia(56%) saturate(2200%) hue-rotate(196deg) brightness(92%) contrast(96%);
            border-left: 7px solid #1d4ed8;
        }
        .tpl-ocean_corporate .sheet-header {
            border-bottom: 2px solid #1d4ed8;
        }

        /* 6. Nordic Minimalist */
        .tpl-nordic_minimal {
            --accent: #0f172a;
            --accent-2: #334155;
            --accent-soft: #f8fafc;
            --accent-border: #cbd5e1;
            --header-bg: #ffffff;
            --header-text: #0f172a;
            --header-sub: #64748b;
            --header-border: #0f172a;
            --table-head-bg: #f8fafc;
            --table-head-text: #0f172a;
            --card-bg: #ffffff;
            --card-border: #e2e8f0;
            --total-bg: #0f172a;
            --total-text: #ffffff;
            --logo-filter: brightness(0) saturate(100%) invert(7%) sepia(24%) saturate(1400%) hue-rotate(188deg) brightness(96%) contrast(96%);
            border-radius: 12px;
        }
        .tpl-nordic_minimal .sheet-header {
            border-bottom: 2px solid #0f172a;
        }

        /* 7. Warm Ivory Prestige */
        .tpl-warm_ivory {
            --accent: #b45309;
            --accent-2: #d97706;
            --accent-soft: #fef9ef;
            --accent-border: #ead7b7;
            --header-bg: linear-gradient(135deg, #fbf6ec 0%, #f5ebd9 100%);
            --header-text: #2a1d11;
            --header-sub: #6b543c;
            --header-border: #dfc8a0;
            --table-head-bg: #f6efe2;
            --table-head-text: #47321d;
            --card-bg: #fcf9f3;
            --card-border: #e8dac2;
            --total-bg: linear-gradient(135deg, #3b2614 0%, #78350f 100%);
            --total-text: #fef3c7;
            --display-font: 'Playfair Display', Georgia, serif;
            --logo-filter: brightness(0) saturate(100%) invert(18%) sepia(42%) saturate(1450%) hue-rotate(12deg) brightness(88%) contrast(96%);
        }
        .tpl-warm_ivory .sheet-header {
            border-bottom: 2px solid #d9b982;
        }

        /* ── Header ───────────────────────────────────────────────── */
        .sheet-header {
            background: var(--header-bg);
            color: var(--header-text);
            padding: 28px 34px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 20px;
            position: relative;
            overflow: hidden;
            border-bottom: 1px solid var(--header-border);
        }
        .sheet-header::after {
            content: '';
            position: absolute;
            right: -40px;
            top: -50px;
            width: 240px;
            height: 240px;
            border-radius: 50%;
            background: radial-gradient(circle, rgba(255,255,255,0.11) 0%, transparent 70%);
            pointer-events: none;
        }
        .brand-wrap {
            display: flex;
            align-items: center;
            gap: 15px;
            min-width: 0;
            position: relative;
            z-index: 1;
        }
        .brand-logo-box {
            background: transparent;
            padding: 0;
            border: none;
            border-radius: 0;
            box-shadow: none;
            display: flex;
            align-items: center;
            justify-content: flex-start;
            flex-shrink: 0;
        }
        .brand-logo-box img {
            max-height: 44px;
            max-width: 175px;
            width: auto;
            height: auto;
            object-fit: contain;
            display: block;
            filter: var(--logo-filter, none);
        }
        .brand-monogram {
            width: 48px;
            height: 48px;
            border-radius: 14px;
            background: var(--accent);
            color: #ffffff;
            font-weight: 800;
            font-size: 18px;
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
            box-shadow: 0 6px 16px rgba(0, 0, 0, 0.16);
        }
        .company-name {
            font-family: var(--display-font);
            font-size: 20px;
            font-weight: 800;
            letter-spacing: -0.02em;
            margin: 0;
            color: var(--header-text);
            line-height: 1.2;
        }
        .company-meta {
            margin: 4px 0 0;
            font-size: 11px;
            color: var(--header-sub);
            line-height: 1.45;
            max-width: 370px;
        }

        .doc-meta-right {
            text-align: right;
            flex-shrink: 0;
            position: relative;
            z-index: 1;
        }
        .doc-kicker {
            font-size: 10px;
            font-weight: 800;
            letter-spacing: 0.16em;
            text-transform: uppercase;
            color: var(--header-sub);
            margin-bottom: 3px;
        }
        .doc-number {
            font-size: 20px;
            font-weight: 800;
            letter-spacing: -0.02em;
            color: var(--header-text);
            margin: 0;
        }
        .status-pill {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            margin-top: 8px;
            padding: 4px 12px;
            border-radius: 999px;
            font-size: 10.5px;
            font-weight: 800;
            letter-spacing: 0.08em;
            text-transform: uppercase;
        }
        .status-pill.paid {
            background: #10b981;
            color: #ffffff;
        }
        .status-pill.partial {
            background: #f59e0b;
            color: #ffffff;
        }
        .status-pill.unpaid {
            background: #ef4444;
            color: #ffffff;
        }
        .status-dot {
            width: 6px;
            height: 6px;
            border-radius: 50%;
            background: currentColor;
        }

        /* ── Body ─────────────────────────────────────────────────── */
        .sheet-body {
            padding: 18px 26px 20px;
        }

        /* Quick KPI Strip */
        .kpi-strip {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 10px;
            margin-bottom: 14px;
        }
        .kpi-box {
            background: var(--accent-soft);
            border: 1px solid var(--accent-border);
            border-radius: 11px;
            padding: 8px 12px;
        }
        .kpi-label {
            font-size: 9px;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 0.08em;
            color: #64748b;
            margin-bottom: 2px;
        }
        .kpi-val {
            font-size: 13.5px;
            font-weight: 800;
            color: #0f172a;
        }
        .kpi-val.accent { color: var(--accent); }
        .kpi-val.danger { color: #dc2626; }
        .kpi-val.success { color: #059669; }

        /* 2-Col Customer & Invoice Meta Cards */
        .info-grid {
            display: grid;
            grid-template-columns: 1.15fr 1fr;
            gap: 12px;
            margin-bottom: 14px;
        }
        .info-card {
            background: var(--card-bg);
            border: 1px solid var(--card-border);
            border-radius: 12px;
            padding: 11px 14px;
        }
        .card-eyebrow {
            font-size: 9px;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 0.1em;
            color: var(--accent);
            margin-bottom: 6px;
            padding-bottom: 4px;
            border-bottom: 1px solid var(--card-border);
        }
        .customer-name {
            font-size: 14px;
            font-weight: 800;
            color: #0f172a;
            margin: 0 0 4px;
        }
        .meta-rows {
            display: grid;
            gap: 3px;
        }
        .meta-row {
            display: flex;
            justify-content: space-between;
            gap: 8px;
            font-size: 11px;
        }
        .meta-row-left {
            color: #64748b;
            font-weight: 600;
            flex-shrink: 0;
        }
        .meta-row-right {
            color: #0f172a;
            font-weight: 600;
            text-align: right;
        }
        .cust-detail-line {
            font-size: 11px;
            color: #475569;
            margin: 2px 0;
            line-height: 1.35;
        }
        .code-chip {
            display: inline-block;
            font-size: 10px;
            font-weight: 700;
            padding: 1.5px 7px;
            border-radius: 6px;
            background: var(--accent-soft);
            color: var(--accent);
            border: 1px solid var(--accent-border);
            margin-bottom: 4px;
        }

        /* Items Table */
        .items-wrap {
            border: 1px solid var(--card-border);
            border-radius: 12px;
            overflow: hidden;
            margin-bottom: 14px;
        }
        .items-table {
            width: 100%;
            border-collapse: collapse;
        }
        .items-table thead th {
            background: var(--table-head-bg);
            color: var(--table-head-text);
            font-size: 9.5px;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 0.08em;
            padding: 8px 13px;
            text-align: left;
            border-bottom: 1px solid var(--card-border);
        }
        .items-table tbody td {
            padding: 10px 13px;
            border-bottom: 1px solid #f1f5f9;
            color: #334155;
            vertical-align: top;
        }
        .items-table tbody tr:last-child td {
            border-bottom: none;
        }
        .text-right { text-align: right !important; }
        .text-center { text-align: center !important; }
        .item-title {
            font-size: 12.5px;
            font-weight: 800;
            color: #0f172a;
            margin-bottom: 2px;
        }
        .item-sub {
            font-size: 10.5px;
            color: #64748b;
            line-height: 1.35;
        }
        .speed-pill {
            display: inline-block;
            font-size: 9.5px;
            font-weight: 700;
            padding: 1px 6px;
            border-radius: 999px;
            background: var(--accent-soft);
            color: var(--accent);
            margin-left: 5px;
            vertical-align: middle;
        }

        /* Summary & Banks Grid */
        .bottom-grid {
            display: grid;
            grid-template-columns: 1.12fr 1fr;
            gap: 12px;
            align-items: start;
        }
        .bank-card {
            background: var(--card-bg);
            border: 1px solid var(--card-border);
            border-radius: 12px;
            padding: 11px 14px;
        }
        .bank-list {
            display: grid;
            gap: 6px;
        }
        .bank-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 8px;
            padding: 6px 9px;
            background: #ffffff;
            border: 1px solid var(--card-border);
            border-radius: 8px;
        }
        .bank-name {
            font-size: 10.5px;
            font-weight: 800;
            color: var(--accent);
            text-transform: uppercase;
        }
        .bank-holder {
            font-size: 10px;
            color: #64748b;
        }
        .bank-num {
            font-size: 11.5px;
            font-weight: 800;
            color: #0f172a;
            letter-spacing: 0.03em;
        }

        /* Totals Card */
        .totals-card {
            background: #ffffff;
            border: 1px solid var(--card-border);
            border-radius: 12px;
            overflow: hidden;
        }
        .totals-inner {
            padding: 10px 14px;
            display: grid;
            gap: 5px;
        }
        .tot-row {
            display: flex;
            justify-content: space-between;
            font-size: 11.5px;
            color: #475569;
        }
        .tot-row.paid-row {
            color: #059669;
            font-weight: 700;
        }
        .tot-row.pending-row {
            color: #d97706;
            font-weight: 700;
        }
        .tot-grand-bar {
            background: var(--total-bg);
            color: var(--total-text);
            padding: 10px 14px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .tot-grand-label {
            font-size: 10.5px;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 0.08em;
            opacity: 0.88;
        }
        .tot-grand-val {
            font-size: 15.5px;
            font-weight: 800;
        }
        .remaining-strip {
            padding: 7px 14px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            font-size: 11.5px;
            font-weight: 800;
            border-top: 1px solid var(--card-border);
        }
        .remaining-strip.due {
            background: #fef2f2;
            color: #b91c1c;
        }
        .remaining-strip.settled {
            background: #ecfdf5;
            color: #047857;
        }

        /* Official Stamp Badge */
        .stamp-wrap {
            margin-top: 10px;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .official-stamp {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            padding: 4px 11px;
            border-radius: 8px;
            border: 1.5px solid;
            font-size: 10px;
            font-weight: 800;
            letter-spacing: 0.1em;
            text-transform: uppercase;
        }
        .official-stamp.paid {
            border-color: #10b981;
            color: #047857;
            background: #ecfdf5;
        }
        .official-stamp.partial {
            border-color: #f59e0b;
            color: #b45309;
            background: #fffbeb;
        }
        .official-stamp.unpaid {
            border-color: #ef4444;
            color: #b91c1c;
            background: #fef2f2;
        }

        /* Payment History Ledger */
        .history-section {
            margin-top: 12px;
        }
        .history-heading {
            font-size: 9.5px;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 0.08em;
            color: #475569;
            margin-bottom: 5px;
        }
        .history-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 10.5px;
            border: 1px solid var(--card-border);
            border-radius: 9px;
            overflow: hidden;
        }
        .history-table th {
            background: var(--card-bg);
            color: #475569;
            padding: 6px 10px;
            text-align: left;
            font-size: 9.5px;
            font-weight: 800;
            text-transform: uppercase;
            border-bottom: 1px solid var(--card-border);
        }
        .history-table td {
            padding: 6px 10px;
            border-bottom: 1px solid #f1f5f9;
        }
        .history-table tr:last-child td { border-bottom: none; }

        /* Signature & Footer */
        .sign-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 18px;
            margin-top: 16px;
            padding-top: 12px;
            border-top: 1px dashed #cbd5e1;
        }
        .sign-col {
            text-align: center;
        }
        .sign-role {
            font-size: 10.5px;
            color: #64748b;
            margin-bottom: 34px;
        }
        .sign-name {
            display: inline-block;
            min-width: 155px;
            padding-top: 4px;
            border-top: 1px solid #334155;
            font-size: 11px;
            font-weight: 800;
            color: #0f172a;
        }
        .sign-sub {
            font-size: 9.5px;
            color: #64748b;
            margin-top: 1px;
        }

        .sheet-footer {
            background: var(--card-bg);
            border-top: 1px solid var(--card-border);
            padding: 9px 26px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 10px;
            font-size: 10px;
            color: #64748b;
        }

        /* ═══════════════════════════════════════════════════════════
           TEMPLATE 8: STRUK THERMAL PRO (58mm / 80mm POS)
           ═══════════════════════════════════════════════════════════ */
        .thermal-sheet {
            width: 302px; /* 80mm default */
            background: #ffffff;
            color: #0f172a;
            font-family: 'JetBrains Mono', ui-monospace, monospace;
            font-size: 11px;
            line-height: 1.45;
            padding: 18px 16px;
            border-radius: 12px;
            box-shadow: 0 14px 40px rgba(15, 23, 42, 0.14);
            border: 1px solid #cbd5e1;
        }
        .thermal-sheet.width-58 {
            width: 224px;
            font-size: 10px;
            padding: 14px 10px;
        }
        .th-center { text-align: center; }
        .th-divider {
            border: none;
            border-top: 1px dashed #334155;
            margin: 10px 0;
        }
        .th-divider-double {
            border: none;
            border-top: 2px solid #0f172a;
            margin: 10px 0;
        }
        .th-row {
            display: flex;
            justify-content: space-between;
            gap: 8px;
            margin: 3px 0;
        }
        .th-status {
            display: inline-block;
            margin-top: 6px;
            padding: 3px 10px;
            border: 1.5px solid #0f172a;
            font-weight: 800;
            font-size: 11px;
            letter-spacing: 0.1em;
        }
        .th-total {
            font-size: 13px;
            font-weight: 800;
            margin-top: 4px;
        }
        .th-logo {
            max-height: 38px;
            max-width: 140px;
            object-fit: contain;
            margin: 0 auto 6px;
            display: block;
            filter: grayscale(100%) contrast(1.25);
        }

        /* ── Responsive (Screen Only — Never Collapse When Printing!) ── */
        @media screen and (max-width: 720px) {
            .sheet-header { flex-direction: column; align-items: flex-start; padding: 22px 20px; }
            .doc-meta-right { text-align: left; }
            .sheet-body { padding: 20px; }
            .kpi-strip, .info-grid, .bottom-grid { grid-template-columns: 1fr; }
            .sheet-footer { flex-direction: column; align-items: flex-start; padding: 12px 20px; }
        }

        /* ── Print Styles (Super Compact — Guaranteed 1 Page) ─────── */
        @media print {
            @page {
                size: {{ $activeTemplate === 'thermal_pro' ? '80mm auto' : 'A4 portrait' }};
                margin: {{ $activeTemplate === 'thermal_pro' ? '1.5mm' : '6mm' }};
            }
            html, body {
                margin: 0 !important;
                padding: 0 !important;
                background: #ffffff !important;
                font-size: 10px !important;
                line-height: 1.32 !important;
                -webkit-print-color-adjust: exact !important;
                print-color-adjust: exact !important;
            }
            .toolbar { display: none !important; }
            .stage { padding: 0 !important; margin: 0 !important; display: block !important; }
            .sheet {
                max-width: 100% !important;
                width: 100% !important;
                box-shadow: none !important;
                border-radius: 8px !important;
                border: 1px solid #cbd5e1 !important;
                page-break-inside: avoid;
                break-inside: avoid;
            }
            .sheet-header {
                display: flex !important;
                flex-direction: row !important;
                align-items: center !important;
                justify-content: space-between !important;
                padding: 13px 18px !important;
                gap: 12px !important;
            }
            .doc-meta-right {
                text-align: right !important;
            }
            .brand-logo-box img {
                max-height: 32px !important;
                max-width: 145px !important;
            }
            .brand-monogram {
                width: 36px !important;
                height: 36px !important;
                font-size: 14px !important;
                border-radius: 10px !important;
            }
            .company-name { font-size: 15px !important; }
            .company-meta { font-size: 9px !important; margin-top: 2px !important; line-height: 1.3 !important; }
            .doc-kicker { font-size: 8.5px !important; margin-bottom: 1px !important; }
            .doc-number { font-size: 15px !important; }
            .status-pill { margin-top: 4px !important; padding: 2px 9px !important; font-size: 8.5px !important; }

            .sheet-body { padding: 11px 18px 12px !important; }

            .kpi-strip {
                display: grid !important;
                grid-template-columns: repeat(3, minmax(0, 1fr)) !important;
                gap: 7px !important;
                margin-bottom: 9px !important;
            }
            .kpi-box { padding: 6px 9px !important; border-radius: 8px !important; }
            .kpi-label { font-size: 8px !important; margin-bottom: 1px !important; }
            .kpi-val { font-size: 11.5px !important; }

            .info-grid {
                display: grid !important;
                grid-template-columns: 1.15fr 1fr !important;
                gap: 9px !important;
                margin-bottom: 9px !important;
            }
            .info-card { padding: 8px 11px !important; border-radius: 8px !important; }
            .card-eyebrow { font-size: 8px !important; margin-bottom: 4px !important; padding-bottom: 3px !important; }
            .customer-name { font-size: 12px !important; margin-bottom: 3px !important; }
            .code-chip { font-size: 8.5px !important; padding: 1px 6px !important; margin-bottom: 3px !important; }
            .cust-detail-line, .meta-row { font-size: 9.5px !important; margin: 1px 0 !important; line-height: 1.28 !important; }
            .meta-rows { gap: 2px !important; }

            .items-wrap { margin-bottom: 9px !important; border-radius: 8px !important; }
            .items-table thead th { padding: 6px 10px !important; font-size: 8.5px !important; }
            .items-table tbody td { padding: 7px 10px !important; }
            .item-title { font-size: 11px !important; margin-bottom: 1px !important; }
            .item-sub { font-size: 9px !important; line-height: 1.25 !important; }
            .speed-pill { font-size: 8px !important; padding: 0.5px 5px !important; }

            .bottom-grid {
                display: grid !important;
                grid-template-columns: 1.12fr 1fr !important;
                gap: 9px !important;
            }
            .bank-card { padding: 8px 11px !important; border-radius: 8px !important; }
            .bank-list { gap: 4px !important; }
            .bank-row { padding: 4px 8px !important; border-radius: 6px !important; }
            .bank-name { font-size: 9px !important; }
            .bank-holder { font-size: 8.5px !important; }
            .bank-num { font-size: 10px !important; }

            .totals-card { border-radius: 8px !important; }
            .totals-inner { padding: 7px 11px !important; gap: 3px !important; }
            .tot-row { font-size: 9.8px !important; }
            .tot-grand-bar { padding: 7px 11px !important; }
            .tot-grand-label { font-size: 9px !important; }
            .tot-grand-val { font-size: 13.5px !important; }
            .remaining-strip { padding: 5px 11px !important; font-size: 9.8px !important; }

            .stamp-wrap { margin-top: 6px !important; gap: 8px !important; }
            .official-stamp { padding: 3px 9px !important; font-size: 8.5px !important; border-radius: 6px !important; }

            .history-section { margin-top: 8px !important; }
            .history-heading { font-size: 8.5px !important; margin-bottom: 3px !important; }
            .history-table { font-size: 9px !important; }
            .history-table th, .history-table td { padding: 4px 7px !important; }

            .sign-grid {
                display: grid !important;
                grid-template-columns: 1fr 1fr !important;
                margin-top: 10px !important;
                padding-top: 8px !important;
                gap: 12px !important;
            }
            .sign-role { font-size: 9px !important; margin-bottom: 22px !important; }
            .sign-name { font-size: 10px !important; min-width: 130px !important; padding-top: 3px !important; }
            .sign-sub { font-size: 8.5px !important; }

            .sheet-footer {
                display: flex !important;
                flex-direction: row !important;
                align-items: center !important;
                justify-content: space-between !important;
                padding: 6px 18px !important;
                font-size: 8.5px !important;
            }

            /* Compact Mode A5 (Setengah A4) */
            body.paper-a5 .sheet-header { padding: 9px 14px !important; }
            body.paper-a5 .brand-logo-box img { max-height: 26px !important; max-width: 120px !important; }
            body.paper-a5 .company-name { font-size: 13px !important; }
            body.paper-a5 .doc-number { font-size: 13px !important; }
            body.paper-a5 .sheet-body { padding: 8px 14px 9px !important; }
            body.paper-a5 .kpi-strip { margin-bottom: 6px !important; gap: 5px !important; }
            body.paper-a5 .kpi-box { padding: 4px 7px !important; }
            body.paper-a5 .kpi-val { font-size: 10.5px !important; }
            body.paper-a5 .info-grid { margin-bottom: 6px !important; gap: 6px !important; }
            body.paper-a5 .info-card { padding: 6px 9px !important; }
            body.paper-a5 .items-wrap { margin-bottom: 6px !important; }
            body.paper-a5 .items-table thead th,
            body.paper-a5 .items-table tbody td { padding: 4.5px 8px !important; }
            body.paper-a5 .bottom-grid { gap: 6px !important; }
            body.paper-a5 .sign-grid { margin-top: 7px !important; padding-top: 6px !important; }
            body.paper-a5 .sign-role { margin-bottom: 16px !important; }
            body.paper-a5 .sheet-footer { padding: 4.5px 14px !important; font-size: 8px !important; }

            /* Compact Thermal POS */
            .thermal-sheet {
                width: 100% !important;
                box-shadow: none !important;
                border: none !important;
                border-radius: 0 !important;
                padding: 2px !important;
                font-size: 9.5px !important;
                line-height: 1.28 !important;
            }
            .thermal-sheet .th-logo { max-height: 28px !important; margin-bottom: 3px !important; }
            .thermal-sheet .th-divider,
            .thermal-sheet .th-divider-double { margin: 5px 0 !important; }
            .thermal-sheet .th-row { margin: 1.5px 0 !important; }
            .thermal-sheet .th-status { margin-top: 3px !important; padding: 1.5px 7px !important; font-size: 9.5px !important; }

            .sign-grid, .bottom-grid, .history-section {
                page-break-inside: avoid;
                break-inside: avoid;
            }
        }
    </style>
</head>
<body>
    <!-- Sticky Toolbar (Screen Only) -->
    <div class="toolbar">
        <div class="toolbar-inner">
            <div class="toolbar-left">
                <span class="toolbar-title">{{ $docTitle }} #{{ $invoice->invoice_number }}</span>
                @if($isPreviewMode)
                    <span class="toolbar-badge">Mode Pratinjau</span>
                @endif
            </div>

            @if(!$isCustomerView)
            <div class="tpl-switcher">
                @foreach($templateOptions as $tplId => $tplMeta)
                    <a href="{{ $buildUrl(['template' => $tplId]) }}" class="tpl-pill {{ $activeTemplate === $tplId ? 'active' : '' }}">
                        <span class="tpl-dot" style="background: {{ $tplMeta['dot'] }};"></span>
                        <span>{{ $tplMeta['label'] }}</span>
                    </a>
                @endforeach
            </div>
            @endif

            <div class="toolbar-actions">
                @if($isPreviewMode)
                    <a href="{{ $buildUrl(['template' => $activeTemplate, 'status' => $isPaid ? 'unpaid' : 'paid']) }}" class="btn-tool btn-pdf">
                        {{ $isPaid ? 'Lihat Belum Lunas' : 'Lihat Status Lunas' }}
                    </a>
                @else
                    <a href="{{ url()->current() }}?mode=pdf&template={{ $activeTemplate }}" class="btn-tool btn-pdf" id="pdfDownloadLink">
                        ⬇ Download PDF
                    </a>
                @endif
                @if($activeTemplate === 'thermal_pro')
                    <button type="button" class="btn-tool btn-pdf" onclick="toggleThermalWidth()" id="thermalWidthBtn">
                        Lebar: 80mm
                    </button>
                @else
                    <button type="button" class="btn-tool btn-pdf" onclick="togglePaperSize()" id="paperSizeBtn" title="Ganti ukuran kertas cetak antara A4 (1 halaman) dan A5 (hemat ½ lembar A4)">
                        Kertas: A4 (1 Hal)
                    </button>
                @endif
                <button type="button" class="btn-tool btn-print" onclick="window.print()">
                    🖨️ Cetak / Simpan PDF
                </button>
            </div>
        </div>
    </div>

    <div class="stage">
        @if($activeTemplate === 'thermal_pro')
            <!-- ══ TEMPLATE 8: STRUK THERMAL PRO (58mm / 80mm) ══ -->
            <div class="thermal-sheet" id="thermalSheet">
                <div class="th-center">
                    @if($logoUrl)
                        <img src="{{ $logoUrl }}" alt="Logo" class="th-logo" onerror="this.style.display='none'">
                    @endif
                    <div style="font-size: 13px; font-weight: 800; text-transform: uppercase;">{{ $companyName }}</div>
                    @if(!empty($company['address']))
                        <div style="font-size: 9.5px; color: #334155; margin-top: 2px;">{{ $company['address'] }}</div>
                    @endif
                    @if(!empty($company['phone']))
                        <div style="font-size: 9.5px; color: #334155;">WA/Telp: {{ $company['phone'] }}</div>
                    @endif
                    <div class="th-status">{{ $statusLabel }}</div>
                </div>

                <hr class="th-divider-double">

                <div class="th-row"><span>No. Inv</span><strong>#{{ $invoice->invoice_number }}</strong></div>
                <div class="th-row"><span>Periode</span><span>{{ $invoice->period_label ?? '-' }}</span></div>
                <div class="th-row"><span>Terbit</span><span>{{ $issuedDateStr }}</span></div>
                <div class="th-row"><span>Tempo</span><strong>{{ $dueDateStr }}</strong></div>

                <hr class="th-divider">

                <div class="th-row"><span>Pelanggan</span><strong>{{ $customer?->name ?? 'Pelanggan' }}</strong></div>
                <div class="th-row"><span>ID Pel.</span><span>{{ $customer?->customer_code ?? '-' }}</span></div>
                <div class="th-row"><span>Wilayah</span><span>{{ $areaName }}</span></div>

                <hr class="th-divider">

                <div style="font-weight: 800; margin-bottom: 2px;">{{ $packageName }}@if($packageSpeed) ({{ $packageSpeed }} Mbps)@endif</div>
                <div style="font-size: 9.5px; color: #475569; margin-bottom: 6px;">{{ $billingModeLabel }}</div>
                <div class="th-row"><span>Subtotal</span><span>Rp {{ number_format($subtotal, 0, ',', '.') }}</span></div>
                @if($taxPpn > 0)
                    <div class="th-row"><span>PPN ({{ $taxPpn }}%)</span><span>Rp {{ number_format($taxAmount, 0, ',', '.') }}</span></div>
                @endif
                @if($discountAmount > 0)
                    <div class="th-row" style="color: #047857; font-weight: 700;">
                        <span>Diskon{{ $discountReason !== '' ? ' (' . \Illuminate\Support\Str::limit($discountReason, 22) . ')' : '' }}</span>
                        <span>-Rp {{ number_format($discountAmount, 0, ',', '.') }}</span>
                    </div>
                @endif
                <div class="th-row th-total"><span>TOTAL</span><span>Rp {{ number_format($totalAmount, 0, ',', '.') }}</span></div>

                <hr class="th-divider">

                <div class="th-row"><span>Terbayar</span><span>Rp {{ number_format($verifiedPaid, 0, ',', '.') }}</span></div>
                @if($pendingPaid > 0)
                    <div class="th-row"><span>Pending</span><span>Rp {{ number_format($pendingPaid, 0, ',', '.') }}</span></div>
                @endif
                <div class="th-row" style="font-weight: 800;"><span>SISA TAGIHAN</span><span>Rp {{ number_format($remaining, 0, ',', '.') }}</span></div>

                @if(!empty($banks) && !$isPaid)
                    <hr class="th-divider">
                    <div style="font-weight: 800; font-size: 10px; margin-bottom: 3px;">TRANSFER RESMI:</div>
                    @foreach(array_slice($banks, 0, 2) as $bank)
                        <div style="font-size: 9.5px; margin-bottom: 3px;">
                            <strong>{{ $bank['bank_name'] ?? $bank['name'] ?? 'BANK' }}</strong> {{ $bank['account_number'] ?? $bank['number'] ?? '-' }}<br>
                            a.n {{ $bank['account_name'] ?? $bank['holder'] ?? '-' }}
                        </div>
                    @endforeach
                @endif

                <hr class="th-divider-double">

                <div class="th-center" style="font-size: 9.5px; color: #334155;">
                    <div>Kasir/Petugas: <strong>{{ $collectorName }}</strong></div>
                    <div>Cetak: {{ now()->format('d/m/Y H:i') }} WIB</div>
                    <div style="margin-top: 4px; font-weight: 700;">Kode Verifikasi: {{ $verifyHash }}</div>
                    <div style="margin-top: 5px;">Terima kasih atas kepercayaan Anda.</div>
                </div>
            </div>
        @else
            <!-- ══ 7 MODERN EXECUTIVE A4 TEMPLATES ══ -->
            <article class="sheet tpl-{{ $activeTemplate }}">
                <!-- HEADER -->
                <header class="sheet-header">
                    <div class="brand-wrap">
                        @if($logoUrl)
                            <div class="brand-logo-box">
                                <img src="{{ $logoUrl }}" alt="Logo {{ $companyName }}" onerror="this.parentElement.style.display='none'">
                            </div>
                        @else
                            <div class="brand-monogram">{{ $companyInitials }}</div>
                        @endif
                        <div>
                            <h1 class="company-name">{{ $companyName }}</h1>
                            <p class="company-meta">
                                {{ $company['address'] ?? 'Layanan Akses Internet Fiber Optik Cepat & Stabil' }}<br>
                                @if(!empty($company['phone'])) Telp/WA: {{ $company['phone'] }} @endif
                                @if(!empty($company['email'])) &middot; {{ $company['email'] }} @endif
                                @if(!empty($company['website'])) &middot; {{ $company['website'] }} @endif
                            </p>
                        </div>
                    </div>

                    <div class="doc-meta-right">
                        <div class="doc-kicker">{{ $docTitle }}</div>
                        <div class="doc-number mono">#{{ $invoice->invoice_number }}</div>
                        <div>
                            <span class="status-pill {{ $statusKey }}">
                                <span class="status-dot"></span>
                                <span>{{ $statusLabel }}</span>
                            </span>
                        </div>
                    </div>
                </header>

                <!-- BODY -->
                <div class="sheet-body">
                    <!-- Quick KPI Summary Strip -->
                    <div class="kpi-strip">
                        <div class="kpi-box">
                            <div class="kpi-label">Periode Layanan</div>
                            <div class="kpi-val accent">{{ $invoice->period_label ?? '-' }}</div>
                        </div>
                        <div class="kpi-box">
                            <div class="kpi-label">Jatuh Tempo</div>
                            <div class="kpi-val {{ $isPaid ? 'success' : 'danger' }}">{{ $dueDateStr }}</div>
                        </div>
                        <div class="kpi-box">
                            <div class="kpi-label">{{ $isPaid ? 'Total Terbayar' : 'Sisa Tagihan' }}</div>
                            <div class="kpi-val mono {{ $isPaid ? 'success' : 'danger' }}">
                                Rp {{ number_format($isPaid ? $totalAmount : $remaining, 0, ',', '.') }}
                            </div>
                        </div>
                    </div>

                    <!-- Customer & Invoice Details -->
                    <div class="info-grid">
                        <div class="info-card">
                            <div class="card-eyebrow">Ditagihkan Kepada</div>
                            <div class="customer-name">{{ $customer?->name ?? 'Pelanggan' }}</div>
                            @if(!empty($customer?->customer_code))
                                <div class="code-chip mono">ID: {{ $customer->customer_code }}</div>
                            @endif
                            <div class="cust-detail-line">
                                <strong>Telepon / WA:</strong> {{ $customer?->phone ?? '-' }}
                            </div>
                            <div class="cust-detail-line">
                                <strong>Wilayah / Area:</strong> {{ $areaName }}
                            </div>
                            <div class="cust-detail-line">
                                <strong>Alamat:</strong> {{ $customer?->address ?? '-' }}
                            </div>
                        </div>

                        <div class="info-card">
                            <div class="card-eyebrow">Informasi Dokumen</div>
                            <div class="meta-rows">
                                <div class="meta-row">
                                    <span class="meta-row-left">No. Invoice</span>
                                    <span class="meta-row-right mono">{{ $invoice->invoice_number }}</span>
                                </div>
                                <div class="meta-row">
                                    <span class="meta-row-left">Tanggal Terbit</span>
                                    <span class="meta-row-right">{{ $issuedDateStr }}</span>
                                </div>
                                <div class="meta-row">
                                    <span class="meta-row-left">Batas Bayar</span>
                                    <span class="meta-row-right" style="color: {{ $isPaid ? '#059669' : '#dc2626' }};">{{ $dueDateStr }}</span>
                                </div>
                                @if($promiseDateStr)
                                    <div class="meta-row">
                                        <span class="meta-row-left">Janji Bayar</span>
                                        <span class="meta-row-right" style="color: #7c3aed;">{{ $promiseDateStr }}</span>
                                    </div>
                                @endif
                                @if($lastPayment)
                                    <div class="meta-row">
                                        <span class="meta-row-left">Pembayaran Terakhir</span>
                                        <span class="meta-row-right" style="color: #059669;">
                                            {{ \Carbon\Carbon::parse($lastPayment->payment_date)->format('d/m/Y') }} ({{ strtoupper($lastPayment->payment_method ?? 'CASH') }})
                                        </span>
                                    </div>
                                @endif
                                <div class="meta-row">
                                    <span class="meta-row-left">Kode Verifikasi</span>
                                    <span class="meta-row-right mono">{{ $verifyHash }}</span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Line Items Table -->
                    <div class="items-wrap">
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
                                    <td class="text-center mono" style="font-weight: 700;">01</td>
                                    <td>
                                        <div class="item-title">
                                            {{ $packageName }}
                                            @if($packageSpeed)
                                                <span class="speed-pill">{{ $packageSpeed }} Mbps</span>
                                            @endif
                                        </div>
                                        <div class="item-sub">
                                            {{ $billingModeLabel }}
                                            @if(!empty($invoice->notes))
                                                &middot; {{ $invoice->notes }}
                                            @endif
                                        </div>
                                    </td>
                                    <td style="font-weight: 600;">{{ $invoice->period_label ?? '-' }}</td>
                                    <td class="text-right mono" style="font-weight: 800; color: #0f172a;">
                                        Rp {{ number_format($subtotal, 0, ',', '.') }}
                                    </td>
                                </tr>
                                @if($taxPpn > 0)
                                    <tr>
                                        <td class="text-center mono" style="font-weight: 700;">02</td>
                                        <td>
                                            <div class="item-title">Pajak Pertambahan Nilai (PPN {{ $taxPpn }}%)</div>
                                            <div class="item-sub">Sesuai ketentuan perpajakan layanan telekomunikasi</div>
                                        </td>
                                        <td>{{ $invoice->period_label ?? '-' }}</td>
                                        <td class="text-right mono" style="font-weight: 700;">
                                            Rp {{ number_format($taxAmount, 0, ',', '.') }}
                                        </td>
                                    </tr>
                                @endif
                            </tbody>
                        </table>
                    </div>

                    <!-- Payment Methods & Totals -->
                    <div class="bottom-grid">
                        <div>
                            @if(!empty($banks) && count($banks) > 0)
                                <div class="bank-card">
                                    <div class="card-eyebrow">Rekening Transfer Resmi</div>
                                    <div class="bank-list">
                                        @foreach($banks as $bank)
                                            <div class="bank-row">
                                                <div>
                                                    <div class="bank-name">{{ $bank['bank_name'] ?? $bank['name'] ?? 'BANK' }}</div>
                                                    <div class="bank-holder">a.n {{ $bank['account_name'] ?? $bank['holder'] ?? '-' }}</div>
                                                </div>
                                                <div class="bank-num mono">{{ $bank['account_number'] ?? $bank['number'] ?? '-' }}</div>
                                            </div>
                                        @endforeach
                                    </div>
                                </div>
                            @endif

                            <div class="stamp-wrap">
                                <span class="official-stamp {{ $statusKey }}">
                                    @if($isPaid)
                                        ✓ LUNAS / TERVERIFIKASI
                                    @elseif($isPartial)
                                        ◐ BAYAR SEBAGIAN
                                    @else
                                        ! MENUNGGU PEMBAYARAN
                                    @endif
                                </span>
                            </div>
                        </div>

                        <div class="totals-card">
                            <div class="totals-inner">
                                <div class="tot-row">
                                    <span>Subtotal</span>
                                    <span class="mono" style="font-weight: 700;">Rp {{ number_format($subtotal, 0, ',', '.') }}</span>
                                </div>
                                @if($taxPpn > 0)
                                    <div class="tot-row">
                                        <span>PPN ({{ $taxPpn }}%)</span>
                                        <span class="mono" style="font-weight: 700;">Rp {{ number_format($taxAmount, 0, ',', '.') }}</span>
                                    </div>
                                @endif
                                @if($discountAmount > 0)
                                    <div class="tot-row" style="color: #047857; font-weight: 700;">
                                        <span>Diskon{{ $discountReason !== '' ? ' (' . $discountReason . ')' : '' }}</span>
                                        <span class="mono">- Rp {{ number_format($discountAmount, 0, ',', '.') }}</span>
                                    </div>
                                @endif
                                @if($verifiedPaid > 0)
                                    <div class="tot-row paid-row">
                                        <span>Sudah Dibayar (Valid)</span>
                                        <span class="mono">- Rp {{ number_format($verifiedPaid, 0, ',', '.') }}</span>
                                    </div>
                                @endif
                                @if($pendingPaid > 0)
                                    <div class="tot-row pending-row">
                                        <span>Menunggu Validasi</span>
                                        <span class="mono">Rp {{ number_format($pendingPaid, 0, ',', '.') }}</span>
                                    </div>
                                @endif
                            </div>

                            <div class="tot-grand-bar">
                                <span class="tot-grand-label">Total Tagihan</span>
                                <span class="tot-grand-val mono">Rp {{ number_format($totalAmount, 0, ',', '.') }}</span>
                            </div>

                            <div class="remaining-strip {{ $remaining > 0 ? 'due' : 'settled' }}">
                                <span>{{ $remaining > 0 ? 'Sisa Harus Dibayar' : 'Status Pembayaran' }}</span>
                                <span class="mono">{{ $remaining > 0 ? 'Rp ' . number_format($remaining, 0, ',', '.') : 'LUNAS (Rp 0)' }}</span>
                            </div>
                        </div>
                    </div>

                    <!-- Payment History Table (If Any) -->
                    @if($paymentsCollection->count() > 0)
                        <div class="history-section">
                            <div class="history-heading">Riwayat Pembayaran Tagihan Ini</div>
                            <table class="history-table">
                                <thead>
                                    <tr>
                                        <th style="width: 7%;" class="text-center">No</th>
                                        <th style="width: 18%;">Tanggal</th>
                                        <th style="width: 17%;">Metode</th>
                                        <th style="width: 24%;">Petugas / Kasir</th>
                                        <th style="width: 14%;" class="text-center">Status</th>
                                        <th style="width: 20%;" class="text-right">Nominal</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($paymentsCollection as $idx => $pay)
                                        <tr>
                                            <td class="text-center mono">{{ $idx + 1 }}</td>
                                            <td>{{ !empty($pay->payment_date) ? \Carbon\Carbon::parse($pay->payment_date)->format('d/m/Y') : '-' }}</td>
                                            <td style="font-weight: 700; text-transform: uppercase;">{{ $pay->payment_method ?? 'CASH' }}</td>
                                            <td>{{ $pay->collector?->name ?? 'Sistem / Kasir' }}</td>
                                            <td class="text-center">
                                                @if(($pay->status ?? '') === 'verified')
                                                    <span style="color: #059669; font-weight: 800;">VALID</span>
                                                @else
                                                    <span style="color: #d97706; font-weight: 800;">PENDING</span>
                                                @endif
                                            </td>
                                            <td class="text-right mono" style="font-weight: 800;">Rp {{ number_format((float)$pay->amount, 0, ',', '.') }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif

                    <!-- Signatures -->
                    <div class="sign-grid">
                        <div class="sign-col">
                            <div class="sign-role">Pelanggan / Penyetor,</div>
                            <div class="sign-name">{{ $customer?->name ?? 'Pelanggan' }}</div>
                            <div class="sign-sub">Pelanggan Layanan Internet</div>
                        </div>
                        <div class="sign-col">
                            <div class="sign-role">{{ now()->translatedFormat('d F Y') }} &middot; Petugas / Kasir,</div>
                            <div class="sign-name">{{ $collectorName }}</div>
                            <div class="sign-sub">{{ $companyName }}</div>
                        </div>
                    </div>
                </div>

                <!-- Footer -->
                <footer class="sheet-footer">
                    <span>Dokumen sah diterbitkan oleh sistem billing <strong>{{ $companyName }}</strong>.</span>
                    <span class="mono">Dicetak {{ now()->format('d/m/Y H:i') }} WIB &middot; #{{ $verifyHash }}</span>
                </footer>
            </article>
        @endif
    </div>

    <style id="dynamicPageRule"></style>
    <script>
        @if($activeTemplate === 'thermal_pro')
            function toggleThermalWidth() {
                var sheet = document.getElementById('thermalSheet');
                var btn = document.getElementById('thermalWidthBtn');
                var pageStyle = document.getElementById('dynamicPageRule');
                if (!sheet || !btn) return;
                var is58 = sheet.classList.toggle('width-58');
                btn.textContent = is58 ? 'Lebar: 58mm' : 'Lebar: 80mm';
                if (pageStyle) {
                    pageStyle.textContent = is58
                        ? '@media print { @page { size: 58mm auto; margin: 1mm; } }'
                        : '@media print { @page { size: 80mm auto; margin: 1.5mm; } }';
                }
            }
        @else
            function togglePaperSize() {
                var btn = document.getElementById('paperSizeBtn');
                var pageStyle = document.getElementById('dynamicPageRule');
                var pdfLink = document.getElementById('pdfDownloadLink');
                var isA5 = document.body.classList.toggle('paper-a5');
                if (btn) {
                    btn.textContent = isA5 ? 'Kertas: A5 (Hemat ½ A4)' : 'Kertas: A4 (1 Hal)';
                }
                if (pageStyle) {
                    pageStyle.textContent = isA5
                        ? '@media print { @page { size: A5 portrait; margin: 4mm; } }'
                        : '@media print { @page { size: A4 portrait; margin: 6mm; } }';
                }
                if (pdfLink) {
                    var baseHref = pdfLink.getAttribute('href').replace(/&paper=a5/g, '');
                    pdfLink.setAttribute('href', isA5 ? (baseHref + '&paper=a5') : baseHref);
                }
            }
        @endif
    </script>
</body>
</html>
