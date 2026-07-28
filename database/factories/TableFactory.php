<?php

namespace Database\Factories;

use App\Enums\TableStatus;
use App\Models\Table;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Table>
 */
class TableFactory extends Factory
{
    protected $model = Table::class;

    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'name' => 'Tisch '.fake()->numberBetween(1, 20),
            'capacity' => fake()->numberBetween(2, 8),
            'is_online_bookable' => true,
            'status' => TableStatus::Active,
            'canvas_data' => null,
        ];
    }
}
