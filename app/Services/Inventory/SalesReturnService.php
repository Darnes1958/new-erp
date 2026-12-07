<?php

namespace App\Services\Inventory;

use App\Enums\ReceiptTransactionKind;
use App\Models\CustomerReceipt;
use App\Models\FifoAllocation;
use App\Models\PurchaseInvoiceLine;
use App\Models\SalesInvoice;
use App\Models\SalesInvoiceLine;
use App\Models\SalesReturn;
use App\Models\StockMovement;
use App\Models\WarehouseStock;
use App\Services\Payments\CustomerReceiptService;
use App\Services\SystemOperationLogger;
use App\Support\SystemOperationContext;
use App\Support\SystemOperationType;
use DateTimeInterface;
use Illuminate\Support\Facades\Auth;
use RuntimeException;

class SalesReturnService
{
    public function applyReturn(
        SalesInvoiceLine $line,
        float $returnQtyPrimary,
        float $returnQtySecondary,
        DateTimeInterface $returnDate,
    ): SalesReturn {
        if ($line->sales_return_id !== null) {
            throw new RuntimeException('تم ترجيع هذا البند مسبقاً');
        }

        if ($returnQtyPrimary <= 0) {
            throw new RuntimeException('يجب ادخال كمية صحيحة');
        }

        if ($returnQtyPrimary - 0.0001 > (float) $line->qty_primary) {
            throw new RuntimeException('الكمية المرجعة أكبر من كمية البند');
        }

        $invoice = $line->salesInvoice;

        if (! $invoice) {
            throw new RuntimeException('فاتورة البيع غير موجودة');
        }

        $unitPrice = (float) $line->unit_price_primary;
        $returnTotal = round($returnQtyPrimary * $unitPrice, 3);
        $oldQty = (float) $line->qty_primary;
        $oldProfit = (float) $line->profit;
        $newQty = $oldQty - $returnQtyPrimary;
        $newLineTotal = round(max(0, (float) $line->line_total - $returnTotal), 3);
        $newProfit = $oldQty > 0 ? round($oldProfit * ($newQty / $oldQty), 3) : 0;

        app(InventoryCountLock::class)->assertMovable((int) $line->item_id, (int) $invoice->warehouse_id);

        $this->reverseFifoAllocations($line, $returnQtyPrimary, (int) $invoice->warehouse_id);

        $salesReturn = SalesReturn::query()->create([
            'sales_invoice_id' => $invoice->id,
            'sales_invoice_line_id' => $line->id,
            'item_id' => $line->item_id,
            'return_date' => $returnDate,
            'qty_primary' => $returnQtyPrimary,
            'qty_secondary' => $returnQtySecondary,
            'unit_price_primary' => $unitPrice,
            'line_total' => $returnTotal,
            'created_by' => Auth::id(),
        ]);

        $this->increaseWarehouseStock(
            (int) $invoice->warehouse_id,
            (int) $line->item_id,
            $returnQtyPrimary,
            $returnQtySecondary,
            SalesReturn::class,
            (int) $salesReturn->id,
            $returnDate,
            'ترجيع مبيعات — فاتورة رقم '.(string) $invoice->id,
        );

        $line->update([
            'qty_primary' => $newQty,
            'qty_secondary' => max(0, (float) $line->qty_secondary - $returnQtySecondary),
            'line_total' => $newLineTotal,
            'profit' => $newProfit,
            'sales_return_id' => $salesReturn->id,
        ]);

        $invoice->refresh();
        $invoice->recalculateTotals();
        $this->createRefundReceipt($invoice, $salesReturn);
        $this->syncInvoiceRefundAmount($invoice);

        return $salesReturn;
    }

    public function cancelReturn(SalesReturn $salesReturn): void
    {
        $line = $salesReturn->salesInvoiceLine;

        if (! $line) {
            throw new RuntimeException('بند الفاتورة غير موجود');
        }

        $invoice = $salesReturn->salesInvoice;

        if (! $invoice) {
            throw new RuntimeException('فاتورة البيع غير موجودة');
        }

        $returnQty = (float) $salesReturn->qty_primary;
        $returnQtySecondary = (float) $salesReturn->qty_secondary;

        $line->update([
            'qty_primary' => (float) $line->qty_primary + $returnQty,
            'qty_secondary' => (float) $line->qty_secondary + $returnQtySecondary,
            'line_total' => round((float) $line->line_total + (float) $salesReturn->line_total, 3),
            'sales_return_id' => null,
        ]);

        $line->refresh();

        $profitDelta = app(SalesInventoryService::class)->applySalesLine(
            (int) $line->item_id,
            (int) $invoice->warehouse_id,
            $returnQty,
            $returnQtySecondary,
            (float) $line->unit_price_primary,
            (int) $invoice->id,
            (int) $line->id,
            movementDate: $salesReturn->return_date,
        );

        $line->update([
            'profit' => round((float) $line->profit + $profitDelta, 3),
        ]);

        $invoice->refresh();
        $invoice->recalculateTotals();
        $this->deleteRefundReceipt($salesReturn);

        $invoiceId = $invoice->id;
        $context = SystemOperationContext::make(
            customerId: $invoice->customer_id ? (int) $invoice->customer_id : null,
            itemId: $salesReturn->item_id ? (int) $salesReturn->item_id : null,
        );

        $salesReturn->delete();
        $this->syncInvoiceRefundAmount($invoice);

        SystemOperationLogger::cancelled(SystemOperationType::SALE_RETURN, $invoiceId, $context);
    }

    protected function reverseFifoAllocations(
        SalesInvoiceLine $line,
        float $returnQtyPrimary,
        int $warehouseId,
    ): void {
        $remaining = $returnQtyPrimary;

        $allocations = FifoAllocation::query()
            ->where('sales_invoice_line_id', $line->id)
            ->orderByDesc('id')
            ->lockForUpdate()
            ->get();

        foreach ($allocations as $allocation) {
            if ($remaining <= 0.0001) {
                break;
            }

            $allocated = (float) $allocation->qty_primary;
            $take = min($allocated, $remaining);

            if ($allocation->purchase_invoice_line_id) {
                PurchaseInvoiceLine::query()
                    ->whereKey($allocation->purchase_invoice_line_id)
                    ->lockForUpdate()
                    ->first()
                    ?->increment('remaining_qty_primary', $take);
            }

            if ($take + 0.0001 >= $allocated) {
                $allocation->delete();
            } else {
                $allocation->update([
                    'qty_primary' => $allocated - $take,
                ]);
            }

            $remaining -= $take;
        }

        if ($remaining > 0.0001) {
            app(SalesInventoryService::class)->restoreMissingFifoQty(
                (int) $line->item_id,
                $warehouseId,
                $remaining,
            );
        }
    }

    protected function increaseWarehouseStock(
        int $warehouseId,
        int $itemId,
        float $qtyPrimary,
        float $qtySecondary,
        string $referenceType,
        int $referenceId,
        DateTimeInterface $movementDate,
        string $notes,
    ): void {
        $stock = WarehouseStock::query()->firstOrNew([
            'warehouse_id' => $warehouseId,
            'item_id' => $itemId,
        ]);

        $stock->quantity_primary = (float) $stock->quantity_primary + $qtyPrimary;
        $stock->quantity_secondary = (float) $stock->quantity_secondary + $qtySecondary;
        $stock->save();

        StockMovement::query()->create([
            'warehouse_id' => $warehouseId,
            'item_id' => $itemId,
            'movement_type' => 'sales_return',
            'reference_type' => $referenceType,
            'reference_id' => $referenceId,
            'qty_primary' => abs($qtyPrimary),
            'qty_secondary' => abs($qtySecondary),
            'unit_cost' => null,
            'notes' => $notes,
            'movement_date' => $movementDate,
            'created_by' => Auth::id(),
        ]);
    }

    protected function createRefundReceipt(SalesInvoice $invoice, SalesReturn $salesReturn): void
    {
        $invoice->refresh();
        $receiptService = app(CustomerReceiptService::class);

        $collected = (float) CustomerReceipt::query()
            ->where('sales_invoice_id', $invoice->id)
            ->whereIn('transaction_kind', $receiptService->collectionKinds())
            ->sum('amount');

        $paidOut = (float) CustomerReceipt::query()
            ->where('sales_invoice_id', $invoice->id)
            ->whereIn('transaction_kind', $receiptService->paymentKinds())
            ->sum('amount');

        $refund = round(max(0, $collected - $paidOut - (float) $invoice->grand_total), 3);

        if ($refund <= 0.0001) {
            return;
        }

        $source = $this->sourceCollectionReceipt($invoice);
        $paymentMethodId = (int) ($source?->payment_method_id ?: $invoice->payment_method_id ?: 1);

        if (! in_array($paymentMethodId, [1, 2], true)) {
            return;
        }

        $attributes = $receiptService->prepareAttributes([
            'receipt_date' => $salesReturn->return_date,
            'customer_id' => $invoice->customer_id,
            'sales_invoice_id' => $invoice->id,
            'sales_return_id' => $salesReturn->id,
            'payment_method_id' => $paymentMethodId,
            'transaction_kind' => ReceiptTransactionKind::WithInvoicePayment->value,
            'amount' => $refund,
            'cash_box_id' => $paymentMethodId === 1 ? $source?->cash_box_id : null,
            'bank_account_id' => $paymentMethodId === 2 ? $source?->bank_account_id : null,
            'warehouse_id' => $invoice->warehouse_id,
            'notes' => 'ترجيع مبيعات — فاتورة رقم '.(string) $invoice->id,
            'created_by' => Auth::id(),
        ]);

        $receipt = CustomerReceipt::query()->create($attributes);
        $receiptService->afterSaved($receipt);
    }

    protected function deleteRefundReceipt(SalesReturn $salesReturn): void
    {
        $receipts = CustomerReceipt::query()
            ->where('sales_return_id', $salesReturn->id)
            ->get();

        $receiptService = app(CustomerReceiptService::class);

        foreach ($receipts as $receipt) {
            $receipt->delete();
            $receiptService->afterDeleted($receipt);
        }
    }

    protected function sourceCollectionReceipt(SalesInvoice $invoice): ?CustomerReceipt
    {
        $receiptService = app(CustomerReceiptService::class);

        return CustomerReceipt::query()
            ->where('sales_invoice_id', $invoice->id)
            ->whereIn('transaction_kind', $receiptService->collectionKinds())
            ->whereNull('sales_return_id')
            ->orderByDesc('id')
            ->first();
    }

    protected function syncInvoiceRefundAmount(SalesInvoice $invoice): void
    {
        $returned = (float) SalesReturn::query()
            ->where('sales_invoice_id', $invoice->id)
            ->sum('line_total');

        $invoice->forceFill([
            'refund_amount' => $returned,
        ])->saveQuietly();
    }
}
