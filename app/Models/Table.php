<?php

namespace App\Models;

use App\Enums\TableStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Stancl\Tenancy\Database\Concerns\BelongsToTenant;

class Table extends Model
{
    /** @use HasFactory<\Database\Factories\TableFactory> */
    use BelongsToTenant;
    use HasFactory;

    protected $fillable = [
        'tenant_id',
        'name',
        'capacity',
        'is_online_bookable',
        'status',
        'color',
        'canvas_data',
    ];

    protected function casts(): array
    {
        return [
            'capacity' => 'integer',
            'is_online_bookable' => 'boolean',
            'status' => TableStatus::class,
            'canvas_data' => 'array',
        ];
    }

    public function reservations(): HasMany
    {
        return $this->hasMany(Reservation::class);
    }

    public function blocks(): HasMany
    {
        return $this->hasMany(TableBlock::class);
    }
}
