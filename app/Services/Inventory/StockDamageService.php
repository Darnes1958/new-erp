<?php

namespace App\Services\Inventory;

use App\Enums\StockDamageReason;
use App\Models\StockDamage;
use App\Models\StockDamageLine;
use App\Models\StockLayerConsumption;
use App\Models\StockMovement;
use App\Models\WarehouseStock;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class StockDamageService
{
    public function __construct(
        protected SalesInventoryService $salesInventory,
        protected FifoLayerService $fifo,
        protected InventoryCountLock $countLock,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function store(array $data): StockDamage
    {
        $warehouseId = (int) ($data['warehouse_id'] ?? 0);
        $lines = array_values($data['lines'] ?? []);

        if ($warehouseId <= 0) {
            throw new RuntimeException('يجب اختيار المخزن');
        }

        if ($lines === []) {
            throw new RuntimeException('لم يتم إدخال أصناف');
        }

        $reason = $data['reason'] instanceof StockDamageReason
            ? $data['reason']
            : StockDamageReason::from((string) $data['reason']);

        $connection = (new StockDamage)->getConnectionName() ?? config('database.default');

        return DB::connection($connection)->transaction(function () use ($data, $warehouseId, $lines, $reason): StockDamage {
            $seen = [];

            foreach ($lines as $line) {
                $itemId = (int) ($line['item_id'] ?? 0);
                $qty = (float) ($line['qty_primary'] ?? 0);

                if ($itemId <= 0 || $qty <= 0.0001) {
                    throw new RuntimeException('يجب إدخال صنف وكمية صحيحة');
                }

                if (isset($seen[$itemId])) {
                    throw new RuntimeException('الصنف مكرر في الوثيقة');
                }

                $seen[$itemId] = true;
                $this->countLock->assertMovable($itemId, $warehouseId);
                $this->salesInventory->assertWarehouseStock($itemId, $warehouseId, $qty);
            }

            $damage = StockDamage::query()->create([
                'damage_date' => $data['damage_date'] ?? now()->toDateString(),
                'warehouse_id' => $warehouseId,
                'reason' => $reason,
                'notes' => $data['notes'] ?? null,
                'total_cost' => 0,
                'created_by' => Auth::id(),
            ]);

            $total = 0.0;

            foreach ($lines as $line) {
                $itemId = (int) $line['item_id'];
                $qty = (float) $line['qty_primary'];

                $stock = WarehouseStock::query()
                    ->where('warehouse_id', $warehouseId)
                    ->where('item_id', $itemId)
                    ->lockForUpdate()
                    ->first();

                if ((float) ($stock->quantity_primary ?? 0) + 0.0001 < $qty) {
                    throw new RuntimeException('الرصيد لا يسمح');
                }

                $slices = $this->fifo->consumeInWarehouse($itemId, $warehouseId, $qty);
                $value = $this->fifo->costOfSlices($slices);
                $unitCost = $qty > 0 ? round($value / $qty, 3) : 0.0;

                $damageLine = StockDamageLine::query()->create([
                    'stock_damage_id' => $damage->id,
                    'item_id' => $itemId,
                    'qty_primary' => $qty,
                    'unit_cost' => $unitCost,
                    'value_amount' => $value,
                    'created_by' => Auth::id(),
                ]);

                $this->fifo->recordConsumptions($damageLine, $itemId, $warehouseId, $slices);
                $this->decreaseStock($warehouseId, $itemId, $qty);

                StockMovement::query()->create([
                    'warehouse_id' => $warehouseId,
                    'item_id' => $itemId,
                    'movement_type' => 'damage',
                    'reference_type' => StockDamageLine::class,
                    'reference_id' => $damageLine->id,
                    'qty_primary' => -abs($qty),
                    'qty_secondary' => 0,
                    'unit_cost' => $unitCost,
                    'notes' => 'تالف — '.$reason->getLabel(),
                    'movement_date' => $damage->damage_date,
                    'created_by' => Auth::id(),
                ]);

                $total += $value;
            }

            $damage->forceFill([
                'total_cost' => round($total, 3),
            ])->save();

            return $damage->fresh(['lines.item', 'warehouse']);
        });
    }

    public function reverse(StockDamage $damage): void
    {
        $connection = $damage->getConnectionName() ?? config('database.default');

        DB::connection($connection)->transaction(function () use ($damage): void {
            $damage->load('lines');

            foreach ($damage->lines as $line) {
                $consumptions = StockLayerConsumption::query()
                    ->where('reference_type', StockDamageLine::class)
                    ->where('reference_id', $line->id)
                    ->get();

                $this->fifo->restoreSlices($consumptions->map(fn (StockLayerConsumption $row): array => [
                    'purchase_invoice_line_id' => (int) $row->purchase_invoice_line_id,
                    'qty_primary' => (float) $row->qty_primary,
                ])->all());

                StockLayerConsumption::query()
                    ->whereIn('id', $consumptions->modelKeys())
                    ->delete();

                $this->increaseStock((int) $damage->warehouse_id, (int) $line->item_id, (float) $line->qty_primary);

                StockMovement::query()
                    ->where('movement_type', 'damage')
                    ->where('reference_type', StockDamageLine::class)
                    ->where('reference_id', $line->id)
                    ->delete();
            }

            $damage->lines()->delete();
        });
    }

    protected function decreaseStock(int $warehouseId, int $itemId, float $quantity): void
    {
        $stock = WarehouseStock::query()
            ->where('warehouse_id', $warehouseId)
            ->where('item_id', $itemId)
            ->lockForUpdate()
            ->first();

        if (! $stock) {
            throw new RuntimeException('الرصيد لا يسمح');
        }

        $stock->quantity_primary = max(0, (float) $stock->quantity_primary - $quantity);
        $stock->save();
    }

    protected function increaseStock(int $warehouseId, int $itemId, float $quantity): void
    {
        $stock = WarehouseStock::query()->firstOrNew([
            'warehouse_id' => $warehouseId,
            'item_id' => $itemId,
        ]);

        $stock->quantity_primary = (float) $stock->quantity_primary + $quantity;
        $stock->save();
    }
}
