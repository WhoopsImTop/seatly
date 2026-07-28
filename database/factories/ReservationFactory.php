<?php

namespace Database\Factories;

use App\Enums\ReservationSource;
use App\Enums\ReservationStatus;
use App\Models\Reservation;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Reservation>
 */
class ReservationFactory extends Factory
{
    protected $model = Reservation::class;

    public function definition(): array
    {
        $start = now()->addDay()->setTime(12, 0);

        return [
            'tenant_id' => Tenant::factory(),
            'persons' => 2,
            'start_time' => $start,
            'end_time' => $start->copy()->addMinutes(90),
            'status' => ReservationStatus::Pending,
            'source' => ReservationSource::Online,
            'notes' => null,
            'reminder_sent' => false,
        ];
    }
}
