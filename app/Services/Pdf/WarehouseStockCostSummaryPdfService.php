<?php

namespace App\Services\Pdf;

use App\Models\OurCompany;
use App\Models\Warehouse;
use Illuminate\Support\Collection;
use Spatie\LaravelPdf\Facades\Pdf;
use Spatie\LaravelPdf\PdfBuilder;

class WarehouseStockCostSummaryPdfService
{
    /**
     * @param  Collection<int, Warehouse>  $rows
     * @param  array{buy_total: float, cost_total: float, cash_sell_total: float, installment_sell_total: float}  $summary
     */
    public function report(Collection $rows, array $summary): PdfBuilder
    {
        return Pdf::view('pdf.market.warehouse-stock-cost-summary', [
            'rows' => $rows,
            'summary' => $summary,
            'company' => OurCompany::forCurrentUser(),
            'repDate' => now()->toDateString(),
        ])->name('warehouse-stock-cost-summary.pdf');
    }
}
