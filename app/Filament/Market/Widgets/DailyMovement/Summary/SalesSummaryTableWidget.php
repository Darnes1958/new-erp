<?php

namespace App\Filament\Market\Widgets\DailyMovement\Summary;

use App\Filament\Market\Pages\Reports\DailyMovementReportPage;
use App\Filament\Market\Widgets\DailyMovement\BaseDailyMovementTableWidget;
use App\Filament\Market\Widgets\DailyMovement\Concerns\FiltersDailyMovementSales;
use App\Models\OurCompany;
use App\Models\Warehouse;
use App\Support\PdfDownload;
use App\Support\SalesPaymentFilter;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Spatie\LaravelPdf\Facades\Pdf;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SalesSummaryTableWidget extends BaseDailyMovementTableWidget
{
    use FiltersDailyMovementSales;

    public function table(Table $table): Table
    {
        $service = $this->dailyMovementService();

        return $this->configureTable($table, 'warehouse_name', 'asc')
            ->query(fn () => SalesPaymentFilter::apply(
                $service->salesByWarehouseSummary($this->dateFrom, $this->dateTo, $this->warehouseId),
                $this->salesPaymentFilter,
            ))
            ->heading($this->sectionHeading('المبيعات'))
            ->columns([
                TextColumn::make('warehouse_name')
                    ->label('نقطة البيع')
                    ->color('info'),
                TextColumn::make('total_amount')
                    ->label('الإجمالي')
                    ->numeric(3),
                TextColumn::make('paid_amount')
                    ->label('المدفوع')
                    ->numeric(3),
                TextColumn::make('balance_amount')
                    ->label('الباقي')
                    ->numeric(3),
            ]);
    }

    public function printSalesSummaryPdf(): StreamedResponse
    {
        abort_unless(DailyMovementReportPage::canAccess(), 403);

        $rows = $this->getTableQueryForExport()->get();
        $totals = $this->getSalesPaymentTotals();
        $totals['total'] = (float) $rows->sum('total_amount');
        $totals['paid'] = (float) $rows->sum('paid_amount');
        $totals['balance'] = (float) $rows->sum('balance_amount');

        $warehouseName = filled($this->warehouseId)
            ? (Warehouse::query()->whereKey($this->warehouseId)->value('name') ?? '—')
            : 'الكل';

        return PdfDownload::streamed(
            Pdf::view('pdf.market.daily-movement-sales-summary', [
                'company' => OurCompany::forCurrentUser(),
                'dateFrom' => $this->dateFrom,
                'dateTo' => $this->dateTo,
                'warehouseName' => $warehouseName,
                'filterLabel' => SalesPaymentFilter::OPTIONS[$this->salesPaymentFilter] ?? SalesPaymentFilter::OPTIONS['all'],
                'rows' => $rows,
                'totals' => $totals,
            ])->name('sales-summary.pdf'),
        );
    }
}
