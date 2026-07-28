<?php

namespace Database\Seeders;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            TenantSeeder::class,
            RestaurantSettingsSeeder::class,
            TableAndReservationSeeder::class,
        ]);

        $tenant = Tenant::query()->where('slug', 'demo-restaurant')->first();

        if ($tenant) {
            User::query()->firstOrCreate(
                [
                    'tenant_id' => $tenant->id,
                    'email' => 'admin@seatly.test',
                ],
                [
                    'name' => 'Demo Admin',
                    'password' => Hash::make('password'),
                ],
            );
        }
    }
}
