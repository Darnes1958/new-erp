<?php

namespace App\Services\Finance;

use App\Enums\RentTransactionType;
use App\Enums\SalaryTransactionType;
use App\Models\Expense;
use App\Models\RentProfile;
use App\Models\RentTransaction;
use App\Models\SalaryProfile;
use App\Models\SalaryTransaction;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

class FinanceMovementReportService
{
    public function expensesQuery(?int $expenseTypeId, ?string $dateFrom, ?string $dateTo): Builder
    {
        return Expense::query()
            ->with(['bankAccount', 'cashBox'])
            ->when(filled($expenseTypeId), fn (Builder $query): Builder => $query->where('expense_type_id', $expenseTypeId))
            ->when(filled($dateFrom), fn (Builder $query): Builder => $query->whereDate('expense_date', '>=', $dateFrom))
            ->when(filled($dateTo), fn (Builder $query): Builder => $query->whereDate('expense_date', '<=', $dateTo));
    }

    public function salaryTransactionsQuery(?int $salaryProfileId, ?string $dateFrom = null, ?string $dateTo = null): Builder
    {
        return SalaryTransaction::query()
            ->with(['bankAccount', 'cashBox'])
            ->when(filled($salaryProfileId), fn (Builder $query): Builder => $query->where('salary_profile_id', $salaryProfileId))
            ->when(filled($dateFrom), fn (Builder $query): Builder => $query->whereDate('transaction_date', '>=', $dateFrom))
            ->when(filled($dateTo), fn (Builder $query): Builder => $query->whereDate('transaction_date', '<=', $dateTo));
    }

    public function salaryPostedAmount(SalaryTransaction $transaction): ?float
    {
        if (! in_array($transaction->transaction_type, [SalaryTransactionType::Salary, SalaryTransactionType::Addition], true)) {
            return null;
        }

        return (float) $transaction->amount;
    }

    public function salaryWithdrawnAmount(SalaryTransaction $transaction): ?float
    {
        if (! in_array($transaction->transaction_type, [SalaryTransactionType::Withdrawal, SalaryTransactionType::Deduction], true)) {
            return null;
        }

        return (float) $transaction->amount;
    }

    public function rentTransactionsQuery(?int $rentProfileId, ?string $dateFrom = null, ?string $dateTo = null): Builder
    {
        return RentTransaction::query()
            ->with(['bankAccount', 'cashBox'])
            ->when(filled($rentProfileId), fn (Builder $query): Builder => $query->where('rent_profile_id', $rentProfileId))
            ->when(filled($dateFrom), fn (Builder $query): Builder => $query->whereDate('transaction_date', '>=', $dateFrom))
            ->when(filled($dateTo), fn (Builder $query): Builder => $query->whereDate('transaction_date', '<=', $dateTo));
    }

    public function rentPostedAmount(RentTransaction $transaction): ?float
    {
        if ($transaction->transaction_type !== RentTransactionType::Rent) {
            return null;
        }

        return (float) $transaction->amount;
    }

    public function rentWithdrawnAmount(RentTransaction $transaction): ?float
    {
        if ($transaction->transaction_type !== RentTransactionType::Withdrawal) {
            return null;
        }

        return (float) $transaction->amount;
    }

    public function paymentSourceLabel(Model $record): string
    {
        if ($record->bank_account_id) {
            return (string) ($record->bankAccount?->name ?? '—');
        }

        if ($record->cash_box_id) {
            return (string) ($record->cashBox?->name ?? '—');
        }

        return '—';
    }

    public function expensePaymentSourceLabel(Expense $expense): string
    {
        return $this->paymentSourceLabel($expense);
    }

    /**
     * @param  Collection<int, Expense|SalaryTransaction|RentTransaction>  $rows
     */
    public function totalAmount(Collection $rows): float
    {
        return round((float) $rows->sum(fn (Model $row): float => (float) $row->amount), 3);
    }

    public function resolveSalaryProfile(?int $salaryProfileId): ?SalaryProfile
    {
        if (! filled($salaryProfileId)) {
            return null;
        }

        return SalaryProfile::query()->find($salaryProfileId);
    }

    public function resolveRentProfile(?int $rentProfileId): ?RentProfile
    {
        if (! filled($rentProfileId)) {
            return null;
        }

        return RentProfile::query()->find($rentProfileId);
    }

    public function formatPeriodMonth(?string $periodMonth): string
    {
        if (! filled($periodMonth) || $periodMonth === '0') {
            return '—';
        }

        return $periodMonth;
    }
}
