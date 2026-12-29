<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Master Hari Libur Nasional & Cuti Bersama (data bertanggal, bukan hardcode)
        Schema::create('holidays', function (Blueprint $table) {
            $table->id();
            $table->date('date')->unique();
            $table->string('name', 150);
            $table->string('type', 30); // libur_nasional | cuti_bersama
            $table->boolean('deducts_annual_leave')->default(false);
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['date', 'type']);
        });
        DB::statement("ALTER TABLE holidays ADD CONSTRAINT holidays_type_check CHECK (type IN ('libur_nasional', 'cuti_bersama'))");

        // 2. Master Jenis Ketidakhadiran yang dapat dikonfigurasi HR
        Schema::create('leave_types', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('name', 120);
            $table->string('attendance_status', 20)->default('izin'); // cuti | izin | sakit
            $table->unsignedSmallInteger('annual_quota')->default(0);
            $table->unsignedSmallInteger('min_tenure_months')->default(0); // 12 untuk Cuti Tahunan (penuh setelah 12 bln, bukan prorata)
            $table->boolean('deducts_balance')->default(false);
            $table->boolean('allow_negative_balance')->default(false);
            $table->boolean('requires_attachment')->default(false);
            $table->unsignedSmallInteger('attachment_required_after_days')->default(0); // 1 = wajib mulai hari ke-2 (> 1 hari)
            $table->unsignedSmallInteger('min_notice_days')->default(0); // 3 = min H-3
            $table->boolean('allow_retroactive')->default(false);
            $table->unsignedSmallInteger('max_retroactive_days')->default(0); // 3 = maks H+3
            $table->unsignedSmallInteger('max_carry_over_days')->nullable(); // NULL = tanpa batas (keputusan A2)
            $table->unsignedTinyInteger('carry_over_expiry_month')->nullable(); // 6 = akhir Juni (keputusan A2)
            $table->boolean('requires_hr_approval')->default(true);
            $table->boolean('is_paid')->default(true);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });
        DB::statement("ALTER TABLE leave_types ADD CONSTRAINT leave_types_attendance_status_check CHECK (attendance_status IN ('cuti', 'izin', 'sakit'))");
        DB::statement('ALTER TABLE leave_types ADD CONSTRAINT leave_types_expiry_month_check CHECK (carry_over_expiry_month IS NULL OR carry_over_expiry_month BETWEEN 1 AND 12)');

        // 3. Saldo Cuti per Karyawan per Tahun
        Schema::create('leave_balances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->restrictOnDelete();
            $table->foreignId('leave_type_id')->constrained('leave_types')->restrictOnDelete();
            $table->unsignedSmallInteger('year');
            $table->decimal('entitlement_days', 5, 2)->default(0);
            $table->decimal('carry_over_days', 5, 2)->default(0);
            $table->date('carried_expires_at')->nullable();
            $table->decimal('used_days', 5, 2)->default(0);
            $table->decimal('pending_days', 5, 2)->default(0);
            $table->decimal('forfeited_days', 5, 2)->default(0);
            $table->timestamps();

            $table->unique(['employee_id', 'leave_type_id', 'year']);
            $table->index(['year', 'carried_expires_at']);
        });

        // 4. Riwayat Perubahan Saldo Cuti (append-only, teraudit)
        Schema::create('leave_balance_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('leave_balance_id')->constrained('leave_balances')->restrictOnDelete();
            $table->string('change_type', 30); // alokasi | carry_over | pemakaian | pembatalan | penyesuaian_hr | hangus
            $table->decimal('amount', 5, 2); // positif = tambah, negatif = kurang
            $table->decimal('balance_after', 5, 2);
            $table->string('reference_type', 80)->nullable();
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('created_at')->useCurrent();

            $table->index(['leave_balance_id', 'created_at']);
        });
        DB::statement("ALTER TABLE leave_balance_logs ADD CONSTRAINT leave_balance_logs_type_check CHECK (change_type IN ('alokasi', 'carry_over', 'pemakaian', 'pembatalan', 'penyesuaian_hr', 'hangus'))");

        // 5. Pengajuan Cuti / Izin / Sakit (approval berjenjang + alur pembatalan)
        Schema::create('leave_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->restrictOnDelete();
            $table->foreignId('leave_type_id')->constrained('leave_types')->restrictOnDelete();
            $table->date('start_date');
            $table->date('end_date');
            $table->decimal('total_days', 5, 2);
            $table->text('reason');
            $table->string('attachment_path', 255)->nullable();
            $table->string('attachment_mime', 80)->nullable();
            $table->string('status', 30)->default('draft');
            $table->string('current_step', 30)->default('karyawan'); // karyawan | supervisor | hr | selesai
            $table->text('cancellation_reason')->nullable();
            $table->timestampTz('cancellation_requested_at')->nullable();
            $table->timestampTz('submitted_at')->nullable();
            $table->timestampTz('finalized_at')->nullable();
            $table->timestamps();

            $table->index(['employee_id', 'start_date', 'end_date']);
            $table->index(['status', 'current_step']);
        });
        DB::statement('ALTER TABLE leave_requests ADD CONSTRAINT leave_requests_dates_check CHECK (end_date >= start_date)');
        DB::statement("ALTER TABLE leave_requests ADD CONSTRAINT leave_requests_status_check CHECK (status IN ('draft', 'diajukan', 'menunggu_hr', 'disetujui', 'ditolak', 'menunggu_pembatalan', 'dibatalkan'))");
        DB::statement("ALTER TABLE leave_requests ADD CONSTRAINT leave_requests_step_check CHECK (current_step IN ('karyawan', 'supervisor', 'hr', 'selesai'))");

        // 6. Pengunci Periode Lembur (setelah ditutup, jam lembur sah terkunci untuk Payroll Tahap 4)
        Schema::create('overtime_period_locks', function (Blueprint $table) {
            $table->id();
            $table->string('period_month', 7)->unique(); // YYYY-MM
            $table->foreignId('locked_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('locked_at')->useCurrent();
            $table->text('notes')->nullable();
        });

        // 7. Pengajuan Lembur (wajib sebelum lembur, maks 4 jam/hari & 18 jam/minggu, pilihan uang / ganti_libur)
        Schema::create('overtime_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->restrictOnDelete();
            $table->date('work_date');
            $table->string('period_month', 7); // YYYY-MM
            $table->string('category', 30); // hari_kerja | hari_libur_mingguan | hari_libur_nasional
            $table->timestampTz('planned_start');
            $table->timestampTz('planned_end');
            $table->unsignedInteger('planned_minutes');
            $table->unsignedInteger('actual_minutes')->nullable();
            $table->unsignedInteger('approved_minutes')->nullable();
            $table->string('compensation_type', 20)->default('uang'); // uang | ganti_libur
            $table->text('reason');
            $table->string('status', 30)->default('draft');
            $table->string('current_step', 30)->default('karyawan'); // karyawan | supervisor | hr | selesai
            $table->boolean('is_locked')->default(false);
            $table->timestampTz('submitted_at')->nullable();
            $table->timestampTz('finalized_at')->nullable();
            $table->timestamps();

            $table->index(['employee_id', 'work_date']);
            $table->index(['period_month', 'status', 'category']);
        });
        DB::statement('ALTER TABLE overtime_requests ADD CONSTRAINT overtime_requests_times_check CHECK (planned_end > planned_start)');
        DB::statement("ALTER TABLE overtime_requests ADD CONSTRAINT overtime_requests_category_check CHECK (category IN ('hari_kerja', 'hari_libur_mingguan', 'hari_libur_nasional'))");
        DB::statement("ALTER TABLE overtime_requests ADD CONSTRAINT overtime_requests_comp_check CHECK (compensation_type IN ('uang', 'ganti_libur'))");
        DB::statement("ALTER TABLE overtime_requests ADD CONSTRAINT overtime_requests_status_check CHECK (status IN ('draft', 'diajukan', 'menunggu_hr', 'disetujui', 'ditolak', 'dibatalkan'))");
        DB::statement("ALTER TABLE overtime_requests ADD CONSTRAINT overtime_requests_step_check CHECK (current_step IN ('karyawan', 'supervisor', 'hr', 'selesai'))");

        // 8. Jejak Approval Berjenjang (append-only)
        Schema::create('approval_logs', function (Blueprint $table) {
            $table->id();
            $table->string('approvable_type', 40); // LeaveRequest | OvertimeRequest
            $table->unsignedBigInteger('approvable_id');
            $table->string('step', 40); // pengajuan | supervisor | hr | pembatalan_pengajuan | pembatalan_supervisor | pembatalan_hr
            $table->string('decision', 30); // diajukan | disetujui | ditolak | dibatalkan
            $table->foreignId('approver_id')->constrained('users')->restrictOnDelete();
            $table->text('notes')->nullable();
            $table->timestampTz('created_at')->useCurrent();

            $table->index(['approvable_type', 'approvable_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('approval_logs');
        Schema::dropIfExists('overtime_requests');
        Schema::dropIfExists('overtime_period_locks');
        Schema::dropIfExists('leave_requests');
        Schema::dropIfExists('leave_balance_logs');
        Schema::dropIfExists('leave_balances');
        Schema::dropIfExists('leave_types');
        Schema::dropIfExists('holidays');
    }
};
