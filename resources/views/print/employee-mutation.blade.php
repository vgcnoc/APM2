<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>SK Mutasi Pegawai - {{ $mutation->mutation_number }}</title>
    <style>
        @page {
            size: A4 portrait;
            margin: 14mm 16mm 14mm 16mm;
        }
        * {
            box-sizing: border-box;
        }
        body {
            font-family: 'DejaVu Sans', Arial, Helvetica, sans-serif;
            font-size: 10pt;
            line-height: 1.45;
            color: #0f172a;
            margin: 0;
            padding: 0;
            background: {{ !empty($isPdf) ? '#ffffff' : '#e2e8f0' }};
        }
        .page-wrapper {
            width: {{ !empty($isPdf) ? '100%' : '210mm' }};
            min-height: {{ !empty($isPdf) ? 'auto' : '297mm' }};
            margin: {{ !empty($isPdf) ? '0' : '24px auto 40px auto' }};
            padding: {{ !empty($isPdf) ? '0' : '14mm 16mm' }};
            background: #ffffff;
            {{ !empty($isPdf) ? '' : 'box-shadow: 0 10px 35px rgba(15, 23, 42, 0.14); border-radius: 6px;' }}
            position: relative;
        }

        /* Toolbar Non-Print */
        .print-toolbar {
            width: 210mm;
            margin: 16px auto 0 auto;
            background: #0f172a;
            color: #ffffff;
            padding: 12px 18px;
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            box-shadow: 0 4px 16px rgba(15, 23, 42, 0.2);
        }
        .toolbar-title {
            font-size: 13px;
            font-weight: 700;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .toolbar-badge {
            background: #2563eb;
            color: #fff;
            font-size: 11px;
            padding: 2px 8px;
            border-radius: 6px;
            font-family: monospace;
        }
        .toolbar-actions {
            display: flex;
            align-items: center;
            gap: 8px;
            flex-wrap: wrap;
        }
        .btn-tool {
            border: none;
            padding: 7px 13px;
            border-radius: 7px;
            font-size: 12px;
            font-weight: 700;
            cursor: pointer;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            transition: opacity 0.15s;
        }
        .btn-tool:hover {
            opacity: 0.9;
        }
        .btn-print { background: #2563eb; color: #ffffff; }
        .btn-pdf { background: #059669; color: #ffffff; }
        .btn-sign { background: #d97706; color: #ffffff; }
        .btn-back { background: #334155; color: #f8fafc; }

        /* Kop Surat */
        .letterhead-table {
            width: 100%;
            border-collapse: collapse;
            border-bottom: 3px double #0f172a;
            padding-bottom: 8px;
            margin-bottom: 12px;
        }
        .letterhead-table td {
            vertical-align: middle;
            padding-bottom: 8px;
        }
        .company-name {
            font-size: 14pt;
            font-weight: 800;
            letter-spacing: 0.4px;
            color: #0f172a;
            text-transform: uppercase;
            margin: 0;
        }
        .company-sub {
            font-size: 8.5pt;
            color: #334155;
            margin-top: 2px;
        }
        .doc-code-box {
            border: 1.5px solid #0f172a;
            padding: 5px 9px;
            text-align: center;
            border-radius: 4px;
            background: #f8fafc;
        }
        .doc-code-label {
            font-size: 7pt;
            font-weight: 700;
            text-transform: uppercase;
            color: #475569;
            letter-spacing: 0.5px;
        }
        .doc-code-val {
            font-size: 8.5pt;
            font-weight: 800;
            color: #0f172a;
            font-family: monospace;
        }

        /* Judul SK */
        .sk-header {
            text-align: center;
            margin: 10px 0 12px 0;
        }
        .sk-title {
            font-size: 12.5pt;
            font-weight: 800;
            text-transform: uppercase;
            text-decoration: underline;
            letter-spacing: 0.6px;
            margin: 0;
        }
        .sk-number {
            font-size: 9.5pt;
            font-weight: 700;
            margin: 3px 0 0 0;
            color: #1e293b;
        }
        .sk-about {
            font-size: 9.5pt;
            font-weight: 700;
            text-transform: uppercase;
            margin: 6px 0 0 0;
            color: #0f172a;
        }

        /* Konsiderans & Diktum */
        .section-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 8px;
        }
        .section-table td {
            vertical-align: top;
            padding: 2px 0;
            font-size: 9.5pt;
        }
        .col-label {
            width: 105px;
            font-weight: 700;
            text-transform: uppercase;
        }
        .col-sep {
            width: 14px;
            text-align: center;
            font-weight: 700;
        }
        .memutuskan-banner {
            text-align: center;
            font-weight: 800;
            font-size: 10.5pt;
            letter-spacing: 1.5px;
            margin: 8px 0;
            padding: 4px 0;
            border-top: 1px solid #cbd5e1;
            border-bottom: 1px solid #cbd5e1;
            background: #f8fafc;
        }

        /* Tabel Biodata & Perbandingan Mutasi */
        .info-box {
            width: 100%;
            border-collapse: collapse;
            margin: 6px 0 10px 0;
            border: 1px solid #cbd5e1;
        }
        .info-box td {
            padding: 4px 8px;
            font-size: 9.2pt;
            border-bottom: 1px solid #e2e8f0;
        }
        .info-box td.lbl {
            width: 150px;
            background: #f8fafc;
            font-weight: 700;
            color: #334155;
            border-right: 1px solid #e2e8f0;
        }

        .comparison-table {
            width: 100%;
            border-collapse: collapse;
            margin: 6px 0 10px 0;
        }
        .comparison-table th {
            background: #0f172a;
            color: #ffffff;
            font-size: 8.8pt;
            font-weight: 700;
            text-transform: uppercase;
            padding: 6px 8px;
            border: 1px solid #0f172a;
            text-align: left;
        }
        .comparison-table td {
            padding: 6px 8px;
            border: 1px solid #94a3b8;
            font-size: 9.2pt;
            vertical-align: middle;
        }
        .comparison-table tr.changed-row td {
            background: #f8fafc;
        }
        .badge-changed {
            display: inline-block;
            padding: 1px 6px;
            font-size: 7.5pt;
            font-weight: 700;
            border-radius: 4px;
            background: #dbeafe;
            color: #1e40af;
            border: 1px solid #93c5fd;
        }
        .badge-same {
            display: inline-block;
            padding: 1px 6px;
            font-size: 7.5pt;
            font-weight: 600;
            border-radius: 4px;
            background: #f1f5f9;
            color: #64748b;
        }
        .salary-up {
            color: #047857;
            font-weight: 800;
        }
        .salary-down {
            color: #be123c;
            font-weight: 800;
        }

        /* Tanda Tangan */
        .signature-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 14px;
        }
        .signature-table td {
            width: 50%;
            text-align: center;
            vertical-align: top;
            padding: 4px 10px;
            font-size: 9.5pt;
        }
        .sig-box {
            height: 74px;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 4px auto;
        }
        .sig-img {
            max-height: 70px;
            max-width: 190px;
            object-fit: contain;
        }
        .sig-name {
            font-weight: 800;
            text-decoration: underline;
            font-size: 10pt;
        }
        .sig-title {
            font-size: 8.5pt;
            color: #475569;
            margin-top: 1px;
        }

        /* Modal Tanda Tangan */
        .sig-modal-backdrop {
            display: none;
            position: fixed;
            inset: 0;
            background: rgba(15, 23, 42, 0.72);
            z-index: 9999;
            align-items: center;
            justify-content: center;
            padding: 16px;
        }
        .sig-modal-backdrop.active {
            display: flex;
        }
        .sig-modal-card {
            background: #ffffff;
            border-radius: 14px;
            max-width: 480px;
            width: 100%;
            padding: 20px;
            box-shadow: 0 20px 50px rgba(0,0,0,0.3);
        }
        .sig-canvas-wrap {
            border: 2px dashed #94a3b8;
            border-radius: 10px;
            background: #f8fafc;
            margin: 12px 0;
            position: relative;
        }
        canvas#sigCanvas {
            width: 100%;
            height: 190px;
            display: block;
            cursor: crosshair;
            touch-action: none;
        }

        @media print {
            body {
                background: #ffffff;
            }
            .no-print {
                display: none !important;
            }
            .page-wrapper {
                width: 100%;
                min-height: auto;
                margin: 0;
                padding: 0;
                box-shadow: none;
                border-radius: 0;
            }
        }
    </style>
</head>
<body>

    @php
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
    @endphp

    @if(empty($isPdf))
    <!-- Toolbar Aksi Cetak / PDF / Tanda Tangan -->
    <div class="print-toolbar no-print">
        <div class="toolbar-title">
            <span>📜 SURAT KEPUTUSAN MUTASI PEGAWAI</span>
            <span class="toolbar-badge">{{ $mutation->mutation_number }}</span>
        </div>
        <div class="toolbar-actions">
            <button type="button" class="btn-tool btn-sign" onclick="openSignatureModal('approver')">
                ✍️ TTD HRD & Finance
            </button>
            <button type="button" class="btn-tool btn-sign" onclick="openSignatureModal('employee')">
                ✍️ TTD Pegawai
            </button>
            <a href="{{ route('employee-mutations.print', ['employeeMutation' => $mutation->id, 'mode' => 'pdf']) }}" class="btn-tool btn-pdf">
                📥 Download PDF
            </a>
            <button type="button" class="btn-tool btn-print" onclick="window.print()">
                🖨️ Cetak A4
            </button>
            <a href="{{ route('employee-mutations.index') }}" class="btn-tool btn-back">
                ← Kembali
            </a>
        </div>
    </div>
    @endif

    <div class="page-wrapper">
        <!-- KOP SURAT PERUSAHAAN -->
        <table class="letterhead-table">
            <tr>
                @if(!empty($logoBase64))
                <td style="width: 68px; padding-right: 12px;">
                    <img src="{{ $logoBase64 }}" alt="Logo" style="max-width: 60px; max-height: 60px; object-fit: contain;">
                </td>
                @endif
                <td>
                    <h1 class="company-name">{{ $company['legal_name'] ?? $company['name'] }}</h1>
                    <div class="company-sub">{{ $company['address'] }}</div>
                    <div class="company-sub">
                        @if(!empty($company['phone'])) Telp/WA: {{ $company['phone'] }} @endif
                        @if(!empty($company['email'])) &bull; Email: {{ $company['email'] }} @endif
                        @if(!empty($company['website'])) &bull; Web: {{ $company['website'] }} @endif
                    </div>
                </td>
                <td style="width: 155px; text-align: right;">
                    <div class="doc-code-box">
                        <div class="doc-code-label">Dokumen Resmi HRD</div>
                        <div class="doc-code-val">FM-HRD-SKM-01</div>
                        <div style="font-size: 7pt; color: #047857; font-weight: 700; margin-top: 1px;">
                            TERVERIFIKASI SISTEM
                        </div>
                    </div>
                </td>
            </tr>
        </table>

        <!-- JUDUL SURAT KEPUTUSAN -->
        <div class="sk-header">
            <h2 class="sk-title">SURAT KEPUTUSAN MANAJEMEN &amp; HRD</h2>
            <p class="sk-number">Nomor: {{ $mutation->mutation_number }}</p>
            <p class="sk-about">
                TENTANG<br>
                {{ strtoupper($mutation->mutation_type_label) }}
            </p>
        </div>

        <!-- KONSIDERANS: MENIMBANG & MENGINGAT -->
        <table class="section-table">
            <tr>
                <td class="col-label">Menimbang</td>
                <td class="col-sep">:</td>
                <td>
                    @if(!empty($mutation->considerations))
                        <div style="white-space: pre-line;">{{ $mutation->considerations }}</div>
                    @else
                        <ol style="margin: 0; padding-left: 16px;">
                            <li>Bahwa dalam rangka peningkatan efektivitas operasional, pemerataan sumber daya manusia, dan optimalisasi pelayanan jaringan perusahaan di setiap wilayah cabang;</li>
                            <li>Bahwa berdasarkan hasil evaluasi kinerja, kompetensi, serta kebutuhan organisasi atas alasan: <strong>"{{ $mutation->reason }}"</strong>, maka dipandang perlu menetapkan keputusan mutasi dan/atau penyesuaian hak kepegawaian.</li>
                        </ol>
                    @endif
                </td>
            </tr>
            <tr>
                <td class="col-label" style="padding-top: 6px;">Mengingat</td>
                <td class="col-sep" style="padding-top: 6px;">:</td>
                <td style="padding-top: 6px;">
                    <ol style="margin: 0; padding-left: 16px;">
                        <li>Peraturan Perusahaan dan Kebijakan Manajemen Sumber Daya Manusia (HRD &amp; Finance) {{ $company['legal_name'] ?? $company['name'] }};</li>
                        <li>Ketentuan Sistem Presensi Geofence Area Kerja dan Struktur Penggajian (Payroll) Karyawan.</li>
                    </ol>
                </td>
            </tr>
        </table>

        <div class="memutuskan-banner">MEMUTUSKAN</div>

        <!-- DIKTUM KEPUTUSAN -->
        <table class="section-table">
            <tr>
                <td class="col-label">Menetapkan</td>
                <td class="col-sep">:</td>
                <td><strong>KEPUTUSAN HRD &amp; FINANCE TENTANG {{ strtoupper($mutation->mutation_type_label) }}.</strong></td>
            </tr>
            <tr>
                <td class="col-label" style="padding-top: 5px;">PERTAMA</td>
                <td class="col-sep" style="padding-top: 5px;">:</td>
                <td style="padding-top: 5px;">
                    Terhitung mulai tanggal efektif <strong>{{ $formatIndoDate($mutation->effective_date) }}</strong>, menetapkan perubahan penempatan wilayah kerja, jabatan, dan/atau penyesuaian gaji pokok kepada pegawai di bawah ini:

                    <table class="info-box">
                        <tr>
                            <td class="lbl">Nama Lengkap Pegawai</td>
                            <td><strong>{{ $employee?->name ?: '-' }}</strong></td>
                            <td class="lbl">Nomor Induk / IAK</td>
                            <td><strong>{{ $employee?->iak_number ?: ('EMP-' . str_pad((string)($employee?->id ?? 0), 4, '0', STR_PAD_LEFT)) }}</strong></td>
                        </tr>
                        <tr>
                            <td class="lbl">Tanggal Mutasi Efektif</td>
                            <td><strong style="color: #1d4ed8;">{{ $formatIndoDate($mutation->effective_date) }}</strong></td>
                            <td class="lbl">Masa Kerja Pegawai</td>
                            <td>{{ $employee?->join_date ? $formatIndoDate($employee->join_date) : '-' }} ({{ $employee?->lama_bekerja ?: '-' }})</td>
                        </tr>
                    </table>
                </td>
            </tr>

            <tr>
                <td class="col-label">KEDUA</td>
                <td class="col-sep">:</td>
                <td>
                    Rincian perubahan penempatan wilayah kerja, cakupan area presensi, posisi/jabatan, serta komponen gaji pokok bulanan adalah sebagai berikut:

                    <table class="comparison-table">
                        <thead>
                            <tr>
                                <th style="width: 24%;">Parameter Kepegawaian</th>
                                <th style="width: 31%;">Kondisi Sebelumnya (Lama)</th>
                                <th style="width: 31%;">Kondisi Baru (Ditetapkan)</th>
                                <th style="width: 14%; text-align: center;">Keterangan</th>
                            </tr>
                        </thead>
                        <tbody>
                            <!-- 1. Wilayah / Area Utama -->
                            <tr class="{{ $areaChanged ? 'changed-row' : '' }}">
                                <td><strong>Wilayah / Area Kerja Utama</strong></td>
                                <td>{{ $mutation->old_area_name ?: 'Belum Ditempatkan' }}</td>
                                <td><strong>{{ $mutation->new_area_name ?: 'Belum Ditempatkan' }}</strong></td>
                                <td style="text-align: center;">
                                    @if($areaChanged)
                                        <span class="badge-changed">Pindah Area</span>
                                    @else
                                        <span class="badge-same">Tetap</span>
                                    @endif
                                </td>
                            </tr>

                            <!-- 2. Area Presensi / Geofence -->
                            <tr class="{{ $allowedChanged ? 'changed-row' : '' }}">
                                <td><strong>Cakupan Area Presensi &amp; Akses</strong></td>
                                <td style="font-size: 8.5pt;">{{ $oldAllowedText }}</td>
                                <td style="font-size: 8.5pt;"><strong>{{ $newAllowedText }}</strong></td>
                                <td style="text-align: center;">
                                    @if($allowedChanged)
                                        <span class="badge-changed">Disinkronkan</span>
                                    @else
                                        <span class="badge-same">Tetap</span>
                                    @endif
                                </td>
                            </tr>

                            <!-- 3. Posisi / Jabatan -->
                            <tr class="{{ $posChanged ? 'changed-row' : '' }}">
                                <td><strong>Posisi / Jabatan</strong></td>
                                <td>{{ $mutation->old_position ?: '-' }}</td>
                                <td><strong>{{ $mutation->new_position ?: '-' }}</strong></td>
                                <td style="text-align: center;">
                                    @if($posChanged)
                                        <span class="badge-changed">Mutasi Jabatan</span>
                                    @else
                                        <span class="badge-same">Tetap</span>
                                    @endif
                                </td>
                            </tr>

                            <!-- 3B. Role & Hak Akses Akun (Manajemen User) -->
                            <tr class="{{ $roleChanged ? 'changed-row' : '' }}">
                                <td><strong>Role &amp; Hak Akses (Manajemen User)</strong></td>
                                <td style="text-transform: uppercase;">{{ $mutation->old_user_role ?: ($mutation->old_position ?: '-') }}</td>
                                <td style="text-transform: uppercase;">
                                    <strong>{{ $mutation->new_user_role ?: ($mutation->old_user_role ?: ($mutation->new_position ?: '-')) }}</strong>
                                    <span style="font-size: 7.5pt; color: #047857; text-transform: none;">
                                        ({{ ($mutation->new_user_is_active ?? true) ? 'Akun Aktif' : 'Akun Nonaktif' }})
                                    </span>
                                </td>
                                <td style="text-align: center;">
                                    @if($roleChanged)
                                        <span class="badge-changed">Ubah Role User</span>
                                    @else
                                        <span class="badge-same">Tersinkron</span>
                                    @endif
                                </td>
                            </tr>

                            <!-- 4. Status Kepegawaian -->
                            <tr class="{{ $typeChanged ? 'changed-row' : '' }}">
                                <td><strong>Status Kepegawaian</strong></td>
                                <td>{{ $mutation->old_employee_type ?: 'Tetap' }}</td>
                                <td><strong>{{ $mutation->new_employee_type ?: 'Tetap' }}</strong></td>
                                <td style="text-align: center;">
                                    @if($typeChanged)
                                        <span class="badge-changed">Diubah</span>
                                    @else
                                        <span class="badge-same">Tetap</span>
                                    @endif
                                </td>
                            </tr>

                            <!-- 4B. Shift & Jadwal Kerja (Roster) -->
                            <tr class="{{ ($shiftChanged || !empty($mutation->work_schedule_label)) ? 'changed-row' : '' }}">
                                <td><strong>Shift &amp; Jadwal Kerja</strong></td>
                                <td style="font-size: 8.8pt;">
                                    {{ $mutation->old_shift_name ?: 'Reguler (08:00 - 17:00)' }}
                                </td>
                                <td style="font-size: 8.8pt;">
                                    <strong>{{ $mutation->new_shift_name ?: ($mutation->old_shift_name ?: 'Reguler (08:00 - 17:00)') }}</strong>
                                    @if(!empty($mutation->work_schedule_label))
                                        <div style="font-size: 8pt; color: #334155; margin-top: 2px;">
                                            📅 {{ $mutation->work_schedule_label }}
                                        </div>
                                    @endif
                                </td>
                                <td style="text-align: center;">
                                    @if($shiftChanged)
                                        <span class="badge-changed">Ubah Shift</span>
                                    @else
                                        <span class="badge-same">Tersinkron</span>
                                    @endif
                                </td>
                            </tr>

                            <!-- 5. Gaji Pokok Bulanan -->
                            <tr class="{{ $salaryChanged ? 'changed-row' : '' }}">
                                <td><strong>Gaji Pokok Bulanan</strong></td>
                                <td style="font-family: monospace; font-size: 9.5pt;">
                                    Rp {{ number_format((float)$mutation->old_base_salary, 0, ',', '.') }}
                                </td>
                                <td style="font-family: monospace; font-size: 9.8pt;">
                                    <strong>Rp {{ number_format((float)$mutation->new_base_salary, 0, ',', '.') }}</strong>
                                    @if($salaryChanged)
                                        <div style="font-size: 8pt; margin-top: 2px;" class="{{ $salaryDiff >= 0 ? 'salary-up' : 'salary-down' }}">
                                            ({{ $salaryDiff >= 0 ? '+' : '-' }}Rp {{ number_format(abs($salaryDiff), 0, ',', '.') }})
                                        </div>
                                    @endif
                                </td>
                                <td style="text-align: center;">
                                    @if($salaryChanged)
                                        <span class="badge-changed">{{ $salaryDiff >= 0 ? 'Kenaikan Gaji' : 'Penyesuaian' }}</span>
                                    @else
                                        <span class="badge-same">Tetap</span>
                                    @endif
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </td>
            </tr>

            <tr>
                <td class="col-label">KETIGA</td>
                <td class="col-sep">:</td>
                <td>
                    Segala hak, wewenang akses wilayah, titik geofence absensi, serta perhitungan gaji pokok pada sistem Payroll perusahaan disesuaikan secara otomatis mengikuti Surat Keputusan ini sejak tanggal efektif berlaku.
                    @if(!empty($mutation->decisions_notes))
                        <div style="margin-top: 4px; padding: 5px 8px; background: #f8fafc; border-left: 3px solid #2563eb; font-size: 9pt;">
                            <strong>Catatan / Instruksi Khusus:</strong> {{ $mutation->decisions_notes }}
                        </div>
                    @endif
                </td>
            </tr>

            <tr>
                <td class="col-label" style="padding-top: 4px;">KEEMPAT</td>
                <td class="col-sep" style="padding-top: 4px;">:</td>
                <td style="padding-top: 4px;">
                    Surat Keputusan ini berlaku sejak tanggal <strong>{{ $formatIndoDate($mutation->effective_date) }}</strong>, dengan ketentuan apabila di kemudian hari terdapat kekeliruan dalam penetapan ini, akan diadakan perbaikan sebagaimana mestinya.
                </td>
            </tr>
        </table>

        <!-- TEMPAT & TANGGAL PENETAPAN -->
        <div style="margin-top: 10px; text-align: right; font-size: 9.5pt; padding-right: 16px;">
            Ditetapkan pada tanggal: <strong>{{ $formatIndoDate($mutation->letter_date) }}</strong>
        </div>

        <!-- BLOK TANDA TANGAN -->
        <table class="signature-table">
            <tr>
                <td>
                    <div>Pegawai Yang Bersangkutan,</div>
                    <div style="font-size: 8pt; color: #64748b;">(Menerima &amp; Menyetujui SK Mutasi)</div>
                    <div class="sig-box">
                        @if(!empty($mutation->employee_signature))
                            <img src="{{ $mutation->employee_signature }}" alt="TTD Pegawai" class="sig-img">
                        @else
                            <span class="no-print" style="font-size: 8pt; color: #94a3b8; cursor: pointer;" onclick="openSignatureModal('employee')">
                                [ Klik untuk TTD Digital Pegawai ]
                            </span>
                        @endif
                    </div>
                    <div class="sig-name">{{ $employee?->name ?: '....................................' }}</div>
                    <div class="sig-title">{{ $mutation->new_position ?: ($employee?->position ?: 'Pegawai') }}</div>
                </td>
                <td>
                    <div>Ditetapkan Oleh Manajemen,</div>
                    <div style="font-size: 8pt; color: #64748b;">{{ $company['legal_name'] ?? $company['name'] }}</div>
                    <div class="sig-box">
                        @if(!empty($mutation->approver_signature))
                            <img src="{{ $mutation->approver_signature }}" alt="TTD HRD & Finance" class="sig-img">
                        @else
                            <span class="no-print" style="font-size: 8pt; color: #94a3b8; cursor: pointer;" onclick="openSignatureModal('approver')">
                                [ Klik untuk TTD Digital HRD &amp; Finance ]
                            </span>
                        @endif
                    </div>
                    <div class="sig-name">{{ $mutation->approver_name ?: 'Niken Kusumawati' }}</div>
                    <div class="sig-title">{{ $mutation->approver_title ?: 'HRD & Finance' }}</div>
                </td>
            </tr>
        </table>

        <!-- Tembusan -->
        <div style="margin-top: 10px; border-top: 1px dashed #cbd5e1; padding-top: 6px; font-size: 8pt; color: #475569;">
            <strong>Tembusan Arsip:</strong> 1. Pimpinan / Direksi &bull; 2. Divisi HRD &amp; Finance (Payroll) &bull; 3. Koordinator Area Cabang ({{ $mutation->old_area_name }} &amp; {{ $mutation->new_area_name }}) &bull; 4. Pegawai Yang Bersangkutan.
        </div>
    </div>

    @if(empty($isPdf))
    <!-- MODAL TANDA TANGAN DIGITAL -->
    <div id="sigModal" class="sig-modal-backdrop no-print">
        <div class="sig-modal-card">
            <div style="display: flex; justify-content: space-between; align-items: center;">
                <h3 id="sigModalTitle" style="margin: 0; font-size: 15px; font-weight: 800; color: #0f172a;">
                    ✍️ Tanda Tangan Digital SK Mutasi
                </h3>
                <button type="button" onclick="closeSignatureModal()" style="border: none; background: transparent; font-size: 18px; cursor: pointer; color: #64748b;">✕</button>
            </div>
            <p style="font-size: 12px; color: #475569; margin: 6px 0 10px 0;">
                Gunakan jari (layar sentuh) atau mouse pada kotak di bawah ini untuk membubuhkan tanda tangan resmi pada SK Mutasi.
            </p>

            <div id="approverMetaFields" style="display: none; gap: 8px; margin-bottom: 8px;">
                <div style="flex: 1;">
                    <label style="font-size: 11px; font-weight: 700; color: #334155; display: block; margin-bottom: 3px;">Nama Pejabat Penandatangan</label>
                    <input type="text" id="signerNameInput" value="{{ $mutation->approver_name ?: 'Niken Kusumawati' }}" style="width: 100%; padding: 6px 9px; border: 1px solid #cbd5e1; border-radius: 6px; font-size: 12px;">
                </div>
                <div style="flex: 1;">
                    <label style="font-size: 11px; font-weight: 700; color: #334155; display: block; margin-bottom: 3px;">Jabatan</label>
                    <input type="text" id="signerTitleInput" value="{{ $mutation->approver_title ?: 'HRD & Finance' }}" style="width: 100%; padding: 6px 9px; border: 1px solid #cbd5e1; border-radius: 6px; font-size: 12px;">
                </div>
            </div>

            <div class="sig-canvas-wrap">
                <canvas id="sigCanvas" width="440" height="190"></canvas>
            </div>

            <div style="display: flex; justify-content: space-between; align-items: center; gap: 8px; margin-top: 12px;">
                <button type="button" onclick="clearSignatureCanvas()" style="padding: 8px 12px; border-radius: 7px; border: 1px solid #cbd5e1; background: #f8fafc; color: #334155; font-size: 12px; font-weight: 700; cursor: pointer;">
                    🗑️ Bersihkan
                </button>
                <div style="display: flex; gap: 8px;">
                    <button type="button" onclick="closeSignatureModal()" style="padding: 8px 14px; border-radius: 7px; border: 1px solid #cbd5e1; background: #ffffff; color: #475569; font-size: 12px; font-weight: 700; cursor: pointer;">
                        Batal
                    </button>
                    <button type="button" id="btnSaveSig" onclick="submitSignature()" style="padding: 8px 16px; border-radius: 7px; border: none; background: #2563eb; color: #ffffff; font-size: 12px; font-weight: 700; cursor: pointer;">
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

        function openSignatureModal(role) {
            currentSigRole = role;
            clearSignatureCanvas();
            const titleEl = document.getElementById('sigModalTitle');
            const metaEl = document.getElementById('approverMetaFields');
            if (role === 'approver') {
                titleEl.textContent = '✍️ Tanda Tangan Pejabat HRD & Finance';
                metaEl.style.display = 'flex';
            } else {
                titleEl.textContent = '✍️ Tanda Tangan Pegawai ({{ addslashes($employee?->name ?: "Pegawai") }})';
                metaEl.style.display = 'none';
            }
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
