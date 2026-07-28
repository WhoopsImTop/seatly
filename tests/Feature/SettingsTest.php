<?php

use App\Models\RestaurantSettings;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

it('returns restaurant settings for admin', function () {
    $tenant = setupTenant();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);

    Sanctum::actingAs($user);

    $response = $this->getJson('/api/v1/settings', withTenantHeader($tenant));

    $response->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonStructure([
            'data' => [
                'display_name',
                'address',
                'contact_email',
                'contact_phone',
                'notification_email',
                'default_duration',
                'turnover_time',
                'reminder_enabled',
                'reminder_hours_before',
                'opening_times',
                'primary_color',
                'max_party_size',
                'logo_url',
                'allergy_options',
            ],
        ]);
});

it('updates restaurant settings', function () {
    $tenant = setupTenant();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);

    Sanctum::actingAs($user);

    $response = $this->patchJson('/api/v1/settings', [
        'default_duration' => 120,
        'turnover_time' => 20,
        'reminder_enabled' => false,
        'reminder_hours_before' => 48,
        'primary_color' => '#1a2b3c',
        'max_party_size' => 8,
        'opening_times' => [
            'mon' => ['open' => '10:00', 'close' => '21:00', 'closed' => false],
            'sun' => ['open' => '12:00', 'close' => '20:00', 'closed' => true],
        ],
    ], withTenantHeader($tenant));

    $response->assertOk()
        ->assertJsonPath('data.default_duration', 120)
        ->assertJsonPath('data.primary_color', '#1a2b3c')
        ->assertJsonPath('data.opening_times.sun.closed', true);

    expect(RestaurantSettings::query()->where('tenant_id', $tenant->id)->value('default_duration'))
        ->toBe(120);
});

it('updates restaurant contact and notification settings', function () {
    $tenant = setupTenant();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);

    Sanctum::actingAs($user);

    $response = $this->patchJson('/api/v1/settings', [
        'display_name' => 'Restaurant Sonnenschein',
        'address' => "Musterstraße 1\n12345 Berlin",
        'contact_email' => 'kontakt@example.com',
        'contact_phone' => '+4930123456',
        'notification_email' => 'buchungen@example.com',
    ], withTenantHeader($tenant));

    $response->assertOk()
        ->assertJsonPath('data.display_name', 'Restaurant Sonnenschein')
        ->assertJsonPath('data.contact_email', 'kontakt@example.com')
        ->assertJsonPath('data.notification_email', 'buchungen@example.com');
});

it('uploads and deletes a restaurant logo', function () {
    Storage::fake('public');

    $tenant = setupTenant();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);

    Sanctum::actingAs($user);

    $upload = $this->post(
        '/api/v1/settings/logo',
        ['logo' => UploadedFile::fake()->create('logo.png', 100, 'image/png')],
        withTenantHeader($tenant),
    );

    $upload->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonStructure(['data' => ['logo_url']]);

    expect($upload->json('data.logo_url'))->toContain('/storage/');

    $delete = $this->deleteJson('/api/v1/settings/logo', [], withTenantHeader($tenant));

    $delete->assertOk()
        ->assertJsonPath('data.logo_url', null);
});

it('creates missing restaurant settings on show', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);

    expect(RestaurantSettings::withoutGlobalScopes()->where('tenant_id', $tenant->id)->exists())->toBeFalse();

    Sanctum::actingAs($user);

    $this->getJson('/api/v1/settings', withTenantHeader($tenant))
        ->assertOk()
        ->assertJsonPath('success', true);

    expect(RestaurantSettings::withoutGlobalScopes()->where('tenant_id', $tenant->id)->exists())->toBeTrue();
});
