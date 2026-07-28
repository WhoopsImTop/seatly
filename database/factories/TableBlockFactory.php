<?php

namespace Database\Factories;

use App\Models\Table;
use App\Models\TableBlock;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TableBlock>
 */
class TableBlockFactory extends Factory
{
    protected $model = TableBlock::class;

    public function definition(): array
    {
        $start = fake()->dateTimeBetween('+1 day', '+2 days');
        $end = (clone $start)->modify('+2 hours');

        return [
            'table_id' => Table::factory(),
            'start_time' => $start,
            'end_time' => $end,
            'reason' => fake()->optional()->sentence(),
        ];
    }
}
