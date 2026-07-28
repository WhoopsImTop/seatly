<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Stancl\Tenancy\Database\Concerns\BelongsToTenant;

class TableBlock extends Model
{
    /** @use HasFactory<\Database\Factories\TableBlockFactory> */
    use BelongsToTenant;
    use HasFactory;

    protected $fillable = [
        'tenant_id',
        'table_id',
        'start_time',
        'end_time',
        'reason',
    ];

    protected function casts(): array
    {
        return [
            'start_time' => 'datetime',
            'end_time' => 'datetime',
        ];
    }

    public function table(): BelongsTo
    {
        return $this->belongsTo(Table::class);
    }

    public static function overlapsTable(
        int $tableId,
        CarbonInterface $start,
        CarbonInterface $end,
        ?int $ignoreId = null,
    ): bool {
        return self::query()
            ->where('table_id', $tableId)
            ->when($ignoreId, fn ($query) => $query->where('id', '!=', $ignoreId))
            ->where('start_time', '<', $end)
            ->where('end_time', '>', $start)
            ->exists();
    }

    public static function blocksTableAt(
        int $tableId,
        CarbonInterface $start,
        CarbonInterface $end,
    ): bool {
        return self::query()
            ->where('table_id', $tableId)
            ->where('start_time', '<', $end)
            ->where('end_time', '>', $start)
            ->exists();
    }
}
