<?php

use App\Database\Migrations\Concerns\MigratesCompanyDatabases;
use App\Database\Views\AggregateBankLedgerEntriesView;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    use MigratesCompanyDatabases;

    public function up(): void
    {
        $central = (string) config('erp.central_connection', config('database.default'));

        if (Schema::connection($central)->hasTable('company_settings')
            && ! Schema::connection($central)->hasColumn('company_settings', 'aggregate_bank_ledger')) {
            Schema::connection($central)->table('company_settings', function (Blueprint $table): void {
                $table->boolean('aggregate_bank_ledger')->default(false);
            });
        }

        $this->onEachCompanyConnection(function (string $connection): void {
            try {
                DB::connection($connection)->getPdo();
            } catch (\Throwable) {
                return;
            }

            if (! Schema::connection($connection)->hasTable('payroll_banks')) {
                return;
            }

            if (! Schema::connection($connection)->hasColumn('payroll_banks', 'bank_account_id')) {
                Schema::connection($connection)->table('payroll_banks', function (Blueprint $table): void {
                    $table->unsignedBigInteger('bank_account_id')->nullable();
                });
            }

            if (! Schema::connection($connection)->hasColumn('payroll_banks', 'bank_ledger_from')) {
                Schema::connection($connection)->table('payroll_banks', function (Blueprint $table): void {
                    $table->date('bank_ledger_from')->nullable();
                });
            }

            if (
                Schema::connection($connection)->hasTable('bank_accounts')
                && Schema::connection($connection)->hasColumn('payroll_banks', 'bank_account_id')
                && ! $this->foreignKeyExists($connection, 'payroll_banks', 'bank_account_id')
            ) {
                Schema::connection($connection)->table('payroll_banks', function (Blueprint $table): void {
                    $table->foreign('bank_account_id')
                        ->references('id')
                        ->on('bank_accounts')
                        ->noActionOnDelete();
                });
            }

            if (! Schema::connection($connection)->hasColumn('payroll_banks', 'opening_balance')) {
                Schema::connection($connection)->table('payroll_banks', function (Blueprint $table): void {
                    $table->decimal('opening_balance', 14, 3)->default(0);
                });
            }

            if (Schema::connection($connection)->hasTable('bank_accounts')
                && ! Schema::connection($connection)->hasColumn('bank_accounts', 'ledger_from')) {
                Schema::connection($connection)->table('bank_accounts', function (Blueprint $table): void {
                    $table->date('ledger_from')->nullable();
                });
            }

            if (! Schema::connection($connection)->hasTable('aggregate_movement_types')) {
                Schema::connection($connection)->create('aggregate_movement_types', function (Blueprint $table): void {
                    $table->id();
                    $table->string('code', 64)->nullable();
                    $table->string('name');
                    $table->unsignedTinyInteger('direction');
                    $table->boolean('is_system')->default(false);
                    $table->boolean('is_active')->default(true);
                    $table->timestamps();
                    $table->unique('code');
                });
            }

            if (! Schema::connection($connection)->hasTable('aggregate_bank_movements')) {
                Schema::connection($connection)->create('aggregate_bank_movements', function (Blueprint $table): void {
                    $table->id();
                    $table->foreignId('payroll_bank_id')->constrained('payroll_banks')->noActionOnDelete();
                    $table->foreignId('movement_type_id')->constrained('aggregate_movement_types')->noActionOnDelete();
                    $table->date('movement_date');
                    $table->decimal('amount', 14, 3);
                    $table->string('notes')->nullable();
                    $table->foreignId('fund_transfer_id')->nullable()->constrained('fund_transfers')->noActionOnDelete();
                    $table->unsignedBigInteger('created_by')->nullable();
                    $table->timestamps();
                    $table->index(['payroll_bank_id', 'movement_date']);
                });
            }

            $this->seedTypes($connection);
            $this->rebuildView($connection);
        });
    }

    public function down(): void
    {
        $central = (string) config('erp.central_connection', config('database.default'));

        $this->onEachCompanyConnection(function (string $connection): void {
            try {
                DB::connection($connection)->getPdo();
            } catch (\Throwable) {
                return;
            }

            DB::connection($connection)->statement(
                "IF OBJECT_ID(N'aggregate_bank_ledger_entries', N'V') IS NOT NULL DROP VIEW aggregate_bank_ledger_entries"
            );
            Schema::connection($connection)->dropIfExists('aggregate_bank_movements');
            Schema::connection($connection)->dropIfExists('aggregate_movement_types');

            if (Schema::connection($connection)->hasColumn('bank_accounts', 'ledger_from')) {
                Schema::connection($connection)->table('bank_accounts', function (Blueprint $table): void {
                    $table->dropColumn('ledger_from');
                });
            }

            if (Schema::connection($connection)->hasColumn('payroll_banks', 'opening_balance')) {
                Schema::connection($connection)->table('payroll_banks', function (Blueprint $table): void {
                    $table->dropColumn('opening_balance');
                });
            }
        });

        if (Schema::connection($central)->hasColumn('company_settings', 'aggregate_bank_ledger')) {
            Schema::connection($central)->table('company_settings', function (Blueprint $table): void {
                $table->dropColumn('aggregate_bank_ledger');
            });
        }
    }

    protected function foreignKeyExists(string $connection, string $table, string $column): bool
    {
        $result = DB::connection($connection)->selectOne(
            'SELECT 1 AS found
             FROM sys.foreign_keys fk
             INNER JOIN sys.foreign_key_columns fkc ON fk.object_id = fkc.constraint_object_id
             INNER JOIN sys.columns c ON fkc.parent_column_id = c.column_id AND fkc.parent_object_id = c.object_id
             INNER JOIN sys.tables t ON fk.parent_object_id = t.object_id
             WHERE t.name = ? AND c.name = ?',
            [$table, $column],
        );

        return $result !== null;
    }

    protected function seedTypes(string $connection): void
    {
        $now = now();
        $types = [
            ['code' => 'installment_collection', 'name' => 'تحصيل أقساط', 'direction' => 1, 'is_system' => true],
            ['code' => 'bank_refund', 'name' => 'إرجاع من المصرف', 'direction' => 1, 'is_system' => false],
            ['code' => 'commission', 'name' => 'عمولة المصرف', 'direction' => 0, 'is_system' => false],
            ['code' => 'customer_refund', 'name' => 'ترجيع لزبون', 'direction' => 0, 'is_system' => false],
            ['code' => 'transfer_to_current', 'name' => 'تحويل إلى الجاري', 'direction' => 0, 'is_system' => true],
        ];

        foreach ($types as $type) {
            $exists = DB::connection($connection)->table('aggregate_movement_types')->where('code', $type['code'])->exists();

            if ($exists) {
                continue;
            }

            DB::connection($connection)->table('aggregate_movement_types')->insert([
                ...$type,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    protected function rebuildView(string $connection): void
    {
        if (! Schema::connection($connection)->hasTable('deduction_batches')
            || ! Schema::connection($connection)->hasTable('aggregate_bank_movements')) {
            return;
        }

        DB::connection($connection)->statement(
            "IF OBJECT_ID(N'aggregate_bank_ledger_entries', N'V') IS NOT NULL DROP VIEW aggregate_bank_ledger_entries"
        );
        DB::connection($connection)->statement((new AggregateBankLedgerEntriesView)->createSql());
    }
};
