<?php

namespace App\Models;

use App\Enums\ReservationSource;
use App\Enums\ReservationStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;
use Stancl\Tenancy\Database\Concerns\BelongsToTenant;

class Reservation extends Model
{
    /** @use HasFactory<\Database\Factories\ReservationFactory> */
    use BelongsToTenant;
    use HasFactory;

    protected $fillable = [
        'tenant_id',
        'table_id',
        'guest_id',
        'persons',
        'start_time',
        'end_time',
        'status',
        'source',
        'notes',
        'reminder_sent',
    ];

    protected function casts(): array
    {
        return [
            'start_time' => 'datetime',
            'end_time' => 'datetime',
            'status' => ReservationStatus::class,
            'source' => ReservationSource::class,
            'reminder_sent' => 'boolean',
            'persons' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Reservation $reservation): void {
            if (! $reservation->token) {
                $reservation->token = (string) Str::uuid();
            }
        });
    }

    public function table(): BelongsTo
    {
        return $this->belongsTo(Table::class);
    }

    public function guest(): BelongsTo
    {
        return $this->belongsTo(Guest::class);
    }

    public function histories(): HasMany
    {
        return $this->hasMany(ReservationHistory::class);
    }
}
