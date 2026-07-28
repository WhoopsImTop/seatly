<?php

use App\Enums\ReservationStatus;
use App\Enums\TableStatus;
use App\Mail\BookingCancelledMail;
use App\Mail\BookingConfirmedMail;
use App\Mail\BookingRejectedMail;
use App\Mail\BookingReminderMail;
use App\Mail\BookingRequestMail;
use App\Mail\BookingRequestRestaurantMail;
use App\Models\Guest;
use App\Models\Reservation;
use App\Models\RestaurantSettings;
use App\Models\Table;
use App\Models\User;
use App\Support\ReservationIcal;
use Carbon\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;

it('sends rejection mail when admin cancels a pending reservation', function () {
    Mail::fake();

    $tenant = setupTenant();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    Sanctum::actingAs($user, ['*']);

    $guest = Guest::factory()->create([
        'tenant_id' => $tenant->id,
        'email' => 'guest@example.com',
    ]);
    $reservation = Reservation::factory()->create([
        'tenant_id' => $tenant->id,
        'guest_id' => $guest->id,
        'status' => ReservationStatus::Pending,
    ]);
    $guest->update(['reservation_id' => $reservation->id]);

    $this->deleteJson(
        '/api/v1/reservations/'.$reservation->id,
        [],
        withTenantHeader($tenant),
    )->assertOk();

    Mail::assertSent(BookingRejectedMail::class);
    Mail::assertNotSent(BookingCancelledMail::class);
});

it('sends cancellation mail when admin cancels a confirmed reservation', function () {
    Mail::fake();

    $tenant = setupTenant();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    Sanctum::actingAs($user, ['*']);

    $guest = Guest::factory()->create([
        'tenant_id' => $tenant->id,
        'email' => 'guest@example.com',
    ]);
    $reservation = Reservation::factory()->create([
        'tenant_id' => $tenant->id,
        'guest_id' => $guest->id,
        'status' => ReservationStatus::Confirmed,
    ]);
    $guest->update(['reservation_id' => $reservation->id]);

    $this->deleteJson(
        '/api/v1/reservations/'.$reservation->id,
        [],
        withTenantHeader($tenant),
    )->assertOk();

    Mail::assertSent(BookingCancelledMail::class);
    Mail::assertNotSent(BookingRejectedMail::class);
});

it('sends cancellation mail when guest cancels by token', function () {
    Mail::fake();

    $tenant = setupTenant();
    $guest = Guest::factory()->create([
        'tenant_id' => $tenant->id,
        'email' => 'guest@example.com',
    ]);
    $reservation = Reservation::factory()->create([
        'tenant_id' => $tenant->id,
        'guest_id' => $guest->id,
        'status' => ReservationStatus::Pending,
        'token' => '22222222-2222-2222-2222-222222222222',
    ]);
    $guest->update(['reservation_id' => $reservation->id]);

    $this->deleteJson(
        '/api/v1/reservations/token/'.$reservation->token,
        [],
        withTenantHeader($tenant),
    )->assertOk();

    Mail::assertSent(BookingCancelledMail::class);
    Mail::assertNotSent(BookingRejectedMail::class);
});

it('sends rejection mail when admin updates pending reservation to cancelled', function () {
    Mail::fake();

    $tenant = setupTenant();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    Sanctum::actingAs($user, ['*']);

    $guest = Guest::factory()->create([
        'tenant_id' => $tenant->id,
        'email' => 'guest@example.com',
    ]);
    $reservation = Reservation::factory()->create([
        'tenant_id' => $tenant->id,
        'guest_id' => $guest->id,
        'status' => ReservationStatus::Pending,
    ]);
    $guest->update(['reservation_id' => $reservation->id]);

    $this->patchJson(
        '/api/v1/reservations/'.$reservation->id,
        ['status' => 'cancelled'],
        withTenantHeader($tenant),
    )->assertOk();

    Mail::assertSent(BookingRejectedMail::class);
});

it('sends confirmation mail when admin reactivates a cancelled reservation', function () {
    Mail::fake();

    $tenant = setupTenant();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    Sanctum::actingAs($user, ['*']);

    Table::factory()->create([
        'tenant_id' => $tenant->id,
        'capacity' => 4,
        'status' => TableStatus::Active,
    ]);

    $guest = Guest::factory()->create([
        'tenant_id' => $tenant->id,
        'email' => 'guest@example.com',
    ]);
    $reservation = Reservation::factory()->create([
        'tenant_id' => $tenant->id,
        'guest_id' => $guest->id,
        'status' => ReservationStatus::Cancelled,
    ]);
    $guest->update(['reservation_id' => $reservation->id]);

    $this->patchJson(
        '/api/v1/reservations/'.$reservation->id,
        ['status' => 'confirmed'],
        withTenantHeader($tenant),
    )->assertOk();

    Mail::assertSent(BookingConfirmedMail::class);
});

it('does not send mail when reservation is marked as no show', function () {
    Mail::fake();

    $tenant = setupTenant();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    Sanctum::actingAs($user, ['*']);

    $guest = Guest::factory()->create([
        'tenant_id' => $tenant->id,
        'email' => 'guest@example.com',
    ]);
    $start = Carbon::parse('next monday')->setTime(18, 0);
    $reservation = Reservation::factory()->create([
        'tenant_id' => $tenant->id,
        'guest_id' => $guest->id,
        'status' => ReservationStatus::Confirmed,
        'start_time' => $start,
        'end_time' => $start->copy()->addMinutes(90),
    ]);
    $guest->update(['reservation_id' => $reservation->id]);

    $this->patchJson(
        '/api/v1/reservations/'.$reservation->id,
        ['status' => 'no_show'],
        withTenantHeader($tenant),
    )->assertOk();

    Mail::assertNothingSent();
});

it('sends reminder mail for upcoming confirmed reservations', function () {
    Mail::fake();

    $tenant = setupTenant();
    RestaurantSettings::query()
        ->where('tenant_id', $tenant->id)
        ->update([
            'reminder_enabled' => true,
            'reminder_hours_before' => 24,
        ]);

    $guest = Guest::factory()->create([
        'tenant_id' => $tenant->id,
        'email' => 'guest@example.com',
    ]);
    $start = now()->addHours(24);
    $reservation = Reservation::factory()->create([
        'tenant_id' => $tenant->id,
        'guest_id' => $guest->id,
        'status' => ReservationStatus::Confirmed,
        'start_time' => $start,
        'end_time' => $start->copy()->addMinutes(90),
        'reminder_sent' => false,
    ]);
    $guest->update(['reservation_id' => $reservation->id]);

    Artisan::call('bookings:send-reminders');

    Mail::assertSent(BookingReminderMail::class);
    expect($reservation->fresh()->reminder_sent)->toBeTrue();
});

it('still sends request mail when online reservation is created', function () {
    Mail::fake();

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

    Mail::assertSent(BookingRequestMail::class);
});

it('sends restaurant notification mail when notification email is configured', function () {
    Mail::fake();

    $tenant = setupTenant();
    RestaurantSettings::query()
        ->where('tenant_id', $tenant->id)
        ->update(['notification_email' => 'kitchen@example.com']);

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

    Mail::assertSent(BookingRequestMail::class);
    Mail::assertSent(BookingRequestRestaurantMail::class, function (BookingRequestRestaurantMail $mail) {
        return $mail->hasTo('kitchen@example.com');
    });
});

it('does not send restaurant notification mail without notification email', function () {
    Mail::fake();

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

    Mail::assertSent(BookingRequestMail::class);
    Mail::assertNotSent(BookingRequestRestaurantMail::class);
});

it('uses restaurant display name as guest mail sender name', function () {
    $tenant = setupTenant();
    RestaurantSettings::query()
        ->where('tenant_id', $tenant->id)
        ->update(['display_name' => 'Bistro Nord']);

    $guest = Guest::factory()->create(['tenant_id' => $tenant->id]);
    $reservation = Reservation::factory()->create([
        'tenant_id' => $tenant->id,
        'guest_id' => $guest->id,
        'status' => ReservationStatus::Confirmed,
    ]);

    $mail = new BookingConfirmedMail($reservation);
    $from = $mail->envelope()->from;

    expect($from->name)->toBe('Bistro Nord')
        ->and($from->address)->toBe(config('mail.from.address'));
});

it('includes absolute logo url in booking mail data', function () {
    $tenant = setupTenant();
    RestaurantSettings::query()
        ->where('tenant_id', $tenant->id)
        ->update([
            'display_name' => 'Bistro Nord',
            'logo_path' => 'logos/test.png',
        ]);

    $guest = Guest::factory()->create(['tenant_id' => $tenant->id]);
    $reservation = Reservation::factory()->create([
        'tenant_id' => $tenant->id,
        'guest_id' => $guest->id,
    ]);

    $mail = new BookingConfirmedMail($reservation);
    $logoUrl = $mail->content()->with['logoUrl'];

    expect($logoUrl)->toBe(rtrim(config('app.url'), '/').'/storage/logos/test.png');
});

it('attaches ical file to confirmation mail', function () {
    $tenant = setupTenant();
    $guest = Guest::factory()->create(['tenant_id' => $tenant->id]);
    $reservation = Reservation::factory()->create([
        'tenant_id' => $tenant->id,
        'guest_id' => $guest->id,
        'status' => ReservationStatus::Confirmed,
        'token' => '33333333-3333-3333-3333-333333333333',
    ]);

    $mail = new BookingConfirmedMail($reservation);
    $attachments = $mail->attachments();

    expect($attachments)->toHaveCount(1)
        ->and($attachments[0]->mime)->toBe('text/calendar')
        ->and($attachments[0]->as)->toBe('reservierung.ics');
});

it('generates reservation ical with booking details', function () {
    $tenant = setupTenant();
    RestaurantSettings::query()
        ->where('tenant_id', $tenant->id)
        ->update([
            'display_name' => 'Bistro Nord',
            'address' => 'Hauptstraße 1, Berlin',
        ]);

    $table = Table::factory()->create([
        'tenant_id' => $tenant->id,
        'name' => 'Fenster 3',
    ]);

    $start = Carbon::parse('next monday')->setTime(19, 0);
    $guest = Guest::factory()->create(['tenant_id' => $tenant->id]);
    $reservation = Reservation::factory()->create([
        'tenant_id' => $tenant->id,
        'guest_id' => $guest->id,
        'table_id' => $table->id,
        'persons' => 4,
        'start_time' => $start,
        'end_time' => $start->copy()->addMinutes(90),
        'token' => '44444444-4444-4444-4444-444444444444',
    ]);

    $ics = ReservationIcal::forReservation($reservation);

    expect($ics)->toContain('BEGIN:VCALENDAR')
        ->and($ics)->toContain('UID:reservation-44444444-4444-4444-4444-444444444444@seatly')
        ->and($ics)->toContain('SUMMARY:Reservierung bei Bistro Nord')
        ->and($ics)->toContain('LOCATION:Hauptstraße 1\, Berlin')
        ->and($ics)->toContain('Tisch: Fenster 3');
});
