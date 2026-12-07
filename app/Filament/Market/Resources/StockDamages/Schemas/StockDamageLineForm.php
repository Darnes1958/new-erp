<?php

namespace App\Filament\Market\Resources\StockDamages\Schemas;

use App\Filament\Market\Tables\SalesItemPickerTable;
use App\Models\StockDamageLine;
use App\Support\SalesItemAvailability;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TableSelect;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;

class StockDamageLineForm
{
    public static function configure(Schema $schema, object $page): Schema
    {
        return $schema
            ->model(StockDamageLine::class)
            ->statePath('lineData')
            ->columns(1)
            ->components([
                Section::make()
                    ->schema([
                        TextInput::make('barcode')
                            ->label('الباركود')
                            ->autocomplete(false)
                            ->dehydrated(false)
                            ->id('barcode')
                            ->extraInputAttributes([
                                'wire:keydown.enter' => 'checkBarcode($event.target.value)',
                            ])
                            ->columnSpanFull(),
                        Select::make('item_id')
                            ->label('الصنف')
                            ->searchable()
                            ->preload()
                            ->required()
                            ->live()
                            ->key(fn (): string => 'damage-item-'.($page->warehouseId ?? 0))
                            ->relationship(
                                'item',
                                'name',
                                modifyQueryUsing: function (Builder $query) use ($page): Builder {
                                    $query = SalesItemAvailability::applyWarehouseStockFilter(
                                        $query,
                                        $page->warehouseId ? (int) $page->warehouseId : null,
                                    );

                                    return $query->orderByDesc($query->qualifyColumn('id'));
                                },
                            )
                            ->afterStateUpdated(fn (mixed $state) => $page->checkItem($state))
                            ->suffixAction(
                                Action::make('select_item')
                                    ->label('بحث عن الصنف')
                                    ->icon(Heroicon::MagnifyingGlass)
                                    ->schema([
                                        TableSelect::make('item_id')
                                            ->hiddenLabel()
                                            ->tableConfiguration(SalesItemPickerTable::class)
                                            ->tableArguments(fn (): array => [
                                                'warehouse_id' => $page->warehouseId,
                                            ])
                                            ->columnSpanFull(),
                                    ])
                                    ->fillForm(fn (): array => [
                                        'item_id' => $page->lineData['item_id'] ?? null,
                                    ])
                                    ->action(function (array $data) use ($page): void {
                                        $page->lineForm->fill(array_merge($page->lineData, [
                                            'item_id' => $data['item_id'],
                                        ]));
                                        $page->checkItem((int) $data['item_id']);
                                    }),
                            )
                            ->id('item_id')
                            ->columnSpanFull(),
                        TextInput::make('qty_primary')
                            ->label('الكمية')
                            ->numeric()
                            ->required()
                            ->gt(0)
                            ->id('qty_primary')
                            ->extraInputAttributes([
                                'wire:keydown.enter.prevent' => 'addLine',
                            ])
                            ->columnSpanFull(),
                        TextInput::make('stock_display')
                            ->label('الرصيد')
                            ->readOnly()
                            ->dehydrated(false)
                            ->columnSpanFull(),
                        Actions::make([
                            Action::make('store')
                                ->extraAttributes(['id' => 'store_damage'])
                                ->label('تخزين')
                                ->icon(Heroicon::Plus)
                                ->button()
                                ->color('success')
                                ->visible(fn (): bool => $page->tableData !== [])
                                ->requiresConfirmation()
                                ->action(fn () => $page->storeDamage()),
                        ])->columnSpanFull(),
                    ])
                    ->columns(1),
            ]);
    }
}
