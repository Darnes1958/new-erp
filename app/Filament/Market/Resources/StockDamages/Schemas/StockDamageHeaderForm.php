<?php

namespace App\Filament\Market\Resources\StockDamages\Schemas;

use App\Enums\StockDamageReason;
use App\Models\StockDamage;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

class StockDamageHeaderForm
{
    public static function configure(Schema $schema, object $page): Schema
    {
        return $schema
            ->model(StockDamage::class)
            ->statePath('headerData')
            ->columns(6)
            ->components([
                DatePicker::make('damage_date')
                    ->id('damage_date')
                    ->autofocus()
                    ->label('التاريخ')
                    ->inlineLabel()
                    ->columnSpan(2)
                    ->required()
                    ->default(now()),
                Select::make('warehouse_id')
                    ->id('warehouse_id')
                    ->label('المخزن')
                    ->inlineLabel()
                    ->columnSpan(2)
                    ->relationship('warehouse', 'name')
                    ->searchable()
                    ->preload()
                    ->required()
                    ->live()
                    ->afterStateUpdated(fn (mixed $state) => $page->warehouseChanged($state)),
                Select::make('reason')
                    ->id('reason')
                    ->label('السبب')
                    ->inlineLabel()
                    ->columnSpan(2)
                    ->native()
                    ->options(collect(StockDamageReason::cases())->mapWithKeys(
                        fn (StockDamageReason $reason): array => [$reason->value => $reason->getLabel()],
                    ))
                    ->default(StockDamageReason::Damaged->value)
                    ->required(),
                TextInput::make('notes')
                    ->id('notes')
                    ->hiddenLabel()
                    ->prefix('ملاحظات')
                    ->columnSpanFull(),
            ]);
    }
}
