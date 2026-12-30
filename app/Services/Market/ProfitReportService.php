<?php

namespace App\Services\Market;

use App\Enums\RentTransactionType;
use App\Enums\SalaryTransactionType;
use App\Models\Expense;
use App\Models\InventoryCountLine;
use App\Models\RentTransaction;
use App\Models\SalaryTransaction;
use App\Models\SalesInvoice;
use App\Models\SalesInvoiceLine;
use App\Models\Warehouse;
use Illuminate\Support\Collection;

class ProfitReportService
{
    /**
     * @return array<int, string>
     */
    public function availableYears(): array
    {
        $years = SalesInvoice::query()
            ->selectRaw('DISTINCT YEAR(invoice_date) AS year')
            ->orderByDesc('year')
            ->pluck('year', 'year')
            ->all();

        if ($years === []) {
            $years[(int) now()->format('Y')] = (int) now()->format('Y');
        }

        return $years;
    }

    public function adminExpensesTotal(int $year): float
    {
        return (float) Expense::query()
            ->whereYear('expense_date', $year)
            ->whereNull('warehouse_id')
            ->sum('amount');
    }

    public function adminExpensesTotalForPeriod(?string $dateFrom, ?string $dateTo): float
    {
        return (float) Expense::query()
            ->whereNull('warehouse_id')
            ->when(filled($dateFrom), fn ($query) => $query->whereDate('expense_date', '>=', $dateFrom))
            ->when(filled($dateTo), fn ($query) => $query->whereDate('expense_date', '<=', $dateTo))
            ->sum('amount');
    }

    /**
     * @return Collection<int, array{
     *     warehouse_id: int,
     *     warehouse_name: string,
     *     sales_cash: float,
     *     rebh_cash: float,
     *     sales_installment: float,
     *     rebh_installment: float,
     *     sales_total: float,
     *     rebh: float,
     *     masr: float,
     *     sal: float,
     *     rent: float,
     *     ksm: float,
     *     safi: float
     * }>
     */
    public function warehousePeriodSummary(?string $dateFrom, ?string $dateTo): Collection
    {
        $installmentPaymentMethodId = (int) config('erp.payment_method_codes.installment');
        $salesByWarehouse = $this->salesByWarehouseForPeriod($dateFrom, $dateTo, $installmentPaymentMethodId);
        $profitByWarehouse = $this->profitByWarehouseForPeriod($dateFrom, $dateTo, $installmentPaymentMethodId);
        $discountsByWarehouse = $this->discountsByWarehouseForPeriod($dateFrom, $dateTo);
        $expensesByWarehouse = $this->expensesByWarehouseForPeriod($dateFrom, $dateTo);
        $salariesByWarehouse = $this->salariesByWarehouseForPeriod($dateFrom, $dateTo);
        $rentsByWarehouse = $this->rentsByWarehouseForPeriod($dateFrom, $dateTo);

        $warehouseIds = collect()
            ->merge($salesByWarehouse->keys())
            ->merge($profitByWarehouse->keys())
            ->merge($discountsByWarehouse->keys())
            ->merge($expensesByWarehouse->keys())
            ->merge($salariesByWarehouse->keys())
            ->merge($rentsByWarehouse->keys())
            ->unique()
            ->filter()
            ->values();

        $warehouseNames = Warehouse::query()
            ->whereIn('id', $warehouseIds)
            ->pluck('name', 'id');

        return $warehouseIds
            ->map(function ($warehouseId) use (
                $warehouseNames,
                $salesByWarehouse,
                $profitByWarehouse,
                $discountsByWarehouse,
                $expensesByWarehouse,
                $salariesByWarehouse,
                $rentsByWarehouse,
            ): array {
                $sales = $salesByWarehouse->get($warehouseId, ['cash' => 0.0, 'installment' => 0.0]);
                $profit = $profitByWarehouse->get($warehouseId, ['cash' => 0.0, 'installment' => 0.0]);
                $salesCash = round((float) $sales['cash'], 3);
                $salesInstallment = round((float) $sales['installment'], 3);
                $rebhCash = round((float) $profit['cash'], 3);
                $rebhInstallment = round((float) $profit['installment'], 3);
                $rebh = round($rebhCash + $rebhInstallment, 3);
                $masr = round((float) $expensesByWarehouse->get($warehouseId, 0), 3);
                $sal = round((float) $salariesByWarehouse->get($warehouseId, 0), 3);
                $rent = round((float) $rentsByWarehouse->get($warehouseId, 0), 3);
                $ksm = round((float) $discountsByWarehouse->get($warehouseId, 0), 3);

                return [
                    'warehouse_id' => (int) $warehouseId,
                    'warehouse_name' => (string) ($warehouseNames[$warehouseId] ?? '—'),
                    'sales_cash' => $salesCash,
                    'rebh_cash' => $rebhCash,
                    'sales_installment' => $salesInstallment,
                    'rebh_installment' => $rebhInstallment,
                    'sales_total' => round($salesCash + $salesInstallment, 3),
                    'rebh' => $rebh,
                    'masr' => $masr,
                    'sal' => $sal,
                    'rent' => $rent,
                    'ksm' => $ksm,
                    'safi' => round($rebh - $masr - $sal - $rent - $ksm, 3),
                ];
            })
            ->sortBy('warehouse_name', SORT_NATURAL)
            ->values();
    }

    public function hasInventoryCountForYear(int $year, ?int $warehouseId = null): bool
    {
        return InventoryCountLine::query()
            ->whereNotNull('posted_at')
            ->whereHas('session', fn ($query) => $query->where('year', $year))
            ->when(
                filled($warehouseId),
                fn ($query) => $query->where('warehouse_id', $warehouseId),
            )
            ->exists();
    }

    public function inventorySurplusTotal(int $year, ?int $warehouseId = null): float
    {
        return (float) InventoryCountLine::query()
            ->whereNotNull('posted_at')
            ->where('value_amount', '>=', 0)
            ->whereHas('session', fn ($query) => $query->where('year', $year))
            ->when(
                filled($warehouseId),
                fn ($query) => $query->where('warehouse_id', $warehouseId),
            )
            ->sum('value_amount');
    }

    public function inventoryDeficitTotal(int $year, ?int $warehouseId = null): float
    {
        return (float) InventoryCountLine::query()
            ->whereNotNull('posted_at')
            ->where('value_amount', '<', 0)
            ->whereHas('session', fn ($query) => $query->where('year', $year))
            ->when(
                filled($warehouseId),
                fn ($query) => $query->where('warehouse_id', $warehouseId),
            )
            ->sum('value_amount');
    }

    /**
     * @return Collection<int, array{
     *     month: int,
     *     month_name: string,
     *     rebh: float,
     *     rebh_cash: float,
     *     rebh_installment: float,
     *     masr: float,
     *     sal: float,
     *     rent: float,
     *     ksm: float,
     *     safi: float
     * }>
     */
    public function monthlySummary(int $year, ?int $warehouseId = null): Collection
    {
        /** @var array<int, array{month: int, month_name: string, rebh: float, rebh_cash: float, rebh_installment: float, masr: float, sal: float, rent: float, ksm: float, safi: float}> $rows */
        $rows = [];

        for ($month = 1; $month <= 12; $month++) {
            $rows[$month] = [
                'month' => $month,
                'month_name' => $this->monthName($month),
                'rebh' => 0.0,
                'rebh_cash' => 0.0,
                'rebh_installment' => 0.0,
                'masr' => 0.0,
                'sal' => 0.0,
                'rent' => 0.0,
                'ksm' => 0.0,
                'safi' => 0.0,
            ];
        }

        foreach ($this->profitByMonth($year, $warehouseId) as $month => $amount) {
            $rows[$month]['rebh'] = round((float) $amount, 3);
        }

        foreach ($this->profitByMonth($year, $warehouseId, installment: false) as $month => $amount) {
            $rows[$month]['rebh_cash'] = round((float) $amount, 3);
        }

        foreach ($this->profitByMonth($year, $warehouseId, installment: true) as $month => $amount) {
            $rows[$month]['rebh_installment'] = round((float) $amount, 3);
        }

        foreach ($this->discountsByMonth($year, $warehouseId) as $month => $amount) {
            $rows[$month]['ksm'] = round((float) $amount, 3);
        }

        foreach ($this->expensesByMonth($year, $warehouseId) as $month => $amount) {
            $rows[$month]['masr'] = round((float) $amount, 3);
        }

        foreach ($this->salariesByMonth($year, $warehouseId) as $month => $amount) {
            $rows[$month]['sal'] = round((float) $amount, 3);
        }

        foreach ($this->rentsByMonth($year, $warehouseId) as $month => $amount) {
            $rows[$month]['rent'] = round((float) $amount, 3);
        }

        return collect($rows)
            ->map(function (array $row): array {
                $row['safi'] = round(
                    $row['rebh'] - $row['masr'] - $row['sal'] - $row['rent'] - $row['ksm'],
                    3,
                );

                return $row;
            })
            ->values();
    }

    /**
     * @return Collection<int, float>
     */
    protected function profitByMonth(int $year, ?int $warehouseId, ?bool $installment = null): Collection
    {
        $installmentPaymentMethodId = (int) config('erp.payment_method_codes.installment');

        return SalesInvoiceLine::query()
            ->join('sales_invoices', 'sales_invoices.id', '=', 'sales_invoice_lines.sales_invoice_id')
            ->whereYear('sales_invoices.invoice_date', $year)
            ->when(
                filled($warehouseId),
                fn ($query) => $query->where('sales_invoices.warehouse_id', $warehouseId),
            )
            ->when(
                $installment === true,
                fn ($query) => $query->where('sales_invoices.payment_method_id', $installmentPaymentMethodId),
            )
            ->when(
                $installment === false,
                fn ($query) => $query->where('sales_invoices.payment_method_id', '!=', $installmentPaymentMethodId),
            )
            ->selectRaw('MONTH(sales_invoices.invoice_date) AS month')
            ->selectRaw('COALESCE(SUM(sales_invoice_lines.profit), 0) AS total')
            ->groupByRaw('MONTH(sales_invoices.invoice_date)')
            ->pluck('total', 'month');
    }

    /**
     * @return Collection<int, float>
     */
    protected function discountsByMonth(int $year, ?int $warehouseId): Collection
    {
        return SalesInvoice::query()
            ->whereYear('invoice_date', $year)
            ->when(
                filled($warehouseId),
                fn ($query) => $query->where('warehouse_id', $warehouseId),
            )
            ->selectRaw('MONTH(invoice_date) AS month')
            ->selectRaw('COALESCE(SUM(discount), 0) AS total')
            ->groupByRaw('MONTH(invoice_date)')
            ->pluck('total', 'month');
    }

    /**
     * @return Collection<int, float>
     */
    protected function expensesByMonth(int $year, ?int $warehouseId): Collection
    {
        return Expense::query()
            ->whereYear('expense_date', $year)
            ->when(
                filled($warehouseId),
                fn ($query) => $query->where('warehouse_id', $warehouseId),
            )
            ->selectRaw('MONTH(expense_date) AS month')
            ->selectRaw('COALESCE(SUM(amount), 0) AS total')
            ->groupByRaw('MONTH(expense_date)')
            ->pluck('total', 'month');
    }

    /**
     * @return Collection<int, float>
     */
    protected function salariesByMonth(int $year, ?int $warehouseId): Collection
    {
        $monthExpression = $this->salaryPeriodMonthExpression();

        $salaries = SalaryTransaction::query()
            ->join('salary_profiles', 'salary_profiles.id', '=', 'salary_transactions.salary_profile_id')
            ->where('salary_transactions.transaction_type', SalaryTransactionType::Salary->value)
            ->where(function ($query) use ($year): void {
                $query->where('salary_transactions.period_month', 'like', $year.'/%')
                    ->orWhere('salary_transactions.period_month', 'like', $year.'-%');
            })
            ->when(
                filled($warehouseId),
                fn ($query) => $query->where('salary_profiles.warehouse_id', $warehouseId),
            )
            ->selectRaw($monthExpression.' AS month')
            ->selectRaw('COALESCE(SUM(salary_transactions.amount), 0) AS total')
            ->groupByRaw($monthExpression)
            ->pluck('total', 'month');

        $additions = SalaryTransaction::query()
            ->join('salary_profiles', 'salary_profiles.id', '=', 'salary_transactions.salary_profile_id')
            ->where('salary_transactions.transaction_type', SalaryTransactionType::Addition->value)
            ->whereYear('salary_transactions.transaction_date', $year)
            ->when(
                filled($warehouseId),
                fn ($query) => $query->where('salary_profiles.warehouse_id', $warehouseId),
            )
            ->selectRaw('MONTH(salary_transactions.transaction_date) AS month')
            ->selectRaw('COALESCE(SUM(salary_transactions.amount), 0) AS total')
            ->groupByRaw('MONTH(salary_transactions.transaction_date)')
            ->pluck('total', 'month');

        $unperioded = SalaryTransaction::query()
            ->join('salary_profiles', 'salary_profiles.id', '=', 'salary_transactions.salary_profile_id')
            ->where('salary_transactions.transaction_type', SalaryTransactionType::Salary->value)
            ->whereYear('salary_transactions.transaction_date', $year)
            ->where(function ($query): void {
                $query->whereNull('salary_transactions.period_month')
                    ->orWhere('salary_transactions.period_month', '')
                    ->orWhere('salary_transactions.period_month', '0')
                    ->orWhere(function ($invalid): void {
                        $invalid->where('salary_transactions.period_month', 'not like', '[0-9][0-9][0-9][0-9]/[0-9][0-9]')
                            ->where('salary_transactions.period_month', 'not like', '[0-9][0-9][0-9][0-9]-[0-9][0-9]');
                    });
            })
            ->when(
                filled($warehouseId),
                fn ($query) => $query->where('salary_profiles.warehouse_id', $warehouseId),
            )
            ->selectRaw('MONTH(salary_transactions.transaction_date) AS month')
            ->selectRaw('COALESCE(SUM(salary_transactions.amount), 0) AS total')
            ->groupByRaw('MONTH(salary_transactions.transaction_date)')
            ->pluck('total', 'month');

        foreach ([$additions, $unperioded] as $extra) {
            foreach ($extra as $month => $amount) {
                $salaries[$month] = (float) ($salaries[$month] ?? 0) + (float) $amount;
            }
        }

        return $salaries;
    }

    /**
     * @return Collection<int, float>
     */
    protected function rentsByMonth(int $year, ?int $warehouseId): Collection
    {
        $monthExpression = <<<'SQL'
TRY_CAST(
    SUBSTRING(
        rent_transactions.period_month,
        COALESCE(
            NULLIF(CHARINDEX('/', rent_transactions.period_month), 0),
            NULLIF(CHARINDEX('-', rent_transactions.period_month), 0)
        ) + 1,
        2
    ) AS int
)
SQL;

        return RentTransaction::query()
            ->join('rent_profiles', 'rent_profiles.id', '=', 'rent_transactions.rent_profile_id')
            ->where('rent_transactions.transaction_type', RentTransactionType::Rent->value)
            ->where(function ($query) use ($year): void {
                $query->where('rent_transactions.period_month', 'like', $year.'/%')
                    ->orWhere('rent_transactions.period_month', 'like', $year.'-%');
            })
            ->when(
                filled($warehouseId),
                fn ($query) => $query->where('rent_profiles.warehouse_id', $warehouseId),
            )
            ->selectRaw($monthExpression.' AS month')
            ->selectRaw('COALESCE(SUM(rent_transactions.amount), 0) AS total')
            ->groupByRaw($monthExpression)
            ->pluck('total', 'month');
    }

    /**
     * @return Collection<int, array{cash: float, installment: float}>
     */
    protected function salesByWarehouseForPeriod(?string $dateFrom, ?string $dateTo, int $installmentPaymentMethodId): Collection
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
    protected function profitByWarehouseForPeriod(?string $dateFrom, ?string $dateTo, int $installmentPaymentMethodId): Collection
    {
        $rows = SalesInvoiceLine::query()
            ->join('sales_invoices', 'sales_invoices.id', '=', 'sales_invoice_lines.sales_invoice_id')
            ->whereNotNull('sales_invoices.warehouse_id')
            ->when(filled($dateFrom), fn ($query) => $query->whereDate('sales_invoices.invoice_date', '>=', $dateFrom))
            ->when(filled($dateTo), fn ($query) => $query->whereDate('sales_invoices.invoice_date', '<=', $dateTo))
            ->selectRaw('sales_invoices.warehouse_id AS warehouse_id')
            ->selectRaw('COALESCE(SUM(CASE WHEN sales_invoices.payment_method_id = ? THEN sales_invoice_lines.profit ELSE 0 END), 0) AS installment_total', [$installmentPaymentMethodId])
            ->selectRaw('COALESCE(SUM(CASE WHEN sales_invoices.payment_method_id <> ? THEN sales_invoice_lines.profit ELSE 0 END), 0) AS cash_total', [$installmentPaymentMethodId])
            ->groupBy('sales_invoices.warehouse_id')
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
    protected function discountsByWarehouseForPeriod(?string $dateFrom, ?string $dateTo): Collection
    {
        return SalesInvoice::query()
            ->whereNotNull('warehouse_id')
            ->when(filled($dateFrom), fn ($query) => $query->whereDate('invoice_date', '>=', $dateFrom))
            ->when(filled($dateTo), fn ($query) => $query->whereDate('invoice_date', '<=', $dateTo))
            ->selectRaw('warehouse_id')
            ->selectRaw('COALESCE(SUM(discount), 0) AS total')
            ->groupBy('warehouse_id')
            ->pluck('total', 'warehouse_id')
            ->map(fn ($total): float => (float) $total);
    }

    /**
     * @return Collection<int, float>
     */
    protected function expensesByWarehouseForPeriod(?string $dateFrom, ?string $dateTo): Collection
    {
        return Expense::query()
            ->whereNotNull('warehouse_id')
            ->when(filled($dateFrom), fn ($query) => $query->whereDate('expense_date', '>=', $dateFrom))
            ->when(filled($dateTo), fn ($query) => $query->whereDate('expense_date', '<=', $dateTo))
            ->selectRaw('warehouse_id')
            ->selectRaw('COALESCE(SUM(amount), 0) AS total')
            ->groupBy('warehouse_id')
            ->pluck('total', 'warehouse_id')
            ->map(fn ($total): float => (float) $total);
    }

    /**
     * @return Collection<int, float>
     */
    protected function salariesByWarehouseForPeriod(?string $dateFrom, ?string $dateTo): Collection
    {
        $periodStart = "TRY_CONVERT(date, CONCAT(REPLACE(salary_transactions.period_month, '/', '-'), '-01'))";

        $salaries = SalaryTransaction::query()
            ->join('salary_profiles', 'salary_profiles.id', '=', 'salary_transactions.salary_profile_id')
            ->whereNotNull('salary_profiles.warehouse_id')
            ->where('salary_transactions.transaction_type', SalaryTransactionType::Salary->value)
            ->where(function ($query) use ($dateFrom, $dateTo, $periodStart): void {
                $query->where(function ($period) use ($dateFrom, $dateTo, $periodStart): void {
                    $period->where(function ($format): void {
                        $format->where('salary_transactions.period_month', 'like', '[0-9][0-9][0-9][0-9]/[0-9][0-9]')
                            ->orWhere('salary_transactions.period_month', 'like', '[0-9][0-9][0-9][0-9]-[0-9][0-9]');
                    })
                        ->when(filled($dateFrom), fn ($bounded) => $bounded->whereRaw("EOMONTH({$periodStart}) >= ?", [$dateFrom]))
                        ->when(filled($dateTo), fn ($bounded) => $bounded->whereRaw("{$periodStart} <= ?", [$dateTo]));
                })->orWhere(function ($fallback) use ($dateFrom, $dateTo): void {
                    $fallback->where(function ($invalid): void {
                        $invalid->whereNull('salary_transactions.period_month')
                            ->orWhere('salary_transactions.period_month', '')
                            ->orWhere('salary_transactions.period_month', '0')
                            ->orWhere(function ($format): void {
                                $format->where('salary_transactions.period_month', 'not like', '[0-9][0-9][0-9][0-9]/[0-9][0-9]')
                                    ->where('salary_transactions.period_month', 'not like', '[0-9][0-9][0-9][0-9]-[0-9][0-9]');
                            });
                    })
                        ->when(filled($dateFrom), fn ($bounded) => $bounded->whereDate('salary_transactions.transaction_date', '>=', $dateFrom))
                        ->when(filled($dateTo), fn ($bounded) => $bounded->whereDate('salary_transactions.transaction_date', '<=', $dateTo));
                });
            })
            ->selectRaw('salary_profiles.warehouse_id AS warehouse_id')
            ->selectRaw('COALESCE(SUM(salary_transactions.amount), 0) AS total')
            ->groupBy('salary_profiles.warehouse_id')
            ->pluck('total', 'warehouse_id')
            ->map(fn ($total): float => (float) $total);

        $additions = SalaryTransaction::query()
            ->join('salary_profiles', 'salary_profiles.id', '=', 'salary_transactions.salary_profile_id')
            ->whereNotNull('salary_profiles.warehouse_id')
            ->where('salary_transactions.transaction_type', SalaryTransactionType::Addition->value)
            ->when(filled($dateFrom), fn ($query) => $query->whereDate('salary_transactions.transaction_date', '>=', $dateFrom))
            ->when(filled($dateTo), fn ($query) => $query->whereDate('salary_transactions.transaction_date', '<=', $dateTo))
            ->selectRaw('salary_profiles.warehouse_id AS warehouse_id')
            ->selectRaw('COALESCE(SUM(salary_transactions.amount), 0) AS total')
            ->groupBy('salary_profiles.warehouse_id')
            ->pluck('total', 'warehouse_id')
            ->map(fn ($total): float => (float) $total);

        return $salaries->keys()
            ->merge($additions->keys())
            ->unique()
            ->mapWithKeys(fn ($warehouseId): array => [
                (int) $warehouseId => round((float) $salaries->get($warehouseId, 0) + (float) $additions->get($warehouseId, 0), 3),
            ]);
    }

    protected function salaryPeriodMonthExpression(): string
    {
        return <<<'SQL'
TRY_CAST(
    SUBSTRING(
        salary_transactions.period_month,
        COALESCE(
            NULLIF(CHARINDEX('/', salary_transactions.period_month), 0),
            NULLIF(CHARINDEX('-', salary_transactions.period_month), 0)
        ) + 1,
        2
    ) AS int
)
SQL;
    }

    /**
     * @return Collection<int, float>
     */
    protected function rentsByWarehouseForPeriod(?string $dateFrom, ?string $dateTo): Collection
    {
        return RentTransaction::query()
            ->join('rent_profiles', 'rent_profiles.id', '=', 'rent_transactions.rent_profile_id')
            ->where('rent_transactions.transaction_type', RentTransactionType::Rent->value)
            ->whereNotNull('rent_profiles.warehouse_id')
            ->when(filled($dateFrom), fn ($query) => $query->whereDate('rent_transactions.transaction_date', '>=', $dateFrom))
            ->when(filled($dateTo), fn ($query) => $query->whereDate('rent_transactions.transaction_date', '<=', $dateTo))
            ->selectRaw('rent_profiles.warehouse_id AS warehouse_id')
            ->selectRaw('COALESCE(SUM(rent_transactions.amount), 0) AS total')
            ->groupBy('rent_profiles.warehouse_id')
            ->pluck('total', 'warehouse_id')
            ->map(fn ($total): float => (float) $total);
    }

    protected function monthName(int $month): string
    {
        return match ($month) {
            1 => 'يناير',
            2 => 'فبراير',
            3 => 'مارس',
            4 => 'أبريل',
            5 => 'مايو',
            6 => 'يونيو',
            7 => 'يوليو',
            8 => 'أغسطس',
            9 => 'سبتمبر',
            10 => 'أكتوبر',
            11 => 'نوفمبر',
            12 => 'ديسمبر',
            default => (string) $month,
        };
    }
}
