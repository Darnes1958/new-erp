<?php

namespace App\Filament\Ins\Pages;

use App\Filament\Ins\Support\AggregateBankTransferAction;
use App\Filament\Ins\Support\BankResourceAccess;
use App\Models\AggregateBankLedgerEntry;
use App\Models\PayrollBank;
use App\Services\Installments\AggregateBankLedgerService;
use App\Support\CompanySettings;
use App\Support\ErpNumber;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Pages\Page;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class AggregateBankLedgerPage extends Page implements HasActions, HasForms, HasTable
{
    use InteractsWithActions;
    use InteractsWithForms;
    use InteractsWithTable;

    protected static ?string $navigationLabel = 'دفتر الحساب التجميعي';

    protected static ?string $title = 'دفتر الحساب التجميعي';

    protected static ?string $slug = 'aggregate-bank-ledger';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedBookOpen;

    protected static string|\UnitEnum|null $navigationGroup = 'مصارف';

    protected static ?int $navigationSort = 6;

    protected string $view = 'filament.market.pages.reports.customer-report';

    protected ?string $heading = 'دفتر الحساب التجميعي';

    public ?int $payrollBankId = null;

    public ?string $dateFrom = null;

    public ?string $dateTo = null;

    public static function canAccess(): bool
    {
        return BankResourceAccess::canManage() && CompanySettings::aggregateBankLedger();
    }

    public static function shouldRegisterNavigation(): bool
    {
        return static::canAccess();
    }

    public function mount(): void
    {
        $this->dateFrom ??= now()->startOfMonth()->toDateString();
        $this->dateTo ??= now()->toDateString();
    }

    protected function getForms(): array
    {
        return ['filtersForm'];
    }

    protected function getHeaderActions(): array
    {
        return [
            AggregateBankTransferAction::make(),
        ];
    }

    public function filtersForm(Schema $schema): Schema
    {
        $service = app(AggregateBankLedgerService::class);

        return $schema->components([
            Section::make()->schema([
                Grid::make()->schema([
                    Select::make('payrollBankId')
                        ->columnSpan(3)
                        ->label('الحساب التجميعي')
                        ->options(fn (): array => PayrollBank::query()
                            ->whereNotNull('bank_ledger_from')
                            ->orderBy('name')
                            ->pluck('name', 'id')
                            ->all())
                        ->searchable()
                        ->preload()
                        ->live(),
                    DatePicker::make('dateFrom')
                        ->columnSpan(2)
                        ->label('من تاريخ')
                        ->live(),
                    DatePicker::make('dateTo')
                        ->columnSpan(2)
                        ->label('إلى تاريخ')
                        ->live(),
                ])->columns(8),
                Placeholder::make('balance')
                    ->label('الرصيد حتى نهاية الفترة')
                    ->content(fn (): string => number_format(
                        $service->balance($this->payrollBankId, $this->dateTo),
                        3,
                        '.',
                        ',',
                    )),
            ]),
        ]);
    }

    public function updatedPayrollBankId(): void
    {
        $this->resetTable();
    }

    public function updatedDateFrom(): void
    {
        $this->resetTable();
    }

    public function updatedDateTo(): void
    {
        $this->resetTable();
    }

    public function table(Table $table): Table
    {
        $service = app(AggregateBankLedgerService::class);

        return $table
            ->defaultNumberLocale(ErpNumber::locale())
            ->query(fn () => $service->movementQuery($this->payrollBankId, $this->dateFrom, $this->dateTo))
            ->columns([
                TextColumn::make('rep_date')
                    ->label('التاريخ')
                    ->date('Y-m-d'),
                TextColumn::make('kind_label')
                    ->label('البيان'),
                TextColumn::make('document_no')
                    ->label('المستند')
                    ->placeholder('—'),
                TextColumn::make('mden')
                    ->label('وارد')
                    ->numeric(3),
                TextColumn::make('daen')
                    ->label('صادر')
                    ->numeric(3),
                TextColumn::make('running_balance')
                    ->label('الرصيد')
                    ->numeric(3),
                TextColumn::make('notes')
                    ->label('ملاحظات')
                    ->placeholder('—')
                    ->limit(40),
            ])
            ->paginated([25, 50, 100])
            ->defaultPaginationPageOption(50)
            ->emptyStateHeading('لا توجد حركات في هذه الفترة');
    }

    public function getTableRecordKey(Model|array $record): string
    {
        if ($record instanceof AggregateBankLedgerEntry) {
            return (string) $record->getKey();
        }

        return (string) ($record['row_key'] ?? '');
    }
}
