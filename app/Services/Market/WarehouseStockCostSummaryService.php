<?php

namespace App\Services\Market;

use App\Models\Warehouse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class WarehouseStockCostSummaryService
{
    public function reportQuery(): Builder
    {
        $connection = Warehouse::query()->getConnection();

        // يطابق دالة INS ret_price_tak: آخر سعر بيع مسجّل للصنف، لا سعر طريقة تقسيط بحد ذاتها.
        $latestSellIds = $connection->table('item_prices')
            ->where('price_kind', 'sell')
            ->groupBy('item_id')
            ->select('item_id')
            ->selectRaw('MAX(id) AS id');

        $latestSell = $connection->table('item_prices as sell_rows')
            ->joinSub($latestSellIds, 'latest_sell', 'latest_sell.id', '=', 'sell_rows.id')
            ->select('sell_rows.item_id', 'sell_rows.price_primary');

        $totals = $connection
            ->table('warehouse_stock_report_entries as e')
            ->leftJoinSub($latestSell, 'tak', 'tak.item_id', '=', 'e.item_id')
            ->groupBy('e.warehouse_id')
            ->select('e.warehouse_id')
            ->selectRaw('SUM(e.catalog_buy_price * e.warehouse_qty_primary) AS buy_total')
            ->selectRaw('SUM(e.warehouse_cost_total) AS cost_total')
            ->selectRaw('SUM(e.sell_price_primary * e.warehouse_qty_primary) AS cash_sell_total')
            ->selectRaw('SUM(COALESCE(tak.price_primary, 0) * e.warehouse_qty_primary) AS installment_sell_total');

        return Warehouse::query()
            ->leftJoinSub($totals, 'place_totals', 'place_totals.warehouse_id', '=', 'warehouses.id')
            ->select([
                'warehouses.id',
                'warehouses.name',
                'warehouses.warehouse_type',
            ])
            ->selectRaw('CAST(COALESCE(place_totals.buy_total, 0) AS decimal(18, 3)) AS buy_total')
            ->selectRaw('CAST(COALESCE(place_totals.cost_total, 0) AS decimal(18, 3)) AS cost_total')
            ->selectRaw('CAST(COALESCE(place_totals.cash_sell_total, 0) AS decimal(18, 3)) AS cash_sell_total')
            ->selectRaw('CAST(COALESCE(place_totals.installment_sell_total, 0) AS decimal(18, 3)) AS installment_sell_total');
    }

    /**
     * @param  Collection<int, Warehouse>  $rows
     * @return array{buy_total: float, cost_total: float, cash_sell_total: float, installment_sell_total: float}
     */
    public function summary(Collection $rows): array
    {
        return [
            'buy_total' => round((float) $rows->sum('buy_total'), 3),
            'cost_total' => round((float) $rows->sum('cost_total'), 3),
            'cash_sell_total' => round((float) $rows->sum('cash_sell_total'), 3),
            'installment_sell_total' => round((float) $rows->sum('installment_sell_total'), 3),
        ];
    }
}
