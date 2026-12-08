<?php

namespace App\Services\Inventory;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * Aligns purchase-line remaining quantities with the quantity still in the warehouse.
 * Invoice amounts, supplier balances, and warehouse quantities are left unchanged.
 * Shortage is put back on the oldest invoices that still have room. Excess is taken
 * off the oldest invoices first, so what remains is the newer purchases.
 * A line whose unit cost is more than five times the item buy price, or less than
 * a fifth of it, is left untouched so a wrong unit price is not multiplied by the
 * full stock quantity.
 */
class FifoRemainingRepair
{
    /**
     * @return array{
     *     increased_items: int,
     *     increased_qty: float,
     *     increased_cost: float,
     *     decreased_items: int,
     *     decreased_qty: float,
     *     decreased_cost: float,
     *     lines: int,
 *     uncovered_items: int,
 *     uncovered_qty: float,
 *     skipped_items: int,
     *     examples: list<array{item_id: int, stock: float, before: float, after: float, cost_delta: float}>
     * }
     */
    public function repair(string $connection, bool $dryRun = false): array
    {
        $this->assertConnection($connection);

        $linesByKey = [];

        $rows = DB::connection($connection)
            ->table('purchase_invoice_lines as pil')
            ->join('purchase_invoices as pi', 'pi.id', '=', 'pil.purchase_invoice_id')
            ->orderBy('pi.invoice_date')
            ->orderBy('pi.id')
            ->orderBy('pil.id')
            ->get([
                'pil.id',
                'pil.item_id',
                'pi.warehouse_id',
                'pil.qty_primary',
                'pil.remaining_qty_primary',
                'pil.unit_cost_primary',
            ]);

        foreach ($rows as $row) {
            $key = $row->warehouse_id.'-'.$row->item_id;
            $linesByKey[$key][] = [
                'id' => (int) $row->id,
                'qty' => round((float) $row->qty_primary, 3),
                'remaining' => round((float) $row->remaining_qty_primary, 3),
                'cost' => round((float) $row->unit_cost_primary, 3),
            ];
        }

        $stats = [
            'increased_items' => 0,
            'increased_qty' => 0.0,
            'increased_cost' => 0.0,
            'decreased_items' => 0,
            'decreased_qty' => 0.0,
            'decreased_cost' => 0.0,
            'lines' => 0,
            'uncovered_items' => 0,
            'uncovered_qty' => 0.0,
            'skipped_items' => 0,
            'examples' => [],
        ];

        $updates = [];

        $buyPrices = DB::connection($connection)
            ->table('items')
            ->pluck('default_buy_price', 'id');

        $stocks = DB::connection($connection)
            ->table('warehouse_stocks')
            ->get(['warehouse_id', 'item_id', 'quantity_primary']);

        foreach ($stocks as $stock) {
            $key = $stock->warehouse_id.'-'.$stock->item_id;
            $layers = $linesByKey[$key] ?? [];
            $buy = round((float) ($buyPrices[$stock->item_id] ?? 0), 3);
            $target = round(max((float) $stock->quantity_primary, 0), 3);
            $before = round(array_sum(array_map(
                fn (array $layer): float => max($layer['remaining'], 0),
                $layers,
            )), 3);

            if (abs($before - $target) < 0.001) {
                continue;
            }

            $costDelta = 0.0;

            if ($before < $target) {
                $need = round($target - $before, 3);

                foreach ($layers as $index => $layer) {
                    if ($need < 0.001) {
                        break;
                    }

                    if (! $this->costIsUsable($layer['cost'], $buy)) {
                        continue;
                    }

                    $room = round($layer['qty'] - max($layer['remaining'], 0), 3);

                    if ($room < 0.001) {
                        continue;
                    }

                    $add = round(min($room, $need), 3);
                    $layers[$index]['remaining'] = round(max($layer['remaining'], 0) + $add, 3);
                    $updates[$layer['id']] = $layers[$index]['remaining'];
                    $need = round($need - $add, 3);
                    $costDelta = round($costDelta + ($add * $layer['cost']), 3);
                }

                $added = round($target - $before - max($need, 0), 3);

                if ($added >= 0.001) {
                    $stats['increased_items']++;
                    $stats['increased_qty'] = round($stats['increased_qty'] + $added, 3);
                    $stats['increased_cost'] = round($stats['increased_cost'] + $costDelta, 3);
                }

                if ($need >= 0.001) {
                    $stats['uncovered_items']++;
                    $stats['uncovered_qty'] = round($stats['uncovered_qty'] + $need, 3);

                    if ($this->onlyUnusableLines($layers, $buy)) {
                        $stats['skipped_items']++;
                    }
                }
            } else {
                $extra = round($before - $target, 3);

                foreach ($layers as $index => $layer) {
                    if ($extra < 0.001) {
                        break;
                    }

                    if (! $this->costIsUsable($layer['cost'], $buy)) {
                        continue;
                    }

                    $have = max($layer['remaining'], 0);

                    if ($have < 0.001) {
                        continue;
                    }

                    $cut = round(min($have, $extra), 3);
                    $layers[$index]['remaining'] = round($have - $cut, 3);
                    $updates[$layer['id']] = $layers[$index]['remaining'];
                    $extra = round($extra - $cut, 3);
                    $costDelta = round($costDelta - ($cut * $layer['cost']), 3);
                }

                $removed = round($before - $target - max($extra, 0), 3);

                if ($removed >= 0.001) {
                    $stats['decreased_items']++;
                    $stats['decreased_qty'] = round($stats['decreased_qty'] + $removed, 3);
                    $stats['decreased_cost'] = round($stats['decreased_cost'] + $costDelta, 3);
                }
            }

            $stats['examples'][] = [
                'item_id' => (int) $stock->item_id,
                'stock' => round((float) $stock->quantity_primary, 3),
                'before' => $before,
                'after' => round(array_sum(array_map(
                    fn (array $layer): float => max($layer['remaining'], 0),
                    $layers,
                )), 3),
                'cost_delta' => $costDelta,
            ];
        }

        $stats['lines'] = count($updates);

        usort($stats['examples'], fn (array $a, array $b): int => abs($b['cost_delta']) <=> abs($a['cost_delta']));
        $stats['examples'] = array_slice($stats['examples'], 0, 8);

        if ($dryRun || $updates === []) {
            return $stats;
        }

        DB::connection($connection)->transaction(function () use ($connection, $updates): void {
            foreach ($updates as $id => $remaining) {
                DB::connection($connection)
                    ->table('purchase_invoice_lines')
                    ->where('id', $id)
                    ->update([
                        'remaining_qty_primary' => $remaining,
                        'updated_at' => now(),
                    ]);
            }
        });

        return $stats;
    }

    protected function costIsUsable(float $unitCost, float $buy): bool
    {
        if ($buy <= 0 || $unitCost <= 0) {
            return $unitCost > 0;
        }

        $ratio = $unitCost / $buy;

        return $ratio >= 0.2 && $ratio <= 5;
    }

    /**
     * @param  list<array{id: int, qty: float, remaining: float, cost: float}>  $layers
     */
    protected function onlyUnusableLines(array $layers, float $buy): bool
    {
        foreach ($layers as $layer) {
            if ($this->costIsUsable($layer['cost'], $buy)) {
                return false;
            }
        }

        return $layers !== [];
    }

    protected function assertConnection(string $connection): void
    {
        if (! Schema::connection($connection)->hasTable('purchase_invoice_lines')
            || ! Schema::connection($connection)->hasTable('warehouse_stocks')) {
            throw new RuntimeException("[{$connection}] لا يحتوي جداول المخزون أو فواتير الشراء.");
        }
    }
}
