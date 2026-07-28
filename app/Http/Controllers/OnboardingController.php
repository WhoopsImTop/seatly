<?php

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Http\Controllers\Concerns\ApiResponses;
use App\Models\RestaurantSettings;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class OnboardingController extends Controller
{
    use ApiResponses;

    public function register(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'restaurant_name' => ['required', 'string', 'max:120'],
            'slug' => ['required', 'string', 'max:80', 'alpha_dash', 'unique:tenants,slug'],
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8', 'max:255'],
        ]);

        if ($validator->fails()) {
            return $this->validationError($validator);
        }

        $validated = $validator->validated();

        $result = DB::transaction(function () use ($validated) {
            $tenant = Tenant::query()->create([
                'id' => (string) Str::uuid(),
                'name' => $validated['restaurant_name'],
                'slug' => Str::slug($validated['slug']),
                'email' => $validated['email'],
                'is_active' => true,
            ]);

            RestaurantSettings::query()->create([
                'tenant_id' => $tenant->id,
                'opening_times' => RestaurantSettings::defaultOpeningTimes(),
            ]);

            $user = User::query()->create([
                'tenant_id' => $tenant->id,
                'name' => $validated['name'],
                'email' => $validated['email'],
                'password' => Hash::make($validated['password']),
                'role' => UserRole::Owner->value,
            ]);

            return compact('tenant', 'user');
        });

        return $this->created([
            'tenant' => [
                'id' => $result['tenant']->id,
                'name' => $result['tenant']->name,
                'slug' => $result['tenant']->slug,
            ],
            'user' => [
                'id' => $result['user']->id,
                'name' => $result['user']->name,
                'email' => $result['user']->email,
                'role' => $result['user']->role,
            ],
        ]);
    }
}
