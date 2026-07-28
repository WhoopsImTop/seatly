<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ApiResponses;
use App\Models\RestaurantSettings;
use App\Models\Tenant;
use App\Support\Allergies;
use Illuminate\Http\JsonResponse;

class PublicTenantController extends Controller
{
    use ApiResponses;

    public function show(string $slug): JsonResponse
    {
        $tenant = Tenant::query()
            ->where('slug', $slug)
            ->where('is_active', true)
            ->first();

        if (! $tenant) {
            return $this->notFound('Restaurant nicht gefunden');
        }

        tenancy()->initialize($tenant);

        try {
            $settings = RestaurantSettings::query()->first();

            return $this->success([
                'id' => $tenant->id,
                'name' => $tenant->name,
                'display_name' => $settings?->display_name,
                'slug' => $tenant->slug,
                'logo_url' => $settings?->logo_url,
                'primary_color' => $settings?->primary_color ?? '#000000',
                'max_party_size' => $settings?->max_party_size ?? 10,
                'opening_times' => $settings?->opening_times ?? RestaurantSettings::defaultOpeningTimes(),
                'allergy_options' => Allergies::options(),
                'address' => $settings?->address,
                'contact_email' => $settings?->contact_email,
                'contact_phone' => $settings?->contact_phone,
            ]);
        } finally {
            tenancy()->end();
        }
    }
}
