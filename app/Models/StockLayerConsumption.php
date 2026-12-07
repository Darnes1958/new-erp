<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class StockLayerConsumption extends CompanyModel
{
    protected $fillable = [
        'purchase_invoice_id',
        'purchase_invoice_line_id',
        'item_id',
        'warehouse_id',
        'qty_primary',
        'unit_cost',
        'reference_type',
        'reference_id',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'qty_primary' => 'decimal:3',
            'unit_cost' => 'decimal:3',
        ];
    }

    public function reference(): MorphTo
    {
        return $this->morphTo();
    }

    public function purchaseInvoiceLine(): BelongsTo
    {
        return $this->belongsTo(PurchaseInvoiceLine::class);
    }
}
