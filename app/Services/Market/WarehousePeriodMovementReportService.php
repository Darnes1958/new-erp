<?php

namespace App\Services\Market;

use App\Enums\ReceiptTransactionKind;
use App\Models\CustomerReceipt;
use App\Models\InstallmentDeduction;
use App\Models\InstallmentDeductionArchive;
use App\Models\PurchaseInvoice;
use App\Models\SalesInvoice;
use App\Models\SupplierPayment;
use App\Models\Warehouse;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

class WarehousePeriodMovementReportService
{
    /**
     * @return Collection<int, array{
     *     warehouse_id: int,
     *     warehouse_name: string,
     *     purchases: float,
     *     sales_cash: float,
     *     sales_installment: float,
     *     sales_total: float,
     *     deferred_cash: float,
     *     deferred_installment: float,
     *     collections: float,
     *     payments: float,
     *     installment_collections: float
     * }>
     */
    public function summary(?string $dateFrom, ?string $dateTo): Collection
    {
        $installmentPaymentMethodId = (int) config('erp.payment_method_codes.installment');
        $purchases = $this->purchasesByWarehouse($dateFrom, $dateTo);
        $sales = $this->salesByWarehouse($dateFrom, $dateTo, $installmentPaymentMethodId);
        $deferred = $this->deferredByWarehouse($dateFrom, $dateTo, $installmentPaymentMethodId);
        $collections = $this->collectionsByWarehouse($dateFrom, $dateTo);
        $payments = $this->paymentsByWarehouse($dateFrom, $dateTo);
        $installmentCollections = $this->installmentCollectionsByWarehouse($dateFrom, $dateTo);

        $warehouseIds = collect()
            ->merge($purchases->keys())
            ->merge($sales->keys())
            ->merge($deferred->keys())
            ->merge($collections->keys())
            ->merge($payments->keys())
            ->merge($installmentCollections->keys())
            ->unique()
            ->filter()
            ->values();

        $warehouseNames = Warehouse::query()
            ->whereIn('id', $warehouseIds)
            ->pluck('name', 'id');

        return $warehouseIds
            ->map(function ($warehouseId) use (
                $warehouseNames,
                $purchases,
                $sales,
                $deferred,
                $collections,
                $payments,
                $installmentCollections,
            ): array {
                $salesRow = $sales->get($warehouseId, ['cash' => 0.0, 'installment' => 0.0]);
                $deferredRow = $deferred->get($warehouseId, ['cash' => 0.0, 'installment' => 0.0]);
                $salesCash = round((float) $salesRow['cash'], 3);
                $salesInstallment = round((float) $salesRow['installment'], 3);

                return [
                    'warehouse_id' => (int) $warehouseId,
                    'warehouse_name' => (string) ($warehouseNames[$warehouseId] ?? '—'),
                    'purchases' => round((float) $purchases->get($warehouseId, 0), 3),
                    'sales_cash' => $salesCash,
                    'sales_installment' => $salesInstallment,
                    'sales_total' => round($salesCash + $salesInstallment, 3),
                    'deferred_cash' => round((float) $deferredRow['cash'], 3),
                    'deferred_installment' => round((float) $deferredRow['installment'], 3),
                    'collections' => round((float) $collections->get($warehouseId, 0), 3),
                    'payments' => round((float) $payments->get($warehouseId, 0), 3),
                    'installment_collections' => round((float) $installmentCollections->get($warehouseId, 0), 3),
                ];
            })
            ->sortBy('warehouse_name', SORT_NATURAL)
            ->values();
    }

    /**
     * @return Collection<int, float>
     */
    protected function purchasesByWarehouse(?string $dateFrom, ?string $dateTo): Collection
    {
        return PurchaseInvoice::query()
            ->where('is_adjustment', false)
            ->whereNotNull('warehouse_id')
            ->when(filled($dateFrom), fn ($query) => $query->whereDate('invoice_date', '>=', $dateFrom))
            ->when(filled($dateTo), fn ($query) => $query->whereDate('invoice_date', '<=', $dateTo))
            ->selectRaw('warehouse_id')
            ->selectRaw('COALESCE(SUM(lines_subtotal - discount), 0) AS total')
            ->groupBy('warehouse_id')
            ->pluck('total', 'warehouse_id')
            ->map(fn ($total): float => (float) $total);
    }

    /**
     * @return Collection<int, array{cash: float, installment: float}>
     */
    protected function salesByWarehouse(?string $dateFrom, ?string $dateTo, int $installmentPaymentMethodId): Collection
    {
        $rows = SalesInvoice::query()
            ->whereNotNull('warehouse_id')
            ->when(filled($dateFrom), fn ($query) => $query->whereDate('invoice_date', '>=', $dateFrom))
            ->when(filled($dateTo), fn ($query) => $query->whereDate('invoice_date', '<=', $dateTo))
            ->selectRaw('warehouse_id')
            ->selectRaw('COALESCE(SUM(CASE WHEN payment_method_id = ? THEN grand_total ELSE 0 END), 0) AS installment_total', [$installmentPaymentMethodId])
            ->selectRaw('COALESCE(SUM(CASE WHEN payment_method_id <> ? THEN grand_total ELSE 0 END), 0) AS cash_total', [$installmentPaymentMethodId])
            ->groupBy('warehouse_id')
            ->get();

        return $rows->mapWithKeys(fn ($row): array => [
            (int) $row->warehouse_id => [
                'cash' => (float) $row->cash_total,
                'installment' => (float) $row->installment_total,
            ],
        ]);
    }

    /**
     * @return Collection<int, array{cash: float, installment: float}>
     */
    protected function deferredByWarehouse(?string $dateFrom, ?string $dateTo, int $installmentPaymentMethodId): Collection
    {
        $rows = SalesInvoice::query()
            ->whereNotNull('warehouse_id')
            ->when(filled($dateFrom), fn ($query) => $query->whereDate('invoice_date', '>=', $dateFrom))
            ->when(filled($dateTo), fn ($query) => $query->whereDate('invoice_date', '<=', $dateTo))
            ->selectRaw('warehouse_id')
            ->selectRaw('COALESCE(SUM(CASE WHEN payment_method_id = ? THEN balance ELSE 0 END), 0) AS installment_total', [$installmentPaymentMethodId])
            ->selectRaw('COALESCE(SUM(CASE WHEN payment_method_id <> ? THEN balance ELSE 0 END), 0) AS cash_total', [$installmentPaymentMethodId])
            ->groupBy('warehouse_id')
            ->get();

        return $rows->mapWithKeys(fn ($row): array => [
            (int) $row->warehouse_id => [
                'cash' => (float) $row->cash_total,
                'installment' => (float) $row->installment_total,
            ],
        ]);
    }

    /**
     * @return Collection<int, float>
     */
    protected function collectionsByWarehouse(?string $dateFrom, ?string $dateTo): Collection
    {
        $rows = CustomerReceipt::query()
            ->leftJoin('sales_invoices', 'sales_invoices.id', '=', 'customer_receipts.sales_invoice_id')
            ->whereIn('customer_receipts.transaction_kind', ReceiptTransactionKind::collectionValues())
            ->when(filled($dateFrom), fn ($query) => $query->whereDate('customer_receipts.receipt_date', '>=', $dateFrom))
            ->when(filled($dateTo), fn ($query) => $query->whereDate('customer_receipts.receipt_date', '<=', $dateTo))
            ->selectRaw('COALESCE(customer_receipts.warehouse_id, sales_invoices.warehouse_id) AS warehouse_id')
            ->selectRaw('COALESCE(SUM(customer_receipts.amount), 0) AS total')
            ->groupByRaw('COALESCE(customer_receipts.warehouse_id, sales_invoices.warehouse_id)')
            ->havingRaw('COALESCE(customer_receipts.warehouse_id, sales_invoices.warehouse_id) IS NOT NULL')
            ->get();

        return $rows->mapWithKeys(fn ($row): array => [
            (int) $row->warehouse_id => (float) $row->total,
        ]);
    }

    /**
     * @return Collection<int, float>
     */
    protected function paymentsByWarehouse(?string $dateFrom, ?string $dateTo): Collection
    {
        $rows = SupplierPayment::query()
            ->leftJoin('purchase_invoices', 'purchase_invoices.id', '=', 'supplier_payments.purchase_invoice_id')
            ->whereIn('supplier_payments.transaction_kind', ReceiptTransactionKind::paymentValues())
            ->when(filled($dateFrom), fn ($query) => $query->whereDate('supplier_payments.payment_date', '>=', $dateFrom))
            ->when(filled($dateTo), fn ($query) => $query->whereDate('supplier_payments.payment_date', '<=', $dateTo))
            ->selectRaw('COALESCE(supplier_payments.warehouse_id, purchase_invoices.warehouse_id) AS warehouse_id')
            ->selectRaw('COALESCE(SUM(supplier_payments.amount), 0) AS total')
            ->groupByRaw('COALESCE(supplier_payments.warehouse_id, purchase_invoices.warehouse_id)')
            ->havingRaw('COALESCE(supplier_payments.warehouse_id, purchase_invoices.warehouse_id) IS NOT NULL')
            ->get();

        return $rows->mapWithKeys(fn ($row): array => [
            (int) $row->warehouse_id => (float) $row->total,
        ]);
    }

    /**
     * @return Collection<int, float>
     */
    protected function installmentCollectionsByWarehouse(?string $dateFrom, ?string $dateTo): Collection
    {
        $connection = (new InstallmentDeduction)->getConnectionName() ?? config('database.default');
        $totals = [];

        $activeRows = InstallmentDeduction::query()
            ->join('installment_contracts', 'installment_contracts.id', '=', 'installment_deductions.installment_contract_id')
            ->join('sales_invoices', 'sales_invoices.id', '=', 'installment_contracts.sales_invoice_id')
            ->whereNotNull('sales_invoices.warehouse_id')
            ->when(filled($dateFrom), fn ($query) => $query->whereDate('installment_deductions.deduction_date', '>=', $dateFrom))
            ->when(filled($dateTo), fn ($query) => $query->whereDate('installment_deductions.deduction_date', '<=', $dateTo))
            ->selectRaw('sales_invoices.warehouse_id AS warehouse_id')
            ->selectRaw('COALESCE(SUM(installment_deductions.deducted_amount), 0) AS total')
            ->groupBy('sales_invoices.warehouse_id')
            ->get();

        foreach ($activeRows as $row) {
            $warehouseId = (int) $row->warehouse_id;
            $totals[$warehouseId] = ($totals[$warehouseId] ?? 0) + (float) $row->total;
        }

        if (Schema::connection($connection)->hasTable('installment_deduction_archives')
            && Schema::connection($connection)->hasTable('installment_contract_archives')) {
            $archiveRows = InstallmentDeductionArchive::query()
                ->join('installment_contract_archives', 'installment_contract_archives.id', '=', 'installment_deduction_archives.installment_contract_id')
                ->join('sales_invoices', 'sales_invoices.id', '=', 'installment_contract_archives.sales_invoice_id')
                ->whereNotNull('sales_invoices.warehouse_id')
                ->when(filled($dateFrom), fn ($query) => $query->whereDate('installment_deduction_archives.deduction_date', '>=', $dateFrom))
                ->when(filled($dateTo), fn ($query) => $query->whereDate('installment_deduction_archives.deduction_date', '<=', $dateTo))
                ->selectRaw('sales_invoices.warehouse_id AS warehouse_id')
                ->selectRaw('COALESCE(SUM(installment_deduction_archives.deducted_amount), 0) AS total')
                ->groupBy('sales_invoices.warehouse_id')
                ->get();

            foreach ($archiveRows as $row) {
                $warehouseId = (int) $row->warehouse_id;
                $totals[$warehouseId] = ($totals[$warehouseId] ?? 0) + (float) $row->total;
            }
        }

        return collect($totals);
    }
}
