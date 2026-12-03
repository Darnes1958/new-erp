<?php

namespace App\Services\Installments;

use App\Enums\FundTransferKind;
use App\Models\AggregateBankLedgerEntry;
use App\Models\AggregateBankMovement;
use App\Models\AggregateMovementType;
use App\Models\FundTransfer;
use App\Models\PayrollBank;
use App\Support\CompanySettings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AggregateBankLedgerService
{
    public function movementQuery(?int $payrollBankId, ?string $dateFrom, ?string $dateTo = null): Builder
    {
        $from = $dateFrom ?: '1900-01-01';

        return AggregateBankLedgerEntry::query()
            ->select('aggregate_bank_ledger_entries.*')
            ->selectRaw(
                'COALESCE((
                    SELECT SUM(COALESCE(opening.mden, 0) - COALESCE(opening.daen, 0))
                    FROM aggregate_bank_ledger_entries AS opening
                    WHERE opening.payroll_bank_id = ?
                      AND opening.rep_date < ?
                ), 0) + SUM(COALESCE(aggregate_bank_ledger_entries.mden, 0) - COALESCE(aggregate_bank_ledger_entries.daen, 0))
                    OVER (
                        ORDER BY aggregate_bank_ledger_entries.rep_date, aggregate_bank_ledger_entries.source_order, aggregate_bank_ledger_entries.sort_id
                        ROWS BETWEEN UNBOUNDED PRECEDING AND CURRENT ROW
                    ) AS running_balance',
                [$payrollBankId, $from],
            )
            ->when(
                $payrollBankId,
                fn (Builder $query): Builder => $query->where('payroll_bank_id', $payrollBankId),
                fn (Builder $query): Builder => $query->whereRaw('1 = 0'),
            )
            ->when(filled($dateFrom), fn (Builder $query): Builder => $query->whereDate('rep_date', '>=', $dateFrom))
            ->when(filled($dateTo), fn (Builder $query): Builder => $query->whereDate('rep_date', '<=', $dateTo))
            ->orderBy('rep_date')
            ->orderBy('source_order')
            ->orderBy('sort_id');
    }

    public function balance(?int $payrollBankId, ?string $asOf = null): float
    {
        if (! $payrollBankId) {
            return 0;
        }

        $balance = AggregateBankLedgerEntry::query()
            ->where('payroll_bank_id', $payrollBankId)
            ->when(filled($asOf), fn (Builder $query): Builder => $query->whereDate('rep_date', '<=', $asOf))
            ->selectRaw('COALESCE(SUM(COALESCE(mden, 0) - COALESCE(daen, 0)), 0) AS balance')
            ->value('balance');

        return round((float) $balance, 3);
    }

    public function transferToCurrent(int $payrollBankId, string $date, float $amount, ?string $notes = null): AggregateBankMovement
    {
        $this->assertEnabled();

        $payrollBank = PayrollBank::query()->findOrFail($payrollBankId);
        $amount = round($amount, 3);

        if ($amount <= 0) {
            throw ValidationException::withMessages([
                'amount' => 'المبلغ يجب أن يكون أكبر من صفر.',
            ]);
        }

        if (! $payrollBank->bank_ledger_from) {
            throw ValidationException::withMessages([
                'payroll_bank_id' => 'حدد تاريخ بداية الترصيد لهذا الحساب التجميعي أولاً.',
            ]);
        }

        if ($date < $payrollBank->bank_ledger_from->toDateString()) {
            throw ValidationException::withMessages([
                'movement_date' => 'التاريخ يسبق بداية الترصيد.',
            ]);
        }

        if (! $payrollBank->bank_account_id) {
            throw ValidationException::withMessages([
                'payroll_bank_id' => 'اربط الحساب التجميعي بالحساب الجاري قبل التحويل.',
            ]);
        }

        return DB::transaction(function () use ($payrollBank, $date, $amount, $notes): AggregateBankMovement {
            $transfer = FundTransfer::query()->create([
                'transfer_date' => $date,
                'transfer_kind' => FundTransferKind::BankToBank,
                'to_bank_account_id' => $payrollBank->bank_account_id,
                'payment_method_id' => FundTransferKind::BankToBank->paymentMethodId(),
                'amount' => $amount,
                'notes' => $this->transferNote($payrollBank, $notes),
                'created_by' => Auth::id(),
            ]);

            return AggregateBankMovement::query()->create([
                'payroll_bank_id' => $payrollBank->id,
                'movement_type_id' => AggregateMovementType::idForCode('transfer_to_current'),
                'movement_date' => $date,
                'amount' => $amount,
                'notes' => $notes,
                'fund_transfer_id' => $transfer->id,
                'created_by' => Auth::id(),
            ]);
        });
    }

    public function assertMovementDate(int $payrollBankId, string $date): void
    {
        $this->assertEnabled();

        $payrollBank = PayrollBank::query()->find($payrollBankId);

        if (! $payrollBank?->bank_ledger_from) {
            throw ValidationException::withMessages([
                'payroll_bank_id' => 'حدد تاريخ بداية الترصيد لهذا الحساب التجميعي أولاً.',
            ]);
        }

        if ($date < $payrollBank->bank_ledger_from->toDateString()) {
            throw ValidationException::withMessages([
                'movement_date' => 'التاريخ يسبق بداية الترصيد.',
            ]);
        }
    }

    public function deleteMovement(AggregateBankMovement $movement): void
    {
        DB::transaction(function () use ($movement): void {
            if ($movement->fund_transfer_id) {
                FundTransfer::query()->whereKey($movement->fund_transfer_id)->delete();
            }

            $movement->delete();
        });
    }

    protected function assertEnabled(): void
    {
        if (! CompanySettings::aggregateBankLedger()) {
            throw ValidationException::withMessages([
                'payroll_bank_id' => 'ترصيد الحساب التجميعي غير مفعّل لهذه الشركة.',
            ]);
        }
    }

    protected function transferNote(PayrollBank $payrollBank, ?string $notes): string
    {
        $base = 'تحويل من الحساب التجميعي '.$payrollBank->name;
        $note = trim((string) $notes);

        if ($note === '') {
            return mb_substr($base, 0, 255);
        }

        return mb_substr($base.' — '.$note, 0, 255);
    }
}
