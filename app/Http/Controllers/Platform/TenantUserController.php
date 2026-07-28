<?php

namespace App\Http\Controllers\Platform;

use App\Enums\UserRole;
use App\Http\Controllers\Concerns\ApiResponses;
use App\Http\Controllers\Controller;
use App\Models\PlatformAuditLog;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

class TenantUserController extends Controller
{
    use ApiResponses;

    public function index(Tenant $tenant): JsonResponse
    {
        $users = User::query()
            ->where('tenant_id', $tenant->id)
            ->orderBy('name')
            ->get()
            ->map(fn (User $user) => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role?->value ?? $user->role,
                'created_at' => $user->created_at,
            ]);

        return $this->success($users);
    }

    public function update(Request $request, Tenant $tenant, User $user): JsonResponse
    {
        if ($user->tenant_id !== $tenant->id) {
            return $this->notFound('User not found for this tenant');
        }

        $validated = $request->validate([
            'name' => ['sometimes', 'string', 'max:120'],
            'role' => ['sometimes', Rule::in([UserRole::Owner->value, UserRole::Staff->value])],
        ]);

        $user->fill($validated);
        $user->save();

        PlatformAuditLog::record($request->user(), 'tenant.user.updated', $tenant, [
            'user_id' => $user->id,
            'changes' => $validated,
        ]);

        return $this->success([
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->role?->value ?? $user->role,
        ]);
    }

    public function resetPassword(Request $request, Tenant $tenant, User $user): JsonResponse
    {
        if ($user->tenant_id !== $tenant->id) {
            return $this->notFound('User not found for this tenant');
        }

        $validated = $request->validate([
            'password' => ['required', 'string', 'min:8', 'max:255'],
        ]);

        $user->password = Hash::make($validated['password']);
        $user->save();

        $user->tokens()->delete();

        PlatformAuditLog::record($request->user(), 'tenant.user.password_reset', $tenant, [
            'user_id' => $user->id,
        ]);

        return $this->success([
            'id' => $user->id,
            'email' => $user->email,
        ]);
    }
}
