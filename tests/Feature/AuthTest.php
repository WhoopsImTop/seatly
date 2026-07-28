<?php

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;

it('logs in admin with email and password only', function () {
    $tenant = setupTenant();
    $user = User::factory()->create([
        'tenant_id' => $tenant->id,
        'email' => 'admin@test.com',
        'password' => Hash::make('secret'),
    ]);

    $response = $this->postJson('/api/v1/auth/login', [
        'email' => 'admin@test.com',
        'password' => 'secret',
    ]);

    $response->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonStructure(['data' => ['token', 'user', 'tenant' => ['id', 'name', 'slug']]])
        ->assertJsonPath('data.tenant.id', $tenant->id);

    expect($user->tokens)->not->toBeEmpty();
});

it('rejects login when multiple tenants share the same email and password', function () {
    $tenantA = setupTenant();
    $tenantB = setupTenant();

    User::factory()->create([
        'tenant_id' => $tenantA->id,
        'email' => 'shared@test.com',
        'password' => Hash::make('secret'),
    ]);

    User::factory()->create([
        'tenant_id' => $tenantB->id,
        'email' => 'shared@test.com',
        'password' => Hash::make('secret'),
    ]);

    $response = $this->postJson('/api/v1/auth/login', [
        'email' => 'shared@test.com',
        'password' => 'secret',
    ]);

    $response->assertUnprocessable()
        ->assertJsonValidationErrors(['email']);
});

it('returns 403 when admin token is used for another tenant', function () {
    $tenantA = setupTenant();
    $tenantB = setupTenant();

    $user = User::factory()->create(['tenant_id' => $tenantA->id]);

    Sanctum::actingAs($user, ['*']);

    $response = $this->getJson('/api/v1/settings', withTenantHeader($tenantB));

    $response->assertStatus(403)
        ->assertJson(['success' => false, 'message' => 'Forbidden']);
});

it('allows admin access with matching tenant', function () {
    $tenant = setupTenant();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);

    Sanctum::actingAs($user, ['*']);

    $response = $this->getJson('/api/v1/settings', withTenantHeader($tenant));

    $response->assertOk()
        ->assertJsonPath('success', true);
});
