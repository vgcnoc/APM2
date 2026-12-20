<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Surat Penunjukan Mitra Resmi — {{ $credential['outlet_name'] }}</title>
    <style>
        @page {
            size: A4 portrait;
            margin: 14mm 16mm;
        }
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            font-family: "Times New Roman", Georgia, serif;
            background: #e2e8f0;
            color: #0f172a;
            line-height: 1.55;
            padding: 20px 12px 48px;
        }
        .toolbar {
            max-width: 210mm;
            margin: 0 auto 14px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            font-family: Inter, "Segoe UI", system-ui, sans-serif;
            background: #0f172a;
            color: #fff;
            padding: 12px 18px;
            border-radius: 14px;
            box-shadow: 0 10px 25px rgba(15, 23, 42, 0.25);
        }
        .toolbar-title { font-size: 13px; font-weight: 700; }
        .toolbar-sub { font-size: 11px; color: #94a3b8; }
        .toolbar-actions { display: flex; gap: 8px; }
        .btn {
            border: none;
            border-radius: 10px;
            padding: 9px 16px;
            font-size: 12px;
            font-weight: 800;
            cursor: pointer;
            font-family: inherit;
        }
        .btn-primary { background: #10b981; color: #022c22; }
        .btn-secondary { background: rgba(255,255,255,0.12); color: #fff; text-decoration: none; }
        .sheet {
            width: 210mm;
            min-height: 297mm;
            margin: 0 auto;
            background: #ffffff;
            padding: 16mm 18mm;
            box-shadow: 0 20px 50px rgba(15, 23, 42, 0.2);
            position: relative;
        }
        .kop {
            display: flex;
            align-items: center;
            gap: 16px;
            padding-bottom: 12px;
            border-bottom: 3px double #0f172a;
            margin-bottom: 18px;
        }
        .kop-logo {
            width: 72px;
            height: 72px;
            object-fit: contain;
            flex-shrink: 0;
        }
        .kop-monogram {
            width: 68px;
            height: 68px;
            border-radius: 14px;
            background: linear-gradient(135deg, #0f172a, #4338ca);
            color: #fbbf24;
            display: flex;
            align-items: center;
            justify-content: center;
            font-family: Inter, sans-serif;
            font-size: 24px;
            font-weight: 900;
            flex-shrink: 0;
        }
        .kop-text { flex: 1; text-align: center; }
        .kop-company {
            font-family: Inter, "Segoe UI", sans-serif;
            font-size: 19px;
            font-weight: 900;
            letter-spacing: 0.04em;
            text-transform: uppercase;
            color: #0f172a;
        }
        .kop-sub {
            font-family: Inter, "Segoe UI", sans-serif;
            font-size: 11px;
            color: #334155;
            margin-top: 3px;
            line-height: 1.45;
        }
        .doc-title-wrap {
            text-align: center;
            margin: 14px 0 18px;
        }
        .doc-title {
            font-family: Inter, "Segoe UI", sans-serif;
            font-size: 16px;
            font-weight: 900;
            text-transform: uppercase;
            letter-spacing: 0.06em;
            text-decoration: underline;
            text-underline-offset: 4px;
        }
        .doc-number {
            font-family: ui-monospace, Consolas, monospace;
            font-size: 12px;
            font-weight: 700;
            color: #334155;
            margin-top: 5px;
        }
        p.body-p {
            font-size: 12.5pt;
            text-align: justify;
            margin-bottom: 11px;
        }
        table.identity {
            width: 100%;
            border-collapse: collapse;
            margin: 10px 0 14px;
            font-size: 12pt;
        }
        table.identity td {
            padding: 4px 6px;
            vertical-align: top;
        }
        table.identity td.lbl {
            width: 34%;
            font-weight: 700;
            color: #1e293b;
        }
        table.identity td.sep { width: 3%; }
        .badge-inline {
            display: inline-block;
            font-family: Inter, sans-serif;
            font-size: 10pt;
            font-weight: 800;
            padding: 2px 10px;
            border-radius: 6px;
            background: #eef2ff;
            color: #3730a3;
            border: 1px solid #c7d2fe;
        }
        ol.scope-list {
            margin: 6px 0 14px 22px;
            font-size: 12pt;
        }
        ol.scope-list li {
            margin-bottom: 5px;
            text-align: justify;
        }
        .notice-box {
            background: #f8fafc;
            border-left: 4px solid #0f172a;
            padding: 10px 14px;
            font-size: 11pt;
            margin: 12px 0 18px;
            color: #1e293b;
        }
        .sign-area {
            margin-top: 22px;
            display: flex;
            justify-content: space-between;
            align-items: flex-end;
            gap: 20px;
        }
        .qr-box {
            border: 1px solid #cbd5e1;
            border-radius: 12px;
            padding: 10px 12px;
            text-align: center;
            width: 175px;
            font-family: Inter, sans-serif;
            background: #f8fafc;
        }
        .qr-box img {
            width: 108px;
            height: 108px;
            display: block;
            margin: 0 auto 6px;
        }
        .qr-caption {
            font-size: 9px;
            font-weight: 700;
            color: #475569;
            line-height: 1.35;
        }
        .sign-right {
            text-align: center;
            width: 260px;
            position: relative;
        }
        .sign-date { font-size: 11.5pt; margin-bottom: 4px; }
        .sign-role { font-size: 11.5pt; font-weight: 700; }
        .stamp-box {
            height: 76px;
            display: flex;
            align-items: center;
            justify-content: center;
            position: relative;
            margin: 4px 0;
        }
        .digital-stamp {
            display: inline-block;
            border: 2px solid #1d4ed8;
            color: #1d4ed8;
            border-radius: 10px;
            padding: 5px 12px;
            font-family: Inter, sans-serif;
            font-size: 9px;
            font-weight: 900;
            letter-spacing: 0.06em;
            text-transform: uppercase;
            transform: rotate(-5deg);
            background: rgba(239, 246, 255, 0.75);
        }
        .sign-name {
            font-size: 12pt;
            font-weight: 700;
            text-decoration: underline;
            text-underline-offset: 3px;
        }
        .sign-title { font-size: 10.5pt; color: #475569; }
        @media print {
            body { background: #ffffff; padding: 0; }
            .toolbar { display: none !important; }
            .sheet { width: auto; min-height: auto; box-shadow: none; padding: 0; margin: 0; }
        }
    </style>
</head>
<body>
    <div class="toolbar">
        <div>
            <div class="toolbar-title">Surat Penunjukan Mitra Resmi — {{ $credential['outlet_name'] }}</div>
            <div class="toolbar-sub">No. {{ $credential['letter_number'] }} • Siap cetak A4 atau Simpan sebagai PDF</div>
        </div>
        <div class="toolbar-actions">
            <a href="{{ route('client-area.dashboard') }}" class="btn btn-secondary">← Kembali</a>
            <button type="button" onclick="window.print()" class="btn btn-primary">🖨️ Cetak / Simpan PDF</button>
        </div>
    </div>

    <div class="sheet">
        <!-- Kop Surat Resmi -->
        <div class="kop">
            @if(!empty($credential['company']['logo_url']))
                <img src="{{ $credential['company']['logo_url'] }}" alt="{{ $credential['company']['name'] }}" class="kop-logo">
            @else
                <div class="kop-monogram">VGC</div>
            @endif
            <div class="kop-text">
                <div class="kop-company">{{ $credential['company']['name'] }}</div>
                <div class="kop-sub">
                    {{ $credential['company']['address'] }}<br>
                    Telp / WhatsApp: {{ $credential['company']['phone'] }}
                    @if(!empty($credential['company']['email'])) • Email: {{ $credential['company']['email'] }} @endif
                    @if(!empty($credential['company']['website'])) • Web: {{ $credential['company']['website'] }} @endif
                </div>
            </div>
        </div>

        <!-- Judul Dokumen -->
        <div class="doc-title-wrap">
            <div class="doc-title">SURAT PENUNJUKAN MITRA RESMI</div>
            <div class="doc-number">Nomor: {{ $credential['letter_number'] }}</div>
        </div>

        <p class="body-p">
            Yang bertanda tangan di bawah ini, Manajemen <strong>{{ $credential['company']['name'] }}</strong>, dengan ini menerangkan dan menunjuk secara resmi pihak di bawah ini sebagai Mitra Usaha Resmi kami:
        </p>

        <table class="identity">
            <tr>
                <td class="lbl">Nama Lengkap Mitra</td>
                <td class="sep">:</td>
                <td><strong>{{ $credential['full_name'] }}</strong></td>
            </tr>
            <tr>
                <td class="lbl">Nama Konter / Loket Usaha</td>
                <td class="sep">:</td>
                <td><strong>{{ $credential['outlet_name'] }}</strong></td>
            </tr>
            <tr>
                <td class="lbl">ID Registrasi Mitra</td>
                <td class="sep">:</td>
                <td style="font-family: ui-monospace, Consolas, monospace; font-weight: 700;">{{ $credential['partner_code'] }}</td>
            </tr>
            <tr>
                <td class="lbl">Status / Jenjang Kemitraan</td>
                <td class="sep">:</td>
                <td><span class="badge-inline">{{ $credential['partner_label'] }}</span></td>
            </tr>
            <tr>
                <td class="lbl">Nomor Telepon / WhatsApp</td>
                <td class="sep">:</td>
                <td>{{ $credential['phone'] }}</td>
            </tr>
            <tr>
                <td class="lbl">Wilayah / Area Layanan</td>
                <td class="sep">:</td>
                <td>{{ $credential['area_name'] }}</td>
            </tr>
            <tr>
                <td class="lbl">Alamat Usaha / Domisili</td>
                <td class="sep">:</td>
                <td>{{ $credential['address'] }}</td>
            </tr>
            @if(!empty($credential['referral_code']))
            <tr>
                <td class="lbl">Kode Referral Distributor</td>
                <td class="sep">:</td>
                <td style="font-family: ui-monospace, Consolas, monospace; font-weight: 700;">{{ $credential['referral_code'] }}</td>
            </tr>
            @endif
            <tr>
                <td class="lbl">Terdaftar Resmi Sejak</td>
                <td class="sep">:</td>
                <td>{{ $credential['joined_date'] }}</td>
            </tr>
        </table>

        <p class="body-p">
            Sehubungan dengan penunjukan tersebut, Mitra yang bersangkutan diberikan hak dan wewenang resmi untuk menjalankan operasional layanan sebagai berikut:
        </p>

        <ol class="scope-list">
            @foreach($credential['authorities'] as $authItem)
                <li>{{ $authItem }}</li>
            @endforeach
        </ol>

        <div class="notice-box">
            <strong>Ketentuan &amp; Keabsahan Dokumen:</strong> Surat Penunjukan ini berlaku selama status akun Mitra tercatat <strong>AKTIF</strong> pada sistem resmi {{ $credential['company']['name'] }}. Keaslian dokumen dan status keaktifan mitra dapat diverifikasi secara langsung (real-time) dengan memindai QR Code di bawah ini. Mitra wajib mematuhi standar layanan, tarif resmi, serta menjaga nama baik perusahaan.
        </div>

        <p class="body-p">
            Demikian Surat Penunjukan Mitra Resmi ini diterbitkan untuk dipergunakan sebagaimana mestinya sebagai bukti legalitas kemitraan yang sah.
        </p>

        <div class="sign-area">
            <div class="qr-box">
                <div id="letter-qr-container" style="display:flex;justify-content:center;margin-bottom:6px;"></div>
                <div class="qr-caption">
                    SCAN QR VERIFIKASI RESMI<br>
                    <span style="font-family:ui-monospace,Consolas,monospace;color:#0f172a;">{{ $credential['partner_code'] }}</span>
                </div>
            </div>

            <div class="sign-right">
                <div class="sign-date">Diterbitkan pada, {{ $credential['issued_date'] }}</div>
                <div class="sign-role">{{ $credential['company']['name'] }}</div>
                <div class="stamp-box">
                    <div class="digital-stamp">
                        ✓ TERVERIFIKASI DIGITAL<br>
                        {{ $credential['partner_code'] }}
                    </div>
                </div>
                <div class="sign-name">{{ $credential['company']['signer_name'] }}</div>
                <div class="sign-title">{{ $credential['company']['signer_title'] }}</div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/qrcode@1.5.4/build/qrcode.min.js"></script>
    <script>
        (function () {
            var verifyUrl = @json($credential['verify_url']);
            var container = document.getElementById('letter-qr-container');
            if (window.QRCode && container) {
                var canvas = document.createElement('canvas');
                window.QRCode.toCanvas(canvas, verifyUrl, { width: 112, margin: 1 }, function (err) {
                    if (!err) container.appendChild(canvas);
                });
            }
        })();
    </script>
</body>
</html>
