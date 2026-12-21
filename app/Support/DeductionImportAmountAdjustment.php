<?php

namespace App\Support;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class DeductionImportAmountAdjustment
{
    /**
     * Built-in rules stay active even when the server is still reading a cached config file.
     *
     * @var array<string, array<int, float>>
     */
    protected const BUILT_IN_DEDUCT_PERCENTS = [
        'Boshlak_erp' => [
            1 => 5.0,
        ],
    ];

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
        if (! $payrollBankId) {
            return null;
        }

        foreach (self::companyKeys($company) as $companyKey) {
            $percent = config("erp.deduction_import_amount_adjustments.{$companyKey}.{$payrollBankId}.deduct_percent");

            if (! is_numeric($percent)) {
                $percent = self::BUILT_IN_DEDUCT_PERCENTS[$companyKey][$payrollBankId] ?? null;
            }

            if (! is_numeric($percent)) {
                continue;
            }

            $percent = (float) $percent;

            if ($percent > 0 && $percent < 100) {
                return $percent;
            }
        }

        return null;
    }

    public static function currentCompanyKey(): ?string
    {
        $company = Auth::user()?->company;

        return is_string($company) && $company !== '' ? $company : null;
    }

    /**
     * @return list<string>
     */
    protected static function companyKeys(?string $company): array
    {
        $keys = [];

        $candidatesToCheck = [$company];

        if (! is_string($company) || $company === '') {
            $candidatesToCheck[] = self::currentCompanyKey();
        }

        foreach ($candidatesToCheck as $candidate) {
            if (! is_string($candidate) || $candidate === '') {
                continue;
            }

            $keys[] = $candidate;

            $database = config("database.connections.{$candidate}.database");

            if (is_string($database) && $database !== '') {
                $keys[] = $database;
            }

            try {
                if (config("database.connections.{$candidate}")) {
                    $keys[] = DB::connection($candidate)->getDatabaseName();
                }
            } catch (\Throwable) {
                // The company key is still usable when the database name cannot be read.
            }
        }

        return array_values(array_unique($keys));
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
