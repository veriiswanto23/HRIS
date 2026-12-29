<?php

use App\Services\PermissionService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Lepas constraint lama terlebih dahulu agar konversi nilai role aman
        DB::statement('ALTER TABLE users DROP CONSTRAINT IF EXISTS users_role_check');

        DB::table('users')->where('role', 'supervisor')->update(['role' => 'command_center']);
        DB::table('users')->where('role', 'karyawan')->update(['role' => 'teknisi_cam_gps']);

        DB::statement("ALTER TABLE users ALTER COLUMN role SET DEFAULT 'teknisi_cam_gps'");
        DB::statement(
            "ALTER TABLE users ADD CONSTRAINT users_role_check CHECK (role IN ('super_admin', 'hr', 'finance', 'teknisi_cam_gps', 'control_room', 'command_center'))"
        );

        if (Schema::hasTable('role_module_permissions')) {
            DB::table('role_module_permissions')
                ->whereIn('role', ['supervisor', 'karyawan'])
                ->delete();

            app(PermissionService::class)->seedDefaults();
        }
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE users DROP CONSTRAINT IF EXISTS users_role_check');

        DB::table('users')->whereIn('role', ['control_room', 'command_center'])->update(['role' => 'supervisor']);
        DB::table('users')->where('role', 'teknisi_cam_gps')->update(['role' => 'karyawan']);

        DB::statement("ALTER TABLE users ALTER COLUMN role SET DEFAULT 'karyawan'");
        DB::statement(
            "ALTER TABLE users ADD CONSTRAINT users_role_check CHECK (role IN ('super_admin', 'hr', 'finance', 'supervisor', 'karyawan'))"
        );

        if (Schema::hasTable('role_module_permissions')) {
            DB::table('role_module_permissions')
                ->whereIn('role', ['teknisi_cam_gps', 'control_room', 'command_center'])
                ->delete();
        }
    }
};
