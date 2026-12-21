<?php

namespace App\Filament\Ins\Pages\Reports;

use App\Models\InstallmentBank;
use App\Models\InstallmentContractArchive;
use App\Models\PayrollBank;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ArchiveContractsReportPage extends Page implements HasTable
{
    use InteractsWithTable;

    protected static ?string $navigationLabel = 'استعلام عن عقود الأرشيف';

    protected static ?string $title = 'استعلام عن عقود الأرشيف';

    protected static ?string $slug = 'archive-contracts-report';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedArchiveBox;

    protected static string|\UnitEnum|null $navigationGroup = 'تقارير';

    protected static ?int $navigationSort = 3;

    protected string $view = 'filament.ins.pages.reports.archive-contracts-report';

    public static function getNavigationBadge(): ?string
    {
        $count = InstallmentContractArchive::query()->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function shouldRegisterNavigation(): bool
    {
        if (! \App\Support\Authz::can('تقرير عن عقد من الارشيف')) {
            return false;
        }

        return InstallmentContractArchive::query()->exists();
    }

    public static function canAccess(): bool
    {
        return \App\Support\Authz::can('تقرير عن عقد من الارشيف');
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => InstallmentContractArchive::query()
                ->with(['customer', 'installmentBank']))
            ->columns([
                TextColumn::make('id')
                    ->label('رقم العقد')
                    ->sortable()
                    ->searchable(),
                TextColumn::make('created_at')
                    ->label('تاريخ الإنشاء')
                    ->date('Y-m-d')
                    ->sortable(),
                TextColumn::make('customer.name')
                    ->label('الزبون')
                    ->sortable()
                    ->searchable(),
                TextColumn::make('installmentBank.name')
                    ->label('المصرف')
                    ->sortable(),
                TextColumn::make('bank_account_number')
                    ->label('رقم الحساب')
                    ->searchable(),
                TextColumn::make('contract_start')
                    ->label('تاريخ العقد')
                    ->date('Y-m-d')
                    ->sortable(),
                TextColumn::make('contract_total')
                    ->label('قيمة العقد')
                    ->numeric(3)
                    ->sortable(),
                TextColumn::make('installment_amount')
                    ->label('القسط')
                    ->numeric(3)
                    ->sortable(),
                TextColumn::make('total_paid')
                    ->label('المدفوع')
                    ->numeric(3)
                    ->sortable(),
                TextColumn::make('balance')
                    ->label('الباقي')
                    ->numeric(3)
                    ->sortable(),
                TextColumn::make('archived_at')
                    ->label('تاريخ الأرشفة')
                    ->date('Y-m-d')
                    ->sortable(),
            ])
            ->defaultSort(function (Builder $query, string $direction): Builder {
                $direction = $direction === 'asc' ? 'asc' : 'desc';

                return $query
                    ->orderBy('created_at', $direction)
                    ->orderBy('id', $direction);
            }, 'desc')
            ->filters([
                SelectFilter::make('payroll_bank_id')
                    ->label('المصرف التجميعي')
                    ->options(fn (): array => PayrollBank::query()->orderBy('name')->pluck('name', 'id')->all())
                    ->searchable()
                    ->preload()
                    ->modifyFormFieldUsing(fn (Select $field): Select => $field
                        ->live()
                        ->afterStateUpdated(function ($livewire): void {
                            if (is_object($livewire) && isset($livewire->tableFilters['installment_bank_id'])) {
                                $livewire->tableFilters['installment_bank_id']['value'] = null;
                            }
                        })),
                SelectFilter::make('installment_bank_id')
                    ->label('فرع المصرف')
                    ->options(function ($livewire): array {
                        $payrollId = static::tableFilterValue($livewire, 'payroll_bank_id');

                        if (blank($payrollId)) {
                            return [];
                        }

                        return InstallmentBank::query()
                            ->where('payroll_bank_id', (int) $payrollId)
                            ->orderBy('name')
                            ->pluck('name', 'id')
                            ->all();
                    })
                    ->searchable()
                    ->preload()
                    ->placeholder('اختر المصرف التجميعي أولاً')
                    ->modifyFormFieldUsing(function (Select $field, $livewire): Select {
                        $payrollId = static::tableFilterValue($livewire, 'payroll_bank_id');

                        return $field
                            ->disabled(blank($payrollId))
                            ->placeholder(blank($payrollId) ? 'اختر المصرف التجميعي أولاً' : 'الكل');
                    }),
                Filter::make('created_at')
                    ->label('تاريخ الإنشاء')
                    ->schema([
                        DatePicker::make('from')
                            ->label('من'),
                        DatePicker::make('until')
                            ->label('إلى'),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return $query
                            ->when(
                                filled($data['from'] ?? null),
                                fn (Builder $query): Builder => $query->whereDate('created_at', '>=', $data['from']),
                            )
                            ->when(
                                filled($data['until'] ?? null),
                                fn (Builder $query): Builder => $query->whereDate('created_at', '<=', $data['until']),
                            );
                    }),
            ])
            ->recordUrl(fn (InstallmentContractArchive $record): string => ArchiveContractReportPage::getUrl().'?contract='.$record->getKey())
            ->recordActions([
                Action::make('inquire')
                    ->iconButton()
                    ->icon('heroicon-o-eye')
                    ->color('info')
                    ->tooltip('استعلام عن العقد')
                    ->url(fn (InstallmentContractArchive $record): string => ArchiveContractReportPage::getUrl().'?contract='.$record->getKey()),
            ])
            ->defaultPaginationPageOption(25)
            ->paginated([10, 25, 50, 100])
            ->striped()
            ->emptyStateHeading('لا توجد عقود في الأرشيف');
    }

    protected static function tableFilterValue(mixed $livewire, string $name): mixed
    {
        $state = null;

        if (is_object($livewire) && method_exists($livewire, 'getTableFilterState')) {
            $state = $livewire->getTableFilterState($name);
        } elseif (is_object($livewire) && isset($livewire->tableFilters[$name])) {
            $state = $livewire->tableFilters[$name];
        }

        if (is_array($state)) {
            return $state['value'] ?? $state['isActive'] ?? null;
        }

        return $state;
    }
}
