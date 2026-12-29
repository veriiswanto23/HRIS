<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Surat Keterangan Kerja — {{ $employee->employee_number }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #0f172a; line-height: 1.65; margin: 0; padding: 28px 34px; }
        .doc-title { text-align: center; margin: 18px 0 22px; }
        .doc-title h1 { font-size: 14px; margin: 0; text-decoration: underline; letter-spacing: 0.6px; color: #0f2d3e; }
        .doc-title p { margin: 4px 0 0; font-size: 10px; color: #475569; }
        table.info { width: 100%; border-collapse: collapse; margin: 12px 0 18px 18px; }
        table.info td { padding: 3px 4px; vertical-align: top; }
        table.info td.lbl { width: 165px; color: #334155; }
        .sig-wrap { width: 240px; margin-left: auto; margin-top: 38px; text-align: center; }
        .footer { position: fixed; bottom: 18px; left: 34px; right: 34px; font-size: 8.5px; color: #64748b; border-top: 1px solid #e2e8f0; padding-top: 6px; text-align: center; }
    </style>
</head>
<body>
    @include('pdf.partials.letterhead', ['company' => $company])

    <div class="doc-title">
        <h1>SURAT KETERANGAN KERJA</h1>
        <p>Nomor: {{ $letterNumber }}</p>
    </div>

    <p>Yang bertanda tangan di bawah ini, manajemen <strong>{{ $company->name }}</strong>, menerangkan dengan sebenarnya bahwa:</p>

    <table class="info">
        <tr><td class="lbl">Nama Lengkap</td><td>: <strong>{{ $employee->full_name }}</strong></td></tr>
        <tr><td class="lbl">Nomor Induk Karyawan</td><td>: {{ $employee->employee_number }}</td></tr>
        <tr><td class="lbl">Jabatan / Departemen</td><td>: {{ $employee->position?->name ?? '—' }} / {{ $employee->department?->name ?? '—' }}</td></tr>
        <tr><td class="lbl">Lokasi Penempatan</td><td>: {{ $employee->activePlacement?->site?->name ?? 'Kantor Pusat' }} ({{ $employee->activePlacement?->region?->name ?? '—' }})</td></tr>
        <tr><td class="lbl">Tanggal Bergabung</td><td>: {{ $employee->join_date?->format('d/m/Y') ?? '—' }}</td></tr>
        <tr><td class="lbl">Status Karyawan</td><td>: {{ strtoupper($employee->contract_type instanceof \BackedEnum ? $employee->contract_type->value : (string) $employee->contract_type) }} ({{ $employee->status instanceof \BackedEnum ? $employee->status->value : (string) $employee->status }})</td></tr>
    </table>

    <p>
        Adalah benar merupakan karyawan di <strong>{{ $company->name }}</strong> yang bekerja dengan penuh tanggung jawab sesuai dengan tugas dan penempatan yang berlaku.
    </p>
    <p>
        Demikian surat keterangan kerja ini dibuat dengan sebenar-benarnya untuk dapat dipergunakan sebagaimana mestinya.
    </p>

    <div class="sig-wrap">
        {{ $company->city ?: 'Jakarta' }}, {{ now('Asia/Jakarta')->translatedFormat('d F Y') }}<br>
        <strong>{{ $company->name }}</strong><br><br><br><br>
        <strong style="text-decoration:underline;">{{ $company->signatory_name ?: 'Manajemen HR' }}</strong><br>
        <span style="color:#475569; font-size:10px;">{{ $company->signatory_title ?: 'Human Resources' }}</span>
    </div>

    <div class="footer">
        @if($company->footer_note){{ $company->footer_note }} · @endif
        Dicetak otomatis dari HRIS {{ $company->name }} pada {{ now('Asia/Jakarta')->format('d/m/Y H:i') }} WIB
    </div>
</body>
</html>
