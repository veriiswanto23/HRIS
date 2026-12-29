<?php

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Models\PayrollItem;
use App\Models\PayrollPeriod;
use App\Services\AuditLogger;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PayslipController extends Controller
{
    /**
     * Daftar slip gaji milik karyawan yang sedang login (HANYA periode TERKUNCI!).
     */
    public function index(Request $request): Response
    {
        $user = $request->user();
        $items = $user->employee_id
            ? PayrollItem::with(['period', 'site:id,name', 'region:id,name'])
                ->where('employee_id', $user->employee_id)
                ->whereHas('period', fn ($q) => $q->where('status', 'terkunci'))
                ->orderByDesc('id')
                ->get()
                ->map(fn (PayrollItem $item) => [
                    'id' => $item->id,
                    'period_month' => $item->period?->period_month,
                    'pay_date' => $item->period?->pay_date?->format('Y-m-d'),
                    'site_name' => $item->site?->name ?? 'Kantor Pusat',
                    'gross_income_idr' => $item->gross_income_idr,
                    'total_deduction_idr' => $item->total_deduction_idr,
                    'pph21_idr' => $item->pph21_idr,
                    'net_pay_idr' => $item->net_pay_idr,
                    'pdf_url' => route('payslips.pdf', $item->id),
                ])
            : collect();

        return Inertia::render('Payslips/Index', [
            'payslips' => $items,
        ]);
    }

    /**
     * Unduh Slip Gaji Digital PDF — hanya lahir dari periode TERKUNCI
     * dan tidak boleh diakses karyawan lain termasuk lewat ubah URL/ID!
     */
    public function downloadPdf(Request $request, PayrollItem $payrollItem): HttpResponse
    {
        $user = $request->user();
        $period = $payrollItem->period;

        abort_unless($period && $period->status === 'terkunci', 403, 'Slip gaji hanya tersedia untuk periode payroll yang sudah dikunci.');

        $isOwner = $user->employee_id !== null && (int) $user->employee_id === (int) $payrollItem->employee_id;
        $isPayrollRole = $user->hasRole(UserRole::SUPER_ADMIN, UserRole::HR, UserRole::FINANCE);

        abort_unless($isOwner || $isPayrollRole, 403, 'Anda tidak berhak mengakses slip gaji karyawan lain.');

        $payrollItem->load(['employee.position', 'office', 'region', 'site']);

        $pdf = Pdf::loadView('pdf.payslip', [
            'period' => $period,
            'item' => $payrollItem,
            'company' => \App\Models\CompanySetting::current(),
        ])->setPaper('a4');

        AuditLogger::log('payslip_downloaded', $payrollItem, null, ['period_month' => $period->period_month], "Mengunduh slip gaji PDF {$payrollItem->employee->employee_number} ({$period->period_month})", actor: $user);

        return $pdf->download("slip-gaji-{$period->period_month}-{$payrollItem->employee->employee_number}.pdf");
    }

    /**
     * Ekspor File Transfer Bank CSV Universal / BCA KlikBisnis Payroll.
     * Hanya lahir dari payroll TERKUNCI; total nominal sama persis dengan total gaji bersih.
     */
    public function exportBankFile(Request $request, PayrollPeriod $period): StreamedResponse
    {
        $user = $request->user();
        abort_unless($user->hasRole(UserRole::SUPER_ADMIN, UserRole::FINANCE), 403, 'Hanya Finance / Super Admin yang berhak mengunduh file transfer bank.');
        abort_unless($period->status === 'terkunci', 403, 'File transfer bank hanya dapat diunduh dari periode payroll yang sudah dikunci.');

        $items = PayrollItem::with('employee')
            ->where('payroll_period_id', $period->id)
            ->where('net_pay_idr', '>', 0)
            ->orderBy('employee_id')
            ->get();

        $totalTransfer = $items->sum('net_pay_idr');
        $recipientCount = $items->count();

        AuditLogger::log('bank_file_exported', $period, null, [
            'period_month' => $period->period_month,
            'recipient_count' => $recipientCount,
            'total_transfer_idr' => $totalTransfer,
        ], "Mengunduh file transfer bank periode {$period->period_month} ({$recipientCount} penerima, Rp {$totalTransfer})", actor: $user);

        $filename = "transfer-bank-bca-{$period->period_month}.csv";

        return response()->streamDownload(function () use ($period, $items, $totalTransfer, $recipientCount) {
            $out = fopen('php://output', 'w');
            // Header ringkasan checksum BCA KlikBisnis / Universal CSV
            fputcsv($out, ['RECORD_TYPE', 'TANGGAL_BAYAR', 'JUMLAH_PENERIMA', 'TOTAL_NOMINAL_IDR', 'PERIODE']);
            fputcsv($out, ['HEADER', $period->pay_date->format('Y-m-d'), $recipientCount, $totalTransfer, $period->period_month]);
            fputcsv($out, ['NO_URUT', 'NOMOR_INDUK', 'NAMA_PENERIMA', 'BANK', 'NO_REKENING', 'NOMINAL_IDR', 'BERITA_TRANSFER']);

            $no = 1;
            foreach ($items as $item) {
                fputcsv($out, [
                    $no++,
                    $item->employee->employee_number,
                    $item->employee->bank_account_name ?: $item->employee->full_name,
                    $item->employee->bank_name ?: 'BCA',
                    $item->employee->bank_account_number ?: '',
                    $item->net_pay_idr,
                    "GAJI {$period->period_month} {$item->employee->employee_number}",
                ]);
            }
            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }
}
