<?php

namespace App\Services\Conversion;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

class ExcelImportSettingsConverter
{
    public function __construct(
        protected string $target,
        protected string $sourceCompany,
        protected ?string $adminConnection = null,
    ) {}

    public function convert(bool $replace = true): int
    {
        $this->assertConnections();

        $adminConnection = $this->adminConnection();

        if (! Schema::connection($adminConnection)->hasTable('excel_setings')) {
            throw new RuntimeException("Legacy table [excel_setings] was not found on [{$adminConnection}].");
        }

        $central = (string) config('erp.central_connection', config('database.default'));

        if (! Schema::connection($central)->hasTable('bank_excel_import_settings')) {
            throw new RuntimeException("Central table [bank_excel_import_settings] was not found on [{$central}].");
        }

        $settings = DB::connection($adminConnection)
            ->table('excel_setings')
            ->orderBy('id')
            ->get()
            ->keyBy('id');

        if ($settings->isEmpty()) {
            $this->log('No rows found in [excel_setings].');

            return 0;
        }

        $rows = $this->buildRows($settings);

        if ($rows === []) {
            $this->log('No bank_excel_import_settings rows could be mapped.');

            return 0;
        }

        if ($replace) {
            DB::connection($central)->table('bank_excel_import_settings')->delete();
        }

        foreach ($rows as $row) {
            DB::connection($central)->table('bank_excel_import_settings')->updateOrInsert(
                ['name' => $row['name']],
                $row,
            );
        }

        $this->log('Imported '.count($rows).' bank_excel_import_settings row(s) into ['.$central.'].');

        return count($rows);
    }

    /**
     * @param  Collection<int|string, object>  $settings
     * @return list<array<string, mixed>>
     */
    protected function buildRows(Collection $settings): array
    {
        $rows = [];

        foreach ($settings as $setting) {
            $row = $this->mapSettingRow($setting);

            if ($row !== null) {
                $rows[$row['name']] = $row;
            }
        }

        return array_values($rows);
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function mapSettingRow(?object $setting): ?array
    {
        if ($setting === null) {
            return null;
        }

        $name = $this->stringOrNull($setting->bank ?? null);
        $columnAccount = $this->stringOrNull($setting->acc ?? null);
        $columnCustomer = $this->stringOrNull($setting->name ?? null);
        $columnAmount = $this->stringOrNull($setting->ksm ?? null);
        $columnDate = $this->stringOrNull($setting->ksm_date ?? null);

        if ($name === null || $columnAccount === null || $columnCustomer === null || $columnAmount === null || $columnDate === null) {
            return null;
        }

        return [
            'name' => $name,
            'heading_row' => max(1, (int) ($setting->headRowNo ?? 1)),
            'column_account_number' => $columnAccount,
            'column_customer_name' => $columnCustomer,
            'column_amount' => $columnAmount,
            'column_deduction_date' => $columnDate,
        ];
    }

    protected function adminConnection(): string
    {
        $connection = $this->adminConnection ?? config('erp.legacy_admin_connection', 'useradmin');

        if (! config("database.connections.{$connection}")) {
            $connection = config('erp.legacy_auth_connection', 'InsFila');
        }

        if (! config("database.connections.{$connection}")) {
            throw new RuntimeException('Legacy admin connection is not configured.');
        }

        return $connection;
    }

    protected function assertConnections(): void
    {
        $central = (string) config('erp.central_connection', config('database.default'));

        foreach ([$this->adminConnection(), $central] as $connection) {
            if (! config("database.connections.{$connection}")) {
                throw new RuntimeException("Database connection [{$connection}] is not configured.");
            }

            DB::connection($connection)->getPdo();
        }
    }

    protected function stringOrNull(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $string = trim((string) $value);

        return $string === '' ? null : $string;
    }

    protected function log(string $message): void
    {
        if (app()->runningInConsole()) {
            echo $message.PHP_EOL;
        }
    }
}
