<?php

namespace App\Http\Controllers\Platform;

use App\Enums\UserRole;
use App\Http\Controllers\Concerns\ApiResponses;
use App\Http\Controllers\Controller;
use App\Models\PlatformAuditLog;
use App\Models\RestaurantSettings;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class TenantController extends Controller
{
    use ApiResponses;

    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'q' => ['sometimes', 'string', 'max:120'],
            'is_active' => ['sometimes', 'boolean'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $query = Tenant::query()
            ->withCount('users')
            ->orderBy('name');

        if (! empty($validated['q'])) {
            $term = '%'.$validated['q'].'%';
            $query->where(function ($builder) use ($term) {
                $builder->where('name', 'like', $term)
                    ->orWhere('slug', 'like', $term)
                    ->orWhere('email', 'like', $term);
            });
        }

        if (array_key_exists('is_active', $validated)) {
            $query->where('is_active', $validated['is_active']);
        }

        $tenants = $query->paginate($validated['per_page'] ?? 25);

        return $this->success($tenants);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'restaurant_name' => ['required', 'string', 'max:120'],
            'slug' => ['required', 'string', 'max:80', 'alpha_dash', 'unique:tenants,slug'],
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string', 'min:8', 'max:255'],
        ]);

        $slug = Str::slug($validated['slug']);

        $result = DB::transaction(function () use ($validated, $slug, $request) {
            $tenant = Tenant::query()->create([
                'id' => (string) Str::uuid(),
                'name' => $validated['restaurant_name'],
                'slug' => $slug,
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
                'role' => UserRole::Owner,
            ]);

            PlatformAuditLog::record($request->user(), 'tenant.created', $tenant, [
                'owner_user_id' => $user->id,
            ]);

            return compact('tenant', 'user');
        });

        return $this->created([
            'tenant' => [
                'id' => $result['tenant']->id,
                'name' => $result['tenant']->name,
                'slug' => $result['tenant']->slug,
                'email' => $result['tenant']->email,
                'is_active' => $result['tenant']->is_active,
            ],
            'user' => [
                'id' => $result['user']->id,
                'name' => $result['user']->name,
                'email' => $result['user']->email,
                'role' => $result['user']->role->value,
            ],
        ]);
    }

    public function show(Tenant $tenant): JsonResponse
    {
        $tenant->loadCount('users');

        return $this->success([
            'id' => $tenant->id,
            'name' => $tenant->name,
            'slug' => $tenant->slug,
            'email' => $tenant->email,
            'is_active' => $tenant->is_active,
            'users_count' => $tenant->users_count,
            'created_at' => $tenant->created_at,
        ]);
    }

    public function update(Request $request, Tenant $tenant): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['sometimes', 'string', 'max:120'],
            'slug' => ['sometimes', 'string', 'max:80', 'alpha_dash', Rule::unique('tenants', 'slug')->ignore($tenant->id)],
            'email' => ['sometimes', 'email', 'max:255'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        if (isset($validated['slug'])) {
            $validated['slug'] = Str::slug($validated['slug']);
        }

        $tenant->fill($validated);
        $tenant->save();

        PlatformAuditLog::record($request->user(), 'tenant.updated', $tenant, [
            'changes' => $validated,
        ]);

        return $this->success([
            'id' => $tenant->id,
            'name' => $tenant->name,
            'slug' => $tenant->slug,
            'email' => $tenant->email,
            'is_active' => $tenant->is_active,
        ]);
    }

    public function enter(Request $request, Tenant $tenant): JsonResponse
    {
        RestaurantSettings::ensureForTenant($tenant->id);

        PlatformAuditLog::record($request->user(), 'tenant.entered', $tenant);

        return $this->success([
            'id' => $tenant->id,
            'name' => $tenant->name,
            'slug' => $tenant->slug,
            'is_active' => $tenant->is_active,
        ]);
    }
}
