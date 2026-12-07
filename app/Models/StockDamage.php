<?php

namespace App\Models;

use App\Enums\StockDamageReason;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StockDamage extends CompanyModel
{
    protected $fillable = [
        'damage_date',
        'warehouse_id',
        'reason',
        'notes',
        'total_cost',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'damage_date' => 'date',
            'reason' => StockDamageReason::class,
            'total_cost' => 'decimal:3',
        ];
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(StockDamageLine::class);
    }
}
