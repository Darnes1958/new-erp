<?php

namespace App\Filament\Market\Resources\InventoryCountSessions\Tables;

use App\Models\InventoryCountSession;
use App\Services\Inventory\InventoryCountService;
use App\Support\ProgrammingError;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use RuntimeException;
use Throwable;

class InventoryCountSessionsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('title')
                    ->label('البيان')
                    ->searchable(),
                TextColumn::make('year')
                    ->label('السنة')
                    ->sortable(),
                IconColumn::make('is_active')
                    ->label('نشط')
                    ->boolean(),
                IconColumn::make('posted_at')
                    ->label('مرحّل')
                    ->boolean()
                    ->getStateUsing(fn (InventoryCountSession $record): bool => $record->posted_at !== null),
                TextColumn::make('notes')
                    ->label('ملاحظات')
                    ->limit(40),
                TextColumn::make('created_at')
                    ->label('تاريخ الإنشاء')
                    ->dateTime('Y-m-d H:i'),
            ])
            ->recordActions([
                Action::make('post')
                    ->label('ترحيل الجرد')
                    ->icon('heroicon-m-check')
                    ->color('success')
                    ->requiresConfirmation()
                    ->modalHeading('ترحيل الجرد')
                    ->modalDescription('سيُحدَّث رصيد الأصناف المعدودة وطبقات FIFO، ثم تُقفل الجلسة.')
                    ->visible(fn (InventoryCountSession $record): bool => $record->posted_at === null && $record->lines()->exists())
                    ->action(function (InventoryCountSession $record): void {
                        try {
                            app(InventoryCountService::class)->postSession($record);
                            Notification::make()->title('تم ترحيل الجرد')->success()->send();
                        } catch (RuntimeException $exception) {
                            Notification::make()->title($exception->getMessage())->warning()->send();
                        } catch (Throwable $exception) {
                            ProgrammingError::notify($exception);
                        }
                    }),
                EditAction::make()->iconButton(),
                DeleteAction::make()->iconButton(),
            ]);
    }
}
