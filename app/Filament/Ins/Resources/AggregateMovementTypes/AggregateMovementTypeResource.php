<?php

namespace App\Filament\Ins\Resources\AggregateMovementTypes;

use App\Enums\AggregateMovementDirection;
use App\Filament\Ins\Resources\AggregateMovementTypes\Pages\CreateAggregateMovementType;
use App\Filament\Ins\Resources\AggregateMovementTypes\Pages\EditAggregateMovementType;
use App\Filament\Ins\Resources\AggregateMovementTypes\Pages\ListAggregateMovementTypes;
use App\Filament\Ins\Support\BankResourceAccess;
use App\Models\AggregateMovementType;
use App\Support\CompanySettings;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class AggregateMovementTypeResource extends Resource
{
    protected static ?string $model = AggregateMovementType::class;

    protected static ?string $navigationLabel = 'أنواع حركة التجميعي';

    protected static ?string $modelLabel = 'نوع حركة';

    protected static ?string $pluralModelLabel = 'أنواع حركة التجميعي';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedQueueList;

    protected static string|\UnitEnum|null $navigationGroup = 'مصارف';

    protected static ?int $navigationSort = 4;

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
            TextInput::make('name')
                ->label('البيان')
                ->required()
                ->maxLength(255),
            Select::make('direction')
                ->label('الاتجاه')
                ->options(AggregateMovementDirection::class)
                ->required()
                ->disabled(fn (?AggregateMovementType $record): bool => (bool) $record?->is_system)
                ->dehydrated(),
            Toggle::make('is_active')
                ->label('نشط')
                ->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->label('البيان')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('direction')
                    ->label('الاتجاه')
                    ->badge(),
                IconColumn::make('is_system')
                    ->label('نظامي')
                    ->boolean(),
                IconColumn::make('is_active')
                    ->label('نشط')
                    ->boolean(),
            ])
            ->defaultSort('name')
            ->striped()
            ->recordActions([
                EditAction::make()->iconButton(),
                DeleteAction::make()
                    ->iconButton()
                    ->hidden(fn (AggregateMovementType $record): bool => $record->is_system || $record->movements()->exists()),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListAggregateMovementTypes::route('/'),
            'create' => CreateAggregateMovementType::route('/create'),
            'edit' => EditAggregateMovementType::route('/{record}/edit'),
        ];
    }
}
