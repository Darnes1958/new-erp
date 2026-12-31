<?php

namespace App\Console\Commands;

use App\Models\InstallmentContract;
use App\Models\SalesInvoice;
use App\Services\Installments\InstallmentContractService;
use App\Support\CompanyConnections;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ErpRepairMergedContractTotalsCommand extends Command
{
    protected $signature = 'erp:repair-merged-contract-totals
        {connection? : Company database connection. Omit to scan every company database}
        {--dry-run : Show the contracts that would change without writing}';

    protected $description = 'Restore merged installment contract totals that were reset to the invoice remainder alone';

    public function handle(): int
    {
        $requested = $this->argument('connection');

        if (filled($requested)) {
            if (! CompanyConnections::isValid((string) $requested)) {
                $this->error("Invalid company connection [{$requested}].");

                return self::FAILURE;
            }
            $connections = [(string) $requested];
        } else {
            $connections = array_values(array_unique(config('erp.company_connections', [])));
        }

        if ($connections === []) {
            $this->error('No company connections configured.');

            return self::FAILURE;
        }

        $dryRun = (bool) $this->option('dry-run');

        $this->comment('Project convention: correction commands write by default. Use --dry-run to preview.');

        if ($dryRun) {
            $this->comment('Dry run: no changes will be written.');
        }

        $failed = false;
        $summary = [];
        $totals = [
            'scanned' => 0,
            'matched' => 0,
            'balance_changed' => 0,
            'skipped' => 0,
        ];

        foreach ($connections as $connection) {
            try {
                $stats = $this->processConnection($connection, $dryRun);

                foreach ($totals as $key => $value) {
                    $totals[$key] += $stats[$key];
                }

                $summary[] = [
                    $connection,
                    $stats['scanned'],
                    $stats['matched'],
                    $stats['balance_changed'],
                    $stats['skipped'],
                    'OK',
                ];
            } catch (\Throwable $e) {
                $failed = true;
                $summary[] = [$connection, '-', '-', '-', '-', 'FAILED'];
                $this->error("[{$connection}] failed: ".$e->getMessage());
            }
        }

        $this->table(
            [
                'Database',
                'Merged scanned',
                $dryRun ? 'Would correct' : 'Corrected',
                $dryRun ? 'Balance would change' : 'Balance changed',
                'Skipped',
                'Status',
            ],
            $summary,
        );

        $this->info(sprintf(
            'Total: %s %d of %d merged contract(s); %d balance(s) %s; skipped %d.',
            $dryRun ? 'would correct' : 'corrected',
            $totals['matched'],
            $totals['scanned'],
            $totals['balance_changed'],
            $dryRun ? 'would change' : 'changed',
            $totals['skipped'],
        ));

        if ($dryRun) {
            $this->comment('لم تُكتب أي بيانات. أعد الأمر بدون --dry-run للتنفيذ.');
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    /**
     * @return array{scanned: int, matched: int, balance_changed: int, skipped: int}
     */
    protected function processConnection(string $connection, bool $dryRun): array
    {
        if (! CompanyConnections::isValid($connection) && ! config("database.connections.{$connection}")) {
            throw new \RuntimeException('Connection is not configured.');
        }

        DB::connection($connection)->getPdo();

        if (! Schema::connection($connection)->hasTable('installment_contracts')
            || ! Schema::connection($connection)->hasTable('sales_invoices')) {
            throw new \RuntimeException('Installment contract or sales invoice table is missing.');
        }

        $schema = Schema::connection($connection);

        if (! $schema->hasColumn('installment_contracts', 'merged_amount')
            || ! $schema->hasColumn('installment_contracts', 'previous_contract_id')) {
            throw new \RuntimeException('Merged contract columns are missing.');
        }

        $hasDeductions = $schema->hasTable('installment_deductions');
        $stats = ['scanned' => 0, 'matched' => 0, 'balance_changed' => 0, 'skipped' => 0];

        $contracts = InstallmentContract::on($connection)
            ->where(function ($query): void {
                $query->where('merged_amount', '>', 0)
                    ->orWhereNotNull('previous_contract_id');
            })
            ->orderBy('id')
            ->get();

        $apply = function () use ($connection, $contracts, $hasDeductions, $dryRun, &$stats): void {
            foreach ($contracts as $contract) {
                $stats['scanned']++;

                $invoiceId = $contract->sales_invoice_id;

                if (! $invoiceId) {
                    $stats['skipped']++;
                    $this->line("[{$connection}] Contract {$contract->id}: skipped, no linked sales invoice.");

                    continue;
                }

                $invoice = SalesInvoice::on($connection)->find($invoiceId);

                if (! $invoice) {
                    $stats['skipped']++;
                    $this->line("[{$connection}] Contract {$contract->id}: skipped, sales invoice {$invoiceId} was not found.");

                    continue;
                }

                $remainder = InstallmentContractService::invoiceRemainder($invoice);
                $mergedAmount = InstallmentContractService::mergedAmount($contract);
                $expectedTotal = InstallmentContractService::linkedContractTotal($invoice, $contract);
                $storedTotal = round((float) $contract->contract_total, 3);

                $matchesBug = $this->sameAmount($storedTotal, $remainder)
                    && ! $this->sameAmount($storedTotal, $expectedTotal);

                if (! $matchesBug) {
                    continue;
                }

                $paid = $hasDeductions
                    ? round((float) DB::connection($connection)
                        ->table('installment_deductions')
                        ->where('installment_contract_id', $contract->id)
                        ->sum('deducted_amount'), 3)
                    : round((float) $contract->total_paid, 3);

                $expectedBalance = round($expectedTotal - $paid, 3);
                $storedBalance = round((float) $contract->balance, 3);
                $balanceNeedsChange = ! $this->sameAmount($storedBalance, $expectedBalance);

                $stats['matched']++;
                if ($balanceNeedsChange) {
                    $stats['balance_changed']++;
                }

                $this->line(sprintf(
                    '[%s] Contract %s: total %.3f -> %.3f; merged %.3f; balance %s',
                    $connection,
                    $contract->id,
                    $storedTotal,
                    $expectedTotal,
                    $mergedAmount,
                    $balanceNeedsChange
                        ? sprintf('%.3f -> %.3f', $storedBalance, $expectedBalance)
                        : sprintf('unchanged (%.3f)', $storedBalance),
                ));

                if ($dryRun) {
                    continue;
                }

                $updates = [
                    'contract_total' => $expectedTotal,
                    'updated_at' => now(),
                ];

                if ($balanceNeedsChange) {
                    $updates['balance'] = $expectedBalance;
                }

                InstallmentContract::on($connection)
                    ->whereKey($contract->id)
                    ->update($updates);
            }
        };

        if ($dryRun) {
            $apply();
        } else {
            DB::connection($connection)->transaction($apply);
        }

        $this->info(sprintf(
            '[%s] %s %d of %d merged contract(s); %d balance(s) %s.',
            $connection,
            $dryRun ? 'Would correct' : 'Corrected',
            $stats['matched'],
            $stats['scanned'],
            $stats['balance_changed'],
            $dryRun ? 'would change' : 'changed',
        ));

        return $stats;
    }

    protected function sameAmount(float $left, float $right): bool
    {
        return abs($left - $right) < 0.0005;
    }
}
