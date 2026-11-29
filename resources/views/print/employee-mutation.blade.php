<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Surat Keputusan Mutasi Pegawai - {{ $employee?->name ?? 'Pegawai' }} ({{ $mutation->mutation_number }})</title>
    <style>
        @page {
            size: A4 portrait;
            margin: 12mm 15mm;
        }
        * {
            box-sizing: border-box;
        }
        body {
            font-family: Helvetica, Arial, sans-serif;
            font-size: 11.5px;
            line-height: 1.5;
            color: #1e293b;
            margin: 0;
            padding: {{ !empty($isPdf) ? '0' : '20px' }};
            background-color: {{ !empty($isPdf) ? '#ffffff' : '#f1f5f9' }};
        }

        /* Toolbar (No-Print) */
        .toolbar {
            max-width: 820px;
            margin: 0 auto 16px;
        }
        .toolbar-table {
            width: 100%;
            border-collapse: collapse;
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            padding: 10px 14px;
            box-shadow: 0 2px 10px rgba(15, 23, 42, 0.05);
        }
        .toolbar-table td {
            padding: 10px 14px;
            vertical-align: middle;
        }
        .back-btn {
            display: inline-block;
            color: #334155;
            text-decoration: none;
            font-size: 12px;
            font-weight: 700;
            padding: 8px 14px;
            background: #f8fafc;
            border: 1px solid #cbd5e1;
            border-radius: 8px;
        }
        .back-btn:hover {
            background: #f1f5f9;
        }
        .btn-action {
            display: inline-block;
            border: none;
            padding: 8px 14px;
            border-radius: 8px;
            font-weight: 700;
            font-size: 12px;
            cursor: pointer;
            text-decoration: none;
            margin-left: 6px;
        }
        .btn-sig {
            background: #4f46e5;
            color: #ffffff;
            box-shadow: 0 2px 4px rgba(79, 70, 229, 0.2);
        }
        .btn-sig:hover { background: #4338ca; }
        .btn-print {
            background: #0284c7;
            color: #ffffff;
        }
        .btn-print:hover { background: #0369a1; }
        .btn-pdf {
            background: #059669;
            color: #ffffff;
        }
        .btn-pdf:hover { background: #047857; }
        .btn-close {
            background: #ffffff;
            color: #64748b;
            border: 1px solid #cbd5e1;
        }

        /* Sheet Container */
        .sheet {
            background: #ffffff;
            width: 100%;
            @if(empty($isPdf))
            max-width: 820px;
            margin: 0 auto 30px;
            padding: 34px 42px;
            border: 1px solid #e2e8f0;
            border-radius: 4px;
            box-shadow: 0 6px 24px -4px rgba(15, 23, 42, 0.08);
            @endif
        }

        @media print {
            body {
                background-color: #ffffff !important;
                padding: 0 !important;
            }
            .toolbar, .no-print {
                display: none !important;
            }
            .sheet {
                border: none !important;
                box-shadow: none !important;
                padding: 0 !important;
                margin: 0 !important;
                max-width: 100% !important;
            }
        }

        /* Kop Surat Perusahaan */
        .header-table {
            width: 100%;
            border-collapse: collapse;
        }
        .header-table td {
            vertical-align: middle;
        }
        .company-info h1 {
            margin: 0;
            font-size: 17px;
            font-weight: 800;
            color: #0f172a;
            text-transform: uppercase;
            letter-spacing: 0.3px;
        }
        .company-info p {
            margin: 2px 0 0;
            color: #475569;
            font-size: 10.5px;
            line-height: 1.4;
        }
        .doc-badge-box {
            display: inline-block;
            text-align: right;
            background: #f8fafc;
            border: 1.5px solid #0f172a;
            border-radius: 6px;
            padding: 6px 12px;
        }
        .doc-badge-title {
            font-size: 8.5px;
            font-weight: 800;
            color: #475569;
            text-transform: uppercase;
            letter-spacing: 0.6px;
        }
        .doc-badge-code {
            font-size: 11px;
            font-weight: 800;
            color: #0f172a;
            font-family: Courier, monospace;
            margin: 1px 0;
        }
        .doc-badge-status {
            font-size: 8px;
            font-weight: 800;
            color: #047857;
            text-transform: uppercase;
        }
        .header-divider {
            border-top: 2.5px solid #0f172a;
            border-bottom: 1px solid #0f172a;
            height: 3px;
            margin: 10px 0 16px 0;
        }

        /* Judul Dokumen */
        .doc-title-wrapper {
            text-align: center;
            margin-bottom: 16px;
        }
        .doc-title {
            margin: 0;
            font-size: 15px;
            font-weight: 800;
            color: #0f172a;
            text-transform: uppercase;
            text-decoration: underline;
            letter-spacing: 0.4px;
        }
        .doc-number {
            margin: 4px 0 0;
            font-size: 11.5px;
            color: #1e293b;
            font-family: Courier, monospace;
            font-weight: 800;
        }
        .doc-subtitle {
            margin: 5px 0 0;
            font-size: 10.5px;
            font-weight: 800;
            color: #334155;
            text-transform: uppercase;
            letter-spacing: 0.3px;
        }

        /* Konsiderans (Menimbang & Mengingat) */
        .consid-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 10px;
        }
        .consid-table td {
            vertical-align: top;
            padding: 3px 0;
            font-size: 11px;
            color: #1e293b;
            text-align: justify;
        }
        .consid-table td.c-lbl {
            width: 16%;
            font-weight: 800;
            color: #0f172a;
            text-transform: uppercase;
            text-align: left;
        }
        .consid-table td.c-sep {
            width: 2.5%;
            font-weight: 800;
            text-align: center;
        }
        .consid-list {
            margin: 0;
            padding-left: 16px;
        }
        .consid-list li {
            margin-bottom: 3px;
        }

        .memutuskan-bar {
            text-align: center;
            font-size: 11.5px;
            font-weight: 800;
            color: #0f172a;
            letter-spacing: 2px;
            text-transform: uppercase;
            background: #f8fafc;
            border-top: 1.5px solid #cbd5e1;
            border-bottom: 1.5px solid #cbd5e1;
            padding: 5px 0;
            margin: 10px 0 12px;
        }

        /* Section Headings */
        .section-title {
            font-size: 10.5px;
            font-weight: 800;
            color: #0f172a;
            text-transform: uppercase;
            letter-spacing: 0.4px;
            margin: 12px 0 6px;
            padding-bottom: 3px;
            border-bottom: 1.5px solid #cbd5e1;
        }

        /* Tabel Identitas Pegawai (Full Width, 2 Kolom Pasangan Rapi) */
        .emp-profile-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 12px;
            border: 1px solid #cbd5e1;
        }
        .emp-profile-table td {
            padding: 6px 10px;
            font-size: 11px;
            border-bottom: 1px solid #e2e8f0;
            vertical-align: middle;
        }
        .emp-profile-table td.ep-lbl {
            width: 20%;
            background: #f8fafc;
            font-weight: 700;
            color: #475569;
            border-right: 1px solid #e2e8f0;
        }
        .emp-profile-table td.ep-val {
            width: 30%;
            color: #0f172a;
            border-right: 1px solid #e2e8f0;
        }

        /* Tabel Perbandingan Mutasi (Full Width) */
        .mutation-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 12px;
        }
        .mutation-table th {
            background-color: #0f172a;
            color: #ffffff;
            font-weight: 700;
            font-size: 10px;
            text-transform: uppercase;
            letter-spacing: 0.3px;
            text-align: left;
            padding: 7px 10px;
            border: 1px solid #0f172a;
        }
        .mutation-table td {
            padding: 7px 10px;
            border: 1px solid #cbd5e1;
            font-size: 11px;
            vertical-align: middle;
        }
        .mutation-table tr.is-changed td {
            background-color: #f8fafc;
        }
        .pill-changed {
            display: inline-block;
            padding: 2px 7px;
            font-size: 9px;
            font-weight: 800;
            border-radius: 4px;
            background: #dbeafe;
            color: #1e40af;
            border: 1px solid #93c5fd;
            text-transform: uppercase;
        }
        .pill-same {
            display: inline-block;
            padding: 2px 7px;
            font-size: 9px;
            font-weight: 700;
            border-radius: 4px;
            background: #f1f5f9;
            color: #64748b;
            text-transform: uppercase;
        }

        /* Highlight Box Ringkasan Ketetapan */
        .summary-box-table {
            width: 100%;
            border-collapse: collapse;
            background: #f8fafc;
            border: 1.5px solid #94a3b8;
            margin: 10px 0 12px;
        }
        .summary-box-table td {
            padding: 10px 14px;
            vertical-align: middle;
        }

        /* Diktum Ketentuan */
        .clauses {
            margin: 6px 0 12px;
            padding-left: 18px;
            font-size: 10.8px;
            color: #334155;
            line-height: 1.5;
        }
        .clauses li {
            margin-bottom: 4px;
            text-align: justify;
        }

        /* Tanda Tangan */
        .signatures-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 16px;
            page-break-inside: avoid;
        }
        .signatures-table td {
            width: 50%;
            text-align: center;
            vertical-align: top;
            padding: 0 12px;
        }
        .sign-title {
            font-size: 11px;
            font-weight: 700;
            color: #334155;
            margin-bottom: 6px;
            line-height: 1.4;
        }
        .sig-container {
            min-height: 68px;
            text-align: center;
            margin: 4px auto 6px;
        }
        .sig-img {
            max-height: 62px;
            max-width: 185px;
            object-fit: contain;
            display: block;
            margin: 0 auto;
        }
        .sig-verified-badge {
            display: inline-block;
            margin-top: 2px;
            padding: 2px 8px;
            background: #ecfdf5;
            color: #047857;
            border: 1px solid #a7f3d0;
            border-radius: 4px;
            font-size: 8px;
            font-weight: 800;
            text-transform: uppercase;
            font-family: Courier, monospace;
        }
        .sign-name {
            font-weight: 800;
            font-size: 11.5px;
            color: #0f172a;
            border-top: 1px solid #0f172a;
            display: inline-block;
            min-width: 185px;
            padding-top: 4px;
        }
        .sign-role {
            font-size: 10px;
            color: #64748b;
            margin-top: 1px;
            font-weight: 600;
        }

        /* Footer Arsip */
        .sheet-footer {
            width: 100%;
            border-collapse: collapse;
            margin-top: 14px;
            border-top: 1px dashed #cbd5e1;
        }
        .sheet-footer td {
            padding-top: 6px;
            font-size: 9px;
            color: #64748b;
        }

        /* Modal Tanda Tangan Digital */
        .modal-overlay {
            position: fixed;
            top: 0; left: 0; right: 0; bottom: 0;
            background: rgba(15, 23, 42, 0.72);
            backdrop-filter: blur(4px);
            z-index: 9999;
            display: none;
            align-items: center;
            justify-content: center;
            padding: 16px;
        }
        .modal-overlay.active {
            display: flex;
        }
        .modal-box {
            background: #ffffff;
            width: 100%;
            max-width: 540px;
            border-radius: 16px;
            box-shadow: 0 20px 30px -5px rgba(0, 0, 0, 0.2);
            overflow: hidden;
            border: 1px solid #e2e8f0;
        }
        .modal-header {
            padding: 15px 20px;
            background: #f8fafc;
            border-bottom: 1px solid #e2e8f0;
            display: flex;
            align-items: center;
            justify-content: space-between;
        }
        .modal-body {
            padding: 18px 20px;
        }
        .modal-footer {
            padding: 12px 20px;
            background: #f8fafc;
            border-top: 1px solid #e2e8f0;
            display: flex;
            align-items: center;
            justify-content: space-between;
        }
        .sig-tabs {
            display: flex;
            gap: 8px;
            margin-bottom: 14px;
        }
        .sig-tab-btn {
            flex: 1;
            padding: 8px 12px;
            font-size: 11.5px;
            font-weight: 700;
            border-radius: 8px;
            border: 1px solid #cbd5e1;
            background: #ffffff;
            color: #475569;
            cursor: pointer;
            text-align: center;
        }
        .sig-tab-btn.active {
            background: #4f46e5;
            color: #ffffff;
            border-color: #4f46e5;
        }
        .sig-canvas-wrap {
            border: 2px dashed #94a3b8;
            border-radius: 12px;
            background: #f8fafc;
            position: relative;
            touch-action: none;
            overflow: hidden;
        }
        canvas#sigCanvas {
            width: 100%;
            height: 185px;
            display: block;
            cursor: crosshair;
        }
    </style>
</head>
<body>

    @php
        if (!function_exists('terbilangRupiahSk')) {
            function terbilangRupiahSk($angka) {
                $angka = abs((int) round($angka));
                $baca = ["", "Satu", "Dua", "Tiga", "Empat", "Lima", "Enam", "Tujuh", "Delapan", "Sembilan", "Sepuluh", "Sebelas"];
                if ($angka < 12) return " " . $baca[$angka];
                if ($angka < 20) return terbilangRupiahSk($angka - 10) . " Belas";
                if ($angka < 100) return terbilangRupiahSk((int)($angka / 10)) . " Puluh" . terbilangRupiahSk($angka % 10);
                if ($angka < 200) return " Seratus" . terbilangRupiahSk($angka - 100);
                if ($angka < 1000) return terbilangRupiahSk((int)($angka / 100)) . " Ratus" . terbilangRupiahSk($angka % 100);
                if ($angka < 2000) return " Seribu" . terbilangRupiahSk($angka - 1000);
                if ($angka < 1000000) return terbilangRupiahSk((int)($angka / 1000)) . " Ribu" . terbilangRupiahSk($angka % 1000);
                if ($angka < 1000000000) return terbilangRupiahSk((int)($angka / 1000000)) . " Juta" . terbilangRupiahSk($angka % 1000000);
                return "";
            }
        }

        $monthsId = [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
            5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
            9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember'
        ];
        $formatIndoDate = function($dt) use ($monthsId) {
            if (!$dt) return '-';
            $c = \Carbon\Carbon::parse($dt);
            return $c->format('d') . ' ' . ($monthsId[(int)$c->format('n')] ?? $c->format('F')) . ' ' . $c->format('Y');
        };

        $areaChanged = (int)($mutation->old_area_id ?? 0) !== (int)($mutation->new_area_id ?? 0);
        $allowedChanged = $oldAllowedText !== $newAllowedText;
        $posChanged = mb_strtolower(trim((string)$mutation->old_position)) !== mb_strtolower(trim((string)$mutation->new_position));
        $typeChanged = mb_strtolower(trim((string)$mutation->old_employee_type)) !== mb_strtolower(trim((string)$mutation->new_employee_type));
        $roleChanged = !empty($mutation->new_user_role) && mb_strtolower(trim((string)$mutation->old_user_role)) !== mb_strtolower(trim((string)$mutation->new_user_role));
        $shiftChanged = (int)($mutation->old_shift_id ?? 0) !== (int)($mutation->new_shift_id ?? 0)
            || (!empty($mutation->new_shift_name) && $mutation->old_shift_name !== $mutation->new_shift_name);
        $salaryChanged = round((float)$mutation->old_base_salary) !== round((float)$mutation->new_base_salary);
        $salaryDiff = (float)$mutation->new_base_salary - (float)$mutation->old_base_salary;
        $newSalaryNum = (float)$mutation->new_base_salary;
        $terbilangGaji = ($newSalaryNum > 0 ? trim(terbilangRupiahSk($newSalaryNum)) : 'Nol') . ' Rupiah';
    @endphp

    @if(empty($isPdf))
        <!-- Toolbar Aksi Rapi Satu Baris -->
        <div class="toolbar no-print">
            <table class="toolbar-table">
                <tr>
                    <td>
                        <a href="{{ route('employee-mutations.index') }}" class="back-btn">&larr; Kembali ke Daftar SK</a>
                    </td>
                    <td style="text-align: right;">
                        <button type="button" class="btn-action btn-sig" onclick="openSignatureModal('approver')">
                            ✍️ Tanda Tangan Digital SK
                        </button>
                        <button type="button" class="btn-action btn-print" onclick="window.print()">
                            🖨️ Cetak A4 (Print)
                        </button>
                        <a href="{{ route('employee-mutations.print', ['employeeMutation' => $mutation->id, 'mode' => 'pdf']) }}" class="btn-action btn-pdf">
                            📥 Download PDF
                        </a>
                        <button type="button" class="btn-action btn-close" onclick="window.close()">
                            Tutup
                        </button>
                    </td>
                </tr>
            </table>
        </div>
    @endif

    <div class="sheet">
        <!-- KOP SURAT PERUSAHAAN -->
        <table class="header-table">
            <tr>
                <td style="width: 74%;">
                    <table>
                        <tr>
                            @if(!empty($logoBase64))
                                <td style="padding-right: 16px; vertical-align: middle; border-right: 2px solid #cbd5e1;">
                                    <img src="{{ $logoBase64 }}" alt="Logo" style="max-height: 58px; max-width: 170px; width: auto; height: auto; object-fit: contain; display: block;">
                                </td>
                                <td style="width: 14px;"></td>
                            @elseif(!empty($company['logo']) && empty($isPdf))
                                <td style="padding-right: 16px; vertical-align: middle; border-right: 2px solid #cbd5e1;">
                                    <img src="{{ asset('storage/' . $company['logo']) }}" alt="Logo" style="max-height: 58px; max-width: 170px; width: auto; height: auto; object-fit: contain; display: block;" onerror="this.style.display='none'">
                                </td>
                                <td style="width: 14px;"></td>
                            @endif
                            <td class="company-info" style="vertical-align: middle;">
                                <h1>{{ $company['legal_name'] ?? $company['name'] }}</h1>
                                <p>{{ $company['address'] }}</p>
                                <p>
                                    @if(!empty($company['phone'])) Telp/WA: {{ $company['phone'] }} @endif
                                    @if(!empty($company['email'])) &bull; Email: {{ $company['email'] }} @endif
                                    @if(!empty($company['website'])) &bull; Web: {{ $company['website'] }} @endif
                                </p>
                            </td>
                        </tr>
                    </table>
                </td>
                <td style="width: 26%; text-align: right; vertical-align: middle;">
                    <div class="doc-badge-box">
                        <div class="doc-badge-title">Dokumen Resmi HRD</div>
                        <div class="doc-badge-code">FM-HRD-SKM-01</div>
                        <div class="doc-badge-status">✓ Terverifikasi Sistem</div>
                    </div>
                </td>
            </tr>
        </table>
        <div class="header-divider"></div>

        <!-- JUDUL SURAT KEPUTUSAN -->
        <div class="doc-title-wrapper">
            <h2 class="doc-title">Surat Keputusan Manajemen &amp; HRD</h2>
            <div class="doc-number">Nomor: {{ $mutation->mutation_number }}</div>
            <div class="doc-subtitle">Tentang: {{ $mutation->mutation_type_label }}</div>
        </div>

        <!-- KONSIDERANS: MENIMBANG & MENGINGAT -->
        <table class="consid-table">
            <tr>
                <td class="c-lbl">Menimbang</td>
                <td class="c-sep">:</td>
                <td>
                    @if(!empty($mutation->considerations))
                        <div style="white-space: pre-line;">{{ $mutation->considerations }}</div>
                    @else
                        <ol class="consid-list">
                            <li>Bahwa dalam rangka peningkatan efektivitas operasional, pemerataan sumber daya manusia, dan optimalisasi pelayanan jaringan perusahaan di setiap wilayah cabang;</li>
                            <li>Bahwa berdasarkan hasil evaluasi kinerja, kompetensi, serta kebutuhan organisasi atas dasar pertimbangan: <strong>"{{ $mutation->reason }}"</strong>, maka dipandang perlu menetapkan Surat Keputusan Mutasi dan/atau Penyesuaian Hak Kepegawaian.</li>
                        </ol>
                    @endif
                </td>
            </tr>
            <tr>
                <td class="c-lbl">Mengingat</td>
                <td class="c-sep">:</td>
                <td>
                    <ol class="consid-list">
                        <li>Peraturan Perusahaan dan Kebijakan Manajemen Sumber Daya Manusia (HRD &amp; Finance) {{ $company['legal_name'] ?? $company['name'] }};</li>
                        <li>Ketentuan Sistem Presensi Geofence Area Kerja, Jadwal Roster Shift, dan Struktur Penggajian (Payroll) Karyawan.</li>
                    </ol>
                </td>
            </tr>
        </table>

        <div class="memutuskan-bar">MEMUTUSKAN</div>

        <!-- BAGIAN 1: IDENTITAS PEGAWAI & TANGGAL MUTASI (FULL WIDTH) -->
        <div class="section-title">1. Identitas Pegawai &amp; Tanggal Efektif Mutasi</div>
        <table class="emp-profile-table">
            <tr>
                <td class="ep-lbl">Nama Lengkap</td>
                <td class="ep-val"><strong>{{ $employee?->name ?: '-' }}</strong></td>
                <td class="ep-lbl">Nomor Induk / IAK</td>
                <td class="ep-val" style="border-right: none; font-family: Courier, monospace; font-weight: 800; color: #1e40af;">
                    {{ $employee?->iak_number ?: ('EMP-' . str_pad((string)($employee?->id ?? 0), 4, '0', STR_PAD_LEFT)) }}
                </td>
            </tr>
            <tr>
                <td class="ep-lbl">Tanggal Mutasi</td>
                <td class="ep-val"><strong style="color: #047857;">{{ $formatIndoDate($mutation->effective_date) }}</strong></td>
                <td class="ep-lbl">Masa Kerja</td>
                <td class="ep-val" style="border-right: none;">
                    {{ $employee?->join_date ? $formatIndoDate($employee->join_date) : '-' }}
                    @if(!empty($employee?->lama_bekerja) && $employee->lama_bekerja !== '-')
                        ({{ $employee->lama_bekerja }})
                    @endif
                </td>
            </tr>
            <tr>
                <td class="ep-lbl" style="border-bottom: none;">Kontak / Email</td>
                <td class="ep-val" style="border-bottom: none;">{{ $employee?->phone ?: ($employee?->email ?: '-') }}</td>
                <td class="ep-lbl" style="border-bottom: none;">Dasar Keputusan</td>
                <td class="ep-val" style="border-right: none; border-bottom: none;">{{ $mutation->reason ?: '-' }}</td>
            </tr>
        </table>

        <!-- BAGIAN 2: TABEL RINCIAN PERUBAHAN (FULL WIDTH) -->
        <div class="section-title">2. Rincian Perubahan Penempatan, Jabatan, Jadwal Kerja &amp; Gaji Pokok</div>
        <table class="mutation-table">
            <thead>
                <tr>
                    <th style="width: 26%;">Parameter Kepegawaian</th>
                    <th style="width: 30%;">Kondisi Sebelumnya (Lama)</th>
                    <th style="width: 31%;">Kondisi Baru (Ditetapkan)</th>
                    <th style="width: 13%; text-align: center;">Status</th>
                </tr>
            </thead>
            <tbody>
                <!-- 1. Wilayah Kerja Utama -->
                <tr class="{{ $areaChanged ? 'is-changed' : '' }}">
                    <td><strong>Wilayah / Area Kerja Utama</strong></td>
                    <td>{{ $mutation->old_area_name ?: 'Belum Ditempatkan' }}</td>
                    <td><strong>{{ $mutation->new_area_name ?: 'Belum Ditempatkan' }}</strong></td>
                    <td style="text-align: center;">
                        @if($areaChanged)
                            <span class="pill-changed">Pindah Area</span>
                        @else
                            <span class="pill-same">Tetap</span>
                        @endif
                    </td>
                </tr>

                <!-- 2. Cakupan Area Presensi & Geofence -->
                <tr class="{{ $allowedChanged ? 'is-changed' : '' }}">
                    <td><strong>Cakupan Area Presensi</strong></td>
                    <td>{{ $oldAllowedText }}</td>
                    <td><strong>{{ $newAllowedText }}</strong></td>
                    <td style="text-align: center;">
                        @if($allowedChanged)
                            <span class="pill-changed">Diperbarui</span>
                        @else
                            <span class="pill-same">Tetap</span>
                        @endif
                    </td>
                </tr>

                <!-- 3. Posisi / Jabatan & Status -->
                <tr class="{{ ($posChanged || $typeChanged) ? 'is-changed' : '' }}">
                    <td><strong>Posisi / Jabatan &amp; Status</strong></td>
                    <td>{{ $mutation->old_position ?: '-' }} ({{ $mutation->old_employee_type ?: 'Tetap' }})</td>
                    <td><strong>{{ $mutation->new_position ?: '-' }} ({{ $mutation->new_employee_type ?: 'Tetap' }})</strong></td>
                    <td style="text-align: center;">
                        @if($posChanged || $typeChanged)
                            <span class="pill-changed">Mutasi</span>
                        @else
                            <span class="pill-same">Tetap</span>
                        @endif
                    </td>
                </tr>

                <!-- 4. Role & Hak Akses (Manajemen User) -->
                <tr class="{{ $roleChanged ? 'is-changed' : '' }}">
                    <td><strong>Role Akun (Manajemen User)</strong></td>
                    <td style="text-transform: uppercase;">{{ $mutation->old_user_role ?: ($mutation->old_position ?: '-') }}</td>
                    <td style="text-transform: uppercase;">
                        <strong>{{ $mutation->new_user_role ?: ($mutation->old_user_role ?: ($mutation->new_position ?: '-')) }}</strong>
                        <span style="font-size: 9.5px; color: #047857; text-transform: none; font-weight: 700;">
                            ({{ ($mutation->new_user_is_active ?? true) ? 'Aktif' : 'Nonaktif' }})
                        </span>
                    </td>
                    <td style="text-align: center;">
                        @if($roleChanged)
                            <span class="pill-changed">Ubah Role</span>
                        @else
                            <span class="pill-same">Tersinkron</span>
                        @endif
                    </td>
                </tr>

                <!-- 5. Shift & Jadwal Kerja (Roster) -->
                <tr class="{{ ($shiftChanged || !empty($mutation->work_schedule_label)) ? 'is-changed' : '' }}">
                    <td><strong>Shift &amp; Jadwal Kerja</strong></td>
                    <td>{{ $mutation->old_shift_name ?: 'Reguler (08:00 - 17:00)' }}</td>
                    <td>
                        <strong>{{ $mutation->new_shift_name ?: ($mutation->old_shift_name ?: 'Reguler (08:00 - 17:00)') }}</strong>
                        @if(!empty($mutation->work_schedule_label))
                            <div style="font-size: 9.5px; color: #475569; margin-top: 1px;">
                                {{ $mutation->work_schedule_label }}
                            </div>
                        @endif
                    </td>
                    <td style="text-align: center;">
                        @if($shiftChanged)
                            <span class="pill-changed">Ubah Shift</span>
                        @else
                            <span class="pill-same">Tersinkron</span>
                        @endif
                    </td>
                </tr>

                <!-- 6. Gaji Pokok Bulanan -->
                <tr class="{{ $salaryChanged ? 'is-changed' : '' }}">
                    <td><strong>Gaji Pokok Bulanan</strong></td>
                    <td style="font-family: Courier, monospace; font-weight: 700;">
                        Rp {{ number_format((float)$mutation->old_base_salary, 0, ',', '.') }}
                    </td>
                    <td style="font-family: Courier, monospace;">
                        <strong style="font-size: 12px; color: #0f172a;">Rp {{ number_format((float)$mutation->new_base_salary, 0, ',', '.') }}</strong>
                        @if($salaryChanged)
                            <span style="font-size: 10px; font-weight: 800; color: {{ $salaryDiff >= 0 ? '#047857' : '#be123c' }};">
                                ({{ $salaryDiff >= 0 ? '+' : '-' }}Rp {{ number_format(abs($salaryDiff), 0, ',', '.') }})
                            </span>
                        @endif
                    </td>
                    <td style="text-align: center;">
                        @if($salaryChanged)
                            <span class="pill-changed">{{ $salaryDiff >= 0 ? 'Naik Gaji' : 'Penyesuaian' }}</span>
                        @else
                            <span class="pill-same">Tetap</span>
                        @endif
                    </td>
                </tr>
            </tbody>
        </table>

        <!-- KOTAK RINGKASAN KETETAPAN GAJI & TANGGAL EFEKTIF -->
        <table class="summary-box-table">
            <tr>
                <td style="width: 58%;">
                    <div style="font-size: 9.5px; font-weight: 800; text-transform: uppercase; color: #475569;">Ketetapan Gaji Pokok Bulanan Baru:</div>
                    <div style="font-size: 16px; font-weight: 800; color: #0f172a; font-family: Courier, monospace; margin: 2px 0;">
                        Rp {{ number_format($newSalaryNum, 0, ',', '.') }} / Bulan
                    </div>
                    <div style="font-size: 9.5px; font-style: italic; color: #475569;"># {{ $terbilangGaji }} #</div>
                </td>
                <td style="width: 42%; text-align: right; border-left: 1.5px dashed #94a3b8;">
                    <div style="font-size: 9.5px; font-weight: 800; text-transform: uppercase; color: #475569;">Mulai Berlaku Efektif (Tanggal Mutasi):</div>
                    <div style="font-size: 13.5px; font-weight: 800; color: #1e40af; margin: 2px 0;">{{ $formatIndoDate($mutation->effective_date) }}</div>
                    <div style="font-size: 9.5px; font-weight: 700; color: #334155;">Penempatan: {{ $mutation->new_area_name ?: 'Semua Area' }}</div>
                </td>
            </tr>
        </table>

        <!-- BAGIAN 3: KETENTUAN PELAKSANAAN -->
        <div class="section-title">3. Ketentuan Pelaksanaan &amp; Sinkronisasi Sistem</div>
        <ol class="clauses">
            <li>
                <strong>Sinkronisasi Sistem Otomatis:</strong> Seluruh hak kepegawaian, wewenang akses wilayah pada <em>Manajemen User</em>, titik radius <em>Geofence Presensi</em>, jadwal <em>Roster Shift</em>, serta perhitungan <em>Gaji Pokok Payroll</em> disesuaikan secara otomatis mengikuti Surat Keputusan ini terhitung sejak tanggal <strong>{{ $formatIndoDate($mutation->effective_date) }}</strong>.
            </li>
            @if(!empty($mutation->decisions_notes))
            <li>
                <strong>Instruksi &amp; Catatan Khusus:</strong> {{ $mutation->decisions_notes }}
            </li>
            @endif
            <li>
                <strong>Ketentuan Penutup:</strong> Surat Keputusan ini berlaku sejak tanggal ditetapkan, dengan ketentuan apabila di kemudian hari terdapat kekeliruan dalam penetapan ini, akan diadakan perbaikan sebagaimana mestinya.
            </li>
        </ol>

        <!-- BLOK TANDA TANGAN RESMI -->
        <table class="signatures-table">
            <tr>
                <td>
                    <div class="sign-title">
                        Pegawai Yang Bersangkutan,<br>
                        <span style="font-weight: normal; font-size: 10px; color: #64748b;">Menerima &amp; Menyetujui SK Mutasi</span>
                    </div>
                    @if(!empty($mutation->employee_signature))
                        <div class="sig-container">
                            <img src="{{ $mutation->employee_signature }}" class="sig-img" alt="TTD Pegawai">
                            <span class="sig-verified-badge">✓ Terverifikasi Digital</span>
                        </div>
                    @else
                        <div class="sig-container" @if(empty($isPdf)) onclick="openSignatureModal('employee')" style="cursor: pointer; border: 1.5px dashed #cbd5e1; border-radius: 8px; display: flex; align-items: center; justify-content: center; max-width: 210px; min-height: 60px;" title="Klik untuk tanda tangan digital pegawai" @endif>
                            @if(empty($isPdf))
                                <span style="font-size: 10.5px; color: #4f46e5; font-weight: 700;">✍️ Klik untuk TTD Pegawai</span>
                            @endif
                        </div>
                    @endif
                    <div class="sign-name">{{ $employee?->name ?: '....................................' }}</div>
                    <div class="sign-role">{{ $mutation->new_position ?: ($employee?->position ?: 'Pegawai') }}</div>
                </td>
                <td>
                    <div class="sign-title">
                        Ditetapkan pada: {{ $formatIndoDate($mutation->letter_date) }}<br>
                        <span style="font-weight: 700; font-size: 10.5px; color: #0f172a;">{{ $company['legal_name'] ?? $company['name'] }}</span>
                    </div>
                    @if(!empty($mutation->approver_signature))
                        <div class="sig-container">
                            <img src="{{ $mutation->approver_signature }}" class="sig-img" alt="TTD HRD & Finance">
                            <span class="sig-verified-badge">✓ Terverifikasi Digital</span>
                        </div>
                    @else
                        <div class="sig-container" @if(empty($isPdf)) onclick="openSignatureModal('approver')" style="cursor: pointer; border: 1.5px dashed #cbd5e1; border-radius: 8px; display: flex; align-items: center; justify-content: center; max-width: 210px; min-height: 60px;" title="Klik untuk tanda tangan digital HRD & Finance" @endif>
                            @if(empty($isPdf))
                                <span style="font-size: 10.5px; color: #4f46e5; font-weight: 700;">✍️ Klik untuk TTD HRD &amp; Finance</span>
                            @endif
                        </div>
                    @endif
                    <div class="sign-name">{{ $mutation->approver_name ?: 'Niken Kusumawati' }}</div>
                    <div class="sign-role">{{ $mutation->approver_title ?: 'HRD & Finance' }}</div>
                </td>
            </tr>
        </table>

        <!-- FOOTER ARSIP -->
        <table class="sheet-footer">
            <tr>
                <td>
                    <strong>Tembusan Arsip:</strong> 1. Pimpinan / Direksi &bull; 2. Divisi HRD &amp; Finance (Payroll) &bull; 3. Koordinator Cabang ({{ $mutation->old_area_name }} &amp; {{ $mutation->new_area_name }}) &bull; 4. Pegawai Ybs.
                </td>
                <td style="text-align: right; font-family: Courier, monospace;">
                    {{ $mutation->mutation_number }}
                </td>
            </tr>
        </table>
    </div>

    @if(empty($isPdf))
        <!-- MODAL TANDA TANGAN DIGITAL (2 TAB: HRD & FINANCE / PEGAWAI) -->
        <div id="sigModal" class="modal-overlay no-print">
            <div class="modal-box">
                <div class="modal-header">
                    <div>
                        <h3 style="margin: 0; font-size: 14px; font-weight: 800; color: #0f172a;">✍️ Tanda Tangan Digital SK Mutasi</h3>
                        <p style="margin: 2px 0 0; font-size: 11px; color: #64748b;">{{ $mutation->mutation_number }} &bull; {{ $employee?->name }}</p>
                    </div>
                    <button type="button" onclick="closeSignatureModal()" style="border: none; background: transparent; font-size: 20px; color: #94a3b8; cursor: pointer;">&times;</button>
                </div>

                <div class="modal-body">
                    <div class="sig-tabs">
                        <button type="button" id="tabApproverBtn" class="sig-tab-btn active" onclick="switchSigRole('approver')">
                            1. TTD Pejabat HRD &amp; Finance
                        </button>
                        <button type="button" id="tabEmployeeBtn" class="sig-tab-btn" onclick="switchSigRole('employee')">
                            2. TTD Pegawai ({{ $employee?->name }})
                        </button>
                    </div>

                    <div id="approverMetaFields" style="display: flex; gap: 10px; margin-bottom: 12px;">
                        <div style="flex: 1;">
                            <label style="font-size: 11px; font-weight: 700; color: #334155; display: block; margin-bottom: 3px;">Nama Pejabat Penandatangan</label>
                            <input type="text" id="signerNameInput" value="{{ $mutation->approver_name ?: 'Niken Kusumawati' }}" style="width: 100%; padding: 7px 10px; border: 1px solid #cbd5e1; border-radius: 8px; font-size: 12px; font-weight: 700;">
                        </div>
                        <div style="flex: 1;">
                            <label style="font-size: 11px; font-weight: 700; color: #334155; display: block; margin-bottom: 3px;">Jabatan</label>
                            <input type="text" id="signerTitleInput" value="{{ $mutation->approver_title ?: 'HRD & Finance' }}" style="width: 100%; padding: 7px 10px; border: 1px solid #cbd5e1; border-radius: 8px; font-size: 12px; font-weight: 700;">
                        </div>
                    </div>

                    <div class="sig-canvas-wrap">
                        <canvas id="sigCanvas" width="490" height="185"></canvas>
                    </div>
                    <p style="font-size: 11px; color: #64748b; margin: 6px 0 0; text-align: center;">
                        Goreskan tanda tangan menggunakan jari (layar sentuh) atau mouse pada area kotak di atas.
                    </p>
                </div>

                <div class="modal-footer">
                    <button type="button" onclick="clearSignatureCanvas()" style="padding: 8px 12px; border-radius: 8px; border: 1px solid #cbd5e1; background: #ffffff; color: #475569; font-size: 12px; font-weight: 700; cursor: pointer;">
                        🗑️ Ulangi / Bersihkan
                    </button>
                    <div style="display: flex; gap: 8px;">
                        <button type="button" onclick="closeSignatureModal()" style="padding: 8px 14px; border-radius: 8px; border: 1px solid #cbd5e1; background: #ffffff; color: #475569; font-size: 12px; font-weight: 700; cursor: pointer;">
                            Batal
                        </button>
                        <button type="button" id="btnSaveSig" onclick="submitSignature()" style="padding: 8px 16px; border-radius: 8px; border: none; background: #4f46e5; color: #ffffff; font-size: 12px; font-weight: 700; cursor: pointer;">
                            💾 Simpan Tanda Tangan
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <script>
            let currentSigRole = 'approver';
            const modal = document.getElementById('sigModal');
            const canvas = document.getElementById('sigCanvas');
            const ctx = canvas.getContext('2d');
            let drawing = false;
            let hasDrawn = false;

            function initCanvas() {
                ctx.strokeStyle = '#0f172a';
                ctx.lineWidth = 2.4;
                ctx.lineCap = 'round';
                ctx.lineJoin = 'round';
            }
            initCanvas();

            function getPos(e) {
                const rect = canvas.getBoundingClientRect();
                const scaleX = canvas.width / rect.width;
                const scaleY = canvas.height / rect.height;
                const clientX = e.touches ? e.touches[0].clientX : e.clientX;
                const clientY = e.touches ? e.touches[0].clientY : e.clientY;
                return {
                    x: (clientX - rect.left) * scaleX,
                    y: (clientY - rect.top) * scaleY
                };
            }

            canvas.addEventListener('mousedown', (e) => {
                drawing = true;
                hasDrawn = true;
                const p = getPos(e);
                ctx.beginPath();
                ctx.moveTo(p.x, p.y);
            });
            canvas.addEventListener('mousemove', (e) => {
                if (!drawing) return;
                const p = getPos(e);
                ctx.lineTo(p.x, p.y);
                ctx.stroke();
            });
            window.addEventListener('mouseup', () => { drawing = false; });

            canvas.addEventListener('touchstart', (e) => {
                e.preventDefault();
                drawing = true;
                hasDrawn = true;
                const p = getPos(e);
                ctx.beginPath();
                ctx.moveTo(p.x, p.y);
            }, { passive: false });
            canvas.addEventListener('touchmove', (e) => {
                if (!drawing) return;
                e.preventDefault();
                const p = getPos(e);
                ctx.lineTo(p.x, p.y);
                ctx.stroke();
            }, { passive: false });
            canvas.addEventListener('touchend', () => { drawing = false; });

            function clearSignatureCanvas() {
                ctx.clearRect(0, 0, canvas.width, canvas.height);
                hasDrawn = false;
            }

            function switchSigRole(role) {
                currentSigRole = role;
                clearSignatureCanvas();
                const tabApprover = document.getElementById('tabApproverBtn');
                const tabEmployee = document.getElementById('tabEmployeeBtn');
                const metaEl = document.getElementById('approverMetaFields');

                if (role === 'approver') {
                    tabApprover.classList.add('active');
                    tabEmployee.classList.remove('active');
                    metaEl.style.display = 'flex';
                } else {
                    tabEmployee.classList.add('active');
                    tabApprover.classList.remove('active');
                    metaEl.style.display = 'none';
                }
            }

            function openSignatureModal(role) {
                switchSigRole(role || 'approver');
                modal.classList.add('active');
            }

            function closeSignatureModal() {
                modal.classList.remove('active');
            }

            async function submitSignature() {
                const btn = document.getElementById('btnSaveSig');
                btn.disabled = true;
                btn.textContent = 'Menyimpan...';

                const dataUrl = hasDrawn ? canvas.toDataURL('image/png') : '';
                const payload = {
                    role: currentSigRole,
                    signature: dataUrl,
                    signer_name: document.getElementById('signerNameInput')?.value || '',
                    signer_title: document.getElementById('signerTitleInput')?.value || '',
                };

                try {
                    const res = await fetch("{{ route('employee-mutations.signature', $mutation->id) }}", {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
                        },
                        body: JSON.stringify(payload)
                    });
                    if (res.ok) {
                        window.location.reload();
                    } else {
                        alert('Gagal menyimpan tanda tangan. Pastikan Anda memiliki izin akses HRD & Finance.');
                        btn.disabled = false;
                        btn.textContent = '💾 Simpan Tanda Tangan';
                    }
                } catch (err) {
                    alert('Terjadi kesalahan jaringan saat menyimpan tanda tangan.');
                    btn.disabled = false;
                    btn.textContent = '💾 Simpan Tanda Tangan';
                }
            }
        </script>
    @endif
</body>
</html>
