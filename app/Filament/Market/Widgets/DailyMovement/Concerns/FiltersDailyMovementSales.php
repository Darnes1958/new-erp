<?php

namespace App\Filament\Market\Widgets\DailyMovement\Concerns;

use App\Filament\Market\Widgets\DailyMovement\Summary\SalesSummaryTableWidget;
use App\Support\SalesPaymentFilter;
use Illuminate\Database\Eloquent\Builder;

trait FiltersDailyMovementSales
{
    public string $salesPaymentFilter = 'all';

    public function setSalesPaymentFilter(string $filter): void
    {
        if (! array_key_exists($filter, SalesPaymentFilter::OPTIONS)) {
            return;
        }

        $this->salesPaymentFilter = $filter;
        $this->resetPage();
        $this->flushCachedTableRecords();
    }

    protected function filteredSalesQuery(): Builder
    {
        $query = $this->dailyMovementService()->salesDetailQuery(
            $this->dateFrom,
            $this->dateTo,
            $this->warehouseId,
        );

        return SalesPaymentFilter::apply($query, $this->salesPaymentFilter);
    }

    public function getSalesPaymentTotals(): array
    {
        $query = $this->filteredSalesQuery()->setEagerLoads([]);

        if ($this instanceof SalesSummaryTableWidget) {
            $query->join('warehouses', 'warehouses.id', '=', 'sales_invoices.warehouse_id');
        }

        $row = $query
            ->reorder()
            ->selectRaw('COUNT(*) as invoice_count, COALESCE(SUM(sales_invoices.grand_total), 0) as total_amount, COALESCE(SUM(sales_invoices.amount_paid), 0) as paid_amount, COALESCE(SUM(sales_invoices.balance), 0) as balance_amount')
            ->toBase()
            ->first();

        return [
            'count' => (int) ($row->invoice_count ?? 0),
            'total' => (float) ($row->total_amount ?? 0),
            'paid' => (float) ($row->paid_amount ?? 0),
            'balance' => (float) ($row->balance_amount ?? 0),
        ];
    }
}
