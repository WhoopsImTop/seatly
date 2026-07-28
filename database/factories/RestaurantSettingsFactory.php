<?php

namespace Database\Factories;

use App\Models\RestaurantSettings;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RestaurantSettings>
 */
class RestaurantSettingsFactory extends Factory
{
    protected $model = RestaurantSettings::class;

    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'default_duration' => 90,
            'turnover_time' => 15,
            'reminder_enabled' => true,
            'reminder_hours_before' => 24,
            'opening_times' => RestaurantSettings::defaultOpeningTimes(),
            'primary_color' => '#000000',
            'max_party_size' => 10,
        ];
    }
}
