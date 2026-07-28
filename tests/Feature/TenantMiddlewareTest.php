<?php

use App\Models\Tenant;

it('returns 400 when X-Tenant-ID header is missing', function () {
    $response = $this->getJson('/api/v1/availability?date=2026-12-01&persons=2');

    $response->assertStatus(400)
        ->assertJson(['success' => false, 'message' => 'Missing X-Tenant-ID header']);
});

it('returns 404 for unknown tenant', function () {
    $response = $this->getJson('/api/v1/availability?date=2026-12-01&persons=2', [
        'X-Tenant-ID' => '00000000-0000-0000-0000-000000000000',
    ]);

    $response->assertStatus(404)
        ->assertJson(['success' => false, 'message' => 'Not found']);
});

it('allows requests for active tenants', function () {
    $tenant = setupTenant();

    $response = $this->getJson('/api/v1/availability?date='.now()->addDay()->toDateString().'&persons=2', withTenantHeader($tenant));

    $response->assertOk()
        ->assertJson(['success' => true]);
});
