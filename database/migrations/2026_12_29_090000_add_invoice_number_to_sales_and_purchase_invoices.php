<?php

use App\Database\Migrations\Concerns\MigratesCompanyDatabases;
use App\Database\Views\PaymentAccountLedgerEntriesView;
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
            if (! $this->companyHasTables($connection, ['sales_invoices', 'purchase_invoices'])) {
                return;
            }

            $schema = Schema::connection($connection);
            $db = DB::connection($connection);

            foreach (['sales_invoices', 'purchase_invoices'] as $table) {
                if (! $schema->hasColumn($table, 'invoice_number')) {
                    $schema->table($table, function (Blueprint $blueprint): void {
                        $blueprint->unsignedBigInteger('invoice_number')->nullable();
                    });
                }

                $db->table($table)->whereNull('invoice_number')->update(['invoice_number' => DB::raw('id')]);

                if (! $schema->hasIndex($table, $table.'_invoice_number_unique')) {
                    $schema->table($table, function (Blueprint $blueprint): void {
                        $blueprint->unsignedBigInteger('invoice_number')->nullable(false)->change();
                    });
                    $schema->table($table, function (Blueprint $blueprint) use ($table): void {
                        $blueprint->unique('invoice_number', $table.'_invoice_number_unique');
                    });
                }
            }

            foreach (['sales_invoice_works', 'purchase_invoice_works'] as $table) {
                if ($schema->hasTable($table) && ! $schema->hasColumn($table, 'invoice_number')) {
                    $schema->table($table, function (Blueprint $blueprint): void {
                        $blueprint->unsignedBigInteger('invoice_number')->nullable();
                    });
                }
            }

            if ($schema->hasTable('system_operation_logs') && ! $schema->hasColumn('system_operation_logs', 'details')) {
                $schema->table('system_operation_logs', function (Blueprint $blueprint): void {
                    $blueprint->string('details', 500)->nullable();
                });
            }

            $this->rebuildPaymentAccountViews($connection, true);
        });
    }

    public function down(): void
    {
        $this->onEachCompanyConnection(function (string $connection): void {
            if (! $this->companyHasTables($connection, ['sales_invoices', 'purchase_invoices'])) {
                return;
            }

            $schema = Schema::connection($connection);

            $this->rebuildPaymentAccountViews($connection, false);

            foreach (['sales_invoices', 'purchase_invoices'] as $table) {
                if ($schema->hasColumn($table, 'invoice_number')) {
                    $schema->table($table, function (Blueprint $blueprint) use ($schema, $table): void {
                        if ($schema->hasIndex($table, $table.'_invoice_number_unique')) {
                            $blueprint->dropUnique($table.'_invoice_number_unique');
                        }
                        $blueprint->dropColumn('invoice_number');
                    });
                }
            }

            foreach (['sales_invoice_works', 'purchase_invoice_works'] as $table) {
                if ($schema->hasTable($table) && $schema->hasColumn($table, 'invoice_number')) {
                    $schema->table($table, function (Blueprint $blueprint): void {
                        $blueprint->dropColumn('invoice_number');
                    });
                }
            }

            if ($schema->hasTable('system_operation_logs') && $schema->hasColumn('system_operation_logs', 'details')) {
                $schema->table('system_operation_logs', function (Blueprint $blueprint): void {
                    $blueprint->dropColumn('details');
                });
            }
        });
    }

    protected function rebuildPaymentAccountViews(string $connection, bool $useInvoiceNumbers): void
    {
        $db = DB::connection($connection);
        $replacements = PaymentAccountLedgerEntriesView::invoiceNumberReplacements();

        if (! $useInvoiceNumbers) {
            $replacements = array_flip($replacements);
        }

        foreach (['cash_box_ledger_entries', 'bank_account_ledger_entries'] as $view) {
            $definition = $db->selectOne("SELECT OBJECT_DEFINITION(OBJECT_ID(N'{$view}', N'V')) AS definition")?->definition;

            if (! is_string($definition)) {
                continue;
            }

            $updated = strtr($definition, $replacements);

            if ($updated === $definition) {
                continue;
            }

            $db->statement(preg_replace('/CREATE\s+VIEW/i', 'ALTER VIEW', $updated, 1));
        }
    }
};
