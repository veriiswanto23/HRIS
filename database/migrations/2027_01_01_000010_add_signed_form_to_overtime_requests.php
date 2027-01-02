<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('overtime_requests', function (Blueprint $table) {
            $table->string('signed_form_path')->nullable()->after('finalized_at');
            $table->string('signed_form_original_name')->nullable()->after('signed_form_path');
            $table->string('signed_form_mime', 100)->nullable()->after('signed_form_original_name');
            $table->unsignedBigInteger('signed_form_size')->nullable()->after('signed_form_mime');
            $table->foreignId('signed_form_uploaded_by')->nullable()->after('signed_form_size')->constrained('users')->nullOnDelete();
            $table->timestamp('signed_form_uploaded_at')->nullable()->after('signed_form_uploaded_by');
        });
    }

    public function down(): void
    {
        Schema::table('overtime_requests', function (Blueprint $table) {
            $table->dropConstrainedForeignId('signed_form_uploaded_by');
            $table->dropColumn([
                'signed_form_path',
                'signed_form_original_name',
                'signed_form_mime',
                'signed_form_size',
                'signed_form_uploaded_at',
            ]);
        });
    }
};
