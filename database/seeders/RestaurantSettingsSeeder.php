<?php

namespace Database\Seeders;

use App\Models\RestaurantSettings;
use App\Models\Tenant;
use Illuminate\Database\Seeder;

class RestaurantSettingsSeeder extends Seeder
{
    public function run(): void
    {
        $tenant = Tenant::query()->where('slug', 'demo-restaurant')->first();

        if (! $tenant) {
            return;
        }

        RestaurantSettings::query()->firstOrCreate(
            ['tenant_id' => $tenant->id],
            [
                'default_duration' => 90,
                'turnover_time' => 15,
                'reminder_enabled' => true,
                'reminder_hours_before' => 24,
                'opening_times' => RestaurantSettings::defaultOpeningTimes(),
                'primary_color' => '#000000',
                'max_party_size' => 10,
            ],
        );
    }
}
