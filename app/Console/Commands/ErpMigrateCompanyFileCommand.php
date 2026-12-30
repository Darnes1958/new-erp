<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Database\Migrations\Migrator;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

class ErpMigrateCompanyFileCommand extends Command
{
    protected $signature = 'erp:migrate-company-file
        {connection : Company database connection}
        {migration : Migration file name inside database/migrations}';

    protected $description = 'Run one company migration file on one local company database';

    public function handle(Migrator $migrator): int
    {
        if (! app()->environment('local')) {
            $this->error('This command runs only in the local environment.');

            return self::FAILURE;
        }

        $connection = (string) $this->argument('connection');
        $migration = basename((string) $this->argument('migration'));

        if (! in_array($connection, config('erp.company_connections', []), true)) {
            $this->error("Connection [{$connection}] is not listed in config/erp.php.");

            return self::FAILURE;
        }

        $config = config("database.connections.{$connection}");

        if (! is_array($config)) {
            $this->error("Database connection [{$connection}] is not configured.");

            return self::FAILURE;
        }

        $host = (string) ($config['host'] ?? '');

        if (! in_array($host, ['127.0.0.1', 'localhost', '::1'], true)) {
            $this->error("Connection [{$connection}] is not local.");

            return self::FAILURE;
        }

        $path = database_path('migrations/'.$migration);

        if (! is_file($path) || ! str_contains(File::get($path), 'MigratesCompanyDatabases')) {
            $this->error("Company migration file [{$migration}] was not found.");

            return self::FAILURE;
        }

        $configuredDatabase = (string) ($config['database'] ?? '');

        try {
            $liveDatabase = (string) DB::connection($connection)->selectOne('select DB_NAME() as n')->n;
        } catch (\Throwable $e) {
            $this->error("Could not connect to [{$connection}]: ".$e->getMessage());

            return self::FAILURE;
        }

        if ($liveDatabase !== $configuredDatabase) {
            $this->error("Connection [{$connection}] opened [{$liveDatabase}] instead of [{$configuredDatabase}].");

            return self::FAILURE;
        }

        $previousConnections = config('erp.company_connections');
        config(['erp.company_connections' => [$connection]]);
        $migrator->setConnection($connection);

        try {
            if (! $migrator->repositoryExists()) {
                Artisan::call('migrate:install', [
                    '--database' => $connection,
                ]);
            }

            $name = pathinfo($migration, PATHINFO_FILENAME);
            $alreadyRan = in_array($name, $migrator->getRepository()->getRan(), true);

            if ($alreadyRan) {
                $this->info("Migration [{$name}] already ran on [{$connection}] ({$liveDatabase}).");

                return self::SUCCESS;
            }

            if ($name === '2026_12_29_090000_add_invoice_number_to_sales_and_purchase_invoices') {
                $duplicates = $this->invoiceNumberDuplicates($connection);

                if ($duplicates !== []) {
                    $this->error('Duplicate invoice numbers would block the unique constraint:');
                    foreach ($duplicates as $line) {
                        $this->line($line);
                    }

                    return self::FAILURE;
                }
            }

            $this->info("Running [{$name}] on [{$connection}] ({$liveDatabase})…");
            $migrator->run([$path]);
            $this->info("Migration [{$name}] completed on [{$connection}] ({$liveDatabase}).");
        } catch (\Throwable $e) {
            $this->error("Failed [{$connection}]: ".$e->getMessage());

            return self::FAILURE;
        } finally {
            config(['erp.company_connections' => $previousConnections]);
        }

        return self::SUCCESS;
    }

    /**
     * @return list<string>
     */
    protected function invoiceNumberDuplicates(string $connection): array
    {
        $schema = \Illuminate\Support\Facades\Schema::connection($connection);
        $db = DB::connection($connection);
        $lines = [];

        foreach (['sales_invoices', 'purchase_invoices'] as $table) {
            if (! $schema->hasTable($table)) {
                continue;
            }

            $expression = $schema->hasColumn($table, 'invoice_number')
                ? 'COALESCE(invoice_number, id)'
                : 'id';

            $rows = $db->select(
                "SELECT {$expression} AS invoice_number, COUNT(*) AS occurrences
                 FROM {$table}
                 GROUP BY {$expression}
                 HAVING COUNT(*) > 1
                 ORDER BY {$expression}"
            );

            foreach ($rows as $row) {
                $lines[] = $table.' '.$row->invoice_number.' ('.$row->occurrences.')';
            }
        }

        return $lines;
    }
}
