<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $valid ? 'Verifikasi Mitra Resmi — ' . $credential['outlet_name'] : 'Verifikasi Mitra Tidak Valid' }}</title>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            font-family: Inter, -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            background: radial-gradient(circle at top right, #1e1b4b 0%, #0f172a 55%, #020617 100%);
            color: #0f172a;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px 14px;
        }
        .card {
            width: 100%;
            max-width: 520px;
            background: #ffffff;
            border-radius: 26px;
            overflow: hidden;
            box-shadow: 0 25px 60px rgba(2, 6, 23, 0.55);
            border: 1px solid rgba(255, 255, 255, 0.14);
        }
        .top-bar {
            height: 6px;
            background: linear-gradient(90deg, #10b981, #0ea5e9, #6366f1, #f59e0b);
        }
        .top-bar.invalid {
            background: linear-gradient(90deg, #ef4444, #f97316);
        }
        .header {
            padding: 26px 24px 22px;
            text-align: center;
            background: linear-gradient(135deg, #0f172a 0%, #1e1b4b 100%);
            color: #ffffff;
        }
        .logo-wrap {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
            margin-bottom: 14px;
        }
        .logo-wrap img {
            max-height: 40px;
            max-width: 160px;
            object-fit: contain;
            background: rgba(255,255,255,0.95);
            padding: 4px 10px;
            border-radius: 10px;
        }
        .company-title {
            font-size: 13px;
            font-weight: 800;
            letter-spacing: 0.08em;
            text-transform: uppercase;
            color: #cbd5e1;
        }
        .status-badge {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 8px 16px;
            border-radius: 999px;
            font-size: 12px;
            font-weight: 800;
            letter-spacing: 0.04em;
            text-transform: uppercase;
            margin-top: 10px;
        }
        .status-valid {
            background: rgba(16, 185, 129, 0.18);
            color: #6ee7b7;
            border: 1px solid rgba(52, 211, 153, 0.45);
        }
        .status-invalid {
            background: rgba(239, 68, 68, 0.2);
            color: #fca5a5;
            border: 1px solid rgba(248, 113, 113, 0.45);
        }
        .name {
            font-size: 22px;
            font-weight: 900;
            margin-top: 12px;
            color: #ffffff;
            line-height: 1.25;
        }
        .sub-outlet {
            font-size: 13px;
            color: #94a3b8;
            margin-top: 4px;
            font-weight: 600;
        }
        .body {
            padding: 22px 24px 26px;
        }
        .grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 10px;
            margin-bottom: 16px;
        }
        .info-box {
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 14px;
            padding: 11px 13px;
        }
        .info-box.full {
            grid-column: 1 / -1;
        }
        .info-label {
            font-size: 10px;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 0.06em;
            color: #64748b;
            margin-bottom: 3px;
        }
        .info-val {
            font-size: 13px;
            font-weight: 700;
            color: #0f172a;
            word-break: break-word;
        }
        .mono {
            font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
        }
        .section-title {
            font-size: 11px;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 0.06em;
            color: #475569;
            margin: 14px 0 8px;
        }
        .auth-list {
            list-style: none;
            display: flex;
            flex-direction: column;
            gap: 7px;
        }
        .auth-list li {
            font-size: 12.5px;
            color: #1e293b;
            background: #ecfdf5;
            border: 1px solid #a7f3d0;
            padding: 9px 12px;
            border-radius: 12px;
            line-height: 1.45;
            font-weight: 600;
        }
        .footer {
            margin-top: 18px;
            padding-top: 14px;
            border-top: 1px dashed #cbd5e1;
            text-align: center;
            font-size: 11.5px;
            color: #64748b;
            line-height: 1.55;
        }
        .footer strong { color: #0f172a; }
        @media (max-width: 480px) {
            .grid { grid-template-columns: 1fr; }
        }
    </style>
</head>
<body>
    <div class="card">
        <div class="top-bar {{ (!$valid || !$credential['is_verified_active']) ? 'invalid' : '' }}"></div>

        @if($valid && $credential)
            <div class="header">
                <div class="logo-wrap">
                    @if(!empty($credential['company']['logo_url']))
                        <img src="{{ $credential['company']['logo_url'] }}" alt="{{ $credential['company']['name'] }}">
                    @endif
                </div>
                <div class="company-title">{{ $credential['company']['name'] }}</div>

                @if($credential['is_verified_active'])
                    <div class="status-badge status-valid">
                        <span>✓</span>
                        <span>Mitra Resmi Terverifikasi &amp; Aktif</span>
                    </div>
                @else
                    <div class="status-badge status-invalid">
                        <span>✕</span>
                        <span>Status Kemitraan Nonaktif / Tidak Berlaku</span>
                    </div>
                @endif

                <div class="name">{{ $credential['full_name'] }}</div>
                <div class="sub-outlet">Konter / Loket: {{ $credential['outlet_name'] }}</div>
            </div>

            <div class="body">
                <div class="grid">
                    <div class="info-box">
                        <div class="info-label">ID Registrasi Mitra</div>
                        <div class="info-val mono">{{ $credential['partner_code'] }}</div>
                    </div>
                    <div class="info-box">
                        <div class="info-label">Jenjang Kemitraan</div>
                        <div class="info-val">{{ $credential['partner_label'] }}</div>
                    </div>
                    <div class="info-box full">
                        <div class="info-label">Nomor Surat Penunjukan Resmi</div>
                        <div class="info-val mono">{{ $credential['letter_number'] }}</div>
                    </div>
                    <div class="info-box">
                        <div class="info-label">Wilayah Layanan</div>
                        <div class="info-val">{{ $credential['area_name'] }}</div>
                    </div>
                    <div class="info-box">
                        <div class="info-label">Terdaftar Sejak</div>
                        <div class="info-val">{{ $credential['joined_date'] }}</div>
                    </div>
                    @if(!empty($credential['referral_code']))
                        <div class="info-box full">
                            <div class="info-label">Kode Referral Master Biller</div>
                            <div class="info-val mono">{{ $credential['referral_code'] }}</div>
                        </div>
                    @endif
                </div>

                @if($credential['is_verified_active'])
                    <div class="section-title">Lingkup Wewenang Resmi Mitra</div>
                    <ul class="auth-list">
                        @foreach($credential['authorities'] as $authItem)
                            <li>✓ {{ $authItem }}</li>
                        @endforeach
                    </ul>
                @endif

                <div class="footer">
                    Halaman ini merupakan bukti verifikasi digital resmi dari <strong>{{ $credential['company']['name'] }}</strong>.<br>
                    Konfirmasi &amp; Layanan Pelanggan: <strong>{{ $credential['company']['phone'] }}</strong>
                    @if(!empty($credential['company']['website']))
                        • {{ $credential['company']['website'] }}
                    @endif
                </div>
            </div>
        @else
            <div class="header">
                <div class="company-title">VERIFIKASI MITRA RESMI</div>
                <div class="status-badge status-invalid">
                    <span>✕</span>
                    <span>Data Mitra Tidak Ditemukan</span>
                </div>
                <div class="name">Kredensial Tidak Valid</div>
                <div class="sub-outlet">QR Code atau kode verifikasi tidak terdaftar di sistem resmi kami.</div>
            </div>
            <div class="body">
                <div class="info-box full">
                    <div class="info-label">Peringatan Keamanan</div>
                    <div class="info-val" style="font-weight: 500; line-height: 1.55;">
                        Pastikan Anda memindai QR Code langsung dari ID Card atau Surat Penunjukan asli yang diterbitkan melalui sistem portal resmi. Jika ragu, silakan hubungi layanan pelanggan resmi perusahaan sebelum melakukan transaksi.
                    </div>
                </div>
            </div>
        @endif
    </div>
</body>
</html>
