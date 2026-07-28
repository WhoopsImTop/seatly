<?php

use App\Models\PushSubscription;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

it('stores a push subscription for the authenticated user', function () {
    $tenant = setupTenant();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    Sanctum::actingAs($user, ['*']);

    $response = $this->postJson('/api/v1/push-subscriptions', [
        'endpoint' => 'https://fcm.googleapis.com/fcm/send/example-endpoint',
        'keys' => [
            'p256dh' => 'BNcRdreALRFXTkOOUHK1EtK2wtaz5Ry4YfYCA_0QTpQtUbVlUls0VJXg7A8uF5UvZf7G1V5o0Z6g',
            'auth' => 'tBHItJI5svbpez7KI4CCXg',
        ],
    ], withTenantHeader($tenant));

    $response->assertCreated()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.endpoint', 'https://fcm.googleapis.com/fcm/send/example-endpoint');

    $subscription = PushSubscription::query()->first();

    expect($subscription)->not->toBeNull()
        ->and($subscription->user_id)->toBe($user->id)
        ->and($subscription->tenant_id)->toBe($tenant->id)
        ->and($subscription->public_key)->toBe('BNcRdreALRFXTkOOUHK1EtK2wtaz5Ry4YfYCA_0QTpQtUbVlUls0VJXg7A8uF5UvZf7G1V5o0Z6g')
        ->and($subscription->content_encoding)->toBe('aes128gcm');
});

it('updates an existing subscription endpoint for another user in the same tenant', function () {
    $tenant = setupTenant();
    $owner = User::factory()->create(['tenant_id' => $tenant->id]);
    $staff = User::factory()->create(['tenant_id' => $tenant->id]);

    PushSubscription::query()->create([
        'user_id' => $owner->id,
        'tenant_id' => $tenant->id,
        'endpoint' => 'https://fcm.googleapis.com/fcm/send/shared-endpoint',
        'public_key' => 'old-key',
        'auth_token' => 'old-auth',
        'content_encoding' => 'aes128gcm',
    ]);

    Sanctum::actingAs($staff, ['*']);

    $this->postJson('/api/v1/push-subscriptions', [
        'endpoint' => 'https://fcm.googleapis.com/fcm/send/shared-endpoint',
        'keys' => [
            'p256dh' => 'new-public-key',
            'auth' => 'new-auth-token',
        ],
    ], withTenantHeader($tenant))->assertCreated();

    expect(PushSubscription::query()->count())->toBe(1)
        ->and(PushSubscription::query()->first()->user_id)->toBe($staff->id)
        ->and(PushSubscription::query()->first()->public_key)->toBe('new-public-key');
});

it('requires authentication to store push subscriptions', function () {
    $tenant = setupTenant();

    $this->postJson('/api/v1/push-subscriptions', [
        'endpoint' => 'https://fcm.googleapis.com/fcm/send/example-endpoint',
        'keys' => [
            'p256dh' => 'key',
            'auth' => 'auth',
        ],
    ], withTenantHeader($tenant))->assertUnauthorized();
});

it('validates push subscription payload', function () {
    $tenant = setupTenant();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    Sanctum::actingAs($user, ['*']);

    $this->postJson('/api/v1/push-subscriptions', [
        'endpoint' => 'not-a-url',
        'keys' => [
            'p256dh' => '',
        ],
    ], withTenantHeader($tenant))
        ->assertStatus(422)
        ->assertJsonPath('success', false);
});

it('deletes a push subscription by endpoint', function () {
    $tenant = setupTenant();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    Sanctum::actingAs($user, ['*']);

    PushSubscription::query()->create([
        'user_id' => $user->id,
        'tenant_id' => $tenant->id,
        'endpoint' => 'https://fcm.googleapis.com/fcm/send/delete-me',
        'public_key' => 'key',
        'auth_token' => 'auth',
        'content_encoding' => 'aes128gcm',
    ]);

    $this->deleteJson('/api/v1/push-subscriptions', [
        'endpoint' => 'https://fcm.googleapis.com/fcm/send/delete-me',
    ], withTenantHeader($tenant))->assertOk();

    expect(PushSubscription::query()->count())->toBe(0);
});
