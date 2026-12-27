<?php

namespace App\Services\Inventory;

use App\Models\Customer;
use App\Models\CustomerReceipt;
use App\Models\SalesInvoice;
use App\Models\StockMovement;
use App\Services\Installments\InstallmentContractService;
use App\Services\Payments\CustomerReceiptService;
use App\Services\SystemOperationLogger;
use App\Support\SystemOperationContext;
use App\Support\SystemOperationType;
use Illuminate\Support\Facades\DB;

class SalesInvoiceFieldUpdateService
{
    public function updateCustomer(SalesInvoice $invoice, int $customerId): ?string
    {
        if (! Customer::query()->whereKey($customerId)->exists()) {
            return 'يجب اختيار زبون صحيح.';
        }

        if (
            $invoice->installmentContractArchive()->exists()
            || $invoice->installmentCancelledContract()->exists()
        ) {
            return 'لا يمكن تعديل زبون فاتورة مرتبطة بعقد مؤرشف أو ملغى.';
        }

        DB::connection($invoice->getConnectionName())->transaction(function () use ($invoice, $customerId): void {
            $locked = $this->lockInvoice($invoice);

            $locked->update([
                'customer_id' => $customerId,
            ]);

            CustomerReceipt::query()
                ->where('sales_invoice_id', $locked->id)
                ->update(['customer_id' => $customerId]);

            app(InstallmentContractService::class)->syncFromSalesInvoice($locked->refresh());
            $this->logUpdated($locked);
        });

        return null;
    }

    public function updateInvoiceDate(SalesInvoice $invoice, string $invoiceDate): ?string
    {
        if ($invoiceDate === '') {
            return 'يجب إدخال التاريخ.';
        }

        DB::connection($invoice->getConnectionName())->transaction(function () use ($invoice, $invoiceDate): void {
            $locked = $this->lockInvoice($invoice);

            $locked->update([
                'invoice_date' => $invoiceDate,
            ]);

            CustomerReceipt::query()
                ->where('sales_invoice_id', $locked->id)
                ->where('transaction_kind', 6)
                ->update(['receipt_date' => $invoiceDate]);

            StockMovement::query()
                ->where('reference_type', SalesInvoice::class)
                ->where('reference_id', $locked->id)
                ->update(['movement_date' => $invoiceDate]);

            $this->logUpdated($locked);
        });

        return null;
    }

    public function updateExtraCost(SalesInvoice $invoice, float $extraCost): ?string
    {
        if ($extraCost < 0) {
            return 'التكاليف الإضافية لا تكون سالبة.';
        }

        return $this->updateTotals($invoice, extraCost: $extraCost);
    }

    public function updateDiscount(SalesInvoice $invoice, float $discount): ?string
    {
        if ($discount < 0) {
            return 'الخصم لا يكون سالباً.';
        }

        return $this->updateTotals($invoice, discount: $discount);
    }

    protected function updateTotals(SalesInvoice $invoice, ?float $extraCost = null, ?float $discount = null): ?string
    {
        $error = null;

        DB::connection($invoice->getConnectionName())->transaction(function () use ($invoice, $extraCost, $discount, &$error): void {
            $locked = $this->lockInvoice($invoice);
            $receiptService = app(CustomerReceiptService::class);
            $hasReceipts = $locked->receipts()->exists();
            $legacyReturnsOnly = $hasReceipts
                && ! $locked->receipts()
                    ->where(function ($query): void {
                        $query->where('transaction_kind', '<>', 5)
                            ->orWhereNull('notes')
                            ->orWhere('notes', 'not like', CustomerReceiptService::LEGACY_RETURN_NOTE.'%');
                    })
                    ->exists();

            $paid = $hasReceipts && ! $legacyReturnsOnly
                ? $receiptService->paidForSalesInvoice((int) $locked->id, $locked->getConnectionName())
                : (float) $locked->amount_paid;
            $subtotal = (float) $locked->lines()->sum('line_total');
            $nextExtraCost = $extraCost ?? (float) $locked->extra_cost;
            $nextDiscount = $discount ?? (float) $locked->discount;
            $differenceAmount = $this->differenceAmount($locked, $subtotal, $nextExtraCost);
            $grandTotal = $subtotal + $nextExtraCost - $nextDiscount + $differenceAmount;

            if ($grandTotal < -0.0001) {
                $error = 'الخصم أكبر من قيمة الفاتورة.';

                return;
            }

            $nextBalance = $grandTotal - $paid;

            if ($paid - $grandTotal > 0.0001) {
                $error = 'المدفوع أكبر من الإجمالي بعد التعديل.';

                return;
            }

            $contractError = app(InstallmentContractService::class)->validateSalesInvoiceUpdate(
                $locked,
                $grandTotal,
                $nextBalance,
            );

            if ($contractError !== null) {
                $error = $contractError;

                return;
            }

            $locked->update([
                'lines_subtotal' => $subtotal,
                'extra_cost' => $nextExtraCost,
                'discount' => $nextDiscount,
                'difference_amount' => $differenceAmount,
                'grand_total' => $grandTotal,
                'amount_paid' => $paid,
                'balance' => $nextBalance,
            ]);

            app(InstallmentContractService::class)->syncFromSalesInvoice($locked->refresh());
            $this->logUpdated($locked);
        });

        return $error;
    }

    protected function differenceAmount(SalesInvoice $invoice, float $subtotal, float $extraCost): float
    {
        if ((int) $invoice->payment_method_id !== (int) config('erp.payment_method_codes.installment')) {
            return (float) $invoice->difference_amount;
        }

        return ($subtotal + $extraCost) * (float) $invoice->rate_markup / 100;
    }

    protected function lockInvoice(SalesInvoice $invoice): SalesInvoice
    {
        return SalesInvoice::query()
            ->whereKey($invoice->id)
            ->lockForUpdate()
            ->firstOrFail();
    }

    protected function logUpdated(SalesInvoice $invoice): void
    {
        SystemOperationLogger::updated(
            SystemOperationType::SALE,
            $invoice->id,
            SystemOperationContext::customer($invoice->customer_id ? (int) $invoice->customer_id : null),
        );
    }
}
