<?php

namespace App\Services\Installments;

use App\Enums\InstallmentDeductionType;
use App\Enums\SystemOperationAction;
use App\Models\InstallmentContractArchive;
use App\Models\InstallmentDeductionArchive;
use App\Services\SystemOperationLogger;
use App\Support\SystemOperationContext;
use App\Support\SystemOperationType;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ArchivedInstallmentDeductionService
{
    public static function allowed(): bool
    {
        $user = Auth::user();

        return $user !== null && ((bool) $user->is_prog || $user->hasRole('admin'));
    }

    public function update(int $contractId, int $deductionId, array $data): void
    {
        abort_unless(self::allowed(), 403);

        if (($data['deduction_type_id'] ?? null) instanceof InstallmentDeductionType) {
            $data['deduction_type_id'] = $data['deduction_type_id']->value;
        }

        $data = Validator::make($data, [
            'deduction_date' => ['required', 'date'],
            'deducted_amount' => ['required', 'numeric', 'gt:0', 'decimal:0,3', 'max:99999999999.999'],
            'deduction_type_id' => ['required', Rule::enum(InstallmentDeductionType::class)],
            'notes' => ['nullable', 'string', 'max:255'],
        ], [
            'deducted_amount.gt' => 'يجب إدخال قيمة القسط.',
        ])->validate();

        $this->change($contractId, $deductionId, function (InstallmentContractArchive $contract, InstallmentDeductionArchive $deduction) use ($data): float {
            $oldAmount = (float) $deduction->deducted_amount;
            $amount = round((float) $data['deducted_amount'], 3);
            $difference = round($amount - $oldAmount, 3);

            if ($difference > 0 && $difference > round((float) $contract->balance, 3)) {
                $available = max($oldAmount, round($oldAmount + (float) $contract->balance, 3));

                throw ValidationException::withMessages([
                    'deducted_amount' => 'قيمة القسط تتجاوز المبلغ المتبقي على العقد. الحد الأقصى لهذا القسط هو '.number_format($available, 3, '.', ',').'.',
                ]);
            }

            $deduction->update([
                'deduction_date' => Carbon::parse($data['deduction_date'])->toDateString(),
                'deducted_amount' => $amount,
                'deduction_type_id' => (int) $data['deduction_type_id'],
                'notes' => $data['notes'] ?? null,
            ]);

            return $difference;
        }, SystemOperationAction::Update);
    }

    public function cancel(int $contractId, int $deductionId): void
    {
        abort_unless(self::allowed(), 403);

        $this->change($contractId, $deductionId, function (InstallmentContractArchive $contract, InstallmentDeductionArchive $deduction): float {
            $amount = (float) $deduction->deducted_amount;
            $deduction->delete();

            $remaining = $contract->deductions()
                ->orderBy('installment_due_date')
                ->orderBy('id')
                ->get();

            foreach ($remaining as $index => $item) {
                if ((int) $item->sequence !== $index + 1) {
                    $item->forceFill(['sequence' => $index + 1])->saveQuietly();
                }
            }

            return -$amount;
        }, SystemOperationAction::Cancel);
    }

    protected function change(int $contractId, int $deductionId, callable $callback, SystemOperationAction $action): void
    {
        $connection = (new InstallmentContractArchive)->getConnectionName();

        DB::connection($connection)->transaction(function () use ($connection, $contractId, $deductionId, $callback, $action): void {
            $contract = InstallmentContractArchive::on($connection)
                ->whereKey($contractId)
                ->lockForUpdate()
                ->first();

            if (! $contract) {
                throw ValidationException::withMessages([
                    'deduction' => 'العقد غير موجود في الأرشيف.',
                ]);
            }

            $deduction = InstallmentDeductionArchive::on($connection)
                ->whereKey($deductionId)
                ->where('installment_contract_id', $contract->id)
                ->lockForUpdate()
                ->first();

            if (! $deduction) {
                throw ValidationException::withMessages([
                    'deduction' => 'القسط غير موجود في هذا العقد.',
                ]);
            }

            $difference = $callback($contract, $deduction);

            // Apply only the difference to preserve legacy archived balances.
            if (abs($difference) >= 0.0005) {
                $contract->forceFill([
                    'total_paid' => round((float) $contract->total_paid + $difference, 3),
                    'balance' => round((float) $contract->balance - $difference, 3),
                ])->saveQuietly();
            }

            SystemOperationLogger::log(
                SystemOperationType::INSTALLMENT_DEDUCTION,
                $action,
                $contract->id,
                null,
                $connection,
                SystemOperationContext::customer($contract->customer_id !== null ? (int) $contract->customer_id : null),
            );
        });
    }
}
