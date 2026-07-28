<?php

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Http\Controllers\Concerns\ApiResponses;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    use ApiResponses;

    public function login(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string'],
        ]);

        $platformAdmin = User::query()
            ->where('email', $validated['email'])
            ->whereNull('tenant_id')
            ->where('role', UserRole::PlatformAdmin)
            ->first();

        if ($platformAdmin && Hash::check($validated['password'], $platformAdmin->password)) {
            $token = $platformAdmin->createToken('platform', ['platform:admin'])->plainTextToken;

            return $this->success([
                'token' => $token,
                'user' => [
                    'id' => $platformAdmin->id,
                    'name' => $platformAdmin->name,
                    'email' => $platformAdmin->email,
                    'role' => $platformAdmin->role->value,
                ],
                'tenant' => null,
            ]);
        }

        $candidates = User::query()
            ->where('email', $validated['email'])
            ->whereNotNull('tenant_id')
            ->whereHas('tenant', fn ($query) => $query->where('is_active', true))
            ->with('tenant')
            ->get();

        $authenticated = $candidates->filter(
            fn (User $user) => Hash::check($validated['password'], $user->password),
        );

        if ($authenticated->isEmpty()) {
            throw ValidationException::withMessages([
                'email' => ['The provided credentials are incorrect.'],
            ]);
        }

        if ($authenticated->count() > 1) {
            throw ValidationException::withMessages([
                'email' => ['Multiple accounts match these credentials. Please contact support.'],
            ]);
        }

        $user = $authenticated->first();
        $tenant = $user->tenant;

        tenancy()->initialize($tenant);

        $token = $user->createToken('admin', ['tenant:'.$tenant->id])->plainTextToken;

        return $this->success([
            'token' => $token,
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role?->value ?? $user->role,
            ],
            'tenant' => [
                'id' => $tenant->id,
                'name' => $tenant->name,
                'slug' => $tenant->slug,
            ],
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()?->currentAccessToken()?->delete();

        return $this->success(null);
    }
}
