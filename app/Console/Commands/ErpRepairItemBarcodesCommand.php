<?php

namespace App\Console\Commands;

use App\Services\Inventory\ItemBarcodeSyncService;
use App\Support\CompanyConnections;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ErpRepairItemBarcodesCommand extends Command
{
    protected $signature = 'erp:repair-item-barcodes
        {connection? : Company database connection. Omit to scan every company database}
        {--dry-run : Show the stored barcodes that would change without writing}';

    protected $description = 'Correct stored item barcodes that no longer match the item current barcode';

    public function handle(ItemBarcodeSyncService $sync): int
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
        $totals = ['updated' => 0, 'skipped' => 0];

        foreach ($connections as $connection) {
            try {
                $stats = $this->processConnection($connection, $sync, $dryRun);

                $totals['updated'] += $stats['updated'];
                $totals['skipped'] += $stats['skipped'];

                $summary[] = [
                    $connection,
                    $stats['updated'],
                    $stats['skipped'],
                    $this->formatTableCounts($stats['tables']),
                    'OK',
                ];
            } catch (\Throwable $e) {
                $failed = true;
                $summary[] = [$connection, '-', '-', '-', 'FAILED'];
                $this->error("[{$connection}] failed: ".$e->getMessage());
            }
        }

        $this->table(
            [
                'Database',
                $dryRun ? 'Would correct' : 'Corrected',
                'Skipped',
                'Tables',
                'Status',
            ],
            $summary,
        );

        $this->info(sprintf(
            'Total: %s %d stored barcode(s); skipped %d.',
            $dryRun ? 'would correct' : 'corrected',
            $totals['updated'],
            $totals['skipped'],
        ));

        if ($dryRun) {
            $this->comment('لم تُكتب أي بيانات. أعد الأمر بدون --dry-run للتنفيذ.');
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    /**
     * @return array{updated: int, skipped: int, tables: array<string, int>}
     */
    protected function processConnection(string $connection, ItemBarcodeSyncService $sync, bool $dryRun): array
    {
        if (! CompanyConnections::isValid($connection) && ! config("database.connections.{$connection}")) {
            throw new \RuntimeException('Connection is not configured.');
        }

        DB::connection($connection)->getPdo();

        if (! Schema::connection($connection)->hasTable('items')
            || ! Schema::connection($connection)->hasColumn('items', 'barcode')) {
            throw new \RuntimeException('Items table or barcode column is missing.');
        }

        $apply = fn (): array => $sync->repairMismatchedBarcodes($connection, $dryRun);

        $stats = $dryRun
            ? $apply()
            : DB::connection($connection)->transaction($apply);

        $this->info(sprintf(
            '[%s] %s %d stored barcode(s); skipped %d.',
            $connection,
            $dryRun ? 'Would correct' : 'Corrected',
            $stats['updated'],
            $stats['skipped'],
        ));

        return $stats;
    }

    /**
     * @param  array<string, int>  $tables
     */
    protected function formatTableCounts(array $tables): string
    {
        $parts = [];

        foreach ($tables as $table => $count) {
            if ($count > 0) {
                $parts[] = $table.':'.$count;
            }
        }

        return $parts === [] ? '-' : implode(', ', $parts);
    }
}
