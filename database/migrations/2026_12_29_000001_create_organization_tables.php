<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('offices', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('name', 150);
            $table->text('address')->nullable();
            $table->string('phone', 40)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('regions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('office_id')->constrained('offices')->restrictOnDelete();
            $table->string('code', 30)->unique();
            $table->string('name', 150);
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
            $table->index('office_id');
        });

        Schema::create('sites', function (Blueprint $table) {
            $table->id();
            $table->foreignId('region_id')->constrained('regions')->restrictOnDelete();
            $table->string('code', 30)->unique();
            $table->string('name', 150);
            $table->text('address');
            $table->decimal('latitude', 10, 7);
            $table->decimal('longitude', 10, 7);
            $table->unsignedInteger('attendance_radius_meters');
            $table->foreignId('supervisor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
            $table->index(['region_id', 'is_active']);
        });

        DB::statement('ALTER TABLE sites ADD CONSTRAINT sites_radius_positive CHECK (attendance_radius_meters > 0)');
        DB::statement('ALTER TABLE sites ADD CONSTRAINT sites_latitude_range CHECK (latitude BETWEEN -90 AND 90)');
        DB::statement('ALTER TABLE sites ADD CONSTRAINT sites_longitude_range CHECK (longitude BETWEEN -180 AND 180)');

        Schema::create('supervisor_scopes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('region_id')->nullable()->constrained('regions')->cascadeOnDelete();
            $table->foreignId('site_id')->nullable()->constrained('sites')->cascadeOnDelete();
            $table->timestamps();
            $table->index('user_id');
        });

        DB::statement(
            'ALTER TABLE supervisor_scopes ADD CONSTRAINT supervisor_scopes_one_target '.
            'CHECK ((region_id IS NOT NULL AND site_id IS NULL) OR (region_id IS NULL AND site_id IS NOT NULL))'
        );
        DB::statement('CREATE UNIQUE INDEX supervisor_scopes_user_region_unique ON supervisor_scopes (user_id, region_id) WHERE region_id IS NOT NULL');
        DB::statement('CREATE UNIQUE INDEX supervisor_scopes_user_site_unique ON supervisor_scopes (user_id, site_id) WHERE site_id IS NOT NULL');

        Schema::create('departments', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('name', 150);
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('positions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('department_id')->nullable()->constrained('departments')->nullOnDelete();
            $table->string('code', 30)->unique();
            $table->string('name', 150);
            $table->unsignedSmallInteger('level')->default(1);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
            $table->index('department_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('positions');
        Schema::dropIfExists('departments');
        Schema::dropIfExists('supervisor_scopes');
        Schema::dropIfExists('sites');
        Schema::dropIfExists('regions');
        Schema::dropIfExists('offices');
    }
};
