<?php

namespace App\Filament\Market\Pages\Reports;

use App\Filament\Ins\Support\InstallmentListPrintActions;
use App\Filament\Market\Pages\Reports\Concerns\InteractsWithMarketReportExports;
use App\Filament\Market\Support\MarketNavigationGroup;
use App\Services\Excel\MarketExcelService;
use App\Services\Market\WarehouseStockCostSummaryService;
use App\Services\Pdf\WarehouseStockCostSummaryPdfService;
use App\Support\Authz;
use App\Support\PdfDownload;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\Summarizers\Summarizer;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class WarehouseStockCostSummaryReportPage extends Page implements HasActions, HasForms, HasTable
{
    use InteractsWithActions;
    use InteractsWithForms;
    use InteractsWithMarketReportExports;
    use InteractsWithTable;

    protected static ?string $navigationLabel = 'تكلفة المخزون';

    protected static ?string $title = 'تكلفة المخزون';

    protected static ?string $slug = 'warehouse-stock-cost-summary';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    protected static string|\UnitEnum|null $navigationGroup = MarketNavigationGroup::WarehousesItems;

    protected static ?int $navigationSort = 6;

    protected string $view = 'filament.market.pages.reports.customer-report';

    protected ?string $heading = '';

    public static function shouldRegisterNavigation(): bool
    {
        return Authz::can('تقارير مخزون', 'المخزون') && Authz::canViewBuyPrice();
    }

    public static function canAccess(): bool
    {
        return static::shouldRegisterNavigation();
    }

    public function mount(): void
    {
        $this->filtersForm->fill();
    }

    protected function getForms(): array
    {
        return [
            'filtersForm',
        ];
    }

    public function filtersForm(Schema $schema): Schema
    {
        return $schema
            ->components([
                Grid::make()
                    ->schema([
                        Actions::make([
                            InstallmentListPrintActions::compactPrint('printReport', fn () => $this->downloadPdf()),
                            InstallmentListPrintActions::compactExcel('exportExcel', fn () => $this->downloadExcel()),
                        ])
                            ->columnSpan(2)
                            ->extraAttributes(['class' => 'market-compact-exports']),
                    ])
                    ->columns(8),
            ]);
    }

    public function getTableRecordKey(Model|array $record): string
    {
        return (string) $record->id;
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => $this->buildReportQuery())
            ->columns([
                TextColumn::make('name')
                    ->label('المخزن / الصالة')
                    ->searchable()
                    ->sortable()
                    ->summarize(
                        Summarizer::make()
                            ->label('')
                            ->using(fn (): string => 'الإجمالي'),
                    ),
                TextColumn::make('buy_total')
                    ->label('سعر الشراء')
                    ->numeric(2)
                    ->sortable()
                    ->summarize(Sum::make()->label('')->numeric(2)),
                TextColumn::make('cost_total')
                    ->label('سعر التكلفة')
                    ->numeric(2)
                    ->sortable()
                    ->summarize(Sum::make()->label('')->numeric(2)),
                TextColumn::make('cash_sell_total')
                    ->label('سعر البيع نقداً')
                    ->numeric(2)
                    ->sortable()
                    ->summarize(Sum::make()->label('')->numeric(2)),
                TextColumn::make('installment_sell_total')
                    ->label('سعر البيع تقسيط')
                    ->numeric(2)
                    ->sortable()
                    ->summarize(Sum::make()->label('')->numeric(2)),
            ])
            ->defaultSort(fn (Builder $query): Builder => $query
                ->orderBy('warehouses.warehouse_type')
                ->orderBy('warehouses.id'))
            ->emptyStateHeading('لا توجد مخازن')
            ->paginated(false)
            ->striped();
    }

    protected function buildReportQuery(): Builder
    {
        return app(WarehouseStockCostSummaryService::class)->reportQuery();
    }

    protected function buildExportQuery(): Builder
    {
        return $this->buildReportQuery()
            ->orderBy('warehouses.warehouse_type')
            ->orderBy('warehouses.id');
    }

    protected function validateReportFilters(): bool
    {
        return true;
    }

    protected function downloadExcel(): mixed
    {
        $rows = $this->exportRows('لا توجد مخازن للتصدير');

        if ($rows === null) {
            return null;
        }

        return app(MarketExcelService::class)->warehouseStockCostSummary(
            rows: $rows,
            reportTitle: 'تكلفة المخزون — '.now()->toDateString(),
            summary: app(WarehouseStockCostSummaryService::class)->summary($rows),
        );
    }

    protected function downloadPdf(): mixed
    {
        $rows = $this->exportRows('لا توجد مخازن للطباعة');

        if ($rows === null) {
            return null;
        }

        return PdfDownload::streamed(
            app(WarehouseStockCostSummaryPdfService::class)->report(
                rows: $rows,
                summary: app(WarehouseStockCostSummaryService::class)->summary($rows),
            ),
        );
    }
}
