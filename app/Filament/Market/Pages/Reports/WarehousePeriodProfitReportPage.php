<?php

namespace App\Filament\Market\Pages\Reports;

use App\Filament\Admin\Support\AdminNavigationGroup;
use App\Services\Market\ProfitReportService;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Pages\Page;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\HtmlString;

class WarehousePeriodProfitReportPage extends Page implements HasActions, HasForms, HasTable
{
    use InteractsWithActions;
    use InteractsWithForms;
    use InteractsWithTable;

    protected static bool $isDiscovered = false;

    protected static ?string $navigationLabel = 'أرباح نقاط البيع';

    protected static ?string $title = 'أرباح نقاط البيع';

    protected static ?string $slug = 'warehouse-period-profit-report';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingStorefront;

    protected static string|\UnitEnum|null $navigationGroup = AdminNavigationGroup::Profits;

    protected static ?int $navigationSort = 3;

    protected string $view = 'filament.market.pages.reports.customer-report';

    protected ?string $heading = '';

    public ?string $dateFrom = null;

    public ?string $dateTo = null;

    public static function shouldRegisterNavigation(): bool
    {
        $user = Auth::user();

        return $user?->is_prog || $user?->hasRole('admin');
    }

    public static function canAccess(): bool
    {
        return static::shouldRegisterNavigation();
    }

    public function mount(): void
    {
        $this->dateFrom = now()->startOfYear()->toDateString();
        $this->dateTo = now()->toDateString();
        $this->refreshFiltersForm();
    }

    protected function getForms(): array
    {
        return ['filtersForm'];
    }

    public function filtersForm(Schema $schema): Schema
    {
        return $schema
            ->components([
                Grid::make()
                    ->schema([
                        DatePicker::make('dateFrom')
                            ->columnSpan(2)
                            ->label('من تاريخ')
                            ->live()
                            ->afterStateUpdated(function (?string $state): void {
                                $this->dateFrom = $state;
                                $this->resetTable();
                                $this->refreshFiltersForm();
                            }),
                        DatePicker::make('dateTo')
                            ->columnSpan(2)
                            ->label('إلي تاريخ')
                            ->live()
                            ->afterStateUpdated(function (?string $state): void {
                                $this->dateTo = $state;
                                $this->resetTable();
                                $this->refreshFiltersForm();
                            }),
                        Placeholder::make('adminExpenses')
                            ->columnSpan(2)
                            ->label('مصروفات الإدارة العامة')
                            ->content(fn (): string => number_format(
                                app(ProfitReportService::class)->adminExpensesTotalForPeriod(
                                    $this->dateFrom,
                                    $this->dateTo,
                                ),
                                3,
                                '.',
                                ',',
                            )),
                    ])
                    ->columns(6),
            ]);
    }

    public function updatedDateFrom(): void
    {
        $this->resetTable();
        $this->refreshFiltersForm();
    }

    public function updatedDateTo(): void
    {
        $this->resetTable();
        $this->refreshFiltersForm();
    }

    public function getTableRecordKey(Model|array $record): string
    {
        if (is_array($record)) {
            return (string) ($record['warehouse_id'] ?? uniqid());
        }

        return (string) $record->getKey();
    }

    public function table(Table $table): Table
    {
        return $table
            ->records(fn (): Collection => app(ProfitReportService::class)->warehousePeriodSummary(
                $this->dateFrom,
                $this->dateTo,
            ))
            ->heading(fn (): HtmlString => new HtmlString(
                '<div class="text-primary-400 text-lg">أرباح نقاط البيع من '.$this->dateFrom.' إلي '.$this->dateTo.'</div>',
            ))
            ->columns([
                TextColumn::make('warehouse_name')
                    ->label('نقطة البيع'),
                TextColumn::make('sales_cash')
                    ->label('مبيعات نقدية')
                    ->numeric(0),
                TextColumn::make('rebh_cash')
                    ->label('هامش الربح نقدي')
                    ->numeric(0),
                TextColumn::make('sales_installment')
                    ->label('مبيعات بالتقسيط')
                    ->numeric(0),
                TextColumn::make('rebh_installment')
                    ->label('هامش الربح تقسيط')
                    ->numeric(0),
                TextColumn::make('sales_total')
                    ->label('اجمالي المبيعات')
                    ->numeric(0),
                TextColumn::make('rebh')
                    ->label('اجمالي هامش الربح')
                    ->numeric(0),
                TextColumn::make('masr')
                    ->label('مصروفات')
                    ->numeric(0),
                TextColumn::make('sal')
                    ->label('مرتبات')
                    ->numeric(0),
                TextColumn::make('rent')
                    ->label('إيجارات')
                    ->numeric(0),
                TextColumn::make('ksm')
                    ->label('خصومات')
                    ->numeric(0),
                TextColumn::make('safi')
                    ->label('صافي الأرباح')
                    ->numeric(0),
            ])
            ->contentFooter(view('filament.market.tables.warehouse-period-profit-report-footer'))
            ->emptyStateHeading(fn (): string => filled($this->dateFrom) && filled($this->dateTo)
                ? 'لا توجد بيانات'
                : 'اختر الفترة')
            ->paginated([10, 25, 50, 100])
            ->striped();
    }

    protected function refreshFiltersForm(): void
    {
        $this->filtersForm->fill([
            'dateFrom' => $this->dateFrom,
            'dateTo' => $this->dateTo,
        ]);
    }
}
