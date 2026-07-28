<?php

use App\Enums\ReservationStatus;
use App\Enums\TableStatus;
use App\Models\Reservation;
use App\Models\RestaurantSettings;
use App\Models\Table;
use App\Models\Tenant;
use App\Services\AvailabilityService;
use Carbon\Carbon;

it('returns empty slots when restaurant is closed', function () {
    $tenant = Tenant::factory()->create();
    RestaurantSettings::factory()->create([
        'tenant_id' => $tenant->id,
        'opening_times' => array_merge(
            RestaurantSettings::defaultOpeningTimes(),
            ['sun' => ['open' => '12:00', 'close' => '21:00', 'closed' => true]],
        ),
    ]);

    $service = app(AvailabilityService::class);
    $sunday = Carbon::parse('next sunday')->toDateString();

    expect($service->getSlots($tenant->id, $sunday, 2))->toBe([]);
});

it('returns slots when tables are available', function () {
    $tenant = Tenant::factory()->create();
    RestaurantSettings::factory()->create(['tenant_id' => $tenant->id]);

    Table::factory()->create([
        'tenant_id' => $tenant->id,
        'capacity' => 4,
        'status' => TableStatus::Active,
        'is_online_bookable' => true,
    ]);

    $service = app(AvailabilityService::class);
    $monday = Carbon::parse('next monday')->toDateString();
    $slots = $service->getSlots($tenant->id, $monday, 2);

    expect($slots)->not->toBeEmpty()
        ->and($slots[0])->toHaveKeys(['time', 'available_tables']);
});

it('excludes slots blocked by overlapping reservations', function () {
    $tenant = Tenant::factory()->create();
    $settings = RestaurantSettings::factory()->create(['tenant_id' => $tenant->id]);
    $table = Table::factory()->create([
        'tenant_id' => $tenant->id,
        'capacity' => 4,
        'status' => TableStatus::Active,
    ]);

    $monday = Carbon::parse('next monday');
    $start = $monday->copy()->setTime(11, 0);

    Reservation::factory()->create([
        'tenant_id' => $tenant->id,
        'table_id' => $table->id,
        'start_time' => $start,
        'end_time' => $start->copy()->addMinutes($settings->default_duration),
        'status' => ReservationStatus::Confirmed,
        'persons' => 2,
    ]);

    $service = app(AvailabilityService::class);
    $slots = $service->getSlots($tenant->id, $monday->toDateString(), 2);
    $times = collect($slots)->pluck('time')->all();

    expect($times)->not->toContain('11:00');
});
