<?php

namespace Database\Seeders;

use App\Enums\EmployeeStatus;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\LeaveBalance;
use App\Models\LeaveBalanceLog;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\OvertimeRequest;
use App\Models\User;
use App\Services\LeaveService;
use Carbon\Carbon;
use Illuminate\Database\Seeder;

/**
 * SEED DATA DEVELOPMENT TAHAP 3 — HANYA CONTOH!
 * Menggunakan aturan bisnis terkonfirmasi A1–A6.
 */
class Stage3Seeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction()) {
            return;
        }

        $admin = User::where('email', 'admin@contoh.internal')->first();
        $leaveService = app(LeaveService::class);
        $year = (int) now('Asia/Jakarta')->year;

        // 1. Master Hari Libur Nasional & Cuti Bersama bertanggal (contoh)
        $holidays = [
            ['date' => "{$year}-01-01", 'name' => '[CONTOH] Tahun Baru Masehi', 'type' => 'libur_nasional', 'deducts_annual_leave' => false],
            ['date' => "{$year}-08-17", 'name' => '[CONTOH] Hari Kemerdekaan RI', 'type' => 'libur_nasional', 'deducts_annual_leave' => false],
            ['date' => "{$year}-12-25", 'name' => '[CONTOH] Hari Raya Natal', 'type' => 'libur_nasional', 'deducts_annual_leave' => false],
            ['date' => "{$year}-12-26", 'name' => '[CONTOH] Cuti Bersama Natal', 'type' => 'cuti_bersama', 'deducts_annual_leave' => false],
            ['date' => ($year + 1).'-01-01', 'name' => '[CONTOH] Tahun Baru Masehi '.($year + 1), 'type' => 'libur_nasional', 'deducts_annual_leave' => false],
        ];
        foreach ($holidays as $h) {
            Holiday::firstOrCreate(['date' => $h['date']], $h);
        }

        // 2. Master Jenis Ketidakhadiran sesuai keputusan A1–A4
        $cutiTahunan = LeaveType::firstOrCreate(
            ['code' => 'CUTI-TAHUNAN'],
            [
                'name' => 'Cuti Tahunan',
                'attendance_status' => 'cuti',
                'annual_quota' => 12,
                'min_tenure_months' => 12, // A1: penuh setelah 12 bulan kerja (bukan prorata)
                'deducts_balance' => true,
                'allow_negative_balance' => false,
                'requires_attachment' => false,
                'attachment_required_after_days' => 0,
                'min_notice_days' => 3, // A4: min H-3
                'allow_retroactive' => false,
                'max_retroactive_days' => 0,
                'max_carry_over_days' => null, // A2: carry-over tanpa batas hari
                'carry_over_expiry_month' => 6, // A2: hangus akhir Juni
                'requires_hr_approval' => true, // A5: 2 lapis Supervisor -> HR
                'is_paid' => true,
                'is_active' => true,
            ]
        );

        $sakit = LeaveType::firstOrCreate(
            ['code' => 'SAKIT'],
            [
                'name' => 'Sakit',
                'attendance_status' => 'sakit',
                'annual_quota' => 0,
                'min_tenure_months' => 0,
                'deducts_balance' => false,
                'allow_negative_balance' => false,
                'requires_attachment' => true,
                'attachment_required_after_days' => 1, // A3: wajib surat dokter mulai hari ke-2
                'min_notice_days' => 0,
                'allow_retroactive' => true, // A4: boleh retroaktif maks H+3
                'max_retroactive_days' => 3,
                'max_carry_over_days' => null,
                'carry_over_expiry_month' => null,
                'requires_hr_approval' => true,
                'is_paid' => true,
                'is_active' => true,
            ]
        );

        LeaveType::firstOrCreate(
            ['code' => 'IZIN-KHUSUS'],
            [
                'name' => 'Izin Khusus / Darurat',
                'attendance_status' => 'izin',
                'annual_quota' => 0,
                'min_tenure_months' => 0,
                'deducts_balance' => false,
                'allow_negative_balance' => false,
                'requires_attachment' => false,
                'attachment_required_after_days' => 0,
                'min_notice_days' => 0,
                'allow_retroactive' => true, // A4: boleh retroaktif maks H+3
                'max_retroactive_days' => 3,
                'max_carry_over_days' => null,
                'carry_over_expiry_month' => null,
                'requires_hr_approval' => true,
                'is_paid' => true,
                'is_active' => true,
            ]
        );

        // 3. Alokasi saldo cuti tahunan untuk seluruh karyawan aktif
        $employees = Employee::where('status', EmployeeStatus::AKTIF->value)->get();
        foreach ($employees as $emp) {
            $leaveService->ensureBalance($emp, $cutiTahunan, $year, $admin);
        }

        // Beri contoh carry-over untuk Andi (EMP-0005) agar terlihat hangus 30 Juni
        $empAndi = Employee::where('employee_number', 'EMP-0005')->first();
        if ($empAndi) {
            $bal = LeaveBalance::where('employee_id', $empAndi->id)
                ->where('leave_type_id', $cutiTahunan->id)
                ->where('year', $year)
                ->first();
            if ($bal && (float) $bal->carry_over_days === 0.0) {
                $bal->update([
                    'carry_over_days' => 3,
                    'carried_expires_at' => Carbon::create($year, 6, 30, 0, 0, 0, 'Asia/Jakarta')->toDateString(),
                ]);
                LeaveBalanceLog::create([
                    'leave_balance_id' => $bal->id,
                    'change_type' => 'carry_over',
                    'amount' => 3,
                    'balance_after' => $bal->fresh()->availableDays(),
                    'notes' => '[CONTOH] Carry-over sisa cuti tahun lalu (hangus 30 Juni)',
                    'created_by' => $admin?->id,
                    'created_at' => now(),
                ]);
            }

            // 1 contoh pengajuan cuti menunggu approval Supervisor
            if (! LeaveRequest::where('employee_id', $empAndi->id)->exists()) {
                $start = now('Asia/Jakarta')->addDays(7)->startOfDay();
                LeaveRequest::create([
                    'employee_id' => $empAndi->id,
                    'leave_type_id' => $cutiTahunan->id,
                    'start_date' => $start->toDateString(),
                    'end_date' => $start->copy()->addDay()->toDateString(),
                    'total_days' => 2,
                    'reason' => '[CONTOH] Keperluan keluarga di luar kota.',
                    'status' => 'diajukan',
                    'current_step' => 'supervisor',
                    'submitted_at' => now(),
                ]);
            }

            // 1 contoh pengajuan lembur mendatang (sebelum kejadian sesuai A6)
            if (! OvertimeRequest::where('employee_id', $empAndi->id)->exists()) {
                $otDate = now('Asia/Jakarta')->addDays(2)->toDateString();
                $pStart = Carbon::parse($otDate.' 17:00:00', 'Asia/Jakarta');
                $pEnd = Carbon::parse($otDate.' 19:00:00', 'Asia/Jakarta');
                OvertimeRequest::create([
                    'employee_id' => $empAndi->id,
                    'work_date' => $otDate,
                    'period_month' => substr($otDate, 0, 7),
                    'category' => 'hari_kerja',
                    'planned_start' => $pStart,
                    'planned_end' => $pEnd,
                    'planned_minutes' => 120,
                    'compensation_type' => 'uang',
                    'reason' => '[CONTOH] Bongkar muat pengiriman tambahan di dermaga.',
                    'status' => 'diajukan',
                    'current_step' => 'supervisor',
                    'submitted_at' => now(),
                ]);
            }
        }

        // 1 contoh izin sakit yang sudah disetujui untuk Rina (uji privasi kalender tim!)
        $empRina = Employee::where('employee_number', 'EMP-0007')->first();
        if ($empRina && ! LeaveRequest::where('employee_id', $empRina->id)->exists()) {
            $d = now('Asia/Jakarta')->addDay()->toDateString();
            LeaveRequest::create([
                'employee_id' => $empRina->id,
                'leave_type_id' => $sakit->id,
                'start_date' => $d,
                'end_date' => $d,
                'total_days' => 1,
                'reason' => '[RAHASIA MEDIS CONTOH] Demam tinggi dan istirahat dokter.',
                'status' => 'disetujui',
                'current_step' => 'selesai',
                'submitted_at' => now()->subDay(),
                'finalized_at' => now(),
            ]);
        }
    }
}
