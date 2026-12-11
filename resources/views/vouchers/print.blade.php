@php
    $brand = $brand ?? [
        'name' => \App\Models\Setting::get('company_name') ?: \App\Models\Setting::get('app_name', config('app.name', 'VIZBILL')),
        'phone' => \App\Models\Setting::get('company_phone', ''),
        'website' => \App\Models\Setting::get('company_website', ''),
        'hotspot_dns' => \App\Models\Setting::get('hotspot_dns_name') ?: 'http://hotspot.login',
        'logo_url' => null,
        'default_reseller_name' => null,
        'default_reseller_phone' => null,
    ];
    $initialTemplate = $initialTemplate ?? 'executive_indigo';
    $voucherCount = count($vouchers);

    $templatesMeta = [
        'executive_indigo' => ['name' => 'Executive Indigo',  'dot' => 'linear-gradient(135deg,#1e1b4b,#4f46e5)', 'badge' => null],
        'emerald_fintech'  => ['name' => 'Emerald Fintech',   'dot' => 'linear-gradient(135deg,#059669,#14b8a6)', 'badge' => null],
        'obsidian_gold'    => ['name' => 'Obsidian Gold VIP', 'dot' => 'linear-gradient(135deg,#0f172a,#d4af37)', 'badge' => null],
        'royal_violet'     => ['name' => 'Royal Violet',      'dot' => 'linear-gradient(135deg,#4c1d95,#a855f7)', 'badge' => null],
        'sunset_coral'     => ['name' => 'Sunset Coral',      'dot' => 'linear-gradient(135deg,#ea580c,#f43f5e)', 'badge' => null],
        'ocean_breeze'     => ['name' => 'Ocean Breeze',      'dot' => 'linear-gradient(135deg,#0369a1,#38bdf8)', 'badge' => null],
        'boarding_pass'    => ['name' => 'Boarding Pass',     'dot' => 'linear-gradient(135deg,#0f172a,#0ea5e9)', 'badge' => null],
        'nordic_minimal'   => ['name' => 'Nordic Hemat',      'dot' => 'linear-gradient(135deg,#0f172a,#94a3b8)', 'badge' => null],
        'mikhmon_pro'      => ['name' => 'Mikhmon Pro',       'dot' => 'linear-gradient(135deg,#10b981,#f59e0b)', 'badge' => null],
        'thermal_pos'      => ['name' => 'Thermal POS',       'dot' => 'linear-gradient(135deg,#334155,#64748b)', 'badge' => null],
        'cyber_hud'        => ['name' => 'Cyber HUD',         'dot' => 'linear-gradient(135deg,#06b6d4,#7c3aed)', 'badge' => 'PRO'],
        'smart_card'       => ['name' => 'Smart Metal Card',  'dot' => 'linear-gradient(135deg,#1e293b,#f59e0b)', 'badge' => 'PRO'],
        'vertical_badge'   => ['name' => 'Vertical ID Pass',  'dot' => 'linear-gradient(135deg,#2563eb,#ec4899)', 'badge' => 'PRO'],
        'split_ribbon'     => ['name' => 'Split Spine',       'dot' => 'linear-gradient(135deg,#0f766e,#0f172a)', 'badge' => 'PRO'],
        'glass_aurora'     => ['name' => 'Aurora Bento',      'dot' => 'linear-gradient(135deg,#6366f1,#f472b6)', 'badge' => 'PRO'],
        'coupon_stub'      => ['name' => 'Tear-Off Ticket',   'dot' => 'linear-gradient(135deg,#b45309,#fef3c7)', 'badge' => 'PRO'],
    ];

    $tierColorForPrice = function (float $price): array {
        if ($price <= 0)     return ['#059669', '#ecfdf5', '#a7f3d0']; // Gratis - Emerald
        if ($price <= 2500)  return ['#0284c7', '#f0f9ff', '#bae6fd']; // <= 2.5k - Sky
        if ($price <= 5000)  return ['#4f46e5', '#eef2ff', '#c7d2fe']; // <= 5k - Indigo
        if ($price <= 10000) return ['#7c3aed', '#f5f3ff', '#ddd6fe']; // <= 10k - Violet
        if ($price <= 25000) return ['#d97706', '#fffbeb', '#fde68a']; // <= 25k - Amber
        return ['#dc2626', '#fef2f2', '#fecaca'];                      // > 25k - Crimson
    };
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Studio Cetak Voucher ({{ $voucherCount }}) - {{ $brand['name'] }}</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@600;700;800&family=Playfair+Display:wght@700;800&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js" defer></script>
    <style>
        * { box-sizing: border-box; }
        html, body {
            margin: 0;
            padding: 0;
            font-family: 'Plus Jakarta Sans', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif;
            background: #e2e8f0;
            color: #0f172a;
            -webkit-font-smoothing: antialiased;
        }
        .mono {
            font-family: 'JetBrains Mono', ui-monospace, monospace;
            font-variant-numeric: tabular-nums;
        }

        /* ═══════════════════════════════════════════════════════════
           STUDIO TOOLBAR (SCREEN ONLY)
           ═══════════════════════════════════════════════════════════ */
        .studio-bar {
            position: sticky;
            top: 0;
            z-index: 100;
            background: rgba(15, 23, 42, 0.96);
            backdrop-filter: blur(14px);
            color: #f8fafc;
            border-bottom: 1px solid rgba(255, 255, 255, 0.1);
            box-shadow: 0 8px 30px rgba(15, 23, 42, 0.28);
            padding: 10px 16px;
        }
        .studio-inner {
            max-width: 1220px;
            margin: 0 auto;
            display: flex;
            flex-direction: column;
            gap: 9px;
        }
        .studio-row {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
        }
        .studio-brand {
            display: flex;
            align-items: center;
            gap: 9px;
        }
        .studio-title {
            font-size: 13.5px;
            font-weight: 800;
            color: #ffffff;
            letter-spacing: -0.01em;
        }
        .studio-pill {
            font-size: 10.5px;
            font-weight: 700;
            padding: 2px 9px;
            border-radius: 999px;
            background: rgba(99, 102, 241, 0.22);
            color: #c7d2fe;
            border: 1px solid rgba(129, 140, 248, 0.35);
        }

        /* Template Switcher Strip */
        .tpl-strip {
            display: flex;
            flex-wrap: wrap;
            gap: 5px;
            align-items: center;
        }
        .tpl-btn {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 5px 10px;
            border-radius: 9px;
            font-family: inherit;
            font-size: 11px;
            font-weight: 700;
            color: #cbd5e1;
            background: rgba(255, 255, 255, 0.06);
            border: 1px solid rgba(255, 255, 255, 0.11);
            cursor: pointer;
            transition: all 0.15s ease;
        }
        .tpl-btn:hover {
            background: rgba(255, 255, 255, 0.14);
            color: #ffffff;
        }
        .tpl-btn.active {
            background: #ffffff;
            color: #0f172a;
            border-color: #ffffff;
            box-shadow: 0 3px 12px rgba(0, 0, 0, 0.25);
        }
        .tpl-dot {
            width: 10px;
            height: 10px;
            border-radius: 50%;
            flex-shrink: 0;
            border: 1px solid rgba(255, 255, 255, 0.45);
        }
        .tpl-pro-tag {
            font-size: 8px;
            font-weight: 800;
            letter-spacing: 0.06em;
            padding: 1px 4px;
            border-radius: 4px;
            background: linear-gradient(135deg, #06b6d4, #6366f1);
            color: #ffffff;
            line-height: 1.1;
        }
        .tpl-btn.active .tpl-pro-tag {
            background: #0f172a;
            color: #38bdf8;
        }

        /* Controls Row */
        .ctrl-group {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 7px;
        }
        .seg-wrap {
            display: inline-flex;
            background: rgba(255, 255, 255, 0.07);
            border: 1px solid rgba(255, 255, 255, 0.12);
            border-radius: 9px;
            padding: 2px;
        }
        .seg-btn {
            border: none;
            background: transparent;
            color: #cbd5e1;
            font-family: inherit;
            font-size: 10.5px;
            font-weight: 700;
            padding: 4px 9px;
            border-radius: 7px;
            cursor: pointer;
            transition: all 0.15s;
        }
        .seg-btn.active {
            background: #6366f1;
            color: #ffffff;
        }
        .toggle-chip {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            padding: 4px 9px;
            border-radius: 8px;
            font-family: inherit;
            font-size: 10.5px;
            font-weight: 700;
            cursor: pointer;
            border: 1px solid rgba(255, 255, 255, 0.15);
            background: rgba(255, 255, 255, 0.05);
            color: #94a3b8;
            transition: all 0.15s;
        }
        .toggle-chip.on {
            background: rgba(16, 185, 129, 0.18);
            border-color: rgba(52, 211, 153, 0.45);
            color: #a7f3d0;
        }
        .override-input {
            background: rgba(255, 255, 255, 0.09);
            border: 1px solid rgba(255, 255, 255, 0.18);
            border-radius: 8px;
            padding: 4px 9px;
            color: #ffffff;
            font-family: inherit;
            font-size: 11px;
            width: 132px;
            outline: none;
        }
        .override-input::placeholder { color: #94a3b8; }
        .override-input:focus {
            border-color: #818cf8;
            background: rgba(255, 255, 255, 0.14);
        }
        .btn-print-main {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 7px 16px;
            border: none;
            border-radius: 10px;
            background: linear-gradient(135deg, #4f46e5, #6366f1);
            color: #ffffff;
            font-family: inherit;
            font-size: 12px;
            font-weight: 800;
            cursor: pointer;
            box-shadow: 0 4px 16px rgba(79, 70, 229, 0.4);
            transition: transform 0.12s, filter 0.15s;
        }
        .btn-print-main:hover { filter: brightness(1.1); transform: translateY(-1px); }

        /* ═══════════════════════════════════════════════════════════
           PRINT CANVAS STAGE
           ═══════════════════════════════════════════════════════════ */
        .stage {
            padding: 20px 14px 44px;
            display: flex;
            justify-content: center;
        }
        .sheet-canvas {
            width: 210mm;
            min-height: 297mm;
            background: #ffffff;
            padding: 7mm;
            border-radius: 14px;
            box-shadow: 0 20px 50px rgba(15, 23, 42, 0.14);
            border: 1px solid #cbd5e1;
        }
        .voucher-grid {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 6px;
            align-items: stretch;
        }
        .voucher-grid.cols-3 { grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 8px; }
        .voucher-grid.cols-4 { grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 6px; }
        .voucher-grid.cols-5 { grid-template-columns: repeat(5, minmax(0, 1fr)); gap: 4.5px; }

        /* Boarding Pass & Smart Metal Card wider grid so horizontal cards look authentic */
        .tpl-boarding_pass .voucher-grid.cols-4,
        .tpl-smart_card .voucher-grid.cols-4 { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 8px; }
        .tpl-boarding_pass .voucher-grid.cols-3,
        .tpl-smart_card .voucher-grid.cols-3 { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 10px; }
        .tpl-boarding_pass .voucher-grid.cols-5,
        .tpl-smart_card .voucher-grid.cols-5 { grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 6px; }

        /* Split Spine wider proportions on 3/4 columns */
        .tpl-split_ribbon .voucher-grid.cols-3 { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 9px; }
        .tpl-split_ribbon .voucher-grid.cols-4 { grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 7px; }
        .tpl-split_ribbon .voucher-grid.cols-5 { grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 5px; }

        /* Thermal POS canvas */
        .tpl-thermal_pos .sheet-canvas {
            width: 82mm;
            min-height: auto;
            padding: 4mm 3mm;
            border-radius: 10px;
        }
        .tpl-thermal_pos.thermal-58 .sheet-canvas {
            width: 60mm;
            padding: 3mm 2mm;
        }
        .tpl-thermal_pos .voucher-grid {
            grid-template-columns: 1fr !important;
            gap: 10px !important;
        }

        /* ═══════════════════════════════════════════════════════════
           BASE VOUCHER CARD STRUCTURE
           ═══════════════════════════════════════════════════════════ */
        .v-card {
            --accent: #4338ca;
            --accent-2: #6366f1;
            --accent-soft: #eef2ff;
            --accent-border: #c7d2fe;
            --head-bg: linear-gradient(135deg, #0f172a 0%, #1e1b4b 55%, #4338ca 100%);
            --head-text: #ffffff;
            --head-sub: #c7d2fe;
            --card-bg: #ffffff;
            --card-border: #cbd5e1;
            --code-bg: #f8fafc;
            --code-border: #cbd5e1;
            --code-text: #0f172a;
            --price-bg: rgba(255, 255, 255, 0.18);
            --price-text: #ffffff;
            --logo-filter: brightness(0) invert(1);
            --foot-bg: #f8fafc;
            --foot-border: #e2e8f0;
            --display-font: 'Plus Jakarta Sans', sans-serif;

            background: var(--card-bg);
            border: 1px solid var(--card-border);
            border-radius: 10px;
            overflow: hidden;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            position: relative;
            break-inside: avoid;
            page-break-inside: avoid;
        }
        .v-main-col {
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            flex: 1;
            min-width: 0;
        }
        /* Structural template-specific helper blocks (hidden by default) */
        .hud-corners,
        .sc-chip-row,
        .vb-lanyard-slot,
        .sp-spine,
        .cp-barcode-wrap {
            display: none;
        }
        .cut-guides .v-card {
            outline: 1px dashed #94a3b8;
            outline-offset: 2px;
        }

        /* Header */
        .v-head {
            background: var(--head-bg);
            color: var(--head-text);
            padding: 7px 9px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 6px;
            position: relative;
        }
        .v-brand-left {
            display: flex;
            align-items: center;
            gap: 5px;
            min-width: 0;
        }
        .v-logo {
            max-height: 18px;
            max-width: 72px;
            width: auto;
            height: auto;
            object-fit: contain;
            display: block;
            filter: var(--logo-filter);
        }
        .v-brand-name {
            font-family: var(--display-font);
            font-size: 10.5px;
            font-weight: 800;
            color: var(--head-text);
            letter-spacing: -0.01em;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        .v-price-pill {
            background: var(--price-bg);
            color: var(--price-text);
            font-size: 10.5px;
            font-weight: 800;
            padding: 2px 7px;
            border-radius: 999px;
            white-space: nowrap;
            border: 1px solid rgba(255, 255, 255, 0.25);
            flex-shrink: 0;
        }

        /* Body */
        .v-body {
            padding: 7px 9px 6px;
            display: flex;
            flex-direction: column;
            gap: 5px;
            flex: 1;
        }
        .bp-left {
            display: flex;
            flex-direction: column;
            gap: 5px;
            width: 100%;
            min-width: 0;
        }
        .v-profile-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 4px;
        }
        .v-profile-name {
            font-size: 9.5px;
            font-weight: 800;
            color: var(--accent);
            text-transform: uppercase;
            letter-spacing: 0.03em;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        .v-meta-chips {
            display: flex;
            align-items: center;
            gap: 3px;
            flex-shrink: 0;
        }
        .v-chip {
            font-size: 8px;
            font-weight: 700;
            padding: 1px 5px;
            border-radius: 5px;
            background: var(--accent-soft);
            color: var(--accent);
            border: 1px solid var(--accent-border);
            white-space: nowrap;
        }

        /* Credential + Optional QR Row */
        .v-cred-wrap {
            display: flex;
            align-items: center;
            gap: 6px;
        }
        .v-cred-box {
            flex: 1;
            min-width: 0;
            background: var(--code-bg);
            border: 1.25px dashed var(--code-border);
            border-radius: 7px;
            padding: 5px 6px;
            text-align: center;
        }
        .v-cred-kicker {
            font-size: 7px;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 0.1em;
            color: #64748b;
            margin-bottom: 1px;
        }
        .v-code-big {
            font-size: 13px;
            font-weight: 800;
            letter-spacing: 0.08em;
            color: var(--code-text);
            word-break: break-all;
            line-height: 1.15;
        }
        .v-dual-cred {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 4px;
            text-align: left;
        }
        .v-dual-item {
            background: #ffffff;
            border: 1px solid var(--code-border);
            border-radius: 5px;
            padding: 2.5px 4px;
        }
        .v-dual-lbl {
            font-size: 6.8px;
            font-weight: 700;
            text-transform: uppercase;
            color: #64748b;
            display: block;
        }
        .v-dual-val {
            font-size: 9.5px;
            font-weight: 800;
            color: var(--code-text);
            word-break: break-all;
        }

        /* QR Box */
        .v-qr-box {
            width: 44px;
            height: 44px;
            padding: 2px;
            background: #ffffff;
            border: 1px solid var(--code-border);
            border-radius: 6px;
            flex-shrink: 0;
            display: flex;
            align-items: center;
            justify-content: center;
            overflow: hidden;
        }
        .v-qr-box canvas,
        .v-qr-box img {
            width: 38px !important;
            height: 38px !important;
            display: block;
        }
        .hide-qr .v-qr-box { display: none !important; }

        /* Login hint & buyer */
        .v-login-hint {
            font-size: 7.4px;
            color: #64748b;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 4px;
        }
        .v-buyer-tag {
            font-size: 7.5px;
            font-weight: 700;
            color: #047857;
            background: #ecfdf5;
            border: 1px solid #a7f3d0;
            padding: 0.5px 5px;
            border-radius: 4px;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            max-width: 56%;
        }

        /* Reseller & WhatsApp Footer Strip */
        .v-reseller-foot {
            background: var(--foot-bg);
            border-top: 1px solid var(--foot-border);
            padding: 4.5px 8px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 5px;
            font-size: 7.8px;
            line-height: 1.25;
        }
        .hide-reseller .v-reseller-foot { display: none !important; }
        .v-reseller-who {
            display: flex;
            align-items: center;
            gap: 3.5px;
            min-width: 0;
            color: #334155;
            font-weight: 700;
        }
        .v-reseller-name {
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        .v-wa-badge {
            display: inline-flex;
            align-items: center;
            gap: 3px;
            color: #047857;
            font-weight: 800;
            white-space: nowrap;
            flex-shrink: 0;
        }
        .v-wa-ico {
            width: 9.5px;
            height: 9.5px;
            color: #10b981;
            flex-shrink: 0;
        }

        /* Density adjustments for 5 columns */
        .cols-5 .v-head { padding: 5px 6px; }
        .cols-5 .v-logo { max-height: 14px; max-width: 54px; }
        .cols-5 .v-brand-name { font-size: 9px; }
        .cols-5 .v-price-pill { font-size: 9px; padding: 1.5px 5px; }
        .cols-5 .v-body { padding: 5px 6px 4px; gap: 3.5px; }
        .cols-5 .v-profile-name { font-size: 8.2px; }
        .cols-5 .v-chip { font-size: 7px; padding: 0.5px 4px; }
        .cols-5 .v-code-big { font-size: 11px; letter-spacing: 0.05em; }
        .cols-5 .v-qr-box { width: 36px; height: 36px; }
        .cols-5 .v-qr-box canvas, .cols-5 .v-qr-box img { width: 32px !important; height: 32px !important; }
        .cols-5 .v-reseller-foot { padding: 3.5px 6px; font-size: 6.9px; }
        .cols-5 .bp-left { gap: 3.5px; }
        .tpl-vertical_badge .cols-5 .v-qr-box { width: 46px; height: 46px; }
        .tpl-vertical_badge .cols-5 .v-qr-box canvas,
        .tpl-vertical_badge .cols-5 .v-qr-box img { width: 38px !important; height: 38px !important; }
        .tpl-smart_card .cols-5 .v-code-big { font-size: 13px; letter-spacing: 0.1em; }
        .tpl-split_ribbon .cols-5 .sp-spine { min-width: 46px; padding: 5px 3px; }
        .tpl-split_ribbon .cols-5 .sp-spine-price { font-size: 9.5px; }
        .tpl-coupon_stub .v-body { padding-bottom: 8px; }

        /* ═══════════════════════════════════════════════════════════
           10 DISTINCT MODERN VOUCHER TEMPLATES
           ═══════════════════════════════════════════════════════════ */

        /* 1. Executive Indigo (Default) */
        .tpl-executive_indigo .v-card {
            --accent: #4338ca;
            --accent-soft: #eef2ff;
            --accent-border: #c7d2fe;
            --head-bg: linear-gradient(135deg, #0f172a 0%, #1e1b4b 52%, #4338ca 100%);
            --head-text: #ffffff;
            --price-bg: rgba(255, 255, 255, 0.18);
            --price-text: #ffffff;
            --card-border: #c7d2fe;
            --code-bg: #f8faff;
            --code-border: #818cf8;
            --logo-filter: brightness(0) invert(1);
        }

        /* 2. Emerald Fintech */
        .tpl-emerald_fintech .v-card {
            --accent: #059669;
            --accent-soft: #ecfdf5;
            --accent-border: #a7f3d0;
            --head-bg: #ffffff;
            --head-text: #064e3b;
            --price-bg: #059669;
            --price-text: #ffffff;
            --card-border: #a7f3d0;
            --code-bg: #f0fdf9;
            --code-border: #34d399;
            --foot-bg: #ecfdf5;
            --foot-border: #d1fae5;
            --logo-filter: brightness(0) saturate(100%) invert(21%) sepia(48%) saturate(1280%) hue-rotate(132deg) brightness(92%) contrast(96%);
            border-top: 4px solid #059669;
        }
        .tpl-emerald_fintech .v-head { border-bottom: 1px solid #d1fae5; }

        /* 3. Obsidian Gold VIP */
        .tpl-obsidian_gold .v-card {
            --accent: #9a6e14;
            --accent-soft: #fdfaf0;
            --accent-border: #e7d193;
            --head-bg: linear-gradient(135deg, #090b10 0%, #171c26 65%, #232a38 100%);
            --head-text: #f8e7b5;
            --price-bg: linear-gradient(135deg, #b4831a, #e2c15a);
            --price-text: #0f172a;
            --card-bg: #fffdf8;
            --card-border: #d9be74;
            --code-bg: #11141c;
            --code-border: #d4af37;
            --code-text: #f8e7b5;
            --foot-bg: #fbf6e8;
            --foot-border: #e9d9ab;
            --display-font: 'Playfair Display', Georgia, serif;
            --logo-filter: brightness(0) invert(89%) sepia(26%) saturate(520%) hue-rotate(354deg) brightness(102%) contrast(94%);
        }
        .tpl-obsidian_gold .v-head { border-bottom: 2px solid #d4af37; }
        .tpl-obsidian_gold .v-cred-kicker { color: #d4af37; }
        .tpl-obsidian_gold .v-dual-item { background: #1a1f2b; border-color: #6b5620; }
        .tpl-obsidian_gold .v-dual-lbl { color: #cbd5e1; }

        /* 4. Royal Violet */
        .tpl-royal_violet .v-card {
            --accent: #7c3aed;
            --accent-soft: #f5f3ff;
            --accent-border: #ddd6fe;
            --head-bg: linear-gradient(135deg, #2e1065 0%, #6d28d9 55%, #a855f7 100%);
            --head-text: #ffffff;
            --price-bg: rgba(255, 255, 255, 0.22);
            --price-text: #ffffff;
            --card-border: #ddd6fe;
            --code-bg: #faf5ff;
            --code-border: #a855f7;
            --foot-bg: #f5f3ff;
            --foot-border: #e9d5ff;
            --logo-filter: brightness(0) invert(1);
        }

        /* 5. Sunset Coral */
        .tpl-sunset_coral .v-card {
            --accent: #ea580c;
            --accent-soft: #fff7ed;
            --accent-border: #fed7aa;
            --head-bg: linear-gradient(135deg, #c2410c 0%, #ea580c 52%, #f43f5e 100%);
            --head-text: #ffffff;
            --price-bg: rgba(255, 255, 255, 0.22);
            --price-text: #ffffff;
            --card-border: #fdba74;
            --code-bg: #fffaf5;
            --code-border: #fb923c;
            --foot-bg: #fff7ed;
            --foot-border: #fed7aa;
            --logo-filter: brightness(0) invert(1);
        }

        /* 6. Ocean Breeze */
        .tpl-ocean_breeze .v-card {
            --accent: #0369a1;
            --accent-soft: #f0f9ff;
            --accent-border: #bae6fd;
            --head-bg: #ffffff;
            --head-text: #0c4a6e;
            --price-bg: #0284c7;
            --price-text: #ffffff;
            --card-border: #bae6fd;
            --code-bg: #f8fcff;
            --code-border: #38bdf8;
            --foot-bg: #f0f9ff;
            --foot-border: #bae6fd;
            --logo-filter: brightness(0) saturate(100%) invert(19%) sepia(68%) saturate(1800%) hue-rotate(182deg) brightness(92%) contrast(96%);
            border-left: 5px solid #0284c7;
            border-radius: 6px 10px 10px 6px;
        }
        .tpl-ocean_breeze .v-head { border-bottom: 1px solid #e0f2fe; }

        /* 7. Boarding Pass (Horizontal Perforated Ticket) */
        .tpl-boarding_pass .v-card {
            --accent: #0f172a;
            --accent-soft: #f0f9ff;
            --accent-border: #bae6fd;
            --head-bg: linear-gradient(135deg, #0f172a 0%, #0369a1 100%);
            --head-text: #ffffff;
            --price-bg: #38bdf8;
            --price-text: #0f172a;
            --card-border: #94a3b8;
            --code-bg: #f8fafc;
            --code-border: #0284c7;
            --foot-bg: #f1f5f9;
            --foot-border: #cbd5e1;
            --logo-filter: brightness(0) invert(1);
            border-radius: 12px;
        }
        .tpl-boarding_pass .v-body {
            flex-direction: row;
            align-items: stretch;
            gap: 0;
            padding: 0;
        }
        .tpl-boarding_pass .bp-left {
            flex: 1.25;
            padding: 8px 10px;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            gap: 5px;
            border-right: 1.5px dashed #94a3b8;
            position: relative;
        }
        .tpl-boarding_pass .bp-left::before,
        .tpl-boarding_pass .bp-left::after {
            content: '';
            position: absolute;
            right: -6px;
            width: 11px;
            height: 11px;
            border-radius: 50%;
            background: #ffffff;
            border: 1px solid #94a3b8;
            z-index: 2;
        }
        .tpl-boarding_pass .bp-left::before { top: -6px; }
        .tpl-boarding_pass .bp-left::after { bottom: -6px; }
        .tpl-boarding_pass .bp-right {
            flex: 0.95;
            padding: 8px 9px;
            background: #f8fafc;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            gap: 5px;
        }

        /* 8. Nordic Minimal (Ultra Ink-Saving Monochrome) */
        .tpl-nordic_minimal .v-card {
            --accent: #0f172a;
            --accent-soft: #f8fafc;
            --accent-border: #cbd5e1;
            --head-bg: #ffffff;
            --head-text: #0f172a;
            --price-bg: #0f172a;
            --price-text: #ffffff;
            --card-border: #334155;
            --code-bg: #ffffff;
            --code-border: #0f172a;
            --foot-bg: #ffffff;
            --foot-border: #cbd5e1;
            --logo-filter: brightness(0) saturate(100%) invert(7%) sepia(24%) saturate(1400%) hue-rotate(188deg) brightness(96%) contrast(96%);
            border-radius: 7px;
        }
        .tpl-nordic_minimal .v-head { border-bottom: 1.5px solid #0f172a; }

        /* 9. Mikhmon Pro (Dynamic Price-Tier Color Band per Card) */
        .tpl-mikhmon_pro .v-card {
            --accent: var(--tier-main, #4f46e5);
            --accent-soft: var(--tier-soft, #eef2ff);
            --accent-border: var(--tier-border, #c7d2fe);
            --head-bg: var(--tier-main, #4f46e5);
            --head-text: #ffffff;
            --price-bg: #ffffff;
            --price-text: var(--tier-main, #4f46e5);
            --card-border: var(--tier-main, #4f46e5);
            --code-bg: var(--tier-soft, #eef2ff);
            --code-border: var(--tier-main, #4f46e5);
            --foot-bg: #ffffff;
            --foot-border: var(--tier-border, #c7d2fe);
            --logo-filter: brightness(0) invert(1);
            border-width: 1.5px;
        }
        .tpl-mikhmon_pro .v-code-big {
            font-size: 14.5px;
            letter-spacing: 0.1em;
        }

        /* 10. Thermal POS Receipt (58mm / 80mm) */
        .tpl-thermal_pos .v-card {
            --accent: #0f172a;
            --accent-soft: #ffffff;
            --accent-border: #0f172a;
            --head-bg: #ffffff;
            --head-text: #0f172a;
            --price-bg: #0f172a;
            --price-text: #ffffff;
            --card-border: #0f172a;
            --code-bg: #ffffff;
            --code-border: #0f172a;
            --foot-bg: #ffffff;
            --foot-border: #0f172a;
            --logo-filter: grayscale(100%) contrast(1.4);
            border: none;
            border-bottom: 1.5px dashed #0f172a;
            border-radius: 0;
            padding-bottom: 8px;
            font-family: 'JetBrains Mono', ui-monospace, monospace;
        }
        .tpl-thermal_pos .v-head {
            flex-direction: column;
            text-align: center;
            padding: 4px 4px 6px;
            border-bottom: 1px dashed #0f172a;
        }
        .tpl-thermal_pos .v-logo { max-height: 26px; max-width: 120px; margin: 0 auto 2px; }
        .tpl-thermal_pos .v-brand-name { font-size: 12px; }
        .tpl-thermal_pos .v-price-pill { font-size: 12px; padding: 2px 10px; margin-top: 2px; }
        .tpl-thermal_pos .v-code-big { font-size: 16px; letter-spacing: 0.12em; }
        .tpl-thermal_pos .v-reseller-foot {
            flex-direction: column;
            align-items: center;
            text-align: center;
            border-top: 1px dashed #0f172a;
            font-size: 8.8px;
            padding: 5px 4px 2px;
        }
        .tpl-thermal_pos.thermal-58 .v-code-big { font-size: 13.5px; }
        .tpl-thermal_pos.thermal-58 .v-reseller-foot { font-size: 7.8px; }

        /* ═══════════════════════════════════════════════════════════
           6 ARCHITECTURALLY DISTINCT PRO TEMPLATES (11 - 16)
           ═══════════════════════════════════════════════════════════ */

        /* 11. CYBER HUD (Futuristic Sci-Fi Chamfered Tech Interface) */
        .tpl-cyber_hud .v-card {
            --accent: #22d3ee;
            --accent-soft: rgba(34, 211, 238, 0.14);
            --accent-border: rgba(34, 211, 238, 0.45);
            --head-bg: linear-gradient(120deg, #020617 0%, #0f172a 60%, #164e63 100%);
            --head-text: #ecfeff;
            --price-bg: linear-gradient(135deg, #06b6d4, #8b5cf6);
            --price-text: #ffffff;
            --card-bg: #070d19;
            --card-border: #1e3a5f;
            --code-bg: rgba(15, 23, 42, 0.92);
            --code-border: #22d3ee;
            --code-text: #67e8f9;
            --foot-bg: #030712;
            --foot-border: #164e63;
            --logo-filter: brightness(0) invert(1);
            background-color: #070d19;
            background-image:
                radial-gradient(circle at 88% 12%, rgba(139, 92, 246, 0.24) 0%, transparent 45%),
                linear-gradient(rgba(34, 211, 238, 0.06) 1px, transparent 1px),
                linear-gradient(90deg, rgba(34, 211, 238, 0.06) 1px, transparent 1px);
            background-size: 100% 100%, 10px 10px, 10px 10px;
            border-radius: 3px;
            border-left: 3px solid #22d3ee;
            box-shadow: inset 0 0 0 1px rgba(34, 211, 238, 0.22);
        }
        .tpl-cyber_hud .hud-corners {
            display: block;
            pointer-events: none;
            position: absolute;
            inset: 3px;
            z-index: 3;
        }
        .tpl-cyber_hud .hud-corners::before,
        .tpl-cyber_hud .hud-corners::after {
            content: '';
            position: absolute;
            width: 9px;
            height: 9px;
            border-color: #22d3ee;
            border-style: solid;
        }
        .tpl-cyber_hud .hud-corners::before {
            top: 0; right: 0;
            border-width: 1.5px 1.5px 0 0;
        }
        .tpl-cyber_hud .hud-corners::after {
            bottom: 0; right: 0;
            border-width: 0 1.5px 1.5px 0;
        }
        .tpl-cyber_hud .v-head {
            padding: 6px 9px;
            border-bottom: 1px solid rgba(34, 211, 238, 0.32);
        }
        .tpl-cyber_hud .v-price-pill {
            border-radius: 3px;
            border: none;
            clip-path: polygon(6px 0, 100% 0, calc(100% - 6px) 100%, 0 100%);
            padding: 2.5px 10px;
            letter-spacing: 0.03em;
        }
        .tpl-cyber_hud .v-profile-name {
            color: #38bdf8;
            letter-spacing: 0.08em;
        }
        .tpl-cyber_hud .v-chip {
            border-radius: 2px;
            background: rgba(139, 92, 246, 0.2);
            color: #ddd6fe;
            border-color: rgba(167, 139, 250, 0.5);
        }
        .tpl-cyber_hud .v-cred-box {
            border-style: solid;
            border-width: 1px;
            border-radius: 4px;
            box-shadow: inset 0 0 12px rgba(34, 211, 238, 0.16);
        }
        .tpl-cyber_hud .v-cred-kicker { color: #38bdf8; letter-spacing: 0.16em; }
        .tpl-cyber_hud .v-dual-item { background: #0f172a; border-color: #164e63; }
        .tpl-cyber_hud .v-dual-lbl { color: #94a3b8; }
        .tpl-cyber_hud .v-qr-box {
            border-radius: 3px;
            border: 1.5px solid #22d3ee;
            box-shadow: 0 0 8px rgba(34, 211, 238, 0.28);
        }
        .tpl-cyber_hud .v-login-hint { color: #94a3b8; }
        .tpl-cyber_hud .v-login-hint strong { color: #e2e8f0; }
        .tpl-cyber_hud .v-reseller-who { color: #e2e8f0; }
        .tpl-cyber_hud .v-wa-badge { color: #34d399; }

        /* 12. SMART METAL CARD (Contactless EMV Bank / Apple Card Layout) */
        .tpl-smart_card .v-card {
            --accent: #f59e0b;
            --accent-soft: rgba(245, 158, 11, 0.16);
            --accent-border: rgba(251, 191, 36, 0.45);
            --head-bg: transparent;
            --head-text: #f8fafc;
            --price-bg: linear-gradient(135deg, #d97706 0%, #fbbf24 55%, #f59e0b 100%);
            --price-text: #0f172a;
            --card-bg: #0f172a;
            --card-border: #334155;
            --code-bg: rgba(255, 255, 255, 0.06);
            --code-border: rgba(251, 191, 36, 0.45);
            --code-text: #ffffff;
            --foot-bg: rgba(2, 6, 23, 0.55);
            --foot-border: rgba(255, 255, 255, 0.1);
            --logo-filter: brightness(0) invert(1);
            background:
                radial-gradient(ellipse at 18% 0%, rgba(56, 189, 248, 0.18) 0%, transparent 50%),
                radial-gradient(ellipse at 86% 96%, rgba(245, 158, 11, 0.22) 0%, transparent 52%),
                linear-gradient(135deg, #0b1120 0%, #1e293b 50%, #0f172a 100%);
            border-radius: 13px;
            box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.16);
        }
        .tpl-smart_card .v-head {
            padding: 9px 12px 5px;
        }
        .tpl-smart_card .v-logo { max-height: 20px; max-width: 88px; }
        .tpl-smart_card .v-price-pill {
            font-size: 11px;
            padding: 3px 9px;
            border: none;
            box-shadow: 0 2px 8px rgba(245, 158, 11, 0.35);
        }
        .tpl-smart_card .sc-chip-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 0 12px 2px;
            gap: 8px;
        }
        .tpl-smart_card .sc-chip-left {
            display: flex;
            align-items: center;
            gap: 7px;
        }
        .tpl-smart_card .sc-emv {
            width: 28px;
            height: 20px;
            border-radius: 4px;
            background: linear-gradient(135deg, #fde68a 0%, #d97706 50%, #fef08a 100%);
            border: 1px solid #b45309;
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }
        .tpl-smart_card .sc-card-label {
            font-size: 7.5px;
            font-weight: 800;
            letter-spacing: 0.18em;
            text-transform: uppercase;
            color: #94a3b8;
        }
        .tpl-smart_card .v-body {
            padding: 4px 12px 8px;
            gap: 6px;
        }
        .tpl-smart_card .v-profile-name {
            color: #fbbf24;
            font-size: 10px;
            letter-spacing: 0.08em;
        }
        .tpl-smart_card .v-cred-box {
            border-style: solid;
            border-width: 1px;
            border-radius: 9px;
            padding: 7px 10px;
            text-align: left;
            backdrop-filter: blur(4px);
        }
        .tpl-smart_card .v-cred-kicker { color: #cbd5e1; font-size: 6.8px; letter-spacing: 0.15em; }
        .tpl-smart_card .v-code-big {
            font-size: 16px;
            letter-spacing: 0.16em;
            color: #ffffff;
            text-shadow: 0 1px 2px rgba(0, 0, 0, 0.5);
        }
        .tpl-smart_card .v-dual-item { background: rgba(15, 23, 42, 0.72); border-color: rgba(251, 191, 36, 0.35); }
        .tpl-smart_card .v-dual-lbl { color: #cbd5e1; }
        .tpl-smart_card .v-qr-box {
            width: 50px;
            height: 50px;
            border-radius: 8px;
            border: 1.5px solid rgba(251, 191, 36, 0.7);
        }
        .tpl-smart_card .v-qr-box canvas,
        .tpl-smart_card .v-qr-box img { width: 44px !important; height: 44px !important; }
        .tpl-smart_card .v-login-hint { color: #94a3b8; }
        .tpl-smart_card .v-login-hint strong { color: #f1f5f9; }
        .tpl-smart_card .v-reseller-foot { padding: 6px 12px; }
        .tpl-smart_card .v-reseller-who { color: #f1f5f9; }
        .tpl-smart_card .v-wa-badge { color: #fbbf24; }
        .tpl-smart_card .v-wa-ico { color: #fbbf24; }

        /* 13. VERTICAL ID PASS (Portrait Event / VIP Lanyard Badge) */
        .tpl-vertical_badge .v-card {
            --accent: #2563eb;
            --accent-soft: #eff6ff;
            --accent-border: #bfdbfe;
            --head-bg: linear-gradient(155deg, #1d4ed8 0%, #3b82f6 52%, #ec4899 100%);
            --head-text: #ffffff;
            --price-bg: #ffffff;
            --price-text: #1d4ed8;
            --card-bg: #ffffff;
            --card-border: #cbd5e1;
            --code-bg: #f8fafc;
            --code-border: #3b82f6;
            --code-text: #0f172a;
            --foot-bg: #0f172a;
            --foot-border: #0f172a;
            --logo-filter: brightness(0) invert(1);
            border-radius: 13px;
            text-align: center;
        }
        .tpl-vertical_badge .vb-lanyard-slot {
            display: flex;
            justify-content: center;
            padding: 5px 0 3px;
            background: linear-gradient(90deg, #1d4ed8, #3b82f6, #db2777);
        }
        .tpl-vertical_badge .vb-lanyard-hole {
            width: 28px;
            height: 6px;
            border-radius: 999px;
            background: #ffffff;
            box-shadow: inset 0 1px 2px rgba(15, 23, 42, 0.35);
        }
        .tpl-vertical_badge .v-head {
            flex-direction: column;
            align-items: center;
            justify-content: center;
            gap: 5px;
            padding: 4px 8px 10px;
            border-radius: 0 0 50% 50% / 0 0 13px 13px;
        }
        .tpl-vertical_badge .v-brand-left { justify-content: center; }
        .tpl-vertical_badge .v-price-pill {
            font-size: 11px;
            padding: 2.5px 11px;
            box-shadow: 0 3px 10px rgba(15, 23, 42, 0.18);
            border: none;
        }
        .tpl-vertical_badge .v-body {
            padding: 7px 8px 6px;
            align-items: center;
            gap: 5px;
        }
        .tpl-vertical_badge .v-profile-row {
            flex-direction: column;
            align-items: center;
            gap: 3px;
            width: 100%;
        }
        .tpl-vertical_badge .v-cred-wrap {
            flex-direction: column-reverse;
            align-items: center;
            width: 100%;
            gap: 5px;
        }
        .tpl-vertical_badge .v-qr-box {
            width: 58px;
            height: 58px;
            border-radius: 9px;
            border: 1.5px solid #bfdbfe;
            padding: 3px;
            box-shadow: 0 3px 10px rgba(37, 99, 235, 0.12);
        }
        .tpl-vertical_badge .v-qr-box canvas,
        .tpl-vertical_badge .v-qr-box img { width: 50px !important; height: 50px !important; }
        .tpl-vertical_badge .v-cred-box {
            width: 100%;
            border-style: solid;
            border-width: 1.5px;
            border-radius: 8px;
            padding: 5px 6px;
        }
        .tpl-vertical_badge .v-login-hint {
            width: 100%;
            justify-content: center;
            gap: 6px;
        }
        .tpl-vertical_badge .v-reseller-foot {
            flex-direction: column;
            align-items: center;
            gap: 2px;
            padding: 5px 7px;
        }
        .tpl-vertical_badge .v-reseller-who { color: #f8fafc; justify-content: center; }
        .tpl-vertical_badge .v-wa-badge { color: #6ee7b7; }

        /* 14. SPLIT SPINE (Asymmetric Left Color Spine + Clean Editorial White Panel) */
        .tpl-split_ribbon .v-card {
            --accent: #0f766e;
            --accent-soft: #f0fdfa;
            --accent-border: #99f6e4;
            --head-bg: #ffffff;
            --head-text: #0f172a;
            --price-bg: #0f766e;
            --price-text: #ffffff;
            --card-bg: #ffffff;
            --card-border: #cbd5e1;
            --code-bg: #f8fafc;
            --code-border: #0f766e;
            --code-text: #0f172a;
            --foot-bg: #f8fafc;
            --foot-border: #e2e8f0;
            --logo-filter: none;
            flex-direction: row;
            border-radius: 10px;
        }
        .tpl-split_ribbon .sp-spine {
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: space-between;
            width: 30%;
            min-width: 58px;
            padding: 8px 5px;
            background:
                repeating-linear-gradient(
                    -45deg,
                    rgba(255, 255, 255, 0.05) 0px,
                    rgba(255, 255, 255, 0.05) 4px,
                    transparent 4px,
                    transparent 9px
                ),
                linear-gradient(165deg, #0f172a 0%, #115e59 55%, #0d9488 100%);
            color: #ffffff;
            text-align: center;
            position: relative;
            flex-shrink: 0;
        }
        .tpl-split_ribbon .sp-spine-kicker {
            font-size: 6.8px;
            font-weight: 800;
            letter-spacing: 0.14em;
            text-transform: uppercase;
            color: #99f6e4;
            border-bottom: 1px solid rgba(153, 246, 228, 0.35);
            padding-bottom: 3px;
            width: 100%;
        }
        .tpl-split_ribbon .sp-spine-price {
            font-size: 11.5px;
            font-weight: 800;
            color: #ffffff;
            line-height: 1.15;
            word-break: break-word;
        }
        .tpl-split_ribbon .sp-spine-dur {
            font-size: 8px;
            font-weight: 800;
            background: rgba(255, 255, 255, 0.16);
            border: 1px solid rgba(255, 255, 255, 0.3);
            color: #ffffff;
            padding: 1.5px 6px;
            border-radius: 999px;
            max-width: 100%;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }
        .tpl-split_ribbon .v-head {
            padding: 6px 8px 4px;
            border-bottom: 1px solid #e2e8f0;
        }
        .tpl-split_ribbon .v-head .v-price-pill { display: none; }
        .tpl-split_ribbon .v-meta-chips { display: none; }
        .tpl-split_ribbon .v-cred-box {
            border-left: 3px solid #0f766e;
            border-style: solid;
            border-width: 1px 1px 1px 3px;
            border-color: #cbd5e1 #cbd5e1 #cbd5e1 #0f766e;
            border-radius: 6px;
        }

        /* 15. AURORA BENTO PRO (2026 Soft Mesh Bento Micro-Tiles) */
        .tpl-glass_aurora .v-card {
            --accent: #4f46e5;
            --accent-soft: #eef2ff;
            --accent-border: #c7d2fe;
            --head-bg: transparent;
            --head-text: #0f172a;
            --price-bg: linear-gradient(135deg, #4f46e5, #ec4899);
            --price-text: #ffffff;
            --card-bg: #ffffff;
            --card-border: #c7d2fe;
            --code-bg: #ffffff;
            --code-border: #e0e7ff;
            --code-text: #1e1b4b;
            --foot-bg: rgba(255, 255, 255, 0.92);
            --foot-border: #e0e7ff;
            --logo-filter: none;
            background: linear-gradient(145deg, #eef2ff 0%, #e0f2fe 48%, #fce7f3 100%);
            border-radius: 14px;
            padding: 5px;
            gap: 4px;
        }
        .tpl-glass_aurora .v-main-col { gap: 4px; }
        .tpl-glass_aurora .v-head {
            padding: 0;
            gap: 4px;
        }
        .tpl-glass_aurora .v-brand-left {
            flex: 1;
            background: rgba(255, 255, 255, 0.92);
            border: 1px solid rgba(255, 255, 255, 0.95);
            border-radius: 9px;
            padding: 4px 7px;
            box-shadow: 0 1px 4px rgba(79, 70, 229, 0.08);
        }
        .tpl-glass_aurora .v-price-pill {
            border-radius: 9px;
            padding: 5px 8px;
            border: none;
            box-shadow: 0 2px 6px rgba(79, 70, 229, 0.22);
        }
        .tpl-glass_aurora .v-body {
            padding: 0;
            gap: 4px;
        }
        .tpl-glass_aurora .v-profile-row {
            background: rgba(255, 255, 255, 0.88);
            border: 1px solid rgba(255, 255, 255, 0.95);
            border-radius: 8px;
            padding: 3px 7px;
        }
        .tpl-glass_aurora .v-cred-wrap { gap: 4px; }
        .tpl-glass_aurora .v-cred-box {
            border-style: solid;
            border-width: 1px;
            border-color: rgba(255, 255, 255, 0.95);
            border-radius: 10px;
            box-shadow: 0 2px 6px rgba(15, 23, 42, 0.06);
            padding: 6px;
        }
        .tpl-glass_aurora .v-qr-box {
            border-radius: 10px;
            border: 1px solid rgba(255, 255, 255, 0.95);
            box-shadow: 0 2px 6px rgba(15, 23, 42, 0.06);
        }
        .tpl-glass_aurora .v-login-hint {
            padding: 0 4px;
            color: #475569;
        }
        .tpl-glass_aurora .v-reseller-foot {
            border: 1px solid rgba(255, 255, 255, 0.95);
            border-radius: 9px;
            padding: 4px 7px;
            box-shadow: 0 1px 4px rgba(15, 23, 42, 0.05);
        }

        /* 16. TEAR-OFF TICKET (Perforated Scalloped Cafe / Cinema Coupon + Faux Barcode) */
        .tpl-coupon_stub .v-card {
            --accent: #92400e;
            --accent-soft: #fef3c7;
            --accent-border: #fcd34d;
            --head-bg: #fffbeb;
            --head-text: #451a03;
            --price-bg: #92400e;
            --price-text: #fffbeb;
            --card-bg: #fffdf7;
            --card-border: #d97706;
            --code-bg: #ffffff;
            --code-border: #b45309;
            --code-text: #1c1917;
            --foot-bg: #fef3c7;
            --foot-border: #d97706;
            --display-font: 'Playfair Display', Georgia, serif;
            --logo-filter: none;
            border-style: solid;
            border-width: 1.5px;
            border-radius: 8px;
        }
        .tpl-coupon_stub .v-head {
            border-bottom: 1.5px double #d97706;
            padding: 6px 8px;
        }
        .tpl-coupon_stub .v-price-pill {
            border-radius: 4px;
            border: 1px dashed #fde68a;
            transform: rotate(-1.5deg);
        }
        .tpl-coupon_stub .v-cred-box {
            border-style: solid;
            border-width: 1.5px;
            border-radius: 4px;
            background: #ffffff;
        }
        .tpl-coupon_stub .cp-barcode-wrap {
            display: flex;
            align-items: center;
            gap: 6px;
            margin-top: 2px;
        }
        .tpl-coupon_stub .cp-barcode-bars {
            flex: 1;
            height: 11px;
            background-image: repeating-linear-gradient(
                90deg,
                #1c1917 0px, #1c1917 1.5px,
                transparent 1.5px, transparent 3px,
                #1c1917 3px, #1c1917 4px,
                transparent 4px, transparent 6px,
                #1c1917 6px, #1c1917 8.5px,
                transparent 8.5px, transparent 10px,
                #1c1917 10px, #1c1917 11px,
                transparent 11px, transparent 13.5px
            );
            opacity: 0.78;
        }
        .tpl-coupon_stub .cp-barcode-lbl {
            font-size: 6.8px;
            font-weight: 800;
            letter-spacing: 0.08em;
            color: #78350f;
            white-space: nowrap;
        }
        .tpl-coupon_stub .v-reseller-foot {
            border-top: 1.5px dashed #b45309;
            position: relative;
            padding: 5.5px 9px;
        }
        .tpl-coupon_stub .v-reseller-foot::before,
        .tpl-coupon_stub .v-reseller-foot::after {
            content: '';
            position: absolute;
            top: -6px;
            width: 11px;
            height: 11px;
            border-radius: 50%;
            background: #ffffff;
            border: 1.5px solid #d97706;
            z-index: 3;
        }
        .tpl-coupon_stub .v-reseller-foot::before { left: -6px; }
        .tpl-coupon_stub .v-reseller-foot::after { right: -6px; }

        /* Eco-Ink Mode (Optional Toner Saver for ANY Template) */
        .eco-ink .v-card {
            --head-bg: #ffffff !important;
            --head-text: #0f172a !important;
            --price-bg: #f1f5f9 !important;
            --price-text: #0f172a !important;
            --card-bg: #ffffff !important;
            --code-bg: #ffffff !important;
            --code-text: #0f172a !important;
            --foot-bg: #ffffff !important;
            --logo-filter: none !important;
            background: #ffffff !important;
            background-image: none !important;
            border-top: 3px solid var(--accent) !important;
        }
        .eco-ink .sp-spine {
            background: #f8fafc !important;
            color: #0f172a !important;
            border-right: 1.5px dashed #64748b !important;
        }
        .eco-ink .sp-spine-kicker,
        .eco-ink .sp-spine-price,
        .eco-ink .sp-spine-dur,
        .eco-ink .v-reseller-who,
        .eco-ink .v-login-hint,
        .eco-ink .v-login-hint strong,
        .eco-ink .v-cred-kicker,
        .eco-ink .v-dual-lbl {
            color: #0f172a !important;
        }
        .eco-ink .v-wa-badge { color: #047857 !important; }
        .eco-ink .vb-lanyard-slot { background: #e2e8f0 !important; }
        .eco-ink .v-head { border-bottom: 1px solid var(--accent-border) !important; }
        .eco-ink .v-price-pill { border-color: var(--accent-border) !important; }

        /* Empty State */
        .empty-state {
            text-align: center;
            padding: 60px 20px;
            color: #64748b;
        }

        /* ═══════════════════════════════════════════════════════════
           PRINT STYLES (PERFECT SIDE-BY-SIDE A4 & THERMAL)
           ═══════════════════════════════════════════════════════════ */
        @media print {
            @page {
                size: A4 portrait;
                margin: 6mm;
            }
            html, body {
                background: #ffffff !important;
                margin: 0 !important;
                padding: 0 !important;
                -webkit-print-color-adjust: exact !important;
                print-color-adjust: exact !important;
            }
            .studio-bar { display: none !important; }
            .stage { padding: 0 !important; margin: 0 !important; display: block !important; }
            .sheet-canvas {
                width: 100% !important;
                min-height: auto !important;
                padding: 0 !important;
                margin: 0 !important;
                border: none !important;
                border-radius: 0 !important;
                box-shadow: none !important;
            }
            .tpl-thermal_pos .sheet-canvas {
                width: 100% !important;
                padding: 1mm !important;
            }
            .v-card {
                break-inside: avoid !important;
                page-break-inside: avoid !important;
            }
        }
    </style>
    <style id="dynamicPageRule"></style>
</head>
<body class="tpl-{{ $initialTemplate }} cut-guides" id="studioRoot">

    <!-- ══ STICKY STUDIO TOOLBAR (SCREEN ONLY) ══ -->
    <div class="studio-bar">
        <div class="studio-inner">
            <!-- Row 1: Brand + 10 Template Pills + Print CTA -->
            <div class="studio-row">
                <div class="studio-brand">
                    <span class="studio-title">Studio Cetak Voucher</span>
                    <span class="studio-pill">{{ $voucherCount }} Voucher</span>
                    <span class="studio-pill" id="sheetEstPill">~1 Lembar A4</span>
                </div>

                <div class="tpl-strip" id="tplStrip">
                    @foreach($templatesMeta as $slug => $meta)
                        <button type="button" class="tpl-btn {{ $initialTemplate === $slug ? 'active' : '' }}" data-tpl="{{ $slug }}" onclick="setTemplate('{{ $slug }}')">
                            <span class="tpl-dot" style="background: {{ $meta['dot'] }};"></span>
                            <span>{{ $meta['name'] }}</span>
                            @if(!empty($meta['badge']))
                                <span class="tpl-pro-tag">{{ $meta['badge'] }}</span>
                            @endif
                        </button>
                    @endforeach
                </div>

                <button type="button" class="btn-print-main" onclick="window.print()">
                    <span>🖨️</span>
                    <span>Cetak Sekarang</span>
                </button>
            </div>

            <!-- Row 2: Grid Density / Thermal Width + Feature Toggles + Optional Outlet/WA Override -->
            <div class="studio-row">
                <div class="ctrl-group">
                    <!-- A4 Columns Switcher -->
                    <div class="seg-wrap" id="a4ColsWrap">
                        <button type="button" class="seg-btn" data-cols="3" onclick="setCols(3)">3 Kolom</button>
                        <button type="button" class="seg-btn active" data-cols="4" onclick="setCols(4)">4 Kolom</button>
                        <button type="button" class="seg-btn" data-cols="5" onclick="setCols(5)">5 Kolom (Hemat)</button>
                    </div>

                    <!-- Thermal Width Switcher -->
                    <div class="seg-wrap" id="thermalWidthWrap" style="display: none;">
                        <button type="button" class="seg-btn" data-tw="58" onclick="setThermalWidth(58)">Thermal 58mm</button>
                        <button type="button" class="seg-btn active" data-tw="80" onclick="setThermalWidth(80)">Thermal 80mm</button>
                    </div>

                    <button type="button" class="toggle-chip on" id="btnQr" onclick="toggleFeature('qr')">✓ QR Login</button>
                    <button type="button" class="toggle-chip on" id="btnReseller" onclick="toggleFeature('reseller')">✓ Konter &amp; WA</button>
                    <button type="button" class="toggle-chip on" id="btnCut" onclick="toggleFeature('cut')">✓ Garis Potong</button>
                    <button type="button" class="toggle-chip" id="btnEco" onclick="toggleFeature('eco')">Hemat Tinta</button>
                </div>

                <div class="ctrl-group">
                    @if(empty($isResellerUser))
                        <span style="font-size: 10.5px; color: #94a3b8; font-weight: 700;">Link Login:</span>
                        <input type="text" id="overrideHotspotDns" class="override-input" style="width: 165px;" value="{{ $brand['hotspot_dns'] }}" placeholder="http://hotspot.login" oninput="applyHotspotDnsOverride()">
                    @endif
                    <span style="font-size: 10.5px; color: #94a3b8; font-weight: 700;">Konter/WA:</span>
                    <input type="text" id="overrideName" class="override-input" placeholder="{{ !empty($brand['default_reseller_name']) ? $brand['default_reseller_name'] : 'Nama Konter / Outlet' }}" oninput="applyResellerOverride()">
                    <input type="text" id="overrideWa" class="override-input" placeholder="{{ !empty($brand['default_reseller_phone']) ? $brand['default_reseller_phone'] : 'No. WA (08xx...)' }}" oninput="applyResellerOverride()">
                </div>
            </div>
        </div>
    </div>

    <!-- ══ VOUCHER PRINT CANVAS ══ -->
    <div class="stage">
        <div class="sheet-canvas">
            @if($voucherCount === 0)
                <div class="empty-state">
                    <div style="font-size: 28px; margin-bottom: 8px;">🎫</div>
                    <div style="font-size: 15px; font-weight: 800; color: #0f172a;">Belum Ada Voucher untuk Dicetak</div>
                    <div style="font-size: 12px; margin-top: 4px;">Pilih minimal 1 voucher dari daftar voucher lalu klik tombol Print.</div>
                </div>
            @else
                <div class="voucher-grid cols-4" id="voucherGrid">
                    @foreach($vouchers as $idx => $voucher)
                        @php
                            $profile = $voucher->profile;
                            $price = (float) ($profile->price ?? 0);
                            $priceLabel = $price > 0 ? ('Rp ' . number_format($price, 0, ',', '.')) : 'GRATIS';
                            $rawDuration = $profile->duration ?? '-';
                            $duration = ($rawDuration === 'Mengikuti Pelanggan') ? 'Aktif Langganan' : $rawDuration;
                            $profileName = $profile->name ?? 'Paket Hotspot';
                            $customerOwnerLabel = trim((string) ($voucher->display_customer_label ?? ''));

                            $uName = (string) ($voucher->username ?? $voucher->code ?? '');
                            $uPass = (string) ($voucher->password ?? '');
                            $vCode = (string) ($voucher->code ?? $uName);
                            $isSingleCode = ($uPass === '' || $uPass === $uName);

                            // Reseller Name & WhatsApp Number
                            $resellerName = $voucher->display_reseller_name ?: null;
                            $resellerPhone = $voucher->display_reseller_phone ?: null;
                            $displayOutletName = $resellerName ?: ($brand['name'] ?? 'Outlet Resmi');
                            $displayOutletWa = $resellerPhone ?: ($brand['phone'] ?: null);
                            $hasExplicitReseller = !empty($resellerName);

                            // Hotspot Login QR payload
                            $dnsBase = rtrim((string) ($brand['hotspot_dns'] ?: 'http://hotspot.login'), '/');
                            if (!str_starts_with($dnsBase, 'http://') && !str_starts_with($dnsBase, 'https://')) {
                                $dnsBase = 'http://' . $dnsBase;
                            }
                            $qrPayload = $dnsBase . '/login?username=' . rawurlencode($uName) . '&password=' . rawurlencode($uPass !== '' ? $uPass : $uName);

                            [$tierMain, $tierSoft, $tierBorder] = $tierColorForPrice($price);
                        @endphp

                        <article
                            class="v-card"
                            style="--tier-main: {{ $tierMain }}; --tier-soft: {{ $tierSoft }}; --tier-border: {{ $tierBorder }};"
                            data-default-outlet="{{ $displayOutletName }}"
                            data-default-wa="{{ $displayOutletWa ?? '' }}"
                            data-is-reseller="{{ $hasExplicitReseller ? '1' : '0' }}"
                        >
                            <!-- Cyber HUD Corner Brackets -->
                            <div class="hud-corners" aria-hidden="true"></div>

                            <!-- Split Spine Left Column (visible only on Split Spine template) -->
                            <div class="sp-spine">
                                <span class="sp-spine-kicker">WIFI PASS</span>
                                <span class="sp-spine-price mono">{{ $priceLabel }}</span>
                                <span class="sp-spine-dur">{{ $duration && $duration !== '-' ? $duration : 'HOTSPOT' }}</span>
                            </div>

                            <!-- Main Card Column -->
                            <div class="v-main-col">
                                <!-- Vertical ID Pass Lanyard Notch (visible only on Vertical ID Pass template) -->
                                <div class="vb-lanyard-slot" aria-hidden="true">
                                    <span class="vb-lanyard-hole"></span>
                                </div>

                                <!-- Card Header -->
                                <div class="v-head">
                                    <div class="v-brand-left">
                                        @if(!empty($brand['logo_url']))
                                            <img src="{{ $brand['logo_url'] }}" alt="{{ $brand['name'] }}" class="v-logo" onerror="this.style.display='none'">
                                        @else
                                            <span class="v-brand-name">{{ $brand['name'] }}</span>
                                        @endif
                                    </div>
                                    <div class="v-price-pill mono">{{ $priceLabel }}</div>
                                </div>

                                <!-- Smart Metal Card EMV Chip + Contactless Row (visible only on Smart Metal Card template) -->
                                <div class="sc-chip-row" aria-hidden="true">
                                    <div class="sc-chip-left">
                                        <span class="sc-emv">
                                            <svg width="20" height="14" viewBox="0 0 24 16" fill="none" stroke="#78350f" stroke-width="1.4">
                                                <rect x="1" y="1" width="22" height="14" rx="2"/>
                                                <line x1="8" y1="1" x2="8" y2="15"/>
                                                <line x1="16" y1="1" x2="16" y2="15"/>
                                                <line x1="1" y1="8" x2="8" y2="8"/>
                                                <line x1="16" y1="8" x2="23" y2="8"/>
                                            </svg>
                                        </span>
                                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#94a3b8" stroke-width="2" stroke-linecap="round">
                                            <path d="M5 12.55a11 11 0 0 1 14.08 0"/>
                                            <path d="M8.53 16.11a6 6 0 0 1 6.95 0"/>
                                            <circle cx="12" cy="19.5" r="1" fill="#94a3b8"/>
                                        </svg>
                                    </div>
                                    <span class="sc-card-label">ACCESS PASS</span>
                                </div>

                                <!-- Card Body (adapts cleanly to Boarding Pass horizontal split too!) -->
                                <div class="v-body">
                                    <div class="bp-left">
                                        <div class="v-profile-row">
                                            <span class="v-profile-name" title="{{ $profileName }}">{{ $profileName }}</span>
                                            <div class="v-meta-chips">
                                                @if($duration && $duration !== '-')
                                                    <span class="v-chip">{{ $duration }}</span>
                                                @endif
                                            </div>
                                        </div>

                                        @if($customerOwnerLabel !== '')
                                            <div style="font-size: 9px; font-weight: 800; color: #334155; background: #f1f5f9; border: 1px solid #cbd5e1; border-radius: 5px; padding: 2px 6px; margin-bottom: 4px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;" title="{{ $customerOwnerLabel }}">
                                                👤 {{ $customerOwnerLabel }}
                                            </div>
                                        @endif

                                        <div class="v-cred-wrap">
                                            <div class="v-cred-box">
                                                @if($isSingleCode)
                                                    <div class="v-cred-kicker">Kode Voucher WiFi</div>
                                                    <div class="v-code-big mono">{{ $vCode }}</div>
                                                @else
                                                    <div class="v-dual-cred">
                                                        <div class="v-dual-item">
                                                            <span class="v-dual-lbl">User</span>
                                                            <span class="v-dual-val mono">{{ $uName }}</span>
                                                        </div>
                                                        <div class="v-dual-item">
                                                            <span class="v-dual-lbl">Pass</span>
                                                            <span class="v-dual-val mono">{{ $uPass }}</span>
                                                        </div>
                                                    </div>
                                                @endif
                                            </div>

                                            <div class="v-qr-box" data-qr="{{ $qrPayload }}" data-u="{{ $uName }}" data-p="{{ $uPass !== '' ? $uPass : $uName }}" title="Scan untuk login Hotspot"></div>
                                        </div>

                                        <!-- Tear-Off Ticket Faux Barcode Strip -->
                                        <div class="cp-barcode-wrap" aria-hidden="true">
                                            <div class="cp-barcode-bars"></div>
                                            <span class="cp-barcode-lbl mono">NO.{{ str_pad((string) ($idx + 1), 3, '0', STR_PAD_LEFT) }}</span>
                                        </div>

                                        <div class="v-login-hint">
                                            <span>WiFi: <strong>{{ $brand['name'] }}</strong></span>
                                            @if(!empty($voucher->buyer_name))
                                                <span class="v-buyer-tag">{{ $voucher->buyer_name }}</span>
                                            @else
                                                <span class="mono">#{{ str_pad((string) ($idx + 1), 2, '0', STR_PAD_LEFT) }}</span>
                                            @endif
                                        </div>
                                    </div>

                                    <!-- Optional Boarding Pass right stub (visible only on Boarding Pass template via CSS below) -->
                                    <div class="bp-right" style="display: none;">
                                        <span style="font-size: 7px; font-weight: 800; letter-spacing: 0.12em; color: #64748b; text-transform: uppercase;">HOTSPOT PASS</span>
                                        <div style="font-size: 13px; font-weight: 800; color: #0369a1;" class="mono">{{ $priceLabel }}</div>
                                        <div style="font-size: 11px; font-weight: 800; color: #0f172a; background: #ffffff; border: 1px dashed #0284c7; padding: 2px 7px; border-radius: 6px;" class="mono">{{ $vCode }}</div>
                                        <span style="font-size: 7.5px; font-weight: 700; color: #475569;">{{ $duration }}</span>
                                    </div>
                                </div>

                                <!-- Reseller Konter/Outlet Name & WhatsApp Footer -->
                                <div class="v-reseller-foot">
                                    <div class="v-reseller-who" title="{{ $hasExplicitReseller ? 'Konter/Outlet: ' . $displayOutletName : $displayOutletName }}">
                                        @if($hasExplicitReseller)
                                            <svg style="width:9.5px;height:9.5px;flex-shrink:0;color:var(--accent);" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.1" d="M3 9l1.5-5h15L21 9M4 9h16v10a1 1 0 01-1 1H5a1 1 0 01-1-1V9zm5 11v-6h6v6"/>
                                            </svg>
                                        @else
                                            <svg style="width:9.5px;height:9.5px;flex-shrink:0;color:var(--accent);" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/>
                                            </svg>
                                        @endif
                                        <span class="v-reseller-name js-outlet-name">{{ $hasExplicitReseller ? $displayOutletName : ('CS ' . $displayOutletName) }}</span>
                                    </div>
                                    <div class="v-wa-badge js-outlet-wa-wrap" style="{{ empty($displayOutletWa) ? 'display:none;' : '' }}">
                                        <svg class="v-wa-ico" viewBox="0 0 24 24" fill="currentColor">
                                            <path d="M12.031 2C6.504 2 2.008 6.496 2.008 12.023c0 1.766.462 3.49 1.339 5.008L2 22l5.107-1.339a9.975 9.975 0 004.924 1.292h.004c5.524 0 10.02-4.496 10.02-10.023C22.055 6.496 17.559 2 12.031 2zm5.847 14.236c-.248.698-1.44 1.334-2.004 1.417-.511.076-1.174.108-1.894-.12-.436-.139-.997-.324-1.717-.635-3.022-1.305-4.996-4.349-5.147-4.55-.151-.201-1.227-1.633-1.227-3.116 0-1.482.776-2.212 1.051-2.513.275-.301.601-.376.801-.376.2 0 .401.002.576.011.185.009.433-.07.677.516.251.602.852 2.084.927 2.235.075.151.125.326.025.527-.1.201-.15.326-.301.502-.15.176-.316.392-.451.527-.15.15-.307.313-.132.614.176.301.78 1.287 1.675 2.085 1.151 1.027 2.122 1.346 2.423 1.496.301.15.476.125.652-.075.175-.201.752-.877.952-1.178.2-.301.401-.251.677-.15.276.1 1.755.828 2.055.978.301.15.501.226.576.351.076.126.076.727-.172 1.425z"/>
                                        </svg>
                                        <span class="mono js-outlet-wa">{{ $displayOutletWa }}</span>
                                    </div>
                                </div>
                            </div>
                        </article>
                    @endforeach
                </div>
            @endif
        </div>
    </div>

    <style>
        .tpl-boarding_pass .bp-right { display: flex !important; }
    </style>

    <script>
        (function () {
            var STORAGE_KEY = 'vizbill_voucher_studio_prefs_v1';
            var TOTAL_VOUCHERS = {{ $voucherCount }};
            var IS_RESELLER_USER = {{ !empty($isResellerUser) ? 'true' : 'false' }};
            var urlTpl = new URLSearchParams(window.location.search).get('template');

            var state = {
                template: '{{ $initialTemplate }}',
                cols: 4,
                thermalWidth: 80,
                qr: true,
                reseller: true,
                cut: true,
                eco: false
            };

            // Load saved user preferences
            try {
                var saved = JSON.parse(localStorage.getItem(STORAGE_KEY) || '{}');
                if (!urlTpl && saved.template) state.template = saved.template;
                if ([3, 4, 5].indexOf(saved.cols) !== -1) state.cols = saved.cols;
                if ([58, 80].indexOf(saved.thermalWidth) !== -1) state.thermalWidth = saved.thermalWidth;
                if (typeof saved.qr === 'boolean') state.qr = saved.qr;
                if (typeof saved.reseller === 'boolean') state.reseller = saved.reseller;
                if (typeof saved.cut === 'boolean') state.cut = saved.cut;
                if (typeof saved.eco === 'boolean') state.eco = saved.eco;
            } catch (e) {}

            function saveState() {
                try { localStorage.setItem(STORAGE_KEY, JSON.stringify(state)); } catch (e) {}
            }

            function updateDynamicPageRule() {
                var el = document.getElementById('dynamicPageRule');
                if (!el) return;
                if (state.template === 'thermal_pos') {
                    var w = state.thermalWidth === 58 ? '58mm' : '80mm';
                    var m = state.thermalWidth === 58 ? '1mm' : '1.5mm';
                    el.textContent = '@media print { @page { size: ' + w + ' auto; margin: ' + m + '; } }';
                } else {
                    el.textContent = '@media print { @page { size: A4 portrait; margin: 6mm; } }';
                }
            }

            function updateSheetEstimate() {
                var pill = document.getElementById('sheetEstPill');
                if (!pill) return;
                if (state.template === 'thermal_pos') {
                    pill.textContent = 'Struk ' + state.thermalWidth + 'mm';
                    return;
                }
                var perPageMap = { 3: 15, 4: 24, 5: 35 };
                if (state.template === 'boarding_pass' || state.template === 'smart_card') {
                    perPageMap = { 3: 10, 4: 12, 5: 18 };
                } else if (state.template === 'split_ribbon') {
                    perPageMap = { 3: 12, 4: 18, 5: 24 };
                } else if (state.template === 'vertical_badge') {
                    perPageMap = { 3: 9, 4: 16, 5: 20 };
                }
                var perPage = perPageMap[state.cols] || 20;
                var pages = Math.max(1, Math.ceil(TOTAL_VOUCHERS / perPage));
                pill.textContent = '~' + pages + ' Lembar A4';
            }

            function applyState() {
                var root = document.getElementById('studioRoot');
                var grid = document.getElementById('voucherGrid');
                if (!root) return;

                // Reset template classes
                root.className = 'tpl-' + state.template
                    + (state.thermalWidth === 58 ? ' thermal-58' : '')
                    + (state.qr ? '' : ' hide-qr')
                    + (state.reseller ? '' : ' hide-reseller')
                    + (state.cut ? ' cut-guides' : '')
                    + (state.eco ? ' eco-ink' : '');

                if (grid) {
                    grid.classList.remove('cols-3', 'cols-4', 'cols-5');
                    grid.classList.add('cols-' + state.cols);
                }

                // Update template buttons
                document.querySelectorAll('#tplStrip .tpl-btn').forEach(function (btn) {
                    btn.classList.toggle('active', btn.getAttribute('data-tpl') === state.template);
                });

                // Show/hide A4 cols vs Thermal width
                var isThermal = state.template === 'thermal_pos';
                var a4Wrap = document.getElementById('a4ColsWrap');
                var thWrap = document.getElementById('thermalWidthWrap');
                if (a4Wrap) a4Wrap.style.display = isThermal ? 'none' : 'inline-flex';
                if (thWrap) thWrap.style.display = isThermal ? 'inline-flex' : 'none';

                document.querySelectorAll('#a4ColsWrap .seg-btn').forEach(function (b) {
                    b.classList.toggle('active', Number(b.getAttribute('data-cols')) === state.cols);
                });
                document.querySelectorAll('#thermalWidthWrap .seg-btn').forEach(function (b) {
                    b.classList.toggle('active', Number(b.getAttribute('data-tw')) === state.thermalWidth);
                });

                // Update toggle chips
                var map = [
                    ['btnQr', state.qr, 'QR Login'],
                    ['btnReseller', state.reseller, 'Konter & WA'],
                    ['btnCut', state.cut, 'Garis Potong'],
                    ['btnEco', state.eco, 'Hemat Tinta']
                ];
                map.forEach(function (item) {
                    var b = document.getElementById(item[0]);
                    if (!b) return;
                    b.classList.toggle('on', item[1]);
                    b.textContent = (item[1] ? '✓ ' : '') + item[2];
                });

                updateDynamicPageRule();
                updateSheetEstimate();
                saveState();
            }

            window.setTemplate = function (slug) {
                state.template = slug;
                applyState();
            };

            window.setCols = function (c) {
                state.cols = c;
                applyState();
            };

            window.setThermalWidth = function (w) {
                state.thermalWidth = w;
                applyState();
            };

            window.toggleFeature = function (key) {
                state[key] = !state[key];
                applyState();
                if (key === 'qr' && state.qr) {
                    renderAllQrCodes();
                }
            };

            window.applyResellerOverride = function () {
                var customName = (document.getElementById('overrideName')?.value || '').trim();
                var customWa = (document.getElementById('overrideWa')?.value || '').trim();

                document.querySelectorAll('.v-card').forEach(function (card) {
                    var nameEl = card.querySelector('.js-outlet-name');
                    var waEl = card.querySelector('.js-outlet-wa');
                    var waWrap = card.querySelector('.js-outlet-wa-wrap');

                    var defName = card.getAttribute('data-default-outlet') || '';
                    var defWa = card.getAttribute('data-default-wa') || '';
                    var isRes = card.getAttribute('data-is-reseller') === '1';

                    if (nameEl) {
                        nameEl.textContent = customName || (isRes ? defName : ('CS ' + defName));
                    }
                    var finalWa = customWa || defWa;
                    if (waEl && waWrap) {
                        waEl.textContent = finalWa;
                        waWrap.style.display = finalWa ? 'inline-flex' : 'none';
                    }
                });
            };

            var dnsDebounceTimer = null;
            window.applyHotspotDnsOverride = function () {
                if (IS_RESELLER_USER) return;
                clearTimeout(dnsDebounceTimer);
                dnsDebounceTimer = setTimeout(function () {
                    var raw = (document.getElementById('overrideHotspotDns')?.value || '').trim() || 'http://hotspot.login';
                    var base = raw.replace(/\/+$/, '');
                    if (!/^https?:\/\//i.test(base)) {
                        base = 'http://' + base;
                    }
                    document.querySelectorAll('.v-qr-box').forEach(function (box) {
                        var u = box.getAttribute('data-u') || '';
                        var p = box.getAttribute('data-p') || u;
                        box.setAttribute('data-qr', base + '/login?username=' + encodeURIComponent(u) + '&password=' + encodeURIComponent(p));
                        box.innerHTML = '';
                    });
                    qrRendered = false;
                    renderAllQrCodes();
                }, 250);
            };

            var qrRendered = false;
            function renderAllQrCodes() {
                if (qrRendered || !state.qr) return;
                var boxes = document.querySelectorAll('.v-qr-box');
                if (!boxes.length) return;

                if (typeof window.QRCode === 'function') {
                    boxes.forEach(function (box) {
                        var payload = box.getAttribute('data-qr') || '';
                        if (!payload || box.childElementCount > 0) return;
                        try {
                            new window.QRCode(box, {
                                text: payload,
                                width: 76,
                                height: 76,
                                colorDark: '#0f172a',
                                colorLight: '#ffffff',
                                correctLevel: window.QRCode.CorrectLevel.L
                            });
                        } catch (e) {}
                    });
                    qrRendered = true;
                } else {
                    // Fallback to QR image API if CDN script unavailable
                    boxes.forEach(function (box) {
                        var payload = box.getAttribute('data-qr') || '';
                        if (!payload || box.childElementCount > 0) return;
                        var img = document.createElement('img');
                        img.src = 'https://api.qrserver.com/v1/create-qr-code/?size=84x84&margin=2&data=' + encodeURIComponent(payload);
                        img.alt = 'QR';
                        box.appendChild(img);
                    });
                    qrRendered = true;
                }
            }

            applyState();

            window.addEventListener('load', function () {
                renderAllQrCodes();
            });
        })();
    </script>
</body>
</html>
