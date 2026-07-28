<?php

use App\Mail\BookingRequestRestaurantMail;
use App\Models\RestaurantSettings;
use App\Models\Table;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

it('stores and updates table color', function () {
    $tenant = setupTenant();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    Sanctum::actingAs($user, ['*']);

    $create = $this->postJson('/api/v1/tables', [
        'name' => 'Fensterplatz',
        'capacity' => 4,
        'color' => '#0ea5e9',
    ], withTenantHeader($tenant));

    $create->assertCreated()
        ->assertJsonPath('data.color', '#0ea5e9');

    $tableId = $create->json('data.id');

    $update = $this->patchJson('/api/v1/tables/'.$tableId, [
        'color' => '#ef4444',
    ], withTenantHeader($tenant));

    $update->assertOk()
        ->assertJsonPath('data.color', '#ef4444');

    expect(Table::query()->find($tableId)?->color)->toBe('#ef4444');
});

it('rejects invalid table color', function () {
    $tenant = setupTenant();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    Sanctum::actingAs($user, ['*']);

    $response = $this->postJson('/api/v1/tables', [
        'name' => 'Bar',
        'capacity' => 2,
        'color' => 'blue',
    ], withTenantHeader($tenant));

    $response->assertStatus(422);
});
