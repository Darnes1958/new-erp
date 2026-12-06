<?php

use App\Database\Migrations\Concerns\MigratesCompanyDatabases;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    use MigratesCompanyDatabases;

    public function up(): void
    {
        $this->onEachCompanyConnection(function (string $connection): void {
            foreach (['installment_contracts', 'installment_contract_archives', 'installment_contracts_cancelled'] as $table) {
                if (! $this->companyHasTables($connection, [$table])) {
                    continue;
                }

                $this->addColumns($connection, $table);
            }
        });
    }

    public function down(): void
    {
        $this->onEachCompanyConnection(function (string $connection): void {
            foreach (['installment_contracts', 'installment_contract_archives', 'installment_contracts_cancelled'] as $table) {
                if (! $this->companyHasTables($connection, [$table])) {
                    continue;
                }

                $schema = Schema::connection($connection);
                $drop = array_values(array_filter(
                    ['previous_contract_id', 'merged_amount'],
                    fn (string $column): bool => $schema->hasColumn($table, $column),
                ));

                if ($drop === []) {
                    continue;
                }

                $schema->table($table, function (Blueprint $blueprint) use ($drop): void {
                    $blueprint->dropColumn($drop);
                });
            }
        });
    }

    protected function addColumns(string $connection, string $table): void
    {
        $schema = Schema::connection($connection);
        $missingPrevious = ! $schema->hasColumn($table, 'previous_contract_id');
        $missingAmount = ! $schema->hasColumn($table, 'merged_amount');

        if (! $missingPrevious && ! $missingAmount) {
            return;
        }

        $schema->table($table, function (Blueprint $blueprint) use ($missingPrevious, $missingAmount): void {
            if ($missingPrevious) {
                $blueprint->unsignedBigInteger('previous_contract_id')->nullable();
            }

            if ($missingAmount) {
                $blueprint->decimal('merged_amount', 14, 3)->default(0);
            }
        });
    }
};
