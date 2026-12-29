<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>{{ $title }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 9.5px; color: #0f172a; margin: 0; padding: 16px 20px; }
        h1 { font-size: 13px; color: #0f2d3e; margin: 0 0 3px; }
        p.sub { font-size: 8.8px; color: #64748b; margin: 0 0 11px; }
        table.data { width: 100%; border-collapse: collapse; }
        table.data th { background: #0f2d3e; color: #fff; padding: 5px 6px; text-align: left; font-size: 8.5px; }
        table.data td { border: 1px solid #cbd5e1; padding: 4px 6px; }
        .footer { margin-top: 14px; font-size: 8px; color: #64748b; border-top: 1px solid #e2e8f0; padding-top: 6px; }
    </style>
</head>
<body>
    @php
        $company = $company ?? \App\Models\CompanySetting::current();
    @endphp
    @include('pdf.partials.letterhead', ['company' => $company])

    <h1>{{ $title }}</h1>
    <p class="sub">{{ $subtitle }} · Dicetak: {{ now('Asia/Jakarta')->format('d/m/Y H:i') }} WIB</p>
    <table class="data">
        <thead>
            <tr>
                @foreach($headers as $h)
                    <th>{{ $h }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @foreach($rows as $row)
                <tr>
                    @foreach($row as $cell)
                        <td>{{ $cell }}</td>
                    @endforeach
                </tr>
            @endforeach
        </tbody>
    </table>
    @if($company->footer_note)
        <div class="footer">{{ $company->footer_note }}</div>
    @endif
</body>
</html>
