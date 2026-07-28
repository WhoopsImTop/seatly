<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('restaurant_settings', function (Blueprint $table) {
            $table->string('display_name')->nullable()->after('tenant_id');
            $table->text('address')->nullable()->after('display_name');
            $table->string('contact_email')->nullable()->after('address');
            $table->string('contact_phone', 30)->nullable()->after('contact_email');
            $table->string('notification_email')->nullable()->after('contact_phone');
        });
    }

    public function down(): void
    {
        Schema::table('restaurant_settings', function (Blueprint $table) {
            $table->dropColumn([
                'display_name',
                'address',
                'contact_email',
                'contact_phone',
                'notification_email',
            ]);
        });
    }
};
