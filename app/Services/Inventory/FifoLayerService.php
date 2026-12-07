<?php

namespace App\Services\Inventory;

use App\Models\Item;
use App\Models\PaymentMethod;
use App\Models\PurchaseInvoice;
use App\Models\PurchaseInvoiceLine;
use App\Models\StockLayerConsumption;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use RuntimeException;

class FifoLayerService
{
    public function __construct(
        protected SalesInventoryService $salesInventory,
    ) {}

    /**
     * يستهلك أقدم الطبقات في المخزن، ويعيد شرائح الكمية والتكلفة.
     *
     * @return list<array{purchase_invoice_id: int, purchase_invoice_line_id: int, qty_primary: float, unit_cost: float}>
     */
    public function consumeInWarehouse(int $itemId, int $warehouseId, float $quantity): array
    {
        if ($quantity <= 0.0001) {
            return [];
        }

        $this->salesInventory->ensureFifoLayersForWarehouse($itemId, $warehouseId, $quantity);

        $remaining = $quantity;
        $slices = [];

        $layers = PurchaseInvoiceLine::query()
            ->where('item_id', $itemId)
            ->where('remaining_qty_primary', '>', 0)
            ->whereHas('purchaseInvoice', fn ($query) => $query->where('warehouse_id', $warehouseId))
            ->with('purchaseInvoice:id,invoice_date')
            ->lockForUpdate()
            ->get()
            ->sortBy([
                fn (PurchaseInvoiceLine $line): string => $line->purchaseInvoice?->invoice_date instanceof \DateTimeInterface
                    ? $line->purchaseInvoice->invoice_date->format('Y-m-d')
                    : (string) ($line->purchaseInvoice?->invoice_date ?? ''),
                fn (PurchaseInvoiceLine $line): int => (int) $line->id,
            ])
            ->values();

        foreach ($layers as $layer) {
            if ($remaining <= 0.0001) {
                break;
            }

            $available = (float) $layer->remaining_qty_primary;
            $take = min($available, $remaining);

            if ($take <= 0.0001) {
                continue;
            }

            $layer->update([
                'remaining_qty_primary' => $available - $take,
            ]);

            $slices[] = [
                'purchase_invoice_id' => (int) $layer->purchase_invoice_id,
                'purchase_invoice_line_id' => (int) $layer->id,
                'qty_primary' => $take,
                'unit_cost' => (float) $layer->unit_cost_primary,
            ];

            $remaining -= $take;
        }

        if ($remaining > 0.0001) {
            throw new RuntimeException('طبقات FIFO لا تغطي الكمية');
        }

        return $slices;
    }

    /**
     * @param  list<array{purchase_invoice_line_id: int, qty_primary: float}>  $slices
     */
    public function restoreSlices(array $slices): void
    {
        foreach ($slices as $slice) {
            $layer = PurchaseInvoiceLine::query()
                ->lockForUpdate()
                ->find($slice['purchase_invoice_line_id']);

            if (! $layer) {
                throw new RuntimeException('طبقة FIFO المطلوبة للإعادة غير موجودة');
            }

            $layer->increment('remaining_qty_primary', (float) $slice['qty_primary']);
        }
    }

    /**
     * @param  list<array{purchase_invoice_id: int, purchase_invoice_line_id: int, qty_primary: float, unit_cost: float}>  $slices
     */
    public function recordConsumptions(Model $reference, int $itemId, int $warehouseId, array $slices): void
    {
        foreach ($slices as $slice) {
            StockLayerConsumption::query()->create([
                'purchase_invoice_id' => $slice['purchase_invoice_id'],
                'purchase_invoice_line_id' => $slice['purchase_invoice_line_id'],
                'item_id' => $itemId,
                'warehouse_id' => $warehouseId,
                'qty_primary' => $slice['qty_primary'],
                'unit_cost' => $slice['unit_cost'],
                'reference_type' => $reference::class,
                'reference_id' => $reference->getKey(),
                'created_by' => Auth::id(),
            ]);
        }
    }

    public function costOfSlices(array $slices): float
    {
        $cost = 0.0;

        foreach ($slices as $slice) {
            $cost += (float) $slice['qty_primary'] * (float) $slice['unit_cost'];
        }

        return round($cost, 3);
    }

    public function createAdjustmentLayer(
        int $itemId,
        int $warehouseId,
        float $quantity,
        float $unitCost,
        string $notes,
    ): PurchaseInvoiceLine {
        $item = Item::query()->findOrFail($itemId);
        $lineTotal = round($quantity * $unitCost, 3);
        $paymentMethodId = PaymentMethod::query()->orderBy('id')->value('id');

        if ($paymentMethodId === null) {
            throw new RuntimeException('لا توجد طرق دفع معرفة في الشركة');
        }

        $invoice = PurchaseInvoice::query()->create([
            'invoice_date' => now()->toDateString(),
            'supplier_id' => null,
            'payment_method_id' => (int) $paymentMethodId,
            'warehouse_id' => $warehouseId,
            'lines_subtotal' => $lineTotal,
            'discount' => 0,
            'amount_paid' => 0,
            'balance' => 0,
            'notes' => $notes,
            'is_adjustment' => true,
            'created_by' => Auth::id(),
        ]);

        $line = PurchaseInvoiceLine::query()->create([
            'purchase_invoice_id' => $invoice->id,
            'item_id' => $itemId,
            'barcode' => $item->barcode,
            'qty_primary' => $quantity,
            'qty_secondary' => 0,
            'unit_cost_primary' => $unitCost,
            'line_cost_total' => $lineTotal,
            'remaining_qty_primary' => $quantity,
            'remaining_qty_secondary' => 0,
            'created_by' => Auth::id(),
        ]);

        $invoice->recalculateTotals();

        return $line;
    }
}
