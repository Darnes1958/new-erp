<?php

namespace App\Console\Commands;

use App\Services\Payments\CustomerReceiptService;
use App\Support\CompanyConnections;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ErpRecalculateSalesInvoicePaymentsCommand extends Command
{
    protected $signature = 'erp:recalculate-sales-invoice-payments
        {connection? : Company database connection. Omit to process every company database}
        {--dry-run : Show the invoices that would change without writing}
        {--details : Print every invoice that would change}
        {--include-without-receipts : Also recalculate paid invoices without collection receipts (legacy data)}';

    protected $description = 'Recalculate paid amounts and balances of sales invoices from their linked customer receipts';

    public function handle(CustomerReceiptService $receipts): int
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

        if ($dryRun) {
            $this->comment('Dry run: no changes will be written.');
        }

        $failed = false;
        $summary = [];
        $totals = ['scanned' => 0, 'changed' => 0, 'balance' => 0, 'preserved' => 0];

        foreach ($connections as $connection) {
            try {
                if (! CompanyConnections::isValid($connection)) {
                    throw new \RuntimeException('Connection is not configured.');
                }

                if (! Schema::connection($connection)->hasTable('sales_invoices')
                    || ! Schema::connection($connection)->hasTable('customer_receipts')) {
                    throw new \RuntimeException('Sales invoice or customer receipt table is missing.');
                }

                $stats = $this->processConnection($connection, $receipts, $dryRun);

                foreach ($totals as $key => $value) {
                    $totals[$key] += $stats[$key];
                }

                $summary[] = [$connection, $stats['scanned'], $stats['changed'], $stats['balance'], $stats['preserved'], 'OK'];

                $this->info(sprintf(
                    '[%s] %s %d invoice(s); %d balance(s) %s. Preserved %d legacy invoice(s) with recorded payments and no linked collection receipts.',
                    $connection,
                    $dryRun ? 'Would update' : 'Updated',
                    $stats['changed'],
                    $stats['balance'],
                    $dryRun ? 'would change' : 'changed',
                    $stats['preserved'],
                ));
            } catch (\Throwable $e) {
                $failed = true;
                $summary[] = [$connection, '-', '-', '-', '-', 'FAILED'];
                $this->error("[{$connection}] failed: ".$e->getMessage());
            }
        }

        $this->table(
            ['Database', 'Scanned', $dryRun ? 'Would update' : 'Updated', 'Balance changes', 'Preserved legacy', 'Status'],
            $summary,
        );

        $this->info(sprintf(
            'Total: %s %d invoice(s) out of %d; %d balance(s) %s. Preserved legacy invoices: %d.',
            $dryRun ? 'would update' : 'updated',
            $totals['changed'],
            $totals['scanned'],
            $totals['balance'],
            $dryRun ? 'would change' : 'changed',
            $totals['preserved'],
        ));

        if ($totals['preserved'] > 0) {
            $this->warn('Invoices with recorded payments but no linked collection receipts were left unchanged to preserve legacy payments. Use --include-without-receipts to recalculate them as well.');
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    /** @return array{scanned: int, changed: int, balance: int, preserved: int} */
    protected function processConnection(string $connection, CustomerReceiptService $receipts, bool $dryRun): array
    {
        $db = DB::connection($connection);
        $stats = ['scanned' => 0, 'changed' => 0, 'balance' => 0, 'preserved' => 0];
        $printed = 0;
        $collections = implode(',', array_map('intval', $receipts->invoiceCollectionKinds()));
        $payments = implode(',', array_map('intval', $receipts->paymentKinds()));
        $lastId = null;

        while (true) {
            $process = function () use ($db, $connection, $dryRun, $collections, $payments, &$lastId, &$stats, &$printed): bool {
                $query = $db->table('sales_invoices')
                    ->select(['id', 'grand_total', 'amount_paid', 'balance'])
                    ->orderBy('id')
                    ->limit(500);

                if ($lastId !== null) {
                    $query->where('id', '>', $lastId);
                }

                if (! $dryRun) {
                    $query->lockForUpdate();
                }

                $invoices = $query->get();

                if ($invoices->isEmpty()) {
                    return false;
                }

                $ids = $invoices->pluck('id')->all();
                $lastId = end($ids);

                $sums = $db->table('customer_receipts')
                    ->whereIn('sales_invoice_id', $ids)
                    ->select('sales_invoice_id')
                    ->selectRaw("SUM(CASE WHEN transaction_kind IN ({$collections}) THEN amount WHEN transaction_kind = 5 AND notes LIKE ? THEN 0 WHEN transaction_kind IN ({$payments}) THEN -amount ELSE 0 END) AS paid", [CustomerReceiptService::LEGACY_RETURN_NOTE.'%'])
                    ->selectRaw('SUM(CASE WHEN transaction_kind = 5 AND notes LIKE ? THEN 1 ELSE 0 END) AS legacy_return_count', ['فاتورة ترجيع مبيعات%'])
                    ->selectRaw('COUNT(*) AS receipt_count')
                    ->groupBy('sales_invoice_id')
                    ->get()
                    ->keyBy('sales_invoice_id');

                foreach ($invoices as $invoice) {
                    $stats['scanned']++;
                    $sum = $sums->get($invoice->id);

                    $onlyLegacyReturns = $sum
                        && (int) $sum->receipt_count === (int) $sum->legacy_return_count;

                    if ((! $sum || $onlyLegacyReturns)
                        && abs((float) $invoice->amount_paid) >= 0.0005
                        && ! $this->option('include-without-receipts')) {
                        $stats['preserved']++;

                        if ($dryRun && $onlyLegacyReturns) {
                            $this->line("[{$connection}] Invoice {$invoice->id}: preserved legacy payment; only legacy sales-return receipts are linked.");
                        }

                        continue;
                    }

                    $paid = round((float) ($sum->paid ?? 0), 3);
                    $balance = round((float) $invoice->grand_total - $paid, 3);
                    $paidChanged = abs((float) $invoice->amount_paid - $paid) >= 0.0005;
                    $balanceChanged = abs((float) $invoice->balance - $balance) >= 0.0005;

                    if (! $paidChanged && ! $balanceChanged) {
                        continue;
                    }

                    $stats['changed']++;
                    if ($balanceChanged) {
                        $stats['balance']++;
                    }

                    if ($this->option('details') || ($dryRun && $printed < 20)) {
                        $this->line(sprintf(
                            '[%s] Invoice %s: paid %.3f -> %.3f; balance %.3f -> %.3f',
                            $connection,
                            $invoice->id,
                            (float) $invoice->amount_paid,
                            $paid,
                            (float) $invoice->balance,
                            $balance,
                        ));
                        $printed++;
                    }

                    if (! $dryRun) {
                        $db->table('sales_invoices')->where('id', $invoice->id)->update([
                            'amount_paid' => $paid,
                            'balance' => $balance,
                            'updated_at' => now(),
                        ]);
                    }
                }

                return true;
            };

            $more = $dryRun ? $process() : $db->transaction($process);

            if (! $more) {
                break;
            }
        }

        if ($dryRun && ! $this->option('details') && $stats['changed'] > $printed) {
            $this->comment("[{$connection}] Showing {$printed} of {$stats['changed']} changed invoices. Use --details to show all.");
        }

        return $stats;
    }
}
