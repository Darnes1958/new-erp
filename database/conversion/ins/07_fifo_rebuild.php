<?php

/**
 * INS → ERP — step 07: FIFO rebuild
 *
 * INS has no buy_sells table. Replays sales against purchase layers (FIFO)
 * per warehouse, same logic as SalesInventoryService::applySalesLine.
 *
 * INS note: purchases land in storage (st_no) while most sales are from
 * showrooms (10000+hall). Use company-wide FIFO per item (ignore warehouse).
 *
 * Sales with no remaining purchase layer get an opening purchase line.
 * Its cost is taken from the stored line profit (sell_tran.rebh), because the
 * item's current price_cost is the latest average, not the cost at sale time.
 * The layer is consumed immediately and is not tied to a supplier.
 *
 * Usage: php database/conversion/ins/07_fifo_rebuild.php BenTaher BenTaher_erp
 */

require dirname(__DIR__, 3).'/vendor/autoload.php';

$app = require dirname(__DIR__, 3).'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$legacy = $argv[1] ?? 'BenTaher';
$target = $argv[2] ?? 'BenTaher_erp';

$db = DB::connection($target);
$legacyDb = DB::connection($legacy);
$openingNote = 'رصيد افتتاحي لتغطية البيع بدون طبقة شراء';

echo "FIFO rebuild: {$legacy} → {$target}".PHP_EOL;

$db->table('fifo_allocations')->delete();

$openingInvoiceIds = $db->table('purchase_invoices')
    ->where('notes', $openingNote)
    ->pluck('id');

if ($openingInvoiceIds->isNotEmpty()) {
    $db->table('purchase_invoice_lines')->whereIn('purchase_invoice_id', $openingInvoiceIds)->delete();
    $db->table('purchase_invoices')->whereIn('id', $openingInvoiceIds)->delete();
    echo '  removed previous opening purchase layer(s)'.PHP_EOL;
}

$db->statement('
    UPDATE pil
    SET remaining_qty_primary = pil.qty_primary - ISNULL((
        SELECT SUM(pr.qty_primary)
        FROM purchase_returns AS pr
        WHERE pr.purchase_invoice_line_id = pil.id
    ), 0),
        updated_at = GETDATE()
    FROM purchase_invoice_lines AS pil
');

$lines = $db->table('sales_invoice_lines as sil')
    ->join('sales_invoices as si', 'si.id', '=', 'sil.sales_invoice_id')
    ->orderBy('si.invoice_date')
    ->orderBy('si.id')
    ->orderBy('sil.id')
    ->get([
        'sil.id',
        'sil.sales_invoice_id',
        'sil.item_id',
        'sil.qty_primary',
        'sil.unit_price_primary',
        'si.warehouse_id',
    ]);

$legacyRebh = [];
$legacyDb->table('sell_tran')->select('rec_no', 'rebh')->orderBy('rec_no')->chunk(5000, function ($rows) use (&$legacyRebh): void {
    foreach ($rows as $row) {
        $legacyRebh[(int) $row->rec_no] = (float) $row->rebh;
    }
});
$buyPrices = $db->table('items')->pluck('default_buy_price', 'id');
$warehouseId = (int) $db->table('warehouses')->orderBy('id')->value('id');
$paymentMethodId = (int) ($db->table('payment_methods')->where('code', 'cash')->value('id')
    ?? $db->table('payment_methods')->orderBy('id')->value('id'));
$now = now();

$openingInvoiceId = $db->table('purchase_invoices')->insertGetId([
    'invoice_number' => (int) $db->table('purchase_invoices')->max('invoice_number') + 1,
    'invoice_date' => '2000-01-01',
    'supplier_id' => null,
    'payment_method_id' => $paymentMethodId,
    'warehouse_id' => $warehouseId,
    'lines_subtotal' => 0,
    'discount' => 0,
    'amount_paid' => 0,
    'balance' => 0,
    'notes' => $openingNote,
    'created_at' => $now,
    'updated_at' => $now,
]);

$total = $lines->count();
$fifoRows = 0;
$openedLines = 0;
$openedValue = 0.0;
$processed = 0;

foreach ($lines as $line) {
    $processed++;
    $remaining = (float) $line->qty_primary;
    $profit = 0.0;

    if ($remaining <= 0) {
        continue;
    }

    $layers = $db->table('purchase_invoice_lines as pil')
        ->join('purchase_invoices as pi', 'pi.id', '=', 'pil.purchase_invoice_id')
        ->where('pil.item_id', $line->item_id)
        ->where('pil.remaining_qty_primary', '>', 0)
        ->orderBy('pi.invoice_date')
        ->orderBy('pil.id')
        ->get(['pil.id', 'pil.purchase_invoice_id', 'pil.remaining_qty_primary', 'pil.unit_cost_primary']);

    foreach ($layers as $layer) {
        if ($remaining <= 0.0001) {
            break;
        }

        $available = (float) $layer->remaining_qty_primary;
        $take = min($available, $remaining);
        $unitCost = (float) $layer->unit_cost_primary;

        $db->table('purchase_invoice_lines')
            ->where('id', $layer->id)
            ->update([
                'remaining_qty_primary' => $available - $take,
                'updated_at' => now(),
            ]);

        $db->table('fifo_allocations')->insert([
            'purchase_invoice_id' => $layer->purchase_invoice_id,
            'purchase_invoice_line_id' => $layer->id,
            'sales_invoice_id' => $line->sales_invoice_id,
            'sales_invoice_line_id' => $line->id,
            'item_id' => $line->item_id,
            'qty_primary' => $take,
            'qty_secondary' => 0,
            'unit_cost' => $unitCost,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $profit += ((float) $line->unit_price_primary - $unitCost) * $take;
        $remaining -= $take;
        $fifoRows++;
    }

    if ($remaining > 0.0001) {
        $historicalRebh = $legacyRebh[(int) $line->id] ?? null;
        if ($historicalRebh === null) {
            $unitCost = round((float) ($buyPrices[$line->item_id] ?? 0), 3);
        } else {
            $shortProfit = $historicalRebh - $profit;
            $unitCost = round((float) $line->unit_price_primary - ($shortProfit / $remaining), 3);
        }
        $lineTotal = round($remaining * $unitCost, 3);
        $purchaseLineId = $db->table('purchase_invoice_lines')->insertGetId([
            'purchase_invoice_id' => $openingInvoiceId,
            'item_id' => $line->item_id,
            'barcode' => (string) $line->item_id,
            'qty_primary' => $remaining,
            'qty_secondary' => 0,
            'unit_cost_primary' => $unitCost,
            'line_cost_total' => $lineTotal,
            'remaining_qty_primary' => 0,
            'remaining_qty_secondary' => 0,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $db->table('fifo_allocations')->insert([
            'purchase_invoice_id' => $openingInvoiceId,
            'purchase_invoice_line_id' => $purchaseLineId,
            'sales_invoice_id' => $line->sales_invoice_id,
            'sales_invoice_line_id' => $line->id,
            'item_id' => $line->item_id,
            'qty_primary' => $remaining,
            'qty_secondary' => 0,
            'unit_cost' => $unitCost,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $profit += ((float) $line->unit_price_primary - $unitCost) * $remaining;
        $openedValue += $lineTotal;
        $openedLines++;
        $fifoRows++;
    }

    $db->table('sales_invoice_lines')
        ->where('id', $line->id)
        ->update(['profit' => $profit, 'updated_at' => now()]);

    if ($processed % 2000 === 0) {
        echo "  … {$processed}/{$total}".PHP_EOL;
    }
}

if ($openedLines === 0) {
    $db->table('purchase_invoices')->where('id', $openingInvoiceId)->delete();
} else {
    $db->table('purchase_invoices')->where('id', $openingInvoiceId)->update([
        'lines_subtotal' => round($openedValue, 3),
        'amount_paid' => round($openedValue, 3),
        'updated_at' => now(),
    ]);
}

echo "Done.".PHP_EOL;
echo "  sales lines processed : {$processed}".PHP_EOL;
echo "  fifo_allocations      : {$fifoRows}".PHP_EOL;
echo "  opening purchase lines: {$openedLines}".PHP_EOL;
echo "  opening purchase value: ".round($openedValue, 3).PHP_EOL;
