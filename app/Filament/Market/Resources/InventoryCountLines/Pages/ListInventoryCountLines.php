<?php

namespace App\Filament\Market\Resources\InventoryCountLines\Pages;

use App\Filament\Market\Resources\InventoryCountLines\InventoryCountLineResource;
use App\Filament\Market\Resources\InventoryCountSessions\InventoryCountSessionResource;
use App\Models\InventoryCountSession;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListInventoryCountLines extends ListRecords
{
    protected static string $resource = InventoryCountLineResource::class;

    protected ?string $heading = '';

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->visible(fn (): bool => InventoryCountSession::activeSessionId() !== null),
            Action::make('prepareSession')
                ->label('التجهيز للجرد')
                ->url(InventoryCountSessionResource::getUrl('index'))
                ->visible(fn (): bool => InventoryCountSession::activeSessionId() === null),
        ];
    }
}
