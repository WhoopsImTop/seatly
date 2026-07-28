<?php

namespace Database\Seeders;

use App\Enums\ReservationSource;
use App\Enums\ReservationStatus;
use App\Enums\TableStatus;
use App\Models\Guest;
use App\Models\Reservation;
use App\Models\RestaurantSettings;
use App\Models\Table;
use App\Models\Tenant;
use Carbon\Carbon;
use Illuminate\Database\Seeder;

class TableAndReservationSeeder extends Seeder
{
    public function run(): void
    {
        $tenant = Tenant::query()->where('slug', 'demo-restaurant')->first();

        if (! $tenant) {
            return;
        }

        if (Table::query()->where('tenant_id', $tenant->id)->exists()) {
            return;
        }

        $duration = RestaurantSettings::query()
            ->where('tenant_id', $tenant->id)
            ->value('default_duration') ?? 90;

        $tables = collect([
            ['name' => 'Fensterplatz 1', 'capacity' => 2],
            ['name' => 'Fensterplatz 2', 'capacity' => 2],
            ['name' => 'Hauptsaal 1', 'capacity' => 4],
            ['name' => 'Hauptsaal 2', 'capacity' => 4],
            ['name' => 'Hauptsaal 3', 'capacity' => 6],
            ['name' => 'Terrasse', 'capacity' => 8],
            ['name' => 'Bar', 'capacity' => 2, 'is_online_bookable' => false],
        ])->map(fn (array $attributes) => Table::query()->create([
            'tenant_id' => $tenant->id,
            'name' => $attributes['name'],
            'capacity' => $attributes['capacity'],
            'is_online_bookable' => $attributes['is_online_bookable'] ?? true,
            'status' => TableStatus::Active,
        ]));

        $today = Carbon::today();

        $this->createReservation(
            tenantId: $tenant->id,
            table: $tables[0],
            duration: $duration,
            startTime: now()->subMinutes(30),
            persons: 2,
            status: ReservationStatus::Confirmed,
            source: ReservationSource::Online,
            guest: [
                'first_name' => 'Anna',
                'last_name' => 'Müller',
                'email' => 'anna.mueller@example.com',
                'phone' => '+49 170 1234567',
            ],
            notes: 'Geburtstag – bitte Kerze vorbereiten.',
        );

        $this->createReservation(
            tenantId: $tenant->id,
            table: $tables[2],
            duration: $duration,
            startTime: $today->copy()->setTime(18, 0),
            persons: 4,
            status: ReservationStatus::Confirmed,
            source: ReservationSource::Online,
            guest: [
                'first_name' => 'Thomas',
                'last_name' => 'Schmidt',
                'email' => 'thomas.schmidt@example.com',
            ],
        );

        $this->createReservation(
            tenantId: $tenant->id,
            table: $tables[3],
            duration: $duration,
            startTime: $today->copy()->setTime(19, 30),
            persons: 3,
            status: ReservationStatus::Pending,
            source: ReservationSource::Online,
            guest: [
                'first_name' => 'Laura',
                'last_name' => 'Weber',
                'email' => 'laura.weber@example.com',
                'allergies' => 'Gluten',
            ],
        );

        $this->createReservation(
            tenantId: $tenant->id,
            table: $tables[6],
            duration: $duration,
            startTime: $today->copy()->setTime(12, 30),
            persons: 2,
            status: ReservationStatus::Confirmed,
            source: ReservationSource::Walkin,
            guest: [
                'first_name' => 'Michael',
                'last_name' => 'Fischer',
            ],
        );

        $this->createReservation(
            tenantId: $tenant->id,
            table: null,
            duration: $duration,
            startTime: $today->copy()->setTime(20, 0),
            persons: 5,
            status: ReservationStatus::Pending,
            source: ReservationSource::Online,
            guest: [
                'first_name' => 'Julia',
                'last_name' => 'Becker',
                'email' => 'julia.becker@example.com',
                'phone' => '+49 171 9876543',
            ],
            notes: 'Noch kein Tisch zugewiesen.',
        );

        $tomorrow = $today->copy()->addDay();

        $this->createReservation(
            tenantId: $tenant->id,
            table: $tables[4],
            duration: $duration,
            startTime: $tomorrow->copy()->setTime(12, 0),
            persons: 6,
            status: ReservationStatus::Confirmed,
            source: ReservationSource::Online,
            guest: [
                'first_name' => 'Stefan',
                'last_name' => 'Koch',
                'email' => 'stefan.koch@example.com',
            ],
        );

        $this->createReservation(
            tenantId: $tenant->id,
            table: $tables[1],
            duration: $duration,
            startTime: $tomorrow->copy()->setTime(19, 0),
            persons: 2,
            status: ReservationStatus::Pending,
            source: ReservationSource::Online,
            guest: [
                'first_name' => 'Sarah',
                'last_name' => 'Hoffmann',
                'email' => 'sarah.hoffmann@example.com',
            ],
        );

        $this->createReservation(
            tenantId: $tenant->id,
            table: $tables[2],
            duration: $duration,
            startTime: $today->copy()->subDay()->setTime(18, 30),
            persons: 4,
            status: ReservationStatus::Cancelled,
            source: ReservationSource::Online,
            guest: [
                'first_name' => 'Peter',
                'last_name' => 'Wagner',
                'email' => 'peter.wagner@example.com',
            ],
            notes: 'Vom Gast storniert.',
        );
    }

    /**
     * @param  array{first_name: string, last_name?: string, email?: string, phone?: string, allergies?: string}  $guest
     */
    private function createReservation(
        string $tenantId,
        ?Table $table,
        int $duration,
        Carbon $startTime,
        int $persons,
        ReservationStatus $status,
        ReservationSource $source,
        array $guest,
        ?string $notes = null,
    ): Reservation {
        $guestModel = Guest::query()->create([
            'tenant_id' => $tenantId,
            'first_name' => $guest['first_name'],
            'last_name' => $guest['last_name'] ?? null,
            'email' => $guest['email'] ?? null,
            'phone' => $guest['phone'] ?? null,
            'allergies' => $guest['allergies'] ?? null,
        ]);

        $reservation = Reservation::query()->create([
            'tenant_id' => $tenantId,
            'table_id' => $table?->id,
            'guest_id' => $guestModel->id,
            'persons' => $persons,
            'start_time' => $startTime,
            'end_time' => $startTime->copy()->addMinutes($duration),
            'status' => $status,
            'source' => $source,
            'notes' => $notes,
        ]);

        $guestModel->update(['reservation_id' => $reservation->id]);

        return $reservation;
    }
}
