<?php

namespace App\Filament\Ins\Resources\PayrollBanks\Schemas;

use App\Models\BankAccount;
use App\Support\CompanySettings;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class PayrollBankForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('بيانات الحساب التجميعي')->schema(self::fields())->columns(1),
        ]);
    }

    /**
     * @return array<int, Select|TextInput|DatePicker>
     */
    public static function fields(): array
    {
        return [
            Select::make('bank_main_id')
                ->label('المصرف الأم')
                ->relationship('bankMain', 'name')
                ->searchable()
                ->preload()
                ->required(),
            TextInput::make('name')
                ->label('اسم المصرف')
                ->required()
                ->maxLength(255),
            TextInput::make('account_number')
                ->label('رقم الحساب')
                ->required()
                ->maxLength(255),
            Select::make('bank_account_id')
                ->label('الحساب المصرفي')
                ->options(fn (): array => BankAccount::query()
                    ->where('is_active', true)
                    ->orderBy('name')
                    ->pluck('name', 'id')
                    ->all())
                ->searchable()
                ->preload()
                ->helperText('الحساب الجاري في المبيعات الذي تُحوَّل إليه المبالغ المحصلة'),
            DatePicker::make('bank_ledger_from')
                ->label('تاريخ بداية الترصيد')
                ->visible(fn (): bool => CompanySettings::aggregateBankLedger())
                ->helperText('الحوافظ والحركات قبل هذا التاريخ لا تدخل الدفتر، وتُعتبر داخلة في الرصيد المنقول.'),
            TextInput::make('opening_balance')
                ->label('الرصيد المنقول')
                ->numeric()
                ->default(0)
                ->visible(fn (): bool => CompanySettings::aggregateBankLedger()),
        ];
    }
}
