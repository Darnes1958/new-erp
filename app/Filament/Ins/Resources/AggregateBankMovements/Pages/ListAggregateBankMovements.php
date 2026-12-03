<?php

namespace App\Filament\Ins\Resources\AggregateBankMovements\Pages;

use App\Filament\Ins\Resources\AggregateBankMovements\AggregateBankMovementResource;
use App\Filament\Ins\Support\AggregateBankTransferAction;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListAggregateBankMovements extends ListRecords
{
    protected static string $resource = AggregateBankMovementResource::class;

    protected function getHeaderActions(): array
    {
        return [
            AggregateBankTransferAction::make(),
            CreateAction::make()->label('حركة يدوية'),
        ];
    }
}
