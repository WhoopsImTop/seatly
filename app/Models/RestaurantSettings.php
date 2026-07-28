<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Stancl\Tenancy\Database\Concerns\BelongsToTenant;

class RestaurantSettings extends Model
{
    /** @use HasFactory<\Database\Factories\RestaurantSettingsFactory> */
    use BelongsToTenant;
    use HasFactory;

    protected $fillable = [
        'tenant_id',
        'display_name',
        'address',
        'contact_email',
        'contact_phone',
        'notification_email',
        'default_duration',
        'turnover_time',
        'reminder_enabled',
        'reminder_hours_before',
        'opening_times',
        'primary_color',
        'logo_path',
        'max_party_size',
    ];

    protected $hidden = [
        'logo_path',
    ];

    protected $appends = [
        'logo_url',
    ];

    protected function casts(): array
    {
        return [
            'opening_times' => 'array',
            'reminder_enabled' => 'boolean',
        ];
    }

    protected function logoUrl(): Attribute
    {
        return Attribute::get(
            fn (): ?string => $this->logo_path
                ? Storage::disk('public')->url($this->logo_path)
                : null,
        );
    }

    public static function defaultOpeningTimes(): array
    {
        return [
            'mon' => ['open' => '11:00', 'close' => '22:00', 'closed' => false],
            'tue' => ['open' => '11:00', 'close' => '22:00', 'closed' => false],
            'wed' => ['open' => '11:00', 'close' => '22:00', 'closed' => false],
            'thu' => ['open' => '11:00', 'close' => '22:00', 'closed' => false],
            'fri' => ['open' => '11:00', 'close' => '23:00', 'closed' => false],
            'sat' => ['open' => '11:00', 'close' => '23:00', 'closed' => false],
            'sun' => ['open' => '12:00', 'close' => '21:00', 'closed' => true],
        ];
    }

    public static function currentOrCreate(): self
    {
        $existing = static::query()->first();

        if ($existing) {
            return $existing;
        }

        return static::query()->create([
            'tenant_id' => tenant()->getTenantKey(),
            'opening_times' => static::defaultOpeningTimes(),
        ]);
    }

    public static function ensureForTenant(string $tenantId): self
    {
        return static::withoutGlobalScopes()->firstOrCreate(
            ['tenant_id' => $tenantId],
            ['opening_times' => static::defaultOpeningTimes()],
        );
    }
}
