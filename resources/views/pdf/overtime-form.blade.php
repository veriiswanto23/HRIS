<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Formulir Perintah &amp; Pengajuan Lembur{{ $overtime ? ' — '.$docNumber : '' }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 10.5px; color: #0f172a; line-height: 1.5; margin: 0; padding: 24px 30px; }
        .doc-title { text-align: center; margin: 10px 0 16px; }
        .doc-title h1 { font-size: 13.5px; margin: 0; letter-spacing: 0.5px; color: #0f2d3e; text-decoration: underline; }
        .doc-title p { margin: 3px 0 0; font-size: 9.5px; color: #475569; }
        .section-title { font-size: 10px; font-weight: bold; color: #0f2d3e; background: #f1f5f9; border-left: 3px solid #0d9488; padding: 4px 8px; margin: 12px 0 6px; text-transform: uppercase; letter-spacing: 0.4px; }
        table.form-grid { width: 100%; border-collapse: collapse; margin-bottom: 6px; }
        table.form-grid td { padding: 5px 8px; border: 1px solid #cbd5e1; vertical-align: top; }
        table.form-grid td.lbl { width: 28%; background: #f8fafc; font-weight: bold; color: #334155; }
        table.form-grid td.val { width: 22%; color: #0f172a; }
        .dotted-line { border-bottom: 1px dotted #94a3b8; height: 15px; }
        .box-area { border: 1px solid #cbd5e1; padding: 8px 10px; min-height: 62px; margin-bottom: 6px; }
        .box-area.tall { min-height: 76px; }
        .check { display: inline-block; width: 10px; height: 10px; border: 1px solid #334155; text-align: center; line-height: 9px; font-size: 8px; margin-right: 4px; vertical-align: middle; }
        table.sig { width: 100%; border-collapse: collapse; margin-top: 16px; }
        table.sig td { width: 33.33%; border: 1px solid #cbd5e1; padding: 8px 10px; text-align: center; vertical-align: top; }
        .sig-role { font-size: 9.5px; font-weight: bold; color: #0f2d3e; }
        .sig-space { height: 64px; }
        .sig-name { border-top: 1px solid #334155; padding-top: 4px; font-size: 9.5px; font-weight: bold; }
        .sig-sub { font-size: 8.5px; color: #64748b; margin-top: 1px; }
        .note { font-size: 8.5px; color: #475569; background: #f8fafc; border: 1px solid #e2e8f0; padding: 6px 8px; margin-top: 10px; }
        .footer { position: fixed; bottom: 16px; left: 30px; right: 30px; font-size: 8px; color: #64748b; border-top: 1px solid #e2e8f0; padding-top: 5px; text-align: center; }
    </style>
</head>
<body>
    @include('pdf.partials.letterhead', ['company' => $company])

    <div class="doc-title">
        <h1>FORMULIR PERINTAH &amp; PENGAJUAN LEMBUR</h1>
        <p>Nomor: {{ $docNumber }}</p>
    </div>

    <div class="section-title">A. Data Karyawan</div>
    <table class="form-grid">
        <tr>
            <td class="lbl">Nama Lengkap</td>
            <td class="val">{{ $employee?->full_name ?? '' }}</td>
            <td class="lbl">No. Induk Karyawan</td>
            <td class="val">{{ $employee?->employee_number ?? '' }}</td>
        </tr>
        <tr>
            <td class="lbl">Jabatan</td>
            <td class="val">{{ $employee?->position?->name ?? '' }}</td>
            <td class="lbl">Departemen</td>
            <td class="val">{{ $employee?->department?->name ?? '' }}</td>
        </tr>
        <tr>
            <td class="lbl">Wilayah / Lokasi Kerja</td>
            <td class="val">{{ $employee?->activePlacement?->region?->name ?? '' }}</td>
            <td class="lbl">Site / Penempatan</td>
            <td class="val">{{ $employee?->activePlacement?->site?->name ?? ($employee ? 'Kantor' : '') }}</td>
        </tr>
        <tr>
            <td class="lbl">Atasan Langsung</td>
            <td colspan="3">{{ $employee?->directSupervisor?->full_name ?? '' }}</td>
        </tr>
    </table>

    <div class="section-title">B. Rincian Lembur</div>
    @php
        $categoryLabels = [
            'hari_kerja' => 'Hari Kerja',
            'akhir_pekan' => 'Akhir Pekan / Hari Istirahat',
            'libur_nasional' => 'Hari Libur Nasional',
        ];
        $compType = $overtime?->compensation_type;
        $plannedHours = $overtime ? number_format($overtime->planned_minutes / 60, 2, ',', '.') : null;
    @endphp
    <table class="form-grid">
        <tr>
            <td class="lbl">Tanggal Lembur</td>
            <td class="val">{{ $overtime?->work_date ? \Carbon\Carbon::parse($overtime->work_date)->locale('id')->translatedFormat('l, d F Y') : '' }}</td>
            <td class="lbl">Kategori Hari</td>
            <td class="val">{{ $overtime ? ($categoryLabels[$overtime->category] ?? str_replace('_', ' ', ucfirst($overtime->category))) : '' }}</td>
        </tr>
        <tr>
            <td class="lbl">Jam Rencana (WIB)</td>
            <td class="val">
                @if($overtime)
                    {{ $overtime->planned_start?->timezone('Asia/Jakarta')->format('H:i') }} – {{ $overtime->planned_end?->timezone('Asia/Jakarta')->format('H:i') }} WIB
                @else
                    _____ : _____ s/d _____ : _____
                @endif
            </td>
            <td class="lbl">Durasi Rencana</td>
            <td class="val">
                @if($overtime)
                    {{ $overtime->planned_minutes }} menit ({{ $plannedHours }} jam)
                @else
                    _______ menit / _____ jam
                @endif
            </td>
        </tr>
        <tr>
            <td class="lbl">Durasi Aktual (WIB)</td>
            <td class="val">
                @if($actualMinutes !== null)
                    {{ $actualMinutes }} menit
                @else
                    _____ : _____ s/d _____ : _____
                @endif
            </td>
            <td class="lbl">Durasi Disetujui</td>
            <td class="val">
                @if($overtime && $overtime->approved_minutes !== null)
                    <strong>{{ $overtime->approved_minutes }} menit</strong>
                @else
                    _______ menit
                @endif
            </td>
        </tr>
        <tr>
            <td class="lbl">Jenis Kompensasi</td>
            <td colspan="3">
                <span class="check">@if($compType === 'uang')✓@endif</span> Uang Lembur (dihitung sesuai PP 35/2021)
                &nbsp;&nbsp;&nbsp;&nbsp;&nbsp;
                <span class="check">@if($compType === 'ganti_libur')✓@endif</span> Ganti Libur (TOIL)
            </td>
        </tr>
        <tr>
            <td class="lbl">Status Pengajuan</td>
            <td colspan="3">
                {{ $overtime ? strtoupper(str_replace('_', ' ', $overtime->status)) : 'DRAFT / PENGAJUAN BARU' }}
            </td>
        </tr>
    </table>

    <div class="section-title">C. Uraian Pekerjaan / Alasan Lembur</div>
    <div class="box-area">
        @if($overtime)
            {{ $overtime->reason }}
        @else
            <div class="dotted-line"></div>
            <div class="dotted-line"></div>
            <div class="dotted-line"></div>
        @endif
    </div>

    <div class="section-title">D. Hasil / Realisasi Pekerjaan (Diisi Setelah Lembur)</div>
    <div class="box-area tall">
        <div class="dotted-line"></div>
        <div class="dotted-line"></div>
        <div class="dotted-line"></div>
    </div>

    <p style="margin: 12px 0 4px; text-align: right; font-size: 9.5px;">
        {{ $formLocation ?: ($company->city ?: 'Surabaya') }}, {{ $overtime?->work_date ? \Carbon\Carbon::parse($overtime->work_date)->locale('id')->translatedFormat('d F Y') : now('Asia/Jakarta')->translatedFormat('d F Y') }}
    </p>

    <table class="sig">
        <tr>
            <td>
                <div class="sig-role">Pemohon / Karyawan</div>
                <div class="sig-space"></div>
                <div class="sig-name">{{ $employee?->full_name ?? '( .............................. )' }}</div>
                <div class="sig-sub">{{ $employee?->employee_number ?? 'NIK / No. Karyawan' }}</div>
            </td>
            <td>
                <div class="sig-role">Mengetahui</div>
                <div class="sig-sub">Pengawas Terminal</div>
                <div class="sig-space" style="height:52px;"></div>
                <div class="sig-name">{{ ($terminalSupervisorName ?? $employee?->directSupervisor?->full_name) ?: '( .............................. )' }}</div>
                <div class="sig-sub">Tanggal: ____ / ____ / ______</div>
            </td>
            <td>
                <div class="sig-role">Menyetujui</div>
                <div class="sig-sub">HR / Manajemen</div>
                <div class="sig-space" style="height:52px;"></div>
                <div class="sig-name">{{ $company->signatory_name ?: '( .............................. )' }}</div>
                <div class="sig-sub">{{ $company->signatory_title ?: 'Human Resources' }}</div>
            </td>
        </tr>
    </table>

    <div class="note">
        <strong>Catatan:</strong> Setelah seluruh pihak menandatangani formulir ini, silakan scan/foto secara jelas (format PDF, JPG, PNG, atau WebP, maks. 5 MB) lalu unggah kembali melalui menu <strong>Lembur → Upload Form TTD</strong> pada aplikasi HRIS.
    </div>

    <div class="footer">
        @if($company->footer_note){{ $company->footer_note }} · @endif
        Dicetak otomatis dari HRIS {{ $company->name }} pada {{ now('Asia/Jakarta')->format('d/m/Y H:i') }} WIB
    </div>
</body>
</html>
