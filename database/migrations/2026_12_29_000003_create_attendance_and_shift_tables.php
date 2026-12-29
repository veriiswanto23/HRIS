<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Master Shift (dapat berbeda per site; site_id NULL = shift global)
        Schema::create('shifts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('site_id')->nullable()->constrained('sites')->nullOnDelete();
            $table->string('code', 30);
            $table->string('name', 120);
            $table->time('start_time');
            $table->time('end_time');
            $table->unsignedSmallInteger('late_tolerance_minutes')->default(15);
            $table->boolean('is_overnight')->default(false);
            $table->jsonb('working_days'); // ISO weekday 1 (Senin) .. 7 (Minggu)
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['site_id', 'is_active']);
        });

        DB::statement('CREATE UNIQUE INDEX shifts_code_global_unique ON shifts (code) WHERE site_id IS NULL AND deleted_at IS NULL');
        DB::statement('CREATE UNIQUE INDEX shifts_code_site_unique ON shifts (site_id, code) WHERE site_id IS NOT NULL AND deleted_at IS NULL');

        // 2. Roster / Jadwal Shift per karyawan per tanggal
        Schema::create('rosters', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->restrictOnDelete();
            $table->foreignId('site_id')->nullable()->constrained('sites')->nullOnDelete();
            $table->foreignId('shift_id')->nullable()->constrained('shifts')->restrictOnDelete();
            $table->date('work_date');
            $table->boolean('is_day_off')->default(false);
            $table->string('notes', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['employee_id', 'work_date']);
            $table->index(['work_date', 'site_id']);
        });

        DB::statement('ALTER TABLE rosters ADD CONSTRAINT rosters_shift_required_when_not_off CHECK (is_day_off = true OR shift_id IS NOT NULL)');

        // 3. Tukar Shift antar-karyawan (wajib approval supervisor)
        Schema::create('shift_swaps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('requester_employee_id')->constrained('employees')->restrictOnDelete();
            $table->foreignId('target_employee_id')->constrained('employees')->restrictOnDelete();
            $table->foreignId('requester_roster_id')->constrained('rosters')->restrictOnDelete();
            $table->foreignId('target_roster_id')->constrained('rosters')->restrictOnDelete();
            $table->text('reason');
            $table->string('status', 20)->default('menunggu');
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('reviewed_at')->nullable();
            $table->text('review_notes')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
            $table->index('requester_employee_id');
            $table->index('target_employee_id');
        });

        DB::statement('ALTER TABLE shift_swaps ADD CONSTRAINT shift_swaps_different_employees CHECK (requester_employee_id <> target_employee_id)');
        DB::statement("ALTER TABLE shift_swaps ADD CONSTRAINT shift_swaps_status_check CHECK (status IN ('menunggu', 'disetujui', 'ditolak', 'dibatalkan'))");

        // 4. Rekam Absensi Selfie + GPS + Geofencing + Offline Idempotency
        Schema::create('attendance_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->restrictOnDelete();
            $table->foreignId('placement_id')->nullable()->constrained('employee_placements')->nullOnDelete();
            $table->foreignId('site_id')->nullable()->constrained('sites')->nullOnDelete();
            $table->foreignId('roster_id')->nullable()->constrained('rosters')->nullOnDelete();
            $table->date('work_date');
            $table->string('type', 20); // clock_in | clock_out
            $table->uuid('client_uuid')->unique();
            $table->timestampTz('client_recorded_at');
            $table->timestampTz('server_received_at');
            $table->boolean('recorded_offline')->default(false);

            $table->decimal('latitude', 10, 7);
            $table->decimal('longitude', 10, 7);
            $table->decimal('accuracy_meters', 8, 2)->nullable();
            $table->integer('distance_meters')->nullable();
            $table->integer('geofence_radius_meters')->nullable();
            $table->boolean('is_within_radius')->default(false);

            $table->string('status', 30); // tepat_waktu | terlambat | di_luar_radius | ditolak
            $table->unsignedInteger('late_minutes')->default(0);

            $table->boolean('fake_gps_suspected')->default(false);
            $table->jsonb('fake_gps_reasons')->nullable();
            $table->string('review_status', 30)->default('tidak_perlu'); // tidak_perlu | menunggu_tinjauan | diterima | ditolak
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('reviewed_at')->nullable();
            $table->text('review_notes')->nullable();

            $table->string('selfie_path', 255);
            $table->string('selfie_mime', 80)->nullable();
            $table->string('device_info', 255)->nullable();
            $table->timestamps();

            $table->index(['employee_id', 'work_date']);
            $table->index(['site_id', 'work_date']);
            $table->index(['review_status', 'fake_gps_suspected']);
        });

        DB::statement("ALTER TABLE attendance_records ADD CONSTRAINT attendance_records_type_check CHECK (type IN ('clock_in', 'clock_out'))");
        DB::statement("ALTER TABLE attendance_records ADD CONSTRAINT attendance_records_status_check CHECK (status IN ('tepat_waktu', 'terlambat', 'di_luar_radius', 'ditolak'))");
        DB::statement("ALTER TABLE attendance_records ADD CONSTRAINT attendance_records_review_status_check CHECK (review_status IN ('tidak_perlu', 'menunggu_tinjauan', 'diterima', 'ditolak'))");
        DB::statement('ALTER TABLE attendance_records ADD CONSTRAINT attendance_records_lat_check CHECK (latitude BETWEEN -90 AND 90)');
        DB::statement('ALTER TABLE attendance_records ADD CONSTRAINT attendance_records_lon_check CHECK (longitude BETWEEN -180 AND 180)');
        DB::statement("CREATE UNIQUE INDEX attendance_records_unique_active ON attendance_records (employee_id, work_date, type) WHERE status <> 'ditolak' AND review_status <> 'ditolak'");

        // 5. Koreksi Absensi (data asli TIDAK ditimpa)
        Schema::create('attendance_corrections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->restrictOnDelete();
            $table->foreignId('attendance_record_id')->nullable()->constrained('attendance_records')->nullOnDelete();
            $table->date('work_date');
            $table->string('type', 20); // clock_in | clock_out | ubah_status
            $table->timestampTz('requested_time')->nullable();
            $table->string('requested_status', 30)->nullable();
            $table->text('reason');
            $table->string('attachment_path', 255)->nullable();
            $table->string('attachment_mime', 80)->nullable();
            $table->string('status', 20)->default('menunggu');
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('reviewed_at')->nullable();
            $table->text('review_notes')->nullable();
            $table->timestamps();

            $table->index(['employee_id', 'work_date']);
            $table->index(['status', 'created_at']);
        });

        DB::statement("ALTER TABLE attendance_corrections ADD CONSTRAINT attendance_corrections_type_check CHECK (type IN ('clock_in', 'clock_out', 'ubah_status'))");
        DB::statement("ALTER TABLE attendance_corrections ADD CONSTRAINT attendance_corrections_status_check CHECK (status IN ('menunggu', 'disetujui', 'ditolak'))");

        // 6. Ringkasan Status Harian (kontrak stabil untuk Dashboard & Rekap Payroll Tahap 4)
        Schema::create('attendance_daily_summaries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->restrictOnDelete();
            $table->date('work_date');
            $table->foreignId('site_id')->nullable()->constrained('sites')->nullOnDelete();
            $table->foreignId('roster_id')->nullable()->constrained('rosters')->nullOnDelete();
            $table->timestampTz('clock_in_at')->nullable();
            $table->timestampTz('clock_out_at')->nullable();
            $table->string('status', 25); // hadir | terlambat | alpha | libur | cuti | izin | sakit | tanpa_jadwal
            $table->unsignedInteger('late_minutes')->default(0);
            $table->unsignedInteger('worked_minutes')->default(0);
            $table->boolean('is_corrected')->default(false);
            $table->boolean('needs_review')->default(false);
            $table->timestamps();

            $table->unique(['employee_id', 'work_date']);
            $table->index(['work_date', 'status']);
            $table->index(['site_id', 'work_date']);
        });

        DB::statement("ALTER TABLE attendance_daily_summaries ADD CONSTRAINT attendance_daily_status_check CHECK (status IN ('hadir', 'terlambat', 'alpha', 'libur', 'cuti', 'izin', 'sakit', 'tanpa_jadwal'))");

        // 7. Notifikasi In-App
        Schema::create('app_notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('type', 50);
            $table->string('title', 160);
            $table->text('message');
            $table->jsonb('data')->nullable();
            $table->timestampTz('read_at')->nullable();
            $table->timestampTz('created_at')->useCurrent();

            $table->index(['user_id', 'read_at', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('app_notifications');
        Schema::dropIfExists('attendance_daily_summaries');
        Schema::dropIfExists('attendance_corrections');
        Schema::dropIfExists('attendance_records');
        Schema::dropIfExists('shift_swaps');
        Schema::dropIfExists('rosters');
        Schema::dropIfExists('shifts');
    }
};
