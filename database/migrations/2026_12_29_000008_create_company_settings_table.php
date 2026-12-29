<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('company_settings', function (Blueprint $table) {
            $table->id();
            $table->string('name', 180)->default('HRIS Internal');
            $table->string('tagline', 200)->nullable();
            $table->text('address')->nullable();
            $table->string('city', 100)->nullable();
            $table->string('province', 100)->nullable();
            $table->string('postal_code', 15)->nullable();
            $table->string('phone', 50)->nullable();
            $table->string('email', 150)->nullable();
            $table->string('website', 180)->nullable();
            $table->string('npwp', 40)->nullable();
            $table->string('logo_path', 255)->nullable();
            $table->string('logo_mime', 80)->nullable();
            $table->string('favicon_path', 255)->nullable();
            $table->string('favicon_mime', 80)->nullable();
            $table->string('signatory_name', 150)->nullable();
            $table->string('signatory_title', 120)->nullable();
            $table->string('footer_note', 300)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('company_settings');
    }
};
