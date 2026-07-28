<?php

use App\Enums\UserRole;
use App\Models\PlatformAuditLog;
use App\Models\RestaurantSettings;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;

it('lists tenants for platform admin', function () {
    $tenant = setupTenant();
    $admin = User::factory()->platformAdmin()->create();

    Sanctum::actingAs($admin, ['platform:admin']);

    $this->getJson('/api/v1/platform/tenants')
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonFragment(['id' => $tenant->id, 'slug' => $tenant->slug]);
});

it('searches tenants by name', function () {
    $match = Tenant::factory()->create(['name' => 'Alpha Bistro', 'slug' => 'alpha-bistro']);
    RestaurantSettings::factory()->create(['tenant_id' => $match->id]);
    $other = setupTenant();
    $admin = User::factory()->platformAdmin()->create();

    Sanctum::actingAs($admin, ['platform:admin']);

    $response = $this->getJson('/api/v1/platform/tenants?q=Alpha');

    $response->assertOk();
    $ids = collect($response->json('data.data'))->pluck('id');
    expect($ids)->toContain($match->id)->not->toContain($other->id);
});

it('creates a tenant with owner', function () {
    $admin = User::factory()->platformAdmin()->create();

    Sanctum::actingAs($admin, ['platform:admin']);

    $response = $this->postJson('/api/v1/platform/tenants', [
        'restaurant_name' => 'Support Cafe',
        'slug' => 'support-cafe',
        'name' => 'Owner Name',
        'email' => 'owner@support-cafe.test',
        'password' => 'password123',
    ]);

    $response->assertCreated()
        ->assertJsonPath('data.tenant.slug', 'support-cafe')
        ->assertJsonPath('data.user.email', 'owner@support-cafe.test')
        ->assertJsonPath('data.user.role', UserRole::Owner->value);

    expect(Tenant::query()->where('slug', 'support-cafe')->exists())->toBeTrue()
        ->and(User::query()->where('email', 'owner@support-cafe.test')->exists())->toBeTrue()
        ->and(PlatformAuditLog::query()->where('action', 'tenant.created')->exists())->toBeTrue();
});

it('deactivates a tenant', function () {
    $tenant = setupTenant();
    $admin = User::factory()->platformAdmin()->create();

    Sanctum::actingAs($admin, ['platform:admin']);

    $this->patchJson("/api/v1/platform/tenants/{$tenant->id}", [
        'is_active' => false,
    ])
        ->assertOk()
        ->assertJsonPath('data.is_active', false);

    expect($tenant->fresh()->is_active)->toBeFalse()
        ->and(PlatformAuditLog::query()->where('action', 'tenant.updated')->exists())->toBeTrue();
});

it('lists tenant users', function () {
    $tenant = setupTenant();
    $owner = User::factory()->create([
        'tenant_id' => $tenant->id,
        'email' => 'owner@list.test',
        'role' => UserRole::Owner,
    ]);
    $admin = User::factory()->platformAdmin()->create();

    Sanctum::actingAs($admin, ['platform:admin']);

    $this->getJson("/api/v1/platform/tenants/{$tenant->id}/users")
        ->assertOk()
        ->assertJsonFragment(['id' => $owner->id, 'email' => 'owner@list.test']);
});

it('resets a tenant user password', function () {
    $tenant = setupTenant();
    $owner = User::factory()->create([
        'tenant_id' => $tenant->id,
        'password' => Hash::make('old-password'),
    ]);
    $owner->createToken('admin');
    $admin = User::factory()->platformAdmin()->create();

    Sanctum::actingAs($admin, ['platform:admin']);

    $this->postJson("/api/v1/platform/tenants/{$tenant->id}/users/{$owner->id}/reset-password", [
        'password' => 'new-password-123',
    ])
        ->assertOk()
        ->assertJsonPath('data.id', $owner->id);

    expect(Hash::check('new-password-123', $owner->fresh()->password))->toBeTrue()
        ->and($owner->fresh()->tokens)->toBeEmpty()
        ->and(PlatformAuditLog::query()->where('action', 'tenant.user.password_reset')->exists())->toBeTrue();
});

it('logs tenant enter for support mode', function () {
    $tenant = setupTenant();
    $admin = User::factory()->platformAdmin()->create();

    Sanctum::actingAs($admin, ['platform:admin']);

    $this->postJson("/api/v1/platform/tenants/{$tenant->id}/enter")
        ->assertOk()
        ->assertJsonPath('data.id', $tenant->id);

    expect(PlatformAuditLog::query()->where('action', 'tenant.entered')->where('tenant_id', $tenant->id)->exists())->toBeTrue();
});

it('updates a tenant user name and role', function () {
    $tenant = setupTenant();
    $user = User::factory()->create([
        'tenant_id' => $tenant->id,
        'role' => UserRole::Owner,
    ]);
    $admin = User::factory()->platformAdmin()->create();

    Sanctum::actingAs($admin, ['platform:admin']);

    $this->patchJson("/api/v1/platform/tenants/{$tenant->id}/users/{$user->id}", [
        'name' => 'Updated Staff',
        'role' => UserRole::Staff->value,
    ])
        ->assertOk()
        ->assertJsonPath('data.name', 'Updated Staff')
        ->assertJsonPath('data.role', UserRole::Staff->value);
});
