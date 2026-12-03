<?php

namespace App\Filament\Ins\Support;

use App\Models\PayrollBank;
use App\Services\Installments\AggregateBankLedgerService;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Validation\ValidationException;

class AggregateBankTransferAction
{
    public static function make(): Action
    {
        return Action::make('transferToCurrent')
            ->label('تحويل إلى الجاري')
            ->icon(Heroicon::OutlinedArrowsRightLeft)
            ->schema([
                Select::make('payroll_bank_id')
                    ->label('الحساب التجميعي')
                    ->options(fn (): array => PayrollBank::query()
                        ->whereNotNull('bank_ledger_from')
                        ->whereNotNull('bank_account_id')
                        ->orderBy('name')
                        ->pluck('name', 'id')
                        ->all())
                    ->searchable()
                    ->preload()
                    ->required(),
                DatePicker::make('movement_date')
                    ->label('التاريخ')
                    ->default(now()->toDateString())
                    ->required(),
                TextInput::make('amount')
                    ->label('المبلغ')
                    ->numeric()
                    ->required()
                    ->minValue(0.001),
                Textarea::make('notes')
                    ->label('ملاحظات')
                    ->rows(2),
            ])
            ->action(function (array $data): void {
                try {
                    app(AggregateBankLedgerService::class)->transferToCurrent(
                        (int) $data['payroll_bank_id'],
                        (string) $data['movement_date'],
                        (float) $data['amount'],
                        $data['notes'] ?? null,
                    );
                } catch (ValidationException $exception) {
                    Notification::make()
                        ->title('تعذر التحويل')
                        ->body(collect($exception->errors())->flatten()->first())
                        ->danger()
                        ->send();

                    return;
                }

                Notification::make()
                    ->title('تم التحويل إلى الحساب الجاري')
                    ->success()
                    ->send();
            });
    }
}
