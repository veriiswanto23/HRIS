<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employees', function (Blueprint $table) {
            $table->id();
            $table->string('employee_number', 50)->unique();
            $table->string('full_name', 150);
            $table->string('email', 150)->nullable()->unique();
            $table->string('phone', 40)->nullable();
            $table->date('birth_date')->nullable();
            $table->text('address')->nullable();
            $table->date('join_date');
            $table->string('status', 30)->default('aktif');
            $table->string('contract_type', 10);
            $table->date('contract_start_date');
            $table->date('contract_end_date')->nullable();
            $table->foreignId('department_id')->constrained('departments')->restrictOnDelete();
            $table->foreignId('position_id')->constrained('positions')->restrictOnDelete();
            $table->foreignId('direct_supervisor_id')->nullable()->constrained('employees')->nullOnDelete();

            // Data sensitif: disimpan terenkripsi, versi last4 untuk masking cepat
            $table->text('nik_ktp')->nullable();
            $table->string('nik_ktp_last4', 4)->nullable();
            $table->text('npwp')->nullable();
            $table->string('npwp_last4', 4)->nullable();
            $table->text('bpjs_number')->nullable();
            $table->string('bpjs_number_last4', 4)->nullable();
            $table->string('bank_name', 80)->nullable();
            $table->string('bank_account_name', 150)->nullable();
            $table->text('bank_account_number')->nullable();
            $table->string('bank_account_last4', 4)->nullable();

            $table->timestamps();
            $table->softDeletes();

            $table->index(['status', 'contract_end_date']);
            $table->index(['department_id', 'position_id']);
        });

        DB::statement("ALTER TABLE employees ADD CONSTRAINT employees_status_check CHECK (status IN ('aktif', 'nonaktif', 'resign', 'habis_kontrak'))");
        DB::statement("ALTER TABLE employees ADD CONSTRAINT employees_contract_type_check CHECK (contract_type IN ('PKWT', 'PKWTT'))");
        DB::statement('ALTER TABLE employees ADD CONSTRAINT employees_contract_dates_check CHECK (contract_end_date IS NULL OR contract_end_date >= contract_start_date)');

        Schema::table('users', function (Blueprint $table) {
            $table->string('role', 30)->default('karyawan')->after('password');
            $table->foreignId('employee_id')->nullable()->unique()->after('role')->constrained('employees')->nullOnDelete();
            $table->boolean('is_active')->default(true)->after('employee_id');
            $table->boolean('must_change_password')->default(false)->after('is_active');
            $table->timestamp('password_changed_at')->nullable()->after('must_change_password');
            $table->timestamp('last_login_at')->nullable()->after('password_changed_at');
        });

        DB::statement("ALTER TABLE users ADD CONSTRAINT users_role_check CHECK (role IN ('super_admin', 'hr', 'finance', 'supervisor', 'karyawan'))");

        // Riwayat kontrak append-only (tidak ditimpa saat perpanjangan)
        Schema::create('employee_contracts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->restrictOnDelete();
            $table->string('contract_type', 10);
            $table->string('contract_number', 80)->nullable();
            $table->date('start_date');
            $table->date('end_date')->nullable();
            $table->text('notes')->nullable();
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['employee_id', 'is_active']);
        });

        DB::statement("ALTER TABLE employee_contracts ADD CONSTRAINT employee_contracts_type_check CHECK (contract_type IN ('PKWT', 'PKWTT'))");
        DB::statement('ALTER TABLE employee_contracts ADD CONSTRAINT employee_contracts_dates_check CHECK (end_date IS NULL OR end_date >= start_date)');
        DB::statement('CREATE UNIQUE INDEX employee_contracts_one_active_per_employee ON employee_contracts (employee_id) WHERE is_active = true');

        // Riwayat penempatan append-only (satu penempatan aktif per karyawan)
        Schema::create('employee_placements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->restrictOnDelete();
            $table->foreignId('office_id')->constrained('offices')->restrictOnDelete();
            $table->foreignId('region_id')->constrained('regions')->restrictOnDelete();
            $table->foreignId('site_id')->nullable()->constrained('sites')->restrictOnDelete();
            $table->foreignId('department_id')->constrained('departments')->restrictOnDelete();
            $table->foreignId('position_id')->constrained('positions')->restrictOnDelete();
            $table->foreignId('direct_supervisor_id')->nullable()->constrained('employees')->nullOnDelete();
            $table->date('start_date');
            $table->date('end_date')->nullable();
            $table->boolean('is_active')->default(true);
            $table->string('change_type', 20)->default('awal');
            $table->text('reason')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['employee_id', 'is_active']);
            $table->index(['office_id', 'region_id', 'site_id']);
        });

        DB::statement("ALTER TABLE employee_placements ADD CONSTRAINT employee_placements_change_type_check CHECK (change_type IN ('awal', 'mutasi', 'promosi', 'demosi', 'rotasi'))");
        DB::statement('ALTER TABLE employee_placements ADD CONSTRAINT employee_placements_dates_check CHECK (end_date IS NULL OR end_date >= start_date)');
        DB::statement('CREATE UNIQUE INDEX employee_placements_one_active_per_employee ON employee_placements (employee_id) WHERE is_active = true');

        // Audit log append-only tanpa data sensitif mentah
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('user_role', 30)->nullable();
            $table->string('action', 40);
            $table->string('auditable_type', 150);
            $table->unsignedBigInteger('auditable_id')->nullable();
            $table->text('description')->nullable();
            $table->jsonb('old_values')->nullable();
            $table->jsonb('new_values')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['auditable_type', 'auditable_id']);
            $table->index(['user_id', 'created_at']);
            $table->index('action');
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('employee_placements');
        Schema::dropIfExists('employee_contracts');

        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('employee_id');
            $table->dropColumn([
                'role',
                'is_active',
                'must_change_password',
                'password_changed_at',
                'last_login_at',
            ]);
        });

        Schema::dropIfExists('employees');
    }
};
