<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ApiResponses;
use App\Services\AvailabilityService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AvailabilityController extends Controller
{
    use ApiResponses;

    public function __construct(private AvailabilityService $availabilityService) {}

    public function index(Request $request): JsonResponse
    {
        $settings = \App\Models\RestaurantSettings::query()->firstOrFail();

        $validated = $request->validate([
            'date' => ['required', 'date', 'after_or_equal:today'],
            'persons' => ['required', 'integer', 'min:1', 'max:'.$settings->max_party_size],
        ]);

        $slots = $this->availabilityService->getSlots(
            tenant()->getTenantKey(),
            $validated['date'],
            (int) $validated['persons'],
        );

        return $this->success(['slots' => $slots]);
    }
}
