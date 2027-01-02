<?php

use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\AttendanceCorrectionController;
use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\PasswordController;
use App\Http\Controllers\CompanyBrandingController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DepartmentController;
use App\Http\Controllers\EmployeeController;
use App\Http\Controllers\EssController;
use App\Http\Controllers\HolidayController;
use App\Http\Controllers\ImportController;
use App\Http\Controllers\LeaveRequestController;
use App\Http\Controllers\LeaveTypeController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\OfficeController;
use App\Http\Controllers\OvertimeController;
use App\Http\Controllers\PayrollController;
use App\Http\Controllers\PayslipController;
use App\Http\Controllers\PositionController;
use App\Http\Controllers\RegionController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\RosterController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\ShiftController;
use App\Http\Controllers\ShiftSwapController;
use App\Http\Controllers\SiteController;
use App\Http\Controllers\TwoFactorController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

// Asset branding publik (logo & favicon untuk login, tab browser, sidebar & cetak)
Route::get('/brand/logo', [CompanyBrandingController::class, 'logo'])->name('brand.logo');
Route::get('/brand/favicon', [CompanyBrandingController::class, 'favicon'])->name('brand.favicon');

Route::get('/', function () {
    return auth()->check()
        ? redirect()->route('dashboard')
        : redirect()->route('login');
});

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('/login', [AuthenticatedSessionController::class, 'store'])->name('login.store');
});

Route::middleware(['auth', 'active'])->group(function () {
    Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');
    Route::get('/password/change', [PasswordController::class, 'edit'])->name('password.edit');
    Route::put('/password/change', [PasswordController::class, 'update'])->name('password.update');

    Route::middleware('password.changed')->group(function () {
        Route::get('/dashboard', DashboardController::class)->name('dashboard');
        Route::get('/profil-saya', [EmployeeController::class, 'myProfile'])->name('profile.show');

        // Notifikasi In-App
        Route::get('/notifikasi', [NotificationController::class, 'index'])->name('notifications.index');
        Route::post('/notifikasi/{notification}/baca', [NotificationController::class, 'markRead'])->name('notifications.read');
        Route::post('/notifikasi/baca-semua', [NotificationController::class, 'markAllRead'])->name('notifications.read-all');

        // Tahap 2 — Absensi, Shift, Roster, Tukar Shift & Koreksi
        Route::prefix('absensi')->group(function () {
            Route::get('/', [AttendanceController::class, 'selfService'])->name('attendance.clock');
            Route::post('/', [AttendanceController::class, 'store'])->name('attendance.store');
            Route::get('/selfie/{record}', [AttendanceController::class, 'selfie'])->name('attendance.selfie');

            Route::get('/jadwal', [RosterController::class, 'index'])->name('rosters.index');
            Route::post('/jadwal', [RosterController::class, 'store'])->name('rosters.store');
            Route::post('/jadwal/salin-minggu-lalu', [RosterController::class, 'copyPreviousWeek'])->name('rosters.copy');
            Route::post('/jadwal/isi-pola', [RosterController::class, 'fillSchedule'])->name('rosters.fill-regular');

            Route::get('/tukar-shift', [ShiftSwapController::class, 'index'])->name('shift-swaps.index');
            Route::post('/tukar-shift', [ShiftSwapController::class, 'store'])->name('shift-swaps.store');
            Route::post('/tukar-shift/{shiftSwap}/review', [ShiftSwapController::class, 'review'])->name('shift-swaps.review');

            Route::get('/koreksi', [AttendanceCorrectionController::class, 'index'])->name('corrections.index');
            Route::post('/koreksi', [AttendanceCorrectionController::class, 'store'])->name('corrections.store');
            Route::get('/koreksi/{correction}/lampiran', [AttendanceCorrectionController::class, 'attachment'])->name('corrections.attachment');
            Route::post('/koreksi/{correction}/review', [AttendanceCorrectionController::class, 'review'])->name('corrections.review');

            Route::middleware('role:super_admin,hr,finance,control_room,command_center')->group(function () {
                Route::get('/monitoring', [AttendanceController::class, 'monitoring'])->name('attendance.monitoring');
                Route::post('/{record}/review', [AttendanceController::class, 'review'])->name('attendance.review');
                Route::get('/rekap', [AttendanceController::class, 'recap'])->name('attendance.recap');
                Route::get('/rekap/export', [AttendanceController::class, 'exportExcel'])->name('attendance.recap.export');

                Route::get('/shift', [ShiftController::class, 'index'])->name('shifts.index');
                Route::post('/shift', [ShiftController::class, 'store'])->name('shifts.store');
                Route::put('/shift/{shift}', [ShiftController::class, 'update'])->name('shifts.update');
                Route::delete('/shift/{shift}', [ShiftController::class, 'destroy'])->name('shifts.destroy');
            });
        });

        // Tahap 3 — Cuti, Izin, Sakit, Kalender Tim, Hari Libur & Lembur
        Route::prefix('cuti')->group(function () {
            Route::get('/', [LeaveRequestController::class, 'index'])->name('leaves.index');
            Route::post('/', [LeaveRequestController::class, 'store'])->name('leaves.store');
            Route::post('/{leaveRequest}/ajukan', [LeaveRequestController::class, 'submitDraft'])->name('leaves.submit');
            Route::post('/{leaveRequest}/batal', [LeaveRequestController::class, 'requestCancellation'])->name('leaves.cancel');
            Route::post('/{leaveRequest}/decide', [LeaveRequestController::class, 'decide'])->name('leaves.decide');
            Route::get('/{leaveRequest}/lampiran', [LeaveRequestController::class, 'attachment'])->name('leaves.attachment');
            Route::get('/kalender-tim', [LeaveRequestController::class, 'teamCalendar'])->name('leaves.calendar');
            Route::get('/hari-libur', [HolidayController::class, 'index'])->name('holidays.index');

            Route::middleware('role:super_admin,hr,finance,control_room,command_center')->group(function () {
                Route::get('/jenis', [LeaveTypeController::class, 'index'])->name('leave-types.index');
                Route::post('/jenis', [LeaveTypeController::class, 'store'])->name('leave-types.store');
                Route::put('/jenis/{leaveType}', [LeaveTypeController::class, 'update'])->name('leave-types.update');

                Route::post('/hari-libur', [HolidayController::class, 'store'])->name('holidays.store');
                Route::put('/hari-libur/{holiday}', [HolidayController::class, 'update'])->name('holidays.update');
                Route::delete('/hari-libur/{holiday}', [HolidayController::class, 'destroy'])->name('holidays.destroy');
            });
        });

        Route::prefix('lembur')->group(function () {
            Route::get('/', [OvertimeController::class, 'index'])->name('overtimes.index');
            Route::get('/form-kosong', [OvertimeController::class, 'downloadBlankForm'])->name('overtimes.form.blank');
            Route::post('/', [OvertimeController::class, 'store'])->name('overtimes.store');
            Route::get('/{overtimeRequest}/form-pdf', [OvertimeController::class, 'downloadForm'])->name('overtimes.form.pdf');
            Route::post('/{overtimeRequest}/form-ttd', [OvertimeController::class, 'uploadSignedForm'])->name('overtimes.signed-form.upload');
            Route::get('/{overtimeRequest}/form-ttd', [OvertimeController::class, 'downloadSignedForm'])->name('overtimes.signed-form.download');
            Route::post('/{overtimeRequest}/decide', [OvertimeController::class, 'decide'])->name('overtimes.decide');
            Route::post('/kunci-periode', [OvertimeController::class, 'lockPeriod'])->name('overtimes.lock');
        });

        // Master Organisasi (baca untuk semua selain karyawan; ubah hanya super_admin/hr)
        Route::middleware('role:super_admin,hr,finance,control_room,command_center')->prefix('organisasi')->group(function () {
            Route::get('/kantor', [OfficeController::class, 'index'])->name('offices.index');
            Route::post('/kantor', [OfficeController::class, 'store'])->name('offices.store');
            Route::put('/kantor/{office}', [OfficeController::class, 'update'])->name('offices.update');
            Route::delete('/kantor/{office}', [OfficeController::class, 'destroy'])->name('offices.destroy');

            Route::get('/wilayah', [RegionController::class, 'index'])->name('regions.index');
            Route::post('/wilayah', [RegionController::class, 'store'])->name('regions.store');
            Route::put('/wilayah/{region}', [RegionController::class, 'update'])->name('regions.update');
            Route::delete('/wilayah/{region}', [RegionController::class, 'destroy'])->name('regions.destroy');

            Route::get('/site', [SiteController::class, 'index'])->name('sites.index');
            Route::post('/site', [SiteController::class, 'store'])->name('sites.store');
            Route::put('/site/{site}', [SiteController::class, 'update'])->name('sites.update');
            Route::delete('/site/{site}', [SiteController::class, 'destroy'])->name('sites.destroy');

            Route::get('/departemen', [DepartmentController::class, 'index'])->name('departments.index');
            Route::post('/departemen', [DepartmentController::class, 'store'])->name('departments.store');
            Route::put('/departemen/{department}', [DepartmentController::class, 'update'])->name('departments.update');
            Route::delete('/departemen/{department}', [DepartmentController::class, 'destroy'])->name('departments.destroy');

            Route::get('/jabatan', [PositionController::class, 'index'])->name('positions.index');
            Route::post('/jabatan', [PositionController::class, 'store'])->name('positions.store');
            Route::put('/jabatan/{position}', [PositionController::class, 'update'])->name('positions.update');
            Route::delete('/jabatan/{position}', [PositionController::class, 'destroy'])->name('positions.destroy');
        });

        // Data Karyawan, Kontrak, dan Penempatan/Mutasi
        Route::get('/karyawan', [EmployeeController::class, 'index'])->name('employees.index');
        Route::get('/karyawan/tambah', [EmployeeController::class, 'create'])->name('employees.create');
        Route::post('/karyawan', [EmployeeController::class, 'store'])->name('employees.store');
        Route::get('/karyawan/{employee}', [EmployeeController::class, 'show'])->name('employees.show');
        Route::get('/karyawan/{employee}/ubah', [EmployeeController::class, 'edit'])->name('employees.edit');
        Route::put('/karyawan/{employee}', [EmployeeController::class, 'update'])->name('employees.update');
        Route::delete('/karyawan/{employee}', [EmployeeController::class, 'destroy'])->name('employees.destroy');
        Route::post('/karyawan/{employee}/mutasi', [EmployeeController::class, 'mutate'])->name('employees.mutate');
        Route::post('/karyawan/{employee}/kontrak', [EmployeeController::class, 'storeContract'])->name('employees.contracts.store');

        // Manajemen Pengguna & Role (Super Admin)
        Route::middleware('role:super_admin')->prefix('pengguna')->group(function () {
            Route::get('/', [UserController::class, 'index'])->name('users.index');
            Route::post('/', [UserController::class, 'store'])->name('users.store');
            Route::put('/{user}', [UserController::class, 'update'])->name('users.update');
        });

        // Audit Log (dikontrol permission modul audit_logs)
        Route::middleware('module:audit_logs')->group(function () {
            Route::get('/audit-log', [AuditLogController::class, 'index'])->name('audit-logs.index');
        });

        // Tahap 4 — Payroll, Kasbon, Penyesuaian, Parameter & Transfer Bank
        Route::middleware('module:payroll')->prefix('payroll')->group(function () {
            Route::get('/', [PayrollController::class, 'index'])->name('payroll.index');
            Route::post('/', [PayrollController::class, 'storePeriod'])->name('payroll.store');
            Route::post('/kasbon', [PayrollController::class, 'storeLoan'])->name('payroll.loans.store');
            Route::post('/penyesuaian', [PayrollController::class, 'storeAdjustment'])->name('payroll.adjustments.store');
            Route::post('/parameter', [PayrollController::class, 'storeParameter'])->name('payroll.parameters.store');
            Route::get('/{period}', [PayrollController::class, 'show'])->name('payroll.show');
            Route::post('/{period}/hitung', [PayrollController::class, 'calculate'])->name('payroll.calculate');
            Route::post('/{period}/tinjau', [PayrollController::class, 'markReviewed'])->name('payroll.review');
            Route::post('/{period}/setujui', [PayrollController::class, 'approve'])->name('payroll.approve');
            Route::post('/{period}/kunci', [PayrollController::class, 'lock'])->name('payroll.lock');
            Route::get('/{period}/transfer-bank', [PayslipController::class, 'exportBankFile'])->name('payroll.bank-export');
        });
        Route::middleware('module:payroll')->post('/karyawan/{employee}/gaji', [PayrollController::class, 'storeSalary'])->name('employees.salary.store');

        // Tahap 4 — Slip Gaji Digital Karyawan (hanya periode terkunci, anti-IDOR)
        Route::middleware('module:payslips')->prefix('slip-gaji')->group(function () {
            Route::get('/', [PayslipController::class, 'index'])->name('payslips.index');
            Route::get('/{payrollItem}/pdf', [PayslipController::class, 'downloadPdf'])->name('payslips.pdf');
        });

        // Tahap 5 — Laporan & Analitik Eksekutif
        Route::middleware('module:reports')->prefix('laporan')->group(function () {
            Route::get('/', [ReportController::class, 'index'])->name('reports.index');
            Route::get('/headcount/{format}', [ReportController::class, 'exportHeadcount'])
                ->whereIn('format', ['xlsx', 'pdf'])
                ->name('reports.headcount.export');
        });

        // Tahap 5 — Employee Self-Service (ESS)
        Route::middleware('module:ess_profile')->group(function () {
            Route::get('/koreksi-profil', [EssController::class, 'profileRequests'])->name('ess.profile-requests');
            Route::post('/koreksi-profil', [EssController::class, 'storeProfileRequest'])->name('ess.profile-requests.store');
            Route::post('/koreksi-profil/{profileChangeRequest}/review', [EssController::class, 'reviewProfileRequest'])->name('ess.profile-requests.review');
        });

        Route::middleware('module:ess_announcements')->group(function () {
            Route::get('/pengumuman', [EssController::class, 'announcements'])->name('ess.announcements');
            Route::post('/pengumuman', [EssController::class, 'storeAnnouncement'])->name('ess.announcements.store');
            Route::post('/dokumen', [EssController::class, 'storeDocument'])->name('ess.documents.store');
            Route::get('/dokumen/{document}/unduh', [EssController::class, 'downloadDocument'])->name('ess.documents.download');
        });

        // Tahap 5 — Impor Excel Karyawan
        Route::middleware('module:imports')->prefix('impor')->group(function () {
            Route::get('/', [ImportController::class, 'index'])->name('imports.index');
            Route::get('/template', [ImportController::class, 'downloadTemplate'])->name('imports.template');
            Route::post('/karyawan', [ImportController::class, 'importEmployees'])->name('imports.employees');
        });

        // Pengaturan Terpadu — Gaji Karyawan, PTKP/BPJS, Tunjangan Wilayah, Gaji Massal, Role & Permission
        Route::middleware('module:settings')->prefix('pengaturan')->group(function () {
            Route::get('/', [SettingsController::class, 'index'])->name('settings.index');
            Route::post('/gaji-karyawan/{employee}', [SettingsController::class, 'storeEmployeeSalary'])->name('settings.salaries.store');
            Route::post('/pajak-bpjs/{employee}', [SettingsController::class, 'storeEmployeeTaxBpjs'])->name('settings.tax-bpjs.store');
            Route::post('/tunjangan-wilayah', [SettingsController::class, 'storeRegionalAllowance'])->name('settings.regional-allowances.store');
            Route::patch('/tunjangan-wilayah/{regionalAllowance}/toggle', [SettingsController::class, 'toggleRegionalAllowance'])->name('settings.regional-allowances.toggle');
            Route::post('/gaji-wilayah', [SettingsController::class, 'applyBulkSalaryByRegion'])->name('settings.bulk-salary.store');
        });
        Route::middleware('role:super_admin,hr')->post('/pengaturan/perusahaan', [CompanyBrandingController::class, 'update'])->name('settings.company.update');
        Route::get('/karyawan/{employee}/surat-keterangan', [CompanyBrandingController::class, 'employmentCertificatePdf'])->name('employees.certificate.pdf');
        Route::middleware('role:super_admin')->post('/pengaturan/permission-role', [SettingsController::class, 'updateRolePermissions'])->name('settings.permissions.role.update');

        // Tahap 5 — Keamanan Two-Factor Authentication (TOTP)
        Route::middleware('module:two_factor')->prefix('keamanan/2fa')->group(function () {
            Route::get('/', [TwoFactorController::class, 'show'])->name('2fa.show');
            Route::post('/aktifkan', [TwoFactorController::class, 'enable'])->name('2fa.enable');
            Route::post('/konfirmasi', [TwoFactorController::class, 'confirm'])->name('2fa.confirm');
            Route::post('/nonaktifkan', [TwoFactorController::class, 'disable'])->name('2fa.disable');
        });
    });
});
