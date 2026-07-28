<?php

use App\Models\User;
use Laravel\Sanctum\Sanctum;

it('returns extended dashboard stats', function () {
    $tenant = setupTenant();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    Sanctum::actingAs($user, ['*']);

    $response = $this->getJson('/api/v1/dashboard/stats', withTenantHeader($tenant));

    $response->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonStructure([
            'data' => [
                'pending_count',
                'confirmed_today',
                'guests_today',
                'occupied_tables_now',
                'no_show_last_7_days',
                'cancelled_last_7_days',
                'utilization_percent',
                'online_vs_walkin' => ['online', 'walkin'],
            ],
        ]);
});
