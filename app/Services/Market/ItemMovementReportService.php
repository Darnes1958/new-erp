<?php

namespace App\Services\Market;

use App\Models\ItemMovementEntry;
use Illuminate\Database\Eloquent\Builder;

class ItemMovementReportService
{
    public function movementQuery(
        ?int $itemId,
        ?string $dateFrom,
        ?int $warehouseId = null,
    ): Builder {
        if (! filled($itemId)) {
            return ItemMovementEntry::query()->whereRaw('0 = 1');
        }

        return ItemMovementEntry::query()
            ->select('item_movement_entries.*')
            ->selectRaw(
                'CASE item_movement_entries.source_order
                    WHEN 1 THEN COALESCE((SELECT invoice_number FROM purchase_invoices WHERE purchase_invoices.id = item_movement_entries.id), item_movement_entries.id)
                    WHEN 2 THEN COALESCE((SELECT invoice_number FROM sales_invoices WHERE sales_invoices.id = item_movement_entries.id), item_movement_entries.id)
                    ELSE item_movement_entries.id
                END AS invoice_number'
            )
            ->where('item_id', $itemId)
            ->when(
                filled($dateFrom),
                fn (Builder $query): Builder => $query->whereDate('order_date', '>=', $dateFrom),
            )
            ->when(
                $warehouseId,
                fn (Builder $query): Builder => $query->where('place_id', $warehouseId),
            );
    }

    public function applyDefaultOrdering(Builder $query): Builder
    {
        return $query
            ->orderBy('created_at')
            ->orderBy('source_order')
            ->orderBy('id');
    }

    public function movementTypeColor(?string $type): ?string
    {
        return match ($type) {
            'مشتريات' => 'info',
            'مبيعات' => 'success',
            'جرد' => 'danger',
            'ترجيع مبيعات' => 'warning',
            'نقل اصناف' => 'gray',
            default => null,
        };
    }
}
