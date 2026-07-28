<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ApiResponses;
use Illuminate\Http\JsonResponse;

class BillingController extends Controller
{
    use ApiResponses;

    public function show(): JsonResponse
    {
        $planKey = config('seatly.default_plan', 'starter');
        $plans = config('seatly.plans', []);
        $plan = $plans[$planKey] ?? null;

        return $this->success([
            'plan_key' => $planKey,
            'plan' => $plan,
            'billing_enabled' => false,
            'message' => 'Stripe-Abrechnung kann in einer späteren Version aktiviert werden.',
        ]);
    }
}
