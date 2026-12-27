<?php

namespace App\Filament\Ins\Resources\InstallmentContracts\Tables;

use App\Filament\Ins\Pages\EditInstallmentContract;
use App\Filament\Ins\Resources\InstallmentContracts\InstallmentContractResource;
use App\Filament\Ins\Support\InstallmentContractCancelAfterActions;
use App\Filament\Ins\Support\InstallmentContractDeleteActions;
use App\Filament\Ins\Support\InstallmentContractViewModalAction;
use App\Models\InstallmentBank;
use App\Models\InstallmentContract;
use App\Models\PayrollBank;
use App\Services\Installments\InstallmentStopService;
use App\Services\Pdf\InstallmentContractPdfService;
use App\Support\CompanySettings;
use App\Support\PdfDownload;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Support\Enums\IconSize;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\Indicator as FilterIndicator;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;

class InstallmentContractsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('id')
                    ->label('الرقم')
                    ->sortable()
                    ->searchable(),
                TextColumn::make('contract_start')
                    ->label('تاريخ العقد')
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
                TextColumn::make('contract_total')
                    ->label('قيمة العقد')
                    ->numeric(3)
                    ->sortable(),
                TextColumn::make('installment_amount')
                    ->label('القسط')
                    ->numeric(3),
                TextColumn::make('balance')
                    ->label('الباقي')
                    ->numeric(3)
                    ->sortable(),
                TextColumn::make('installments_remaining')
                    ->label('متبقي')
                    ->sortable(),
            ])
            ->defaultSort('id', 'desc')
            ->striped()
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
                Filter::make('contract_start')
                    ->label('تاريخ العقد')
                    ->schema([
                        DatePicker::make('date_from')
                            ->label('تاريخ العقد من'),
                        DatePicker::make('date_to')
                            ->label('تاريخ العقد إلى'),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        $column = $query->getModel()->qualifyColumn('contract_start');

                        return $query
                            ->when(
                                $data['date_from'] ?? null,
                                fn (Builder $query, $date): Builder => $query->whereDate($column, '>=', Carbon::parse($date)->toDateString()),
                            )
                            ->when(
                                $data['date_to'] ?? null,
                                fn (Builder $query, $date): Builder => $query->whereDate($column, '<=', Carbon::parse($date)->toDateString()),
                            );
                    })
                    ->indicateUsing(function (array $data): array {
                        $indicators = [];

                        if (filled($data['date_from'] ?? null)) {
                            $indicators[] = FilterIndicator::make('تاريخ العقد من '."\u{2066}".Carbon::parse($data['date_from'])->format('Y-m-d')."\u{2069}")
                                ->removeField('date_from');
                        }

                        if (filled($data['date_to'] ?? null)) {
                            $indicators[] = FilterIndicator::make('تاريخ العقد إلى '."\u{2066}".Carbon::parse($data['date_to'])->format('Y-m-d')."\u{2069}")
                                ->removeField('date_to');
                        }

                        return $indicators;
                    }),
                Filter::make('paid_off')
                    ->label('المسددة')
                    ->toggle()
                    ->query(fn (Builder $query): Builder => $query->where('balance', '<=', 0)),
            ])
            ->recordUrl(null)
            ->checkIfRecordIsSelectableUsing(fn (InstallmentContract $record): bool => (float) $record->balance <= 0)
            ->toolbarActions([
                BulkAction::make('stopAndArchive')
                    ->label('إيقاف وأرشفة')
                    ->icon('heroicon-o-archive-box')
                    ->color('danger')
                    ->deselectRecordsAfterCompletion()
                    ->visible(fn ($livewire): bool => static::canStopAndArchive() && static::isPaidOffFilterActive($livewire))
                    ->requiresConfirmation()
                    ->modalIcon('heroicon-o-exclamation-triangle')
                    ->modalIconColor('warning')
                    ->modalHeading('إيقاف الخصم ونقل العقود إلى الأرشيف')
                    ->modalDescription('سيتم تخزين رسائل إيقاف جماعية للعقود المحددة، ثم نقلها إلى الأرشيف مع خصوماتها. تأكد من اختيار العقود المسددة بالكامل.')
                    ->modalSubmitActionLabel('تأكيد الإيقاف والأرشفة')
                    ->modalCancelActionLabel('تراجع')
                    ->schema([
                        DatePicker::make('stop_date')
                            ->label('تاريخ الإيقاف')
                            ->default(now()->toDateString())
                            ->required(),
                    ])
                    ->action(function (Collection $records, array $data): void {
                        if ($records->isEmpty()) {
                            Notification::make()
                                ->title('لم يتم اختيار أي عقد')
                                ->warning()
                                ->send();

                            return;
                        }

                        $result = app(InstallmentStopService::class)->stopAndArchiveMany(
                            $records,
                            Carbon::parse($data['stop_date'] ?? now()->toDateString()),
                        );

                        if ($result['archived'] > 0) {
                            Notification::make()
                                ->title('تم تخزين رسائل إيقاف لـ '.$result['stopped'].' عقد، ونقل '.$result['archived'].' عقد إلى الأرشيف')
                                ->success()
                                ->send();
                        }

                        if ($result['skipped_unpaid'] > 0) {
                            Notification::make()
                                ->title('تم تجاهل '.$result['skipped_unpaid'].' عقد غير مسدد بالكامل')
                                ->warning()
                                ->send();
                        }

                        if ($result['errors'] !== []) {
                            Notification::make()
                                ->title('تعذر أرشفة بعض العقود')
                                ->body(implode("\n", $result['errors']))
                                ->danger()
                                ->send();
                        }

                        if ($result['archived'] === 0 && $result['skipped_unpaid'] === 0 && $result['errors'] === []) {
                            Notification::make()
                                ->title('لا توجد عقود قابلة للإيقاف والأرشفة')
                                ->warning()
                                ->send();
                        }
                    }),
            ])
            ->recordActions([
                Action::make('printContract')
                    ->iconButton()
                    ->icon('heroicon-o-printer')
                    ->color('info')
                    ->iconSize(IconSize::Small)
                    ->tooltip('طباعة العقد')
                    ->action(fn (InstallmentContract $record) => PdfDownload::streamed(
                        app(InstallmentContractPdfService::class)->contractFormReport($record),
                    )),
                InstallmentContractViewModalAction::make(),
                Action::make('edit')
                    ->iconButton()
                    ->icon('heroicon-m-pencil')
                    ->color('info')
                    ->iconSize(IconSize::Small)
                    ->visible(fn (): bool => \App\Support\Authz::can('تعديل عقود'))
                    ->url(fn (InstallmentContract $record): string => CompanySettings::linkSalesToInstallments()
                        ? EditInstallmentContract::getUrl(['record' => $record->getKey()])
                        : InstallmentContractResource::getUrl('edit', ['record' => $record])),
                ...InstallmentContractCancelAfterActions::make(
                    iconButton: true,
                    visible: fn (): bool => InstallmentContractCancelAfterActions::canRun(),
                ),
                InstallmentContractDeleteActions::make(
                    iconButton: true,
                    visible: fn (): bool => InstallmentContractDeleteActions::canDeleteByPermission(),
                ),
            ]);
    }

    protected static function canStopAndArchive(): bool
    {
        $user = Auth::user();

        return \App\Support\Authz::can('تعديل عقود', 'ادخال عقود');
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

    protected static function isPaidOffFilterActive(mixed $livewire): bool
    {
        $state = null;

        if (is_object($livewire) && method_exists($livewire, 'getTableFilterState')) {
            $state = $livewire->getTableFilterState('paid_off');
        } elseif (is_object($livewire) && isset($livewire->tableFilters['paid_off'])) {
            $state = $livewire->tableFilters['paid_off'];
        }

        if (is_array($state)) {
            $value = $state['isActive'] ?? $state['value'] ?? null;

            return $value === true || $value === 1 || $value === '1';
        }

        return (bool) $state;
    }
}
