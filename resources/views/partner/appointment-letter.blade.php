<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Surat Penunjukan Mitra Resmi — {{ $credential['outlet_name'] }}</title>
    <style>
        @page {
            size: A4 portrait;
            margin: 0;
        }
        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }
        html, body {
            -webkit-print-color-adjust: exact !important;
            print-color-adjust: exact !important;
            color-adjust: exact !important;
        }
        body {
            font-family: "Times New Roman", Georgia, serif;
            background: #e2e8f0;
            color: #111827;
            line-height: 1.4;
            padding: 18px 12px 44px;
        }

        /* Screen-only Action Toolbar */
        .toolbar {
            max-width: 210mm;
            margin: 0 auto 14px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 10px;
            font-family: Inter, "Segoe UI", system-ui, sans-serif;
            background: linear-gradient(135deg, #2e1065, #1e1b4b);
            color: #fff;
            padding: 12px 18px;
            border-radius: 14px;
            box-shadow: 0 10px 25px rgba(46, 16, 101, 0.25);
        }
        .toolbar-title { font-size: 13px; font-weight: 800; }
        .toolbar-sub { font-size: 11px; color: #ddd6fe; margin-top: 2px; }
        .toolbar-actions { display: flex; gap: 8px; flex-wrap: wrap; }
        .btn {
            border: none;
            border-radius: 10px;
            padding: 9px 16px;
            font-size: 12px;
            font-weight: 800;
            cursor: pointer;
            font-family: inherit;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            transition: opacity 0.15s ease;
        }
        .btn:hover { opacity: 0.92; }
        .btn-primary { background: #10b981; color: #022c22; }
        .btn-secondary { background: rgba(255, 255, 255, 0.14); color: #fff; text-decoration: none; }

        /* Exact ISO A4 Paper Sheet (210mm x 297mm) */
        .sheet {
            width: 210mm;
            height: 297mm;
            margin: 0 auto;
            background: #ffffff;
            box-shadow: 0 22px 55px rgba(15, 23, 42, 0.22);
            position: relative;
            overflow: hidden;
            page-break-after: avoid;
            break-after: avoid;
        }

        /* Official Letterhead Image rendered as real <img> so browsers ALWAYS print it */
        .letterhead-bg {
            position: absolute;
            top: 0;
            left: 0;
            width: 210mm;
            height: 297mm;
            object-fit: fill;
            z-index: 0;
            pointer-events: none;
            user-select: none;
        }

        /* Dynamic Application Logo positioned precisely in the original top-left Kop slot */
        .letterhead-logo-slot {
            position: absolute;
            left: 7.5%;
            top: 3.2%;
            width: 38.5%;
            height: 6.8%;
            z-index: 2;
            display: flex;
            align-items: center;
            justify-content: center;
            pointer-events: none;
            user-select: none;
        }
        .letterhead-logo-slot img {
            max-width: 100%;
            max-height: 100%;
            width: auto;
            height: auto;
            object-fit: contain;
            display: block;
        }

        /* Safe Content Container calibrated strictly between Kop Header (45mm) & Footer Ribbon (40.5mm) */
        .sheet-content {
            position: relative;
            z-index: 1;
            width: 100%;
            height: 100%;
            padding: 47mm 20mm 44mm 20mm;
            display: flex;
            flex-direction: column;
        }

        .doc-title-wrap {
            text-align: center;
            margin-bottom: 10px;
        }
        .doc-title {
            font-family: Inter, "Segoe UI", Arial, sans-serif;
            font-size: 13.5pt;
            font-weight: 900;
            text-transform: uppercase;
            letter-spacing: 0.06em;
            color: #2e1065;
            display: inline-block;
            padding-bottom: 2px;
            border-bottom: 2px solid #581c87;
        }
        .doc-number {
            font-family: ui-monospace, Consolas, "Courier New", monospace;
            font-size: 9.8pt;
            font-weight: 700;
            color: #374151;
            margin-top: 3px;
        }

        p.body-p {
            font-size: 10.2pt;
            line-height: 1.44;
            text-align: justify;
            margin-bottom: 7px;
            color: #111827;
        }

        table.identity {
            width: 100%;
            border-collapse: collapse;
            margin: 4px 0 8px;
            font-size: 10pt;
            background: rgba(255, 255, 255, 0.78);
            border: 1px solid rgba(88, 28, 135, 0.15);
            border-radius: 6px;
        }
        table.identity td {
            padding: 2.5px 8px;
            vertical-align: top;
            line-height: 1.32;
            border-bottom: 1px solid rgba(88, 28, 135, 0.07);
        }
        table.identity tr:last-child td {
            border-bottom: none;
        }
        table.identity td.lbl {
            width: 34%;
            font-weight: 700;
            color: #1f2937;
        }
        table.identity td.sep {
            width: 3%;
            text-align: center;
            font-weight: 700;
            color: #4b5563;
        }
        .mono-val {
            font-family: ui-monospace, Consolas, "Courier New", monospace;
            font-weight: 700;
            color: #3b0764;
        }
        .badge-inline {
            display: inline-block;
            font-family: Inter, "Segoe UI", Arial, sans-serif;
            font-size: 8.5pt;
            font-weight: 800;
            padding: 1px 8px;
            border-radius: 5px;
            background: #f3e8ff;
            color: #581c87;
            border: 1px solid #d8b4fe;
        }

        ol.scope-list {
            margin: 3px 0 8px 20px;
            font-size: 10pt;
            line-height: 1.38;
        }
        ol.scope-list li {
            margin-bottom: 2.5px;
            text-align: justify;
            padding-left: 2px;
        }

        .notice-box {
            background: rgba(248, 245, 255, 0.92);
            border: 1px solid rgba(109, 40, 217, 0.22);
            border-left: 4px solid #581c87;
            border-radius: 6px;
            padding: 7px 11px;
            font-size: 9.2pt;
            line-height: 1.4;
            margin: 5px 0 8px;
            color: #1f2937;
            text-align: justify;
        }

        .sign-area {
            margin-top: auto;
            padding-top: 6px;
            display: flex;
            justify-content: space-between;
            align-items: flex-end;
            gap: 18px;
        }
        .qr-box {
            border: 1px solid rgba(109, 40, 217, 0.30);
            border-radius: 10px;
            padding: 7px 10px;
            text-align: center;
            width: 146px;
            font-family: Inter, "Segoe UI", Arial, sans-serif;
            background: rgba(255, 255, 255, 0.96);
            box-shadow: 0 2px 8px rgba(46, 16, 101, 0.06);
        }
        .qr-img-wrap {
            width: 86px;
            height: 86px;
            margin: 0 auto 4px;
            display: flex;
            align-items: center;
            justify-content: center;
            background: #ffffff;
        }
        .qr-img-wrap img {
            width: 86px;
            height: 86px;
            display: block;
            object-fit: contain;
        }
        .qr-caption {
            font-size: 7.5px;
            font-weight: 800;
            color: #4c1d95;
            line-height: 1.3;
        }
        .qr-code-id {
            font-family: ui-monospace, Consolas, monospace;
            font-weight: 800;
            color: #111827;
        }

        .sign-right {
            text-align: center;
            width: 265px;
            background: rgba(255, 255, 255, 0.80);
            padding: 5px 8px;
            border-radius: 8px;
        }
        .sign-date {
            font-size: 9.8pt;
            margin-bottom: 2px;
            color: #111827;
        }
        .sign-role {
            font-size: 9.8pt;
            font-weight: 700;
            color: #2e1065;
            white-space: nowrap;
        }
        .stamp-box {
            height: 46px;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 2px 0;
        }
        .digital-stamp {
            display: inline-block;
            border: 1.8px solid #581c87;
            color: #581c87;
            border-radius: 7px;
            padding: 3px 10px;
            font-family: Inter, "Segoe UI", Arial, sans-serif;
            font-size: 8px;
            font-weight: 900;
            letter-spacing: 0.05em;
            text-transform: uppercase;
            transform: rotate(-3.5deg);
            background: rgba(243, 232, 255, 0.84);
            line-height: 1.3;
        }
        .sign-name {
            font-size: 10.2pt;
            font-weight: 700;
            text-decoration: underline;
            text-underline-offset: 2px;
            color: #111827;
        }
        .sign-title {
            font-size: 9pt;
            color: #374151;
            margin-top: 1px;
        }

        @media print {
            html, body {
                width: 210mm;
                height: 297mm;
                margin: 0 !important;
                padding: 0 !important;
                background: #ffffff !important;
                overflow: hidden !important;
            }
            .toolbar {
                display: none !important;
            }
            .sheet {
                width: 210mm !important;
                height: 297mm !important;
                margin: 0 !important;
                box-shadow: none !important;
                border: none !important;
                overflow: hidden !important;
            }
            .letterhead-bg {
                width: 210mm !important;
                height: 297mm !important;
            }
        }
    </style>
</head>
<body>
    <div class="toolbar">
        <div>
            <div class="toolbar-title">Surat Penunjukan Mitra Resmi — {{ $credential['outlet_name'] }}</div>
            <div class="toolbar-sub">No. {{ $credential['letter_number'] }} • Kop Surat Resmi A4 (Pilih Ukuran A4 &amp; Margin None/Default saat cetak PDF)</div>
        </div>
        <div class="toolbar-actions">
            <a href="{{ route('client-area.dashboard') }}" class="btn btn-secondary">← Kembali</a>
            <button type="button" onclick="window.print()" class="btn btn-primary">🖨️ Cetak / Simpan PDF (A4)</button>
        </div>
    </div>

    <div class="sheet">
        <!-- Kop Surat Resmi Asli PT VIRUZS GLOBAL CONNECTION (Utuh Tanpa Perubahan) -->
        <img
            src="{{ asset('images/kop-surat-viruzs-a4.png') }}?v=2"
            alt="Kop Surat Resmi PT VIRUZS GLOBAL CONNECTION"
            class="letterhead-bg"
        >

        <!-- Logo Aktif Aplikasi (Otomatis Mengikuti Logo di Pengaturan Aplikasi) -->
        <div class="letterhead-logo-slot">
            <img
                src="{{ !empty($credential['company']['logo_url']) ? $credential['company']['logo_url'] : asset('images/logo-viruzs-app.png') }}"
                alt="{{ $credential['company']['name'] ?? 'PT VIRUZS GLOBAL CONNECTION' }}"
            >
        </div>

        <div class="sheet-content">
            <!-- Judul Dokumen -->
            <div class="doc-title-wrap">
                <div class="doc-title">SURAT PENUNJUKAN MITRA RESMI</div>
                <div class="doc-number">Nomor: {{ $credential['letter_number'] }}</div>
            </div>

            <p class="body-p">
                Yang bertanda tangan di bawah ini, Manajemen <strong>PT VIRUZS GLOBAL CONNECTION</strong>, dengan ini menerangkan dan menunjuk secara resmi pihak di bawah ini sebagai Mitra Usaha Resmi kami:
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
                    <td class="mono-val">{{ $credential['partner_code'] }}</td>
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
                    <td class="mono-val">{{ $credential['referral_code'] }}</td>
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
                <strong>Ketentuan &amp; Keabsahan Dokumen:</strong> Surat Penunjukan ini berlaku selama status akun Mitra tercatat <strong>AKTIF</strong> pada sistem resmi PT VIRUZS GLOBAL CONNECTION. Keaslian dokumen dan status keaktifan mitra dapat diverifikasi secara langsung (<em>real-time</em>) dengan memindai QR Code di bawah ini. Mitra wajib mematuhi standar layanan, tarif resmi, serta menjaga nama baik perusahaan.
            </div>

            <p class="body-p">
                Demikian Surat Penunjukan Mitra Resmi ini diterbitkan untuk dipergunakan sebagaimana mestinya sebagai bukti legalitas kemitraan yang sah.
            </p>

            <div class="sign-area">
                <div class="qr-box">
                    <div id="letter-qr-container" class="qr-img-wrap"></div>
                    <div class="qr-caption">
                        SCAN QR VERIFIKASI RESMI<br>
                        <span class="qr-code-id">{{ $credential['partner_code'] }}</span>
                    </div>
                </div>

                <div class="sign-right">
                    <div class="sign-date">Sukabumi, {{ $credential['issued_date'] }}</div>
                    <div class="sign-role">PT VIRUZS GLOBAL CONNECTION</div>
                    <div class="stamp-box">
                        <div class="digital-stamp">
                            &#10003; TERVERIFIKASI DIGITAL<br>
                            {{ $credential['partner_code'] }}
                        </div>
                    </div>
                    <div class="sign-name">{{ $credential['company']['signer_name'] }}</div>
                    <div class="sign-title">{{ $credential['company']['signer_title'] }}</div>
                </div>
            </div>
        </div>
    </div>

    <script src="{{ asset('js/qrcode-bundle.js') }}"></script>
    <script>
        (function () {
            var verifyUrl = @json($credential['verify_url']);
            var container = document.getElementById('letter-qr-container');
            if (window.QRCode && typeof window.QRCode.toDataURL === 'function' && container) {
                window.QRCode.toDataURL(
                    verifyUrl,
                    { width: 240, margin: 1, color: { dark: '#2e1065', light: '#ffffff' } }
                ).then(function (dataUrl) {
                    var img = document.createElement('img');
                    img.src = dataUrl;
                    img.alt = 'QR Verifikasi Mitra Resmi';
                    container.appendChild(img);
                }).catch(function () {});
            }
        })();
    </script>
</body>
</html>
