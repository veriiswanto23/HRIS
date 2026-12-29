<?php

namespace App\Http\Controllers;

use App\Enums\ContractType;
use App\Enums\EmployeeStatus;
use App\Enums\UserRole;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Position;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ImportController extends Controller
{
    public function index(Request $request): Response
    {
        abort_unless($request->user()->canAccessModule('imports'), 403);

        return Inertia::render('Import/Index', [
            'lastReport' => session('import_report'),
        ]);
    }

    public function downloadTemplate(Request $request): StreamedResponse
    {
        abort_unless($request->user()->canAccessModule('imports'), 403);

        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Karyawan');
        $sheet->fromArray([
            ['nomor_induk', 'nama_lengkap', 'email', 'no_hp', 'tanggal_bergabung', 'jenis_kontrak', 'kode_departemen', 'kode_jabatan'],
            ['EMP-IMP01', 'Contoh Karyawan Impor', 'imp01@contoh.internal', '081234567890', '2026-12-01', 'PKWT', 'OPS', 'TEK'],
        ], null, 'A1');

        return response()->streamDownload(function () use ($spreadsheet) {
            (new Xlsx($spreadsheet))->save('php://output');
        }, 'template-impor-karyawan.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    public function importEmployees(Request $request): RedirectResponse
    {
        abort_unless($request->user()->canAccessModule('imports'), 403);

        $request->validate([
            'file' => ['required', 'file', 'mimes:xlsx,xls,csv', 'max:5120'],
            'overwrite_existing' => ['boolean'],
        ]);

        $overwrite = $request->boolean('overwrite_existing');
        $spreadsheet = IOFactory::load($request->file('file')->getRealPath());
        $rows = $spreadsheet->getActiveSheet()->toArray(null, true, true, false);

        $departments = Department::pluck('id', 'code')->all();
        $positions = Position::pluck('id', 'code')->all();

        $imported = 0;
        $failed = [];

        foreach ($rows as $idx => $row) {
            if ($idx === 0) {
                continue; // skip header
            }
            $rowNum = $idx + 1;
            $num = strtoupper(trim((string) ($row[0] ?? '')));
            $name = trim((string) ($row[1] ?? ''));
            $email = trim((string) ($row[2] ?? '')) ?: null;
            $phone = trim((string) ($row[3] ?? '')) ?: null;
            $joinDate = trim((string) ($row[4] ?? ''));
            $contractType = strtoupper(trim((string) ($row[5] ?? 'PKWT')));
            $deptCode = strtoupper(trim((string) ($row[6] ?? '')));
            $posCode = strtoupper(trim((string) ($row[7] ?? '')));

            if ($num === '' && $name === '') {
                continue;
            }

            if ($num === '' || $name === '') {
                $failed[] = ['row' => $rowNum, 'identifier' => $num ?: '(kosong)', 'reason' => 'Nomor induk dan nama lengkap wajib diisi.'];
                continue;
            }
            if (! strtotime($joinDate)) {
                $failed[] = ['row' => $rowNum, 'identifier' => $num, 'reason' => "Format tanggal bergabung tidak valid: '{$joinDate}'."];
                continue;
            }
            if (! in_array($contractType, ContractType::values(), true)) {
                $failed[] = ['row' => $rowNum, 'identifier' => $num, 'reason' => "Jenis kontrak harus PKWT atau PKWTT (diterima: '{$contractType}')."];
                continue;
            }
            if (! isset($departments[$deptCode])) {
                $failed[] = ['row' => $rowNum, 'identifier' => $num, 'reason' => "Kode departemen '{$deptCode}' tidak ditemukan."];
                continue;
            }
            if (! isset($positions[$posCode])) {
                $failed[] = ['row' => $rowNum, 'identifier' => $num, 'reason' => "Kode jabatan '{$posCode}' tidak ditemukan."];
                continue;
            }

            $existing = Employee::where('employee_number', $num)->first();
            if ($existing && ! $overwrite) {
                $failed[] = ['row' => $rowNum, 'identifier' => $num, 'reason' => 'Nomor induk sudah ada (tidak ditimpa tanpa konfirmasi).'];
                continue;
            }

            $payload = [
                'employee_number' => $num,
                'full_name' => $name,
                'email' => $email,
                'phone' => $phone,
                'join_date' => date('Y-m-d', strtotime($joinDate)),
                'status' => EmployeeStatus::AKTIF,
                'contract_type' => $contractType,
                'contract_start_date' => date('Y-m-d', strtotime($joinDate)),
                'department_id' => $departments[$deptCode],
                'position_id' => $positions[$posCode],
            ];

            if ($existing) {
                $existing->update($payload);
            } else {
                Employee::create($payload);
            }
            $imported++;
        }

        AuditLogger::log('employees_imported', 'Import', null, ['imported' => $imported, 'failed_count' => count($failed)], "Impor Excel karyawan: {$imported} berhasil, ".count($failed).' gagal');

        return back()
            ->with('import_report', ['imported' => $imported, 'failed' => $failed])
            ->with($imported > 0 ? 'success' : 'warning', "Impor selesai: {$imported} baris berhasil, ".count($failed).' baris ditolak.');
    }
}
