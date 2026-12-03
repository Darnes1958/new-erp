<?php

namespace App\Filament\Ins\Resources\AggregateBankMovements;

use App\Filament\Ins\Resources\AggregateBankMovements\Pages\CreateAggregateBankMovement;
use App\Filament\Ins\Resources\AggregateBankMovements\Pages\EditAggregateBankMovement;
use App\Filament\Ins\Resources\AggregateBankMovements\Pages\ListAggregateBankMovements;
use App\Filament\Ins\Support\BankResourceAccess;
use App\Models\AggregateBankMovement;
use App\Models\AggregateMovementType;
use App\Models\PayrollBank;
use App\Services\Installments\AggregateBankLedgerService;
use App\Support\CompanySettings;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class AggregateBankMovementResource extends Resource
{
    protected static ?string $model = AggregateBankMovement::class;

    protected static ?string $navigationLabel = 'حركات التجميعي';

    protected static ?string $modelLabel = 'حركة تجميعي';

    protected static ?string $pluralModelLabel = 'حركات التجميعي';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static string|\UnitEnum|null $navigationGroup = 'مصارف';

    protected static ?int $navigationSort = 5;

    public static function canAccess(): bool
    {
        return BankResourceAccess::canManage() && CompanySettings::aggregateBankLedger();
    }

    public static function shouldRegisterNavigation(): bool
    {
        return static::canAccess();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('payroll_bank_id')
                ->label('الحساب التجميعي')
                ->options(fn (): array => PayrollBank::query()
                    ->whereNotNull('bank_ledger_from')
                    ->orderBy('name')
                    ->pluck('name', 'id')
                    ->all())
                ->searchable()
                ->preload()
                ->required()
                ->disabled(fn (?AggregateBankMovement $record): bool => (bool) $record?->fund_transfer_id)
                ->dehydrated(),
            Select::make('movement_type_id')
                ->label('نوع الحركة')
                ->options(fn (): array => AggregateMovementType::query()
                    ->where('is_system', false)
                    ->where('is_active', true)
                    ->orderBy('name')
                    ->pluck('name', 'id')
                    ->all())
                ->searchable()
                ->preload()
                ->required()
                ->disabled(fn (?AggregateBankMovement $record): bool => (bool) $record?->fund_transfer_id)
                ->dehydrated(),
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
                ->rows(2)
                ->columnSpanFull(),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('movement_date')
                    ->label('التاريخ')
                    ->date('Y-m-d')
                    ->sortable(),
                TextColumn::make('payrollBank.name')
                    ->label('الحساب التجميعي')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('movementType.name')
                    ->label('النوع')
                    ->badge(),
                TextColumn::make('movementType.direction')
                    ->label('الاتجاه')
                    ->badge(),
                TextColumn::make('amount')
                    ->label('المبلغ')
                    ->numeric(3)
                    ->sortable(),
                TextColumn::make('notes')
                    ->label('ملاحظات')
                    ->limit(40)
                    ->placeholder('—'),
            ])
            ->defaultSort('movement_date', 'desc')
            ->striped()
            ->recordActions([
                EditAction::make()->iconButton(),
                DeleteAction::make()
                    ->iconButton()
                    ->using(function (AggregateBankMovement $record): void {
                        app(AggregateBankLedgerService::class)->deleteMovement($record);
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListAggregateBankMovements::route('/'),
            'create' => CreateAggregateBankMovement::route('/create'),
            'edit' => EditAggregateBankMovement::route('/{record}/edit'),
        ];
    }
}
