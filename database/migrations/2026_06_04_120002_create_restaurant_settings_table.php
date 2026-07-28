<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('restaurant_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('tenant_id')->unique()->constrained('tenants')->cascadeOnDelete();
            $table->unsignedInteger('default_duration')->default(90);
            $table->unsignedInteger('turnover_time')->default(15);
            $table->boolean('reminder_enabled')->default(true);
            $table->unsignedInteger('reminder_hours_before')->default(24);
            $table->json('opening_times');
            $table->string('primary_color', 7)->default('#000000');
            $table->unsignedInteger('max_party_size')->default(10);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('restaurant_settings');
    }
};
