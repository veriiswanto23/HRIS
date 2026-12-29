<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. ESS: Pengajuan koreksi data pribadi (wajib approval HR sebelum berlaku)
        Schema::create('profile_change_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->restrictOnDelete();
            $table->jsonb('requested_changes'); // {"phone": "...", "address": "...", ...}
            $table->jsonb('old_values')->nullable();
            $table->text('reason');
            $table->string('status', 20)->default('menunggu'); // menunggu | disetujui | ditolak
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('reviewed_at')->nullable();
            $table->text('review_notes')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
        });
        DB::statement("ALTER TABLE profile_change_requests ADD CONSTRAINT profile_changes_status_check CHECK (status IN ('menunggu', 'disetujui', 'ditolak'))");

        // 2. Pengumuman HR & Dokumen Perusahaan
        Schema::create('announcements', function (Blueprint $table) {
            $table->id();
            $table->string('title', 200);
            $table->text('content');
            $table->string('category', 40)->default('pengumuman'); // pengumuman | peraturan | kebijakan
            $table->boolean('is_pinned')->default(false);
            $table->boolean('is_published')->default(true);
            $table->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('published_at')->nullable();
            $table->timestamps();
        });

        Schema::create('company_documents', function (Blueprint $table) {
            $table->id();
            $table->string('title', 200);
            $table->string('category', 50)->default('peraturan'); // peraturan | template_surat | sop
            $table->text('description')->nullable();
            $table->string('file_path', 255);
            $table->string('file_name', 200);
            $table->string('file_mime', 100)->nullable();
            $table->unsignedInteger('file_size')->default(0);
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // 3. Hardening 2FA TOTP pada users (untuk Super Admin, HR, Finance)
        Schema::table('users', function (Blueprint $table) {
            $table->text('two_factor_secret')->nullable()->after('last_login_at');
            $table->boolean('two_factor_enabled')->default(false)->after('two_factor_secret');
            $table->timestampTz('two_factor_confirmed_at')->nullable()->after('two_factor_enabled');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['two_factor_secret', 'two_factor_enabled', 'two_factor_confirmed_at']);
        });
        Schema::dropIfExists('company_documents');
        Schema::dropIfExists('announcements');
        Schema::dropIfExists('profile_change_requests');
    }
};
