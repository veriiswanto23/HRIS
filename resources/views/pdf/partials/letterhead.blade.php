@php
    $lhCompany = $company ?? \App\Models\CompanySetting::current();
    $lhLogo = $lhCompany->logoDataUri();
    $lhAddress = $lhCompany->fullAddress();
    $lhContact = $lhCompany->contactLine();
@endphp
<table style="width:100%; border-collapse:collapse; border-bottom:2.5px solid #0f2d3e; padding-bottom:8px; margin-bottom:14px;">
    <tr>
        @if($lhLogo)
            <td style="width:74px; vertical-align:middle; padding:0 12px 8px 0;">
                <img src="{{ $lhLogo }}" alt="Logo" style="max-width:66px; max-height:66px;">
            </td>
        @endif
        <td style="vertical-align:middle; padding:0 0 8px 0;">
            <div style="font-size:15px; font-weight:bold; color:#0f2d3e; letter-spacing:0.3px;">
                {{ strtoupper($lhCompany->name ?: 'HRIS INTERNAL') }}
            </div>
            @if($lhCompany->tagline)
                <div style="font-size:9px; color:#0d9488; margin-top:1px; font-weight:bold;">
                    {{ $lhCompany->tagline }}
                </div>
            @endif
            @if($lhAddress)
                <div style="font-size:8.5px; color:#334155; margin-top:3px;">
                    {{ $lhAddress }}
                </div>
            @endif
            @if($lhContact || $lhCompany->npwp)
                <div style="font-size:8.5px; color:#64748b; margin-top:1px;">
                    {{ $lhContact }}@if($lhContact && $lhCompany->npwp) · @endif @if($lhCompany->npwp)NPWP: {{ $lhCompany->npwp }}@endif
                </div>
            @endif
        </td>
    </tr>
</table>
