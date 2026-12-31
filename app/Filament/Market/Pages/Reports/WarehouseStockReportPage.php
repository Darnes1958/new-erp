<?php

namespace App\Filament\Market\Pages\Reports;

use App\Filament\Ins\Support\InstallmentListPrintActions;
use App\Filament\Market\Pages\Reports\Concerns\InteractsWithMarketReportExports;
use App\Filament\Market\Support\MarketNavigationGroup;
use App\Models\ItemType;
use App\Models\Warehouse;
use App\Services\Excel\MarketExcelService;
use App\Services\Market\WarehouseStockReportService;
use App\Services\Pdf\WarehouseStockPdfService;
use App\Support\CompanySettings;
use App\Support\PdfDownload;
use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Select;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class WarehouseStockReportPage extends Page implements HasActions, HasForms, HasTable
{
    use InteractsWithActions;
    use InteractsWithForms;
    use InteractsWithMarketReportExports;
    use InteractsWithTable;

    protected static ?string $navigationLabel = 'تقرير عن المخزون';

    protected static ?string $title = 'تقرير عن المخزون';

    protected static ?string $slug = 'warehouse-stock-report';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    protected static string|\UnitEnum|null $navigationGroup = MarketNavigationGroup::WarehousesItems;

    protected static ?int $navigationSort = 4;

    protected string $view = 'filament.market.pages.reports.customer-report';

    protected ?string $heading = '';

    public ?int $warehouseId = null;

    public ?int $itemTypeId = null;

    public bool $includeZero = false;

    public static function shouldRegisterNavigation(): bool
    {
        $user = Auth::user();

        return \App\Support\Authz::can('تقارير مخزون', 'المخزون');
    }

    public static function canAccess(): bool
    {
        return static::shouldRegisterNavigation();
    }

    public function mount(): void
    {
        $this->filtersForm->fill([
            'warehouseId' => $this->warehouseId,
            'itemTypeId' => $this->itemTypeId,
            'includeZero' => $this->includeZero,
        ]);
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
                        Select::make('itemTypeId')
                            ->columnSpan(2)
                            ->label('التصنيف')
                            ->options(fn (): array => ItemType::query()
                                ->orderBy('name')
                                ->pluck('name', 'id')
                                ->all())
                            ->searchable()
                            ->preload()
                            ->placeholder('كل التصنيفات')
                            ->live()
                            ->afterStateUpdated(function (?int $state): void {
                                $this->itemTypeId = $state;
                                $this->resetTable();
                            }),
                        Select::make('warehouseId')
                            ->columnSpan(2)
                            ->label('حسب المكان')
                            ->options(fn (): array => Warehouse::query()
                                ->where('is_active', true)
                                ->orderBy('name')
                                ->pluck('name', 'id')
                                ->all())
                            ->searchable()
                            ->preload()
                            ->placeholder('كل الأماكن')
                            ->live()
                            ->afterStateUpdated(function (?int $state): void {
                                $this->warehouseId = $state;
                                $this->resetTable();
                            }),
                        Checkbox::make('includeZero')
                            ->columnSpan(2)
                            ->label('إظهار الأصفار')
                            ->live()
                            ->afterStateUpdated(function (?bool $state): void {
                                $this->includeZero = (bool) $state;
                                $this->resetTable();
                            }),
                        Actions::make([
                            Action::make('printItems')
                                ->label('طباعة كشف بالأصناف')
                                ->icon('heroicon-o-printer')
                                ->button()
                                ->color('gray')
                                ->action(fn () => $this->downloadItemsPdf()),
                            Action::make('printWithCosts')
                                ->label('طباعة التقرير بالكامل')
                                ->icon('heroicon-o-printer')
                                ->button()
                                ->color('info')
                                ->visible($this->canViewBuyPrices())
                                ->action(fn () => $this->downloadPdf(showCosts: true)),
                            Action::make('printWithoutCosts')
                                ->label('طباعة بدون سعر الشراء')
                                ->icon('heroicon-o-printer')
                                ->button()
                                ->color('gray')
                                ->action(fn () => $this->downloadPdf(showCosts: false)),
                            InstallmentListPrintActions::compactExcel('exportExcel', fn () => $this->downloadExcel()),
                        ])->columnSpanFull(),
                    ])
                    ->columns(8),
            ]);
    }

    public function getTableRecordKey(Model|array $record): string
    {
        return (string) $record->row_key;
    }

    public function table(Table $table): Table
    {
        $multiWarehouse = CompanySettings::multiWarehouse();
        $canViewBuyPrices = $this->canViewBuyPrices();

        return $table
            ->query(fn (): Builder => $this->buildReportQuery())
            ->columns([
                TextColumn::make('item_type_name')
                    ->label('التصنيف')
                    ->placeholder('—')
                    ->sortable(query: fn (Builder $query, string $direction): Builder => $query->orderBy('stock_item_types.name', $direction))
                    ->searchable(query: function (Builder $query, string $search): void {
                        $query->where('stock_item_types.name', 'like', "%{$search}%");
                    }),
                TextColumn::make('warehouse_name')
                    ->label('المكان')
                    ->sortable()
                    ->searchable()
                    ->visible($multiWarehouse),
                TextColumn::make('item_id')
                    ->label('رقم الصنف')
                    ->sortable()
                    ->searchable(),
                TextColumn::make('item_barcode')
                    ->label('الباركود')
                    ->placeholder('—')
                    ->sortable()
                    ->searchable(query: function (Builder $query, string $search): void {
                        $query->where('warehouse_stock_report_entries.item_barcode', 'like', "%{$search}%");
                    }),
                TextColumn::make('item_name')
                    ->label('اسم الصنف')
                    ->sortable()
                    ->searchable(),
                TextColumn::make('total_qty_primary')
                    ->label('الرصيد الكلي')
                    ->numeric(3)
                    ->sortable(),
                TextColumn::make('total_cost_all')
                    ->label('التكلفة الكلية')
                    ->numeric(3)
                    ->sortable()
                    ->visible($canViewBuyPrices),
                TextColumn::make('warehouse_qty_primary')
                    ->label('رصيد المكان')
                    ->numeric(3)
                    ->sortable()
                    ->visible($multiWarehouse),
                TextColumn::make('avg_unit_cost')
                    ->label('متوسط السعر')
                    ->numeric(3)
                    ->sortable()
                    ->visible($canViewBuyPrices),
                TextColumn::make('catalog_buy_price')
                    ->label('سعر الشراء')
                    ->numeric(3)
                    ->visible($canViewBuyPrices),
                TextColumn::make('warehouse_cost_total')
                    ->label('تكلفة المكان')
                    ->numeric(3)
                    ->visible($canViewBuyPrices)
                    ->summarize(
                        Sum::make()
                            ->label('الإجمالي')
                            ->numeric(3),
                    ),
                TextColumn::make('sell_price_primary')
                    ->label('سعر البيع')
                    ->numeric(3)
                    ->sortable(),
            ])
            ->defaultSort(fn ($query) => app(WarehouseStockReportService::class)->applyDefaultOrdering($query))
            ->emptyStateHeading('لا توجد بيانات')
            ->paginated([10, 25, 50, 100])
            ->striped();
    }

    protected function buildReportQuery(): Builder
    {
        return app(WarehouseStockReportService::class)->reportQuery(
            $this->warehouseId,
            $this->includeZero,
            $this->itemTypeId,
        );
    }

    protected function buildExportQuery(): Builder
    {
        return app(WarehouseStockReportService::class)->applyDefaultOrdering(
            $this->buildReportQuery(),
        );
    }

    protected function validateReportFilters(): bool
    {
        return true;
    }

    protected function downloadExcel(): mixed
    {
        $rows = $this->exportRows();

        if ($rows === null) {
            return null;
        }

        $service = app(WarehouseStockReportService::class);
        $summary = $service->summary($this->warehouseId, $this->includeZero, $this->itemTypeId);
        $warehouseName = $this->warehouseId
            ? Warehouse::query()->find($this->warehouseId)?->name
            : null;
        $itemTypeName = $this->itemTypeId
            ? ItemType::query()->find($this->itemTypeId)?->name
            : null;
        $title = 'تقرير عن المخزون — '.now()->toDateString();
        if ($warehouseName) {
            $title .= ' — '.$warehouseName;
        }
        if ($itemTypeName) {
            $title .= ' — '.$itemTypeName;
        }

        return app(MarketExcelService::class)->warehouseStock(
            rows: $rows,
            reportTitle: $title,
            summary: $summary,
            warehouseName: $warehouseName,
            showCosts: $this->canViewBuyPrices(),
            multiWarehouse: CompanySettings::multiWarehouse(),
        );
    }

    protected function downloadItemsPdf(): mixed
    {
        $rows = $this->exportRows();

        if ($rows === null) {
            return null;
        }

        $rows = $rows->unique('item_id')->sortBy('item_id')->values();
        $warehouseName = $this->warehouseId
            ? Warehouse::query()->find($this->warehouseId)?->name
            : null;
        $itemTypeName = $this->itemTypeId
            ? ItemType::query()->find($this->itemTypeId)?->name
            : null;

        return PdfDownload::streamed(
            app(WarehouseStockPdfService::class)->itemsList(
                rows: $rows,
                warehouseName: $warehouseName,
                itemTypeName: $itemTypeName,
                includeZero: $this->includeZero,
                placeSelected: filled($this->warehouseId),
            ),
        );
    }

    protected function downloadPdf(bool $showCosts = true): mixed
    {
        if ($showCosts && ! $this->canViewBuyPrices()) {
            $showCosts = false;
        }

        $rows = $this->exportRows();

        if ($rows === null) {
            return null;
        }

        $service = app(WarehouseStockReportService::class);
        $summary = $service->summary($this->warehouseId, $this->includeZero, $this->itemTypeId);
        $warehouseName = $this->warehouseId
            ? Warehouse::query()->find($this->warehouseId)?->name
            : null;
        $itemTypeName = $this->itemTypeId
            ? ItemType::query()->find($this->itemTypeId)?->name
            : null;

        return PdfDownload::streamed(
            app(WarehouseStockPdfService::class)->report(
                rows: $rows,
                summary: $summary,
                warehouseName: $warehouseName,
                itemTypeName: $itemTypeName,
                showCosts: $showCosts,
                multiWarehouse: CompanySettings::multiWarehouse(),
            ),
        );
    }

    protected function canViewBuyPrices(): bool
    {
        return \App\Support\Authz::canViewBuyPrice();
    }
}
