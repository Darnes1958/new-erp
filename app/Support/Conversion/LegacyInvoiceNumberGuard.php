<?php

namespace App\Support\Conversion;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

class LegacyInvoiceNumberGuard
{
    public static function assertUnique(string $connection, string $table, string $column): void
    {
        $duplicates = DB::connection($connection)
            ->table($table)
            ->select($column)
            ->selectRaw('COUNT(*) AS occurrences')
            ->groupBy($column)
            ->havingRaw('COUNT(*) > 1')
            ->orderBy($column)
            ->limit(20)
            ->get();

        if ($duplicates->isNotEmpty()) {
            $list = $duplicates
                ->map(fn ($row): string => ($row->{$column} ?? 'NULL').' ('.$row->occurrences.')')
                ->implode('، ');

            throw new RuntimeException(
                "توقف التحويل: أرقام الفواتير القديمة مكررة في [{$connection}.{$table}.{$column}]: {$list}. لم يتم اختراع أرقام بديلة."
            );
        }

        $missing = DB::connection($connection)->table($table)->whereNull($column)->count();

        if ($missing > 0) {
            throw new RuntimeException(
                "توقف التحويل: يوجد {$missing} فاتورة قديمة بلا رقم في [{$connection}.{$table}.{$column}]. لم يتم اختراع أرقام بديلة."
            );
        }
    }

    /**
     * Stop when a legacy number is already used by a different invoice on the target.
     */
    public static function assertAvailableOnTarget(
        string $target,
        string $targetTable,
        array $numbersById,
    ): void {
        if ($numbersById === [] || ! Schema::connection($target)->hasColumn($targetTable, 'invoice_number')) {
            return;
        }

        $idsByNumber = [];

        foreach ($numbersById as $id => $number) {
            $idsByNumber[$number] = (int) $id;
        }

        $conflicts = [];

        foreach (array_chunk(array_keys($idsByNumber), 1000) as $chunk) {
            $rows = DB::connection($target)->table($targetTable)->whereIn('invoice_number', $chunk)->get(['id', 'invoice_number']);

            foreach ($rows as $row) {
                if ($idsByNumber[(int) $row->invoice_number] !== (int) $row->id) {
                    $conflicts[] = (int) $row->invoice_number;
                }
            }

            if (count($conflicts) >= 20) {
                break;
            }
        }

        if ($conflicts !== []) {
            $list = implode('، ', array_slice($conflicts, 0, 20));

            throw new RuntimeException(
                "توقف التحويل: أرقام الفواتير القديمة مستخدمة في فواتير أخرى في [{$target}.{$targetTable}]: {$list}. لم يتم اختراع أرقام بديلة."
            );
        }
    }

    public static function value(mixed $legacy, string $source): int
    {
        $text = trim((string) $legacy);

        if (! preg_match('/^\d+(\.0+)?$/', $text)) {
            throw new RuntimeException(
                "توقف التحويل: رقم فاتورة قديم غير صالح [{$text}] في [{$source}]. لم يتم اختراع رقم بديل."
            );
        }

        return (int) $text;
    }
}
