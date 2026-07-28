<?php

use App\Enums\ReservationStatus;
use App\Enums\TableStatus;
use App\Jobs\SendStaffPushNotification;
use App\Models\Guest;
use App\Models\Reservation;
use App\Models\Table;
use App\Services\ReservationStaffNotifier;
use Carbon\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;

it('dispatches a staff push job for a new online booking request', function () {
    Queue::fake();

    $tenant = setupTenant();
    $guest = Guest::factory()->create([
        'tenant_id' => $tenant->id,
        'first_name' => 'Max',
    ]);
    $reservation = Reservation::factory()->create([
        'tenant_id' => $tenant->id,
        'guest_id' => $guest->id,
        'status' => ReservationStatus::Pending,
        'persons' => 2,
    ]);
    $guest->update(['reservation_id' => $reservation->id]);

    app(ReservationStaffNotifier::class)->notifyNewRequest($reservation->fresh(['guest']));

    Queue::assertPushed(SendStaffPushNotification::class, function (SendStaffPushNotification $job) use ($tenant, $reservation) {
        return $job->tenantId === $tenant->id
            && $job->payload['title'] === 'Neue Buchungsanfrage'
            && str_contains($job->payload['body'], 'Max')
            && str_contains($job->payload['body'], '2 Pers.')
            && $job->payload['tag'] === 'reservation-request-'.$reservation->id;
    });
});

it('dispatches a staff push job when an online reservation is created via API', function () {
    Mail::fake();
    Queue::fake();

    $tenant = setupTenant();
    Table::factory()->create([
        'tenant_id' => $tenant->id,
        'capacity' => 4,
        'status' => TableStatus::Active,
    ]);

    $date = Carbon::parse('next monday')->toDateString();

    $this->postJson('/api/v1/reservations', [
        'date' => $date,
        'time' => '11:00',
        'persons' => 2,
        'first_name' => 'Max',
        'email' => 'max@example.com',
    ], withTenantHeader($tenant))->assertCreated();

    Queue::assertPushed(SendStaffPushNotification::class, function (SendStaffPushNotification $job) use ($tenant) {
        return $job->tenantId === $tenant->id
            && $job->payload['title'] === 'Neue Buchungsanfrage'
            && str_contains($job->payload['body'], 'Max');
    });
});

it('dispatches a staff push job when a guest cancels by token', function () {
    Mail::fake();
    Queue::fake();

    $tenant = setupTenant();
    $guest = Guest::factory()->create([
        'tenant_id' => $tenant->id,
        'first_name' => 'Anna',
        'email' => 'anna@example.com',
    ]);
    $reservation = Reservation::factory()->create([
        'tenant_id' => $tenant->id,
        'guest_id' => $guest->id,
        'status' => ReservationStatus::Pending,
        'persons' => 3,
        'token' => '33333333-3333-3333-3333-333333333333',
    ]);
    $guest->update(['reservation_id' => $reservation->id]);

    $this->deleteJson(
        '/api/v1/reservations/token/'.$reservation->token,
        [],
        withTenantHeader($tenant),
    )->assertOk();

    Queue::assertPushed(SendStaffPushNotification::class, function (SendStaffPushNotification $job) use ($tenant, $reservation) {
        return $job->tenantId === $tenant->id
            && $job->payload['title'] === 'Reservierung storniert'
            && str_contains($job->payload['body'], 'Anna')
            && $job->payload['tag'] === 'reservation-cancelled-'.$reservation->id;
    });
});
