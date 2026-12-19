<?php

namespace App\Console\Commands;

use App\Support\CompanyConnections;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ErpNormalizePaymentMethodIdsCommand extends Command
{
    protected $signature = 'erp:normalize-payment-method-ids
        {connection : Company database connection (e.g. Boshlak_erp)}
        {--legacy= : Legacy INS connection. Defaults to the name without the _erp suffix}
        {--dry-run : Show what would change without writing}';

    protected $description = 'Fix reversed INS payment methods in place: id 2 stays cheque/bank and id 3 stays installment, without reconverting the company';

    /**
     * @var array<string, array{legacy_table: string, legacy_key: string, legacy_type: string, target_key: string}>
     */
    protected array $joinedTables = [
        'sales_invoices' => ['legacy_table' => 'sells', 'legacy_key' => 'order_no', 'legacy_type' => 'price_type', 'target_key' => 'id'],
        'purchase_invoices' => ['legacy_table' => 'buys', 'legacy_key' => 'order_no', 'legacy_type' => 'price_type', 'target_key' => 'id'],
        'customer_receipts' => ['legacy_table' => 'trans', 'legacy_key' => 'tran_no', 'legacy_type' => 'tran_type', 'target_key' => 'id'],
        'supplier_payments' => ['legacy_table' => 'trans', 'legacy_key' => 'tran_no', 'legacy_type' => 'tran_type', 'target_key' => 'id'],
    ];

    /**
     * @var list<string>
     */
    protected array $draftTables = [
        'sales_invoice_works',
        'purchase_invoice_works',
        'sales_offer_invoice_works',
        'sales_offer_invoices',
        'sales_quotations',
        'fund_transfers',
    ];

    public function handle(): int
    {
        $connection = (string) $this->argument('connection');
        $legacy = trim((string) $this->option('legacy'));

        if ($legacy === '') {
            $legacy = str_ends_with($connection, '_erp') ? substr($connection, 0, -4) : '';
        }

        if (! CompanyConnections::isValid($connection) && ! config("database.connections.{$connection}")) {
            $this->error("Invalid company connection [{$connection}]");

            return self::FAILURE;
        }

        if (! Schema::connection($connection)->hasTable('payment_methods')) {
            $this->error("[{$connection}] has no payment_methods table.");

            return self::FAILURE;
        }

        $two = DB::connection($connection)->table('payment_methods')->where('id', 2)->first();
        $three = DB::connection($connection)->table('payment_methods')->where('id', 3)->first();

        if (! $two || ! $three) {
            $this->error('Rows id=2 and id=3 must both exist in payment_methods.');

            return self::FAILURE;
        }

        $this->info("[{$connection}] payment_methods now:");
        $this->table(
            ['id', 'name', 'code'],
            [
                [(int) $two->id, $two->name, $two->code],
                [(int) $three->id, $three->name, $three->code],
            ],
        );

        if (! $this->labelsAreReversed($two, $three)) {
            $this->info('Labels already match ERP: id 2 is the cheque/bank method and id 3 is installment. No change.');

            return self::SUCCESS;
        }

        if ($legacy === '' || ! config("database.connections.{$legacy}")) {
            $this->error('Legacy connection is required to decide which tables still use INS numbers.');

            return self::FAILURE;
        }

        try {
            DB::connection($legacy)->getPdo();
        } catch (\Throwable $exception) {
            $this->error("Cannot connect to legacy [{$legacy}]: ".$exception->getMessage());

            return self::FAILURE;
        }

        $plan = $this->buildPlan($connection, $legacy);

        $this->table(
            ['table', 'state', 'action'],
            array_map(fn (array $row): array => [$row['table'], $row['state'], $row['action']], $plan),
        );

        if ($this->option('dry-run')) {
            $this->comment('Dry run. Labels of payment methods 2 and 3 would be swapped, and only INS-numbered tables would swap 2 and 3.');

            return self::SUCCESS;
        }

        DB::connection($connection)->transaction(function () use ($connection, $legacy, $two, $three, $plan): void {
            foreach ($plan as $row) {
                if ($row['action'] === 'swap-unmatched') {
                    $this->swapUnmatchedRows($connection, $legacy, $row['table'], $this->joinedTables[$row['table']]);

                    continue;
                }

                if ($row['action'] !== 'swap') {
                    continue;
                }

                if ($row['table'] === 'item_prices') {
                    $this->swapItemPrices($connection);
                } else {
                    $this->swapTable($connection, $row['table']);
                }
            }

            $this->swapLabels($connection, $two, $three);
        });

        $this->info('Done. Cheque/bank is id 2 and installment is id 3. Tables that were already correct were left unchanged.');

        return self::SUCCESS;
    }

    protected function labelsAreReversed(object $two, object $three): bool
    {
        return $this->looksLikeInstallment($two) && ! $this->looksLikeInstallment($three);
    }

    protected function looksLikeInstallment(object $row): bool
    {
        $name = trim((string) ($row->name ?? ''));

        return str_contains($name, 'تقسيط');
    }

    /**
     * @return list<array{table: string, state: string, action: string}>
     */
    protected function buildPlan(string $connection, string $legacy): array
    {
        $plan = [];

        foreach ($this->joinedTables as $table => $map) {
            if (! Schema::connection($connection)->hasTable($table) || ! Schema::connection($connection)->hasColumn($table, 'payment_method_id')) {
                continue;
            }

            $plan[] = $this->classifyJoinedTable($connection, $legacy, $table, $map);
        }

        if (Schema::connection($connection)->hasTable('item_prices')) {
            $plan[] = $this->classifyItemPrices($connection, $legacy);
        }

        foreach ($this->draftTables as $table) {
            if (! Schema::connection($connection)->hasTable($table) || ! Schema::connection($connection)->hasColumn($table, 'payment_method_id')) {
                continue;
            }

            $count = DB::connection($connection)->table($table)->whereIn('payment_method_id', [2, 3])->count();
            $plan[] = [
                'table' => $table,
                'state' => $count === 0 ? 'empty' : 'entered-under-current-labels',
                'action' => $count === 0 ? 'leave' : 'swap',
            ];
        }

        return $plan;
    }

    /**
     * @param  array{legacy_table: string, legacy_key: string, legacy_type: string, target_key: string}  $map
     * @return array{table: string, state: string, action: string}
     */
    protected function classifyJoinedTable(string $connection, string $legacy, string $table, array $map): array
    {
        if (! Schema::connection($legacy)->hasTable($map['legacy_table'])) {
            return ['table' => $table, 'state' => 'legacy-table-missing', 'action' => 'leave'];
        }

        $targetDb = DB::connection($connection)->getDatabaseName();
        $legacyDb = DB::connection($legacy)->getDatabaseName();

        $row = DB::connection($connection)->selectOne(
            "SELECT
                SUM(CASE WHEN target.payment_method_id = legacy.[{$map['legacy_type']}] THEN 1 ELSE 0 END) AS ins_rows,
                SUM(CASE WHEN target.payment_method_id = CASE legacy.[{$map['legacy_type']}] WHEN 2 THEN 3 WHEN 3 THEN 2 ELSE legacy.[{$map['legacy_type']}] END THEN 1 ELSE 0 END) AS erp_rows,
                SUM(CASE WHEN legacy.[{$map['legacy_type']}] IN (2, 3) THEN 1 ELSE 0 END) AS compared
             FROM [{$targetDb}].dbo.[{$table}] AS target
             INNER JOIN [{$legacyDb}].dbo.[{$map['legacy_table']}] AS legacy
                ON legacy.[{$map['legacy_key']}] = target.[{$map['target_key']}]
             WHERE legacy.[{$map['legacy_type']}] IN (2, 3)"
        );

        $compared = (int) ($row->compared ?? 0);
        $insRows = (int) ($row->ins_rows ?? 0);
        $erpRows = (int) ($row->erp_rows ?? 0);

        if ($compared === 0) {
            return ['table' => $table, 'state' => 'no-legacy-match', 'action' => 'leave'];
        }

        if ($insRows === $compared && $erpRows !== $compared) {
            return ['table' => $table, 'state' => "ins {$insRows}/{$compared}", 'action' => 'swap'];
        }

        if ($erpRows === $compared) {
            $unmatched = $this->unmatchedNonCashCount($connection, $legacy, $table, $map);

            if ($unmatched > 0) {
                return [
                    'table' => $table,
                    'state' => "erp {$erpRows}/{$compared}; new {$unmatched}",
                    'action' => 'swap-unmatched',
                ];
            }

            return ['table' => $table, 'state' => "erp {$erpRows}/{$compared}", 'action' => 'leave'];
        }

        throw new \RuntimeException("[{$connection}.{$table}] payment ids are mixed: INS {$insRows}, ERP {$erpRows}, compared {$compared}. Stopped without changes.");
    }

    /**
     * @param  array{legacy_table: string, legacy_key: string, legacy_type: string, target_key: string}  $map
     */
    protected function unmatchedNonCashCount(string $connection, string $legacy, string $table, array $map): int
    {
        $targetDb = DB::connection($connection)->getDatabaseName();
        $legacyDb = DB::connection($legacy)->getDatabaseName();

        $row = DB::connection($connection)->selectOne(
            "SELECT COUNT(*) AS c
             FROM [{$targetDb}].dbo.[{$table}] AS target
             WHERE target.payment_method_id IN (2, 3)
               AND NOT EXISTS (
                    SELECT 1
                    FROM [{$legacyDb}].dbo.[{$map['legacy_table']}] AS legacy
                    WHERE legacy.[{$map['legacy_key']}] = target.[{$map['target_key']}]
               )"
        );

        return (int) ($row->c ?? 0);
    }

    /**
     * @param  array{legacy_table: string, legacy_key: string, legacy_type: string, target_key: string}  $map
     */
    protected function swapUnmatchedRows(string $connection, string $legacy, string $table, array $map): void
    {
        $targetDb = DB::connection($connection)->getDatabaseName();
        $legacyDb = DB::connection($legacy)->getDatabaseName();

        DB::connection($connection)->update(
            "UPDATE target
             SET payment_method_id = CASE payment_method_id WHEN 2 THEN 3 WHEN 3 THEN 2 ELSE payment_method_id END
             FROM [{$targetDb}].dbo.[{$table}] AS target
             WHERE target.payment_method_id IN (2, 3)
               AND NOT EXISTS (
                    SELECT 1
                    FROM [{$legacyDb}].dbo.[{$map['legacy_table']}] AS legacy
                    WHERE legacy.[{$map['legacy_key']}] = target.[{$map['target_key']}]
               )"
        );
    }

    /**
     * @return array{table: string, state: string, action: string}
     */
    protected function classifyItemPrices(string $connection, string $legacy): array
    {
        $states = [];

        foreach (['sell' => 'item_price_sell', 'buy' => 'item_price_buy'] as $kind => $legacyTable) {
            if (! Schema::connection($legacy)->hasTable($legacyTable)) {
                continue;
            }

            $legacyTwo = (int) DB::connection($legacy)->table($legacyTable)->where('price_type', 2)->count();
            $legacyThree = (int) DB::connection($legacy)->table($legacyTable)->where('price_type', 3)->count();
            $erpTwo = (int) DB::connection($connection)->table('item_prices')->where('price_kind', $kind)->where('payment_method_id', 2)->count();
            $erpThree = (int) DB::connection($connection)->table('item_prices')->where('price_kind', $kind)->where('payment_method_id', 3)->count();

            if ($legacyTwo === 0 && $legacyThree === 0 && $erpTwo === 0 && $erpThree === 0) {
                continue;
            }

            if ($legacyTwo === $legacyThree) {
                $states[] = 'ambiguous';

                continue;
            }

            if ($erpTwo === $legacyTwo && $erpThree === $legacyThree) {
                $states[] = 'ins';
            } elseif ($erpTwo === $legacyThree && $erpThree === $legacyTwo) {
                $states[] = 'erp';
            } else {
                $states[] = 'mixed';
            }
        }

        if (in_array('mixed', $states, true) || in_array('ambiguous', $states, true)) {
            throw new \RuntimeException("[{$connection}.item_prices] payment ids could not be classified safely. Stopped without changes.");
        }

        if ($states !== [] && count(array_unique($states)) === 1 && $states[0] === 'ins') {
            return ['table' => 'item_prices', 'state' => 'ins', 'action' => 'swap'];
        }

        return ['table' => 'item_prices', 'state' => $states === [] ? 'no-legacy-prices' : implode(',', $states), 'action' => 'leave'];
    }

    protected function swapLabels(string $connection, object $two, object $three): void
    {
        DB::connection($connection)->table('payment_methods')->where('id', 2)->update([
            'name' => $three->name,
            'code' => 'bank',
            'rate' => $three->rate,
            'adjustment_value' => $three->adjustment_value,
            'adjustment_direction' => $three->adjustment_direction,
            'updated_at' => now(),
        ]);

        DB::connection($connection)->table('payment_methods')->where('id', 3)->update([
            'name' => $two->name,
            'code' => 'installment',
            'rate' => $two->rate,
            'adjustment_value' => $two->adjustment_value,
            'adjustment_direction' => $two->adjustment_direction,
            'updated_at' => now(),
        ]);
    }

    protected function swapTable(string $connection, string $table): void
    {
        DB::connection($connection)->update(
            "UPDATE [{$table}] SET payment_method_id = CASE payment_method_id WHEN 2 THEN 3 WHEN 3 THEN 2 ELSE payment_method_id END WHERE payment_method_id IN (2, 3)"
        );
    }

    protected function swapItemPrices(string $connection): void
    {
        $db = DB::connection($connection);
        $constraint = $this->itemPricesPaymentMethodForeignKey($connection);

        if ($constraint) {
            $db->unprepared("ALTER TABLE item_prices NOCHECK CONSTRAINT [{$constraint}]");
        }

        try {
            $db->update('UPDATE item_prices SET payment_method_id = payment_method_id + 900 WHERE payment_method_id IN (2, 3)');
            $db->update(
                'UPDATE item_prices SET payment_method_id = CASE payment_method_id WHEN 902 THEN 3 WHEN 903 THEN 2 ELSE payment_method_id END WHERE payment_method_id IN (902, 903)'
            );
        } finally {
            if ($constraint) {
                $db->unprepared("ALTER TABLE item_prices WITH CHECK CHECK CONSTRAINT [{$constraint}]");
            }
        }
    }

    protected function itemPricesPaymentMethodForeignKey(string $connection): ?string
    {
        $row = DB::connection($connection)->selectOne(
            "SELECT fk.name
             FROM sys.foreign_keys AS fk
             INNER JOIN sys.foreign_key_columns AS fkc ON fkc.constraint_object_id = fk.object_id
             INNER JOIN sys.columns AS c
                ON c.object_id = fkc.parent_object_id
               AND c.column_id = fkc.parent_column_id
             INNER JOIN sys.tables AS parent ON parent.object_id = fk.parent_object_id
             WHERE parent.name = 'item_prices'
               AND c.name = 'payment_method_id'"
        );

        $name = $row->name ?? null;

        return filled($name) ? (string) $name : null;
    }
}
