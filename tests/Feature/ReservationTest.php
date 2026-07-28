<?php

use App\Enums\ReservationStatus;
use App\Enums\TableStatus;
use App\Mail\BookingConfirmedMail;
use App\Mail\BookingRequestMail;
use App\Models\Guest;
use App\Models\Reservation;
use App\Models\Table;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;

it('creates a pending online reservation', function () {
    Mail::fake();

    $tenant = setupTenant();
    Table::factory()->create([
        'tenant_id' => $tenant->id,
        'capacity' => 4,
        'status' => TableStatus::Active,
    ]);

    $date = Carbon::parse('next monday')->toDateString();

    $response = $this->postJson('/api/v1/reservations', [
        'date' => $date,
        'time' => '11:00',
        'persons' => 2,
        'first_name' => 'Max',
        'email' => 'max@example.com',
        'allergy_selections' => ['Gluten', 'Nüsse'],
        'allergies' => 'Kiwi',
    ], withTenantHeader($tenant));

    $response->assertCreated()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.status', 'pending');

    Mail::assertSent(BookingRequestMail::class);

    expect(Reservation::query()->count())->toBe(1)
        ->and(Guest::query()->count())->toBe(1)
        ->and(Guest::query()->first()->allergies)->toBe('Gluten, Nüsse, Kiwi');
});

it('shows reservation by token', function () {
    $tenant = setupTenant();
    $reservation = Reservation::factory()->create([
        'tenant_id' => $tenant->id,
        'token' => '11111111-1111-1111-1111-111111111111',
    ]);

    $response = $this->getJson(
        '/api/v1/reservations/token/'.$reservation->token,
        withTenantHeader($tenant),
    );

    $response->assertOk()
        ->assertJsonPath('data.id', $reservation->id);
});

it('confirms reservation and assigns table', function () {
    Mail::fake();

    $tenant = setupTenant();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    Sanctum::actingAs($user, ['*']);

    $table = Table::factory()->create([
        'tenant_id' => $tenant->id,
        'capacity' => 4,
        'status' => TableStatus::Active,
    ]);

    $start = Carbon::parse('next monday')->setTime(18, 0);
    $guest = Guest::factory()->create([
        'tenant_id' => $tenant->id,
        'email' => 'guest@example.com',
    ]);
    $reservation = Reservation::factory()->create([
        'tenant_id' => $tenant->id,
        'guest_id' => $guest->id,
        'persons' => 2,
        'start_time' => $start,
        'end_time' => $start->copy()->addMinutes(90),
        'status' => ReservationStatus::Pending,
    ]);
    $guest->update(['reservation_id' => $reservation->id]);

    $response = $this->patchJson(
        '/api/v1/reservations/'.$reservation->id.'/confirm',
        [],
        withTenantHeader($tenant),
    );

    $response->assertOk()
        ->assertJsonPath('data.status', 'confirmed')
        ->assertJsonPath('data.table_id', $table->id);

    Mail::assertSent(BookingConfirmedMail::class);
});

it('creates walk-in reservation as confirmed', function () {
    $tenant = setupTenant();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    Sanctum::actingAs($user, ['*']);

    $response = $this->postJson('/api/v1/reservations/walkin', [
        'persons' => 3,
    ], withTenantHeader($tenant));

    $response->assertCreated()
        ->assertJsonPath('data.status', 'confirmed')
        ->assertJsonPath('data.source', 'walkin');
});

it('records history when reservation status changes', function () {
    Mail::fake();

    $tenant = setupTenant();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    Sanctum::actingAs($user, ['*']);

    $reservation = Reservation::factory()->create([
        'tenant_id' => $tenant->id,
        'status' => ReservationStatus::Pending,
    ]);

    $this->patchJson(
        '/api/v1/reservations/'.$reservation->id,
        ['status' => 'cancelled'],
        withTenantHeader($tenant),
    )->assertOk();

    expect($reservation->fresh()->histories)->toHaveCount(1)
        ->and($reservation->histories->first()->old_status)->toBe('pending')
        ->and($reservation->histories->first()->new_status)->toBe('cancelled');
});

it('creates walk-in reservation with custom start time', function () {
    $tenant = setupTenant();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    Sanctum::actingAs($user, ['*']);

    $table = Table::factory()->create([
        'tenant_id' => $tenant->id,
        'capacity' => 4,
        'status' => TableStatus::Active,
    ]);

    $start = Carbon::parse('next monday')->setTime(18, 0);

    $response = $this->postJson('/api/v1/reservations/walkin', [
        'persons' => 2,
        'table_id' => $table->id,
        'start_time' => $start->toIso8601String(),
    ], withTenantHeader($tenant));

    $response->assertCreated()
        ->assertJsonPath('data.status', 'confirmed')
        ->assertJsonPath('data.table_id', $table->id);

    $reservation = Reservation::query()->first();

    expect($reservation)->not->toBeNull()
        ->and($reservation->start_time->equalTo($start))->toBeTrue();
});

it('creates walk-in reservation with UTC ISO start time', function () {
    $tenant = setupTenant();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    Sanctum::actingAs($user, ['*']);

    $table = Table::factory()->create([
        'tenant_id' => $tenant->id,
        'capacity' => 4,
        'status' => TableStatus::Active,
    ]);

    $start = Carbon::parse('next monday', 'Europe/Berlin')->setTime(17, 0);

    $response = $this->postJson('/api/v1/reservations/walkin', [
        'persons' => 2,
        'table_id' => $table->id,
        'start_time' => $start->utc()->toIso8601String(),
    ], withTenantHeader($tenant));

    $response->assertCreated();

    $reservation = Reservation::query()->first();

    expect($reservation->start_time->equalTo($start))->toBeTrue();
});

it('creates walk-in reservation with custom duration', function () {
    $tenant = setupTenant();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    Sanctum::actingAs($user, ['*']);

    $table = Table::factory()->create([
        'tenant_id' => $tenant->id,
        'capacity' => 4,
        'status' => TableStatus::Active,
    ]);

    $start = Carbon::parse('next monday')->setTime(18, 0);

    $response = $this->postJson('/api/v1/reservations/walkin', [
        'persons' => 2,
        'table_id' => $table->id,
        'start_time' => $start->toIso8601String(),
        'duration_minutes' => 120,
    ], withTenantHeader($tenant));

    $response->assertCreated();

    $reservation = Reservation::query()->first();

    expect($reservation->start_time->equalTo($start))->toBeTrue()
        ->and($reservation->end_time->equalTo($start->copy()->addMinutes(120)))->toBeTrue();
});

it('moves reservation and recalculates end time', function () {
    $tenant = setupTenant();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    Sanctum::actingAs($user, ['*']);

    $table = Table::factory()->create([
        'tenant_id' => $tenant->id,
        'capacity' => 4,
        'status' => TableStatus::Active,
    ]);

    $start = Carbon::parse('next monday')->setTime(18, 0);
    $reservation = Reservation::factory()->create([
        'tenant_id' => $tenant->id,
        'table_id' => $table->id,
        'persons' => 2,
        'start_time' => $start,
        'end_time' => $start->copy()->addMinutes(90),
        'status' => ReservationStatus::Confirmed,
    ]);

    $newStart = $start->copy()->addHours(2);

    $response = $this->patchJson(
        '/api/v1/reservations/'.$reservation->id,
        ['start_time' => $newStart->toIso8601String()],
        withTenantHeader($tenant),
    );

    $response->assertOk();

    $reservation->refresh();

    expect($reservation->start_time->equalTo($newStart))->toBeTrue()
        ->and($reservation->end_time->equalTo($newStart->copy()->addMinutes(90)))->toBeTrue();
});

it('extends reservation duration without changing start time', function () {
    $tenant = setupTenant();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    Sanctum::actingAs($user, ['*']);

    $table = Table::factory()->create([
        'tenant_id' => $tenant->id,
        'capacity' => 4,
        'status' => TableStatus::Active,
    ]);

    $start = Carbon::parse('next monday')->setTime(18, 0);
    $reservation = Reservation::factory()->create([
        'tenant_id' => $tenant->id,
        'table_id' => $table->id,
        'persons' => 2,
        'start_time' => $start,
        'end_time' => $start->copy()->addMinutes(90),
        'status' => ReservationStatus::Confirmed,
    ]);

    $response = $this->patchJson(
        '/api/v1/reservations/'.$reservation->id,
        ['duration_minutes' => 150],
        withTenantHeader($tenant),
    );

    $response->assertOk();

    $reservation->refresh();

    expect($reservation->start_time->equalTo($start))->toBeTrue()
        ->and($reservation->end_time->equalTo($start->copy()->addMinutes(150)))->toBeTrue();
});

it('rejects extend when table is already booked in the longer slot', function () {
    $tenant = setupTenant();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    Sanctum::actingAs($user, ['*']);

    $table = Table::factory()->create([
        'tenant_id' => $tenant->id,
        'capacity' => 4,
        'status' => TableStatus::Active,
    ]);

    $start = Carbon::parse('next monday')->setTime(18, 0);

    Reservation::factory()->create([
        'tenant_id' => $tenant->id,
        'table_id' => $table->id,
        'persons' => 2,
        'start_time' => $start->copy()->addMinutes(120),
        'end_time' => $start->copy()->addMinutes(210),
        'status' => ReservationStatus::Confirmed,
    ]);

    $extending = Reservation::factory()->create([
        'tenant_id' => $tenant->id,
        'table_id' => $table->id,
        'persons' => 2,
        'start_time' => $start,
        'end_time' => $start->copy()->addMinutes(90),
        'status' => ReservationStatus::Confirmed,
    ]);

    $this->patchJson(
        '/api/v1/reservations/'.$extending->id,
        ['duration_minutes' => 150],
        withTenantHeader($tenant),
    )
        ->assertUnprocessable()
        ->assertJsonPath('message', 'Der Tisch ist zu diesem Zeitpunkt bereits belegt');
});

it('rejects move when table is already booked', function () {
    $tenant = setupTenant();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    Sanctum::actingAs($user, ['*']);

    $table = Table::factory()->create([
        'tenant_id' => $tenant->id,
        'capacity' => 4,
        'status' => TableStatus::Active,
    ]);

    $start = Carbon::parse('next monday')->setTime(18, 0);

    Reservation::factory()->create([
        'tenant_id' => $tenant->id,
        'table_id' => $table->id,
        'persons' => 2,
        'start_time' => $start,
        'end_time' => $start->copy()->addMinutes(90),
        'status' => ReservationStatus::Confirmed,
    ]);

    $moving = Reservation::factory()->create([
        'tenant_id' => $tenant->id,
        'table_id' => $table->id,
        'persons' => 2,
        'start_time' => $start->copy()->addHours(4),
        'end_time' => $start->copy()->addHours(4)->addMinutes(90),
        'status' => ReservationStatus::Confirmed,
    ]);

    $this->patchJson(
        '/api/v1/reservations/'.$moving->id,
        ['start_time' => $start->toIso8601String()],
        withTenantHeader($tenant),
    )
        ->assertUnprocessable()
        ->assertJsonPath('message', 'Der Tisch ist zu diesem Zeitpunkt bereits belegt');
});

it('reactivates cancelled reservation as confirmed', function () {
    $tenant = setupTenant();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    Sanctum::actingAs($user, ['*']);

    $table = Table::factory()->create([
        'tenant_id' => $tenant->id,
        'capacity' => 4,
        'status' => TableStatus::Active,
    ]);

    $start = Carbon::parse('next monday')->setTime(18, 0);
    $reservation = Reservation::factory()->create([
        'tenant_id' => $tenant->id,
        'table_id' => $table->id,
        'persons' => 2,
        'start_time' => $start,
        'end_time' => $start->copy()->addMinutes(90),
        'status' => ReservationStatus::Cancelled,
    ]);

    $this->patchJson(
        '/api/v1/reservations/'.$reservation->id,
        ['status' => 'confirmed'],
        withTenantHeader($tenant),
    )
        ->assertOk()
        ->assertJsonPath('data.status', 'confirmed');
});

it('filters reservations by pending status', function () {
    $tenant = setupTenant();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    Sanctum::actingAs($user, ['*']);

    $start = Carbon::parse('next monday')->setTime(18, 0);

    Reservation::factory()->create([
        'tenant_id' => $tenant->id,
        'start_time' => $start,
        'end_time' => $start->copy()->addMinutes(90),
        'status' => ReservationStatus::Pending,
    ]);

    Reservation::factory()->create([
        'tenant_id' => $tenant->id,
        'start_time' => $start->copy()->addHour(),
        'end_time' => $start->copy()->addHour()->addMinutes(90),
        'status' => ReservationStatus::Confirmed,
    ]);

    $response = $this->getJson(
        '/api/v1/reservations?status=pending',
        withTenantHeader($tenant),
    );

    $response->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.status', 'pending');
});

it('updates guest contact details for an existing reservation', function () {
    $tenant = setupTenant();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    $table = Table::factory()->create(['tenant_id' => $tenant->id]);

    Sanctum::actingAs($user);

    $reservation = Reservation::factory()->create([
        'tenant_id' => $tenant->id,
        'table_id' => $table->id,
        'status' => ReservationStatus::Confirmed,
        'guest_id' => null,
    ]);

    $response = $this->patchJson(
        '/api/v1/reservations/'.$reservation->id.'/guest',
        [
            'first_name' => 'Anna',
            'last_name' => 'Schmidt',
            'email' => 'anna@example.com',
            'phone' => '+49123456789',
            'allergy_selections' => ['Gluten'],
            'allergies' => 'Kiwi',
        ],
        withTenantHeader($tenant),
    );

    $response->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.guest.first_name', 'Anna')
        ->assertJsonPath('data.guest.email', 'anna@example.com')
        ->assertJsonPath('data.guest.allergies', 'Gluten, Kiwi');

    expect($reservation->fresh()->guest)->not->toBeNull();
});

it('updates guest contact details when guest already exists', function () {
    $tenant = setupTenant();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);

    Sanctum::actingAs($user);

    $guest = Guest::factory()->create([
        'tenant_id' => $tenant->id,
        'first_name' => 'Max',
        'email' => 'max@example.com',
    ]);

    $reservation = Reservation::factory()->create([
        'tenant_id' => $tenant->id,
        'guest_id' => $guest->id,
        'status' => ReservationStatus::Confirmed,
    ]);

    $response = $this->patchJson(
        '/api/v1/reservations/'.$reservation->id.'/guest',
        [
            'first_name' => 'Maximilian',
            'email' => 'maximilian@example.com',
            'phone' => '030123456',
        ],
        withTenantHeader($tenant),
    );

    $response->assertOk()
        ->assertJsonPath('data.guest.first_name', 'Maximilian')
        ->assertJsonPath('data.guest.phone', '030123456');

    expect($guest->fresh()->first_name)->toBe('Maximilian');
});
