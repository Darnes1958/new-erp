<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class StockDamageLine extends CompanyModel
{
    protected $fillable = [
        'stock_damage_id',
        'item_id',
        'qty_primary',
        'unit_cost',
        'value_amount',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'qty_primary' => 'decimal:3',
            'unit_cost' => 'decimal:3',
            'value_amount' => 'decimal:3',
        ];
    }

    public function damage(): BelongsTo
    {
        return $this->belongsTo(StockDamage::class, 'stock_damage_id');
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    public function layerConsumptions(): MorphMany
    {
        return $this->morphMany(StockLayerConsumption::class, 'reference');
    }
}
