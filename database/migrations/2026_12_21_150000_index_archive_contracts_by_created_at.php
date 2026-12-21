<?php

use App\Database\Migrations\Concerns\MigratesCompanyDatabases;
use App\Services\Conversion\InsMainArc;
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
            if (! $this->companyHasTables($connection, ['installment_contract_archives'])) {
                return;
            }

            if (! Schema::connection($connection)->hasColumn('installment_contract_archives', 'created_at')) {
                return;
            }

            $this->restoreCreatedAtFromLegacy($connection);
            $this->ensureCreatedAtIndex($connection);
        });
    }

    public function down(): void
    {
        $this->onEachCompanyConnection(function (string $connection): void {
            if (! $this->companyHasTables($connection, ['installment_contract_archives'])) {
                return;
            }

            $exists = DB::connection($connection)->selectOne(
                <<<'SQL'
SELECT 1 AS ok
FROM sys.indexes
WHERE object_id = OBJECT_ID(?)
  AND name = ?
SQL,
                ['dbo.installment_contract_archives', 'ica_created_at_id_idx'],
            );

            if (! $exists) {
                return;
            }

            Schema::connection($connection)->table('installment_contract_archives', function (Blueprint $table): void {
                $table->dropIndex('ica_created_at_id_idx');
            });
        });
    }

    protected function restoreCreatedAtFromLegacy(string $connection): void
    {
        if (! str_ends_with($connection, '_erp')) {
            return;
        }

        $legacy = substr($connection, 0, -4);

        if (! is_array(config("database.connections.{$legacy}"))) {
            return;
        }

        if ((string) config("database.connections.{$connection}.host") !== (string) config("database.connections.{$legacy}.host")) {
            return;
        }

        try {
            if (! Schema::connection($legacy)->hasTable('MainArc') || ! Schema::connection($legacy)->hasColumn('MainArc', 'inp_date')) {
                return;
            }

            $targetDb = DB::connection($connection)->getDatabaseName();
            $legacyDb = DB::connection($legacy)->getDatabaseName();
            $archiveId = InsMainArc::sqlArchiveIdExpression($legacy, 'legacy');
            $hasContractDate = Schema::connection($legacy)->hasColumn('MainArc', 'sul_date');
            $createdAt = $hasContractDate
                ? 'COALESCE(legacy.inp_date, legacy.sul_date)'
                : 'legacy.inp_date';

            DB::connection($connection)->update(
                <<<SQL
UPDATE target
SET target.created_at = {$createdAt}
FROM [{$targetDb}].dbo.[installment_contract_archives] AS target
INNER JOIN [{$legacyDb}].dbo.[MainArc] AS legacy
    ON target.[id] = {$archiveId}
WHERE {$createdAt} IS NOT NULL
SQL
            );

            if (! InsMainArc::hasLegacyIdColumn($legacy) && Schema::connection($legacy)->hasColumn('MainArc', 'no')) {
                $matchedId = InsMainArc::sqlArchiveIdExpression($legacy, 'matched');
                $offset = InsMainArc::ID_OFFSET;

                DB::connection($connection)->update(
                    <<<SQL
UPDATE target
SET target.created_at = {$createdAt}
FROM [{$targetDb}].dbo.[installment_contract_archives] AS target
INNER JOIN [{$legacyDb}].dbo.[MainArc] AS legacy
    ON target.[id] = CAST(legacy.no AS BIGINT) + {$offset}
WHERE {$createdAt} IS NOT NULL
  AND NOT EXISTS (
      SELECT 1
      FROM [{$legacyDb}].dbo.[MainArc] AS matched
      WHERE target.[id] = {$matchedId}
  )
SQL
                );
            }
        } catch (\Throwable) {
            // The list still works when the legacy database cannot be read.
        }
    }

    protected function ensureCreatedAtIndex(string $connection): void
    {
        $exists = DB::connection($connection)->selectOne(
            <<<'SQL'
SELECT 1 AS ok
FROM sys.indexes
WHERE object_id = OBJECT_ID(?)
  AND name = ?
SQL,
            ['dbo.installment_contract_archives', 'ica_created_at_id_idx'],
        );

        if ($exists) {
            return;
        }

        Schema::connection($connection)->table('installment_contract_archives', function (Blueprint $table): void {
            $table->index(['created_at', 'id'], 'ica_created_at_id_idx');
        });
    }
};
