<?php

use App\Database\Migrations\Concerns\MigratesCompanyDatabases;
use App\Database\Views\SupplierLedgerEntriesView;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    use MigratesCompanyDatabases;

    public function up(): void
    {
        $this->onEachCompanyConnection(function (string $connection): void {
            if (! Schema::connection($connection)->hasTable('purchase_invoices')) {
                return;
            }

            if (! Schema::connection($connection)->hasColumn('purchase_invoices', 'is_adjustment')) {
                Schema::connection($connection)->table('purchase_invoices', function (Blueprint $table): void {
                    $table->boolean('is_adjustment')->default(false);
                });
            }

            $transferMatch = Schema::connection($connection)->hasTable('warehouse_transfers')
                ? 'OR id IN (SELECT destination_purchase_invoice_id FROM warehouse_transfers WHERE destination_purchase_invoice_id IS NOT NULL)'
                : '';

            DB::connection($connection)->statement(<<<SQL
UPDATE purchase_invoices
SET is_adjustment = 1,
    amount_paid = lines_subtotal - ISNULL(discount, 0),
    balance = 0,
    supplier_id = NULL
WHERE
    notes = N'تسوية FIFO تلقائية'
    OR notes LIKE N'نقل داخلي — إذن رقم %'
    OR notes LIKE N'تسوية جرد — سطر رقم %'
    {$transferMatch}
    OR is_adjustment = 1
SQL);

            if (! $this->companyHasTables($connection, [
                'supplier_payments',
                'suppliers',
                'payment_methods',
                'purchase_returns',
            ])) {
                return;
            }

            DB::connection($connection)->statement("IF OBJECT_ID(N'supplier_ledger_entries', N'V') IS NOT NULL DROP VIEW supplier_ledger_entries");
            DB::connection($connection)->statement(
                (new SupplierLedgerEntriesView)->createSql(includeReturnedAmountInPurchaseInvoice: true)
            );
        });
    }

    public function down(): void
    {
        // Supplier linkage on adjustment invoices is not restored.
    }
};
