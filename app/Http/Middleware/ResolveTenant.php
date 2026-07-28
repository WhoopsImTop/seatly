<?php

namespace App\Http\Middleware;

use App\Models\Tenant;
use Closure;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ResolveTenant
{
    public function handle(Request $request, Closure $next): Response
    {
        $tenantId = $request->header('X-Tenant-ID');

        if (! $tenantId) {
            return response()->json([
                'success' => false,
                'message' => 'Missing X-Tenant-ID header',
            ], 400);
        }

        try {
            $query = Tenant::query()->where('id', $tenantId);

            $user = $request->user();
            $allowInactive = $user && $user->isPlatformAdmin();

            if (! $allowInactive) {
                $query->where('is_active', true);
            }

            $tenant = $query->firstOrFail();
        } catch (ModelNotFoundException) {
            return response()->json([
                'success' => false,
                'message' => 'Not found',
            ], 404);
        }

        tenancy()->initialize($tenant);

        return $next($request);
    }
}
