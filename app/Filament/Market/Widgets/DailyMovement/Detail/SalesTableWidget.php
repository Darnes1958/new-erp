<?php

namespace App\Filament\Market\Widgets\DailyMovement\Detail;

use App\Filament\Market\Pages\Reports\DailyMovementReportPage;
use App\Filament\Market\Widgets\DailyMovement\BaseDailyMovementTableWidget;
use App\Filament\Market\Widgets\DailyMovement\Concerns\FiltersDailyMovementSales;
use App\Models\Customer;
use App\Models\OurCompany;
use App\Models\SalesInvoice;
use App\Models\Warehouse;
use App\Support\PdfDownload;
use App\Support\SalesPaymentFilter;
use Filament\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Spatie\LaravelPdf\Facades\Pdf;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SalesTableWidget extends BaseDailyMovementTableWidget
{
    use FiltersDailyMovementSales;

    public function table(Table $table): Table
    {
        return $this->configureTable($table, 'invoice_date')
            ->query(fn () => $this->filteredSalesQuery())
            ->heading($this->sectionHeading('فواتير المبيعات', 'text-danger-600'))
            ->columns([
                TextColumn::make('invoice_number')
                    ->label('رقم الفاتورة'),
                TextColumn::make('invoice_date')
                    ->label('التاريخ')
                    ->date('Y-m-d'),
                TextColumn::make('customer.name')
                    ->label('الزبون'),
                TextColumn::make('grand_total')
                    ->label('الإجمالي')
                    ->numeric(3),
                TextColumn::make('amount_paid')
                    ->label('المدفوع')
                    ->numeric(3),
                TextColumn::make('balance')
                    ->label('المتبقي')
                    ->numeric(3),
                TextColumn::make('notes')
                    ->label('ملاحظات')
                    ->limit(40),
            ])
            ->recordActions([
                Action::make('print')
                    ->icon('heroicon-o-printer')
                    ->iconButton()
                    ->url(fn (SalesInvoice $record): string => route('pdf.sales-invoice', ['salesInvoice' => $record->id]))
                    ->openUrlInNewTab(),
            ]);
    }

    public function printSalesDetailPdf(): StreamedResponse
    {
        abort_unless(DailyMovementReportPage::canAccess(), 403);

        $query = $this->getTableQueryForExport();
        $query->setEagerLoads([]);
        $rows = $query->get();

        // Load customers in batches to stay within SQL Server's parameter limit.
        $customers = collect();
        foreach ($rows->pluck('customer_id')->filter()->unique()->chunk(1000) as $ids) {
            $customers = $customers->union(
                Customer::query()->whereIn('id', $ids->values()->all())->get()->keyBy('id')
            );
        }
        foreach ($rows as $row) {
            $row->setRelation('customer', $customers->get($row->customer_id));
        }

        $totals = [
            'count' => $rows->count(),
            'total' => (float) $rows->sum('grand_total'),
            'paid' => (float) $rows->sum('amount_paid'),
            'balance' => (float) $rows->sum('balance'),
        ];

        $warehouseName = filled($this->warehouseId)
            ? (Warehouse::query()->whereKey($this->warehouseId)->value('name') ?? '—')
            : 'الكل';

        return PdfDownload::streamed(
            Pdf::view('pdf.market.daily-movement-sales-detail', [
                'company' => OurCompany::forCurrentUser(),
                'dateFrom' => $this->dateFrom,
                'dateTo' => $this->dateTo,
                'warehouseName' => $warehouseName,
                'filterLabel' => SalesPaymentFilter::OPTIONS[$this->salesPaymentFilter] ?? SalesPaymentFilter::OPTIONS['all'],
                'rows' => $rows,
                'totals' => $totals,
            ])->name('sales-detail.pdf'),
        );
    }
}
