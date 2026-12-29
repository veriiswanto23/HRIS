<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Slip Gaji {{ $period->period_month }} — {{ $item->employee->employee_number }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #0f172a; margin: 0; padding: 18px 22px; }
        .title-band { background: #0f2d3e; color: #fff; padding: 9px 14px; border-radius: 5px; margin-bottom: 12px; }
        .title-band h1 { margin: 0; font-size: 13px; letter-spacing: 0.4px; }
        .title-band p { margin: 2px 0 0; font-size: 9.2px; color: #cbd5e1; }
        .meta { width: 100%; border-collapse: collapse; margin-bottom: 11px; }
        .meta td { padding: 2.5px 5px; vertical-align: top; }
        .label { color: #64748b; width: 112px; }
        .grid { width: 100%; border-collapse: collapse; margin-bottom: 10px; }
        .grid th { background: #f1f5f9; border: 1px solid #cbd5e1; padding: 5.5px 8px; text-align: left; font-size: 9.2px; text-transform: uppercase; }
        .grid td { border: 1px solid #e2e8f0; padding: 4.5px 8px; }
        .right { text-align: right; }
        .total-row td { font-weight: bold; background: #f8fafc; }
        .net-box { background: #f0fdfa; border: 1.5px solid #0d9488; padding: 9px 13px; border-radius: 5px; margin-top: 8px; }
        .net-box table { width: 100%; }
        .net-amt { font-size: 14px; font-weight: bold; color: #0f2d3e; text-align: right; }
        .sig-table { width: 100%; margin-top: 24px; border-collapse: collapse; font-size: 9.5px; }
        .sig-table td { width: 50%; vertical-align: top; text-align: center; }
        .footer { margin-top: 16px; font-size: 8.5px; color: #64748b; border-top: 1px solid #e2e8f0; padding-top: 7px; }
    </style>
</head>
<body>
    @php
        $company = $company ?? \App\Models\CompanySetting::current();
    @endphp

    @include('pdf.partials.letterhead', ['company' => $company])

    <div class="title-band">
        <h1>SLIP GAJI DIGITAL (CONFIDENTIAL)</h1>
        <p>Periode {{ $period->period_month }} · Tanggal Bayar: {{ $period->pay_date->format('d/m/Y') }}</p>
    </div>

    <table class="meta">
        <tr>
            <td class="label">Nomor Induk</td><td>: <strong>{{ $item->employee->employee_number }}</strong></td>
            <td class="label">Kantor / Wilayah</td><td>: {{ $item->office?->name ?? '—' }} / {{ $item->region?->name ?? '—' }}</td>
        </tr>
        <tr>
            <td class="label">Nama Karyawan</td><td>: <strong>{{ $item->employee->full_name }}</strong></td>
            <td class="label">Site / Lokasi</td><td>: {{ $item->site?->name ?? 'Kantor Pusat' }}</td>
        </tr>
        <tr>
            <td class="label">Jabatan</td><td>: {{ $item->employee->position?->name ?? '—' }}</td>
            <td class="label">Status PTKP / TER</td><td>: {{ $item->ptkp_status }} (Kat. {{ $item->ter_category }} · {{ $item->ter_rate_percent }}%)</td>
        </tr>
        <tr>
            <td class="label">Hari Kerja / Alpha</td><td>: {{ $item->worked_days }} hadir / {{ $item->alpha_days }} alpha</td>
            <td class="label">Lembur Sah</td><td>: {{ round(($item->overtime_weekday_minutes + $item->overtime_weekend_minutes + $item->overtime_holiday_minutes) / 60, 2) }} jam</td>
        </tr>
    </table>

    <table class="grid">
        <thead>
            <tr>
                <th style="width:35%">Pendapatan</th>
                <th style="width:15%; text-align:right">Jumlah (Rp)</th>
                <th style="width:35%">Potongan</th>
                <th style="width:15%; text-align:right">Jumlah (Rp)</th>
            </tr>
        </thead>
        <tbody>
            @php
                $inc = $item->component_breakdown['pendapatan'] ?? [];
                $ded = $item->component_breakdown['potongan'] ?? [];
                $incRows = [
                    ['Gaji Pokok (Prorata)', $inc['gaji_pokok_prorata'] ?? $item->prorated_base_idr],
                    ['Tunjangan Tetap', $inc['tunjangan_tetap'] ?? $item->fixed_allowance_idr],
                    ['Tunjangan Daerah / Site', $inc['tunjangan_daerah'] ?? $item->regional_allowance_idr],
                    ['Uang Makan', $inc['uang_makan'] ?? 0],
                    ['Uang Transport', $inc['uang_transport'] ?? 0],
                    ['Lembur (PP 35/2021)', $item->overtime_idr],
                    ['THR / Bonus', ($inc['thr'] ?? 0) + ($inc['bonus_insentif'] ?? 0)],
                    ['Penyesuaian Periode Lalu', $inc['penyesuaian'] ?? $item->adjustment_idr],
                ];
                $dedRows = [
                    ['BPJS Kesehatan (Karyawan)', $ded['bpjs_kesehatan_karyawan'] ?? $item->bpjs_kes_emp_idr],
                    ['BPJS JHT (Karyawan)', $ded['bpjs_jht_karyawan'] ?? $item->bpjs_jht_emp_idr],
                    ['BPJS JP (Karyawan)', $ded['bpjs_jp_karyawan'] ?? $item->bpjs_jp_emp_idr],
                    ['PPh 21 ' . ($item->is_last_tax_period ? '(Masa Akhir)' : '(TER)'), $item->pph21_idr],
                    ['Potongan Alpha', $ded['potongan_alpha'] ?? $item->attendance_deduction_idr],
                    ['Angsuran Kasbon', $item->loan_deduction_idr],
                    ['Potongan Lain', $item->other_deduction_idr],
                    ['', null],
                ];
            @endphp
            @for($i = 0; $i < count($incRows); $i++)
                <tr>
                    <td>{{ $incRows[$i][0] }}</td>
                    <td class="right">{{ number_format((int)$incRows[$i][1], 0, ',', '.') }}</td>
                    <td>{{ $dedRows[$i][0] }}</td>
                    <td class="right">{{ $dedRows[$i][1] !== null ? number_format((int)$dedRows[$i][1], 0, ',', '.') : '' }}</td>
                </tr>
            @endfor
            <tr class="total-row">
                <td>Total Penghasilan Bruto</td>
                <td class="right">{{ number_format($item->gross_income_idr, 0, ',', '.') }}</td>
                <td>Total Potongan</td>
                <td class="right">{{ number_format($item->total_deduction_idr, 0, ',', '.') }}</td>
            </tr>
        </tbody>
    </table>

    <div class="net-box">
        <table>
            <tr>
                <td><strong>GAJI BERSIH (TAKE-HOME PAY)</strong></td>
                <td class="net-amt">Rp {{ number_format($item->net_pay_idr, 0, ',', '.') }}</td>
            </tr>
        </table>
    </div>

    <table class="sig-table">
        <tr>
            <td>
                Penerima,<br><br><br><br>
                <strong>{{ $item->employee->full_name }}</strong><br>
                <span style="color:#64748b;">{{ $item->employee->employee_number }}</span>
            </td>
            <td>
                {{ $company->city ?: 'Jakarta' }}, {{ $period->pay_date->format('d/m/Y') }}<br><br><br><br>
                <strong>{{ $company->signatory_name ?: 'Bagian HR & Payroll' }}</strong><br>
                <span style="color:#64748b;">{{ $company->signatory_title ?: $company->name }}</span>
            </td>
        </tr>
    </table>

    <div class="footer">
        @if($company->footer_note)
            {{ $company->footer_note }}<br>
        @endif
        Diterbitkan otomatis dari payroll <strong>TERKUNCI</strong> pada {{ $period->locked_at?->timezone('Asia/Jakarta')->format('d/m/Y H:i') }} WIB.
        Iuran perusahaan (tidak memotong gaji): BPJS Kes Rp {{ number_format($item->bpjs_kes_comp_idr, 0, ',', '.') }},
        JHT Rp {{ number_format($item->bpjs_jht_comp_idr, 0, ',', '.') }},
        JP Rp {{ number_format($item->bpjs_jp_comp_idr, 0, ',', '.') }},
        JKK Rp {{ number_format($item->bpjs_jkk_comp_idr, 0, ',', '.') }},
        JKM Rp {{ number_format($item->bpjs_jkm_comp_idr, 0, ',', '.') }}.
    </div>
</body>
</html>
