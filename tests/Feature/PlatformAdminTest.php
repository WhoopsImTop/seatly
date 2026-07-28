<?php

use App\Enums\UserRole;
use App\Models\RestaurantSettings;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;

it('logs in platform admin without a tenant', function () {
    $admin = User::factory()->platformAdmin()->create([
        'email' => 'super@seatly.test',
        'password' => Hash::make('secret123'),
    ]);

    $response = $this->postJson('/api/v1/auth/login', [
        'email' => 'super@seatly.test',
        'password' => 'secret123',
    ]);

    $response->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.user.role', UserRole::PlatformAdmin->value)
        ->assertJsonPath('data.tenant', null)
        ->assertJsonStructure(['data' => ['token', 'user']]);

    expect($admin->fresh()->tokens)->not->toBeEmpty();
});

it('allows platform admin to logout without tenant header', function () {
    $admin = User::factory()->platformAdmin()->create();

    Sanctum::actingAs($admin, ['platform:admin']);

    $this->postJson('/api/v1/auth/logout')
        ->assertOk()
        ->assertJsonPath('success', true);
});

it('forbids tenant users from platform routes', function () {
    $tenant = setupTenant();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);

    Sanctum::actingAs($user, ['*']);

    $this->getJson('/api/v1/platform/tenants')
        ->assertForbidden()
        ->assertJsonPath('success', false);
});

it('allows platform admin to access tenant settings with X-Tenant-ID', function () {
    $tenant = setupTenant();
    $admin = User::factory()->platformAdmin()->create();

    Sanctum::actingAs($admin, ['platform:admin']);

    $this->getJson('/api/v1/settings', withTenantHeader($tenant))
        ->assertOk()
        ->assertJsonPath('success', true);
});

it('still forbids tenant owners from other tenants', function () {
    $tenantA = setupTenant();
    $tenantB = setupTenant();
    $user = User::factory()->create(['tenant_id' => $tenantA->id]);

    Sanctum::actingAs($user, ['*']);

    $this->getJson('/api/v1/settings', withTenantHeader($tenantB))
        ->assertForbidden();
});

it('allows platform admin to open inactive tenant dashboard apis', function () {
    $tenant = setupTenant();
    $tenant->update(['is_active' => false]);
    $admin = User::factory()->platformAdmin()->create();

    Sanctum::actingAs($admin, ['platform:admin']);

    $this->getJson('/api/v1/settings', withTenantHeader($tenant))
        ->assertOk()
        ->assertJsonPath('success', true);
});

it('creates missing settings when platform admin enters a tenant', function () {
    $tenant = Tenant::factory()->create();
    $admin = User::factory()->platformAdmin()->create();

    expect(RestaurantSettings::withoutGlobalScopes()->where('tenant_id', $tenant->id)->exists())->toBeFalse();

    Sanctum::actingAs($admin, ['platform:admin']);

    $this->postJson("/api/v1/platform/tenants/{$tenant->id}/enter")
        ->assertOk();

    expect(RestaurantSettings::withoutGlobalScopes()->where('tenant_id', $tenant->id)->exists())->toBeTrue();
});
