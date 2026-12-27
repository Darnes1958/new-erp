<?php

namespace App\Services\Payments;

use App\Enums\ReceiptTransactionKind;
use App\Models\CashBox;
use App\Models\CustomerReceipt;
use App\Models\SalesInvoice;
use App\Services\SystemOperationLogger;
use App\Support\SystemOperationContext;
use App\Support\SystemOperationType;
use Illuminate\Support\Facades\Auth;
use RuntimeException;

class CustomerReceiptService
{
    /** @return list<int> */
    public function collectionKinds(): array
    {
        return ReceiptTransactionKind::collectionValues();
    }

    /** @return list<int> */
    public function paymentKinds(): array
    {
        return ReceiptTransactionKind::paymentValues();
    }

    public function prepareAttributes(array $data): array
    {
        $kindValue = $data['transaction_kind'];
        $kind = is_object($kindValue) ? $kindValue->value : (int) $kindValue;
        $data['transaction_kind'] = $kind;

        $paymentMethodId = (int) ($data['payment_method_id'] ?? 1);

        $data['flow_direction'] = ReceiptTransactionKind::from($kind)->defaultFlowDirection();

        if ($paymentMethodId === 1) {
            $data['bank_account_id'] = null;

            if (empty($data['cash_box_id'])) {
                $data['cash_box_id'] = CashBox::query()
                    ->where('assigned_user_id', Auth::id())
                    ->where('is_active', true)
                    ->value('id');
            }

            if (empty($data['cash_box_id'])) {
                throw new RuntimeException('يجب اختيار الخزينة');
            }
        }

        if ($paymentMethodId === 2) {
            $data['cash_box_id'] = null;

            if (empty($data['bank_account_id'])) {
                throw new RuntimeException('يجب اختيار المصرف');
            }
        }

        if (ReceiptTransactionKind::requiresInvoiceWarehouse($kind)) {
            $invoiceId = $data['sales_invoice_id'] ?? null;

            if (! $invoiceId) {
                throw new RuntimeException('يجب اختيار الفاتورة');
            }

            $warehouseId = SalesInvoice::query()->whereKey($invoiceId)->value('warehouse_id');

            if (! $warehouseId) {
                throw new RuntimeException('الفاتورة لا تحتوي على مخزن');
            }

            $data['warehouse_id'] = $warehouseId;
        } elseif (ReceiptTransactionKind::isInvoiceLinked($kind) && ! empty($data['sales_invoice_id'])) {
            $data['warehouse_id'] = SalesInvoice::query()
                ->whereKey($data['sales_invoice_id'])
                ->value('warehouse_id') ?? $data['warehouse_id'] ?? null;
        } elseif (Auth::user()?->warehouse_id) {
            $data['warehouse_id'] = Auth::user()->warehouse_id;
        }

        if (! ReceiptTransactionKind::isInvoiceLinked($kind)) {
            $data['sales_invoice_id'] = null;
        }

        $data['created_by'] ??= Auth::id();

        return $data;
    }

    /** Legacy converted receipts of type 9 record payments made with the invoice. */
    public const LEGACY_INVOICE_COLLECTION = 9;

    public const LEGACY_RETURN_NOTE = 'فاتورة ترجيع مبيعات';

    /** @return list<int> */
    public function invoiceCollectionKinds(): array
    {
        return [...$this->collectionKinds(), self::LEGACY_INVOICE_COLLECTION];
    }

    public function paidForSalesInvoice(int $salesInvoiceId, ?string $connection = null, bool $excludeEntryReceipt = false): float
    {
        $query = fn () => ($connection !== null ? CustomerReceipt::on($connection) : CustomerReceipt::query())
            ->where('sales_invoice_id', $salesInvoiceId)
            ->when($excludeEntryReceipt, fn ($q) => $q->where('transaction_kind', '<>', ReceiptTransactionKind::WithInvoiceCollection->value));

        // Cancelling a receipt deletes it, so only active receipts remain.
        $collected = (float) $query()
            ->whereIn('transaction_kind', $this->invoiceCollectionKinds())
            ->sum('amount');

        $paidOut = (float) $query()
            ->whereIn('transaction_kind', $this->paymentKinds())
            ->where(function ($q): void {
                // Legacy converted return records did not reduce the invoice's recorded payment.
                $q->where('transaction_kind', '<>', ReceiptTransactionKind::WithInvoicePayment->value)
                    ->orWhereNull('notes')
                    ->orWhere('notes', 'not like', self::LEGACY_RETURN_NOTE.'%');
            })
            ->sum('amount');

        return round($collected - $paidOut, 3);
    }

    public function syncSalesInvoice(?int $salesInvoiceId): void
    {
        if (! $salesInvoiceId) {
            return;
        }

        $invoice = SalesInvoice::query()->find($salesInvoiceId);

        if (! $invoice) {
            return;
        }

        $paid = $this->paidForSalesInvoice($salesInvoiceId, $invoice->getConnectionName());

        $invoice->forceFill([
            'amount_paid' => $paid,
            'balance' => (float) $invoice->grand_total - $paid,
        ])->saveQuietly();
    }

    public function afterSaved(CustomerReceipt $receipt, ?int $previousInvoiceId = null): void
    {
        if ($previousInvoiceId && $previousInvoiceId !== $receipt->sales_invoice_id) {
            $this->syncSalesInvoice($previousInvoiceId);
        }

        if ($receipt->sales_invoice_id) {
            $this->syncSalesInvoice((int) $receipt->sales_invoice_id);
        }

        SystemOperationLogger::updated(
            SystemOperationType::CUSTOMER_RECEIPT,
            $receipt->id,
            SystemOperationContext::customer($receipt->customer_id ? (int) $receipt->customer_id : null),
        );
    }

    public function afterDeleted(CustomerReceipt $receipt): void
    {
        if ($receipt->sales_invoice_id) {
            $this->syncSalesInvoice((int) $receipt->sales_invoice_id);
        }

        SystemOperationLogger::cancelled(
            SystemOperationType::CUSTOMER_RECEIPT,
            $receipt->id,
            SystemOperationContext::customer($receipt->customer_id ? (int) $receipt->customer_id : null),
        );
    }
}
