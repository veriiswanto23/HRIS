<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('role_module_permissions', function (Blueprint $table) {
            $table->id();
            $table->string('role', 30);
            $table->string('module', 50);
            $table->boolean('is_allowed')->default(true);
            $table->timestamps();

            $table->unique(['role', 'module']);
            $table->index(['role', 'is_allowed']);
        });

        Schema::create('user_module_permissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('module', 50);
            $table->timestamps();

            $table->unique(['user_id', 'module']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->boolean('use_custom_permissions')->default(false)->after('role');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('use_custom_permissions');
        });
        Schema::dropIfExists('user_module_permissions');
        Schema::dropIfExists('role_module_permissions');
    }
};
