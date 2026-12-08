<?php

namespace App\Console\Commands;

use App\Support\SqlServerDatabaseWiper;
use Illuminate\Console\Command;
use Illuminate\Database\Migrations\Migrator;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Symfony\Component\Finder\SplFileInfo;

class ErpMigrateCompanyCommand extends Command
{
    protected $signature = 'erp:migrate-company
        {connection? : Company database connection. Omit to migrate every company in config/erp.php}
        {--fresh : Drop all tables on one named company database before migrating}';

    protected $description = 'Run company-schema migrations for one company or every company listed in config/erp.php';

    public function handle(Migrator $migrator): int
    {
        $requested = $this->argument('connection');
        $connections = filled($requested)
            ? [(string) $requested]
            : array_values(array_unique(config('erp.company_connections', [])));

        if ($connections === []) {
            $this->error('No company connections are listed in config/erp.php.');

            return self::FAILURE;
        }

        if ($this->freshOption() && ! filled($requested)) {
            $this->error('Refusing --fresh without a company name. Name one company so the other databases stay intact.');

            return self::FAILURE;
        }

        $paths = $this->companyMigrationPaths();

        if ($paths === []) {
            $this->error('No company migration files were found.');

            return self::FAILURE;
        }

        $failed = [];

        foreach ($connections as $connection) {
            try {
                $this->migrateConnection($migrator, $connection, $paths);
            } catch (\Throwable $e) {
                $failed[] = $connection;
                $this->error("Failed [{$connection}]: ".$e->getMessage());
            }
        }

        if ($failed !== []) {
            $this->error('Migrations failed for: '.implode(', ', $failed));

            return self::FAILURE;
        }

        $this->info('Company migrations completed for '.count($connections).' company database(s).');

        return self::SUCCESS;
    }

    /**
     * @param  list<string>  $paths
     */
    protected function migrateConnection(Migrator $migrator, string $connection, array $paths): void
    {
        if (! config("database.connections.{$connection}")) {
            throw new \RuntimeException('database connection is not configured.');
        }

        if ($this->freshOption()) {
            $this->warn("Dropping all tables on [{$connection}]…");
            app(SqlServerDatabaseWiper::class)->wipe($connection);
        }

        config(['erp.company_connections' => [$connection]]);
        $migrator->setConnection($connection);

        if (! $migrator->repositoryExists()) {
            Artisan::call('migrate:install', [
                '--database' => $connection,
            ]);
        }

        $this->info("Migrating company schema on [{$connection}]…");
        $migrator->run($paths);
        $this->info("Company migrations completed for [{$connection}].");
    }

    /**
     * @return list<string>
     */
    protected function companyMigrationPaths(): array
    {
        $directory = database_path('migrations');

        return collect(File::files($directory))
            ->filter(fn (SplFileInfo $file): bool => str_contains(
                File::get($file->getPathname()),
                'MigratesCompanyDatabases'
            ))
            ->sortBy(fn (SplFileInfo $file): string => $file->getFilename())
            ->map(fn (SplFileInfo $file): string => $file->getPathname())
            ->values()
            ->all();
    }

    protected function freshOption(): bool
    {
        return (bool) $this->option('fresh');
    }
}
