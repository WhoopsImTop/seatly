<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PlatformAuditLog extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'user_id',
        'action',
        'tenant_id',
        'meta',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'meta' => 'array',
            'created_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /**
     * @param  array<string, mixed>|null  $meta
     */
    public static function record(User $user, string $action, ?Tenant $tenant = null, ?array $meta = null): self
    {
        return self::query()->create([
            'user_id' => $user->id,
            'action' => $action,
            'tenant_id' => $tenant?->id,
            'meta' => $meta,
            'created_at' => now(),
        ]);
    }
}
