<?php

namespace App\Services\Inventory;

use App\Models\InventoryCountLine;
use RuntimeException;

class InventoryCountLock
{
    public function assertMovable(int $itemId, int $warehouseId): void
    {
        $locked = InventoryCountLine::query()
            ->where('item_id', $itemId)
            ->where('warehouse_id', $warehouseId)
            ->whereNull('posted_at')
            ->whereHas('session', fn ($query) => $query->whereNull('posted_at'))
            ->exists();

        if ($locked) {
            throw new RuntimeException('الصنف موقوف لأن جرده لم يُرحَّل بعد');
        }
    }
}
