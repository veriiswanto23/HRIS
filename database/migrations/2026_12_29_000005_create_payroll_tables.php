<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Master Komponen Gaji (sifat kena pajak & dasar BPJS diatur eksplisit)
        Schema::create('salary_components', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('name', 120);
            $table->string('category', 30); // pendapatan_tetap | pendapatan_variabel | potongan
            $table->boolean('is_taxable')->default(true);
            $table->boolean('is_bpjs_base')->default(false);
            $table->boolean('is_prorated')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });
        DB::statement("ALTER TABLE salary_components ADD CONSTRAINT salary_components_category_check CHECK (category IN ('pendapatan_tetap', 'pendapatan_variabel', 'potongan'))");

        // 2. Riwayat Gaji per Karyawan (append-only, integer Rupiah / bigint)
        Schema::create('employee_salaries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->restrictOnDelete();
            $table->bigInteger('base_salary_idr');
            $table->jsonb('fixed_allowances')->nullable(); // {"TUNJ_JAB": 1000000, ...}
            $table->bigInteger('meal_allowance_per_day_idr')->default(0);
            $table->bigInteger('transport_allowance_per_day_idr')->default(0);
            $table->date('effective_date');
            $table->date('end_date')->nullable();
            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['employee_id', 'is_active']);
        });
        DB::statement('ALTER TABLE employee_salaries ADD CONSTRAINT employee_salaries_base_positive CHECK (base_salary_idr >= 0)');
        DB::statement('ALTER TABLE employee_salaries ADD CONSTRAINT employee_salaries_dates_check CHECK (end_date IS NULL OR end_date >= effective_date)');
        DB::statement('CREATE UNIQUE INDEX employee_salaries_one_active ON employee_salaries (employee_id) WHERE is_active = true');

        // 3. Profil Pajak (PTKP) & Kepesertaan BPJS per Karyawan (bertanggal berlaku)
        Schema::create('employee_tax_bpjs_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->restrictOnDelete();
            $table->string('ptkp_status', 10)->default('TK/0'); // TK/0..K/3
            $table->boolean('bpjs_kes_active')->default(false);
            $table->boolean('bpjs_tk_active')->default(false);
            $table->decimal('bpjs_jkk_rate_percent', 5, 2)->default(0.24); // tingkat risiko perusahaan
            $table->boolean('bpjs_jp_active')->default(true);
            $table->date('effective_date');
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['employee_id', 'is_active']);
        });
        DB::statement('CREATE UNIQUE INDEX employee_tax_bpjs_one_active ON employee_tax_bpjs_profiles (employee_id) WHERE is_active = true');

        // 4. Tunjangan Daerah / Penempatan (bertanggal berlaku, integer Rupiah)
        Schema::create('regional_allowances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('region_id')->constrained('regions')->restrictOnDelete();
            $table->foreignId('site_id')->nullable()->constrained('sites')->nullOnDelete();
            $table->bigInteger('amount_idr');
            $table->date('effective_date');
            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['region_id', 'site_id', 'effective_date']);
        });
        DB::statement('ALTER TABLE regional_allowances ADD CONSTRAINT regional_allowances_positive CHECK (amount_idr >= 0)');

        // 5. Parameter Payroll Bertanggal Berlaku (DILARANG hardcode tarif!)
        Schema::create('payroll_parameters', function (Blueprint $table) {
            $table->id();
            $table->string('key', 80);
            $table->string('value', 120);
            $table->string('value_type', 20)->default('decimal'); // integer | decimal | string
            $table->date('effective_date');
            $table->string('source', 200)->nullable();
            $table->text('description')->nullable();
            $table->timestamps();

            $table->unique(['key', 'effective_date']);
        });

        // 6. Tabel PTKP Bertanggal Berlaku
        Schema::create('ptkp_rates', function (Blueprint $table) {
            $table->id();
            $table->string('status', 10);
            $table->string('ter_category', 1); // A | B | C
            $table->bigInteger('annual_amount_idr');
            $table->date('effective_date');
            $table->timestamps();

            $table->unique(['status', 'effective_date']);
        });

        // 7. Tabel TER Bulanan PPh 21 Bertanggal Berlaku (PP 58/2023)
        Schema::create('ter_brackets', function (Blueprint $table) {
            $table->id();
            $table->string('category', 1); // A | B | C
            $table->bigInteger('min_gross_idr');
            $table->bigInteger('max_gross_idr')->nullable(); // NULL = tak terhingga
            $table->decimal('rate_percent', 5, 2);
            $table->date('effective_date');
            $table->timestamps();

            $table->index(['category', 'effective_date', 'min_gross_idr']);
        });

        // 8. Kasbon / Pinjaman Karyawan (dengan sisa saldo)
        Schema::create('employee_loans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->restrictOnDelete();
            $table->string('loan_number', 50)->unique();
            $table->bigInteger('principal_idr');
            $table->bigInteger('installment_idr');
            $table->bigInteger('remaining_balance_idr');
            $table->string('start_period', 7); // YYYY-MM
            $table->string('status', 20)->default('aktif'); // aktif | lunas | dibatalkan
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['employee_id', 'status']);
        });
        DB::statement('ALTER TABLE employee_loans ADD CONSTRAINT employee_loans_amounts_check CHECK (principal_idr > 0 AND installment_idr > 0 AND remaining_balance_idr >= 0)');
        DB::statement("ALTER TABLE employee_loans ADD CONSTRAINT employee_loans_status_check CHECK (status IN ('aktif', 'lunas', 'dibatalkan'))");

        // 9. Periode Payroll (draft -> dihitung -> ditinjau -> disetujui -> terkunci)
        Schema::create('payroll_periods', function (Blueprint $table) {
            $table->id();
            $table->string('period_month', 7)->unique(); // YYYY-MM
            $table->date('start_date');
            $table->date('end_date');
            $table->date('pay_date');
            $table->string('status', 20)->default('draft');
            $table->boolean('include_thr')->default(false);
            $table->bigInteger('total_gross_idr')->default(0);
            $table->bigInteger('total_deduction_idr')->default(0);
            $table->bigInteger('total_net_pay_idr')->default(0);
            $table->bigInteger('total_company_cost_idr')->default(0);
            $table->foreignId('calculated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('calculated_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('approved_at')->nullable();
            $table->foreignId('locked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('locked_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });
        DB::statement("ALTER TABLE payroll_periods ADD CONSTRAINT payroll_periods_status_check CHECK (status IN ('draft', 'dihitung', 'ditinjau', 'disetujui', 'terkunci'))");

        // 10. Hasil Hitung Payroll per Karyawan per Periode (integer Rupiah + snapshot parameter)
        Schema::create('payroll_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payroll_period_id')->constrained('payroll_periods')->restrictOnDelete();
            $table->foreignId('employee_id')->constrained('employees')->restrictOnDelete();
            $table->foreignId('office_id')->nullable()->constrained('offices')->nullOnDelete();
            $table->foreignId('region_id')->nullable()->constrained('regions')->nullOnDelete();
            $table->foreignId('site_id')->nullable()->constrained('sites')->nullOnDelete();

            $table->unsignedSmallInteger('worked_days')->default(0);
            $table->unsignedSmallInteger('alpha_days')->default(0);
            $table->unsignedSmallInteger('late_minutes')->default(0);
            $table->unsignedInteger('overtime_weekday_minutes')->default(0);
            $table->unsignedInteger('overtime_weekend_minutes')->default(0);
            $table->unsignedInteger('overtime_holiday_minutes')->default(0);

            $table->bigInteger('base_salary_idr')->default(0);
            $table->bigInteger('prorated_base_idr')->default(0);
            $table->bigInteger('fixed_allowance_idr')->default(0);
            $table->bigInteger('regional_allowance_idr')->default(0);
            $table->bigInteger('variable_allowance_idr')->default(0);
            $table->bigInteger('overtime_idr')->default(0);
            $table->bigInteger('thr_bonus_idr')->default(0);
            $table->bigInteger('adjustment_idr')->default(0);
            $table->bigInteger('gross_income_idr')->default(0);

            $table->bigInteger('bpjs_kes_emp_idr')->default(0);
            $table->bigInteger('bpjs_kes_comp_idr')->default(0);
            $table->bigInteger('bpjs_jht_emp_idr')->default(0);
            $table->bigInteger('bpjs_jht_comp_idr')->default(0);
            $table->bigInteger('bpjs_jp_emp_idr')->default(0);
            $table->bigInteger('bpjs_jp_comp_idr')->default(0);
            $table->bigInteger('bpjs_jkk_comp_idr')->default(0);
            $table->bigInteger('bpjs_jkm_comp_idr')->default(0);

            $table->string('ptkp_status', 10)->default('TK/0');
            $table->string('ter_category', 1)->default('A');
            $table->decimal('ter_rate_percent', 5, 2)->default(0);
            $table->boolean('is_last_tax_period')->default(false);
            $table->bigInteger('pph21_idr')->default(0);

            $table->bigInteger('attendance_deduction_idr')->default(0);
            $table->bigInteger('loan_deduction_idr')->default(0);
            $table->bigInteger('other_deduction_idr')->default(0);
            $table->bigInteger('total_deduction_idr')->default(0);
            $table->bigInteger('net_pay_idr')->default(0);
            $table->bigInteger('total_company_cost_idr')->default(0);

            $table->jsonb('component_breakdown')->nullable();
            $table->jsonb('parameter_snapshot')->nullable();
            $table->jsonb('anomalies')->nullable();
            $table->timestamps();

            $table->unique(['payroll_period_id', 'employee_id']);
            $table->index(['employee_id', 'created_at']);
        });

        // 11. Riwayat Pembayaran Kasbon
        Schema::create('loan_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_loan_id')->constrained('employee_loans')->restrictOnDelete();
            $table->foreignId('payroll_item_id')->nullable()->constrained('payroll_items')->nullOnDelete();
            $table->string('period_month', 7);
            $table->bigInteger('amount_idr');
            $table->bigInteger('balance_after_idr');
            $table->timestampTz('created_at')->useCurrent();
        });

        // 12. Transaksi Penyesuaian Payroll (koreksi untuk periode terkunci, masuk periode berikutnya)
        Schema::create('payroll_adjustments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->restrictOnDelete();
            $table->string('reference_period_month', 7); // periode asal yang terkunci
            $table->string('target_period_month', 7); // periode penerapan koreksi
            $table->string('type', 20); // tambah | kurang
            $table->bigInteger('amount_idr');
            $table->text('reason');
            $table->boolean('is_applied')->default(false);
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['target_period_month', 'employee_id', 'is_applied']);
        });
        DB::statement("ALTER TABLE payroll_adjustments ADD CONSTRAINT payroll_adjustments_check CHECK (type IN ('tambah', 'kurang') AND amount_idr > 0)");
    }

    public function down(): void
    {
        Schema::dropIfExists('payroll_adjustments');
        Schema::dropIfExists('loan_payments');
        Schema::dropIfExists('payroll_items');
        Schema::dropIfExists('payroll_periods');
        Schema::dropIfExists('employee_loans');
        Schema::dropIfExists('ter_brackets');
        Schema::dropIfExists('ptkp_rates');
        Schema::dropIfExists('payroll_parameters');
        Schema::dropIfExists('regional_allowances');
        Schema::dropIfExists('employee_tax_bpjs_profiles');
        Schema::dropIfExists('employee_salaries');
        Schema::dropIfExists('salary_components');
    }
};
