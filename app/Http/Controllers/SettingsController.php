<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ApiResponses;
use App\Models\RestaurantSettings;
use App\Support\Allergies;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;

class SettingsController extends Controller
{
    use ApiResponses;

    /** @var list<string> */
    private const WEEKDAYS = ['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'];

    public function show(): JsonResponse
    {
        $settings = RestaurantSettings::currentOrCreate();

        return $this->success([
            ...$settings->toArray(),
            'allergy_options' => Allergies::options(),
        ]);
    }

    public function update(Request $request): JsonResponse
    {
        $settings = RestaurantSettings::currentOrCreate();

        $validator = Validator::make($request->all(), $this->settingsRules());

        if ($validator->fails()) {
            return $this->validationError($validator);
        }

        $settings->update($validator->validated());

        return $this->success($settings->fresh());
    }

    public function uploadLogo(Request $request): JsonResponse
    {
        $settings = RestaurantSettings::currentOrCreate();

        $validator = Validator::make($request->all(), [
            'logo' => ['required', 'file', 'mimes:jpeg,jpg,png,webp,svg', 'max:2048'],
        ]);

        if ($validator->fails()) {
            return $this->validationError($validator);
        }

        if ($settings->logo_path) {
            Storage::disk('public')->delete($settings->logo_path);
        }

        $path = $request->file('logo')->store(
            'tenants/'.$settings->tenant_id,
            'public',
        );

        $settings->update(['logo_path' => $path]);

        return $this->success($settings->fresh());
    }

    public function deleteLogo(): JsonResponse
    {
        $settings = RestaurantSettings::currentOrCreate();

        if ($settings->logo_path) {
            Storage::disk('public')->delete($settings->logo_path);
            $settings->update(['logo_path' => null]);
        }

        return $this->success($settings->fresh());
    }

    /** @return array<string, list<string>> */
    private function settingsRules(): array
    {
        $rules = [
            'display_name' => ['nullable', 'string', 'max:150'],
            'address' => ['nullable', 'string', 'max:500'],
            'contact_email' => ['nullable', 'email', 'max:255'],
            'contact_phone' => ['nullable', 'string', 'max:30'],
            'notification_email' => ['nullable', 'email', 'max:255'],
            'default_duration' => ['sometimes', 'integer', 'min:15'],
            'turnover_time' => ['sometimes', 'integer', 'min:0'],
            'reminder_enabled' => ['sometimes', 'boolean'],
            'reminder_hours_before' => ['sometimes', 'integer', 'min:1'],
            'opening_times' => ['sometimes', 'array'],
            'primary_color' => ['sometimes', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'max_party_size' => ['sometimes', 'integer', 'min:1'],
        ];

        foreach (self::WEEKDAYS as $day) {
            $rules["opening_times.{$day}"] = ['sometimes', 'array'];
            $rules["opening_times.{$day}.open"] = ['sometimes', 'date_format:H:i'];
            $rules["opening_times.{$day}.close"] = ['sometimes', 'date_format:H:i'];
            $rules["opening_times.{$day}.closed"] = ['sometimes', 'boolean'];
        }

        return $rules;
    }
}
