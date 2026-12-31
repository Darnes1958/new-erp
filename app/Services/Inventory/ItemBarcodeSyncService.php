<?php

namespace App\Services\Inventory;

use App\Models\Item;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

class ItemBarcodeSyncService
{
    /**
     * After an item barcode change, replace the old barcode on this company connection.
     */
    public function replaceOldBarcode(Item $item, mixed $oldBarcode, mixed $newBarcode): void
    {
        $oldBarcode = $this->normalizeBarcode($oldBarcode);
        $newBarcode = $this->normalizeBarcode($newBarcode);

        if ($oldBarcode === null || $oldBarcode === $newBarcode) {
            return;
        }

        $connection = $item->getConnectionName();

        if (! is_string($connection) || $connection === '') {
            $connection = (string) config('database.default');
        }

        $this->assertNewBarcodeIsAvailable($connection, (int) $item->id, $newBarcode);

        foreach ($this->barcodeColumns($connection) as $table => $columns) {
            if ($table === 'items') {
                continue;
            }

            if (! Schema::connection($connection)->hasColumn($table, 'item_id')) {
                continue;
            }

            foreach ($columns as $column) {
                if ($table === 'item_barcodes' && $column === 'barcode') {
                    $this->replaceItemBarcodeRows($connection, (int) $item->id, $oldBarcode, $newBarcode);

                    continue;
                }

                $this->replaceSnapshotBarcode(
                    $connection,
                    $table,
                    $column,
                    (int) $item->id,
                    $oldBarcode,
                    $newBarcode,
                );
            }
        }
    }

    /**
     * @return array<string, list<string>>
     */
    protected function barcodeColumns(string $connection): array
    {
        $rows = DB::connection($connection)->select(
            "SELECT c.TABLE_NAME AS table_name, c.COLUMN_NAME AS column_name
             FROM INFORMATION_SCHEMA.COLUMNS c
             INNER JOIN INFORMATION_SCHEMA.TABLES t
                ON t.TABLE_SCHEMA = c.TABLE_SCHEMA
               AND t.TABLE_NAME = c.TABLE_NAME
             WHERE t.TABLE_TYPE = 'BASE TABLE'
               AND c.COLUMN_NAME IN ('barcode', 'item_barcode')
             ORDER BY c.TABLE_NAME, c.COLUMN_NAME",
        );

        $columns = [];

        foreach ($rows as $row) {
            $table = (string) $row->table_name;
            $column = (string) $row->column_name;
            $columns[$table] ??= [];
            $columns[$table][] = $column;
        }

        return $columns;
    }

    protected function replaceItemBarcodeRows(
        string $connection,
        int $itemId,
        string $oldBarcode,
        ?string $newBarcode,
    ): void {
        $query = DB::connection($connection)
            ->table('item_barcodes')
            ->where('item_id', $itemId)
            ->where('barcode', $oldBarcode);

        if ($newBarcode === null) {
            $query->delete();

            return;
        }

        $alreadyHasNew = DB::connection($connection)
            ->table('item_barcodes')
            ->where('item_id', $itemId)
            ->where('barcode', $newBarcode)
            ->exists();

        if ($alreadyHasNew) {
            $query->delete();

            return;
        }

        $payload = ['barcode' => $newBarcode];

        if (Schema::connection($connection)->hasColumn('item_barcodes', 'updated_at')) {
            $payload['updated_at'] = now();
        }

        $query->update($payload);
    }

    protected function replaceSnapshotBarcode(
        string $connection,
        string $table,
        string $column,
        int $itemId,
        string $oldBarcode,
        ?string $newBarcode,
    ): void {
        DB::connection($connection)
            ->table($table)
            ->where('item_id', $itemId)
            ->where($column, $oldBarcode)
            ->update([$column => $newBarcode]);
    }

    protected function assertNewBarcodeIsAvailable(string $connection, int $itemId, ?string $newBarcode): void
    {
        if ($newBarcode === null) {
            return;
        }

        if (! Schema::connection($connection)->hasTable('item_barcodes')) {
            return;
        }

        $taken = DB::connection($connection)
            ->table('item_barcodes')
            ->where('barcode', $newBarcode)
            ->where('item_id', '!=', $itemId)
            ->exists();

        if ($taken) {
            throw new RuntimeException('هذا الباركود مخزون مسبقاً لصنف آخر');
        }
    }

    /**
     * Align stored item barcodes with items.barcode on one company connection.
     *
     * @return array{updated: int, skipped: int, tables: array<string, int>}
     */
    public function repairMismatchedBarcodes(string $connection, bool $dryRun = false): array
    {
        $stats = [
            'updated' => 0,
            'skipped' => 0,
            'tables' => [],
        ];

        foreach ($this->repairTables() as $table) {
            $stats['tables'][$table] = 0;

            if (! Schema::connection($connection)->hasTable($table)
                || ! Schema::connection($connection)->hasColumn($table, 'item_id')
                || ! Schema::connection($connection)->hasColumn($table, 'barcode')) {
                continue;
            }

            $rows = DB::connection($connection)
                ->table($table.' as stored')
                ->join('items', 'items.id', '=', 'stored.item_id')
                ->whereRaw("ISNULL(stored.barcode, '') <> ISNULL(items.barcode, '')")
                ->orderBy('stored.id')
                ->get([
                    'stored.id',
                    'stored.item_id',
                    'stored.barcode as stored_barcode',
                    'items.barcode as current_barcode',
                ]);

            foreach ($rows as $row) {
                $current = $this->normalizeBarcode($row->current_barcode);

                if ($table === 'item_barcodes' && $current === null) {
                    $stats['skipped']++;

                    continue;
                }

                if ($table === 'item_barcodes' && $this->barcodeTakenByAnotherRow($connection, (int) $row->id, $current)) {
                    $stats['skipped']++;

                    continue;
                }

                $stats['tables'][$table]++;
                $stats['updated']++;

                if ($dryRun) {
                    continue;
                }

                $payload = ['barcode' => $current];

                if ($table === 'item_barcodes' && Schema::connection($connection)->hasColumn('item_barcodes', 'updated_at')) {
                    $payload['updated_at'] = now();
                }

                DB::connection($connection)
                    ->table($table)
                    ->where('id', $row->id)
                    ->where('item_id', $row->item_id)
                    ->update($payload);
            }
        }

        return $stats;
    }

    /**
     * @return list<string>
     */
    public function repairTables(): array
    {
        return [
            'item_barcodes',
            'purchase_invoice_lines',
            'purchase_invoice_line_works',
            'sales_invoice_lines',
            'sales_invoice_line_works',
            'sales_offer_invoice_lines',
            'sales_offer_invoice_line_works',
            'sales_quotation_lines',
        ];
    }

    protected function barcodeTakenByAnotherRow(string $connection, int $rowId, ?string $barcode): bool
    {
        if ($barcode === null) {
            return false;
        }

        return DB::connection($connection)
            ->table('item_barcodes')
            ->where('barcode', $barcode)
            ->where('id', '!=', $rowId)
            ->exists();
    }

    protected function normalizeBarcode(mixed $barcode): ?string
    {
        if ($barcode === null) {
            return null;
        }

        $barcode = trim((string) $barcode);

        return $barcode === '' ? null : $barcode;
    }
}
