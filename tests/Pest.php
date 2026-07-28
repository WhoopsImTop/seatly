<?php

use App\Models\RestaurantSettings;
use App\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature', 'Unit');

function setupTenant(): Tenant
{
    $tenant = Tenant::factory()->create();

    RestaurantSettings::factory()->create([
        'tenant_id' => $tenant->id,
    ]);

    return $tenant;
}

function withTenantHeader(Tenant $tenant): array
{
    return ['X-Tenant-ID' => $tenant->id];
}
