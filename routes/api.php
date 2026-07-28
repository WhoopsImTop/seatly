<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\AvailabilityController;
use App\Http\Controllers\BillingController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\OnboardingController;
use App\Http\Controllers\Platform\TenantController as PlatformTenantController;
use App\Http\Controllers\Platform\TenantUserController as PlatformTenantUserController;
use App\Http\Controllers\PublicTenantController;
use App\Http\Controllers\PushSubscriptionController;
use App\Http\Controllers\ReportingController;
use App\Http\Controllers\ReservationController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\TableBlockController;
use App\Http\Controllers\TableController;
use Illuminate\Support\Facades\Route;

Route::get('/v1/public/tenants/{slug}', [PublicTenantController::class, 'show']);

Route::post('/v1/auth/login', [AuthController::class, 'login']);
Route::post('/v1/onboarding/register', [OnboardingController::class, 'register']);

Route::middleware(['auth:sanctum'])->group(function () {
    Route::post('/v1/auth/logout', [AuthController::class, 'logout']);

    Route::prefix('v1/platform')->middleware(['platform.admin'])->group(function () {
        Route::get('/tenants', [PlatformTenantController::class, 'index']);
        Route::post('/tenants', [PlatformTenantController::class, 'store']);
        Route::get('/tenants/{tenant}', [PlatformTenantController::class, 'show']);
        Route::patch('/tenants/{tenant}', [PlatformTenantController::class, 'update']);
        Route::post('/tenants/{tenant}/enter', [PlatformTenantController::class, 'enter']);

        Route::get('/tenants/{tenant}/users', [PlatformTenantUserController::class, 'index']);
        Route::patch('/tenants/{tenant}/users/{user}', [PlatformTenantUserController::class, 'update']);
        Route::post('/tenants/{tenant}/users/{user}/reset-password', [PlatformTenantUserController::class, 'resetPassword']);
    });
});

Route::prefix('v1')->group(function () {
    Route::middleware(['resolve.tenant', 'throttle:public-api'])->group(function () {
        Route::get('/availability', [AvailabilityController::class, 'index']);
        Route::post('/reservations', [ReservationController::class, 'store']);
    });

    Route::middleware(['resolve.tenant', 'throttle:guest-status'])->group(function () {
        Route::get('/reservations/token/{token}/status', [ReservationController::class, 'statusByToken']);
        Route::get('/reservations/token/{token}', [ReservationController::class, 'showByToken']);
        Route::delete('/reservations/token/{token}', [ReservationController::class, 'cancelByToken']);
    });

    Route::middleware(['auth:sanctum', 'resolve.tenant', 'tenant.admin'])->group(function () {
        Route::post('/reservations/walkin', [ReservationController::class, 'walkin']);
        Route::patch('/reservations/{id}/confirm', [ReservationController::class, 'confirm']);
        Route::patch('/reservations/{id}/guest', [ReservationController::class, 'updateGuest']);
        Route::apiResource('/reservations', ReservationController::class)->except(['store']);

        Route::apiResource('/tables', TableController::class);
        Route::apiResource('/table-blocks', TableBlockController::class)->except(['show']);

        Route::get('/settings', [SettingsController::class, 'show']);
        Route::patch('/settings', [SettingsController::class, 'update']);
        Route::post('/settings/logo', [SettingsController::class, 'uploadLogo']);
        Route::delete('/settings/logo', [SettingsController::class, 'deleteLogo']);

        Route::post('/push-subscriptions', [PushSubscriptionController::class, 'store']);
        Route::delete('/push-subscriptions', [PushSubscriptionController::class, 'destroy']);

        Route::get('/dashboard/stats', [DashboardController::class, 'stats']);
        Route::get('/dashboard/reporting', [ReportingController::class, 'index']);
        Route::get('/billing/plan', [BillingController::class, 'show']);
    });
});
