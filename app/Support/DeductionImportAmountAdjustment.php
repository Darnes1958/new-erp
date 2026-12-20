<?php

namespace App\Support;

class DeductionImportAmountAdjustment
{
    public static function storedAmount(float $excelAmount, ?string $company, ?int $payrollBankId): float
    {
        $percent = self::deductPercent($company, $payrollBankId);

        if ($percent === null) {
            return round($excelAmount, 3);
        }

        return round($excelAmount * (1 - ($percent / 100)), 3);
    }

    public static function matchesContractAmount(
        float $contractAmount,
        float $storedAmount,
        ?string $company,
        ?int $payrollBankId,
    ): bool {
        foreach (self::comparableAmounts($storedAmount, $company, $payrollBankId) as $candidate) {
            if (abs($contractAmount - $candidate) < 0.001) {
                return true;
            }
        }

        return false;
    }

    public static function deductPercent(?string $company, ?int $payrollBankId): ?float
    {
        if (! is_string($company) || $company === '' || ! $payrollBankId) {
            return null;
        }

        $percent = config("erp.deduction_import_amount_adjustments.{$company}.{$payrollBankId}.deduct_percent");

        if (! is_numeric($percent)) {
            return null;
        }

        $percent = (float) $percent;

        if ($percent <= 0 || $percent >= 100) {
            return null;
        }

        return $percent;
    }

    /**
     * @return list<float>
     */
    protected static function comparableAmounts(float $storedAmount, ?string $company, ?int $payrollBankId): array
    {
        $amounts = [round($storedAmount, 3)];
        $percent = self::deductPercent($company, $payrollBankId);

        if ($percent !== null) {
            $amounts[] = round($storedAmount / (1 - ($percent / 100)), 3);
        }

        return $amounts;
    }
}
