<?php

use App\Models\RestaurantSettings;
use App\Models\Table;
use App\Models\TableBlock;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

it('lists table blocks for a table', function () {
    $tenant = setupTenant();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    Sanctum::actingAs($user, ['*']);

    $table = Table::factory()->create(['tenant_id' => $tenant->id]);
    $block = TableBlock::factory()->create([
        'tenant_id' => $tenant->id,
        'table_id' => $table->id,
    ]);

    $response = $this->getJson(
        '/api/v1/table-blocks?table_id='.$table->id,
        withTenantHeader($tenant),
    );

    $response->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $block->id);
});

it('creates a table block', function () {
    $tenant = setupTenant();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    Sanctum::actingAs($user, ['*']);

    $table = Table::factory()->create(['tenant_id' => $tenant->id]);
    $start = Carbon::parse('next monday')->setTime(18, 0);
    $end = $start->copy()->addHours(2);

    $response = $this->postJson('/api/v1/table-blocks', [
        'table_id' => $table->id,
        'start_time' => $start->toIso8601String(),
        'end_time' => $end->toIso8601String(),
        'reason' => 'Private Veranstaltung',
    ], withTenantHeader($tenant));

    $response->assertCreated()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.reason', 'Private Veranstaltung');

    expect(TableBlock::query()->count())->toBe(1);
});

it('rejects overlapping table blocks', function () {
    $tenant = setupTenant();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    Sanctum::actingAs($user, ['*']);

    $table = Table::factory()->create(['tenant_id' => $tenant->id]);
    $start = Carbon::parse('next monday')->setTime(18, 0);
    $end = $start->copy()->addHours(2);

    TableBlock::factory()->create([
        'tenant_id' => $tenant->id,
        'table_id' => $table->id,
        'start_time' => $start,
        'end_time' => $end,
    ]);

    $response = $this->postJson('/api/v1/table-blocks', [
        'table_id' => $table->id,
        'start_time' => $start->copy()->addHour()->toIso8601String(),
        'end_time' => $end->copy()->addHour()->toIso8601String(),
    ], withTenantHeader($tenant));

    $response->assertStatus(422)
        ->assertJsonPath('success', false);
});

it('excludes blocked tables from availability slots', function () {
    $tenant = setupTenant();
    $table = Table::factory()->create([
        'tenant_id' => $tenant->id,
        'capacity' => 4,
        'is_online_bookable' => true,
    ]);

    $date = Carbon::parse('next monday');
    $slotStart = $date->copy()->setTime(11, 0);
    $slotEnd = $slotStart->copy()->addMinutes(90);

    TableBlock::factory()->create([
        'tenant_id' => $tenant->id,
        'table_id' => $table->id,
        'start_time' => $slotStart,
        'end_time' => $slotEnd,
    ]);

    $response = $this->getJson(
        '/api/v1/availability?date='.$date->toDateString().'&persons=2',
        withTenantHeader($tenant),
    );

    $response->assertOk()
        ->assertJsonPath('success', true);

    $slots = collect($response->json('data.slots'))->pluck('time');

    expect($slots)->not->toContain('11:00')
        ->and($slots->count())->toBeGreaterThan(0);
});

it('returns public tenant branding by slug', function () {
    Storage::fake('public');

    $tenant = setupTenant();
    $settings = RestaurantSettings::query()->where('tenant_id', $tenant->id)->first();
    $path = 'tenants/'.$tenant->id.'/logo.png';

    Storage::disk('public')->put($path, 'logo');
    $settings->update(['logo_path' => $path]);

    $response = $this->getJson('/api/v1/public/tenants/'.$tenant->slug);

    $response->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.id', $tenant->id)
        ->assertJsonPath('data.slug', $tenant->slug)
        ->assertJsonPath('data.max_party_size', 10)
        ->assertJsonStructure([
            'data' => [
                'allergy_options',
                'logo_url',
            ],
        ]);

    expect($response->json('data.logo_url'))->toContain('/storage/tenants/'.$tenant->id.'/logo.png');
});

it('returns 404 for unknown public tenant slug', function () {
    $response = $this->getJson('/api/v1/public/tenants/unknown-restaurant');

    $response->assertNotFound()
        ->assertJsonPath('success', false);
});
