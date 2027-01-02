<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sites', function (Blueprint $table) {
            $table->string('schedule_type', 20)->default('non_shift')->after('attendance_radius_meters');
        });

        DB::statement("ALTER TABLE sites ADD CONSTRAINT sites_schedule_type_check CHECK (schedule_type IN ('non_shift', 'shift'))");

        // Tandai terminal shift sesuai jadwal operasional yang ada
        DB::table('sites')
            ->whereIn('code', ['SITE-TLPG-PRK', 'SITE-TLPG-GRS', 'SITE-TLPG-BWI', 'SITE-TLPG-MGS'])
            ->update(['schedule_type' => 'shift']);
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE sites DROP CONSTRAINT IF EXISTS sites_schedule_type_check');

        Schema::table('sites', function (Blueprint $table) {
            $table->dropColumn('schedule_type');
        });
    }
};
