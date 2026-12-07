<?php

namespace App\Filament\Market\Resources\StockDamages\Tables;

use App\Models\StockDamage;
use App\Services\Inventory\StockDamageService;
use App\Support\Authz;
use App\Support\ProgrammingError;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use RuntimeException;
use Throwable;

class StockDamagesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->modifyQueryUsing(fn ($query) => $query->with('warehouse'))
            ->columns([
                TextColumn::make('id')
                    ->label('الرقم')
                    ->sortable(),
                TextColumn::make('damage_date')
                    ->label('التاريخ')
                    ->date('Y-m-d')
                    ->sortable(),
                TextColumn::make('warehouse.name')
                    ->label('المخزن'),
                TextColumn::make('reason')
                    ->label('السبب')
                    ->formatStateUsing(fn ($state): string => $state?->getLabel() ?? ''),
                TextColumn::make('total_cost')
                    ->label('التكلفة')
                    ->numeric(3)
                    ->visible(Authz::canViewBuyPrice()),
                TextColumn::make('notes')
                    ->label('ملاحظات')
                    ->limit(40),
            ])
            ->recordActions([
                DeleteAction::make()
                    ->iconButton()
                    ->before(function (StockDamage $record): void {
                        try {
                            app(StockDamageService::class)->reverse($record);
                        } catch (RuntimeException $exception) {
                            Notification::make()->title($exception->getMessage())->warning()->send();

                            throw $exception;
                        } catch (Throwable $exception) {
                            ProgrammingError::notify($exception);

                            throw new RuntimeException('تعذر إلغاء وثيقة التالف');
                        }
                    }),
            ]);
    }
}
