<?php

namespace App\Console\Commands;

use App\Enums\ReceiptTransactionKind;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ErpCancelSalesReturnReceiptsCommand extends Command
{
    protected $signature = 'erp:cancel-sales-return-receipts
        {connection? : Company database connection. Omit to scan every company database}';

    protected $description = 'Delete automatic customer payment receipts created by sales returns and resync invoice balances';

    public function handle(): int
    {
        $requested = $this->argument('connection');
        $connections = filled($requested)
            ? [(string) $requested]
            : array_values(array_unique(config('erp.company_connections', [])));

        if ($connections === []) {
            $this->error('No company connections configured.');

            return self::FAILURE;
        }

        $grandDeleted = 0;

        foreach ($connections as $connection) {
            $grandDeleted += $this->cancelOnConnection($connection);
        }

        $this->info("Cancelled {$grandDeleted} automatic sales-return receipt(s).");

        return self::SUCCESS;
    }

    protected function cancelOnConnection(string $connection): int
    {
        if (! config("database.connections.{$connection}")) {
            $this->warn("Skipped [{$connection}]: connection not configured.");

            return 0;
        }

        try {
            DB::connection($connection)->getPdo();
        } catch (\Throwable $e) {
            $this->warn("Skipped [{$connection}]: ".$e->getMessage());

            return 0;
        }

        if (! Schema::connection($connection)->hasTable('customer_receipts')
            || ! Schema::connection($connection)->hasTable('sales_invoices')
            || ! Schema::connection($connection)->hasColumn('customer_receipts', 'sales_return_id')) {
            $this->warn("Skipped [{$connection}]: sales return receipts are not available.");

            return 0;
        }

        $receipts = DB::connection($connection)->table('customer_receipts')
            ->whereIn('transaction_kind', ReceiptTransactionKind::paymentValues())
            ->where(function ($query): void {
                $query->whereNotNull('sales_return_id')
                    ->orWhere('notes', 'like', 'ترجيع مبيعات — فاتورة رقم %');
            })
            ->get(['id', 'sales_invoice_id', 'amount']);

        if ($receipts->isEmpty()) {
            $this->line("[{$connection}] no automatic sales-return receipts.");

            return 0;
        }

        $invoiceIds = $receipts->pluck('sales_invoice_id')->filter()->unique()->values()->all();
        $amount = round((float) $receipts->sum('amount'), 3);

        DB::connection($connection)->transaction(function () use ($connection, $receipts, $invoiceIds): void {
            DB::connection($connection)->table('customer_receipts')
                ->whereIn('id', $receipts->pluck('id')->all())
                ->delete();

            foreach (array_chunk($invoiceIds, 500) as $chunk) {
                $this->resyncInvoices($connection, $chunk);
            }
        });

        $this->info("[{$connection}] cancelled {$receipts->count()} receipt(s), amount {$amount}.");

        return $receipts->count();
    }

    /**
     * @param  list<int>  $invoiceIds
     */
    protected function resyncInvoices(string $connection, array $invoiceIds): void
    {
        if ($invoiceIds === []) {
            return;
        }

        $placeholders = implode(',', array_fill(0, count($invoiceIds), '?'));
        $collectionKinds = implode(',', ReceiptTransactionKind::collectionValues());
        $paymentKinds = implode(',', ReceiptTransactionKind::paymentValues());

        DB::connection($connection)->update(<<<SQL
UPDATE sales_invoices
SET amount_paid = ISNULL(paid.collected, 0) - ISNULL(paid.paid_out, 0),
    balance = grand_total - (ISNULL(paid.collected, 0) - ISNULL(paid.paid_out, 0))
FROM sales_invoices
LEFT JOIN (
    SELECT
        sales_invoice_id,
        SUM(CASE WHEN transaction_kind IN ({$collectionKinds}) THEN amount ELSE 0 END) AS collected,
        SUM(CASE WHEN transaction_kind IN ({$paymentKinds}) THEN amount ELSE 0 END) AS paid_out
    FROM customer_receipts
    WHERE sales_invoice_id IN ({$placeholders})
    GROUP BY sales_invoice_id
) AS paid ON paid.sales_invoice_id = sales_invoices.id
WHERE sales_invoices.id IN ({$placeholders})
SQL, [...$invoiceIds, ...$invoiceIds]);
    }
}
