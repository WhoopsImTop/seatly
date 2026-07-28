<?php

use App\Enums\ReservationSource;
use App\Enums\ReservationStatus;
use App\Enums\TableStatus;
use App\Models\Reservation;
use App\Models\Table;
use App\Services\AvailabilityService;
use Carbon\Carbon;

it('reduces availability for unassigned pending online reservations', function () {
    $tenant = setupTenant();
    $settings = $tenant->restaurantSettings ?? \App\Models\RestaurantSettings::query()->where('tenant_id', $tenant->id)->first();

    Table::factory()->create([
        'tenant_id' => $tenant->id,
        'capacity' => 4,
        'status' => TableStatus::Active,
        'is_online_bookable' => true,
    ]);

    $monday = Carbon::parse('next monday');
    $start = $monday->copy()->setTime(11, 0);

    Reservation::factory()->create([
        'tenant_id' => $tenant->id,
        'table_id' => null,
        'start_time' => $start,
        'end_time' => $start->copy()->addMinutes($settings->default_duration),
        'status' => ReservationStatus::Pending,
        'source' => ReservationSource::Online,
        'persons' => 2,
    ]);

    $service = app(AvailabilityService::class);
    $slots = $service->getSlots($tenant->id, $monday->toDateString(), 2);
    $times = collect($slots)->pluck('time')->all();

    expect($times)->not->toContain('11:00');
});

it('rejects a second online booking for the same slot with one table', function () {
    Mail::fake();

    $tenant = setupTenant();

    Table::factory()->create([
        'tenant_id' => $tenant->id,
        'capacity' => 4,
        'status' => TableStatus::Active,
        'is_online_bookable' => true,
    ]);

    $date = Carbon::parse('next monday')->toDateString();
    $payload = [
        'date' => $date,
        'time' => '11:00',
        'persons' => 2,
        'first_name' => 'Max',
        'email' => 'max@example.com',
    ];

    $this->postJson('/api/v1/reservations', $payload, withTenantHeader($tenant))
        ->assertCreated();

    $this->postJson('/api/v1/reservations', [
        ...$payload,
        'email' => 'other@example.com',
    ], withTenantHeader($tenant))
        ->assertStatus(422)
        ->assertJsonPath('success', false);
});

it('builds guest portal links with restaurant slug', function () {
    $tenant = setupTenant();
    $reservation = Reservation::factory()->create([
        'tenant_id' => $tenant->id,
        'token' => '11111111-1111-1111-1111-111111111111',
    ]);

    config(['seatly.guest_portal_url' => 'http://localhost:3000']);

    $helper = new class
    {
        use \App\Mail\Concerns\BookingMailData;

        public function build(Reservation $reservation): array
        {
            return $this->buildBookingData($reservation);
        }
    };

    $data = $helper->build($reservation);

    expect($data['guestUrl'])->toBe(
        'http://localhost:3000/book/'.$tenant->slug.'/reservations/'.$reservation->token,
    );
});

it('allows guests to cancel reservations by token', function () {
    Mail::fake();

    $tenant = setupTenant();
    $reservation = Reservation::factory()->create([
        'tenant_id' => $tenant->id,
        'token' => '11111111-1111-1111-1111-111111111111',
        'status' => ReservationStatus::Pending,
    ]);

    $response = $this->deleteJson(
        '/api/v1/reservations/token/'.$reservation->token,
        [],
        withTenantHeader($tenant),
    );

    $response->assertOk()
        ->assertJsonPath('data.status', 'cancelled');
});

it('registers a new restaurant via onboarding', function () {
    $response = $this->postJson('/api/v1/onboarding/register', [
        'restaurant_name' => 'Neues Restaurant',
        'slug' => 'neues-restaurant',
        'name' => 'Erika Owner',
        'email' => 'owner@example.com',
        'password' => 'password123',
    ]);

    $response->assertCreated()
        ->assertJsonPath('data.tenant.slug', 'neues-restaurant')
        ->assertJsonPath('data.user.role', 'owner');
});
