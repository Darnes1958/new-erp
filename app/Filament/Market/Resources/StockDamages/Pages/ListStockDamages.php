<?php

namespace App\Filament\Market\Resources\StockDamages\Pages;

use App\Filament\Market\Resources\StockDamages\StockDamageResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListStockDamages extends ListRecords
{
    protected static string $resource = StockDamageResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
