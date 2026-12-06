<?php

namespace App\Filament\Ins\Pages;

use App\Filament\Ins\Support\InstallmentListPrintActions;
use App\Models\InstallmentBank;
use App\Models\InstallmentContract;
use App\Models\PayrollBank;
use App\Services\Excel\InstallmentExcelService;
use App\Services\Installments\InstallmentStopReportService;
use App\Services\Installments\InstallmentStopService;
use App\Services\Pdf\InstallmentStopPdfService;
use App\Support\PdfDownload;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\Summarizers\Summarizer;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Url;

class RecordInstallmentStop extends Page implements HasActions, HasForms, HasTable
{
    use InteractsWithActions;
    use InteractsWithForms;
    use InteractsWithTable;

    protected static ?string $navigationLabel = 'إيقاف الخصم';

    protected static ?string $title = 'إيقاف الخصم';

    protected static ?string $slug = 'record-installment-stop';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedNoSymbol;

    protected static string|\UnitEnum|null $navigationGroup = 'خصومات ومدفوعات';

    protected static ?int $navigationSort = 5;

    protected string $view = 'filament.ins.pages.record-installment-stop';

    protected ?string $heading = '';

    #[Url(as: 'tab')]
    public string $activeTab = 'register';

    public ?int $payrollBankId = null;

    public ?int $installmentBankId = null;

    public ?float $maxBalance = null;

    public ?string $dateFrom = null;

    public ?string $dateTo = null;

    public static function getNavigationBadge(): ?string
    {
        return (string) app(InstallmentStopService::class)->eligibleCount();
    }

    public static function canAccess(): bool
    {
        $user = Auth::user();

        return \App\Support\Authz::can('ايقاف الخصم', 'تقرير ايقاف الخصم', 'ادخال عقود', 'تعديل عقود');
    }

    public static function reportTabUrl(): string
    {
        return static::getUrl(['tab' => 'report']);
    }

    public function mount(): void
    {
        if (! in_array($this->activeTab, ['register', 'report'], true)) {
            $this->activeTab = 'register';
        }

        $this->dateFrom = Carbon::now()->startOfYear()->toDateString();
        $this->dateTo = now()->toDateString();

        $this->reportForm->fill([
            'payrollBankId' => $this->payrollBankId,
            'installmentBankId' => $this->installmentBankId,
            'maxBalance' => $this->maxBalance,
            'dateFrom' => $this->dateFrom,
            'dateTo' => $this->dateTo,
        ]);
    }

    public function updatedActiveTab(): void
    {
        $this->resetTable();
    }

    public function setActiveTab(string $tab): void
    {
        if (! in_array($tab, ['register', 'report'], true)) {
            return;
        }

        $this->activeTab = $tab;
        $this->updatedActiveTab();
    }

    protected function getForms(): array
    {
        return [
            'reportForm',
        ];
    }

    public function reportForm(Schema $schema): Schema
    {
        return $schema
            ->components([
                Group::make([
                    Select::make('payrollBankId')
                        ->columnSpan(2)
                        ->inlineLabel()
                        ->label('المصرف التجميعي')
                        ->placeholder('الكل')
                        ->options(fn (): array => PayrollBank::query()->orderBy('name')->pluck('name', 'id')->all())
                        ->searchable()
                        ->live()
                        ->afterStateUpdated(function ($state, Set $set): void {
                            $this->payrollBankId = $state ? (int) $state : null;
                            $this->installmentBankId = null;
                            $set('installmentBankId', null);
                            $this->resetTable();
                        }),
                    Select::make('installmentBankId')
                        ->columnSpan(2)
                        ->inlineLabel()
                        ->label('فرع المصرف')
                        ->placeholder('الكل')
                        ->options(function (Get $get): array {
                            $payrollId = $get('payrollBankId');

                            return InstallmentBank::query()
                                ->when(
                                    filled($payrollId),
                                    fn ($query) => $query->where('payroll_bank_id', (int) $payrollId),
                                )
                                ->orderBy('name')
                                ->pluck('name', 'id')
                                ->all();
                        })
                        ->searchable()
                        ->live()
                        ->afterStateUpdated(function ($state): void {
                            $this->installmentBankId = $state ? (int) $state : null;
                            $this->resetTable();
                        }),
                    TextInput::make('maxBalance')
                        ->inlineLabel()
                        ->label('المتبقي حتى')
                        ->numeric()
                        ->minValue(0)
                        ->maxValue(50)
                        ->placeholder('0')
                        ->suffix('د.ل')
                        ->helperText('لا يزيد عن 50 دينار')
                        ->visible(fn (): bool => $this->activeTab === 'register')
                        ->live(onBlur: true)
                        ->afterStateUpdated(function ($state, Set $set): void {
                            if ($state === null || $state === '') {
                                $this->maxBalance = null;
                                $this->resetTable();

                                return;
                            }

                            $value = min(50, max(0, (float) $state));

                            if ((float) $state !== $value) {
                                $set('maxBalance', $value);
                            }

                            $this->maxBalance = $value;
                            $this->resetTable();
                        }),
                    DatePicker::make('dateFrom')
                        ->inlineLabel()
                        ->label('من')
                        ->live()
                        ->visible(fn (): bool => $this->activeTab === 'report')
                        ->afterStateUpdated(function ($state): void {
                            $this->dateFrom = $state;
                            $this->resetTable();
                        }),
                    DatePicker::make('dateTo')
                        ->inlineLabel()
                        ->label('إلي')
                        ->live()
                        ->visible(fn (): bool => $this->activeTab === 'report')
                        ->afterStateUpdated(function ($state): void {
                            $this->dateTo = $state;
                            $this->resetTable();
                        }),
                ])->columns(6),
            ]);
    }

    public function table(Table $table): Table
    {
        if ($this->activeTab === 'report') {
            return $this->configureReportTable($table);
        }

        return $this->configureRegisterTable($table);
    }

    protected function configureRegisterTable(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => app(InstallmentStopService::class)->eligibleContractsQuery(
                $this->payrollBankId,
                $this->installmentBankId,
                $this->maxBalance,
            ))
            ->description('حدّد العقود المراد إيقافها عبر مربعات الاختيار على يمين الجدول، ثم اختر «إيقاف» من شريط الأدوات.')
            ->emptyStateHeading('لا توجد عقود منتهية لإيقافها')
            ->columns([
                TextColumn::make('id')
                    ->label('رقم العقد')
                    ->sortable(),
                TextColumn::make('customer.name')
                    ->label('الاسم')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('bank_account_number')
                    ->label('رقم الحساب')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('bank_name')
                    ->label('المصرف')
                    ->getStateUsing(fn (InstallmentContract $record): string => $record->payrollBank?->name
                        ?? $record->installmentBank?->name
                        ?? '—'),
                TextColumn::make('balance')
                    ->label('الرصيد')
                    ->numeric(3),
            ])
            ->toolbarActions([
                BulkAction::make('stop')
                    ->label('إيقاف')
                    ->color('danger')
                    ->deselectRecordsAfterCompletion()
                    ->schema([
                        DatePicker::make('stop_date')
                            ->label('تاريخ الإيقاف')
                            ->default(now()->toDateString())
                            ->required(),
                    ])
                    ->action(function (Collection $records, array $data): void {
                        $count = app(InstallmentStopService::class)->stopMany(
                            $records,
                            Carbon::parse($data['stop_date'] ?? now()->toDateString()),
                            $this->maxBalance ?? 0,
                        );

                        Notification::make()
                            ->title("تم إيقاف {$count} عقد")
                            ->success()
                            ->send();

                        $this->resetTable();
                    }),
            ])
            ->striped();
    }

    protected function configureReportTable(Table $table): Table
    {
        return $table
            ->query(function (): Builder {
                [$filterBy, $installmentBankId, $payrollBankId] = $this->reportBankFilter();

                return app(InstallmentStopReportService::class)->stoppedContractsQuery(
                    $filterBy,
                    $installmentBankId,
                    $payrollBankId,
                    $this->dateFrom,
                    $this->dateTo,
                );
            })
            ->columns([
                TextColumn::make('id')
                    ->label('رقم العقد'),
                TextColumn::make('bank_account_number')
                    ->label('رقم الحساب')
                    ->summarize(
                        Summarizer::make()
                            ->label('العدد')
                            ->using(fn (): int => $this->currentBankSummary()['count']),
                    ),
                TextColumn::make('customer.name')
                    ->label('الاسم'),
                TextColumn::make('contract_total')
                    ->label('اجمالي العقد')
                    ->numeric(3)
                    ->summarize(
                        Summarizer::make()
                            ->using(fn (): string => number_format($this->currentBankSummary()['contract_total'], 3, '.', ',')),
                    ),
                TextColumn::make('installment_amount')
                    ->label('القسط')
                    ->numeric(3),
                TextColumn::make('total_paid')
                    ->label('المسدد')
                    ->numeric(3),
                TextColumn::make('balance')
                    ->label('الرصيد')
                    ->numeric(3),
                TextColumn::make('stop.stop_date')
                    ->label('تاريخ الإيقاف')
                    ->date('Y-m-d')
                    ->color('info'),
            ])
            ->recordActions([
                Action::make('printIndividual')
                    ->hiddenLabel()
                    ->icon(Heroicon::OutlinedPrinter)
                    ->iconButton()
                    ->color('info')
                    ->action(fn (InstallmentContract $record) => $this->downloadIndividualStopPdf($record)),
            ])
            ->paginated([10, 25, 50, 100]);
    }

    public function printAction(): Action
    {
        return InstallmentListPrintActions::compactPrint('print', fn () => $this->downloadCollectiveStopPdf());
    }

    public function exportExcelAction(): Action
    {
        return InstallmentListPrintActions::compactExcel('exportExcel', fn () => $this->downloadExcelExport());
    }

    protected function afterActionCalled(Action $action): void
    {
        if ($action->getName() !== 'printIndividual') {
            return;
        }

        $this->defaultTableAction = null;
        $this->defaultTableActionRecord = null;
        $this->defaultTableActionArguments = null;
        $this->flushCachedTableRecords();
    }

    /**
     * @return array{count: int, contract_total: float}
     */
    protected function currentBankSummary(): array
    {
        [$filterBy, $installmentBankId, $payrollBankId] = $this->reportBankFilter();

        return app(InstallmentStopReportService::class)->bankSummary(
            $filterBy,
            $installmentBankId,
            $payrollBankId,
            $this->dateFrom,
            $this->dateTo,
        );
    }

    /**
     * @return array{0: int, 1: ?int, 2: ?int}
     */
    protected function reportBankFilter(): array
    {
        if ($this->installmentBankId) {
            return [1, $this->installmentBankId, null];
        }

        return [2, null, $this->payrollBankId];
    }

    protected function downloadCollectiveStopPdf(): mixed
    {
        $service = app(InstallmentStopReportService::class);
        [$filterBy, $installmentBankId, $payrollBankId] = $this->reportBankFilter();
        $payrollBank = $service->resolvePayrollBank(
            $filterBy,
            $installmentBankId,
            $payrollBankId,
        );

        if (! $payrollBank) {
            Notification::make()
                ->title('اختر المصرف أولاً')
                ->warning()
                ->send();

            return null;
        }

        $rows = $service->stoppedContractsQuery(
            $filterBy,
            $installmentBankId,
            $payrollBankId,
            $this->dateFrom,
            $this->dateTo,
        )->get();

        if ($rows->isEmpty()) {
            Notification::make()
                ->title('لا توجد بيانات للطباعة')
                ->warning()
                ->send();

            return null;
        }

        return PdfDownload::streamed(
            app(InstallmentStopPdfService::class)->collectiveReport($rows, $payrollBank),
        );
    }

    protected function downloadExcelExport(): mixed
    {
        $service = app(InstallmentStopReportService::class);
        [$filterBy, $installmentBankId, $payrollBankId] = $this->reportBankFilter();
        $payrollBank = $service->resolvePayrollBank(
            $filterBy,
            $installmentBankId,
            $payrollBankId,
        );

        if (! $payrollBank) {
            Notification::make()
                ->title('اختر المصرف أولاً')
                ->warning()
                ->send();

            return null;
        }

        $rows = $service->stoppedContractsQuery(
            $filterBy,
            $installmentBankId,
            $payrollBankId,
            $this->dateFrom,
            $this->dateTo,
        )->get();

        if ($rows->isEmpty()) {
            Notification::make()
                ->title('لا توجد بيانات للتصدير')
                ->warning()
                ->send();

            return null;
        }

        return app(InstallmentExcelService::class)->installmentStopReport(
            $rows,
            $service->filterLines($payrollBank, $this->dateFrom, $this->dateTo),
        );
    }

    protected function downloadIndividualStopPdf(InstallmentContract $record): mixed
    {
        $record->loadMissing(['customer', 'stop', 'installmentBank.payrollBank']);

        $payrollBank = app(InstallmentStopReportService::class)->payrollBankForContract($record);

        if (! $payrollBank) {
            Notification::make()
                ->title('لا يمكن تحديد المصرف التجميعي لهذا العقد')
                ->warning()
                ->send();

            return null;
        }

        return PdfDownload::streamed(
            app(InstallmentStopPdfService::class)->individualReport($record, $payrollBank),
        );
    }
}
