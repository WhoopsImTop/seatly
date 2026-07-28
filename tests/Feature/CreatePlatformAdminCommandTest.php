<?php

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

it('creates a platform admin via artisan command', function () {
    $this->artisan('platform:create-admin', [
        'email' => 'platform@seatly.test',
        '--name' => 'Seatly Super',
        '--password' => 'secret12345',
    ])->assertSuccessful();

    $user = User::query()->where('email', 'platform@seatly.test')->first();

    expect($user)->not->toBeNull()
        ->and($user->tenant_id)->toBeNull()
        ->and($user->role)->toBe(UserRole::PlatformAdmin)
        ->and(Hash::check('secret12345', $user->password))->toBeTrue();
});

it('rejects duplicate platform admin email', function () {
    User::factory()->platformAdmin()->create([
        'email' => 'platform@seatly.test',
    ]);

    $this->artisan('platform:create-admin', [
        'email' => 'platform@seatly.test',
        '--password' => 'secret12345',
    ])->assertFailed();
});
